<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a user's folder rights read once a request (includes/authentication.php):
 * the answers of the walk that asked for each folder and level, for every person,
 * folder and question, also after a write in the middle of the request; and how
 * often the database is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _folder_rights_read_once_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/folder_rights_read_once_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// Edit, private and view access, over every access type, inherited and own
// rights, ended ones, the bin, a parent that is gone, guests and each role.
function test_folder_rights_read_once_answers_as_the_walk()
{
	$compare = _folder_rights_read_once_run()['compare'];

	pg_assert_same(array('as they stand', 'a right taken away', 'a right given', 'a folder moved', 'a folder deleted'), array_keys($compare));

	foreach ($compare as $name => $run) {
		pg_assert_same(array(), $run['wrong'], $name);
		pg_assert_true(($run['opened'] > 200) && ($run['opened'] < $run['asked'] - 200), $name . ': some are opened and some refused');
	}

	pg_assert_same(5, count(array_unique(array_column($compare, 'opened'))), 'each write changed an answer');
}

function test_folder_rights_read_once_a_folder_made_in_the_request()
{
	pg_assert_same(array(true, false), _folder_rights_read_once_run()['new folder']);
}

// Sixty rows, two users: the rights of each and the folders.
function test_folder_rights_read_once_a_list_asks_three_times()
{
	$run = _folder_rights_read_once_run();
	$asked = array_values(array_filter($run['list'], function ($sql) { return strpos($sql, 'folder_access_control_type') === false; }));

	pg_assert_same(3, count($asked), implode("\n", $asked));
	pg_assert_same(0, $run['staff'], 'staff');
	pg_assert_same(1, $run['no rows'], 'a user without a row');
	pg_assert_same(2, $run['own right'], 'a right on the folder itself');
}

// A request that waits does not go on with a right taken away meanwhile.
function test_folder_rights_read_once_is_not_kept_long()
{
	$run = _folder_rights_read_once_run();

	pg_assert_same(array(true, false), array($run['before'], $run['after a wait']));
	pg_assert_same(100, $run['held'], 'users held at a time');
}

function test_folder_rights_read_once_a_loop_in_the_parents_ends()
{
	pg_assert_same(array(false, array('access' => false, 'expired' => true), true), _folder_rights_read_once_run()['loop']);
}

function test_folder_rights_read_once_which_statements_drop_it()
{
	pg_assert_same(
		array(false, false, false, false, false, true, true, true, true, true, true, true),
		array_values(_folder_rights_read_once_run()['drops'])
	);
}

// Every helper that runs a statement tells the reading of it.
function test_folder_rights_read_once_the_helpers_tell_of_writes()
{
	foreach (array(array('includes/fn/core.php', 'pg_db_run'), array('includes/fn/core.php', 'db_q'), array('includes/api/db.php', 'api_query')) as $helper) {
		preg_match('/^function ' . $helper[1] . '\(.*?^\}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $helper[0]), $found);
		pg_assert_true(isset($found[0]) && (strpos($found[0], 'pg_folder_rights_drop($') !== false) && (strpos($found[0], 'pg_folder_rights_drop($') < strpos($found[0], 'mysqli_query(')), $helper[1]);
	}
}

// No file writes a folder or a right past those helpers. The installer writes
// its first rows before anybody has a right.
function test_folder_rights_read_once_no_write_goes_past_the_helpers()
{
	$past = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (stripos($source, 'folder') === false) {
			continue;
		}

		if (preg_match('/(mysqli_(real_|multi_)?query\([^;]{0,60}|\$\w+\s*=\s*)["\']\s*(INSERT\s+(IGNORE\s+)?INTO|UPDATE|DELETE\s+(\w+\s+)?FROM|REPLACE\s+INTO|TRUNCATE(\s+TABLE)?)\s+`?(acl)?folder\b/i', $source)) {
			$past[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	pg_assert_same(array('install/index.php'), $past);
}
