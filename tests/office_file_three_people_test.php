<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One Word or Excel file several people work on: what a colleague did to the
 * file while its window was open (a rename, a move, a new upload) stays, and
 * what is typed while a save is on its way is not lost
 * (includes/explorer/handle_file_window.php, includes/fn/office_edit.php,
 * view_folders.php, assets/js/pg_office_view.js, assets/js/workspace.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The text of a script from one marker up to the next.
function office_three_people_part($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, $from);
	$end = ($start === false) ? false : strpos($source, $to, $start + strlen($from));

	pg_assert_true($end !== false, $file . ' has no part from ' . $from);

	return ($end === false) ? '' : substr($source, $start, $end - $start);
}

// Runs a script under Node and answers its JSON; null without Node.
function office_three_people_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgo3p');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_office_three_people_save_keeps_a_rename_and_a_move()
{
	$file = array('name' => 'fiyatlar-2027.xlsx', 'folder' => 288, 'description' => 'Onaylandı', 'design' => 0);
	$opened = array('name' => 'fiyat.xlsx', 'folder_id' => 286, 'description' => '', 'design' => '0',
		'name_was' => 'fiyat.xlsx', 'folder_id_was' => 286, 'description_was' => '', 'design_was' => '0');

	$kept = pg_explorer_file_save_unmoved($opened, $file);
	pg_assert_same('fiyatlar-2027.xlsx', $kept['name'], 'the new name stays');
	pg_assert_same(288, $kept['folder_id'], 'the new folder stays');
	pg_assert_same('Onaylandı', $kept['description'], 'the new description stays');

	$own = pg_explorer_file_save_unmoved(array_merge($opened, array('name' => 'benim.xlsx')), $file);
	pg_assert_same('benim.xlsx', $own['name'], 'a name typed in this window is saved');
	pg_assert_same(288, $own['folder_id'], 'beside it the folder still stays');

	$old = pg_explorer_file_save_unmoved(array('name' => 'fiyat.xlsx', 'folder_id' => 286), $file);
	pg_assert_same('fiyat.xlsx', $old['name'], 'a request without the opened fields is saved as sent');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	foreach (array('name', 'folder_id', 'description', 'design') as $field) {
		pg_assert_contains('payload.' . $field . '_was = ', $js, 'the window sends the opened ' . $field);
	}
}
