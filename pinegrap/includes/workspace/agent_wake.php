<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an agent's scheduled wakes: every N minutes, or once at a set
 * time, with a note. The schedule sits on the agent's row (wake_every,
 * wake_next_at, wake_note) and is set on the Agents card, with
 * "/wake @agent every 30m note" in a channel, or through the API by the agent
 * for itself. The general job (job.php, every minute) makes a wake request
 * when the time has come: a ws_ai_requests row with no message, the note in
 * its state, and knocks the agent's push door as a message's request does.
 *
 * A wake has no message to answer under. Its channel is the agent's only
 * channel when it has one; an agent in several channels is told them in its
 * brief and writes where it needs with workspace.messages.create.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The longest wait between two scheduled wakes, in minutes (the column holds a SMALLINT). */
define('WS_AGENT_WAKE_EVERY_MAX', 1440);

/** The longest note a wake carries. */
define('WS_AGENT_WAKE_NOTE_MAX', 250);

/** How many due wakes one tick of the general job makes. */
define('WS_AGENT_WAKE_BATCH', 20);

/**
 * An interval word in minutes: "30m", "45min", "20dk", "2h", "3sa", or a
 * number and its unit as two words ("30 minutes" is read by the caller
 * joining them). 0 when it is none. Pure.
 *
 * @param string $word
 * @return int
 */
function ws_agent_wake_interval($word)
{
    if (!preg_match('/^([0-9]{1,4})\s*(m|min|mins|minute|minutes|dk|dakika|h|hr|hour|hours|sa|saat)$/u', mb_strtolower(trim((string) $word), 'UTF-8'), $match)) {
        return 0;
    }

    $hours = in_array($match[2], array('h', 'hr', 'hour', 'hours', 'sa', 'saat'), true);

    return (int) $match[1] * ($hours ? 60 : 1);
}

/**
 * Reads what follows /wake: the agent (its @handle or its application's
 * tag), then every <interval>, at [day] <HH:MM>, off, or nothing (show the
 * schedule), then the note, quotes taken off. Pure: the clock and the day
 * are given.
 *
 *   @ci every 30m "look at the queue"     every 30 minutes
 *   @ci at 21:00 nightly check            once, today at 21:00 or tomorrow
 *   @ci at tomorrow 09:00                 once, on that day
 *   @ci off                               no schedule
 *   @ci                                   says the schedule
 *
 * @param string $text the line after the command's name
 * @param int    $now
 * @return array ok, error, handle, app_id, action (show | every | at | off),
 *               every (minutes), at (time), note
 */
function ws_agent_wake_parse($text, $now)
{
    $out = array('ok' => false, 'error' => '', 'handle' => '', 'app_id' => 0, 'action' => 'show', 'every' => 0, 'at' => 0, 'note' => '');
    $fail = function ($error) use ($out) {
        $out['error'] = $error;

        return $out;
    };

    $words = preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);
    $first = (string) array_shift($words);

    if (preg_match('/^<@app:([0-9]{1,10})>$/', $first, $match)) {
        $out['app_id'] = (int) $match[1];
    } elseif (preg_match('/^@([a-z0-9][a-z0-9_-]{0,31})$/i', $first, $match)) {
        $out['handle'] = mb_strtolower($match[1], 'UTF-8');
    } else {
        return $fail(lang('Name the agent first: /wake @agent every 30m, at 21:00 or off.'));
    }

    $action = mb_strtolower((string) array_shift($words), 'UTF-8');

    if ($action === '') {
        $out['ok'] = true;
        return $out;
    }

    if (in_array($action, array('off', 'kapat', 'dur', 'stop'), true)) {
        $out['action'] = 'off';
        $out['ok'] = true;
        return $out;
    }

    if (in_array($action, array('every', 'her'), true)) {
        $word = (string) array_shift($words);
        $minutes = ws_agent_wake_interval($word);

        // "every 30 minutes": the number and its unit as two words.
        if (($minutes === 0) && ctype_digit($word) && isset($words[0])) {
            $minutes = ws_agent_wake_interval($word . $words[0]);

            if ($minutes > 0) {
                array_shift($words);
            }
        }

        if (($minutes < 1) || ($minutes > WS_AGENT_WAKE_EVERY_MAX)) {
            return $fail(lang('Say how often: every 30m, every 2h, from 1 minute to 24 hours.'));
        }

        $out['action'] = 'every';
        $out['every'] = $minutes;
    } elseif (in_array($action, array('at', 'saat'), true)) {
        $today = date('Y-m-d', (int) $now);
        $day = '';
        $word = (string) array_shift($words);

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

        // A word before the time must be a day that reads: a misspelt one
        // is refused rather than dropped, which would wake it on another day.
        if (ws_parse_time_word($word) === '') {
            $day = ws_parse_date_word($word, $today);

            if ($day === '') {
                return $fail(lang('Say when: at 21:00, or at tomorrow 09:00.'));
            }

            $word = (string) array_shift($words);
        }

        $time = ws_parse_time_word($word);

        if ($time === '') {
            return $fail(lang('Say when: at 21:00, or at tomorrow 09:00.'));
        }

        $at = strtotime((($day !== '') ? $day : $today) . ' ' . $time . ':00');

        // A time already gone today means tomorrow; a day named and gone is a mistake.
        if (($day === '') && ($at <= (int) $now)) {
            $at = strtotime('+1 day', $at);
        }

        if ($at <= (int) $now) {
            return $fail(lang('That time has passed. Choose a time to come.'));
        }

        $out['action'] = 'at';
        $out['at'] = (int) $at;
    } else {
        return $fail(lang('After the agent: every 30m, at 21:00, or off.'));
    }

    $note = trim(implode(' ', $words));

    if (preg_match('/^["“”«](.*)["“”»]$/su', $note, $match)) {
        $note = trim($match[1]);
    }

    if (mb_strlen($note) > WS_AGENT_WAKE_NOTE_MAX) {
        return $fail(lang('The wake note is at most 250 characters.'));
    }

    $out['note'] = $note;
    $out['ok'] = true;

    return $out;
}

/**
 * The schedule columns a /wake line or the API writes: every N minutes
 * starts N minutes from now; at is once, at that time; off clears all.
 * Pure.
 *
 * @param array $parsed ws_agent_wake_parse() (action every | at | off)
 * @param int   $now
 * @return array wake_every, wake_next_at, wake_note
 */
function ws_agent_wake_values($parsed, $now)
{
    switch ((string) ($parsed['action'] ?? '')) {
        case 'every':
            return array('wake_every' => (int) $parsed['every'], 'wake_next_at' => (int) $now + 60 * (int) $parsed['every'], 'wake_note' => (string) $parsed['note']);

        case 'at':
            return array('wake_every' => 0, 'wake_next_at' => (int) $parsed['at'], 'wake_note' => (string) $parsed['note']);
    }

    return array('wake_every' => 0, 'wake_next_at' => 0, 'wake_note' => '');
}

/**
 * The schedule after a wake was made: every N minutes moves on by N minutes
 * from the time it was due (from now when the job was away longer than
 * that, so a missed hour makes one wake, not sixty); a one-time wake is
 * over, its note with it. Pure.
 *
 * @param array $agent wake_every, wake_next_at, wake_note
 * @param int   $now
 * @return array wake_every, wake_next_at, wake_note
 */
function ws_agent_wake_after($agent, $now)
{
    $every = (int) ($agent['wake_every'] ?? 0);

    if ($every <= 0) {
        return array('wake_every' => 0, 'wake_next_at' => 0, 'wake_note' => '');
    }

    $next = (int) ($agent['wake_next_at'] ?? 0) + 60 * $every;

    if ($next <= (int) $now) {
        $next = (int) $now + 60 * $every;
    }

    return array('wake_every' => $every, 'wake_next_at' => $next, 'wake_note' => (string) ($agent['wake_note'] ?? ''));
}

/**
 * The channel a wake request is made in: the agent's only channel, or none
 * when it has several or none. Pure.
 *
 * @param int[] $channel_ids the channels the agent is allowed in
 * @return int
 */
function ws_agent_wake_channel($channel_ids)
{
    $ids = array_values(array_unique(array_map('intval', (array) $channel_ids)));

    return (count($ids) === 1) ? $ids[0] : 0;
}

/**
 * The channels a wake reaches, as the FROM and WHERE of a query on
 * ws_channel_agents (ca) joined to ws_channels (c): those the agent is
 * allowed in that are not archived, where an answer can still be written.
 * Pure.
 *
 * @param int $agent_id
 * @return string SQL
 */
function ws_agent_wake_channels_from($agent_id)
{
    return "ws_channel_agents ca INNER JOIN ws_channels c ON c.id = ca.channel_id
        WHERE ca.agent_id = '" . (int) $agent_id . "' AND ca.allowed = 1 AND c.archived_at = 0";
}

/**
 * Whether a due wake makes a request: only while the agent is allowed in
 * a channel. Removed from its last one, the schedule is kept (the agent's
 * own setting) and moves on; added again, the next due time wakes it. Pure.
 *
 * @param int[] $channel_ids the channels the agent is allowed in
 * @return bool
 */
function ws_agent_wake_may_make($channel_ids)
{
    return count(array_filter(array_map('intval', (array) $channel_ids))) > 0;
}

/**
 * The state a wake request carries in ws_ai_requests.ai_state. Pure.
 *
 * @param string $kind every | at
 * @param string $note
 * @param int    $due  the time it was due
 * @param int    $by   the person who set it, 0 for the agent itself
 * @return string JSON
 */
function ws_agent_wake_state($kind, $note, $due, $by = 0)
{
    return (string) json_encode(array('wake' => array('kind' => (string) $kind, 'note' => (string) $note, 'due' => (int) $due) + (((int) $by > 0) ? array('by' => (int) $by) : array())), JSON_UNESCAPED_UNICODE);
}

/**
 * The wake a request was made for, or null for a request a message made.
 * Pure.
 *
 * @param array $row ws_ai_requests
 * @return array|null kind, note, due, by (the person who set it, 0 for the agent itself)
 */
function ws_agent_wake_of($row)
{
    if (((int) ($row['message_id'] ?? 0) > 0) || (strpos((string) ($row['agent'] ?? ''), 'agent:') !== 0)) {
        return null;
    }

    $state = json_decode((string) ($row['ai_state'] ?? ''), true);

    if (!is_array($state) || !isset($state['wake']) || !is_array($state['wake'])) {
        return null;
    }

    return array(
        'kind' => (string) ($state['wake']['kind'] ?? ''),
        'note' => (string) ($state['wake']['note'] ?? ''),
        'due'  => (int) ($state['wake']['due'] ?? 0),
        'by'   => (int) ($state['wake']['by'] ?? 0),
    );
}

/**
 * An agent's schedule in one sentence, for the channel and the card.
 *
 * @param array $agent wake_every, wake_next_at, wake_note, handle
 * @return string
 */
function ws_agent_wake_sentence($agent)
{
    $handle = (string) ($agent['handle'] ?? '');
    $every = (int) ($agent['wake_every'] ?? 0);
    $next = (int) ($agent['wake_next_at'] ?? 0);
    $note = trim((string) ($agent['wake_note'] ?? ''));

    if ($next <= 0) {
        return lang(array('string' => '@{var:1} has no scheduled wake.', 'vars' => $handle));
    }

    $when = ws_day_words(date('Y-m-d', $next)) . ' ' . pg_short_time_text($next, 'time');
    $text = ($every > 0)
        ? lang(array('string' => '@{var:1} is woken every {var:2} minutes, next at {var:3}.', 'vars' => array($handle, $every, $when)))
        : lang(array('string' => '@{var:1} is woken once, at {var:2}.', 'vars' => array($handle, $when)));

    return ($note !== '') ? $text . ' ' . lang(array('string' => 'Note: {var:1}', 'vars' => $note)) : $text;
}

/* ---------------------------------------------------------------------------
   Setting a schedule
   --------------------------------------------------------------------------- */

/**
 * The app agent a /wake line names, by its handle or its application's tag.
 *
 * @param array $parsed ws_agent_wake_parse()
 * @return array|null the raw ws_agents row
 */
function ws_agent_wake_target($parsed)
{
    if (!ws_agents_ready()) {
        return null;
    }

    $where = ((int) ($parsed['app_id'] ?? 0) > 0)
        ? "app_id = '" . (int) $parsed['app_id'] . "'"
        : "handle = '" . e((string) ($parsed['handle'] ?? '')) . "'";
    $row = db_item("SELECT * FROM ws_agents WHERE kind = 'app' AND " . $where . " ORDER BY id LIMIT 1");

    return $row ? (array) $row : null;
}

/**
 * What stands in the way of a person setting an agent's schedule from a
 * channel: '' when nothing. They must be able to post there (a member, for a
 * private channel) and the agent must be allowed in it, as for adding it.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $agent the raw ws_agents row
 * @return string the sentence to show
 */
function ws_agent_wake_problem($viewer, $channel, $agent)
{
    if (ws_channel_agent_add_problem($viewer, $channel) !== '') {
        return lang('Only someone who may write in this channel can set an agent\'s wakes here.');
    }

    $row = ws_channel_agent_row((int) $channel['id'], (int) $agent['id']);

    if (!$row || ((int) $row['allowed'] !== 1)) {
        return lang(array('string' => '@{var:1} is not one of this channel\'s agents.', 'vars' => (string) $agent['handle']));
    }

    if ((string) $agent['status'] !== 'active') {
        return lang(array('string' => '@{var:1} is paused in Site Settings › Assistants and agents › Workspace agents.', 'vars' => (string) $agent['handle']));
    }

    return '';
}

/**
 * Writes an agent's schedule.
 *
 * @param int   $agent_id
 * @param array $values ws_agent_wake_values()
 * @param int   $by         the person who set it, 0 for the agent itself
 * @param int   $channel_id the channel it was set in, 0 for none
 */
function ws_agent_wake_save($agent_id, $values, $by = 0, $channel_id = 0)
{
    ws_agent_wake_origin_save($agent_id, $by, $channel_id);
    db("UPDATE ws_agents SET wake_every = '" . (int) $values['wake_every'] . "', wake_next_at = '" . (int) $values['wake_next_at'] . "',
            wake_note = '" . e(mb_substr((string) $values['wake_note'], 0, WS_AGENT_WAKE_NOTE_MAX)) . "', updated_at = '" . time() . "'
        WHERE id = '" . (int) $agent_id . "'");
}

/**
 * Keeps who set an agent's schedule and in which channel: a wake of an
 * agent that works only on what it is asked (api_agent_asked.php) is that
 * person's, in that channel.
 *
 * @param int $agent_id
 * @param int $by
 * @param int $channel_id
 */
function ws_agent_wake_origin_save($agent_id, $by, $channel_id = 0)
{
    pg_config_text_save('ws_agent_wake_origin_' . (int) $agent_id, ((int) $by > 0) ? (int) $by . ':' . (int) $channel_id : '');
}

/**
 * Who set an agent's schedule and where, 0 for the agent itself, a schedule
 * from before it was kept, or no channel.
 *
 * @param int $agent_id
 * @return array by, channel_id
 */
function ws_agent_wake_origin($agent_id)
{
    $kept = explode(':', (string) pg_config_text('ws_agent_wake_origin_' . (int) $agent_id) . ':0');

    return array('by' => (int) $kept[0], 'channel_id' => (int) $kept[1]);
}

/**
 * /wake in a channel: says an agent's schedule, sets it or clears it. A
 * change leaves a system line naming who made it, so the channel keeps the
 * trail.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $text the line after the command's name
 * @return array a ws_command_run() result
 */
function ws_command_wake($viewer, $channel, $text)
{
    if (!ws_agents_ready()) {
        return array('type' => 'error', 'error' => lang('Agents are not set up on this site yet.'));
    }

    $parsed = ws_agent_wake_parse($text, time());

    if (!$parsed['ok']) {
        return array('type' => 'error', 'error' => $parsed['error']);
    }

    $agent = ws_agent_wake_target($parsed);

    if (!$agent) {
        return array('type' => 'error', 'error' => lang('No application agent has that handle.'));
    }

    $problem = ws_agent_wake_problem($viewer, $channel, $agent);

    if ($problem !== '') {
        return array('type' => 'error', 'error' => $problem);
    }

    if ($parsed['action'] === 'show') {
        return array('type' => 'ephemeral', 'html' => h(ws_agent_wake_sentence($agent)));
    }

    $values = ws_agent_wake_values($parsed, time());
    ws_agent_wake_save((int) $agent['id'], $values, (int) $viewer['id'], (int) $channel['id']);

    return array('type' => 'done', 'message_id' => ws_agent_wake_system_line($viewer, $channel, $agent, $values));
}

/**
 * The system line a person's change of an agent's schedule leaves in the
 * channel, naming who made it, so the channel keeps the trail: /wake and
 * the API's channel wake route write the same line.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $agent  handle
 * @param array $values ws_agent_wake_values()
 * @return int the message id
 */
function ws_agent_wake_system_line($viewer, $channel, $agent, $values)
{
    return (int) ws_message_system((int) $channel['id'], lang(array(
        'string' => '{var:1} set the wakes: {var:2}',
        'vars'   => array('<@user:' . (int) $viewer['id'] . '>', ws_agent_wake_sentence(array('handle' => $agent['handle']) + $values)),
    )));
}

/* ---------------------------------------------------------------------------
   Making the wakes
   --------------------------------------------------------------------------- */

/**
 * Makes the wake requests whose time has come: each agent's schedule is
 * moved on first, by a conditional UPDATE, so two ticks that overlap make
 * one request. A wake of the agent still waiting to be claimed makes none,
 * and the hourly brake holds for wakes as for messages.
 *
 * @param int|null $now
 * @return int the requests made
 */
function ws_agent_wakes_run($now = null)
{
    if (!ws_agents_ready() || !ws_ai_schema_ready()) {
        return 0;
    }

    $now = ($now === null) ? time() : (int) $now;
    $made = 0;

    foreach ((array) db_items("SELECT * FROM ws_agents
        WHERE " . ws_agent_wakes_due_where($now) . "
        ORDER BY wake_next_at LIMIT " . WS_AGENT_WAKE_BATCH) as $agent) {
        $after = ws_agent_wake_after($agent, $now);

        db("UPDATE ws_agents SET wake_next_at = '" . (int) $after['wake_next_at'] . "', wake_note = '" . e($after['wake_note']) . "'
            WHERE id = '" . (int) $agent['id'] . "' AND wake_next_at = '" . (int) $agent['wake_next_at'] . "'");

        if (mysqli_affected_rows(db::$con) < 1) {
            continue;
        }

        if (ws_agent_wake_request($agent, $now) > 0) {
            $made++;
        }
    }

    return $made;
}

/**
 * The rows of an agent's wakes still waiting to be claimed: queued or
 * knocked, made by a schedule (no message, no task, and the wake's state,
 * ws_agent_wake_state(): a run on a task handed to the agent or a flow
 * job's request has no message either, and holds no wake). Pure.
 *
 * @param string $value ws_agent_request_value()
 * @return string SQL condition on ws_ai_requests
 */
function ws_agent_wake_waiting_where($value)
{
    return "agent = '" . e((string) $value) . "' AND message_id = 0 AND task_id = 0 AND ai_state LIKE '{\"wake\":%' AND status IN ('queued', 'sent')";
}

/**
 * One wake request for an agent whose schedule is due, and a knock on its
 * push door. requested_by is whoever registered the agent: no person asked.
 *
 * @param array $agent the raw ws_agents row, before its schedule moved on
 * @param int   $now
 * @return int the request's id, 0 when none was made
 */
function ws_agent_wake_request($agent, $now)
{
    $value = ws_agent_request_value($agent);

    if ($value === '') {
        return 0;
    }

    $channels = array_map(function ($row) {
        return (int) $row['id'];
    }, (array) db_items("SELECT c.id FROM " . ws_agent_wake_channels_from((int) $agent['id']) . " LIMIT 2"));

    // In no open channel (none, or only archived ones): the schedule has
    // moved on and is kept for when the agent is added again.
    if (!ws_agent_wake_may_make($channels)) {
        return 0;
    }

    // An earlier wake not yet claimed: the schedule has moved on, and a
    // second request would only queue behind it.
    if ((int) db_value("SELECT id FROM ws_ai_requests WHERE " . ws_agent_wake_waiting_where($value) . " LIMIT 1") > 0) {
        return 0;
    }

    // Nobody asked now, and an agent may set its own schedule: the wake is
    // counted with the agents' (ws_agent_hour_count()) and held by the same
    // brake; the next due time makes the next one.
    if (ws_agent_brake(0, ws_agent_hour_count($value, (int) $now), ws_agent_hourly_max($agent)) !== '') {
        return 0;
    }

    $origin = ws_agent_wake_origin($agent['id']);
    $state = ws_agent_wake_state(((int) $agent['wake_every'] > 0) ? 'every' : 'at', (string) $agent['wake_note'], (int) $agent['wake_next_at'], $origin['by']);
    $channel_id = ws_agent_wake_channel($channels);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');

    // An agent held to what it is asked works in the channel its wake was
    // set in, while it is still one of that channel's.
    if (($channel_id === 0) && ($origin['channel_id'] > 0) && ws_agent_asked_only($agent['id']) && ws_api_asked_channel_open($agent['id'], ws_channel($origin['channel_id']))) {
        $channel_id = $origin['channel_id'];
    }

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, ai_state, created_at" . $pv_column . ")
        VALUES ('" . $channel_id . "', 0, '" . (int) $agent['created_by'] . "', 'queued', '" . e($value) . "', '" . e($state) . "', '" . (int) $now . "'" . $pv_value . ")");

    $request_id = (int) mysqli_insert_id(db::$con);

    if (($request_id > 0) && ((string) $agent['door_kind'] === 'push')) {
        ws_agent_knock($agent, $request_id);
    }

    return $request_id;
}
