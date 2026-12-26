<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task and the channel it leaves: the line the channel gets
 * when a task is moved out of it, and the open tasks a person stays assigned
 * to when they go out of a private channel. Loaded where one of the two
 * happens. Who may change a task's channel is asked in ws_task_validate().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many tasks the sentence names before it counts the rest. */
define('WS_CHANNEL_LEFT_TASKS_NAMED', 5);

/**
 * What the channel a task leaves says. The task and the channel are tags:
 * each reader sees the name of a channel they can read, and "Private
 * channel" for any other. Pure but for the language.
 *
 * @param int $actor_id
 * @param int $task_id
 * @param int $to the channel it is in now, 0 for none
 * @return string
 */
function ws_task_channel_left_line($actor_id, $task_id, $to)
{
    $actor = '<@user:' . (int) $actor_id . '>';
    $task = '<#task:' . (int) $task_id . '>';

    if ((int) $to <= 0) {
        return lang(array('string' => '{var:1} took {var:2} out of this channel. It is in no channel now.', 'vars' => array($actor, $task)));
    }

    return lang(array('string' => '{var:1} moved {var:2} to another channel: {var:3}', 'vars' => array($actor, $task, '<#channel:' . (int) $to . '>')));
}

/**
 * Writes that line, quiet as every line of the system. None where the
 * channel takes no line of its changes (an archived one).
 *
 * @param array $viewer
 * @param int   $task_id
 * @param int   $from the channel it was in, 0 for none
 * @param int   $to
 */
function ws_task_channel_left_say($viewer, $task_id, $from, $to)
{
    if (((int) $from <= 0) || ((int) $from === (int) $to) || !ws_channel_state_line_due(ws_channel((int) $from))) {
        return;
    }

    ws_message_system((int) $from, ws_task_channel_left_line((int) $viewer['id'], $task_id, $to));
}

/**
 * The open tasks of a private channel a person is assigned to; none for any
 * other kind, which they can go on reading or which holds no task.
 *
 * @param array $channel ws_channels row
 * @param int   $user_id
 * @return int[]
 */
function ws_channel_left_task_ids($channel, $user_id)
{
    if (!is_array($channel) || ((string) $channel['kind'] !== 'private')) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT t.id FROM ws_tasks t
        INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . (int) $user_id . "'
        WHERE " . ws_task_live_sql('t') . " AND t.channel_id = '" . (int) $channel['id'] . "' AND t.status IN ('todo', 'doing', 'waiting')
        ORDER BY t.id"));
}

/**
 * The sentence that names those tasks. Pure but for the language.
 *
 * @param string $name     who went out, '' for the reader
 * @param int[]  $task_ids
 * @return string '' when there is none
 */
function ws_channel_left_tasks_text($name, $task_ids)
{
    $count = count((array) $task_ids);

    if ($count === 0) {
        return '';
    }

    $numbers = array_map('ws_task_number', array_slice((array) $task_ids, 0, WS_CHANNEL_LEFT_TASKS_NAMED));

    if ($count > count($numbers)) {
        $numbers[] = lang(array('string' => '{var:1} more', 'vars' => $count - count($numbers)));
    }

    $numbers = implode(', ', $numbers);

    if ((string) $name === '') {
        return ($count === 1)
            ? lang(array('string' => 'You stay assigned to an open task of this channel: {var:1}.', 'vars' => $numbers))
            : lang(array('string' => 'You stay assigned to {var:1} open tasks of this channel: {var:2}.', 'vars' => array($count, $numbers)));
    }

    return ($count === 1)
        ? lang(array('string' => '{var:1} stays assigned to an open task of this channel: {var:2}.', 'vars' => array($name, $numbers)))
        : lang(array('string' => '{var:1} stays assigned to {var:2} open tasks of this channel: {var:3}.', 'vars' => array($name, $count, $numbers)));
}

/**
 * What the screen says once a person went out of a private channel, with
 * the list that holds the tasks: the channel's own for who took them out,
 * My Tasks for who left.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $user_id who went out
 * @return array|null text, url, label; null when there is nothing to say
 */
function ws_channel_left_tasks($viewer, $channel, $user_id)
{
    $own = ((int) $user_id === (int) $viewer['id']);

    // Still in it (the leave was refused or there was none), or a channel
    // the person taking them out does not read.
    if (ws_channel_membership($channel['id'], $user_id) || (!$own && !ws_can_read_channel($viewer, $channel))) {
        return null;
    }

    $text = ws_channel_left_tasks_text($own ? '' : ws_person_name($user_id), ws_channel_left_task_ids($channel, $user_id));

    return ($text === '') ? null : array(
        'text'  => $text,
        'url'   => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . ($own ? '/workspace_tasks.php' : '/workspace.php?channel=' . (int) $channel['id'] . '&view=list'),
        'label' => $own ? lang('My Tasks') : lang('Show the tasks'),
    );
}
