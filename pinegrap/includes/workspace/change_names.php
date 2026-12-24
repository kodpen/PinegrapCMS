<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who reads the values of a proposed change (changes.php) and
 * what its record is called: on the card, for the reader it is drawn for,
 * and in the decision, which every member of the channel reads. A channel, a
 * note or a file is named only to somebody who may see it; to the others it
 * stays a number.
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
 * Does an applied proposal's decision leave a kind's values out? A contact's
 * and a booking's are a customer's personal data (name, e-mail address,
 * phones), a current account's its tax number, phone and credit limit, a
 * person's own plan's what only they read, and the decision is read by every member of the channel, also
 * those without the right to see them; ws_quick_create_save() names a
 * contact by its tag alone as well. Pure.
 *
 * @param string $type a kind of ws_change_types()
 * @return bool
 */
function ws_change_decision_private($type)
{
    return in_array((string) $type, array('contact', 'booking', 'erp_account', 'own_plan'), true);
}

/**
 * The fields a private kind's decision still names: none tells anything
 * about the customer. Pure.
 *
 * @param string $type
 * @return string[]
 */
function ws_change_decision_open($type)
{
    return ((string) $type === 'booking') ? array('status') : array();
}

/**
 * The fields a decision leaves out of a kind it lists: a new campaign's one
 * more address is a person's, and its contact groups are open to the people
 * who reach them, while the whole channel reads the decision. A task note's
 * and a time entry's words open to whoever sees their task, and a decision
 * is never deleted. A board's names and values stay with the people who read
 * the board, an import's with its channel (ws_ai_bk_left_out()).
 *
 * @param string $type
 * @param bool   $named ws_change_decision_named()
 * @return string[]
 */
function ws_change_decision_left_out($type, $named = true)
{
    $left_out = array(
        'campaign'       => array('contact_group_ids', 'excluded_contact_group_ids', 'email_address'),
        'task_note_edit' => array('text'),
        'task_time'      => array('note'),
    );

    return $left_out[(string) $type] ?? (function_exists('ws_ai_bk_left_out') ? ws_ai_bk_left_out($type, $named) : array());
}

/**
 * Which fields a change says it changed where its record goes by kind and
 * number only (ws_change_decision_named()): their labels, no value. Pure, but
 * for lang().
 *
 * @param array   $kind   the kind (ws_change_types())
 * @param string  $type
 * @param array[] $fields name, from, to
 * @return string[]
 */
function ws_change_decision_changed($kind, $type, $fields)
{
    $out = array();

    foreach ((array) $fields as $item) {
        $name = (string) ($item['name'] ?? '');
        $field = ws_change_field($kind, $name);

        if (($field === null) || in_array($name, ws_change_decision_left_out($type, false), true)
            || (ws_change_decision_private($type) && !in_array($name, ws_change_decision_open($type), true))) {
            continue;
        }

        $out[] = $field[2];
    }

    return $out;
}

/**
 * Whether a bulk change's summary keeps its values and its search words: not
 * for a private kind, nor for one whose record a decision names by kind and
 * number only.
 *
 * @param string $type
 * @return bool
 */
function ws_change_bulk_values_said($type)
{
    return !ws_change_decision_private($type) && ws_change_decision_named(array('id' => 0), $type, null, null);
}

/**
 * Whether a field's new value is shown to each reader as they may see it: a
 * new campaign's contact groups (ws_ai_cn_groups_show()). Pure.
 *
 * @param string $type
 * @param string $name
 * @return bool
 */
function ws_change_reader_field($type, $name)
{
    return ((string) $type === 'campaign') && in_array((string) $name, array('contact_group_ids', 'excluded_contact_group_ids'), true);
}

/**
 * Those fields of a card drawn for one reader, for another place that draws
 * the same change for them (assist_diff.php). Pure.
 *
 * @param string  $type
 * @param array[] $items the card's fields (ws_changes_map())
 * @return string[] name => new value
 */
function ws_change_reader_shown($type, $items)
{
    $out = array();

    foreach ((array) $items as $item) {
        if (ws_change_reader_field($type, (string) ($item['name'] ?? ''))) {
            $out[(string) $item['name']] = (string) $item['to'];
        }
    }

    return $out;
}

/**
 * Whether a reader sees a proposed change's values: they hold the kind's
 * right, and for a booking, which has none, reach that booking on the
 * agenda. One not made yet is seen by the person who asked and by whoever
 * reaches every booking.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $right the kind's right (ws_change_types())
 * @param array  $row   ws_ai_changes
 * @return bool
 */
function ws_change_sees($viewer, $type, $right, $row)
{
    if (((string) $right !== '') && empty($viewer[$right])) {
        return false;
    }

    // A person's own plan: the person it was drafted for, nobody else.
    if ((string) $type === 'own_plan') {
        return ((int) ($viewer['id'] ?? 0) > 0) && ((int) ($row['requested_by'] ?? 0) === (int) $viewer['id']);
    }

    // An e-mail conversation: whoever reads the channel it is kept in.
    if ((string) $type === 'mail_state') {
        return ws_ai_mk_sees($viewer, (int) $row['record_id']);
    }

    if ((string) $type !== 'booking') {
        return (!function_exists('ws_ai_tk_sees') || ws_ai_tk_sees($viewer, (string) $type, $row))
            && (!function_exists('ws_ai_bk_sees') || ws_ai_bk_sees($viewer, (string) $type, $row));
    }

    if ((int) $row['record_id'] > 0) {
        return ws_change_allowed($viewer, 'booking', (int) $row['record_id']);
    }

    return ((int) $row['requested_by'] === (int) $viewer['id']) || (ws_ai_agenda_booking_scope($viewer) === null);
}

/**
 * How a decision names its record: by its tag, else by its name and kind,
 * else by its kind and number. A private kind without a tag goes by $label,
 * which holds nothing of the customer. Pure.
 *
 * @param array  $kind      the kind (ws_change_types())
 * @param string $type
 * @param string $name      the record's name, '' for none
 * @param int    $record_id
 * @param string $label     what the record is called where its kind has no
 *                          name (ws_assist_up_record_label())
 * @return string
 */
function ws_change_decision_name($kind, $type, $name, $record_id, $label = '')
{
    // A deleted task has no tag until it is back.
    $tag = ((string) $kind['tag'] !== '') ? (string) $kind['tag'] : (string) ($kind['done_tag'] ?? '');

    if ($tag !== '') {
        return '<#' . $tag . ':' . (int) $record_id . '>';
    }

    $name = (ws_change_decision_private($type) || ((string) $name === '')) ? (string) $label : (string) $name;

    if ($name !== '') {
        return '“' . $name . '” (' . $kind['label'] . ')';
    }

    // The person's own status, quiet hours and plans are not numbered;
    // an e-mail conversation's number means nothing to a person.
    $numbered = ((int) $record_id > 0) && ((string) $type !== 'mail_state') && !in_array((string) $type, ws_ai_pk_own_kinds(), true);

    return $kind['label'] . ($numbered ? ' #' . (int) $record_id : '');
}

/**
 * Whether a decision may name a record by the name it holds. A note, a
 * group of notes, a table's row, a flow and a message's file open to some
 * people only, and the decision is read by the whole channel: they are named
 * in the person's own talk, a file also in the channel its message is in, an
 * e-mail conversation in the channel it is kept in. A
 * board's column or field is named where its board is read too
 * (ws_ai_bk_named()).
 *
 * @param array      $viewer  the person who applies the change
 * @param string     $type
 * @param array|null $record  the record; for a new one the change's values
 * @param array|null $channel where the decision is posted
 * @return bool
 */
function ws_change_decision_named($viewer, $type, $record, $channel)
{
    if (in_array((string) $type, array('board_column', 'board_field', 'board_statuses'), true)) {
        return ws_ai_bk_named($viewer, $type, $record, $channel);
    }

    if (!in_array((string) $type, array('note', 'note_keep', 'note_group', 'table_row', 'flow_state', 'message_file', 'mail_state', 'own_plan'), true)) {
        return true;
    }

    if (in_array((string) $type, array('message_file', 'mail_state'), true) && ((int) ($record['channel_id'] ?? 0) > 0) && ((int) $record['channel_id'] === (int) ($channel['id'] ?? 0))) {
        return true;
    }

    return ws_ai_pk_own_talk($channel, (int) $viewer['id']);
}

/**
 * The name of a record once a change is made: the one the change gives it,
 * else, where $named, the one it held. Pure.
 *
 * @param array      $kind   the kind (ws_change_types())
 * @param string     $type
 * @param array      $values field => new value
 * @param array|null $record the record before the change
 * @param bool       $named  ws_change_decision_named()
 * @return string
 */
function ws_change_name_after($kind, $type, $values, $record, $named)
{
    // A board's names stay with the people who read it.
    if (!$named && function_exists('ws_ai_bk_scopes') && isset(ws_ai_bk_scopes()[(string) $type])) {
        return '';
    }

    $row = $named ? (array) $record : array();

    foreach ((array) $values as $name => $value) {
        $column = (string) (ws_change_field($kind, (string) $name)[3] ?? '');

        if (is_scalar($value)) {
            $row[($column !== '') ? $column : (string) $name] = $value;
        }
    }

    return ws_change_record_name($type, $row, $kind);
}

/**
 * How the message of an undo names its record, as the decision of the change
 * does: a record put back by ws_change_decision_name(), one taken away, whose
 * tag cannot stand in any more, by its name and number. Without $named, and
 * for a private kind taken away, by its kind and number alone. Pure, but for
 * a setting's heading.
 *
 * @param array      $kind      the kind (ws_change_types())
 * @param string     $type
 * @param string     $action    of the way back: update | delete
 * @param array      $values    field => the value put back
 * @param array|null $record    the record before the undo
 * @param int        $record_id
 * @param string     $label     ws_assist_up_record_label()
 * @param bool       $named     ws_change_decision_named()
 * @return string
 */
function ws_change_undo_name($kind, $type, $action, $values, $record, $record_id, $label, $named)
{
    if ((string) $type === 'setting') {
        return ws_change_setting_heading(array_keys((array) $values));
    }

    if ((string) $action !== 'delete') {
        return ws_change_decision_name($kind, $type, $named ? ws_change_name_after($kind, $type, $values, $record, true) : '', $record_id, $label);
    }

    $name = ($named && !ws_change_decision_private($type)) ? ws_change_record_name($type, (array) $record, $kind) : '';
    $tag = $kind['label'] . (in_array((string) $type, ws_ai_pk_own_kinds(), true) ? '' : ' #' . (int) $record_id);

    return ($name !== '') ? '“' . $name . '” (' . $tag . ')' : $tag;
}

/**
 * What a field that holds a record's number points at: a channel, a file, a
 * contact, a note or a group of notes; '' for any other field. Pure.
 *
 * @param string $type
 * @param string $name
 * @return string channel | file | contact | note | note_group | ''
 */
function ws_change_points_to($type, $name)
{
    $points = array(
        'channel_file' => array('channel_id' => 'channel', 'file_id' => 'file'),
        'task_file'    => array('file_id' => 'file'),
        'memory'       => array('channel_id' => 'channel'),
        'note_keep'    => array('group_id' => 'note_group', 'channel_id' => 'channel', 'share_channel_id' => 'channel'),
        'note_copy'    => array('note_id' => 'note'),
        'channel_note' => array('channel_id' => 'channel'),
        'note_word'    => array('channel_id' => 'channel', 'note_id' => 'note'),
        'board_column' => array('channel_id' => 'channel'),
        'board_field'  => array('channel_id' => 'channel'),
        'board_import' => array('file_id' => 'file'),
        'plan_item'    => array('contact_id' => 'contact'),
    );

    return $points[(string) $type][(string) $name] ?? '';
}

/**
 * The tag a change's field stands for in a message, '' where the record it
 * points at has none. Pure.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string
 */
function ws_change_point_tag($type, $name, $value)
{
    $point = ws_change_points_to($type, $name);

    return (in_array($point, array('channel', 'file', 'contact'), true) && is_scalar($value) && ((int) $value > 0)) ? '<#' . $point . ':' . (int) $value . '>' : '';
}

/**
 * The record a field points at as the card shows it to this reader: null
 * when they may not see it or it is gone, so its number stands.
 *
 * @param array  $viewer
 * @param string $point ws_change_points_to()
 * @param int    $id
 * @param array  $refs  ws_refs_resolve() with the card's tags
 * @return array|null to (words), html ('' when the words alone are shown)
 */
function ws_change_point_show($viewer, $point, $id, $refs)
{
    if (in_array($point, array('channel', 'file', 'contact'), true)) {
        $ref = $refs[$point . ':' . (int) $id] ?? null;

        return (is_array($ref) && !empty($ref['known']))
            ? array('to' => (string) $ref['label'], 'html' => ws_render_inline('<#' . $point . ':' . (int) $id . '>', $refs))
            : null;
    }

    if ($point === 'note') {
        $note = ws_note_for($viewer, (int) $id, 'view');

        return $note ? array('to' => ws_note_lock_name($viewer, $note), 'html' => '') : null;
    }

    if (($point === 'note_group') && ((int) $id <= 0)) {
        return array('to' => lang('No group'), 'html' => '');
    }

    $group = ($point === 'note_group') ? ws_note_group_reached($viewer, (int) $id) : null;

    return $group ? array('to' => (string) $group['name'], 'html' => '') : null;
}

/**
 * The name of the record without a tag an update was proposed on, for a
 * reader who may open it; '' for anybody else and for a kind not named here.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_change_reader_name($viewer, $type, $id)
{
    $id = (int) $id;
    $record = null;

    switch ((string) $type) {
        case 'note':
        case 'note_keep':
            $note = ws_note_for($viewer, $id, 'view');

            return $note ? ws_note_lock_name($viewer, $note) : '';

        case 'note_group':
            $record = ws_note_group_reached($viewer, $id);
            break;

        case 'message_file':
            $message = ws_message($id);
            $channel = (is_array($message) && ((int) $message['deleted_at'] === 0)) ? ws_channel((int) $message['channel_id']) : null;
            $record = ($channel && ws_can_read_channel($viewer, $channel)) ? $message : null;
            break;

        case 'flow_state':
            $record = ws_flow_for($viewer, $id, 'view');
            break;

        case 'mail_state':
            $record = ws_ai_mk_sees($viewer, $id) ? ws_change_record($type, $id) : null;
            break;

        case 'own_plan':
            $record = ws_personal_plan((int) ($viewer['id'] ?? 0), $id);
            break;

        case 'table_row':
            $record = ws_change_record($type, $id);
            $record = (is_array($record) && (ws_wtable_access($viewer, ws_wtable((int) $record['table_id'])) !== '')) ? $record : null;
            break;

        case 'task_note_edit':
        case 'task_time':
        case 'task_restore':
            return ws_ai_tk_name($viewer, (string) $type, $id);

        case 'board_column':
        case 'board_field':
            $record = ws_change_record($type, $id);
            $record = (is_array($record) && ws_can_read_channel($viewer, ws_channel((int) $record['channel_id']))) ? $record : null;
            break;

        case 'plan_item':
            $record = ws_change_record($type, $id);
            $record = (is_array($record) && ws_can_edit_event($viewer, $record)) ? $record : null;
            break;

        case 'menu_item':
        case 'short_link':
        case 'folder':
        case 'calendar':
        case 'campaign':
        case 'contact_group':
        case 'event_location':
        case 'glossary_term':
        case 'group_members':
        case 'bundle_publish':
        case 'ad':
        case 'ad_region':
        case 'auto_dialog':
        case 'common_region':
            $record = ws_change_allowed($viewer, $type, $id) ? ws_change_record($type, $id) : null;
            break;
    }

    return is_array($record) ? ws_change_record_name($type, $record) : '';
}
