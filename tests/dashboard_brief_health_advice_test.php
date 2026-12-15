<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dashboard brief's low system health advice
 * (pg_dashboard_brief_health_advice() in includes/dashboard/brief.php): it
 * names and links the worst check of the System Status cache that the reader
 * may open, in the System Status card's order, or offers nothing.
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

function dashboard_brief_health_check($key, $label, $state, $href, $priority = false)
{
	return array('key' => $key, 'label' => $label, 'state' => $state, 'href' => $href, 'priority' => $priority);
}

// The worst check is the backup: the advice names it and links its screen.
function test_dashboard_brief_health_advice_links_worst_check()
{
	$checks = array(
		dashboard_brief_health_check('Admin Password', 'Admin password', 'ok', 'settings_security.php#pgset-session', true),
		dashboard_brief_health_check('Scheduled Tasks', 'Scheduled tasks', 'warn', 'settings_maintenance.php#pgset-cron'),
		dashboard_brief_health_check('Last Backup', 'Last backup', 'fail', 'backups.php'),
	);

	$link = '<a class="pg-brief-link" href="backups.php">Last backup</a>';

	pg_assert_same(array(
		'System health is pulled down by ' . $link . ' first, so I would start there.',
		'The shortest way back up that score runs through ' . $link . '.',
	), pg_dashboard_brief_health_advice($checks, 0, false), 'worst check named and linked');
	pg_assert_contains($link, pg_dashboard_brief_health_advice($checks, 1, false)[0], 'a designer opens the Backup Manager too');

	// The Backup Manager is not a manager's: he is sent to the next check.
	foreach (array(2, '2') as $role) {
		$advice = pg_dashboard_brief_health_advice($checks, $role, false);
		pg_assert_true(strpos($advice[0], 'href="settings_maintenance.php#pgset-cron">Scheduled tasks</a>') !== false, 'role ' . $role . ' gets the next check');
	}
}

// No failing or warning check with a screen: no health advice.
function test_dashboard_brief_health_advice_none_without_check()
{
	$checks = array(
		dashboard_brief_health_check('Admin Password', 'Admin password', 'ok', 'settings_security.php#pgset-session', true),
		dashboard_brief_health_check('Database', 'Database', 'fail', ''),
		dashboard_brief_health_check('Storage', 'Storage', 'info', 'settings_storage.php'),
	);

	pg_assert_same(array(), pg_dashboard_brief_health_advice($checks, 0, false), 'nothing with a screen');
	pg_assert_same(array(), pg_dashboard_brief_health_advice(array(), 0, false), 'no checks');
	pg_assert_same(array(), pg_dashboard_brief_health_advice(null, 0, false), 'older cache shape');
}

// A reader refused the worst check's screen gets the next one.
function test_dashboard_brief_health_advice_skips_refused_screen()
{
	$checks = array(
		dashboard_brief_health_check('Scheduled Tasks', 'Scheduled tasks', 'warn', 'settings_maintenance.php#pgset-cron'),
		dashboard_brief_health_check('File Integrity', 'File integrity', 'fail', 'software_repair.php'),
	);

	$advice = pg_dashboard_brief_health_advice($checks, 1, false);
	pg_assert_true(strpos($advice[0], 'href="settings_maintenance.php#pgset-cron">Scheduled tasks</a>') !== false, 'manager gets the next check');

	$advice = pg_dashboard_brief_health_advice($checks, 0, true);
	pg_assert_true(strpos($advice[0], 'Scheduled tasks</a>') !== false, 'hosted administrator gets the next check');

	$advice = pg_dashboard_brief_health_advice($checks, 0, false);
	pg_assert_true(strpos($advice[0], 'href="software_repair.php">File integrity</a>') !== false, 'administrator gets the repair screen');
}
