<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upgrade screen says where the upgrade stands (#23462): its heading when
 * it is opened, while the versions are applied and once the run has ended, and
 * the bar that moves with the time gone by from the press on.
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

function installer_upgrade_states_panel($state)
{
	return pg_install_ui_upgrade(array('state' => $state, 'from' => '2026.4.10', 'to' => '2026.11.0', 'software' => '2026.11.0', 'count' => 1, 'versions' => '', 'checks' => '', 'changes' => '', 'touches' => true, 'rollback' => '', 'radios' => '', 'install_radio' => '', 'note' => ''), false);
}

// The body of a function of the screen's script.
function installer_upgrade_states_script($name)
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	$from = strpos($php, 'function ' . $name . '(');

	pg_assert_true($from !== false, $name . '() is in the screen\'s script');

	return substr($php, (int) $from, (int) strpos($php, "\n\t\t}\n", (int) $from) - (int) $from);
}

function test_installer_upgrade_states_when_the_screen_is_opened()
{
	pg_assert_same('ready', pg_install_upgrade_state(false, false));
	pg_assert_same('unfinished', pg_install_upgrade_state(false, true), 'a run that began and did not end');
	pg_assert_same('running', pg_install_upgrade_state(true, true), 'another request holds the lock');
	pg_assert_same('running', pg_install_upgrade_state(true, false));

	foreach (array('ready' => 'A new version is ready', 'running' => 'The upgrade is running', 'unfinished' => 'The upgrade is not finished') as $state => $heading) {
		pg_assert_contains('tabindex="-1">' . h(lang($heading)) . '</h1>', installer_upgrade_states_panel($state), $state);
	}
}

function test_installer_upgrade_states_say_the_version_once_nothing_waits()
{
	pg_assert_contains(h(lang(array('string' => 'It is at version {var:1}, and no upgrade is waiting.', 'vars' => '2026.11.0'))), pg_install_ui_existing_site(false, '2026.11.0'), 'opened again after the end');
	pg_assert_false(strpos(pg_install_ui_existing_site(false), h(lang(array('string' => 'It is at version {var:1}, and no upgrade is waiting.', 'vars' => '')))), 'said only when it is so');
}

function test_installer_upgrade_states_what_was_to_be_read_before_gives_way()
{
	$panel = installer_upgrade_states_panel('ready');
	$say = installer_upgrade_states_script('pg_upgrade_say_state');

	pg_assert_false(strpos(installer_upgrade_states_panel('running'), 'pg_upgrade_notice'), 'no word about a backup over a run');

	foreach (array('pg_upgrade_count', 'pg_upgrade_preflight', 'pg_upgrade_notice') as $id) {
		pg_assert_contains('id="' . $id . '"', $panel);
		pg_assert_contains('#' . $id, $say, $id . ' is put away by the run');
	}
}

function test_installer_upgrade_states_heading_follows_the_run()
{
	pg_assert_contains('pg_upgrade_say_state("running");', installer_upgrade_states_script('pg_upgrade_start'), 'from the press on');
	pg_assert_contains('pg_upgrade_say_state("running");', installer_upgrade_states_script('pg_upgrade_resume'), 'and after Try again or Continue');

	$answer = installer_upgrade_states_script('pg_upgrade_answer');
	pg_assert_contains('pg_upgrade_say_state(answer.undone ? "undone" : "done");', $answer, 'the end is said where it is reached, and only when nothing is left undone');
	pg_assert_same(1, substr_count($answer, '"done")'), 'nowhere else');
	pg_assert_contains('pg_upgrade_say_state("stopped");', $answer, 'a failed version');
	pg_assert_contains('pg_upgrade_say_state("stopped");', installer_upgrade_states_script('pg_upgrade_stop'), 'a lost connection');
	pg_assert_contains('pg_upgrade_say_state("stopped");', installer_upgrade_states_script('pg_upgrade_session_lost'), 'an expired session');
}

function test_installer_upgrade_states_the_run_moves()
{
	$say = installer_upgrade_states_script('pg_upgrade_say_state');
	pg_assert_contains('setInterval(pg_upgrade_say_time, 1000)', $say, 'the time counts up');
	pg_assert_contains('.toggleClass("progress-bar-striped progress-bar-animated", running)', $say, 'the bar moves while it runs, and stops with it');
	pg_assert_contains('several ? (pg_install_percent(percent) + " · " + time) : time', installer_upgrade_states_script('pg_upgrade_say_time'), 'no percentage for a single version');
}

// The database that refuses the connection under a run answers with its reason
// (output_install_database_fault()), and the screen says that, not that the server is silent.
function test_installer_upgrade_states_tell_why_the_database_refused()
{
	$failed = installer_upgrade_states_script('pg_upgrade_failed');

	pg_assert_contains('xhr.responseJSON.state === "error"', $failed);
	pg_assert_contains('pg_upgrade_stop(reason', $failed, 'the reason stands in the result');
	pg_assert_true(strpos($failed, 'pg_upgrade_stop(reason') < strpos($failed, 'The connection to the server was lost'), 'in place of the lost connection');
}
