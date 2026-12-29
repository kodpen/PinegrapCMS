<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an agent asks for a push door at a routine's fire address.
 * The routine's token belongs to a person's Claude account, so the agent
 * names the address and a reason (POST /workspace/agent-door) and a person
 * who may edit agents types the token on a card over the message box of the
 * channel the agent named (assets/js/workspace_agent_door.js).
 *
 * What waits is one config_text row for an agent, ws_agent_door_ask_<id>:
 * never the token. It is in no message; the panel's own load and look of the
 * channel hand it to those people alone, and the API tells the asking agent
 * nothing but how it stands.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds a request waits before it lapses, seconds after a dismissal in
// which the agent cannot ask again, and the longest reason.
define('WS_AGENT_DOOR_ASK_TTL', 7 * 86400);
define('WS_AGENT_DOOR_ASK_HOLD', 3600);
define('WS_AGENT_DOOR_ASK_REASON', 200);

/**
 * Whether an address is meant as a routine's, so that a person enters its
 * token: the host alone decides, and ws_agent_door_ask_check() reads the rest.
 * Pure.
 *
 * @param string $url
 * @return bool
 */
function ws_agent_door_ask_is($url)
{
    return strtolower((string) parse_url(trim((string) $url), PHP_URL_HOST)) === 'api.anthropic.com';
}

/**
 * An agent's request as it stands now. One that waited its time out, and one
 * of another application, is not waiting any more. Pure.
 *
 * @param string $text  the row
 * @param array  $agent the raw ws_agents row
 * @param int    $now
 * @return array state ('' | waiting | saved | dismissed), text (the row);
 *               waiting: address, reason, channel, at; decided: by (0: it
 *               lapsed), decided
 */
function ws_agent_door_ask_state($text, $agent, $now)
{
    $row = json_decode((string) $text, true);

    if (!is_array($row) || ((int) ($row['app'] ?? 0) !== (int) ($agent['app_id'] ?? 0))) {
        return array('state' => '', 'text' => (string) $text);
    }

    if (($row['state'] === 'waiting') && ((int) $row['at'] + WS_AGENT_DOOR_ASK_TTL <= (int) $now)) {
        $row = array('state' => 'dismissed', 'by' => 0, 'decided' => (int) $row['at'] + WS_AGENT_DOOR_ASK_TTL, 'app' => $row['app']);
    }

    return array('text' => (string) $text) + $row;
}

/** An agent's request, read anew from its row. */
function ws_agent_door_ask_of($agent, $now)
{
    $name = 'ws_agent_door_ask_' . (int) ($agent['id'] ?? 0);
    $kept = &pg_config_texts_kept();
    unset($kept[$name]);

    return ws_agent_door_ask_state(pg_config_text($name), $agent, $now);
}

/** Writes an agent's request, only over the one that was read. */
function ws_agent_door_ask_write($agent, $before, $row)
{
    return pg_config_text_claim('ws_agent_door_ask_' . (int) $agent['id'], (string) $before['text'],
        (string) json_encode($row + array('app' => (int) $agent['app_id']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/**
 * The door was set another way while a request waited, so its card must not
 * write over it any more: a person's save decides the request, the agent's
 * own setting takes it back. The card stays while the asked door still lacks
 * its token.
 *
 * @param array  $agent id, app_id
 * @param string $kind  the door set now: poll | push
 * @param string $url
 * @param bool   $token was a token written with it
 * @param int    $by    who saved it, 0 for the agent itself
 * @param int    $now
 */
function ws_agent_door_ask_overtaken($agent, $kind, $url, $token, $by, $now)
{
    $ask = ws_agent_door_ask_of($agent, $now);

    if ($ask['state'] !== 'waiting') {
        return;
    }

    if ((int) $by <= 0) {
        ws_agent_door_ask_write($agent, $ask, array('state' => ''));
        return;
    }

    $same = ((string) $kind === 'push') && (trim((string) $url) === (string) $ask['address']);

    if (!$same || $token) {
        ws_agent_door_ask_write($agent, $ask, array('state' => $same ? 'saved' : 'dismissed', 'by' => (int) $by, 'decided' => (int) $now));
    }
}

/**
 * What the agent's call asks for, or its refusal. Pure but for lang().
 *
 * @param array $params   address, token, reason, channel_id
 * @param int[] $channels the channels the agent works in
 * @return array ok, error, field, address, reason, channel
 */
function ws_agent_door_ask_check($params, $channels)
{
    $refuse = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field);
    };
    $address = trim((string) ($params['address'] ?? ''));
    // One line of plain words, whatever was sent.
    $reason = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', (string) ($params['reason'] ?? '')));

    if (!ws_claude_url_valid($address)) {
        return $refuse(lang('That is no routine\'s fire address: it is https, ends in /fire and carries nothing after it.'), 'address');
    }

    if (trim((string) ($params['token'] ?? '')) !== '') {
        return $refuse(lang('A routine\'s address takes no token from you: a person enters it on a card.'), 'token');
    }

    if ($reason === '') {
        return $refuse(lang('Say in one sentence why you need the door: the person reads it on the card.'), 'reason');
    }

    if (!in_array((int) ($params['channel_id'] ?? 0), array_map('intval', $channels), true)) {
        return $refuse(lang('Name a channel you work in: the card stands there.'), 'channel_id');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'address' => $address, 'reason' => mb_substr($reason, 0, WS_AGENT_DOOR_ASK_REASON), 'channel' => (int) $params['channel_id']);
}

/** The channels an agent works in now where a card can stand: no discussion,
 *  no private talk and no mailbox's own room. */
function ws_agent_door_ask_channels($agent)
{
    return array_map('intval', (array) db_values("SELECT ca.channel_id FROM ws_channel_agents ca INNER JOIN ws_channels c ON c.id = ca.channel_id
        WHERE ca.agent_id = '" . (int) $agent['id'] . "' AND ca.allowed = 1 AND c.archived_at = 0 AND c.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')"));
}

/**
 * How a request stands, for the agent that made it: never who decided.
 *
 * @param array $ask ws_agent_door_ask_of()
 * @return array state, at
 */
function ws_agent_door_ask_present($ask)
{
    $at = (int) ($ask[($ask['state'] === 'waiting') ? 'at' : 'decided'] ?? 0);

    return array('state' => $ask['state'], 'at' => ($at > 0) ? api_time($at) : null);
}

/**
 * The agent's call for a routine's address: puts the card up, or leaves the
 * one that waits. Ends the call.
 *
 * @param array $agent  the raw ws_agents row, its security test passed
 * @param array $params
 * @param array $door   the agent's door as the route answers it
 * @param int   $now
 */
function ws_agent_door_ask_call($agent, $params, $door, $now)
{
    $channels = ws_agent_door_ask_channels($agent);
    $check = ws_agent_door_ask_check($params, $channels);

    if (!$check['ok']) {
        api_fail_validation($check['error'], $check['field']);
    }

    $before = ws_agent_door_ask_of($agent, $now);
    $free = ($before['state'] === 'dismissed') ? (int) $before['decided'] + WS_AGENT_DOOR_ASK_HOLD : 0;

    if ($free > $now) {
        api_extra_headers('Retry-After', (string) ($free - $now));
        api_fail(429, 'rate_limited', lang(array('string' => 'Your last request for a push door was dismissed. Ask again after {var:1}; a person can set the door in your form at any time.', 'vars' => pg_short_time_text($free))));
    }

    $row = array('state' => 'waiting', 'address' => $check['address'], 'reason' => $check['reason'], 'channel' => $check['channel'], 'at' => (int) $now);

    api_dry_run_stop('asked', 'workspace_agent_door', $door + array('asked' => ws_agent_door_ask_present($row)));

    // One card at a time; one in a channel the agent has left makes room.
    if (($before['state'] !== 'waiting') || !in_array((int) $before['channel'], $channels, true)) {
        ws_agent_door_ask_write($agent, $before, $row);
        ws_api_log(lang(array('string' => 'the agent @{var:1} asked for a push door', 'vars' => (string) $agent['handle'])));
    }

    api_ok($door + array('asked' => ws_agent_door_ask_present(ws_agent_door_ask_of($agent, $now))));
}

/* ---------------------------------------------------------------------------
   The card
   ------------------------------------------------------------------------ */

/** May this person see and decide such a card: whoever may edit agents. */
function ws_agent_door_ask_may($viewer)
{
    return ws_agents_ready() && !empty($viewer['member']) && ((int) ($viewer['role'] ?? 3) === 0) && ((int) ($viewer['guest_id'] ?? 0) === 0);
}

/** The mark of a waiting request, which its decision names. Pure. */
function ws_agent_door_ask_mark($ask)
{
    return substr(sha1((string) $ask['text']), 0, 16);
}

/**
 * The cards waiting in a channel for this reader; null when they are still
 * the ones the screen holds.
 *
 * @param array       $viewer
 * @param array       $channel
 * @param string|null $known the stamp the screen holds
 * @param int         $now
 * @return array|null stamp, items: agent, mark, title, picture, host, path,
 *                    reason, words
 */
function ws_agent_door_asks($viewer, $channel, $known, $now)
{
    $items = array();

    foreach ((ws_agent_door_ask_may($viewer) && is_array($channel)) ? (array) db_items("SELECT name, value FROM config_text WHERE name LIKE 'ws\\_agent\\_door\\_ask\\_%' AND value LIKE '%\"waiting\"%'") : array() as $row) {
        $agent = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) substr((string) $row['name'], strlen('ws_agent_door_ask_')) . "' AND kind = 'app' AND status = 'active'");
        $ask = is_array($agent) ? ws_agent_door_ask_state($row['value'], $agent, $now) : array('state' => '');

        if (($ask['state'] !== 'waiting') || ((int) $ask['channel'] !== (int) $channel['id'])) {
            continue;
        }

        $items[] = array(
            'agent'   => (int) $agent['id'],
            'mark'    => ws_agent_door_ask_mark($ask),
            'title'   => lang(array('string' => '{var:1} asks for a push door', 'vars' => trim((string) $agent['name']) !== '' ? (string) $agent['name'] : '@' . $agent['handle'])),
            'picture' => ws_channel_agent_avatar_url($agent['avatar'] ?? ''),
            'host'    => (string) parse_url($ask['address'], PHP_URL_HOST),
            'path'    => (string) parse_url($ask['address'], PHP_URL_PATH),
            'reason'  => (string) $ask['reason'],
            'words'   => array(
                'does'    => lang('It will be woken at this address. The token is your Claude routine\'s own: the agent never sees it.'),
                'address' => lang('Address'),
                'reason'  => lang('Reason'),
                'token'   => lang('Token'),
                'help'    => lang('Saving wakes the routine once to try the address.'),
                'save'    => lang('Save'),
                'dismiss' => lang('Dismiss'),
                'empty'   => lang('Enter the routine\'s token.'),
                'failed'  => lang('That did not work. Please try again.'),
                'open'    => lang('Show the card'),
            ),
        );
    }

    $stamp = $items ? sha1((string) json_encode(array_column($items, 'mark'))) : '';

    return (($known !== null) && ((string) $known === $stamp)) ? null : array('stamp' => $stamp, 'items' => $items);
}

/**
 * The card's two buttons: ws_agent_door_ask_token (token) and _dismiss. The
 * token is tried on the address first and stored only when it is answered
 * with a 2xx; no answer, line or log carries it.
 *
 * @param string $action
 * @param array  $request agent_id, mark, routine_token (token is the form's own guard)
 * @return array the card's decided line, or the sentence of what failed
 */
function ws_agent_door_ask_action($action, $request)
{
    $viewer = ws_viewer(validate_user());
    session_write_close();
    $gone = lang('This request is no longer waiting.');

    if (!ws_enabled() || !ws_agent_door_ask_may($viewer)) {
        return ws_action_error(lang('Only an administrator can change the agents.'));
    }

    $now = time();
    $agent = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) ($request['agent_id'] ?? 0) . "' AND kind = 'app' AND status = 'active'");
    $ask = is_array($agent) ? ws_agent_door_ask_of($agent, $now) : array('state' => '');
    $channel = ($ask['state'] === 'waiting') ? ws_channel((int) $ask['channel']) : null;

    // Read again at every press: the card may be of a request decided since.
    if (!$channel || !ws_can_read_channel($viewer, $channel) || !is_string($request['mark'] ?? null) || !hash_equals(ws_agent_door_ask_mark($ask), $request['mark'])) {
        return ws_action_error($gone);
    }

    $decided = array('by' => (int) $viewer['id'], 'decided' => $now);

    if ($action === 'ws_agent_door_ask_dismiss') {
        if (!ws_agent_door_ask_write($agent, $ask, array('state' => 'dismissed') + $decided)) {
            return ws_action_error($gone);
        }

        log_activity(lang(array('string' => 'the request of the agent @{var:1} for a push door was dismissed', 'vars' => (string) $agent['handle'])), $_SESSION['sessionusername'] ?? '');

        return ws_action_ok(array('state' => 'dismissed', 'line' => lang(array('string' => 'Dismissed by {var:1}', 'vars' => ws_person_name((int) $viewer['id'])))));
    }

    $token = is_string($request['routine_token'] ?? null) ? trim($request['routine_token']) : '';

    if (!preg_match('/^[\x21-\x7E]{1,500}$/', $token)) {
        return ws_action_error(lang('Enter the routine\'s token.'), 'token');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_set.php');
    $sealed = ws_agent_seal($token);

    if ($sealed === '') {
        return ws_action_error(lang('The token cannot be stored: encryption is not available on this site.'), 'token');
    }

    $knock = ws_agent_knock_request($ask['address'], ws_claude_api_base(), (string) $agent['handle'], 0, $token, $now);
    $answer = ws_agent_door_call($ask['address'], $knock['body'], $knock['headers']);
    $status = (int) $answer['status'];

    if (((string) $answer['error'] !== '') || ($status < 200) || ($status >= 300)) {
        return ws_action_error(((string) $answer['error'] !== '') ? (string) $answer['error'] : ws_agent_knock_refusal($status, '', true), 'token');
    }

    // The trial took seconds: the door or the request may have moved in them.
    $still = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) $agent['id'] . "' AND status = 'active'");

    if (!ws_agent_door_unmoved($agent, $still) || !ws_agent_door_ask_write($agent, $ask, array('state' => 'saved') + $decided)) {
        return ws_action_error($gone);
    }

    ws_agent_door_set_save((int) $agent['id'], 'push', $ask['address'], $sealed, $now);
    log_activity(lang(array('string' => 'the push door of the agent @{var:1} was set: {var:2}', 'vars' => array((string) $agent['handle'], (string) parse_url($ask['address'], PHP_URL_HOST)))), $_SESSION['sessionusername'] ?? '');

    return ws_action_ok(array('state' => 'saved', 'line' => lang('Push door open') . ' · ' . lang(array('string' => 'Saved by {var:1}', 'vars' => ws_person_name((int) $viewer['id'])))));
}

/**
 * Reads the requests of several agents at once, with the channels and the
 * people their sentences name, for a screen that is about to draw
 * ws_agent_door_ask_words() for each.
 *
 * @param array[] $agents
 * @param int     $now
 */
function ws_agent_door_asks_ahead($agents, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/rows_ahead.php');

    $names = array();

    foreach ((array) $agents as $agent) {
        if ((string) ($agent['kind'] ?? '') === 'app') {
            $names['ws_agent_door_ask_' . (int) $agent['id']] = $agent;
        }
    }

    if (!$names || !pg_schema_has('config_text')) {
        return;
    }

    $texts = array_column((array) db_items("SELECT name, value FROM config_text WHERE name IN ('" . implode("','", array_keys($names)) . "')"), 'value', 'name');
    $channels = array();
    $people = array();
    $asks = array();

    foreach ($names as $name => $agent) {
        $asks[(int) $agent['id']] = (string) ($texts[$name] ?? '');
        $ask = ws_agent_door_ask_state($asks[(int) $agent['id']], $agent, $now);
        $channels[] = ($ask['state'] === 'waiting') ? (int) $ask['channel'] : 0;
        $people[] = (int) ($ask['by'] ?? 0);
    }

    ws_rows_ahead_keep('door_ask', array_keys($asks), $asks, '');

    $held = &ws_channel_rows_held();
    $held += ws_rows_ahead_read('channel', 'SELECT * FROM ws_channels', 'id', $channels);
    ws_people($people);
}

/**
 * The line beside the door in the agent's drawer: who decided its last
 * request, what and when; '' for none. The drawer is an administrator's.
 *
 * @param array $agent
 * @param int   $now
 * @return string
 */
function ws_agent_door_ask_words($agent, $now)
{
    $text = ws_row_ahead('door_ask', (int) ($agent['id'] ?? 0));
    $ask = ((string) ($agent['kind'] ?? '') !== 'app') ? array('state' => '')
        : (($text === false) ? ws_agent_door_ask_of($agent, $now) : ws_agent_door_ask_state((string) $text, $agent, $now));

    if ($ask['state'] === '') {
        return '';
    }

    if ($ask['state'] === 'waiting') {
        $channel = ws_channel((int) $ask['channel']);

        return lang(array('string' => 'It asked for a push door on {var:1}: the card waits in #{var:2}.', 'vars' => array(pg_short_time_text((int) $ask['at']), $channel ? (string) $channel['name'] : '')));
    }

    if ((int) $ask['by'] <= 0) {
        return lang(array('string' => 'Its request for a push door lapsed on {var:1}: nobody decided it.', 'vars' => pg_short_time_text((int) $ask['decided'])));
    }

    $vars = array(ws_person_name((int) $ask['by']), pg_short_time_text((int) $ask['decided']));

    return ($ask['state'] === 'saved')
        ? lang(array('string' => '{var:1} opened the push door it asked for on {var:2}.', 'vars' => $vars))
        : lang(array('string' => '{var:1} dismissed its request for a push door on {var:2}.', 'vars' => $vars));
}
