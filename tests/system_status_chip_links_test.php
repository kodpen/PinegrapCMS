<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a System Status chip leads (pg_system_status_chips() in
 * includes/fn/health_gauge.php): a chip that opens detail rows keeps the
 * link its check carries, gated as a plain link chip is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * One check as get_system_status_checks() caches it.
 *
 * @param string $key
 * @param string $state
 * @param string $href
 * @param array  $detail
 * @return array
 */
function system_status_chip_links_check($key, $state, $href, $detail = array())
{
	return array('group' => 'maintenance', 'key' => $key, 'icon' => 'bi-gear', 'state' => $state, 'title' => $key, 'label' => $key, 'message' => $key . ' message.', 'value' => '2 rows', 'generic' => false, 'href' => $href, 'priority' => false, 'job' => true, 'detail' => $detail);
}

// Payment Mode, Webhooks, Product Feeds, Incoming E-mail, Storage Engine and
// Last Backup bring rows and the screen that acts on them. The chip opens the
// rows; the screen stays one press away at the panel's foot.
function test_system_status_chip_with_rows_keeps_its_link()
{
	$rows = array(array('label' => 'PayPal', 'state' => 'warn', 'when' => ''));
	$chips = pg_system_status_chips(array(system_status_chip_links_check('Payment Mode', 'warn', '/pinegrap/settings.php#pgset-payments', $rows)), 0);

	pg_assert_contains('data-bs-toggle="collapse"', $chips, 'the chip still opens its rows');
	pg_assert_contains('PayPal', $chips, 'the row is drawn');
	pg_assert_contains('<a class="pg-job-btn" href="/pinegrap/settings.php#pgset-payments" title="Payment Mode">', $chips, 'the check\'s screen is linked under the rows');

	$plain = pg_system_status_chips(array(system_status_chip_links_check('Event subscriptions', 'info', '', $rows)), 0);
	pg_assert_false(strpos($plain, 'pg-job-btn') !== false, 'a check without a screen gets no link');
}

// The fix and the link both sit under the rows when a check has both.
function test_system_status_chip_with_fix_and_link_draws_both()
{
	$chips = pg_system_status_chips(array(system_status_chip_links_check('Storage Engine', 'warn', 'database_engine.php')), 0, 'system_status_detail_', array('Storage Engine' => '<div class="fix-here"></div>'));

	pg_assert_contains('href="database_engine.php"', $chips, 'the link');
	pg_assert_contains('<div class="fix-here"></div>', $chips, 'the fix');
}

// Repair Software is refused to anyone but an administrator, so a chip that
// opens rows leaves it out for them just as a plain link chip does.
function test_system_status_chip_with_rows_gates_repair_software()
{
	$rows = array(array('label' => 'index.php', 'state' => 'fail', 'when' => ''));
	$check = array(system_status_chip_links_check('Directory File Integrity', 'fail', 'software_repair.php', $rows));

	pg_assert_contains('href="software_repair.php"', pg_system_status_chips($check, 0), 'an administrator off hosting gets the link');
	pg_assert_false(strpos(pg_system_status_chips($check, 2), 'software_repair.php') !== false, 'a manager does not');
}

// The Backup Manager is the administrator's: the Last Backup chip, plain or
// with rows, links it for an administrator only.
function test_system_status_chip_gates_the_backup_manager()
{
	$plain = array(system_status_chip_links_check('Last Backup', 'fail', 'backups.php'));
	$rows = array(system_status_chip_links_check('Last Backup', 'warn', 'backups.php', array(array('label' => 'Remote copy failed', 'state' => 'warn', 'when' => ''))));

	foreach (array('plain' => $plain, 'with rows' => $rows) as $name => $check) {
		pg_assert_contains('href="backups.php"', pg_system_status_chips($check, 0), $name . ': an administrator gets the link');
		pg_assert_contains('href="backups.php"', pg_system_status_chips($check, '0'), $name . ': the role as the database gives it');
		pg_assert_contains('href="backups.php"', pg_system_status_chips($check, 1), $name . ': a designer gets the link');
		pg_assert_false(strpos(pg_system_status_chips($check, 2), 'backups.php') !== false, $name . ': a manager does not');
	}
}

// software_update.php refuses every hosted site ("Software updates are
// managed by the hosting platform"), so the Software Update chip leads
// nowhere there; off hosting it stays for every role the card is drawn for.
function test_system_status_href_drops_software_update_on_hosting()
{
	pg_assert_same('', pg_system_status_href_for('software_update.php', 0, true), 'a hosted administrator gets no link');
	pg_assert_same('', pg_system_status_href_for('software_update.php', 2, true), 'a hosted manager gets no link');
	pg_assert_same('software_update.php', pg_system_status_href_for('software_update.php', 0, false), 'an administrator off hosting');
	pg_assert_same('software_update.php', pg_system_status_href_for('software_update.php', '2', false), 'a manager off hosting');
}

// The same rule holds the gates the chips had before: Repair Software for an
// administrator off hosting, the Backup Manager for the Administrator and the
// Designer, any other screen as given.
function test_system_status_href_keeps_the_other_gates()
{
	pg_assert_same('', pg_system_status_href_for('software_repair.php', 0, true), 'Repair Software on hosting');
	pg_assert_same('', pg_system_status_href_for('software_repair.php', 1, false), 'Repair Software for a designer');
	pg_assert_same('software_repair.php', pg_system_status_href_for('software_repair.php', 0, false), 'Repair Software for an administrator');
	pg_assert_same('', pg_system_status_href_for('backups.php', 2, false), 'the Backup Manager for a manager');
	pg_assert_same('backups.php', pg_system_status_href_for('backups.php', 1, true), 'the Backup Manager for a designer');
	pg_assert_same('database_engine.php', pg_system_status_href_for('database_engine.php', 2, true), 'another screen as given');
	pg_assert_same('', pg_system_status_href_for(null, 0, false), 'no link');
}
