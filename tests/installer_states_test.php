<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's other states (includes/install/states.php): the lock
 * screen with its lock-out, the existing site's warning, the upgrade's rows,
 * the update's roll-back, the reinstall question and the demonstration
 * notice, each one column with one primary button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/install/frame.php';
require_once PG_FUNCTIONS_DIR . '/includes/install/run.php';
require_once PG_FUNCTIONS_DIR . '/includes/install/states.php';

function installer_states_primaries($html)
{
	return substr_count($html, 'pg-button pg-button-fill');
}

function test_installer_states_lock_screen()
{
	$lock = pg_install_ui_lock(array('token' => '<input type="hidden" name="token" value="t">', 'error' => 'Wrong <password>', 'wait' => 0, 'remaining' => 4));

	pg_assert_contains('<form method="post" autocomplete="on" class="pg-install-lock">', $lock, 'the lock is its own form');
	pg_assert_contains('<section class="pg-install-column pg-install-state" id="pg_install_lock"', $lock, 'one column in the frame');
	pg_assert_contains('name="install_unlock_username"', $lock, 'the field names the server reads stay');
	pg_assert_contains('name="install_unlock_password"', $lock);
	pg_assert_contains('data-pg-reveal', $lock, 'the password can be shown');
	pg_assert_contains('Wrong &lt;password&gt;', $lock, 'the fault is escaped');
	pg_assert_contains(': 4</div>', $lock, 'the attempts left are said under the password');
	pg_assert_same(1, installer_states_primaries($lock), 'one primary button');
	pg_assert_true(strpos($lock, ' disabled') === false, 'nothing is disabled without a lock-out');

	$locked = pg_install_ui_lock(array('token' => '', 'error' => '', 'wait' => 3, 'remaining' => 0));

	pg_assert_same(3, substr_count($locked, ' disabled'), 'a lock-out disables both fields and Unlock');
	pg_assert_contains('bi-hourglass-split', $locked, 'and says how long');
}

function test_installer_states_demo_and_existing_site()
{
	$demo = pg_install_ui_demo();

	pg_assert_contains('id="pg_install_demo"', $demo);
	pg_assert_contains('href="index.php"', $demo, 'the way back to the installer');
	pg_assert_same(1, installer_states_primaries($demo), 'one primary button');

	pg_assert_contains('<div class="pg-install-column" id="pg_existing_site_warning">', pg_install_ui_existing_site(false), 'the warning is shown');
	pg_assert_contains('<div class="pg-install-column d-none" id="pg_existing_site_warning">', pg_install_ui_existing_site(true), 'and hidden while the upgrade is chosen');
	pg_assert_same(0, installer_states_primaries(pg_install_ui_existing_site(false)), 'its way back is quiet');
}

function test_installer_states_upgrade_row_and_rollback()
{
	$row = pg_install_ui_upgrade_row('bi-database', 'warning', '2026.11.0', 'the <database> is updated', '12 MB');

	pg_assert_contains('<li class="pg-install-check pg-install-check-warning"><i class="bi bi-database" aria-hidden="true"></i>', $row, 'a version as a row of the checks\' list');
	pg_assert_contains('the &lt;database&gt; is updated', $row, 'escaped');
	pg_assert_contains('<span class="pg-text-meta">12 MB</span>', $row, 'the value at its end');
	pg_assert_true(strpos(pg_install_ui_upgrade_row('bi-check', 'ok', 'x'), 'pg-text-meta') === false, 'no value, no end');

	pg_assert_same('', pg_install_ui_rollback(array()), 'no archive, no roll-back');

	$rollback = pg_install_ui_rollback(array(
		array('name' => 'update-a.zip', 'version' => '2026.10.2', 'created' => 0),
		array('name' => 'update-b.zip', 'version' => '2026.10.1', 'created' => 0),
	));

	pg_assert_same(2, substr_count($rollback, 'name="update_rollback_name"'), 'an archive a row');
	pg_assert_same(1, substr_count($rollback, ' checked'), 'the first one chosen');
	pg_assert_contains('value="update_rollback" formnovalidate', $rollback, 'the action the server reads stays');
	pg_assert_contains('pg-source pg-mode-card pg-install-backup', $rollback, 'the rows are not taken for an installation source');
	pg_assert_same(0, installer_states_primaries($rollback), 'its button is quiet');
}

function test_installer_states_reinstall_question()
{
	$question = pg_install_ui_reinstall(true, '<input type="checkbox" id="reinstall_software">');

	pg_assert_contains('<div class="pg-install-reinstall d-none" id="pg_reinstall_box">', $question, 'hidden until a site is found');
	pg_assert_contains('<label for="reinstall_software">', $question, 'the box has its label');
	pg_assert_contains('id="pg_reinstall_message" role="alert"', $question, 'the refusal is read out');
	pg_assert_contains('id="pg_reinstall_box">', pg_install_ui_reinstall(false, ''));
	$tables = pg_install_ui_reinstall(false, '', array('orders', '<b>'));
	pg_assert_contains('orders, &lt;b&gt;', $tables, 'the tables of another program are named');
	pg_assert_contains('data-kind="site" class="d-none"', $tables, 'and the question about a site gives way');
	pg_assert_contains('data-kind="tables" class="d-none"', pg_install_ui_reinstall(false, ''));
	pg_assert_true(strpos(pg_install_ui_reinstall(false, ''), 'd-none" id="pg_reinstall_box"') === false, 'shown when asked again');
}

function test_installer_states_no_old_drawing()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	foreach (array('<style>', 'class="card', 'btn btn-', 'pg-side', 'pg-wizard-grid', 'pg-danger-panel', 'navbar', 'material-icons') as $old) {
		pg_assert_true(strpos($php, $old) === false, 'install/index.php draws no ' . $old);
	}
}
