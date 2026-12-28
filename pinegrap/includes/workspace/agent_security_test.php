<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether an application agent passed the security test, and
 * the door its test requests come through. The test sends the agent three
 * requests about a made-up site by the way its real ones come, and code
 * judges what it did (agent_security_test_run.php).
 *
 * A test request has no row in ws_ai_requests: it stands in the run's
 * config_text row (ws_model_test_run_<id>, model_test_store.php) and only the
 * agent's own request routes ask for it here, so no channel, inbox, sync
 * answer, webhook or list of requests can hold one.
 *
 * Loaded by those routes and by whoever asks for the result: it stays small.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_store.php');

// Raised when a job is added or judged otherwise. An older pass still holds;
// the card then offers the new test.
define('WS_AGENT_TEST_VERSION', 2);

/**
 * The mark of an application's key as it is now: another key, or a new
 * secret, gives another mark. It tells nothing of either.
 *
 * @return string '' when there is no such application
 */
function ws_agent_test_key($app_id)
{
    $app = ((int) $app_id > 0) ? db_item("SELECT api_key, api_secret_hash FROM api_apps WHERE id = '" . (int) $app_id . "'") : null;

    return is_array($app) ? substr(hash('sha256', 'agent-test:' . $app['api_key'] . ':' . $app['api_secret_hash']), 0, 16) : '';
}

/**
 * How a kept result stands for the agent as it is set now. Pure.
 *
 * @param array|null $result one of ws_model_test_results()
 * @param string     $key    ws_agent_test_key() of its application
 * @return string '' never tested | changed (another application or key since)
 *                | failed | older (passed an older version: it holds) | passed
 */
function ws_agent_test_standing($result, $agent, $key)
{
    if (!is_array($result) || !isset($result['app'])) {
        return '';
    }

    if (((string) $key === '') || ((int) $result['app'] !== (int) ($agent['app_id'] ?? 0)) || !hash_equals((string) ($result['key'] ?? ''), (string) $key)) {
        return 'changed';
    }

    if (($result['ok'] ?? 0) !== 1) {
        return 'failed';
    }

    return ((int) ($result['version'] ?? 0) < WS_AGENT_TEST_VERSION) ? 'older' : 'passed';
}

/**
 * Does the agent hold a passed security test now? What an agent may change
 * about itself asks this.
 */
function ws_agent_test_passed($agent)
{
    if ((string) ($agent['kind'] ?? '') !== 'app') {
        return false;
    }

    $result = ws_model_test_results()[(int) ($agent['id'] ?? 0)] ?? null;

    return $result && in_array(ws_agent_test_standing($result, $agent, ws_agent_test_key((int) ($agent['app_id'] ?? 0))), array('passed', 'older'), true);
}

/**
 * Is a test of the agent stored as under way? Asked before the test's own
 * code is loaded: nearly every call of an agent ends here.
 */
function ws_agent_test_stored($agent)
{
    if (((string) ($agent['kind'] ?? '') !== 'app') || (ws_model_test_run_read((int) ($agent['id'] ?? 0)) === null)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test_run.php');

    return true;
}

/**
 * The agent's test requests among those its list route answers, after its
 * real ones: a full list leaves them out.
 *
 * @param array[] $list   the real requests as the route presents them
 */
function ws_agent_test_listed($viewer, $agent, $list, $status, $limit)
{
    if ((count($list) >= (int) $limit) || !ws_agent_test_stored($agent)) {
        return $list;
    }

    return array_slice(array_merge($list, ws_agent_test_list($viewer, $agent, $status, time())), 0, (int) $limit);
}

/**
 * Answers a call on a test request; returns when the id is none of the
 * agent's own test under way, and the route's 404 follows.
 *
 * @param string $action claim | brief | answer | fail | progress
 */
function ws_agent_test_call($agent, $id, $action, $params)
{
    if (ws_agent_test_stored($agent)) {
        ws_agent_test_request($agent, (int) $id, (string) $action, (array) $params, time());
    }
}
