<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the requests to the assistants as the API gives them, read
 * together. GET /workspace/agent-requests, GET /workspace/claude/requests and
 * the routes that answer with one request read here, in sets, what the
 * requests name: the messages they answer, the records tagged in their texts,
 * their files and transcripts, the people and the tasks. Each request then
 * reads as it does alone (ws_api_claude_request_present(), api_claude.php).
 *
 * Loaded by its callers, never by bootstrap.php.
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
 * Requests as the agents' routes give them, in the order asked for.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_ai_requests
 * @param array[] $places ws_request_places() of these rows
 * @param bool    $waited the words of the messages that waited go with a
 *                        request made of several (ws_agent_waited_present())
 * @return array[]
 */
function ws_api_requests_present($viewer, $rows, $places, $waited = false)
{
    // The rows kept for ws_message() and ws_task() stand for this answer
    // alone: what the caller had read ahead is put back after it.
    $store = &ws_rows_ahead_store();
    $before = $store;
    $channels = &ws_channel_rows_held();
    $held = $channels;
    $read = ws_api_requests_read($viewer, $rows, $places, $waited);
    $out = array();

    foreach ($rows as $row) {
        $place = $places[(int) $row['id']];
        $present = ws_api_claude_request_present($viewer, $row, $place, $read);
        $out[] = $waited ? ws_agent_waited_present($viewer, $row, $present, $place['ok'], $read['refs'], $read['apps'], $read['forwards']) : $present;
    }

    $store = $before;
    $channels = $held;

    return $out;
}

/**
 * What the presentation of these requests needs beside their places, each
 * kind in one query. The people are left in ws_people()'s own cache, the
 * messages and tasks among the rows read ahead (rows_ahead.php).
 *
 * @param array   $viewer
 * @param array[] $rows
 * @param array[] $places
 * @param bool    $waited
 * @return array parents (message id => row as the viewer reads it, deleted
 *               ones left out), groups (head id => its file rows), voice
 *               (file id => transcript), apps (id => name), askers (user id
 *               => viewer of a task's asker, null for a disabled or missing
 *               one), task_refs (ws_api_requests_tasks_ahead()), refs and asked
 *               (ws_api_requests_refs()), forwards (ws_api_message_forwards_map()),
 *               polls (ws_poll_agent_requests())
 */
function ws_api_requests_read($viewer, $rows, $places, $waited = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_agent_votes.php');
    $messages = array();
    $parent_ids = array();
    $more_ids = array();
    $open_ids = array();
    $task_ids = array();
    $asker_ids = array();
    $people = array_column($rows, 'requested_by');

    foreach ($rows as $row) {
        $message = $places[(int) $row['id']]['message'];

        if ($message) {
            $messages[(int) $message['id']] = $message;
            $parent_ids[] = (int) $message['parent_id'];
        }

        if ($waited) {
            $waited_ids = array_column(ws_agent_waited_of($row), 'message_id');
            $more_ids = array_merge($more_ids, $waited_ids);
            $open_ids = array_merge($open_ids, $places[(int) $row['id']]['ok'] ? $waited_ids : array());
        }

        if (((int) ($row['task_id'] ?? 0) > 0) && $places[(int) $row['id']]['ok']) {
            $task_ids[] = (int) $row['task_id'];
            $asker_ids[] = (int) $row['requested_by'];
        }
    }

    $named = ws_rows_ahead_read('message', "SELECT * FROM ws_messages", 'id', array_merge($parent_ids, $more_ids));
    $parents = array();

    foreach (ws_rows_ahead_ids($parent_ids) as $id) {
        if (isset($named[$id]) && ((int) $named[$id]['deleted_at'] === 0)) {
            $parents[$id] = ws_rows_as_read($viewer, array($named[$id]))[0];
        }
    }

    $tasks = ws_rows_ahead_read('task', "SELECT * FROM ws_tasks", 'id', $task_ids, " AND " . ws_task_live_sql());
    $assignees = $tasks ? ws_task_assignees_map(array_keys($tasks)) : array();
    ws_rows_ahead_keep('task_people', array_keys($tasks), $assignees, array());

    foreach (array_diff_key($named, $parents) as $message) {
        if ((string) $message['sender_kind'] === 'user') {
            $people[] = (int) $message['sender_id'];
        }
    }

    $texts = array_merge(array_column($parents, 'body'), array_column(array_filter($messages, function ($message) {
        return (int) $message['deleted_at'] === 0;
    }), 'body'));

    // The words of a request made of several messages, in an open place.
    foreach (ws_rows_ahead_ids($open_ids) as $id) {
        if (isset($named[$id]) && ((int) $named[$id]['deleted_at'] === 0)) {
            $texts[] = (string) $named[$id]['body'];
        }
    }

    // The asking line of a note, a task or a page; elsewhere the column
    // holds no words of a person.
    foreach ($rows as $row) {
        if ($places[(int) $row['id']]['ok'] && (((int) ($row['note_id'] ?? 0) > 0) || ((int) ($row['task_id'] ?? 0) > 0) || ((int) ($row['page_id'] ?? 0) > 0))) {
            $texts[] = (string) $row['note_text'];
        }
    }

    // The copies the forwards among them carry; a closed place gives none.
    $forwards_of = array_merge(array_keys($parents), $open_ids);

    foreach ($rows as $row) {
        $place = $places[(int) $row['id']];
        $forwards_of[] = $place['ok'] ? (int) ($place['message']['id'] ?? 0) : 0;
    }

    $read = array(
        'parents' => $parents,
        'groups'  => ws_api_requests_file_groups($messages),
        'voice'   => function_exists('ws_voice_transcripts') ? ws_voice_transcripts(array_merge($messages, $parents)) : array(),
        'apps'    => ws_api_requests_app_names(array_merge($messages, array_intersect_key($named, array_flip($more_ids)))),
        'askers'  => ws_api_requests_askers($asker_ids),
        'refs'    => array(),
        'asked'   => array(),
        'forwards_of' => $forwards_of,
        'polls'   => ws_poll_agent_requests(array_filter($rows, function ($row) use ($places) {
            return $places[(int) $row['id']]['ok'];
        })),
    );

    $read['task_refs'] = ws_api_requests_tasks_ahead(array_filter($rows, function ($row) use ($places) {
        return $places[(int) $row['id']]['ok'];
    }), $tasks, $read['askers']);

    return ws_api_requests_refs($viewer, $texts, $read, array_merge($people, ...array_values($assignees)));
}

/**
 * Reads what the open requests on a task tell of it: its latest notes, the
 * runs before each request, the agents of its channel and the people named.
 * An ended request tells nothing of its task (ws_task_run_given()).
 *
 * @param array[] $rows   ws_ai_requests whose place is open
 * @param array   $tasks  task id => row, the live ones
 * @param array   $askers ws_api_requests_askers()
 * @return array user id => the records tagged in those texts, as the person
 *               who asked sees them
 */
function ws_api_requests_tasks_ahead($rows, $tasks, $askers)
{
    $of = array();

    foreach ($rows as $row) {
        if (isset($tasks[(int) ($row['task_id'] ?? 0)], $askers[(int) $row['requested_by']]) && ws_delegation_status_open($row['status'])) {
            $of[(int) $row['id']] = $row;
        }
    }

    if (empty($of)) {
        return array();
    }

    $tasks = array_intersect_key($tasks, array_flip(array_map('intval', array_column($of, 'task_id'))));
    $channel_ids = ws_rows_ahead_ids(array_column($tasks, 'channel_id'));
    $notes = array_fill_keys(array_keys($tasks), array());
    $earlier = array_fill_keys(array_keys($of), array());

    if (function_exists('ws_task_work_ready') && ws_task_work_ready()) {
        $notes = ws_rows_ahead_last(array_map(function ($task) {
            return ws_ai_task_notes_sql($task['id']);
        }, $tasks), array('created_at', 'id'));
        ws_rows_ahead_keep('task_notes', array_keys($tasks), $notes, array());
    }

    if (ws_delegation_ready()) {
        $earlier = ws_rows_ahead_last(array_map(function ($row) {
            return ws_task_delegation_earlier_sql($row['task_id'], $row['id']);
        }, $of), array('id'));
        ws_rows_ahead_keep('earlier_runs', array_keys($of), $earlier, array());
    }

    if ($channel_ids && ws_agents_ready()) {
        $agents = array();

        foreach ((array) db_items("SELECT * FROM ws_channel_agents WHERE channel_id IN (" . implode(',', $channel_ids) . ")") as $agent) {
            $agents[(int) $agent['channel_id']][(int) $agent['agent_id']] = $agent;
        }

        ws_rows_ahead_keep('channel_agents', $channel_ids, $agents, array());
    }

    $texts = array();
    $people = array();

    foreach ($of as $id => $row) {
        $told = $notes[(int) $row['task_id']];
        $by = (int) $row['requested_by'];
        $texts[$by] = array_merge($texts[$by] ?? array(), array((string) $tasks[(int) $row['task_id']]['description']),
            array_column($told, 'body'), array_column($earlier[$id], 'note_text'), array_column($earlier[$id], 'note_reply'));
        $people = array_merge($people, array_column($earlier[$id], 'requested_by'), array_column(array_filter($told, function ($note) {
            return (string) $note['sender_kind'] === 'user';
        }), 'sender_id'));
    }

    ws_people($people);
    ws_api_requests_tags_ahead($texts);

    return array_map(function ($by) use ($texts, $askers) {
        return ws_api_requests_refs($askers[$by], $texts[$by], array('refs' => array(), 'asked' => array()))['refs'];
    }, array_combine(array_keys($texts), array_keys($texts)));
}

/**
 * The records tagged in some texts, added to what was read; a tag asked
 * before is not asked again.
 *
 * @param array    $viewer
 * @param string[] $texts
 * @param array    $read   ws_api_requests_read(): refs, asked
 * @param int[]    $people more people to read with those tagged
 * @return array $read
 */
function ws_api_requests_refs($viewer, $texts, $read, $people = array())
{
    $tokens = array();

    foreach ($texts as $text) {
        foreach (ws_tokens(ws_calc_plain((string) $text)) as $token) {
            $key = $token['type'] . ':' . (int) $token['id'];

            if (!isset($read['asked'][$key])) {
                $read['asked'][$key] = true;
                $tokens[] = $token;

                if ($token['type'] === 'user') {
                    $people[] = (int) $token['id'];
                }
            }
        }
    }

    ws_people($people);

    // Claude's queue holds requests of several places: a tag is named as
    // everybody may read it; the brief names the place's own.
    if (ws_api_is_claude()) {
        $viewer = array('answers_in' => array('alone' => false, 'channel' => 0, 'told' => 0, 'outsider' => false, 'task' => 0, 'request' => 0, 'claude' => true)) + $viewer;
    }

    // Read once for all the requests, by the same reader.
    if (isset($read['forwards_of'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

        $read['forwards'] = ws_api_message_forwards_map($viewer, $read['forwards_of']);
        unset($read['forwards_of']);
    }

    if ($tokens) {
        $read['refs'] += ws_refs_resolve($viewer, $tokens);
    }

    return $read;
}

/**
 * A text without marks, its tags named from what was read; a tag nobody
 * asked for before is read here.
 *
 * @param array  $viewer
 * @param string $text
 * @param array  $read
 * @return string
 */
function ws_api_requests_plain($viewer, $text, $read)
{
    return ws_plain_text($viewer, $text, ws_api_requests_refs($viewer, array($text), $read)['refs']);
}

/**
 * A message's transcript as ws_api_voice_transcript() gives it, from what
 * was read; a deleted message has none.
 *
 * @param array $message
 * @param array $read
 * @return string
 */
function ws_api_requests_transcript($message, $read)
{
    $text = ((int) $message['deleted_at'] === 0) ? (string) ($read['voice'][(int) $message['file_id']] ?? '') : '';

    return ($text !== '') ? ws_voice_transcript_clean($text) : '';
}

/**
 * The rows of the groups of files these messages lead, as
 * ws_file_group_rows() reads them for one.
 *
 * @param array[] $messages
 * @return array head id => rows
 */
function ws_api_requests_file_groups($messages)
{
    $heads = array_column(array_filter($messages, function ($message) {
        return ((int) ($message['file_group'] ?? 0) === (int) $message['id']) && ((int) $message['deleted_at'] === 0);
    }), 'id');
    $out = array();

    if (empty($heads) || !function_exists('ws_file_group_ready') || !ws_file_group_ready()) {
        return $out;
    }

    foreach ((array) db_items(ws_file_group_rows_sql($heads, 'id, file_id, file_name, file_group, deleted_at', 'deleted_at = 0')) as $row) {
        $head = (int) $row['file_group'];

        if (count($out[$head] ?? array()) < (WS_FILE_GROUP_MAX * 2)) {
            $out[$head][] = $row;
        }
    }

    return $out;
}

/**
 * The names of the applications that wrote some of these messages.
 *
 * @param array[] $messages
 * @return array application id => name
 */
function ws_api_requests_app_names($messages)
{
    $ids = ws_rows_ahead_ids(function_exists('ws_agent_asker_app') ? array_map('ws_agent_asker_app', $messages) : array());

    return $ids ? array_column((array) db_items("SELECT id, name FROM api_apps WHERE id IN (" . implode(',', $ids) . ")"), 'name', 'id') : array();
}

/**
 * The people a task is read as, each as ws_change_viewer_for_id() gives
 * them to the API. A disabled account stands for nobody.
 *
 * @param int[] $user_ids
 * @return array user id => viewer or null
 */
function ws_api_requests_askers($user_ids)
{
    $ids = ws_rows_ahead_ids($user_ids);
    $out = array_fill_keys($ids, null);

    foreach ($ids ? (array) db_items("SELECT * FROM user WHERE user_id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $out[(int) $row['user_id']] = pg_user_is_disabled($row) ? null : ws_api_reader(ws_change_viewer_from_row($row));
    }

    return $out;
}

/**
 * Requests made of several messages with the message each hangs on put right
 * (ws_agent_waited_row()): one read tells whose message was deleted since,
 * and only those are asked and written one by one.
 *
 * @param array[] $rows ws_ai_requests
 * @return array[] in the same order
 */
function ws_api_requests_waited_rows($rows)
{
    $own = array();

    foreach ($rows as $row) {
        if (ws_agent_waited_of($row) && ((int) $row['message_id'] > 0)) {
            $own[] = (int) $row['message_id'];
        }
    }

    $alive = $own ? array_map('intval', (array) db_values("SELECT id FROM ws_messages WHERE id IN (" . implode(',', $own) . ") AND deleted_at = 0")) : array();

    return array_map(function ($row) use ($alive) {
        return in_array((int) $row['message_id'], $alive, true) ? $row : ws_agent_waited_row($row);
    }, $rows);
}

/**
 * Reads the channels and tasks tagged in the texts of several people, so
 * that asking what each of them sees reads neither again.
 *
 * @param array $texts user id => string[]
 */
function ws_api_requests_tags_ahead($texts)
{
    $ids = array('channel' => array(), 'task' => array());

    foreach ($texts as $said) {
        foreach ($said as $text) {
            foreach (ws_tokens(ws_calc_plain((string) $text)) as $token) {
                if (isset($ids[$token['type']])) {
                    $ids[$token['type']][] = (int) $token['id'];
                }
            }
        }
    }

    $ids['task'] = array_filter(ws_rows_ahead_ids($ids['task']), function ($id) {
        return (ws_row_ahead('task', $id) === false) || (ws_row_ahead('task_people', $id) === false);
    });
    $tasks = ws_rows_ahead_read('task', "SELECT * FROM ws_tasks", 'id', $ids['task'], " AND " . ws_task_live_sql());
    ws_rows_ahead_keep('task_people', $ids['task'], $tasks ? ws_task_assignees_map(array_keys($tasks)) : array(), array());
    ws_channels_hold(array_merge($ids['channel'], array_column($tasks, 'channel_id')), array_keys($texts));
}
