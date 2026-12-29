<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which kinds of change (ws_change_types()) write a text that
 * somebody outside the team reads: a visitor of the site, a customer, a guest
 * of a channel, who a mail goes to. After words from outside
 * (outside_words.php) a job's change of such a kind waits for a person
 * (ws_content_rules_stamp()), and so does a switch that puts an outsider's own
 * text on the site. Every kind of the catalogue is named here once, as waiting
 * or with the reason it does not.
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
 * The kinds, each once. A new kind of change is added to one side:
 * tests/workspace_outside_texts_test.php fails until it is. Pure.
 *
 * @return array waits (kind => its fields that do, null for any text field),
 *               opens (kind of those => switches that, turned on, put on the
 *               site what a visitor wrote), room (kind of those: only while
 *               somebody outside reads the task, ws_outside_texts_task_read()),
 *               goes (kind => why it does not wait), team (kinds of goes
 *               that only the team meets, beside those of room: what the Site
 *               keeper goes on writing by itself, ws_keeper_outside_waits())
 */
function ws_outside_texts_kinds()
{
    $why = function ($reason, $kinds) {
        return array_fill_keys($kinds, $reason);
    };

    return array(
        'waits' => array(
            // An answer under a visitor's comment, a review or a question.
            'comment'   => array('reply'),
            // Its message in the cart, and the code where it has none.
            'offer'     => array('description', 'code'),
            // On its card in a room guests read and on a shared board.
            'task'      => array('title'),
            // Posted in the task's channel.
            'task_file' => array('file_id'),
        ) + array_fill_keys(array(
            // The site's pages, records, shop and pictures.
            'page', 'page_new', 'page_text', 'form', 'record_new', 'product', 'product_new', 'variant_set', 'product_group', 'product_attribute',
            'calendar_event', 'calendar', 'event_location', 'common_region', 'ad', 'auto_dialog', 'menu_item', 'short_link', 'file', 'setting',
            'translation', 'record_translation', 'table_row',
            // What the checkout and a booking page name.
            'shipping_method', 'arrival_date', 'verified_address', 'referral_source', 'country', 'state', 'currency', 'tax_zone', 'booking_room',
            // What a customer reads on a document or in a mail.
            'order', 'return', 'gift_card', 'booking', 'erp_quote', 'erp_invoice', 'mail_reply', 'campaign', 'contact_group',
            // What guests of a channel and people asked to approve read.
            'channel_message', 'channel_file', 'channel_note', 'note_word', 'message_file', 'approval',
            // What a board shared by a link shows.
            'task_copy', 'board_column', 'board_statuses', 'board_import',
        ), null),
        'opens' => array(
            // A comment, a review, a question or a reply from elsewhere.
            'comment' => array('published'),
            // The comments a page has, and those to come with nobody looking.
            'page'    => array('comments', 'comments_publish'),
        ),
        'room' => array('task', 'task_file'),
        // Not every kind that goes is one: a redirect writes no text, but it
        // moves a visitor.
        'team' => array('note', 'task_note', 'review_date', 'record_review_date'),
        'goes' => array(
            'page_publish' => 'its own rule holds it: a job that knows words from outside publishes no page (ws_assist_gate())',
            'form_new'     => 'made as a draft page, which nobody outside opens until a person publishes it',
            'note'         => 'a job only makes a new one, which is one person\'s own until they share it',
        ) + $why('writes no text of its own', array(
            'stock', 'commission', 'cart_quote', 'subscription', 'redirect', 'review_date', 'record_review_date', 'exchange_rates', 'ship_date_adjustment', 'calendar_day',
            'booking_needs', 'group_members', 'translation_update', 'page_restore', 'page_times', 'bundle_publish', 'flow_state', 'keeper_rhythm', 'mail_state',
            'message_mark', 'message_task', 'maintenance_page', 'note_keep', 'note_copy', 'task_item', 'task_repeat', 'task_restore', 'task_timer', 'own_quiet_hours',
        )) + $why('only the team reads it', array(
            'contact', 'erp_account', 'erp_make', 'user', 'channel', 'folder', 'ad_region', 'shipping_zone', 'glossary_term', 'memory', 'memory_record',
            'plan_item', 'own_plan', 'own_status', 'note_group', 'task_note', 'task_note_edit',
            'task_handover', 'task_time', 'board_field',
        )),
    );
}

/**
 * Whether a change writes a text somebody outside the team reads. A deletion
 * writes none; a price or a switch is no text; many records at once have a
 * shape of their own and always do. A kind nobody placed counts as one. Who
 * reads a task is not asked here (ws_outside_texts_task_read()). Pure.
 *
 * @param array $change type, action, fields (a list with name)
 * @return bool
 */
function ws_outside_texts_writes($change)
{
    $type = (string) ($change['type'] ?? '');
    $action = (string) ($change['action'] ?? 'update');
    $kinds = ws_outside_texts_kinds();
    $names = $kinds['waits'][$type] ?? null;

    if (isset($kinds['goes'][$type]) || ($action === 'delete')) {
        return false;
    }

    foreach ((array) ($change['fields'] ?? array()) as $field) {
        $to = is_array($field) ? ($field['to'] ?? ($field['value'] ?? '')) : $field;
        $named = ($names === null) || in_array((string) (is_array($field) ? ($field['name'] ?? '') : ''), $names, true);

        // A file is given by its number.
        if ($named && (is_array($to) || (is_string($to) && (trim($to) !== '')) || (($type === 'task_file') && ((int) $to > 0)))) {
            return true;
        }
    }

    return ($action === 'bulk');
}

/**
 * Whether a change puts on the site what a visitor wrote, as it is: a comment
 * published, a page's comments turned on. Hiding does not. Pure.
 *
 * @param array $change type, fields (a list with name)
 * @return bool
 */
function ws_outside_texts_opens($change)
{
    $names = ws_outside_texts_kinds()['opens'][(string) ($change['type'] ?? '')] ?? array();

    foreach ($names ? (array) ($change['fields'] ?? array()) : array() as $field) {
        if (in_array((string) ($field['name'] ?? ''), $names, true) && !empty($field['to'] ?? ($field['value'] ?? ''))) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a job that knows words from outside leaves this change to a person.
 *
 * @param array $change type, action, record_id, fields (a list with name)
 * @return bool
 */
function ws_outside_texts_waits($change)
{
    if (!ws_outside_texts_writes($change)) {
        return ws_outside_texts_opens($change);
    }

    return !in_array((string) $change['type'], ws_outside_texts_kinds()['room'], true) || ws_outside_texts_task_read($change);
}

/**
 * Whether somebody outside the team reads the task a change writes: its
 * channel, where a repeated task puts its next card, or a room its card stands
 * in is read by guests, or the board of its channel is shared by a link. A
 * new task is read where its card is put, a file where it is posted.
 * A customer asked to approve and an invoice's hours are given the title by
 * the person who sends them.
 *
 * @param array $change type (task, task_file), action, record_id, fields
 * @return bool
 */
function ws_outside_texts_task_read($change)
{
    $given = array_column((array) ($change['fields'] ?? array()), 'to', 'name');
    $first = function ($name) use ($given) {
        return (int) (((array) ($given[$name] ?? array(0)))[0] ?? 0);
    };
    $task_id = ((string) $change['type'] === 'task_file') ? $first('task_id') : (int) ($change['record_id'] ?? 0);
    $channel_id = ($task_id > 0) ? (int) db_value("SELECT channel_id FROM ws_tasks WHERE id = '" . $task_id . "' AND " . ws_task_live_sql()) : $first('channel_id');
    $rooms = array($channel_id);

    if (((string) $change['type'] === 'task') && ($task_id > 0)) {
        $rooms = array_merge($rooms, (array) db_values("SELECT DISTINCT channel_id FROM ws_messages WHERE kind = 'task' AND task_id = '" . $task_id . "' AND deleted_at = 0"));
    }

    foreach (array_unique(array_filter(array_map('intval', $rooms))) as $room) {
        $channel = ws_channel($room);

        if (ws_channel_is_guest($channel) || ws_channel_share_open($channel)) {
            return true;
        }
    }

    return ((string) $change['type'] === 'task') && ($channel_id > 0) && (ws_share_link_board_open($channel_id, time()) !== null);
}
