<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who reads a page proposal over the Site API and on the Workspace's
 * buttons: the application that made it and who may read where it was left
 * (includes/fn/designer_ai_calls.php). Any other is answered as an id that
 * is not there, and nothing in a list tells of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_calls.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');

// The routes, the buttons and their gate under other names, over the rows in
// $GLOBALS['reads']; an answer leaves a handler as an exception.
function api_design_proposals_reader_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;

	$copied = array('api_design_reader', 'api_design_user_of', 'api_design_proposal_or_fail', 'api_design_proposals_list', 'api_design_proposals_get',
		'api_design_proposals_apply', 'api_design_proposal_out', 'api_design_pages_pending', 'pg_design_ai_ws_action', 'pg_design_ai_proposal_open',
		'pg_design_ai_proposals_open', 'pg_design_ai_made_by', 'pg_design_ai_proposal_app', 'pg_design_ai_left_in_channel', 'pg_design_ai_words_open');
	$stop = 'throw new RuntimeException(json_encode(array(__FUNCTION__ => func_get_args())));';
	$answers = array(
		'api_design_ready'         => '',
		'api_design_page_or_fail'  => 'return array("page_id" => func_get_arg(0));',
		'api_current_app'          => 'return $GLOBALS["reads"]["app"];',
		'api_current_device'       => 'return $GLOBALS["reads"]["device"];',
		'api_design_designer_or_fail' => 'return $GLOBALS["reads"]["app"];',
		'api_time'                 => 'return func_get_arg(0);',
		'api_ok'                   => $stop,
		'api_ok_list'              => $stop,
		'api_fail'                 => $stop,
		'api_fail_not_found'       => $stop,
		'api_rows'                 => 'return api_design_proposals_reader_rows(func_get_arg(0));',
		'pg_design_ai_user_may'    => 'return func_get_arg(0)["role"] <= 1;',
		'pg_design_ai_request'     => 'return $GLOBALS["reads"]["requests"][func_get_arg(0)] ?? null;',
		'pg_design_ai_proposal'    => 'return $GLOBALS["reads"]["proposals"][func_get_arg(0)] ?? null;',
		'pg_design_ai_proposal_present' => '$row = func_get_arg(0); return array("page_name" => "", "applied_to" => "", "whole_page" => false, "ops" => array(), "steps" => array(), "dropped" => array(), "removed" => array(), "check" => null, "browser_result" => null) + $row;',
		'pg_design_ai_compare_path' => 'return (func_get_arg(0)["status"] === "pending") ? "editor?ai_proposal=" . func_get_arg(0)["id"] : "";',
		'pg_design_ai_workspace'   => 'return true;',
		'ws_channel'               => 'return $GLOBALS["reads"]["channels"][func_get_arg(0)] ?? null;',
		'ws_rights'                => 'return func_get_arg(0);',
		'ws_can_read_channel'      => 'return in_array(func_get_arg(0)["id"], func_get_arg(1)["readers"], true);',
		// What each button answers for an id: the row's own refusal, or that of none.
		'pg_design_ai_apply_to_page' => 'return array("ok" => false, "error" => isset($GLOBALS["reads"]["proposals"][func_get_arg(1)]) ? "asker only" : "none");',
		'pg_design_ai_revert'      => 'return array("ok" => false, "error" => isset($GLOBALS["reads"]["proposals"][func_get_arg(1)]) ? "decider only" : "none");',
		'pg_design_ai_dismiss'     => 'return array("ok" => false, "error" => isset($GLOBALS["reads"]["proposals"][func_get_arg(1)]) ? "closed" : "none");',
	);
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function reads_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	$code = str_replace("URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/'", "'https://x.test/panel/'", $code);

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'reads_$1(', $code));
}

// design_proposals as the routes ask for it.
function api_design_proposals_reader_rows($sql)
{
	$rows = array_filter($GLOBALS['reads']['proposals'], function ($row) use ($sql) {
		return (!preg_match("/page_id = '(\d+)'/", $sql, $m) || ($row['page_id'] === (int) $m[1]))
			&& (!preg_match('/page_id IN \(([\d,]+)\)/', $sql, $m) || in_array((string) $row['page_id'], explode(',', $m[1]), true))
			&& (!preg_match("/status = '([a-z]+)'/", $sql, $m) || ($row['status'] === $m[1]))
			&& (!preg_match("/ id < '(\d+)'/", $sql, $m) || ($row['id'] < (int) $m[1]))
			&& (!preg_match('/ id IN \(([\d,]+)\)/', $sql, $m) || in_array((string) $row['id'], explode(',', $m[1]), true));
	});
	krsort($rows);

	return array_slice(array_values($rows), 0, preg_match('/LIMIT (\d+)/', $sql, $m) ? (int) $m[1] : null);
}

// Person 3 asked, over application 7 with its owner 5. Proposal 11 stands in
// the asker's talk, 12 in a public channel, 13 in a private one that 3 and 8
// read, 14 was made for a task, 15 by application 9 with nobody's request.
function api_design_proposals_reader_site($owner, $app_id, $device = null)
{
	api_design_proposals_reader_load();
	$requests = array();
	$proposals = array();

	foreach (array(11 => array(70, 90, 0), 12 => array(5, 91, 0), 13 => array(6, 92, 0), 14 => array(6, 93, 8), 15 => null) as $id => $at) {
		if ($at) {
			$requests[$id] = array('id' => $id, 'requested_by' => 3, 'channel_id' => $at[0], 'task_id' => $at[2], 'note_id' => 0);
		}

		$proposals[$id] = array('id' => $id, 'request_id' => $at ? $id : 0, 'agent' => $at ? 'claude' : 'app', 'requested_by' => $at ? 3 : 6, 'app_id' => $at ? 7 : 9,
			'channel_id' => $at ? $at[0] : 0, 'message_id' => $at ? $at[1] : 0, 'page_id' => 4, 'style_id' => 2, 'node_id' => '', 'ops' => '[]', 'steps' => '{}',
			'summary' => 'the answer', 'status' => 'pending', 'applied_to' => '', 'error' => '', 'decided_by' => 0, 'decided_at' => 0, 'created_at' => 100);
	}

	$GLOBALS['reads'] = array('requests' => $requests, 'proposals' => $proposals, 'device' => $device,
		'app' => array('id' => $app_id, 'owner' => array('id' => $owner, 'role' => 1, 'username' => 'owner')),
		'channels' => array(70 => array('id' => 70, 'kind' => 'assistant'), 5 => array('id' => 5, 'kind' => 'public', 'readers' => array()),
			6 => array('id' => 6, 'kind' => 'private', 'readers' => array(3, 8))));
}

function api_design_proposals_reader_call($handler, $params)
{
	try {
		call_user_func('reads_' . $handler, $params);
	} catch (RuntimeException $answer) {
		return json_decode($answer->getMessage(), true);
	}

	return null;
}

// The ids one caller finds in the list, with what each tells of the words.
function api_design_proposals_reader_list($cursor = '', $more = false)
{
	$answer = api_design_proposals_reader_call('api_design_proposals_list', array('id' => 4, 'status' => 'all', 'cursor' => $cursor));
	pg_assert_same(array('reads_api_ok_list'), array_keys((array) $answer), 'a list');
	pg_assert_same(50, $answer['reads_api_ok_list'][1], 'the limit it names');
	$GLOBALS['reads']['next'] = $answer['reads_api_ok_list'][2];
	pg_assert_same($more, $GLOBALS['reads']['next'] !== null, 'whether a further page is named');

	return array_column($answer['reads_api_ok_list'][0], 'summary', 'id');
}

function test_api_design_proposals_reader_list_and_get()
{
	$callers = array(
		'the application that made them'    => array(array(5, 7), array(15 => 'the answer', 14 => 'the answer', 13 => 'the answer', 12 => 'the answer', 11 => 'the answer')),
		'another, its owner outside'        => array(array(4, 9), array(15 => 'the answer', 13 => '', 12 => 'the answer')),
		'another, its owner in the channel' => array(array(8, 9), array(15 => 'the answer', 13 => 'the answer', 12 => 'the answer')),
		'another, of the person who asked'  => array(array(3, 9), array(15 => 'the answer', 14 => 'the answer', 13 => 'the answer', 12 => 'the answer', 11 => 'the answer')),
		// One application row stands for everybody signed in through it.
		'a session through the first'       => array(array(4, 7, array('id' => 1)), array(15 => 'the answer', 13 => '', 12 => 'the answer')),
	);

	foreach ($callers as $label => $caller) {
		call_user_func_array('api_design_proposals_reader_site', $caller[0]);
		pg_assert_same($caller[1], api_design_proposals_reader_list(), $label);

		$missing = api_design_proposals_reader_call('api_design_proposals_get', array('id' => 999));
		pg_assert_same(array('reads_api_fail_not_found' => array(lang('Proposal'))), $missing, $label);

		foreach (array(11, 12, 13, 14, 15) as $id) {
			$answer = api_design_proposals_reader_call('api_design_proposals_get', array('id' => $id));

			if (!isset($caller[1][$id])) {
				pg_assert_same($missing, $answer, $label . ' ' . $id);
				pg_assert_same($missing, api_design_proposals_reader_call('api_design_proposals_apply', array('id' => $id)), $label . ' ' . $id . ': apply');
				continue;
			}

			$out = $answer['reads_api_ok'][0];
			pg_assert_same(array($id, $caller[1][$id]), array($out['id'], $out['summary']), $label . ' ' . $id);
			pg_assert_same(($caller[1][$id] === '') || ($id === 15), $out['message_id'] === null, $label . ' ' . $id . ': message_id');
		}

		// The page's own count is the list's.
		$pages = reads_api_design_pages_pending(array(array('page_id' => '4'), array('page_id' => '5')));
		pg_assert_same(array(count($caller[1]), 0), array_column($pages, 'pending_proposals'), $label . ': pending_proposals');
	}

	// One the caller reads and did not make keeps the apply's own refusal.
	api_design_proposals_reader_site(4, 9);
	pg_assert_same('proposal_not_yours', api_design_proposals_reader_call('api_design_proposals_apply', array('id' => 12))['reads_api_fail'][1]);
}

// The answer's link is the site's full address; a decided proposal has none.
function test_api_design_proposals_reader_compare_url()
{
	api_design_proposals_reader_site(5, 7);
	$GLOBALS['reads']['proposals'][14]['status'] = 'applied';
	$urls = array();

	foreach (array(14, 15) as $id) {
		$urls[] = api_design_proposals_reader_call('api_design_proposals_get', array('id' => $id))['reads_api_ok'][0]['compare_url'];
	}

	pg_assert_same(array(null, 'https://x.test/panel/editor?ai_proposal=15'), $urls, 'compare_url');
}

// The site's own assistant made 21 (a talk), 22 (a public channel), 23 (a
// private one) and 24 (a model assistant's, asked in the Studio's tab) for
// person 3, writing through application 7. Each is that person's: the
// application reads what its owner reads, and its own 25 as before.
function test_api_design_proposals_reader_of_the_sites_assistant()
{
	$places = array(21 => array(11, 'ai'), 22 => array(12, 'ai'), 23 => array(13, 'ai'), 24 => array(11, 'model:5'), 25 => array(11, 'claude'));
	$callers = array(
		'its application'                        => array(array(5, 7), array(25 => 'the answer', 23 => '', 22 => 'the answer')),
		'its application, of the person who asked' => array(array(3, 7), array(25 => 'the answer', 24 => 'the answer', 23 => 'the answer', 22 => 'the answer', 21 => 'the answer')),
	);

	foreach ($callers as $label => $caller) {
		call_user_func_array('api_design_proposals_reader_site', $caller[0]);
		$rows = $GLOBALS['reads']['proposals'];
		$GLOBALS['reads']['proposals'] = array();

		foreach ($places as $id => $of) {
			$GLOBALS['reads']['proposals'][$id] = array('id' => $id, 'agent' => $of[1]) + $rows[$of[0]];
		}

		pg_assert_same($caller[1], api_design_proposals_reader_list(), $label);
		pg_assert_same(count($caller[1]), reads_api_design_pages_pending(array(array('page_id' => '4')))[0]['pending_proposals'], $label . ': pending_proposals');

		$missing = api_design_proposals_reader_call('api_design_proposals_get', array('id' => 999));

		foreach (array_keys($places) as $id) {
			pg_assert_same(!isset($caller[1][$id]), api_design_proposals_reader_call('api_design_proposals_get', array('id' => $id)) === $missing, $label . ' ' . $id);
			pg_assert_same(!isset($caller[1][$id]), api_design_proposals_reader_call('api_design_proposals_apply', array('id' => $id)) === $missing, $label . ' ' . $id . ': apply');
		}
	}
}

// The 50 are counted among what the caller reads, newest first.
function test_api_design_proposals_reader_list_limit()
{
	api_design_proposals_reader_site(4, 9);
	$closed = $GLOBALS['reads']['proposals'][11];
	$open = $GLOBALS['reads']['proposals'][15];
	$GLOBALS['reads']['proposals'] = array();

	for ($id = 1; $id <= 700; $id++) {
		$GLOBALS['reads']['proposals'][$id] = array('id' => $id) + (($id <= 60) ? $open : $closed);
	}

	pg_assert_same(range(60, 11), array_keys(api_design_proposals_reader_list('', true)), 'behind 640 others');
	pg_assert_same(range(10, 1), array_keys(api_design_proposals_reader_list($GLOBALS['reads']['next'])), 'the rest, by the cursor');

	foreach (range(1, 57) as $id) {
		unset($GLOBALS['reads']['proposals'][$id]);
	}

	pg_assert_same(array(60, 59, 58), array_keys(api_design_proposals_reader_list()), 'fewer than the limit');
}

function test_api_design_proposals_reader_workspace_buttons()
{
	api_design_proposals_reader_site(4, 9);

	foreach (array('apply', 'revert', 'dismiss') as $action) {
		foreach (array(4, 8) as $person) {
			$viewer = array('id' => $person, 'role' => 1);
			$missing = reads_pg_design_ai_ws_action($viewer, $action, 999);
			pg_assert_same(array('ok' => false, 'error' => 'none'), $missing, $action);

			foreach (array(11, 14) as $id) {
				pg_assert_same($missing, reads_pg_design_ai_ws_action($viewer, $action, $id), $action . ' ' . $id . ' ' . $person);
			}

			foreach (array(12, 13) as $id) {
				pg_assert_true(reads_pg_design_ai_ws_action($viewer, $action, $id) !== $missing, $action . ' ' . $id . ' ' . $person);
			}
		}

		// Below a designer every id is one answer.
		$manager = array('id' => 8, 'role' => 2);
		pg_assert_same(reads_pg_design_ai_ws_action($manager, $action, 999), reads_pg_design_ai_ws_action($manager, $action, 13), $action . ': a manager');
		// The person who asked goes on.
		pg_assert_true(reads_pg_design_ai_ws_action(array('id' => 3, 'role' => 1), $action, 11)['error'] !== 'none', $action . ': the asker');
	}
}
