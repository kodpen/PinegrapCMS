<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The queue helpers Communication › Sends (includes/fn/messages_sends.php)
 * and the SMS templates share: the text message kinds' labels, a status
 * list's labels, a long cell's wrap, the delete question, a time cell, and
 * the delivery failures and sending application keys of Workspace mail
 * rows. The queues themselves are listed on the Sends tab.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The label of each text message kind, one for every pg_sms_kinds() key.
 *
 * @return array kind => label
 */
function pg_sms_queue_list_kinds()
{
    return array(
        'test'      => lang('Test'),
        'order'     => lang('Order'),
        'shipping'  => lang('Shipping update'),
        'otp'       => lang('One-time code'),
        'reminder'  => lang('Reminder'),
        'stock'     => lang('Back in stock'),
        'booking'   => lang('Booking'),
        'flow'      => lang('Automation flow'),
        'reply'     => lang('Answer to a customer'),
        'feedback'  => lang('Survey'),
        'queue'     => lang('Queue'),
        'volunteer' => lang('Volunteer shifts'),
        'marketing' => lang('Marketing'),
    );
}

/**
 * The labels of a status list, for the search box.
 *
 * @param array $statuses status => array(label, class)
 * @return array status => label
 */
function pg_mail_queue_list_status_labels(array $statuses)
{
    $labels = array();

    foreach ($statuses as $status => $badge) {
        $labels[$status] = $badge[0];
    }

    return $labels;
}

/**
 * A long text in a cell: table.chart cells do not wrap and a cell's
 * max-width does not narrow an auto-layout column, so the width limit sits
 * on an inner block that wraps.
 *
 * @param string $html the escaped text
 * @return string
 */
function pg_mail_queue_list_wrap($html)
{
    return '<div class="text-break" style="white-space:normal;min-width:12rem;max-width:28rem;">' . $html . '</div>';
}

/**
 * The delete button's question: a message not yet sent will not be sent;
 * one already sent only leaves the list; one whose outcome is unknown (the
 * provider may have taken it) may already be on the recipient's phone, so
 * deleting it does not stop it.
 *
 * @param string $status the row's status
 * @return string
 */
function pg_mail_queue_list_delete_question($status)
{
    if ((string) $status === 'uncertain') {
        return lang('The message will be deleted from the queue.') . ' ' . lang('It may already have reached the recipient.');
    }

    return ((string) $status === 'sent')
        ? lang('The message will be deleted from the queue.')
        : lang('The message will be deleted from the queue and not sent.');
}

/**
 * A date and time cell's text.
 *
 * @param int $timestamp
 * @return string
 */
function pg_mail_queue_list_time($timestamp)
{
    return prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $timestamp), 'date and time');
}

/**
 * Which sent queue rows a delivery failure answered: a Workspace mail's
 * row names its item in outcome_ref ("<item>:<previous row>",
 * ws_mail_send_ref()); the item is the row's only while its outbox_id is
 * that row (Send again moves it); a bounce is an incoming item with no
 * conversation, a writer and in_reply_to the item's Message-ID in the same
 * box (ws_mail_bounce_store()). Pure: the reads are given.
 *
 * @param array $refs    queue row id => outcome_ref
 * @param array $items   ws_mail_items rows (id, box_id, direction, outbox_id, rfc_message_id)
 * @param array $bounces ws_mail_items rows (box_id, in_reply_to, body_text), oldest first
 * @return array queue row id => the failure's words
 */
function pg_mail_queue_bounce_ties(array $refs, array $items, array $bounces)
{
    $by_id = array();

    foreach ($items as $item) {
        $by_id[(int) $item['id']] = $item;
    }

    $said = array();

    foreach ($bounces as $bounce) {
        $key = (int) $bounce['box_id'] . '|' . (string) $bounce['in_reply_to'];

        if (!isset($said[$key])) {
            $said[$key] = trim((string) $bounce['body_text']);
        }
    }

    $out = array();

    foreach ($refs as $row_id => $ref) {
        if (!preg_match('/^(\d+):\d+$/', (string) $ref, $match) || !isset($by_id[(int) $match[1]])) {
            continue;
        }

        $item = $by_id[(int) $match[1]];
        $key = (int) $item['box_id'] . '|' . (string) $item['rfc_message_id'];

        if (((string) $item['direction'] === 'out') && ((int) $item['outbox_id'] === (int) $row_id)
            && ((string) $item['rfc_message_id'] !== '') && isset($said[$key])) {
            $out[(int) $row_id] = $said[$key];
        }
    }

    return $out;
}

/**
 * The delivery failures of the given sent Workspace queue rows, read for
 * one page of a list: the rows' properties by primary key, their items by
 * primary key, the bounces through idx_conversation (conversation 0).
 * Nothing is stored. A site without the Workspace's mail tables reads none.
 *
 * @param int[] $row_ids mail_outbox ids, sent and of type workspace
 * @return array queue row id => the failure's words
 */
function pg_mail_queue_bounced(array $row_ids)
{
    $row_ids = array_values(array_unique(array_filter(array_map('intval', $row_ids))));

    if (!$row_ids) {
        return array();
    }

    $refs = pg_mail_queue_workspace_refs($row_ids);
    $item_ids = pg_mail_queue_ref_items($refs);

    // A failed read (no ws_mail_items table) returns false: nothing to show.
    $items = $item_ids ? db_items("SELECT id, box_id, direction, outbox_id, rfc_message_id FROM ws_mail_items WHERE id IN (" . implode(',', $item_ids) . ")") : array();

    if (!is_array($items) || !$items) {
        return array();
    }

    $ids = array();

    foreach ($items as $item) {
        if ((string) $item['rfc_message_id'] !== '') {
            $ids[] = "'" . e((string) $item['rfc_message_id']) . "'";
        }
    }

    $bounces = $ids ? db_items("SELECT box_id, in_reply_to, body_text FROM ws_mail_items WHERE conversation_id = 0 AND direction = 'in' AND user_id > 0
        AND in_reply_to IN (" . implode(',', array_unique($ids)) . ") ORDER BY id LIMIT 200") : array();

    return pg_mail_queue_bounce_ties($refs, $items, is_array($bounces) ? $bounces : array());
}

/**
 * Whom the queue rows left for the rest of a message's recipients are for: a
 * row keeps the message's first recipient, who may have it already. Read by
 * primary key, and only the rows that hold somebody who has it.
 *
 * @param int[] $row_ids mail_outbox ids
 * @return array queue row id => the addresses, comma-separated
 */
function pg_mail_queue_missed(array $row_ids)
{
    $row_ids = array_values(array_unique(array_filter(array_map('intval', $row_ids))));
    $rows = $row_ids ? db_items("SELECT id, properties FROM mail_outbox WHERE id IN (" . implode(',', $row_ids) . ") AND properties LIKE '%\"delivered\":%'") : array();

    return pg_mail_queue_missed_of(is_array($rows) ? $rows : array());
}

/**
 * pg_mail_queue_missed() of rows already read. Pure.
 *
 * @param array[] $rows id, properties
 * @return array queue row id => the addresses, comma-separated
 */
function pg_mail_queue_missed_of(array $rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/mail/recipients.php');

    $missed = array();

    foreach ($rows as $row) {
        $people = pg_mail_missed_by('', pg_mail_properties_decode($row['properties']));

        if ($people !== '') {
            $missed[(int) $row['id']] = $people;
        }
    }

    return $missed;
}

/**
 * The outcome_ref of each given queue row a Workspace mail wrote
 * (on_outcome workspace_mail), read by primary key.
 *
 * @param int[] $row_ids mail_outbox ids
 * @return array queue row id => outcome_ref
 */
function pg_mail_queue_workspace_refs(array $row_ids)
{
    $row_ids = array_values(array_unique(array_filter(array_map('intval', $row_ids))));
    $refs = array();

    if (!$row_ids) {
        return $refs;
    }

    foreach ((array) db_items("SELECT id, properties FROM mail_outbox WHERE id IN (" . implode(',', $row_ids) . ")") as $row) {
        $properties = pg_mail_properties_decode($row['properties']);

        if (is_array($properties) && (($properties['on_outcome'] ?? '') === 'workspace_mail') && is_string($properties['outcome_ref'] ?? null)) {
            $refs[(int) $row['id']] = $properties['outcome_ref'];
        }
    }

    return $refs;
}

/**
 * The ws_mail_items ids outcome_refs name ("<item>:<previous row>"), each
 * once. Pure.
 *
 * @param array $refs queue row id => outcome_ref
 * @return int[]
 */
function pg_mail_queue_ref_items(array $refs)
{
    $ids = array();

    foreach ($refs as $ref) {
        if (preg_match('/^(\d+):\d+$/', (string) $ref, $match) && ((int) $match[1] > 0)) {
            $ids[(int) $match[1]] = true;
        }
    }

    return array_keys($ids);
}

/**
 * Which queue rows carry a mail an application key sent by itself: the
 * row's item (outcome_ref) while the item's outbox_id is that row, with its
 * sent_app_id. Pure: the reads are given.
 *
 * @param array $refs  queue row id => outcome_ref
 * @param array $items ws_mail_items rows (id, outbox_id, sent_app_id)
 * @return array queue row id => api_apps id
 */
function pg_mail_queue_sent_app_ties(array $refs, array $items)
{
    $by_id = array();

    foreach ($items as $item) {
        $by_id[(int) $item['id']] = $item;
    }

    $out = array();

    foreach ($refs as $row_id => $ref) {
        if (!preg_match('/^(\d+):\d+$/', (string) $ref, $match) || !isset($by_id[(int) $match[1]])) {
            continue;
        }

        $item = $by_id[(int) $match[1]];

        if (((int) $item['outbox_id'] === (int) $row_id) && ((int) ($item['sent_app_id'] ?? 0) > 0)) {
            $out[(int) $row_id] = (int) $item['sent_app_id'];
        }
    }

    return $out;
}

/**
 * The applications that sent the given Workspace queue rows' mails by
 * themselves, named as they are called now ("an assistant" for one since
 * deleted), read for one page of a list. A site before the column reads
 * none: a failed query would end the request.
 *
 * @param int[] $row_ids mail_outbox ids of type workspace
 * @return array queue row id => the application's name
 */
function pg_mail_queue_sent_apps(array $row_ids)
{
    if (!$row_ids || !pg_schema_has('ws_mail_items', 'sent_app_id')) {
        return array();
    }

    $refs = pg_mail_queue_workspace_refs($row_ids);
    $item_ids = pg_mail_queue_ref_items($refs);
    $items = $item_ids ? db_items("SELECT id, outbox_id, sent_app_id FROM ws_mail_items WHERE id IN (" . implode(',', $item_ids) . ") AND sent_app_id > 0") : array();
    $ties = pg_mail_queue_sent_app_ties($refs, is_array($items) ? $items : array());

    if (!$ties) {
        return array();
    }

    $names = array();

    foreach ((array) db_items("SELECT id, name FROM api_apps WHERE id IN (" . implode(',', array_unique(array_values($ties))) . ")") as $app) {
        $names[(int) $app['id']] = trim((string) $app['name']);
    }

    $out = array();

    foreach ($ties as $row_id => $app_id) {
        $out[$row_id] = (($names[$app_id] ?? '') !== '') ? $names[$app_id] : lang('an assistant');
    }

    return $out;
}

/**
 * The ids of a page's rows to look a delivery failure up for: sent rows of
 * type workspace. Pure.
 *
 * @param array  $records list rows
 * @param string $state   the column holding the status
 * @param string $type    the column holding the mail type
 * @return int[]
 */
function pg_mail_queue_bounce_candidates(array $records, $state, $type)
{
    $ids = array();

    foreach ($records as $record) {
        if ((($record[$state] ?? '') === 'sent') && (($record[$type] ?? '') === 'workspace')) {
            $ids[] = (int) ($record['rid'] ?? $record['id']);
        }
    }

    return $ids;
}

