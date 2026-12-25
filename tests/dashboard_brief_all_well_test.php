<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dashboard brief's lines that say all is well
 * (pg_dashboard_brief_all_well() and the bags it decides, in
 * includes/dashboard/brief.php): none of them is offered beside a low System
 * Status or a failed check, and the reading of a low score names no
 * direction.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');

function dashboard_brief_all_well_cache($score, $states)
{
	$checks = array();

	foreach ($states as $state) {
		$checks[] = array('key' => 'Last Backup', 'label' => 'Last backup', 'state' => $state, 'href' => 'backups.php');
	}

	return array('v' => 6, 'ts' => 1700000000, 'score' => $score, 'checks' => $checks);
}

function test_dashboard_brief_all_well_follows_system_status()
{
	pg_assert_same(false, pg_dashboard_brief_all_well(0, dashboard_brief_all_well_cache(53, array('fail', 'warn'))), 'low score with a failed check');
	pg_assert_same(false, pg_dashboard_brief_all_well(0, dashboard_brief_all_well_cache(69, array('warn'))), 'just under 70');
	pg_assert_same(false, pg_dashboard_brief_all_well('2', dashboard_brief_all_well_cache(95, array('ok', 'fail'))), 'high score, one failed check');
	pg_assert_same(true, pg_dashboard_brief_all_well(0, dashboard_brief_all_well_cache(70, array('ok', 'warn'))), 'a warning alone');
	pg_assert_same(true, pg_dashboard_brief_all_well(1, dashboard_brief_all_well_cache(100, array('ok'))), 'full score');
	pg_assert_same(true, pg_dashboard_brief_all_well(0, array('score' => 90)), 'older cache shape: the score decides');

	// The gauge is still to be filled: nothing is known to be well yet.
	pg_assert_same(false, pg_dashboard_brief_all_well(0, null), 'no cache yet');
	pg_assert_same(false, pg_dashboard_brief_all_well(0, array()), 'unreadable cache');

	// A User has no System Status on the screen.
	pg_assert_same(true, pg_dashboard_brief_all_well(3, null), 'a User without a cache');
	pg_assert_same(true, pg_dashboard_brief_all_well('3', dashboard_brief_all_well_cache(53, array('fail'))), 'a User beside a low score');
}

function test_dashboard_brief_rare_greetings_beside_low_status()
{
	$claims = array(
		'Nothing comes to mind to report, but I hope you are keeping well. 🙂',
		'From where I am sitting everything looks fine. ☕',
	);
	$others = array(
		'Let the numbers rest a minute. How are you doing?',
		'The panel is working, you are working. Good partnership. 🤝',
		'Today I will just wish you an easy one. ✨',
	);

	pg_assert_same($others, pg_dashboard_brief_rare(false), 'the other rare greetings stay');

	$all = pg_dashboard_brief_rare(true);
	sort($all);
	$expected = array_merge($others, $claims);
	sort($expected);
	pg_assert_same($expected, $all, 'all five when all is well');
}

function test_dashboard_brief_closers_beside_low_status()
{
	$civil = array('Take it easy.', 'Enjoy the work.', 'The panel is all yours.');
	$claims = array(
		'Nothing needs you right now.',
		'Everything here looks in good order.',
		'All quiet on this side, so the day is yours.',
	);

	pg_assert_same($civil, pg_dashboard_brief_closers(false, true, false), 'low status, nothing to advise');
	pg_assert_same($civil, pg_dashboard_brief_closers(true, false, true), 'something to advise');
	pg_assert_same(array_merge($civil, $claims), pg_dashboard_brief_closers(true, true, false), 'all is well');
	pg_assert_same(array_merge($civil, $claims, array('Your task list is clear.')), pg_dashboard_brief_closers(true, true, true), 'all is well, no task');

	// About the reader's tasks, not the site: true beside a low status too.
	pg_assert_same(array_merge($civil, array('Your task list is clear.')), pg_dashboard_brief_closers(false, true, true), 'low status, no task');
}

function test_dashboard_brief_health_reading()
{
	pg_assert_same('Everything is running, though system health is at 53%.', pg_dashboard_brief_health_read(53, false), 'low: no direction');
	pg_assert_same('Everything is running, though system health is at 69%.', pg_dashboard_brief_health_read(69, false), 'just under 70');
	pg_assert_same('System health is sitting at a reasonable 70%.', pg_dashboard_brief_health_read(70, true), 'reasonable');
	pg_assert_same('System health is high and the infrastructure side is clear.', pg_dashboard_brief_health_read(90, true), 'high');
	pg_assert_same('System health is sitting at a reasonable 95%.', pg_dashboard_brief_health_read(95, false), 'high with a failed check is not clear');
}

// The sentence of a low score is translated, and the old one has left every
// language.
function test_dashboard_brief_low_health_translated()
{
	foreach (array('tr', 'de', 'fr', 'es') as $language) {
		$texts = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/e.json'), true);

		pg_assert_contains('{var:1}', $texts['Everything is running, though system health is at {var:1}%.'] ?? '', $language);
		pg_assert_true(!isset($texts['Everything is running, though system health has slipped to {var:1}%.']), $language . ' keeps no old sentence');
	}
}
