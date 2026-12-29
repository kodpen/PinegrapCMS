<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - sub-tasks. An item of a task's own checklist (a "- [ ]" line
 * of its description) can be made a task of its own, read as /task reads
 * its words. The new task stands in the same channel and records the task it
 * came from (ws_tasks.parent_task_id); its description is the item as
 * written, which is what ties the item to it, the way an item of a message
 * knows its task (ws_checklist_item_tasks_pair()).
 *
 * From then on the item follows the sub-task: it is ticked while that task
 * is done, worked out on every read, and its own tick is not taken. A
 * cancelled sub-task unties its item, which keeps the tag and counts by its
 * own tick; reopened, the sub-task is followed again. One
 * level only: an item of a sub-task makes no sub-task. A parent that is no
 * longer there leaves its sub-tasks as tasks without a parent.
 *
 * When the last open sub-task of a task closes, Flows hear
 * workspace.task.subtasks_completed about the parent.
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
 * Has the database the parent column (2026.11.0, 11.0.306)?
 *
 * @return bool
 */
function ws_subtasks_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_task_work_ready() && pg_schema_has('ws_tasks', 'parent_task_id');
    }

    return $ready;
}

/**
 * The sub-tasks of a set of tasks, oldest first.
 *
 * @param int[] $parent_ids
 * @return array parent id => ws_tasks rows
 */
function ws_subtask_rows($parent_ids)
{
    $parent_ids = array_values(array_filter(array_map('intval', (array) $parent_ids)));

    if (empty($parent_ids) || !ws_subtasks_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_tasks WHERE parent_task_id IN (" . implode(',', $parent_ids) . ") AND " . ws_task_live_sql() . " ORDER BY id LIMIT 2000") as $row) {
        $out[(int) $row['parent_task_id']][] = $row;
    }

    return $out;
}

/**
 * Which item of a task's own checklist each sub-task was made of. Pure.
 *
 * @param string  $description the parent's description
 * @param array[] $rows        its sub-tasks (id, description, ...), in id order
 * @return array item => the sub-task's row
 */
function ws_subtask_items($description, $rows)
{
    $by_id = array();

    foreach ((array) $rows as $row) {
        $by_id[(int) $row['id']] = $row;
    }

    $out = array();

    foreach (ws_checklist_item_tasks_pair(ws_checklist_items($description), (array) $rows) as $item => $task_id) {
        $out[$item] = $by_id[$task_id];
    }

    return $out;
}

/**
 * Whether an item follows its sub-task: every status but cancelled. A
 * cancelled sub-task would hold its item open for good, so the item is
 * untied and counts by its own tick until the sub-task is reopened. Pure.
 *
 * @param array $row the sub-task
 * @return bool
 */
function ws_subtask_follows($row)
{
    return ((string) ($row['status'] ?? '') !== 'cancelled');
}

/**
 * A list's ticks with the items made into sub-tasks following them: ticked
 * while the sub-task is done, whatever was ticked by hand; an item of a
 * cancelled sub-task keeps its own tick. Pure.
 *
 * @param array $ticks item => checked (bool)
 * @param array $items item => sub-task row (ws_subtask_items())
 * @return array item => checked (bool)
 */
function ws_subtask_ticks($ticks, $items)
{
    foreach ((array) $items as $item => $row) {
        if (ws_subtask_follows($row)) {
            $ticks[(int) $item] = ((string) $row['status'] === 'done');
        }
    }

    return $ticks;
}

/**
 * The item => sub-task rows of one task, read from the database.
 *
 * @param array $task
 * @return array
 */
function ws_subtask_items_of($task)
{
    if (!ws_subtasks_ready() || ((int) ($task['parent_task_id'] ?? 0) > 0) || (strpos((string) $task['description'], '[') === false)) {
        return array();
    }

    $rows = ws_subtask_rows(array($task['id']));

    return ws_subtask_items($task['description'], $rows[(int) $task['id']] ?? array());
}

/**
 * Whether a reader may make sub-tasks of a task's checklist: who may change
 * the task, on a task that is no sub-task itself and has a checklist.
 *
 * @param array $task
 * @param bool  $can_edit ws_can_edit_task() for the reader
 * @return bool
 */
function ws_subtask_offered($task, $can_edit)
{
    return $can_edit && ws_subtasks_ready() && ((int) ($task['parent_task_id'] ?? 0) === 0)
        && !empty(ws_checklist_items($task['description'] ?? ''));
}

/**
 * The checks ws_subtask_create() makes, without writing.
 *
 * @param array $viewer
 * @param array $task the parent
 * @param int   $item
 * @return array ok, error, data (the fields ws_task_create() takes), parsed
 *               (ws_command_task_labels(): the labels its "#name" words put
 *               on once the task is made)
 */
function ws_subtask_check($viewer, $task, $item)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'data' => array());
    };

    if (!ws_subtasks_ready()) {
        return $fail(lang('Invalid request.'));
    }

    if ((int) ($task['parent_task_id'] ?? 0) > 0) {
        return $fail(lang('An item of a sub-task cannot be made a task.'));
    }

    if (!ws_subtask_offered($task, ws_can_edit_task($viewer, $task))) {
        return $fail(lang('You cannot change this task.'));
    }

    $items = ws_checklist_items($task['description']);
    $item = (int) $item;

    if (!isset($items[$item])) {
        return $fail(lang('That item is no longer in the list.'));
    }

    if (isset(ws_subtask_items_of($task)[$item])) {
        return $fail(lang('A task was already made of that item.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    // "#name" words put on the labels they name, as in /task.
    $parsed = ws_command_task_labels($viewer, array('id' => (int) $task['channel_id']), ws_checklist_item_task_fields($items[$item]['text'], $viewer['id'], ws_team_members()));

    if ($parsed['title'] === '') {
        return $fail(lang('The item gives the task no title.'));
    }

    if (!ws_can_assign_to($viewer, $parsed['assignees'])) {
        return $fail(lang('You may only give tasks to yourself or to the people in the departments you lead.'));
    }

    // Whoever may hand it over anyway does so from /task's card, which shows
    // the clash.
    $check = ws_task_handover($viewer, $parsed, $parsed['assignees']);

    if ($check['hard']) {
        return $fail(($check['refusal'] !== '') ? $check['refusal'] : lang('Somebody on this task is away then. Write it with /task to see the clash.'));
    }

    $data = array(
        'title'            => $parsed['title'],
        'description'      => $parsed['description'],
        'priority'         => $parsed['priority'],
        'start_date'       => $parsed['start_date'],
        'due_date'         => $parsed['due_date'],
        'estimate_minutes' => $parsed['estimate_minutes'],
        'department_id'    => $parsed['department_id'],
        'channel_id'       => (int) $task['channel_id'],
        'assignees'        => $parsed['assignees'],
        'refs'             => $parsed['refs'],
    );

    if ($parsed['due_time'] !== null) {
        $data['due_time'] = $parsed['due_time'];
    }

    $checked = ws_task_create_check($viewer, $data);

    if (!$checked['ok']) {
        return $fail($checked['error']);
    }

    return array('ok' => true, 'error' => '', 'data' => $data, 'parsed' => $parsed);
}

/**
 * Makes one item of a task's own checklist a sub-task. No card is posted:
 * the item shows the sub-task's tag from then on.
 *
 * @param array $viewer
 * @param array $task the parent
 * @param int   $item
 * @return array ok, error, task_id
 */
function ws_subtask_create($viewer, $task, $item)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_work.php');

    // Pressed twice, or by two people at once, it is made once.
    return ws_checklist_in_turn('task', $task['id'], function () use ($viewer, $task, $item) {
        $task = ws_task((int) $task['id']) ?: $task;
        $check = ws_subtask_check($viewer, $task, $item);

        if (!$check['ok']) {
            return array('ok' => false, 'error' => $check['error'], 'task_id' => 0);
        }

        $result = ws_task_create($viewer, $check['data']);

        if (!$result['ok']) {
            return array('ok' => false, 'error' => $result['error'], 'task_id' => 0);
        }

        db("UPDATE ws_tasks SET parent_task_id = '" . (int) $task['id'] . "' WHERE id = '" . (int) $result['task_id'] . "'");
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

        ws_command_task_labels_write($viewer, (int) $result['task_id'], $check['parsed']);

        // The item now follows the new task, open: the count moves with it.
        ws_task_progress_refresh($task['id']);

        return array('ok' => true, 'error' => '', 'task_id' => (int) $result['task_id']);
    });
}

/**
 * After a sub-task changed status: the parent's count follows, and when the
 * last open sub-task closed Flows hear it about the parent.
 *
 * @param array  $viewer
 * @param array  $task     the sub-task as it is now
 * @param string $previous its status before
 */
function ws_subtask_status_changed($viewer, $task, $previous)
{
    $parent_id = (int) ($task['parent_task_id'] ?? 0);

    if (($parent_id <= 0) || !ws_subtasks_ready()) {
        return;
    }

    $parent = ws_task($parent_id);

    if (!$parent) {
        return;
    }

    ws_task_progress_refresh($parent_id);

    if (!ws_task_is_open($previous) || ws_task_is_open($task['status'])) {
        return;
    }

    $statuses = array();

    foreach ((array) db_items("SELECT status FROM ws_tasks WHERE parent_task_id = '" . $parent_id . "' AND " . ws_task_live_sql()) as $row) {
        $statuses[] = (string) $row['status'];
    }

    if (!ws_subtasks_all_closed($statuses) || !function_exists('ws_event')) {
        return;
    }

    $event = ws_task_event_payload($parent, ws_task_assignee_ids($parent_id)) + array(
        'subtasks'   => count($statuses),
        'subtask_id' => (int) $task['id'],
        'actor_id'   => (int) $viewer['id'],
    );

    ws_event('workspace.task.subtasks_completed', $event);
}

/**
 * The parent whose count is worked out again after a change of a sub-task:
 * new words in its description untie it from its item, which then counts by
 * its own tick. Pure.
 *
 * @param array $task  the sub-task before the change: id, parent_task_id, description
 * @param array $clean the fields the change writes
 * @return int the parent's id, 0 for none
 */
function ws_subtask_parent_to_count($task, $clean)
{
    $parent_id = (int) ($task['parent_task_id'] ?? 0);

    if (($parent_id <= 0) || !array_key_exists('description', (array) $clean)) {
        return 0;
    }

    return (trim((string) $clean['description']) !== trim((string) ($task['description'] ?? ''))) ? $parent_id : 0;
}

/**
 * Whether none of a task's sub-tasks is open any more. Pure.
 *
 * @param string[] $statuses the sub-tasks' statuses
 * @return bool
 */
function ws_subtasks_all_closed($statuses)
{
    foreach ((array) $statuses as $status) {
        if (ws_task_is_open($status)) {
            return false;
        }
    }

    return !empty($statuses);
}

/**
 * A sub-task's tag beside its item: a pill with the number, the first
 * person's face and the due day while open, else its status. A reader who
 * may not see the task reads only that the item follows a task.
 *
 * @param array      $row    the sub-task
 * @param array|null $person ws_people() entry of its first person
 * @param bool       $seen   ws_can_see_task() for the reader
 * @param string     $today  Y-m-d
 * @return string
 */
function ws_subtask_tag_html($row, $person, $seen, $today = '')
{
    if (!$seen) {
        return '<span class="ws-subtask-tag is-muted">' . h(lang('Follows a task')) . '</span>';
    }

    $number = ws_task_number($row['id']);
    $open = ws_task_is_open($row['status']);
    $due = ws_task_date_value($row['due_date'] ?? '');
    $html = '<button type="button" class="ws-subtask-tag" data-ws-subtask="' . (int) $row['id'] . '" title="' . h($number . ' · ' . $row['title']) . '">'
        . '<span class="ws-subtask-number">' . h($number) . '</span>';

    if (is_array($person)) {
        $html .= '<img class="ws-subtask-face" src="' . h($person['avatar']) . '" alt="' . h($person['name']) . '" width="18" height="18">';
    }

    if ($open && ($due !== '')) {
        $late = ws_task_is_overdue($due, $row['status'], ($today !== '') ? $today : date('Y-m-d'));
        $html .= '<span class="ws-subtask-due' . ($late ? ' is-late' : '') . '">' . h(ws_task_due_label($row, $today)) . '</span>';
    } else {
        $html .= '<span class="ws-subtask-state is-' . h($row['status']) . '">' . h(ws_task_status_label($row['status'])) . '</span>';
    }

    return $html . '</button>';
}

/**
 * The drawer's checks with the followed items in them: ticked while the
 * sub-task is done, closed to a press. An item of a cancelled sub-task keeps
 * its own check (or none), so it takes a press. Pure.
 *
 * @param array $checks item => [checked, name, at] (ws_task_checks_map())
 * @param array $items  item => sub-task row (ws_subtask_items())
 * @param array $seen   sub-task id => ws_can_see_task() for the reader
 * @return array
 */
function ws_subtask_list_checks($checks, $items, $seen)
{
    foreach ((array) $items as $item => $row) {
        if (!ws_subtask_follows($row)) {
            continue;
        }

        $id = (int) $row['id'];

        $checks[$item] = array(
            'checked' => ((string) $row['status'] === 'done'),
            'name'    => '',
            'at'      => '',
            'locked'  => true,
            'title'   => !empty($seen[$id]) ? lang(array('string' => 'Follows {var:1}', 'vars' => ws_task_number($id))) : lang('Follows a task'),
        );
    }

    return $checks;
}

/**
 * What the drawer's own checklist draws about sub-tasks: each followed
 * item's state (ws_subtask_list_checks()) and every made item's tag,
 * and whether "Make a task" is offered on the other items.
 *
 * @param array $viewer
 * @param array $task
 * @param bool  $can_edit
 * @param array $checks item => [checked, name, at] (ws_task_checks_map())
 * @return array checks (with the followed items), item_tasks (ws_render_body())
 */
function ws_subtask_list_parts($viewer, $task, $can_edit, $checks)
{
    $items = ws_subtask_items_of($task);
    $assignees = ws_task_assignees_map(array_map(function ($row) { return (int) $row['id']; }, $items));
    $first = array();

    foreach ($assignees as $task_id => $ids) {
        if (!empty($ids)) {
            $first[$task_id] = (int) reset($ids);
        }
    }

    $people = ws_people(array_values($first));
    $today = ws_task_reader_today();
    $html = array();
    $seen = array();

    foreach ($items as $item => $row) {
        $id = (int) $row['id'];
        $seen[$id] = ws_can_see_task($viewer, $row, $assignees[$id] ?? array());
        $html[$item] = ws_subtask_tag_html($row, isset($first[$id]) ? ($people[$first[$id]] ?? null) : null, $seen[$id], $today);
    }

    return array(
        'checks'     => ws_subtask_list_checks($checks, $items, $seen),
        // Made in the parent's channel, so only by who may write there
        // (ws_task_validate()).
        'item_tasks' => array('tasks' => array(), 'html' => $html, 'make' => ws_subtask_offered($task, $can_edit)
            && (((int) $task['channel_id'] <= 0) || ws_can_post_channel($viewer, ws_channel($task['channel_id']))), 'pill' => true),
    );
}

/**
 * The parents of a set of tasks that are not in the bin.
 *
 * @param array[] $tasks rows of ws_tasks
 * @return array parent id => true
 */
function ws_subtask_live_parents($tasks)
{
    $ids = array();

    foreach ((array) $tasks as $task) {
        if ((int) ($task['parent_task_id'] ?? 0) > 0) {
            $ids[(int) $task['parent_task_id']] = (int) $task['parent_task_id'];
        }
    }

    if (empty($ids)) {
        return array();
    }

    return array_fill_keys(array_map('intval', (array) db_values("SELECT id FROM ws_tasks WHERE id IN (" . implode(',', $ids) . ") AND " . ws_task_live_sql())), true);
}

/**
 * The parent a sub-task names in lists and on cards, null without one or
 * while it is in the bin. Pure.
 *
 * @param array $task
 * @param array $live ws_subtask_live_parents()
 * @return array|null id, number
 */
function ws_subtask_parent_brief($task, $live)
{
    $parent_id = (int) ($task['parent_task_id'] ?? 0);

    return (($parent_id > 0) && isset($live[$parent_id])) ? array('id' => $parent_id, 'number' => ws_task_number($parent_id)) : null;
}

/**
 * The parent a sub-task shows ("Part of T-128"), or null.
 *
 * @param array $viewer
 * @param array $task
 * @return array|null id, number, title ('' when the reader may not open it), can_open
 */
function ws_subtask_parent_detail($viewer, $task)
{
    $parent_id = (int) ($task['parent_task_id'] ?? 0);
    $parent = ($parent_id > 0) ? ws_task($parent_id) : null;

    if (!$parent) {
        return null;
    }

    $seen = ws_can_see_task($viewer, $parent);

    return array(
        'id'       => $parent_id,
        'number'   => ws_task_number($parent_id),
        'title'    => $seen ? (string) $parent['title'] : '',
        'can_open' => $seen,
    );
}

/**
 * The ids of a task's sub-tasks, for the API.
 *
 * @param int $task_id
 * @return int[]
 */
function ws_subtask_ids($task_id)
{
    if (!ws_subtasks_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT id FROM ws_tasks WHERE parent_task_id = '" . (int) $task_id . "' AND " . ws_task_live_sql() . " ORDER BY id LIMIT 500"));
}
