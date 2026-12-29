<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task whole in one proposal: the task kind of
 * ws_change_types() with everything the task's screen saves. A new task with
 * its steps, labels, column, due time, estimate, field values, links and the
 * tasks it waits for; on a task that is there, several items added, ticked
 * or cleared in one change, beside a new description. Pinegrap AI reaches it
 * with propose_task and propose_change, Claude and an application with
 * workspace.changes.propose.
 *
 * What a caller sent is first read into the shape the fields keep
 * (ws_task_whole_sent(): a label, a column, a department and a field also by
 * name, an item by its words), then checked with the rights of the person
 * who applies it, when it is proposed and again when it is applied, and
 * written by the functions the task's own screen calls. A part refused
 * refuses the whole; what a change altered is kept, so an Undo puts it back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   What was sent, in the shape the fields keep
   --------------------------------------------------------------------------- */

/**
 * The steps of a checklist as a list of texts: a list, or a text with one
 * item a line, the marks of a list ("- [ ]") left out. Pure.
 *
 * @param mixed $value
 * @return string[]|null null when it is no list of texts
 */
function ws_task_whole_steps($value)
{
    if (is_string($value)) {
        $value = preg_split('/\r\n|\r|\n/', $value);
    }

    if (!is_array($value)) {
        return null;
    }

    $out = array();

    foreach ($value as $one) {
        $one = is_array($one) ? ($one['text'] ?? null) : $one;

        if (!is_scalar($one) || is_bool($one)) {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', (string) $one));
        $text = trim(preg_replace('/^(?:[-*]\s+)?\[[ xX]?\]\s+|^[-*]\s+/u', '', $text));

        if ($text !== '') {
            $out[] = $text;
        }
    }

    return $out;
}

/**
 * The items of a checklist a tick names, each by its number (from 0) or its
 * words. Nothing is guessed: words two items share, a number that is gone
 * and a text that could be either refuse the whole. Pure but for lang().
 *
 * @param array[] $items ws_checklist_items()
 * @param mixed   $value a number, a text, or a list of them
 * @return array items (int[], each once), error
 */
function ws_task_whole_ticks($items, $value)
{
    $fail = function ($error) {
        return array('items' => array(), 'error' => $error);
    };

    if (empty($items)) {
        return $fail(lang('This task has no checklist yet.'));
    }

    if (is_string($value) && preg_match('/^\s*\d+(?:\s*,\s*\d+)+\s*$/', $value)) {
        $value = array_map('intval', explode(',', $value));
    }

    $fold = function ($text) {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $text)));
    };
    $all = implode(', ', array_map(function ($item) {
        return $item['index'] . ' “' . ((mb_strlen($item['text']) > 60) ? mb_substr($item['text'], 0, 59) . '…' : $item['text']) . '”';
    }, $items));
    $out = array();

    foreach (is_array($value) ? $value : array($value) as $one) {
        if (!is_scalar($one) || is_bool($one)) {
            return $fail(lang(array('string' => 'No item of the checklist reads “{var:1}”. Its items are: {var:2}', 'vars' => array('', $all))));
        }

        $number = (is_int($one) || ctype_digit(trim((string) $one))) ? (int) $one : -1;
        $named = isset($items[$number]) ? array($number) : array();

        if (!is_int($one)) {
            foreach ($items as $item) {
                if ($fold($item['text']) === $fold($one)) {
                    $named[] = (int) $item['index'];
                }
            }
        }

        $named = array_values(array_unique($named));

        if (count($named) > 1) {
            return $fail(lang(array('string' => 'More than one item of the checklist may be meant by “{var:1}”. Name the one by its number, counted from 0: {var:2}.', 'vars' => array((string) $one, implode(', ', $named)))));
        }

        if (empty($named)) {
            return $fail(($number >= 0)
                ? lang(array('string' => 'The checklist has no item {var:1}. Its items are: {var:2}', 'vars' => array($number, $all)))
                : lang(array('string' => 'No item of the checklist reads “{var:1}”. Its items are: {var:2}', 'vars' => array((string) $one, $all))));
        }

        $out[$named[0]] = $named[0];
    }

    return array('items' => array_values($out), 'error' => '');
}

/**
 * An estimate in minutes: a number of minutes, or as /task reads one ("1.5
 * saat", "2h", "1 h 30 min"). Pure.
 *
 * @param string $text
 * @return int|null null when it is neither
 */
function ws_task_whole_minutes($text)
{
    $text = trim((string) $text);

    if (($text === '') || ctype_digit($text)) {
        return (int) $text;
    }

    if (!preg_match('/^(?:[0-9]+(?:[.,][0-9]+)?\s*\p{L}+\.?\s*)+$/u', $text)) {
        return null;
    }

    preg_match_all('/([0-9]+(?:[.,][0-9]+)?)\s*(\p{L}+)/u', $text, $parts, PREG_SET_ORDER);
    $total = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach ($parts as $part) {
        $minutes = ws_parse_estimate_words($part[1], $part[2]);

        if ($minutes <= 0) {
            return null;
        }

        $total += $minutes;
    }

    return $total;
}

/**
 * The records a task is linked to as "kind:id", each once: tags, "order:5"
 * or objects of type and id. Pure but for the kinds of record.
 *
 * @param mixed $value
 * @return string[]|null null when one is no record
 */
function ws_task_whole_refs($value)
{
    $value = is_string($value) ? preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) : (isset($value['type']) ? array($value) : $value);
    $out = array();

    foreach (is_array($value) ? $value : array($value) as $one) {
        $one = is_array($one) ? ($one['type'] ?? '') . ':' . (int) ($one['id'] ?? 0) : (is_scalar($one) ? trim((string) $one, " <#>") : '');

        if (!preg_match('/^([a-z_]+):([1-9][0-9]{0,9})$/', $one, $match) || !in_array($match[1], ws_task_ref_kinds(), true)) {
            return null;
        }

        $out[$one] = $one;
    }

    return array_values($out);
}

/**
 * Values for a channel's own task fields by field id: a field also by its
 * name, a choice by its label, each value as its field keeps it, null where
 * it clears the field. One the field does not take is left as sent, for
 * ws_task_fields_check() to refuse in its words. Pure but for lang().
 *
 * @param array[] $fields ws_task_fields()
 * @param array   $sent
 * @return array|string the values, or why not
 */
function ws_task_whole_field_values($fields, $sent)
{
    $out = array();

    foreach ((array) $sent as $key => $value) {
        $found = null;

        foreach ((array) $fields as $field) {
            if (((string) (int) $field['id'] === (string) $key) || (!ctype_digit((string) $key) && ws_label_names_same((string) $field['name'], (string) $key))) {
                $found = $field;
                break;
            }
        }

        if ($found === null) {
            return empty($fields)
                ? lang('This task\'s channel has no task fields of its own.')
                : lang(array('string' => 'This channel has no task field “{var:1}”. Its fields are: {var:2}.', 'vars' => array((string) $key, implode(', ', array_column($fields, 'name')))));
        }

        $column = ws_task_field_column($found);

        foreach (($column['type'] === 'status') ? (array) ($column['options']['choices'] ?? array()) : array() as $choice) {
            if (is_string($value) && ws_label_names_same((string) $choice['label'], $value)) {
                $value = (string) $choice['key'];
                break;
            }
        }

        $cell = ws_wtable_cell_check($column, $value);
        $value = $cell['ok'] ? (($cell['value'] === false) ? null : $cell['value']) : $value;
        // As the stored JSON reads it back, so equal values compare equal.
        $out[(int) $found['id']] = json_decode((string) json_encode($value), true);
    }

    ksort($out);

    return $out;
}

/**
 * The id a value names among rows: a number stays as it is, a name is looked
 * for. Pure.
 *
 * @param array[] $rows  id, name
 * @param mixed   $value
 * @return int|null null for a name that is not there
 */
function ws_task_whole_named($rows, $value)
{
    if (is_int($value) || ctype_digit(trim((string) (is_scalar($value) ? $value : '')))) {
        return (int) $value;
    }

    $value = is_scalar($value) ? trim((string) $value) : '';

    foreach ($rows as $row) {
        if (ws_label_names_same((string) $row['name'], $value)) {
            return (int) $row['id'];
        }
    }

    return null;
}

/**
 * A name that was not found and the names there are, for a refusal. Pure.
 *
 * @param mixed   $value
 * @param array[] $rows id, name
 * @return string[]
 */
function ws_task_whole_names($value, $rows)
{
    return array(is_scalar($value) ? trim((string) $value) : '', empty($rows) ? '—' : implode(', ', array_column($rows, 'name')));
}

/**
 * The fields of a task change as they were sent, read into the shape the
 * kind keeps, in the order the card lists them.
 *
 * @param array      $viewer the person who will apply it
 * @param string     $action create | update
 * @param array|null $record ws_change_record() of the task, for an update
 * @param array      $fields name => value
 * @return array fields, error ('' or why not)
 */
function ws_task_whole_sent($viewer, $action, $record, $fields)
{
    $fields = (array) $fields;
    $fail = function ($error) {
        return array('fields' => array(), 'error' => $error);
    };
    $empty = function ($value) {
        return ($value === null) || ($value === array()) || (is_string($value) && (trim($value) === ''));
    };

    // A new task has one list of steps, whichever name it came under.
    if (($action === 'create') && isset($fields['checklist_add'])) {
        $fields['checklist'] = array_merge((array) ws_task_whole_steps($fields['checklist'] ?? array()), (array) ws_task_whole_steps($fields['checklist_add']));
        unset($fields['checklist_add']);
    }

    foreach (array('checklist', 'checklist_add') as $name) {
        if (!array_key_exists($name, $fields)) {
            continue;
        }

        $steps = ws_task_whole_steps($fields[$name]);
        $type = array('task_items', array(WS_CHANGES_LIST_MAX, 500));

        if (($steps === null) || (!empty($steps) && (ws_task_whole_value($type, $steps) === null))) {
            return $fail(lang(array('string' => 'A checklist is a list of texts: at most {var:1} items of {var:2} characters.', 'vars' => array(WS_CHANGES_LIST_MAX, 500))));
        }

        $fields[$name] = $steps;

        if (empty($steps)) {
            unset($fields[$name]);
        }
    }

    if (($action === 'update') && is_array($record)) {
        $items = ws_checklist_items((string) $record['description']);
        $now = null;
        $named = array();

        foreach (array('item_checked' => true, 'item_cleared' => false) as $name => $checked) {
            if (!array_key_exists($name, $fields) || $empty($fields[$name])) {
                unset($fields[$name]);
                continue;
            }

            $ticks = ws_task_whole_ticks($items, $fields[$name]);

            if ($ticks['error'] !== '') {
                return $fail($ticks['error']);
            }

            if (array_intersect($ticks['items'], $named)) {
                return $fail(lang('An item is either ticked or cleared.'));
            }

            $named = $ticks['items'];
            // An item that already is as asked keeps its tick, and whose it is.
            $now = ($now === null) ? ws_task_whole_ticked($record) : $now;
            $fields[$name] = array_values(array_filter($ticks['items'], function ($item) use ($now, $checked) {
                return $now[$item] !== $checked;
            }));

            if (empty($fields[$name])) {
                unset($fields[$name]);
            }
        }

        if (empty($fields)) {
            return $fail(lang('Nothing in it differs from what the record holds now.'));
        }
    }

    $offered = null;
    $channel_id = ($action === 'create') ? ws_task_whole_channel(((array) ($fields['channel_id'] ?? 0))[0] ?? 0) : (int) ($record['channel_id'] ?? 0);

    foreach (array('labels', 'assignees', 'blocked_by') as $name) {
        if (!array_key_exists($name, $fields)) {
            continue;
        }

        $list = $empty($fields[$name]) ? array() : (is_string($fields[$name]) ? preg_split('/\s*[,;]\s*/', trim($fields[$name]), -1, PREG_SPLIT_NO_EMPTY) : (array) $fields[$name]);

        foreach ($list as $at => $one) {
            if (is_string($one) && preg_match('/^<[@#][a-z]+:([0-9]+)>$/', trim($one), $match)) {
                $one = (int) $match[1];
            }

            if ($name === 'labels') {
                $offered = ($offered === null) ? (ws_labels_ready() ? ws_labels_offered($viewer, $channel_id) : array()) : $offered;
                $id = ws_task_whole_named($offered, $one);

                if ($id === null) {
                    return $fail(lang(array('string' => 'There is no label “{var:1}” for this task. The labels are: {var:2}.', 'vars' => ws_task_whole_names($one, $offered))));
                }

                $one = $id;
            }

            $list[$at] = is_scalar($one) && ctype_digit((string) $one) ? (int) $one : $one;
        }

        $list = array_values(array_unique($list, SORT_REGULAR));
        sort($list);
        $fields[$name] = $list;
    }

    // A column of a board that made none of its own is its status.
    if (array_key_exists('column', $fields) && !$empty($fields['column'])) {
        $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
        $stages = ($channel && ws_can_read_channel($viewer, $channel) && ws_channel_stages_ready()) ? ws_channel_stages_view($channel) : array();
        $stage = is_scalar($fields['column']) ? ws_channel_stage_find($stages, trim((string) $fields['column'])) : null;

        foreach (($stage === null) ? $stages : array() as $one) {
            $stage = (($stage === null) && is_scalar($fields['column']) && ws_label_names_same((string) $one['name'], (string) $fields['column'])) ? $one : $stage;
        }

        if ($stage !== null) {
            $fields['column'] = (int) $stage['id'];

            if (isset($fields['status']) && ($fields['status'] !== (string) $stage['status'])) {
                return $fail(lang('That column stands for another status than the one sent.'));
            }

            if ($fields['column'] === 0) {
                $fields['status'] = (string) $stage['status'];
            }
        } elseif (!is_scalar($fields['column']) || !ctype_digit(trim((string) $fields['column']))) {
            return $fail(lang(array('string' => 'There is no column “{var:1}” on this task\'s board. Its columns are: {var:2}.', 'vars' => ws_task_whole_names($fields['column'], $stages))));
        }
    }

    if (array_key_exists('column', $fields) && ($empty($fields['column']) || ($fields['column'] === 0))) {
        unset($fields['column']);
    }

    if (array_key_exists('department_id', $fields)) {
        $id = $empty($fields['department_id']) ? 0 : ws_task_whole_named(ws_departments(), $fields['department_id']);

        if ($id === null) {
            return $fail(lang(array('string' => 'There is no department “{var:1}”. The departments are: {var:2}.', 'vars' => ws_task_whole_names($fields['department_id'], ws_departments()))));
        }

        $fields['department_id'] = $id;
    }

    if (is_string($fields['estimate_minutes'] ?? null)) {
        $minutes = ws_task_whole_minutes($fields['estimate_minutes']);

        if ($minutes === null) {
            return $fail(lang('Write the estimate in minutes, or as “1.5 h” or “45 min”.'));
        }

        $fields['estimate_minutes'] = $minutes;
    }

    if (isset($fields['due_time']) && is_scalar($fields['due_time'])) {
        $time = ws_task_time_or_null($fields['due_time']);

        if ($time === false) {
            return $fail(lang('Write the time as hour:minute.'));
        }

        $fields['due_time'] = substr((string) $time, 0, 5);
    }

    if (array_key_exists('refs', $fields)) {
        $fields['refs'] = $empty($fields['refs']) ? array() : ws_task_whole_refs($fields['refs']);

        if ($fields['refs'] === null) {
            return $fail(lang('refs is a list of records, each as {type, id} or a tag such as <#order:1045>.'));
        }

        sort($fields['refs']);
    }

    if (array_key_exists('fields', $fields)) {
        $sent = is_string($fields['fields']) ? json_decode($fields['fields'], true) : $fields['fields'];

        if (!is_array($sent) && !$empty($fields['fields'])) {
            return $fail(ws_task_field_error_text('fields_invalid'));
        }

        // A refusal names the fields, so only of a channel the person reads;
        // a task they may change shows its own.
        $reads = ($action === 'update') || (($channel_id > 0) && ws_can_read_channel($viewer, ws_channel($channel_id)));
        $values = ws_task_whole_field_values($reads ? ws_task_fields($channel_id) : array(), (array) $sent);

        if (is_string($values)) {
            return $fail($values);
        }

        $fields['fields'] = ($action === 'create') ? array_filter($values, function ($value) {
            return $value !== null;
        }) : $values;

        if (empty($fields['fields'])) {
            unset($fields['fields']);
        }
    }

    // A new task has nothing to clear.
    if ($action === 'create') {
        foreach (array('labels', 'assignees', 'blocked_by', 'refs') as $name) {
            if (($fields[$name] ?? null) === array()) {
                unset($fields[$name]);
            }
        }
    }

    $order = array_flip(array('title', 'description', 'checklist', 'checklist_add', 'item_checked', 'item_cleared', 'assignees', 'start_date', 'due_date', 'due_time',
        'priority', 'status', 'column', 'labels', 'estimate_minutes', 'fields', 'refs', 'blocked_by', 'department_id', 'remind_minutes', 'cover', 'channel_id'));

    return array('fields' => array_merge(array_intersect_key($order, $fields), $fields), 'error' => '');
}

/**
 * A value of the kinds of field this file adds, as ws_change_value() keeps
 * one: task_items (texts), task_ticks (item numbers), task_refs ("kind:id")
 * and task_fields (field id => value). Pure but for the kinds of record.
 *
 * @param array $field
 * @param mixed $value as ws_task_whole_sent() gave it
 * @return array|null
 */
function ws_task_whole_value($field, $value)
{
    switch ($field[0]) {
        case 'task_items':
            $steps = ws_task_whole_steps($value);
            $long = array_filter((array) $steps, function ($text) use ($field) {
                return mb_strlen($text) > (int) $field[1][1];
            });

            return (empty($steps) || $long || (count($steps) > (int) $field[1][0])) ? null : $steps;

        case 'task_ticks':
            $items = is_array($value) ? $value : array($value);
            $wrong = array_filter($items, function ($item) use ($field) {
                return !is_int($item) || ($item < 0) || ($item > (int) $field[1][1]);
            });

            return (empty($items) || $wrong || (count($items) > (int) $field[1][0])) ? null : array_values($items);

        case 'task_refs':
            $refs = is_array($value) ? ws_task_whole_refs($value) : null;

            return (($refs === null) || (count($refs) > (int) $field[1])) ? null : $refs;

        case 'task_fields':
            return is_array($value) ? $value : null;
    }

    return null;
}

/**
 * Whether a list of ids may be emptied: a task's people, its labels and the
 * tasks it waits for, and a field that says so itself. Pure.
 *
 * @param array $field of ws_change_types()
 * @return bool
 */
function ws_task_whole_may_empty($field)
{
    return in_array((string) ($field[3] ?? ''), array('__assignees', '__labels', '__blocked_by'), true) || (($field[4] ?? '') === 'may_empty');
}

/* ---------------------------------------------------------------------------
   The task as it is
   --------------------------------------------------------------------------- */

/**
 * Whether each item of a task's checklist is ticked: a tick given since
 * overrides how the item was written.
 *
 * @param array $task id, description
 * @return bool[] by item
 */
function ws_task_whole_ticked($task)
{
    $ticks = ws_task_checks_map(array((int) $task['id']))[(int) $task['id']] ?? array();
    $out = array();

    foreach (ws_checklist_items((string) $task['description']) as $item) {
        $out[] = isset($ticks[$item['index']]) ? (bool) $ticks[$item['index']]['checked'] : (bool) $item['checked'];
    }

    return $out;
}

/**
 * What a task's row does not hold, for ws_change_record(): its values of the
 * channel's fields, the records linked beside its description's tags, the
 * tasks it waits for.
 *
 * @param array $row ws_tasks row
 * @return array
 */
function ws_task_whole_record($row)
{
    $id = (int) $row['id'];
    $written = array();

    foreach (ws_tokens((string) $row['description']) as $token) {
        $written[$token['type'] . ':' . (int) $token['id']] = true;
    }

    $refs = array();

    foreach ((array) db_items("SELECT ref_type, ref_id FROM ws_refs WHERE source_type = 'task' AND source_id = '" . $id . "'") as $ref) {
        $key = $ref['ref_type'] . ':' . (int) $ref['ref_id'];

        if (!isset($written[$key]) && in_array($ref['ref_type'], ws_task_ref_kinds(), true)) {
            $refs[] = $key;
        }
    }

    $blockers = ws_task_links_ready() ? array_map('intval', ws_task_link_ids($id)) : array();
    sort($refs);
    sort($blockers);
    $row['__refs'] = $refs;
    $row['__blocked_by'] = $blockers;
    $row['__fields'] = ws_task_field_values($row);

    return $row;
}

/**
 * The part of a task's field values a change names, before and after: only
 * those that differ, a field with no value as null. Pure.
 *
 * @param array $now  field id => value, all the task's
 * @param array $sent field id => value, those the change names
 * @return array from, to
 */
function ws_task_whole_fields_pair($now, $sent)
{
    $from = array();
    $to = array();

    foreach ((array) $sent as $key => $value) {
        if (($now[$key] ?? null) !== $value) {
            $from[$key] = $now[$key] ?? null;
            $to[$key] = $value;
        }
    }

    return array('from' => $from, 'to' => $to);
}

/* ---------------------------------------------------------------------------
   Whether the person may, asked when proposed and again when applied
   --------------------------------------------------------------------------- */

/**
 * The channel a new task will stand in: a discussion's is its channel's, as
 * ws_task_validate() files it.
 *
 * @param mixed $channel_id
 * @return int
 */
function ws_task_whole_channel($channel_id)
{
    $channel = (is_scalar($channel_id) && ((int) $channel_id > 0)) ? ws_channel((int) $channel_id) : null;

    return $channel ? (ws_thread_parent_id($channel) ?: (int) $channel['id']) : 0;
}

/**
 * A column of a channel's board, for a person who puts a task in it.
 *
 * @param array      $viewer
 * @param int        $channel_id
 * @param int|string $ref a column's id, or a status key for its first column
 * @return array error, stage
 */
function ws_task_whole_stage($viewer, $channel_id, $ref)
{
    $channel = ((int) $channel_id > 0) ? ws_channel($channel_id) : null;

    if (!$channel) {
        return array('error' => lang('A board column needs the task\'s channel.'), 'stage' => null);
    }

    if (!ws_can_read_channel($viewer, $channel) || !ws_channel_stages_ready() || !ws_channel_board_available($channel)) {
        return array('error' => lang('This task\'s channel has no board.'), 'stage' => null);
    }

    $stage = ws_channel_stage_find(ws_channel_stages_view($channel), $ref);

    return array('error' => ($stage === null) ? lang('That column is not on this board.') : '', 'stage' => $stage);
}

/**
 * Why a person may not link these records to a task: one they do not see.
 *
 * @param array    $viewer
 * @param string[] $refs "kind:id"
 * @return string '' or why not
 */
function ws_task_whole_refs_refusal($viewer, $refs)
{
    $tokens = ws_task_ref_tokens(array_map(function ($ref) {
        return '<#' . $ref . '>';
    }, (array) $refs));
    $known = empty($tokens) ? array() : ws_refs_resolve($viewer, $tokens);

    foreach ((array) $refs as $ref) {
        if (empty($known[$ref]['known']) || !empty($known[$ref]['gone'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
            // Which of several, for whoever sent them.
            $place = (count((array) $refs) > 1) ? ' ' . lang(array('string' => '(tag {var:1})', 'vars' => (int) array_search($ref, (array) $refs, true) + 1)) : '';

            return lang(array('string' => 'A tagged record could not be found: {var:1}', 'vars' => ws_change_tags_words(array($ref)) . $place));
        }
    }

    return '';
}

/**
 * A new task whole, checked as New task and the API's route check it: what
 * is written, or the first refusal.
 *
 * @param array $viewer
 * @param array $values field => value, of the task kind
 * @return array ok, error, data (ws_task_create()), labels, fields, blocked_by
 */
function ws_task_whole_new($viewer, $values)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error, 'data' => array(), 'labels' => array(), 'fields' => array(), 'blocked_by' => array());
    };
    $later = array_intersect(array('item_checked', 'item_cleared', 'cover'), array_keys((array) $values));

    if (!empty($later)) {
        return $fail(lang(array('string' => '{var:1} is changed on a task that is there: make the task first, then propose the change.', 'vars' => implode(', ', $later))));
    }

    $data = ws_ai_ws_task_data($values);
    $data['description'] = ws_task_items_added((string) ($data['description'] ?? ''), (array) ($values['checklist'] ?? array()));

    if (mb_strlen($data['description']) > 8000) {
        return $fail(lang('The description is full: the item does not fit.'));
    }

    $channel_id = ws_task_whole_channel($data['channel_id'] ?? 0);

    if (isset($values['column'])) {
        $stage = ws_task_whole_stage($viewer, $channel_id, (int) $values['column']);
        $status = ($stage['stage'] !== null) ? ws_task_create_stage_status($stage['stage'], (string) ($data['status'] ?? '')) : '';

        if (($stage['error'] !== '') || ($status === '')) {
            return $fail(($stage['error'] !== '') ? $stage['error'] : lang('That column stands for another status than the one sent.'));
        }

        $data['status'] = $status;
        $data['stage_id'] = (int) $stage['stage']['id'];
    }

    $check = ws_task_create_check($viewer, $data);

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    $clean = $check['clean'];
    $clash = ws_task_handover_refusal($viewer, $clean + array('id' => 0, 'status' => 'todo', 'start_date' => null, 'due_date' => null, 'estimate_minutes' => 0, 'department_id' => 0), $clean['assignees'] ?? array());

    if ($clash !== '') {
        return $fail($clash);
    }

    $made_in = array('id' => 0, 'channel_id' => (int) ($clean['channel_id'] ?? 0), 'fields' => '');
    $labels = empty($data['labels']) ? array('ok' => true, 'ids' => array()) : ws_task_labels_check($viewer, $made_in, $data['labels']);
    $fields = empty($data['fields']) ? array('ok' => true, 'values' => array()) : ws_task_fields_check($made_in, $data['fields']);

    if (!$labels['ok'] || !$fields['ok']) {
        return $fail($labels['ok'] ? $fields['error'] : $labels['error']);
    }

    $refused = empty($values['blocked_by']) ? '' : ws_task_links_check($viewer, 0, $values['blocked_by']);
    $refused = ($refused === '') ? ws_task_whole_refs_refusal($viewer, $values['refs'] ?? array()) : $refused;

    if ($refused !== '') {
        return $fail($refused);
    }

    return array('ok' => true, 'error' => '', 'data' => $data, 'labels' => $labels['ids'], 'fields' => $fields['values'], 'blocked_by' => (array) ($values['blocked_by'] ?? array()));
}

/**
 * A change to a task that is there, checked part by part as the task's
 * screen and the API's routes check each: what is written, or the first
 * refusal. The items ticked are those of the list as it is, found again in a
 * new description by their words; the items added go at its end.
 *
 * @param array $viewer
 * @param array $task   ws_change_record() of the task
 * @param array $values field => value, of the task kind
 * @return array ok, error, data (ws_task_update()), ticks (item => ticked, in
 *               the new description), values
 */
function ws_task_whole_next($viewer, $task, $values)
{
    $values = (array) $values;
    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error, 'data' => array(), 'ticks' => array(), 'values' => array());
    };
    $data = ws_ai_ws_task_data($values);
    $was = (string) $task['description'];
    $description = (string) ($data['description'] ?? $was);
    $items = ws_checklist_items($was);
    $ticks = array();

    foreach (array('item_checked' => true, 'item_cleared' => false) as $name => $checked) {
        foreach ((array) ($values[$name] ?? array()) as $item) {
            if (isset($ticks[(int) $item])) {
                return $fail(lang('An item is either ticked or cleared.'));
            }

            $check = ws_task_check_set_check($viewer, $task, (int) $item);

            if (!$check['ok']) {
                return $fail($check['error']);
            }

            $ticks[(int) $item] = $checked;
        }
    }

    $places = ws_checks_places($was, $description, array_keys($ticks));
    $moved = array();

    foreach ($ticks as $item => $checked) {
        if (!isset($places[$item])) {
            return $fail(lang(array('string' => 'The new description leaves out the item “{var:1}”, so it cannot be ticked or cleared. Keep its “- [ ]” line.', 'vars' => (string) $items[$item]['text'])));
        }

        $moved[$places[$item]] = $checked;
    }

    if (!empty($values['checklist_add'])) {
        if (!ws_task_work_ready()) {
            return $fail(lang('Invalid request.'));
        }

        $description = ws_task_items_added($description, ws_task_whole_steps($values['checklist_add']));

        if (mb_strlen($description) > 8000) {
            return $fail(lang('The description is full: the item does not fit.'));
        }
    }

    if ($description !== $was) {
        $data['description'] = $description;
    }

    if (isset($values['column'])) {
        $check = ws_task_set_stage_check($viewer, $task, (string) (int) $values['column']);

        if (!$check['ok']) {
            return $fail($check['error']);
        }

        // The column carries its status.
        if (isset($data['status']) && ($data['status'] !== (string) $check['stage']['status'])) {
            return $fail(lang('That column stands for another status than the one sent.'));
        }

        unset($data['status']);
    }

    $check = ws_task_update_check($viewer, $task, $data);

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    $clean = $check['clean'];

    if (array_intersect(array('assignees', 'start_date', 'due_date', 'estimate_minutes', 'department_id'), array_keys($data))) {
        $clash = ws_task_handover_refusal($viewer, $clean + $task, $clean['assignees'] ?? $check['assignees']);

        if ($clash !== '') {
            return $fail($clash);
        }
    }

    if (array_key_exists('blocked_by', $values) && (($refused = ws_task_links_check($viewer, (int) $task['id'], $values['blocked_by'])) !== '')) {
        return $fail($refused);
    }

    if (($refused = ws_task_whole_refs_refusal($viewer, array_diff((array) ($values['refs'] ?? array()), (array) ($task['__refs'] ?? array())))) !== '') {
        return $fail($refused);
    }

    if (array_key_exists('cover', $values)) {
        $check = ws_task_cover_check($viewer, array('description' => $description) + $task, (int) $values['cover']);

        if (!$check['ok']) {
            return $fail($check['error']);
        }
    }

    return array('ok' => true, 'error' => '', 'data' => $data, 'ticks' => $moved, 'values' => $values);
}

/* ---------------------------------------------------------------------------
   The writes
   --------------------------------------------------------------------------- */

/**
 * Makes a new task whole, as New task makes it. A part that fails once the
 * task is there takes the task back, so none is left half written.
 *
 * @param array $viewer
 * @param array $values field => value, of the task kind
 * @return array ok, error, id, undo (what ws_agent_undo_reverse() reads)
 */
function ws_task_whole_create($viewer, $values)
{
    $new = ws_task_whole_new($viewer, $values);
    $made = $new['ok'] ? ws_task_create($viewer, $new['data'] + array('app_id' => 0)) : array('ok' => false, 'error' => $new['error']);

    if (!$made['ok']) {
        return array('ok' => false, 'error' => (string) $made['error'], 'id' => 0);
    }

    $id = (int) $made['task_id'];
    $linked = empty($new['blocked_by']) ? array('ok' => true) : ws_task_links_set($viewer, ws_task($id), $new['blocked_by']);

    if (!$linked['ok']) {
        ws_task_delete($viewer, ws_task($id));

        return array('ok' => false, 'error' => (string) $linked['error'], 'id' => 0);
    }

    ws_task_made_write($viewer, $id, array('labels' => $new['labels'], 'fields' => $new['fields']));

    return array('ok' => true, 'error' => '', 'id' => $id, 'undo' => array('after' => ws_task_whole_state($id), 'channel' => (int) (ws_task($id)['channel_id'] ?? 0)));
}

/**
 * Changes a task that is there. A part that fails puts the ones written
 * before it back.
 *
 * @param array $viewer
 * @param int   $task_id
 * @param array $values field => value, of the task kind
 * @return array ok, error, id, undo
 */
function ws_task_whole_update($viewer, $task_id, $values)
{
    $task = ws_change_record('task', (int) $task_id);
    $next = $task ? ws_task_whole_next($viewer, $task, $values) : array('ok' => false, 'error' => lang('That task could not be found.'));

    if (!$next['ok']) {
        return array('ok' => false, 'error' => (string) $next['error'], 'id' => (int) $task_id);
    }

    $before = ws_task_whole_state($task_id);
    $error = ws_task_whole_put($viewer, (int) $task_id, $next['data'], $next['ticks'], $next['values']);
    $undo = ws_task_whole_changed($before, ws_task_whole_state($task_id));

    if ($error !== '') {
        ws_task_whole_back($viewer, (int) $task_id, $undo['before']);

        return array('ok' => false, 'error' => $error, 'id' => (int) $task_id);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $task_id, 'undo' => $undo);
}

/**
 * Writes the parts of a task, each by the function its screen calls: its
 * fields and description in one save, then the column, the ticks, the tasks
 * it waits for and the cover.
 *
 * @param array  $viewer
 * @param int    $task_id
 * @param array  $data   ws_task_update()
 * @param bool[] $ticks  item => ticked
 * @param array  $values column, blocked_by, cover, where given
 * @return string what failed, or ''
 */
function ws_task_whole_put($viewer, $task_id, $data, $ticks, $values)
{
    $done = empty($data) ? array('ok' => true) : ws_task_update($viewer, ws_task($task_id), $data);

    if ($done['ok'] && isset($values['column'])) {
        $done = ws_task_set_stage($viewer, ws_task($task_id), (string) $values['column']);
    }

    if ($done['ok'] && !empty($ticks)) {
        $task = ws_task($task_id);
        $now = ws_task_whole_ticked($task);
        ws_task_checks_write($viewer, $task, array_filter($ticks, function ($checked, $item) use ($now) {
            return isset($now[$item]) && ($now[$item] !== $checked);
        }, ARRAY_FILTER_USE_BOTH));
    }

    if ($done['ok'] && array_key_exists('blocked_by', $values)) {
        $done = ws_task_links_set($viewer, ws_task($task_id), $values['blocked_by']);
    }

    // The cover already chosen writes nothing, as the route.
    if ($done['ok'] && array_key_exists('cover', $values)) {
        $task = ws_task($task_id);

        if ((int) ($task['cover_file_id'] ?? 0) !== (int) $values['cover']) {
            ws_task_cover_write($task, (int) $values['cover']);
        }
    }

    return $done['ok'] ? '' : (string) $done['error'];
}

/* ---------------------------------------------------------------------------
   Undo
   --------------------------------------------------------------------------- */

/**
 * Everything of a task a proposal may write, as it is now.
 *
 * @param int $task_id
 * @return array
 */
function ws_task_whole_state($task_id)
{
    $task = ws_change_record('task', (int) $task_id);
    $out = array();

    if (!$task) {
        return $out;
    }

    foreach (array('title', 'description', 'status', 'priority', 'start_date', 'due_date', 'remind_minutes') as $name) {
        $out[$name] = (string) ($task[$name] ?? '');
    }

    foreach (array('estimate_minutes' => 'estimate_minutes', 'department_id' => 'department_id', 'column' => 'stage_id', 'cover' => 'cover_file_id') as $name => $column) {
        $out[$name] = (int) ($task[$column] ?? 0);
    }

    foreach (array('due_time', 'assignees', 'labels', 'refs', 'blocked_by', 'fields') as $name) {
        $out[$name] = $task['__' . $name];
    }

    $out['ticks'] = ws_task_whole_ticked($task);

    return $out;
}

/**
 * What a write altered: the parts that differ, before and after. The ticks
 * go with a changed description, whose items they count. Pure.
 *
 * @param array $before ws_task_whole_state()
 * @param array $after
 * @return array before, after
 */
function ws_task_whole_changed($before, $after)
{
    $names = array_filter(array_keys((array) $after), function ($name) use ($before, $after) {
        return !array_key_exists($name, $before) || ($before[$name] !== $after[$name])
            || (($name === 'ticks') && ($before['description'] !== $after['description']));
    });

    return array('before' => array_intersect_key($before, array_flip($names)), 'after' => array_intersect_key($after, array_flip($names)));
}

/**
 * What an applied task change kept for its Undo, null for one that kept
 * nothing. Pure.
 *
 * @param array $row ws_ai_changes
 * @return array|null before (none for a new task), after
 */
function ws_task_whole_kept($row)
{
    $snapshot = ((string) ($row['record_type'] ?? '') === 'task') ? json_decode((string) ($row['snapshot'] ?? ''), true) : null;
    $kept = is_array($snapshot) ? ($snapshot['task_undo'] ?? null) : null;

    return (is_array($kept) && !empty($kept['after'])) ? $kept : null;
}

/**
 * Whether a task moved on in a part an applied change wrote.
 *
 * @param int   $task_id
 * @param array $after what it left there
 * @return bool
 */
function ws_task_whole_moved_on($task_id, $after)
{
    $now = json_decode((string) json_encode(ws_task_whole_state($task_id)), true);

    return array_intersect_key((array) $now, (array) $after) !== (array) $after;
}

/**
 * Puts the parts of a task back as they were.
 *
 * @param array $viewer
 * @param int   $task_id
 * @param array $before the parts and their values
 * @return array ok, error, id
 */
function ws_task_whole_back($viewer, $task_id, $before)
{
    $now = ws_task_whole_state($task_id);
    $data = array_intersect_key($before, array_flip(array('title', 'description', 'priority', 'start_date', 'due_date', 'due_time', 'remind_minutes', 'estimate_minutes', 'department_id', 'assignees', 'labels', 'status')));

    if (isset($before['refs'])) {
        $data['refs'] = array_map(function ($ref) {
            return '<#' . $ref . '>';
        }, $before['refs']);
    }

    // The values the change added are cleared by name.
    if (isset($before['fields'])) {
        $data['fields'] = $before['fields'] + array_fill_keys(array_keys((array) ($now['fields'] ?? array())), null);
    }

    $values = array_intersect_key($before, array('blocked_by' => true, 'cover' => true));

    // A task no column was chosen for stands in the first of its status.
    if (isset($before['column'])) {
        $values['column'] = ($before['column'] > 0) ? $before['column'] : (string) ($before['status'] ?? ($now['status'] ?? 'todo'));
    }

    $error = ws_task_whole_put($viewer, $task_id, $data, (array) ($before['ticks'] ?? array()), $values);

    return array('ok' => ($error === ''), 'error' => $error, 'id' => (int) $task_id);
}

/* ---------------------------------------------------------------------------
   The card
   --------------------------------------------------------------------------- */

/**
 * The value of a task change's field in words, null for a field shown as any
 * other is.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @param int    $limit characters
 * @return string|null
 */
function ws_task_whole_show($type, $name, $value, $limit = 300)
{
    if ((string) $type !== 'task') {
        return null;
    }

    switch ((string) $name) {
        case 'checklist':
        case 'checklist_add':
            $text = trim(preg_replace('/\s*<[@#][a-z_]+:[0-9]+>/', '', implode(' · ', (array) $value)));
            break;

        case 'item_checked':
        case 'item_cleared':
            $text = implode(', ', array_map('strval', (array) $value));
            break;

        case 'refs':
            $text = implode(' ', array_map(function ($ref) {
                return '<#' . $ref . '>';
            }, (array) $value));
            break;

        case 'fields':
            $text = implode(' · ', array_map(function ($row) {
                return $row['label'] . ': ' . $row['to'];
            }, ws_task_whole_field_rows(array(), (array) $value)));
            break;

        case 'estimate_minutes':
            $text = ((int) $value > 0) ? ws_minutes_label((int) $value) : '';
            break;

        case 'column':
            $text = ((int) $value > 0) ? (string) db_value("SELECT name FROM ws_channel_stages WHERE id = '" . (int) $value . "'") : '';
            break;

        case 'department_id':
            $department = ((int) $value > 0) ? ws_department((int) $value) : null;
            $text = $department ? (string) $department['name'] : '';
            break;

        case 'remind_minutes':
            $text = (((string) $value === '') || ($value === null)) ? '' : ws_task_reminder_label((int) $value);
            break;

        default:
            return null;
    }

    if ($text === '') {
        return lang('(empty)');
    }

    return (mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
}

/**
 * Field values as rows of a card, each under its field's name.
 *
 * @param array $from field id => value
 * @param array $to
 * @return array[] name, label, from, to, html
 */
function ws_task_whole_field_rows($from, $to)
{
    $ids = array_filter(array_map('intval', array_keys((array) $to)));
    $rows = (empty($ids) || !ws_task_fields_ready()) ? array() : (array) db_items("SELECT * FROM ws_channel_task_fields WHERE id IN (" . implode(',', $ids) . ") ORDER BY position, id");
    $out = array();

    foreach ($rows as $field) {
        $field['options'] = (array) json_decode((string) $field['options'], true);
        $text = function ($value) use ($field) {
            $people = (((string) $field['type'] === 'person') && ((int) $value > 0)) ? array((int) $value => ws_change_people_names(array((int) $value))) : array();

            return ($value === null) ? '' : ws_task_field_value_text($field, $value, $people);
        };
        $before = $text($from[(int) $field['id']] ?? null);
        $after = $text($to[(int) $field['id']] ?? null);
        $out[] = array('name' => 'fields', 'label' => (string) $field['name'], 'from' => $before, 'to' => ($after !== '') ? $after : lang('(empty)'), 'html' => '');
    }

    return $out;
}

/**
 * The rows of a task change's card for a field that is a list: its steps as
 * steps, a row for each field value, its records as tags. Null for a field
 * drawn as any other.
 *
 * @param array  $viewer
 * @param array  $field  of ws_change_types()
 * @param array  $item   name, from, to
 * @param string $action
 * @return array[]|null name, label, from, to, html, and steps (text, done)
 */
function ws_task_whole_rows($viewer, $field, $item, $action)
{
    $name = (string) $item['name'];

    if ($action === 'delete') {
        return in_array($field[0], array('task_refs', 'task_fields'), true) ? array() : null;
    }

    if (in_array($field[0], array('task_items', 'task_ticks'), true)) {
        $words = ($field[0] === 'task_items') ? $item['to'] : ($item['from'] ?? null);

        if (!is_array($words)) {
            return null;
        }

        return array(array('name' => $name, 'label' => $field[2], 'from' => '', 'to' => ws_change_item_show('task', $item), 'html' => '',
            'steps' => array_map(function ($text) use ($viewer, $name) {
                return array('text' => ws_plain_text($viewer, (string) $text), 'done' => ($name === 'item_checked'));
            }, array_values($words))));
    }

    if ($field[0] === 'task_fields') {
        return ws_task_whole_field_rows((array) ($item['from'] ?? array()), (array) $item['to']);
    }

    if ($field[0] === 'task_refs') {
        $tags = ws_task_whole_show('task', $name, $item['to'], 60000);

        return array(array('name' => $name, 'label' => $field[2], 'from' => '', 'to' => ws_plain_text($viewer, $tags),
            'html' => empty($item['to']) ? '' : ws_render_inline($tags, ws_refs_resolve($viewer, ws_tokens($tags)))));
    }

    return null;
}

/* ---------------------------------------------------------------------------
   Pinegrap AI's tools
   --------------------------------------------------------------------------- */

/**
 * The parameters propose_task takes beyond a plain task's. Pure.
 *
 * @return array
 */
function ws_ai_task_whole_params()
{
    $texts = array('type' => 'array', 'items' => array('type' => 'string'));

    return array(
        'checklist'      => $texts + array('description' => 'The task\'s steps, one text each, in their order. Steps go here, never into description.'),
        'start_date'     => array('type' => 'string', 'description' => 'YYYY-MM-DD'),
        'due_time'       => array('type' => 'string', 'description' => 'HH:MM on the due date, on the site\'s clock.'),
        'estimate'       => array('type' => 'string', 'description' => 'Such as 1.5 h or 45 min.'),
        'labels'         => $texts + array('description' => 'Labels by name.'),
        'column'         => array('type' => 'string', 'description' => 'The column of the channel\'s board, by name.'),
        'department'     => array('type' => 'string', 'description' => 'The department, by name.'),
        'remind_minutes' => array('type' => 'integer', 'description' => 'Minutes before it is due its people get an e-mail; needs due_date.'),
        'blocked_by'     => $texts + array('description' => 'Tasks it waits for: ids, or new:a for one proposed before it.'),
        'refs'           => $texts + array('description' => 'Records it is about, as tags such as <#order:ID>, and the message or decision it comes from, <#message:ID>.'),
        'fields'         => array('type' => 'string', 'description' => 'Values of the channel\'s own task fields, a JSON object of field name => value.'),
    );
}

/**
 * The parts propose_task was given that a plain proposed task (a ws_ai_drafts
 * row, which anybody in the channel opens) has no place for. Pure.
 *
 * @param array $args
 * @return string[]
 */
function ws_ai_task_whole_parts($args)
{
    return array_values(array_filter(array('checklist', 'start_date', 'due_time', 'estimate', 'labels', 'column', 'department', 'remind_minutes', 'blocked_by', 'refs', 'fields'), function ($name) use ($args) {
        return !in_array($args[$name] ?? null, array(null, '', array(), '{}'), true);
    }));
}

/**
 * propose_task's arguments as the fields of a new task. One given to nobody
 * is the asker's own, but for a department's, as the API's route makes it.
 * Pure.
 *
 * @param array $args
 * @param int   $asker_id
 * @return array
 */
function ws_ai_task_whole_fields($args, $asker_id)
{
    $out = array();

    if (empty($args['assignees'])) {
        $args['assignees'] = empty($args['department']) ? array((int) $asker_id) : array();
    }

    foreach (array('title' => 'title', 'description' => 'description', 'checklist' => 'checklist', 'assignees' => 'assignees', 'start_date' => 'start_date', 'due_date' => 'due_date',
        'due_time' => 'due_time', 'priority' => 'priority', 'column' => 'column', 'labels' => 'labels', 'estimate' => 'estimate_minutes', 'department' => 'department_id',
        'remind_minutes' => 'remind_minutes', 'blocked_by' => 'blocked_by', 'refs' => 'refs', 'fields' => 'fields') as $from => $name) {
        $value = $args[$from] ?? null;
        $value = (($name === 'fields') && is_string($value) && is_array(json_decode($value, true))) ? json_decode($value, true) : $value;

        if (!in_array($value, array(null, '', array()), true)) {
            $out[$name] = $value;
        }
    }

    return $out;
}

/**
 * Adds a task with more than a plain one holds to the answer being put
 * together: a new record of the task kind, which the person who asked
 * applies with "Apply all" and a leave as any other change. Under the name of
 * a task of the answer it takes that one's place, whole.
 *
 * @param array $row
 * @param array $state by reference
 * @param array $args  propose_task's arguments
 * @return array what the model is told
 */
function ws_ai_task_whole_propose($row, &$state, $args)
{
    $kept = (array) ($state['proposals'] ?? array());
    $name = ws_ai_new_asked($args);
    $key = 'task:create:' . $name;
    $drafted = false;

    foreach (($name !== '') ? (array) ($kept['tasks'] ?? array()) : array() as $at => $task) {
        if ((string) ($task['new'] ?? '') === $name) {
            unset($state['proposals']['tasks'][$at]);
            $drafted = true;
        }
    }

    if (isset($state['proposals']['changes'][$key])) {
        $state['proposals']['changes'][$key]['fields'] = array();
    }

    $fields = ws_ai_task_whole_fields($args, (int) $row['requested_by']);
    $channel = ws_channel(ws_ai_request_channel_id($row));

    // A talk with an assistant is no place for a team's task.
    if ($channel && !ws_channel_is_assistant_talk($channel)) {
        $fields['channel_id'] = (int) $channel['id'];
    }

    $told = ws_ai_propose_change($row, $state, array('type' => 'task', 'action' => 'create', 'fields' => $fields, 'whole' => true, 'new' => $name)
        + array_intersect_key($args, array('again' => 1, 'replaces' => 1)));

    if (isset($told['error'])) {
        $state['proposals'] = $kept;
    } elseif ($drafted) {
        // It stands where the plain one stood: before what names it.
        $state['proposals']['changes'] = array($key => $state['proposals']['changes'][$key]) + $state['proposals']['changes'];
        $state['proposals']['tasks'] = array_values($state['proposals']['tasks']);
    }

    return $told;
}

/**
 * What read_task tells beyond the task's own words: its steps by number, and
 * the parts a change may set, with the names its channel offers.
 *
 * @param array $asker
 * @param array $task
 * @return array
 */
function ws_ai_task_whole_present($asker, $task)
{
    $record = ws_change_record('task', (int) $task['id']);
    $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;
    $channel = ($channel && ws_can_read_channel($asker, $channel)) ? $channel : null;
    $ticked = ws_task_whole_ticked($task);
    $out = array('checklist' => array_map(function ($item) use ($asker, $ticked) {
        return array('item' => $item['index'], 'text' => ws_ai_text($asker, $item['text'], null, 500), 'ticked' => $ticked[$item['index']]);
    }, ws_checklist_items((string) $task['description'])));

    $department = ((int) $record['department_id'] > 0) ? ws_department((int) $record['department_id']) : null;
    $out['due_time'] = $record['__due_time'];
    $out['estimate_minutes'] = ((int) $record['estimate_minutes'] > 0) ? (int) $record['estimate_minutes'] : null;
    $out['remind_minutes'] = isset($record['remind_minutes']) ? (int) $record['remind_minutes'] : null;
    $out['department'] = $department ? (string) $department['name'] : null;
    $out['labels'] = ws_change_label_names($record['__labels']);
    $out['refs'] = ws_ai_text($asker, implode(' ', array_map(function ($ref) {
        return '<#' . $ref . '>';
    }, $record['__refs'])));
    $out['blocked_by'] = ws_ai_text($asker, implode(' ', array_map(function ($id) {
        return '<#task:' . (int) $id . '>';
    }, $record['__blocked_by'])));

    if ($channel) {
        $stage = ws_channel_stages_ready() ? ws_task_stage($task) : null;
        $out['column'] = $stage ? (string) $stage['name'] : null;
        $out['fields'] = array_column(ws_task_whole_field_rows(array(), $record['__fields']), 'to', 'label');
        $out['channel_columns'] = ws_channel_stages_ready() ? array_column(ws_channel_stages_view($channel), 'name') : array();
        $out['channel_fields'] = array_column(ws_task_fields((int) $channel['id']), 'type', 'name');
    }

    $out['labels_offered'] = ws_labels_ready() ? array_column(ws_labels_offered($asker, $channel ? (int) $channel['id'] : 0), 'name') : array();

    return array_filter($out, function ($value) {
        return !in_array($value, array(null, '', array()), true);
    });
}

/**
 * The labels a task of the channel takes, beside what search_records finds of
 * the kind label: that one is the shipping label of an order, and "the labels
 * here" means these as often.
 *
 * @param array      $asker
 * @param array|null $channel one the asker reads, null: the team's labels alone
 * @return array task_labels, task_labels_note; empty where labels are not set up
 */
function ws_ai_task_labels_beside($asker, $channel)
{
    if (!ws_labels_ready()) {
        return array();
    }

    return array(
        'task_labels'      => array_column(ws_labels_offered($asker, $channel ? (int) $channel['id'] : 0), 'name'),
        'task_labels_note' => 'The kind label is the shipping label of an order. task_labels are the labels a task of this channel takes; tell those when the request means tasks.',
    );
}

/**
 * The tool propose_task.
 *
 * @param callable $tool (name, description, properties, required)
 * @param bool     $talk in the person's own talk, where a card may be replaced
 * @return array
 */
function ws_ai_task_tool($tool, $talk)
{
    return $tool('propose_task', 'Propose one task whole in one call, only when the request asks for tasks. It is shown under your answer and opened with one click.', array(
        'title'       => array('type' => 'string'),
        'description' => array('type' => 'string'),
        'assignees'   => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'User ids from the list of people.'),
        'due_date'    => array('type' => 'string', 'description' => 'YYYY-MM-DD'),
        'priority'    => array('type' => 'string', 'enum' => array('low', 'normal', 'high', 'urgent')),
    ) + ws_ai_task_whole_params() + ws_ai_new_params($talk), array('title'));
}

/**
 * The tool add_task_note.
 *
 * @param callable $tool
 * @return array
 */
function ws_ai_task_note_tool($tool)
{
    return $tool('add_task_note', 'Add a dated note to an existing task, only when the request asks in so many words for a note on that task.', array(
        'task_id' => array('type' => 'integer'),
        'text'    => array('type' => 'string'),
    ), array('task_id', 'text'));
}
