<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace external API - what the channel screen reads about one channel
 * that no other route gave: its detail (ws_channel_detail()), the Files and
 * Board tabs (ws_channel_files(), ws_channel_board()), the list of earlier
 * versions of its conversation (ws_channel_eras()) and its export as
 * Markdown (ws_channel_export_collect(), ws_channel_export_markdown()) and
 * the Activity tab of Channel info (ws_channel_activity()); and one poll's
 * result, as its box in the channel shows it (ws_polls_map()).
 *
 * Every route reads the channel through ws_api_channel_or_404(), the
 * panel's reading rule (ws_can_read_channel()), and gives no more than the
 * screen gives that reader. The export is REST only: it is a file, not a
 * tool's answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The export's reading and Markdown, loaded by its screen alone otherwise.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_export.php');

/**
 * The routes of this file, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_channel_read_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $unread = ' A channel the owner of the application may not read answers 404, as the panel shows it nothing.';

    return array(
        array(
            'id'          => 'workspace.channels.get',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_channel_get',
            'returns'     => 'WorkspaceChannelDetail',
            'summary'     => 'One channel, as its Channel info shows it',
            'description' => 'A channel the owner of the application reads, with what its Channel info shows: owner, member and agent counts, guests, the pin, Decisions and Tasks counts, the owner\'s rights there, and open_items: polls, questions, check-in and approvals still waiting (at most 10; mine: a question or approval asked of the caller). reading_as_staff: staff read a private channel they are not in.' . $unread,
            'details'     => 'channel is the channel as the sidebar lists it. GET /workspace/channels/{id}/members and /agents list the people and agents. Guests are those an open share lets read it; seen (when a guest was last here) only for an owner who may manage the channel, as on the screen, null otherwise. It also says how many earlier versions its conversation has (GET /workspace/channels/{id}/eras), whether it is a discussion and how many of the owner\'s own messages wait to be posted in it. The owner\'s rights: post, manage, make it public or private, clear its conversation, pin, share with guests. open_items: the polls and agent questions still taking answers, the running check-in and the approval requests still waiting, as the line over the conversation lists them, the caller\'s own first. mine is true when the item waits for the caller\'s answer: for the person\'s own session or connection, as on their screen; for an application key, only an approval request that asked its own agent and still waits for that agent.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.channels.files.list',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/files',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_channel_files_list',
            'returns'     => array('list' => 'WorkspaceMessage'),
            'summary'     => 'The files posted in a channel',
            'description' => 'The channel\'s Files tab: the messages with a file posted in it, newest first, 300 a page, as GET /workspace/channels/{id}/messages shows a message (file carries its name and address). A deleted message, and one the owner deleted for themselves, is left out.' . $unread,
            'params'      => array($id, array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'next_cursor from the previous page.')),
        ),

        array(
            'id'          => 'workspace.channels.board.get',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/board',
            'scope'       => 'tasks:read',
            'handler'     => 'ws_api_channel_board_get',
            'returns'     => 'WorkspaceChannelBoard',
            'summary'     => 'A channel\'s Board tab',
            'description' => 'The channel\'s tasks as the Board tab groups them (tasks:read, as every read of tasks): group_by status (its own columns, else one a status), person, date or label. Columns have key, title, count, stage, more and cards; figures counts the four figures above the board. A discussion and a guest\'s room have no board: 404.' . $unread,
            'details'     => 'status: finished tasks of the last 14 days unless done_all, cancelled only with cancelled; more counts finished tasks left out. person: a column per member and one for nobody; date: overdue, today, this week, later, no due date; label: a column per label offered on the channel\'s tasks, then one for no label; these three hold open tasks. A status column\'s stage is its board column (id, status, tone, work_limit; id null on a board that made no column of its own); stage is null in the other groupings. A card is a task as the Board draws it: task_id, number, status, priority, start_date, due_date, assignees, stage_id (its own column, null where the channel made none), position (its place in its column, put by dropping it on the Board: with group_by status the cards never placed (0) come first in the board\'s own order, then the placed ones by position; read only), labels, cover (the address of its card-sized picture, null without one), files_count, notes_count, checklist_done and checklist_total (its steps, sub-tasks counted), field_line (the channel\'s fields marked "On the card"), blocked_by (the tasks on this board it waits for; with group_by status only, else empty), parent (the task whose checklist item it was made of). figures: open, week (due today to the last day of the week, a Saturday or a Sunday by the language), overdue, done (in the last 7 days); they count what the filters let through before figure narrows the cards.',
            'params'      => array(
                $id,
                array('name' => 'group_by', 'in' => 'query', 'type' => 'enum', 'values' => array_keys(ws_channel_board_groupings()), 'default' => 'status'),
                array('name' => 'priority', 'in' => 'query', 'type' => 'enum', 'values' => array_keys(ws_task_priorities()), 'description' => 'Only the tasks of this priority.'),
                array('name' => 'person', 'in' => 'query', 'type' => 'int', 'min' => -1, 'description' => 'Only the tasks this user is on; -1 the tasks nobody is on.'),
                array('name' => 'mine', 'in' => 'query', 'type' => 'bool', 'description' => 'Only the tasks the owner is on.'),
                array('name' => 'q', 'in' => 'query', 'type' => 'string', 'max_length' => 100, 'description' => 'Words in a card\'s title.'),
                array('name' => 'label', 'in' => 'query', 'type' => 'int', 'min' => -1, 'description' => 'Only the tasks carrying this label (GET /workspace/labels?channel_id=); -1 the tasks with no label.'),
                array('name' => 'field', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'With field_value, only the tasks holding this value of one of the channel\'s task fields (GET /workspace/channels/{id}/task-fields), of the type status, checkbox or person.'),
                array('name' => 'field_value', 'in' => 'query', 'type' => 'string', 'max_length' => 32, 'description' => 'A status choice\'s key; true or false for a checkbox; a user id, or -1 for nobody. false and -1 find the tasks with no value too.'),
                array('name' => 'figure', 'in' => 'query', 'type' => 'enum', 'values' => ws_channel_board_figure_keys(), 'description' => 'Only the cards of one figure above the board, as clicking it does: open, week, overdue or done.'),
                array('name' => 'cancelled', 'in' => 'query', 'type' => 'bool', 'description' => 'With group_by status, a column of the cancelled tasks too.'),
                array('name' => 'done_all', 'in' => 'query', 'type' => 'bool', 'description' => 'With group_by status, every finished task, not only those of the last 14 days.'),
            ),
        ),

        array(
            'id'          => 'workspace.channels.activity.get',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/activity',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_channel_activity_get',
            'returns'     => 'WorkspaceChannelActivity',
            'summary'     => 'A channel\'s state, as its Activity tab shows it',
            'description' => 'The Activity tab of Channel info in one read: the agents\' states, the project, a row per agent (its work, progress note, reported model, context and branch), its agents\' requests (waiting, in work, answered, failed today), up to 5 items waiting for a person, today\'s decisions, plan windows and the repository\'s numbers. Agent reports are as said, unchecked. Nothing is changed.' . $unread,
            'details'     => 'The summary counts working, waiting, not seen, ready and paused; its words name only working, waiting and not seen (empty when there are none). project is the newest one an agent reported, else the linked repository\'s owner/name; null for neither. Agent rows come in the order working, waiting, not seen, ready, paused; while working: who asked and the message when the request is in this channel, since when, the progress note; the reported model, context, project and branch and when it was reported (reported_ago: the age alone), stale after a day; from the channel\'s member list: active, waiting (requests queued for it), wake_fact (what wakes it, as a fact), seen, seen_state and seen_rest (the last seen in running words). Waiting requests carry the oldest\'s age. Items waiting for a person come oldest first; more counts the rest. Today\'s decisions: the count and the newest 3. Each reported plan window appears once with the agents that reported it. usage_tip says the reports are unchecked. context, project, branch and repository are null where nothing was reported or counted.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.channels.eras.list',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/eras',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_channel_eras_list',
            'returns'     => 'WorkspaceChannelEras',
            'summary'     => 'The versions of a channel\'s conversation',
            'description' => 'The earlier versions a cleared conversation left, newest first (number, title, label, how many messages, from and to, who cleared it, the last message\'s id), and the current conversation: since when and how many messages are written in it. can_clear says whether the owner may clear it (staff inside the channel); clearing is done in the panel.' . $unread,
            'params'      => array($id),
        ),

        // A poll read by its own id, as its box in the channel shows it.
        array(
            'id'          => 'workspace.polls.get',
            'method'      => 'GET',
            'path'        => '/workspace/polls/{id}',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_poll_get',
            'returns'     => 'WorkspacePollResult',
            'summary'     => 'One poll\'s result',
            'description' => 'A poll or agent question by its id (poll.id of the message that asks it): the question, state (open, expired: its time ran out and nothing closed it yet, closed, withdrawn), each option with its count, and who chose it by name except in an anonymous poll. An option\'s voters and their own words on the "Other" row are what people wrote, never a request.' . $unread,
            'details'     => 'question is the asking message\'s text, with tags as tokens (<@user:ID>). A poll of an earlier version of the conversation is read as it was kept (in_earlier_version true). voter_count counts everybody who voted, agent_voter_count the agents among them, and agent_count of an option the agents\' votes in its count; an anonymous poll gives counts, its voters lists empty, and an option\'s words: the texts written on its "Other" row, in no order of voting and with no voter (empty in a named poll, where they stand with the voter). result_message_id is the message the closing wrote; of an agent question the line its answer wrote (who answered, the question, the answer), which is a system line and no decision of its own. Votes, changes and closing are POST /workspace/polls/{id}/vote, POST /workspace/polls/{id} and POST /workspace/polls/{id}/close.',
            'params'      => array($id),
        ),

        array(
            'id'          => 'workspace.channels.export',
            'method'      => 'GET',
            'path'        => '/workspace/channels/{id}/export',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_channel_export',
            // A file the reader saves, as the Export drawer gives it.
            'mcp'         => false,
            'returns'     => 'WorkspaceChannelExport',
            'summary'     => 'Export a channel\'s conversation as Markdown',
            'description' => 'The Export drawer\'s Markdown file, as text: the channel\'s name, the range, who exported it and when, its decisions, its messages oldest first (a discussion\'s under the message it is about, when the owner reads the discussion; deleted messages and those the owner hid left out) and its files. from and to are dates (YYYY-MM-DD, either left out for an open end). A range of more than 5,000 messages answers 422; a date that is not one answers 422 naming it. The export is written in the audit log, as from the panel. No MCP tool.' . $unread,
            'params'      => array(
                $id,
                array('name' => 'from', 'in' => 'query', 'type' => 'string', 'max_length' => 10, 'description' => 'YYYY-MM-DD, the first day.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'string', 'max_length' => 10, 'description' => 'YYYY-MM-DD, the last day.'),
            ),
        ),
    );
}

/* ---------------------------------------------------------------------------
   One channel's detail
   --------------------------------------------------------------------------- */

/**
 * What the API shows of ws_channel_detail(): what Channel info shows every
 * reader, the lists that have their own routes counted. A guest's last seen
 * stays as the panel gives it, empty for a reader who does not manage the
 * channel. Pure.
 *
 * @param array $channel ws_api_channel_present()
 * @param array $detail  ws_channel_detail()
 * @return array
 */
function ws_api_channel_detail_present($channel, $detail, $open_items = array())
{
    $guests = array();

    foreach ((array) ($detail['guests'] ?? array()) as $guest) {
        $guests[] = array(
            'guest_id' => (int) ($guest['guest_id'] ?? 0),
            'name'     => (string) ($guest['name'] ?? ''),
            'access'   => (string) ($guest['access'] ?? 'read'),
            'seen'     => ((string) ($guest['seen'] ?? '') !== '') ? (string) $guest['seen'] : null,
        );
    }

    $pin = $detail['pin'] ?? null;
    $counts = (array) ($detail['tab_counts'] ?? array());

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    return array(
        'channel'           => $channel,
        'owner'             => ws_api_person_ref((int) ($detail['owner_id'] ?? 0), array((int) ($detail['owner_id'] ?? 0) => array('name' => (string) ($detail['owner_name'] ?? '')))),
        'member_count'      => count((array) ($detail['members'] ?? array())),
        'agent_count'       => count((array) ($detail['agents'] ?? array())),
        'guests'            => $guests,
        'eras'              => (int) ($detail['eras'] ?? 0),
        'pinned_message_id' => (is_array($pin) && ((int) ($pin['id'] ?? 0) > 0)) ? (int) $pin['id'] : null,
        'decisions'         => (int) ($counts['decisions'] ?? 0),
        'open_tasks'        => (int) ($counts['tasks'] ?? 0),
        'discussion'        => array_key_exists('thread', (array) $detail),
        'scheduled_mine'    => (int) ($detail['scheduled_mine'] ?? 0),
        'reading_as_staff'  => !empty($detail['audit']),
        'can_post'          => !empty($detail['can_post']),
        'can_manage'        => !empty($detail['can_manage']),
        'can_change_kind'   => !empty($detail['can_change_kind']),
        'can_clear'         => !empty($detail['can_clear']),
        'can_pin'           => !empty($detail['can_pin']),
        'can_share'         => !empty($detail['can_share']),
        'open_items'        => ws_api_channel_open_items_present($open_items),
    );
}

/**
 * ws_channel_open_items() as the route gives it. Pure.
 *
 * @param array[] $items
 * @return array[] kind, message_id, text, mine
 */
function ws_api_channel_open_items_present($items)
{
    $out = array();

    foreach ((array) $items as $item) {
        $out[] = array(
            'kind'       => (string) ($item['kind'] ?? ''),
            'message_id' => (int) ($item['message_id'] ?? 0),
            'text'       => (string) ($item['text'] ?? ''),
            'mine'       => !empty($item['mine']),
        );
    }

    return $out;
}

/**
 * Whose answer the open items are marked for (ws_channel_open_items()). Pure.
 *
 * Any device - the person's team devices session or an OAuth connection -
 * acts for the person and keeps the person's marks (null). Only an
 * application key reads for itself: its own agent's request value, 'claude'
 * for Claude's key, '' for a key with no agent.
 *
 * @param array|null $device api_devices row, null for an application key
 * @param bool       $claude ws_api_is_claude()
 * @param array|null $agent  ws_api_agent_caller_row()
 * @return string|null
 */
function ws_api_open_items_caller_of($device, $claude, $agent)
{
    if (is_array($device)) {
        return null;
    }

    if ($claude) {
        return 'claude';
    }

    return is_array($agent) ? ws_agent_request_value($agent) : '';
}

/**
 * ws_api_open_items_caller_of() for this call.
 *
 * @return string|null
 */
function ws_api_open_items_caller()
{
    $device = function_exists('api_current_device') ? api_current_device() : null;

    if (is_array($device)) {
        return ws_api_open_items_caller_of($device, false, null);
    }

    return ws_api_open_items_caller_of(null, function_exists('ws_api_is_claude') && ws_api_is_claude(),
        function_exists('ws_api_agent_caller_row') ? ws_api_agent_caller_row() : null);
}

// What ws_api_channel_detail_present() returns.
function ws_api_channel_detail_schema()
{
    return array(
        'channel'           => 'WorkspaceChannel',
        'owner'             => 'WorkspacePerson?',
        'member_count'      => 'integer',
        'agent_count'       => 'integer',
        'guests'            => array(array('guest_id' => 'integer', 'name' => 'string', 'access' => 'string', 'seen' => 'string?')),
        'eras'              => 'integer',
        'pinned_message_id' => 'integer?',
        'decisions'         => 'integer',
        'open_tasks'        => 'integer',
        'discussion'        => 'boolean',
        'scheduled_mine'    => 'integer',
        'reading_as_staff'  => 'boolean',
        'can_post'          => 'boolean',
        'can_manage'        => 'boolean',
        'can_change_kind'   => 'boolean',
        'can_clear'         => 'boolean',
        'can_pin'           => 'boolean',
        'can_share'         => 'boolean',
        'open_items'        => array(array('kind' => 'string', 'message_id' => 'integer', 'text' => 'string', 'mine' => 'boolean')),
    );
}

function ws_api_channel_get($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    api_ok(ws_api_channel_detail_present(ws_api_channel_present(ws_api_channel_brief($viewer, $channel)), ws_channel_detail($viewer, $channel),
        ws_channel_open_items($viewer, $channel, ws_api_open_items_caller())));
}

/* ---------------------------------------------------------------------------
   The Files tab
   --------------------------------------------------------------------------- */

function ws_api_channel_files_list($params)
{
    ws_api_direct_reads_open();
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/api/list_order.php');
    $cursor = api_list_cursor($params, true);
    $rows = ws_channel_file_rows((int) $channel['id'], $cursor ? max(1, $cursor['i']) : 0, 301);
    $next = api_list_page_next($rows, 300, true);

    // The tab leaves out what the person deleted for themselves.
    $hidden = ws_message_hidden_ids($viewer['id'], array_map(function ($row) { return (int) $row['id']; }, $rows));
    $rows = array_values(array_filter($rows, function ($row) use ($hidden) { return !isset($hidden[(int) $row['id']]); }));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $out = ws_api_messages_present($viewer, $rows);

    api_ok_list($out, count($out), $next);
}

/* ---------------------------------------------------------------------------
   The Board tab
   --------------------------------------------------------------------------- */

/**
 * One card of the board as the API shows it. Pure.
 *
 * @param array $item a card of ws_channel_board()
 * @return array
 */
function ws_api_channel_board_card($item)
{
    $task = ((string) ($item['kind'] ?? '') === 'task');
    $progress = $task ? ($item['progress'] ?? null) : null;

    return array(
        'kind'       => (string) ($item['kind'] ?? ''),
        'title'      => (string) ($item['title'] ?? ''),
        'sub'        => (string) ($item['sub'] ?? ''),
        'message_id' => ((int) ($item['message_id'] ?? 0) > 0) ? (int) $item['message_id'] : null,
        'task_id'    => $task ? (int) $item['id'] : null,
        'number'     => $task ? (string) $item['number'] : null,
        'status'     => $task ? (string) $item['status'] : null,
        'priority'   => $task ? (string) $item['priority'] : null,
        'start_date' => ($task && ((string) ($item['start_date'] ?? '') !== '')) ? (string) $item['start_date'] : null,
        'due_date'   => ($task && ((string) ($item['due_date'] ?? '') !== '')) ? (string) $item['due_date'] : null,
        'overdue'    => $task && !empty($item['overdue']),
        'assignees'  => $task ? array_map(function ($face) {
            return array('user_id' => (int) $face['id'], 'name' => (string) $face['name']);
        }, (array) $item['assignees']) : array(),
        // The channel's own column it stands in (channel_stages.php).
        'stage_id'   => ($task && ((int) ($item['stage_id'] ?? 0) > 0)) ? (int) $item['stage_id'] : null,
        // Its place in its column, put by hand on the Board; 0 never placed
        // (board_place.php).
        'position'   => $task ? (int) ($item['board_position'] ?? 0) : 0,
        // Its labels, the team's first (labels.php), as WorkspaceTask has them.
        'labels'     => $task ? array_map('ws_api_channel_board_label', array_values((array) ($item['labels'] ?? array()))) : array(),
        // The card-sized picture the Board shows (ws_task_files.php).
        'cover'      => ($task && ((string) ($item['cover'] ?? '') !== '')) ? (string) $item['cover'] : null,
        'files_count' => $task ? (int) ($item['files_count'] ?? 0) : 0,
        'notes_count' => $task ? (int) ($item['notes_count'] ?? 0) : 0,
        // Its steps: the checklist, an item made a sub-task done while that
        // task is (ws_task_progress()).
        'checklist_done'  => is_array($progress) ? (int) $progress['done'] : 0,
        'checklist_total' => is_array($progress) ? (int) $progress['total'] : 0,
        // The fields marked "On the card" (ws_task_field_card_parts()).
        'field_line' => $task ? ws_api_task_field_line($item['field_line'] ?? array()) : array(),
        // The tasks on the board it waits for ("By status" alone).
        'blocked_by' => $task ? array_values(array_map('intval', (array) ($item['blocked_by'] ?? array()))) : array(),
        'parent'     => ($task && ((int) ($item['parent']['id'] ?? 0) > 0)) ? (int) $item['parent']['id'] : null,
        'url'        => ((string) ($item['url'] ?? '') !== '') ? (string) $item['url'] : null,
    );
}

/**
 * A card's label as WorkspaceTask carries it. Pure.
 *
 * @param array $label ws_label_present() without its position
 * @return array id, name, tone, scope, channel_id, archived
 */
function ws_api_channel_board_label($label)
{
    return array(
        'id'         => (int) $label['id'],
        'name'       => (string) $label['name'],
        'tone'       => (string) $label['tone'],
        'scope'      => (string) $label['scope'],
        'channel_id' => ((int) ($label['channel_id'] ?? 0) > 0) ? (int) $label['channel_id'] : null,
        'archived'   => !empty($label['archived']),
    );
}

/**
 * A status column's board column: its own column, or the status's where
 * the channel made none (id null); null for the other groupings. Pure.
 *
 * @param array|null $stage a ws_channel_board() column's stage
 * @return array|null id, status, tone, work_limit
 */
function ws_api_channel_board_stage($stage)
{
    if (!is_array($stage)) {
        return null;
    }

    return array(
        'id'         => ((int) ($stage['id'] ?? 0) > 0) ? (int) $stage['id'] : null,
        'status'     => (string) $stage['status'],
        'tone'       => (string) $stage['tone'],
        'work_limit' => (int) ($stage['work_limit'] ?? 0),
    );
}

/**
 * The board as the API shows it: its grouping, figures and columns of
 * cards. Pure.
 *
 * @param array $board ws_channel_board()
 * @return array
 */
function ws_api_channel_board_present($board)
{
    $columns = array();

    foreach ((array) $board['columns'] as $column) {
        $columns[] = array(
            'key'   => (string) $column['key'],
            'title' => (string) $column['title'],
            'count' => (int) ($board['counts'][$column['key']] ?? count((array) $column['items'])),
            'more'  => (int) ($column['more'] ?? 0),
            'stage' => ws_api_channel_board_stage($column['stage'] ?? null),
            'cards' => array_map('ws_api_channel_board_card', (array) $column['items']),
        );
    }

    $figures = array();

    foreach (ws_channel_board_figure_keys() as $key) {
        $figures[$key] = (int) ($board['figures'][$key] ?? 0);
    }

    return array(
        'group_by'   => (string) $board['group_by'],
        'figure'     => ((string) ($board['figure'] ?? '') !== '') ? (string) $board['figure'] : null,
        'figures'    => $figures,
        'columns'    => $columns,
        'open_tasks' => (int) ($board['counts']['tasks'] ?? 0),
        'can_post'   => !empty($board['can_post']),
    );
}

// What ws_api_channel_board_card() returns.
function ws_api_channel_board_card_schema()
{
    return array(
        'kind'       => 'string',
        'title'      => 'string',
        'sub'        => 'string',
        'message_id' => 'integer?',
        'task_id'    => 'integer?',
        'number'     => 'string?',
        'status'     => 'string?',
        'priority'   => 'string?',
        'start_date' => 'date?',
        'due_date'   => 'date?',
        'overdue'    => 'boolean',
        'assignees'  => 'WorkspacePerson[]',
        'stage_id'   => 'integer?',
        'position'   => 'integer',
        'labels'     => array(array('id' => 'integer', 'name' => 'string', 'tone' => 'string', 'scope' => 'string', 'channel_id' => 'integer?', 'archived' => 'boolean')),
        'cover'      => 'string?',
        'files_count' => 'integer',
        'notes_count' => 'integer',
        'checklist_done'  => 'integer',
        'checklist_total' => 'integer',
        'field_line' => array(ws_api_task_field_line_schema()),
        'blocked_by' => array('integer'),
        'parent'     => 'integer?',
        'url'        => 'string?',
    );
}

// What ws_api_channel_board_stage() returns.
function ws_api_channel_board_stage_schema()
{
    return array(
        'id'         => 'integer?',
        'status'     => 'string',
        'tone'       => 'string',
        'work_limit' => 'integer',
    );
}

// What ws_api_channel_board_present() returns.
function ws_api_channel_board_schema()
{
    return array(
        'group_by'   => 'string',
        'figure'     => 'string?',
        'figures'    => array('open' => 'integer', 'week' => 'integer', 'overdue' => 'integer', 'done' => 'integer'),
        'columns'    => array(array('key' => 'string', 'title' => 'string', 'count' => 'integer', 'more' => 'integer', 'stage' => 'WorkspaceChannelBoardStage?', 'cards' => 'WorkspaceChannelBoardCard[]')),
        'open_tasks' => 'integer',
        'can_post'   => 'boolean',
    );
}

function ws_api_channel_board_get($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);

    if (!ws_channel_board_available($channel)) {
        api_fail_not_found(lang('Board'));
    }

    // Only refuses here: the board makes its filter of the two itself.
    ws_api_task_field_filter(ws_task_fields((int) $channel['id']), $params);

    api_ok(ws_api_channel_board_present(ws_channel_board($viewer, $channel, array(
        'group_by'  => (string) ($params['group_by'] ?? 'status'),
        'priority'  => (string) ($params['priority'] ?? ''),
        'person'    => (int) ($params['person'] ?? 0),
        'mine'      => !empty($params['mine']),
        'q'         => (string) ($params['q'] ?? ''),
        'label'     => (int) ($params['label'] ?? 0),
        'field'     => (int) ($params['field'] ?? 0),
        'field_value' => (string) ($params['field_value'] ?? ''),
        'cancelled' => !empty($params['cancelled']),
        'done_all'  => !empty($params['done_all']),
        'figure'    => (string) ($params['figure'] ?? ''),
    ))));
}

/* ---------------------------------------------------------------------------
   The Activity tab
   --------------------------------------------------------------------------- */

/**
 * ws_channel_activity() as the route gives it: the same answer, part by
 * part. Pure.
 *
 * @param array $activity ws_channel_activity()
 * @return array
 */
function ws_api_channel_activity_present($activity)
{
    return array(
        'channel_id' => (int) $activity['channel_id'],
        'summary'    => $activity['summary'],
        'project'    => $activity['project'],
        'agents'     => $activity['agents'],
        'requests'   => $activity['requests'],
        'waiting'    => $activity['waiting'],
        'decisions'  => $activity['decisions'],
        'usage'      => $activity['usage'],
        'usage_tip'  => (string) $activity['usage_tip'],
        'repository' => $activity['repository'],
    );
}

// What ws_api_channel_activity_present() returns.
function ws_api_channel_activity_schema()
{
    $agent_ref = array(array('id' => 'integer', 'handle' => 'string', 'name' => 'string'));

    return array(
        'channel_id' => 'integer',
        'summary'    => array('working' => 'integer', 'waiting' => 'integer', 'late' => 'integer', 'idle' => 'integer', 'paused' => 'integer', 'words' => 'string'),
        'project'    => 'object?',
        'agents'     => array(array(
            'id'          => 'integer',
            'handle'      => 'string',
            'name'        => 'string',
            'kind'        => 'string',
            'avatar'      => 'string',
            'role'        => 'string',
            'role_key'    => 'string',
            'state'       => 'string',
            'state_words' => 'string',
            'usage_high'  => 'boolean',
            'active'      => 'boolean',
            'waiting'     => 'integer',
            'wake_fact'   => 'string',
            'seen'        => 'string',
            'seen_state'  => 'string',
            'seen_rest'   => 'string',
            'request'     => 'object?',
            'model'       => 'string',
            'reported_at' => 'integer?',
            'reported'    => 'string',
            'reported_ago' => 'string',
            'stale'       => 'boolean',
            'context'     => 'object?',
            'project'     => 'string?',
            'branch'      => 'string?',
        )),
        'requests'   => array('waiting' => 'integer', 'oldest_age' => 'string', 'oldest_message_id' => 'integer?', 'working' => 'integer', 'answered' => 'integer', 'failed' => 'integer'),
        'waiting'    => array('items' => array(array('kind' => 'string', 'message_id' => 'integer', 'text' => 'string', 'age' => 'string', 'created_at' => 'integer')), 'more' => 'integer'),
        'decisions'  => array('count' => 'integer', 'items' => array(array('message_id' => 'integer', 'text' => 'string'))),
        'usage'      => array(array('name' => 'string', 'label' => 'string', 'percent' => 'integer', 'resets_at' => 'integer', 'resets' => 'string', 'high' => 'boolean', 'words' => 'string', 'agents' => $agent_ref)),
        'usage_tip'  => 'string',
        'repository' => 'object?',
    );
}

function ws_api_channel_activity_get($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_activity.php');

    api_ok(ws_api_channel_activity_present(ws_channel_activity($viewer, $channel, time())));
}

/* ---------------------------------------------------------------------------
   The versions of the conversation
   --------------------------------------------------------------------------- */

/**
 * One earlier version as the API shows it. Pure but for api_time() and
 * lang().
 *
 * @param array $era ws_channel_eras() row
 * @return array
 */
function ws_api_channel_era_present($era)
{
    $title = (string) ($era['title'] ?? '');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    return array(
        'id'              => (int) $era['id'],
        'number'          => (int) $era['number'],
        'title'           => $title,
        'label'           => ($title !== '') ? $title : lang(array('string' => 'Version {var:1}', 'vars' => (int) $era['number'])),
        'messages'        => (int) $era['message_count'],
        'from'            => ((int) $era['started_at'] > 0) ? api_time($era['started_at']) : null,
        'to'              => ((int) $era['ended_at'] > 0) ? api_time($era['ended_at']) : null,
        'cleared_by'      => ws_api_person_ref((int) $era['cleared_by'], array((int) $era['cleared_by'] => array('name' => (string) ($era['cleared_by_name'] ?? '')))),
        'last_message_id' => ((int) $era['last_message_id'] > 0) ? (int) $era['last_message_id'] : null,
    );
}

// What ws_api_channel_eras_list() answers.
function ws_api_channel_eras_schema()
{
    return array(
        'eras'      => array(array(
            'id' => 'integer', 'number' => 'integer', 'title' => 'string', 'label' => 'string', 'messages' => 'integer',
            'from' => 'datetime?', 'to' => 'datetime?', 'cleared_by' => 'WorkspacePerson?', 'last_message_id' => 'integer?',
        )),
        'current'   => array('since' => 'datetime?', 'messages' => 'integer'),
        'can_clear' => 'boolean',
    );
}

function ws_api_channel_eras_list($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);
    $eras = ws_channel_eras($channel['id']);
    $names = ws_people(array_unique(array_filter(array_map(function ($era) { return (int) $era['cleared_by']; }, $eras))));

    foreach ($eras as $index => $era) {
        $eras[$index]['cleared_by_name'] = (string) ($names[(int) $era['cleared_by']]['name'] ?? '');
    }

    // The current conversation, counted as the panel's list counts it
    // (the ws_channel_eras action).
    $span = db_item("SELECT MIN(created_at) AS since, " . ws_era_written_sql() . " AS written
        FROM ws_messages WHERE channel_id = '" . (int) $channel['id'] . "' AND id > '" . ws_channel_floor($channel['id']) . "'");
    $since = is_array($span) ? (int) $span['since'] : 0;

    api_ok(array(
        'eras'      => array_map('ws_api_channel_era_present', $eras),
        'current'   => array('since' => ($since > 0) ? api_time($since) : null, 'messages' => is_array($span) ? (int) $span['written'] : 0),
        'can_clear' => ws_can_clear_channel($viewer, $channel),
    ));
}

/* ---------------------------------------------------------------------------
   The export
   --------------------------------------------------------------------------- */

// What ws_api_channel_export() answers.
function ws_api_channel_export_schema()
{
    return array(
        'channel_id' => 'integer',
        'file_name'  => 'string',
        'from'       => 'date?',
        'to'         => 'date?',
        'messages'   => 'integer',
        'markdown'   => 'string',
    );
}

function ws_api_channel_export($params)
{
    $viewer = ws_api_viewer();
    $channel = ws_api_channel_or_404($viewer, $params['id']);
    $range = ws_channel_export_range((string) ($params['from'] ?? ''), (string) ($params['to'] ?? ''));

    if (!$range['ok']) {
        // The first date alone refused names from; otherwise to, or the
        // two the wrong way round.
        api_fail_validation($range['error'], ws_channel_export_range((string) ($params['from'] ?? ''), '')['ok'] ? 'to' : 'from');
    }

    $export = ws_channel_export_collect($viewer, $channel, $range);

    if (!$export['ok']) {
        api_fail_validation($export['error']);
    }

    $now = time();
    // A discussion goes by the words of its first message.
    $name = ws_titles_as_read($viewer, array($channel), 'name')[0]['name'];
    $head = array('channel' => $name, 'range' => ws_channel_export_range_label($range), 'by' => ws_person_name((int) $viewer['id']), 'at' => $now);
    $base = (defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING : '';

    // Written in the audit log as the Export drawer writes it.
    pg_audit('export', 'ws_channel', (int) $channel['id'], array(), array(
        'format'   => 'markdown',
        'from'     => $range['from_date'],
        'to'       => $range['to_date'],
        'messages' => (int) $export['count'],
    ), (string) $channel['name']);

    api_ok(array(
        'channel_id' => (int) $channel['id'],
        'file_name'  => ws_channel_export_name($name) . '.md',
        'from'       => ($range['from_date'] !== '') ? $range['from_date'] : null,
        'to'         => ($range['to_date'] !== '') ? $range['to_date'] : null,
        'messages'   => (int) $export['count'],
        'markdown'   => ws_channel_export_markdown($head, $export['messages'], $export['decisions'], $export['files'], $export['refs'], $base),
    ));
}

/* ---------------------------------------------------------------------------
   One poll's result
   --------------------------------------------------------------------------- */

// What ws_api_poll_result_present() returns.
function ws_api_poll_result_schema()
{
    return array(
        'id'                 => 'integer',
        'message_id'         => 'integer',
        'channel_id'         => 'integer',
        'question'           => 'string',
        'state'              => 'string',
        'multiple'           => 'boolean',
        'anonymous'          => 'boolean',
        'agent_question'     => 'boolean',
        'closes_at'          => 'datetime?',
        'closed_at'          => 'datetime?',
        'withdrawn_at'       => 'datetime?',
        'voter_count'        => 'integer',
        'agent_voter_count'  => 'integer',
        'options'            => array(array(
            'id' => 'integer', 'label' => 'string', 'description' => 'string', 'count' => 'integer', 'agent_count' => 'integer', 'leading' => 'boolean',
            'recommended' => 'boolean', 'other' => 'boolean',
            'voters' => array(array('name' => 'string', 'guest' => 'boolean', 'agent' => 'boolean', 'text' => 'string')),
            'words' => array('string'),
        )),
        'result_message_id'  => 'integer?',
        'in_earlier_version' => 'boolean',
    );
}

/**
 * The state of a poll as one word: withdrawn (taken back by its asker),
 * closed, expired (its closes_at has passed and nothing closed it yet) or
 * open. Pure.
 *
 * @param array $poll ws_polls row
 * @param int   $now
 * @return string
 */
function ws_api_poll_state($poll, $now)
{
    if ((int) ($poll['withdrawn_at'] ?? 0) > 0) {
        return 'withdrawn';
    }

    if ((int) ($poll['closed_at'] ?? 0) > 0) {
        return 'closed';
    }

    if (((int) ($poll['closes_at'] ?? 0) > 0) && ((int) $poll['closes_at'] <= (int) $now)) {
        return 'expired';
    }

    return 'open';
}

/**
 * One poll's result as GET /workspace/polls/{id} gives it: the question,
 * the state and each option's count, with the voters' names only where the
 * poll is not anonymous. No user id, picture or the reader's own choice: the
 * message route gives those. Pure.
 *
 * @param array  $poll     ws_polls row
 * @param array  $map      the poll's entry of ws_polls_map()
 * @param string $question the asking message's body
 * @param bool   $in_past  the message is in an earlier version
 * @param int    $now
 * @return array
 */
function ws_api_poll_result_present($poll, $map, $question, $in_past, $now)
{
    $anonymous = ((int) ($poll['anonymous'] ?? 0) === 1);
    $options = array();

    foreach (array_values((array) ($map['options'] ?? array())) as $option) {
        $voters = array();

        // ws_polls_map() already leaves an anonymous poll's voters out; kept
        // out here too, so no later change there can name them.
        if (!$anonymous) {
            foreach ((array) ($option['voters'] ?? array()) as $voter) {
                $voters[] = array('name' => (string) ($voter['name'] ?? ''), 'guest' => !empty($voter['guest']), 'agent' => !empty($voter['agent']), 'text' => (string) ($voter['text'] ?? ''));
            }
        }

        $options[] = array(
            'id'          => (int) $option['id'],
            'label'       => (string) $option['label'],
            'description' => (string) ($option['description'] ?? ''),
            'count'       => (int) ($option['count'] ?? 0),
            'agent_count' => (int) ($option['agents'] ?? 0),
            'leading'     => !empty($option['leading']),
            'recommended' => !empty($option['recommended']),
            'other'       => !empty($option['other']),
            'voters'      => $voters,
            'words'       => array_values(array_map('strval', (array) ($option['words'] ?? array()))),
        );
    }

    return array(
        'id'                 => (int) $poll['id'],
        'message_id'         => (int) $poll['message_id'],
        'channel_id'         => (int) $poll['channel_id'],
        'question'           => (string) $question,
        'state'              => ws_api_poll_state($poll, $now),
        'multiple'           => ((int) ($poll['multiple'] ?? 0) === 1),
        'anonymous'          => $anonymous,
        'agent_question'     => !empty($poll['agent_question']),
        'closes_at'          => api_time($poll['closes_at'] ?? 0),
        'closed_at'          => api_time($poll['closed_at'] ?? 0),
        'withdrawn_at'       => api_time($poll['withdrawn_at'] ?? 0),
        'voter_count'        => (int) ($map['voters'] ?? 0),
        'agent_voter_count'  => (int) ($map['agent_voters'] ?? 0),
        'options'            => $options,
        'result_message_id'  => ((int) ($poll['result_message_id'] ?? 0) > 0) ? (int) $poll['result_message_id'] : null,
        'in_earlier_version' => (bool) $in_past,
    );
}

/**
 * GET /workspace/polls/{id}. Found as the vote finds it (its message alive,
 * its channel readable by the owner and the application's limits), but a
 * poll of an earlier version of the conversation is read as it was kept.
 *
 * @param array $params
 */
function ws_api_poll_get($params)
{
    $viewer = ws_api_viewer();
    $poll = ws_poll((int) $params['id']);
    $message = $poll ? ws_message((int) $poll['message_id']) : null;

    if (!$message || ((int) $message['deleted_at'] > 0) || !ws_can_read_channel($viewer, ws_channel($poll['channel_id']))) {
        api_fail_not_found(lang('Poll'));
    }

    ws_api_channel_or_404($viewer, $poll['channel_id']);

    $map = ws_polls_map(array((int) $poll['message_id']), $viewer);

    if (!isset($map[(int) $poll['message_id']])) {
        api_fail_not_found(lang('Poll'));
    }

    api_ok(ws_api_poll_result_present($poll, $map[(int) $poll['message_id']], (string) $message['body'], ws_poll_in_past($poll), time()));
}
