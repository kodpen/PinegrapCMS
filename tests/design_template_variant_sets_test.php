<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a variant set in a shop list that opens no groups: the part of a
 * page the sets take, and the lists of the ready designs that show them.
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

// The sets stand first, and the products fill what they leave.
function test_variant_sets_page_parts()
{
	$parts = function ($sets, $from, $limit) {
		return array_values(_pg_catalog_sets_page($sets, $from, $limit));
	};

	pg_assert_same(array(1, 3, 0), $parts(1, 0, 4), 'a strip of four: the set and three products');
	pg_assert_same(array(4, 0, 0), $parts(6, 0, 4), 'sets alone fill it');
	pg_assert_same(array(2, 2, 0), $parts(6, 4, 4), 'the second page: the last two sets, then products');
	pg_assert_same(array(0, 4, 2), $parts(6, 8, 4), 'the third page goes on where the products stopped');
	pg_assert_same(array(0, 4, 3), $parts(0, 3, 4), 'no set: the products as they are');
	pg_assert_same(array(0, 0, 0), $parts(2, 2, 0), 'nothing left under the limit');
}

// A set of donations beside the donation cards says its suggested amounts; a
// list that opens its groups leaves donations out of every range.
function test_variant_sets_donation_range()
{
	$row  = function ($group, $product, $type) {
		return array('gid' => (string) $group, 'pid' => (string) $product, 'selection_type' => $type);
	};
	$rows = array($row(1, 11, 'donation'), $row(1, 12, 'donation'), $row(2, 21, 'checkbox'), $row(2, 22, 'donation'));
	$pids = function ($sets_only) use ($rows) {
		return array_column(_pg_catalog_range_rows($rows, $sets_only), 'pid');
	};

	pg_assert_same(array('21'), $pids(false), 'donations are left out of a range');
	pg_assert_same(array('11', '12', '21'), $pids(true), 'donations alone keep theirs, beside a price they do not');
	pg_assert_same(array(), _pg_catalog_range_rows(array(), true), 'no product');

	pg_assert_contains("selection_type != 'donation'", pg_catalog_card_products_sql(array(1 => array(1))), 'the other lists do not read donations');
	$sql = pg_catalog_card_products_sql(array(1 => array(1)), '', true);
	pg_assert_same(false, strpos($sql, "!= 'donation'"), 'a list of sets reads them');
	pg_assert_contains('AS selection_type', $sql, 'with their type');
}

// Only the new choice reads sets; 'none' stays a list of products.
function test_variant_sets_list_source()
{
	$list = pg_test_function_source('_render_system_widget_catalog_listing');

	pg_assert_contains("\$_pg_sets_only = (\$group_navigation === 'variant_sets');", $list);
	pg_assert_contains("if (\$_pg_sets_only) \$_pg_open_groups = \"product_groups.display_type = 'select'\"", $list);
	pg_assert_contains('$_pg_set_count = $_pg_sets_only ? count($children) : 0;', $list);

	$designer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("['none','variant_sets','drill_down','page']", $designer, 'the setting keeps the value');
	pg_assert_contains("_sdT('None (products only)')", $designer);
	pg_assert_contains("_sdT('None (products and variant sets)')", $designer);
}

// The lists left with products alone though they hold more than one: each row
// is tied to one product (a pin of the picture, a level of the seat plan,
// the price of one plan beside its words).
function _test_variant_sets_products_only()
{
	return array(
		'pinegrap-store'   => array('home_look_pins', 'home_look'),
		'pinegrap-coworking' => array('day_pass_from', 'resident_from'),
		'pinegrap-zoo'     => array('adopt_price_friend', 'adopt_price_keeper', 'adopt_price_guardian'),
		'pinegrap-theatre' => array('home_seats', 'production_seats', 'visit_seats'),
	);
}

function test_variant_sets_in_every_ready_design()
{
	$left = _test_variant_sets_products_only();
	$shown = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$name = basename($file, '.php');
		$design = pg_design_template($name);

		foreach (isset($design['widgets']) ? $design['widgets'] : array() as $key => $widget) {
			$config = isset($widget['config']) ? $widget['config'] : array();
			$navigation = isset($config['group_navigation']) ? $config['group_navigation'] : '';

			if (!isset($config['regionType']) || $config['regionType'] !== 'catalog_listing' || !in_array($navigation, array('none', 'variant_sets'), true)) {
				continue;
			}

			$one = isset($config['max_results']) && ((int) $config['max_results'] === 1);
			$tied = isset($left[$name]) && in_array($key, $left[$name], true);

			pg_assert_same(($one || $tied) ? 'none' : 'variant_sets', $navigation, "$name: $key");

			if ($navigation === 'none') {
				continue;
			}

			$shown++;
			$tree = json_encode($widget['tree']);
			pg_assert_true((int) $config['product_group_id'] > 0 || strpos($config['product_group_id'], '{{product_group:') === 0, "$name: $key is a list of one group");

			// A set's card has no Add to Cart, so its name leads to where a
			// variant is picked; a list of bare names links none of them.
			if ($name . ':' . $key !== 'pinegrap-bikeshop:home_parts') {
				pg_assert_contains('"href":"__detail_url"', $tree, "$name: $key opens the set");
			}
		}
	}

	pg_assert_true($shown > 60, "$shown lists show the sets");
}
