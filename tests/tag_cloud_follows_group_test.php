<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the tag cloud of a search results page that also searches the
 * shop holds what the page's product group covers: a variant set, a group
 * that is gone and no group; and that a product enters and leaves it with its
 * own save (includes/fn/tag_cloud_products.php), as a build of the whole page
 * would leave it, from every door that writes a product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');

function tag_cloud_follows_group_test_run()
{
	static $out = null;

	if ($out === null) {
		$out = pg_test_php_run("require \$pg_dir . '/../tests/helpers/tag_cloud_follow_run.php';");
	}

	if (isset($out['error'])) {
		pg_assert_same('', $out['error'], 'the shop runs');
	}

	return (($out === null) || isset($out['skipped']) || isset($out['error'])) ? null : $out;
}

function test_tag_cloud_page_holds_what_its_group_covers()
{
	if (!($out = tag_cloud_follows_group_test_run())) {
		return;
	}

	$over = $out['page_over'];

	pg_assert_same(array('100 product 4', '100 product 5', '100 product 6', '100 product_group 4'), $over['set']['members'], 'a variant set gives what it holds');
	pg_assert_same(array('product 4 shared', 'product 4 w4', 'product 5 shared', 'product 5 w5', 'product 6 shared', 'product 6 w6', 'product_group 4 set word'), $over['set']['keywords'], 'and its words');
	pg_assert_same(array('keywords' => array(), 'members' => array()), $over['gone'], 'a group that is gone gives nothing');
	pg_assert_same(array('keywords' => array(), 'members' => array()), $over['gone_with_groups'], 'nor what is still stored under it');
	pg_assert_same(array('100 product 1', '100 product 2', '100 product 5'), $over['shoes']['members'], 'a browse group and those under it');
	pg_assert_same(array('100 product 1', '100 product 2', '100 product 3', '100 product 5', '100 product_group 4'), $over['top']['members'], 'the top group');
	pg_assert_same($over['top'], $over['all'], 'no group chosen is the whole shop');

	foreach ($out['followed_over'] as $name => $same) {
		pg_assert_same(true, $same, 'the products\' own saves give the same: ' . $name);
	}
}

function test_tag_cloud_widget_holds_what_its_group_covers()
{
	if (!($out = tag_cloud_follows_group_test_run())) {
		return;
	}

	pg_assert_same(array('set word', 'shared', 'w4', 'w5', 'w6'), $out['widget_over']['set'], 'a variant set');
	pg_assert_same(array(), $out['widget_over']['gone_with_groups'], 'a group that is gone');
	pg_assert_same(array('shared', 'w1', 'w2', 'w5'), $out['widget_over']['shoes'], 'a browse group');
}

function test_tag_cloud_follows_a_product()
{
	if (!($out = tag_cloud_follows_group_test_run())) {
		return;
	}

	pg_assert_same(array('pages' => array(100, 200), 'words' => array('shared', 'w8')), $out['put_in'], 'put into a covered group');
	pg_assert_same($out['put_in'], $out['in_two'], 'in two covered groups it is a member once');
	pg_assert_same(array('pages' => array(100), 'words' => array('shared', 'w8')), $out['out_of_one'], 'taken out of one, it stays where the other is covered');
	pg_assert_same(array('pages' => array(100), 'words' => array()), $out['switched_off'], 'off sale it offers no words');
	pg_assert_same(array('pages' => array(100), 'words' => array('10', 'new')), $out['switched_on'], 'on sale again, with the words it has now');
	pg_assert_same(array('pages' => array(), 'words' => array()), $out['out_of_all'], 'taken out of all');
	pg_assert_same(array('pages' => array(), 'words' => array()), $out['deleted'], 'deleted');
	pg_assert_same(array('pages' => array(), 'words' => array()), $out['ring'], 'a group stored under itself');
	pg_assert_same($out['whole_built'], $out['whole'], 'all of it as a build of the pages gives it');
}

function test_tag_cloud_of_a_page_whose_group_went_empties()
{
	if (!($out = tag_cloud_follows_group_test_run())) {
		return;
	}

	pg_assert_same(0, $out['group_gone']['of_page'], 'its rows go with the next save of a product');
	pg_assert_same(array(200), $out['group_gone']['other_page'], 'another page keeps its own');
	pg_assert_same(array('shared', 'w1'), $out['group_gone']['words'], 'with the words');
	pg_assert_same(array(), $out['group_gone']['gone_words'], 'those only that page listed go');
}

function test_tag_cloud_follows_as_a_build_would_leave_it()
{
	if (!($out = tag_cloud_follows_group_test_run())) {
		return;
	}

	pg_assert_same(null, $out['first_difference'], 'an edit left other rows than a build');
	pg_assert_same(250, $out['edits'], 'every edit was compared');
}

function test_tag_cloud_follow_costs_the_same_in_any_shop()
{
	if (!($out = tag_cloud_follows_group_test_run())) {
		return;
	}

	pg_assert_same(1, $out['no_page']['statements'], 'a shop without such a page is one read');
	pg_assert_same(array('keywords' => array(), 'members' => array()), $out['no_page']['rows'], 'that writes nothing');
	pg_assert_same(0, $out['no_product'], 'no product, no read');
	pg_assert_same(true, $out['unchanged']['same'], 'an unchanged product writes nothing');
	pg_assert_true($out['unchanged']['statements'] <= 8, 'it takes ' . $out['unchanged']['statements'] . ' reads');
	pg_assert_same(array('members' => 1800, 'words' => 1200, 'as_built' => true), array_intersect_key($out['many'], array('members' => 1, 'words' => 1, 'as_built' => 1)), '600 products in one call');
	pg_assert_true($out['many']['statements'] <= 30, '600 products take ' . $out['many']['statements'] . ' statements');
}

// A set just made comes in alone: no page is built for it.
function test_tag_cloud_holds_a_new_variant_set()
{
	if (!($out = tag_cloud_follows_group_test_run())) {
		return;
	}

	pg_assert_same(array('new set', 'two'), $out['new_set']['words'], 'its own keywords');
	pg_assert_same(array(100, 200, 500), $out['new_set']['pages'], 'on each page that lists it');
	pg_assert_same(0, $out['new_set']['browse'], 'a browse group has no words of its own');
	pg_assert_same(true, $out['new_set']['as_built'], 'as a build of the pages gives it');
	pg_assert_true($out['new_set']['statements'] <= 13, 'both calls take ' . $out['new_set']['statements'] . ' statements');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function pg_catalog_variant_set_create(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'pg_tag_cloud_follow_set($group_id);') > strpos($body, 'pg_pb_create_group('), 'the maker of a set calls it');
	pg_assert_false(strpos($body, 'pg_catalog_group_clouds('), 'and builds no page');
}

function test_tag_cloud_product_words()
{
	pg_assert_same(array('a', 'A', 'b c'), pg_tag_cloud_product_words(' a,A , ,b c,a'), 'trimmed, once, letter case kept');
	pg_assert_same(array('10', 'x'), pg_tag_cloud_product_words('10,10.0,x'), 'as the build counts them');
	pg_assert_same(array(), pg_tag_cloud_product_words(null), 'none');
	pg_assert_same(array(str_repeat('ş', 100)), pg_tag_cloud_product_words(str_repeat('ş', 101) . ',' . str_repeat('ş', 102)), 'cut to the column, then once');
}

// Whoever writes a product's groups, keywords or status lets the clouds
// follow, and after the write.
function test_tag_cloud_is_followed_from_every_door()
{
	$doors = array(
		'product_builder.php' => 3,
		'update_product_group_status.php' => 1,
		'import_products.php' => 1,
		'edit_products.php' => 1,
		'duplicate_product.php' => 1,
		'duplicate_products.php' => 1,
		'includes/explorer/handle_products_bulk.php' => 1,
		'includes/explorer/handle_catalog.php' => 4,
		'includes/api/resources/products.php' => 2,
		'includes/api/resources/product_groups.php' => 1,
		'includes/workspace/changes.php' => 2,
		'includes/panel/commerce.php' => 1,
		'includes/import/write_product.php' => 1,
		'includes/fn/product_shown_in.php' => 1,
		'includes/fn/designer.php' => 1,
	);

	foreach ($doors as $file => $calls) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($calls, substr_count($source, 'pg_tag_cloud_follow_products('), $file);
		pg_assert_contains("/includes/fn/tag_cloud_products.php');", $source, $file . ' loads it');
	}

	$builder = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	foreach (array('pg_pb_create_product', 'pg_pb_update_product') as $function) {
		if (($start = strpos($builder, 'function ' . $function . '(')) === false) {
			pg_assert_same('', $function, 'the function is there');
			continue;
		}

		$body = substr($builder, $start, strpos($builder, "\n}\n", $start) - $start);
		pg_assert_true(strpos($body, "pg_pb_insert_row('products_groups_xref'") < strpos($body, 'pg_tag_cloud_follow_products('), $function . ': after the groups');
	}
}
