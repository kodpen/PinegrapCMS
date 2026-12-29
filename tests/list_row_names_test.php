<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names screen readers get in the orders, products, submitted
 * forms, pages and files lists: each row box names its row, the SEO links
 * name the score rather than reading the bare number, the No Image picture
 * is named, and a folder's access level is given by an icon and a word, not
 * by the cell's colour alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $list_row_names_name => $list_row_names_value) {
	if (!defined($list_row_names_name)) {
		define($list_row_names_name, $list_row_names_value);
	}
}

function list_row_names_source($path)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// The edit button of a row on the list table driver, named after the row.
function list_row_names_edit($name)
{
	return 'aria-label="' . h(lang(array('string' => 'Edit {var:1}', 'vars' => $name))) . '"';
}

function list_row_names_select($name)
{
	return 'aria-label="' . h(lang(array('string' => 'Select {var:1}', 'vars' => array($name)))) . '"';
}

function test_list_row_names_seo_link_name()
{
	pg_assert_same(lang('SEO score has not been calculated yet.') . ' ' . lang('Click to see the analysis.'), pg_seo_link_name(array('seo_score' => '0', 'seo_analysis_current' => '0', 'seo_checked_at' => '0')));
	pg_assert_same(lang('SEO Score') . ': 85/100. ' . lang('Click to see the analysis.'), pg_seo_link_name(array('seo_score' => '85', 'seo_flags' => '0', 'seo_analysis_current' => '1', 'seo_checked_at' => (string) time())));
}

function test_list_row_names_product_row()
{
	$_SESSION['software']['list_state']['view_products'] = array();
	$view = pg_product_list_view('all_products', true, false, true, array(1 => 'Colour', 2 => '', 3 => '', 4 => ''), true);
	$product = array(
		'id' => '12', 'name' => 'MUG <1>', 'enabled' => '1', 'image_name' => '', 'inventory' => '1', 'inventory_quantity' => '4',
		'short_description' => 'Mug', 'price' => '1250', 'taxable' => '1', 'form_name' => '', 'seo_score' => '0',
		'seo_flags' => '0', 'seo_checked_at' => '0', 'seo_analysis_current' => '0', 'seo_impact' => null, 'seo_views' => '0',
		'shippable' => '1', 'selection_type' => 'quantity', 'default_quantity' => '1', 'custom_field_1' => '',
		'custom_field_2' => '', 'custom_field_3' => '', 'custom_field_4' => '', 'recurring' => '0', 'barcode_count' => '0',
		'user' => 'ali', 'out_of_stock' => '0', 'out_of_stock_timestamp' => '0', 'timestamp' => (string) time(),
	);
	$row = pg_product_list_row($product, $view, array('quick_edit' => pg_pb_quick_edit_columns(), 'more_images' => array(), 'zones' => array()));
	$html = '';

	foreach ($row['cells'] as $cell) {
		$html .= $cell['html'];
	}

	pg_assert_contains('>MUG &lt;1&gt;</a>', $row['cells']['id']['html'], 'the row\'s link names the product');
	pg_assert_contains('data-pg-seo-bar="product:12" aria-label="' . h(lang('SEO score has not been calculated yet.') . ' ' . lang('Click to see the analysis.')) . '"', $html, 'the SEO link names the score');
}

function test_list_row_names_no_image_named()
{
	$html = pg_product_image_cell_content('product-1', '', 'A', '', array());
	pg_assert_contains('role="img" aria-label="' . h(lang('No Image')) . '"', $html);
}

function test_list_row_names_submitted_form_row()
{
	$row = pg_submitted_form_list_row(array(
		'id' => '12', 'complete' => '1', 'form_name' => 'Form <b>', 'reference_code' => 'R&1',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => 'sam',
		'submitted_timestamp' => time(), 'last_modified_username' => 'ed', 'last_modified_timestamp' => time(),
	), false);
	pg_assert_contains(list_row_names_edit('Form <b> R&1'), $row['cells']['actions']['html'], 'form name and reference code');

	$row = pg_submitted_form_list_row(array(
		'id' => '3', 'complete' => '0', 'form_name' => 'F', 'reference_code' => '',
		'contact_id' => null, 'contact_name' => null, 'submitted_username' => '',
		'submitted_timestamp' => time(), 'last_modified_username' => '', 'last_modified_timestamp' => time(),
	), false);
	pg_assert_contains(list_row_names_edit('F'), $row['cells']['actions']['html'], 'no reference code, no trailing space');
}

function test_list_row_names_order_row()
{
	$source = list_row_names_source('includes/fn/order_page_list.php');
	pg_assert_contains("'back' => PATH . SOFTWARE_DIRECTORY . '/view_orders.php',", $source, 'the way back is the list');
	pg_assert_contains("pg_commerce_list_open_link(\$url, h(\$output_row_name))", $source, 'the row is named by its link');
	pg_assert_contains("\$output_row_name = (trim(\$order_number) !== '') ? \$order_number : ((\$output_customer !== '') ? \$output_customer : '#' . \$id);", $source, 'a cart is named by its customer (billing name, company, else contact), else by its id');
}

function test_list_row_names_page_seo_links()
{
	$source = list_row_names_source('includes/fn/list_table.php');
	pg_assert_contains('$name = h(pg_seo_link_name($row));', $source, 'the SEO column\'s link says the score');
	pg_assert_contains("pg_list_table_seo_cell('page'", list_row_names_source('includes/fn/page_list.php'), 'the pages list uses it');
}

// A title on the bar inside the link opened a second hover label over the
// link's own, so the score could not be read.
function test_list_row_names_seo_cell_has_one_label()
{
	$rows = array(
		'scored' => array('seo_score' => '62', 'seo_flags' => '1', 'seo_checked_at' => '1700000000'),
		'not scored' => array('seo_score' => '0', 'seo_flags' => '0', 'seo_checked_at' => '0'),
	);

	foreach ($rows as $state => $row) {
		$name = h(pg_seo_link_name($row));
		$html = pg_list_table_seo_cell('page', 7, $row)['html'];

		pg_assert_same(1, substr_count($html, ' title="'), $state . ': one title in the cell');
		pg_assert_contains(' title="' . $name . '"', $html, $state . ': the link\'s');
		pg_assert_contains(' aria-label="' . $name . '"', $html, $state . ': its accessible name says the same');
		pg_assert_contains('no-popover" data-bs-toggle="tooltip"', $html, $state . ': a tooltip, which the keyboard\'s focus opens too');

		$fresh = pg_seo_render_fresh_indicators($row, 'page', 7);

		pg_assert_contains('data-pg-seo-key="page:7" data-pg-seo-name="' . $name . '"', $fresh, $state . ': a fresh bar brings the label');
		pg_assert_contains('<div class="pg-seo-bar">', $fresh, $state . ': a fresh bar has no title');
		pg_assert_contains('<div class="pg-seo-bar" title="', pg_seo_render_bar($row), $state . ': a bar without a link keeps its own');
	}
}

function test_list_row_names_folder_access_mark()
{
	foreach (array('public' => 'bi-people-fill', 'guest' => 'bi-incognito', 'registration' => 'bi-person-fill', 'membership' => 'bi-person-vcard-fill', 'private' => 'bi-lock-fill') as $type => $icon) {
		$mark = pg_folder_access_mark($type);
		pg_assert_contains('<i class="bi ' . $icon . ' me-1" aria-hidden="true"></i>', $mark, $type);
		pg_assert_contains('<span class="visually-hidden">' . h(get_access_control_type_name($type)) . '</span>', $mark, $type);
	}

	pg_assert_same('', pg_folder_access_mark('nonsense'));

	pg_assert_same('', pg_folder_access_mark(null), 'a folder with no type of its own');

	// The mark is of the access that holds, not of the column, which is
	// empty for a folder that takes it from the one above.
	pg_assert_contains('$access = pg_page_list_folder_access($page);', list_row_names_source('includes/fn/page_list.php'));
	pg_assert_contains('pg_folder_list_name($page[\'folder_name\'], $access)', list_row_names_source('includes/fn/page_list.php'));
}
