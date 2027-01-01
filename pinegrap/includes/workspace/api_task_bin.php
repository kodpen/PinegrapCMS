<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the bin of tasks in the external API and MCP: a task deleted
 * to the bin as the task menu's "Delete" does, brought back as "Restore"
 * does, and the bin listed as GET /workspace/tasks?deleted=1. The checks
 * and the writes are the panel's own (includes/fn/ws_task_bin.php); every
 * write has a dry run. Deleting for good is the person's own on the screen
 * and has no route. An assistant (Claude, Pinegrap AI) never deletes
 * through these routes: it proposes the delete as a change of kind task
 * (changes.php), which the person is asked about every time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most binned tasks GET /workspace/tasks?deleted=1 reads at once. */
define('WS_API_TASK_BIN_READ', 500);

/**
 * The delete and restore routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_task_bin_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $who = 'The task\'s maker, or whoever manages its channel; a task of no channel its maker alone (403 otherwise). An assistant\'s key (Claude, Pinegrap AI) gets 403: an assistant proposes the delete as a change of kind task, action delete, and the person is asked every time.';

    return array(
        array(
            'id'          => 'workspace.tasks.delete',
            'method'      => 'DELETE',
            'path'        => '/workspace/tasks/{id}',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_delete',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTask',
            'summary'     => 'Delete a task to the bin',
            'description' => 'Puts the task in the bin, as "Delete" in the task menu does; POST /workspace/tasks/{id}/restore brings it back until restore_until. ' . $who . ' Answers with the task as it was, deleted_at set.',
            'details'     => 'A binned task leaves every list, board, count, search, reminder, repeat and flow; its running timers stop and keep what they counted. After restore_until it is deleted for good. Deleting the newest copy of a repeating task (recurrence.latest true) stops its next copies until it is restored, and ends the repeat once it is gone for good; to skip that copy alone, set its status to cancelled. A line in the task\'s channel and on the Site Log says who deleted it. Announced as workspace.task.deleted. A task already in the bin answers 404; a site whose database is not upgraded yet 503. A dry run makes the same checks; its detail gives restore_until. GET /workspace/tasks?deleted=1 lists the bin. A client that cannot send DELETE, or talks to an IIS server, uses POST /workspace/tasks/{id}/delete.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.tasks.delete_post',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/delete',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceTask',
            'summary'     => 'Delete a task to the bin, addressed as a POST',
            'description' => 'The same as DELETE /workspace/tasks/{id}, for clients and servers that cannot send DELETE.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.tasks.restore',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/restore',
            'scope'       => 'tasks:write',
            'handler'     => 'ws_api_task_restore',
            'dry_run'     => true,
            'returns'     => 'WorkspaceTask',
            'summary'     => 'Bring a task back from the bin',
            'description' => 'Brings a deleted task back as it was, as "Restore" in the Deleted tasks view does: its column, people, labels, notes and time are where they were and its reminder is set again. The same people who may delete it may (403 otherwise). Answers with the task. A task not in the bin, or deleted for good, answers 404.',
            'details'     => 'A line in the task\'s channel and on the Site Log says who restored it. Announced as workspace.task.restored. A dry run makes the same checks.',
            'params'      => array($id),
        ),
    );
}

/**
 * The bin's two moments of a task as the API answers them: when it was
 * deleted and the last moment it can be brought back, both null for a live
 * task. Pure.
 *
 * @param array $task the ws_tasks row
 * @param int   $days the bin's days (ws_task_bin_days())
 * @return array deleted_at, restore_until as Unix time or null
 */
function ws_api_task_bin_moments($task, $days)
{
    $deleted = (int) ($task['deleted_at'] ?? 0);

    if ($deleted <= 0) {
        return array('deleted_at' => null, 'restore_until' => null);
    }

    return array('deleted_at' => $deleted, 'restore_until' => ws_task_bin_expires_at($deleted, $days));
}

/**
 * A delete or a restore refused, as the API answers it.
 *
 * @param array $check ws_task_delete_check() or ws_task_restore_check()
 */
function ws_api_task_bin_refused($check)
{
    if ($check['ok']) {
        return;
    }

    if ($check['code'] === 'not_found') {
        api_fail_not_found(lang('Task'));
    }

    api_fail((int) $check['status'], ($check['code'] === 'forbidden') ? 'forbidden' : 'service_unavailable', $check['error']);
}

function ws_api_task_delete($params)
{
    $viewer = ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $task = ws_api_task_or_404($viewer, $params['id']);

    // An assistant proposes it as a change; the person is asked every time.
    if (ws_api_is_assistant()) {
        api_fail(403, 'forbidden', lang('An assistant does not delete a task: it proposes deleting it, and the person decides.'));
    }

    ws_api_task_bin_refused(ws_task_delete_check($viewer, $task));

    $moments = ws_api_task_bin_moments(array('deleted_at' => time()), ws_task_bin_days());

    api_dry_run_stop('deleted', 'workspace_task', array(
        'id'            => (int) $task['id'],
        'restore_until' => api_time($moments['restore_until']),
    ));

    $done = ws_api_as_owner(function () use ($viewer, $task) {
        return ws_task_delete($viewer, $task);
    });

    ws_api_task_bin_refused($done);

    $binned = ws_task_binned($task['id']);

    api_ok(ws_api_task_present($viewer, $binned ? $binned : $task));
}

function ws_api_task_restore($params)
{
    $viewer = ws_api_viewer();
    $task = ws_task_binned($params['id']);

    if (!$task || !ws_can_see_task($viewer, $task)) {
        api_fail_not_found(lang('Task'));
    }

    ws_api_task_bin_refused(ws_task_restore_check($viewer, $task));

    api_dry_run_stop('restored', 'workspace_task', array('id' => (int) $task['id']));

    $done = ws_api_as_owner(function () use ($viewer, $task) {
        return ws_task_restore($viewer, $task);
    });

    ws_api_task_bin_refused($done);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    api_ok(ws_api_task_present($viewer, ws_task($task['id'])));
}

/**
 * GET /workspace/tasks?deleted=1: the tasks in the bin the owner may bring
 * back, the latest deleted first, narrowed to one channel by channel_id.
 * One page of at most limit tasks.
 *
 * @param array $viewer
 * @param array $params
 */
function ws_api_tasks_binned_list($viewer, $params)
{
    $limit = max(1, min(250, (int) ($params['limit'] ?? 100)));

    if (!ws_task_bin_ready()) {
        api_ok_list(array(), $limit, null);
    }

    $where = array('t.deleted_at > 0');
    $channel_id = (int) ($params['channel_id'] ?? 0);

    if ($channel_id > 0) {
        $where[] = "t.channel_id = '" . $channel_id . "'";
    }

    // Its maker restores a task; a channel's task also whoever manages the
    // channel. ws_task_restore_check() asks the rest.
    $where[] = ws_task_bin_mine_sql($viewer, 't');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $where = array_merge($where, ws_api_tasks_both_sql($viewer));

    require_once(PG_FUNCTIONS_DIR . '/includes/api/list_order.php');

    // The bin itself is read here, so the live gate is not added.
    $rows = (array) db_items("SELECT t.* FROM ws_tasks t WHERE " . implode(' AND ', $where) . api_list_after_sql($params, true, 't.id', 't.deleted_at') . "
        ORDER BY t.deleted_at DESC, t.id DESC LIMIT " . (WS_API_TASK_BIN_READ + 1));
    $next = api_list_page_next($rows, WS_API_TASK_BIN_READ, true, 'id', 'deleted_at');

    $before = ws_tasks_ahead($viewer, $rows, ws_task_assignees_map(array_column($rows, 'id')));
    $tasks = array();

    foreach ($rows as $row) {
        if (!ws_task_restore_check($viewer, $row)['ok']) {
            continue;
        }

        // One more they may restore: the next page begins after the last
        // one listed.
        if (count($tasks) >= $limit) {
            $last = end($tasks);
            $next = api_list_cursor_encode($last['deleted_at'], $last['id'], true);
            break;
        }

        $tasks[] = $row;
    }

    $known = ws_api_tasks_known($viewer, $tasks);
    $out = array();

    foreach ($tasks as $task) {
        $out[] = ws_api_task_present($viewer, $task, array(), $known);
    }

    ws_tasks_ahead_end($before);

    api_ok_list($out, $limit, $next);
}
