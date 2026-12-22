<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the fields of a proposed change (changes.php) that are moves
 * rather than stored values: a note kept in a group, a workbook's cells, a
 * flow run, a checklist item ticked. The record holds no value beside them,
 * so such a field has no column in ws_change_types(); here stands which of
 * them change the record on their own and which are given together.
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
 * The fields without a column that change the record on their own, by kind.
 * A field without a column that is not listed is a remark (the reason of a
 * cancellation, the version a file was read as). Pure.
 *
 * @return array kind => string[]
 */
function ws_change_moves()
{
    return array(
        'task'         => array('checklist_add', 'item_checked', 'item_cleared'),
        'flow_state'   => array('run'),
        'note_keep'    => array('group_id', 'channel_id', 'share_channel_id', 'can_edit'),
        'note_group'   => array('position'),
        'message_file' => array('cells', 'paragraphs', 'content', 'copy'),
    );
}

/**
 * Whether an update changes anything: one of its fields has a column, or is
 * a move of its kind. Pure.
 *
 * @param string  $type
 * @param array   $fields the kind's fields (ws_change_types())
 * @param array[] $list   name, from, to
 * @return bool
 */
function ws_change_does_something($type, $fields, $list)
{
    $moves = ws_change_moves()[(string) $type] ?? array();

    foreach ((array) $list as $item) {
        $name = (string) ($item['name'] ?? '');

        if (((string) ($fields[$name][3] ?? '') !== '') || in_array($name, $moves, true)) {
            return true;
        }
    }

    return false;
}

/**
 * What an update still needs beside the fields it holds, for the kinds
 * whose moves take two fields. Pinegrap AI names one field a call, so the
 * first of a pair is kept until the second comes. Pure.
 *
 * @param string   $type
 * @param string[] $names the fields given so far
 * @return string[] each a field, or "a or b" where one of several does
 */
function ws_change_waits_for($type, $names)
{
    $edits = array('cells', 'paragraphs', 'content');
    $pairs = array(
        'note_keep'    => array(
            'share_channel_id' => array(array('can_edit')),
            'can_edit'         => array(array('share_channel_id')),
        ),
        'message_file' => array(
            'version'    => array($edits),
            'replace'    => array(array('version'), $edits),
            'cells'      => array(array('version')),
            'paragraphs' => array(array('version')),
        ),
    );
    $waits = array();

    foreach ((array) $names as $name) {
        foreach ($pairs[(string) $type][(string) $name] ?? array() as $any) {
            if (!array_intersect($any, (array) $names)) {
                $waits[] = implode(' or ', $any);
            }
        }
    }

    return array_values(array_unique($waits));
}
