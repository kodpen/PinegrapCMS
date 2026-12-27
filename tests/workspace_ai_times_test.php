<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the times in what an assistant reads (includes/workspace/
 * ai_times.php): a time a route answers in UTC reaches the model with the
 * day and the hour of the site, across midnight and a change of the clocks;
 * given back to a filter or a proposal's date it is the same moment; the
 * Site API's own answer keeps UTC.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');

// Runs with the site standing in a zone.
function workspace_ai_times_in($zone, $run)
{
	$kept = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		return call_user_func($run);
	} finally {
		date_default_timezone_set($kept);
	}
}

// Zone, what the Site API answers, what the model reads. In Berlin the
// clocks go forward on 2026-03-29 at 01:00 UTC and back on 2026-10-25 at
// 01:00 UTC, when 02:30 comes twice.
function workspace_ai_times_cases()
{
	return array(
		array('Europe/Istanbul', '2026-12-24T22:22:00Z', '2026-12-25T01:22:00+03:00'),
		array('Europe/Istanbul', '2026-12-24T20:59:59Z', '2026-12-24T23:59:59+03:00'),
		array('Europe/Istanbul', '2026-12-31T21:00:00Z', '2027-01-01T00:00:00+03:00'),
		array('Europe/Berlin', '2026-07-01T22:30:05Z', '2026-07-02T00:30:05+02:00'),
		array('Europe/Berlin', '2026-12-24T23:30:00Z', '2026-12-25T00:30:00+01:00'),
		array('Europe/Berlin', '2026-03-29T00:59:59Z', '2026-03-29T01:59:59+01:00'),
		array('Europe/Berlin', '2026-03-29T01:00:00Z', '2026-03-29T03:00:00+02:00'),
		array('Europe/Berlin', '2026-10-25T00:30:00Z', '2026-10-25T02:30:00+02:00'),
		array('Europe/Berlin', '2026-10-25T01:30:00Z', '2026-10-25T02:30:00+01:00'),
		array('America/Chicago', '2026-12-25T03:00:00Z', '2026-12-24T21:00:00-06:00'),
		array('UTC', '2026-12-25T03:00:00Z', '2026-12-25T03:00:00+00:00'),
	);
}

function test_workspace_ai_times_day_and_hour_of_the_site()
{
	foreach (workspace_ai_times_cases() as $case) {
		list($zone, $utc, $local) = $case;

		workspace_ai_times_in($zone, function () use ($zone, $utc, $local) {
			pg_assert_same($utc, api_time(strtotime($utc)), 'as the Site API writes it');
			pg_assert_same($local, ws_ai_time_told($utc), $zone . ' ' . $utc);
			pg_assert_same($local, ws_ai_time_told($local), 'told once');
			pg_assert_same($local, ws_ai_time_in_zone(strtotime($utc)));
		});
	}
}

// A model hands on what it read: to updated_since, to a proposal's date.
function test_workspace_ai_times_given_back_is_the_same_moment()
{
	foreach (workspace_ai_times_cases() as $case) {
		list($zone, $utc) = $case;

		workspace_ai_times_in($zone, function () use ($zone, $utc) {
			$told = ws_ai_time_told($utc);

			pg_assert_same(strtotime($utc), api_time_parse($told), $zone . ': a filter, ' . $told);
			pg_assert_same(api_time_parse($utc), api_time_parse($told), $zone . ': as the UTC time did');
			pg_assert_same(ws_change_local_moment($utc), ws_change_local_moment($told), $zone . ': a proposal\'s date, ' . $told);
		});
	}

	workspace_ai_times_in('Europe/Istanbul', function () {
		pg_assert_same('2026-12-25 01:22:00', ws_change_local_moment(ws_ai_time_told('2026-12-24T22:22:00Z')));
	});
}

// Lists and single records, at any depth; what is no whole UTC time stays.
function test_workspace_ai_times_only_whole_times()
{
	workspace_ai_times_in('Europe/Istanbul', function () {
		$body = array(
			'data' => array(
				array('id' => 7, 'updated_at' => '2026-12-24T22:22:00Z', 'deleted_at' => null, 'day' => '2026-12-24', 'lines' => array(array('at' => '2026-12-24T22:22:00Z'))),
			),
			'text'  => 'Ran at 2026-12-24T22:22:00Z.',
			'bad'   => '2026-02-31T22:22:00Z',
			'flag'  => true,
			'price' => '$64.90',
			'page'  => array('next_cursor' => '2026-12-24T22:22:00Z', 'has_more' => true),
		);
		$told = ws_ai_times_tell($body);

		pg_assert_same('2026-12-25T01:22:00+03:00', $told['data'][0]['updated_at']);
		pg_assert_same('2026-12-25T01:22:00+03:00', $told['data'][0]['lines'][0]['at']);
		$told['data'][0]['updated_at'] = $told['data'][0]['lines'][0]['at'] = '2026-12-24T22:22:00Z';
		pg_assert_same($body, $told, 'nothing else is touched, the cursor least of all');
	});
}

function workspace_ai_times_handler($input)
{
	api_send(200, array('data' => array(array('id' => 1, 'updated_at' => api_time(1798150920))), 'since' => $input['updated_since'] ?? null));
}

// The one place read_site, read_module and read_report run a route: both
// ways, and the handler's own answer stays in UTC.
function test_workspace_ai_times_through_a_route()
{
	workspace_ai_times_in('Europe/Istanbul', function () {
		$route = array('id' => 'test.times', 'method' => 'GET', 'path' => '/test/times', 'scope' => 'visitors:read', 'handler' => 'workspace_ai_times_handler',
			'params' => array(array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime')));
		$done = ws_report_ai_route_run($route, array(), array('visitors:read'));
		$told = $done['body']['data'][0]['updated_at'];
		pg_assert_same(date('Y-m-d\TH:i:sP', 1798150920), $told);

		$again = ws_report_ai_route_run($route, array('updated_since' => $told), array('visitors:read'));
		$utc = ws_report_ai_route_run($route, array('updated_since' => api_time(1798150920)), array('visitors:read'));
		pg_assert_same($utc['body'], $again['body'], 'the filter takes the same moment');
		pg_assert_true($again['body']['since'] !== null);

		api_send_capture(true);

		try {
			workspace_ai_times_handler(array());
		} catch (ApiAnswerCaptured $answer) {
			pg_assert_same('2026-12-24T22:22:00Z', $answer->body['data'][0]['updated_at'], 'an application still reads UTC');
		} finally {
			api_send_capture(false);
		}
	});
}

// The reads that run no route, and the versions of a canvas and a page.
function test_workspace_ai_times_every_reader()
{
	foreach (array('ws_report_ai_route_run', 'ws_ai_reads_rows_fit', 'ws_ai_module_reads_read', 'ws_record_ai_search', 'ws_record_site_read') as $name) {
		pg_assert_contains('ws_ai_times_', pg_test_function_source($name), $name);
	}

	foreach (array('ws_canvas_ai_tool_run', 'ws_assist_making_read') as $name) {
		pg_assert_contains('ws_ai_times_versions(', pg_test_function_source($name), $name);
	}

	workspace_ai_times_in('Europe/Istanbul', function () {
		$read = ws_ai_reads_rows_fit(array('data' => array(array('created_at' => '2026-12-24T22:22:00Z'))));
		pg_assert_same('2026-12-25T01:22:00+03:00', $read['data'][0]['created_at'], 'before the rows are measured');
	});
}

// search_records of the Site API runs the assistant's own tool: what an
// application reads there stays as it was.
function test_workspace_ai_times_an_application_keeps_utc()
{
	workspace_ai_times_in('Europe/Istanbul', function () {
		$body = array('results' => array(array('updated_at' => '2026-12-24T22:22:00Z')));
		$route = array('id' => 'test.times', 'method' => 'GET', 'path' => '/test/times', 'scope' => 'visitors:read', 'handler' => 'workspace_ai_times_handler', 'params' => array());
		ws_ai_tool_caller(array('viewer' => array('id' => 1), 'app' => array('id' => 1, 'scopes' => array())));

		try {
			$told = ws_ai_times_tell($body);
			$done = ws_report_ai_route_run($route, array(), array('visitors:read'));
		} finally {
			ws_ai_tool_caller(null);
		}

		pg_assert_same($body, $told);
		pg_assert_same(api_time(1798150920), $done['body']['data'][0]['updated_at']);
		pg_assert_same('2026-12-25T01:22:00+03:00', ws_ai_times_tell($body)['results'][0]['updated_at'], 'an assistant again');
	});
}

function test_workspace_ai_times_versions_of_a_canvas()
{
	workspace_ai_times_in('Europe/Istanbul', function () {
		$read = array('text' => '2026-12-24 22:22 UTC', 'versions' => array(array('version' => 1, 'created_at' => '2026-12-24 22:22 UTC'), array('version' => 2)));
		$told = ws_ai_times_versions($read);

		pg_assert_same('2026-12-25T01:22:00+03:00', $told['versions'][0]['created_at']);
		pg_assert_same($read['text'], $told['text'], 'what the canvas says stays');
		pg_assert_same($read['versions'][1], $told['versions'][1]);
		pg_assert_same(array('html' => 'x'), ws_ai_times_versions(array('html' => 'x')));
	});
}

// A live page's part is cut to the room of one answer with its times in it.
function test_workspace_ai_times_versions_of_a_live_page()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_ai.php');

	workspace_ai_times_in('Europe/Istanbul', function () {
		$rows = array();

		for ($i = 1; $i <= 30; $i++) {
			$rows[] = array('version_no' => $i, 'created_at' => 1798150920, 'user_id' => 0, 'source' => 'agent', 'size' => 10, 'doc_json' => '{}');
		}

		$html = str_repeat('<p class="a">x</p>' . "\n", 2000);
		$here = ws_page_ai_present($html, $rows, 42, 0, true);
		$there = ws_page_ai_present($html, $rows, 42);

		pg_assert_same('2026-12-25T01:22:00+03:00', $here['versions'][0]['created_at'], 'an assistant');
		pg_assert_same('2026-12-24 22:22 UTC', $there['versions'][0]['created_at'], 'over the Site API');
		pg_assert_true(mb_strlen(json_encode($here, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) <= ws_page_ai_answer_max(), 'fits');
		pg_assert_same(mb_strlen($here['html']), $here['next']);
	});
}
