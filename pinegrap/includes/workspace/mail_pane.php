<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the reading pane of the E-mails screen. A conversation's mails
 * in the order they came and went, each with who wrote it, to and Cc, its
 * text (or its kept HTML in the guarded frame, workspace_mail_frame.php),
 * its files and, under an answer, whether it was not sent, waits to be sent
 * or came back undelivered. Whoever may read the conversation's
 * channel may read the pane (ws_can_read_channel()). The server draws it for
 * the screen's address (?conversation=), the screen's script in place, and
 * the script adds the answer and the status controls for whoever may write.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The newest mails of a conversation the pane shows. */
define('WS_MAIL_PANE_MAX', 200);

/**
 * The columns of a mail the pane reads. Its kept HTML (up to 1 MB each) is
 * not read here: only whether there is one and whether it sets aside a
 * picture's address; ws_mail_pane() then reads the marked mails' HTML for
 * the addresses' hosts, and the frame's own request reads it to show it
 * (ws_mail_frame()).
 *
 * @param bool $html ws_mail_html_ready()
 * @return string SQL
 */
function ws_mail_pane_columns($html)
{
    return 'id, box_id, conversation_id, message_id, direction, rfc_message_id, in_reply_to, from_email, from_name, to_list, cc_list, bcc_list,'
        . ' subject, body_text, auth, refused_files, user_id, sent_at, created_at, send_state, send_error, '
        // When a later mail leaves (mail_later.php), once the column is there.
        . ((function_exists('ws_mail_later_ready') && ws_mail_later_ready()) ? 'send_at, ' : '')
        . ($html
            ? "(body_html IS NOT NULL AND body_html <> '') AS has_html,"
                . " (LOCATE(' data-pg-src=\"http', body_html) > 0 OR LOCATE(' data-pg-background=\"http', body_html) > 0) AS outside_pictures"
            : '0 AS has_html, 0 AS outside_pictures')
        // An invitation's event for its card (personal_plan_mail.php), once the column is there.
        . ((function_exists('ws_mail_invitation_ready') && ws_mail_invitation_ready()) ? ', invitation' : '')
        // The application key that sent it by itself (app_mail_send.php), once the column is there.
        . (pg_schema_has('ws_mail_items', 'sent_app_id') ? ', sent_app_id' : '');
}

/**
 * The site's own host names as a URL's hostname gives them: lower case,
 * without a port, an IPv6 address in brackets, each once. The frame's
 * script never loads a picture from the host it is served on
 * (pg_guarded_frame_mail_script()), which is one of these. Pure when the
 * names are given.
 *
 * @param array|null $names host names, with or without a port; null reads
 *                          HOSTNAME, HOSTNAME_SETTING and the request's Host
 * @return array
 */
function ws_mail_own_hosts($names = null)
{
    if ($names === null) {
        $names = array(
            defined('HOSTNAME') ? (string) HOSTNAME : '',
            defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : '',
            isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '',
        );
    }

    $hosts = array();

    foreach ((array) $names as $name) {
        $name = trim((string) $name);

        if (($name === '') || preg_match('#[\s/?\#@]#', $name)) {
            continue;
        }

        $host = parse_url('http://' . $name, PHP_URL_HOST);

        if (is_string($host) && ($host !== '')) {
            $hosts[] = strtolower($host);
        }
    }

    return array_values(array_unique($hosts));
}

/**
 * Which pictures a cleaned mail HTML keeps aside (data-pg-src,
 * data-pg-background; includes/fn/mail_html.php) Show pictures would load:
 * 'outside' when one names another host, 'own' when one names a host of
 * the site, which the frame never loads, so the mail cannot call the panel
 * with the reader's cookies. An address without a host loads nowhere and
 * counts as neither. Pure.
 *
 * @param string $html pg_mail_html_clean()
 * @param array  $own  ws_mail_own_hosts()
 * @return array outside => bool, own => bool
 */
function ws_mail_picture_hosts($html, $own)
{
    $found = array('outside' => false, 'own' => false);

    if (!preg_match_all('/<[a-z][a-z0-9]*\s[^>]*?\bdata-pg-(?:src|background)="(https?:\/\/[^"]*)"/i', (string) $html, $matches)) {
        return $found;
    }

    foreach ($matches[1] as $address) {
        $host = parse_url(html_entity_decode($address, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_HOST);

        if (!is_string($host) || ($host === '')) {
            continue;
        }

        $found[in_array(strtolower($host), (array) $own, true) ? 'own' : 'outside'] = true;
    }

    return $found;
}

/**
 * The mails of a pane in the order they were written: as they came in, but
 * one read back from the box's Sent folder (send_state external) stands
 * before the incoming mails its own Date is older than, though it was read
 * after them, and one that left later than it was written (Send later, Send
 * again) stands after what came or was written before it left. Pure.
 *
 * @param array[] $items ws_mail_items rows, by id
 * @return array[]
 */
function ws_mail_pane_order($items)
{
    $out = array();

    foreach ($items as $item) {
        $at = count($out);

        if (((string) ($item['send_state'] ?? '') === 'external') && ((int) $item['sent_at'] > 0)) {
            while (($at > 0) && ((string) $out[$at - 1]['direction'] === 'in') && ((int) $out[$at - 1]['sent_at'] > (int) $item['sent_at'])) {
                $at--;
            }
        }

        array_splice($out, $at, 0, array($item));
    }

    foreach ($items as $item) {
        if (((string) $item['direction'] !== 'out') || in_array((string) ($item['send_state'] ?? ''), array('external', 'failed'), true) || ((int) $item['sent_at'] <= 0)) {
            continue;
        }

        $from = (int) array_search((int) $item['id'], array_map('intval', array_column($out, 'id')), true);
        $to = $from;

        // A mail that came in counts by when it was read here, not by the
        // sender's clock; one of the box by when it left.
        while (isset($out[$to + 1])) {
            $next = $out[$to + 1];
            $time = (((string) $next['direction'] === 'out') && ((int) $next['sent_at'] > 0)) ? (int) $next['sent_at'] : (int) ($next['created_at'] ?? 0);

            // One of the Sent folder has its place already.
            if (((string) ($next['send_state'] ?? '') === 'external') || ($time <= 0) || ($time >= (int) $item['sent_at'])) {
                break;
            }

            $to++;
        }

        if ($to > $from) {
            array_splice($out, $from, 1);
            array_splice($out, $to, 0, array($item));
        }
    }

    return $out;
}

/**
 * A conversation for the pane, when the person may read its channel.
 *
 * @param array $viewer
 * @param int   $conversation_id
 * @return array|null conversation, channel, box_name, resolve_hours (the
 *                    box's resolve-by target, 0 for none), can_post, items
 *                    (each with files and bounces), last_id
 */
function ws_mail_pane($viewer, $conversation_id)
{
    $conversation = ((int) $conversation_id > 0)
        ? db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $conversation_id . "' AND message_id > 0") : null;
    $channel = $conversation ? ws_channel((int) $conversation['channel_id']) : null;

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return null;
    }

    $items = ws_mail_pane_order(array_reverse((array) db_items("SELECT " . ws_mail_pane_columns(ws_mail_html_ready()) . " FROM ws_mail_items WHERE conversation_id = '" . (int) $conversation['id'] . "'
        AND " . ws_mail_drafts_excluded_sql() . "
        ORDER BY id DESC LIMIT " . WS_MAIL_PANE_MAX)));
    $ids = array();
    $sent = array();

    foreach ($items as $index => $item) {
        $ids[] = (int) $item['id'];
        $items[$index]['files'] = array();
        $items[$index]['bounces'] = array();

        if (((string) $item['direction'] === 'out') && ((string) $item['rfc_message_id'] !== '')) {
            $sent[(string) $item['rfc_message_id']] = $index;
        }
    }

    $at = array_flip($ids);

    // The column only marks a set-aside address; whether Show pictures would
    // load any of them depends on its host (ws_mail_picture_hosts()), so the
    // HTML of the marked mails alone is read once.
    $marked = array();

    foreach ($items as $item) {
        if (!empty($item['outside_pictures'])) {
            $marked[] = (int) $item['id'];
        }
    }

    if ($marked) {
        $own = ws_mail_own_hosts();

        foreach ((array) db_items("SELECT id, body_html FROM ws_mail_items WHERE id IN (" . implode(',', $marked) . ")") as $row) {
            $hosts = ws_mail_picture_hosts((string) $row['body_html'], $own);
            $items[$at[(int) $row['id']]]['outside_pictures'] = $hosts['outside'] ? 1 : 0;
            $items[$at[(int) $row['id']]]['own_pictures'] = $hosts['own'] ? 1 : 0;
        }
    }

    // MySQL 8 reserves STORED: the stored name is aliased stored_name.
    if ($ids) {
        foreach ((array) db_items("SELECT m.sender_id, m.file_name, f.name AS stored_name FROM ws_messages m INNER JOIN files f ON f.id = m.file_id
            WHERE m.sender_kind = 'mail' AND m.sender_id IN (" . implode(',', $ids) . ") AND m.file_id > 0 AND m.deleted_at = 0 ORDER BY m.id") as $file) {
            $items[$at[(int) $file['sender_id']]]['files'][] = array('name' => (string) $file['file_name'], 'url' => PATH . encode_url_path((string) $file['stored_name']));
        }
    }

    // A delivery failure stays outside the conversation, tied to the answer
    // it returns by that answer's Message-ID (ws_mail_bounce_store()).
    if ($sent) {
        $quoted = implode(',', array_map(function ($id) {
            return "'" . e((string) $id) . "'";
        }, array_keys($sent)));

        foreach ((array) db_items("SELECT id, to_list, body_text, in_reply_to FROM ws_mail_items WHERE box_id = '" . (int) $conversation['box_id'] . "' AND conversation_id = 0
            AND direction = 'in' AND user_id > 0 AND in_reply_to IN (" . $quoted . ") ORDER BY id LIMIT 50") as $bounce) {
            $items[$sent[(string) $bounce['in_reply_to']]]['bounces'][] = $bounce;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts_screen.php');

    // "Sent by <application>" on a mail an application key sent by itself.
    $apps = ws_mail_app_names(array_map(function ($item) {
        return (int) ($item['sent_app_id'] ?? 0);
    }, $items));

    foreach ($items as $index => $item) {
        $items[$index]['reader_id'] = (int) ($viewer['id'] ?? 0);
        $items[$index]['sent_app'] = ((string) $item['direction'] === 'out') ? ws_mail_draft_app_label((int) ($item['sent_app_id'] ?? 0), $apps) : '';
    }

    $box = db_item("SELECT name, settings FROM ws_mail_boxes WHERE id = '" . (int) $conversation['box_id'] . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');

    return array(
        'conversation' => $conversation,
        'channel'      => $channel,
        'box_name'     => $box ? (string) $box['name'] : '',
        'resolve_hours' => $box ? ws_mail_resolve_hours($box) : 0,
        'can_post'     => ws_mail_can_answer($viewer, $channel),
        'items'        => $items,
        'addresses'    => pg_support_request_address_history($conversation),
        'last_id'      => $ids ? max($ids) : 0,
    );
}

/**
 * A conversation opened in the pane: read from then on for the person, its
 * mails' Forward offered (mail_forward.php). The screen's address and its
 * script both open it so.
 *
 * @param array $viewer
 * @param int   $conversation_id
 * @return array|null ws_mail_pane()
 */
function ws_mail_pane_open($viewer, $conversation_id)
{
    $pane = ws_mail_pane($viewer, $conversation_id);

    if (!$pane) {
        return null;
    }

    ws_mail_read_mark((int) $viewer['id'], (int) $pane['conversation']['id'], $pane['last_id']);
    ws_mail_notice_read((int) $viewer['id'], (int) $pane['conversation']['id']);

    // "No answer yet" for the person whose reminder came due (mail_remind.php).
    $pane['no_answer'] = function_exists('ws_mail_no_answer_ids')
        && !empty(ws_mail_no_answer_ids((int) $viewer['id'], array((int) $pane['conversation']['id'])));

    // Block sender (mail_blocks.php), then Forward.
    $pane = ws_mail_block_pane($pane, $viewer);

    // Who may send a waiting mail now or cancel it (mail_later.php).
    foreach ($pane['items'] as $index => $item) {
        $pane['items'][$index]['later_can'] = !empty($pane['can_post']) && !empty($viewer['member']);
    }
    // A WhatsApp or SMS conversation offers neither Add to my calendar nor
    // Forward as e-mail, as its channel card does not.
    $phone = ws_mail_box_is_phone(ws_mail_box((int) $pane['conversation']['box_id']));

    // Add to my calendar on each mail (personal_plan_mail.php).
    $pane = function_exists('ws_personal_plan_mail_pane') ? ws_personal_plan_mail_pane($pane, !empty($viewer['member']) && ws_personal_plans_ready(), ws_personal_plan_mail_plans((int) $viewer['id']), $phone) : $pane;

    return ws_mail_forward_pane($pane, ws_mail_forward_may($viewer), $phone);
}

/**
 * The pane the server draws for the screen's address (?conversation=), so
 * a row opens its mail with or without the script; Close leads back to the
 * list. The script reads the pane again and adds the answer and the status
 * controls (workspace_mail.js).
 *
 * @param array|null $pane     ws_mail_pane_open(), null when it cannot be opened
 * @param string     $base     the panel's address, ending in /
 * @param string     $close    the list's address without the conversation
 * @param bool       $channels the Workspace is on (ws_enabled()), so a channel opens
 * @return string HTML
 */
function ws_mail_pane_page_html($pane, $base, $close, $channels = true)
{
    $shut = '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($close) . '" data-ws-mail-close>'
        . '<i class="bi bi-x-lg" aria-hidden="true"></i>' . h(lang('Close')) . '</a>';

    if (!$pane) {
        return '<div class="ws-mail-pane-tools">' . $shut . '</div><p class="ws-empty">' . h(lang('This conversation cannot be opened.')) . '</p>';
    }

    return ws_mail_pane_html($pane, $base, $shut, $channels);
}

/**
 * The pane: the conversation's heading and its mails. Pure but for the
 * words and the time labels. The heading names the customer and the mailbox
 * on its muted line and the channel as a pill under it, a link to the
 * conversation's card there (ws_mail_pane_channel_pill()), as its tools'
 * "Open in channel" does. A conversation of a mailbox kept in no channel
 * names its mailbox only and has no "Open in channel": this screen is the
 * one place it opens. With the Workspace off ($channels false) no channel
 * opens either, so no conversation has the link, and none names a channel.
 * The subject and the muted line break a run with no space in it (an order
 * number, a link, a long address) with text-break, as each mail below does;
 * without it such a run stayed on one line past the pane's edge, off a
 * phone's screen. The pill and the tools keep their own one-line rules.
 *
 * @param array  $pane     ws_mail_pane()
 * @param string $base     the panel's address, ending in /
 * @param string $tools    more of the heading's tools, HTML
 * @param bool   $channels the Workspace is on (ws_enabled()), so a channel opens
 * @return string HTML
 */
function ws_mail_pane_html($pane, $base, $tools = '', $channels = true)
{
    $conversation = $pane['conversation'];
    // A WhatsApp or SMS conversation has the customer's number and no
    // address, so it shows the number rather than an empty "<>"; it has no
    // subject either, so its heading names the customer, as its row does.
    $email = trim((string) ($conversation['customer_email'] ?? ''));
    $phone = trim((string) ($conversation['customer_phone'] ?? ''));
    $subject = trim((string) $conversation['subject']);

    if ($subject === '') {
        $subject = (($email === '') && ($phone !== ''))
            ? ((trim((string) $conversation['customer_name']) !== '') ? trim((string) $conversation['customer_name']) : '+' . ltrim($phone, '+'))
            : lang('(no subject)');
    }

    $customer = trim((string) $conversation['customer_name'] . (($email !== '') ? ' <' . $email . '>' : (($phone !== '') ? ' +' . ltrim($phone, '+') : '')));
    $url = $base . 'workspace.php?channel=' . (int) $conversation['channel_id'] . '&message=' . (int) $conversation['message_id'];
    $room = ws_channel_is_mailbox($pane['channel']) || !$channels;

    $html = '<header class="ws-mail-pane-head"><h2 class="h5 mb-1 text-break" tabindex="-1">' . h($subject) . '</h2>'
        . '<div class="small fg-secondary text-break">' . h($customer)
        . (($pane['box_name'] !== '') ? ' · ' . h($pane['box_name']) : '') . '</div>'
        . ($room ? '' : '<div class="mt-1">' . ws_mail_pane_channel_pill((string) $pane['channel']['name'], $url) . '</div>')
        . ws_mail_pane_resolve_html($pane)
        . ws_mail_pane_source_html($pane, $base)
        . ((!empty($pane['no_answer']) && function_exists('ws_mail_no_answer_badge_html')) ? '<div class="mt-1">' . ws_mail_no_answer_badge_html() . '</div>' : '')
        . '<div class="ws-mail-pane-tools">' . ($room ? '' : '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($url) . '"><i class="bi bi-hash" aria-hidden="true"></i>' . h(lang('Open in channel')) . '</a>') . $tools . '</div>'
        . '</header>';

    if (count($pane['items']) >= WS_MAIL_PANE_MAX) {
        $html .= '<p class="small fg-secondary">' . h($room
            ? lang(array('string' => 'The newest {var:1} e-mails are shown.', 'vars' => WS_MAIL_PANE_MAX))
            : lang(array('string' => 'The newest {var:1} e-mails are shown; the channel has them all.', 'vars' => WS_MAIL_PANE_MAX))) . '</p>';
    }

    // Each line of a changed address stands where it happened.
    $addresses = (array) ($pane['addresses'] ?? array());

    foreach ($pane['items'] as $item) {
        $time = ((int) $item['sent_at'] > 0) ? (int) $item['sent_at'] : (int) $item['created_at'];

        while ($addresses && ((int) $addresses[0]['created_at'] < $time)) {
            $html .= ws_mail_pane_address_html(array_shift($addresses));
        }

        $html .= ws_mail_pane_item_html($item, $base);
    }

    return $html . implode('', array_map('ws_mail_pane_address_html', $addresses));
}

/**
 * The line between the mails that says the account's address changed, and
 * when.
 *
 * @param array $line pg_support_request_address_history() entry
 * @return string HTML
 */
function ws_mail_pane_address_html($line)
{
    return '<p class="ws-msg-system text-break">' . h(lang(array(
        'string' => 'The account has another e-mail address now. It was {var:1} before.',
        'vars'   => array((string) $line['address']),
    ))) . '<span class="ms-3">' . h(ws_time_label((int) $line['created_at'])) . '</span></p>';
}

/**
 * The resolve-by time in the pane's head, under the muted line; nothing
 * when the box sets none or the conversation is closed.
 *
 * @param array $pane ws_mail_pane()
 * @return string HTML
 */
function ws_mail_pane_resolve_html($pane)
{
    $word = function_exists('ws_mail_resolve_html')
        ? ws_mail_resolve_html($pane['conversation'], (int) ($pane['resolve_hours'] ?? 0), time()) : '';

    return ($word !== '') ? '<div class="mt-1 small">' . $word . '</div>' : '';
}

/**
 * Where the conversation came from, in the pane's head: a form record or a
 * chat it leads back to, or My Account; nothing for a mail, WhatsApp or SMS.
 *
 * @param array  $pane ws_mail_pane()
 * @param string $base the panel's address, ending in /
 * @return string HTML
 */
function ws_mail_pane_source_html($pane, $base)
{
    // The chat window (chat_backend) is printed only while live chat is on;
    // without it the chat's label would be a link that does nothing.
    $chat_on = defined('CHAT_ENABLED') && CHAT_ENABLED;
    $label = function_exists('ws_mail_source_html') ? ws_mail_source_html($pane['conversation'], $base, true, $chat_on) : '';

    return ($label !== '') ? '<div class="mt-1 small">' . h(lang('Opened from')) . $label . '</div>' : '';
}

/**
 * The channel a conversation is written into, in the pane's head: a pill
 * reading "In #name" that leads to the conversation's card in the channel.
 * A long name is cut with an ellipsis inside the pane's width; the whole
 * words are in its title. Pure but for the words.
 *
 * @param string $name the channel's name, without the #
 * @param string $url  the card's address in its channel, not escaped
 * @return string HTML
 */
function ws_mail_pane_channel_pill($name, $url)
{
    $text = lang(array('string' => 'In #{var:1}', 'vars' => (string) $name));

    return '<a class="pg-pill pg-tone-blue ws-mail-pane-channel" href="' . h($url) . '" title="' . h($text) . '">'
        . '<span class="ws-mail-pane-channel-text">' . h($text) . '</span></a>';
}

/**
 * One mail of the pane.
 *
 * @param array  $item ws_mail_items row with files and bounces
 * @param string $base the panel's address, ending in /; the kept HTML is
 *                     drawn only with it
 * @return string HTML
 */
function ws_mail_pane_item_html($item, $base = '')
{
    $out = ((string) $item['direction'] === 'out');
    $name = (trim((string) $item['from_name']) !== '') ? (string) $item['from_name'] : (string) $item['from_email'];
    $time = ((int) $item['sent_at'] > 0) ? (int) $item['sent_at'] : (int) $item['created_at'];
    $lines = array('To' => lang('To'), 'Cc' => lang('Cc'));
    $lists = array('To' => (string) $item['to_list'], 'Cc' => (string) $item['cc_list']);

    // text-break: a name or address without spaces (an attachment's
    // generated file name, a long address) wraps inside the mail instead of
    // widening the pane, as the mail's text does (.ws-mail-text).
    $html = '<article class="ws-mail-item ' . ($out ? 'ws-mail-out' : 'ws-mail-in') . ' text-break">'
        . '<div class="ws-mail-item-head"><span class="fw-semibold">' . h($name) . '</span>'
        . (($name !== (string) $item['from_email']) ? ' <span class="small fg-secondary">' . h('<' . (string) $item['from_email'] . '>') . '</span>' : '')
        . '<span class="ws-mail-time small fg-secondary">' . h(ws_time_label($time)) . '</span></div>';

    foreach ($lists as $key => $list) {
        if (trim($list) !== '') {
            $html .= '<div class="small fg-secondary">' . h($lines[$key]) . ': ' . h($list) . '</div>';
        }
    }

    // A mail an application key sent by itself names the application.
    if ((string) ($item['sent_app'] ?? '') !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts_screen.php');

        $html .= '<div class="mt-1">' . ws_mail_draft_app_pill(lang(array('string' => 'Sent by {var:1}', 'vars' => (string) $item['sent_app']))) . '</div>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_missed.php');

    // A mail that left needs no word here but for those it did not reach
    // (mail_missed.php); one that waits or failed gets the card's badge
    // (includes/workspace/mail_send.php).
    $html .= $out ? ws_mail_missed_line_html($item) : '';

    if (in_array(ws_mail_send_state($item), array('queued', 'failed', 'later'), true)) {
        $html .= '<div class="mt-1 small">' . ws_mail_send_badge_html($item) . '</div>';
    }

    // Send now and Cancel under a mail that waits for its time.
    if (function_exists('ws_mail_later_tools_html')) {
        $html .= ws_mail_later_tools_html($item, !empty($item['later_can']));
    }

    if (ws_mail_item_is_auto_reply($item)) {
        $html .= '<div class="mt-1"><span class="badge theme-secondary">' . h(lang('Automatic answer')) . '</span></div>';
    }

    // An invitation's card above its words (personal_plan_mail.php).
    $html .= function_exists('ws_mail_invitation_card_html') ? ws_mail_invitation_card_html($item, (string) ($item['calendar_tools'] ?? '')) : '';
    $html .= ws_mail_pane_body_html($item, $name, $base);

    foreach ($item['files'] as $file) {
        $html .= '<div class="small"><i class="bi bi-paperclip me-1" aria-hidden="true"></i><a href="' . h($file['url']) . '" target="_blank" rel="noopener">' . h($file['name']) . '</a></div>';
    }

    $refused = array_filter(explode("\n", (string) $item['refused_files']), 'strlen');

    if ($refused) {
        $html .= '<div class="small fg-secondary">' . h(lang(array('string' => 'Not taken in: {var:1}', 'vars' => implode(', ', $refused)))) . '</div>';
    }

    foreach ($item['bounces'] as $bounce) {
        $html .= '<div class="ws-mail-bounce small mt-1"><span class="badge theme-danger">' . h(lang('Not delivered')) . '</span> '
            . h(lang(array('string' => 'Not delivered to {var:1}.', 'vars' => (string) $bounce['to_list'])))
            . ((trim((string) $bounce['body_text']) !== '') ? ' ' . h((string) $bounce['body_text']) : '') . '</div>';
    }

    // Forward as e-mail (mail_forward.php, ws_mail_forward_pane()), Block
    // sender (mail_blocks.php, ws_mail_block_pane()) and Add to my calendar
    // (personal_plan_mail.php, ws_personal_plan_mail_pane()).
    $tools = !empty($item['forward']) ? '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-ws-mail-forward="' . (int) $item['id'] . '">'
        . '<i class="bi bi-envelope-arrow-up" aria-hidden="true"></i>' . h(lang('Forward')) . '</button>' : '';
    $tools .= (!empty($item['block']) && function_exists('ws_mail_block_item_html')) ? ws_mail_block_item_html($item) : '';

    // A mail whose invitation has its card carries the button there.
    if (!empty($item['calendar']) && !(function_exists('ws_mail_invitation_of') && ws_mail_invitation_of($item))) {
        $tools .= '<button type="button" class="pg-button pg-button-ghost pg-button-sm' . (($tools !== '') ? ' ms-3' : '') . '" data-ws-mail-calendar="' . (int) $item['id'] . '">'
            . '<i class="bi bi-calendar-plus" aria-hidden="true"></i>' . h(lang('Add to my calendar')) . '</button>';
    }

    if ($tools !== '') {
        $html .= '<div class="ws-mail-item-tools mt-2">' . $tools . '</div>';
    }

    return $html . '</article>';
}

/**
 * A mail's words: its kept HTML in the guarded frame, with Plain text to
 * switch to its text and, while its pictures from outside wait, Show
 * pictures (a line says when some are on the site's own address, which are
 * never shown); else its text. The frame's height follows the mail once the
 * screen's script hears it (workspace_mail.js); Show pictures loads the
 * frame's second address and is remembered for the sender in the browser.
 *
 * @param array  $item ws_mail_pane() item (has_html, outside_pictures, own_pictures)
 * @param string $name who wrote it, for the frame's name
 * @param string $base the panel's address, ending in /
 * @return string HTML
 */
function ws_mail_pane_body_html($item, $name, $base)
{
    $text = nl2br(h(mb_substr((string) $item['body_text'], 0, 100000)), false);

    if (($base === '') || empty($item['has_html'])) {
        return '<div class="ws-mail-text">' . $text . '</div>';
    }

    $src = $base . 'workspace_mail_frame.php?item=' . (int) $item['id'];
    $pictures = !empty($item['outside_pictures']);
    $tools = '';

    if ($pictures) {
        $tools .= '<span class="ws-mail-pictures" data-ws-mail-pictures><i class="bi bi-image me-1" aria-hidden="true"></i>'
            . h(lang('Pictures from outside are not shown.'))
            . ' <button type="button" class="pg-button pg-button-ghost pg-button-sm" data-ws-mail-show-pictures>' . h(lang('Show pictures')) . '</button></span>';
    }

    // A picture on the site's own address is never loaded in the frame.
    if (!empty($item['own_pictures'])) {
        $tools .= '<span class="ws-mail-pictures-own" data-ws-mail-pictures-own><i class="bi bi-image me-1" aria-hidden="true"></i>'
            . h(lang('Pictures on this site\'s own address are not shown in an e-mail.')) . '</span>';
    }

    $tools .= '<button type="button" class="btn btn-sm btn-text theme-secondary px-1 ms-auto" data-ws-mail-plain aria-pressed="false">'
        . '<i class="bi bi-text-left me-1" aria-hidden="true"></i>' . h(lang('Plain text')) . '</button>';

    return '<div class="ws-mail-body" data-ws-mail-body>'
        . '<div class="ws-mail-body-tools small fg-secondary">' . $tools . '</div>'
        . '<iframe class="ws-mail-frame" src="' . h($src) . '" title="' . h(lang(array('string' => 'E-mail from {var:1}', 'vars' => $name))) . '"'
        . ' sandbox="' . pg_guarded_frame_panel_sandbox('mail') . '" loading="lazy"'
        . ($pictures ? ' data-ws-mail-pictures-src="' . h($src . '&pictures=1') . '" data-ws-mail-sender="' . h(mb_strtolower(trim((string) $item['from_email']))) . '"' : '')
        . '></iframe>'
        . '<div class="ws-mail-text" hidden>' . $text . '</div>'
        . '</div>';
}

/**
 * A mail's kept HTML for its frame (workspace_mail_frame.php), when the
 * person may read its conversation's channel as the pane asks: a mail of a
 * conversation with its card. The files are the mail's own kept pictures
 * (data-pg-file), by id; no other file of the site is named.
 *
 * @param array $viewer
 * @param int   $item_id
 * @return array|null html (pg_mail_html_clean()), files (id => address)
 */
function ws_mail_frame($viewer, $item_id)
{
    if (((int) $item_id <= 0) || !ws_mail_html_ready()) {
        return null;
    }

    $item = db_item("SELECT id, conversation_id, body_html FROM ws_mail_items WHERE id = '" . (int) $item_id . "'");

    if (!$item || ((int) $item['conversation_id'] <= 0) || ((string) $item['body_html'] === '')) {
        return null;
    }

    $conversation = db_item("SELECT channel_id FROM ws_mail_conversations WHERE id = '" . (int) $item['conversation_id'] . "' AND message_id > 0");
    $channel = $conversation ? ws_channel((int) $conversation['channel_id']) : null;

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return null;
    }

    $files = array();

    // MySQL 8 reserves STORED: the stored name is aliased stored_name.
    foreach ((array) db_items("SELECT f.id, f.name AS stored_name FROM ws_messages m INNER JOIN files f ON f.id = m.file_id
        WHERE m.sender_kind = 'mail' AND m.sender_id = '" . (int) $item['id'] . "' AND m.file_id > 0 AND m.deleted_at = 0 ORDER BY m.id LIMIT 100") as $file) {
        $files[(int) $file['id']] = PATH . encode_url_path((string) $file['stored_name']);
    }

    return array('html' => (string) $item['body_html'], 'files' => $files);
}

/**
 * How a WhatsApp or SMS conversation is answered from the pane: by the
 * transport it came through and with its time limit, as on its card in a
 * channel (ws_message_present()). The Workspace's switch changes nothing:
 * both answers are among ws_mail_actions_without_workspace(), which the
 * SMS branch asks.
 *
 * @param array|null $box          ws_mail_boxes row
 * @param array      $conversation ws_mail_conversations row
 * @param int        $now
 * @return array phone ('' for an e-mail or a removed box | whatsapp | sms |
 *               none: an SMS that cannot be answered, since SMS is not set up
 *               with a provider that receives customers' messages), window
 *               (seconds left to answer in, 0 once they passed and for '' and
 *               none)
 */
function ws_mail_pane_phone_reply($box, $conversation, $now)
{
    if (!ws_mail_box_is_phone($box)) {
        return array('phone' => '', 'window' => 0);
    }

    $transport = (string) $box['transport'];

    if (($transport === 'sms') && (!ws_mail_phone_sms_offered()
        || !(ws_enabled() || in_array('ws_sms_reply', ws_mail_actions_without_workspace(), true)))) {
        return array('phone' => 'none', 'window' => 0);
    }

    return array('phone' => $transport, 'window' => ws_mail_phone_window($conversation, $now, $transport));
}

/**
 * What the screen's script needs to answer and change a conversation from
 * the pane: the people of its channel for Held by, and its status (none for
 * a plain box, ws_mail_box_is_support()).
 *
 * @param array $pane   ws_mail_pane()
 * @param array $viewer
 * @return array reply (the conversation id, 0 when the person may not
 *               write), reply_off (why the box cannot send, '' when it
 *               can), phone (ws_mail_pane_phone_reply(), '' for e-mail),
 *               phone_window, to, channel_id, state, members, others (how many
 *               Reply to all adds, mail_reply.php), seen
 */
function ws_mail_pane_tools($pane, $viewer)
{
    $conversation = $pane['conversation'];
    $members = array();
    $others = 0;
    $box = null;

    if ($pane['can_post']) {
        $ids = (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $pane['channel']['id'] . "' ORDER BY user_id LIMIT 100");

        foreach (ws_people($ids) as $person) {
            $members[] = array('id' => (int) $person['id'], 'name' => (string) $person['name']);
        }

        // A disabled account, or a member who left the team, cannot be given
        // the conversation (ws_mail_holder_refusal()).
        $members = ws_mail_holder_choices($members, ws_disabled_ids($ids), ws_team_ids());

        $box = ws_mail_box((int) $conversation['box_id']);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');
        $conversation['customer_email'] = pg_support_request_address_now($conversation);

        if ($box) {
            $others = count(ws_mail_answer_others(ws_mail_reply_answered((int) $conversation['id']), (string) $conversation['customer_email'],
                (string) $box['address'], array_merge(ws_mail_answer_aliases($box), pg_support_request_addresses($conversation))));
        }
    }

    // A WhatsApp or SMS conversation is answered the way it came, as on its
    // card, never by e-mail.
    $phone = ws_mail_pane_phone_reply($box, $conversation, time());
    $state = $pane['can_post'] ? ws_mail_state_offer(array('conversation' => $conversation, 'support' => ws_mail_box_is_support($box)), (int) $conversation['id'], (int) $viewer['id']) : null;

    // The pane's Priority select beside the status and holder, once the
    // column is there (mail_priority.php); a channel's card has none.
    if (is_array($state) && function_exists('ws_mail_priority_ready') && ws_mail_priority_ready()) {
        $state['priority'] = ws_mail_priority_of($conversation);
    }

    return array(
        'reply'      => $pane['can_post'] ? (int) $conversation['id'] : 0,
        // Why the box cannot send now: Reply is drawn disabled with it.
        'reply_off'  => ($pane['can_post'] && ($phone['phone'] === '')) ? ws_mail_reply_off($box, (string) $conversation['customer_email'], ws_mail_reply_site_domain()) : '',
        'phone'      => $phone['phone'],
        'phone_window' => $phone['window'],
        'to'         => (string) $conversation['customer_email'],
        'channel_id' => (int) $pane['channel']['id'],
        'state'      => $state,
        'members'    => $members,
        'others'     => $others,
        // The newest mail this pane shows (ws_mail_reply_moved()).
        'seen'       => (int) ($pane['last_id'] ?? 0),
        // Remind me later, for whoever reads it (mail_remind.php).
        'remind'     => function_exists('ws_mail_remind_tool')
            ? ws_mail_remind_tool(!empty($viewer['member']), ws_mail_remind_ready(), ws_mail_remind_waiting((int) $viewer['id'], (int) $conversation['id'])) : null,
    );
}

/**
 * The texts of the screen's script (assets/js/workspace_mail.js).
 *
 * @return array key => text
 */
function ws_mail_screen_js_strings()
{
    return array(
        'close'      => lang('Close'),
        'loading'    => lang('Loading…'),
        'read_all'   => lang('All e-mails are marked as read.'),
        'draft_deleted' => lang('The draft was deleted.'),
        // The Drafts view once its last row went, as ws_mail_drafts_view_html() says it.
        'draft_none'    => lang('No draft.'),
        'search_none'   => lang('Nothing matched your search. Try fewer or different words.'),
        'draft_saved'   => lang('The draft was saved.'),
        'draft_save'    => lang('Save draft'),
        'draft_delete'  => lang('Delete this draft? It is not sent and cannot be brought back.'),
        'delete'        => lang('Delete'),
        'checking'   => lang('Checking e-mail…'),
        'not_found'  => lang('This conversation cannot be opened.'),
        'state_saved'  => lang('The conversation\'s status was saved.'),
        'holder_saved' => lang('The conversation\'s holder was saved.'),
        'priority_saved' => lang('The conversation\'s priority was saved.'),
        // The main menu's unread number, as output_menu() titles it.
        'menu_unread' => ws_js_template('{var:1} unread e-mail conversation(s)', 1),
    );
}
