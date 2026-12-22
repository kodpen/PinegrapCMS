<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names the File Manager answers for what waits in the Recycle
 * Bin: a row's own name instead of its parked "pgbin_<id>_<name>" one
 * (pg_explorer_own_name()), also for the folder that is open, its path, the
 * folder of a page or file and the refusals of a move or a permanent delete.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function test_explorer_own_name()
{
	pg_assert_same('Docs', pg_explorer_own_name('pgbin_306_Docs', 306), 'a binned folder');
	pg_assert_same('a_b.png', pg_explorer_own_name('pgbin_7_a_b.png', '7'), 'id as string, underscore in the name');
	pg_assert_same('Docs', pg_explorer_own_name('Docs', 306), 'a live folder');
	pg_assert_same('pgbin_9_Docs', pg_explorer_own_name('pgbin_9_Docs', 306), 'another row\'s prefix stays');
	pg_assert_same('pgbin_9_', pg_explorer_own_name('pgbin_9_', 9), 'no name after the prefix');
	pg_assert_same('', pg_explorer_own_name(null, 9), 'no name');
}

// The path, the open folder (the breadcrumb's last part, "Recent" and the
// name a zip is offered) and a row's folder all read it.
function test_explorer_listing_answers_own_names()
{
	pg_assert_contains("pg_explorer_own_name(\$map[\$current]['folder_name'], \$current)", pg_test_function_source('pg_explorer_breadcrumb'), 'the path');
	pg_assert_contains("'name' => pg_explorer_own_name(\$map[\$folder_id]['folder_name'], \$folder_id)", pg_test_function_source('pg_explorer_handle_list'), 'the open folder');
	pg_assert_contains("pg_explorer_own_name(\$map[\$page_folder_id]['folder_name'], \$page_folder_id)", pg_test_function_source('pg_explorer_page_payload'), 'a page\'s folder');
	pg_assert_contains("pg_explorer_own_name(\$map[\$folder_id]['folder_name'], \$folder_id)", pg_test_function_source('pg_explorer_file_payload'), 'a file\'s folder');
}

// A refusal names the item as the listing does.
function test_explorer_refusals_answer_own_names()
{
	foreach (array('pg_explorer_handle_move', 'pg_recycle_hard_delete_item') as $function) {
		$code = pg_test_function_source($function);

		foreach (array("\$file['name']", "\$folder['folder_name']") as $name) {
			pg_assert_contains("'Access denied for {var:1}.', 'vars' => pg_explorer_own_name(" . $name . ', $item_id)', $code, $function . ' ' . $name);
		}
	}
}
