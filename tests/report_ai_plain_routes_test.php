<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant's read in the panel has no calling application. A route it
 * runs with its handler as it is (ws_report_ai_plain_routes()) may therefore
 * ask for none, in the handler or in any function it calls: the person such a
 * read is made for would be nobody. Every route of the list is followed
 * through the source (tests/helpers/plain_routes_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_report_ai_plain_routes_ask_for_no_calling_application()
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 ' . escapeshellarg(__DIR__ . '/helpers/plain_routes_run.php') . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

	pg_assert_true(is_array($result), 'the helper answers: ' . substr($output, 0, 500));

	if (!is_array($result)) {
		return;
	}

	pg_assert_true($result['functions'] > 10000, 'functions read: ' . $result['functions']);
	pg_assert_same('api_folders_list > api_folders_caller > api_current_app', $result['control'], 'a way to the calling application is found');
	pg_assert_true(count($result['plain']) >= 100, 'routes followed: ' . count($result['plain']));

	foreach ($result['plain'] as $id => $way) {
		pg_assert_same('', $way, $id . ' needs a function that takes the person who asked (<handler>_for())');
	}

	pg_assert_same(array('api_folders_list_for' => '', 'api_folders_get_for' => ''), $result['folders'], 'the folder reads take theirs from the call');
	pg_assert_same(array(), array_intersect(array('folders.list', 'folders.get'), array_keys($result['plain'])));
}
