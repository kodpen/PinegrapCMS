<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the fields of a proposed change (changes.php) that are moves
 * rather than stored values: a note kept in a group, a workbook's cells, a
 * flow run, a checklist item ticked. The record holds no value beside them,
 * so such a field has no column in ws_change_types(); here stands which of
 * them change the record on their own, which are given together, and what is
 * kept with a tick, a column or a refund so that a late approval sees what
 * moved on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_move.php');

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
        'variant_set'  => array('variants', 'axes', 'remove'),
        'group_members' => array('add', 'remove'),
        'task_restore'  => array('restore'),
        'task_item'     => array('item'),
        'message_task'  => array('item'),
        'task_repeat'   => array('end'),
        'task_handover' => array('agent', 'stop'),
        'task_timer'    => array('timer'),
        'board_column'  => array('move'),
        'board_field'   => array('move'),
        'subscription'  => array('move'),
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
 * whose moves take two fields. A call may give one field alone, so the
 * first of a pair is kept until the second comes. Beside a field that rules
 * the second out it waits for nothing: the kind's check refuses it at once.
 * Pure.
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
        // The weight and the sizes are those of the variants added.
        'variant_set' => array_fill_keys(array('weight', 'length', 'width', 'height'), array(array('variants'))),
        // A kept term has no translation, a translated one needs it.
        'glossary_term' => array(
            'keep' => array(array('translation')),
        ),
        'group_members' => array(
            'opt_in' => array(array('add')),
        ),
        'task_handover' => array(
            'instruction' => array(array('agent')),
        ),
        // Whether the customer is told of a booking's move.
        'booking' => array(
            'notify' => array(array('staff_id', 'start_at')),
        ),
        // The person's choice between two contacts of a submission.
        'form' => array(
            'chosen' => array(array('contact')),
        ),
    );
    // What a change holds instead of the field waited for, by kind and field.
    $instead = array(
        'note_keep'     => array_fill_keys(array('share_channel_id', 'can_edit'), array('group_id', 'channel_id')),
        'message_file'  => array(
            'version'    => array('copy'),
            'replace'    => array('copy'),
            'cells'      => array('paragraphs', 'content', 'copy'),
            'paragraphs' => array('cells', 'content', 'copy'),
        ),
        'variant_set'   => array_fill_keys(array('weight', 'length', 'width', 'height'), array('remove')),
        'group_members' => array('opt_in' => array('remove')),
        'task_handover' => array('instruction' => array('stop')),
        'booking'       => array('notify' => array('status', 'reason')),
    );
    $waits = array();

    foreach ((array) $names as $name) {
        if (array_intersect($instead[(string) $type][(string) $name] ?? array(), (array) $names)) {
            continue;
        }

        foreach ($pairs[(string) $type][(string) $name] ?? array() as $any) {
            if (!array_intersect($any, (array) $names)) {
                $waits[] = implode(' or ', $any);
            }
        }
    }

    return array_values(array_unique($waits));
}

/**
 * Whether a field names an item of a task's or a message's checklist by its
 * number. Pure.
 *
 * @param string $type
 * @param string $name
 * @return bool
 */
function ws_change_is_item($type, $name)
{
    return (((string) $type === 'task') && in_array((string) $name, array('item_checked', 'item_cleared'), true))
        || (in_array((string) $type, array('task_item', 'message_task'), true) && ((string) $name === 'item'));
}

/**
 * The words of a task's checklist item, '' when the list has no such item.
 * Pure.
 *
 * @param array $record the task
 * @param int   $number counted from 0
 * @return string
 */
function ws_change_item_words($record, $number)
{
    return (string) (ws_checklist_items((string) ($record['description'] ?? ''))[(int) $number]['text'] ?? '');
}

/**
 * A field of an update as it is kept: with a tick the item's words stand in
 * from, since its number alone would name another item once the list
 * changes; with a column the task's status, since the first column of every
 * status is stored as 0; with a return's refund the order's refunded amount.
 * Pure.
 *
 * @param string $type
 * @param array  $item   name, from, to
 * @param array  $record
 * @return array
 */
function ws_change_item_kept($type, $item, $record)
{
    if (ws_change_is_item($type, $item['name'])) {
        $words = array_map(function ($number) use ($record) {
            return ws_change_item_words($record, $number);
        }, (array) $item['to']);
        $item['from'] = is_array($item['to']) ? $words : $words[0];

        // Beside an item that reads the same, the words do not tell which
        // one was meant once the list changes: the whole list does.
        $all = array_column(ws_checklist_items((string) ($record['description'] ?? '')), 'text');

        if (is_array($item['to']) && (count(array_intersect($all, $words)) > count($words))) {
            $item['from_items'] = $all;
        }
    }

    if (((string) $type === 'task') && ($item['name'] === 'column')) {
        $item['from_status'] = (string) ($record['status'] ?? '');
    }

    // The pages that wait in a bundle: the card names them.
    if ((string) $type === 'bundle_publish') {
        $item['from_pages'] = (string) ($record['__pages'] ?? '');
    }

    // What the order had refunded when a return's refund was proposed: its
    // writer (ws_change_write_return()) compares it, in the refund's words.
    if (((string) $type === 'return') && ($item['name'] === 'amount') && isset($record['__order_refunded'])) {
        $item['from_refunded'] = (int) $record['__order_refunded'];
    }

    // Where a booking stood when its move was proposed.
    if (((string) $type === 'booking') && ws_booking_move_asked(array((string) $item['name'] => true))) {
        $item['from_booking'] = ws_booking_move_state($record);
    }

    // What a subscription renewed, and at what amount, when other goods were
    // proposed for it.
    if (((string) $type === 'subscription') && ($item['name'] === 'move') && ($item['to'] === 'change')) {
        $item['from_goods'] = ws_subscription_change_mark((int) ($record['id'] ?? 0));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // A task's repeat, whom it is with, when it was deleted.
    $state = function_exists('ws_ai_tk_state') ? ws_ai_tk_state($type, (array) $record) : null;

    if ($state !== null) {
        $item['from_state'] = $state;
    }

    return $item;
}

/**
 * Whether the task moved on since a tick or a column was proposed. A
 * proposal kept without the words or the status is not compared. Pure.
 *
 * @param string $type
 * @param array  $item   as ws_change_item_kept() gave it
 * @param array  $record the record now
 * @return bool
 */
function ws_change_item_moved($type, $item, $record)
{
    if (ws_change_is_item($type, $item['name'] ?? '') && (is_string($item['from'] ?? null) || is_array($item['from'] ?? null))) {
        foreach (array_values((array) $item['to']) as $at => $number) {
            if (ws_change_item_words($record, $number) !== (((array) $item['from'])[$at] ?? null)) {
                return true;
            }
        }

        return isset($item['from_items'])
            && (array_column(ws_checklist_items((string) ($record['description'] ?? '')), 'text') !== $item['from_items']);
    }

    if (isset($item['from_pages'])) {
        return (string) ($record['__pages'] ?? '') !== (string) $item['from_pages'];
    }

    if (isset($item['from_booking'])) {
        return ws_booking_move_state($record) !== (string) $item['from_booking'];
    }

    if (isset($item['from_goods'])) {
        return ws_subscription_change_mark((int) ($record['id'] ?? 0)) !== (string) $item['from_goods'];
    }

    if (isset($item['from_state'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        return ws_ai_tk_state($type, (array) $record) !== (string) $item['from_state'];
    }

    return isset($item['from_status']) && ((string) ($record['status'] ?? '') !== (string) $item['from_status']);
}

/**
 * A field's new value as the card, the decision and the API print it: a
 * checklist item by its words, every other value as ws_change_show() does.
 *
 * @param string $type
 * @param array  $item  name, from, to
 * @param int    $limit characters of text shown
 * @param int    $record_id the record changed (ws_change_show())
 * @return string
 */
function ws_change_item_show($type, $item, $limit = 300, $record_id = 0)
{
    $name = (string) ($item['name'] ?? '');

    if (ws_change_is_item($type, $name) && !in_array($item['from'] ?? null, array(null, '', array()), true)) {
        return ws_change_show('task', 'checklist_add', $item['from'], $limit);
    }

    return ws_change_show($type, $name, $item['to'] ?? '', $limit, $record_id);
}
