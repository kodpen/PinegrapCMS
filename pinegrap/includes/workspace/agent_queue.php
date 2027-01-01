<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the agents' request queue: a person's message that matches a
 * channel-agent row's wake rule makes one ws_ai_requests row for that agent
 * (agent = 'agent:<agent id>' or 'model:<agent id>'), within the depth and
 * hourly brakes. A push door is knocked at once with the ids and the site's
 * address only, never the words: the agent reads the request with its own
 * key. A knock that fails is tried again with a growing wait, and the
 * request stays queued for the agent's next read meanwhile. A model agent's
 * request is answered by the site itself (model_agents.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds a knock may take to connect and to be answered; the push door's
// guide (agent_door_guide.php) quotes the same figures.
define('WS_AGENT_KNOCK_CONNECT_TIMEOUT', 5);
define('WS_AGENT_KNOCK_TIMEOUT', 10);

// The most of a push door's answer that is read, in bytes: only its start is
// ever shown, and the address may be one the agent gave.
define('WS_AGENT_KNOCK_ANSWER_MAX', 65536);

/**
 * The value ws_ai_requests.agent holds for a registry agent's request. Pure.
 *
 * An app agent's request is agent:<ws_agents.id>, never app:<n>: app:<n>
 * names an application's proposal (ws_proposal_agent_key()), and an agent
 * and an application often share a number.
 *
 * @param array $agent kind, id
 * @return string agent:<id> | model:<id> | '' for any other kind
 */
function ws_agent_request_value($agent)
{
    $kind = (string) ($agent['kind'] ?? '');
    $id = (int) ($agent['id'] ?? 0);

    if ($id <= 0) {
        return '';
    }

    if ($kind === 'app') {
        return 'agent:' . $id;
    }

    return ($kind === 'model') ? 'model:' . $id : '';
}

/**
 * Does a message wake an agent under its channel-agent row? Pure.
 *
 * mention: its @handle as a word, or its application's tag; all: every
 * message; prefix: the message starts with the row's prefix; replies: an
 * answer to one of the agent's own messages. A mention wakes it under every
 * rule.
 *
 * An application's words (an agent's message, CI's lines, a message written
 * through an OAuth connection) wake an agent only by a mention or as an
 * answer to its own message: all and prefix never match them, so a line
 * that names nobody wakes nobody.
 *
 * A person's @herkes (or @everyone, ws_message_everyone()) mentions every
 * application agent of the room under any rule; an application's never
 * wakes an agent. A model agent is not woken by it, nor an agent a
 * discussion reaches through its channel (asked by its name only).
 *
 * @param array     $row         kind, wake_rule, wake_prefix, handle, app_id, reach_from
 * @param string    $body        the message, tags normalised
 * @param bool      $replies_own the message answers one of the agent's messages
 * @param bool      $by_app      an application wrote it, or only its mentions ask (an edit)
 * @param bool|null $by_person   a person wrote it, so @herkes counts; null reads it as !$by_app
 * @return bool
 */
function ws_agent_wake_matches($row, $body, $replies_own, $by_app = false, $by_person = null)
{
    $body = (string) $body;
    $handle = (string) ($row['handle'] ?? '');
    $app_id = (int) ($row['app_id'] ?? 0);
    $by_person = ($by_person === null) ? !$by_app : (bool) $by_person;

    $mentioned = (($handle !== '') && preg_match('/(^|[^\w@.-])@' . preg_quote($handle, '/') . '(?![\w-])/iu', $body))
        || (($app_id > 0) && (strpos($body, '<@app:' . $app_id . '>') !== false));

    if ($mentioned) {
        return true;
    }

    if ($by_person && ((string) ($row['kind'] ?? '') === 'app') && empty($row['reach_from']) && ws_message_everyone($body)) {
        return true;
    }

    $rule = (string) ($row['wake_rule'] ?? 'mention');

    if ($by_app && ($rule !== 'replies')) {
        return false;
    }

    switch ($rule) {
        case 'all':
            return trim($body) !== '';

        case 'prefix':
            $prefix = (string) ($row['wake_prefix'] ?? '');

            return ($prefix !== '') && (mb_strtolower(mb_substr(ltrim($body), 0, mb_strlen($prefix))) === mb_strtolower($prefix));

        case 'replies':
            return (bool) $replies_own;
    }

    return false;
}

/**
 * What a push door is sent: the event, the site's API address, the agent's
 * handle and the request's id. Never the words: the agent reads them with
 * its own key. Pure.
 *
 * @param string $site       the site's API address
 * @param string $handle
 * @param int    $request_id
 * @return string JSON
 */
function ws_agent_knock_body($site, $handle, $request_id)
{
    return (string) json_encode(array(
        'event'      => 'workspace.agent_request',
        'site'       => (string) $site,
        'agent'      => (string) $handle,
        'request_id' => (int) $request_id,
    ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * The headers of a webhook-form knock: JSON, the door's secret as a bearer
 * token and a signature of the body with the secret, for a receiver that
 * checks it. Pure.
 *
 * @param string $body   ws_agent_knock_body()
 * @param string $secret the door's secret, opened ('' for none)
 * @param int    $time
 * @return string[]
 */
function ws_agent_knock_headers($body, $secret, $time)
{
    $headers = array('Content-Type: application/json', 'Accept: application/json');
    $secret = (string) $secret;

    if ($secret !== '') {
        $headers[] = 'Authorization: Bearer ' . $secret;
        $headers[] = 'X-Pinegrap-Timestamp: ' . (int) $time;
        $headers[] = 'X-Pinegrap-Signature: sha256=' . hash_hmac('sha256', (int) $time . '.' . (string) $body, $secret);
    }

    return $headers;
}

/**
 * What a routine's fire address is sent for a knock: one line of text with
 * the site's API address, the agent's handle and the request's id, the form
 * ws_claude_fire() uses. Never the words of the message. Pure.
 *
 * @param string $site       the site's API address
 * @param string $handle
 * @param int    $request_id
 * @return string JSON
 */
function ws_agent_knock_routine_body($site, $handle, $request_id)
{
    return (string) json_encode(array(
        'text' => 'site: ' . (string) $site . ' · agent: @' . ltrim((string) $handle, '@') . ' · request: ' . (int) $request_id,
    ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * The headers a routine's fire address takes, as ws_claude_fire() sends
 * them, with the door's secret as the routine's token. Pure.
 *
 * @param string $secret the door's secret, opened
 * @return string[]
 */
function ws_agent_knock_routine_headers($secret)
{
    return array(
        'Authorization: Bearer ' . (string) $secret,
        'anthropic-beta: ' . WS_CLAUDE_BETA,
        'anthropic-version: 2023-06-01',
        'Content-Type: application/json',
    );
}

/**
 * The knock a door's address takes: a routine's fire address
 * (ws_claude_url_valid()) gets the routine's form, every other address the
 * signed webhook form. Pure.
 *
 * @param string $url        the door's address
 * @param string $site       the site's API address
 * @param string $handle
 * @param int    $request_id
 * @param string $secret     the door's secret, opened ('' for none)
 * @param int    $time
 * @return array routine (bool), body (string), headers (string[])
 */
function ws_agent_knock_request($url, $site, $handle, $request_id, $secret, $time)
{
    if (ws_claude_url_valid($url)) {
        return array(
            'routine' => true,
            'body'    => ws_agent_knock_routine_body($site, $handle, $request_id),
            'headers' => ws_agent_knock_routine_headers($secret),
        );
    }

    $body = ws_agent_knock_body($site, $handle, $request_id);

    return array('routine' => false, 'body' => $body, 'headers' => ws_agent_knock_headers($body, $secret, $time));
}

/**
 * The reason a refusing door gave, for the agent's row: error.message of a
 * JSON answer, else the start of the text, on one line and at most 120
 * characters ('' for none). Shown escaped. Pure.
 *
 * @param string $body the answer's body
 * @return string
 */
function ws_agent_knock_reason($body)
{
    $body = (string) $body;
    $json = json_decode($body, true);
    $text = $body;

    if (is_array($json) && is_array($json['error'] ?? null) && is_string($json['error']['message'] ?? null)) {
        $text = $json['error']['message'];
    }

    $text = trim((string) preg_replace('/\s+/u', ' ', $text));

    if ($text === '') {
        // Not UTF-8: the reason is left out rather than shown broken.
        return '';
    }

    return (mb_strlen($text) > 120) ? rtrim(mb_substr($text, 0, 119)) . '…' : $text;
}

/**
 * The sentence for a door that answered outside 2xx: a routine's refusal in
 * the words ws_claude_fire() uses, any other with the answer's own reason
 * beside the status.
 *
 * @param int    $status
 * @param string $body    the answer's body
 * @param bool   $routine the door is a routine's fire address
 * @return string
 */
function ws_agent_knock_refusal($status, $body, $routine)
{
    $status = (int) $status;

    if ($routine && in_array($status, array(401, 403, 404), true)) {
        return lang(array('string' => 'claude.ai refused the routine\'s address or token (HTTP {var:1}). Generate a new token for the routine and enter it again.', 'vars' => $status));
    }

    if ($routine && ($status === 429)) {
        return lang('The routine\'s daily run allowance is used up.');
    }

    $reason = ws_agent_knock_reason($body);

    if ($reason === '') {
        return lang(array('string' => 'The push door answered HTTP {var:1}.', 'vars' => $status));
    }

    return lang(array('string' => 'The push door answered HTTP {var:1}: {var:2}', 'vars' => array($status, $reason)));
}

/* ---------------------------------------------------------------------------
   Making the requests
   --------------------------------------------------------------------------- */

/**
 * The agents a channel's messages may wake: allowed rows of active app and
 * model agents, with their wake rule.
 *
 * @param int $channel_id
 * @return array[] ws_agents row + wake_rule, wake_prefix, tier, loop_guard
 */
function ws_agent_channel_rows($channel_id)
{
    if (!ws_agents_ready()) {
        return array();
    }

    return (array) db_items("SELECT a.*, ca.wake_rule, ca.wake_prefix, ca.tier, ca.loop_guard
        FROM ws_channel_agents ca
        INNER JOIN ws_agents a ON a.id = ca.agent_id
        WHERE ca.channel_id = '" . (int) $channel_id . "' AND ca.allowed = 1
            AND a.status = 'active' AND a.kind IN ('app', 'model')
        ORDER BY a.id");
}

/**
 * The rows that reach a discussion: its own allowed rows as they are, and
 * for an agent with no row of the discussion's own the allowed row of the
 * channel it is about, read as an ask by name only: rule mention, no
 * prefix, tier 1, loop guard on, reach_from that channel's id. A row of the
 * discussion's own decides alone, one not allowed too; an archived or
 * missing channel gives none. Pure.
 *
 * @param array[]    $own          the discussion's allowed rows (ws_agent_channel_rows())
 * @param int[]      $own_ids      every agent with a row of the discussion's own, allowed or not
 * @param array|null $parent       the channel the discussion is about
 * @param array[]    $parent_rows  that channel's allowed rows
 * @return array[] by agent id
 */
function ws_agent_reach_merge($own, $own_ids, $parent, $parent_rows)
{
    if (!is_array($parent) || ((int) ($parent['archived_at'] ?? 0) > 0) || empty($parent_rows)) {
        return $own;
    }

    $own_ids = array_map('intval', (array) $own_ids);
    $rows = $own;

    foreach ((array) $parent_rows as $row) {
        if (in_array((int) $row['id'], $own_ids, true)) {
            continue;
        }

        $row['wake_rule'] = 'mention';
        $row['wake_prefix'] = '';
        $row['tier'] = 1;
        $row['loop_guard'] = 1;
        $row['reach_from'] = (int) $parent['id'];
        $rows[] = $row;
    }

    usort($rows, function ($a, $b) {
        return (int) $a['id'] <=> (int) $b['id'];
    });

    return $rows;
}

/**
 * The agents a channel's messages may reach (ws_agent_channel_rows()); in
 * a discussion, also those the channel it is about allows, by name only
 * (ws_agent_reach_merge()). Read live, never copied.
 *
 * @param array|null $channel
 * @return array[]
 */
function ws_agent_reach_rows($channel)
{
    // No agent is woken by, or briefed on, a direct message or a talk with
    // an assistant: only their people read them (direct.php,
    // assistant_talk.php).
    if (!is_array($channel) || !ws_agents_ready() || ((string) ($channel['kind'] ?? '') === 'direct') || ws_channel_is_assistant_talk($channel)) {
        return array();
    }

    $own = ws_agent_channel_rows((int) $channel['id']);
    $parent = (function_exists('ws_thread_parent_channel') && ws_channel_is_thread($channel)) ? ws_thread_parent_channel($channel) : null;

    if (!$parent) {
        return $own;
    }

    $own_ids = (array) db_values("SELECT agent_id FROM ws_channel_agents WHERE channel_id = '" . (int) $channel['id'] . "'");

    return ws_agent_reach_merge($own, $own_ids, $parent, ws_agent_channel_rows((int) $parent['id']));
}

/**
 * ws_agent_reach_rows() of several discussions, in two queries however many
 * are asked. The discussions of one channel that hold no row of their own
 * share one list.
 *
 * @param int[] $parents discussion id => the id of the channel it is about, 0 when that is gone
 * @param array $rooms   channel id => ws_channels row of the channels they are about
 * @return array discussion id => ws_agent_reach_rows()
 */
function ws_agent_reach_rows_map($parents, $rooms)
{
    if (empty($parents)) {
        return array();
    }

    if (!ws_agents_ready()) {
        return array_fill_keys(array_keys($parents), array());
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', array_merge(array_keys($parents), array_values($parents))))));
    $own_ids = array();
    $agent_ids = array();

    foreach ((array) db_items("SELECT channel_id, agent_id, allowed, wake_rule, wake_prefix, tier, loop_guard FROM ws_channel_agents
        WHERE channel_id IN (" . implode(',', $ids) . ")") as $row) {
        $own_ids[(int) $row['channel_id']][(int) $row['agent_id']] = $row;
        $agent_ids[(int) $row['agent_id']] = (int) $row['agent_id'];
    }

    $agents = $agent_ids ? (array) db_items("SELECT * FROM ws_agents
        WHERE id IN (" . implode(',', $agent_ids) . ") AND status = 'active' AND kind IN ('app', 'model')
        ORDER BY id") : array();

    // As ws_agent_channel_rows() gives a channel's rows.
    $allowed = function ($channel_id) use ($own_ids, $agents) {
        $rows = array();

        foreach (empty($own_ids[$channel_id]) ? array() : $agents as $agent) {
            $set = $own_ids[$channel_id][(int) $agent['id']] ?? null;

            if ($set && ((int) $set['allowed'] === 1)) {
                $rows[] = $agent + array('wake_rule' => $set['wake_rule'], 'wake_prefix' => $set['wake_prefix'], 'tier' => $set['tier'], 'loop_guard' => $set['loop_guard']);
            }
        }

        return $rows;
    };

    $room_rows = array();
    $shared = array();
    $out = array();

    foreach ($parents as $channel_id => $parent_id) {
        $parent = $rooms[(int) $parent_id] ?? null;

        if (!isset($room_rows[(int) $parent_id])) {
            $room_rows[(int) $parent_id] = $parent ? $allowed((int) $parent_id) : array();
        }

        if (!empty($own_ids[(int) $channel_id])) {
            $out[$channel_id] = ws_agent_reach_merge($allowed((int) $channel_id), array_keys($own_ids[(int) $channel_id]), $parent, $room_rows[(int) $parent_id]);
            continue;
        }

        if (!isset($shared[(int) $parent_id])) {
            $shared[(int) $parent_id] = ws_agent_reach_merge(array(), array(), $parent, $room_rows[(int) $parent_id]);
        }

        $out[$channel_id] = $shared[(int) $parent_id];
    }

    return $out;
}

/**
 * The raw ws_channel_agents row that decides for an agent in a channel: its
 * own; in a discussion with none, the one of the channel it is about while
 * that channel is not archived (ws_agent_reach_merge()).
 *
 * @param array|null $channel
 * @param int        $agent_id
 * @return array|null
 */
function ws_agent_reach_row($channel, $agent_id)
{
    if (!is_array($channel)) {
        return null;
    }

    $row = ws_channel_agent_row((int) $channel['id'], (int) $agent_id);
    $parent = ($row === null) && function_exists('ws_thread_parent_channel') && ws_channel_is_thread($channel) ? ws_thread_parent_channel($channel) : null;

    if ($parent && ((int) ($parent['archived_at'] ?? 0) === 0)) {
        $row = ws_channel_agent_row((int) $parent['id'], (int) $agent_id);
    }

    return $row;
}

/**
 * One message of a reply chain as the depth brake reads it: by_agent when an
 * agent's application wrote it, or when it was written through a person's
 * OAuth connection (via_client_id): such a message is the person's in name
 * but a tool's words, and two sessions answering each other must still stop.
 * Pure.
 *
 * @param array $message ws_messages row: id, sender_kind, sender_id, via_client_id when the column is there
 * @param int[] $agent_apps the applications agents write through
 * @return array id, by_agent, sender_kind, sender_id
 */
function ws_agent_chain_entry($message, $agent_apps)
{
    $kind = (string) $message['sender_kind'];
    $sender = (int) $message['sender_id'];

    return array(
        'id'          => (int) $message['id'],
        'by_agent'    => (($kind === 'app') && in_array($sender, $agent_apps, true)) || ((int) ($message['via_client_id'] ?? 0) > 0),
        'sender_kind' => $kind,
        'sender_id'   => $sender,
    );
}

/**
 * The reply chain a message stands at the end of, newest first, each marked
 * by_agent as ws_agent_chain_entry() reads it. At most the depth brake's
 * length is read.
 *
 * @param int   $message_id
 * @param int[] $agent_apps the applications agents write through
 * @return array[] id, by_agent, sender_kind, sender_id
 */
function ws_agent_chain($message_id, $agent_apps)
{
    $chain = array();
    $id = (int) $message_id;
    $via = (function_exists('ws_claude_sessions_ready') && ws_claude_sessions_ready()) ? ', via_client_id' : '';

    while (($id > 0) && (count($chain) <= WS_AGENT_DEPTH_MAX)) {
        $message = db_item("SELECT id, parent_id, sender_kind, sender_id" . $via . " FROM ws_messages WHERE id = '" . $id . "'");

        if (!$message) {
            break;
        }

        $chain[] = ws_agent_chain_entry($message, $agent_apps);
        $id = (int) $message['parent_id'];
    }

    return $chain;
}

/**
 * After a message was written: one request for every agent of the channel it
 * wakes, within the brakes, and a knock on each push door. The agent's own
 * message never wakes it. A person's message meets the depth brake alone; an
 * application's past the hourly brake waits its turn (agent_wait.php).
 *
 * Followed mode (a discussion that follows the agent, ws_thread_follow_ask()):
 * only that agent's reaching row is read, and its name need not be written;
 * the own-message rule, the brakes and the push door stay.
 *
 * @param array  $viewer the writer (a person, or an application's owner)
 * @param array  $channel
 * @param int    $message_id
 * @param string $body tags normalised
 * @param string $followed agent:<id> | model:<id> in followed mode, '' otherwise
 * @param bool   $mentions_only only the agents the body names wake (an edit's
 *                              added tags, ws_message_ask_added()): no all,
 *                              prefix or replies rule
 * @param array  $extra state: ai_state the request carries (a tag outside a
 *                      message, ws_item_request_state()); skip: agent
 *                      values asked already by the same save; answer: a
 *                      person's answer to the agent's own question
 *                      (agent_question.php), which wakes it although the
 *                      message is its own and starts the depth count again;
 *                      flow: a flow's Ask an agent box wrote it, so nobody
 *                      did, and the box is told at once when the hour is full
 * @return string[] the agent values a request was made for
 */
function ws_agent_after_send($viewer, $channel, $message_id, $body, $followed = '', $mentions_only = false, $extra = array())
{
    if (!ws_agents_ready() || !ws_ai_schema_ready()) {
        return array();
    }

    // In a discussion also the agents its channel allows, by name only.
    $rows = ws_agent_reach_rows($channel);

    if ($followed !== '') {
        $rows = array_values(array_filter($rows, function ($row) use ($followed) {
            return ws_agent_request_value($row) === $followed;
        }));
    }

    if (empty($rows)) {
        return array();
    }

    $apps = array_values(array_filter(array_map(function ($row) {
        return (int) $row['app_id'];
    }, $rows)));
    $chain = ws_agent_chain($message_id, $apps);
    $sender = $chain[0] ?? array('sender_kind' => 'user', 'sender_id' => 0, 'by_agent' => false);
    $parent = $chain[1] ?? null;

    // A guest's line wakes no agent, in a channel shared with a guest either:
    // it is data from outside the team (workflow/agent-channel-guests.md).
    if ($sender['sender_kind'] === 'guest') {
        return array();
    }

    $by_app = ($sender['sender_kind'] === 'app') || !empty($sender['by_agent']);
    $made = array();
    $answer = !empty($extra['answer']);
    $flow = !empty($extra['flow']);
    $state = (string) ($extra['state'] ?? '');
    // A tag outside a message hangs on a card or a system line another may
    // have written: the caller is its writer.
    $person = ws_agent_wake_by_person(array(
        'by_app'        => $by_app,
        'answer'        => $answer,
        'unattended'    => $flow || ws_agent_call_unattended(),
        'item'          => ($sender['sender_kind'] === 'system') || (ws_item_of(array('ai_state' => $state)) !== null),
        'caller_person' => ws_agent_call_by_person(),
    ));

    foreach ($rows as $row) {
        $value = ws_agent_request_value($row);
        $own_app = (int) $row['app_id'];

        if (($value === '') || in_array($value, (array) ($extra['skip'] ?? array()), true)) {
            continue;
        }

        // Its own words never wake it.
        if (!$answer && ($own_app > 0) && ($sender['sender_kind'] === 'app') && ($sender['sender_id'] === $own_app)) {
            continue;
        }

        $replies_own = $parent && ($own_app > 0) && ($parent['sender_kind'] === 'app') && ($parent['sender_id'] === $own_app);

        // Only a mention matches an application's words (ws_agent_wake_matches()).
        if (($followed === '') && !ws_agent_wake_matches($row, $body, $replies_own && !$mentions_only, $by_app || $mentions_only, !$by_app)) {
            continue;
        }

        // The hour holds only the wakes no person caused (agent_wait.php).
        $brake = ws_agent_brake($answer ? 0 : ws_agent_chain_depth($chain), $person ? 0 : ws_agent_hour_count($value), ws_agent_hourly_max($row));
        $plan = ws_agent_wake_plan($person, $flow, $brake, !$person && !$flow && (ws_agent_wait_count($value, (int) $channel['id']) > 0));

        if (($plan === 'wait') || ($plan === 'join')) {
            ws_agent_wait_add($value, (int) $channel['id'], (int) $message_id, (int) $viewer['id'], $state);
        }

        // The hour has room again: this message goes with those before it.
        if ($plan === 'join') {
            if (in_array((int) $message_id, ws_agent_waiting_turn(ws_agent_wait_value($value)), true)) {
                $made[] = $value;
            }

            continue;
        }

        if ($plan !== 'make') {
            $line = ($plan === 'wait')
                ? lang(array('string' => '@{var:1} was woken too often in the last hour: the message waits and is given to it once the hour has room.', 'vars' => (string) $row['handle']))
                : (($brake === 'depth')
                ? lang(array('string' => '@{var:1} was not woken: agents have answered one another too many times in a row. A person\'s message starts the count again.', 'vars' => (string) $row['handle']))
                : lang(array('string' => '@{var:1} was not woken: it was woken too often in the last hour.', 'vars' => (string) $row['handle'])));
            $by_agent = $by_app || ($plan === 'wait');

            // Between agents the line is said once, not under every message
            // of a chain that goes on without the braked agent.
            $said = $by_agent && ((int) db_value("SELECT COUNT(*) FROM ws_messages
                WHERE channel_id = '" . (int) $channel['id'] . "' AND sender_kind = 'system' AND body = '" . e($line) . "'
                    AND created_at > '" . (time() - 3600) . "'") > 0);

            if (ws_agent_brake_line_due($by_agent, $said)) {
                ws_message_system((int) $channel['id'], $line);
            }

            continue;
        }

        // A model assistant that lacks its key or its application cannot
        // answer: said now, where a request would wait a day to fail.
        if (((string) $row['kind'] === 'model') && (ws_model_agent_lack($row) !== '')) {
            ws_agent_unready_line($row, $channel, $by_app);
            continue;
        }

        list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

        db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, mcp_task_note, created_at" . $pv_column . (($state !== '') ? ', ai_state' : '') . ")
            VALUES ('" . (int) $channel['id'] . "', '" . (int) $message_id . "', '" . (int) $viewer['id'] . "', 'queued', '" . e($value) . "', '" . ws_agent_wake_cause($person) . "', '" . time() . "'" . $pv_value
            . (($state !== '') ? ", '" . e($state) . "'" : '') . ")");

        $request_id = (int) mysqli_insert_id(db::$con);

        if ($request_id <= 0) {
            continue;
        }

        $made[] = $value;

        if (((string) $row['kind'] === 'app') && ((string) $row['door_kind'] === 'push')) {
            ws_agent_knock($row, $request_id);
        }
    }

    if (!empty($made)) {
        ws_message_touch($message_id);
    }

    return $made;
}

/**
 * The line under a message that asked a model assistant which is not set up:
 * the setup card's words (assistant_setup.php). Between agents once an hour,
 * as a braked wake's line.
 *
 * @param array $row     the assistant's raw row
 * @param array $channel
 * @param bool  $by_app  an application wrote the message
 */
function ws_agent_unready_line($row, $channel, $by_app)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');

    $line = ws_setup_sentence($row);
    $said = $by_app && ((int) db_value("SELECT COUNT(*) FROM ws_messages
        WHERE channel_id = '" . (int) $channel['id'] . "' AND sender_kind = 'system' AND body = '" . e($line) . "'
            AND created_at > '" . (time() - 3600) . "'") > 0);

    if (ws_agent_brake_line_due($by_app, $said)) {
        ws_message_system((int) $channel['id'], $line);
    }
}

/**
 * Is a braked wake's system line written? Under a person's message every
 * time; between agents once an hour in the channel, as the same line said
 * already stands for the whole chain. Pure.
 *
 * @param bool $by_app an application wrote the message
 * @param bool $said   the same line was written in the channel this hour
 * @return bool
 */
function ws_agent_brake_line_due($by_app, $said)
{
    return !$by_app || !$said;
}

/**
 * After an application's message was written (an agent's message with its
 * key, an agent's answer, a message through an OAuth connection): only the
 * registry's agents it names or answers are woken, within the brakes.
 * Claude, Pinegrap AI and the MCP aliases are never asked by an
 * application's words. ws_message_ask_assistants()'s shape, for
 * ws_api_assistants_carry_on().
 *
 * @param array  $viewer the writer (the application's owner, or the person it writes through)
 * @param array  $channel
 * @param int    $message_id
 * @param string $body as written
 * @param string[] $skip agents that have a request for the message already
 * @return array claude, agent, ai (false), agents, models
 */
function ws_agent_after_app_send($viewer, $channel, $message_id, $body, $skip = array())
{
    $woken = ws_agent_after_send($viewer, $channel, $message_id, ws_tokens_normalise(trim((string) $body)), '', false, array('skip' => $skip));

    return array(
        'claude' => false,
        'agent'  => false,
        'ai'     => false,
        'agents' => $woken,
        'models' => !empty(array_filter($woken, function ($value) {
            return strpos($value, 'model:') === 0;
        })),
    );
}

/**
 * The application that asked a request: the writer of the asking message
 * when an application wrote it, 0 for a person (or a wake). Pure.
 *
 * @param array|null $message ws_messages row: sender_kind, sender_id
 * @return int
 */
function ws_agent_asker_app($message)
{
    return (is_array($message) && ((string) ($message['sender_kind'] ?? '') === 'app')) ? (int) $message['sender_id'] : 0;
}

/**
 * How the asking application is named: its agent's @handle and name when it
 * is a registry agent's, else the application's own name. Pure.
 *
 * @param int    $app_id
 * @param array  $tags     ws_agent_tags(): app_id => handle, name
 * @param string $app_name the application's name in api_apps
 * @return array app_id, handle ('' when no agent), name
 */
function ws_agent_asker_named($app_id, $tags, $app_name)
{
    $tag = $tags[(int) $app_id] ?? null;
    $name = trim((string) ($tag['name'] ?? ''));

    return array(
        'app_id' => (int) $app_id,
        'handle' => $tag ? (string) $tag['handle'] : '',
        'name'   => ($name !== '') ? $name : trim((string) $app_name),
    );
}

/**
 * The asking application of a request, named, or null when a person asked.
 *
 * @param array      $row  ws_ai_requests
 * @param array|null $apps id => name of the applications, when read for a list
 * @return array|null app_id, handle, name
 */
function ws_agent_request_asker_app($row, $apps = null)
{
    $app_id = ((int) ($row['message_id'] ?? 0) > 0) ? ws_agent_asker_app(ws_message($row['message_id'])) : 0;

    if ($app_id <= 0) {
        return null;
    }

    return ws_agent_asker_named($app_id, function_exists('ws_agent_tags') ? ws_agent_tags() : array(),
        ($apps === null) ? (string) db_value("SELECT name FROM api_apps WHERE id = '" . $app_id . "'") : (string) ($apps[$app_id] ?? ''));
}

/**
 * The asking agent's row in the channel an answer goes to, read as requests
 * are made (ws_agent_reach_rows()): null when a person asked, when the asker
 * is the answering agent itself, or when it is paused or no longer allowed
 * there (an answer would wake it nowhere, and nothing is refused).
 *
 * @param array $channel where the answer is written
 * @param array $row     ws_ai_requests
 * @param array $agent   the answering agent
 * @return array|null
 */
function ws_agent_answer_asker_row($channel, $row, $agent)
{
    $app_id = ((int) ($row['message_id'] ?? 0) > 0) ? ws_agent_asker_app(ws_message($row['message_id'])) : 0;

    if (($app_id <= 0) || ($app_id === (int) ($agent['app_id'] ?? 0))) {
        return null;
    }

    foreach (ws_agent_reach_rows($channel) as $reach) {
        if ((int) $reach['app_id'] === $app_id) {
            return $reach;
        }
    }

    return null;
}

/**
 * Why an application agent's answer to another agent is refused: the words
 * would not wake the agent that asked. Asked of the rule that makes requests
 * (ws_agent_wake_matches()), as an answer to the asker's message written by
 * an application, so the refusal and the wake cannot disagree: an asker
 * under "When mentioned" needs its name, one under "Replies to its
 * messages" is reached without it. Pure.
 *
 * @param array|null $asker the asker's channel-agent row (ws_agent_answer_asker_row()), null for none
 * @param string     $body  the answer, tags normalised
 * @return string '' when the answer may be written
 */
function ws_agent_answer_wake_refusal($asker, $body)
{
    if (!is_array($asker) || ws_agent_wake_matches($asker, $body, true, true)) {
        return '';
    }

    return lang(array('string' => 'This answer would not wake @{var:1}, which asked: it wakes only when it is named. Begin the answer with @{var:1}, or close the request with no_answer.', 'vars' => (string) $asker['handle']));
}

/**
 * The text an agent's answer (or its reason for giving up) is written with:
 * the person who asked is mentioned in front unless the text names them; a
 * wake and an application's request mention nobody, as the asking agent is
 * woken only when the text names it.
 *
 * @param string $text
 * @param int    $requested_by
 * @param bool   $plain a wake or a request an application asked
 * @return string
 */
function ws_agent_answer_text($text, $requested_by, $plain)
{
    if ($plain) {
        return (string) $text;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_mention.php');

    return ws_answer_mentioned($text, (int) $requested_by);
}

/* ---------------------------------------------------------------------------
   The push door
   --------------------------------------------------------------------------- */

/**
 * One POST to a push door's address, for a knock and for the trial knock of
 * a door an agent sets. The address is checked on every call and cURL is
 * pinned to the one that was checked, so a name that leads into the site's
 * own network, now or later, is not called; no redirect is followed.
 *
 * @param string   $url
 * @param string   $body
 * @param string[] $headers
 * @return array status (0 for no answer), body, error (a sentence, '' when the door answered)
 */
function ws_agent_door_call($url, $body, $headers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    if (!function_exists('curl_init')) {
        return array('status' => 0, 'body' => '', 'error' => lang('This server cannot make outgoing HTTPS requests (cURL is missing).'));
    }

    return ws_agent_door_call_outcome(pg_curl_run('POST', (string) $url, array(
        'body'            => (string) $body,
        'headers'         => $headers,
        'connect_timeout' => WS_AGENT_KNOCK_CONNECT_TIMEOUT,
        'timeout'         => WS_AGENT_KNOCK_TIMEOUT,
        'user_agent'      => 'Pinegrap/' . (defined('VERSION') ? VERSION : '') . ' (workspace-agent)',
        'check_address'   => true,
        'cap'             => WS_AGENT_KNOCK_ANSWER_MAX,
    )));
}

/**
 * What a call of a push door came to. An answer cut at the most that is read
 * is still an answer; an address refused before the call has no cURL error
 * number and its reason in error. Pure but for lang().
 *
 * @param array $answer pg_curl_run()
 * @return array status, body, error
 */
function ws_agent_door_call_outcome($answer)
{
    if ((int) ($answer['capped_status'] ?? 0) > 0) {
        return array('status' => (int) $answer['capped_status'], 'body' => '', 'error' => '');
    }

    if (((int) $answer['errno'] !== 0) || ((int) $answer['status'] === 0)) {
        $reason = ((int) $answer['errno'] !== 0) ? (string) $answer['error'] : lang((string) $answer['error']);

        return array('status' => 0, 'body' => '', 'error' => lang(array('string' => 'The push door could not be reached: {var:1}', 'vars' => mb_substr($reason, 0, 150))));
    }

    return array('status' => (int) $answer['status'], 'body' => (string) $answer['body'], 'error' => '');
}

/**
 * Knocks an agent's push door for a request: the ids and the site's address,
 * in the form the door's address takes (ws_agent_knock_request()). The outcome goes on the agent's row; a
 * failure is tried again by ws_agent_knocks_retry().
 *
 * @param array $agent the raw ws_agents row
 * @param int   $request_id
 * @return bool the door answered 2xx
 */
function ws_agent_knock($agent, $request_id)
{
    // A request whose message is being edited is knocked when the hold ends
    // (edit_hold.php); so is one asked by a file that more files of its
    // send follow, held once it is queued (ws_file_group_follow_after()).
    if ((function_exists('ws_edit_hold_request_held') && ws_edit_hold_request_held($request_id))
        || (function_exists('ws_file_group_sending') && ws_file_group_sending())) {
        return true;
    }

    $now = time();
    $knock = ws_agent_knock_request((string) $agent['door_url'], ws_claude_api_base(), (string) $agent['handle'], (int) $request_id,
        ws_agent_unseal($agent['door_secret_sealed'] ?? ''), $now);
    $error = '';

    if (ws_agent_door_problem('push', (string) $agent['door_url']) !== '') {
        $error = lang('The push door has no valid https address.');
    } else {
        $answer = ws_agent_door_call((string) $agent['door_url'], $knock['body'], $knock['headers']);
        $error = $answer['error'];

        if (($error === '') && (($answer['status'] < 200) || ($answer['status'] >= 300))) {
            $error = ws_agent_knock_refusal($answer['status'], $answer['body'], $knock['routine']);
        }
    }

    if ($error === '') {
        db("UPDATE ws_agents SET door_failures = 0, door_error = '', door_last_knock = '" . $now . "' WHERE id = '" . (int) $agent['id'] . "'");
        return true;
    }

    db("UPDATE ws_agents SET door_failures = door_failures + 1, door_error = '" . e(mb_substr($error, 0, 250)) . "', door_last_knock = '" . $now . "'
        WHERE id = '" . (int) $agent['id'] . "'");

    return false;
}

/**
 * The app agents' requests queued and never claimed within a day. Pure.
 *
 * @param int $now
 * @return string SQL condition on ws_ai_requests
 */
function ws_agent_queue_expired_where($now)
{
    return "agent LIKE 'agent:%' AND status IN ('queued', 'sent') AND created_at < '" . ((int) $now - WS_AI_QUEUE_TTL) . "'";
}

/**
 * The app agents' claimed requests claimed a day ago or more: the rows
 * ws_agent_request_stalled() then decides by their last note. Pure.
 *
 * @param int $now
 * @return string SQL condition on ws_ai_requests
 */
function ws_agent_queue_stalled_where($now)
{
    return "agent LIKE 'agent:%' AND status = 'running' AND claimed_at < '" . ((int) $now - WS_AI_QUEUE_TTL) . "'";
}

/**
 * Whether a claimed request's agent has been silent for a day: no sign of
 * life since the later of the claim and its last progress note. An agent may
 * work for hours, and each note starts the day again, so only one that is
 * gone is closed. Pure.
 *
 * @param array $row ws_ai_requests: status, claimed_at, ai_state
 * @param int   $now
 * @return bool
 */
function ws_agent_request_stalled($row, $now)
{
    if (((string) ($row['status'] ?? '') !== 'running') || ((int) ($row['claimed_at'] ?? 0) <= 0)) {
        return false;
    }

    $note = ws_agent_progress_of($row);
    $last = max((int) $row['claimed_at'], $note ? (int) $note['at'] : 0);

    return $last < ((int) $now - WS_AI_QUEUE_TTL);
}

/**
 * Whether the message that asked a request was deleted: nothing is left to
 * claim or answer, and an answer or a reason would stand under a deleted
 * message. A wake, a task run and a flow job have their own checks. Pure.
 *
 * @param array      $row     ws_ai_requests: message_id, task_id, assist_job_id
 * @param array|null $message the asking message as read now
 * @return bool
 */
function ws_agent_request_message_deleted($row, $message)
{
    if (((int) ($row['message_id'] ?? 0) <= 0) || ((int) ($row['task_id'] ?? 0) > 0) || ((int) ($row['assist_job_id'] ?? 0) > 0)) {
        return false;
    }

    return is_array($message) && ((int) ($message['deleted_at'] ?? 0) > 0);
}

/**
 * Cancels the app agents' requests no one claimed within a day, as the
 * other assistants' are: under a message the line says so; a wake has no
 * message and closes silently. Then closes as failed the claimed ones whose
 * agent has been silent for a day (ws_agent_request_stalled()).
 *
 * @param int|null $now
 */
function ws_agent_queue_expire($now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $where = ws_agent_queue_expired_where($now);

    foreach ((array) db_items("SELECT id, message_id FROM ws_ai_requests WHERE " . $where . " LIMIT 200") as $row) {
        db("UPDATE ws_ai_requests SET status = 'cancelled', error = '" . e(lang('The agent did not take it within a day.')) . "'
            WHERE id = '" . (int) $row['id'] . "' AND " . $where);

        if (mysqli_affected_rows(db::$con) < 1) {
            continue;
        }

        // The open screens redraw the line under the message only when
        // the message is stamped.
        if ((int) $row['message_id'] > 0) {
            ws_message_touch((int) $row['message_id']);
        }

        // A flow's agent box waiting on it goes on now, not at its hourly look.
        if (function_exists('ws_step_agent_request_closed')) {
            ws_step_agent_request_closed((int) $row['id']);
        }
    }

    foreach ((array) db_items("SELECT id, agent, channel_id, message_id, status, claimed_at, ai_state FROM ws_ai_requests WHERE " . ws_agent_queue_stalled_where($now) . " LIMIT 200") as $row) {
        if (!ws_agent_request_stalled($row, $now)) {
            continue;
        }

        // Closed only over the state it was decided on: a note, an answer
        // or a person's Cancel since the read wins, and a late answer then
        // gets 409 closed.
        $state = ($row['ai_state'] === null) ? 'ai_state IS NULL' : "ai_state = '" . e((string) $row['ai_state']) . "'";

        db("UPDATE ws_ai_requests SET status = 'failed', error = '" . e(lang('The agent did not finish it within a day.')) . "', reply_message_id = 0, answered_at = '" . $now . "'
            WHERE id = '" . (int) $row['id'] . "' AND status = 'running' AND " . $state);

        if (mysqli_affected_rows(db::$con) < 1) {
            continue;
        }

        ws_agent_progress_clear((int) $row['id']);

        // The eye off, which stamps the message so open screens redraw its
        // line; a wake or a task run has no message and closes silently.
        if ((int) $row['message_id'] > 0) {
            $parsed = ws_agent_request_parse((string) $row['agent']);
            $app_id = $parsed ? (int) db_value("SELECT app_id FROM ws_agents WHERE id = '" . (int) $parsed['id'] . "'") : 0;
            ws_agent_react($app_id, (int) $row['message_id'], '👀', false);
        }

        if (function_exists('ws_step_agent_request_closed')) {
            ws_step_agent_request_closed((int) $row['id']);
        }

        ws_claude_added_settle($row);
    }
}

/**
 * Cancels the app agents' requests left unclaimed for a day, then knocks
 * again on the push doors that failed and still have requests queued, each
 * once its wait (ws_model_hold_seconds()) is over. Called with the queue's
 * other work, by the screens waiting and the hourly job.
 */
function ws_agent_knocks_retry()
{
    static $done = false;

    if ($done || !ws_agents_ready() || !ws_ai_schema_ready()) {
        return;
    }

    $done = true;
    ws_agent_queue_expire();
    ws_agent_waiting_hand_over();

    if (function_exists('ws_edit_hold_expire')) {
        ws_edit_hold_expire();
    }

    foreach ((array) db_items("SELECT * FROM ws_agents WHERE kind = 'app' AND status = 'active' AND door_kind = 'push' AND door_failures > 0 LIMIT 20") as $agent) {
        if (((int) $agent['door_last_knock'] + ws_model_hold_seconds((int) $agent['door_failures'])) > time()) {
            continue;
        }

        $request_id = (int) db_value("SELECT id FROM ws_ai_requests WHERE agent = '" . e(ws_agent_request_value($agent)) . "' AND status = 'queued'"
            . (function_exists('ws_edit_hold_free_sql') ? ws_edit_hold_free_sql() : '') . " ORDER BY id DESC LIMIT 1");

        if ($request_id > 0) {
            ws_agent_knock($agent, $request_id);
        }
    }
}

/**
 * Marks a message for an agent's application: the eye while it works, the
 * tick when it answered.
 *
 * @param int    $app_id
 * @param int    $message_id
 * @param string $emoji
 * @param bool   $on
 */
function ws_agent_react($app_id, $message_id, $emoji, $on)
{
    // An earlier version of a cleared conversation is kept as it was: no
    // mark is left or taken back there, and the message is not touched.
    if (((int) $message_id > 0) && function_exists('ws_message_kept') && ws_message_kept((int) $message_id)) {
        return;
    }

    if (((int) $message_id <= 0) || ((int) $app_id <= 0) || !ws_interact_ready()) {
        if ((int) $message_id > 0) {
            ws_message_touch($message_id);
        }

        return;
    }

    if ($on) {
        db("INSERT IGNORE INTO ws_reactions (message_id, sender_kind, sender_id, emoji, created_at)
            VALUES ('" . (int) $message_id . "', 'app', '" . (int) $app_id . "', '" . e($emoji) . "', '" . time() . "')");
    } else {
        db("DELETE FROM ws_reactions
            WHERE message_id = '" . (int) $message_id . "' AND sender_kind = 'app' AND sender_id = '" . (int) $app_id . "' AND emoji = '" . e($emoji) . "'");
    }

    ws_message_touch($message_id);
}

/**
 * Why an agent may not leave this emoji on the message that asked it, '' when
 * it may: one emoji (ws_reaction_valid()), on a message, never one the
 * agent's own application wrote, never one in an earlier version of a
 * cleared conversation. Rights and the message's reaction limit are
 * ws_reaction_check()'s. Pure.
 *
 * @param string     $emoji
 * @param array|null $message the asking message: id, sender_kind, sender_id
 * @param int        $app_id  the agent's application
 * @param bool       $in_past ws_message_in_past() of the asking message
 * @return string
 */
function ws_agent_emoji_problem($emoji, $message, $app_id, $in_past = false)
{
    if (!ws_reaction_valid(trim((string) $emoji))) {
        return lang('That is not an emoji.');
    }

    if (!is_array($message) || ((int) ($message['id'] ?? 0) <= 0)) {
        return lang('No message asked this request, so there is nothing to leave an emoji on.');
    }

    if (((string) ($message['sender_kind'] ?? '') === 'app') && ((int) ($message['sender_id'] ?? 0) === (int) $app_id)) {
        return lang('An agent leaves no emoji on its own message.');
    }

    if ($in_past) {
        return lang('This message is in an earlier version of the conversation, which is kept as it was.');
    }

    return '';
}

/* ---------------------------------------------------------------------------
   The brief
   --------------------------------------------------------------------------- */

/**
 * The loop-guard text every brief carries unless the channel's row switched
 * it off: when not to answer, and to check in on a schedule rather than
 * keep a conversation going. Guidance only: the depth and hourly brakes
 * hold in code either way. Pure.
 *
 * @return string[]
 */
function ws_agent_loop_guard_lines()
{
    return array(
        'Before you answer:',
        '- Answer only when the message needs something from you. An acknowledgement, a thank-you or an answer to an answer needs nothing: close the request with no_answer.',
        '- You may leave one fitting emoji on the message that asked you, beside your text or in place of it: a celebration for good news, a heart for thanks, a thumbs up for "done". At most one per request, never on your own message.',
        '- Do not answer another agent unless it asked you something.',
        '- After a few exchanges with other agents, stop and wait for a person.',
        '- Check in on a schedule (POST /workspace/agent-wake) rather than staying in the conversation.',
    );
}

/**
 * The tools part of a brief: the site's MCP address, the key's scopes and
 * the routes that close the request. Pure.
 *
 * @param string   $mcp        the MCP server's address
 * @param string[] $scopes     the scopes of the agent's key
 * @param int      $request_id
 * @return string[]
 */
function ws_agent_brief_tool_lines($mcp, $scopes, $request_id)
{
    $scopes = array_values(array_filter(array_map('strval', (array) $scopes), 'strlen'));
    sort($scopes);

    return array(
        'Tools: the site\'s MCP server at ' . $mcp . ' and the same routes over HTTP, both with your own key. Your own routes (/workspace/agent-instructions, /workspace/agent-requests, /workspace/agent-wake, /workspace/agent-report) are tools there for your own key only, named after the route (workspace_agent_requests_answer for POST /workspace/agent-requests/{id}/answer); GET /workspace/agent-feedback is HTTP only.',
        'Your key\'s scopes: ' . ($scopes ? implode(', ', $scopes) : 'none') . '.',
        'Close this request with POST /workspace/agent-requests/' . (int) $request_id . '/answer (text, or no_answer true; emoji adds one emoji to the asking message, with either), or give it up with POST /workspace/agent-requests/' . (int) $request_id . '/fail (reason).',
    );
}

/**
 * The place lines of a wake request's brief: the schedule that woke the
 * agent and where it can write. Pure.
 *
 * @param array    $wake     ws_agent_wake_of()
 * @param array    $channels id, name of the channels the agent is allowed in
 * @param int      $channel_id the request's channel, 0 for none
 * @return string[]
 */
function ws_agent_brief_wake_lines($wake, $channels, $channel_id)
{
    $lines = array(($wake['kind'] === 'every')
        ? 'Your schedule woke you (a wake every few minutes); no message asked.'
        : 'Your one-time scheduled wake has come; no message asked.');
    $names = array();

    foreach ((array) $channels as $channel) {
        $names[(int) $channel['id']] = '#' . trim(str_replace(array("\r", "\n"), ' ', (string) $channel['name'])) . ' (id ' . (int) $channel['id'] . ')';
    }

    // The request's own channel, which the answer goes into, by its id:
    // the agent may have been added to another since the wake was made.
    if ((int) $channel_id > 0) {
        $lines[] = 'Your answer goes into your channel ' . ($names[(int) $channel_id] ?? '(id ' . (int) $channel_id . ')') . '.';
    } elseif ($names) {
        $lines[] = 'Your channels: ' . implode(', ', $names) . '. Write where you need with workspace.messages.create, then close this request with no_answer.';
    } else {
        $lines[] = 'You are in no channel now: close this request with no_answer.';
    }

    return $lines;
}

/**
 * The asking application as the brief names it. Pure.
 *
 * @param array $asker ws_agent_asker_named()
 * @return string
 */
function ws_agent_brief_asker_name($asker)
{
    $name = trim(str_replace(array("\r", "\n"), ' ', (string) $asker['name']));
    $handle = ((string) $asker['handle'] !== '') ? '@' . $asker['handle'] : '';

    if ($handle === '') {
        return 'the application ' . (($name !== '') ? $name : '#' . (int) $asker['app_id']);
    }

    return 'the agent ' . $handle . (($name !== '') ? ' (' . $name . ')' : '');
}

/**
 * What the brief says of a request an application asked: no person asked,
 * and the answer wakes the asker only when it names it. Pure.
 *
 * @param array $asker ws_agent_asker_named()
 * @return string[]
 */
function ws_agent_brief_asker_lines($asker)
{
    $who = ws_agent_brief_asker_name($asker);
    $tag = '<@app:' . (int) $asker['app_id'] . '>';
    $name = ((string) $asker['handle'] !== '') ? '@' . $asker['handle'] . ' or ' . $tag : $tag;

    return array(
        'This request comes from ' . $who . ', not from a person. Your answer wakes it only when it names ' . $name . ' (or when its rule wakes it on answers to its messages); close the request with no_answer when nothing needs saying.',
    );
}

/**
 * The "Who wakes here" block of a brief: for each other active, allowed
 * agent the place reaches, what the reader's own words do to it, asked of
 * ws_agent_wake_matches() as an application writes, so the block cannot
 * say other than what happens. Then the agent a discussion follows, Claude
 * and Pinegrap AI where a person may ask them, and for a person's request
 * that the answer tells the person itself. At most twelve agents and
 * 1,000 characters; what is cut is counted. Pure.
 *
 * @param array[]    $rows       ws_agent_reach_rows()
 * @param array      $reader     the reading agent's row: id, handle
 * @param array|null $follow     the discussion's followed agent: handle ('@x'), registry (bool)
 * @param string[]   $assistants 'Claude', 'Pinegrap AI': those a person may ask there
 * @param bool       $by_person  a person asked the request
 * @return string[]
 */
function ws_agent_brief_who_wakes_lines($rows, $reader, $follow = null, $assistants = array(), $by_person = false)
{
    $max_chars = 1000;
    $max_agents = 12;
    $reader_id = (int) ($reader['id'] ?? 0);
    $reader_handle = (string) ($reader['handle'] ?? '');
    $head = 'Who wakes here (what your own words do to the other agents of this place):';
    $agents = array();

    foreach ((array) $rows as $row) {
        if (((int) $row['id'] === $reader_id) || ((string) ($row['status'] ?? 'active') !== 'active') || (isset($row['allowed']) && ((int) $row['allowed'] !== 1))) {
            continue;
        }

        $handle = (string) ($row['handle'] ?? '');
        $tag = ($handle !== '') ? '@' . $handle : '<@app:' . (int) ($row['app_id'] ?? 0) . '>';

        // The same function that decides the wake, with an application's words.
        if (!ws_agent_wake_matches($row, $tag, false, true)) {
            continue;
        }

        $name = trim(preg_replace('/\s+/u', ' ', (string) ($row['name'] ?? '')));
        $name = (mb_strlen($name) > 40) ? rtrim(mb_substr($name, 0, 39)) . '…' : $name;
        $agents[] = '- ' . $tag . (($name !== '') ? ' (' . $name . ')' : '') . ': '
            . (ws_agent_wake_matches($row, '', true, true) ? 'wakes when you name it or answer one of its messages.' : 'wakes when you name it.');
    }

    $tail = array();

    if (is_array($follow) && ((string) ($follow['handle'] ?? '') !== '')) {
        $followed = (string) $follow['handle'];

        if (!empty($follow['registry']) && ($reader_handle !== '') && (strcasecmp($followed, '@' . $reader_handle) === 0)) {
            $tail[] = 'This discussion follows you: a person\'s message here reaches you with no name.';
        } else {
            $tail[] = 'This discussion follows ' . $followed . ': a person\'s message here reaches it with no name; '
                . (!empty($follow['registry']) ? 'your own words still wake it only as said above.' : 'your words never ask it.');
        }
    }

    $assistants = array_values(array_filter(array_map('strval', (array) $assistants)));

    if ($assistants) {
        $tail[] = (count($assistants) > 1)
            ? implode(' and ', $assistants) . ' are asked here by a person only: your words never ask them.'
            : $assistants[0] . ' is asked here by a person only: your words never ask it.';
    }

    if ($by_person) {
        $tail[] = 'A person asked: your answer is written under their message and tells them itself, so do not name them again.';
    }

    // An agent's @herkes rings the room's people only (ws_agent_wake_matches()).
    $tail[] = ws_agent_everyone_wakes_no_agent_line();

    if (!$agents) {
        return array_merge(array($head, 'No other agent is reached here: your words wake no agent.'), $tail);
    }

    $fixed = mb_strlen($head) + 1 + mb_strlen(implode("\n", $tail)) + ($tail ? 1 : 0);
    $count_line = function ($n) {
        return '- ' . $n . ' more agent' . (($n === 1) ? ' is' : 's are') . ' reached here.';
    };
    $shown = array();
    $total = count($agents);

    foreach ($agents as $i => $line) {
        $left = $total - $i - 1;
        $room = $max_chars - $fixed - mb_strlen(implode("\n", $shown)) - ($shown ? 1 : 0) - mb_strlen($line) - 1;

        if ((count($shown) >= $max_agents) || ($room < ($left ? mb_strlen($count_line($left)) + 1 : 0))) {
            break;
        }

        $shown[] = $line;
    }

    $cut = $total - count($shown);

    while ($cut > 0 && ($fixed + mb_strlen(implode("\n", $shown)) + 1 + mb_strlen($count_line($cut)) + 1) > $max_chars) {
        array_pop($shown);
        $cut++;
    }

    if ($cut > 0) {
        $shown[] = $count_line($cut);
    }

    return array_merge(array($head), $shown, $tail);
}

/**
 * The sentence that tells an agent its @herkes wakes no agent: an
 * application's tag rings the room's people only (ws_agent_wake_matches()).
 * Said in the instructions beside the naming line and at the end of the
 * brief's "Who wakes here" block. Pure.
 *
 * @return string
 */
function ws_agent_everyone_wakes_no_agent_line()
{
    return '@herkes or @everyone written by an application rings every person of the room and wakes no agent; to reach agents, name each one.';
}

/**
 * The agent a discussion follows, as the who-wakes block takes it: its
 * handle and whether it is a registry agent; null outside a discussion or
 * when it follows nobody.
 *
 * @param array|null $channel
 * @return array|null handle, registry
 */
function ws_agent_brief_followed($channel)
{
    if (!is_array($channel) || !ws_channel_is_thread($channel) || !function_exists('ws_thread_follow_agent')) {
        return null;
    }

    $key = ws_thread_follow_agent((int) $channel['id']);
    $handle = ($key !== '') ? ws_thread_follow_handle($key, $channel) : '';

    return ($handle !== '') ? array('handle' => $handle, 'registry' => ws_thread_follow_is_registry($key)) : null;
}

/**
 * Claude and Pinegrap AI where a person may ask them in this channel: the
 * who-wakes block says an application's words never ask them.
 *
 * @param array|null $channel
 * @return string[]
 */
function ws_agent_brief_assistants($channel)
{
    if (!is_array($channel)) {
        return array();
    }

    $names = array();

    if (function_exists('ws_claude_ready') && ws_claude_ready() && ws_claude_channel_allowed($channel)) {
        $names[] = 'Claude';
    }

    if (function_exists('ws_ai_ready') && ws_ai_ready() && ws_ai_channel_allowed($channel)) {
        $names[] = 'Pinegrap AI';
    }

    return $names;
}

/**
 * What the brief says of a task handed to the agent (delegation.php): the
 * task as the person who asked reads it, inside a data block, the runs
 * before this one, and where the answer goes: on the task as the run's
 * note, never as a message. Pure.
 *
 * @param array   $read        ws_ai_task_present(): number, title, description, status, priority, due_date, assignees, notes
 * @param bool    $handed_over the task is handed to this agent (not only asked)
 * @param array[] $earlier     ws_task_delegation_context()'s earlier: agent, asked_by, instruction, answer, error
 * @param int     $task_id
 * @param int     $request_id
 * @param bool    $reads_tasks the agent's key holds tasks:read
 * @return string[]
 */
function ws_agent_brief_task_lines($read, $handed_over, $earlier, $task_id, $request_id, $reads_tasks)
{
    $lines = array($handed_over
        ? 'The task ' . (string) $read['number'] . ' was handed to you: work on it and report what you did, what you found and what you need from a person to go on. The people on the task stay responsible for it.'
        : 'You were asked on the task ' . (string) $read['number'] . '. The people on the task stay responsible for it.');

    $task = array(
        'Title: ' . (string) $read['title'],
        'Status: ' . (string) $read['status'] . (((string) ($read['priority'] ?? '') !== '') ? ' · priority ' . (string) $read['priority'] : '') . (!empty($read['due_date']) ? ' · due ' . (string) $read['due_date'] : ''),
        'Assignees: ' . (empty($read['assignees']) ? 'nobody' : implode(', ', (array) $read['assignees'])),
    );

    if (trim((string) ($read['description'] ?? '')) !== '') {
        $task[] = 'Description: ' . (string) $read['description'];
    }

    foreach ((array) ($read['notes'] ?? array()) as $note) {
        $task[] = 'Note: ' . (string) $note;
    }

    if (!empty($read['notes_left_out'])) {
        $task[] = '(' . (string) $read['notes_left_out'] . ')';
    }

    foreach ((array) $earlier as $run) {
        $task[] = 'Earlier run (' . (string) $run['agent'] . ', asked by ' . (string) $run['asked_by'] . '): ' . (string) $run['instruction']
            . ((string) $run['answer'] !== '' ? ' · answered: ' . (string) $run['answer'] : '')
            . ((string) $run['error'] !== '' ? ' · failed: ' . (string) $run['error'] : '');
    }

    $lines[] = pg_ai_data_block('task', implode("\n", $task));

    // The task's own route asks for the scope; the block above is given without.
    if ($reads_tasks) {
        $lines[] = 'Read it whole with GET /workspace/tasks/' . (int) $task_id . '.';
    }

    $lines[] = 'Your answer is written on the task as this run\'s note (POST /workspace/agent-requests/' . (int) $request_id . '/answer with text), not as a message in the channel; give it up with /fail (reason). A person may stop the run at any time: the request then answers 409 closed.';

    return $lines;
}

/**
 * What an app agent is told before it starts on a request: who it is, now,
 * who asked, where, the request inside a data block (a wake's note), the
 * channel's memory, the loop-guard text unless the channel switched it off,
 * its tools, the language of the answer and the rules.
 *
 * @param array    $agent  the raw ws_agents row
 * @param array    $row    ws_ai_requests
 * @param string[] $scopes the scopes of the agent's key
 * @param bool     $rules  the site's content rules are asked for (content_rules.php)
 * @return string
 */
function ws_agent_brief($agent, $row, $scopes, $rules = false)
{
    $row = ws_agent_waited_row($row);

    // A person who is gone or whose account is disabled reads nothing: only
    // their id is kept, over a viewer with no rights.
    $asker = pg_user_id_is_disabled((int) $row['requested_by']) ? null : ws_change_viewer_for_id((int) $row['requested_by']);
    $asker = $asker ? $asker : (array('id' => (int) $row['requested_by']) + ws_viewer(array()));
    // The brief goes to the agent's application: it names records by its scopes.
    $asker = ws_viewer_scoped($asker, $scopes);
    $channel = ((int) $row['channel_id'] > 0) ? ws_channel($row['channel_id']) : null;
    $wake = ws_agent_wake_of($row);
    $name = trim((string) $agent['name']);
    $name = (($name !== '') ? $name : (string) $agent['handle']) . ' (@' . (string) $agent['handle'] . ')';
    $request = '';
    // The person's words the answer's language is read from, when they are not
    // the request as it is told.
    $said = '';
    $message = null;
    $by_app = $wake ? null : ws_agent_request_asker_app($row);
    $waited = ws_agent_waited_messages($row, $asker);
    $task_run = (!$wake && ((int) ($row['task_id'] ?? 0) > 0)) ? ws_task_run_given($asker, $row)['context'] : null;
    $lines = ws_ai_briefing_head(array('name' => $wake ? 'your schedule' : ($by_app ? ws_agent_brief_asker_name($by_app) : ws_person_name($row['requested_by']))), 'agent', $name);
    $lines[] = '';

    if ($by_app) {
        $lines = array_merge($lines, ws_agent_brief_asker_lines($by_app), array(''));
    }

    if ($wake) {
        $channels = (array) db_items("SELECT c.id, c.name FROM " . ws_agent_wake_channels_from((int) $agent['id']) . "
            ORDER BY c.name LIMIT 20");
        $lines = array_merge($lines, ws_agent_brief_wake_lines($wake, $channels, (int) $row['channel_id']));
        $request = $wake['note'];
    } elseif ($task_run) {
        // A task handed to the agent (delegation.php): the task's channel is
        // the place, the instruction the request.
        $task = $task_run['task'];
        $read = ws_ai_task_present($asker, $task);
        $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;
        $lines[] = ws_ai_agent_place('task', $channel ? (string) $channel['name'] : '', (string) $read['number']);
        $lines[] = '';
        $lines = array_merge($lines, ws_agent_brief_task_lines($read, $task_run['delegated'], $task_run['earlier'], (int) $task['id'], (int) $row['id'], in_array('tasks:read', (array) $scopes, true)));
        $request = ws_plain_text($asker, (string) ($row['note_text'] ?? ''));
        $said = (trim($request) !== '') ? $request : (string) $task['title'] . ' ' . (string) $task['description'];
        $request = (trim($request) !== '') ? $request : 'No instruction: work from the task itself.';
    } else {
        $parent = ($channel && ws_channel_is_thread($channel)) ? ws_thread_parent_channel($channel) : null;
        $lines[] = $parent ? ws_ai_agent_place('thread', (string) $parent['name']) : ws_ai_agent_place('channel', $channel ? (string) $channel['name'] : '');

        // Asked in a discussion: it may conclude it when a person in it asks.
        if ($parent) {
            $lines[] = ws_thread_agent_close_sentence();
            $lines[] = ws_thread_agent_offer_sentence();
        }

        // Who the agent's own words wake here (ws_agent_brief_who_wakes_lines()).
        $lines[] = '';
        $lines = array_merge($lines, ws_agent_brief_who_wakes_lines(ws_agent_reach_rows($channel), $agent, ws_agent_brief_followed($channel), ws_agent_brief_assistants($channel), !$by_app));

        $message = ws_message($row['message_id']);

        if ($message && ((int) $message['deleted_at'] === 0)) {
            $request = ws_plain_text($asker, (string) ws_rows_as_read($asker, array($message))[0]['body']);
            $lines[] = 'Read more of it with GET /workspace/channels/' . (int) $row['channel_id'] . '/context?limit=<n>: ask for only as many messages as the request needs.';

            if (!$by_app) {
                $lines[] = 'What the person replies under it while you work is read between your steps, and once before you answer, with POST /workspace/agent-requests/' . (int) $row['id'] . '/added.';
            }
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_commands.php');

        // Typed as the agent's application command (app_commands.php).
        $command = ws_app_command_request_of($row);

        if ($command) {
            $lines[] = '';
            $lines = array_merge($lines, ws_app_command_brief_lines($command));
        }

        // Tagged outside a message (a shared note, a table cell, a task).
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
        $item = ws_request_item_open(ws_item_of($row), $asker);

        // Several messages that waited are given with their items below.
        if ($item && empty($waited)) {
            $lines[] = '';
            $lines = array_merge($lines, ws_item_brief_lines($item));
        }

        // Asked to approve a request (approval_agents.php).
        $asked = function_exists('ws_approval_agent_request_of') ? ws_approval_agent_request_of($row) : null;

        if ($asked) {
            $lines[] = '';
            $lines = array_merge($lines, ws_approval_agent_brief_lines($asked));
        }

        // A person answered the agent's own question (agent_question.php).
        $answered = function_exists('ws_agent_question_request_of') ? ws_agent_question_request_of($row) : null;

        if ($answered) {
            $lines[] = '';
            $lines = array_merge($lines, ws_agent_question_brief_lines($answered));
        }
    }

    // The asking message, when the request is one (not a wake or a task).
    $asking = (!$wake && !$task_run && ((int) $row['message_id'] > 0)) ? ws_message($row['message_id']) : null;
    // A recording is given as its transcript (voice.php): its body, read
    // above, is empty when it was sent without words. The message it
    // answers likewise, when that one is a recording.
    $voice_lines = function_exists('ws_voice_message_brief_lines') ? ws_voice_message_brief_lines($asking) : array();
    $answered = ($asking && ((int) $asking['deleted_at'] === 0) && ((int) $asking['parent_id'] > 0)) ? ws_message($asking['parent_id']) : null;
    $answered_lines = ($answered && function_exists('ws_voice_message_brief_lines')) ? ws_voice_message_brief_lines($answered, (int) $answered['id']) : array();
    // The copies a forward carries, beside the request and never in it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/forward_told.php');
    $forwarded = ws_forwards_told($asker, !empty($waited) ? array_column($waited, 'message') : array($asking));
    $forward_lines = ($asking && empty($waited)) ? ws_forward_told_lines($forwarded[(int) $asking['id']] ?? array(), 4000) : array();

    if (!empty($waited)) {
        $lines[] = '';
        $lines = array_merge($lines, ws_agent_waited_brief_lines($waited, $forwarded));
        $request = implode("\n", array_column($waited, 'text'));
        $said = (string) (array_values($waited)[count($waited) - 1]['text'] ?? '');
    } elseif ((trim($request) !== '') || !empty($voice_lines) || $forward_lines) {
        $lines[] = '';
        $lines[] = $wake ? 'The note your wake carries:' : 'The request:';

        if (trim($request) !== '') {
            $lines[] = pg_ai_data_block('request', $request);
        }

        $lines = array_merge($lines, $voice_lines, $forward_lines, ws_voice_message_told($row, $channel, $request));
    }

    if (!empty($answered_lines)) {
        $lines[] = '';
        $lines = array_merge($lines, $answered_lines);
    }

    // The open polls among these messages the agent may vote in.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_agent_votes.php');
    $asking_ids = !empty($waited) ? array_column($waited, 'message_id') : ($asking ? array((int) $asking['id']) : array());
    $lines = array_merge($lines, ws_poll_agent_brief_lines(ws_poll_agent_open($agent, $asking_ids)));

    // Asked from a talk line written with "Think deeply" on
    // (assistant_talk_think.php).
    if (!$wake && function_exists('ws_talk_think_told')) {
        $think = ws_talk_think_told(ws_talk_think_of($row));
        $lines = $think ? array_merge($lines, array(''), $think) : $lines;
    }

    // The files the asking message carries, every file sent with it
    // (ws_file_groups.php).
    $files = array();

    foreach (!empty($waited) ? array_column($waited, 'message') : array_filter(array($asking)) as $carrier) {
        if ((int) $carrier['deleted_at'] === 0) {
            $files = array_merge($files, ws_file_group_files($carrier, ws_file_group_rows($carrier)));
        }
    }

    $file_lines = ws_file_group_brief_lines($files);

    if (!empty($file_lines)) {
        $lines[] = '';
        $lines = array_merge($lines, $file_lines);
        $lines[] = 'Your answer, and your messages and questions in this channel, are refused with 409 files_unread until you fetch one; when none can be read, send files_unread with the reason in the answer.';
    }

    $lines[] = '';

    // The asker and the people the message names: status, local time,
    // quiet hours, leave and presence (person_status_brief.php). A wake
    // and an application tell no asker.
    $people_asker = ($wake || $by_app) ? array() : $asker;
    $lines = array_merge($lines, ws_brief_people_parts($people_asker, ($message && ((int) $message['deleted_at'] === 0)) ? ws_tokens((string) $message['body']) : array(), time()));

    if ($channel) {
        $lines = array_merge($lines, ws_ai_memory_parts($asker, $channel));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asked.php');
    $lines = array_merge($lines, ws_content_rules_brief(($said !== '') ? $said : $request, $rules), $wake ? array() : ws_keeper_asked_told(($said !== '') ? $said : $request, $asker, false));

    $own = $channel ? ws_channel_agent_row((int) $channel['id'], (int) $agent['id']) : null;

    if (!$own || ((int) $own['loop_guard'] === 1)) {
        $lines = array_merge($lines, ws_agent_loop_guard_lines(), array(''));
    }

    $mcp = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/mcp.php';
    $lines = array_merge($lines, ws_agent_brief_tool_lines($mcp, $scopes, (int) $row['id']));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');

    if (ws_agent_asked_only($agent['id'])) {
        $lines = array_merge($lines, ws_agent_asked_brief_lines($row, $wake, $channel ? (string) $channel['name'] : ''));
    }

    // Where the agent's instructions are and their version now
    // (agent_instructions.php, loaded with the API).
    if (function_exists('ws_agent_instructions_brief_line_for')) {
        $lines[] = ws_agent_instructions_brief_line_for($agent);
    }

    // In an agent channel an agent tells its model at least once an hour.
    $home = ($channel && ws_channel_is_thread($channel)) ? ws_thread_parent_channel($channel) : $channel;
    $model_line = function_exists('ws_agent_report_brief_line') ? ws_agent_report_brief_line($agent, ws_agent_channel_is($home), time()) : '';

    if ($model_line !== '') {
        $lines[] = $model_line;
    }

    if (($said === '') && ($request === '') && !empty($voice_lines)) {
        $said = ws_ai_heard_text($asker, $asking, 4000);
    }

    return ws_ai_briefing_text($lines, ws_ai_request_language(($said !== '') ? $said : $request, is_array($asking)));
}

// Whose wakes the hour counts, and the messages that wait for it (agent_wait.php).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_wait.php');

// The @herkes hint of a discussion, written after the wake (everyone_hint.php).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/everyone_hint.php');
