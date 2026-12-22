<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day the Workspace's Today page and its Decision Timeline head a list
 * with (ws_written_day_pattern()): the weekday stands where the panel's
 * language writes it, "mardi 22 décembre" and not "22 décembre, mardi".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php';

function test_workspace_written_day_follows_the_language()
{
	$day = mktime(12, 0, 0, 12, 22, 2026);

	$expected = array(
		'fr' => array('Tuesday 22 December', 'Tuesday 22 December 2026'),
		'de' => array('Tuesday, 22. December', 'Tuesday, 22. December 2026'),
		'es' => array('Tuesday, 22 de December', 'Tuesday, 22 de December de 2026'),
		'en' => array('22 December, Tuesday', '22 December 2026, Tuesday'),
		'tr' => array('22 December, Tuesday', '22 December 2026, Tuesday'),
	);

	foreach ($expected as $language => $forms) {
		pg_assert_same($forms[0], date(ws_written_day_pattern(false, $language), $day), $language);
		pg_assert_same($forms[1], date(ws_written_day_pattern(true, $language), $day), $language . ' with the year');
	}
}

function test_workspace_written_day_is_the_only_form_of_both_screens()
{
	foreach (array('home.php', 'timeline.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_contains('ws_written_day_label(', $source, $file);
	}
}
