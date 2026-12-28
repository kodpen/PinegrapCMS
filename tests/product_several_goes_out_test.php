<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what leaves the shop of a product with three options of a marked
 * attribute ("A product can have several of these") beside one of a plain
 * attribute: feeds, pack and pick sheets, an assistant's facts, marketplace
 * listings, the API and the Workspace's product changes. Attribute 1 is
 * Color, a plain one; 9, "Fits", is marked, and 91, 92 and 93 are the
 * machines a gasket fits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen_fill.php');

// The gasket's shop asked in a process of its own; null without SQLite.
function product_several_goes_out_test_shop($marked, $more = array())
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_several_goes_out_run.php') . ' '
		. escapeshellarg((string) json_encode($more + array('marked' => $marked, 'definitions' => array(), 'chosen' => array(), 'sent' => array()))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	pg_assert_true(is_array($seen), (string) $output);

	return !empty($seen['skipped']) ? null : $seen;
}

function test_product_several_goes_out_feed_and_papers()
{
	$seen = product_several_goes_out_test_shop(array(9));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('Red', 'A, B, C'), array_values($seen['feed'][7]), 'one value for each attribute, the options in the attribute\'s order');
	pg_assert_same('Fits', array_keys($seen['feed'][7])[1]);
	pg_assert_same(array('Color: Red', 'Fits: A, B, C'), $seen['pack'][7], 'the title once, no "nothing selected"');
	pg_assert_same(array('Color: Red'), $seen['pack'][8], 'a product with a plain attribute alone');
	pg_assert_same(array('Color: Red', 'Fits: A, B, C'), $seen['facts']);
}

// A feed names a value by the attribute's title: what makes the gasket a
// variant (Color: Red) stands however many other attributes are called Color.
function test_product_several_goes_out_feed_keeps_the_choice_beside_a_quality_of_its_title()
{
	$seen = product_several_goes_out_test_shop(array(9), array('shop' => array("UPDATE product_attributes SET label = 'Color' WHERE id = 9")));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('Color' => 'Red', 'Fits' => 'A, B, C'), $seen['feed'][7], 'the quality goes by its own name');

	$second = product_several_goes_out_test_shop(array(9, 8), array('shop' => array(
		"INSERT INTO product_attributes (id, name, label, several) VALUES (8, 'Fits also', 'Fits:', 1)",
		"INSERT INTO product_attribute_options (id, product_attribute_id, label, no_value, sort_order) VALUES (81, 8, 'D', 0, 1)",
		'INSERT INTO products_attributes_xref (product_id, attribute_id, option_id, sort_order) VALUES (7, 8, 81, 6)',
	)));
	pg_assert_same(3, count($second['feed'][7]), 'two qualities of one title: neither is lost');
	pg_assert_same('Red', $second['feed'][7]['Color']);
}

function test_product_several_goes_out_unmarked_as_before()
{
	$seen = product_several_goes_out_test_shop(array());

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('Fits: C', 'Fits: A', 'Color: Red', 'Fits: B'), $seen['pack'][7], 'a line for each row, in the rows\' order');
	pg_assert_same(array('B', 'Red'), array_values($seen['feed'][7]), 'the last of them');
}

// Two variant attributes of a marketplace: one of the marked attribute's name,
// one that knows its options by their words.
function product_several_goes_out_test_definitions()
{
	$definition = function ($id, $name, $values) {
		return array('attribute_id' => $id, 'name' => $name, 'is_variant' => '1', 'mandatory' => '0', 'values' => array_map(function ($value) {
			return array('id' => 'v-' . $value, 'value' => $value);
		}, $values));
	};

	return array($definition('301', 'Fits', array('A', 'B', 'C')), $definition('302', 'Machine', array('A', 'B', 'C')), $definition('303', 'color-code', array('Red', 'Blue')));
}

function test_product_several_goes_out_listing_sends_no_marked_attribute()
{
	$ids = function ($seen) {
		return array_map(function ($attribute) {
			return $attribute['id'] . '=' . $attribute['value_id'];
		}, $seen['listing']);
	};
	$definitions = array('definitions' => product_several_goes_out_test_definitions());
	$seen = product_several_goes_out_test_shop(array(9), $definitions);

	if ($seen === null) {
		return;
	}

	pg_assert_same(array('303=v-Red'), $ids($seen), 'neither by its name nor by one of its options');
	pg_assert_same(array('301=v-A', '303=v-Red'), $ids(product_several_goes_out_test_shop(array(9), $definitions + array('chosen' => array('301' => 'v-A')))), 'the answer given for the article stays');
	pg_assert_same(array('301=v-C', '302=v-C', '303=v-Red'), $ids(product_several_goes_out_test_shop(array(), $definitions)), 'unmarked, as before');
}

// Color holds its "No Thanks" option on this product: it has no color, so
// and a marketplace is not told that its color is called No Thanks.
function test_product_several_goes_out_no_thanks_is_no_value()
{
	$shop = array("UPDATE product_attribute_options SET no_value = 1, label = 'No Thanks' WHERE id = 10");
	$color = array('attribute_id' => '303', 'name' => 'color-code', 'is_variant' => '1', 'mandatory' => '1', 'custom_allowed' => '1', 'values' => array(array('id' => 'v-Red', 'value' => 'Red')));
	$optional = array('mandatory' => '0') + $color;
	$seen = product_several_goes_out_test_shop(array(9), array('shop' => $shop, 'definitions' => array($color)));

	if ($seen === null) {
		return;
	}

	pg_assert_same(null, $seen['listing'], 'a category that needs the color does not take the product');
	pg_assert_same(array(), product_several_goes_out_test_shop(array(9), array('shop' => $shop, 'definitions' => array($optional)))['listing'], 'one that does not is sent none');
	$chosen = product_several_goes_out_test_shop(array(9), array('shop' => $shop, 'definitions' => array($color), 'chosen' => array('303' => 'v-Red')))['listing'];
	pg_assert_same(array('v-Red'), array_column($chosen, 'value_id'), 'the answer chosen for the article goes');
}

function test_product_several_goes_out_lists_sent_by_api_and_workspace()
{
	$lists = array('sent' => array(
		'as_read' => array(array(9, 93), array(9, 91), array(1, 10), array(9, 92)),
		'again'   => array(array(9, 91), array(9, 91)),
		'plain'   => array(array(1, 10), array(1, 10)),
		'foreign' => array(array(9, 91), array(9, 10)),
		'none'    => array(),
	));
	$seen = product_several_goes_out_test_shop(array(9), $lists);

	if ($seen === null) {
		return;
	}

	$sent = $seen['sent'];
	pg_assert_same(array(array(9, 93), array(9, 91), array(1, 10), array(9, 92)), $sent['as_read']['api'], 'the rows a product is read with are taken back');
	pg_assert_same($sent['as_read']['api'], $sent['as_read']['workspace']);
	pg_assert_same('', $sent['as_read']['refused']);
	pg_assert_same('Fits: C, A, B · Color: Red', $sent['as_read']['shown'], 'a card names the attribute once, by its title');
	pg_assert_same(array(array(9, 91)), $sent['again']['api'], 'the same option twice is one');
	pg_assert_contains('attributes: Attribute 1 was sent twice', $sent['plain']['api']);
	pg_assert_same(null, $sent['plain']['workspace']);
	pg_assert_contains('Attribute 1 was sent twice', $sent['plain']['refused']);
	pg_assert_contains('Option 10 does not belong to attribute 9', $sent['foreign']['api']);
	pg_assert_contains('Option 10 does not belong to attribute 9', $sent['foreign']['refused']);
	pg_assert_same(array(), $sent['none']['api']);

	pg_assert_same(array('93', '91', '10', '92'), array_map('strval', $seen['written']));
	pg_assert_same('GET_LOCK DELETE INSERT INSERT INSERT INSERT RELEASE_LOCK', $seen['steps'], 'written under the lock');

	$plain = product_several_goes_out_test_shop(array(), $lists)['sent']['as_read'];
	pg_assert_contains('attributes: Attribute 9 was sent twice', $plain['api'], 'unmarked, a second option is refused');
	pg_assert_same(null, $plain['workspace']);

	$gone = product_several_goes_out_test_shop(array(9), array('mark_gone' => true));
	pg_assert_same(array('93', '10'), array_map('strval', $gone['written']), 'the mark taken off meanwhile leaves one option');
}

// Products 7 and 8 are both red in the variant set 5, a clash older than the
// hold: the change that adds a machine to product 7 is no choice of its set.
function test_product_several_goes_out_workspace_change_of_a_quality_beside_an_old_clash()
{
	$shop = array(
		'CREATE TABLE product_groups_attributes_xref (product_group_id INT, attribute_id INT)',
		"INSERT INTO product_groups (id, name, display_type) VALUES (5, 'Gaskets', 'select')",
		'INSERT INTO product_groups_attributes_xref VALUES (5, 1)',
		'INSERT INTO products_groups_xref VALUES (7, 5, 1), (8, 5, 2)',
		"INSERT INTO product_attribute_options (id, product_attribute_id, label, no_value, sort_order) VALUES (11, 1, 'Blue', 0, 2)",
	);
	$read = function ($color) {
		return array(array('attribute_id' => 1, 'option_id' => $color), array('attribute_id' => 9, 'option_id' => 91));
	};
	$ask = function ($color) use ($shop, $read) {
		$seen = product_several_goes_out_test_shop(array(9), array('shop' => $shop, 'record' => array('id' => 7, '__options' => $read($color)),
			'sent' => array('machine' => array(array(1, 10), array(9, 91), array(9, 92)))));

		return ($seen === null) ? null : $seen['sent']['machine']['refused'];
	};

	if ($ask(10) === null) {
		return;
	}

	pg_assert_same('', $ask(10), 'the color stays, as Edit Product and the API take it');
	pg_assert_same('does not fit set 5', $ask(11), 'a color changed to one the set has is refused');
}

function test_product_several_goes_out_workspace_object_of_options()
{
	pg_assert_same(array(array('attribute_id' => 1, 'option_id' => 10), array('attribute_id' => 9, 'option_id' => 91), array('attribute_id' => 9, 'option_id' => 92)),
		ws_pr_options_value(array('1' => 10, '9' => array(91, 92)), 20, array(9)));
	pg_assert_same(null, ws_pr_options_value(array('1' => array(10, 11)), 20, array(9)));

	$many = array_map(function ($option_id) {
		return array('attribute_id' => 9, 'option_id' => $option_id);
	}, range(1, PG_PRODUCT_OPTIONS_MOST));
	pg_assert_same($many, ws_pr_options_value($many, 20, array(9)), 'the limit of 20 counts attributes');
	pg_assert_same(null, ws_pr_options_value(array_merge($many, array(array('attribute_id' => 9, 'option_id' => 5000))), 20, array(9)));
}

// POST and PATCH /products declare as many rows as a product can be read with.
function test_product_several_goes_out_api_schema_takes_every_row()
{
	$seen = 0;

	foreach (api_schema() as $endpoint) {
		if (in_array($endpoint['id'], array('products.create', 'products.update'), true)) {
			$seen++;
			$params = array_column($endpoint['params'], null, 'name');
			pg_assert_same(PG_PRODUCT_OPTIONS_MOST, $params['attributes']['max_items'], $endpoint['id']);
		}
	}

	pg_assert_same(2, $seen);
}

// An assistant reads and fills the ticks of a marked attribute as one list.
function test_product_several_goes_out_screen_fill_knows_the_ticks()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_fill.js');

	pg_assert_contains('[data-pg-date-selects], [data-pg-several], #pg_pb_attributes', $script, 'the card is a field');
	pg_assert_contains('return "several_options:" + el.getAttribute("data-pg-several");', $script);

	$look = ws_ai_fill_look_clean(json_encode(array('look' => 'abcdef12-1', 'screen' => 'edit_product.php', 'title' => 'Edit Product', 'fields' => array(
		array('key' => 'several_options:9', 'label' => 'Fits', 'type' => 'multi', 'choices' => array(array('91', 'A'), array('92', 'B'), array('93', 'C')), 'now' => 'A; C'),
	))));
	pg_assert_contains('several_options:9 | multi | Fits | choices: "91" = A; "92" = B; "93" = C | now: A; C', ws_ai_fill_look_text($look));
	pg_assert_same(array('several_options:9' => array('A', 'B', 'C')), ws_ai_fill_check($look, array('several_options:9' => array('A', 'B', 'C')))['fields']);
}
