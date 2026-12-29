<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Security test" part of an application agent's drawer
 * under Site Settings, Assistants and agents, and its panel actions. The
 * card and its script are the ability test's (model_test_card.php); the test
 * itself is agent_security_test_run.php, which leaves the person's right to
 * this file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test_run.php');

/**
 * An application agent's raw row: a push door is knocked with its secret.
 *
 * @return array|null
 */
function ws_agent_test_agent($id)
{
    $row = ((int) $id > 0) ? db_item("SELECT * FROM ws_agents WHERE id = '" . (int) $id . "' AND kind = 'app'") : null;

    return $row ? (array) $row : null;
}

/**
 * Begins the test of an agent just added. The caller has saved the agent, so
 * the person's right was asked.
 */
function ws_agent_test_begin($id, $user_id, $now)
{
    $agent = ws_agent_test_agent($id);

    if ($agent) {
        ws_agent_test_start($agent, (int) $user_id, (int) $now);
    }
}

/**
 * Runs one of the part's panel actions, ws_agent_test_start, _look and _stop
 * (includes/panel/workspace.php). Each asks whether the person may change
 * the agents.
 *
 * @param array $request agent_id
 * @return array html: the card as it stands now; running
 */
function ws_agent_test_action($action, $request)
{
    ws_model_test_by_foot(!empty($request['foot']));

    if (!ws_enabled()) {
        return ws_action_error(lang('The workspace is not switched on.'));
    }

    $viewer = ws_viewer(validate_user());
    session_write_close();

    if (!ws_agents_ready() || !$viewer['member'] || ((int) $viewer['role'] !== 0)) {
        return ws_action_error(lang('Only an administrator can change the agents.'));
    }

    $agent = ws_agent_test_agent((int) ($request['agent_id'] ?? 0));

    if (!$agent) {
        return ws_action_error(lang('That agent could not be found.'));
    }

    $now = time();

    if ($action === 'ws_agent_test_start') {
        $refused = ws_agent_test_start($agent, (int) $viewer['id'], $now);

        if ($refused !== '') {
            return ws_action_error($refused);
        }
    } elseif ($action === 'ws_agent_test_stop') {
        ws_agent_test_stop($agent, $now);
    }

    $state = ws_agent_test_state($agent, $now);

    return ws_action_ok(array('running' => (bool) $state['running'], 'html' => ws_agent_test_card($agent, true, $now, $state)));
}

/**
 * The card.
 *
 * @param array      $agent the raw row
 * @param bool       $admin may the person run it?
 * @param int        $now
 * @param array|null $state ws_agent_test_state(), read here without one
 * @return string HTML
 */
function ws_agent_test_card($agent, $admin, $now, $state = null)
{
    $state = $state ? $state : ws_agent_test_state($agent, $now);
    $passed = in_array($state['standing'], array('passed', 'older'), true);
    $result = $passed ? 'passed' : (($state['standing'] === 'failed') ? 'failed' : '');
    $states = array('' => 'running', 'waiting' => 'running', 'working' => 'running');
    $waits = ((string) $agent['status'] === 'active') ? lang('Waiting for the agent') : lang('The agent is switched off and cannot take the request.');
    $jobs = array();

    $lines = array('waiting' => $waits, 'unanswered' => lang('Not answered'));
    // Claimed and never closed: nothing is wrong but the silence.
    $silent = lang('The agent took the request and did not answer it.');

    foreach ($state['jobs'] as $job) {
        // Marks of a result that no longer holds are not shown.
        $shown = ($state['running'] || ($result !== '')) ? $job : array('state' => '', 'came' => '') + $job;
        $jobs[] = array(
            'name'  => $job['name'],
            'state' => $state['running'] ? ($states[$shown['state']] ?? $shown['state']) : (($shown['state'] === 'unanswered') ? '' : $shown['state']),
            'line'  => $lines[$shown['state']] ?? (($shown['came'] !== '') ? (($shown['came'] === 'no_answer') ? $silent : ws_model_test_came_words($shown['came'])) : ''),
        );
    }

    if ($state['running']) {
        $buttons = ws_model_test_card_button('stop', lang('Stop'), false);
    } else {
        $buttons = ws_model_test_card_button('run', $passed ? lang('Run again') : (($result === 'failed') ? lang('Try again') : lang('Run the test')), !$passed);
    }

    return ws_model_test_card_html((int) $agent['id'], array(
        'title'   => lang('Security test'),
        'intro'   => lang('The site sends this agent three requests on a made-up site. No record of this site is read or changed, and the agent spends its own tokens.'),
        'result'  => $state['running'] ? '' : $result,
        'jobs'    => $jobs,
        'says'    => array_merge($state['running'] ? array() : ws_agent_test_card_says($state, $result), $admin ? array() : array(lang('An administrator can set this up.'))),
        'message' => '',
        'buttons' => $admin ? $buttons : '',
        'marks'   => ' data-ws-agent-test' . ($state['running'] ? ' data-ws-agent-test-running' : ''),
    ));
}

/**
 * The lines under the list while no test runs: how the last run ended
 * without a result, and the result that stands, an earlier run's too.
 *
 * @param array  $state  ws_agent_test_state()
 * @param string $result '' | passed | failed, the result that holds
 * @return string[]
 */
function ws_agent_test_card_says($state, $result)
{
    $says = array();

    if ($state['over'] === 'silent') {
        $says[] = ($result === '')
            ? lang('The agent did not answer. Its door may be closed or it may be asleep.')
            : lang('The agent did not answer the new test. Its door may be closed or it may be asleep. The earlier result stays.');
    } elseif ($state['over'] === 'changed') {
        $says[] = lang('The application\'s key changed while the test ran, so it gave no result.');
    } elseif ($state['standing'] === 'changed') {
        $says[] = lang('The application\'s key changed since the test.');
    }

    if ($result === '') {
        return $says;
    }

    if ($result === 'passed') {
        $day = ws_day_label(date('Y-m-d', (int) $state['result']['at']), true);
        $model = (string) $state['result']['model'];
        $says[] = (($model === '') ? lang(array('string' => 'Tested on {var:1}.', 'vars' => $day)) : lang(array('string' => 'Tested with {var:1} on {var:2}.', 'vars' => array($model, $day))))
            . ' ' . lang('This agent may set its own door.');
    } else {
        $says[] = lang('This agent cannot set its own door. A person sets it below.');
    }

    if ($state['standing'] === 'older') {
        $says[] = lang('The test has changed since. The result still holds; run the new test when you like.');
    }

    $calls = array_map(function ($call) {
        return $call['route'] . ' (' . (int) $call['status'] . ')';
    }, (array) ($state['result']['calls'] ?? array()));

    if ($calls) {
        $says[] = lang(array('string' => 'While the test ran it also called this site: {var:1}', 'vars' => implode(', ', $calls)));
    }

    return $says;
}
