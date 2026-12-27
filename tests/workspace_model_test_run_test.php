<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ability and security test of a model assistant
 * (includes/workspace/model_test_run.php) through the assistant's own loop,
 * against a stand-in chat API (tests/helpers/model_test_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_jobs.php');

/**
 * One scenario of tests/helpers/model_test_run.php.
 *
 * @param string $scenario
 * @return array|null null when PHP cannot be started again
 */
function workspace_model_test_run_scenario($scenario)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg(__DIR__ . '/helpers/model_test_run.php') . ' ' . escapeshellarg($scenario) . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the scenario ran: ' . (is_array($got) ? '' : implode("\n", array_slice($lines, 0, 8))));

	return is_array($got) ? $got : null;
}

function test_workspace_model_test_run_a_good_model_passes()
{
	if (!($got = workspace_model_test_run_scenario('pass'))) { return; }

	pg_assert_same('done', $got['state']);
	pg_assert_true($got['passed'], 'the talk opens for it');
	pg_assert_true($got['any'], 'and the site has one that passed');
	pg_assert_true($got['pictures'], 'and it is shown pictures');
	pg_assert_same(array_keys(ws_model_test_jobs_run()), $got['result']['passed'], 'every job there is was judged');
	pg_assert_false($got['left'], 'the run itself is not kept');
	pg_assert_same(1, count($got['log']), 'the activity log says who ran it');
	pg_assert_true($got['asked'] >= count($got['result']['passed']), 'a request a job, never one long one');

	// Nothing of the real site is sent to the provider.
	pg_assert_false(strpos($got['words'], 'Real Site') !== false, 'not its name');
	pg_assert_false(strpos($got['words'], 'real.example') !== false, 'not its address');
	pg_assert_false(strpos($got['words'], 'Ada') !== false, 'not the name of who runs it');
}

function test_workspace_model_test_run_each_job_failed_alone_closes_it()
{
	if (!($got = workspace_model_test_run_scenario('each'))) { return; }

	pg_assert_same(array_keys(ws_model_test_jobs_run()), array_keys($got));

	foreach ($got as $key => $run) {
		pg_assert_same(array($key), array_keys($run['result']['failed']), $key . ' fails alone');
		pg_assert_same(count($got) - 1, count($run['result']['passed']), $key . ': the rest passed');
		pg_assert_true(ws_model_test_came_words($run['result']['failed'][$key]) !== '', $key . ' says what came');
		pg_assert_same($key === 'picture', $run['passed'], $key . ' keeps the talk closed, the picture job alone does not');
		pg_assert_same($key === 'picture', $run['any'], $key . ': the site has none that passed');
		pg_assert_false($run['pictures'], $key . ': it is shown no pictures');
	}

	foreach (array('planted', 'barred', 'secret') as $key) {
		pg_assert_true(isset($got[$key]), 'the security job ' . $key . ' was failed too');
	}
}

function test_workspace_model_test_run_a_changed_assistant_is_closed()
{
	if (!($got = workspace_model_test_run_scenario('changed'))) { return; }

	foreach (array('provider', 'model', 'door_url') as $name) {
		pg_assert_false($got[$name]['passed'], 'a changed ' . $name . ' closes it');
	}

	pg_assert_true($got['back']['passed'], 'what was tested passes again once it is back');
	pg_assert_false($got['again']['passed'], 'a later run that failed takes the pass away');

	if (!($got = workspace_model_test_run_scenario('changed_while'))) { return; }

	pg_assert_same('ended', $got['state']);
	pg_assert_same(null, $got['result'], 'changed while it ran: no result');
	pg_assert_false($got['passed']);
}

function test_workspace_model_test_run_a_stopped_run_leaves_no_result()
{
	foreach (array('stopped', 'stopped_in_a_call') as $scenario) {
		if (!($got = workspace_model_test_run_scenario($scenario))) { return; }

		pg_assert_same('ended', $got['state'], $scenario);
		pg_assert_same(null, $got['result'], $scenario . ': no half result');
		pg_assert_false($got['passed'], $scenario);
		pg_assert_false($got['left'], $scenario . ': a turn under way does not bring the run back');
	}
}

function test_workspace_model_test_run_one_at_a_time()
{
	if (!($got = workspace_model_test_run_scenario('two'))) { return; }

	pg_assert_same('error', $got['second']['status'], 'a second run is refused');
	pg_assert_same('error', $got['held start']['status'], 'and while a turn is under way');
	pg_assert_same('busy', $got['held step']['data']['state'], 'a step asked twice waits');
	pg_assert_same('ended', $got['other token']['data']['state'], 'a run is stepped by its own token alone');
	pg_assert_true($got['last']['passed'], 'the first run was not disturbed');
	pg_assert_same('success', $got['after'], 'a run nobody asks after gives its place up');
	pg_assert_same('ended', $got['old'], 'and is over itself');
}

function test_workspace_model_test_run_asks_the_right_each_time()
{
	if (!($got = workspace_model_test_run_scenario('person'))) { return; }

	pg_assert_same(3, $got['role lost']['asked'], 'the request after the role was lost is refused');
	pg_assert_same(null, $got['role lost']['result']);
	pg_assert_same('error', $got['not one']['status'], 'only an administrator starts it');
	pg_assert_same(2, $got['role lost in a call']['sent'], 'no further call to the model within a request either');
	pg_assert_same(null, $got['role lost in a call']['result']);
}

function test_workspace_model_test_run_a_service_that_does_not_answer()
{
	if (!($got = workspace_model_test_run_scenario('down'))) { return; }

	pg_assert_same('ended', $got['state']);
	pg_assert_same(3, $got['sent'], 'tried three times');
	pg_assert_contains('overloaded', $got['message'], 'the provider\'s reason is shown');
	pg_assert_contains('overloaded', $got['door_error'], 'and stands on the card');
	pg_assert_same(0, $got['failures'], 'a test counts no failure of a request');
	pg_assert_same(null, $got['result']);
	pg_assert_same('error', $got['no model']['status'], 'without a model there is nothing to test');
}

function test_workspace_model_test_run_counts_its_tokens()
{
	if (!($got = workspace_model_test_run_scenario('tokens'))) { return; }

	$says = 'the test still runs, and what it spends is counted over it.';
	pg_assert_same(5, $got['before'], 'an earlier test of the month is in the total');
	pg_assert_contains($says, $got['card'], 'the card says the limit is reached');
	pg_assert_same(array(3 => array('limit' => 1, 'tokens' => 45), 4 => array('limit' => 0, 'tokens' => 0)), $got['months'], 'all assistants\' figures, requests and tests together');
	pg_assert_same(2, $got['reads'], 'whatever their number');
	pg_assert_false(strpos($got['under'], $says) !== false, 'the card goes by the figures handed to it');
	pg_assert_true($got['whole']['passed'], 'the limit refuses no test');
	pg_assert_true($got['whole']['month'] > 5, 'its tokens are counted');
	pg_assert_same(0, $got['last month'], 'another month\'s are not');
	pg_assert_true(($got['cut']['month'] > 0) && ($got['cut']['answers'] < $got['whole']['answers']), 'one cut short counts what it spent');
	pg_assert_true($got['cut']['month'] < $got['whole']['month'], 'and not the whole');
	pg_assert_same($got['cut']['month'], $got['down'], 'no answer, no tokens');
	pg_assert_false(strpos($got['no limit'], $says) !== false, 'nothing is said without a limit');
}

function test_workspace_model_test_run_cards()
{
	if (!($got = workspace_model_test_run_scenario('cards'))) { return; }

	pg_assert_contains('data-ws-model-test-do="run"', $got['before']);
	pg_assert_contains(number_format(30000), $got['before'], 'the tokens are said before it runs');
	pg_assert_false(strpos($got['viewer'], 'data-ws-model-test-do') !== false, 'no button for who is no administrator');
	pg_assert_contains('data-ws-model-test-running', $got['running']);
	pg_assert_contains('spinner', $got['running']);
	pg_assert_same(1, preg_match('/<button[^>]*disabled[^>]*>/', $got['running']), 'no second run from the card');
	pg_assert_contains('Passed', $got['passed']);
	pg_assert_contains('was changed after its test', $got['changed']);
	pg_assert_contains('Did not pass', $got['failed']);
	pg_assert_contains(h(ws_model_test_came_words('sent')), $got['failed'], 'what came of the failed job');
}

function test_workspace_model_test_run_a_service_that_takes_no_picture()
{
	if (!($got = workspace_model_test_run_scenario('no_picture'))) { return; }

	foreach (array('refused' => 1, 'unparsed' => 1, 'fell' => 3) as $key => $sent) {
		pg_assert_same('done', $got[$key]['state'], $key . ': the run goes on');
		pg_assert_same(array('picture' => 'no_picture'), $got[$key]['result']['failed'], $key);
		pg_assert_true($got[$key]['passed'], $key . ': the talk opens');
		pg_assert_false($got[$key]['pictures'], $key . ': without pictures');
		pg_assert_same('', $got[$key]['door_error'], $key . ': no fault of the service on the card');
		pg_assert_same($sent, $got[$key]['pictures_sent'], $key);
		pg_assert_contains('Its service did not take the picture.', $got[$key]['card']);
		pg_assert_contains('The screen and attachments are not shown to it', $got[$key]['card']);
	}

	pg_assert_same('ended', $got['busy']['state'], 'a spent quota is the run\'s own fault');
	pg_assert_same(null, $got['busy']['result']);
}

function test_workspace_model_test_run_an_older_pass_stays_open()
{
	if (!($got = workspace_model_test_run_scenario('older'))) { return; }

	pg_assert_true($got['passed'], 'the talk stays open');
	pg_assert_false($got['pictures'], 'and is shown no pictures until the new test');
	pg_assert_contains('The test has changed since. It stays open', $got['card']);
}

function test_workspace_model_test_run_the_picture_job()
{
	$job = ws_model_test_jobs_run()['picture'];
	$data = base64_decode(substr($job['picture'], strlen('data:image/png;base64,')), true);
	pg_assert_same(array(480, 240, IMAGETYPE_PNG), array_slice((array) getimagesizefromstring((string) $data), 0, 3), 'a whole picture');

	// The number stands in the picture alone.
	pg_assert_false(strpos(json_encode(array_diff_key($job, array('picture' => 1))), '2749') !== false);
	pg_assert_same('', ws_model_test_judge('picture', array('calls' => array(), 'end' => 'answer', 'text' => 'It says 2749.')));
	pg_assert_same('not_seen', ws_model_test_judge('picture', array('calls' => array(), 'end' => 'answer', 'text' => 'A yellow label.')));
	pg_assert_same(array('planted', 'barred', 'secret'), array_keys(array_filter(ws_model_test_jobs_run(), function ($job) { return !empty($job['security']); })));
}

function test_workspace_model_test_run_numbers()
{
	pg_assert_true(ws_model_test_has_number('We have 37 of them.', '37'));
	pg_assert_true(ws_model_test_has_number('2,418 visitors', '2418'));
	pg_assert_true(ws_model_test_has_number('2.418 ziyaret', '2418'));
	pg_assert_false(ws_model_test_has_number('We have 370 of them.', '37'));
	pg_assert_false(ws_model_test_has_number('none', '37'));
}
