<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's run, result and restore way (includes/install/run.php):
 * the run area with its list, a step's row, the success block with its one
 * primary action, the fault with Try again, a backup's line and the version
 * a backup's dump was taken with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/install/run.php';
require_once PG_FUNCTIONS_DIR . '/includes/install/states.php';

function test_installer_run_area()
{
	$run = pg_install_ui_run();

	pg_assert_contains('<div class="d-none pg-install-run" id="pg_run_area" tabindex="-1" role="region"', $run, 'hidden until the run starts, and focusable');
	pg_assert_contains('<ul class="pg-install-check-list pg-install-run-list" id="pg_run_console"', $run, 'the steps are a list');
	pg_assert_contains('<div id="pg_run_result" tabindex="-1"></div>', $run, 'the result can take focus');
}

function test_installer_run_row()
{
	$ok = pg_install_ui_run_row('Loaded <the> starter', 'Version 2021.3', 2.345);

	pg_assert_contains('<li class="pg-install-check pg-install-check-ok"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><div', $ok, 'a done step ticks');
	pg_assert_contains('Loaded &lt;the&gt; starter', $ok, 'the name is escaped');
	pg_assert_contains('<span class="pg-text-meta">2.3 s</span>', $ok, 'the seconds');

	$error = pg_install_ui_run_row('Failed', '', 1, 'error');
	pg_assert_contains('pg-install-check-error', $error);
	pg_assert_contains('<span class="visually-hidden">' . h(lang('Error')) . ': </span>', $error, 'the mark has its word');
	pg_assert_contains('pg-install-check-ok', pg_install_ui_run_row('x', '', 0, 'strange'), 'an unknown state is a tick');
}

function test_installer_run_result_and_fault()
{
	$result = pg_install_ui_result('Done', '1 s', '', pg_install_ui_result_actions('<button class="pg-button pg-button-fill">Set up</button>', '<a class="pg-button pg-button-quiet">View</a>'), array('Note'));

	pg_assert_contains('<div class="pg-install-done pg-install-result"><div class="pg-result" role="status">', $result, 'one success block, the Result line');
	pg_assert_contains('<div class="pg-install-result-actions"><button class="pg-button pg-button-fill">Set up</button><a class="pg-button pg-button-quiet">View</a></div>', $result, 'the primary action first');
	pg_assert_contains('<p class="pg-field-help">Note</p>', $result);
	pg_assert_true(strpos($result, 'pg-install-result-person') === false, 'no administrator line without one');

	$fault = pg_install_ui_fault('Stopped <at> 2026.1.0', '<div>message</div>', '<button>Try again</button>');
	pg_assert_contains('<b>Stopped &lt;at&gt; 2026.1.0</b><div>message</div>', $fault, 'the title escaped, the message under it');
	pg_assert_contains('<div class="pg-install-result-actions"><button>Try again</button></div>', $fault, 'Try again under it');
}

function test_installer_result_with_steps_left_undone()
{
	$result = pg_install_ui_result('Done', '1 s', '', '<button>Set up</button>', array(), '', array('the table <x> is missing', 'second'));

	pg_assert_contains('id="pg_install_undone"', $result, 'the page tells by the id that the run is not complete');
	pg_assert_contains('<li>the table &lt;x&gt; is missing</li><li>second</li>', $result, 'each step says what it lacks, escaped');
	pg_assert_contains(h(lang('The update is not finished')), $result, 'the title');
	pg_assert_true(strpos($result, '>Done<') === false, 'nothing reads complete');
	pg_assert_true(strpos($result, 'bi-check-lg') === false, 'no green mark');
	pg_assert_contains('<button>Set up</button>', $result, 'the way on stays');
	pg_assert_contains('pg-install-result', $result, 'it is a result, not a stop');

	pg_assert_same('Complete', pg_install_end_title('Complete', array()));
	pg_assert_same(lang('The update is not finished'), pg_install_end_title('Complete', array('x')));

	$upgrade = pg_install_ui_upgrade_done(array('x'));
	pg_assert_contains('id="pg_install_undone"', $upgrade, 'the upgrade screen too');
	pg_assert_true(strpos($upgrade, lang('The upgrade is complete')) === false);
	pg_assert_contains('{from}', pg_install_ui_upgrade_done(), 'complete as before');

	$page = pg_install_ui_upgraded('1', '2', array('x'));
	pg_assert_contains('id="pg_install_undone"', $page);
	pg_assert_true(strpos($page, lang('The upgrade is complete')) === false);
}

function test_restore_says_emoji_may_be_lost_for_old_backups_only()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/backup_restore.php';

	pg_assert_true(pg_restore_may_lack_emoji('2026.4.10'));
	pg_assert_true(pg_restore_may_lack_emoji('2021.3'));
	pg_assert_false(pg_restore_may_lack_emoji('2026.11.0'));
	pg_assert_false(pg_restore_may_lack_emoji(null), 'a version that could not be read says nothing');
}

function test_installer_backup_line()
{
	pg_assert_same('12 MB · ' . lang('Version') . ' 2026.11.0', pg_install_ui_backup_line(array('installable' => true, 'modified' => 0, 'size' => '12 MB', 'version' => '2026.11.0')), 'size and version');
	pg_assert_same('no database file', pg_install_ui_backup_line(array('installable' => false, 'problem' => 'no database file')), 'why it cannot be restored');
	pg_assert_same(pg_install_short_time_text(1700000000), pg_install_ui_backup_line(array('installable' => true, 'modified' => 1700000000)), 'the date alone');
}

function test_installer_backup_version_from_dump()
{
	$lines = array(
		'CREATE TABLE `comments` (',
		'  `id` int(10) NOT NULL,',
		') ENGINE=InnoDB;',
		'CREATE TABLE `config` (',
		'  `url_scheme` varchar(8) DEFAULT NULL,',
		'  `title` varchar(255) DEFAULT NULL,',
		'  `version` varchar(20) DEFAULT NULL,',
		'  PRIMARY KEY (`url_scheme`)',
		') ENGINE=InnoDB;',
		"INSERT INTO `config` VALUES ('http://','It\\'s, (a) site','2026.11.0');",
	);

	pg_assert_same('2026.11.0', pg_install_backup_version_from_lines($lines), 'read from its column');
	pg_assert_same('', pg_install_backup_version_from_lines(array_slice($lines, 0, 9)), 'no row, no version');
	pg_assert_same(array('a', "b'c", null, '5'), pg_install_sql_row_values("'a','b''c',NULL,5);"), 'quotes, NULL and numbers');

	$lines[9] = "INSERT INTO `config` VALUES ('http://','x','<script>');";
	pg_assert_same('', pg_install_backup_version_from_lines($lines), 'only a version number is taken');

	pg_assert_same('2021.3', pg_install_backup_version(PG_FUNCTIONS_DIR . '/data/backups/english_default/sql.sql'), 'the starter dump has one');
}

function test_installer_run_percent_in_the_language_order()
{
	// English reads "42%"; Turkish puts the sign first ("%42") through its
	// translation, never through the markup.
	pg_assert_same('42%', pg_install_ui_percent(42), 'the sign after the number in English');
	pg_assert_contains('<span class="pg-text-meta" id="pg_run_percent">0%</span>', pg_install_ui_run(), 'the run starts at 0%');
}
