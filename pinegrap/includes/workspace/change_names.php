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
 * phones), and the decision is read by every member of the channel, also
 * those without the right to see them; ws_quick_create_save() names a
 * contact by its tag alone as well. Pure.
 *
 * @param string $type a kind of ws_change_types()
 * @return bool
 */
function ws_change_decision_private($type)
{
    return in_array((string) $type, array('contact', 'booking'), true);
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

    if ((string) $type !== 'booking') {
        return true;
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
    if ((string) $kind['tag'] !== '') {
        return '<#' . $kind['tag'] . ':' . (int) $record_id . '>';
    }

    $name = (ws_change_decision_private($type) || ((string) $name === '')) ? (string) $label : (string) $name;

    if ($name !== '') {
        return '“' . $name . '” (' . $kind['label'] . ')';
    }

    // The person's own status and quiet hours are one of each, not numbered.
    $numbered = ((int) $record_id > 0) && !in_array((string) $type, ws_ai_pk_own_kinds(), true);

    return $kind['label'] . ($numbered ? ' #' . (int) $record_id : '');
}

/**
 * Whether a decision may name a record by the name it holds. A note, a
 * group of notes, a table's row, a flow and a message's file open to some
 * people only, and the decision is read by the whole channel: they are named
 * in the person's own talk, a file also in the channel its message is in.
 *
 * @param array      $viewer  the person who applies the change
 * @param string     $type
 * @param array|null $record
 * @param array|null $channel where the decision is posted
 * @return bool
 */
function ws_change_decision_named($viewer, $type, $record, $channel)
{
    if (!in_array((string) $type, array('note', 'note_keep', 'note_group', 'table_row', 'flow_state', 'message_file'), true)) {
        return true;
    }

    if (((string) $type === 'message_file') && ((int) ($record['channel_id'] ?? 0) > 0) && ((int) $record['channel_id'] === (int) ($channel['id'] ?? 0))) {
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
    $row = $named ? (array) $record : array();

    foreach ((array) $values as $name => $value) {
        $column = (string) (ws_change_field($kind, (string) $name)[3] ?? '');

        if (is_scalar($value)) {
            $row[($column !== '') ? $column : (string) $name] = $value;
        }
    }

    return ws_change_record_name($type, $row, $kind);
}
