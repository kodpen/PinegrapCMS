<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the rest of a task an assistant proposes as change kinds of
 * ws_change_types(): a note changed or deleted, a task restored or copied, a
 * checklist item made a sub-task, its repeat, its hand-over to an assistant,
 * time written on it and the person's timer. Each is applied by the person
 * who asked, through the functions the task drawer and the Site API's
 * routes call, with their checks made when it is proposed and again when it
 * is applied.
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
 * The permissions of the application the kinds are proposed under: those of
 * the task routes that write the same (POST /workspace/tasks/{id}/...). Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_tk_scopes()
{
    return array_fill_keys(array('task_note_edit', 'task_restore', 'task_copy', 'task_item', 'task_repeat', 'task_handover', 'task_time', 'task_timer'),
        array('scopes' => array('tasks:read', 'tasks:write'), 'fields' => array()));
}

/**
 * The kinds this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * each only where its tables are there. A kind tagged task is a change to
 * the task itself (id is the task's); a note, a time entry and a task in the
 * bin have no tag and go by their own id. A person's own words and a
 * hand-over, which starts an assistant, are applied by a person's press
 * every time (person_only).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_tk_kinds()
{
    $on_task = function ($label, $fields, $guide, $more = array()) {
        return $more + array('label' => $label, 'area' => 'tasks', 'right' => '', 'tag' => 'task', 'scope' => 'tasks:read', 'table' => 'ws_tasks',
            'actions' => array('update'), 'names' => array('title'), 'fields' => $fields, 'guide' => $guide);
    };
    $task = array('task_id' => array('ids', 'task', lang('Task'), ''));
    $kinds = array();

    if (ws_task_work_ready()) {
        $kinds['task_note_edit'] = array(
            'label'       => lang('Task note'),
            'area'        => 'tasks',
            'right'       => '',
            'tag'         => '',
            'scope'       => 'tasks:read',
            'table'       => 'ws_task_notes',
            'actions'     => array('update', 'delete'),
            'names'       => array('__label'),
            'person_only' => true,
            'fields'      => array(
                'text' => array('long', WS_TASK_NOTE_MAX, lang('Note'), 'body'),
            ),
            'guide'       => 'A note already on a task: id is the note\'s, from read_module task_parts. text is the whole new text, its tags kept. A person changes only their own notes; a manager also deletes others\'. A new note is task_note',
        );
    }

    if (ws_task_bin_ready()) {
        $kinds['task_restore'] = $on_task(lang('Deleted task'), array(
            'restore' => array('bool', 0, lang('Restore'), ''),
        ), 'restore true brings a deleted task back as it was: id is one read_module task_bin gave', array('hint' => 'deleted', 'tag' => '', 'done_tag' => 'task'));
    }

    $kinds['task_copy'] = $on_task(lang('Copy of a task'), array(
        'title' => array('text', 255, lang('Title'), ''),
    ), 'A new task made from another as its menu\'s Duplicate does: task_id is the task copied, title the copy\'s when it is another. The text with its checklist unticked, the people, labels and own fields come along; dates, notes, time and the repeat do not. Its card is posted in the channel',
        array('actions' => array('create'), 'create' => $task));

    if (ws_subtasks_ready()) {
        $kinds['task_item'] = $on_task(lang('Make a task'), array(
            'item' => array('int', array(0, 999), lang('Checklist item'), ''),
        ), 'Makes one item of a task\'s own checklist a sub-task: id is the task\'s, item counted from 0 as read_module task_parts lists them. The item\'s words are read as /task reads them (people, days, times)', array('hint' => 'checklist item to sub-task'));
    }

    if (ws_recurrence_ready()) {
        $kinds['task_repeat'] = $on_task(lang('Repeat'), array(
            'frequency' => array('enum', array_keys(ws_recurrence_frequencies()), lang('Repeats'), '__frequency'),
            'interval'  => array('int', array(1, 99), lang('Every'), '__interval'),
            'weekdays'  => array('lines', array(7, 1), lang('On these days'), '__weekdays'),
            'end_date'  => array('date', 0, lang('Repeat until'), '__end_date'),
            'end'       => array('enum', array('stop', 'complete'), lang('Repeat ends'), ''),
        ), 'How a task repeats: id is the task\'s. Give frequency first on a task that does not repeat; interval 2 with weekly is every second week; weekdays 1 (Monday) to 7, for a weekly repeat; what is left out stays. end alone ends it: stop makes no more copies, complete also marks this task done. The next copy is made from the newest one, its people and description included: what is changed there for one time goes on to the later copies, so say so to the person; what is for this copy alone belongs in a note');
    }

    if (ws_delegation_ready()) {
        $kinds['task_handover'] = $on_task(lang('Hand to an assistant'), array(
            'agent'       => array('text', 32, lang('Assistant'), ''),
            'instruction' => array('long', WS_DELEGATION_INSTRUCTION_MAX, lang('Instruction'), ''),
            'stop'        => array('enum', array('stop', 'take_back'), lang('Stop'), ''),
        ), 'Hands an open task to an assistant: id is the task\'s, agent its key (ai, claude, agent:ID, model:ID, mcp:ID), instruction what it should do. stop alone: stop ends the run under way, take_back also takes the task back. Only when the person asks for it', array('hint' => 'to an assistant', 'person_only' => true));
    }

    if (ws_task_time_ready()) {
        $kinds['task_time'] = array(
            'label'             => lang('Time entry'),
            'area'              => 'tasks', 'hint' => 'time worked',
            'right'             => '',
            'tag'               => '',
            'scope'             => 'tasks:read',
            'table'             => 'ws_task_time',
            'actions'           => array('create', 'update', 'delete'),
            'required'          => array('minutes'),
            'names'             => array('__label'),
            'create_reversible' => true,
            'fields'            => array(
                'minutes'   => array('int', array(1, WS_TASK_TIME_MAX), lang('Duration'), 'minutes'),
                'worked_on' => array('date', 0, lang('Date'), 'worked_on'),
                'note'      => array('text', 255, lang('Note'), 'note'),
                'billable'  => array('bool', 0, lang('Billable'), 'billable'),
            ),
            'create'            => $task,
            'guide'             => 'Time written on a task by hand, for the person who applies it: a new one takes task_id and minutes, worked_on today when left out, billable true. update and delete take the id of an entry read_module task_parts or time_entries gave; one on an invoice and a running timer stay as they are',
        );
        $kinds['task_timer'] = $on_task(lang('Time spent'), array(
            'timer' => array('enum', array('start', 'stop'), lang('Timer'), ''),
        ), 'The timer of the person who applies it, on a task: id is the task\'s. start stops and keeps the one running on another task; stop only on the task it runs on', array('hint' => 'start, stop'));
    }

    return $kinds;
}

/* ---------------------------------------------------------------------------
   The record, its state and its words
   --------------------------------------------------------------------------- */

/**
 * What ws_change_record() adds to a record of these kinds: a note's and a
 * time entry's task by its number, a task's repeat as its fields hold it.
 *
 * @param string $type
 * @param array  $row  as read from the kind's table
 * @return array
 */
function ws_ai_tk_record_of($type, $row)
{
    if (in_array($type, array('task_note_edit', 'task_time'), true)) {
        $row['__label'] = ws_task_number($row['task_id']);
    }

    if ($type === 'task_repeat') {
        $series = ws_recurrence($row['recurrence_id'] ?? 0);
        $rule = ($series && ((string) $series['status'] === 'active')) ? $series : array();
        $row['__frequency'] = (string) ($rule['frequency'] ?? '');
        $row['__interval'] = (int) ($rule['interval_count'] ?? 0);
        $row['__weekdays'] = ws_recurrence_mask_days($rule['weekdays'] ?? 0);
        $row['__end_date'] = (string) ($rule['end_date'] ?? '');
    }

    return $row;
}

/**
 * What a change to a task was proposed against, kept with each of its
 * fields: the whole repeat, whom the task is with, when it was deleted. A
 * card approved after it moved is out of date (ws_change_item_moved()). A
 * board's column or field keeps its own (ws_ai_bk_state()). Pure.
 *
 * @param string $type
 * @param array  $record ws_change_record()
 * @return string|null null for a kind that keeps none
 */
function ws_ai_tk_state($type, $record)
{
    switch ((string) $type) {
        case 'task_repeat':
            return implode('|', array((string) ($record['__frequency'] ?? ''), (int) ($record['__interval'] ?? 0), implode(',', (array) ($record['__weekdays'] ?? array())), (string) ($record['__end_date'] ?? '')));

        case 'task_handover':
            return (string) ($record['delegate'] ?? '');

        case 'task_restore':
            return (string) (int) ($record['deleted_at'] ?? 0);

        // Who marked a message, and when (talk_work.php).
        case 'message_mark':
            return ws_ai_tw_mark_state($record);

        // The newest mail of an e-mail conversation (ai_mail_kinds.php).
        case 'mail_state':
            return ws_ai_mk_state($record);
    }

    return ws_ai_bk_state($type, $record);
}

/**
 * A value of these kinds as the card, the decision and the API print it, in
 * the words of the task drawer, a board's in those of its tab
 * (ws_ai_bk_show()); null for a value printed as any other.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_tk_show($type, $name, $value)
{
    switch ($type . '.' . $name) {
        case 'task_time.minutes':
            return ws_task_time_label((int) $value);

        case 'task_repeat.frequency':
            return ws_recurrence_frequencies()[(string) $value] ?? lang('Does not repeat');

        case 'task_repeat.interval':
            return ((int) $value > 0) ? (string) (int) $value : lang('(empty)');

        case 'task_repeat.weekdays':
            $names = array_intersect_key(ws_recurrence_weekday_names(), array_flip(array_map('intval', (array) $value)));

            return empty($names) ? lang('(empty)') : implode(', ', $names);

        case 'task_repeat.end':
            return ((string) $value === 'complete') ? lang('Complete for good') : lang('Stop repeating');

        case 'task_handover.agent':
            return ws_assistant_name((string) $value);

        case 'task_handover.stop':
            return ((string) $value === 'take_back') ? lang('Take the task back') : lang('Stop');

        case 'task_timer.timer':
            return ((string) $value === 'stop') ? lang('Stop the timer') : lang('Start the timer');
    }

    // An e-mail conversation's status and holder (ai_mail_kinds.php), a plan
    // item's scope, department and customer (ai_plan_kinds.php).
    return ws_ai_mk_show($type, $name, $value) ?? ws_ai_pk_show($type, $name, $value) ?? ws_ai_tw_show($type, $name, $value) ?? ws_ai_bk_show($type, $name, $value);
}

/**
 * Whether a reader of the card sees what it holds: a note and a time entry
 * open to whoever sees their task, and to the person who asked. True for
 * every other kind.
 *
 * @param array  $viewer
 * @param string $type
 * @param array  $row  ws_ai_changes
 * @return bool
 */
function ws_ai_tk_sees($viewer, $type, $row)
{
    $id = (int) $row['record_id'];

    if (!in_array($type, array('task_note_edit', 'task_time'), true) || ws_change_asker_reads($viewer, $row) || ($id <= 0)) {
        return true;
    }

    $of = ($type === 'task_time') ? ws_task_time_entry($id) : ws_task_note($id);
    $task = $of ? ws_task($of['task_id']) : null;

    return $task && ws_can_see_task($viewer, $task);
}

/**
 * The name an update's card gives a note, a time entry or a task in the
 * bin, to a reader ws_ai_tk_sees() passed.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_ai_tk_name($viewer, $type, $id)
{
    if ($type === 'task_restore') {
        $task = ws_task_binned($id);
        $task = $task ? $task : ws_task($id);

        return ($task && ws_can_see_task($viewer, $task)) ? ws_task_number($id) . ' · ' . (string) $task['title'] : '';
    }

    return (string) (ws_change_record($type, $id)['__label'] ?? '');
}

/* ---------------------------------------------------------------------------
   The checks
   --------------------------------------------------------------------------- */

/**
 * The task a change of these kinds is made on: its own, or the one a new
 * copy or time entry names.
 *
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return int
 */
function ws_ai_tk_task_id($type, $action, $record, $values)
{
    if ($action === 'create') {
        $ids = (array) ($values['task_id'] ?? array());

        return (count($ids) === 1) ? (int) reset($ids) : 0;
    }

    return (int) ($record[in_array($type, array('task_note_edit', 'task_time'), true) ? 'task_id' : 'id'] ?? 0);
}

/**
 * Why the person may not apply a change of these kinds, in the task
 * drawer's words: asked when it is proposed and by each writer before it
 * writes.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_ai_tk_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;
    $same = lang('Nothing in it differs from what the record holds now.');
    $task_id = ws_ai_tk_task_id($type, $action, $record, $values);

    if (($action === 'create') && ($task_id <= 0)) {
        return lang('task_id is one task.');
    }

    $task = ($type === 'task_restore') ? ws_task_binned($task_id) : ws_task($task_id);

    if (empty($viewer['member']) || !$task || !ws_can_see_task($viewer, $task)) {
        return ($type === 'task_note_edit') ? lang('That note could not be found.') : lang('That task could not be found.');
    }

    $checked = array('ok' => true, 'error' => '');

    switch ($type) {
        case 'task_note_edit':
            if ((int) $record['deleted_at'] > 0) {
                return lang('That note could not be found.');
            }

            $checked = ($action === 'delete')
                ? ws_task_note_delete_check($viewer, $record)
                : ws_task_note_edit_check($viewer, $record, (string) ($values['text'] ?? ''));
            break;

        case 'task_restore':
            $checked = empty($values['restore']) ? array('ok' => false, 'error' => $same) : ws_task_restore_check($viewer, $task);
            break;

        case 'task_copy':
            $checked = ws_ai_tk_copy($viewer, $task, (string) ($values['title'] ?? ''));
            break;

        case 'task_item':
            $checked = ws_subtask_check($viewer, $task, (int) ($values['item'] ?? -1));
            break;

        case 'task_repeat':
            return ws_ai_tk_repeat_check($viewer, $task, (array) $record, $values);

        case 'task_handover':
            return ws_ai_tk_handover_check($viewer, $task, $values);

        case 'task_time':
            if ($action === 'create') {
                $checked = ws_task_time_add_check($viewer, $task, $values);
            } else {
                $checked = ($action === 'delete') ? ws_task_time_delete_check($viewer, $record) : ws_task_time_update_check($viewer, $record, $values);
            }
            break;

        case 'task_timer':
            $running = ws_task_time_running($viewer['id']);
            $here = $running && ws_task_time_stops_here($running, $task_id);

            if ((string) ($values['timer'] ?? '') === 'stop') {
                return $here ? '' : ($running ? lang('Your timer runs on another task now.') : lang('No timer of yours is running.'));
            }

            if (!ws_task_time_may_log($viewer, $task, ws_task_assignee_ids($task_id))) {
                return lang('Only the people on a task, the one who created it and staff can write time on it.');
            }

            return $here ? lang('The timer is running') : '';
    }

    return $checked['ok'] ? '' : (string) $checked['error'];
}

/**
 * A repeat change laid over the task's repeat, as ws_recurrence_save()
 * takes it. Pure.
 *
 * @param array $record ws_ai_tk_record_of()
 * @param array $values frequency, interval, weekdays, end_date
 * @return array frequency, interval, weekdays, end_date
 */
function ws_ai_tk_repeat_rule($record, $values)
{
    $frequency = (string) ($values['frequency'] ?? ($record['__frequency'] ?? ''));

    return array(
        'frequency' => ($frequency === '') ? 'none' : $frequency,
        'interval'  => max(1, (int) ($values['interval'] ?? ($record['__interval'] ?? 1))),
        'weekdays'  => array_map('intval', (array) ($values['weekdays'] ?? ($record['__weekdays'] ?? array()))),
        'end_date'  => (string) ($values['end_date'] ?? ($record['__end_date'] ?? '')),
    );
}

/**
 * Why the person may not change a task's repeat this way: what cannot go
 * together, then the check of the drawer's save or of its two ways to end it.
 *
 * @param array $viewer
 * @param array $task
 * @param array $record ws_ai_tk_record_of()
 * @param array $values
 * @return string why not, or ''
 */
function ws_ai_tk_repeat_check($viewer, $task, $record, $values)
{
    if (isset($values['end'])) {
        if (count($values) > 1) {
            return lang('Ending a repeat is a change of its own: send end alone.');
        }

        $checked = ws_recurrence_end_check($viewer, $task, (string) $values['end']);

        return $checked['ok'] ? (((string) $record['__frequency'] === '') ? lang('This task does not repeat.') : '') : (string) $checked['error'];
    }

    $rule = ws_ai_tk_repeat_rule($record, $values);

    // Only an Undo sends an empty frequency, to a task that did not repeat.
    if (($rule['frequency'] === 'none') && !array_key_exists('frequency', $values)) {
        return lang('This task does not repeat.');
    }

    if (!empty($values['weekdays']) && ($rule['frequency'] !== 'none')
        && (($rule['frequency'] !== 'weekly') || array_diff($rule['weekdays'], range(1, 7)))) {
        return lang('weekdays are numbers from 1 (Monday) to 7, for a weekly repeat.');
    }

    $checked = ws_recurrence_save_check($viewer, $task, $rule);

    return $checked['ok'] ? '' : (string) $checked['error'];
}

/**
 * Why the person may not hand the task over, stop the run or take the task
 * back: the checks of POST /workspace/tasks/{id}/delegate and its stop.
 *
 * @param array $viewer
 * @param array $task
 * @param array $values agent, instruction, stop
 * @return string why not, or ''
 */
function ws_ai_tk_handover_check($viewer, $task, $values)
{
    if (isset($values['stop'])) {
        if (count($values) > 1) {
            return lang('Stopping an assistant is a change of its own: send stop alone.');
        }

        $back = ((string) $values['stop'] === 'take_back');
        $checked = ws_task_delegation_stop_check($viewer, $task, $back);

        if (!$checked['ok']) {
            return (string) $checked['error'];
        }

        return ($checked['run'] || ($back && ((string) ($task['delegate'] ?? '') !== ''))) ? '' : lang('No assistant is working on this task.');
    }

    $key = (string) ($values['agent'] ?? '');

    if (!ws_assistant($key)) {
        return lang(array('string' => '{var:1} is not switched on on this site.', 'vars' => ws_assistant_name($key)));
    }

    $checked = ws_task_delegate_check($viewer, $task, $key);

    return $checked['ok'] ? '' : (string) $checked['error'];
}

/**
 * A copy of a task as POST /workspace/tasks/{id}/duplicate makes it, in the
 * name of the person: checked, and with $write made with its labels, own
 * fields, cover and card.
 *
 * @param array  $viewer
 * @param array  $task  the task copied
 * @param string $title the copy's, '' for the same
 * @param bool   $write
 * @return array ok, error, task_id
 */
function ws_ai_tk_copy($viewer, $task, $title, $write = false)
{
    // The body the route gives POST /workspace/tasks.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

    $body = ws_api_task_duplicate_body(ws_task_duplicate_read($viewer, $task), ws_task_stage($task), array('title' => $title));
    $made_in = array('id' => 0, 'channel_id' => (int) ($body['channel_id'] ?? 0), 'fields' => '');
    $data = array_diff_key($body, array_flip(array('labels', 'fields', 'column', 'copy_of', 'copy_cover'))) + array('app_id' => 0);

    if (empty($data['assignees']) && empty($data['department_id'])) {
        $data['assignees'] = array((int) $viewer['id']);
    }

    $parts = array('cover' => (int) ($body['copy_cover'] ?? 0), 'channel_id' => $made_in['channel_id'], 'labels' => array(), 'fields' => array());
    $checked = ws_task_create_check($viewer, $data);

    if ($checked['ok'] && !empty($body['labels'])) {
        $checked = ws_task_labels_check($viewer, $made_in, $body['labels']);
        $parts['labels'] = $checked['ids'];
    }

    if ($checked['ok'] && !empty($body['fields'])) {
        $checked = ws_task_fields_check($made_in, $body['fields']);
        $parts['fields'] = $checked['values'] ?? array();
    }

    if ($checked['ok']) {
        $refusal = ws_task_handover_refusal($viewer, $data + array('id' => 0, 'start_date' => null, 'due_date' => null, 'estimate_minutes' => 0, 'department_id' => 0), $data['assignees'] ?? array());
        $checked = array('ok' => ($refusal === ''), 'error' => $refusal);
    }

    if (!$checked['ok'] || !$write) {
        return array('ok' => (bool) $checked['ok'], 'error' => (string) $checked['error'], 'task_id' => 0);
    }

    $made = ws_task_create($viewer, $data + array('stage_id' => (int) ($body['column'] ?? 0)));

    if ($made['ok']) {
        ws_task_made_write($viewer, $made['task_id'], $parts);
    }

    return $made;
}

/* ---------------------------------------------------------------------------
   The writers (ws_change_write())
   --------------------------------------------------------------------------- */

/**
 * Writes a change of these kinds as the person who applies it: checked
 * again, then through the function the task drawer calls.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_ai_tk_write($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;
    $refusal = ws_ai_tk_check($viewer, $type, $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $task_id = ws_ai_tk_task_id($type, $action, $record, $values);
    $task = ($type === 'task_restore') ? ws_task_binned($task_id) : ws_task($task_id);
    $id = ($action === 'create') ? 0 : (int) $record['id'];

    switch ($type) {
        case 'task_note_edit':
            $done = ($action === 'delete') ? ws_task_note_delete($viewer, $task, $record) : ws_task_note_edit($viewer, $task, $record, (string) $values['text']);
            break;

        case 'task_restore':
            $done = ws_task_restore($viewer, $task);
            break;

        case 'task_copy':
            $done = ws_ai_tk_copy($viewer, $task, (string) ($values['title'] ?? ''), true);
            $id = $task_id = (int) $done['task_id'];
            break;

        case 'task_item':
            $done = ws_subtask_create($viewer, $task, (int) $values['item']);
            break;

        case 'task_repeat':
            $done = isset($values['end'])
                ? ws_recurrence_end($viewer, $task, (string) $values['end'])
                : ws_recurrence_save($viewer, $task, ws_ai_tk_repeat_rule($record, $values));
            break;

        case 'task_handover':
            if (isset($values['stop'])) {
                $done = ws_task_delegation_stop($viewer, $task, (string) $values['stop'] === 'take_back');
                break;
            }

            $done = ws_task_delegate($viewer, $task, (string) $values['agent'], (string) ($values['instruction'] ?? ''));

            if ($done['ok']) {
                ws_task_delegation_start((string) $values['agent']);
            }
            break;

        case 'task_time':
            if ($action === 'create') {
                $done = ws_task_time_add($viewer, $task, $values);
                $id = (int) $done['id'];
            } else {
                $done = ($action === 'delete') ? ws_task_time_delete($viewer, $record) : ws_task_time_update($viewer, $record, $values);
            }
            break;

        default:
            $done = ((string) $values['timer'] === 'stop') ? ws_task_time_stop($viewer, $task_id) : ws_task_time_start($viewer, $task);
    }

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) $done['error'], 'id' => 0);
    }

    $line = ($type === 'task_copy') ? 'Task {var:1} was made in the Workspace, on an assistant\'s proposal.' : 'Task {var:1} was changed in the Workspace, on Claude\'s proposal.';
    ws_change_log(lang(array('string' => $line, 'vars' => ws_task_number($task_id))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A note of a task changed or deleted (ws_ai_tk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_task_note_edit($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_note_edit', $action, $record, $values);
}

/**
 * A deleted task brought back (ws_ai_tk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_task_restore($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_restore', $action, $record, $values);
}

/**
 * A copy of a task (ws_ai_tk_write()); the change then points at the copy.
 *
 * @return array ok, error, id
 */
function ws_change_write_task_copy($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_copy', $action, $record, $values);
}

/**
 * A checklist item made a sub-task (ws_ai_tk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_task_item($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_item', $action, $record, $values);
}

/**
 * A task's repeat set, changed or ended (ws_ai_tk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_task_repeat($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_repeat', $action, $record, $values);
}

/**
 * A task handed to an assistant, stopped or taken back (ws_ai_tk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_task_handover($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_handover', $action, $record, $values);
}

/**
 * A time entry written, changed or deleted (ws_ai_tk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_task_time($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_time', $action, $record, $values);
}

/**
 * The person's timer started or stopped (ws_ai_tk_write()).
 *
 * @return array ok, error, id
 */
function ws_change_write_task_timer($viewer, $action, $record, $values)
{
    return ws_ai_tk_write($viewer, 'task_timer', $action, $record, $values);
}

/* ---------------------------------------------------------------------------
   What the model reads to propose them
   --------------------------------------------------------------------------- */

/**
 * read_module's kinds task_parts (one task's notes and time entries with
 * their ids, its checklist by number, its repeat, whom it is with and the
 * asker's timer) and task_bin (the deleted tasks the asker may bring back).
 *
 * @param array  $asker
 * @param string $key  task_parts | task_bin
 * @param array  $args id, or of_id: the task; for the bin a channel
 * @return array
 */
function ws_ai_tk_read($asker, $key, $args)
{
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;
    $id = ($id > 0) ? $id : (is_scalar($args['of_id'] ?? null) ? (int) $args['of_id'] : 0);

    if ($key === 'task_bin') {
        $rows = array_map(function ($task) {
            return array_intersect_key($task, array_flip(array('id', 'number', 'title', 'channel', 'deleted_by', 'days_left')));
        }, ws_task_bin_list($asker, $id));

        return ws_ai_reads_rows_fit(array('data' => $rows));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');

    $task = ws_task($id);

    if (!$task || !ws_search_ai_task_reached($asker, $task)) {
        return array('error' => 'Name a task the person who asked may see, with id.');
    }

    $notes = array();
    $time = array();
    $more = array();

    foreach (ws_task_work_ready() ? (array) db_items("SELECT * FROM ws_task_notes WHERE task_id = '" . $id . "' AND deleted_at = 0 ORDER BY id DESC LIMIT 21") : array() as $note) {
        if (count($notes) >= 20) {
            $more['notes_left_out'] = 'Only the latest 20 notes are here; there are earlier ones.';
            break;
        }

        $notes[] = array(
            'id'     => (int) $note['id'],
            'author' => ws_ai_author($note),
            'mine'   => ((string) $note['sender_kind'] === 'user') && ((int) $note['sender_id'] === (int) $asker['id']),
            'text'   => (string) $note['body'],
        );
    }

    foreach (ws_task_time_ready() ? (array) db_items("SELECT * FROM ws_task_time WHERE task_id = '" . $id . "' ORDER BY worked_on DESC, id DESC LIMIT 21") : array() as $entry) {
        if (count($time) >= 20) {
            $more['time_left_out'] = 'Only the latest 20 time entries are here; time_minutes is the total of all of them.';
            $more['time_minutes'] = (int) db_value("SELECT SUM(minutes) FROM ws_task_time WHERE task_id = '" . $id . "'");
            break;
        }

        $time[] = array(
            'id'        => (int) $entry['id'],
            'person'    => ws_person_name($entry['user_id']),
            'minutes'   => (int) $entry['minutes'],
            'worked_on' => (string) $entry['worked_on'],
            'note'      => (string) $entry['note'],
            'billable'  => ((int) $entry['billable'] === 1),
            'running'   => ((int) $entry['minutes'] === 0) && ((int) $entry['started_at'] > 0),
        );
    }

    $repeat = ws_recurrence_detail($task);

    return ws_ai_reads_rows_fit(array(
        'task'      => '<#task:' . $id . '>',
        'checklist' => ws_checklist_items((string) $task['description']),
        'repeat'    => ($repeat && $repeat['active']) ? array_intersect_key($repeat, array_flip(array('frequency', 'interval', 'weekdays', 'end_date', 'next_date', 'label'))) : null,
        'with'      => ((string) ($task['delegate'] ?? '') !== '') ? ws_assistant_name($task['delegate']) : null,
        'time'      => $time,
    ) + $more + array(
        'data'      => $notes,
    ));
}

/**
 * Marks what a read_module answer gave as known to propose_change
 * (ws_ai_seen_record()): a task's notes and time entries, the bin's tasks.
 *
 * @param array $state  the conversation, by reference
 * @param array $answer ws_ai_module_reads_read()
 */
function ws_ai_tk_seen(&$state, $answer)
{
    $read = (array) ($answer['read'] ?? array());
    $kinds = array(
        'task_parts'   => array('data' => 'task_note_edit', 'time' => 'task_time'),
        'task_bin'     => array('data' => 'task_restore'),
        'time_entries' => array('data' => 'task_time'),
    );

    foreach ($kinds[(string) ($answer['kind'] ?? '')] ?? array() as $list => $type) {
        foreach ((array) ($read[$list] ?? array()) as $row) {
            ws_ai_seen_record($state, $type, (int) ($row['id'] ?? 0));
        }
    }

    // The task itself, for the kinds that change it.
    ws_ai_seen_add($state, (string) ($read['task'] ?? ''));
}
