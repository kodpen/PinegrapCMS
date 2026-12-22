<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for Edit Featured & New Items: the rows that hold the form
 * fields are a plain table (never a paged, searched DataTable, which would
 * drop the rows it does not show from the post), each Featured Order box is
 * named after its item and a disabled item says so in words.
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

function featured_new_items_source()
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/edit_featured_and_new_items.php');
}

function test_featured_new_items_table_is_not_a_datatable()
{
	$source = featured_new_items_source();

	pg_assert_false(strpos($source, 'class="chart') !== false, 'no table.chart: DataTables would page, search and hide the form fields');
	pg_assert_false(strpos($source, 'chart-buttons') !== false, 'no DataTables button bar');
	pg_assert_contains('<table class="table table-hover pg-fn-table">', $source);

	// The truncation guard must stay the form's last field.
	pg_assert_contains('<input type="hidden" name="max_input_vars_test" value="true">' . "\n" . '                </form>', $source);
}

function test_featured_new_items_order_box_named()
{
	$source = featured_new_items_source();

	pg_assert_contains("'aria-label' => lang(array('string' => 'Featured Order of {var:1}', 'vars' => \$item_label))", $source);
}

function test_featured_new_items_disabled_in_words()
{
	$source = featured_new_items_source();

	pg_assert_contains('<span class="visually-hidden">\' . h(lang(\'Disabled\')) . \'</span>', $source);
}

function test_featured_new_items_sort_order_value()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	pg_assert_same('', pg_featured_sort_order_value(''), 'an empty box means not featured');
	pg_assert_same('', pg_featured_sort_order_value('  '), 'spaces mean not featured');
	pg_assert_same(0, pg_featured_sort_order_value('0'), 'zero is an order');
	pg_assert_same(7, pg_featured_sort_order_value(' 7 '), 'spaces around a number are dropped');
	pg_assert_same(65535, pg_featured_sort_order_value('65535'), 'the column maximum is accepted');

	foreach (array('65536', 'abc', '-5', '12,50', '12.5', '1e3', '0x1') as $invalid) {
		pg_assert_same(false, pg_featured_sort_order_value($invalid), $invalid . ' is refused');
	}
}

function test_featured_new_items_form_checks_and_layout()
{
	$source = featured_new_items_source();

	pg_assert_contains('pg_featured_sort_order_value(', $source, 'the save checks the order');
	pg_assert_contains("'data-inputmask-alias'=>'integer'", $source, 'the order box takes whole numbers');
	pg_assert_contains("'New on Date of {var:1}'", $source, 'the date box is named');
	pg_assert_contains('<div class="table-responsive">', $source, 'the table scrolls in its own box');
	pg_assert_contains('text-break', $source, 'long names break');
	pg_assert_contains('$prefill = !$liveform->check_form_errors()', $source, 'after a save the stored values are shown');
}

function test_featured_new_items_summary_counts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$items = array(
		array('type' => 'product group', 'id' => 1, 'parent_product_group_id' => 0, 'enabled' => 1, 'featured' => 1, 'new_date' => '2026-01-01'),
		array('type' => 'product group', 'id' => 2, 'parent_product_group_id' => 1, 'enabled' => 1, 'featured' => 1, 'new_date' => '0000-00-00'),
		array('type' => 'product group', 'id' => 3, 'parent_product_group_id' => 1, 'enabled' => 0, 'featured' => 0, 'new_date' => '2026-11-01'),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 2, 'enabled' => 1, 'featured' => 1, 'new_date' => '2026-10-01'),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 3, 'enabled' => 1, 'featured' => 0, 'new_date' => '0000-00-00'),
		array('type' => 'product', 'id' => 11, 'parent_product_group_id' => 2, 'enabled' => 0, 'featured' => 0, 'new_date' => ''),
	);

	pg_assert_same(
		array('product_groups' => 2, 'products' => 2, 'featured' => 2, 'new' => 2, 'disabled' => 2),
		pg_featured_new_summary_counts($items),
		'the root group is skipped, a product in two groups is one product, featured and new count rows'
	);
	pg_assert_same(
		array('product_groups' => 0, 'products' => 0, 'featured' => 0, 'new' => 0, 'disabled' => 0),
		pg_featured_new_summary_counts(array()),
		'no items, all zero'
	);
}

function test_featured_new_items_wide_layout()
{
	$source = featured_new_items_source();

	pg_assert_contains('<div class="col-12 lg:col-8 2xl:col-9 order-1">', $source, 'the table sits in the form column');
	pg_assert_contains('<div class="col-12 lg:col-4 2xl:col-3 order-2">', $source, 'the status column follows it');
	pg_assert_contains('pg_featured_new_summary_counts($items)', $source, 'the Summary reads the listed rows');
	pg_assert_contains('<div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">', $source, 'the save bar sticks');
}

// The catalog page's featured and new items: a disabled product group is no
// item of the shop, and nothing under it is walked.
function test_featured_new_walk_skips_disabled_groups()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$items = array(
		array('type' => 'product group', 'id' => 2, 'parent_product_group_id' => 1, 'enabled' => '1', 'display_type' => 'browse', 'featured' => '1', 'featured_sort_order' => '1', 'new_date' => '0000-00-00'),
		array('type' => 'product group', 'id' => 3, 'parent_product_group_id' => 1, 'enabled' => '0', 'display_type' => 'browse', 'featured' => '1', 'featured_sort_order' => '2', 'new_date' => '2026-12-01'),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 2, 'featured' => '1', 'featured_sort_order' => '0', 'new_date' => '2026-12-06'),
		array('type' => 'product', 'id' => 11, 'parent_product_group_id' => 3, 'featured' => '1', 'featured_sort_order' => '0', 'new_date' => '2026-12-01'),
		array('type' => 'product', 'id' => 12, 'parent_product_group_id' => 2, 'featured' => '0', 'featured_sort_order' => '0', 'new_date' => '2026-12-07'),
	);

	$walk = pg_catalog_featured_new_walk($items, 1, '2026-12-06');
	$ids = function ($list) {
		return array_map(function ($item) { return $item['type'] . ':' . $item['id']; }, $list);
	};

	pg_assert_same(array('product group:2', 'product:10'), $ids($walk['featured']), 'the disabled group and its product are not featured');
	pg_assert_same(array('product:10'), $ids($walk['new']), 'new from today on; tomorrow and the disabled group are left out');
}

// A product featured in two groups is shown once, and the place it leaves
// goes to the next item: the duplicate is dropped before the list is cut.
function test_featured_new_pick_drops_duplicates_before_the_cut()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$items = array(
		array('type' => 'product', 'id' => 10, 'name' => 'Lamp', 'featured_sort_order' => '1', 'new_date' => '2026-12-01'),
		array('type' => 'product', 'id' => 10, 'name' => 'Lamp', 'featured_sort_order' => '2', 'new_date' => '2026-12-01'),
		array('type' => 'product group', 'id' => 10, 'name' => 'Lights', 'featured_sort_order' => '10', 'new_date' => '2026-11-01'),
		array('type' => 'product', 'id' => 11, 'name' => 'Chair', 'featured_sort_order' => '3', 'new_date' => '2026-12-03'),
		array('type' => 'product', 'id' => 12, 'name' => 'apple', 'featured_sort_order' => '3', 'new_date' => '2026-11-01'),
	);
	$ids = function ($list) {
		return array_map(function ($item) { return $item['type'] . ':' . $item['id']; }, $list);
	};

	pg_assert_same(array('product:10', 'product:12', 'product:11'), $ids(pg_catalog_featured_new_pick($items, 'featured', 3)), 'three featured items: the second Lamp gives its place, a tie goes by name');
	pg_assert_same(array('product:11', 'product:10', 'product:12'), $ids(pg_catalog_featured_new_pick($items, 'new', 3)), 'newest first, the Lamp once, a tie by name');
	pg_assert_same(array(0, 1), array_keys(pg_catalog_featured_new_pick($items, 'featured', 2)), 'the list is indexed from 0: the first is the top item');
	pg_assert_same(array('product:10', 'product:12', 'product:11', 'product group:10'), $ids(pg_catalog_featured_new_pick($items, 'featured', 9)), 'a group and a product with the same id are two items');
}

// The save changes only the items whose boxes were posted: an item that
// came into the list after the screen was opened (a product added to a
// group, a group copied with its featured mark) keeps what it has.
function test_featured_new_save_skips_items_not_posted()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$group = array('type' => 'product group', 'id' => 5, 'parent_product_group_id' => 1);
	$product = array('type' => 'product', 'id' => 9, 'parent_product_group_id' => 5);

	pg_assert_same(array('featured_sort_order_product_group_5', 'new_date_product_group_5'), pg_featured_new_field_names($group));
	pg_assert_same(array('featured_sort_order_product_group_5_product_9', 'new_date_product_group_5_product_9'), pg_featured_new_field_names($product));

	pg_assert_true(pg_featured_new_item_posted(array('featured_sort_order_product_group_5' => '', 'new_date_product_group_5' => ''), $group), 'empty boxes are posted boxes');
	pg_assert_false(pg_featured_new_item_posted(array('featured_sort_order_product_group_5' => '3'), $product), 'a row the screen did not show is not posted');
	pg_assert_false(pg_featured_new_item_posted(array(), $group));

	$source = featured_new_items_source();
	pg_assert_contains('if (!pg_featured_new_item_posted($_POST, $item)) {', $source, 'the save loop skips an item not posted');
}

// The posted field set stays what it was: each row's two boxes under the
// names the save reads, the token, Save and the truncation guard. The search
// and the view switch post nothing, and the script only hides rows, so a row
// the view does not show still posts its boxes.
function test_featured_new_items_posted_fields_unchanged()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	pg_assert_same(
		array('featured_sort_order_product_group_7', 'new_date_product_group_7'),
		pg_featured_new_field_names(array('type' => 'product group', 'id' => 7, 'parent_product_group_id' => 1)),
		'a group\'s boxes'
	);
	pg_assert_same(
		array('featured_sort_order_product_group_7_product_42', 'new_date_product_group_7_product_42'),
		pg_featured_new_field_names(array('type' => 'product', 'id' => 42, 'parent_product_group_id' => 7)),
		'a product\'s boxes carry its group'
	);

	$source = featured_new_items_source();
	pg_assert_contains('list($featured_sort_order_field_name, $new_date_field_name) = pg_featured_new_field_names($item);', $source, 'the screen names the boxes as the save reads them');
	pg_assert_contains("'name'=>\$featured_sort_order_field_name", $source);
	pg_assert_contains("'name'=>\$new_date_field_name", $source);
	pg_assert_contains('name="submit_save" value="Save"', $source);
	pg_assert_contains('get_token_field()', $source);

	preg_match_all('/\sname="([a-z_]+)"/', $source, $names);
	pg_assert_same(array('show', 'form', 'query', 'submit_save', 'max_input_vars_test'), $names[1], 'no other named field in the markup');
	pg_assert_contains('<input type="hidden" form="pg_fn_filter" name="show"', $source, 'the view belongs to the search form, not the save');
	pg_assert_contains('<input type="search" form="pg_fn_filter" name="query" id="pg_fn_search"', $source, 'the search box belongs to the search form, not the save');
	pg_assert_contains('<form id="pg_fn_filter" action="edit_featured_and_new_items.php" method="get"', $source);

	$script = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/featured_new_items.js');
	foreach (array('.remove(', 'removeChild', '.disabled', 'innerHTML', 'setAttribute(\'name\'', 'removeAttribute(\'name\'') as $never) {
		pg_assert_false(strpos($script, $never) !== false, 'the script never takes a box out of the post: ' . $never);
	}
}

// The screen draws one page of rows from the server (#15118): the rows of
// other pages are not posted, and the save keeps them as they are.
function test_featured_new_items_draws_one_page()
{
	$source = featured_new_items_source();

	pg_assert_contains("pg_featured_new_page(\$items, \$visible_rows, \$view['page'], 100, !\$place_mode)", $source, 'a page holds 100 rows');
	pg_assert_contains("foreach (\$view_page['rows'] as \$item_index) {", $source, 'only the page\'s rows are drawn');
	pg_assert_contains("'/edit_featured_and_new_items.php' . \$view_query);", $source, 'the save goes back to the view it was posted from');
	pg_assert_contains("lang('No product or group yet. Add products in Products, then feature them here.')", $source, 'All has an empty state');
	pg_assert_contains('<div class="ws-empty py-5" role="status">', $source, 'the look\'s empty state');
}

function test_featured_new_row_groups()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$items = array(
		array('type' => 'product group', 'id' => 1, 'parent_product_group_id' => 0, 'level' => 0),
		array('type' => 'product group', 'id' => 2, 'parent_product_group_id' => 1, 'level' => 1),
		array('type' => 'product group', 'id' => 5, 'parent_product_group_id' => 2, 'level' => 2),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 5, 'level' => 3),
		array('type' => 'product', 'id' => 11, 'parent_product_group_id' => 2, 'level' => 2),
		array('type' => 'product group', 'id' => 3, 'parent_product_group_id' => 1, 'level' => 1),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 3, 'level' => 2),
		array('type' => 'product', 'id' => 12, 'parent_product_group_id' => 1, 'level' => 1),
	);

	pg_assert_same(
		array(array(), array(), array(2), array(2, 5), array(2), array(), array(3), array()),
		pg_featured_new_row_groups($items),
		'each row lists the groups above it, the root left out'
	);
	pg_assert_same(array(), pg_featured_new_row_groups(array()), 'no rows');
}

// The rows a view and a search list (#15118): All with no search lists every
// row; a view or a search lists the rows it finds, each with the groups above
// it, never the root group.
function test_featured_new_visible_rows()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$items = array(
		array('type' => 'product group', 'id' => 1, 'parent_product_group_id' => 0, 'level' => 0, 'name' => 'Root', 'featured' => 0, 'new_date' => '0000-00-00'),
		array('type' => 'product group', 'id' => 2, 'parent_product_group_id' => 1, 'level' => 1, 'name' => 'Lights', 'featured' => 0, 'new_date' => '0000-00-00'),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 2, 'level' => 2, 'name' => 'Lamp', 'short_description' => 'Brass desk lamp', 'featured' => 1, 'new_date' => '0000-00-00'),
		array('type' => 'product', 'id' => 11, 'parent_product_group_id' => 2, 'level' => 2, 'name' => 'Yıldız', 'short_description' => 'Star light', 'featured' => 0, 'new_date' => '2026-12-01'),
		array('type' => 'product group', 'id' => 3, 'parent_product_group_id' => 1, 'level' => 1, 'name' => 'Chairs', 'featured' => 1, 'new_date' => '0000-00-00'),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 3, 'level' => 2, 'name' => 'Lamp', 'short_description' => 'Brass desk lamp', 'featured' => 0, 'new_date' => ''),
	);

	pg_assert_same(array(0, 1, 2, 3, 4, 5), pg_featured_new_visible_rows($items, 'all', ''), 'All lists every row');
	pg_assert_same(array(1, 2, 4), pg_featured_new_visible_rows($items, 'featured', ''), 'featured rows as stored, with their groups');
	pg_assert_same(array(1, 3), pg_featured_new_visible_rows($items, 'new', ''), 'a New on Date as stored; an empty one is none');
	pg_assert_same(array(1, 2, 4, 5), pg_featured_new_visible_rows($items, 'all', 'brass LAMP'), 'every word, any case, a product in two groups twice');
	pg_assert_same(array(1, 3), pg_featured_new_visible_rows($items, 'all', 'yildiz'), 'the Turkish i is folded');
	pg_assert_same(array(1, 2), pg_featured_new_visible_rows($items, 'featured', 'lamp'), 'view and search together');
	pg_assert_same(array(), pg_featured_new_visible_rows($items, 'all', 'root'), 'the root group is never found');
	pg_assert_same(array(), pg_featured_new_visible_rows($items, 'all', 'sofa'));
	pg_assert_same(array(), pg_featured_new_visible_rows(array(), 'all', ''));
}

// One page of the listed rows (#15118): at most a page's rows, so a save never
// posts more boxes than max_input_vars takes, led by the groups above its
// first row that an earlier page showed.
function test_featured_new_page()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$items = array(
		array('type' => 'product group', 'id' => 1, 'parent_product_group_id' => 0, 'level' => 0),
		array('type' => 'product group', 'id' => 2, 'parent_product_group_id' => 1, 'level' => 1),
	);
	for ($id = 10; $id < 15; $id++) {
		$items[] = array('type' => 'product', 'id' => $id, 'parent_product_group_id' => 2, 'level' => 2);
	}
	$visible = range(0, 6);

	$first = pg_featured_new_page($items, $visible, 1, 3);
	pg_assert_same(array(0, 1, 2), $first['rows']);
	pg_assert_same(array('page' => 1, 'pages' => 3, 'first' => 1, 'last' => 3, 'total' => 7), array_diff_key($first, array('rows' => 1)));

	$second = pg_featured_new_page($items, $visible, 2, 3);
	pg_assert_same(array(1, 3, 4, 5), $second['rows'], 'the group above leads the page, the root has no row there');
	pg_assert_same(4, $second['first']);
	pg_assert_same(6, $second['last']);

	$last = pg_featured_new_page($items, $visible, 99, 3);
	pg_assert_same(3, $last['page'], 'past the end is the last page');
	pg_assert_same(array(1, 6), $last['rows']);

	pg_assert_same(1, pg_featured_new_page($items, $visible, -4, 3)['page'], 'before the start is the first page');

	$none = pg_featured_new_page($items, array(), 1, 3);
	pg_assert_same(array('rows' => array(), 'page' => 1, 'pages' => 1, 'first' => 0, 'last' => 0, 'total' => 0), $none);
}

// What the address carries (#15118): a known view, the search, a page number.
function test_featured_new_view_params()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	pg_assert_same(array('show' => 'all', 'query' => '', 'page' => 1), pg_featured_new_view_params(array()));
	pg_assert_same(array('show' => 'new', 'query' => 'lamp', 'page' => 3), pg_featured_new_view_params(array('show' => 'new', 'query' => ' lamp ', 'page' => '3')));
	pg_assert_same(array('show' => 'all', 'query' => '', 'page' => 1), pg_featured_new_view_params(array('show' => 'x', 'query' => array('a'), 'page' => 'abc')));

	pg_assert_same('', pg_featured_new_view_query(array('show' => 'all', 'query' => '', 'page' => 1)), 'the plain view has no query');
	pg_assert_same('?show=featured&query=brass+lamp&page=2', pg_featured_new_view_query(array('show' => 'featured', 'query' => 'brass lamp', 'page' => 1), 2));
	pg_assert_same('?query=a%26b', pg_featured_new_view_query(array('show' => 'all', 'query' => 'a&b', 'page' => 4), 1));
}

// An empty New on Date box is stored as the zero date: new_date is DATE NOT
// NULL DEFAULT '0000-00-00', and strict mode refuses '' with "Incorrect date
// value", so the whole save ended in "Query failed.".
function test_featured_new_date_value()
{
	pg_assert_same('0000-00-00', pg_featured_new_date_value(''));
	pg_assert_same('0000-00-00', pg_featured_new_date_value('   '));
	pg_assert_same('0000-00-00', pg_featured_new_date_value(null));
	pg_assert_same('2026-12-18', pg_featured_new_date_value('2026-12-18'));
	pg_assert_same('2026-03-05', pg_featured_new_date_value('2026-3-5'));
}

// The save writes the zero date, never the raw converted box.
function test_featured_new_items_save_writes_zero_date()
{
	$source = featured_new_items_source();
	pg_assert_contains("pg_featured_new_date_value(\$liveform->get_field_value(\$new_date_field_name))", $source);
	pg_assert_false(strpos($source, "(string) prepare_form_data_for_input(\$liveform->get_field_value(\$new_date_field_name), 'date')") !== false, 'the raw box is not written');
}

// A product that is only a choice of a select-type group has no row of its
// own: the product field names those groups instead of saying the product is
// in no group.
function test_featured_new_product_choice_groups()
{
	$items = array(
		array('type' => 'product group', 'id' => 1, 'name' => 'Root', 'parent_product_group_id' => 0, 'display_type' => 'browse', 'level' => 0),
		array('type' => 'product group', 'id' => 2, 'name' => 'Shirts', 'parent_product_group_id' => 1, 'display_type' => 'browse', 'level' => 1),
		array('type' => 'product group', 'id' => 3, 'name' => 'Tee <b>', 'parent_product_group_id' => 2, 'display_type' => 'select', 'level' => 2),
		array('type' => 'product group', 'id' => 4, 'name' => 'Polo', 'parent_product_group_id' => 2, 'display_type' => 'select', 'level' => 2),
		array('type' => 'product', 'id' => 3, 'name' => 'Mug', 'parent_product_group_id' => 2, 'level' => 2),
	);

	pg_assert_same(array('Tee <b>'), pg_featured_new_product_choice_groups($items, array('3')));
	pg_assert_same(array('Tee <b>', 'Polo'), pg_featured_new_product_choice_groups($items, array(4, 3, 3)));
	// A browse group and the root are not a choice group.
	pg_assert_same(array(), pg_featured_new_product_choice_groups($items, array(1, 2)));
	// A group not in the list (binned, or under a select group) is unknown.
	pg_assert_same(array(), pg_featured_new_product_choice_groups($items, array(99)));
	pg_assert_same(array(), pg_featured_new_product_choice_groups(array(), array(3)));
	pg_assert_same(array(), pg_featured_new_product_choice_groups($items, null));
}

// The product field's empty state asks which groups hold the product.
function test_featured_new_items_product_in_choice_group_message()
{
	$source = featured_new_items_source();
	pg_assert_contains('pg_featured_new_product_choice_groups($items, ', $source);
	pg_assert_contains("'This product is a choice of {var:1}. Feature that product group to show it.'", $source);
}
