<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's picture replaced under its name shows at once in the panel's
 * thumbnails: their addresses carry the file's change time
 * (pg_file_page_address(), includes/fn/asset_version.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// pg_asset_path() looks in the files folder first.
if (!defined('FILE_DIRECTORY_PATH')) {
	define('FILE_DIRECTORY_PATH', PG_FUNCTIONS_DIR . '/data/files');
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

// A picture of the software itself, as a name under the site's root.
function replaced_product_picture_name()
{
	$found = glob(PG_FUNCTIONS_DIR . '/assets/images/*.png');

	return array(basename(PG_FUNCTIONS_DIR) . '/assets/images/' . basename($found[0]), '?v=' . filemtime($found[0]));
}

function test_replaced_product_picture_address()
{
	list($name, $stamp) = replaced_product_picture_name();

	pg_assert_same('/' . $name . $stamp, pg_file_page_address($name, '/'), 'a file on this server');
	pg_assert_same('/no%20such%20file.png', pg_file_page_address('no such file.png', '/'), 'a file that is not here stays bare');
	pg_assert_same('', pg_file_page_address('', '/'), 'no picture');
}

function test_replaced_picture_panel_thumbnails_use_the_address()
{
	list($name, $stamp) = replaced_product_picture_name();

	$items = pg_picker_product_items(array(array('id' => 1, 'name' => 'A', 'short_description' => 'A', 'enabled' => 1, 'image_name' => $name)));
	pg_assert_contains(ltrim($stamp, '?'), json_encode($items), 'the product picker');
	pg_assert_contains(ltrim($stamp, '?'), (string) pg_panel_search_picture($name), 'the panel search');

	foreach (array('pick_wave.php', 'marketplace_products.php', 'includes/fn/design_file_list_edit.php', 'includes/fn/ws_task_files.php', 'pack.php', 'includes/explorer/catalog.php') as $file) {
		pg_assert_contains('pg_file_page_address(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The File Manager's product and group cards draw image_url, never the site's
// root and the bare name.
function test_replaced_picture_file_manager_cards_use_the_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_false(strpos($source, 'path + item.image_name'), 'no bare address');
	pg_assert_same(4, substr_count($source, 'item.image_url'), 'two thumbnails, the details and the preview');
}
