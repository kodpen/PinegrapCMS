<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what happens inside a task while it is worked on: its
 * checklist, how far that has got, and the notes people add along the way.
 *
 * A task's checklist has two sources and they count together. The "- [ ]"
 * lines of the task's own description are ticked on the task (ws_task_checks).
 * A checklist written in a channel and turned into the task stays in its
 * message (ws_tasks.checklist_message_id): it is ticked in the channel or on
 * the task, and both show the same ticks, because there is only one set -
 * ws_checks, the message's. items_total / items_done on the task row keep the
 * count, so lists, cards and the board show the progress without reading a
 * list. A full list does not close the task; the screens offer to.
 *
 * Notes are dated lines on a task: what was tried, what the customer said.
 * Tags work in them; a person mentioned in one is told, and so are the people
 * on the task and the one who made it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The longest note, in characters. */
define('WS_TASK_NOTE_MAX', 4000);

/**
 * Are the columns and tables there? The 2026.4.4 step 4.86 adds them; until it
 * has run a task has neither progress nor notes.
 *
 * @return bool
 */
function ws_task_work_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_task_checks') && pg_schema_has('ws_task_notes')
            && pg_schema_has('ws_tasks', 'notes_count');
    }

    return $ready;
}

/**
 * Whether a note keeps the OAuth connection it was written through
 * (ws_task_notes.via_client_id).
 *
 * @return bool
 */
function ws_task_note_via_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_task_notes', 'via_client_id');
    }

    return $ready;
}

/* ---------------------------------------------------------------------------
   Checklist and progress
   --------------------------------------------------------------------------- */

/**
 * Who ticked what on a set of tasks' own checklists.
 *
 * @param int[] $task_ids
 * @return array task id => item => [checked, user_id, name, at, updated_at]
 */
function ws_task_checks_map($task_ids)
{
    $task_ids = array_values(array_filter(array_map('intval', (array) $task_ids)));

    if (empty($task_ids) || !ws_task_work_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM ws_task_checks WHERE task_id IN (" . implode(',', $task_ids) . ")");
    $user_ids = array();

    foreach ($rows as $row) {
        $user_ids[] = (int) $row['user_id'];
    }

    $people = ws_people($user_ids);
    $out = array();

    foreach ($rows as $row) {
        $out[(int) $row['task_id']][(int) $row['item']] = array(
            'checked' => ((int) $row['checked'] === 1),
            'user_id' => (int) $row['user_id'],
            'name'    => $people[(int) $row['user_id']]['name'] ?? ws_person_name($row['user_id']),
            'at'      => ws_time_label($row['updated_at']),
            'updated_at' => (int) $row['updated_at'],
        );
    }

    return $out;
}

/**
 * The channel message whose checklist a task carries, while it is there.
 *
 * @param array $task
 * @return array|null
 */
function ws_task_checklist_message($task)
{
    if ((int) ($task['checklist_message_id'] ?? 0) <= 0) {
        return null;
    }

    $message = ws_message($task['checklist_message_id']);

    return ($message && ((int) $message['deleted_at'] === 0)) ? $message : null;
}

/**
 * How many items of a list are done: a tick given since overrides how the
 * item was written.
 *
 * @param array[] $items  ws_checklist_items()
 * @param array   $ticks  item => checked (bool)
 * @return int
 */
function ws_checklist_done_count($items, $ticks)
{
    $done = 0;

    foreach ($items as $item) {
        if (array_key_exists($item['index'], $ticks) ? $ticks[$item['index']] : $item['checked']) {
            $done++;
        }
    }

    return $done;
}

/**
 * Counts a task's checklist again and keeps the count on the row. The row's
 * updated_at moves only when the count did, which is what redraws the task's
 * card in an open channel.
 *
 * @param int $task_id
 */
function ws_task_progress_refresh($task_id)
{
    if (!ws_task_work_ready()) {
        return;
    }

    $task = ws_task($task_id);

    if (!$task) {
        return;
    }

    $total = 0;
    $done = 0;

    $items = ws_checklist_items($task['description']);

    if (!empty($items)) {
        $ticks = array();

        foreach ((array) db_items("SELECT item, checked FROM ws_task_checks WHERE task_id = '" . (int) $task['id'] . "'") as $row) {
            $ticks[(int) $row['item']] = ((int) $row['checked'] === 1);
        }

        // An item made into a sub-task counts as done while that task is;
        // a cancelled one's item counts by its own tick.
        $ticks = ws_subtask_ticks($ticks, ws_subtask_items_of($task));

        $total += count($items);
        $done += ws_checklist_done_count($items, $ticks);
    }

    $message = ws_task_checklist_message($task);

    if ($message) {
        $items = ws_checklist_items($message['body']);
        $ticks = array();

        if (ws_interact_ready()) {
            foreach ((array) db_items("SELECT item, checked FROM ws_checks WHERE message_id = '" . (int) $message['id'] . "'") as $row) {
                $ticks[(int) $row['item']] = ((int) $row['checked'] === 1);
            }
        }

        $total += count($items);
        $done += ws_checklist_done_count($items, $ticks);
    }

    $total = min(65535, $total);
    $done = min($total, $done);

    if (($total !== (int) $task['items_total']) || ($done !== (int) $task['items_done'])) {
        db("UPDATE ws_tasks SET items_total = '" . $total . "', items_done = '" . $done . "', updated_at = '" . time() . "'
            WHERE id = '" . (int) $task['id'] . "'");

        // The badge under the channel list shows the new share.
        if ($message) {
            ws_message_touch($message['id']);
        }
    }
}

/**
 * The tasks that carry a message's checklist, counted again after the list
 * changed in the channel: a tick, an edit, the message deleted.
 *
 * @param int $message_id
 */
function ws_checklist_tasks_refresh($message_id)
{
    if (!ws_task_work_ready()) {
        return;
    }

    foreach ((array) db_values("SELECT id FROM ws_tasks WHERE checklist_message_id = '" . (int) $message_id . "'") as $task_id) {
        ws_task_progress_refresh((int) $task_id);
    }
}

/**
 * A task's progress as the screens and the API show it, or null when the
 * task has no checklist.
 *
 * @param array $task
 * @return array|null done, total, percent, complete
 */
function ws_task_progress($task)
{
    $total = (int) ($task['items_total'] ?? 0);

    if ($total <= 0) {
        return null;
    }

    $done = min($total, (int) ($task['items_done'] ?? 0));

    return array(
        'done'     => $done,
        'total'    => $total,
        'percent'  => (int) floor(($done * 100) / $total),
        'complete' => ($done === $total),
    );
}

/**
 * The checks ws_task_check_set() makes, without writing, so that the API's
 * dry run meets the same refusals.
 *
 * @param array $viewer
 * @param array $task
 * @param int   $item
 * @return array ok, error, field
 */
function ws_task_check_set_check($viewer, $task, $item)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'field' => 'item');
    };

    if (!ws_task_work_ready()) {
        return $fail(lang('Invalid request.'));
    }

    if (!ws_can_edit_task($viewer, $task)) {
        return $fail(lang('You cannot change this task.'));
    }

    $items = ws_checklist_items($task['description']);
    $item = (int) $item;

    if (!isset($items[$item])) {
        return $fail(lang('That item is no longer in the list.'));
    }

    $subtasks = ws_subtask_items_of($task);

    // A cancelled sub-task's item is untied and takes a tick again.
    if (isset($subtasks[$item]) && ws_subtask_follows($subtasks[$item])) {
        return $fail(lang('That item follows its sub-task.'));
    }

    return array('ok' => true, 'error' => '', 'field' => '');
}

/**
 * Ticks one item of a task's own checklist (a line of its description), or
 * clears it. Whoever may change the task may.
 *
 * @param array $viewer
 * @param array $task
 * @param int   $item
 * @param bool  $checked
 * @return array ok, error, field
 */
function ws_task_check_set($viewer, $task, $item, $checked)
{
    $check = ws_task_check_set_check($viewer, $task, $item);

    if (!$check['ok']) {
        return $check;
    }

    ws_task_checks_write($viewer, $task, array((int) $item => (bool) $checked));

    return array('ok' => true, 'error' => '', 'field' => '');
}

/**
 * Writes ticks on a task's own checklist, once each was let through
 * (ws_task_check_set_check()): counted and announced once for all of them.
 *
 * @param array  $viewer
 * @param array  $task
 * @param bool[] $ticks item => ticked
 */
function ws_task_checks_write($viewer, $task, $ticks)
{
    $ticked = false;

    foreach ((array) $ticks as $item => $checked) {
        db("INSERT INTO ws_task_checks (task_id, item, checked, user_id, updated_at)
            VALUES ('" . (int) $task['id'] . "', '" . (int) $item . "', '" . ($checked ? 1 : 0) . "', '" . (int) $viewer['id'] . "', '" . time() . "')
            ON DUPLICATE KEY UPDATE checked = VALUES(checked), user_id = VALUES(user_id), updated_at = VALUES(updated_at)");

        // A tick that changed something (1 a new row, 2 a row changed).
        $ticked = (mysqli_affected_rows(db::$con) > 0) || $ticked;
    }

    ws_task_progress_refresh($task['id']);

    if ($ticked) {
        ws_task_updated_announce($task['id'], array('ticks'));
    }
}

/**
 * The checklist lines of a text alone, drawn as one list with its ticks.
 *
 * @param array  $viewer
 * @param string $body
 * @param array  $checks item => [checked, name, at]
 * @param bool   $can_check
 * @param array|null $item_tasks what each item shows about its task (ws_render_body())
 * @return string
 */
function ws_checklist_only_html($viewer, $body, $checks, $can_check, $item_tasks = null)
{
    $lines = array();

    foreach (ws_checklist_items($body) as $item) {
        $lines[] = '- [' . ($item['checked'] ? 'x' : ' ') . '] ' . $item['text'];
    }

    if (empty($lines)) {
        return '';
    }

    $text = implode("\n", $lines);

    return ws_render_body($text, ws_refs_resolve($viewer, ws_tokens($text)), $checks, $can_check, null, $item_tasks);
}

/**
 * Everything the task drawer shows about the checklist: the count, the
 * task's own items, and the channel list it carries.
 *
 * @param array $viewer
 * @param array $task
 * @param bool  $can_edit
 * @return array
 */
function ws_task_checklist_detail($viewer, $task, $can_edit)
{
    $own = ws_checklist_items($task['description']);
    $detail = array(
        'progress'  => ws_task_progress($task),
        'own_count' => count($own),
        'own_html'  => '',
        'message'   => null,
    );

    if (!empty($own)) {
        $checks = ws_task_checks_map(array($task['id']));
        // Items made into sub-tasks follow them and carry their tags; the
        // others offer "Make a task" (subtasks.php).
        $parts = ws_subtask_list_parts($viewer, $task, $can_edit, $checks[(int) $task['id']] ?? array());
        $detail['own_html'] = ws_checklist_only_html($viewer, $task['description'], $parts['checks'], $can_edit && ws_task_work_ready(), $parts['item_tasks']);
    }

    $message = ws_task_checklist_message($task);

    if ($message) {
        $channel = ws_channel($message['channel_id']);

        if (ws_can_read_channel($viewer, $channel)) {
            $checks = ws_checks_map(array($message['id']));
            if ($message['sender_kind'] === 'user') {
                $author = ws_person_name($message['sender_id']);
            } elseif (($message['sender_kind'] === 'guest') && function_exists('ws_guest_sender')) {
                // A list written by the guest of a room (guests.php).
                $author = ws_guest_sender((int) $message['sender_id'])['name'];
            } else {
                $author = ws_app_sender((int) $message['sender_id'], (int) $message['created_at'])['name'];
            }

            $detail['message'] = array(
                'id'      => (int) $message['id'],
                'channel' => (string) $channel['name'],
                'author'  => $author,
                'count'   => count(ws_checklist_items($message['body'])),
                'url'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $channel['id'] . '&message=' . (int) $message['id'],
                // Ticked where ws_check_check() lets it be: not in an earlier
                // version of the conversation.
                'html'    => ws_checklist_only_html($viewer, $message['body'], $checks[(int) $message['id']] ?? array(),
                    ws_can_post_channel($viewer, $channel) && ws_interact_ready() && !(function_exists('ws_message_in_past') && ws_message_in_past($message))),
            );
        } else {
            // The count still includes it; the reader only cannot open it.
            $detail['message'] = array('id' => 0, 'channel' => '', 'author' => '', 'count' => count(ws_checklist_items($message['body'])), 'url' => '', 'html' => '');
        }
    }

    return $detail;
}

/**
 * The tasks that carry the checklists of a page of messages, for the badge
 * under each list.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => [ [id, number, title, progress, open, url] ]
 */
function ws_checklist_tasks_map($viewer, $message_ids)
{
    $message_ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if (empty($message_ids) || !ws_task_work_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM ws_tasks WHERE checklist_message_id IN (" . implode(',', $message_ids) . ") AND " . ws_task_live_sql() . " ORDER BY id");
    $assignees = ws_task_assignees_map(array_map(function ($row) { return (int) $row['id']; }, $rows));
    $out = array();

    foreach ($rows as $task) {
        if (!ws_can_see_task($viewer, $task, $assignees[(int) $task['id']] ?? array())) {
            continue;
        }

        $out[(int) $task['checklist_message_id']][] = ws_message_task_row($task);
    }

    return $out;
}

/**
 * Checks the message a new task is to carry the checklist of.
 *
 * @param array $viewer
 * @param int   $message_id
 * @return array|string the message, or why not
 */
function ws_checklist_message_for_task($viewer, $message_id)
{
    $message = ws_message((int) $message_id);

    if (!$message || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel($message['channel_id']))) {
        return lang('That message could not be found.');
    }

    if (empty(ws_checklist_items($message['body']))) {
        return lang('That message has no checklist.');
    }

    return $message;
}

/* ---------------------------------------------------------------------------
   One checklist item made into a task
   --------------------------------------------------------------------------- */

/**
 * A checklist item read as /task reads the words after it: dates, a time,
 * an estimate, tags of people and typed usernames. A task given to nobody is
 * the author's own; the item as written is the description, which is what
 * ties the task to its item (ws_checklist_item_tasks_pair()).
 *
 * @param string      $text      the item's words (ws_checklist_items())
 * @param int         $author_id who makes the task
 * @param array[]     $team      ws_team_members()
 * @param string|null $today     Y-m-d, the author's own day when not given
 * @return array ws_command_parse_task() fields and description
 */
function ws_checklist_item_task_fields($text, $author_id, $team, $today = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    $parsed = ws_command_typed_assignees(ws_command_parse_task($text, ($today === null) ? ws_task_reader_today() : $today), $team);

    if (empty($parsed['assignees']) && ((int) $parsed['department_id'] === 0)) {
        $parsed['assignees'] = array((int) $author_id);
    }

    $parsed['description'] = trim((string) $text);

    return $parsed;
}

/**
 * Which item of a list each task was made of: a task made of an item carries
 * the message as source_message_id and the item's words as its description.
 * Like a tick after an edit (ws_checks_remap_in()), an item keeps its task
 * wherever it moved while its words stay the same; each task, oldest first,
 * takes the first item with its words that no earlier task holds.
 *
 * @param array[] $items ws_checklist_items()
 * @param array[] $tasks id, description; in id order
 * @return array item => task id
 */
function ws_checklist_item_tasks_pair($items, $tasks)
{
    $places = array();

    foreach ((array) $items as $item) {
        $places[$item['text']][] = (int) $item['index'];
    }

    $out = array();

    foreach ((array) $tasks as $task) {
        $text = trim((string) $task['description']);

        if (($text !== '') && !empty($places[$text])) {
            $out[array_shift($places[$text])] = (int) $task['id'];
        }
    }

    return $out;
}

/**
 * Whether a message's checklist items may be made into tasks by a reader:
 * a person's or an application's message, note or decision that is there,
 * holds a checklist, in a channel the reader may write in (as /task needs).
 *
 * @param array $message
 * @param bool  $can_post the reader may post in its channel, now
 * @return bool
 */
function ws_checklist_item_task_offered($message, $can_post)
{
    return $can_post && ((int) ($message['deleted_at'] ?? 0) === 0)
        && in_array((string) ($message['kind'] ?? ''), array('message', 'note', 'decision'), true)
        && in_array((string) ($message['sender_kind'] ?? ''), array('user', 'app'), true)
        && !empty(ws_checklist_items($message['body'] ?? ''));
}

/**
 * The tasks made of the checklist items of a page of messages.
 *
 * @param array[] $rows ws_messages rows
 * @return array message id => item => task id
 */
function ws_checklist_item_tasks_map($rows)
{
    $lists = array();
    $channels = array();

    foreach ((array) $rows as $row) {
        if (((int) $row['deleted_at'] > 0) || (strpos((string) $row['body'], '[') === false)) {
            continue;
        }

        $items = ws_checklist_items($row['body']);

        if (!empty($items)) {
            $lists[(int) $row['id']] = $items;
            $channels[(int) $row['channel_id']] = (int) $row['channel_id'];
        }
    }

    // A task made in a discussion is a task of its channel (ws_task_validate()).
    foreach ($channels as $channel_id) {
        $channel = ws_channel($channel_id);
        $parent = ($channel && function_exists('ws_thread_parent_id')) ? (int) ws_thread_parent_id($channel) : 0;

        if ($parent > 0) {
            $channels[$parent] = $parent;
        }
    }

    if (empty($lists)) {
        return array();
    }

    // The channel narrows the read to its index; such a task is made in the
    // message's channel, or the channel of its discussion.
    $tasks = array();

    foreach ((array) db_items("SELECT id, source_message_id, description FROM ws_tasks
            WHERE channel_id IN (" . implode(',', $channels) . ") AND source_message_id IN (" . implode(',', array_keys($lists)) . ")
                AND description <> '' AND " . ws_task_live_sql() . "
            ORDER BY id") as $task) {
        $tasks[(int) $task['source_message_id']][] = $task;
    }

    $out = array();

    foreach ($tasks as $message_id => $list) {
        $pairs = ws_checklist_item_tasks_pair($lists[$message_id] ?? array(), $list);

        if (!empty($pairs)) {
            $out[$message_id] = $pairs;
        }
    }

    return $out;
}

/**
 * The checks ws_checklist_item_task() makes, without writing.
 *
 * @param array $viewer
 * @param array $message
 * @param int   $item
 * @return array ok, error, channel, data (the fields ws_task_create() takes),
 *               parsed (ws_command_task_labels(): the labels its "#name"
 *               words put on once the task is made)
 */
function ws_checklist_item_task_check($viewer, $message, $item)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'channel' => null, 'data' => array());
    };

    $channel = ws_channel($message['channel_id']);

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return $fail(lang('That message could not be found.'));
    }

    $can_post = ws_can_post_channel($viewer, $channel) && !ws_message_in_past($message);

    if (!ws_checklist_item_task_offered($message, $can_post)) {
        return $fail($can_post ? lang('That message has no checklist.') : lang('You cannot post in that channel.'));
    }

    $items = ws_checklist_items($message['body']);
    $item = (int) $item;

    if (!isset($items[$item])) {
        return $fail(lang('That item is no longer in the list.'));
    }

    $made = ws_checklist_item_tasks_map(array($message));

    if (isset($made[(int) $message['id']][$item])) {
        return $fail(lang('A task was already made of that item.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    // "#name" words put on the labels they name, as in /task.
    $parsed = ws_command_task_labels($viewer, $channel, ws_checklist_item_task_fields($items[$item]['text'], $viewer['id'], ws_team_members()));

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
        'title'             => $parsed['title'],
        'description'       => $parsed['description'],
        'priority'          => $parsed['priority'],
        'start_date'        => $parsed['start_date'],
        'due_date'          => $parsed['due_date'],
        'estimate_minutes'  => $parsed['estimate_minutes'],
        'department_id'     => $parsed['department_id'],
        'channel_id'        => (int) $channel['id'],
        'source_message_id' => (int) $message['id'],
        'assignees'         => $parsed['assignees'],
        'refs'              => $parsed['refs'],
    );

    if ($parsed['due_time'] !== null) {
        $data['due_time'] = $parsed['due_time'];
    }

    $checked = ws_task_create_check($viewer, $data);

    if (!$checked['ok']) {
        return $fail($checked['error']);
    }

    return array('ok' => true, 'error' => '', 'channel' => $channel, 'data' => $data, 'parsed' => $parsed);
}

/**
 * Runs a write of one checklist after the writes of the same list that are
 * under way, so that what $write reads first is what they left.
 *
 * @param string   $of    task | message: whose list it is
 * @param int      $id
 * @param callable $write
 * @return mixed what $write returns
 */
function ws_checklist_in_turn($of, $id, $write)
{
    // GET_LOCK names belong to the whole database server, hence the database.
    $lock = "CONCAT('pg_ws_list_', MD5(CONCAT(DATABASE(), ':" . e($of) . ":', " . (int) $id . ")))";
    db_value("SELECT GET_LOCK(" . $lock . ", 5)");

    try {
        return $write();
    } finally {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

/**
 * Makes one item of a message's checklist a task in the message's channel,
 * read as /task reads its words. No card is posted: the item shows the
 * task's tag from then on, for everybody, since the message is redrawn.
 *
 * @param array $viewer
 * @param array $message
 * @param int   $item
 * @return array ok, error, task_id
 */
function ws_checklist_item_task($viewer, $message, $item)
{
    // Pressed twice, or by two people at once, it is made once.
    return ws_checklist_in_turn('message', $message['id'], function () use ($viewer, $message, $item) {
        $check = ws_checklist_item_task_check($viewer, $message, $item);

        if (!$check['ok']) {
            return array('ok' => false, 'error' => $check['error'], 'task_id' => 0);
        }

        $result = ws_task_create($viewer, $check['data']);

        if (!$result['ok']) {
            return array('ok' => false, 'error' => $result['error'], 'task_id' => 0);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

        ws_command_task_labels_write($viewer, (int) $result['task_id'], $check['parsed']);
        ws_message_touch($message['id']);

        return array('ok' => true, 'error' => '', 'task_id' => (int) $result['task_id']);
    });
}

/* ---------------------------------------------------------------------------
   Notes
   --------------------------------------------------------------------------- */

/**
 * @param int $note_id
 * @return array|null
 */
function ws_task_note($note_id)
{
    if (!ws_task_work_ready()) {
        return null;
    }

    $note = db_item("SELECT * FROM ws_task_notes WHERE id = '" . (int) $note_id . "'");

    return is_array($note) ? $note : null;
}

/**
 * A task's notes, oldest first, as the drawer draws them: the newest 500.
 *
 * @param array $viewer
 * @param array $task
 * @return array[]
 */
function ws_task_notes($viewer, $task)
{
    if (!ws_task_work_ready()) {
        return array();
    }

    // The newest 500, turned oldest first: a note just written is always
    // among them, however long the task has run.
    $rows = array_reverse((array) db_items("SELECT * FROM ws_task_notes
        WHERE task_id = '" . (int) $task['id'] . "' AND deleted_at = 0
        ORDER BY created_at DESC, id DESC
        LIMIT 500"));

    $tokens = array();
    $user_ids = array();

    foreach ($rows as $row) {
        $tokens = array_merge($tokens, ws_tokens($row['body']));

        if ($row['sender_kind'] === 'user') {
            $user_ids[] = (int) $row['sender_id'];
        }
    }

    $refs = ws_refs_resolve($viewer, $tokens);
    $people = ws_people($user_ids);
    $via = ws_message_via_names($rows);
    $out = array();

    foreach ($rows as $row) {
        $out[] = ws_task_note_payload($viewer, $row, $refs, $people, $via);
    }

    return $out;
}

/**
 * One note as the drawer draws it.
 *
 * @param array $viewer
 * @param array $row
 * @param array $refs
 * @param array $people
 * @param array $via ws_message_via_names()
 * @return array
 */
function ws_task_note_payload($viewer, $row, $refs, $people, $via = array())
{
    $mine = ($row['sender_kind'] === 'user') && ((int) $row['sender_id'] === (int) $viewer['id']);
    $sender = ($row['sender_kind'] === 'user')
        ? ($people[(int) $row['sender_id']] ?? array('id' => (int) $row['sender_id'], 'name' => ws_person_name($row['sender_id']), 'avatar' => ''))
        : ws_app_sender((int) $row['sender_id'], (int) $row['created_at']);

    $labels = array();

    foreach (ws_tokens($row['body']) as $token) {
        $key = $token['type'] . ':' . $token['id'];

        if (isset($refs[$key])) {
            $labels['<' . $token['sigil'] . $key . '>'] = $refs[$key]['label'];
        }
    }

    return array(
        'id'         => (int) $row['id'],
        'sender'     => $sender,
        'html'       => ws_render_body($row['body'], $refs),
        'raw'        => $mine ? (string) $row['body'] : '',
        'labels'     => $mine ? $labels : array(),
        'time'       => ws_time_label($row['created_at']),
        'timestamp'  => (int) $row['created_at'],
        'edited'     => ((int) $row['edited_at'] > 0),
        'via'        => (string) ($via[(int) ($row['via_client_id'] ?? 0)] ?? ''),
        'can_edit'   => $mine,
        'can_delete' => $mine || ((int) $viewer['role'] < 3),
    );
}

/**
 * Keeps a task's note count, and moves updated_at so an open channel draws
 * the task's card again.
 *
 * @param int $task_id
 */
function ws_task_notes_recount($task_id)
{
    db("UPDATE ws_tasks SET
            notes_count = (SELECT COUNT(*) FROM ws_task_notes WHERE task_id = '" . (int) $task_id . "' AND deleted_at = 0),
            updated_at = '" . time() . "'
        WHERE id = '" . (int) $task_id . "'");
}

/**
 * The records a note tags join the task's own tags, so the record's
 * Workspace drawer finds the task. Tags already there stay as they are.
 *
 * @param array $task
 * @param array $tokens
 */
function ws_task_refs_add($task, $tokens)
{
    $have = array();

    foreach ((array) db_items("SELECT ref_type, ref_id FROM ws_refs WHERE source_type = 'task' AND source_id = '" . (int) $task['id'] . "'") as $ref) {
        $have[$ref['ref_type'] . ':' . (int) $ref['ref_id']] = true;
    }

    $values = array();

    foreach ($tokens as $token) {
        $key = $token['type'] . ':' . (int) $token['id'];

        if (($token['sigil'] !== '#') || isset($have[$key]) || ((int) $token['id'] <= 0)) {
            continue;
        }

        $have[$key] = true;
        $values[] = "('task', '" . (int) $task['id'] . "', '" . (int) $task['channel_id'] . "', '" . e($token['type']) . "', '" . (int) $token['id'] . "', '" . time() . "')";
    }

    if (!empty($values)) {
        db("INSERT INTO ws_refs (source_type, source_id, channel_id, ref_type, ref_id, created_at) VALUES " . implode(', ', $values));
    }
}

/**
 * Tells the people a note mentions, when they can see the task.
 *
 * @param array $viewer
 * @param array $task
 * @param array $tokens
 */
function ws_task_note_notify($viewer, $task, $tokens)
{
    $people = array();

    foreach ($tokens as $token) {
        if ($token['type'] === 'user') {
            $people[(int) $token['id']] = true;
        } elseif ($token['type'] === 'dept') {
            foreach (ws_department_member_ids($token['id']) as $user_id) {
                $people[(int) $user_id] = true;
            }
        }
    }

    unset($people[(int) $viewer['id']]);

    foreach (array_keys($people) as $user_id) {
        if (ws_is_team_member($user_id) && ws_can_see_task(ws_rights_for_id($user_id), $task)) {
            ws_notify($user_id, 'note', array('task_id' => $task['id'], 'actor_id' => $viewer['id']));
        }
    }
}

/**
 * Tells the people on a task, and the one who made it, that somebody else
 * wrote a note on it. The ones the note mentions already have their own line
 * (ws_task_note_notify()); a line not read yet takes the next notes too.
 *
 * @param array $viewer
 * @param array $task
 * @param array $tokens
 */
function ws_task_note_tell($viewer, $task, $tokens)
{
    $people = array();

    foreach (ws_task_assignee_ids($task['id']) as $user_id) {
        $people[(int) $user_id] = true;
    }

    $people[(int) $task['creator_id']] = true;

    unset($people[0], $people[(int) $viewer['id']]);

    foreach ($tokens as $token) {
        if ($token['type'] === 'user') {
            unset($people[(int) $token['id']]);
        } elseif ($token['type'] === 'dept') {
            foreach (ws_department_member_ids($token['id']) as $user_id) {
                unset($people[(int) $user_id]);
            }
        }
    }

    foreach (array_keys($people) as $user_id) {
        if (ws_is_team_member($user_id) && ws_can_see_task(ws_rights_for_id($user_id), $task)) {
            ws_notify($user_id, 'task_note', array('task_id' => $task['id'], 'actor_id' => $viewer['id']));
        }
    }
}

/**
 * Checks the text of a note.
 *
 * @param string $body
 * @return array ok, error, body
 */
function ws_task_note_clean($body)
{
    $body = ws_tokens_normalise(trim((string) $body));

    if ($body === '') {
        return array('ok' => false, 'error' => lang('The note is empty.'), 'body' => '');
    }

    if (mb_strlen($body) > WS_TASK_NOTE_MAX) {
        return array('ok' => false, 'error' => lang(array('string' => 'A note can be at most {var:1} characters long.', 'vars' => WS_TASK_NOTE_MAX)), 'body' => '');
    }

    return array('ok' => true, 'error' => '', 'body' => $body);
}

/**
 * Adds an item to a task's own checklist, from the list in its drawer: a
 * "- [ ]" line after the last item of the description, or at its end when it
 * has none yet. The description is saved the usual way (ws_task_update()),
 * so the ticks keep their items and the progress is counted again. Items added
 * to one task at the same moment go in one after the other, each after the
 * one before: the task is read again under the lock.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $text
 * @param int    $app_id an application writing for its owner (0 = the person)
 * @return array ok, error
 */
function ws_task_item_add($viewer, $task, $text, $app_id = 0)
{
    return ws_checklist_in_turn('task', $task['id'], function () use ($viewer, $task, $text, $app_id) {
        $task = ws_task((int) $task['id']) ?: $task;
        $check = ws_task_item_add_check($viewer, $task, $text);

        if (!$check['ok']) {
            return array('ok' => false, 'error' => $check['error']);
        }

        $result = ws_task_update($viewer, $task, array('description' => $check['description']), $app_id);

        return array('ok' => (bool) $result['ok'], 'error' => (string) ($result['error'] ?? ''));
    });
}

/**
 * A task's description with items added to its checklist: "- [ ]" lines
 * after its last item, or at its end when it has none yet. Pure.
 *
 * @param string   $description
 * @param string[] $texts each one line, in their order
 * @return string
 */
function ws_task_items_added($description, $texts)
{
    $items = array();

    foreach ((array) $texts as $text) {
        $items[] = '- [ ] ' . $text;
    }

    if (empty($items)) {
        return (string) $description;
    }

    $lines = preg_split('/\r\n|\r|\n/', (string) $description);
    $last = -1;
    $code = false;

    foreach ($lines as $index => $line) {
        if ($code) {
            $code = ws_code_fence_close($line, $code) ? false : $code;
            continue;
        }

        if (ws_code_fence_open($line) !== null) {
            $code = $line;
            continue;
        }

        if (preg_match('/^\s*[-*]\s\[( |x|X)\]\s+(.+)$/u', $line)) {
            $last = $index;
        }
    }

    if ($last >= 0) {
        array_splice($lines, $last + 1, 0, $items);

        return implode("\n", $lines);
    }

    $body = rtrim(implode("\n", $lines));

    // A block of code left open runs to the end of the text: it is closed
    // first, or the items would be read as lines of code and never shown.
    if ($code) {
        $body .= "\n```";
    }

    return (($body === '') ? '' : $body . "\n\n") . implode("\n", $items);
}

/**
 * The checks ws_task_item_add() makes, without writing: the description the
 * item would give the task, so that the API's dry run meets the same
 * refusals.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $text
 * @return array ok, error, description, item (the new item's index)
 */
function ws_task_item_add_check($viewer, $task, $text)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'description' => '', 'item' => -1);
    };

    if (!ws_task_work_ready()) {
        return $fail(lang('Invalid request.'));
    }

    if (!ws_can_edit_task($viewer, $task)) {
        return $fail(lang('You cannot change this task.'));
    }

    $text = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $text)), 0, 500);

    if ($text === '') {
        return $fail(lang('Write the item first.'));
    }

    $description = ws_task_items_added((string) $task['description'], array($text));

    if (mb_strlen($description) > 8000) {
        return $fail(lang('The description is full: the item does not fit.'));
    }

    $check = ws_task_update_check($viewer, $task, array('description' => $description));

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    return array('ok' => true, 'error' => '', 'description' => $description, 'item' => count(ws_checklist_items($task['description'])));
}

/**
 * Whether the person may add this note to a task: the checks of
 * ws_task_note_add(), made on their own so that the API's dry run meets the
 * same refusals.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $body
 * @return array ok, error, body (the text as it would be stored)
 */
function ws_task_note_add_check($viewer, $task, $body)
{
    if (!ws_task_work_ready()) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    if (!ws_can_see_task($viewer, $task)) {
        return array('ok' => false, 'error' => lang('That task could not be found.'));
    }

    return ws_task_note_clean($body);
}

/**
 * Adds a note to a task. Whoever can see the task may.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $body
 * @param int    $app_id an application writing for its owner (0 = the person)
 * @param bool   $ask    false: the note never calls an assistant, whatever it
 *                       says (a note that quotes somebody outside the team)
 * @return array ok, error, note_id
 */
function ws_task_note_add($viewer, $task, $body, $app_id = 0, $ask = true, $via_client_id = 0)
{
    $via = ws_task_note_via_ready() ? (int) $via_client_id : 0;
    $clean = ws_task_note_add_check($viewer, $task, $body);

    if (!$clean['ok']) {
        return $clean + array('note_id' => 0);
    }

    db("INSERT INTO ws_task_notes (task_id, sender_kind, sender_id, body, created_at" . (($via > 0) ? ', via_client_id' : '') . ")
        VALUES ('" . (int) $task['id'] . "', '" . (($app_id > 0) ? 'app' : 'user') . "', '" . (($app_id > 0) ? (int) $app_id : (int) $viewer['id']) . "',
            '" . e($clean['body']) . "', '" . time() . "'" . (($via > 0) ? ", '" . $via . "'" : '') . ")");

    $note_id = (int) mysqli_insert_id(db::$con);
    $tokens = ws_tokens($clean['body']);

    ws_task_notes_recount($task['id']);
    ws_task_refs_add($task, $tokens);
    ws_task_note_notify($viewer, $task, $tokens);
    ws_task_note_tell($viewer, $task, $tokens);

    // The words go along only where a message's would: for a task of a
    // private channel the receiver learns that a note came, not what it says.
    // A message tag reads as its number alone, never the referenced words.
    if (function_exists('pg_announce')) {
        $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;
        $public = !$channel || ((string) $channel['kind'] === 'public');

        pg_announce('workspace.task.note_added', array(
            'id'        => $note_id,
            'task_id'   => (int) $task['id'],
            'task'      => ws_task_event_payload($task, ws_task_assignee_ids($task['id'])),
            'author_id' => ($app_id > 0) ? 0 : (int) $viewer['id'],
            'app_id'    => (int) $app_id,
            'text'      => $public ? ws_plain_text($viewer, $clean['body'], null, false, true) : null,
        ));
    }

    // A person's note that calls an assistant by name asks it about the task
    // (delegation.php); an application's note never does, nor a connection's.
    $notice = ($ask && !ws_message_by_app($app_id, $via) && function_exists('ws_task_delegation_from_note')) ? ws_task_delegation_from_note($viewer, $task, $clean['body']) : '';

    // Its tags wake the registry's agents in an agent channel when the
    // channel's manager wrote it; Pinegrap AI's own note wakes nobody.
    $by_ai = ((int) $app_id > 0) && function_exists('ws_ai_config') && ((int) $app_id === (int) ws_ai_config()['app_id']);

    if ($ask && !$by_ai) {
        ws_task_ask_tags($viewer, $task, '', $clean['body'], ws_message_by_app($app_id, $via), false);
    }

    return array('ok' => true, 'error' => '', 'note_id' => $note_id, 'notice' => $notice);
}

/**
 * Whether the person may change this note to this text: the checks of
 * ws_task_note_edit(), made on their own so that the API's dry run meets the
 * same refusals. Only one's own note, written as oneself, not deleted.
 *
 * @param array  $viewer
 * @param array  $note
 * @param string $body
 * @param int    $as_app an application changing its own note
 * @return array ok, error, mine (false: the note is not the person's), body
 */
function ws_task_note_edit_check($viewer, $note, $body, $as_app = 0)
{
    if (!ws_message_is_own($note, $viewer['id'], $as_app) || ((int) $note['deleted_at'] > 0)) {
        return array('ok' => false, 'error' => lang('You can only change your own notes.'), 'mine' => false, 'body' => '');
    }

    return ws_task_note_clean($body) + array('mine' => true);
}

/**
 * Changes the text of one's own note. Only the people the edit newly mentions
 * are told.
 *
 * @param array  $viewer
 * @param array  $task
 * @param array  $note
 * @param string $body
 * @param int    $as_app an application changing its own note
 * @param bool   $by_app the person's own connection changes it: its words ask as an application's
 * @return array ok, error
 */
function ws_task_note_edit($viewer, $task, $note, $body, $as_app = 0, $by_app = false)
{
    $clean = ws_task_note_edit_check($viewer, $note, $body, $as_app);

    if (!$clean['ok']) {
        return array('ok' => false, 'error' => $clean['error']);
    }

    $before = array();

    foreach (ws_tokens($note['body']) as $token) {
        $before[$token['type'] . ':' . $token['id']] = true;
    }

    $tokens = ws_tokens($clean['body']);
    $new = array_values(array_filter($tokens, function ($token) use ($before) {
        return !isset($before[$token['type'] . ':' . $token['id']]);
    }));

    db("UPDATE ws_task_notes SET body = '" . e($clean['body']) . "', edited_at = '" . time() . "' WHERE id = '" . (int) $note['id'] . "'");

    ws_task_notes_recount($task['id']);
    ws_task_refs_add($task, $tokens);
    ws_task_note_notify($viewer, $task, $new);
    ws_task_ask_tags($viewer, $task, (string) $note['body'], $clean['body'], $by_app || ((int) $as_app > 0), false);

    return array('ok' => true, 'error' => '');
}

/**
 * Whether the person may delete this note: its writer may, and so may a
 * manager (roles 0-2), an application's note among them. Pure.
 *
 * @param array $viewer
 * @param array $note
 * @param int   $as_app an application deleting its own note
 * @return array ok, error
 */
function ws_task_note_delete_check($viewer, $note, $as_app = 0)
{
    $mine = ws_message_is_own($note, $viewer['id'], $as_app);

    // An application deletes only its own, whatever its owner may.
    if (!$mine && (((int) $as_app > 0) || ((int) $viewer['role'] >= 3))) {
        return array('ok' => false, 'error' => lang('You can only change your own notes.'));
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Deletes a note: its writer may, and so may a manager.
 *
 * @param array $viewer
 * @param array $task
 * @param array $note
 * @param int   $as_app an application deleting its own note
 * @return array ok, error
 */
function ws_task_note_delete($viewer, $task, $note, $as_app = 0)
{
    $checked = ws_task_note_delete_check($viewer, $note, $as_app);

    if (!$checked['ok']) {
        return $checked;
    }

    db("UPDATE ws_task_notes SET deleted_at = '" . time() . "' WHERE id = '" . (int) $note['id'] . "' AND deleted_at = 0");

    ws_task_notes_recount($task['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * A message whose checklist tasks carry is being deleted: the list, ticked as
 * it is now, is written into the end of each task's description, so the
 * tasks keep their items and their progress.
 *
 * @param array $message
 */
function ws_checklist_tasks_detach($message)
{
    if (!ws_task_work_ready()) {
        return;
    }

    $task_ids = array_map('intval', (array) db_values("SELECT id FROM ws_tasks WHERE checklist_message_id = '" . (int) $message['id'] . "'"));

    if (empty($task_ids)) {
        return;
    }

    $items = ws_checklist_items($message['body']);
    $ticks = array();

    if (ws_interact_ready()) {
        foreach ((array) db_items("SELECT item, checked FROM ws_checks WHERE message_id = '" . (int) $message['id'] . "'") as $row) {
            $ticks[(int) $row['item']] = ((int) $row['checked'] === 1);
        }
    }

    $lines = array();

    foreach ($items as $item) {
        $done = array_key_exists($item['index'], $ticks) ? $ticks[$item['index']] : $item['checked'];
        $lines[] = '- [' . ($done ? 'x' : ' ') . '] ' . $item['text'];
    }

    foreach ($task_ids as $task_id) {
        $task = ws_task($task_id);

        if (!$task) {
            continue;
        }

        // As many whole items as the 8,000 characters hold: an item cut in
        // the middle of its words would count as another item.
        $description = rtrim((string) $task['description']);
        $joint = ($description !== '') ? "\n\n" : '';

        foreach ($lines as $line) {
            if (mb_strlen($description) + mb_strlen($joint . $line) > 8000) {
                break;
            }

            $description .= $joint . $line;
            $joint = "\n";
        }

        // updated_at moves with the new words, so the task list's
        // updated_since and an open screen see them.
        db("UPDATE ws_tasks SET description = '" . e($description) . "', checklist_message_id = 0, updated_at = '" . time() . "' WHERE id = '" . (int) $task_id . "'");
        ws_task_progress_refresh($task_id);
    }
}
