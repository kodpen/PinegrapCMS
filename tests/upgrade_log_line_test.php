<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An update made from the upgrade screen is one line in the Site Log, with
 * the version it started from, also when a proxy cuts its last request and
 * the screen asks again (includes/fn/upgrade_log_line.php, #21039).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/upgrade_log_line.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function upgrade_log_line_test_path()
{
	$path = sys_get_temp_dir() . '/pg_upgrade_started_' . getmypid() . '.json';
	@unlink($path);

	return $path;
}

function test_upgrade_log_line_names_the_first_version()
{
	$path = upgrade_log_line_test_path();

	pg_assert_true(pg_upgrade_start_keep('2026.4.9', '2026.11.0', $path), 'kept before the first version');
	$kept = pg_upgrade_start_keep('2026.4.10', '2026.11.0', $path);
	pg_assert_same('2026.4.9', pg_upgrade_line_from($kept, array('2026.11.0'), '2026.4.10', '2026.11.0', $path), 'not the version the last request found');
	pg_assert_false(is_file($path), 'the note is gone');
}

function test_upgrade_log_line_is_written_once_when_the_last_request_is_cut()
{
	$path = upgrade_log_line_test_path();

	// The cut request goes on in the background; the screen asks again and is answered first.
	$cut = pg_upgrade_start_keep('2026.4.10', '2026.11.0', $path);
	$again = pg_upgrade_start_keep('2026.11.0', '2026.11.0', $path);
	pg_assert_same('2026.4.10', pg_upgrade_line_from($again, array(), '2026.11.0', '2026.11.0', $path), 'the first to finish names the real start');
	pg_assert_same('', pg_upgrade_line_from($cut, array('2026.11.0'), '2026.4.10', '2026.11.0', $path), 'the other writes nothing');

	// The other way round.
	$cut = pg_upgrade_start_keep('2026.4.10', '2026.11.0', $path);
	pg_assert_same('2026.4.10', pg_upgrade_line_from($cut, array('2026.11.0'), '2026.4.10', '2026.11.0', $path), 'the cut request finishes first');
	$again = pg_upgrade_start_keep('2026.11.0', '2026.11.0', $path);
	pg_assert_same('', pg_upgrade_line_from($again, array(), '2026.11.0', '2026.11.0', $path), 'a request that applied nothing writes nothing');
}

function test_upgrade_log_line_ignores_another_update()
{
	pg_assert_same('', pg_upgrade_start_from('{"from":"2026.4.9","to":"2026.10.0"}', '2026.10.0', '2026.11.0'), 'a note of an earlier update');
	pg_assert_same('', pg_upgrade_start_from('{"from":"2026.4.10","to":"2026.11.0"}', '2026.4.2', '2026.11.0'), 'a database put back to an older version');
	pg_assert_same('', pg_upgrade_start_from('not json', '2026.4.2', '2026.11.0'), 'a broken note');
	pg_assert_same('', pg_upgrade_start_from(false, '2026.4.2', '2026.11.0'), 'no note');
}

function test_upgrade_log_line_without_a_place_for_the_note()
{
	$path = sys_get_temp_dir() . '/pg_no_such_folder_' . getmypid() . '/note.json';

	$kept = pg_upgrade_start_keep('2026.4.10', '2026.11.0', $path);
	pg_assert_false($kept, 'the note could not be kept');
	pg_assert_same('2026.4.10', pg_upgrade_line_from($kept, array('2026.11.0'), '2026.4.10', '2026.11.0', $path), 'the request that applied the version writes the line');
	pg_assert_same('', pg_upgrade_line_from($kept, array(), '2026.11.0', '2026.11.0', $path), 'one that applied none does not');
}

function test_upgrade_log_line_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$keep_at = strpos($source, 'pg_upgrade_start_keep(');
	$run_at = strpos($source, "install_run_upgrades(\$versions, \$database_version_key, array('one' => true))");

	pg_assert_true(($keep_at !== false) && ($keep_at < $run_at), 'the start is kept before a version runs');
	pg_assert_contains("if (\$upgraded_from !== '') {", $source, 'the line is written only by the request that took the note');
}
