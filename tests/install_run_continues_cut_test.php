<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new installation continued across requests when one is cut, sent twice
 * or met by another door: the owed last steps run once from the state on
 * disk, and a continuation that meets the request before it still at work
 * waits for it instead of stopping the installation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

require_once PG_FUNCTIONS_DIR . '/includes/install/run.php';

function install_run_cut_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function install_run_cut_test_state($id, $done)
{
	$owed = pg_install_owed_new('en', array('title' => 'A', 'organization_name' => 'A'), 1, true, null);
	$owed['done'] = $done;

	return array('id' => $id, 'folder' => 'starter', 'phase' => 'upgrade', 'offset' => 0, 'owed' => $owed);
}

function test_install_owed_current_works_from_the_state_on_disk()
{
	$mine = install_run_cut_test_state('aaaaaaaaaaaaaaaa', array());
	$fresh = install_run_cut_test_state('aaaaaaaaaaaaaaaa', array('legal_documents', 'image_preview'));

	pg_assert_same($fresh['owed'], pg_install_owed_current($mine, $fresh), 'what another door ran since this request read the state counts');

	// Another door finished the installation and forgot its state: nothing is run again.
	pg_assert_same(null, pg_install_owed_current($mine, null), 'a state that is gone owes nothing');
	pg_assert_same(null, pg_install_owed_current($mine, install_run_cut_test_state('bbbbbbbbbbbbbbbb', array())), 'nor does the state of another installation');

	$no_owed = $fresh;
	unset($no_owed['owed']);
	pg_assert_same(null, pg_install_owed_current($mine, $no_owed), 'nor a state without its last steps');
}

function test_install_owed_run_never_runs_a_stale_copy()
{
	$source = install_run_cut_test_source('includes/fn/install_owed.php');

	pg_assert_contains('$current = pg_install_owed_current($state, pg_restore_state_read());', $source, 'the run reads the state after the lock');
	pg_assert_contains("\$answer['gone'] = true;", $source, 'and says when the installation was finished elsewhere');
	pg_assert_contains("if (!\$answer['busy'] && !\$answer['gone'] && !pg_install_owed_outstanding(", $source, 'a door never forgets a state it did not run');

	$installer = install_run_cut_test_source('install/index.php');
	pg_assert_contains("(\$install_owed_result['busy'] == false) && (\$install_owed_result['gone'] == false)", $installer, 'nor does the installing request');
}

function test_install_continuation_waits_for_the_request_before_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_restore.php');

	// A first request that meets the lock: another window restores into this database.
	pg_assert_same('busy', pg_restore_continuation_step(false, false, false), 'a new installation is turned away');
	pg_assert_same('go', pg_restore_continuation_step(false, true, false), 'or runs');

	// A continuation: the request the web server cut may still be at work behind the lock.
	pg_assert_same('again', pg_restore_continuation_step(true, false, true), 'still held after the wait: the screen posts once more');
	pg_assert_same('go', pg_restore_continuation_step(true, true, true), 'the lock taken and the state still this installation: it goes on');
	pg_assert_same('ended', pg_restore_continuation_step(true, true, false), 'the request before ended the installation while this one waited: never a new one over it');

	pg_assert_true(pg_restore_continuation_wait() > 0, 'a continuation waits for the lock');
	pg_assert_true(pg_restore_continuation_wait() < 60, 'inside the time a web server gives a request');
}

function test_install_continuation_wiring()
{
	$source = install_run_cut_test_source('install/index.php');

	pg_assert_contains("\$install_restore_lock_step = pg_restore_continuation_step(\$install_restore_continues, pg_restore_lock(\$liveform->get_field_value('db_database'), (\$install_restore_continues == true) ? pg_restore_continuation_wait() : 0)", $source, 'a continuation waits for the lock');
	pg_assert_contains("if (\$install_restore_lock_step === 'again') {", $source, 'and asks the screen to post again while it is held');
	pg_assert_contains("if (\$install_restore_lock_step === 'ended') {", $source, 'and never starts a new installation over the one that ended');

	$lock_at = strpos($source, '$install_restore_lock_step = pg_restore_continuation_step(');
	$read_at = strpos($source, '$install_restore = pg_restore_state_read();', (int) $lock_at);
	$log_at = strpos($source, '// the steps of the earlier requests stay on the screen and keep their numbers', (int) $lock_at);
	pg_assert_true(($lock_at !== false) && ($read_at > $lock_at) && ($log_at > $read_at), 'the state is read again once the lock is held, before it is used');
}

function test_install_continuation_refused_at_the_lock_is_told_so()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_restore.php');

	$post = array('submit' => 'Install', 'restore_id' => '0123456789abcdef');

	pg_assert_true(pg_restore_continuation_refused($post, true), 'a continuation the lock turned away (session gone, window over) is answered in the frame');
	pg_assert_false(pg_restore_continuation_refused($post, false), 'not one that passed');
	pg_assert_false(pg_restore_continuation_refused(array('submit' => 'Install', 'restore_id' => ''), true), 'a first post meets the lock screen as before');
	pg_assert_false(pg_restore_continuation_refused(array('restore_id' => '0123456789abcdef'), true), 'nor a post without the form');
	pg_assert_false(pg_restore_continuation_refused($post + array('install_action' => 'upgrade_step'), true), 'nor an action of the screen');
	pg_assert_false(pg_restore_continuation_refused(array('submit' => 'Install', 'restore_id' => array('x')), true), 'nor a broken id');

	$source = install_run_cut_test_source('install/index.php');
	$refused_at = strpos($source, 'if (pg_restore_continuation_refused($_POST, $install_locked) == true) {');
	$lock_at = strpos($source, "\toutput_install_lock_screen();");
	pg_assert_true(($refused_at !== false) && ($lock_at > $refused_at), 'before the lock screen');
}

function test_install_cut_request_the_server_finished_shows_its_result()
{
	pg_assert_true(pg_install_progress_done('{"steps":[{"i":0}],"done":true,"error":null,"restore":"0123456789abcdef"}'), 'the progress of a run the server finished');
	pg_assert_false(pg_install_progress_done('{"steps":[],"done":false}'), 'not one still at work');
	pg_assert_false(pg_install_progress_done('{"steps":[],"done":true,"error":{"message":"x"}}'), 'nor one that failed');
	pg_assert_false(pg_install_progress_done(''), 'nor no file');
	pg_assert_false(pg_install_progress_done('{"done":"1"}'), 'nor a broken one');

	pg_assert_same(pg_install_ui_cut_done(), pg_install_progress_result('{"done":true,"undone":""}'), 'a complete run: the plain result');
	pg_assert_same(pg_install_ui_cut_done(), pg_install_progress_result(''), 'and without a file');
	pg_assert_same('<p>x</p>', pg_install_progress_result('{"done":true,"undone":"<p>x<\\/p>"}'), 'steps left undone: the result the run wrote');

	$source = install_run_cut_test_source('install/index.php');

	// The continuation the lock turns away after the cut request finished the installation.
	pg_assert_contains('$install_cut_progress_done = pg_install_progress_done($install_cut_progress);', $source, 'the refused continuation reads the progress first');
	pg_assert_contains('@file_put_contents($install_progress_file, $install_cut_progress, LOCK_EX);', $source, 'and keeps it, which the new stream would empty');
	pg_assert_contains("<div id=\"pg_stream_result\">' . pg_install_progress_result(\$install_cut_progress) . '</div>", $source, 'it says the installation is complete, with the way on');
	pg_assert_contains("lang('The connection was cut before the answer reached this window, but the server finished the installation.')", install_run_cut_test_source('includes/install/run.php'), 'in one place');

	// The screen that reads the end from the progress file shows the way on too.
	pg_assert_contains('if ((answer) && (answer.done === true) && (!answer.error) && ($("#pg_run_result").children().length === 0)) {', $source, 'a cut run the server finished gets its result block');
	pg_assert_contains('pg_install_stream_complete(answer.undone || pg_install_cut_done_html);', $source, 'with Control Panel');
}
