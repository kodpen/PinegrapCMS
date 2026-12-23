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

// The cell of the product lists: the thumbnail, the picture it opens and the
// product's other pictures.
function test_replaced_picture_product_list_cell_uses_the_address()
{
	list($name, $stamp) = replaced_product_picture_name();
	$address = PATH . encode_url_path($name) . $stamp;

	$html = pg_product_image_cell_content('product-1', $name, 'A', '', array($name, 'gone file.png'));
	pg_assert_contains(' data-src="' . h(pg_image_panel_thumb_url($address)) . '"', $html, 'the thumbnail');
	pg_assert_contains(' data-pg-lb-src="' . h($address) . '"', $html, 'the picture it opens');
	pg_assert_contains(' data-pg-lb-src="' . h(PATH . 'gone%20file.png') . '"', $html, 'a file that is not here stays bare');

	$html = pg_product_image_cell_content('product-1', 'gone file.png', 'A', '', array($name));
	pg_assert_contains('data-pg-lb-index="1" data-pg-lb-src="' . h($address) . '"', $html, 'another picture of the product');
}

function test_replaced_picture_variant_set_list_uses_the_address()
{
	list($name, $stamp) = replaced_product_picture_name();

	$cells = pg_variant_set_list_cells(array(
		'id' => '7', 'name' => 'Set', 'enabled' => '1', 'short_description' => '', 'image_name' => $name, 'timestamp' => (string) time(),
		'parent_name' => '', 'username' => '', 'variant_count' => '2', 'min_price' => '100', 'max_price' => '200',
	), array());
	pg_assert_contains('<img src="' . h(PATH . encode_url_path($name) . $stamp) . '"', implode('', array_column($cells, 'html')), 'the set\'s picture');
}

// The line pictures of View Order.
function test_replaced_picture_order_lines_use_the_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_same(2, substr_count($source, 'src="\' . h(pg_file_page_address($image_name)) . \'"'), 'the lines of a parcel and the others');
	pg_assert_same(0, preg_match('/PATH \. (h\()?\$image_name/', $source), 'no bare address');
}

// The File Manager's product and group cards draw image_url, never the site's
// root and the bare name.
function test_replaced_picture_file_manager_cards_use_the_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_false(strpos($source, 'path + item.image_name'), 'no bare address');
	pg_assert_same(4, substr_count($source, 'item.image_url'), 'two thumbnails, the details and the preview');
}

// Picking a variant writes the answer's addresses into the page after its
// output stamped the drawn ones.
function test_replaced_picture_variant_answers_use_the_address()
{
	list($name, $stamp) = replaced_product_picture_name();
	$answers = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	pg_assert_false(strpos($answers, 'encode_url_path($product_raw[\'image_name\'])'), 'get_product: ^^image_url^^');
	pg_assert_false(strpos($answers, 'PATH . encode_url_path($_pg_'), 'get_product: image_url and the gallery');
	pg_assert_contains("pg_file_page_address((string)\$_vr['product_image'], \$base_path)", $widget, 'the variant payload');
	pg_assert_contains("pg_file_page_address((string)\$_gx['file_name'], \$base_path)", $widget, 'its gallery');

	pg_assert_same('/' . $name . $stamp, _civ_normalize_xsell_item(array('id' => 5, 'price_cents' => 100, 'image_name' => $name), '/shop/', array())['image_url'], 'a cross-sell card');
}

function test_replaced_picture_html_of_an_answer()
{
	list($name, $stamp) = replaced_product_picture_name();

	pg_assert_same('<p><img src="/' . $name . $stamp . '"></p>', pg_version_html_answer('<p><img src="{path}' . $name . '"></p>'), 'a picture of the description');
	pg_assert_same('<p>Plain</p>', pg_version_html_answer('<p>Plain</p>'), 'no picture');
	pg_assert_same('', pg_version_html_answer(null), 'no text');
}

// The classic catalog detail's script puts the site's root before the name.
function test_replaced_picture_script_name()
{
	list($name, $stamp) = replaced_product_picture_name();

	pg_assert_same($name . $stamp, pg_file_script_name($name), 'a file on this server');
	pg_assert_same('gone file.png', pg_file_script_name('gone file.png'), 'a file that is not here');
	pg_assert_same('', pg_file_script_name(null), 'no picture');

	// Its default texts are written into the script too, escaped, where the
	// page's output finds no address to stamp.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');

	foreach (array('full_description', 'details', 'code') as $field) {
		pg_assert_same(2, substr_count($source, "escape_javascript(pg_version_html_answer(\$item['" . $field . "']))"), 'the default ' . $field);
	}
}
