<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what is asked of a page's folder: no door puts a page into the
 * Workspace's folder, with a folder's copy or move as with the page alone,
 * and the Pages list shows the access that holds for a folder which takes
 * it from the one above.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function page_into_workspace_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/page_folder_judged_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		// A warning or a deprecation printed on the way fails it too.
		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function page_into_workspace_source($path, $function)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
	$start = strpos($source, 'function ' . $function . '(');
	pg_assert_true($start !== false, $function);
	$end = strpos($source, "\n}", $start);

	return substr($source, $start, $end - $start);
}

function test_page_into_workspace_folder_is_known()
{
	pg_assert_same(array(0 => false, 1 => false, 2 => false, 50 => true, 51 => true, 52 => true, 91 => false, 777 => false), page_into_workspace_run()['inside'], 'the folder itself and all below it');
	pg_assert_same(array(true, false), page_into_workspace_run()['made'], 'a folder made in this request is judged by where it lies');
}

function test_page_into_workspace_a_moved_folder_brings_its_pages()
{
	pg_assert_same(array(
		'a page two folders down' => true,
		'a page of its own' => true,
		'no page' => false,
		'to a folder of the site' => false,
		'within the Workspace' => false,
	), page_into_workspace_run()['brings']);
}

// Each door asks before it writes.
function test_page_into_workspace_every_door_asks()
{
	$doors = array(
		array('includes/explorer/handle_items.php', 'pg_explorer_handle_move', 'pg_page_folder_in_workspace(', 'UPDATE page SET'),
		array('includes/explorer/handle_items.php', 'pg_explorer_handle_move', 'pg_folder_brings_pages(', 'UPDATE folder SET'),
		array('includes/explorer/handle_files.php', 'pg_explorer_handle_paste', 'pg_page_folder_in_workspace(', 'duplicate_page(array('),
		array('view_folder_and_files_f.php', 'pg_explorer_copy_folder', 'pg_page_folder_in_workspace(', 'duplicate_page(array('),
		array('duplicate_page_f.php', 'duplicate_page', 'pg_page_folder_in_workspace(', 'INSERT INTO page ('),
		array('includes/api/resources/pages.php', 'api_page_move_target', 'pg_page_folder_in_workspace(', 'return $folder_id;'),
		array('includes/api/resources/folders.php', 'api_folders_update', 'pg_folder_brings_pages(', 'UPDATE folder SET'),
	);

	foreach ($doors as $door) {
		$body = page_into_workspace_source($door[0], $door[1]);
		$asked = strpos($body, $door[2]);
		$written = strpos($body, $door[3]);
		pg_assert_true(($asked !== false) && ($written !== false) && ($asked < $written), $door[1] . ' asks ' . $door[2] . ' first');
	}

	pg_assert_contains('pg_page_workspace_text()', page_into_workspace_source('includes/forms/page_form.php', 'pg_page_form_folder_errors'), 'one sentence');
}

// A folder with no access type of its own (NULL or '') shows the one that
// holds for it; the folders are read once for all the rows.
function test_page_list_shows_the_access_that_holds()
{
	$run = page_into_workspace_run();

	pg_assert_same(array('' => '', 777 => '', 1 => 'public', 2 => 'public', 3 => 'private', 4 => 'private', 5 => 'private', 6 => 'membership', 91 => 'private'), $run['access']);
	pg_assert_true($run['queries'] <= 1, 'no query a row');
	pg_assert_same('', $run['null mark'], 'no access type, no mark and no deprecation');
}
