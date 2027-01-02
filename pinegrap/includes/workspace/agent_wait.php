<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the wait at an agent's hourly brake. The hour
 * (ws_agent_hourly_max()) counts the wakes no person asked for: an
 * application's message, an agent's answer, a message through an OAuth
 * connection, a scheduled wake, what a flow or a scheduled action writes in
 * its owner's name. A person's message, answer or
 * press always wakes the agent and takes no room of it
 * (ws_agent_wake_cause()).
 *
 * An application's message that meets the brake is not lost: it waits as a
 * ws_ai_requests row of its own whose agent value (await:<id>, mwait:<id>)
 * no picker, push door or claim reads, so it is no request yet. When the
 * hour has room, the messages waiting in a channel become one request on the
 * last of them, which lists them all in note_text; the brief gives them in
 * order with their writers. The request stands in one channel, as its answer
 * does, so messages of two channels make two requests.
 *
 * Handed over by every tick of the general job, by the screens that carry
 * the queue on, by the agent asking for its list, and by the next
 * application's message in the channel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The note_text of a row that waits; with ":<token>" while a run hands it over.
define('WS_AGENT_WAIT_NOTE', 'waits');

// The messages one request carries at most, and the bytes of the items
// listed with them (note_text is a TEXT column). The rest keeps its turn.
define('WS_AGENT_WAIT_BATCH', 50);
define('WS_AGENT_WAIT_ITEM_BYTES', 30000);

// Seconds after which a hand-over that never finished is taken up again.
define('WS_AGENT_WAIT_RETAKE', 300);

/* ---------------------------------------------------------------------------
   Whose wake it is
   --------------------------------------------------------------------------- */

/**
 * Does a person cause this wake? Pure.
 *
 * @param array $facts by_app: an application wrote the message, or it came
 *                     through an OAuth connection; answer: a person's answer
 *                     to the agent's question; unattended: a flow's box or a
 *                     scheduled action wrote it in its owner's name; item: a tag outside a message's body,
 *                     whose message may be another writer's; caller_person:
 *                     ws_agent_call_by_person(), read for an item
 * @return bool
 */
function ws_agent_wake_by_person($facts)
{
    if (!empty($facts['unattended'])) {
        return false;
    }

    if (!empty($facts['answer'])) {
        return true;
    }

    return !empty($facts['item']) ? !empty($facts['caller_person']) : empty($facts['by_app']);
}

/**
 * Does a flow's box or a scheduled action act now, in its owner's name? A
 * flow an agent's answer starts, whose box writes to the agent again, would
 * go round without a limit if its message were a person's.
 *
 * @return bool
 */
function ws_agent_call_unattended()
{
    return function_exists('ws_event_depth') && (ws_event_depth() > 0);
}

/**
 * Is this call a person's own: the panel, or their own device? An
 * application's key, an OAuth connection and an unattended run are not.
 *
 * @return bool
 */
function ws_agent_call_by_person()
{
    if (ws_agent_call_unattended()) {
        return false;
    }

    if (function_exists('api_current_app') && api_current_app()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
    }

    return !function_exists('api_current_app') || !api_current_app() || (ws_api_writer_app_id() === 0);
}

/**
 * The mark a registry agent's request keeps of its cause. It stands in
 * mcp_task_note, which only an MCP server's own requests (agent mcp) write
 * and which nothing empties; a row without it is counted. Pure.
 *
 * @param bool $person ws_agent_wake_by_person()
 * @return string
 */
function ws_agent_wake_cause($person)
{
    return $person ? 'person' : '';
}

/**
 * The wakes of the hour before $now that no person caused. Pure.
 *
 * @param string $where SQL condition naming the agent's rows
 * @param int    $now
 * @return string SQL
 */
function ws_agent_hour_sql($where, $now)
{
    return "SELECT COUNT(*) FROM ws_ai_requests WHERE (" . $where . ") AND created_at > '" . ((int) $now - 3600) . "' AND mcp_task_note <> 'person'";
}

/**
 * How often the agent was woken in the last hour, as the hourly brake
 * counts it (ws_agent_hour_sql()). A message that waits is no wake.
 *
 * @param string   $value agent:<id> | model:<id>
 * @param int|null $now
 * @return int
 */
function ws_agent_hour_count($value, $now = null)
{
    return (int) db_value(ws_agent_hour_sql("agent = '" . e((string) $value) . "'", ($now === null) ? time() : (int) $now));
}

/**
 * How often the agent was woken in the last hour and how often it may be, in
 * words. Pure but for lang().
 *
 * @param int $count ws_agent_hour_count()
 * @param int $max   ws_agent_hourly_max()
 * @return string
 */
function ws_agent_hour_text($count, $max)
{
    return lang(array('string' => 'Woken in the last hour: {var:1} ({var:2} at most)', 'vars' => array((int) $count, (int) $max)));
}

/**
 * What becomes of a wake. Pure.
 *
 * @param bool   $person ws_agent_wake_by_person()
 * @param bool   $flow   a flow's Ask an agent box, which waits on a request of its own
 * @param string $brake  ws_agent_brake(), the hour read only without a person
 * @param bool   $others messages wait for the agent in the channel already
 * @return string make | refuse | wait | join (waits, then all are handed over)
 */
function ws_agent_wake_plan($person, $flow, $brake, $others)
{
    if ($brake === 'depth') {
        return 'refuse';
    }

    if ($person) {
        return 'make';
    }

    if ($flow) {
        return ($brake === '') ? 'make' : 'refuse';
    }

    if ($brake !== '') {
        return 'wait';
    }

    return $others ? 'join' : 'make';
}

/* ---------------------------------------------------------------------------
   The waiting row
   --------------------------------------------------------------------------- */

/**
 * The agent value of a message that waits for an agent. Pure.
 *
 * @param string $value agent:<id> | model:<id>
 * @return string await:<id> | mwait:<id> | ''
 */
function ws_agent_wait_value($value)
{
    if (!preg_match('/^(agent|model):([1-9][0-9]*)$/', (string) $value, $match)) {
        return '';
    }

    return (($match[1] === 'agent') ? 'await:' : 'mwait:') . $match[2];
}

/**
 * The agent a waiting row waits for (ws_agent_wait_value() read back). Pure.
 *
 * @param string $wait
 * @return string agent:<id> | model:<id> | ''
 */
function ws_agent_wait_target($wait)
{
    if (!preg_match('/^(await|mwait):([1-9][0-9]*)$/', (string) $wait, $match)) {
        return '';
    }

    return (($match[1] === 'await') ? 'agent:' : 'model:') . $match[2];
}

/**
 * Does this row only wait for the hour to have room? Read by its note, as
 * the line under a message puts the agent value right first
 * (ws_agent_request_line_value()). Pure.
 *
 * @param array $row ws_ai_requests: status, task_id, note_text
 * @return bool
 */
function ws_agent_request_waits($row)
{
    return ((string) ($row['status'] ?? '') === 'queued') && ((int) ($row['task_id'] ?? 0) === 0)
        && (bool) preg_match('/^' . WS_AGENT_WAIT_NOTE . '(:|$)/', (string) ($row['note_text'] ?? ''));
}

/**
 * Writes down that a message waits for an agent; once for the same words of
 * the same message (an edit that adds the tag again).
 *
 * @param string $value      agent:<id> | model:<id>
 * @param int    $channel_id
 * @param int    $message_id
 * @param int    $user_id    requested_by
 * @param string $state      ai_state of a tag outside a message, '' for none
 */
function ws_agent_wait_add($value, $channel_id, $message_id, $user_id, $state)
{
    $wait = ws_agent_wait_value($value);
    $kept = ($state !== '') ? "'" . e($state) . "'" : 'NULL';

    if ((int) db_value("SELECT id FROM ws_ai_requests WHERE agent = '" . e($wait) . "' AND status = 'queued' AND message_id = '" . (int) $message_id . "'
        AND ai_state <=> " . $kept . " LIMIT 1") > 0) {
        return;
    }

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, note_text, ai_state, created_at" . $pv_column . ")
        VALUES ('" . (int) $channel_id . "', '" . (int) $message_id . "', '" . (int) $user_id . "', 'queued', '" . e($wait) . "', '" . WS_AGENT_WAIT_NOTE . "', " . $kept . ", '" . time() . "'" . $pv_value . ")");
    ws_message_touch((int) $message_id);
}

/**
 * How many messages wait for an agent, in one channel or in all.
 *
 * @param string $value agent:<id> | model:<id>
 * @param int    $channel_id 0 for all
 * @return int
 */
function ws_agent_wait_count($value, $channel_id = 0)
{
    return (int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE agent = '" . e(ws_agent_wait_value($value)) . "' AND status = 'queued'"
        . (((int) $channel_id > 0) ? " AND channel_id = '" . (int) $channel_id . "'" : ''));
}

/**
 * Why a waiting message is dropped, '' while it keeps its turn. A paused
 * agent reaches no channel, so its messages wait as its requests do, a day
 * at most; an active one's are handed over however late the job runs. Pure.
 *
 * @param string     $status  the agent's status, '' when it was deleted
 * @param bool       $reaches its channel is open and allows it (ws_agent_reach_rows())
 * @param array|null $message ws_messages row
 * @param bool       $kept    the message is in an earlier version of a cleared conversation
 * @param int        $since   when it began to wait
 * @param int        $now
 * @return string
 */
function ws_agent_wait_drop_reason($status, $reaches, $message, $kept, $since, $now)
{
    if ((string) $status === '') {
        return lang('The assistant was removed.');
    }

    if (!is_array($message) || ((int) ($message['deleted_at'] ?? 0) > 0)) {
        return lang('The message that asked was deleted.');
    }

    if ($kept) {
        return ws_agent_request_cleared_reason();
    }

    if ((string) $status !== 'active') {
        return ((int) $since < ((int) $now - WS_AI_QUEUE_TTL)) ? lang('The agent did not take it within a day.') : '';
    }

    return $reaches ? '' : lang('The channel no longer allows this agent.');
}

/* ---------------------------------------------------------------------------
   The hand-over
   --------------------------------------------------------------------------- */

/**
 * The waiting rows as the requests they become: one a channel, the channel
 * that waited longest first, each in the order the messages were written. A
 * message being edited, or whose files still arrive, stays for a later turn.
 * Pure.
 *
 * @param array[] $rows ws_ai_requests: id, channel_id, message_id, held_until, ai_state
 * @param int     $now
 * @return array[] groups of rows, at most WS_AGENT_WAIT_BATCH in each
 */
function ws_agent_wait_groups($rows, $now)
{
    $rows = array_values(array_filter((array) $rows, function ($row) use ($now) {
        return (int) ($row['held_until'] ?? 0) <= (int) $now;
    }));

    usort($rows, function ($a, $b) {
        return ((int) $a['message_id'] <=> (int) $b['message_id']) ?: ((int) $a['id'] <=> (int) $b['id']);
    });

    $groups = array();
    $bytes = array();
    $full = array();

    foreach ($rows as $row) {
        $channel = (int) $row['channel_id'];
        $bytes[$channel] = ($bytes[$channel] ?? 0) + strlen((string) ($row['ai_state'] ?? ''));

        // Nothing passes a message left for the next turn.
        if (!empty($groups[$channel]) && (!empty($full[$channel]) || (count($groups[$channel]) >= WS_AGENT_WAIT_BATCH) || ($bytes[$channel] > WS_AGENT_WAIT_ITEM_BYTES))) {
            $full[$channel] = true;
            continue;
        }

        $groups[$channel][] = $row;
    }

    return array_values($groups);
}

/**
 * The note_text of a request made of several waiting messages: their ids in
 * order, with the item of a tag outside a message. '' for one message: a
 * request as any other. Pure.
 *
 * @param array[] $rows message_id, ai_state
 * @return string JSON
 */
function ws_agent_waited_note($rows)
{
    if (count((array) $rows) < 2) {
        return '';
    }

    return (string) json_encode(array('waited' => array_map(function ($row) {
        $item = ws_item_of($row);

        return array('m' => (int) $row['message_id']) + ($item ? array('item' => $item) : array());
    }, array_values((array) $rows))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The messages a request was made of, in order; none for any other request
 * (a task run's note_text is its instruction). Pure.
 *
 * @param array $row ws_ai_requests: note_text, task_id
 * @return array[] message_id, item
 */
function ws_agent_waited_of($row)
{
    if (((int) ($row['task_id'] ?? 0) > 0) || (strpos((string) ($row['note_text'] ?? ''), '{"waited":') !== 0)) {
        return array();
    }

    $note = json_decode((string) $row['note_text'], true);

    return array_map(function ($entry) {
        return array('message_id' => (int) ($entry['m'] ?? 0), 'item' => (isset($entry['item']) && is_array($entry['item'])) ? $entry['item'] : null);
    }, is_array($note) ? (array) $note['waited'] : array());
}

/**
 * Takes a group for one run: of two at once each row goes to one of them. A
 * row whose run ended before the request was made is taken again later.
 *
 * @param array[] $group
 * @param int     $now
 * @return array[] the rows this run took, in the group's order
 */
function ws_agent_waiting_take($group, $now)
{
    $note = WS_AGENT_WAIT_NOTE . ':' . bin2hex(random_bytes(8));
    $ids = implode(',', array_map('intval', array_column($group, 'id')));

    db("UPDATE ws_ai_requests SET note_text = '" . $note . "', claimed_at = '" . (int) $now . "'
        WHERE id IN (" . $ids . ") AND status = 'queued' AND (note_text = '" . WS_AGENT_WAIT_NOTE . "' OR claimed_at < '" . ((int) $now - WS_AGENT_WAIT_RETAKE) . "')");

    $taken = array_map('intval', (array) db_values("SELECT id FROM ws_ai_requests WHERE id IN (" . $ids . ") AND status = 'queued' AND note_text = '" . $note . "'"));

    return array_values(array_filter($group, function ($row) use ($taken) {
        return in_array((int) $row['id'], $taken, true);
    }));
}

/**
 * One agent's turn: its waiting messages that lost their place are dropped,
 * the rest handed over while the hour has room, one request a channel.
 *
 * @param string $wait  ws_agent_wait_value()
 * @param bool   $knock false when the agent is reading its list now
 * @return int[] the messages handed over
 */
function ws_agent_waiting_turn($wait, $knock = true)
{
    $value = ws_agent_wait_target($wait);
    $rows = ($value === '') ? array() : (array) db_items("SELECT * FROM ws_ai_requests WHERE agent = '" . e($wait) . "' AND status = 'queued' ORDER BY message_id, id LIMIT 200");

    if (empty($rows)) {
        return array();
    }

    $now = time();
    $agent = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) ws_agent_request_parse($value)['id'] . "'");
    $status = is_array($agent) ? (string) $agent['status'] : '';
    $reach = array();
    $left = array();
    $handed = array();

    foreach ($rows as $row) {
        $channel_id = (int) $row['channel_id'];

        if (!isset($reach[$channel_id])) {
            $channel = ws_channel($channel_id);
            $reach[$channel_id] = is_array($channel) && ((int) ($channel['archived_at'] ?? 0) === 0)
                && in_array($value, array_map('ws_agent_request_value', ws_agent_reach_rows($channel)), true);
        }

        $message = ws_message((int) $row['message_id']);
        $kept = ws_message_kept((int) $row['message_id']);
        $reason = ws_agent_wait_drop_reason($status, $reach[$channel_id], $message, $kept, (int) $row['created_at'], $now);

        if ($reason === '') {
            $left[] = $row;
        } elseif (ws_agent_request_cancel((int) $row['id'], $reason) && $message && !$kept) {
            ws_message_touch((int) $row['message_id']);
        }
    }

    if ($status !== 'active') {
        return array();
    }

    foreach (ws_agent_wait_groups($left, $now) as $group) {
        if (ws_agent_brake(0, ws_agent_hour_count($value, $now), ws_agent_hourly_max($agent)) !== '') {
            break;
        }

        $group = ws_agent_waiting_take($group, $now);

        if (empty($group)) {
            continue;
        }

        // Hung on the last message, so the answer goes under the newest words.
        $last = $group[count($group) - 1];
        $note = ws_agent_waited_note($group);
        list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

        db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, note_text, ai_state, created_at" . $pv_column . ")
            VALUES ('" . (int) $last['channel_id'] . "', '" . (int) $last['message_id'] . "', '" . (int) $last['requested_by'] . "', 'queued', '" . e($value) . "', "
            . (($note !== '') ? "'" . e($note) . "'" : 'NULL') . ", " . (((string) $last['ai_state'] !== '') ? "'" . e((string) $last['ai_state']) . "'" : 'NULL') . ", '" . $now . "'" . $pv_value . ")");

        $request_id = (int) mysqli_insert_id(db::$con);

        if ($request_id <= 0) {
            break;
        }

        db("DELETE FROM ws_ai_requests WHERE id IN (" . implode(',', array_map('intval', array_column($group, 'id'))) . ") AND agent = '" . e($wait) . "'");

        foreach ($group as $row) {
            $handed[] = (int) $row['message_id'];
            ws_message_touch((int) $row['message_id']);
        }

        if ($knock && ((string) $agent['kind'] === 'app') && ((string) $agent['door_kind'] === 'push')) {
            ws_agent_knock($agent, $request_id);
        }
    }

    return $handed;
}

/**
 * The wakes an ended process left behind (ws_answer_wake_finish()), then
 * every agent's turn (ws_agent_waiting_turn()); two small reads when nothing
 * waits.
 *
 * @return string[] the agent values a request was made for
 */
function ws_agent_waiting_hand_over()
{
    if (!ws_agents_ready() || !ws_ai_schema_ready()) {
        return array();
    }

    $made = array();

    foreach ((array) db_values("SELECT id FROM ws_ai_requests WHERE " . ws_answer_wakes_where(time()) . " ORDER BY id LIMIT 50") as $id) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_write.php');
        $made = array_merge($made, ws_answer_wake_finish((int) $id));
    }

    foreach ((array) db_values("SELECT DISTINCT agent FROM ws_ai_requests WHERE " . ws_agent_waiting_where() . " LIMIT 50") as $wait) {
        if (!empty(ws_agent_waiting_turn((string) $wait))) {
            $made[] = ws_agent_wait_target((string) $wait);
        }
    }

    return $made;
}

/**
 * The general job's part, on every tick. A model agent is run by the site,
 * so its request is carried on here: no screen may be open.
 */
function ws_agent_waiting_run()
{
    if (pg_schema_has('ws_ai_requests', 'assist_job_id')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');
        ws_assist_finishes_run();
    }

    foreach (ws_agent_waiting_hand_over() as $value) {
        if (strpos($value, 'model:') === 0) {
            ws_model_kick();
            return;
        }
    }
}

/* ---------------------------------------------------------------------------
   What the one request carries
   --------------------------------------------------------------------------- */

/**
 * The message such a request hangs on: its own while it stands, else the
 * newest of the others, so the deletion of one does not lose the rest. Pure.
 *
 * @param array $row   ws_ai_requests: message_id, note_text
 * @param int[] $alive the listed messages not deleted
 * @return int
 */
function ws_agent_waited_head($row, $alive)
{
    $own = (int) ($row['message_id'] ?? 0);

    return (empty($alive) || in_array($own, $alive, true)) ? $own : max($alive);
}

/**
 * A request with its message put right (ws_agent_waited_head()).
 *
 * @param array $row ws_ai_requests
 * @return array
 */
function ws_agent_waited_row($row)
{
    $waited = ws_agent_waited_of($row);

    if (empty($waited) || !in_array((string) $row['status'], array('queued', 'sent', 'running'), true)) {
        return $row;
    }

    $alive = array_map('intval', (array) db_values("SELECT id FROM ws_messages
        WHERE id IN (" . implode(',', array_column($waited, 'message_id')) . ") AND deleted_at = 0"));
    $head = ws_agent_waited_head($row, $alive);

    if ($head !== (int) $row['message_id']) {
        $row['message_id'] = $head;

        if (!function_exists('api_dry_run_requested') || !api_dry_run_requested()) {
            db("UPDATE ws_ai_requests SET message_id = '" . $head . "' WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent', 'running')");
            ws_message_touch($head);
        }
    }

    return $row;
}

/**
 * The messages of a request made of several, as they read now; none when
 * fewer than two are left, which is a request as any other.
 *
 * @param array $row   ws_ai_requests
 * @param array $asker the viewer the words are read as
 * @param array|null $refs the tags of these messages as that viewer sees
 *                         them (ws_refs_resolve()), when read for a list
 * @param array|null $apps id => name of the applications, likewise
 * @return array[] message_id, message, writer, time, text, item
 */
function ws_agent_waited_messages($row, $asker, $refs = null, $apps = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
    $entries = array();

    foreach (ws_agent_waited_of($row) as $waited) {
        $message = ws_message($waited['message_id']);

        if (!$message || ((int) $message['deleted_at'] > 0) || ((int) $message['channel_id'] !== (int) $row['channel_id'])) {
            continue;
        }

        $app = ws_agent_request_asker_app(array('message_id' => (int) $message['id']), $apps);
        $entries[] = array(
            'message_id' => (int) $message['id'],
            'message'    => $message,
            'writer'     => $app ? ws_agent_brief_asker_name($app) : ws_ai_author($message),
            'time'       => date('Y-m-d H:i', (int) $message['created_at']),
            'text'       => ws_ai_heard_text($asker, $message, 4000, $refs),
            'item'       => ws_request_item_open($waited['item'], $asker),
        );
    }

    return (count($entries) > 1) ? $entries : array();
}

/**
 * The brief's part that gives the messages, in English as the rest. Pure.
 *
 * @param array[] $entries   ws_agent_waited_messages()
 * @param array[] $forwarded ws_forwards_told() of these messages
 * @return string[]
 */
function ws_agent_waited_brief_lines($entries, $forwarded = array())
{
    $lines = array('The request is ' . count($entries) . ' messages of this channel, oldest first. They waited together because you had been woken too often in the hour before.');

    foreach ($entries as $entry) {
        $lines[] = '';
        $lines[] = 'Message ' . (int) $entry['message_id'] . ', written by ' . (string) $entry['writer'] . ' at ' . (string) $entry['time'] . ':';

        if (trim((string) $entry['text']) !== '') {
            $lines[] = pg_ai_data_block('request', (string) $entry['text']);
        }

        if (isset($forwarded[(int) $entry['message_id']])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/forward_told.php');
            $lines = array_merge($lines, ws_forward_told_lines($forwarded[(int) $entry['message_id']], 4000));
        }

        if (!empty($entry['item'])) {
            $lines = array_merge($lines, ws_item_brief_lines($entry['item']));
        }
    }

    $lines[] = '';
    $lines[] = 'Read them all before you act: a later one may change an earlier one. Give one answer for all of them; it goes under the last. Name each writer you answer, as an agent wakes only when it is named.';
    $lines[] = 'You may have seen some of them in the channel meanwhile: what you have dealt with needs no second answer. When nothing is left, close the request without text (no_answer).';

    return $lines;
}

/**
 * The API's request with the words of all its messages in message.text, for
 * an agent that works from its list without reading the brief.
 *
 * @param array $viewer
 * @param array $row     ws_ai_requests
 * @param array $present ws_api_claude_request_present()
 * @param bool|null $open whether its place is open to the person who asked
 *                        (request_place.php), read here when not given
 * @param array|null $refs the tags of these messages as that viewer sees
 *                         them (ws_refs_resolve()), when read for a list
 * @param array|null $apps id => name of the applications, likewise
 * @param array|null $forwards ws_api_message_forwards_map() of these messages,
 *                             likewise
 * @return array
 */
function ws_agent_waited_present($viewer, $row, $present, $open = null, $refs = null, $apps = null, $forwards = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');

    // A closed place gives no words.
    $entries = ($open === false) ? array() : ws_agent_waited_messages($row, $viewer, $refs, $apps);

    if (!empty($entries) && ($open ?? ws_request_place($row)['ok'])) {
        $present['message']['text'] = implode("\n\n", array_map(function ($entry) {
            return $entry['writer'] . ' (message ' . $entry['message_id'] . '): ' . $entry['text'];
        }, $entries));

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

        // The copies all of them carry, in the same order.
        $forwards = $forwards ?? ws_api_message_forwards_map($viewer, array_column($entries, 'message_id'));
        $present['message']['forwards'] = array_merge(...array_map(function ($entry) use ($forwards) {
            return ws_api_message_forwards($entry['message'], $forwards);
        }, $entries));
    }

    return $present;
}

/**
 * A model agent's request before its next step: when its conversation has
 * not begun, it begins here with all the messages, as the shared loop
 * (ws_ai_start()) tells the last one alone.
 *
 * @param array $row ws_ai_requests, claimed
 * @return array the row, its ai_state the conversation to go on with
 */
function ws_agent_waited_start($row)
{
    $row = ws_agent_waited_row($row);
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);

    if (empty(ws_agent_waited_of($row)) || !empty($state['messages'])) {
        return $row;
    }

    $asker = ws_ai_viewer((int) $row['requested_by']);
    $entries = $asker ? ws_agent_waited_messages($row, $asker) : array();
    $start = empty($entries) ? array('ok' => false) : ws_ai_start($row);

    // What stops the start is told by the step itself.
    if (!$start['ok']) {
        return $row;
    }

    $state = $start['state'];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/forward_told.php');
    $forwarded = ws_forwards_told($asker, array_column($entries, 'message'));
    $told = implode("\n", ws_agent_waited_brief_lines($entries, $forwarded));
    $state['forwarded_from'] = array_values(array_unique(array_merge((array) ($state['forwarded_from'] ?? array()), ws_forward_told_from($forwarded))));
    $state['messages'][1]['content'] .= "\n\n" . $told;
    $state['request'] = implode("\n", array_column($entries, 'text'));
    ws_ai_seen_add($state, $told);

    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined()
    $row['ai_state'] = (string) json_encode($state, $flags);

    return $row;
}
