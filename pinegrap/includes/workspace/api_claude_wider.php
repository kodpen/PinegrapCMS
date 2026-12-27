<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a write of Claude's in a place that people read who do not
 * read the place its request was asked in: done only when the call says so
 * (the parameter wider), never where somebody outside the team reads, and
 * told in one line in the place it came from. Asked before the handler runs
 * (ws_api_claude_asker_stop(), api_claude.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// An application's agent that works only on what it is asked.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');

/**
 * Can a call of this route carry words or a record to somebody: it takes a
 * text, a list, an object, or the channel a record goes into. A tick, a date
 * or a switch carries nothing. Pure.
 *
 * @param array      $route
 * @param array|null $params the call's own values; null asks of the route
 * @return bool
 */
function ws_api_claude_wider_carries($route, $params = null)
{
    // It names an entry alone and gives it to everybody.
    if ($route['path'] === '/workspace/memory/{id}/general') {
        return true;
    }

    $source = (strpos((string) $route['path'], '/{id}/') !== false) && (strpos((string) $route['path'], '/workspace/channels/') !== 0);

    foreach ((array) $route['params'] as $param) {
        $name = (string) $param['name'];

        if ((($param['in'] ?? '') === 'path') || in_array($name, array('request', 'wider'), true)
            || (($params !== null) && in_array($params[$name] ?? null, array(null, '', 0, array()), true))) {
            continue;
        }

        if (in_array($param['type'], array('list', 'object', 'json'), true) || (($param['type'] === 'string') && ((int) ($param['max_length'] ?? 1000) > 40))
            || in_array($name, array('note_id', 'file_id'), true) || ($source && ($name === 'channel_id'))) {
            return true;
        }
    }

    return false;
}

/**
 * Where a write goes: the channel it names or its record is kept in, 0 for
 * what the whole team reads, null for what only the person themselves reads.
 *
 * @param array $route
 * @param array $params
 * @return int|null
 */
function ws_api_claude_wider_target($route, $params)
{
    foreach (array('channel_id', 'thread_id') as $name) {
        if ((int) ($params[$name] ?? 0) > 0) {
            return (int) $params[$name];
        }
    }

    $path = (string) $route['path'];
    $id = (int) ($params['id'] ?? 0);

    if ($path === '/workspace/memory/{id}/general') {
        return 0;
    }

    if (preg_match('#^/workspace/(channels|threads)/\{id\}#', $path)) {
        return $id;
    }

    $tables = array('messages' => 'ws_messages', 'canvases' => 'ws_messages', 'tasks' => 'ws_tasks', 'polls' => 'ws_polls', 'approvals' => 'ws_approvals', 'checkins' => 'ws_checkins',
        'highlights' => 'ws_highlights', 'memory' => 'ws_channel_memory', 'tables' => 'ws_wtables', 'flows' => 'ws_flows', 'labels' => 'ws_labels', 'mail/conversations' => 'ws_mail_conversations');

    if (($id > 0) && preg_match('#^/workspace/(' . implode('|', array_keys($tables)) . ')/\{id\}#', $path, $found)) {
        $channel_id = (int) db_value("SELECT channel_id FROM " . $tables[$found[1]] . " WHERE id = '" . $id . "'");

        // A person's own flow or table; a task or a label in no channel is
        // the team's.
        return (($channel_id > 0) || in_array($found[1], array('tasks', 'labels', 'memory'), true)) ? $channel_id : null;
    }

    if (($id > 0) && (strpos($path, '/workspace/notes/{id}') === 0)) {
        $note = ws_note($id);
        $channel_id = $note ? (int) ws_note_channel_of($note) : 0;

        return $channel_id ?: (($note && array_diff(ws_note_readers($note), array((int) $note['user_id']))) ? 0 : null);
    }

    return (($path === '/workspace/saved-replies') ? (($params['scope'] ?? '') === 'team') : in_array($path, array('/workspace/channels', '/workspace/tasks', '/workspace/labels', '/workspace/memory/general'), true)
        || preg_match('#^/workspace/(plan-items|channel-groups)#', $path)) ? 0 : null;
}

/**
 * Is this a write of the general memory, which every assistant and agent
 * reads? It is made for a request alone.
 *
 * @param array $route
 * @param array $params
 * @return bool
 */
function ws_api_claude_general_memory($route, $params)
{
    return ($route['method'] !== 'GET') && ($route['path'] !== '/workspace/memory/mine') && (strpos((string) $route['path'], '/workspace/memory/') === 0)
        && (ws_api_claude_wider_target($route, $params) === 0);
}

/**
 * Who reads the target and not the place: '' for nobody, 'team', or
 * 'outside' for somebody who is not of the team.
 *
 * @param array    $place  ws_ai_answer_place()
 * @param int      $asker_id
 * @param int|null $target ws_api_claude_wider_target()
 * @return string
 */
function ws_api_claude_wider_readers($place, $asker_id, $target)
{
    if (($target === null) || (($target > 0) && ($target === (int) $place['channel']))) {
        return '';
    }

    $told = ($target > 0) ? ws_change_told_channel(ws_channel($target)) : null;

    if ($told && ((int) $place['told'] > 0) && ((int) $told['id'] === (int) $place['told'])) {
        return '';
    }

    if ($told && ws_change_channel_outsider($told)) {
        return 'outside';
    }

    $from = ((int) $place['told'] > 0) ? ws_channel((int) $place['told']) : null;

    // A public place, a task in no channel and a shared note are the team's.
    if (empty($place['alone']) && (!$from || (($from['kind'] ?? '') === 'public'))) {
        return '';
    }

    if (!$told || (($told['kind'] ?? '') === 'public')) {
        return 'team';
    }

    $members = function ($channel_id) {
        return array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . (int) $channel_id . "'"));
    };

    return array_diff($members((int) $told['id']), !empty($place['alone']) ? array((int) $asker_id) : $members((int) $from['id'])) ? 'team' : '';
}

/**
 * Stops a write that more people read than the place it was asked in, unless
 * the call says so; keeps the line of one that goes on.
 *
 * @param array $route
 * @param array $params
 * @param array $place ws_api_claude_read_place(), with asker
 */
function ws_api_claude_wider_stop($route, $params, $place)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');

    if (!ws_api_claude_wider_carries($route, $params)) {
        return;
    }

    $target = ws_api_claude_wider_target($route, $params);
    $readers = ws_api_claude_wider_readers($place, (int) $place['asker'], $target);

    if ($readers === 'outside') {
        api_fail(403, 'outside_the_team', lang('Somebody outside the team reads that place, so only a person puts this there: propose it as channel_message in changes of your answer.'));
    }

    if ($readers === '') {
        return;
    }

    if (empty($params['wider'])) {
        api_fail(403, 'wider_place', lang('This would show it to people who cannot read where you were asked: send wider only when the person asked for exactly that.'), 'wider');
    }

    if (((int) $place['channel'] > 0) && !api_dry_run_requested()) {
        ws_api_claude_wider_line(array('from' => (int) $place['channel'], 'to' => (int) $target, 'asker' => (int) $place['asker']));
    }
}

/**
 * The line a wider write leaves where it was asked, kept until the write has
 * gone through (api_send()): where it went and for whom, never what.
 *
 * @param array|false|null $set from, to, asker; false writes it; null reads it
 * @return array|null
 */
function ws_api_claude_wider_line($set = null)
{
    static $line = null;

    if (is_array($set)) {
        $line = $set;
    }

    if (($set === false) && $line) {
        $kept = $line;
        $line = null;
        $to = '<#channel:' . $kept['to'] . '>';
        $asker = ws_person_name($kept['asker']);
        $agent = (ws_api_asked_key() === 'claude') ? null : ws_api_asked_agent();

        if ($agent) {
            ws_message_system($kept['from'], ($kept['to'] > 0)
                ? lang(array('string' => '@{var:1} wrote in {var:2} for {var:3}, asked here.', 'vars' => array($agent['handle'], $to, $asker)))
                : lang(array('string' => '@{var:1} wrote for the whole team for {var:2}, asked here.', 'vars' => array($agent['handle'], $asker))));

            return null;
        }

        ws_message_system($kept['from'], ($kept['to'] > 0)
            ? lang(array('string' => 'Claude wrote in {var:1} for {var:2}, asked here.', 'vars' => array($to, $asker)))
            : lang(array('string' => 'Claude wrote for the whole team for {var:1}, asked here.', 'vars' => $asker)));
    }

    return $line;
}
