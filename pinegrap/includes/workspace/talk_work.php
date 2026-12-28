<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - from a talk to work: what an assistant proposes out of a
 * conversation as change kinds of ws_change_types() (a message marked as a
 * decision or a note, an item of a message's checklist made a task, an
 * approval asked about a task), and the tie between a message and the tasks
 * that name it as their source.
 *
 * Each kind is applied by the person who asked, through the function the
 * screen's own button calls, with its checks made when it is proposed and
 * again when it is applied.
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
 * The most tasks a message shows as made from it, the newest.
 */
const WS_MESSAGE_MADE_TASKS_MAX = 10;

/* ---------------------------------------------------------------------------
   The kinds
   --------------------------------------------------------------------------- */

/**
 * The permissions of the application the kinds are proposed under: those of
 * POST /workspace/messages/{id}/mark, /workspace/messages/{id}/item-task and
 * /workspace/channels/{id}/approvals. An approval here is about a task, so
 * it reads tasks too. Pure.
 *
 * @return array kind => scopes (string[]), fields (field => string[])
 */
function ws_ai_tw_scopes()
{
    return array(
        'message_mark' => array('scopes' => array('workspace:read', 'workspace:write'), 'fields' => array()),
        'message_task' => array('scopes' => array('tasks:read', 'tasks:write'), 'fields' => array()),
        'approval'     => array('scopes' => array('tasks:read', 'workspace:write'), 'fields' => array()),
    );
}

/**
 * The kinds this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * each only where its tables are there. A mark reads as the person's own
 * decision, so a person presses it every time (person_only); an approval
 * tells the people asked at once (ask_always).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_tw_kinds()
{
    $scopes = ws_ai_tw_scopes();
    $on_message = function ($label, $scope, $fields, $guide, $more = array()) {
        return $more + array('label' => $label, 'right' => '', 'tag' => 'message', 'scope' => $scope, 'table' => 'ws_messages',
            'actions' => array('update'), 'names' => array(), 'fields' => $fields, 'guide' => $guide);
    };

    $kinds = array();

    $kinds['message_mark'] = $on_message(lang('Message mark'), $scopes['message_mark']['scopes'][0], array(
        'mark' => array('enum', array('decision', 'note', 'none'), lang('Marked as'), '__mark'),
    ), 'Marks a message as a decision or a note of its channel, none takes the mark off: id is the message\'s, the number in <#message:ID>. It then reads as marked by the person who applies it, so propose it only for what was really decided and never for your own words. Asked every time', array('area' => 'channels', 'hint' => 'decision, note', 'person_only' => true));

    if (ws_task_work_ready()) {
        $kinds['message_task'] = $on_message(lang('Make a task'), $scopes['message_task']['scopes'][0], array(
            'item' => array('int', array(0, 999), lang('Checklist item'), ''),
        ), 'Makes one item of a message\'s checklist ("- [ ] " lines) a task in the message\'s channel: id is the message\'s, item counted from 0 in the message\'s order. The item\'s words are read as /task reads them (people, days, times), and the item then shows the task. Work a message only tells of is a new task with the message in refs', array('area' => 'tasks', 'hint' => 'message\'s item to task'));
    }

    if (ws_approvals_ready()) {
        $kinds['approval'] = array(
            'label'      => lang('Approval request'),
            'area'       => 'tasks',
            'right'      => '',
            'tag'        => '',
            'scope'      => $scopes['approval']['scopes'][0],
            'table'      => 'ws_approvals',
            'actions'    => array('create'),
            'required'   => array('title'),
            'names'      => array('title'),
            'ask_always' => true,
            'fields'     => array(
                'title'     => array('text', 255, lang('Title'), 'title'),
                'text'      => array('long', 3800, lang('Details'), ''),
                'approvers' => array('ids', 'person', lang('People asked'), ''),
                'rule'      => array('enum', array('any', 'all'), lang('Rule'), 'rule'),
                'closes_at' => array('datetime', 0, lang('Deadline'), ''),
            ),
            'create'     => array('task_id' => array('ids', 'task', lang('Task'), '')),
            'guide'      => 'Asks people to approve something about a task, in the task\'s channel: task_id is the task, title what is to be approved, text the details (say first what you recommend and why), approvers the user ids of people who may write in that channel. rule any is settled by the first approval (left out: any), all by everybody\'s; closes_at is the deadline, none when left out. The people asked are told as soon as it is applied and there is no Undo: the person takes the request back on its own card',
        );
    }

    return $kinds;
}

/* ---------------------------------------------------------------------------
   The record, its state and its words
   --------------------------------------------------------------------------- */

/**
 * What ws_change_record() adds to a message of these kinds: its mark as the
 * field holds it, and its text where an item's words are read
 * (ws_change_item_words()). Pure.
 *
 * @param string $type
 * @param array  $row  as read from the kind's table
 * @return array
 */
function ws_ai_tw_record_of($type, $row)
{
    if ((string) $type === 'message_mark') {
        $row['__mark'] = in_array((string) $row['kind'], array('decision', 'note'), true) ? (string) $row['kind'] : 'none';
    }

    if ((string) $type === 'message_task') {
        $row['description'] = (string) $row['body'];
    }

    return $row;
}

/**
 * Who marked a message and when, as one text: kept with a proposed mark, so
 * a card pressed after somebody else marked the message is out of date, and
 * an Undo gives the mark back to whoever gave it. Pure.
 *
 * @param array $record ws_messages row
 * @return string kind|user or app|id|time
 */
function ws_ai_tw_mark_state($record)
{
    return implode('|', array((string) $record['kind'], (string) ($record['marked_by_kind'] ?? 'user'), (int) $record['marked_by'], (int) $record['marked_at']));
}

/**
 * A value of these kinds as the card, the decision and the API print it;
 * null for a value printed as any other.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_tw_show($type, $name, $value)
{
    if ($type . '.' . $name === 'message_mark.mark') {
        $marks = array('decision' => lang('Decision'), 'note' => lang('Note'), 'none' => lang('No mark'));

        return $marks[(string) $value] ?? lang('No mark');
    }

    if ($type . '.' . $name === 'approval.rule') {
        return ws_approval_rules()[(string) $value] ?? lang('(empty)');
    }

    return null;
}

/**
 * What the card says of a change of these kinds while it waits, '' for
 * nothing.
 *
 * @param string $type
 * @return string
 */
function ws_ai_tw_warning($type)
{
    if ((string) $type === 'maintenance_page') {
        return lang('From the moment this is applied visitors see the maintenance page instead of the site, until somebody turns it off. Undo on this card works while the site is closed.');
    }

    return ((string) $type === 'approval')
        ? lang('The people asked are told as soon as this is applied. It has no Undo: you can take the request back on its own card.')
        : '';
}

/* ---------------------------------------------------------------------------
   The checks
   --------------------------------------------------------------------------- */

/**
 * The message a change of these kinds is made on, for whoever may write in
 * its channel: null for one that is gone, in an earlier version of the
 * conversation or out of their reach, all alike.
 *
 * @param array $viewer
 * @param int   $message_id
 * @return array|null
 */
function ws_ai_tw_message($viewer, $message_id)
{
    $message = (!empty($viewer['member']) && ((int) $message_id > 0)) ? ws_message((int) $message_id) : null;
    $channel = (is_array($message) && ((int) $message['deleted_at'] === 0)) ? ws_channel((int) $message['channel_id']) : null;

    if (!$channel || !ws_can_read_channel($viewer, $channel) || !ws_can_post_channel($viewer, $channel) || ws_message_in_past($message)) {
        return null;
    }

    return $message;
}

/**
 * Whether the person may propose, apply or undo a change of these kinds
 * (ws_change_allowed()); null for every other kind.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_ai_tw_allowed($viewer, $type, $record_id)
{
    if (in_array((string) $type, array('message_mark', 'message_task'), true)) {
        return ((int) $record_id > 0) ? (ws_ai_tw_message($viewer, $record_id) !== null) : !empty($viewer['member']);
    }

    // The maintenance page: whoever may open Site Settings.
    if ((string) $type === 'maintenance_page') {
        return ws_change_setting_allowed($viewer['role'] ?? 9);
    }

    return ((string) $type === 'approval') ? !empty($viewer['member']) : null;
}

/**
 * An approval change's values as ws_task_approval_create() takes them, with
 * its task and the task's channel.
 *
 * @param array $viewer
 * @param array $values field => value
 * @return array error, task, channel, data
 */
function ws_ai_tw_approval($viewer, $values)
{
    $fail = function ($error) {
        return array('error' => $error, 'task' => null, 'channel' => null, 'data' => array());
    };
    $ids = (array) ($values['task_id'] ?? array());

    if (count($ids) !== 1) {
        return $fail(lang('task_id is one task.'));
    }

    $task = ws_task((int) reset($ids));

    if (empty($viewer['member']) || !$task || !ws_can_see_task($viewer, $task)) {
        return $fail(lang('That task could not be found.'));
    }

    $channel = ((int) $task['channel_id'] > 0) ? ws_channel((int) $task['channel_id']) : null;

    if (!$channel || !ws_can_post_channel($viewer, $channel)) {
        return $fail(lang('An approval is asked in the channel of the task: it has none, or you cannot post in it.'));
    }

    $closes_at = trim((string) ($values['closes_at'] ?? ''));

    return array('error' => '', 'task' => $task, 'channel' => $channel, 'data' => array(
        'title'     => (string) ($values['title'] ?? ''),
        'text'      => (string) ($values['text'] ?? ''),
        'approvers' => array_map('intval', (array) ($values['approvers'] ?? array())),
        'rule'      => (string) ($values['rule'] ?? 'any'),
        'closes_at' => ($closes_at !== '') ? (int) strtotime($closes_at) : 0,
    ));
}

/**
 * Why the person may not apply a change of these kinds, in the screen's
 * words: asked when it is proposed and by the writer before it writes.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_ai_tw_check($viewer, $type, $action, $record, $values)
{
    if ((string) $type === 'approval') {
        $asked = ws_ai_tw_approval($viewer, (array) $values);

        if ($asked['error'] !== '') {
            return $asked['error'];
        }

        $checked = ws_approval_input($viewer, $asked['channel'], $asked['data']);

        return $checked['ok'] ? '' : (string) $checked['error'];
    }

    $message = ws_ai_tw_message($viewer, (int) ($record['id'] ?? 0));

    if ($message === null) {
        return lang('That message could not be found.');
    }

    if ((string) $type === 'message_task') {
        $checked = ws_checklist_item_task_check($viewer, $message, (int) ($values['item'] ?? -1));

        return $checked['ok'] ? '' : (string) $checked['error'];
    }

    if (!in_array((string) $message['sender_kind'], array('user', 'app'), true) || !in_array((string) $message['kind'], array('message', 'note', 'decision'), true)) {
        return lang('Only what somebody of the team or an application wrote can be marked.');
    }

    $checked = ws_message_mark_check($viewer, $message, ws_ai_tw_mark_kind($values['mark'] ?? ''));

    return $checked['ok'] ? '' : (string) $checked['error'];
}

/**
 * A mark as ws_message_mark() takes it. Pure.
 *
 * @param string $mark decision | note | none
 * @return string decision | note | message
 */
function ws_ai_tw_mark_kind($mark)
{
    return ((string) $mark === 'none') ? 'message' : (string) $mark;
}

/* ---------------------------------------------------------------------------
   The writers (ws_change_write())
   --------------------------------------------------------------------------- */

/**
 * A message marked, or its mark taken off, by the person who applies it.
 *
 * @return array ok, error, id (the message)
 */
function ws_change_write_message_mark($viewer, $action, $record, $values)
{
    $refusal = ws_ai_tw_check($viewer, 'message_mark', $action, $record, $values);
    $done = ($refusal === '')
        ? ws_message_mark($viewer, ws_message((int) $record['id']), ws_ai_tw_mark_kind($values['mark']))
        : array('ok' => false, 'error' => $refusal);

    return array('ok' => (bool) $done['ok'], 'error' => (string) $done['error'], 'id' => $done['ok'] ? (int) $record['id'] : 0);
}

/**
 * An item of a message's checklist made a task, as the button beside it
 * does.
 *
 * @return array ok, error, id (the message), undo (ws_ai_tw_made())
 */
function ws_change_write_message_task($viewer, $action, $record, $values)
{
    $refusal = ws_ai_tw_check($viewer, 'message_task', $action, $record, $values);
    $done = ($refusal === '')
        ? ws_checklist_item_task($viewer, ws_message((int) $record['id']), (int) $values['item'])
        : array('ok' => false, 'error' => $refusal);

    if (!$done['ok']) {
        return array('ok' => false, 'error' => (string) $done['error'], 'id' => 0);
    }

    ws_change_log(lang(array('string' => 'Task {var:1} was made in the Workspace, on an assistant\'s proposal.', 'vars' => ws_task_number($done['task_id']))));

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id'],
        'undo' => array('made' => (int) $done['task_id'], 'after' => ws_task_whole_state((int) $done['task_id'])));
}

/**
 * An approval asked about a task, in the name of the person who applies it.
 *
 * @return array ok, error, id (the request)
 */
function ws_change_write_approval($viewer, $action, $record, $values)
{
    $refusal = ws_ai_tw_check($viewer, 'approval', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $asked = ws_ai_tw_approval($viewer, (array) $values);
    $done = ws_task_approval_create($viewer, $asked['task'], $asked['data']);

    return array('ok' => (bool) $done['ok'], 'error' => (string) $done['error'], 'id' => (int) $done['approval_id']);
}

/* ---------------------------------------------------------------------------
   Undo (agent_tiers.php)
   --------------------------------------------------------------------------- */

/**
 * The kinds of this file whose applied change is undone on its card, whoever
 * applied it. Pure.
 *
 * @return string[]
 */
function ws_ai_tw_undone()
{
    return array('message_mark', 'message_task', 'maintenance_page');
}

/**
 * What an applied change of these kinds kept for its Undo. Pure.
 *
 * @param array $row ws_ai_changes
 * @return array|null a mark: to (the mark given), kind, marked_by_kind,
 *                    marked_by, marked_at (as before); a task: made, after;
 *                    null for one that kept nothing
 */
function ws_ai_tw_undo_of($row)
{
    if ((string) ($row['record_type'] ?? '') === 'maintenance_page') {
        return ws_mp_undo_of($row);
    }

    if ((string) ($row['record_type'] ?? '') === 'message_task') {
        $snapshot = json_decode((string) ($row['snapshot'] ?? ''), true);
        $kept = is_array($snapshot) ? ($snapshot['task_undo'] ?? null) : null;

        return (is_array($kept) && ((int) ($kept['made'] ?? 0) > 0) && !empty($kept['after'])) ? $kept : null;
    }

    $fields = json_decode((string) ($row['fields'] ?? ''), true);
    $item = is_array($fields) ? reset($fields) : null;
    $was = is_array($item) ? explode('|', (string) ($item['from_state'] ?? '')) : array();

    if (((string) ($row['record_type'] ?? '') !== 'message_mark') || (count($was) !== 4) || !in_array($was[0], array('message', 'decision', 'note'), true)) {
        return null;
    }

    return array('to' => (string) $item['to'], 'kind' => $was[0], 'marked_by_kind' => ($was[1] === 'app') ? 'app' : 'user', 'marked_by' => (int) $was[2], 'marked_at' => (int) $was[3]);
}

/**
 * Undoes an applied change of these kinds: a message gets the mark it had,
 * given by whom and when it was; a task made of an item goes to the bin.
 * One somebody changed since stays.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes
 * @return array ok, error, said (the sentence of the decision)
 */
function ws_ai_tw_undo($viewer, $change)
{
    if ((string) $change['record_type'] === 'maintenance_page') {
        return ws_mp_undo($viewer, $change);
    }

    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error, 'said' => '');
    };
    $kept = ws_ai_tw_undo_of($change);
    $message = ws_ai_tw_message($viewer, (int) $change['record_id']);
    $moved = lang('The record changed after this change, so it cannot be undone.');

    if (($kept === null) || ($message === null)) {
        return $fail(lang('This change can no longer be undone.'));
    }

    if ((string) $change['record_type'] === 'message_task') {
        $task = ws_task($kept['made']);

        if (!$task || ws_task_whole_moved_on($kept['made'], $kept['after'])) {
            return $fail($moved);
        }

        $done = ws_task_delete($viewer, $task);

        if (!$done['ok']) {
            return $fail($done['error']);
        }

        ws_message_touch($message['id']);

        return array('ok' => true, 'error' => '', 'said' => lang(array('string' => 'Undone: the task {var:1}, made of an item of {var:2}, is in the bin.',
            'vars' => array(ws_task_number($kept['made']), '<#message:' . (int) $message['id'] . '>'))));
    }

    // The mark as this change left it: given by the person who applied it.
    if (((string) $message['kind'] !== ws_ai_tw_mark_kind($kept['to']))
        || (($kept['to'] !== 'none') && (ws_mark_by_app($message) || ((int) $message['marked_by'] !== (int) $change['decided_by'])))) {
        return $fail($moved);
    }

    $check = ws_message_mark_check($viewer, $message, $kept['kind']);

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    db_q("UPDATE ws_messages SET kind = ?, marked_by = ?, marked_at = ?" . (ws_marks_kind_ready() ? ", marked_by_kind = '" . $kept['marked_by_kind'] . "'" : '') . " WHERE id = ?",
        array($kept['kind'], $kept['marked_by'], $kept['marked_at'], (int) $message['id']));
    ws_message_touch($message['id']);
    ws_thread_copy_sync($message['id']);

    return array('ok' => true, 'error' => '', 'said' => lang(array('string' => 'Undone: {var:1} is marked as it was before.', 'vars' => '<#message:' . (int) $message['id'] . '>')));
}

/* ---------------------------------------------------------------------------
   A message and the tasks made from it
   --------------------------------------------------------------------------- */

/**
 * The kinds a task may be linked to: every record, and the message, the
 * decision or the first message of the discussion it came from. Pure but
 * for the kinds of record.
 *
 * @return string[]
 */
function ws_task_ref_kinds()
{
    return array_merge(ws_record_type_keys(), array('message'));
}

/**
 * Whether a task names a message as its source already.
 *
 * @param int $task_id 0 for a new task
 * @param int $message_id
 * @return bool
 */
function ws_task_has_source($task_id, $message_id)
{
    return ((int) $task_id > 0) && (bool) db_value("SELECT 1 FROM ws_refs WHERE source_type = 'task' AND source_id = '" . (int) $task_id . "'
        AND ref_type = 'message' AND ref_id = '" . (int) $message_id . "' LIMIT 1");
}

/**
 * The tasks that name each message as a source, of those the reader may see,
 * for the chips under it: the newest WS_MESSAGE_MADE_TASKS_MAX.
 *
 * @param array $viewer
 * @param int[] $message_ids
 * @return array message id => ws_message_task_row()[]
 */
function ws_message_made_tasks_map($viewer, $message_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if (empty($ids)) {
        return array();
    }

    $rows = (array) db_items("SELECT t.*, r.ref_id AS made_from FROM ws_refs r
        JOIN ws_tasks t ON t.id = r.source_id
        WHERE r.source_type = 'task' AND r.ref_type = 'message' AND r.ref_id IN (" . implode(',', $ids) . ") AND " . ws_task_live_sql('t') . "
        ORDER BY t.id");
    $assignees = empty($rows) ? array() : ws_task_assignees_map(array_map(function ($row) { return (int) $row['id']; }, $rows));
    $out = array();

    foreach ($rows as $task) {
        if (ws_can_see_task($viewer, $task, $assignees[(int) $task['id']] ?? array())) {
            $out[(int) $task['made_from']][] = ws_message_task_row($task);
        }
    }

    return array_map(function ($list) {
        return array_slice($list, -WS_MESSAGE_MADE_TASKS_MAX);
    }, $out);
}

/**
 * A task as its chip under a message shows it.
 *
 * @param array $task ws_tasks
 * @return array id, number, title, progress, open, status
 */
function ws_message_task_row($task)
{
    return array(
        'id'       => (int) $task['id'],
        'number'   => ws_task_number($task['id']),
        'title'    => (string) $task['title'],
        'progress' => ws_task_progress($task),
        'open'     => ws_task_is_open($task['status']),
        'status'   => ws_task_status_label($task['status']),
    );
}

/**
 * Has the messages a task came from drawn again on the open screens, as
 * their chips show its title and status.
 *
 * @param int $task_id
 */
function ws_task_sources_touch($task_id)
{
    foreach ((array) db_values("SELECT ref_id FROM ws_refs WHERE source_type = 'task' AND source_id = '" . (int) $task_id . "' AND ref_type = 'message'") as $message_id) {
        ws_message_touch((int) $message_id);
    }
}

/* ---------------------------------------------------------------------------
   What the model reads and is told
   --------------------------------------------------------------------------- */

/**
 * Marks the messages a text or an answer gave as known to propose_change: a
 * line of a channel starts with its message's number, a decision has its id.
 *
 * @param array        $state the conversation, by reference
 * @param string|array $read  a channel as text, or ws_ai_module_reads_read()
 */
function ws_ai_tw_seen(&$state, $read)
{
    $ids = array();

    if (is_string($read)) {
        preg_match_all('/^\[([0-9]{1,10}) · /mu', $read, $found);
        $ids = $found[1];
    } elseif ((string) ($read['kind'] ?? '') === 'decisions') {
        $ids = array_column((array) ($read['read']['data'] ?? array()), 'id');
    }

    foreach ($ids as $id) {
        ws_ai_seen_record($state, 'message', (int) $id);
    }
}

/**
 * How work is given out from a conversation, for the bulk card's guide.
 * Pure.
 *
 * @return string
 */
function ws_ai_tw_guide()
{
    return 'To give out work from a conversation: read it (read_channel, or search_messages), list what was decided (read_module decisions; its tasks are the ones already made from a decision, propose none of those twice), then propose the tasks as this one card, each row with refs ["<#message:ID>"], the message or the decision it comes from (of a discussion its first message), so the task opens its source and the message shows the task. ';
}
