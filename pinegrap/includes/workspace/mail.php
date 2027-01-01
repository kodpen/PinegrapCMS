<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - incoming e-mail: one raw mail of a mailbox into its channel.
 *
 * ws_mail_ingest() takes a raw RFC 5322 message (from an IMAP read, a push
 * endpoint or an .eml upload), keeps it once per box, holds back what would
 * start a mail loop, finds the conversation it answers, and writes it into
 * the channel: a new conversation as a card message, an answer under that
 * card. Its attachments go into the channel's folder under the channel's
 * own file rules, and the raw mail is kept outside the web root for
 * WS_MAIL_EML_DAYS days. The parser is includes/fn/mail_parse.php; the
 * tables are described in docs/memory/workspace/mail-tables.md.
 *
 * Mail text is untrusted: it is kept as plain text, tags that would read as
 * Workspace references are taken apart, and nothing in it is followed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Days the original .eml of a mail is kept. */
define('WS_MAIL_EML_DAYS', 30);

/** Mails one sender may bring into one box in an hour; past it they are held. */
define('WS_MAIL_SENDER_HOURLY', 20);

/** Attachments of one mail taken into the channel; the rest are listed by name. */
define('WS_MAIL_ATTACHMENTS_MAX', 20);

/** The header every mail the site sends carries, so it is never read back in. */
define('WS_MAIL_LOOP_HEADER', 'x-pinegrap-mail');

/** The longest mail text kept, in bytes. */
define('WS_MAIL_TEXT_MAX', 1048576);

/**
 * One mailbox row.
 *
 * @param int $box_id
 * @return array|null
 */
function ws_mail_box($box_id)
{
    $row = ws_row_ahead('mail_box', $box_id);

    if ($row === false) {
        $row = db_item("SELECT * FROM ws_mail_boxes WHERE id = '" . (int) $box_id . "'");
    }

    return is_array($row) ? $row : null;
}

/**
 * The key a mail is kept once under in its box: the SHA-256 of its
 * Message-ID, or of the whole raw mail when it has none.
 *
 * @param string $message_id without angle brackets
 * @param string $raw
 * @return string 64 hex characters
 */
function ws_mail_hash($message_id, $raw)
{
    $message_id = trim((string) $message_id);

    return hash('sha256', ($message_id !== '') ? 'id:' . $message_id : 'raw:' . (string) $raw);
}

/**
 * Why a mail must not come in, from its headers: our own mail (this site's
 * mark in X-Pinegrap-Mail, or the box's own address as sender), an automatic one
 * (Auto-Submitted other than "no") or a list or bulk one (Precedence). Any
 * of them answered by the site could start a loop of answers.
 *
 * @param array  $parsed      pg_mail_parse()
 * @param string $box_address
 * @return string '' to let it in, else own | auto | bulk
 */
function ws_mail_loop_reason($parsed, $box_address)
{
    $headers = (array) ($parsed['headers'] ?? array());
    $first = function ($name) use ($headers) {
        return isset($headers[$name][0]) ? strtolower(trim((string) $headers[$name][0])) : '';
    };

    if ($first(WS_MAIL_LOOP_HEADER) === pg_mail_site_mark()) {
        return 'own';
    }

    $from = strtolower(trim((string) ($parsed['from']['email'] ?? '')));

    if (($from !== '') && ($from === strtolower(trim((string) $box_address)))) {
        return 'own';
    }

    // "auto-replied; owner-email=..." carries parameters after the keyword.
    $auto = trim((string) strtok($first('auto-submitted'), ';'));

    if (($auto !== '') && ($auto !== 'no')) {
        return 'auto';
    }

    if (in_array($first('precedence'), array('bulk', 'junk', 'list'), true)) {
        return 'bulk';
    }

    return '';
}

/**
 * The customer of a mail the box's former mailbox forwarded as a message
 * of its own: From is then an address this very box had before
 * (ws_mail_box_former()) and only Reply-To names who wrote. The first
 * Reply-To that is not the box's own; no other sender's Reply-To is read.
 * Pure.
 *
 * @param array $parsed pg_mail_parse()
 * @param array $box    ws_mail_boxes row
 * @return array|null email (lower case), name; null when From is the sender
 */
function ws_mail_former_customer($parsed, $box)
{
    if (!in_array(strtolower(trim((string) ($parsed['from']['email'] ?? ''))), ws_mail_box_former($box), true)) {
        return null;
    }

    foreach ((array) ($parsed['reply_to'] ?? array()) as $address) {
        $email = strtolower(trim((string) ($address['email'] ?? '')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) && !ws_mail_answer_own($email, (string) ($box['address'] ?? ''), ws_mail_answer_aliases($box))) {
            return array('email' => $email, 'name' => (string) ($address['name'] ?? ''));
        }
    }

    return null;
}

/**
 * A delivery status notification (RFC 3464, "multipart/report;
 * report-type=delivery-status") that says a mail could not be delivered:
 * the Message-ID of the mail it returns, whom it did not reach and why.
 * A delay or a success report is not one.
 *
 * @param array $parsed pg_mail_parse() with with_content
 * @return array|null original_id (without brackets), recipient, status, diagnostic
 */
function ws_mail_dsn($parsed)
{
    $type = pg_mail_header_params((string) ($parsed['headers']['content-type'][0] ?? ''));
    $report = strtolower((string) ($type['params']['report-type'] ?? ''));

    if (($type['value'] !== 'multipart/report') || !in_array($report, array('delivery-status', 'global-delivery-status'), true)) {
        return null;
    }

    $status = '';
    $original_id = '';

    foreach ((array) $parsed['attachments'] as $part) {
        $part_type = (string) $part['content_type'];

        if (($status === '') && in_array($part_type, array('message/delivery-status', 'message/global-delivery-status'), true)) {
            $status = (string) ($part['content'] ?? '');
        }

        if (($original_id === '') && in_array($part_type, array('message/rfc822', 'message/global', 'text/rfc822-headers', 'message/global-headers'), true)) {
            $original = pg_mail_parse((string) ($part['content'] ?? ''));
            $original_id = (string) $original['message_id'];
        }
    }

    $failed = ws_mail_dsn_failed($status);

    if (!$failed || ($original_id === '')) {
        return null;
    }

    return array_merge($failed, array('original_id' => $original_id));
}

/**
 * The first recipient a delivery-status part reports as failed. Its blocks
 * are separated by an empty line; the first is about the message, the rest
 * one recipient each.
 *
 * @param string $text the message/delivery-status part
 * @return array|null recipient, status, diagnostic
 */
function ws_mail_dsn_failed($text)
{
    // Folded lines continue with white space.
    $text = preg_replace("/\r?\n[ \t]+/", ' ', str_replace("\r\n", "\n", (string) $text));

    foreach (preg_split("/\n[ \t]*\n/", trim($text)) as $block) {
        $fields = array();

        foreach (explode("\n", $block) as $line) {
            $colon = strpos($line, ':');

            if ($colon !== false) {
                $fields[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
            }
        }

        if (strtolower((string) ($fields['action'] ?? '')) !== 'failed') {
            continue;
        }

        // "rfc822; name@example.com": the address after its type.
        $after_type = function ($value) {
            $value = (string) $value;
            $semicolon = strpos($value, ';');

            return trim(($semicolon === false) ? $value : substr($value, $semicolon + 1));
        };

        $recipient = $after_type($fields['final-recipient'] ?? ($fields['original-recipient'] ?? ''));

        return array(
            'recipient'  => mb_substr(pg_mail_header_one_line($recipient), 0, 255),
            'status'     => preg_match('/^[245]\.\d{1,3}\.\d{1,3}$/', (string) ($fields['status'] ?? '')) ? (string) $fields['status'] : '',
            'diagnostic' => mb_substr(pg_mail_header_one_line($after_type($fields['diagnostic-code'] ?? '')), 0, 1000),
        );
    }

    return null;
}

/**
 * Whether a mail item is a delivery failure of an answer: an incoming item
 * held outside every conversation, carrying the writer of the answer it
 * returns (an incoming mail never has a writer).
 *
 * @param array|null $item ws_mail_items row
 * @return bool
 */
function ws_mail_item_is_bounce($item)
{
    return is_array($item) && ((string) ($item['direction'] ?? 'in') === 'in')
        && ((int) ($item['conversation_id'] ?? 0) === 0) && ((int) ($item['user_id'] ?? 0) > 0);
}

/**
 * Keeps a delivery failure of one of the box's answers as a line under the
 * conversation's card. The item stays out of the conversation (no
 * conversation_id), so it is never quoted, counted or taken for the
 * customer's mail; it keeps the box from reading the failure twice.
 *
 * @param string $raw
 * @param array  $box
 * @param array  $parsed
 * @param string $hash   ws_mail_hash() of the failure
 * @param array  $dsn    ws_mail_dsn()
 * @param array  $sent   the outgoing ws_mail_items row it returns
 * @return array|null ws_mail_ingest()'s result; null when the conversation
 *                    has no channel to write in
 */
function ws_mail_bounce_store($raw, $box, $parsed, $hash, $dsn, $sent)
{
    $box_id = (int) $box['id'];
    $conversation = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $sent['conversation_id'] . "'");
    $channel = $conversation ? ws_channel((int) $conversation['channel_id']) : null;

    if (!$channel || ((int) $channel['archived_at'] > 0)) {
        return null;
    }

    $now = time();
    $recipient = ($dsn['recipient'] !== '') ? $dsn['recipient'] : (string) $sent['to_list'];
    $why = trim($dsn['status'] . ' ' . $dsn['diagnostic']);

    $written = db("INSERT INTO ws_mail_items (box_id, direction, rfc_message_id, rfc_message_hash, in_reply_to,
            from_email, from_name, to_list, subject, body_text, auth, user_id, sent_at, created_at)
        VALUES ('" . $box_id . "', 'in', '" . e(mb_substr((string) $parsed['message_id'], 0, 255)) . "', '" . e($hash) . "',
            '" . e(mb_substr($dsn['original_id'], 0, 255)) . "',
            '" . e(mb_substr(strtolower(trim((string) ($parsed['from']['email'] ?? ''))), 0, 255)) . "', '" . e(mb_substr((string) ($parsed['from']['name'] ?? ''), 0, 255)) . "',
            '" . e($recipient) . "', '" . e(mb_substr((string) $parsed['subject'], 0, 255)) . "', '" . e($why) . "', 'none',
            '" . (int) $sent['user_id'] . "', '" . max(0, (int) $parsed['date']) . "', '" . $now . "')");

    $item_id = $written ? (int) mysqli_insert_id(db::$con) : 0;
    $result = array('status' => 'refused', 'reason' => 'not_saved', 'item_id' => 0, 'conversation_id' => 0, 'message_id' => 0);

    if ($item_id <= 0) {
        $existing = (int) db_value("SELECT id FROM ws_mail_items WHERE box_id = '" . $box_id . "' AND rfc_message_hash = '" . e($hash) . "'");

        return ($existing > 0) ? array_merge($result, array('status' => 'duplicate', 'reason' => '', 'item_id' => $existing)) : $result;
    }

    $card = ws_message((int) $conversation['message_id']);
    $parent_id = ($card && ((int) $card['channel_id'] === (int) $channel['id']) && ((int) $card['deleted_at'] === 0)) ? (int) $card['id'] : 0;
    $body = ws_mail_message_body(lang(array('string' => 'Not delivered to {var:1}.', 'vars' => $recipient)) . (($why !== '') ? ' ' . $why : ''));
    $message_id = ws_mail_message_write($channel['id'], $parent_id, $item_id, $body, 0, '', $now);

    if ($message_id <= 0) {
        return ws_mail_ingest_unwind($result, $item_id, 0);
    }

    if ($parent_id > 0) {
        ws_message_touch($parent_id);
    }

    $raw_path = ws_mail_eml_store(ws_mail_eml_path($box_id, $hash, $now), $raw);

    db("UPDATE ws_mail_items SET message_id = '" . (int) $message_id . "', raw_path = '" . e($raw_path) . "' WHERE id = '" . $item_id . "'");

    return array_merge($result, array(
        'status'          => 'bounce',
        'reason'          => '',
        'item_id'         => $item_id,
        'conversation_id' => (int) $conversation['id'],
        'message_id'      => (int) $message_id,
    ));
}

/**
 * Whether the sender's address was checked by the box's receiving server:
 * the DMARC result of an Authentication-Results header written by that
 * server. RFC 8601 has a server remove headers that claim its name, so only
 * one carrying the authserv-id the box names is believed; a box that names
 * none trusts no header, and its mail stays "none".
 *
 * @param array  $headers     pg_mail_parse()'s headers
 * @param string $auth_server the authserv-id, such as mx.google.com
 * @return string pass | fail | none
 */
function ws_mail_auth($headers, $auth_server)
{
    $auth_server = strtolower(trim((string) $auth_server));

    if ($auth_server === '') {
        return 'none';
    }

    foreach ((array) ($headers['authentication-results'] ?? array()) as $value) {
        $parts = explode(';', (string) $value, 2);
        $server = strtolower((string) strtok(trim($parts[0]), " \t"));

        if ($server !== $auth_server) {
            continue;
        }

        if (preg_match('/(?:^|[\s;])dmarc\s*=\s*(pass|fail)\b/i', (string) ($parts[1] ?? ''), $match)) {
            return (strtolower($match[1]) === 'pass') ? 'pass' : 'fail';
        }

        return 'none';
    }

    return 'none';
}

/**
 * The Message-IDs a mail answers, the closest first: In-Reply-To, then
 * References from the newest back. At most 30.
 *
 * @param array $parsed pg_mail_parse()
 * @return string[]
 */
function ws_mail_thread_ids($parsed)
{
    $ids = array_merge(
        (array) ($parsed['in_reply_to'] ?? array()),
        array_reverse((array) ($parsed['references'] ?? array()))
    );

    $ids = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $ids)), 'strlen')));

    return array_slice($ids, 0, 30);
}

/**
 * The conversation number of a "[#T123]" tag in a subject, 0 when there is
 * none. A mail client that drops the threading headers keeps the subject.
 *
 * @param string $subject
 * @return int
 */
function ws_mail_subject_tag($subject)
{
    return preg_match('/\[#T([0-9]{1,10})\]/', (string) $subject, $match) ? (int) $match[1] : 0;
}

/**
 * Plain text from a mail's HTML body: scripts, styles and the head dropped,
 * blocks and line breaks as new lines, list items with a dash, the
 * entities read. Never rendered, so the text only needs to read well.
 *
 * @param string $html
 * @return string
 */
function ws_mail_html_text($html)
{
    $html = preg_replace('#<(script|style|head|title)\b[^>]*>.*?</\1\s*>#is', '', (string) $html);
    $html = preg_replace('#<br\b[^>]*>#i', "\n", (string) $html);
    $html = preg_replace('#<li\b[^>]*>#i', "\n- ", (string) $html);
    $html = preg_replace('#</(p|div|tr|h[1-6]|blockquote|table|ul|ol)\s*>#i', "\n", (string) $html);

    return ws_mail_tidy_text(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/**
 * Mail text made even: one kind of line break, no spaces at line ends, no
 * more than one empty line in a row, no control characters but tab and
 * newline, cut to WS_MAIL_TEXT_MAX bytes on a character boundary.
 *
 * @param string $text
 * @return string
 */
function ws_mail_tidy_text($text)
{
    $text = str_replace(array("\r\n", "\r", "\xC2\xA0"), array("\n", "\n", ' '), (string) $text);
    $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text);
    $text = preg_replace('/[ \t]+$/m', '', (string) $text);
    $text = preg_replace('/\n{3,}/', "\n\n", (string) $text);
    $text = trim((string) $text);

    if (strlen($text) > WS_MAIL_TEXT_MAX) {
        $text = mb_strcut($text, 0, WS_MAIL_TEXT_MAX, 'UTF-8');
    }

    return $text;
}

/**
 * The text a mail is kept with: its plain body, else its HTML as text.
 *
 * @param array $parsed pg_mail_parse()
 * @return string
 */
function ws_mail_text($parsed)
{
    $text = ws_mail_tidy_text((string) ($parsed['text'] ?? ''));

    return ($text !== '') ? $text : ws_mail_html_text((string) ($parsed['html'] ?? ''));
}

/**
 * A sender's text with every "<@user:1>" or "<#task:2>" taken out of its
 * brackets, so it names nothing and tells nobody. Repeated until none is
 * left: one pass turns "<<@user:1>>" into a live "<@user:1>". Pure.
 *
 * @param string $text
 * @return string
 */
function ws_mail_untag($text)
{
    $text = (string) $text;

    do {
        $before = $text;
        $text = (string) preg_replace('/<([@#][a-z_]+:[0-9]+)>/i', '$1', $text);
    } while ($text !== $before);

    return $text;
}

/**
 * What a mail's message in the channel holds: its text with every tag a
 * sender could type taken apart (ws_mail_untag()), cut to WS_MESSAGE_MAX
 * characters. The whole text stays in ws_mail_items.
 *
 * @param string $text
 * @return string
 */
function ws_mail_message_body($text)
{
    $text = ws_mail_untag($text);
    $max = defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000;

    return (mb_strlen((string) $text) > $max) ? rtrim(mb_substr((string) $text, 0, $max - 1)) . '…' : (string) $text;
}

/**
 * The extension a picture of a mail is named with when it came without a
 * name: by its content type, '' for anything but a raster picture.
 *
 * @param string $content_type
 * @return string
 */
function ws_mail_picture_extension($content_type)
{
    $types = array('image/png' => 'png', 'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/pjpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp');
    $type = strtolower(trim((string) $content_type));

    return isset($types[$type]) ? $types[$type] : '';
}

/**
 * Which of a mail's attachments come into the channel. A picture the HTML
 * shows by its Content-ID ($cids) comes in even without a name, named
 * image-1.png and on by its type; other inline pictures without a name
 * (logos of a signature) are left out silently; a part without a name, a
 * name a channel refuses, one larger than a channel takes, and those past
 * WS_MAIL_ATTACHMENTS_MAX are refused by name.
 *
 * @param array    $attachments pg_mail_parse()'s, with content
 * @param callable $refused     function ($name) => bool, the channel's rule
 * @param int      $max_bytes
 * @param array    $cids        pg_mail_html_cids() of the mail's cleaned HTML
 * @return array take (the attachments), refused (names)
 */
function ws_mail_attachments_sort($attachments, $refused, $max_bytes, $cids = array())
{
    $take = array();
    $names = array();
    $shown = array_flip((array) $cids);
    $pictures = 0;

    foreach ((array) $attachments as $attachment) {
        $name = (string) ($attachment['filename'] ?? '');

        if (($name === '') && $shown && function_exists('pg_mail_html_cid')
            && isset($shown[pg_mail_html_cid((string) ($attachment['content_id'] ?? ''))])) {
            $extension = ws_mail_picture_extension($attachment['content_type'] ?? '');

            if ($extension !== '') {
                $name = 'image-' . (++$pictures) . '.' . $extension;
                $attachment['filename'] = $name;
            }
        }

        if ($name === '') {
            if (empty($attachment['inline'])) {
                $names[] = (string) ($attachment['content_type'] ?? 'application/octet-stream');
            }

            continue;
        }

        if (call_user_func($refused, $name) || ((int) ($attachment['size'] ?? 0) > (int) $max_bytes)
            || (count($take) >= WS_MAIL_ATTACHMENTS_MAX) || !isset($attachment['content'])) {
            $names[] = $name;

            continue;
        }

        $take[] = $attachment;
    }

    return array('take' => $take, 'refused' => $names);
}

/**
 * Where a raw mail is kept, relative to the data folder (data/mail is out of
 * the web server's reach like the rest of data/).
 *
 * @param int    $box_id
 * @param string $hash ws_mail_hash()
 * @param int    $time
 * @return string
 */
function ws_mail_eml_path($box_id, $hash, $time)
{
    return 'mail/' . (int) $box_id . '/' . gmdate('Ym', (int) $time) . '/' . preg_replace('/[^0-9a-f]/', '', strtolower((string) $hash)) . '.eml';
}

/**
 * Keeps a raw mail under the data folder; '' when it could not be written
 * (the mail still comes in, only its original is missing).
 *
 * @param string $relative ws_mail_eml_path()
 * @param string $raw
 * @return string the relative path kept, or ''
 */
function ws_mail_eml_store($relative, $raw)
{
    $root = PG_FUNCTIONS_DIR . '/data/mail';
    $path = PG_FUNCTIONS_DIR . '/data/' . $relative;

    if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0755, true)) {
        return '';
    }

    // data/ is closed to the web server; a rule of its own as well, in case
    // the folder is ever moved or served on its own.
    if (!file_exists($root . '/.htaccess')) {
        @file_put_contents($root . '/.htaccess', "deny from all\n");
    }

    return pg_file_write_whole($path, (string) $raw) ? $relative : '';
}

/**
 * Whether a mail's HTML is kept: the cleaner is there and the 2026.11.0
 * step added ws_mail_items.body_html.
 *
 * @return bool
 */
function ws_mail_html_ready()
{
    return function_exists('pg_mail_html_clean') && pg_schema_has('ws_mail_items', 'body_html');
}

/**
 * The files a mail that came in before its HTML was kept already brought,
 * for the pictures its HTML shows: an attachment is matched to its message
 * by the name it was kept under (ws_upload_inspect(), cut as
 * ws_store_file_bytes() cuts it). Attachments were kept in the mail's order,
 * so two of one name take that name's files in turn. A picture without a
 * name had no file.
 *
 * @param array $attachments pg_mail_parse()'s
 * @param array $cids        pg_mail_html_cids()
 * @param array $messages    the mail's messages carrying a file: file_id, file_name
 * @return array Content-ID => file id
 */
function ws_mail_html_fill_files($attachments, $cids, $messages)
{
    $by_name = array();

    foreach ((array) $messages as $message) {
        $name = (string) ($message['file_name'] ?? '');

        if (($name !== '') && ((int) ($message['file_id'] ?? 0) > 0)) {
            $by_name[$name][] = (int) $message['file_id'];
        }
    }

    $shown = array_flip((array) $cids);
    $files = array();

    foreach ((array) $attachments as $attachment) {
        $name = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/', '', pg_basename(str_replace('\\', '/', (string) ($attachment['filename'] ?? ''))))), 0, 200);

        if (($name === '') || empty($by_name[$name])) {
            continue;
        }

        $file_id = array_shift($by_name[$name]);
        $cid = pg_mail_html_cid((string) ($attachment['content_id'] ?? ''));

        if (($cid !== '') && isset($shown[$cid]) && !isset($files[$cid])) {
            $files[$cid] = $file_id;
        }
    }

    return $files;
}

/**
 * Fills in the HTML of mail that came in before it was kept, from the
 * mail's kept .eml, oldest first: $limit mails or about 20 seconds a run.
 * It walks the mail there was when it first ran, keeps its place in
 * config_text (ws_mail_html_fill) and is done once past it; mail whose
 * .eml is gone stays without. Run by workspace_recurring_job.php before the
 * .eml sweep.
 *
 * @param int $limit
 * @return int how many mails were read
 */
function ws_mail_html_fill($limit = 200)
{
    if (!ws_mail_html_ready()) {
        return 0;
    }

    $state = json_decode(pg_config_text('ws_mail_html_fill'), true);

    if (!is_array($state) || !isset($state['ceiling'], $state['cursor'])) {
        $state = array('ceiling' => (int) db_value("SELECT MAX(id) FROM ws_mail_items"), 'cursor' => 0, 'done' => false);
    }

    if (!empty($state['done'])) {
        return 0;
    }

    $limit = max(1, (int) $limit);
    $rows = (array) db_items("SELECT id, raw_path FROM ws_mail_items
        WHERE id > '" . (int) $state['cursor'] . "' AND id <= '" . (int) $state['ceiling'] . "'
            AND direction = 'in' AND raw_path <> '' AND body_html IS NULL
        ORDER BY id
        LIMIT " . $limit);
    $deadline = microtime(true) + 20;
    $read = 0;

    foreach ($rows as $row) {
        if (microtime(true) > $deadline) {
            break;
        }

        $state['cursor'] = (int) $row['id'];
        $read++;
        $html = ws_mail_html_from_eml((int) $row['id'], (string) $row['raw_path']);

        if ($html !== '') {
            db("UPDATE ws_mail_items SET body_html = '" . e($html) . "' WHERE id = '" . (int) $row['id'] . "' AND body_html IS NULL");
        }
    }

    $state['done'] = ws_mail_html_fill_done($read, count($rows), $limit);
    pg_config_text_save('ws_mail_html_fill', json_encode($state));

    return $read;
}

/**
 * Whether the fill is past the last mail: every row it found was read and
 * there were fewer than it asked for.
 *
 * @param int $read
 * @param int $found
 * @param int $limit
 * @return bool
 */
function ws_mail_html_fill_done($read, $found, $limit)
{
    return ((int) $read === (int) $found) && ((int) $found < (int) $limit);
}

/**
 * The cleaned HTML of a mail read again from its kept .eml, its pictures
 * naming the files the mail brought; '' when the file is gone or holds no
 * HTML.
 *
 * @param int    $item_id
 * @param string $relative ws_mail_items.raw_path
 * @return string
 */
function ws_mail_html_from_eml($item_id, $relative)
{
    if ((strpos($relative, 'mail/') !== 0) || (strpos($relative, '..') !== false)) {
        return '';
    }

    $raw = @file_get_contents(PG_FUNCTIONS_DIR . '/data/' . $relative);

    if (!is_string($raw) || ($raw === '')) {
        return '';
    }

    $parsed = pg_mail_parse($raw);
    $html = pg_mail_html_clean((string) ($parsed['html'] ?? ''));
    $cids = pg_mail_html_cids($html);

    if (($html === '') || !$cids) {
        return $html;
    }

    $messages = db_items("SELECT file_id, file_name FROM ws_messages
        WHERE sender_kind = 'mail' AND sender_id = '" . (int) $item_id . "' AND file_id > 0 AND deleted_at = 0
        ORDER BY id");

    return pg_mail_html_link_files($html, ws_mail_html_fill_files($parsed['attachments'], $cids, (array) $messages));
}

/**
 * Deletes the raw mails older than WS_MAIL_EML_DAYS days, the oldest first;
 * the mail and its messages stay. Run by workspace_recurring_job.php.
 *
 * @param int $limit
 * @return int how many were deleted
 */
function ws_mail_eml_sweep($limit = 500)
{
    // A blocked mail's .eml goes with its row (ws_mail_block_sweep()).
    $blocks = function_exists('ws_mail_blocks_ready') && ws_mail_blocks_ready();
    $rows = db_items("SELECT id, raw_path FROM ws_mail_items
        WHERE raw_path <> '' AND created_at < '" . (time() - (WS_MAIL_EML_DAYS * 86400)) . "'" . ($blocks ? ' AND blocked_at = 0' : '') . "
        ORDER BY id
        LIMIT " . max(1, (int) $limit));

    $done = 0;

    foreach ((array) $rows as $row) {
        $relative = (string) $row['raw_path'];

        if ((strpos($relative, 'mail/') === 0) && (strpos($relative, '..') === false)) {
            @unlink(PG_FUNCTIONS_DIR . '/data/' . $relative);
        }

        db("UPDATE ws_mail_items SET raw_path = '' WHERE id = '" . (int) $row['id'] . "'");
        $done++;
    }

    return $done;
}

/**
 * The conversation of a box that a mail answers: the one holding a mail it
 * names by Message-ID (ours or the customer's), the newest such mail first,
 * when the sender took part in it (ws_mail_sender_took_part()); else the one
 * its subject tag names when that conversation is with the same sender.
 *
 * A Message-ID is known to everyone the mail reached, and an answer from
 * the conversation goes to its customer: a stranger's mail let in by its
 * threading headers would have the team answer the wrong person. It opens a
 * conversation of its own instead.
 *
 * @param array  $box
 * @param array  $parsed pg_mail_parse()
 * @param string $from_email
 * @return array|null ws_mail_conversations row
 */
function ws_mail_find_conversation($box, $parsed, $from_email)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');

    $hashes = array();

    foreach (ws_mail_thread_ids($parsed) as $id) {
        $hashes[] = "'" . e(ws_mail_hash($id, '')) . "'";
    }

    $conversation_ids = array();

    if ($hashes) {
        $conversation_ids = array_values(array_unique(array_map('intval', db_values("SELECT conversation_id FROM ws_mail_items
            WHERE box_id = '" . (int) $box['id'] . "' AND rfc_message_hash IN (" . implode(',', $hashes) . ") AND conversation_id > 0
            ORDER BY id DESC
            LIMIT 30"))));
    }

    // Bcc came with the send state (11.0.185).
    $columns = 'from_email, to_list, cc_list' . (pg_schema_has('ws_mail_items', 'bcc_list') ? ', bcc_list' : '');

    foreach (array_slice($conversation_ids, 0, 5) as $conversation_id) {
        $row = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . $conversation_id . "' AND box_id = '" . (int) $box['id'] . "'");

        if (!is_array($row) || !$row) {
            continue;
        }

        // The customer is let in without reading the mails; anyone else by
        // the newest 200 of them.
        $mails = ws_mail_sender_took_part($from_email, (string) $row['customer_email'], array()) ? array()
            : db_items("SELECT " . $columns . " FROM ws_mail_items WHERE conversation_id = '" . $conversation_id . "'
                AND " . ws_mail_drafts_excluded_sql() . " ORDER BY id DESC LIMIT 200");

        // A closed conversation keeps the account's old address until it
        // opens again: its customer writes from the new one.
        if (ws_mail_sender_took_part($from_email, (string) $row['customer_email'], (array) $mails)
            || pg_email_address_matches($from_email, pg_support_request_address_now($row))) {
            return $row;
        }
    }

    $tag = ws_mail_subject_tag((string) ($parsed['subject'] ?? ''));

    if ($tag > 0) {
        $row = db_item("SELECT * FROM ws_mail_conversations
            WHERE id = '" . $tag . "' AND box_id = '" . (int) $box['id'] . "'");

        if (is_array($row) && $row && (pg_email_address_matches($from_email, (string) $row['customer_email'])
            || pg_email_address_matches($from_email, pg_support_request_address_now($row)))) {
            return $row;
        }
    }

    return null;
}

/**
 * Whether a sender took part in a conversation: its customer, or an address
 * one of its mails came from or went to (From, To, Cc, Bcc), such as a
 * colleague the customer copied or one an answer was copied to. Pure.
 *
 * @param string  $from_email
 * @param string  $customer_email the conversation's
 * @param array[] $mails          ws_mail_items rows of the conversation
 *                                (from_email, to_list, cc_list, bcc_list)
 * @return bool
 */
function ws_mail_sender_took_part($from_email, $customer_email, $mails)
{
    $from = strtolower(trim((string) $from_email));

    if ($from === '') {
        return false;
    }

    if ($from === strtolower(trim((string) $customer_email))) {
        return true;
    }

    foreach ((array) $mails as $mail) {
        foreach (array('from_email', 'to_list', 'cc_list', 'bcc_list') as $key) {
            $list = is_array($mail) ? (string) ($mail[$key] ?? '') : '';

            if (($list !== '') && preg_match_all('/[^\s,;<>"\']+@[^\s,;<>"\']+/', $list, $found)
                && in_array($from, array_map('strtolower', $found[0]), true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * A message of a mail in its channel. sender_kind mail names the
 * ws_mail_items row; the panel draws it from there.
 *
 * @param int    $channel_id
 * @param int    $parent_id the conversation's card, 0 for the card itself
 * @param int    $item_id
 * @param string $body
 * @param int    $file_id
 * @param string $file_name
 * @param int    $now
 * @return int the message id, 0 when it was not written
 */
function ws_mail_message_write($channel_id, $parent_id, $item_id, $body, $file_id, $file_name, $now)
{
    $written = db("INSERT INTO ws_messages (channel_id, parent_id, sender_kind, sender_id, kind, body, file_id, file_name, created_at)
        VALUES ('" . (int) $channel_id . "', '" . (int) $parent_id . "', 'mail', '" . (int) $item_id . "', 'message',
            '" . e($body) . "', '" . (int) $file_id . "', '" . e(mb_substr((string) $file_name, 0, 255)) . "', '" . (int) $now . "')");

    // A failed INSERT returns false; the connection's last id may still name
    // an earlier row.
    $message_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($message_id > 0) {
        db("UPDATE ws_channels SET last_message_id = '" . $message_id . "', last_message_at = '" . (int) $now . "'
            WHERE id = '" . (int) $channel_id . "'");
    }

    return $message_id;
}

/**
 * Takes back a mail whose conversation or channel message could not be
 * written: its item (and the conversation it had just opened) is removed and
 * the answer is not_saved. A reader then leaves the mail in the mailbox and
 * reads it again; kept half-written, it would be marked read with no card in
 * the channel, and its Message-ID would skip it on every later read.
 *
 * @param array $result          ws_mail_ingest()'s refusal shape
 * @param int   $item_id
 * @param int   $conversation_id opened by this mail, 0 for none
 * @return array status refused, reason not_saved
 */
function ws_mail_ingest_unwind($result, $item_id, $conversation_id)
{
    db("DELETE FROM ws_mail_items WHERE id = '" . (int) $item_id . "'");

    if ((int) $conversation_id > 0) {
        db("DELETE FROM ws_mail_conversations WHERE id = '" . (int) $conversation_id . "'");
    }

    return array_merge($result, array('status' => 'refused', 'reason' => 'not_saved'));
}

/**
 * The records a new conversation's sender is tied to: the contact the sender
 * is, and the account with the address. Nothing unless the box's server
 * vouched for the sender. An account speaks for an address only once the
 * address is proven (pg_proven_email_address()); the contact is the same
 * either way.
 *
 * @param string $auth       ws_mail_auth()
 * @param string $from_email
 * @param string $from_name
 * @return array contact_id, user_id
 */
function ws_mail_sender_records($auth, $from_email, $from_name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    $user_id = ($auth === 'pass') ? (int) db_value("SELECT user_id FROM user WHERE " . pg_email_address_sql('user_email', $from_email) . " ORDER BY user_id LIMIT 1") : 0;
    $contact_id = ($auth === 'pass') ? pg_contact_of_person($from_email, $from_name, $user_id) : 0;

    return array(
        'contact_id' => $contact_id,
        'user_id'    => (pg_proven_email_address($user_id, $from_email) !== '') ? $user_id : 0,
    );
}

/**
 * Brings one raw mail into its box's channel.
 *
 * status answers what happened:
 * - stored:    written; item_id, conversation_id and message_id name it.
 * - duplicate: the box already holds this mail (item_id is that one).
 * - loop:      our own, automatic or bulk mail (reason); nothing kept.
 * - bounce:    a delivery failure of one of the box's answers, kept as a
 *              line under its conversation (ws_mail_bounce_store()).
 * - blocked:   the sender is on the block list (mail_blocks.php); only the
 *              item's head and the .eml are kept, outside every conversation.
 * - held:      the sender passed WS_MAIL_SENDER_HOURLY this hour; nothing
 *              kept, so a reader leaves it in the mailbox for a later run.
 * - refused:   no sender, too large to read, or no channel to write in
 *              (the box's own missing or archived; reason); nothing kept.
 *
 * @param string $raw
 * @param array  $box     ws_mail_boxes row
 * @param array  $options past_block: true takes the mail in although its
 *                        sender is blocked ("Move to the inbox", mail_blocks.php);
 *                        tie: contact_id and user_id of a new conversation,
 *                        given by a site form that opens a request;
 *                        source, source_id: the door a new conversation came
 *                        in by (form, chat, account) and its row
 *                        (mail_priority.php); a mail that joins one leaves it;
 *                        address_held: a site form's sender whose address is
 *                        over its limit for the day, whom no flow writes to
 * @return array status, reason, item_id, conversation_id, message_id
 */
function ws_mail_ingest($raw, $box, $options = array())
{
    $result = array('status' => 'refused', 'reason' => '', 'item_id' => 0, 'conversation_id' => 0, 'message_id' => 0);
    $raw = (string) $raw;
    $box_id = (int) ($box['id'] ?? 0);
    $parsed = pg_mail_parse($raw, array('with_content' => true));

    if (in_array('too_large', $parsed['errors'], true)) {
        return array_merge($result, array('reason' => 'too_large'));
    }

    $from_email = mb_substr(strtolower(trim((string) ($parsed['from']['email'] ?? ''))), 0, 255);

    if ($from_email === '') {
        return array_merge($result, array('reason' => 'no_sender'));
    }

    $hash = ws_mail_hash($parsed['message_id'], $raw);
    $existing = (int) db_value("SELECT id FROM ws_mail_items WHERE box_id = '" . $box_id . "' AND rfc_message_hash = '" . e($hash) . "'");

    if ($existing > 0) {
        return array_merge($result, array('status' => 'duplicate', 'item_id' => $existing));
    }

    // A delivery failure of one of the box's own answers is told under the
    // conversation; any other automatic mail meets the loop gate.
    $dsn = ws_mail_dsn($parsed);

    if ($dsn) {
        $sent = db_item("SELECT * FROM ws_mail_items
            WHERE box_id = '" . $box_id . "' AND direction = 'out' AND rfc_message_hash = '" . e(ws_mail_hash($dsn['original_id'], '')) . "'");

        if ($sent && ((int) $sent['conversation_id'] > 0)) {
            $bounced = ws_mail_bounce_store($raw, $box, $parsed, $hash, $dsn, $sent);

            if ($bounced) {
                return $bounced;
            }
        }
    }

    $loop = ws_mail_loop_reason($parsed, (string) ($box['address'] ?? ''));

    if ($loop !== '') {
        return array_merge($result, array('status' => 'loop', 'reason' => $loop));
    }

    // From here on the sender of a mail the box's former mailbox forwarded is
    // the customer its Reply-To names.
    $forwarded = ws_mail_former_customer($parsed, $box);

    if ($forwarded) {
        $parsed['from'] = $forwarded;
        $from_email = mb_substr($forwarded['email'], 0, 255);
    }

    $now = time();
    $blocks = function_exists('ws_mail_blocks_ready') && ws_mail_blocks_ready();

    // A blocked sender's mail is kept outside every conversation, its head
    // and .eml only, so no card, notice, flow or automatic answer follows
    // (mail_blocks.php); the fetch takes it as done.
    if ($blocks && empty($options['past_block']) && ws_mail_block_find($box_id, $from_email)) {
        return ws_mail_block_store($raw, $box, $parsed, $hash, $from_email, $now);
    }

    // Blocked mail kept for the sender does not count toward the hold, and a
    // mail a person brings in from the blocked ones is never held.
    if (empty($options['past_block']) && ((int) db_value("SELECT COUNT(*) FROM ws_mail_items
        WHERE box_id = '" . $box_id . "' AND " . pg_email_address_sql('from_email', $from_email) . " AND created_at > '" . ($now - 3600) . "'"
        . ($blocks ? ' AND blocked_at = 0' : '')) >= WS_MAIL_SENDER_HOURLY)) {
        return array_merge($result, array('status' => 'held'));
    }

    $settings = json_decode((string) ($box['settings'] ?? ''), true);
    $auth = ws_mail_auth($parsed['headers'], is_array($settings) ? (string) ($settings['auth_server'] ?? '') : '');

    // The server vouched for the former address, never for the Reply-To.
    if ($forwarded && ($auth === 'pass')) {
        $auth = 'none';
    }

    $conversation = ws_mail_find_conversation($box, $parsed, $from_email);
    // An answer stays where its conversation is; a new one follows the
    // box's routes (mail_route.php). One to a conversation left in an
    // archived channel opens a new conversation there, as a phone message
    // does: refused, it would stop the reading of the whole mailbox.
    $place = ws_mail_phone_ingest_place($conversation, $conversation ? ws_channel((int) $conversation['channel_id']) : null, ws_mail_route_channel($box, $parsed));
    $conversation = $place['conversation'];
    $channel = $place['channel'];

    if (!$channel) {
        return array_merge($result, array('reason' => 'no_channel'));
    }

    $text = ws_mail_text($parsed);
    // The HTML part, cleaned (fn/mail_html.php), is kept only once the column
    // is there: before the upgrade a mail comes in as it did.
    $html_kept = ws_mail_html_ready();
    $html = $html_kept ? pg_mail_html_clean((string) ($parsed['html'] ?? '')) : '';
    $subject = mb_substr((string) $parsed['subject'], 0, 255);
    $from_name = mb_substr((string) ($parsed['from']['name'] ?? ''), 0, 255);
    $list = function ($addresses) {
        return implode(', ', array_map(function ($address) {
            return (string) $address['email'];
        }, (array) $addresses));
    };

    // The row first: its id is the sender of the messages, and the unique key
    // turns a second reader of the same mail away here.
    $written = db("INSERT INTO ws_mail_items (box_id, direction, rfc_message_id, rfc_message_hash, in_reply_to, reference_ids,
            from_email, from_name, to_list, cc_list, subject, body_text, auth, sent_at, created_at)
        VALUES ('" . $box_id . "', 'in', '" . e(mb_substr((string) $parsed['message_id'], 0, 255)) . "', '" . e($hash) . "',
            '" . e(mb_substr((string) ($parsed['in_reply_to'][0] ?? ''), 0, 255)) . "', '" . e(implode(' ', (array) $parsed['references'])) . "',
            '" . e($from_email) . "', '" . e($from_name) . "', '" . e($list($parsed['to'])) . "', '" . e($list($parsed['cc'])) . "',
            '" . e($subject) . "', '" . e($text) . "', '" . e($auth) . "', '" . max(0, (int) $parsed['date']) . "', '" . $now . "')");

    $item_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($item_id <= 0) {
        $existing = (int) db_value("SELECT id FROM ws_mail_items WHERE box_id = '" . $box_id . "' AND rfc_message_hash = '" . e($hash) . "'");

        return ($existing > 0)
            ? array_merge($result, array('status' => 'duplicate', 'item_id' => $existing))
            : array_merge($result, array('reason' => 'not_saved'));
    }

    $body = ws_mail_message_body($text);
    $opened = !$conversation;

    if ($conversation) {
        $conversation_id = (int) $conversation['id'];
        $card = ws_message((int) $conversation['message_id']);
        $parent_id = ($card && ((int) $card['channel_id'] === (int) $channel['id']) && ((int) $card['deleted_at'] === 0)) ? (int) $card['id'] : 0;
        $message_id = ws_mail_message_write($channel['id'], $parent_id, $item_id, $body, 0, '', $now);

        if ($message_id <= 0) {
            return ws_mail_ingest_unwind($result, $item_id, 0);
        }

        // A new mail opens a conversation that waited or was closed again.
        db("UPDATE ws_mail_conversations SET last_in_at = '" . $now . "', status = 'open', closed_at = 0, updated_at = '" . $now . "'
            WHERE id = '" . $conversation_id . "'");
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');
        pg_support_request_address_follow($conversation_id);

        if ($parent_id > 0) {
            ws_message_touch($parent_id);
        } else {
            db("UPDATE ws_mail_conversations SET message_id = '" . $message_id . "' WHERE id = '" . $conversation_id . "'");
            $parent_id = $message_id;
        }
    } else {
        // Only a sender the box's server vouched for is tied to a record; a
        // request a site form opened brings the customer the site knows
        // (support_forms.php), whose address it checked itself. People who
        // share the address are told apart by the sender's name.
        if (isset($options['tie']) && is_array($options['tie'])) {
            $contact_id = max(0, (int) ($options['tie']['contact_id'] ?? 0));
            $user_id = max(0, (int) ($options['tie']['user_id'] ?? 0));
        } else {
            list($contact_id, $user_id) = array_values(ws_mail_sender_records($auth, $from_email, $from_name));
        }

        $opened_row = db("INSERT INTO ws_mail_conversations (box_id, channel_id, subject, customer_email, customer_name, contact_id, user_id,
                status, first_in_at, last_in_at, created_at, updated_at)
            VALUES ('" . $box_id . "', '" . (int) $channel['id'] . "', '" . e($subject) . "', '" . e($from_email) . "', '" . e($from_name) . "',
                '" . $contact_id . "', '" . $user_id . "', 'open', '" . $now . "', '" . $now . "', '" . $now . "', '" . $now . "')");

        $conversation_id = $opened_row ? (int) mysqli_insert_id(db::$con) : 0;
        $message_id = ($conversation_id > 0) ? ws_mail_message_write($channel['id'], 0, $item_id, $body, 0, '', $now) : 0;

        if ($message_id <= 0) {
            return ws_mail_ingest_unwind($result, $item_id, $conversation_id);
        }

        $parent_id = $message_id;

        db("UPDATE ws_mail_conversations SET message_id = '" . $message_id . "' WHERE id = '" . $conversation_id . "'");

        if (isset($options['source']) && function_exists('ws_mail_source_set')) {
            ws_mail_source_set($conversation_id, (string) $options['source'], (int) ($options['source_id'] ?? 0));
        }

        // A known customer's channels hear of it.
        if (($contact_id > 0) || ($user_id > 0)) {
            ws_mail_customer_lines(array('channel_id' => (int) $channel['id'], 'subject' => $subject, 'contact_id' => $contact_id, 'user_id' => $user_id),
                ($from_name !== '') ? $from_name : $from_email);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_rules.php');

    // The box's incoming mail rules, for a conversation this mail opened:
    // the first that fits gives it to a person or closes it (mail_rules.php).
    $ruled = $opened
        ? ws_mail_rules_run($box, $conversation_id, $channel, $message_id, $from_email, $subject, $now)
        : '';

    // Each attachment is a message of its own under the card, carrying the
    // file the way an upload does; a picture the HTML shows names its file.
    $sorted = ws_mail_attachments_sort($parsed['attachments'], 'ws_upload_refused', ws_upload_max_bytes(), $html_kept ? pg_mail_html_cids($html) : array());
    $refused = $sorted['refused'];
    $files = array();

    foreach ($sorted['take'] as $attachment) {
        $inspected = ws_upload_inspect((string) $attachment['filename'], (string) $attachment['content']);
        $stored = $inspected['ok']
            ? ws_store_file_bytes($channel, $inspected['name'], $inspected['extension'], (string) $attachment['content'], (int) ($box['created_by'] ?? 0))
            : array('ok' => false);

        if (!$stored['ok']) {
            $refused[] = (string) $attachment['filename'];

            continue;
        }

        if (ws_mail_message_write($channel['id'], $parent_id, $item_id, '', $stored['file_id'], $stored['name'], $now) <= 0) {
            ws_upload_discard($stored['file_id']);
            $refused[] = (string) $attachment['filename'];

            continue;
        }

        $cid = $html_kept ? pg_mail_html_cid((string) ($attachment['content_id'] ?? '')) : '';

        if (($cid !== '') && !isset($files[$cid])) {
            $files[$cid] = (int) $stored['file_id'];
        }
    }

    $raw_path = ws_mail_eml_store(ws_mail_eml_path($box_id, $hash, $now), $raw);

    // An invitation's event, kept beside the mail (personal_plan_mail.php).
    // A calendar part read into the card is not named among the refused.
    $invitation_type = function_exists('ws_mail_invitation_keep') ? ws_mail_invitation_keep($item_id, $box_id, $parsed['attachments']) : '';
    $invitation_at = ($invitation_type !== '') ? array_search($invitation_type, $refused, true) : false;

    if ($invitation_at !== false) {
        array_splice($refused, $invitation_at, 1);
    }

    db("UPDATE ws_mail_items SET conversation_id = '" . $conversation_id . "', message_id = '" . (int) $message_id . "',
            raw_path = '" . e($raw_path) . "', refused_files = '" . e(implode("\n", array_slice($refused, 0, 100))) . "'
        WHERE id = '" . $item_id . "'");

    // A statement of its own: up to 1 MB that a failed write leaves out
    // without taking the mail's own columns with it.
    $html = $html_kept ? pg_mail_html_link_files($html, $files) : '';

    if ($html !== '') {
        db("UPDATE ws_mail_items SET body_html = '" . e($html) . "' WHERE id = '" . $item_id . "'");
    }

    // A conversation set aside with Remind me later comes back at once
    // (mail_remind.php).
    if (!$opened && function_exists('ws_mail_remind_new_mail')) {
        ws_mail_remind_new_mail($conversation_id, $now);
    }

    // Held by somebody who is gone, it goes back to nobody (gone_work.php).
    if (!$opened) {
        $conversation = ws_gone_mail_take_back($conversation, $box, $channel, $now);
    }

    // Whoever holds the conversation hears the customer wrote, or the people
    // of the box while nobody does (mail_notice.php).
    $answer_ok = ws_mail_auto_reply_allowed($parsed);

    ws_mail_notice_tell($conversation_id, $channel, $message_id, $opened, array('ruled' => $ruled, 'automatic' => !$answer_ok));

    // The scheduled actions and flows waiting for mail (watch.php). The
    // mail's text stays out: it is untrusted, and the card carries it.
    if (function_exists('ws_event')) {
        ws_event('workspace.mail.received', array(
            'id'              => $conversation_id,
            'conversation_id' => $conversation_id,
            'channel_id'      => (int) $channel['id'],
            'message_id'      => (int) $message_id,
            'box_id'          => $box_id,
            'new'             => $opened,
            'customer'        => ($from_name !== '') ? $from_name : $from_email,
            'customer_email'  => $from_email,
            'customer_phone'  => '',
            'subject'         => $subject,
            'transport'       => 'email',
            'verified'        => ($auth === 'pass'),
        ) + (!empty($options['address_held']) ? array('address_held' => true) : array()));
    }

    // Subscribers hear ids only: the mail's words stay on the site.
    pg_announce('workspace.mail.received', array(
        'conversation_id' => $conversation_id,
        'channel_id'      => (int) $channel['id'],
        'message_id'      => (int) $message_id,
        'box_id'          => $box_id,
        'new'             => $opened,
        'transport'       => 'email',
        'verified'        => ($auth === 'pass'),
    ));

    // A new conversation may get the box's automatic answer (mail_status.php),
    // unless a rule closed it; an ongoing one whose holder is away, their
    // away text (mail_away.php). Never a list's mail, another automatic
    // answer or an address nobody reads (RFC 3834), and never a mail read long
    // after it was written (ws_mail_auto_reply_late()).
    if (function_exists('ws_mail_auto_reply_late') && ws_mail_auto_reply_late($parsed, $now)) {
        $answer_ok = false;
    }

    if ($opened && ($ruled !== 'close') && $answer_ok && function_exists('ws_mail_auto_reply')) {
        ws_mail_auto_reply($box, $item_id);
    } elseif (!$opened && $answer_ok && function_exists('ws_mail_away_reply')) {
        ws_mail_away_reply($box, $item_id, $conversation);
    }

    // Pinegrap AI's suggestion on a new conversation, where the box switched
    // it on (mail_triage.php): made after the response, never here. It is a
    // message under the card, which nobody sees with the Workspace off.
    if (function_exists('ws_mail_triage_due') && ws_enabled() && ws_mail_triage_due($box, $opened, ws_mail_triage_ai_ready())) {
        ws_mail_triage_queue($conversation_id);
    }

    return array_merge($result, array(
        'status'          => 'stored',
        'item_id'         => $item_id,
        'conversation_id' => $conversation_id,
        'message_id'      => (int) $message_id,
    ));
}

/* ---------------------------------------------------------------------------
   The card in the channel (messages.php draws it)
   --------------------------------------------------------------------------- */

/**
 * The mails and conversations a page of messages names: one query each for
 * the whole page.
 *
 * @param array[] $rows ws_messages rows
 * @return array item id => ws_mail_items row, with a 'conversation' key (the
 *               ws_mail_conversations row or null), its box's
 *               first_reply_hours, support (ws_mail_box_is_support()) and
 *               transport (whatsapp for a WhatsApp conversation)
 */
function ws_mail_items_map($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if ((string) $row['sender_kind'] === 'mail') {
            $ids[(int) $row['sender_id']] = (int) $row['sender_id'];
        }
    }

    if (!$ids || !pg_schema_has('ws_mail_items')) {
        return array();
    }

    $items = array();
    $conversation_ids = array();

    foreach ((array) db_items("SELECT * FROM ws_mail_items WHERE id IN (" . implode(',', $ids) . ")") as $item) {
        $items[(int) $item['id']] = $item + array('conversation' => null);
        $conversation_ids[(int) $item['conversation_id']] = (int) $item['conversation_id'];
    }

    $conversation_ids = array_filter($conversation_ids);

    if ($conversation_ids) {
        $conversations = array();
        $box_ids = array();

        foreach ((array) db_items("SELECT * FROM ws_mail_conversations WHERE id IN (" . implode(',', $conversation_ids) . ")") as $conversation) {
            $conversations[(int) $conversation['id']] = $conversation;
            $box_ids[(int) $conversation['box_id']] = (int) $conversation['box_id'];
        }

        // Each box's first-response target, for the card's due word, and
        // whether it is a support box, for the card's state; the row
        // itself for whether it can send an answer.
        $hours = array();
        $support = array();
        $transports = array();
        $boxes = array();

        foreach ((array) db_items("SELECT id, settings, transport, enabled, address, reply_via FROM ws_mail_boxes WHERE id IN (" . implode(',', array_merge(array(0), $box_ids)) . ")") as $box) {
            $boxes[(int) $box['id']] = $box;
            $hours[(int) $box['id']] = function_exists('ws_mail_first_reply_hours') ? ws_mail_first_reply_hours($box) : 0;
            $support[(int) $box['id']] = !function_exists('ws_mail_box_is_support') || ws_mail_box_is_support($box);
            $transports[(int) $box['id']] = (string) $box['transport'];
        }

        // The writer of each answered conversation's newest answer, for the
        // card's "Answered · who · time".
        $answered = array();

        foreach ($conversations as $conversation) {
            if ((int) $conversation['last_out_at'] > (int) $conversation['last_in_at']) {
                $answered[] = (int) $conversation['id'];
            }
        }

        $outs = ws_mail_answer_outs($answered);
        $left = array();
        $writers = array();

        foreach ($outs as $conversation_id => $mails) {
            $left[$conversation_id] = ws_mail_card_answer_left($mails, (int) $conversations[$conversation_id]['last_in_at']);

            foreach ($mails as $mail) {
                // A mail that did not leave answered nobody.
                if (((int) $mail['user_id'] > 0) && !ws_mail_refused($mail) && function_exists('ws_person_name')) {
                    $writers[$conversation_id] = ws_person_name((int) $mail['user_id']);
                    break;
                }
            }
        }

        foreach ($items as $id => $item) {
            $conversation = $conversations[(int) $item['conversation_id']] ?? null;
            $items[$id]['conversation'] = $conversation;
            $items[$id]['answer_left'] = $conversation ? ($left[(int) $conversation['id']] ?? true) : true;
            $items[$id]['answered_by'] = $conversation ? (string) ($writers[(int) $conversation['id']] ?? '') : '';
            $items[$id]['first_reply_hours'] = $conversation ? (int) ($hours[(int) $conversation['box_id']] ?? 0) : 0;

            // The target of the conversation's priority (mail_priority.php).
            if ($conversation && function_exists('ws_mail_priority_reply_hours') && isset($boxes[(int) $conversation['box_id']])) {
                $items[$id]['first_reply_hours'] = ws_mail_priority_reply_hours($items[$id]['first_reply_hours'], ws_mail_priority_hours($boxes[(int) $conversation['box_id']]), $conversation);
            }
            $items[$id]['support'] = $conversation ? ($support[(int) $conversation['box_id']] ?? true) : true;
            $items[$id]['transport'] = $conversation ? ($transports[(int) $conversation['box_id']] ?? 'imap') : 'imap';
            $items[$id]['reply_off'] = $conversation ? ws_mail_reply_off(
                $boxes[(int) $conversation['box_id']] ?? null, (string) $conversation['customer_email'], ws_mail_reply_site_domain()) : '';
        }
    }

    return $items;
}

/**
 * Who a mail's message is drawn under: the sender as the mail names them,
 * with letters for a picture, like a guest of a room; an answer the team
 * sent, under its writer.
 *
 * @param array|null $item   ws_mail_items row
 * @param array|null $people ws_people() already read for the page, or null
 * @return array
 */
function ws_mail_sender($item, $people = null)
{
    // An answer the team sent: its writer, from the mailbox's address.
    if (is_array($item) && ((string) ($item['direction'] ?? 'in') === 'out') && ((int) $item['user_id'] > 0)
        && (isset($people[(int) $item['user_id']]) || function_exists('ws_people'))) {
        $people = isset($people[(int) $item['user_id']]) ? $people : ws_people(array((int) $item['user_id']));

        if (isset($people[(int) $item['user_id']])) {
            return array_merge($people[(int) $item['user_id']], array('title' => (string) $item['from_email'], 'mail' => true));
        }
    }

    $email = is_array($item) ? (string) $item['from_email'] : '';
    $name = (is_array($item) && (trim((string) $item['from_name']) !== '')) ? (string) $item['from_name'] : (($email !== '') ? $email : lang('E-mail'));
    $seed = 'mail' . md5(strtolower($email));

    return array(
        'id'          => 0,
        'name'        => $name,
        'username'    => '',
        'role'        => 3,
        'title'       => $email,
        'avatar'      => function_exists('pg_initials_avatar_url') ? pg_initials_avatar_url(pg_initials($name, ''), 'contact', $seed) : '',
        'avatar_kind' => 'contact',
        'presence'    => 'offline',
        'mail'        => true,
    ) + (function_exists('pg_avatar_letters') ? pg_avatar_letters(pg_initials($name, ''), $seed) : array());
}

/**
 * The first lines of a mail's text as its card shows them: at most 8 lines
 * or 600 characters, cut on a word, with a mark when something was left
 * out; runs of empty lines read as one break. The whole mail is read in
 * Communication › Incoming e-mail. Pure.
 *
 * @param string $text
 * @param int    $lines
 * @param int    $chars
 * @return string
 */
function ws_mail_card_excerpt($text, $lines = 8, $chars = 600)
{
    $text = trim(preg_replace("/\n{2,}/", "\n", str_replace(array("\r\n", "\r"), "\n", (string) $text)));
    $parts = explode("\n", $text);
    $cut = false;

    if (count($parts) > $lines) {
        $text = implode("\n", array_slice($parts, 0, $lines));
        $cut = true;
    }

    if (mb_strlen($text) > $chars) {
        $short = mb_substr($text, 0, $chars);
        $space = max((int) mb_strrpos($short, ' '), (int) mb_strrpos($short, "\n"));
        $text = ($space > 0) ? mb_substr($short, 0, $space) : $short;
        $cut = true;
    }

    return $cut ? rtrim($text) . '…' : $text;
}

/**
 * Whether a written mail or message did not leave. A WhatsApp or SMS answer
 * whose outcome nobody knows is failed too, but keeps in sent_at when it may
 * have left (pg_whatsapp_reply_outcome_change()); that is no refusal. Pure.
 *
 * @param array $item ws_mail_items row, no draft
 * @return bool
 */
function ws_mail_refused($item)
{
    return ((string) ($item['send_state'] ?? '') === 'failed') && ((int) ($item['sent_at'] ?? 0) <= 0);
}

/**
 * ws_mail_refused() of ws_mail_items in SQL. Pure.
 *
 * @return string
 */
function ws_mail_refused_sql()
{
    return "(send_state = 'failed' AND sent_at = 0)";
}

/**
 * The outgoing mails of some conversations, newest first and without the
 * drafts, for ws_mail_card_answer_left().
 *
 * @param int[] $conversation_ids
 * @return array conversation id => rows (conversation_id, user_id, created_at, send_state, sent_at)
 */
function ws_mail_answer_outs($conversation_ids)
{
    $ids = array_filter(array_map('intval', (array) $conversation_ids));
    $outs = array();

    if (!$ids) {
        return $outs;
    }

    foreach ((array) db_items("SELECT conversation_id, user_id, created_at" . (ws_mail_send_ready() ? ', send_state, sent_at' : '') . " FROM ws_mail_items
        WHERE conversation_id IN (" . implode(',', $ids) . ") AND direction = 'out'
            AND " . ws_mail_drafts_excluded_sql() . "
        ORDER BY id DESC") as $out) {
        $outs[(int) $out['conversation_id']][] = $out;
    }

    return $outs;
}

/**
 * Whether anything reached the customer after their newest mail, for the
 * card's "Answered" and the assistant's answered. An older conversation may
 * still hold the last_out_at of a mail that could not leave, so the times
 * alone say nothing about it. Only a mail known to have failed takes the
 * mark away: rows no longer kept do not. Pure.
 *
 * @param array[] $outs       the conversation's outgoing ws_mail_items rows, no drafts
 * @param int     $last_in_at the customer's newest mail, 0 for none
 * @return bool
 */
function ws_mail_card_answer_left($outs, $last_in_at)
{
    $failed = false;

    foreach ((array) $outs as $out) {
        if (max((int) ($out['created_at'] ?? 0), (int) ($out['sent_at'] ?? 0)) <= (int) $last_in_at) {
            continue;
        }

        if (ws_mail_refused($out)) {
            $failed = true;
        } elseif (((int) ($out['user_id'] ?? 0) > 0) || ((string) ($out['send_state'] ?? '') === 'external')) {
            return true;
        }
    }

    return !$failed;
}

/**
 * "Answered · who · time" under a conversation's card, once its newest
 * answer is later than its newest mail (no column of its own: the
 * conversation's last_out_at against its last_in_at). Pure but for the time
 * label.
 *
 * @param array  $conversation ws_mail_conversations row
 * @param string $who          the newest answer's writer, '' when unknown
 * @return string HTML, '' when not answered
 */
function ws_mail_card_answered_html($conversation, $who)
{
    $out = (int) ($conversation['last_out_at'] ?? 0);

    if ($out <= (int) ($conversation['last_in_at'] ?? 0)) {
        return '';
    }

    $when = function_exists('ws_time_label') ? ws_time_label($out) : pg_short_time_text($out);
    $parts = array_filter(array(lang('Answered'), (string) $who, $when), 'strlen');

    // Look A's status pill (the owner's rule for new parts inside a channel).
    return '<div class="ws-mail-card-answered mt-1"><span class="pg-pill pg-tone-teal">' . h(implode(' · ', $parts)) . '</span></div>';
}

/**
 * What a mail's message shows: whether the sender was verified, the address,
 * the subject on the conversation's card, the text's first lines as plain
 * text (never as HTML or Workspace markup), and on the card "Answered · who
 * · time" and an "Open e-mail" link to the conversation in Communication ›
 * Incoming e-mail, where the whole mail and its files are read. A message
 * that only carries an attachment shows nothing of its own. A reply's quote
 * of the card (plain() in workspace.js) leaves out the quiet line
 * (.ws-mail-card-head), the warning line, the mark and the link.
 *
 * @param array      $row  ws_messages row
 * @param array|null $item ws_mail_items_map() entry
 * @return string HTML
 */
function ws_mail_card_html($row, $item)
{
    if (!is_array($item)) {
        // The card a retention rule left names no mail (privacy_mail_conversations.php).
        return '<p class="fg-secondary">' . h((isset($row['sender_id']) && ((int) $row['sender_id'] === 0))
            ? lang('The conversation with this customer was deleted by a retention rule.')
            : lang('This e-mail is no longer available.')) . '</p>';
    }

    if (((int) $row['file_id'] > 0) && (trim((string) $row['body']) === '')) {
        return '';
    }

    // A forward of this mail: whom it went to and its own card (mail_forward.php).
    if (function_exists('ws_mail_forward_is_line') && ws_mail_forward_is_line($row, $item)) {
        return ws_mail_forward_line_html($item);
    }

    // A delivery failure of an answer: whom it did not reach and the
    // receiving server's words.
    if (ws_mail_item_is_bounce($item)) {
        return '<div class="ws-mail-card ws-card">'
            . '<div class="ws-mail-card-head small fg-secondary mb-1"><span class="badge theme-danger"><i class="bi bi-envelope-x me-1" aria-hidden="true"></i>' . h(lang('Not delivered')) . '</span>'
            . ' <span class="ms-1">' . h(lang(array('string' => 'To {var:1}', 'vars' => (string) $item['to_list']))) . '</span></div>'
            . '<div>' . h(lang('The answer did not reach the customer; the receiving server said:')) . '</div>'
            . '<div class="small font-monospace mt-1">' . nl2br(h(((string) $item['body_text'] !== '') ? (string) $item['body_text'] : lang('No reason was given.')), false) . '</div>'
            . '</div>';
    }

    $conversation = $item['conversation'];
    $card = is_array($conversation) && ((int) $conversation['message_id'] === (int) $row['id']);
    $out = ((string) ($item['direction'] ?? 'in') === 'out');
    // A customer's WhatsApp message or SMS: the service vouches for the
    // number it came from.
    $phone = !$out && function_exists('ws_mail_item_is_phone') && ws_mail_item_is_phone($item);
    $sms = $phone && ((string) ($item['transport'] ?? '') === 'sms');
    // The card's head: a tile in the e-mail's tone whose sign names the
    // kind, the subject on the conversation's card, then a quiet line with
    // the address (an answer: whom it went to), the kind's word where it is
    // not a plain e-mail, and the status. "Sender not verified" is a line of
    // its own under it; nothing goes into the message's head.
    $kind = '';
    $sign = 'bi-envelope';
    $warn = '';

    if ($sms) {
        $sign = 'bi-chat-dots';
        $kind = '<span>' . h(lang('SMS')) . '</span>';
    } elseif ($phone) {
        $sign = 'bi-whatsapp';
        $kind = '<span>' . h(lang('WhatsApp')) . '</span>';
    } elseif ($out && function_exists('ws_mail_item_is_auto_reply') && ws_mail_item_is_auto_reply($item)) {
        $sign = 'bi-robot';
        $kind = '<span>' . h(lang('Automatic answer')) . '</span>';
    } elseif ($out) {
        $sign = 'bi-envelope-arrow-up';
        $kind = '<span class="ws-mail-card-sent">' . ws_mail_send_badge_html($item) . '</span>';
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_missed.php');
        $warn = ws_mail_missed_line_html($item);
    } elseif ((string) $item['auth'] !== 'pass') {
        $warn = '<div class="ws-card-warn"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>' . h(lang('Sender not verified')) . '</div>';
    }

    $html = '<div class="ws-mail-card ws-card' . ($card ? ' ws-mail-card-conversation' : '') . '">'
        . '<div class="ws-card-head"><span class="ws-card-tile"><i class="bi ' . $sign . '" aria-hidden="true"></i></span><div class="ws-card-heading">';

    if ($card && ((string) $item['subject'] !== '')) {
        $html .= '<div class="ws-card-title ws-mail-card-subject">' . h((string) $item['subject']) . '</div>';
    }

    $html .= '<div class="ws-card-sub ws-mail-card-head"><span class="ws-mail-card-from">'
        . h($out ? lang(array('string' => 'To {var:1}', 'vars' => (string) $item['to_list'])) : (string) $item['from_email']) . '</span>' . $kind
        . (($card && ($item['support'] ?? true) && function_exists('ws_mail_status_html'))
            ? ws_mail_status_html($conversation, ((int) ($conversation['assignee_id'] ?? 0) > 0) ? ws_person_name((int) $conversation['assignee_id']) : '',
                (int) ($item['first_reply_hours'] ?? 0), time())
            : '')
        . '</div>' . $warn . '</div></div>';

    // A customer's mail shows its first lines, on the conversation's card
    // two of them (the whole mail is read behind Open e-mail); the team's
    // own answer stays whole.
    $html .= '<div class="ws-mail-card-text' . (($card && !$out) ? ' ws-mail-card-clamp' : '') . '">'
        . nl2br(h($out ? (string) $row['body'] : ws_mail_card_excerpt((string) $row['body'])), false) . '</div>';

    // An invitation's card; the script puts each reader's buttons in it
    // (message field mail_invite_tools, personal_plan_mail.php).
    if (!$out && function_exists('ws_mail_invitation_card_html') && ((int) ($item['message_id'] ?? 0) === (int) $row['id'])) {
        $html .= ws_mail_invitation_card_html($item, null);
    }

    if ($card) {
        $base = (defined('OUTPUT_PATH') && defined('OUTPUT_SOFTWARE_DIRECTORY')) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' : '';

        $html .= (($item['answer_left'] ?? true) ? ws_mail_card_answered_html($conversation, (string) ($item['answered_by'] ?? '')) : '')
            . '<div class="ws-mail-card-open mt-2"><a class="pg-button pg-button-ghost pg-button-sm" href="' . h(ws_mail_room_url($base, (int) $conversation['id'])) . '">'
            . '<i class="bi bi-envelope-open me-1" aria-hidden="true"></i>' . h(lang('Open e-mail')) . '</a></div>';
    }

    return $html . '</div>';
}
