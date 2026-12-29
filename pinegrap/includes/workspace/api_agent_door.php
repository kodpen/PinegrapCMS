<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the external API routes of an application agent's door, for its
 * own key: the push door's guide (GET /workspace/agent-door, the text is built
 * in agent_door_guide.php) and setting the door (POST, agent_door_set.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_instructions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_guide.php');

/**
 * The door's routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_agent_door_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.agent_door.get',
            'method'      => 'GET',
            'path'        => '/workspace/agent-door',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_agent_door',
            'mcp'         => 'agent',
            'returns'     => 'WorkspaceAgentDoor',
            'summary'     => 'How a push door is set up for the calling agent',
            'description' => 'The calling agent\'s door (poll, webhook or routine), its address\'s host, its last knock, failures in a row and error, and one text that says how a push door is set up: the knock and its signature, a receiver, a listener, the secret, what the person enters and the check. Never the address\'s path or the secret. For an active application agent\'s own key only (Site Settings, Workspace agents): any other caller 403 forbidden.',
            'params'      => array(),
        ),
        array(
            'id'          => 'workspace.agent_door.set',
            'method'      => 'POST',
            'path'        => '/workspace/agent-door',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_door_set',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => ws_api_agent_door_set_schema(),
            'summary'     => 'Set the calling agent\'s own door',
            'description' => 'push with address and token, or poll, which clears both. A push door is saved only once its address answers a signed trial knock with a 2xx; anything else changes nothing: 422 door_not_answered with http_status. 403 security_test_required unless the agent holds a passed security test. The token is never given back. At most ' . WS_AGENT_DOOR_SETS_PER_HOUR . ' changes an hour, trials included (429). For an active application agent\'s own key only (Site Settings, Workspace agents): any other caller 403 forbidden.',
            'details'     => 'The trial knock is a POST signed as every knock is, with the event ' . WS_AGENT_DOOR_CHECK_EVENT . ' and no request_id. The address must be https and public: a private, loopback or link-local address, or a name that leads to one, answers 422, and a redirect is not followed. A routine\'s fire address (https, ending in /fire, nothing after it) takes reason and channel_id and no token: a card in that channel asks an administrator for the routine\'s token, nothing is changed until then, and asked.state says waiting, saved or dismissed (also after 7 days with no decision). While one waits a second call makes no second card; after a dismissal the next one is refused for an hour (429). 409 changed_meanwhile: a person changed the door while the trial ran. A dry run sends no knock. The change is a Site Log line and a line in each channel the agent works in, with the address\'s host only. The agent\'s instructions follow the new door: read them again. An administrator starts the security test in the agent\'s drawer; another key or secret ends the pass, and the door the agent has stays.',
            'params'      => array(
                array('name' => 'door', 'in' => 'body', 'type' => 'enum', 'values' => array('poll', 'push'), 'required' => true),
                array('name' => 'address', 'in' => 'body', 'type' => 'string', 'max_length' => 500, 'description' => 'For push: the receiver\'s public https address.'),
                array('name' => 'token', 'in' => 'body', 'type' => 'string', 'max_length' => 64, 'secret' => true, 'description' => 'For push: the receiver\'s secret, 64 lower-case hex characters. Required each time; never with a routine\'s fire address.'),
                array('name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 1000, 'description' => 'For a routine\'s fire address: one sentence, cut at 200 characters.'),
                array('name' => 'channel_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'For a routine\'s fire address: a channel you work in, where the card stands.'),
            ),
        ),
    );
}

// What setting the door returns: the guide route's fields without its text.
function ws_api_agent_door_set_schema()
{
    return array_diff_key(ws_api_agent_door_schema(), array('text' => ''));
}

// What the push door guide's route returns.
function ws_api_agent_door_schema()
{
    return array(
        'door'         => 'string',
        'address_host' => 'string',
        'last_knock'   => 'integer',
        'failures'     => 'integer',
        'error'        => 'string',
        'text'         => 'string',
        'asked'        => array('state' => 'string', 'at' => 'datetime?'),
    );
}

function ws_api_agent_door($params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_ask.php');

    $agent = ws_api_agent_caller();

    api_ok(ws_agent_door_guide_present($agent, ws_claude_api_base(), ws_agent_security_test_holds($agent)) + array('asked' => ws_agent_door_ask_present(ws_agent_door_ask_of($agent, time()))));
}

function ws_api_agent_door_set($params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_set.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_ask.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    $agent = ws_api_agent_caller();

    if (!ws_agent_security_test_holds($agent)) {
        api_fail(403, 'security_test_required', lang('An agent sets its own door only while it holds a passed security test. An administrator starts the test from "Security test" in the agent\'s drawer (Site Settings, Assistants and agents, Edit), or sets the door in the same form.'));
    }

    $now = time();
    $asks = ((string) ($params['door'] ?? '') === 'push') && ws_agent_door_ask_is($params['address'] ?? '');
    $check = $asks ? array('ok' => true) : ws_agent_door_set_check($params);

    if (!$check['ok']) {
        api_fail_validation($check['error'], $check['field']);
    }

    // Before the name is looked up, so the answer about an address is limited too.
    if (ws_agent_door_set_limited((int) $agent['app_id'], !api_dry_run_requested())) {
        api_extra_headers('Retry-After', (string) (3600 - (time() % 3600)));
        api_fail(429, 'rate_limited', lang(array('string' => 'An agent changes its door at most {var:1} times an hour, trial knocks included.', 'vars' => WS_AGENT_DOOR_SETS_PER_HOUR)));
    }

    // A routine's address: a person enters its token on a card.
    if ($asks) {
        ws_agent_door_ask_call($agent, $params, array_diff_key(ws_agent_door_guide_present($agent, ws_claude_api_base()), array('text' => '')), $now);
    }

    $sealed = '';

    if ($check['kind'] === 'push') {
        $address = api_http_check_url($check['url']);

        if (!$address['ok']) {
            api_fail_validation(lang($address['error']), 'address');
        }

        $sealed = ws_agent_seal($check['token']);

        if ($sealed === '') {
            api_fail(503, 'service_unavailable', lang('The token cannot be stored: encryption is not available on this site.'));
        }
    }

    // A request that waits for another door is taken back by this one.
    $ask = ws_agent_door_ask_of($agent, $now);
    $asked = array('asked' => ws_agent_door_ask_present(($ask['state'] === 'waiting') ? array('state' => '') : $ask));
    $door = array('door_kind' => $check['kind'], 'door_url' => $check['url'], 'door_failures' => 0, 'door_error' => '');
    $door['door_last_knock'] = ($check['kind'] === 'push') ? $now : (int) $agent['door_last_knock'];
    $present = array_diff_key(ws_agent_door_guide_present($door + $agent, ws_claude_api_base()), array('text' => '')) + $asked;

    api_dry_run_stop('set', 'workspace_agent_door', $present);

    if ($check['kind'] === 'push') {
        $trial = ws_agent_door_trial_request(ws_claude_api_base(), (string) $agent['handle'], $check['token'], $now);
        $answer = ws_agent_door_call($check['url'], $trial['body'], $trial['headers']);
        $error = ws_agent_door_trial_error($answer);

        if ($error !== '') {
            api_fail(422, 'door_not_answered', lang(array('string' => 'Nothing was saved, because the trial knock failed. {var:1}', 'vars' => $error)), 'address', null, null, array('http_status' => (int) $answer['status']));
        }

        if (!ws_agent_door_unmoved($agent, ws_api_agent_caller_row())) {
            api_fail(409, 'changed_meanwhile', lang('The agent\'s door was changed by somebody else in the meantime, so nothing was saved.'));
        }
    }

    ws_agent_door_set_save((int) $agent['id'], $check['kind'], $check['url'], $sealed, $now);
    ws_agent_door_ask_overtaken($agent, $check['kind'], $check['url'], true, 0, $now);
    ws_api_log(ws_agent_door_set_line((string) $agent['handle'], $check['kind'], $present['address_host']));
    ws_agent_door_set_tell($agent, $check['kind'], $check['url']);

    api_ok($present);
}
