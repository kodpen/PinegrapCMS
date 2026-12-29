<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the state of an e-mail conversation and the mailbox's
 * automatic "request received" answer. A conversation is open, waiting
 * for the customer (after the team answered) or closed; a new mail from
 * the customer opens it again. One person holds it: whoever takes it, or a
 * member of its channel it is given to, who is told. A box may set the time
 * its first answer is due, and may answer a new conversation once by
 * itself, off unless switched on, with a text of its own. It may also set
 * the time a conversation is due to be closed, shown on the Incoming
 * e-mail screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

/** The longest automatic answer, in characters. */
define('WS_MAIL_AUTO_REPLY_MAX', 5000);

/** One automatic answer per sender and box in this many seconds. */
define('WS_MAIL_AUTO_REPLY_EVERY', 86400);

/** A mail written longer ago than this gets no automatic answer (seconds). */
define('WS_MAIL_AUTO_REPLY_LATE', 7 * 86400);

/** The longest first-response target a box may set, in hours (30 days). */
define('WS_MAIL_FIRST_REPLY_MAX', 720);

/** The longest resolve-by target a box may set, in hours (90 days). */
define('WS_MAIL_RESOLVE_MAX', 2160);

/**
 * The states of a conversation and their words.
 *
 * @return array status => label
 */
function ws_mail_statuses()
{
    return array(
        'open'    => lang('Open'),
        'waiting' => lang('Waiting for the customer'),
        'closed'  => lang('Closed'),
    );
}

/**
 * The box form's "Support box" switch. A new box starts as one; the form's
 * script turns it off while the new box is kept in the mailbox itself,
 * until the person sets it.
 *
 * @param string     $prefix
 * @param array|null $box
 * @return string HTML
 */
function ws_mail_support_field($prefix, $box)
{
    return '
                <div class="md:col-12">
                    <div class="d-flex align-items-center gap-3">
                        <input class="pg-switch" type="checkbox" name="support" value="1" id="' . $prefix . 'support"' . (ws_mail_box_is_support($box) ? ' checked' : '')
                            . ($box ? '' : ' data-ws-mail-new') . '>
                        <label for="' . $prefix . 'support">' . h(lang('Support box')) . '</label>
                    </div>
                    <div class="pg-field-help">' . h(lang('Its conversations get a status, a holder and a first-answer time.')) . '</div>
                </div>';
}

/**
 * What a conversation's card shows of its state: the status, who holds it,
 * and when the first answer is due or that it is overdue; on the Incoming
 * e-mail screen also when it is due to be closed.
 *
 * @param array  $conversation  ws_mail_conversations row
 * @param string $assignee      the name of the person who holds it, '' for nobody
 * @param int    $hours         the box's first-response target, 0 for none
 * @param int    $now
 * @param int    $resolve_hours the box's resolve-by target, 0 for none or not shown
 * @return string HTML
 */
function ws_mail_status_html($conversation, $assignee, $hours = 0, $now = 0, $resolve_hours = 0)
{
    $status = (string) ($conversation['status'] ?? 'open');
    $statuses = ws_mail_statuses();
    $themes = array('open' => 'theme-primary', 'waiting' => 'theme-warning', 'closed' => 'theme-secondary');

    if (!isset($statuses[$status])) {
        $status = 'open';
    }

    $html = '<span class="badge ' . $themes[$status] . ' ms-1">' . h($statuses[$status]) . '</span>';

    if ((string) $assignee !== '') {
        $html .= '<span class="ms-1"><i class="bi bi-person-check me-1" aria-hidden="true"></i>' . h($assignee) . '</span>';
    }

    // Status and holder in one part, which a channel's card leaves out once
    // its status pill shows both (workspace_mail.js).
    return '<span class="ws-mail-card-state">' . $html . '</span>' . ws_mail_first_reply_html($conversation, $hours, $now) . ws_mail_resolve_html($conversation, $resolve_hours, $now);
}

/**
 * What a reader who may answer can change on a conversation's card: its
 * status, and whether they hold it.
 *
 * @param array|null $item   ws_mail_items_map() entry
 * @param int        $offer  ws_mail_reply_offer() (0: not the card, or may not answer)
 * @param int        $viewer_id
 * @return array|null status, mine (bool), taken (bool), assignee (user id,
 *                    0 for nobody), me (the viewer's id), last_in; null for none
 */
function ws_mail_state_offer($item, $offer, $viewer_id)
{
    $conversation = is_array($item) ? $item['conversation'] : null;

    // A plain box's conversation has no status or holder to change.
    if (((int) $offer <= 0) || !is_array($conversation) || !($item['support'] ?? true)) {
        return null;
    }

    $assignee = (int) ($conversation['assignee_id'] ?? 0);

    return array(
        'status'   => (string) ($conversation['status'] ?? 'open'),
        'mine'     => ($assignee > 0) && ($assignee === (int) $viewer_id),
        'taken'    => $assignee > 0,
        'assignee' => $assignee,
        'me'       => (int) $viewer_id,
        // The customer's newest mail on this screen (ws_mail_state_stale()).
        'last_in'  => (int) ($conversation['last_in_at'] ?? 0),
    );
}

/**
 * Whether a change was made on an old screen: closing, or waiting for the
 * customer, while a mail of theirs came that the screen did not show would
 * take that mail off the list of what is still to be answered; a holder
 * chosen over one the screen did not show would take the conversation from
 * a colleague without a word. A caller that names neither is not asked.
 * Pure.
 *
 * @param array $conversation the row as it is now
 * @param array $changes      status, assign; seen_in (the last_in the screen
 *                            showed), holder_was (the holder it showed)
 * @return string '' | moved | holder_moved
 */
function ws_mail_state_stale($conversation, $changes)
{
    if (isset($changes['seen_in']) && ctype_digit((string) $changes['seen_in']) && in_array((string) ($changes['status'] ?? ''), array('waiting', 'closed'), true)
        && ((int) $conversation['last_in_at'] > (int) $changes['seen_in'])) {
        return 'moved';
    }

    $assign = (string) ($changes['assign'] ?? '');
    $holder = (int) $conversation['assignee_id'];

    if (($assign !== '') && ($assign !== (string) $holder) && isset($changes['holder_was']) && ctype_digit((string) $changes['holder_was'])
        && ($holder !== (int) $changes['holder_was'])) {
        return 'holder_moved';
    }

    return '';
}

/**
 * Changes a conversation's status or holder: status open | waiting |
 * closed; assign 'me' (the viewer takes it), 'none' (nobody holds it) or a
 * person's id, who must be able to write in the channel too and is told.
 * Whoever may write in the conversation's channel may do both.
 *
 * @param array $viewer
 * @param int   $conversation_id
 * @param array $changes status, assign (each optional)
 * @return array ok, error (no_access | status | assignee | nothing | moved | holder_moved)
 */
function ws_mail_conversation_set($viewer, $conversation_id, $changes)
{
    $checked = ws_mail_conversation_check($viewer, $conversation_id, $changes);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error']);
    }

    $conversation = $checked['conversation'];
    $channel = $checked['channel'];
    $set = array();

    foreach ($checked['fields'] as $column => $value) {
        $set[] = $column . " = '" . e((string) $value) . "'";
    }

    // Two people who take it at the same moment: the second is told.
    db("UPDATE ws_mail_conversations SET " . implode(', ', $set) . " WHERE id = '" . (int) $conversation['id'] . "'"
        . (isset($checked['fields']['assignee_id']) ? " AND assignee_id = '" . (int) $conversation['assignee_id'] . "'" : ''));

    if (isset($checked['fields']['assignee_id']) && (mysqli_affected_rows(db::$con) < 1)) {
        return array('ok' => false, 'error' => 'holder_moved');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');
    pg_support_request_address_follow((int) $conversation['id']);

    $card = ws_message((int) $conversation['message_id']);

    // The card is drawn again for everybody reading the channel.
    if ($card && ((int) $card['deleted_at'] === 0)) {
        ws_message_touch((int) $card['id']);
    }

    // The person it was given to hears of it; who takes it knows already.
    $holder = (int) ($checked['fields']['assignee_id'] ?? 0);

    if (($holder > 0) && ($holder !== (int) $viewer['id'])) {
        ws_notify($holder, 'mail_assigned', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $conversation['message_id'], 'actor_id' => (int) $viewer['id']));
    }

    // Taken, given or closed: the people of the box need not look any more.
    ws_mail_notice_settle($conversation, $checked['fields']);

    // It went to a stand-in: its channel says for whom.
    if (function_exists('ws_mail_away_given_line')) {
        ws_mail_away_given_line($conversation, $channel, (int) ($checked['meant_for'] ?? 0), $holder);
    }

    // Closed: subscribers and the satisfaction surveys that follow a mail
    // conversation hear it (ids only, as workspace.mail.received). Opened
    // again: a survey still waiting for it is not sent.
    $closed = ws_mail_conversation_closed_event($conversation, $checked['fields'], (int) $viewer['id']);

    if ($closed !== null) {
        pg_announce('workspace.mail.closed', $closed);
    } elseif (((string) $conversation['status'] === 'closed') && isset($checked['fields']['status']) && function_exists('pg_feedback_cancel_record')) {
        pg_feedback_cancel_record('conversation', (int) $conversation['id']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * What workspace.mail.closed carries when a change closes a conversation
 * that was not closed; null for any other change. Pure.
 *
 * @param array $conversation the row before the change
 * @param array $fields       ws_mail_conversation_changes() fields
 * @param int   $viewer_id    who closed it
 * @return array|null
 */
function ws_mail_conversation_closed_event($conversation, $fields, $viewer_id)
{
    if ((($fields['status'] ?? '') !== 'closed') || ((string) ($conversation['status'] ?? '') === 'closed')) {
        return null;
    }

    return array(
        'conversation_id' => (int) $conversation['id'],
        'channel_id'      => (int) $conversation['channel_id'],
        'message_id'      => (int) $conversation['message_id'],
        'box_id'          => (int) $conversation['box_id'],
        'assignee_id'     => (int) ($fields['assignee_id'] ?? $conversation['assignee_id']),
        'closed_by'       => (int) $viewer_id,
    );
}

/**
 * Whether this person may make this change, and what it writes; writes
 * nothing. Shared by the panel and the external API's dry run.
 *
 * @param array $viewer
 * @param int   $conversation_id
 * @param array $changes status, assign, priority (each optional); as_it_was
 *                       true when an Undo gives the holder back, who then
 *                       holds it again even while away; seen_in and
 *                       holder_was, what the person's screen showed
 *                       (ws_mail_state_stale())
 * @return array ok, error (no_access | status | assignee | priority | nothing | moved | holder_moved), conversation, channel, fields
 */
function ws_mail_conversation_check($viewer, $conversation_id, $changes)
{
    $out = array('ok' => false, 'error' => 'no_access', 'conversation' => null, 'channel' => null, 'fields' => array());
    $conversation = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $conversation_id . "'");
    $channel = is_array($conversation) && $conversation ? ws_channel((int) $conversation['channel_id']) : null;

    if (!$channel || !ws_mail_can_answer($viewer, $channel)) {
        return $out;
    }

    $assign = (string) ($changes['assign'] ?? '');
    // Who it is given to when a stand-in may hold it for them; answered as
    // meant_for beside the fields.
    $meant_for = 0;

    // Somebody else holds it only where they may answer it, and only with
    // an account that can still sign in. The current holder sent back is no
    // change, so a since-disabled account does not block the rest of it.
    if (ctype_digit($assign) && ((int) $assign > 0) && ((int) $assign !== (int) $viewer['id'])) {
        $person = pg_user_id_is_keeper($assign) ? null : ws_change_viewer_for_id((int) $assign);
        $current = ((int) $assign === (int) $conversation['assignee_id']);
        $refusal = ws_mail_holder_refusal($person, ws_disabled_ids(array((int) $assign)) !== array(), is_array($person) && ws_mail_can_answer($person, $channel), $current);

        if ($refusal !== '') {
            return array_merge($out, array('error' => $refusal));
        }
    }

    // Given to somebody who is away: their stand-in holds it, where the
    // stand-in may answer (mail_away.php). Taking it oneself stays.
    if (ctype_digit($assign) && ((int) $assign > 0) && ((int) $assign !== (int) $viewer['id']) && empty($changes['as_it_was']) && function_exists('ws_mail_away_stand_in')) {
        $meant_for = (int) $assign;
        $changes['assign'] = (string) ws_mail_away_stand_in($meant_for, $channel);
    }

    // The priority is kept only once its column is there (mail_priority.php).
    if (!function_exists('ws_mail_priority_ready') || !ws_mail_priority_ready()) {
        unset($changes['priority']);
    }

    $changed = ws_mail_conversation_changes($conversation, $changes, (int) $viewer['id'], time());

    if (!$changed['ok']) {
        return array_merge($out, array('error' => $changed['error']));
    }

    $stale = ws_mail_state_stale($conversation, $changes);

    if ($stale !== '') {
        return array_merge($out, array('error' => $stale));
    }

    // Opened again, it is not left with somebody who is gone (gone_work.php).
    if (ws_mail_reopen_asks_holder($conversation, $changed['fields']) && !ws_user_in_team_now((int) $conversation['assignee_id'])) {
        $changed['fields']['assignee_id'] = 0;
    }

    return array('ok' => true, 'error' => '', 'conversation' => $conversation, 'channel' => $channel, 'fields' => $changed['fields'], 'meant_for' => $meant_for);
}

/**
 * Does a change open a closed conversation in the name it was closed with?
 * Whoever that is may be gone since. Pure.
 *
 * @param array $conversation the row before the change
 * @param array $fields       ws_mail_conversation_changes() fields
 * @return bool
 */
function ws_mail_reopen_asks_holder($conversation, $fields)
{
    return ((string) $conversation['status'] === 'closed') && isset($fields['status']) && ((string) $fields['status'] !== 'closed')
        && !isset($fields['assignee_id']) && ((int) $conversation['assignee_id'] > 0);
}

/**
 * Why a person may not be given a conversation, or '' when they may. A
 * disabled account keeps its role, so ws_rights() still calls it a member:
 * the account's state is asked apart. Pure.
 *
 * @param array|null $person     ws_change_viewer_for_id()
 * @param bool       $disabled   the account is disabled
 * @param bool       $may_answer ws_mail_can_answer() in the channel
 * @param bool       $current    they already hold it: sending them back
 *                               changes nothing, so their account's state
 *                               is not asked
 * @return string '', 'assignee' or 'assignee_disabled'
 */
function ws_mail_holder_refusal($person, $disabled, $may_answer, $current = false)
{
    if (!is_array($person) || empty($person['member']) || !$may_answer) {
        return 'assignee';
    }

    return ($disabled && !$current) ? 'assignee_disabled' : '';
}

/**
 * The people a holder select offers: the given ones without the disabled
 * accounts and, given the team, without whoever left it: they stay a
 * channel's member, but may no longer answer in it. Pure.
 *
 * @param array[]    $people   id, name
 * @param int[]      $disabled ids of disabled accounts
 * @param int[]|null $team     ids of the team, null not to ask
 * @return array[]
 */
function ws_mail_holder_choices($people, $disabled, $team = null)
{
    $off = array_flip(array_map('intval', (array) $disabled));
    $in = ($team === null) ? null : array_flip(array_map('intval', (array) $team));
    $out = array();

    foreach ((array) $people as $person) {
        if (!isset($off[(int) $person['id']]) && (($in === null) || isset($in[(int) $person['id']]))) {
            $out[] = $person;
        }
    }

    return $out;
}

/**
 * The columns a conversation change writes. Pure.
 *
 * @param array $conversation
 * @param array $changes   status, assign, priority (1..4)
 * @param int   $viewer_id
 * @param int   $now
 * @return array ok, error, fields (column => value)
 */
function ws_mail_conversation_changes($conversation, $changes, $viewer_id, $now)
{
    $set = array();

    if (isset($changes['status']) && ((string) $changes['status'] !== '')) {
        $status = (string) $changes['status'];

        if (!isset(ws_mail_statuses()[$status])) {
            return array('ok' => false, 'error' => 'status', 'fields' => array());
        }

        if ($status !== (string) $conversation['status']) {
            $set['status'] = $status;
            $set['closed_at'] = ($status === 'closed') ? (int) $now : 0;
        }
    }

    $assign = (string) ($changes['assign'] ?? '');

    // A person's id; the viewer's own is 'me'.
    if (ctype_digit($assign) && ((int) $assign > 0)) {
        $assign = ((int) $assign === (int) $viewer_id) ? 'me' : (string) (int) $assign;

        if (($assign !== 'me') && ((int) $conversation['assignee_id'] !== (int) $assign)) {
            $set['assignee_id'] = (int) $assign;
        }
    }

    if (($assign === 'me') && ((int) $conversation['assignee_id'] !== (int) $viewer_id)) {
        $set['assignee_id'] = (int) $viewer_id;
    } elseif (($assign === 'none') && ((int) $conversation['assignee_id'] > 0)) {
        $set['assignee_id'] = 0;
    }

    if (isset($changes['priority']) && function_exists('ws_mail_priority_change')) {
        $priority = ws_mail_priority_change($conversation, $changes['priority']);

        if (!$priority['ok']) {
            return array('ok' => false, 'error' => $priority['error'], 'fields' => array());
        }

        $set += $priority['fields'];
    }

    if (!$set) {
        return array('ok' => false, 'error' => 'nothing', 'fields' => array());
    }

    $set['updated_at'] = (int) $now;

    return array('ok' => true, 'error' => '', 'fields' => $set);
}

/**
 * Words for a reason a conversation was not changed.
 *
 * @param string $error
 * @return string
 */
function ws_mail_conversation_error_text($error)
{
    $texts = array(
        'no_access' => lang('You cannot write in this conversation\'s channel.'),
        'status'    => lang('That status is not known.'),
        'assignee'  => lang('That person cannot write in this conversation\'s channel.'),
        'assignee_disabled' => lang('That person\'s account is disabled.'),
        'priority'  => lang('That priority is not known.'),
        'moved'     => lang('The customer wrote again meanwhile. Read their e-mail first; the status was not changed.'),
        'holder_moved' => lang('A colleague changed who holds this conversation meanwhile. Your change was not made.'),
        'nothing'   => lang('Nothing was changed.'),
    );

    return $texts[$error] ?? $texts['nothing'];
}

/**
 * The texts of the conversation's controls (assets/js/workspace_mail.js).
 *
 * @return array key => text
 */
function ws_mail_status_js_strings()
{
    $strings = array(
        'mail_status'  => lang('Status'),
        'mail_holder'  => lang('Held by'),
        'mail_nobody'  => lang('Nobody'),
        'mail_me'      => lang('Me'),
        'mail_other'   => lang('Somebody else'),
        'mail_priority' => lang('Priority'),
    );

    foreach (ws_mail_statuses() as $key => $label) {
        $strings['mail_status_' . $key] = $label;
    }

    foreach (function_exists('ws_mail_priorities') ? ws_mail_priorities() : array() as $key => $label) {
        $strings['mail_priority_' . $key] = $label;
    }

    return $strings;
}

/**
 * The conversation each of these messages is a mail of. A mail's message
 * names its item (ws_mail_message_write()), so both are found by their own
 * numbers; ws_mail_items has no index on message_id.
 *
 * @param int[] $message_ids
 * @return array message id => id, subject, customer_name, customer_email, customer_phone
 */
function ws_mail_message_conversations($message_ids)
{
    $message_ids = ws_rows_ahead_ids($message_ids);

    return $message_ids ? array_column((array) db_items("SELECT m.id AS message_id, c.id, c.subject, c.customer_name, c.customer_email" . (ws_mail_phone_ready() ? ', c.customer_phone' : '') . "
        FROM ws_messages m
        INNER JOIN ws_mail_items i ON i.id = m.sender_id AND i.message_id = m.id
        INNER JOIN ws_mail_conversations c ON c.id = i.conversation_id
        WHERE m.id IN (" . implode(',', $message_ids) . ") AND m.sender_kind = 'mail'"), null, 'message_id') : array();
}

/**
 * An inbox line about a conversation: given to the person (mail_assigned),
 * its customer wrote again on one they hold (mail_customer), or wrote in one
 * nobody holds (mail_unheld). The line's message is the card or the new mail;
 * the body is its subject, or what a customer wrote last by WhatsApp or SMS,
 * for the person the line is shown to alone (ws_inbox_row_visible()). It opens
 * the card in its channel, or the conversation on the E-mails screen when
 * its mailbox is kept in no channel (ws_mail_notice_url()).
 *
 * @param array      $row     ws_inbox row
 * @param string     $actor   the name of who gave it
 * @param string     $channel_name ws_inbox_place()'s: '#name', or a mailbox's name
 * @param string     $base    the panel's address
 * @param array|null $channel the row's channel
 * @return array title, body, url, icon, who, place
 */
function ws_mail_inbox_describe($row, $actor, $channel_name, $base, $channel = null)
{
    $message_id = (int) $row['message_id'];
    $conversation = ($message_id > 0) ? ws_row_ahead('mail_conversation', $message_id) : null;
    $conversation = ($conversation === false) ? (ws_mail_message_conversations(array($message_id))[$message_id] ?? null) : $conversation;
    $customer = is_array($conversation) ? ((trim((string) $conversation['customer_name']) !== '') ? (string) $conversation['customer_name'] : (string) $conversation['customer_email']) : '';
    $phone = is_array($conversation) ? (string) ($conversation['customer_phone'] ?? '') : '';
    $customer = ($customer !== '') ? $customer : (($phone !== '') ? '+' . $phone : lang('The customer'));

    if ((string) $row['kind'] === 'mail_assigned') {
        $title = lang(array('string' => '{var:1} gave you an e-mail conversation in {var:2}', 'vars' => array($actor, $channel_name)));
    } elseif ((string) $row['kind'] === 'mail_unheld') {
        // A mailbox kept in no channel is named as a mailbox.
        $title = ws_channel_is_mailbox($channel)
            ? lang(array('string' => '{var:1} wrote to the mailbox {var:2}', 'vars' => array($customer, $channel_name)))
            : lang(array('string' => '{var:1} wrote in {var:2}', 'vars' => array($customer, $channel_name)));
    } else {
        $title = lang(array('string' => '{var:1} wrote again in {var:2}', 'vars' => array($customer, $channel_name)));
    }

    $body = is_array($conversation) ? (string) $conversation['subject'] : '';

    if (($body === '') && ($phone !== '')) {
        $body = ws_mail_notice_phone_body((int) $conversation['id']);
    }

    return array(
        'title' => $title,
        'body'  => $body,
        'url'   => ws_mail_notice_url($base, (int) $row['channel_id'], (int) $row['message_id'], $channel, ws_enabled()),
        'icon'  => 'bi-envelope',
        // The bell's short form (ws_bell_title()): who wrote, and the box.
        'who'   => ((string) $row['kind'] === 'mail_unheld') ? $customer : '',
        'place' => ws_inbox_place($channel, null),
    );
}

/* ---------------------------------------------------------------------------
   The first-response target
   --------------------------------------------------------------------------- */

/**
 * The box's first-response target in hours, 0 for none: settings JSON key
 * first_reply_hours. A plain box has none; its form still shows the one it
 * keeps for the day it is a support box again.
 *
 * @param array|null $box  ws_mail_boxes row
 * @param bool       $kept the kept target, whether or not the box is a support box
 * @return int
 */
function ws_mail_first_reply_hours($box, $kept = false)
{
    $settings = is_array($box) ? json_decode((string) ($box['settings'] ?? ''), true) : null;
    $hours = (is_array($settings) && ($kept || ws_mail_box_is_support($box))) ? (int) ($settings['first_reply_hours'] ?? 0) : 0;

    return max(0, min(WS_MAIL_FIRST_REPLY_MAX, $hours));
}

/**
 * When a conversation's first answer is due: its first mail plus the
 * target, while nobody answered it and it is not closed. Pure. An automatic
 * answer is no answer (first_reply_at stays 0).
 *
 * @param array $conversation ws_mail_conversations row
 * @param int   $hours        the box's target, 0 for none
 * @return int the moment, 0 when nothing is due
 */
function ws_mail_first_reply_due($conversation, $hours)
{
    if (((int) $hours <= 0) || ((int) ($conversation['first_reply_at'] ?? 0) > 0)
        || ((string) ($conversation['status'] ?? 'open') === 'closed') || ((int) ($conversation['first_in_at'] ?? 0) <= 0)) {
        return 0;
    }

    return (int) $conversation['first_in_at'] + (int) $hours * 3600;
}

/**
 * Whether a conversation's first answer is overdue. Pure.
 *
 * @param array $conversation
 * @param int   $hours
 * @param int   $now
 * @return bool
 */
function ws_mail_first_reply_overdue($conversation, $hours, $now)
{
    $due = ws_mail_first_reply_due($conversation, $hours);

    return ($due > 0) && ((int) $now > $due);
}

/**
 * The card's word on the first answer: overdue, or due by when.
 *
 * @param array $conversation
 * @param int   $hours
 * @param int   $now
 * @return string HTML, '' when nothing is due
 */
function ws_mail_first_reply_html($conversation, $hours, $now)
{
    $due = ws_mail_first_reply_due($conversation, $hours);

    if ($due <= 0) {
        return '';
    }

    if (ws_mail_first_reply_overdue($conversation, $hours, $now)) {
        return '<span class="badge theme-danger ms-1"><i class="bi bi-alarm me-1" aria-hidden="true"></i>' . h(lang('First answer overdue')) . '</span>';
    }

    return '<span class="ms-1"><i class="bi bi-alarm me-1" aria-hidden="true"></i>'
        . h(lang(array('string' => 'First answer by {var:1}', 'vars' => ws_time_label($due)))) . '</span>';
}

/**
 * The first-response target's field of a box's form.
 *
 * @param string     $prefix
 * @param array|null $box
 * @return string HTML
 */
function ws_mail_first_reply_field($prefix, $box)
{
    $hours = ws_mail_first_reply_hours($box, true);

    return '
                <div class="md:col-6">
                    <label class="pg-field-label" for="' . $prefix . 'first_reply_hours">' . h(lang('First answer within (hours)')) . '</label>
                    <input class="pg-input" type="number" name="first_reply_hours" id="' . $prefix . 'first_reply_hours" min="0" max="' . WS_MAIL_FIRST_REPLY_MAX . '" value="' . (($hours > 0) ? $hours : '') . '" placeholder="' . h(lang('No target')) . '">
                    <div class="pg-field-help">' . h(lang('Left unanswered longer, a conversation is marked overdue.')) . '</div>
                </div>';
}

/**
 * The first-response target as posted with a box form, checked. Pure.
 *
 * @param array $input first_reply_hours
 * @return array ok, error, hours (0 for none)
 */
function ws_mail_first_reply_input($input)
{
    $value = is_scalar($input['first_reply_hours'] ?? '') ? trim((string) ($input['first_reply_hours'] ?? '')) : '';

    if ($value === '') {
        return array('ok' => true, 'error' => '', 'hours' => 0);
    }

    if (!ctype_digit($value) || ((int) $value > WS_MAIL_FIRST_REPLY_MAX)) {
        return array('ok' => false, 'error' => lang(array('string' => 'The first answer\'s time is a whole number of hours, at most {var:1}.', 'vars' => WS_MAIL_FIRST_REPLY_MAX)), 'hours' => 0);
    }

    return array('ok' => true, 'error' => '', 'hours' => (int) $value);
}

/* ---------------------------------------------------------------------------
   The resolve-by target
   --------------------------------------------------------------------------- */

/**
 * The box's resolve-by target in hours, 0 for none: settings JSON key
 * resolve_hours. Read as the first-answer target is: a plain box has none,
 * its form still shows the one it keeps.
 *
 * @param array|null $box  ws_mail_boxes row
 * @param bool       $kept the kept target, whether or not the box is a support box
 * @return int
 */
function ws_mail_resolve_hours($box, $kept = false)
{
    $settings = is_array($box) ? json_decode((string) ($box['settings'] ?? ''), true) : null;
    $hours = (is_array($settings) && ($kept || ws_mail_box_is_support($box))) ? (int) ($settings['resolve_hours'] ?? 0) : 0;

    return max(0, min(WS_MAIL_RESOLVE_MAX, $hours));
}

/**
 * When a conversation is due to be closed: its first mail plus the target,
 * while it is not closed. Pure. The clock does not stop while the
 * conversation waits for the customer, and a conversation opened again
 * keeps its first mail's time, so it may come back already overdue.
 *
 * @param array $conversation ws_mail_conversations row
 * @param int   $hours        the box's target, 0 for none
 * @return int the moment, 0 when nothing is due
 */
function ws_mail_resolve_due($conversation, $hours)
{
    if (((int) $hours <= 0) || ((string) ($conversation['status'] ?? 'open') === 'closed')
        || ((int) ($conversation['first_in_at'] ?? 0) <= 0)) {
        return 0;
    }

    return (int) $conversation['first_in_at'] + (int) $hours * 3600;
}

/**
 * Whether a conversation is past its resolve-by time. Pure.
 *
 * @param array $conversation
 * @param int   $hours
 * @param int   $now
 * @return bool
 */
function ws_mail_resolve_overdue($conversation, $hours, $now)
{
    $due = ws_mail_resolve_due($conversation, $hours);

    return ($due > 0) && ((int) $now > $due);
}

/**
 * The Incoming e-mail screen's word on the resolve-by time: overdue, or
 * resolve by when.
 *
 * @param array $conversation
 * @param int   $hours
 * @param int   $now
 * @return string HTML, '' when nothing is due
 */
function ws_mail_resolve_html($conversation, $hours, $now)
{
    $due = ws_mail_resolve_due($conversation, $hours);

    if ($due <= 0) {
        return '';
    }

    if (ws_mail_resolve_overdue($conversation, $hours, $now)) {
        return '<span class="badge theme-danger ms-1"><i class="bi bi-hourglass-bottom me-1" aria-hidden="true"></i>' . h(lang('Resolve overdue')) . '</span>';
    }

    return '<span class="ms-1"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>'
        . h(lang(array('string' => 'Resolve by {var:1}', 'vars' => ws_time_label($due)))) . '</span>';
}

/**
 * The resolve-by target's field of a box's form, beside the first answer's.
 *
 * @param string     $prefix
 * @param array|null $box
 * @return string HTML
 */
function ws_mail_resolve_field($prefix, $box)
{
    $hours = ws_mail_resolve_hours($box, true);

    return '
                <div class="md:col-6">
                    <label class="pg-field-label" for="' . $prefix . 'resolve_hours">' . h(lang('Resolve within (hours)')) . '</label>
                    <input class="pg-input" type="number" name="resolve_hours" id="' . $prefix . 'resolve_hours" min="0" max="' . WS_MAIL_RESOLVE_MAX . '" value="' . (($hours > 0) ? $hours : '') . '" placeholder="' . h(lang('No target')) . '">
                    <div class="pg-field-help">' . h(lang('Counted from the first e-mail, also while waiting for the customer; still open later, a conversation is marked overdue.')) . '</div>
                </div>';
}

/**
 * The resolve-by target as posted with a box form, checked. Pure.
 *
 * @param array $input resolve_hours
 * @return array ok, error, hours (0 for none)
 */
function ws_mail_resolve_input($input)
{
    $value = is_scalar($input['resolve_hours'] ?? '') ? trim((string) ($input['resolve_hours'] ?? '')) : '';

    if ($value === '') {
        return array('ok' => true, 'error' => '', 'hours' => 0);
    }

    if (!ctype_digit($value) || ((int) $value > WS_MAIL_RESOLVE_MAX)) {
        return array('ok' => false, 'error' => lang(array('string' => 'The resolve-by time is a whole number of hours, at most {var:1}.', 'vars' => WS_MAIL_RESOLVE_MAX)), 'hours' => 0);
    }

    return array('ok' => true, 'error' => '', 'hours' => (int) $value);
}

/* ---------------------------------------------------------------------------
   The automatic answer
   --------------------------------------------------------------------------- */

/**
 * Whether a new conversation gets the box's automatic answer. Pure: the
 * box is a support box and has it on with a text, the sender was not shown to be forged (an
 * answer to a forged address goes to a stranger), and the sender had none
 * from this box in the last WS_MAIL_AUTO_REPLY_EVERY seconds.
 *
 * @param array  $box    ws_mail_boxes row
 * @param string $auth   the mail's pass | fail | none
 * @param int    $recent automatic answers to this sender in that time
 * @return bool
 */
function ws_mail_auto_reply_due($box, $auth, $recent)
{
    return ws_mail_box_is_support($box)
        && ((int) ($box['auto_reply'] ?? 0) === 1)
        && (trim((string) ($box['auto_reply_text'] ?? '')) !== '')
        && ((string) $auth !== 'fail')
        && ((int) $recent === 0);
}

/**
 * Whether a mail may get an automatic answer at all (the box's, or a
 * holder's away text), from its own headers, as RFC 3834 section 2 asks of
 * a responder: never to a list's mail (List-*), to another automatic answer
 * that carries no Auto-Submitted (X-Autoreply, X-Autorespond, Precedence
 * auto_reply, Exchange's X-Auto-Response-Suppress asking for none), to a
 * null return path, or to an address nobody reads (mailer-daemon, noreply,
 * a list's -request or owner- address). The mail itself still comes in;
 * the loop gate (ws_mail_loop_reason()) has stopped the rest before. Pure.
 *
 * @param array $parsed pg_mail_parse()
 * @return bool
 */
function ws_mail_auto_reply_allowed($parsed)
{
    $headers = (array) ($parsed['headers'] ?? array());
    $first = function ($name) use ($headers) {
        return isset($headers[$name][0]) ? strtolower(trim((string) $headers[$name][0])) : null;
    };

    foreach (array('list-id', 'list-post', 'list-unsubscribe', 'list-subscribe', 'list-help', 'list-owner', 'list-archive',
        'x-autoreply', 'x-autorespond', 'x-autoresponder') as $name) {
        if ($first($name) !== null) {
            return false;
        }
    }

    if ($first('precedence') === 'auto_reply') {
        return false;
    }

    $suppress = preg_split('/[\s,]+/', (string) $first('x-auto-response-suppress'), -1, PREG_SPLIT_NO_EMPTY);

    if (array_intersect($suppress, array('all', 'oof', 'autoreply'))) {
        return false;
    }

    if (($first('return-path') !== null) && (trim((string) $first('return-path'), " \t<>") === '')) {
        return false;
    }

    $from = strtolower(trim((string) ($parsed['from']['email'] ?? '')));
    $local = (string) strtok((string) strstr($from, '@', true), '+');

    return !preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|listserv|majordomo|owner-.+|.+-(request|bounces?|owner))$/', $local);
}

/**
 * Whether a mail was written too long ago for an automatic answer: a box
 * switched on again, or one whose server could not be reached, reads
 * everything that came meanwhile in one go, and "we got your message" weeks
 * late misleads each of its writers. By the mail's own Date; one without a
 * date is answered. Pure.
 *
 * @param array $parsed pg_mail_parse()
 * @param int   $now
 * @return bool
 */
function ws_mail_auto_reply_late($parsed, $now)
{
    $date = (int) ($parsed['date'] ?? 0);

    return ($date > 0) && ($date < (int) $now - WS_MAIL_AUTO_REPLY_LATE);
}

/**
 * Sends the box's automatic answer to the customer of a new conversation,
 * through the box's own route, with Auto-Submitted (RFC 3834) so the
 * customer's own automatic answers stay quiet, and through the mail queue
 * so a mailbox reader never waits on a server. It is kept as an outgoing
 * item without a writer and drawn under the card; it is no first answer,
 * and the conversation stays open.
 *
 * @param array $box
 * @param int   $item_id the mail that opened the conversation
 * @return bool whether it was handed over
 */
function ws_mail_auto_reply($box, $item_id)
{
    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . (int) $item_id . "'");
    $conversation = $item ? db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $item['conversation_id'] . "'") : null;

    if (!$item || !$conversation || !filter_var((string) $conversation['customer_email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Automatic answers only: a person's answer read from the box's Sent
    // folder has no writer either.
    $recent = (int) db_value("SELECT COUNT(*) FROM ws_mail_items
        WHERE box_id = '" . (int) $box['id'] . "' AND " . ws_mail_auto_reply_sql() . "
            AND " . pg_email_address_sql('to_list', (string) $conversation['customer_email']) . " AND created_at > '" . (time() - WS_MAIL_AUTO_REPLY_EVERY) . "'");

    if (!ws_mail_auto_reply_due($box, (string) $item['auth'], $recent)) {
        return false;
    }

    $text = mb_substr(trim((string) $box['auto_reply_text']), 0, WS_MAIL_AUTO_REPLY_MAX);

    // A request of a box answered by e-mail: the customer's signed link to
    // its page, where a guest reads the answers and writes back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');

    // The box's text gives way so the send's own cut never takes the link.
    $url = pg_support_request_box_shown($box) ? pg_support_request_url($conversation) : '';

    if ($url !== '') {
        $text = pg_support_request_auto_reply_text(mb_substr($text, 0, WS_MAIL_AUTO_REPLY_MAX - 500), $url);
    }

    return ws_mail_auto_reply_send($box, $item, $conversation, $text, (string) $conversation['customer_email'], (string) $conversation['customer_name']);
}

/**
 * Sends an automatic answer to a mail and keeps it under the card as an
 * out item with no writer (user_id 0): the box's own answer and a holder's
 * "I am away" text (mail_away.php). Through the box's route (none: nothing
 * sent), queued, threaded like an answer, marked Auto-Submitted.
 *
 * @param array  $box          ws_mail_boxes row
 * @param array  $item         the incoming ws_mail_items row answered
 * @param array  $conversation ws_mail_conversations row
 * @param string $text
 * @param string $to           the address answered
 * @param string $to_name
 * @return bool sent
 */
function ws_mail_auto_reply_send($box, $item, $conversation, $text, $to, $to_name)
{
    $route = ws_mail_reply_route($box, ws_mail_reply_site_domain());

    if (!$route['ok']) {
        return false;
    }

    $conversation_id = (int) $conversation['id'];
    $host = pg_mail_hostname();

    if ($host === '') {
        $host = (string) substr(strrchr((string) $box['address'], '@'), 1);
    }

    $text = mb_substr(trim((string) $text), 0, WS_MAIL_AUTO_REPLY_MAX);
    $message_id = ws_mail_reply_message_id($conversation_id, bin2hex(random_bytes(8)), $host);
    $headers = ws_mail_reply_headers($item, $message_id);
    $subject = ws_mail_reply_subject((string) $item['subject'], $conversation_id);
    $properties = array(
        'to'                 => (string) $to,
        'to_name'            => (string) $to_name,
        'from_name'          => (string) $box['name'],
        'from_email_address' => (string) $box['address'],
        'subject'            => $subject,
        'body'               => ws_mail_reply_body($text, '', (string) $box['name'], null),
        'headers'            => $headers,
        'notify_sender'      => false,
        'auto_submitted'     => true,
        'queue'              => true,
        // Recorded in the conversation as sent, or the customer's next mail
        // would get the same answer beside the kept one.
        'keep_refused'       => 'handed',
    );

    if ($route['smtp']) {
        $properties['smtp'] = $route['smtp'];
    }

    if (!empty($route['connection'])) {
        $properties['connection'] = (int) $route['connection'];
    }

    if (!email($properties)) {
        return false;
    }

    $now = time();
    $references = trim(isset($headers['References']) ? str_replace(array('<', '>'), '', $headers['References']) : '');

    db("INSERT INTO ws_mail_items (box_id, conversation_id, direction, rfc_message_id, rfc_message_hash, in_reply_to, reference_ids,
            from_email, from_name, to_list, subject, body_text, auth, user_id, sent_at, created_at)
        VALUES ('" . (int) $box['id'] . "', '" . $conversation_id . "', 'out', '" . e($message_id) . "', '" . e(ws_mail_hash($message_id, '')) . "',
            '" . e((string) $item['rfc_message_id']) . "', '" . e($references) . "',
            '" . e((string) $box['address']) . "', '" . e(mb_substr((string) $box['name'], 0, 255)) . "', '" . e((string) $to) . "',
            '" . e($subject) . "', '" . e($text) . "', 'pass', 0, '" . $now . "', '" . $now . "')");

    $out_id = (int) mysqli_insert_id(db::$con);
    $card = ws_message((int) $conversation['message_id']);

    if (($out_id > 0) && $card && ((int) $card['deleted_at'] === 0)) {
        $message = ws_mail_message_write((int) $card['channel_id'], (int) $card['id'], $out_id, ws_mail_message_body($text), 0, '', $now);
        db("UPDATE ws_mail_items SET message_id = '" . (int) $message . "' WHERE id = '" . $out_id . "'");
    }

    return true;
}

/**
 * Whether an outgoing item is the box's automatic answer: no writer, and
 * not a mail read from the box's Sent folder (send_state external), which
 * has no writer either.
 *
 * @param array|null $item ws_mail_items row
 * @return bool
 */
function ws_mail_item_is_auto_reply($item)
{
    return is_array($item) && ((string) ($item['direction'] ?? 'in') === 'out') && ((int) ($item['user_id'] ?? 0) === 0)
        && ((string) ($item['send_state'] ?? '') !== 'external');
}

/**
 * The SQL condition matching the automatic answers of ws_mail_items, as
 * ws_mail_item_is_auto_reply() tells one: an out item without a writer,
 * never a mail read from the box's Sent folder (send_state external). Pure.
 *
 * @param bool|null $ready the send state is kept (ws_mail_send_ready()); null asks
 * @return string
 */
function ws_mail_auto_reply_sql($ready = null)
{
    $ready = ($ready === null) ? ws_mail_send_ready() : (bool) $ready;

    return "(direction = 'out' AND user_id = 0" . ($ready ? " AND send_state <> 'external'" : '') . ')';
}

/**
 * The automatic answer's half of a box's form: the switch and the text.
 *
 * @param string     $prefix
 * @param array|null $box
 * @return string HTML
 */
function ws_mail_auto_reply_fields($prefix, $box)
{
    $on = $box && ((int) ($box['auto_reply'] ?? 0) === 1);
    $text = $box ? (string) ($box['auto_reply_text'] ?? '') : '';

    return '
                <div class="md:col-12">
                    <div class="d-flex align-items-center gap-3">
                        <input class="pg-switch" type="checkbox" name="auto_reply" value="1" id="' . $prefix . 'auto_reply"' . ($on ? ' checked' : '') . '>
                        <label for="' . $prefix . 'auto_reply">' . h(lang('Answer new conversations automatically')) . '</label>
                    </div>
                    <div class="pg-field-help">' . h(lang('Sent once to a new conversation\'s customer, at most once a day to an address.')) . '</div>
                </div>
                <div class="md:col-12">
                    <label class="pg-field-label" for="' . $prefix . 'auto_reply_text">' . h(lang('Text of the automatic answer')) . '</label>
                    <textarea class="pg-input" name="auto_reply_text" id="' . $prefix . 'auto_reply_text" rows="4" maxlength="' . WS_MAIL_AUTO_REPLY_MAX . '" placeholder="' . h(lang('Thank you for your e-mail. We have received it and will answer as soon as we can.')) . '">' . h($text) . '</textarea>
                </div>';
}

/**
 * The automatic answer as posted with a box form, checked. Pure.
 *
 * @param array $input auto_reply, auto_reply_text
 * @return array ok, error, auto_reply (0|1), auto_reply_text
 */
function ws_mail_auto_reply_input($input)
{
    $on = !empty($input['auto_reply']) ? 1 : 0;
    $text = trim(str_replace(array("\r\n", "\r"), "\n", is_scalar($input['auto_reply_text'] ?? '') ? (string) ($input['auto_reply_text'] ?? '') : ''));

    if (mb_strlen($text) > WS_MAIL_AUTO_REPLY_MAX) {
        return array('ok' => false, 'error' => lang(array('string' => 'The automatic answer is at most {var:1} characters.', 'vars' => pg_format_number(WS_MAIL_AUTO_REPLY_MAX, 0))), 'auto_reply' => $on, 'auto_reply_text' => $text);
    }

    if ($on && ($text === '')) {
        return array('ok' => false, 'error' => lang('Write the automatic answer, or switch it off.'), 'auto_reply' => $on, 'auto_reply_text' => $text);
    }

    return array('ok' => true, 'error' => '', 'auto_reply' => $on, 'auto_reply_text' => $text);
}
