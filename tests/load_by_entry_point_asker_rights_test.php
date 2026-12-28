<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant's read of a module is made with the rights of the person who
 * asked (includes/workspace/report_ai.php): each record kind of read_site and
 * read_module and each report is run with the function that takes the asker, where its
 * handler has one, and any other handler only when it is known to read no
 * application. Run by every step that moves a file out of a general load
 * (docs/memory/api/api-route-files-load.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function load_by_entry_point_asker_rights_run($helper, $argument = '')
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 '
		. escapeshellarg(__DIR__ . '/helpers/' . $helper) . ' ' . escapeshellarg($argument) . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

	pg_assert_true(is_array($result), $helper . ' answers: ' . substr($output, 0, 500));

	return (array) $result;
}

function test_load_by_entry_point_asker_rights_chosen()
{
	$result = load_by_entry_point_asker_rights_run('asker_function_run.php');
	$asked = 0;

	pg_assert_same(array(), array_values(array_diff($result['before'], array('meta', 'discovery'))), 'no resource file is loaded beforehand');

	$plain = array();

	foreach ($result['reads'] as $name => $read) {
		pg_assert_true($read['handler'] !== '', $name . ' has a route');

		if ($read['asker'] === '') {
			$plain[] = $read['route'];
			pg_assert_same($read['handler'], $read['chosen'], $name . ' is run as it is');
			continue;
		}

		$asked++;
		pg_assert_same($read['asker'], $read['chosen'], $name . ' is run with the function that takes the asker');
		pg_assert_same(array(5, 6), $read['people'], $name . ' is given the person who asked');
		pg_assert_true($read['called'], $name . ': the handler has no reading of its own, it calls that function');
	}

	pg_assert_same(array(), array_values(array_diff($result['plain'], $plain)), 'every route run as it is belongs to a read, and its handler has no function that takes the asker');
	pg_assert_same('refused', $result['unknown'], 'any other route is refused');
	pg_assert_same(array_fill(0, 12, 'refused'), $result['nobody'] ?? null, 'nothing is read for an asker who is not known');
	pg_assert_same('api_orders_get_for', $result['reads']['read_site orders get']['chosen'] ?? '', 'an order is read for the person who asked');
	pg_assert_true($asked >= 41, 'reads with a function that takes the asker: ' . $asked);
}

function test_load_by_entry_point_asker_rights_calendars()
{
	pg_assert_same(array(1), load_by_entry_point_asker_rights_run('asker_calendars_run.php', '3'), 'a person is given the calendars assigned to them, no other');
	pg_assert_same(array(1, 2), load_by_entry_point_asker_rights_run('asker_calendars_run.php', '2'), 'a manager is given every calendar');
}
