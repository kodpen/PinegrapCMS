<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: sending an e-mail from a mailbox through the mail queue. A sent
 * mail is a conversation with its card in a channel of the mailbox, so the
 * channel's readers see it. The mail is built as an answer is (the box's
 * route, a Message-ID of the conversation, the subject tag, the site's mark)
 * and handed to the queue with an outcome handler, which marks the outgoing
 * item sent or failed. A mail that could not leave reads "Not sent", tells
 * its writer and can be sent again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/** The most mails a person sends from the Workspace in an hour. */
define('WS_MAIL_SEND_HOURLY', 30);

/** The most addresses of one mail, To, Cc and Bcc together. */
define('WS_MAIL_SEND_ADDRESSES', 20);

/** The most files of one mail. */
define('WS_MAIL_SEND_FILES', 10);

/** The most bytes of one mail's files together. */
define('WS_MAIL_SEND_FILES_BYTES', 20971520);

/** The queue's handler name of a Workspace mail (pg_mail_outcome_handlers()). */
define('WS_MAIL_SEND_HANDLER', 'workspace_mail');

/** The most recipient domains looked up in DNS before one mail leaves. */
define('WS_MAIL_DOMAIN_LOOKUPS', 5);

/**
 * The addresses of a To, Cc or Bcc field: a list, or text with commas,
 * semicolons or spaces between them; lower case, each once. An entry
 * copied from a mail program, "Name <address>" or "\"Last, First\"
 * <address>", gives the address in its brackets; the name is dropped. Pure.
 *
 * @param mixed $value
 * @return string[]
 */
function ws_mail_send_addresses($value)
{
    $out = array();

    foreach ((is_array($value) ? $value : array($value)) as $part) {
        // A quoted name may hold a comma or a space; it is never an address.
        $text = (string) preg_replace('/"[^"]*"/', ' ', is_scalar($part) ? (string) $part : '');

        foreach (preg_split('/[,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            $words = preg_match_all('/<([^<>]*)>/', $entry, $match) ? $match[1] : preg_split('/\s+/', $entry, -1, PREG_SPLIT_NO_EMPTY);

            foreach ($words as $word) {
                $address = strtolower(pg_email_one_spelling(trim((string) $word, " \t\r\n<>\"'")));

                if (($address !== '') && !in_array($address, $out, true)) {
                    $out[] = $address;
                }
            }
        }
    }

    return $out;
}

/**
 * What a mail asks to send, checked without the database: the addresses
 * (at least one To, every one valid, WS_MAIL_SEND_ADDRESSES together), the
 * subject, the text (1 to WS_MAIL_REPLY_MAX characters) and the files (the
 * channel's upload rules, WS_MAIL_SEND_FILES and WS_MAIL_SEND_FILES_BYTES).
 *
 * An HTML body, when given, goes through the allowlist cleaner
 * (pg_mail_html_clean()) and is kept beside the text, which stays the plain
 * part that search, the card and the quote read; HTML the cleaner refuses
 * (over its size) refuses the mail rather than sending it bare.
 *
 * @param array $mail to, cc, bcc, subject, text, html (optional), files (each name and bytes)
 * @return array ok, error, detail, to, cc, bcc, subject, text, html ('' for none), files (name, extension, bytes)
 */
function ws_mail_send_input($mail)
{
    $mail = is_array($mail) ? $mail : array();
    $out = array('ok' => false, 'error' => '', 'detail' => '', 'to' => array(), 'cc' => array(), 'bcc' => array(),
        'subject' => '', 'text' => '', 'html' => '', 'files' => array());
    $refuse = function ($error, $detail = '') use ($out) {
        return array_merge($out, array('error' => $error, 'detail' => (string) $detail));
    };

    $to = ws_mail_send_addresses($mail['to'] ?? '');
    // An address given twice is sent once, in its first field.
    $cc = array_values(array_diff(ws_mail_send_addresses($mail['cc'] ?? ''), $to));
    $bcc = array_values(array_diff(ws_mail_send_addresses($mail['bcc'] ?? ''), $to, $cc));

    if (!$to) {
        return $refuse('no_to');
    }

    if ((count($to) + count($cc) + count($bcc)) > WS_MAIL_SEND_ADDRESSES) {
        return $refuse('too_many');
    }

    foreach (array_merge($to, $cc, $bcc) as $address) {
        if (!filter_var($address, FILTER_VALIDATE_EMAIL) || (mb_strlen($address) > 254)) {
            return $refuse('bad_address', $address);
        }
    }

    $subject = trim(preg_replace('/\s+/u', ' ', (string) (is_scalar($mail['subject'] ?? '') ? ($mail['subject'] ?? '') : '')));

    if ($subject === '') {
        return $refuse('no_subject');
    }

    $text = trim(str_replace(array("\r\n", "\r"), "\n", (string) (is_scalar($mail['text'] ?? '') ? ($mail['text'] ?? '') : '')));

    if ($text === '') {
        return $refuse('empty');
    }

    if (mb_strlen($text) > WS_MAIL_REPLY_MAX) {
        return $refuse('too_long');
    }

    $html = (isset($mail['html']) && is_string($mail['html'])) ? trim($mail['html']) : '';

    if ($html !== '') {
        $html = function_exists('pg_mail_html_clean') ? pg_mail_html_clean($html) : '';

        if ($html === '') {
            return $refuse('too_long');
        }
    }

    $files = array_values(array_filter((array) ($mail['files'] ?? array()), 'is_array'));

    if (count($files) > WS_MAIL_SEND_FILES) {
        return $refuse('too_many_files');
    }

    $total = 0;
    $taken = array();

    foreach ($files as $file) {
        $name = (string) ($file['name'] ?? '');
        $bytes = isset($file['bytes']) && is_string($file['bytes']) ? $file['bytes'] : false;
        $inspected = ws_upload_inspect($name, $bytes);

        if (!$inspected['ok']) {
            return $refuse('file_refused', $name . ': ' . $inspected['error']);
        }

        $total += strlen((string) $bytes);

        if ($total > WS_MAIL_SEND_FILES_BYTES) {
            return $refuse('files_too_large');
        }

        $taken[] = array('name' => $inspected['name'], 'extension' => $inspected['extension'], 'bytes' => (string) $bytes);
    }

    return array_merge($out, array('ok' => true, 'to' => $to, 'cc' => $cc, 'bcc' => $bcc,
        'subject' => mb_substr($subject, 0, 200), 'text' => $text, 'html' => $html, 'files' => $taken));
}

/**
 * The limits that need the site's records: an address on the bounce list
 * is refused by name (the queue gates only To), and a person sends at most
 * WS_MAIL_SEND_HOURLY mails an hour.
 *
 * @param string[] $addresses To, Cc and Bcc
 * @param callable $blocked   address => bool (pg_mail_address_blocked())
 * @param int      $sent_last_hour the person's outgoing mails of the last hour
 * @return array ok, error, detail
 */
function ws_mail_send_limits($addresses, $blocked, $sent_last_hour)
{
    if ((int) $sent_last_hour >= WS_MAIL_SEND_HOURLY) {
        return array('ok' => false, 'error' => 'hourly', 'detail' => '');
    }

    foreach ((array) $addresses as $address) {
        if (call_user_func($blocked, (string) $address)) {
            return array('ok' => false, 'error' => 'blocked', 'detail' => (string) $address);
        }
    }

    return array('ok' => true, 'error' => '', 'detail' => '');
}

/**
 * How many mails this person sent from the Workspace in the last hour: new
 * mails and answers they wrote.
 *
 * @param int $user_id
 * @param int $now
 * @return int
 */
function ws_mail_send_last_hour($user_id, $now)
{
    // A draft kept on the server was not sent (mail_drafts.php).
    return (int) db_value("SELECT COUNT(*) FROM ws_mail_items
        WHERE direction = 'out' AND send_state <> 'draft' AND user_id = '" . (int) $user_id . "' AND created_at > '" . ((int) $now - 3600) . "'");
}

/**
 * The mailboxes this person may send from, each with the channels its mail
 * may be kept in: an open box with a working route (ws_mail_reply_route()),
 * whose own channel or a channel one of its routes writes to the person may
 * post in; a box kept in no channel for the people of its room
 * (ws_mail_can_answer()). Team accounts only.
 *
 * @param array $viewer
 * @return array[] box, route, channels (ws_channels rows)
 */
function ws_mail_send_boxes($viewer)
{
    if (empty($viewer['member']) || !function_exists('ws_mail_ready') || !ws_mail_ready()) {
        return array();
    }

    $out = array();
    $site_domain = ws_mail_reply_site_domain();

    foreach ((array) db_items("SELECT * FROM ws_mail_boxes WHERE enabled = 1 ORDER BY name, id") as $box) {
        $route = ws_mail_reply_route($box, $site_domain);

        if (!$route['ok']) {
            continue;
        }

        $channel_ids = array((int) $box['channel_id']);

        foreach (ws_mail_routes($box) as $mail_route) {
            $channel_ids[] = (int) $mail_route['channel_id'];
        }

        $channels = array();

        foreach (array_unique(array_filter($channel_ids)) as $channel_id) {
            $channel = ws_channel($channel_id);

            if ($channel && ws_mail_can_answer($viewer, $channel)) {
                $channels[] = $channel;
            }
        }

        if ($channels) {
            $out[] = array('box' => $box, 'route' => $route, 'channels' => $channels);
        }
    }

    return $out;
}

/**
 * The mailboxes an application may send from for this person: theirs
 * (ws_mail_send_boxes()), held to the channels the reader of this call
 * reaches. A new mail's draft and the API's list of mailboxes both ask it.
 *
 * @param array         $viewer
 * @param callable|null $reached channel row => bool, the application's own reach
 * @return array[] as ws_mail_send_boxes()
 */
function ws_mail_send_boxes_within($viewer, $reached = null)
{
    return ws_mail_send_boxes_reached(ws_mail_send_boxes($viewer), function ($channel) use ($viewer, $reached) {
        return ws_can_read_channel($viewer, $channel) && (($reached === null) || call_user_func($reached, $channel));
    });
}

/**
 * The mailboxes of which at least one channel is reached. Pure.
 *
 * @param array[]  $entries ws_mail_send_boxes()
 * @param callable $reached channel row => bool
 * @return array[]
 */
function ws_mail_send_boxes_reached($entries, $reached)
{
    return array_values(array_filter((array) $entries, function ($entry) use ($reached) {
        return (bool) array_filter((array) $entry['channels'], $reached);
    }));
}

/**
 * Which of three things is wrong when a mailbox cannot be sent from. Pure.
 *
 * @param int $site how many mailboxes the site has
 * @param int $own  how many of them the person may send from
 * @return string site_none | own_none | not_own
 */
function ws_mail_box_refused($site, $own)
{
    if ((int) $own > 0) {
        return 'not_own';
    }

    return ((int) $site > 0) ? 'own_none' : 'site_none';
}

/**
 * ws_mail_box_refused() for this person. A WhatsApp or SMS line is no
 * mailbox here: no new e-mail leaves from one.
 *
 * @param array   $viewer
 * @param array[] $entries the mailboxes they may send from
 * @return string
 */
function ws_mail_box_refused_for($viewer, $entries)
{
    $site = 0;

    foreach ($entries ? array() : (array) db_items("SELECT * FROM ws_mail_boxes") as $box) {
        $site += ws_mail_box_is_phone($box) ? 0 : 1;
    }

    return ws_mail_box_refused($site, count($entries));
}

/**
 * The words of ws_mail_box_refused(). Where a mailbox is added is named only
 * to those who may open that screen.
 *
 * @param string $case
 * @param bool   $settings whether they hold the Workspace settings right
 * @return string
 */
function ws_mail_box_refused_text($case, $settings)
{
    if ($case === 'site_none') {
        return $settings
            ? lang('This site has no mailbox yet; add one in Site Settings › E-mail › Mailboxes.')
            : lang('This site has no mailbox yet; an administrator can add one.');
    }

    return ($case === 'own_none') ? lang('There is no mailbox you may send from.') : lang('You cannot send from this mailbox.');
}

/**
 * Whether this person may send this mail: everything is checked before
 * anything is written. Reads the box, the channel, the bounce list and the
 * person's last hour; sends nothing.
 *
 * An answer names its conversation (conversation_id) instead of a box and a
 * channel: it leaves from the conversation's mailbox, is kept in its
 * channel, goes to its customer with the conversation's subject, and only
 * those who may write in that channel may send it (ws_mail_reply_target()).
 *
 * @param array $viewer
 * @param array $mail box_id, channel_id, to, cc, bcc, subject, text, files (each name and bytes); or conversation_id, cc, bcc, text, files
 * @return array ok, error, detail, box, route, channel, input (ws_mail_send_input()), conversation and answered (an answer's, else null)
 */
function ws_mail_send_check($viewer, $mail)
{
    $out = array('ok' => false, 'error' => '', 'detail' => '', 'box' => null, 'route' => null, 'channel' => null, 'input' => null,
        'conversation' => null, 'answered' => null);

    if (!ws_mail_send_ready()) {
        return array_merge($out, array('error' => 'not_ready'));
    }

    $conversation = null;
    $answered = null;

    if ((int) ($mail['conversation_id'] ?? 0) > 0) {
        $target = ws_mail_reply_target($viewer, (int) $mail['conversation_id']);

        if (!$target['ok']) {
            // The conversation's own mailbox is off: not "you cannot send from it".
            return array_merge($out, array('error' => ($target['error'] === 'no_box') ? 'box_off' : $target['error']));
        }

        $conversation = $target['conversation'];
        $answered = ws_mail_reply_answered((int) $conversation['id']);
        $found = array('box' => $target['box'], 'route' => $target['route']);
        $channel = $target['channel'];
        $mail['to'] = (string) $conversation['customer_email'];
        $mail['subject'] = ws_mail_reply_subject($answered ? (string) $answered['subject'] : (string) $conversation['subject'], (int) $conversation['id']);
    } else {
        $box_id = (int) ($mail['box_id'] ?? 0);
        $channel_id = (int) ($mail['channel_id'] ?? 0);
        $found = null;
        $entries = ws_mail_send_boxes($viewer);

        foreach ($entries as $entry) {
            if ((int) $entry['box']['id'] === $box_id) {
                $found = $entry;
            }
        }

        if (!$found) {
            return array_merge($out, array('error' => 'no_box',
                'detail' => ws_mail_box_refused_text(ws_mail_box_refused_for($viewer, $entries), !empty($viewer['settings']))));
        }

        $channel = null;

        foreach ($found['channels'] as $candidate) {
            if ((int) $candidate['id'] === $channel_id) {
                $channel = $candidate;
            }
        }

        if (!$channel) {
            return array_merge($out, array('error' => 'no_access'));
        }
    }

    $input = ws_mail_send_input($mail);

    if (!$input['ok']) {
        return array_merge($out, array('error' => $input['error'], 'detail' => $input['detail']));
    }

    $limits = ws_mail_send_limits(array_merge($input['to'], $input['cc'], $input['bcc']), 'pg_mail_address_blocked',
        ws_mail_send_last_hour((int) $viewer['id'], time()));

    if (!$limits['ok']) {
        return array_merge($out, array('error' => $limits['error'], 'detail' => $limits['detail']));
    }

    // A domain that does not exist is a warning, not a refusal: the same
    // send with send_anyway goes out. An answer's To is the customer's own
    // address, so only the Cc and Bcc a person added are looked up.
    if (empty($mail['send_anyway'])) {
        $typed = $conversation ? array_merge($input['cc'], $input['bcc']) : array_merge($input['to'], $input['cc'], $input['bcc']);
        $own = (string) substr((string) strrchr((string) $found['box']['address'], '@'), 1);
        $unknown = ws_mail_domain_warning($typed, $own, 'ws_mail_domain_exists');

        if ($unknown) {
            return array_merge($out, array('error' => 'unknown_domain', 'detail' => ws_mail_domain_warning_text($unknown), 'domains' => $unknown));
        }
    }

    return array('ok' => true, 'error' => '', 'detail' => '', 'box' => $found['box'], 'route' => $found['route'], 'channel' => $channel, 'input' => $input,
        'conversation' => $conversation, 'answered' => $answered);
}

/**
 * The recipient domains that do not exist, each with a near spelling of
 * the sending mailbox's own domain when one is within two letters. Pure:
 * the DNS lookup is given. Each domain is looked up once, at most
 * WS_MAIL_DOMAIN_LOOKUPS of them in their first order; the rest go
 * unchecked. Only an answered "nothing" counts: a lookup that cannot tell
 * (null) warns of nothing.
 *
 * @param string[] $addresses  the addresses a person typed
 * @param string   $own_domain the domain of the mailbox it is sent from
 * @param callable $lookup     domain => true (exists), false (does not), null (cannot tell)
 * @return array[] each domain and suggest ('' without a near spelling)
 */
function ws_mail_domain_warning($addresses, $own_domain, $lookup)
{
    $domains = array();

    foreach ((array) $addresses as $address) {
        $at = strrpos((string) $address, '@');
        $domain = ($at === false) ? '' : strtolower(rtrim(substr((string) $address, $at + 1), '.'));

        // An address literal ([192.0.2.1]) or a dotless host is not a domain to look up.
        if (($domain === '') || ($domain[0] === '[') || (strpos($domain, '.') === false) || in_array($domain, $domains, true)) {
            continue;
        }

        $domains[] = $domain;

        if (count($domains) >= WS_MAIL_DOMAIN_LOOKUPS) {
            break;
        }
    }

    $own = strtolower(trim((string) $own_domain));
    $out = array();

    foreach ($domains as $domain) {
        if (call_user_func($lookup, $domain) !== false) {
            continue;
        }

        $near = ($own !== '') && ($own !== $domain) && (levenshtein($domain, $own) <= 2);
        $out[] = array('domain' => $domain, 'suggest' => $near ? $own : '');
    }

    return $out;
}

/**
 * Whether a domain exists for mail: true when it has an MX, A or AAAA
 * record; false when the resolver answers and it has none; null when the
 * lookup cannot tell (no dns_get_record(), a failed query, or a resolver
 * that does not know the domain's top level, as some hosts answer every
 * query with an empty list).
 *
 * @param string $domain
 * @return bool|null
 */
function ws_mail_domain_exists($domain)
{
    if (!function_exists('dns_get_record')) {
        return null;
    }

    foreach (array(DNS_MX, DNS_A, DNS_AAAA) as $type) {
        $answer = @dns_get_record($domain, $type);

        if ($answer === false) {
            return null;
        }

        if (is_array($answer) && $answer) {
            return true;
        }
    }

    $top = substr((string) strrchr($domain, '.'), 1);
    $known = ($top !== '') ? @dns_get_record($top, DNS_NS) : false;

    return (is_array($known) && $known) ? false : null;
}

/**
 * The words of the unknown-domain warning: one sentence a domain, "Did you
 * mean …?" where a near spelling is known.
 *
 * @param array[] $found ws_mail_domain_warning()
 * @return string
 */
function ws_mail_domain_warning_text($found)
{
    $lines = array();

    foreach ((array) $found as $entry) {
        $line = lang(array('string' => 'The domain {var:1} does not exist, so an e-mail to it will not arrive.', 'vars' => (string) $entry['domain']));

        if ((string) $entry['suggest'] !== '') {
            $line .= ' ' . lang(array('string' => 'Did you mean {var:1}?', 'vars' => (string) $entry['suggest']));
        }

        $lines[] = $line;
    }

    return implode(' ', $lines);
}

/**
 * The field of the New e-mail form a refusal is about, so the drawer can
 * mark it: the address field holding a bad or refused address (detail),
 * To for a missing one or too many, else subject or text; '' when no field
 * is at fault. Pure.
 *
 * @param string $error ws_mail_send_input() / ws_mail_send() error
 * @param string $detail the address the refusal names, if any
 * @param array $mail to, cc, bcc as the form sent them
 * @return string to, cc, bcc, subject, text or ''
 */
function ws_mail_send_error_field($error, $detail = '', $mail = array())
{
    $error = (string) $error;

    if (in_array($error, array('bad_address', 'blocked'), true)) {
        $detail = strtolower(trim((string) $detail));

        foreach (array('to', 'cc', 'bcc') as $field) {
            if (($detail !== '') && in_array($detail, ws_mail_send_addresses($mail[$field] ?? ''), true)) {
                return $field;
            }
        }

        return 'to';
    }

    $fields = array('no_to' => 'to', 'too_many' => 'to', 'no_subject' => 'subject', 'empty' => 'text', 'too_long' => 'text');

    return $fields[$error] ?? '';
}

/**
 * Words for a reason a mail is not sent.
 *
 * @param string $error
 * @param string $detail the address or file it is about, the server's words,
 *                       which of three things is wrong with the mailbox
 * @return string
 */
function ws_mail_send_error_text($error, $detail = '')
{
    $detail = (string) $detail;
    $texts = array(
        'not_ready'       => lang('The database has not been upgraded yet.'),
        'no_box'          => ($detail !== '') ? $detail : lang('You cannot send from this mailbox.'),
        'no_access'       => lang('You cannot write in this channel.'),
        'no_to'           => lang('Enter at least one address under To.'),
        'too_many'        => lang(array('string' => 'An e-mail goes to at most {var:1} addresses.', 'vars' => WS_MAIL_SEND_ADDRESSES)),
        'bad_address'     => lang(array('string' => '{var:1} is not an e-mail address.', 'vars' => $detail)),
        'blocked'         => lang(array('string' => 'Mail to {var:1} bounced or was refused, so it is not sent there.', 'vars' => $detail)),
        'no_subject'      => lang('Enter a subject.'),
        'empty'           => lang('Write the e-mail first.'),
        'too_long'        => lang(array('string' => 'An e-mail is at most {var:1} characters.', 'vars' => pg_format_number(WS_MAIL_REPLY_MAX, 0))),
        'too_many_files'  => lang(array('string' => 'An e-mail carries at most {var:1} files.', 'vars' => WS_MAIL_SEND_FILES)),
        'files_too_large' => lang(array('string' => 'The files of an e-mail are at most {var:1} MB together.', 'vars' => (int) (WS_MAIL_SEND_FILES_BYTES / 1048576))),
        'file_refused'    => $detail,
        'file_unreadable' => lang(array('string' => 'The file {var:1} could not be read, so the e-mail was not sent.', 'vars' => $detail)),
        'unknown_domain'  => $detail,
        'hourly'          => lang(array('string' => 'You have sent {var:1} e-mails in the last hour; try again later.', 'vars' => WS_MAIL_SEND_HOURLY)),
        'not_failed'      => lang('This e-mail is not waiting to be sent again.'),
        'not_sent'        => lang('The e-mail could not be sent.'),
    );

    // An answer's conversation: its mailbox off, no customer address, no route.
    if (in_array($error, array('no_smtp', 'domain', 'connection', 'no_customer'), true)) {
        return ws_mail_reply_error_text($error);
    }

    if ($error === 'box_off') {
        return ws_mail_reply_error_text('no_box');
    }

    return (isset($texts[$error]) && ($texts[$error] !== '')) ? $texts[$error] : $texts['not_sent'];
}

/**
 * The subject of a new mail with its conversation's tag, unless it carries
 * it already. Pure.
 *
 * @param string $subject
 * @param int    $conversation_id
 * @return string
 */
function ws_mail_send_subject($subject, $conversation_id)
{
    $subject = trim(preg_replace('/\s+/u', ' ', (string) $subject));

    if (ws_mail_subject_tag($subject) !== (int) $conversation_id) {
        $subject = trim($subject . ' [#T' . (int) $conversation_id . ']');
    }

    return mb_substr($subject, 0, 255);
}

/**
 * The reference a queued mail carries back to its outcome: the item, and
 * the queue row the item named when this attempt was queued (0 for the
 * first). Pure.
 *
 * @param int $item_id
 * @param int $previous_outbox_id
 * @return string
 */
function ws_mail_send_ref($item_id, $previous_outbox_id)
{
    return (int) $item_id . ':' . (int) $previous_outbox_id;
}

/**
 * ws_mail_send_ref() read back. Pure.
 *
 * @param string $ref
 * @return array item, previous (both 0 when it is not one)
 */
function ws_mail_send_ref_parse($ref)
{
    return preg_match('/^([0-9]{1,10}):([0-9]{1,10})$/', (string) $ref, $match)
        ? array('item' => (int) $match[1], 'previous' => (int) $match[2])
        : array('item' => 0, 'previous' => 0);
}

/**
 * The send state an outgoing item reads as: '' (an answer written before
 * the state was kept, or no column yet) is sent; external is a mail read
 * from the mailbox's Sent folder, written in a mail program, which left
 * like a sent one and is never offered Send again. Pure.
 *
 * @param array|null $item ws_mail_items row
 * @return string queued | sent | failed | external, '' for a mail that came in
 */
function ws_mail_send_state($item)
{
    if (!is_array($item) || ((string) ($item['direction'] ?? 'in') !== 'out')) {
        return '';
    }

    $state = (string) ($item['send_state'] ?? '');

    // A draft kept on the server (mail_drafts.php) is its own state, never
    // read as sent.
    // A mail that waits for its time (mail_later.php) is later, never sent.
    return in_array($state, array('queued', 'failed', 'external', 'draft', 'later'), true) ? $state : 'sent';
}

/**
 * What an outcome changes on an item, without writing it. Pure.
 *
 * - sent is final: any attempt of this item that left marks it sent, and
 *   nothing after that changes it.
 * - failed and suppressed count only for the item's current attempt: the
 *   row it names, or, while it waits, the row queued after the one it named
 *   (the queue may finish a row before its id is written on the item). An
 *   older row retried on the Mail queue screen leaves the item alone.
 * - The same outcome twice changes nothing.
 *
 * @param array|null $item      ws_mail_items row
 * @param int        $outbox_id the queue row, 0 for a mail sent at once
 * @param int        $previous  ws_mail_send_ref_parse()'s previous
 * @param string     $outcome   sent | failed | suppressed
 * @param string     $error
 * @param int        $now
 * @return array|null set (columns => values), notify (the writer is told), copy (put into the sent folder); null for nothing
 */
function ws_mail_send_outcome_change($item, $outbox_id, $previous, $outcome, $error, $now)
{
    if (!is_array($item) || ((string) ($item['direction'] ?? '') !== 'out') || !in_array($outcome, array('sent', 'failed', 'suppressed'), true)) {
        return null;
    }

    $state = (string) ($item['send_state'] ?? '');
    $current = (int) ($item['outbox_id'] ?? 0);

    // An answer written before the state was kept, or a mail already sent.
    if (($state === '') || ($state === 'sent')) {
        return null;
    }

    if ($outcome === 'sent') {
        return array('set' => array('send_state' => 'sent', 'send_error' => '', 'outbox_id' => (int) $outbox_id, 'sent_at' => (int) $now),
            'notify' => false, 'copy' => true);
    }

    $own = ((int) $outbox_id === $current) || (($state === 'queued') && ($current === (int) $previous));

    if (!$own || (($state === 'failed') && ($current === (int) $outbox_id))) {
        return null;
    }

    $reason = trim((string) $error);

    if ($reason === '') {
        $reason = ($outcome === 'suppressed') ? lang('Every recipient is on the bounce list.') : lang('No reason was given.');
    }

    return array('set' => array('send_state' => 'failed', 'send_error' => mb_substr($reason, 0, 500), 'outbox_id' => (int) $outbox_id),
        'notify' => true, 'copy' => false);
}

/**
 * The queue's outcome handler (pg_mail_outcome_handlers()): marks the item
 * sent (and copies it into the box's sent folder) or failed (and tells its
 * writer). Runs with no person behind it - job.php, mail_job.php, the Mail
 * queue screen - so it loads the Workspace itself; before 11.0.185 has run
 * it does nothing.
 *
 * @param int    $outbox_id
 * @param string $outcome sent | failed | suppressed
 * @param string $ref     ws_mail_send_ref()
 * @param string $error
 * @param string $mime    the mail as it left (keep_mime)
 */
function ws_mail_send_outcome($outbox_id, $outcome, $ref, $error, $mime)
{
    if (!function_exists('ws_mail_box')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    $parsed = ws_mail_send_ref_parse($ref);

    if (($parsed['item'] <= 0) || !ws_mail_send_ready()) {
        return;
    }

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . $parsed['item'] . "'");
    $change = ws_mail_send_outcome_change(is_array($item) ? $item : null, (int) $outbox_id, $parsed['previous'], (string) $outcome, (string) $error, time());

    if (!$change) {
        return;
    }

    $sets = array();

    foreach ($change['set'] as $column => $value) {
        $sets[] = $column . " = '" . e((string) $value) . "'";
    }

    // Written only over the state it was read in: two outcomes at once
    // change the item once.
    db("UPDATE ws_mail_items SET " . implode(', ', $sets) . "
        WHERE id = '" . (int) $item['id'] . "' AND send_state = '" . e((string) $item['send_state']) . "' AND outbox_id = '" . (int) $item['outbox_id'] . "'");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return;
    }

    // Every reader's screen draws the card again.
    if ((int) $item['message_id'] > 0) {
        ws_message_touch((int) $item['message_id']);
    }

    if (function_exists('ws_mail_answer_outcome')) {
        ws_mail_answer_outcome($item, $change['set'], time());
    }

    $box = ws_mail_box((int) $item['box_id']);

    if ($change['copy'] && $box && ((string) $mime !== '')) {
        $route = ws_mail_reply_route($box, ws_mail_reply_site_domain());
        $plan = ws_mail_reply_copy_plan($box, $route);

        if ($route['ok'] && $plan['copy']) {
            ws_mail_reply_copy($box, $plan['folder'], (string) $mime);
        }
    }

    if ($change['notify'] && ((int) $item['user_id'] > 0) && ((int) $item['message_id'] > 0)) {
        $channel_id = (int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $item['message_id'] . "'");

        ws_notify_reader((int) $item['user_id'], 'mail_unsent', array('channel_id' => $channel_id, 'message_id' => (int) $item['message_id'], 'actor_id' => 0));
    }
}

/**
 * Outgoing mail still waiting on a queue row that is gone - deleted before
 * the Mail queue screen told its handler, by a privacy erase, by hand - is
 * marked Not sent, as a deleted row's outcome would. Only mail of the last
 * WS_MAIL_SEND_ORPHAN_DAYS days is read: the queue keeps a sent row seven
 * days after it left, so a newer mail whose row is missing never left. Run
 * by job.php on every tick; one small read on the created index.
 *
 * @param int $now
 * @return int the mails marked
 */
function ws_mail_send_orphans_run($now)
{
    if (!ws_mail_send_ready() || !function_exists('pg_mail_queue_ready') || !pg_mail_queue_ready()) {
        return 0;
    }

    $rows = db_items("SELECT i.id, i.outbox_id
        " . ws_mail_send_orphans_from($now) . "
        LIMIT 20");

    foreach ((array) $rows as $row) {
        ws_mail_send_outcome((int) $row['outbox_id'], 'failed', ws_mail_send_ref((int) $row['id'], 0), lang('It was deleted from the mail queue before it was sent.'), '');
    }

    return count((array) $rows);
}

/**
 * The threading headers of an outgoing item: its Message-ID, and for an
 * answer (in_reply_to kept) In-Reply-To and References as they were when it
 * was written. Pure.
 *
 * @param array $item ws_mail_items row (rfc_message_id, in_reply_to, reference_ids)
 * @return array
 */
function ws_mail_send_headers($item)
{
    $answered = ((string) ($item['in_reply_to'] ?? '') !== '')
        ? array('rfc_message_id' => (string) $item['in_reply_to'], 'reference_ids' => (string) ($item['reference_ids'] ?? ''))
        : null;

    return ws_mail_reply_headers($answered, (string) $item['rfc_message_id']);
}

/**
 * What email() is given for an outgoing item: the box's address and route,
 * the item's addresses, subject and Message-ID, the text with the writer's
 * name and the box's Signature (or its name) under it, an answer's quote of
 * the mail it answers, and the files of the item's messages by path, read
 * when the mail leaves.
 *
 * @param array      $item  ws_mail_items row
 * @param array      $box   ws_mail_boxes row
 * @param array      $route ws_mail_reply_route()
 * @param array|null $files ws_mail_send_files(), read here when null
 * @return array
 */
function ws_mail_send_properties($item, $box, $route, $files = null)
{
    // An answer quotes the mail it answers, read again when it leaves.
    $answered = ((string) ($item['in_reply_to'] ?? '') !== '')
        ? db_item("SELECT * FROM ws_mail_items
            WHERE conversation_id = '" . (int) $item['conversation_id'] . "' AND direction = 'in' AND rfc_message_id = '" . e((string) $item['in_reply_to']) . "'
            ORDER BY id DESC LIMIT 1")
        : null;

    // The writer's own signature stands in their name's place, read now.
    $writer = ws_mail_writer_lines((string) $item['from_name'], ws_mail_own_signature((int) ($item['user_id'] ?? 0)));

    $properties = array(
        'to'                 => ws_mail_send_addresses((string) $item['to_list']),
        'cc'                 => ws_mail_send_addresses((string) $item['cc_list']),
        'bcc'                => ws_mail_send_addresses((string) ($item['bcc_list'] ?? '')),
        'from_name'          => (string) $box['name'],
        'from_email_address' => (string) $box['address'],
        'subject'            => (string) $item['subject'],
        'body'               => ws_mail_answer_body((string) $item['body_text'], $writer, $box, (is_array($answered) && $answered) ? $answered : null),
        'headers'            => ws_mail_send_headers($item),
        'type'               => 'workspace',
        // The text stays out of failure notices and the Site Log; the writer
        // hears in the Workspace, not by mail.
        'secret'             => true,
        'notify_sender'      => false,
        'keep_mime'          => true,
    );

    // A written HTML body leaves as HTML with the same signature and quote;
    // the mail's own text part is made from it by email().
    if (trim((string) ($item['body_html'] ?? '')) !== '') {
        $properties['format'] = 'html';
        $properties['body'] = ws_mail_answer_html((string) $item['body_html'], $writer, $box, (is_array($answered) && $answered) ? $answered : null);
    }

    if (!empty($route['smtp'])) {
        $properties['smtp'] = $route['smtp'];
    }

    if (!empty($route['connection'])) {
        $properties['connection'] = (int) $route['connection'];
    }

    $files = is_array($files) ? $files : ws_mail_send_files($item);

    if ($files['attachments']) {
        $properties['attachments'] = $files['attachments'];
    }

    return $properties;
}

/**
 * The files an outgoing item leaves with: the files of its messages that
 * are not deleted, each by the path of its local copy, and the names of
 * those that cannot be read now (the Files row deleted, the object store
 * not answering).
 *
 * @param array $item ws_mail_items row
 * @return array attachments (path, name), missing (names)
 */
function ws_mail_send_files($item)
{
    if ((int) ($item['message_id'] ?? 0) <= 0) {
        return array('attachments' => array(), 'missing' => array());
    }

    $rows = db_items("SELECT m.file_id, m.file_name, f.name
        FROM ws_messages m
        LEFT JOIN files f ON f.id = m.file_id
        WHERE m.sender_kind = 'mail' AND m.sender_id = '" . (int) $item['id'] . "' AND m.file_id > 0 AND m.deleted_at = 0
        ORDER BY m.id");

    // A file moved to the object store is read through its local copy.
    return ws_mail_send_attachments((array) $rows, 'pg_file_local_copy');
}

/**
 * ws_mail_send_files() without the database: each row's path from the
 * given local copy, or its name among the missing. email() skips a path it
 * cannot read, so a file left out here would leave the mail without it
 * while its card reads sent. Pure.
 *
 * @param array[]  $rows       file_id, file_name, name (null when the Files row is gone)
 * @param callable $local_copy file id => path, '' when it cannot be read
 * @return array attachments (path, name), missing (names)
 */
function ws_mail_send_attachments($rows, $local_copy)
{
    $out = array('attachments' => array(), 'missing' => array());

    foreach ((array) $rows as $row) {
        $name = ((string) ($row['file_name'] ?? '') !== '') ? (string) $row['file_name'] : (string) ($row['name'] ?? '');
        $path = isset($row['name']) ? (string) call_user_func($local_copy, (int) $row['file_id']) : '';

        if ($path === '') {
            $out['missing'][] = $name;
            continue;
        }

        $out['attachments'][] = array('path' => $path, 'name' => $name);
    }

    return $out;
}

/**
 * A mail sent again passes by those who have it already, as the queue row of
 * the attempt before holds them: a customer's address may be refused while a
 * colleague in copy took the mail. Pure.
 *
 * @param array  $properties ws_mail_send_properties()
 * @param string $before     the earlier row's stored properties, '' for none
 * @return array
 */
function ws_mail_send_passing_by($properties, $before)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/mail/recipients.php');

    $stored = ((string) $before !== '') ? pg_mail_properties_decode($before) : false;

    return pg_mail_with_delivered($properties, is_array($stored) ? (array) ($stored['delivered'] ?? array()) : array());
}

/**
 * Hands an item that waits (send_state queued) to the mail: the queue while
 * the general job runs, with the outcome handler, else email() at once and
 * the outcome handled here, since email()'s own queue option calls no
 * handler.
 *
 * @param array $item     ws_mail_items row
 * @param int   $previous the queue row the item named before this attempt
 * @return string queued | sent | failed
 */
function ws_mail_send_dispatch($item, $previous)
{
    $box = ws_mail_box((int) $item['box_id']);
    $route = $box ? ws_mail_reply_route($box, ws_mail_reply_site_domain()) : array('ok' => false);
    $ref = ws_mail_send_ref((int) $item['id'], (int) $previous);

    // A mailbox deleted or switched off since the mail was written sends
    // nothing in its name: a mail waiting for its time or for Undo send.
    if (!ws_mail_send_box_on($box)) {
        ws_mail_send_outcome(0, 'failed', $ref, ws_mail_send_error_text('box_off'), '');

        return 'failed';
    }

    if (!$route['ok']) {
        ws_mail_send_outcome(0, 'failed', $ref, ws_mail_send_error_text($box ? $route['error'] : 'no_box'), '');

        return 'failed';
    }

    // A file that cannot be read now fails the mail, which can be sent
    // again, rather than letting it leave without the file.
    $files = ws_mail_send_files($item);

    if ($files['missing']) {
        ws_mail_send_outcome(0, 'failed', $ref, ws_mail_send_error_text('file_unreadable', implode(', ', $files['missing'])), '');

        return 'failed';
    }

    $properties = ws_mail_send_properties($item, $box, $route, $files);
    $properties = ws_mail_send_passing_by($properties, ((int) $previous > 0)
        ? (string) db_value("SELECT properties FROM mail_outbox WHERE id = '" . (int) $previous . "'") : '');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_missed.php');
    $properties += array('on_missed' => WS_MAIL_MISSED_HANDLER, 'missed_ref' => $ref);

    $leave = function ($properties, $state) use ($ref, $item, $previous) {
        $outbox_id = pg_mail_enqueue(array_merge($properties, array('on_outcome' => WS_MAIL_SEND_HANDLER, 'outcome_ref' => $ref)), $state);

        if ($outbox_id > 0) {
            // The queue may have finished the row already; the handler then
            // wrote its id with the outcome, and this changes nothing.
            db("UPDATE ws_mail_items SET outbox_id = '" . (int) $outbox_id . "'
                WHERE id = '" . (int) $item['id'] . "' AND send_state = 'queued' AND outbox_id = '" . (int) $previous . "'");
        }

        return $outbox_id > 0;
    };

    if (pg_mail_waits_for_job() && $leave($properties, null)) {
        return 'queued';
    }

    $started = microtime(true);
    $sent = email($properties + (pg_mail_job_alive() ? array('sent_again' => true) : array()));
    pg_mail_now_spent(microtime(true) - $started);
    $told = pg_mail_last_missed();

    // One that may still go is left for the job, where one runs at all.
    if (!$sent && pg_mail_job_alive() && !pg_mail_last_error_permanent()
        && $leave(pg_mail_kept_with_delivered($properties), pg_mail_now_failed_state(pg_mail_last_error(), false, true))) {
        return 'queued';
    }

    ws_mail_send_outcome(0, $sent ? 'sent' : 'failed', $ref, $sent ? '' : (string) pg_mail_last_error(), $sent ? (string) pg_mail_last_sent_mime() : '');

    if ($sent) {
        ws_mail_send_missed(0, $ref, $told['missed'], $told['got']);
    }

    return $sent ? 'sent' : 'failed';
}

/**
 * Whether a mailbox may send: it exists and is switched on, as an answer
 * asks of it (ws_mail_reply_blocked()). Pure.
 *
 * @param array|null $box ws_mail_boxes row
 * @return bool
 */
function ws_mail_send_box_on($box)
{
    return is_array($box) && ((int) ($box['enabled'] ?? 0) === 1);
}

/**
 * The host of a Message-ID: the site's, else the mailbox's domain.
 *
 * @param array $box ws_mail_boxes row
 * @return string
 */
function ws_mail_send_host($box)
{
    $host = pg_mail_hostname();

    return ($host !== '') ? $host : (string) substr(strrchr((string) $box['address'], '@'), 1);
}

/**
 * Keeps a mail's files as messages of their own under its card, as an
 * incoming mail's attachments are; the mail takes them from there.
 *
 * @param array   $channel   ws_channels row
 * @param int     $parent_id the card
 * @param int     $item_id
 * @param array[] $files     ws_mail_send_input()'s (name, extension, bytes)
 * @param int     $user_id
 * @param int     $now
 * @return string[] the names that could not be kept
 */
function ws_mail_send_keep_files($channel, $parent_id, $item_id, $files, $user_id, $now)
{
    $refused = array();

    foreach ((array) $files as $file) {
        $stored = ws_store_file_bytes($channel, $file['name'], $file['extension'], $file['bytes'], (int) $user_id);

        if (!$stored['ok'] || (ws_mail_message_write($channel['id'], (int) $parent_id, (int) $item_id, '', $stored['file_id'], $stored['name'], $now) <= 0)) {
            if ($stored['ok']) {
                ws_upload_discard($stored['file_id']);
            }

            $refused[] = $file['name'];
        }
    }

    return $refused;
}

/**
 * The state an outgoing item is written in: queued, or later when a time
 * was given and the column is there (mail_later.php). Pure but for the
 * readiness probe.
 *
 * @param array $check ws_mail_send_check()'s, with send_at
 * @return string
 */
function ws_mail_send_first_state($check)
{
    return (((int) ($check['send_at'] ?? 0) > 0) && function_exists('ws_mail_later_ready') && ws_mail_later_ready()) ? WS_MAIL_LATER_STATE : 'queued';
}

/**
 * After the write: a mail sent at once goes to the queue; a later one keeps
 * its time and waits for ws_mail_later_run().
 *
 * @param array $item  ws_mail_items row
 * @param array $check with send_at
 * @return string queued | sent | failed | later
 */
function ws_mail_send_hand_on($item, $check)
{
    if ((string) $item['send_state'] === 'later') {
        db("UPDATE ws_mail_items SET send_at = '" . (int) $check['send_at'] . "' WHERE id = '" . (int) $item['id'] . "'");

        return 'later';
    }

    return ws_mail_send_dispatch($item, 0);
}

/**
 * Sends a new mail: checks it, writes the conversation (its customer the
 * first To, waiting, held by the writer), its card in the channel, the
 * outgoing item (queued) and its files, then hands it to the mail. With a
 * conversation_id it sends an answer in that conversation instead
 * (ws_mail_send_answer()).
 *
 * @param array $viewer
 * @param array $mail ws_mail_send_check()'s
 * @return array ok, error, detail, conversation_id, item_id, message_id, state (queued | sent | failed)
 */
function ws_mail_send($viewer, $mail)
{
    $check = ws_mail_send_check($viewer, $mail);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'detail' => $check['detail'], 'conversation_id' => 0, 'item_id' => 0, 'message_id' => 0, 'state' => '');
    }

    // Send later (mail_later.php): the time is carried to the write.
    $check['send_at'] = max(0, (int) ($mail['send_at'] ?? 0));

    $box = $check['box'];
    $channel = $check['channel'];
    $input = $check['input'];
    $now = time();
    $writer = mb_substr(ws_person_name((int) $viewer['id']), 0, 255);

    if ($check['conversation']) {
        return ws_mail_send_answer($viewer, $check, $writer, $now);
    }

    db("INSERT INTO ws_mail_conversations (box_id, channel_id, subject, customer_email, status, assignee_id, last_out_at, created_at, updated_at)
        VALUES ('" . (int) $box['id'] . "', '" . (int) $channel['id'] . "', '" . e($input['subject']) . "', '" . e($input['to'][0]) . "',
            'waiting', '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "', '" . $now . "')");

    $conversation_id = (int) mysqli_insert_id(db::$con);

    if ($conversation_id <= 0) {
        return array('ok' => false, 'error' => 'not_sent', 'detail' => '', 'conversation_id' => 0, 'item_id' => 0, 'message_id' => 0, 'state' => '');
    }

    $message_id = ws_mail_reply_message_id($conversation_id, bin2hex(random_bytes(8)), ws_mail_send_host($box));

    db("INSERT INTO ws_mail_items (box_id, conversation_id, direction, rfc_message_id, rfc_message_hash, from_email, from_name,
            to_list, cc_list, bcc_list, subject, body_text, auth, user_id, send_state, created_at)
        VALUES ('" . (int) $box['id'] . "', '" . $conversation_id . "', 'out', '" . e($message_id) . "', '" . e(ws_mail_hash($message_id, '')) . "',
            '" . e((string) $box['address']) . "', '" . e($writer) . "', '" . e(implode(', ', $input['to'])) . "',
            '" . e(implode(', ', $input['cc'])) . "', '" . e(implode(', ', $input['bcc'])) . "',
            '" . e(ws_mail_send_subject($input['subject'], $conversation_id)) . "', '" . e($input['text']) . "', 'pass', '" . (int) $viewer['id'] . "',
            '" . ws_mail_send_first_state($check) . "', '" . $now . "')");

    $item_id = (int) mysqli_insert_id(db::$con);

    if ($item_id <= 0) {
        return array('ok' => false, 'error' => 'not_sent', 'detail' => '', 'conversation_id' => $conversation_id, 'item_id' => 0, 'message_id' => 0, 'state' => '');
    }

    ws_mail_send_keep_html($item_id, $input['html']);

    $card = ws_mail_message_write($channel['id'], 0, $item_id, ws_mail_message_body($input['text']), 0, '', $now);
    $refused = ws_mail_send_keep_files($channel, $card, $item_id, $input['files'], (int) $viewer['id'], $now);

    db("UPDATE ws_mail_conversations SET message_id = '" . (int) $card . "' WHERE id = '" . $conversation_id . "'");
    db("UPDATE ws_mail_items SET message_id = '" . (int) $card . "', refused_files = '" . e(implode("\n", $refused)) . "' WHERE id = '" . $item_id . "'");

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . $item_id . "'");
    $state = is_array($item) ? ws_mail_send_hand_on($item, $check) : 'failed';

    return array('ok' => true, 'error' => '', 'detail' => '', 'conversation_id' => $conversation_id, 'item_id' => $item_id, 'message_id' => (int) $card, 'state' => $state);
}

/**
 * Keeps a written mail's cleaned HTML on its item (body_html), where the
 * mail leaves from and the reading pane draws it. Its own UPDATE, as an
 * incoming mail's: a failed write costs the HTML, never the mail. Nothing
 * before the column exists (ws_mail_html_ready()).
 *
 * @param int    $item_id
 * @param string $html    ws_mail_send_input()'s, '' for none
 * @return void
 */
function ws_mail_send_keep_html($item_id, $html)
{
    if (((int) $item_id <= 0) || ((string) $html === '') || !ws_mail_html_ready()) {
        return;
    }

    db("UPDATE ws_mail_items SET body_html = '" . e((string) $html) . "' WHERE id = '" . (int) $item_id . "'");
}

/**
 * Sends an answer, checked by ws_mail_send_check(): the outgoing item
 * (queued) in the conversation with the answered mail's threading, its text
 * and files under the conversation's card, the conversation waiting for the
 * customer (the first answer's time noted once), then the mail.
 *
 * @param array  $viewer
 * @param array  $check  ws_mail_send_check() with a conversation
 * @param string $writer
 * @param int    $now
 * @return array as ws_mail_send(); message_id is the answer's own message
 */
function ws_mail_send_answer($viewer, $check, $writer, $now)
{
    $box = $check['box'];
    $channel = $check['channel'];
    $input = $check['input'];
    $conversation = $check['conversation'];
    $answered = $check['answered'];
    $conversation_id = (int) $conversation['id'];

    $message_id = ws_mail_reply_message_id($conversation_id, bin2hex(random_bytes(8)), ws_mail_send_host($box));
    $headers = ws_mail_reply_headers($answered, $message_id);
    $references = isset($headers['References']) ? trim(str_replace(array('<', '>'), '', $headers['References'])) : '';

    db("INSERT INTO ws_mail_items (box_id, conversation_id, direction, rfc_message_id, rfc_message_hash, in_reply_to, reference_ids,
            from_email, from_name, to_list, cc_list, bcc_list, subject, body_text, auth, user_id, send_state, created_at)
        VALUES ('" . (int) $box['id'] . "', '" . $conversation_id . "', 'out', '" . e($message_id) . "', '" . e(ws_mail_hash($message_id, '')) . "',
            '" . e($answered ? (string) $answered['rfc_message_id'] : '') . "', '" . e($references) . "',
            '" . e((string) $box['address']) . "', '" . e($writer) . "', '" . e(implode(', ', $input['to'])) . "',
            '" . e(implode(', ', $input['cc'])) . "', '" . e(implode(', ', $input['bcc'])) . "',
            '" . e(ws_mail_send_subject($input['subject'], $conversation_id)) . "', '" . e($input['text']) . "', 'pass', '" . (int) $viewer['id'] . "',
            '" . ws_mail_send_first_state($check) . "', '" . (int) $now . "')");

    $item_id = (int) mysqli_insert_id(db::$con);

    if ($item_id <= 0) {
        return array('ok' => false, 'error' => 'not_sent', 'detail' => '', 'conversation_id' => $conversation_id, 'item_id' => 0, 'message_id' => 0, 'state' => '');
    }

    ws_mail_send_keep_html($item_id, $input['html']);

    // Under the card, as today's answers are; a card gone or moved leaves
    // the answer in the channel on its own, its files under it.
    $card = ws_message((int) $conversation['message_id']);
    $parent_id = ($card && ((int) $card['channel_id'] === (int) $channel['id']) && ((int) $card['deleted_at'] === 0)) ? (int) $card['id'] : 0;
    $message = ws_mail_message_write($channel['id'], $parent_id, $item_id, ws_mail_message_body($input['text']), 0, '', $now);
    $refused = ws_mail_send_keep_files($channel, ($parent_id > 0) ? $parent_id : $message, $item_id, $input['files'], (int) $viewer['id'], $now);

    if ($parent_id > 0) {
        ws_message_touch($parent_id);
    }

    db("UPDATE ws_mail_items SET message_id = '" . (int) $message . "', refused_files = '" . e(implode("\n", $refused)) . "' WHERE id = '" . $item_id . "'");
    // Answered: the conversation waits for the customer, whose next mail opens it again.
    db("UPDATE ws_mail_conversations SET last_out_at = '" . (int) $now . "', status = 'waiting', closed_at = 0,
            first_reply_at = IF(first_reply_at = 0, '" . (int) $now . "', first_reply_at), updated_at = '" . (int) $now . "'
        WHERE id = '" . $conversation_id . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');
    pg_support_request_address_follow($conversation_id);
    ws_mail_notice_answered($conversation);

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . $item_id . "'");
    $state = is_array($item) ? ws_mail_send_hand_on($item, $check) : 'failed';

    return array('ok' => true, 'error' => '', 'detail' => '', 'conversation_id' => $conversation_id, 'item_id' => $item_id, 'message_id' => (int) $message, 'state' => $state);
}

/**
 * The outgoing item a message offers to send again: a mail that could not
 * leave, for a team member who may post in its channel, on the item's own
 * message (a new mail's card, an answer's text), not on its files. Pure.
 *
 * @param array|null $item     ws_mail_items_map() entry
 * @param bool       $can_post
 * @param array      $viewer
 * @param array|null $row      the ws_messages row asking; null for the item itself
 * @return int item id, 0 for none
 */
function ws_mail_resend_offer($item, $can_post, $viewer, $row = null)
{
    if (!$can_post || empty($viewer['member']) || (ws_mail_send_state($item) !== 'failed')) {
        return 0;
    }

    if (is_array($row) && ((int) $row['id'] !== (int) ($item['message_id'] ?? 0))) {
        return 0;
    }

    return (int) $item['id'];
}

/**
 * Send again: an item whose mail could not leave goes to the mail once more,
 * for whoever may send from its channel (ws_mail_can_answer(), team
 * accounts only), within the person's hourly limit and with no address on
 * the bounce list. Only one press counts: the item leaves "failed" once.
 *
 * @param array $viewer
 * @param int   $item_id
 * @return array ok, error, detail, state (queued | sent | failed)
 */
function ws_mail_resend($viewer, $item_id)
{
    $refuse = function ($error, $detail = '') {
        return array('ok' => false, 'error' => $error, 'detail' => (string) $detail, 'state' => '');
    };

    if (!ws_mail_send_ready()) {
        return $refuse('not_ready');
    }

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . (int) $item_id . "'");

    if (!is_array($item) || (ws_mail_send_state($item) !== 'failed')) {
        return $refuse('not_failed');
    }

    // A WhatsApp or SMS answer goes back to its own queue (mail_phone.php).
    if (function_exists('ws_mail_phone_resend') && ws_mail_box_is_phone(ws_mail_box((int) $item['box_id']))) {
        return ws_mail_phone_resend($viewer, $item);
    }

    $channel_id = (int) db_value("SELECT channel_id FROM ws_messages WHERE id = '" . (int) $item['message_id'] . "'");
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

    if (!$channel || empty($viewer['member']) || !ws_mail_can_answer($viewer, $channel)) {
        return $refuse('no_access');
    }

    // Refused while the mail still reads Not sent, rather than failed again.
    if (!ws_mail_send_box_on(ws_mail_box((int) $item['box_id']))) {
        return $refuse('box_off');
    }

    $addresses = array_merge(ws_mail_send_addresses((string) $item['to_list']), ws_mail_send_addresses((string) $item['cc_list']),
        ws_mail_send_addresses((string) $item['bcc_list']));
    $limits = ws_mail_send_limits($addresses, 'pg_mail_address_blocked', ws_mail_send_last_hour((int) $viewer['id'], time()));

    if (!$limits['ok']) {
        // Whoever sends it again is told of an address in Bcc when they wrote it.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_missed.php');

        return $refuse($limits['error'], ws_mail_missed_reason_shown(array('send_error' => $limits['detail'], 'reader_id' => (int) $viewer['id']) + $item));
    }

    // The previous row stays named until the new one is written, so an
    // outcome of the new row before that is still the item's own.
    db("UPDATE ws_mail_items SET send_state = 'queued', send_error = ''
        WHERE id = '" . (int) $item['id'] . "' AND send_state = 'failed' AND outbox_id = '" . (int) $item['outbox_id'] . "'");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return $refuse('not_failed');
    }

    if ((int) $item['message_id'] > 0) {
        ws_message_touch((int) $item['message_id']);
    }

    $item['send_state'] = 'queued';
    $item['send_error'] = '';

    if (function_exists('ws_mail_answer_leaves')) {
        ws_mail_answer_leaves($item, time());
    }

    return array('ok' => true, 'error' => '', 'detail' => '', 'state' => ws_mail_send_dispatch($item, (int) $item['outbox_id']));
}

/**
 * The badge of an outgoing mail by its send state: sent (and an answer
 * written before the state was kept), waiting to be sent, or not sent with
 * the reason.
 *
 * @param array $item ws_mail_items row
 * @return string HTML
 */
function ws_mail_send_badge_html($item)
{
    $state = ws_mail_send_state($item);

    if ($state === 'queued') {
        return '<span class="badge theme-secondary"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>' . h(lang('Waiting to be sent')) . '</span>';
    }

    if (($state === 'later') && function_exists('ws_mail_later_badge_html')) {
        return ws_mail_later_badge_html($item);
    }

    if ($state === 'failed') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_missed.php');

        $reason = ws_mail_missed_reason_shown($item);

        return '<span class="badge theme-danger"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . h(lang('Not sent')) . '</span>'
            . (($reason !== '') ? ' <span class="ms-1">' . h($reason) . '</span>' : '');
    }

    if (((string) ($item['transport'] ?? '')) === 'sms') {
        return '<span class="badge theme-success"><i class="bi bi-chat-dots me-1" aria-hidden="true"></i>' . h(lang('Sent by SMS')) . '</span>';
    }

    if (function_exists('ws_mail_item_is_phone') && ws_mail_item_is_phone($item)) {
        return '<span class="badge theme-success"><i class="bi bi-whatsapp me-1" aria-hidden="true"></i>' . h(lang('Sent by WhatsApp')) . '</span>';
    }

    return '<span class="badge theme-success"><i class="bi bi-send me-1" aria-hidden="true"></i>' . h(lang('Sent by e-mail')) . '</span>';
}

/**
 * The subjects of the mails sent as these messages, found through the item
 * each message names (ws_mail_message_write()), and whether the mail went out
 * and missed some of its recipients (mail_missed.php).
 *
 * @param int[] $message_ids
 * @return array[] message id => subject, partly
 */
function ws_mail_unsent_mails($message_ids)
{
    $message_ids = ws_rows_ahead_ids($message_ids);

    return $message_ids ? array_column((array) db_items("SELECT m.id, i.subject, (i.send_state = 'sent' AND i.send_error <> '') AS partly FROM ws_messages m
        INNER JOIN ws_mail_items i ON i.id = m.sender_id AND i.message_id = m.id AND i.direction = 'out'
        WHERE m.id IN (" . implode(',', $message_ids) . ") AND m.sender_kind = 'mail'"), null, 'id') : array();
}

/**
 * An inbox line about a mail that could not leave, or did not reach all of
 * its recipients (mail_unsent): its
 * subject is the body, the line opens the mail, in its channel or on the
 * E-mails screen when its mailbox is kept in no channel.
 *
 * @param array      $row ws_inbox row
 * @param string     $channel_name ws_inbox_place()'s: '#name', or a mailbox's name
 * @param string     $base the panel's address
 * @param array|null $channel the row's channel
 * @return array title, body, url, icon
 */
function ws_mail_unsent_describe($row, $channel_name, $base, $channel = null)
{
    $message_id = (int) $row['message_id'];
    $mail = ($message_id > 0) ? ws_row_ahead('mail_unsent', $message_id) : null;
    $mail = ($mail === false) ? (ws_mail_unsent_mails(array($message_id))[$message_id] ?? null) : $mail;

    return array(
        'title' => !empty($mail['partly'])
            ? lang(array('string' => 'Your e-mail in {var:1} did not reach everyone', 'vars' => $channel_name))
            : lang(array('string' => 'Your e-mail in {var:1} could not be sent', 'vars' => $channel_name)),
        'body'  => (string) ($mail['subject'] ?? ''),
        'url'   => ws_mail_notice_url($base, (int) $row['channel_id'], (int) $row['message_id'], $channel, ws_enabled()),
        'icon'  => 'bi-envelope-x',
    );
}

/**
 * The texts of Send again (assets/js/workspace_mail.js).
 *
 * @return array key => text
 */
function ws_mail_send_js_strings()
{
    return array(
        'mail_send_again'      => lang('Send again'),
        'mail_send_again_done' => lang('The e-mail is on its way again.'),
        'mail_send_anyway'     => lang('Send anyway'),
        'mail_change_address'  => lang('Change the address'),
        'mail_keep_writing'    => lang('Keep writing'),
    );
}
