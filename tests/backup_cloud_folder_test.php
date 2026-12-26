<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cloud backup's folder while its box is empty: which folder names are
 * kept after a sent backup and by a save of the Backups card, when the card
 * warns that a new Hostname started a new folder, and that nothing is ever
 * deleted from the old one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function backup_cloud_folder_test_config(array $values = array())
{
	return pg_backup_remote_normalize('gdrive', array_merge(array('connection_id' => 7), $values));
}

function test_backup_cloud_folder_change_needs_a_known_name()
{
	pg_assert_same(null, pg_backup_cloud_folder_change(backup_cloud_folder_test_config(), 'new.example.com'), 'a site that has sent nothing yet');
	pg_assert_same(null, pg_backup_cloud_folder_change(array('connection_id' => 7, 'folder' => ''), 'new.example.com'), 'settings saved before the names were kept');
}

function test_backup_cloud_folder_change_only_when_the_name_differs()
{
	$config = backup_cloud_folder_test_config(array('known_folder' => 'old.example.com', 'sent_folder' => 'old.example.com'));

	pg_assert_same(null, pg_backup_cloud_folder_change($config, 'old.example.com'), 'the same Hostname');
	pg_assert_same(null, pg_backup_cloud_folder_change($config, 'OLD.example.com'), 'the same name in other letters');
	pg_assert_same(array('old' => 'old.example.com', 'new' => 'new.example.com'), pg_backup_cloud_folder_change($config, 'new.example.com'), 'another Hostname');
}

function test_backup_cloud_folder_change_never_with_a_filled_box()
{
	$config = backup_cloud_folder_test_config(array('folder' => 'Backups', 'known_folder' => 'old.example.com', 'sent_folder' => 'old.example.com'));

	pg_assert_same(null, pg_backup_cloud_folder_change($config, 'new.example.com'), 'a folder of its own');

	$config['folder'] = 'old.example.com';
	pg_assert_same(null, pg_backup_cloud_folder_change($config, 'new.example.com'), 'the old folder taken over');
}

function test_backup_cloud_folder_warning_outlives_the_first_backup()
{
	$first = pg_backup_cloud_folder_sent(backup_cloud_folder_test_config(), 'old.example.com');

	pg_assert_same('old.example.com', $first['config']['known_folder'], 'the first backup names the known folder');
	pg_assert_same('', $first['left'], 'and is no change');

	$moved = pg_backup_cloud_folder_sent($first['config'], 'new.example.com');

	pg_assert_same('old.example.com', $moved['left'], 'the first backup in the new folder is logged');
	pg_assert_same('new.example.com', $moved['config']['sent_folder'], 'where the last backup went');
	pg_assert_same(array('old' => 'old.example.com', 'new' => 'new.example.com'), pg_backup_cloud_folder_change($moved['config'], 'new.example.com'), 'the warning stays');

	$next = pg_backup_cloud_folder_sent($moved['config'], 'new.example.com');

	pg_assert_same('', $next['left'], 'logged once');
	pg_assert_same($moved['config'], $next['config'], 'nothing new to keep');
	pg_assert_true(pg_backup_cloud_folder_change($next['config'], 'new.example.com') !== null, 'still unanswered');
}

function test_backup_cloud_folder_sent_keeps_nothing_with_a_filled_box()
{
	$config = backup_cloud_folder_test_config(array('folder' => 'Backups'));
	$sent = pg_backup_cloud_folder_sent($config, 'new.example.com');

	pg_assert_same($config, $sent['config'], 'unchanged');
	pg_assert_same('', $sent['left'], 'no line');
}

function test_backup_cloud_folder_saved_keeps_the_names()
{
	$stored = backup_cloud_folder_test_config(array('known_folder' => 'old.example.com', 'sent_folder' => 'new.example.com'));

	$plain = pg_backup_cloud_folder_saved(backup_cloud_folder_test_config(), $stored, '', 'new.example.com');
	pg_assert_same($stored, $plain, 'a plain save leaves the warning');

	$typed = pg_backup_cloud_folder_saved(backup_cloud_folder_test_config(array('folder' => 'old.example.com')), $stored, '', 'new.example.com');
	pg_assert_same('old.example.com', $typed['folder'], 'the typed folder');
	pg_assert_same(null, pg_backup_cloud_folder_change($typed, 'new.example.com'), 'answers the warning');

	$other = pg_backup_cloud_folder_saved(backup_cloud_folder_test_config(array('connection_id' => 8)), $stored, '', 'new.example.com');
	pg_assert_same('', $other['known_folder'], 'another account has no old folder');
	pg_assert_same('', $other['sent_folder'], 'and got no backup');
}

function test_backup_cloud_folder_saved_continues_with_the_name_shown()
{
	$stored = backup_cloud_folder_test_config(array('known_folder' => 'old.example.com', 'sent_folder' => 'old.example.com'));

	$continued = pg_backup_cloud_folder_saved(backup_cloud_folder_test_config(), $stored, 'new.example.com', 'new.example.com');
	pg_assert_same('new.example.com', $continued['known_folder'], 'the new name is the known one');
	pg_assert_same(null, pg_backup_cloud_folder_change($continued, 'new.example.com'), 'the warning closes');
	pg_assert_same('old.example.com', pg_backup_cloud_folder_sent($continued, 'new.example.com')['left'], 'the first backup there is still logged');

	$stale = pg_backup_cloud_folder_saved(backup_cloud_folder_test_config(), $stored, 'new.example.com', 'third.example.com');
	pg_assert_same('old.example.com', $stale['known_folder'], 'an answer about another name counts for nothing');
}

function test_backup_cloud_folder_names_live_with_every_cloud_destination()
{
	foreach (array_keys(pg_backup_cloud_types()) as $type) {
		$config = pg_backup_remote_normalize($type, array('connection_id' => 1, 'known_folder' => 'a.example', 'sent_folder' => '../b'));

		pg_assert_same('a.example', $config['known_folder'], $type . ' keeps the name');
		pg_assert_same('', $config['sent_folder'], $type . ' refuses a name that is no folder');
	}
}

// The names are no destination of their own: a save that only answers the
// warning leaves the time and the error of the last copy alone.
function test_backup_cloud_folder_names_are_no_change_of_destination()
{
	$stored = array('gdrive' => backup_cloud_folder_test_config(array('known_folder' => 'old.example.com')));
	$answered = array('gdrive' => backup_cloud_folder_test_config(array('known_folder' => 'new.example.com')));
	$moved = array('gdrive' => backup_cloud_folder_test_config(array('folder' => 'Backups')));

	pg_assert_same(pg_backup_remote_destinations($stored), pg_backup_remote_destinations($answered), 'answered');
	pg_assert_true(pg_backup_remote_destinations($stored) !== pg_backup_remote_destinations($moved), 'another folder');
}

function test_backup_cloud_folder_old_one_is_never_pruned()
{
	$config = backup_cloud_folder_test_config(array('known_folder' => 'old.example.com', 'sent_folder' => 'old.example.com'));

	pg_assert_same(array(pg_backup_cloud_default_folder(defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')), pg_backup_cloud_folder_segments($config), 'the folder written to and pruned ignores the kept names');

	// The prune and the upload ask that one function, and nothing that
	// talks to a service reads a kept name.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/backup_cloud.php');
	$talking = substr($source, strpos($source, "\nfunction pg_backup_cloud_read("));

	pg_assert_same(2, substr_count($talking, 'pg_backup_cloud_folder_segments($config)'), 'upload and prune');
	pg_assert_same(false, strpos($talking, 'known_folder'), 'no kept name');
	pg_assert_same(false, strpos($talking, 'sent_folder'), 'nor the last one');
}

function test_backup_cloud_folder_card_and_run()
{
	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/maintenance.php');
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/maintenance.save.php');
	$run = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/backup_auto.php');

	pg_assert_contains('pg_backup_cloud_folder_change(', $card, 'the card asks the rule');
	pg_assert_contains('name="backup_folder_continue"', $card, 'the answer is a button of the form');
	pg_assert_contains('pg_backup_cloud_folder_saved(', $save, 'the save keeps the names');
	pg_assert_contains("\$backup_post('backup_folder_continue')", $save, 'and reads the answer');
	pg_assert_contains('pg_backup_cloud_folder_record($type, $config)', $run, 'the run records a sent backup');
}

function test_backup_cloud_folder_row_says_new_folder()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_fold.php');

	$now = mktime(12, 0, 0, 1, 15, 2026);
	$row = pg_maintenance_fold_backup('gdrive', '', $now - 3600, $now, 'H:i', 'j/n', true);

	pg_assert_same(array('New folder', 'pg-tone-warning'), $row['pill'], 'the folded row tells');
	pg_assert_true($row['attention'], 'and asks for attention');
	pg_assert_same('Copy failed', pg_maintenance_fold_backup('gdrive', 'x', $now - 3600, $now, 'H:i', 'j/n', true)['pill'][0], 'a failed copy comes first');
	pg_assert_same(null, pg_maintenance_fold_backup('gdrive', '', $now - 3600, $now)['pill'], 'no change, no pill');
}
