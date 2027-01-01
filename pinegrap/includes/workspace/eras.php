<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - clearing a channel's conversation. Staff inside a channel start
 * its conversation again; what was written before is not deleted but kept as
 * an earlier version, which the channel's settings list and anybody who reads
 * the channel can open, as it was: nothing in it is changed any more.
 *
 * The messages stay where they are. A channel's messages whose id is at or
 * below ws_channels.era_floor are before its current conversation, and
 * ws_channel_eras keeps where each earlier version begins and ends (message
 * ids only grow, so a version is a range of them). Links, search results and
 * quoted replies that point at an earlier message open its version.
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
 * Has the database the versions of a conversation (2026.4.5, 5.83)?
 *
 * @return bool
 */
function ws_eras_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('ws_channels', 'era_floor')
            && waf_table_has_column('ws_channel_eras', 'last_message_id');
    }

    return $ready;
}

/**
 * The last message before the channel's current conversation (0: it was
 * never cleared). Read once per request and channel; ws_channel_floor_forget()
 * after a clear.
 *
 * @param int $channel_id
 * @return int
 */
function ws_channel_floor($channel_id, $forget = false)
{
    static $cache = array();

    if ($forget) {
        $cache = array();
        return 0;
    }

    if (!ws_eras_ready()) {
        return 0;
    }

    $channel_id = (int) $channel_id;
    $ahead = ws_row_ahead('channel_floor', $channel_id);

    if ($ahead !== false) {
        return (int) $ahead;
    }

    if (!isset($cache[$channel_id])) {
        $cache[$channel_id] = (int) db_value("SELECT era_floor FROM ws_channels WHERE id = '" . $channel_id . "'");
    }

    return $cache[$channel_id];
}

function ws_channel_floor_forget()
{
    ws_channel_floor(0, true);
}

/**
 * The join that keeps a query to what stands in its channel's conversation
 * now: what was asked before a clear is kept, takes no answer and is counted
 * nowhere as waiting. For a query with ws_messages as m, or with the columns
 * that name the channel and the message; '' on a database without the
 * versions.
 *
 * @param string $channel_column
 * @param string $message_column
 * @return string SQL
 */
function ws_live_messages_join_sql($channel_column = 'm.channel_id', $message_column = 'm.id')
{
    return ws_eras_ready() ? 'INNER JOIN ws_channels live ON live.id = ' . $channel_column . ' AND ' . $message_column . ' > live.era_floor' : '';
}

/**
 * Is the message in an earlier version of its channel's conversation?
 *
 * @param array|null $message
 * @return bool
 */
function ws_message_in_past($message)
{
    return is_array($message) && ((int) $message['id'] <= ws_channel_floor($message['channel_id']));
}

/**
 * Is a message of a person's talk with an assistant before its last New
 * conversation? Nothing of it is told or opened to an assistant, by its id
 * neither. An ordinary channel's earlier version is read as before.
 *
 * @param array|null $message ws_messages row
 * @param array|null $channel its channel (ws_talk_whole() for a request asked in it)
 * @return bool
 */
function ws_talk_message_put_away($message, $channel)
{
    if (!is_array($channel) || !ws_channel_is_assistant_talk($channel) || !ws_message_in_past($message)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');

    // Not a line of the conversation the talk goes on from.
    return !ws_talk_holds($channel, (int) $message['id']);
}

/**
 * Is the message with this id in an earlier version of its channel's
 * conversation? False for a message that is gone.
 *
 * @param int $message_id
 * @return bool
 */
function ws_message_kept($message_id)
{
    return ((int) $message_id > 0) && ws_eras_ready() && ws_message_in_past(ws_message((int) $message_id));
}

/**
 * Is an agent request's asking message in an earlier version of its
 * conversation? Such a request cannot be answered and leaves no mark.
 *
 * @param array $row ws_ai_requests: message_id
 * @return bool
 */
function ws_agent_request_in_past($row)
{
    return ws_message_kept((int) ($row['message_id'] ?? 0));
}

/**
 * Why a request is closed when its conversation is cleared, kept as its
 * error and drawn under it.
 *
 * @return string
 */
function ws_agent_request_cleared_reason()
{
    return lang('The conversation was cleared, so the request was cancelled.');
}

/**
 * Cancels one open agent request with the reason it is told, and lets a
 * flow's agent box waiting on it go on. Nothing else is touched: a caller
 * takes an agent's mark off where the message may be marked.
 *
 * @param int    $request_id
 * @param string $reason a sentence through lang()
 * @param bool   $ended  a decision ended it; false for one nobody took up in
 *                       time, which keeps no closing time, as an app agent's
 *                       expired request, and which a flow's box may ask again
 * @return bool whether it was open and is now cancelled
 */
function ws_agent_request_cancel($request_id, $reason, $ended = true)
{
    db("UPDATE ws_ai_requests SET status = 'cancelled', error = '" . e(mb_substr((string) $reason, 0, 250)) . "', ai_state = NULL, answered_at = '" . ($ended ? time() : 0) . "'
        WHERE id = '" . (int) $request_id . "' AND status IN ('queued', 'sent', 'running')");

    if ((int) mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    if (function_exists('ws_step_agent_request_closed')) {
        ws_step_agent_request_closed((int) $request_id);
    }

    return true;
}

/**
 * Cancels one open agent request whose message went into an earlier version
 * of the conversation. The message is kept as it was: no mark is taken off
 * and it is not touched. A flow's agent box waiting on it goes on.
 *
 * @param int $request_id
 * @return bool whether it was open and is now cancelled
 */
function ws_agent_request_freeze($request_id)
{
    return ws_agent_request_cancel($request_id, ws_agent_request_cleared_reason());
}

/**
 * Cancels the channel's open agent requests (Claude, Pinegrap AI, a model
 * assistant, an application or MCP agent) asked by a message that a clear
 * has just put into an earlier version: no agent is left with a request it
 * could not answer, nor leaves its marks on the kept message.
 *
 * @param int $channel_id
 * @param int $last_id the new floor
 * @return int how many were cancelled
 */
function ws_agent_requests_freeze($channel_id, $last_id)
{
    if (!function_exists('ws_ai_schema_ready') || !ws_ai_schema_ready()) {
        return 0;
    }

    $ids = (array) db_values("SELECT id FROM ws_ai_requests
        WHERE channel_id = '" . (int) $channel_id . "' AND message_id > 0 AND message_id <= '" . (int) $last_id . "'
            AND status IN ('queued', 'sent', 'running')");
    $count = 0;

    foreach ($ids as $id) {
        $count += ws_agent_request_freeze((int) $id) ? 1 : 0;
    }

    return $count;
}

/**
 * May this person clear the channel's conversation? Staff inside it, as for
 * making it public or private (ws_can_change_channel_kind()).
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_can_clear_channel($viewer, $channel)
{
    // A talk with an assistant is cleared by its person (New conversation).
    if (ws_channel_is_assistant_talk($channel)) {
        return ws_eras_ready() && ws_can_post_channel($viewer, $channel);
    }

    return ws_eras_ready() && ws_can_change_channel_kind($viewer, $channel);
}

/**
 * The earlier versions of a channel's conversation, the newest first.
 *
 * @param int $channel_id
 * @return array[]
 */
function ws_channel_eras($channel_id)
{
    if (!ws_eras_ready()) {
        return array();
    }

    return (array) db_items("SELECT * FROM ws_channel_eras WHERE channel_id = '" . (int) $channel_id . "' ORDER BY number DESC");
}

/**
 * @param int $channel_id
 * @param int $era_id
 * @return array|null
 */
function ws_channel_era($channel_id, $era_id)
{
    if (!ws_eras_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_channel_eras WHERE id = '" . (int) $era_id . "' AND channel_id = '" . (int) $channel_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The earlier version a message of the channel is in.
 *
 * @param int $channel_id
 * @param int $message_id
 * @return array|null
 */
function ws_channel_era_of($channel_id, $message_id)
{
    if (!ws_eras_ready() || ((int) $message_id > ws_channel_floor($channel_id))) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_channel_eras
        WHERE channel_id = '" . (int) $channel_id . "' AND last_message_id >= '" . (int) $message_id . "'
        ORDER BY number ASC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The first message a version may hold: the one after where the version
 * before it ended.
 *
 * @param array $era
 * @return int
 */
function ws_era_start_id($era)
{
    return (int) db_value("SELECT COALESCE(MAX(last_message_id), 0) FROM ws_channel_eras
        WHERE channel_id = '" . (int) $era['channel_id'] . "' AND number < '" . (int) $era['number'] . "'") + 1;
}

/**
 * A page of an earlier version, oldest first: the end of it, or the page
 * before a message of it.
 *
 * @param array $era
 * @param int   $before_id
 * @param int   $limit
 * @return array[]
 */
function ws_messages_era_page($era, $before_id = 0, $limit = 50)
{
    $top = ((int) $before_id > 0) ? min((int) $before_id - 1, (int) $era['last_message_id']) : (int) $era['last_message_id'];

    $rows = (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $era['channel_id'] . "'
        AND id >= '" . ws_era_start_id($era) . "' AND id <= '" . $top . "'
        ORDER BY id DESC
        LIMIT " . max(1, min(200, (int) $limit)));

    // A group of files the page's edge cut is read whole (ws_file_groups.php).
    return ws_file_group_whole(array_reverse($rows), ws_era_start_id($era) - 1);
}

/**
 * The messages of an earlier version around one of them.
 *
 * @param array $era
 * @param int   $message_id
 * @return array[]
 */
function ws_messages_era_around($era, $message_id)
{
    $start = ws_era_start_id($era);

    $before = (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $era['channel_id'] . "' AND id >= '" . $start . "' AND id <= '" . (int) $message_id . "'
        ORDER BY id DESC LIMIT 30");

    $after = (array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $era['channel_id'] . "' AND id > '" . (int) $message_id . "' AND id <= '" . (int) $era['last_message_id'] . "'
        ORDER BY id ASC LIMIT 30");

    return ws_file_group_whole(array_merge(array_reverse($before), $after), $start - 1);
}

/**
 * A page of an earlier version after one of its messages, oldest first.
 *
 * @param array $era
 * @param int   $after_id
 * @param int   $limit
 * @return array[]
 */
function ws_messages_era_after($era, $after_id, $limit = 50)
{
    $after = max((int) $after_id, ws_era_start_id($era) - 1);

    return ws_file_group_whole((array) db_items("SELECT * FROM ws_messages
        WHERE channel_id = '" . (int) $era['channel_id'] . "'
        AND id > '" . $after . "' AND id <= '" . (int) $era['last_message_id'] . "'
        ORDER BY id ASC
        LIMIT " . max(1, min(200, (int) $limit))), $after);
}

/**
 * Are there messages of the version after this one?
 *
 * @param array $era
 * @param int   $last_id the last message shown
 * @return bool
 */
function ws_era_has_newer($era, $last_id)
{
    return (int) $last_id < (int) $era['last_message_id'] && ((int) db_value("SELECT id FROM ws_messages
        WHERE channel_id = '" . (int) $era['channel_id'] . "' AND id > '" . (int) $last_id . "' AND id <= '" . (int) $era['last_message_id'] . "'
        ORDER BY id ASC LIMIT 1") > 0);
}

/**
 * Are there messages of the version before this one?
 *
 * @param array $era
 * @param int   $first_id the first message shown
 * @return bool
 */
function ws_era_has_more($era, $first_id)
{
    return (int) db_value("SELECT COUNT(*) FROM ws_messages
        WHERE channel_id = '" . (int) $era['channel_id'] . "' AND id >= '" . ws_era_start_id($era) . "' AND id < '" . (int) $first_id . "'") > 0;
}

/**
 * A version for the screen.
 *
 * @param array $era
 * @return array
 */
function ws_era_present($era)
{
    $from = (int) $era['started_at'];
    $to = (int) $era['ended_at'];
    $format = function ($time) {
        return ($time > 0) ? trim(strip_tags(get_absolute_time(array('timestamp' => $time, 'type' => 'date', 'size' => 'short')))) : '';
    };

    return array(
        'id'         => (int) $era['id'],
        'number'     => (int) $era['number'],
        'title'      => (string) $era['title'],
        'label'      => ((string) $era['title'] !== '') ? (string) $era['title'] : lang(array('string' => 'Version {var:1}', 'vars' => (int) $era['number'])),
        'count'      => (int) $era['message_count'],
        'from'       => $from,
        'to'         => $to,
        'from_text'  => $format($from),
        'to_text'    => $format($to),
        'cleared_by' => ws_person_name($era['cleared_by']),
        'last_id'    => (int) $era['last_message_id'],
    );
}

/**
 * The SQL sum of the messages written in a span of a channel's conversation,
 * as the conversation shows them: not deleted, no line of the system, and
 * files sent together once, by their group's head.
 *
 * @param string|null $grouped the group condition (ws_file_group_counted_sql());
 *                             null reads it from the schema
 * @return string
 */
function ws_era_written_sql($grouped = null)
{
    $grouped = ($grouped === null) ? ws_file_group_counted_sql() : (string) $grouped;

    return "SUM(deleted_at = 0 AND sender_kind <> 'system'" . $grouped . ")";
}

/**
 * What clearing the channel would keep as a version: the current
 * conversation's first and last message ids, when it began and how many
 * messages were written in it. Null when nothing has been written since it
 * began, so there is nothing to clear.
 *
 * @param int $channel_id
 * @return array|null first_id, last_id, started_at, written
 */
function ws_channel_clear_span($channel_id)
{
    $channel_id = (int) $channel_id;
    $floor = ws_channel_floor($channel_id);
    $span = db_item("SELECT MIN(id) AS first_id, MAX(id) AS last_id, MIN(created_at) AS started_at, " . ws_era_written_sql() . " AS written
        FROM ws_messages WHERE channel_id = '" . $channel_id . "' AND id > '" . $floor . "'");

    if (!is_array($span) || ((int) $span['last_id'] <= $floor) || ((int) $span['written'] === 0)) {
        return null;
    }

    return $span;
}

/**
 * The refusal when there is nothing to clear.
 *
 * @return string
 */
function ws_channel_clear_nothing()
{
    return lang('There is nothing to clear: nothing has been written since the conversation began.');
}

/**
 * What is still open in a channel and closes when its conversation is
 * cleared: approval requests, polls and questions of agents, those an
 * earlier clear had left open among them, and the read receipts of the
 * conversation of now somebody has not given yet. Counted by query, never
 * message by message.
 *
 * @param int $channel_id
 * @return array approvals, polls, questions, receipts: how many of each
 */
function ws_channel_clear_open($channel_id)
{
    $channel_id = (int) $channel_id;
    $open = array('approvals' => 0, 'polls' => 0, 'questions' => 0, 'receipts' => 0);

    if (function_exists('ws_approvals_ready') && ws_approvals_ready()) {
        $open['approvals'] = (int) db_value("SELECT COUNT(*) FROM ws_approvals WHERE channel_id = '" . $channel_id . "' AND closed_at = 0");
    }

    if (function_exists('ws_interact_ready') && ws_interact_ready()) {
        $polls = "SELECT COUNT(*) FROM ws_polls WHERE channel_id = '" . $channel_id . "' AND closed_at = 0" . (ws_poll_again_ready() ? ' AND withdrawn_at = 0' : '');
        $asked = ws_agent_question_ready();
        $open['polls'] = (int) db_value($polls . ($asked ? ' AND agent_question = 0' : ''));
        $open['questions'] = $asked ? (int) db_value($polls . ' AND agent_question = 1') : 0;
    }

    $team = (function_exists('ws_acks_ready') && ws_acks_ready()) ? array_map('intval', ws_team_ids()) : array();

    if (!empty($team)) {
        $open['receipts'] = (int) db_value("SELECT COUNT(*) FROM ws_ack_requests r
            INNER JOIN ws_messages m ON m.id = r.message_id AND m.channel_id = '" . $channel_id . "' AND m.deleted_at = 0
            WHERE r.message_id > '" . (int) ws_channel_floor($channel_id) . "'
                AND EXISTS (SELECT 1 FROM ws_channel_members cm
                    WHERE cm.channel_id = m.channel_id AND cm.user_id IN (" . implode(',', $team) . ")
                        AND NOT EXISTS (SELECT 1 FROM ws_acks a WHERE a.message_id = r.message_id AND a.user_id = cm.user_id)
                        AND NOT (m.sender_kind = 'user' AND m.sender_id = cm.user_id))");
    }

    return $open;
}

/**
 * What the question before a clear says about them, in the reader's
 * language. Pure.
 *
 * @param array $open ws_channel_clear_open()
 * @return string '' when nothing is open
 */
function ws_channel_clear_closes_text($open)
{
    $parts = array();
    $suffix = function ($count) {
        return ((int) $count === 1) ? '' : 's';
    };

    if ($open['approvals'] > 0) {
        $parts[] = lang(array('string' => '{var:1} approval request{suffix:1}', 'vars' => $open['approvals'], 'suffix' => $suffix($open['approvals'])));
    }

    if ($open['polls'] > 0) {
        $parts[] = lang(array('string' => '{var:1} poll{suffix:1}', 'vars' => $open['polls'], 'suffix' => $suffix($open['polls'])));
    }

    if ($open['questions'] > 0) {
        $parts[] = lang(array('string' => '{var:1} question{suffix:1} from an agent', 'vars' => $open['questions'], 'suffix' => $suffix($open['questions'])));
    }

    if ($open['receipts'] > 0) {
        $parts[] = lang(array('string' => '{var:1} read receipt{suffix:1}', 'vars' => $open['receipts'], 'suffix' => $suffix($open['receipts'])));
    }

    if (empty($parts)) {
        return '';
    }

    $total = array_sum($open);

    return lang(array(
        'string' => 'This also closes {var:1} open request{suffix:1}: {var:2}.',
        'vars'   => array($total, implode(', ', $parts)),
        'suffix' => $suffix($total),
    ));
}

/**
 * The most approval requests one clear closes itself: each tells its people
 * and wakes the flow waiting for it. The rest are closed by the channel's
 * next readings and the scheduled run (ws_cleared_approvals_close()).
 */
if (!defined('WS_CLEAR_APPROVALS')) {
    define('WS_CLEAR_APPROVALS', 50);
}

/**
 * Withdraws the open approval requests of earlier versions, as deleting the
 * message of each would (ws_approval_message_deleted()): nobody can answer
 * them there. Closed in the name of whoever cleared the conversation they
 * were in; one already closed meanwhile is told once
 * (ws_approval_settle()).
 *
 * @param int $channel_id 0 for every channel
 * @param int $limit
 * @return int how many were read as open
 */
function ws_cleared_approvals_close($channel_id = 0, $limit = 20)
{
    if (!ws_eras_ready() || !function_exists('ws_approvals_ready') || !ws_approvals_ready()) {
        return 0;
    }

    $rows = (array) db_items("SELECT a.*, (SELECT v.cleared_by FROM ws_channel_eras v
                WHERE v.channel_id = a.channel_id AND v.last_message_id >= a.message_id ORDER BY v.last_message_id LIMIT 1) AS cleared_by
        FROM ws_approvals a
        INNER JOIN ws_channels c ON c.id = a.channel_id AND c.era_floor >= a.message_id
        WHERE a.closed_at = 0" . (((int) $channel_id > 0) ? " AND a.channel_id = '" . (int) $channel_id . "'" : '') . "
        ORDER BY a.id LIMIT " . max(1, (int) $limit));

    foreach ($rows as $approval) {
        ws_approval_settle($approval, 'withdrawn', ((int) $approval['cleared_by'] > 0) ? (int) $approval['cleared_by'] : (int) $approval['created_by']);
    }

    return count($rows);
}

/**
 * Is an approval request of an earlier version still open? For
 * ws_approvals_due(): one read over the open requests.
 *
 * @return bool
 */
function ws_cleared_approvals_due()
{
    return ws_eras_ready() && (bool) db_value("SELECT a.id FROM ws_approvals a
        INNER JOIN ws_channels c ON c.id = a.channel_id AND c.era_floor >= a.message_id
        WHERE a.closed_at = 0 LIMIT 1");
}

/**
 * Closes the open polls a clear has put into an earlier version, where
 * nobody can vote. No result line is written, as for a poll whose question
 * was deleted: it would open the conversation of now with the old one's
 * poll. The votes given stay on its card. An agent's question is taken back
 * instead, since a closed one reads as answered, and the people it rang are
 * asked no more.
 *
 * @param int $channel_id
 * @param int $last_id the new floor
 * @param int $by      whoever cleared the conversation
 */
function ws_polls_freeze($channel_id, $last_id, $by)
{
    if (!function_exists('ws_interact_ready') || !ws_interact_ready()) {
        return;
    }

    $now = time();
    $questions = ws_agent_question_ready() && ws_poll_again_ready();

    $rows = (array) db_items("SELECT id, message_id, anonymous, " . ($questions ? 'agent_question' : '0 AS agent_question') . " FROM ws_polls
        WHERE channel_id = '" . (int) $channel_id . "' AND closed_at = 0 AND message_id <= '" . (int) $last_id . "'"
        . (ws_poll_again_ready() ? ' AND withdrawn_at = 0' : ''));

    // A long list goes in parts, so no query grows past what the server takes.
    foreach (array_chunk($rows, 500) as $part) {
        $ids = array('close' => array(), 'withdraw' => array());

        foreach ($part as $row) {
            $ids[((int) $row['agent_question'] === 1) ? 'withdraw' : 'close'][] = (int) $row['id'];
        }

        if (!empty($ids['close'])) {
            db("UPDATE ws_polls SET closed_at = '" . $now . "', closed_by = '" . (int) $by . "' WHERE id IN (" . implode(',', $ids['close']) . ") AND closed_at = 0");
        }

        if (!empty($ids['withdraw'])) {
            db("UPDATE ws_polls SET withdrawn_at = '" . $now . "', withdrawn_by = '" . (int) $by . "' WHERE id IN (" . implode(',', $ids['withdraw']) . ") AND withdrawn_at = 0 AND closed_at = 0");
        }

        db("UPDATE ws_messages SET touched_at = '" . $now . "' WHERE id IN (" . implode(',', array_map('intval', array_column($part, 'message_id'))) . ")");

        // An anonymous poll lets its voters go with the closing; the general
        // job takes what a long list leaves (poll_anonymous.php).
        foreach (array_slice(array_filter($part, function ($row) {
            return ((int) $row['anonymous'] === 1) && ((int) $row['agent_question'] !== 1);
        }), 0, 20) as $row) {
            ws_poll_anonymise((int) $row['id']);
        }
    }

    // Only the team is rung by a question; its ids keep the read on idx_user.
    $team = array_map('intval', ws_team_ids());

    if (empty($team)) {
        return;
    }

    $asked = " AND read_at = 0 AND kind = 'question_asked' AND channel_id = '" . (int) $channel_id . "' AND message_id <= '" . (int) $last_id . "'";
    $rung = array_map('intval', (array) db_values("SELECT DISTINCT user_id FROM ws_inbox WHERE user_id IN (" . implode(',', $team) . ")" . $asked));

    if (empty($rung)) {
        return;
    }

    db("UPDATE ws_inbox SET read_at = '" . $now . "' WHERE user_id IN (" . implode(',', $rung) . ")" . $asked);

    foreach ($rung as $user_id) {
        ws_bell_sync_read($user_id);
    }
}

/**
 * Clears the channel's conversation: what was written so far becomes an
 * earlier version, and the conversation starts again with a line saying so.
 * Nothing is deleted; nobody's unread count keeps what they can no longer
 * see in front of them. What its messages had started and is still open is
 * closed, as deleting each message would close it.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $title a name for the version kept, optional
 * @return array ok, error, era (ws_era_present()), closes (how many open
 *               requests it closed, ws_channel_clear_open())
 */
function ws_channel_clear($viewer, $channel, $title = '')
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'era' => null, 'closes' => 0);
    };

    if (!ws_eras_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    if (!ws_can_clear_channel($viewer, $channel)) {
        return $fail(lang('Only staff who are in the channel can clear its conversation.'));
    }

    $channel_id = (int) $channel['id'];

    // Two clears that met kept the same messages as two versions of one
    // number: the second waits, and finds nothing left to clear.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');
    $turn = pg_turn_take('ws_channel_eras:' . $channel_id);
    ws_channel_floor_forget();
    $span = ws_channel_clear_span($channel_id);

    if ($span === null) {
        pg_turn_give($turn);

        return $fail(ws_channel_clear_nothing());
    }

    $number = (int) db_value("SELECT COALESCE(MAX(number), 0) FROM ws_channel_eras WHERE channel_id = '" . $channel_id . "'") + 1;
    $last_id = (int) $span['last_id'];
    $now = time();
    $closes = array_sum(ws_channel_clear_open($channel_id));

    db("INSERT INTO ws_channel_eras (channel_id, number, title, first_message_id, last_message_id, message_count, started_at, ended_at, cleared_by)
        VALUES ('" . $channel_id . "', '" . $number . "', '" . e(mb_substr(trim((string) $title), 0, 160)) . "',
            '" . (int) $span['first_id'] . "', '" . $last_id . "', '" . (int) $span['written'] . "',
            '" . (int) $span['started_at'] . "', '" . $now . "', '" . (int) $viewer['id'] . "')");

    $era_id = (int) mysqli_insert_id(db::$con);

    db("UPDATE ws_channels SET era_floor = '" . $last_id . "' WHERE id = '" . $channel_id . "'");
    ws_channel_floor_forget();
    pg_turn_give($turn);

    // What waited for an agent there cannot be answered any more.
    ws_agent_requests_freeze($channel_id, $last_id);

    // Nor can the read receipts asked for there be given.
    if (function_exists('ws_acks_freeze')) {
        ws_acks_freeze($channel_id, $last_id);
    }

    // Nor can its polls and the questions of agents be answered.
    ws_polls_freeze($channel_id, $last_id, (int) $viewer['id']);

    // What stayed unread is in the version before now: nobody is counted
    // unread for lines they can no longer see in front of them.
    db("UPDATE ws_channel_members SET last_read_id = GREATEST(last_read_id, " . (int) $last_id . ") WHERE channel_id = '" . $channel_id . "'");

    // A message pinned above the conversation belonged to it.
    if (function_exists('ws_pins_ready') && ws_pins_ready()) {
        db("UPDATE ws_channels SET pinned_message_id = 0 WHERE id = '" . $channel_id . "' AND pinned_message_id <= '" . $last_id . "'");
    }

    // A talk with an assistant has no settings and no name: its line marks
    // the new conversation, and the log names no line of it.
    if (ws_channel_is_assistant_talk($channel)) {
        ws_message_system($channel_id, lang('New conversation'));
        log_activity(lang('a talk with an assistant began a new conversation'), (string) ($_SESSION['sessionusername'] ?? ''));
    } else {
        ws_message_system($channel_id, lang(array(
            'string' => '{var:1} cleared the conversation. What was written before is kept as version {var:2}; it is listed in the channel\'s settings.',
            'vars'   => array('<@user:' . (int) $viewer['id'] . '>', $number),
        )));

        log_activity(lang(array('string' => 'the conversation of workspace channel ({var:1}) was cleared (version {var:2} kept)', 'vars' => array($channel['name'], $number))), (string) ($_SESSION['sessionusername'] ?? ''));
    }

    // The approval requests last: each writes its line under the clear's own
    // and wakes the flow waiting for it, which goes on in the conversation of
    // now.
    ws_cleared_approvals_close($channel_id, WS_CLEAR_APPROVALS);

    return array('ok' => true, 'error' => '', 'era' => ws_era_present(ws_channel_era($channel_id, $era_id)), 'closes' => $closes);
}

/**
 * Gives an earlier version a name, or takes it off.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param array  $era
 * @param string $title
 * @return array ok, error
 */
function ws_channel_era_rename($viewer, $channel, $era, $title)
{
    if (!ws_can_clear_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('Only staff who are in the channel can clear its conversation.'));
    }

    db("UPDATE ws_channel_eras SET title = '" . e(mb_substr(trim((string) $title), 0, 160)) . "' WHERE id = '" . (int) $era['id'] . "'");

    return array('ok' => true, 'error' => '');
}

/**
 * The words the screen needs for the versions of a conversation.
 *
 * @return array
 */
function ws_eras_js_strings()
{
    return array(
        'era_clear'          => lang('Clear the conversation'),
        'era_clear_short'    => lang('Clear'),
        'era_help'           => lang('Clearing starts the conversation again. Nothing is deleted: what was written here is kept as a version that everybody in the channel can read.'),
        'era_clear_confirm'  => lang('Clear the conversation of this channel? What was written so far is kept as an earlier version in the channel\'s settings and can still be read; the conversation starts again.'),
        'era_title'          => lang('A name for the version kept'),
        'era_title_help'     => lang('Optional, like “Before the launch”. Without one it is called by its number.'),
        'era_cleared'        => lang('The conversation is cleared. The earlier one is kept.'),
        'era_list'           => lang('Versions of the conversation'),
        'era_current'        => lang('The current conversation'),
        'era_current_since'  => ws_js_template('Since {var:1}', 1),
        'era_current_count'  => ws_js_template('{var:1} message{suffix:1}', 1),
        'era_open'           => lang('Read'),
        'era_rename'         => lang('Rename'),
        'era_meta'           => ws_js_template('{var:1} – {var:2} · {var:3} message{suffix:3} · cleared by {var:4}', 4),
        'era_bar'            => ws_js_template('You are reading {var:1} of this conversation ({var:2} – {var:3}). It is kept as it was: nothing in it can be changed.', 3),
        'era_back'           => lang('Back to the current conversation'),
        'era_readonly'       => lang('An earlier version of the conversation is read only.'),
        'era_past_message'   => lang('This message is in an earlier version of the conversation.'),
    );
}
