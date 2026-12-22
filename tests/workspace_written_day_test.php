<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day the Workspace's Today page and its Decision Timeline head a list
 * with (ws_written_day_pattern()): the weekday stands where the panel's
 * language writes it, "mardi 22 décembre" and not "22 décembre, mardi". And
 * the day of a yearly repeat, the same form without weekday and year.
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

function test_workspace_yearly_repeat_day_follows_the_language()
{
	$day = mktime(12, 0, 0, 12, 24, 2026);

	$expected = array(
		'de' => array('24. December', '{1}. {2}'),
		'es' => array('24 de December', '{1} de {2}'),
		'fr' => array('24 December', '{1} {2}'),
		'tr' => array('24 December', '{1} {2}'),
		'en' => array('24 December', '{1} {2}'),
	);

	foreach ($expected as $language => $forms) {
		pg_assert_same($forms[0], date(ws_written_day_month_pattern($language), $day), $language);
		pg_assert_same($forms[1], ws_written_day_month_template($language), $language . ' in the repeat menu');
	}
}

function test_workspace_yearly_repeat_is_written_by_the_pattern_in_both_places()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');
	$label = substr($source, strpos($source, 'function ws_recurrence_label('));
	$label = substr($label, 0, strpos($label, "\n}\n"));
	pg_assert_contains('ws_written_day_month_label(', $label, 'the rule in words');

	pg_assert_same(ws_written_day_month_template(), ws_recurrence_js_strings()['repeat_day_month'] ?? null, 'the menu\'s text');

	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_recurrence.js');
	pg_assert_contains("text('repeat_day_month', ", $script, 'the repeat menu');
	pg_assert_false(strpos($script, "getUTCDate() + ' '"), 'no join of its own');
}
