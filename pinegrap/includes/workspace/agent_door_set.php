<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an application agent sets its own door with its own key
 * (POST /workspace/agent-door): what the body may say, the hourly limit, the
 * trial knock an address has to answer before anything is saved, the save and
 * the lines people read of it. The token goes into the sealed column and the
 * trial's headers, never into an answer, a line or a log.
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
 * What the body asks for, or its refusal. A push door always brings its
 * token: the stored one is never sent to an address its giver did not name.
 * A routine's fire address is refused, because its token belongs to a
 * person's Claude account and only a person enters it. Pure but for lang().
 *
 * @param array $params door, address, token
 * @return array ok, error, field, kind, url, token
 */
function ws_agent_door_set_check($params)
{
    $kind = (string) ($params['door'] ?? '');
    $url = trim((string) ($params['address'] ?? ''));
    $token = trim((string) ($params['token'] ?? ''));
    $refuse = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'kind' => '', 'url' => '', 'token' => '');
    };

    $problem = ws_agent_door_problem($kind, $url);

    if ($problem !== '') {
        return $refuse($problem, in_array($kind, array('poll', 'push'), true) ? 'address' : 'door');
    }

    if ($kind === 'poll') {
        return ($token === '')
            ? array('ok' => true, 'error' => '', 'field' => '', 'kind' => 'poll', 'url' => '', 'token' => '')
            : $refuse(lang('A poll door takes no token.'), 'token');
    }

    if ((strlen($url) > 500) || !preg_match('/^[\x21-\x7E]+$/', $url)) {
        return $refuse(lang('A push door needs an https address.'), 'address');
    }

    if ((parse_url($url, PHP_URL_USER) !== null) || (parse_url($url, PHP_URL_PASS) !== null)) {
        return $refuse(lang('A push address holds no user name or password.'), 'address');
    }

    if (ws_claude_url_valid($url)) {
        return $refuse(lang('A routine\'s token belongs to a person\'s Claude account, so a person enters the routine\'s address and its token in the agent\'s form (Site Settings, Assistants and agents).'), 'address');
    }

    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        return $refuse(lang('A push door needs its token: 32 random bytes as 64 lower-case hex characters.'), 'token');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'kind' => 'push', 'url' => $url, 'token' => $token);
}

/**
 * Whether the application has used up its changes of the hour, trial knocks
 * included; counts this one unless it is a rehearsal.
 *
 * @param int  $app_id
 * @param bool $count
 * @return bool
 */
function ws_agent_door_set_limited($app_id, $count)
{
    $subject = 'agent-door|' . (int) $app_id;

    return $count
        ? waf_rate_exceeded($subject, 'agent_door', WS_AGENT_DOOR_SETS_PER_HOUR, 3600)
        : (waf_rate_hits($subject, 'agent_door', 3600) >= WS_AGENT_DOOR_SETS_PER_HOUR);
}

/**
 * The trial knock: the webhook form of a knock under its own event and with
 * no request id, signed with the new token. Pure.
 *
 * @param string $site   the site's API address
 * @param string $handle
 * @param string $token
 * @param int    $time
 * @return array body, headers
 */
function ws_agent_door_trial_request($site, $handle, $token, $time)
{
    $body = (string) json_encode(array(
        'event' => WS_AGENT_DOOR_CHECK_EVENT,
        'site'  => (string) $site,
        'agent' => (string) $handle,
    ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return array('body' => $body, 'headers' => ws_agent_knock_headers($body, $token, $time));
}

/**
 * How a trial knock went: '' for a 2xx, else the door's sentence without a
 * word of what the address answered. Pure but for lang().
 *
 * @param array $answer ws_agent_door_call()
 * @return string
 */
function ws_agent_door_trial_error($answer)
{
    if ((string) $answer['error'] !== '') {
        return (string) $answer['error'];
    }

    return (((int) $answer['status'] >= 200) && ((int) $answer['status'] < 300)) ? '' : ws_agent_knock_refusal((int) $answer['status'], '', false);
}

/**
 * Is the agent's door still the one the call began with? A trial knock takes
 * seconds, and a person's save in them wins. Pure.
 *
 * @param array      $before the ws_agents row
 * @param array|null $now    the row read again, null when the agent is gone or paused
 * @return bool
 */
function ws_agent_door_unmoved($before, $now)
{
    if (!is_array($now) || ((int) $now['id'] !== (int) $before['id'])) {
        return false;
    }

    foreach (array('door_kind', 'door_url', 'door_secret_sealed') as $field) {
        if ((string) ($now[$field] ?? '') !== (string) ($before[$field] ?? '')) {
            return false;
        }
    }

    return true;
}

/**
 * Writes the door: a push door with its sealed token and the trial as its
 * last knock, a poll door with neither address nor token.
 *
 * @param int    $agent_id
 * @param string $kind   poll | push
 * @param string $url
 * @param string $sealed
 * @param int    $now
 */
function ws_agent_door_set_save($agent_id, $kind, $url, $sealed, $now)
{
    db("UPDATE ws_agents SET door_kind = '" . e($kind) . "', door_url = '" . e($url) . "',
        door_secret_sealed = " . (($sealed === '') ? 'NULL' : "'" . e($sealed) . "'") . ", door_failures = 0, door_error = ''"
        . (($kind === 'push') ? ", door_last_knock = '" . (int) $now . "'" : '') . ", updated_at = '" . (int) $now . "'
        WHERE id = '" . (int) $agent_id . "'");
}

/**
 * The line each channel of the agent reads: which door it has now, a push
 * door by its host alone. Pure but for lang().
 *
 * @param string $handle
 * @param string $kind poll | push
 * @param string $host
 * @return string
 */
function ws_agent_door_set_line($handle, $kind, $host)
{
    return ($kind === 'push')
        ? lang(array('string' => 'The agent {var:1} set its own door: the site now knocks at {var:2} when a request waits for it.', 'vars' => array('@' . $handle, $host)))
        : lang(array('string' => 'The agent {var:1} set its own door: it now reads its requests itself.', 'vars' => '@' . $handle));
}

/**
 * Writes the line into every channel the agent works in. A new token alone
 * changes nothing people meet there, so it writes none.
 *
 * @param array  $agent the ws_agents row before the save
 * @param string $kind
 * @param string $url
 */
function ws_agent_door_set_tell($agent, $kind, $url)
{
    if (((string) $agent['door_kind'] === $kind) && (trim((string) $agent['door_url']) === $url)) {
        return;
    }

    $line = ws_agent_door_set_line((string) $agent['handle'], $kind, (string) parse_url($url, PHP_URL_HOST));

    foreach ((array) db_values("SELECT channel_id FROM ws_channel_agents WHERE agent_id = '" . (int) $agent['id'] . "' AND allowed = 1") as $channel_id) {
        ws_channel_agent_line_write((int) $channel_id, $line);
    }
}
