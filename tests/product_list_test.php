<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the products list (includes/fn/product_list.php): the view
 * names, the columns each view shows and sorts by, the view's condition and
 * order, the search columns, an amount typed into the search box and a
 * row, with its quick edit cells.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Behind their gates these files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

// Without a request the site sits at the root, as elsewhere in the tests.
foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $product_list_test_name => $product_list_test_value) {
	if (!defined($product_list_test_name)) {
		define($product_list_test_name, $product_list_test_value);
	}
}

function product_list_test_view($filter, $state = array())
{
	$_SESSION['software']['list_state']['view_products'] = $state;

	return pg_product_list_view($filter, true, false, true, array(1 => 'Colour', 2 => '', 3 => '', 4 => ''), true);
}

function product_list_test_product($values = array())
{
	return array_merge(array(
		'id' => '12', 'name' => 'MUG-1', 'enabled' => '1', 'image_name' => '', 'inventory' => '1', 'inventory_quantity' => '4',
		'short_description' => 'Mug <big>', 'price' => '1250', 'taxable' => '1', 'form_name' => '', 'seo_score' => '0',
		'seo_flags' => '0', 'seo_checked_at' => '0', 'seo_analysis_current' => '0', 'seo_impact' => null, 'seo_views' => '0',
		'shippable' => '1', 'selection_type' => 'quantity', 'default_quantity' => '1', 'custom_field_1' => 'Red & blue',
		'custom_field_2' => '', 'custom_field_3' => '', 'custom_field_4' => '', 'recurring' => '0', 'barcode_count' => '0',
		'user' => 'ali', 'out_of_stock' => '0', 'out_of_stock_timestamp' => '0', 'timestamp' => (string) time(),
	), $values);
}

function test_product_list_filter_names()
{
	pg_assert_same('all_products', pg_product_list_filter_name(''));
	pg_assert_same('all_products', pg_product_list_filter_name('<x>'));
	pg_assert_same('all_products', pg_product_list_filter_name(array('shippable_products')));
	pg_assert_same('shippable_products', pg_product_list_filter_name('shippable_products'));
	pg_assert_same('out_of_stock_products', pg_product_list_filter_name('out_of_stock_products'));
}

function test_product_list_columns_follow_the_view()
{
	$labels = array(1 => 'Colour', 2 => '', 3 => '', 4 => '');

	pg_assert_same(
		array('id', 'short_description', 'enabled', 'price', 'inventory_quantity', 'taxable', 'product_form', 'selection_type', 'default_quantity', 'shippable', 'custom_field_1', 'recurring_payment', 'impact', 'last_modified'),
		pg_product_list_column_codes('all_products', true, false, $labels),
		'a custom field with no label has no column');

	pg_assert_same(
		array('id', 'short_description', 'enabled', 'price', 'compare_at_price', 'set_start_page', 'grant_private_access', 'membership_renewal', 'order_receipt_message', 'order_receipt_bcc', 'email_page', 'email_page_bcc', 'contact_group', 'impact', 'last_modified'),
		array_values(array_diff(pg_product_list_column_codes('all_product_actions', true, true, $labels), array('inventory_quantity'))),
		'no tax and no product form on the actions view');

	$codes = pg_product_list_column_codes('out_of_stock_products', false, false, $labels);
	pg_assert_same(array('id', 'short_description', 'enabled', 'price', 'inventory_quantity'), array_slice($codes, 0, 5), 'the stock after the price on the out of stock view');
	pg_assert_false(in_array('taxable', $codes, true), 'no tax column without tax');
	pg_assert_same('out_of_stock_date', end($codes));

	$codes = pg_product_list_column_codes('shippable_products', true, false, $labels);
	pg_assert_true(in_array('allowed_zones', $codes, true) && in_array('disallowed_zones', $codes, true));

	$codes = pg_product_list_column_codes('donation_products', true, false, $labels);
	pg_assert_same(array('recurring_payment', 'start', 'number_of_payments', 'payment_period', 'allow_to_schedule'), array_slice($codes, 7, 5));
}

function test_product_low_stock_condition()
{
	pg_assert_same('', pg_product_low_stock_where(0), 'no threshold, nothing runs low');
	pg_assert_same('', pg_product_low_stock_where(-3));
	pg_assert_same("(products.enabled = '1' AND products.inventory = '1' AND products.backorder != '1' AND products.inventory_quantity BETWEEN 1 AND 5)", pg_product_low_stock_where('5'));
}

function test_product_list_low_stock_view()
{
	$labels = array(1 => 'Colour', 2 => '', 3 => '', 4 => '');
	$codes = pg_product_list_column_codes('low_stock_products', true, false, $labels);

	pg_assert_same(array('id', 'short_description', 'enabled', 'price', 'inventory_quantity'), array_slice($codes, 0, 5), 'the stock after the price');
	pg_assert_true(in_array('selection_type', $codes, true) && in_array('custom_field_1', $codes, true), 'the columns of all products');
	pg_assert_true(in_array('inventory_quantity', pg_product_list_sort_codes('low_stock_products', false), true), 'sorted by the stock');

	if (pg_product_stock_threshold() === 0) {
		pg_assert_false(array_key_exists('low_stock_products', pg_product_list_filters()), 'not offered without a threshold');
		pg_assert_same('all_products', pg_product_list_filter_name('low_stock_products'), 'a kept name falls back');
	}
}

function test_product_list_stock_view_opens_on_its_own_sort()
{
	// All Products seen first keeps its sort in the session for the screen.
	product_list_test_view('all_products');
	pg_assert_same(array('sort' => 'last_modified', 'order' => 'desc'), $_SESSION['software']['list_state']['view_products']);

	// The dashboard's "Add stock" switches to a view with a sort of its own.
	pg_product_list_view_switched('all_products', 'out_of_stock_products');
	$view = pg_product_list_view('out_of_stock_products', true, false, true, array(1 => 'Colour', 2 => '', 3 => '', 4 => ''), true);
	pg_assert_same('products.out_of_stock_timestamp desc, products.id asc', $view['order_by'], 'latest to run out first');

	pg_product_list_view_switched('out_of_stock_products', 'low_stock_products');
	pg_assert_same(array(), $_SESSION['software']['list_state']['view_products'] ?? array(), 'running low starts on its own sort too');

	// Views sharing a default keep what the user chose.
	product_list_test_view('all_products', array('sort' => 'price', 'order' => 'asc'));
	pg_product_list_view_switched('all_products', 'shippable_products');
	pg_assert_same('price', $_SESSION['software']['list_state']['view_products']['sort'], 'kept between views of one default');

	// The same view again keeps a sort chosen inside it.
	$_SESSION['software']['list_state']['view_products'] = array('sort' => 'price', 'order' => 'asc');
	pg_product_list_view_switched('out_of_stock_products', 'out_of_stock_products');
	pg_assert_same('price', $_SESSION['software']['list_state']['view_products']['sort'], 'kept within one view');

	pg_assert_same(array('sort' => 'inventory_quantity', 'order' => 'asc'), pg_product_list_sort_default('low_stock_products'));
	pg_assert_same(array('sort' => 'last_modified', 'order' => 'desc'), pg_product_list_sort_default('seo_weak_products'));
}

function test_product_list_stock_views_sort_every_shown_column()
{
	$labels = array(1 => 'Colour', 2 => '', 3 => '', 4 => '');
	$sortable = pg_product_list_sort_codes('all_products', false);

	foreach (array('out_of_stock_products', 'low_stock_products') as $filter) {
		$codes = pg_product_list_sort_codes($filter, false);

		foreach (array_merge(array('seo'), pg_product_list_column_codes($filter, true, false, $labels)) as $code) {
			if (in_array($code, $sortable, true)) {
				pg_assert_true(in_array($code, $codes, true), $filter . ' sorts by ' . $code . ' as All Products does');
			}
		}
	}
}

function test_product_list_stock_cell_tone_follows_the_low_line()
{
	// With a low-stock line, the cell is amber exactly where "Running low"
	// lists the product (pg_product_low_stock_where()).
	pg_assert_same('fg-danger', pg_pb_stock_cell_tone(0, 20));
	pg_assert_same('fg-warning', pg_pb_stock_cell_tone(15, 20), 'listed as running low, not green');
	pg_assert_same('fg-warning', pg_pb_stock_cell_tone(20, 20));
	pg_assert_same('fg-success', pg_pb_stock_cell_tone(21, 20));
	pg_assert_same('fg-success', pg_pb_stock_cell_tone(6, 5), 'above the line is not low');

	// Without one, under ten is amber as before.
	pg_assert_same('fg-warning', pg_pb_stock_cell_tone(9, 0));
	pg_assert_same('fg-success', pg_pb_stock_cell_tone(10, 0));
	pg_assert_same('fg-danger', pg_pb_stock_cell_tone(-2, 0));
}

function test_product_list_view_where_and_order()
{
	$view = product_list_test_view('shippable_products');
	pg_assert_same("WHERE products.shippable = '1' AND (products.recycled = '0')", $view['where']);
	pg_assert_same('products.timestamp desc, products.id asc', $view['order_by'], 'the id last keeps pages apart');

	$view = product_list_test_view('out_of_stock_products');
	pg_assert_same('products.out_of_stock_timestamp desc, products.id asc', $view['order_by'], 'its own default sort');

	$view = product_list_test_view('all_products', array('sort' => 'price', 'order' => 'asc', 'then' => array(array('sort' => 'weight', 'order' => 'desc'))));
	pg_assert_same('products.price asc, products.id asc', $view['order_by'], 'a level the view does not sort by is dropped');
	pg_assert_same("WHERE (products.recycled = '0')", product_list_test_view('all_product_actions')['where'], 'a view with no condition of its own');

	$view = pg_product_list_view('all_products', true, false, true, array(), false);
	pg_assert_same('', $view['where'], 'nothing to leave out before the Recycle Bin');
	pg_assert_false(isset($view['sort_columns']['custom_field_1']), 'an unlabelled custom field is not sorted by');
}

function test_product_list_amount_term()
{
	pg_assert_same('123450', pg_product_list_amount_term('1.234,50'));
	pg_assert_same('199', pg_product_list_amount_term('199'));
	pg_assert_same('', pg_product_list_amount_term('mug'));
	pg_assert_same('', pg_product_list_amount_term('$12'));
}

function test_product_list_search_columns()
{
	$columns = pg_product_list_search_columns(product_list_test_view('all_products'));
	$where = pg_list_search_where(array('red'), $columns['columns'], $columns['labels']);

	pg_assert_contains('products.name LIKE ?', $where['sql']);
	pg_assert_contains('products.custom_field_1 LIKE ?', $where['sql']);
	pg_assert_contains('products.form_name LIKE ?', $where['sql']);
	pg_assert_false(strpos($where['sql'], 'products.price') !== false, 'a word is not an amount');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));

	$where = pg_list_search_where(array('quant'), $columns['columns'], $columns['labels']);
	pg_assert_contains('products.selection_type IN (?)', $where['sql'], 'the label shown, matched through its value');

	$where = pg_list_search_where(array('12,50'), $columns['columns'], $columns['labels']);
	pg_assert_contains('products.price LIKE ?', $where['sql']);
	pg_assert_true(in_array('%1250%', $where['params'], true));

	$columns = pg_product_list_search_columns(product_list_test_view('all_product_actions'));
	$where = pg_list_search_where(array('x'), $columns['columns'], $columns['labels']);
	pg_assert_contains('contact_groups.name LIKE ?', $where['sql']);
	pg_assert_contains('email_page.page_name LIKE ?', $where['sql']);
	pg_assert_false(strpos($where['sql'], 'products.form_name') !== false, 'no product form column on this view');
}

function test_product_list_row_cells()
{
	$view = product_list_test_view('all_products');
	$row = pg_product_list_row(product_list_test_product(), $view, array('quick_edit' => pg_pb_quick_edit_columns(), 'more_images' => array(), 'zones' => array()));
	$html = pg_list_row_html($row);

	pg_assert_contains('data-pg-open href="edit_product.php?id=12"', $html, 'the name opens the product');
	pg_assert_contains('Mug &lt;big&gt;', $html, 'escaped');
	pg_assert_contains('Red &amp; blue', $html);
	pg_assert_contains('data-pg-cell="name"', $html);
	pg_assert_contains('data-pg-edit="price" data-pg-edit-id="12"', $html, 'the price changes in place');
	pg_assert_contains('data-pg-edit="inventory_quantity"', $html, 'a tracked stock changes in place');
	pg_assert_contains(lang('Quantity'), $html);

	pg_assert_same('enabled', $row['cells']['enabled']['attributes']['data-pg-edit'], 'the quick edit attributes ride on the cell');

	$row = pg_product_list_row(product_list_test_product(array('inventory' => '0')), $view, array('quick_edit' => pg_pb_quick_edit_columns(), 'more_images' => array(), 'zones' => array()));
	$html = pg_list_row_html($row);
	pg_assert_false(strpos($html, 'data-pg-edit="inventory_quantity"') !== false, 'no stock to change without tracking');
	pg_assert_contains('title="' . h(lang('Inventory tracking is not active for this product/service')) . '"', $html);
}

function test_product_list_last_modified_without_a_user()
{
	$view = product_list_test_view('all_products');
	$context = array('quick_edit' => pg_pb_quick_edit_columns(), 'more_images' => array(), 'zones' => array());
	$time = (string) (time() - 3600);
	$alone = get_relative_time(array('timestamp' => $time));

	foreach (array('', null) as $user) {
		$row = pg_product_list_row(product_list_test_product(array('user' => $user, 'timestamp' => $time)), $view, $context);
		pg_assert_same($alone, $row['cells']['last_modified']['html'], 'the time alone');
	}

	$row = pg_product_list_row(product_list_test_product(array('timestamp' => $time)), $view, $context);
	$last = $row['cells']['last_modified'];
	pg_assert_same($alone . ' ' . lang(array('string' => 'by {var:1}', 'vars' => array('ali'))), $last['html']);
}

function test_product_list_zone_cells()
{
	$view = product_list_test_view('shippable_products');
	$product = product_list_test_product(array('weight' => '2.5', 'primary_weight_points' => '1', 'secondary_weight_points' => '0', 'length' => '0', 'width' => '0', 'height' => '0', 'container_required' => '0', 'preparation_time' => '0', 'free_shipping' => '1', 'extra_shipping_cost' => '0'));
	$row = pg_product_list_row($product, $view, array('quick_edit' => array(), 'more_images' => array(), 'zones' => array(12 => array('allowed' => array('EU <1>'), 'disallowed' => array('Asia', 'US')))));
	$html = pg_list_row_html($row);

	pg_assert_contains('EU &lt;1&gt;', $html);
	pg_assert_contains('Asia,<br />US', $html);
	pg_assert_same(array_keys(pg_product_list_columns($view, array())), array_keys($row['cells']), 'one cell per column');
}

function test_product_list_sort_sql_needs_no_join()
{
	// The export reads products alone, so no sort may name a join alias or
	// a SELECT alias of the list query.
	foreach (pg_product_list_sort_sql() as $code => $sql) {
		if ($code === 'impact') {
			continue;
		}

		$outside = preg_replace('/\(SELECT [^()]* FROM (page|contact_groups|folder) WHERE [a-z_]+\.[a-z_]+ = products\.[a-z_]+\)/', '', $sql);
		pg_assert_false((bool) preg_match('/(?<![\w.])(user|contact_groups|email_page|page|folder)\./', $outside), $code . ' names a joined table');
		pg_assert_false(in_array($sql, array('contact_group_name', 'start_page', 'private_folder', 'email_page', 'user'), true), $code . ' names a SELECT alias');
	}
}

function test_product_list_sort_sql_follows_the_cell()
{
	$sql = pg_product_list_sort_sql();
	pg_assert_same("IF(products.inventory = '1', products.inventory_quantity, NULL)", $sql['inventory_quantity'], 'an untracked product shows a dash and sorts as none');
	pg_assert_same('(SELECT page_name FROM page WHERE page.page_id = products.email_page)', $sql['email_page'], 'the page name the cell shows');
	pg_assert_same('(SELECT name FROM contact_groups WHERE contact_groups.id = products.contact_group_id)', $sql['contact_group']);
	pg_assert_same('(SELECT page_name FROM page WHERE page.page_id = products.send_to_page)', $sql['set_start_page']);
	pg_assert_same('(SELECT folder_name FROM folder WHERE folder.folder_id = products.private_folder)', $sql['grant_private_access']);
}

function test_user_list_start_page_sorts_by_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_list.php');
	$columns = pg_user_list_columns('all_my_users');
	pg_assert_same('start_page.page_name', $columns['start_page']['sort'], 'the Start Page heading sorts by the page name it shows');
}

function test_product_list_screen_mode()
{
	// A link naming a product view opens it, whatever mode the session kept.
	pg_assert_same('products', pg_product_list_screen_mode(null, 'out_of_stock_products', 'variant_sets'), 'Add stock opens the products, not the variant sets');
	pg_assert_same('products', pg_product_list_screen_mode(null, 'all_products', 'variant_sets'), 'the menu link opens the products');

	// The mode in the address decides; it is checked against the two modes.
	pg_assert_same('variant_sets', pg_product_list_screen_mode('variant_sets', 'all_products', 'products'));
	pg_assert_same('products', pg_product_list_screen_mode('products', null, 'variant_sets'));
	pg_assert_same('products', pg_product_list_screen_mode('anything', null, 'variant_sets'));

	// Without either, the kept mode; with none kept, the products.
	pg_assert_same('variant_sets', pg_product_list_screen_mode(null, null, 'variant_sets'), 'returning to the screen keeps the set view');
	pg_assert_same('variant_sets', pg_product_list_screen_mode(null, '', 'variant_sets'), 'an empty filter names no view');
	pg_assert_same('products', pg_product_list_screen_mode(null, null, null));
	pg_assert_same('products', pg_product_list_screen_mode(null, null, 'junk'));
}
