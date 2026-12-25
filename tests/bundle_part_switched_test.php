<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product a bundle holds that a save would turn into something a
 * bundle cannot sell (pg_bundle_part_switch_problem(),
 * pg_bundle_part_switch_text()): the rule and its sentences are
 * pg_bundle_component_problem()'s, asked about what the save turns on alone;
 * the product screen, the products list's quick edit and the products sheet
 * ask before anything is written.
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

function test_bundle_part_switch_is_refused_with_the_rule_s_sentence()
{
	$stored = array('selection_type' => 'checkbox', 'gift_card' => '0', 'recurring' => null, 'grant_private_access' => null);

	pg_assert_same('A gift card cannot be part of a bundle.', pg_bundle_part_switch_problem($stored, array('gift_card' => '1')), 'gift card');
	// A yearly service plan: the period is a column of its own and changes nothing.
	pg_assert_same('A recurring product cannot be part of a bundle.', pg_bundle_part_switch_problem($stored, array('recurring' => 1, 'payment_period' => 'Yearly')), 'recurring');
	pg_assert_same('A donation cannot be part of a bundle.', pg_bundle_part_switch_problem($stored, array('selection_type' => 'donation')), 'donation');
	pg_assert_same('A product that grants private access cannot be part of a bundle.', pg_bundle_part_switch_problem($stored, array('grant_private_access' => '1')), 'private access');
}

function test_bundle_part_switch_leaves_every_other_save()
{
	$stored = array('selection_type' => 'checkbox', 'gift_card' => '0', 'recurring' => null, 'grant_private_access' => '0');

	pg_assert_same('', pg_bundle_part_switch_problem($stored, array()), 'nothing changed');
	pg_assert_same('', pg_bundle_part_switch_problem($stored, array('selection_type' => 'quantity', 'gift_card' => '', 'recurring' => 0)), 'switches off');
	pg_assert_same('', pg_bundle_part_switch_problem($stored, array('membership_renewal' => '30', 'email_page' => '5', 'gives_tickets' => '1')), 'what it began to give is told, not refused');

	// Switched before the check: its other values can still be saved, and it
	// can be switched back.
	$switched = array('selection_type' => 'checkbox', 'gift_card' => '1', 'recurring' => '0');
	pg_assert_same('', pg_bundle_part_switch_problem($switched, array('gift_card' => '1', 'price' => '1995')), 'already a gift card');
	pg_assert_same('', pg_bundle_part_switch_problem($switched, array('gift_card' => 0)), 'switched back');
	pg_assert_same('A recurring product cannot be part of a bundle.', pg_bundle_part_switch_problem($switched, array('gift_card' => '1', 'recurring' => '1')), 'a second switch');
}

function test_bundle_part_switch_names_three_bundles_and_counts_the_others()
{
	$bundles = array();

	foreach (array('Geschenkkorb', 'Büro & Co', 'Starterpaket', 'Jahrespaket', 'Teamset') as $number => $name) {
		$bundles[] = array('id' => $number + 1, 'name' => 'B' . ($number + 1), 'short_description' => $name);
	}

	pg_assert_same(
		'A gift card cannot be part of a bundle. This product is part of: Geschenkkorb (B1). Take it out of the bundle before saving.',
		pg_bundle_part_switch_text('A gift card cannot be part of a bundle.', array_slice($bundles, 0, 1)), 'one bundle, plain text');
	pg_assert_same(
		'A gift card cannot be part of a bundle. This product is part of: Geschenkkorb (B1), Büro & Co (B2), Starterpaket (B3). Take it out of the bundle before saving.',
		pg_bundle_part_switch_text('A gift card cannot be part of a bundle.', array_slice($bundles, 0, 3)), 'three bundles');
	pg_assert_same(
		'A gift card cannot be part of a bundle. This product is part of: Geschenkkorb (B1), Büro & Co (B2), Starterpaket (B3) and 2 more. Take it out of the bundle before saving.',
		pg_bundle_part_switch_text('A gift card cannot be part of a bundle.', $bundles), 'five bundles');
	pg_assert_same('', pg_bundle_part_switch_text('', $bundles), 'no problem, no text');
}

// The notices that list five names stay as they are.
function test_bundle_names_cut_keeps_its_own_limit()
{
	$names = array('A', 'B', 'C', 'D', 'E', 'F');

	pg_assert_same('A, B, C, D, E and 1 more', pg_bundle_names_cut($names), 'five');
	pg_assert_same('A, B, C and 3 more', pg_bundle_names_cut($names, null, 3), 'three');
}

function test_product_screen_asks_before_the_bundle_card()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$start = strpos($source, 'function pg_pb_bundle_post_problem($product_id)');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$asked = strpos($body, 'pg_bundle_part_refusal($product_id, array(');

	pg_assert_true($asked !== false, 'the product screen asks');
	pg_assert_true($asked < strpos($body, 'pg_pb_bundle_posted($product_id)'), 'also while the Bundle card is not posted');

	foreach (array('gift_card', 'recurring', 'grant_private_access', 'selection_type') as $field) {
		pg_assert_contains("'" . $field . "'", $body, $field);
	}
}

function test_quick_edit_asks_before_the_write()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$body = substr($source, strpos($source, 'function pg_pb_quick_update('));
	$asked = strpos($body, 'pg_bundle_part_refusal($product_id, $change)');

	pg_assert_true($asked !== false, 'the quick edit asks');
	pg_assert_true($asked < strpos($body, "pg_pb_update_row('products', \$change"), 'before the write');
}

function test_products_sheet_leaves_the_row_out_with_its_line()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');
	$asked = strpos($source, 'pg_bundle_part_refusal($product_id, pg_bundle_part_row_switches($row, $column_names))');

	pg_assert_true($asked !== false, 'the sheet asks');
	pg_assert_contains('$rows_left_alone[] = array($row_number, $row[$name_key] . \': \' . $bundle_part_refusal);', $source, 'the line is named');
	pg_assert_true($asked < strpos($source, '"UPDATE products'), 'before the write');
}

function test_products_sheet_row_gives_its_filled_switch_cells()
{
	$columns = array('name', 'gift_card', 'recurring', 'selection_type', 'price');

	pg_assert_same(array('gift_card' => '1'), pg_bundle_part_row_switches(array('543', 1, '', ' ', '10'), $columns), 'an empty cell keeps what is stored');
	pg_assert_same(array('recurring' => '0', 'selection_type' => 'donation'), pg_bundle_part_row_switches(array('543', '', 0, 'Donation'), $columns), 'the column stores the word in small letters');
	pg_assert_same(array(), pg_bundle_part_row_switches(array('543'), array('name', 'gift_card')), 'a short row');
}

// A price or stock edit never asks: neither column is one the rule reads,
// also for a product switched before.
function test_bundle_part_switch_ignores_price_and_stock()
{
	foreach (array('0', '1') as $gift_card) {
		$stored = array('gift_card' => $gift_card, 'price' => '1995', 'inventory_quantity' => '3');

		pg_assert_same('', pg_bundle_part_switch_problem($stored, array('price' => 2495)), 'price, gift card ' . $gift_card);
		pg_assert_same('', pg_bundle_part_switch_problem($stored, array('inventory_quantity' => 7, 'out_of_stock' => '0')), 'stock, gift card ' . $gift_card);
	}
}
