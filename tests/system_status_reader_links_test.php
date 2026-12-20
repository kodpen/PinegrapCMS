<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the System Status links that depend on the reader and the host
 * outside the chips: widget 2's Maintenance and tools column
 * (pg_maintenance_tools_list() in includes/fn/maintenance_tools.php) and the
 * brief's low-health advice (pg_dashboard_brief_health_advice() in
 * includes/dashboard/brief.php) gate a check's href through
 * pg_system_status_href_for(), and the Mailboxes link is dropped for a
 * reader without the Workspace settings right.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');

/**
 * The Mailboxes card's address as the Incoming E-mail check caches it.
 *
 * @return string
 */
function system_status_reader_links_mail_href()
{
	return '/pinegrap/settings.php?category=email#pgset-ws-mail';
}

/**
 * One check as get_system_status_checks() caches it, for both readers.
 *
 * @param string $key
 * @param string $state
 * @param string $href
 * @return array
 */
function system_status_reader_links_check($key, $state, $href)
{
	return array('group' => 'maintenance', 'key' => $key, 'icon' => 'bi-gear', 'color' => 'fg-warning', 'state' => $state, 'title' => $key, 'label' => $key, 'message' => $key . ' message.', 'value' => '1', 'generic' => false, 'href' => $href, 'priority' => false, 'job' => true, 'detail' => array());
}

/**
 * The facts pg_maintenance_tools_list() reads, with the given checks.
 *
 * @param array $checks
 * @return array
 */
function system_status_reader_links_facts($checks)
{
	return array(
		'checks'         => $checks,
		'myisam_tables'  => 0,
		'server_rules'   => array('todo' => 0, 'valid' => true),
		'ca_bundle'      => array('exists' => true, 'stamp' => 1700000000, 'mode' => 'bundled', 'reason' => '', 'configured' => '', 'count' => 140, 'source' => 'bundled'),
		'ca_bundle_date' => '2023-11-14',
		'storage'        => array(),
		'image_formats'  => array(),
		'software_dir'   => 'pinegrap',
		'clean_up_href'  => '/pinegrap/settings.php#pgset-tools',
	);
}

/**
 * The link action of one line of the list, or null.
 *
 * @param array[] $lines
 * @param string  $key
 * @return array|null
 */
function system_status_reader_links_action($lines, $key)
{
	foreach ($lines as $line) {
		if ($line['key'] === $key) {
			return (isset($line['action']['kind']) && ($line['action']['kind'] === 'link')) ? $line['action'] : null;
		}
	}

	return null;
}

// Widget 2's jobs column: Software Update refuses every hosted site, so its
// line reads without the Update button there.
function test_system_status_tools_list_no_update_link_when_hosted()
{
	$facts = system_status_reader_links_facts(array(system_status_reader_links_check('Software Update', 'warn', 'software_update.php')));

	pg_assert_same(null, system_status_reader_links_action(pg_maintenance_tools_list($facts, 0, true), 'Software Update'), 'a hosted administrator gets no Update');
	pg_assert_same(null, system_status_reader_links_action(pg_maintenance_tools_list($facts, 2, true), 'Software Update'), 'a hosted manager gets no Update');

	$own = system_status_reader_links_action(pg_maintenance_tools_list($facts, 0, false), 'Software Update');
	pg_assert_same('software_update.php', $own['href'], 'off hosting the line keeps its link');
	pg_assert_same('Update', $own['label'], 'and its verb');
}

// The same gate the chips use: Repair Software and the Backup Manager as
// before, in one place.
function test_system_status_tools_list_gates_like_the_chips()
{
	$facts = system_status_reader_links_facts(array(
		system_status_reader_links_check('Last Backup', 'warn', 'backups.php'),
		system_status_reader_links_check('Software Repair', 'warn', 'software_repair.php'),
	));

	pg_assert_same(null, system_status_reader_links_action(pg_maintenance_tools_list($facts, 2, false), 'Last Backup'), 'a manager gets no Backup Manager');
	pg_assert_same('backups.php', system_status_reader_links_action(pg_maintenance_tools_list($facts, 1, true), 'Last Backup')['href'], 'a hosted designer does');
	pg_assert_same(null, system_status_reader_links_action(pg_maintenance_tools_list($facts, 0, true), 'Software Repair'), 'no Repair Software on hosting');
}

// The brief passes over a check whose screen refuses a hosted site.
function test_system_status_brief_advice_skips_update_when_hosted()
{
	$checks = array(
		system_status_reader_links_check('Software Update', 'warn', 'software_update.php'),
		system_status_reader_links_check('Storage Engine', 'warn', 'database_engine.php'),
	);

	$hosted = pg_dashboard_brief_health_advice($checks, 0, true);
	pg_assert_true(count($hosted) > 0, 'something is said');
	pg_assert_false(strpos($hosted[0], 'software_update.php') !== false, 'hosted: Software Update is passed over');
	pg_assert_contains('href="database_engine.php"', $hosted[0], 'for the next check');

	pg_assert_contains('href="software_update.php"', pg_dashboard_brief_health_advice($checks, 0, false)[0], 'off hosting it leads');
}

// The Mailboxes card is gated by the Workspace settings right, not a role:
// the cached link is dropped at draw time for a reader without it.
function test_system_status_mailboxes_link_follows_the_right()
{
	$mail = system_status_reader_links_mail_href();

	pg_assert_true(pg_system_status_mailboxes_href($mail), 'the Mailboxes card is recognised');
	pg_assert_false(pg_system_status_mailboxes_href('/pinegrap/settings.php#pgset-payments'), 'another card is not');
	pg_assert_same('', pg_system_status_href_for($mail, 0, false, false), 'an administrator without the right gets no link');
	pg_assert_same($mail, pg_system_status_href_for($mail, 2, false, true), 'a manager with the right does');
	pg_assert_same($mail, pg_system_status_href_for($mail, 0, false), 'a caller that does not say keeps it');
}

function test_system_status_mailboxes_chip_without_the_right()
{
	$rows = array(array('label' => 'Support', 'state' => 'fail', 'when' => 'Login failed'));
	$check = system_status_reader_links_check('Incoming E-mail', 'fail', system_status_reader_links_mail_href());
	$check['detail'] = $rows;

	$without = pg_system_status_chips(array($check), 2, 'system_status_detail_', array(), false);
	pg_assert_false(strpos($without, 'pgset-ws-mail') !== false, 'no link and no "Open it" without the right');
	pg_assert_contains('Support', $without, 'the rows still show');

	pg_assert_contains('pgset-ws-mail', pg_system_status_chips(array($check), 2, 'system_status_detail_', array(), true), 'with the right the link waits under the rows');
}

function test_system_status_mailboxes_tools_line_without_the_right()
{
	$facts = system_status_reader_links_facts(array(system_status_reader_links_check('Incoming E-mail', 'fail', system_status_reader_links_mail_href())));

	pg_assert_same(null, system_status_reader_links_action(pg_maintenance_tools_list($facts, 0, false, false), 'Incoming E-mail'), 'no link without the right');
	pg_assert_same(system_status_reader_links_mail_href(), system_status_reader_links_action(pg_maintenance_tools_list($facts, 0, false, true), 'Incoming E-mail')['href'], 'with it');
}

function test_system_status_mailboxes_brief_without_the_right()
{
	$checks = array(system_status_reader_links_check('Incoming E-mail', 'fail', system_status_reader_links_mail_href()));

	pg_assert_same(array(), pg_dashboard_brief_health_advice($checks, 0, false, false), 'nothing to point at without the right');
	pg_assert_contains('pgset-ws-mail', pg_dashboard_brief_health_advice($checks, 0, false, true)[0], 'with it');
}

// The dashboards pass the reader's answer in.
function test_system_status_dashboards_pass_the_mailboxes_answer()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_2.php');
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_status.php');
	$brief = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');

	pg_assert_true(substr_count($widget, 'pg_system_status_mailboxes_open($user)') >= 1, 'widget 2 asks');
	pg_assert_true(substr_count($card, 'pg_system_status_mailboxes_open($user)') >= 1, 'the new card asks');
	pg_assert_contains('pg_system_status_mailboxes_open($user)', $brief, 'the brief asks');
}
