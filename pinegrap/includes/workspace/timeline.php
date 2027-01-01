<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the timeline: the decisions taken in every channel a person may
 * read, newest first, on one screen (workspace_timeline.php) and for the
 * external API (GET /workspace/decisions). Notes join them when asked for.
 *
 * A decision sits on the day it was taken: the moment its message was marked
 * as a decision, or written as one. A private channel the person is not in is
 * never read here. Staff, who may open such a channel for inspection, are told
 * how many decisions each one holds - never what they say - and opening one
 * goes through the usual inspection path, which leaves its trace in the
 * channel and in the activity log.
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
 * Decisions on one page of the screen.
 */
define('WS_TIMELINE_PAGE', 30);

/**
 * When a decision was taken, as SQL over ws_messages: the moment it was
 * marked, or when it was written for a message that was a decision from the
 * start and never carried a mark time.
 */
define('WS_TIMELINE_MOMENT', 'IF(marked_at > 0, marked_at, created_at)');

/**
 * The channels whose decisions a person may read, archived ones included,
 * keyed by id.
 *
 * @param array $viewer
 * @return array[]
 */
function ws_timeline_channels($viewer)
{
    if (!$viewer['member']) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT c.id, c.name, c.kind, c.department_id, c.contact_id, c.archived_at, m.user_id AS my_member, "
        . (ws_agent_channel_ready() ? 'c.agent_channel' : '0 AS agent_channel') . "
        FROM ws_channels c
        LEFT JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')
        ORDER BY (c.archived_at > 0), c.name") as $row) {

        $readable = ($row['kind'] === 'public')
            || ($row['my_member'] !== null)
            || ws_audit_open($row['id'], $viewer);

        // As ws_can_read_channel(), for the reader of an answer.
        if ($readable && (!isset($viewer['answers_in']) || ws_answer_draws_on($viewer['answers_in'], $row))) {
            $out[(int) $row['id']] = $row;
        }
    }

    return $out;
}

/**
 * The filters a timeline request may carry, cleaned.
 *
 * @param array $input notes, channel_id, department_id, person_id, from, to,
 *                     search, agent_channels (include | only; agent channels
 *                     are left out otherwise)
 * @return array
 */
function ws_timeline_filters($input)
{
    $input = is_array($input) ? $input : array();

    $date = function ($value) {
        $value = trim((string) $value);

        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return '';
        }

        return $value;
    };

    $filters = array(
        'notes'         => !empty($input['notes']),
        'channel_id'    => max(0, (int) ($input['channel_id'] ?? 0)),
        'department_id' => max(0, (int) ($input['department_id'] ?? 0)),
        'person_id'     => max(0, (int) ($input['person_id'] ?? 0)),
        'from'          => $date($input['from'] ?? ''),
        'to'            => $date($input['to'] ?? ''),
        'search'        => trim(mb_substr(preg_replace('/\s+/u', ' ', (string) ($input['search'] ?? '')), 0, 100)),
        'agent_channels' => ws_agent_channel_mode($input['agent_channels'] ?? ''),
    );

    // A range given the wrong way round is read the right way round.
    if (($filters['from'] !== '') && ($filters['to'] !== '') && ($filters['from'] > $filters['to'])) {
        list($filters['from'], $filters['to']) = array($filters['to'], $filters['from']);
    }

    return $filters;
}

/**
 * The ids of the channels a request looks at: the readable ones, narrowed to
 * the channel or the department asked for.
 *
 * @param array[] $channels ws_timeline_channels()
 * @param array   $filters  ws_timeline_filters()
 * @return int[]
 */
function ws_timeline_channel_ids($channels, $filters)
{
    $ids = array();

    foreach ($channels as $id => $channel) {
        if (($filters['channel_id'] > 0) && ((int) $id !== $filters['channel_id'])) {
            continue;
        }

        if (($filters['department_id'] > 0) && ((int) $channel['department_id'] !== $filters['department_id'])) {
            continue;
        }

        $ids[] = (int) $id;
    }

    return $ids;
}

/**
 * The WHERE conditions of a timeline read.
 *
 * @param int[] $channel_ids not empty
 * @param array $filters
 * @param bool  $content the person and the words asked for too; left out
 *                       where only the number of decisions may be told
 * @return string[]
 */
function ws_timeline_where($channel_ids, $filters, $content = true)
{
    $where = array(
        "channel_id IN (" . implode(',', array_map('intval', $channel_ids)) . ")",
        "kind IN ('decision'" . ($filters['notes'] ? ", 'note'" : '') . ")",
        "deleted_at = 0",
    );

    if ($filters['from'] !== '') {
        $where[] = WS_TIMELINE_MOMENT . " >= '" . (int) strtotime($filters['from'] . ' 00:00:00') . "'";
    }

    if ($filters['to'] !== '') {
        $where[] = WS_TIMELINE_MOMENT . " < '" . (int) strtotime($filters['to'] . ' 00:00:00 +1 day') . "'";
    }

    if ($content && ($filters['person_id'] > 0)) {
        $person = (int) $filters['person_id'];
        $where[] = "((marked_by = '" . $person . "'" . (ws_marks_kind_ready() ? " AND marked_by_kind = 'user'" : '') . ") OR (sender_kind = 'user' AND sender_id = '" . $person . "'))";
    }

    if ($content && ($filters['search'] !== '')) {
        $where[] = ws_search_words_sql($filters['search'], array(array('sql' => 'body', 'text' => true, 'tags' => 'message')));
    }

    return $where;
}

/**
 * One page of decisions, newest first.
 *
 * @param array         $viewer
 * @param array         $filters ws_timeline_filters()
 * @param array|null    $cursor  array('v' => moment, 'i' => id) of the last row handed out
 * @param int           $limit
 * @param callable|null $channel_filter keeps a channel when it returns true
 * @return array rows (ws_messages rows with tl_at), next (a cursor or null),
 *               channels (readable, keyed by id), counts (decisions per
 *               channel for the whole filter; first page only),
 *               agent_channels (how many readable agent channels there are,
 *               whatever the filter)
 */
function ws_timeline($viewer, $filters, $cursor = null, $limit = WS_TIMELINE_PAGE, $channel_filter = null)
{
    $channels = ws_timeline_channels($viewer);

    if ($channel_filter !== null) {
        $channels = array_filter($channels, $channel_filter);
    }

    // An agent channel's decisions stay apart unless asked for or named.
    $agents = count(array_filter($channels, 'ws_agent_channel_is'));
    $channels = ws_agent_channel_filter($channels, $filters['agent_channels'] ?? '', $filters['channel_id']);

    $result = array('rows' => array(), 'next' => null, 'channels' => $channels, 'counts' => array(), 'agent_channels' => $agents);
    $ids = ws_timeline_channel_ids($channels, $filters);

    if (empty($ids)) {
        return $result;
    }

    $where = ws_timeline_where($ids, $filters);

    if ($cursor === null) {
        foreach ((array) db_items("SELECT channel_id, COUNT(*) AS n FROM ws_messages
            WHERE " . implode(' AND ', $where) . "
            GROUP BY channel_id") as $row) {
            $result['counts'][(int) $row['channel_id']] = (int) $row['n'];
        }
    } else {
        $where[] = "(" . WS_TIMELINE_MOMENT . " < '" . (int) $cursor['v'] . "' OR (" . WS_TIMELINE_MOMENT . " = '" . (int) $cursor['v'] . "' AND id < '" . (int) $cursor['i'] . "'))";
    }

    $limit = max(1, min(200, (int) $limit));

    $rows = array();
    $scoped = ($filters['search'] !== '');

    // Found by the stored words; the ones the reader's answer holds too are
    // kept, and the reading goes on until the page is full.
    for ($after = ''; ; ) {
        $read = (array) db_items("SELECT *, " . WS_TIMELINE_MOMENT . " AS tl_at FROM ws_messages
            WHERE " . implode(' AND ', $where) . $after . "
            ORDER BY tl_at DESC, id DESC
            LIMIT " . ($limit + 1));

        $given = $scoped ? ws_rows_as_read($viewer, $read) : $read;

        foreach ($read as $index => $row) {
            if (count($rows) > $limit) {
                break;
            }

            if (($given[$index]['body'] === $row['body']) || ws_change_scoped_found($viewer, $row, $given[$index], $filters['search'])) {
                $rows[] = $row;
            } elseif (!empty($result['counts'][(int) $row['channel_id']])) {
                $result['counts'][(int) $row['channel_id']]--;
            }
        }

        if (!$scoped || (count($read) <= $limit) || (count($rows) > $limit)) {
            break;
        }

        $last = end($read);
        $after = " AND (" . WS_TIMELINE_MOMENT . " < '" . (int) $last['tl_at'] . "' OR (" . WS_TIMELINE_MOMENT . " = '" . (int) $last['tl_at'] . "' AND id < '" . (int) $last['id'] . "'))";
    }

    if (count($rows) > $limit) {
        array_pop($rows);
        $last = $rows[count($rows) - 1];
        $result['next'] = array('v' => (int) $last['tl_at'], 'i' => (int) $last['id']);
    }

    $result['rows'] = $rows;
    $result['counts'] = array_filter($result['counts']);

    return $result;
}

/**
 * The private channels a staff member is not in and has not opened, with how
 * many decisions each holds under the filter. Only the channel, the department
 * and the dates narrow the count: the person and the words asked for would
 * tell what those decisions are about.
 *
 * @param array $viewer
 * @param array $filters
 * @return array[] id, name, owner, count, archived
 */
function ws_timeline_hidden($viewer, $filters)
{
    if (($viewer['role'] >= 3) || !$viewer['member'] || ($filters['channel_id'] > 0)) {
        return array();
    }

    $channels = array();

    foreach ((array) db_items("SELECT c.id, c.name, c.department_id, c.owner_user_id, c.archived_at, "
        . (ws_agent_channel_ready() ? 'c.agent_channel' : '0 AS agent_channel') . "
        FROM ws_channels c
        LEFT JOIN ws_channel_members me ON me.channel_id = c.id AND me.user_id = '" . (int) $viewer['id'] . "'
        WHERE c.kind = 'private' AND me.user_id IS NULL
        ORDER BY c.name") as $row) {

        if (ws_audit_open($row['id'], $viewer)) {
            continue;
        }

        if (($filters['department_id'] > 0) && ((int) $row['department_id'] !== $filters['department_id'])) {
            continue;
        }

        $channels[(int) $row['id']] = $row;
    }

    $channels = ws_agent_channel_filter($channels, $filters['agent_channels'] ?? '');

    if (empty($channels)) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT channel_id, COUNT(*) AS n FROM ws_messages
        WHERE " . implode(' AND ', ws_timeline_where(array_keys($channels), $filters, false)) . "
        GROUP BY channel_id") as $row) {

        $channel = $channels[(int) $row['channel_id']];

        $out[] = array(
            'id'       => (int) $channel['id'],
            'name'     => (string) $channel['name'],
            'owner'    => ws_person_name($channel['owner_user_id']),
            'count'    => (int) $row['n'],
            'archived' => ((int) $channel['archived_at'] > 0),
            'locked'   => ws_channel_has_staff($channel['id']),
        );
    }

    return pg_geo_sort_by_label($out, 'name');
}

/**
 * The record changes an assistant or an application proposed that became
 * these decisions, by the decision's message id. The change of a scheduled
 * action was proposed by nobody (change_said_line.php).
 *
 * @param int[] $message_ids
 * @return array[] id => type, type_label, action, record_id, agent (ai or
 *                 claude, for the screen's icon), agent_key (the agent GET
 *                 /workspace/changes lists the change under), proposer (the
 *                 application's name, '' for an assistant)
 */
function ws_timeline_claude_changes($message_ids)
{
    $message_ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if (empty($message_ids) || !function_exists('ws_changes_ready') || !ws_changes_ready()) {
        return array();
    }

    $types = ws_change_types();
    $out = array();

    // Which assistant proposed it (ai.php), when the requests say, and the
    // MCP server whose agent did (mcp.php).
    $agent = (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready());
    $server = $agent && function_exists('ws_mcp_ready') && ws_mcp_ready();

    foreach ((array) db_items("SELECT c.decision_message_id, c.message_id, c.channel_id, c.record_type, c.action, c.record_id,
            IF(c.record_type IN ('" . implode("','", ws_change_decision_kinds_alone()) . "'), c.fields, '') AS fields" . ($agent ? ", r.agent" : '') . ($server ? ", r.mcp_server_id" : '') . " FROM ws_ai_changes c
        " . ($agent ? "LEFT JOIN ws_ai_requests r ON r.id = c.request_id" : '') . "
        WHERE c.decision_message_id IN (" . implode(',', $message_ids) . ") AND c.status = 'applied'
            AND (c.request_id > 0 OR c.message_id > 0)") as $row) {

        $out[(int) $row['decision_message_id']] = array(
            'type'       => (string) $row['record_type'],
            'type_label' => (string) ($types[$row['record_type']]['label'] ?? $row['record_type']),
            'action'     => (string) ($row['action'] ?? 'update'),
            'record_id'  => (((int) $row['record_id'] > 0) && ws_change_decision_number_told($row['record_type'], (int) $row['record_id'], (int) $row['channel_id'], array_column((array) json_decode((string) $row['fields'], true), 'to', 'name'))) ? (int) $row['record_id'] : null,
            'agent'      => ((string) ($row['agent'] ?? '') === 'ai') ? 'ai' : 'claude',
            'agent_key'  => function_exists('ws_change_agent_key') ? ws_change_agent_key((string) ($row['agent'] ?? '')) : 'claude',
            // An application's proposal (proposals.php) is named by the
            // application, an MCP server's agent by its alias, a model
            // assistant by its name.
            'proposer'   => ws_change_model_name((string) ($row['agent'] ?? ''), (int) $row['message_id']) ?: ws_timeline_proposer_name(ws_timeline_proposer_key((string) ($row['agent'] ?? ''), (int) ($row['mcp_server_id'] ?? 0))),
        );
    }

    return $out;
}

/**
 * The key of the agent a decision's change is named by, '' for Claude and
 * Pinegrap AI, whose own words the screen has: an MCP server's agent by its
 * server (mcp:<id>, or mcp when the request kept none), an application or an
 * OAuth client by its own key. Pure.
 *
 * @param string $agent         ws_ai_requests.agent
 * @param int    $mcp_server_id ws_ai_requests.mcp_server_id
 * @return string
 */
function ws_timeline_proposer_key($agent, $mcp_server_id)
{
    $agent = (string) $agent;

    if ($agent === 'mcp') {
        return ((int) $mcp_server_id > 0) ? 'mcp:' . (int) $mcp_server_id : 'mcp';
    }

    return in_array($agent, array('', 'claude', 'ai'), true) ? '' : $agent;
}

/**
 * The name a proposer key is shown with on the timeline, '' for none.
 *
 * @param string $key ws_timeline_proposer_key()
 * @return string
 */
function ws_timeline_proposer_name($key)
{
    $key = (string) $key;

    if ($key === '') {
        return '';
    }

    if ($key === 'mcp') {
        return lang('MCP server');
    }

    if (function_exists('ws_assistant_name')) {
        return (string) ws_assistant_name($key);
    }

    return function_exists('ws_proposal_name') ? (string) ws_proposal_name($key) : '';
}

/**
 * A day as the timeline heads it: "Today", "Yesterday", "22 September,
 * Tuesday", with the year once it is not this year's.
 *
 * @param string $date Y-m-d
 * @return string
 */
function ws_timeline_day_label($date)
{
    $time = strtotime($date . ' 12:00:00');

    if ($time === false) {
        return '';
    }

    if ($date === date('Y-m-d')) {
        return lang('Today');
    }

    if ($date === date('Y-m-d', strtotime('-1 day'))) {
        return lang('Yesterday');
    }

    return ws_written_day_label($time, date('Y', $time) !== date('Y'));
}

/**
 * The decisions as the screen draws them. Checklists are drawn as they stand,
 * without their boxes to tick: ticking belongs to the conversation.
 *
 * @param array   $viewer
 * @param array[] $rows     ws_timeline() rows
 * @param array[] $channels ws_timeline() channels
 * @return array[]
 */
function ws_timeline_items($viewer, $rows, $channels)
{
    $tokens = array();
    $people_ids = array();
    $ids = array();

    foreach ($rows as $row) {
        $tokens = array_merge($tokens, ws_tokens($row['body']));
        $ids[] = (int) $row['id'];

        if ($row['sender_kind'] === 'user') {
            $people_ids[] = (int) $row['sender_id'];
        }

        if (((int) $row['marked_by'] > 0) && !ws_mark_by_app($row)) {
            $people_ids[] = (int) $row['marked_by'];
        }
    }

    $refs = ws_refs_resolve($viewer, $tokens);
    $people = ws_people(array_unique($people_ids));
    $checks = ws_checks_map($ids);
    $claude = ws_timeline_claude_changes($ids);
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php';
    $out = array();

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $channel = $channels[(int) $row['channel_id']] ?? null;
        $at = (int) $row['tl_at'];
        $day = date('Y-m-d', $at);
        $sender = null;

        if ($row['sender_kind'] === 'user') {
            $sender = $people[(int) $row['sender_id']] ?? null;
        } elseif ($row['sender_kind'] === 'app') {
            $sender = ws_app_sender((int) $row['sender_id'], (int) $row['created_at']);
        }

        $marked_by = (int) $row['marked_by'];
        $file = null;

        if ((int) $row['file_id'] > 0) {
            $stored = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $row['file_id'] . "'");

            if ($stored !== '') {
                $file = array(
                    'name'  => (string) $row['file_name'],
                    'url'   => PATH . encode_url_path($stored),
                    'image' => (ws_file_kind($row['file_name']) === 'image'),
                );
            }
        }

        $out[] = array(
            'id'        => $id,
            'kind'      => (string) $row['kind'],
            'html'      => ws_render_body($row['body'], $refs, $checks[$id] ?? array(), false),
            'file'      => $file,
            'sender'    => $sender,
            // Who took it as a decision, when that was not the writer.
            'marked_by' => (($marked_by > 0) && !(($row['sender_kind'] === (ws_mark_by_app($row) ? 'app' : 'user')) && ((int) $row['sender_id'] === $marked_by)))
                ? ws_mark_by_name($row, $people)
                : '',
            'locked'    => !empty($row['locked']),
            'edited'    => ((int) $row['edited_at'] > 0),
            'day'       => $day,
            'day_label' => ws_timeline_day_label($day),
            'time'      => date('H:i', $at),
            'timestamp' => $at,
            'channel'   => array(
                'id'       => (int) $row['channel_id'],
                'name'     => (string) ($channel['name'] ?? ''),
                'private'  => (($channel['kind'] ?? '') === 'private'),
                'archived' => ((int) ($channel['archived_at'] ?? 0) > 0),
            ),
            'claude'    => $claude[$id] ?? null,
            'url'       => $base . '?channel=' . (int) $row['channel_id'] . '&message=' . $id,
        );
    }

    return $out;
}

/**
 * The people who wrote or marked a decision or a note in these channels and
 * are in the team no more, for the Person filter: the team's own list holds
 * only those who are in it. A deleted account has no name to be picked by
 * and is left out.
 *
 * @param int[] $channel_ids channels the reader may read
 * @return array[] id, name
 */
function ws_timeline_left_people($channel_ids)
{
    $channel_ids = array_filter(array_map('intval', (array) $channel_ids));

    if (empty($channel_ids)) {
        return array();
    }

    $from = " FROM ws_messages WHERE channel_id IN (" . implode(',', $channel_ids) . ") AND kind IN ('decision', 'note') AND deleted_at = 0";
    $ids = array_merge(
        (array) db_values("SELECT DISTINCT sender_id" . $from . " AND sender_kind = 'user'"),
        (array) db_values("SELECT DISTINCT marked_by" . $from . " AND marked_by > 0" . (ws_marks_kind_ready() ? " AND marked_by_kind = 'user'" : ''))
    );
    $left = array_diff(array_unique(array_map('intval', $ids)), array_map('intval', array_column(ws_team_members(), 'id')));
    $out = array();

    foreach (ws_people($left) as $person) {
        if (empty($person['gone'])) {
            $out[] = array('id' => (int) $person['id'], 'name' => (string) $person['name']);
        }
    }

    return pg_geo_sort_by_label($out, 'name');
}

/**
 * The screen's answer for one request: a page of decisions, and on the first
 * page the channels, the counts and the private channels left out.
 *
 * @param array $viewer
 * @param array $request filters and cursor ("moment.id" of the last row shown)
 * @return array
 */
function ws_timeline_page($viewer, $request)
{
    $filters = ws_timeline_filters($request);
    $cursor = null;

    if (preg_match('/^([0-9]{1,12})\.([0-9]{1,12})$/', (string) ($request['cursor'] ?? ''), $parts)) {
        $cursor = array('v' => (int) $parts[1], 'i' => (int) $parts[2]);
    }

    $result = ws_timeline($viewer, $filters, $cursor);

    $page = array(
        'items' => ws_timeline_items($viewer, $result['rows'], $result['channels']),
        'next'  => ($result['next'] !== null) ? ($result['next']['v'] . '.' . $result['next']['i']) : '',
    );

    if ($cursor === null) {
        $channels = array();

        foreach ($result['channels'] as $id => $channel) {
            $channels[] = array(
                'id'       => (int) $id,
                'name'     => (string) $channel['name'],
                'private'  => ($channel['kind'] === 'private'),
                'archived' => ((int) $channel['archived_at'] > 0),
                'count'    => (int) ($result['counts'][$id] ?? 0),
            );
        }

        $page['channels'] = $channels;
        $page['total'] = array_sum($result['counts']);
        $page['hidden'] = ws_timeline_hidden($viewer, $filters);
        $page['agent_channels'] = (int) $result['agent_channels'];
        $page['left_people'] = ws_timeline_left_people(array_keys($result['channels']));
    }

    return $page;
}

/**
 * The texts of the timeline screen.
 *
 * @return array key => text
 */
function ws_timeline_js_strings()
{
    return array(
        'tl_all_channels'   => lang('All channels'),
        'tl_archived_group' => lang('Archived channels'),
        'tl_from'           => lang('Start date'),
        'tl_to'             => lang('End date'),
        'tl_channel'        => lang('Channel'),
        'tl_dates'          => lang('Date range'),
        'tl_none_title'     => lang('No decisions yet'),
        'tl_notes'          => lang('Notes too'),
        'tl_agents'         => lang('Agent channels'),
        'tl_agents_help'    => lang('Only the decisions of agent channels; they are left out of the list otherwise.'),
        'tl_search'         => lang('Search the decisions'),
        'tl_left_group'     => lang('No longer in the team'),
        'tl_empty'          => lang('No decision matches these filters.'),
        'tl_empty_all'      => lang('No decision has been taken yet. A message marked as a decision in a channel shows here.'),
        'tl_more'           => lang('Older decisions'),
        'tl_total'          => ws_js_template('{var:1} decision(s)', 1),
        'tl_total_notes'    => ws_js_template('{var:1} decision(s) and note(s)', 1),
        'tl_by_channel'     => lang('By channel'),
        'tl_marked_by'      => ws_js_template('Marked by {var:1}', 1),
        'tl_claude'         => lang('On Claude\'s proposal'),
        'tl_proposal'       => ws_js_template('On {var:1}\'s proposal', 1),
        'tl_archived'       => lang('Archived channel'),
        'tl_private'        => lang('Private channel'),
        'tl_hidden'         => ws_js_template('{var:1} private channel(s) you are not in hold {var:2} decision(s). What they say is not shown here.', 2),
        'tl_hidden_row'     => ws_js_template('{var:1} decision(s) · owner {var:2}', 2),
        'tl_hidden_help'    => lang('Opening one for inspection leaves a line in the channel and in the activity log; its decisions then join this list for as long as you are signed in.'),
        'tl_clear'          => lang('Clear filters'),
    );
}
