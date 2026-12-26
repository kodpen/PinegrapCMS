<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's web address after the flow was taken over
 * (includes/workspace/flow_web_known.php): asked once before the flow goes
 * live, renewed or kept, one Site Log line without the address; what the
 * take-over's question says comes with the flow; who reads its past runs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_takeover.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/flow_web_known_run.php');

function workspace_flow_web_known_test_file($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

// Owed from the take-over on, while the flow has an address and what goes
// live starts by it; without an answer it does not go live.
function test_workspace_flow_web_known_is_owed()
{
	$out = pg_test_flow_web_known_run(<<<'PHP'
ws_flow_web_known_taken(7);
$out['no address'] = $store;
ws_flow_web_renew(array(), $flow);
$out['never taken over'] = array(ws_flow_web_known($flow), ws_flow_web_answer_check($flow, $web, '')['ok']);
ws_flow_web_known_forget(7);
ws_flow_web_known_taken(7);
$out['taken over'] = ws_flow_web_known($flow);
$refused = ws_flow_web_answer_check($flow, $web, '');
$out['no answer'] = array($refused['ok'], $refused['status'], $refused['field']);
$out['no such answer'] = ws_flow_web_answer_check($flow, $web, 'yes')['field'];
$out['a list'] = ws_flow_web_answer_check($flow, $web, array('keep'))['field'];
$out['answers'] = array(ws_flow_web_answer_check($flow, $web, 'renew')['ok'], ws_flow_web_answer_check($flow, $web, 'keep')['ok']);
$out['another start'] = ws_flow_web_answer_check($flow, $hand, '')['ok'];
ws_flow_web_answer_write(array(), $flow, $hand, 'keep');
$out['still owed'] = ws_flow_web_known($flow);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'no address'       => array(),
		'never taken over' => array('', true),
		'taken over'       => 'owed',
		'no answer'        => array(false, 422, 'web_address'),
		'no such answer'   => 'web_address',
		'a list'           => 'web_address',
		'answers'          => array(true, true),
		'another start'    => true,
		'still owed'       => 'owed',
	), $out);
}

// Kept: the address stays, the question is not asked again, the line under
// the address stays until it is renewed. A second take-over asks again.
function test_workspace_flow_web_known_kept()
{
	$out = pg_test_flow_web_known_run(<<<'PHP'
ws_flow_web_renew(array(), $flow);
ws_flow_web_known_taken(7);
$address = ws_flow_web_address($flow);
$log = array();
$out['written'] = ws_flow_web_answer_write(array(), $flow, $web, 'keep')['ok'];
$out['same address'] = ($address !== '') && (ws_flow_web_address($flow) === $address);
$out['known'] = ws_flow_web_known($flow);
$out['asked again'] = !ws_flow_web_answer_check($flow, $web, '')['ok'];
ws_flow_web_answer_write(array(), $flow, $web, 'renew');
$out['an answer nobody asks for'] = (ws_flow_web_address($flow) === $address);
$out['log'] = $log;
ws_flow_web_known_taken(7);
$out['taken over again'] = ws_flow_web_known($flow);
ws_flow_web_renew(array(), $flow);
$out['renewed later'] = ws_flow_web_known($flow);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'written'                   => true,
		'same address'              => true,
		'known'                     => 'kept',
		'asked again'               => false,
		'an answer nobody asks for' => true,
		'log'                       => array('workspace flow (Orders): the web address its owner before knew was kept'),
		'taken over again'          => 'owed',
		'renewed later'             => '',
	), $out);
}

// Renewed: a new secret, no mark, one line that does not hold the address;
// a request beaten to the question, or a write that failed, does not go on.
function test_workspace_flow_web_known_renewed()
{
	$out = pg_test_flow_web_known_run(<<<'PHP'
ws_flow_web_renew(array(), $flow);
ws_flow_web_known_taken(7);
$address = ws_flow_web_address($flow);
$log = array();
$GLOBALS['fails'] = 'ws_flow_web_7';
$failed = ws_flow_web_answer_write(array(), $flow, $web, 'renew');
$out['not written'] = array($failed['ok'], ws_flow_web_known($flow), ws_flow_web_address($flow) === $address, $log);
$GLOBALS['fails'] = '';
$store['ws_flow_known_7'] = 'kept';
$late = ws_flow_web_answer_write(array(), $flow, $web, 'renew');
$out['beaten'] = array($late['ok'], $late['status'], ws_flow_web_address($flow) === $address, $log);
$store['ws_flow_known_7'] = 'owed';
ws_flow_web_known_forget(7);
$out['written'] = ws_flow_web_answer_write(array(), $flow, $web, 'renew')['ok'];
$new = ws_flow_web_address($flow);
$out['new address'] = ($new !== '') && ($new !== $address);
$out['rows'] = array_keys($store);
$out['log'] = $log;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'not written' => array(false, 'owed', true, array()),
		'beaten'      => array(false, 409, true, array()),
		'written'     => true,
		'new address' => true,
		'rows'        => array('ws_flow_web_7'),
		'log'         => array('workspace flow (Orders): the web address its owner before knew was renewed'),
	), $out);
}

// The boxes that call an outside address: one mark with the web address's,
// from the take-over to the first publish; renewing or keeping the web
// address leaves it, and publishing leaves the web address's.
function test_workspace_flow_web_known_outside_boxes()
{
	$out = pg_test_flow_web_known_run(<<<'PHP'
$hook = array('nodes' => array($web['nodes'][0],
	array('id' => 'n2', 'kind' => 'webhook', 'config' => array('url' => 'https://hooks.x.test/s3cret', 'text' => '')),
	array('id' => 'n3', 'kind' => 'web_check', 'config' => array('url' => 'https://x.test/'))));
$out['counted'] = array(ws_flow_outside_addresses($hook), ws_flow_outside_addresses($web), ws_flow_outside_addresses(null),
	ws_flow_outside_addresses(array('nodes' => array(array('id' => 'n2', 'kind' => 'webhook', 'config' => array('url' => ''))))));
ws_flow_web_known_taken(7, $hook);
$out['no web address'] = array($store, ws_flow_outside_known(7), ws_flow_web_known($flow));
ws_flow_outside_known_published(7);
$out['published'] = array($store, ws_flow_outside_known(7));
ws_flow_web_renew(array(), $flow);
ws_flow_web_known_taken(7, $hook);
$out['both'] = array($store['ws_flow_known_7'], ws_flow_web_known($flow));
ws_flow_web_answer_write(array(), $flow, $hook, 'keep');
$out['kept'] = $store['ws_flow_known_7'];
ws_flow_outside_known_published(7);
$out['kept, published'] = array($store['ws_flow_known_7'], ws_flow_web_known($flow), ws_flow_outside_known(7));
ws_flow_web_known_taken(7, $hook);
ws_flow_web_renew(array(), $flow);
$out['renewed before the publish'] = array($store['ws_flow_known_7'], ws_flow_web_known($flow), ws_flow_outside_known(7));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'counted'                    => array(2, 0, 0, 0),
		'no web address'             => array(array('ws_flow_known_7' => 'boxes'), true, ''),
		'published'                  => array(array(), false),
		'both'                       => array('owed boxes', 'owed'),
		'kept'                       => 'kept boxes',
		'kept, published'            => array('kept', 'kept', false),
		'renewed before the publish' => array('boxes', '', true),
	), $out);

	pg_assert_contains('ws_flow_outside_known_published($flow_id)', pg_test_function_source('ws_flow_publish'));
	pg_assert_contains("ws_flow_web_known_save((int) \$flow['id'], '')", pg_test_function_source('ws_flow_bin_write'), 'the mark goes with the flow');
	pg_assert_same('boolean', ws_api_flow_schema()['outside_known_before'] ?? '');
	pg_assert_contains("'outside_known_before' => ws_flow_outside_known(", pg_test_function_source('ws_api_flows_supervision'));
	pg_assert_contains("'outside_known' => \$edit &&", pg_test_function_source('ws_flow_detail'));
}

// The take-over leaves the mark; both ways a flow goes live ask, and carry
// the answer out before the flow is live.
function test_workspace_flow_web_known_doors()
{
	$take = pg_test_function_source('ws_flow_take');

	pg_assert_true(strpos($take, 'ws_flow_web_known_taken(') > strpos($take, 'mysqli_affected_rows'), 'once the flow was won');
	pg_assert_contains("ws_flow_web_answer_check(\$flow, \$graph, \$data['web_address'] ?? '')", pg_test_function_source('ws_flow_publish_check'));
	pg_assert_contains("'web_address'", pg_test_function_source('ws_flow_resume_check'));

	foreach (array('ws_flow_publish', 'ws_flow_resume') as $function) {
		$source = pg_test_function_source($function);
		$answer = strpos($source, 'ws_flow_web_answer_write(');

		pg_assert_true(($answer !== false) && ($answer < strpos($source, "status = 'live'")), $function . ': the old address never starts it');
	}

	pg_assert_false(strpos(workspace_flow_web_known_test_file('includes/workspace/bootstrap.php'), 'flow_web_known') !== false, 'read where it is asked');
}

// The API's own calls name the choice.
function test_workspace_flow_web_known_api()
{
	$asked = array();

	foreach (ws_api_routes() as $route) {
		if (in_array($route['id'], array('workspace.flows.publish', 'workspace.flows.resume'), true)) {
			foreach ($route['params'] as $param) {
				if ($param['name'] === 'web_address') {
					$asked[$route['id']] = array($param['values'], !empty($param['required']), !empty($route['mcp'] ?? true));
				}
			}
		}
	}

	pg_assert_same(array(
		'workspace.flows.publish' => array(array('renew', 'keep'), false, false),
		'workspace.flows.resume'  => array(array('renew', 'keep'), false, false),
	), $asked);

	pg_assert_same('boolean', ws_api_flow_web_address_schema()['known_before'] ?? '');
	pg_assert_same(true, ws_api_flow_web_address_present(7, 'https://x.test/a', true, true)['known_before']);
}

// The publish's window, Resume's, the line under the address.
function test_workspace_flow_web_known_screen()
{
	$script = workspace_flow_web_known_test_file('assets/js/workspace_flow.js');

	pg_assert_contains("webAddressAsked(startNode(), state.graph.nodes)", $script);
	pg_assert_contains("{ value: 'renew', label: t('fl_web_address_renew'), help: t('fl_web_known_renew'), fill: true }", $script, 'the primary answer');
	pg_assert_contains("{ value: 'keep', label: t('fl_web_known_keep'), help: t('fl_web_known_keep_help') }", $script);
	pg_assert_contains('known.hidden = !address || !flow.web_known;', $script);
	pg_assert_contains("'web_known' => \$edit ?", pg_test_function_source('ws_flow_detail'), 'only to whoever may change the flow');
	pg_assert_contains('ok.hidden = answers.length > 0;', workspace_flow_web_known_test_file('assets/js/workspace.js'), 'no other button goes on');
}

// What comes with a flow taken over is said before it is taken, and who
// reads the stored values beside them.
function test_workspace_flow_web_known_words()
{
	$words = pg_test_function_source('ws_flow_js_strings');

	pg_assert_contains('The values it has stored and its past runs come with it; of those runs you read the ones started in a channel you read.', $words);
	pg_assert_contains('Everybody who reaches the flow reads them.', $words);
}

// A run of the owner before: its details are read by whoever reads the
// channel it was started in and may run the flow, the new owner as a person
// it is shared with; nothing of it is theirs to change.
function test_workspace_flow_web_known_past_runs()
{
	$out = pg_test_flow_web_known_run(<<<'PHP'
$flow += array('status' => 'paused');
$past = array('id' => 3, 'flow_id' => 7, 'actor_id' => 9, 'started_by' => 9);
$own = array('id' => 4, 'flow_id' => 7, 'actor_id' => 2, 'started_by' => 2);
$people = array('owner' => array(2, 'edit'), 'share' => array(5, 'run'), 'looks' => array(6, 'view'));
foreach ($people as $who => $person) {
	foreach (array(true, false) as $reads) {
		$viewer = array('id' => $person[0], 'member' => true, 'access' => $person[1], 'reads' => $reads);
		$access = ws_flow_run_access($viewer, $flow, $past);
		$out[$who][] = array($access, ws_flow_run_cancel_allowed($access, false));
	}
}
$out['own'] = ws_flow_run_access(array('id' => 2, 'member' => true, 'access' => 'edit', 'reads' => false), $flow, $own);
PHP
	);

	if ($out === null) {
		return;
	}

	$shared = array(array('read', false), array('', false));

	pg_assert_same(array('owner' => $shared, 'share' => $shared, 'looks' => array(array('', false), array('', false)), 'own' => 'edit'), $out);

	// The boxes' words are chosen by that same access, in the panel and the API.
	pg_assert_contains("\$run['access'] ?? '') === 'edit'", pg_test_function_source('ws_flow_run_result_of'));
	pg_assert_contains("\$run['access'] === 'edit'", workspace_flow_web_known_test_file('includes/workspace/api_flows.php'));
}
