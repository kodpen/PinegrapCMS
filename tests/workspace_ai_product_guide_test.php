<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the assistants are told of a product change
 * (ws_ai_changes_guide(), ws_pr_guide()): the shape of every field kind that
 * is not plain text, the panel's names of the two name fields, where a
 * picture comes from; that a person who may not change products is told none
 * of it; that Claude's text and the Site API's say the same; and the bulk
 * card's sample, which shows both names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_reach.php');

// The guide over the catalogue as read from source, for a person who may
// change the kinds named in $may.
function pg_test_product_guide($may)
{
	if (!function_exists('pg_test_product_guide_built')) {
		$source = pg_test_function_source('ws_ai_changes_guide');
		$source = str_replace('function ws_ai_changes_guide(', 'function pg_test_product_guide_built(', $source);
		$source = str_replace('ws_change_types()', "\$asker['types']", $source);
		$source = preg_replace('/!ws_change_allowed\(\$asker, \$key, .*\)\) \{/', "!in_array(\$key, \$asker['may'], true)) {", $source);
		$source = str_replace('ws_ai_variant_attributes_guide()', "'The shop has attributes'", $source);
		eval($source);
	}

	$types = pg_test_ws_change_types();
	$types += ws_assist_rn_kinds($types);

	return pg_test_product_guide_built(array('may' => $may, 'types' => $types), 0);
}

// The line of one kind.
function pg_test_product_guide_line($guide, $kind)
{
	return preg_match('/^- ' . $kind . ' \(.*$/m', $guide, $match) ? $match[0] : '';
}

// A product kind's field of a kind the guide has no words for fails here:
// only plain text needs none.
function test_product_guide_describes_every_field_kind()
{
	$types = pg_test_ws_change_types();
	$guide = pg_test_product_guide(array('product', 'stock', 'product_group', 'variant_set'));
	$plain = array('text', 'long');
	$seen = array();

	foreach (array('product', 'stock', 'product_group', 'variant_set') as $kind) {
		$line = pg_test_product_guide_line($guide, $kind);

		pg_assert_true($line !== '', $kind . ' has a line');

		foreach ($types[$kind]['fields'] + ($types[$kind]['create'] ?? array()) as $key => $field) {
			$name = ws_change_field_called($kind, $key);
			$seen[$field[0]] = true;

			if (!in_array($field[0], $plain, true)) {
				pg_assert_true(preg_match('/(?:: |, |takes )' . preg_quote($name, '/') . ' \([^)]/', $line) === 1, $kind . '.' . $name . ' (' . $field[0] . ') has words');
			}
		}
	}

	foreach (array('images', 'options', 'market_prices', 'address', 'money') as $kind) {
		pg_assert_true(isset($seen[$kind]), $kind . ' is a product\'s field');
	}
}

// The shapes the guide names are shapes the readers take.
function test_product_guide_shapes_are_taken()
{
	$fields = pg_test_ws_change_types()['product']['fields'];
	$line = pg_test_product_guide_line(pg_test_product_guide(array('product')), 'product');

	pg_assert_contains('images (a JSON list of file names, the main picture first, at most ' . $fields['images'][1][0] . ': the whole list, [] for none)', $line);
	pg_assert_same(array('a.jpg', 'b.png'), ws_pr_images_value(json_decode('["a.jpg", "b.png"]', true), $fields['images'][1]));
	pg_assert_same(array(), ws_pr_images_value(json_decode('[]', true), $fields['images'][1]), 'none');

	pg_assert_contains('options (a JSON list of {attribute_id, option_id}, one per attribute', $line);
	pg_assert_same(array(array('attribute_id' => 2, 'option_id' => 9)), ws_pr_options_value(json_decode('[{"attribute_id": 2, "option_id": 9}]', true), $fields['options'][1]));

	pg_assert_contains('market_prices (a JSON object of market id => minor units', $line);
	pg_assert_same(array(3 => 1250, 4 => null), ws_pr_prices_value(json_decode('{"3": 1250, "4": null}', true), $fields['market_prices'][1]));

	pg_assert_contains('address (the last part of its page\'s address', $line);
	pg_assert_contains('0 takes it off', $line, 'the compare-at price');
	pg_assert_same(null, pg_compare_at_price_value(0), 'as it is stored');
}

// A new product takes every one of them; filed into a variant set it needs
// its options.
function test_product_guide_says_what_a_new_product_needs()
{
	$fields = pg_test_ws_change_types()['product']['fields'];
	$text = ws_pr_guide('product', $fields);

	pg_assert_false(strpos($text, 'already made') !== false, 'nothing waits until it is made');
	pg_assert_contains('A new product filed into a variant set with group_ids needs options: one option of each attribute the set varies on', $text);
	pg_assert_contains('compare_at_price', $text);
	pg_assert_contains('option ids are the shop\'s attributes', ws_pr_guide('product_new', $fields), 'a job\'s new product is told where the ids are');

	unset($fields['compare_at_price'], $fields['market_prices']);
	pg_assert_false(strpos(ws_pr_guide('product', $fields), 'compare_at_price') !== false, 'a site without the column is not told of it');
}

function test_product_guide_names_the_two_name_fields()
{
	$types = pg_test_ws_change_types();

	pg_assert_same("lang('Product ID / SKU')", $types['product']['fields']['name'][2]->code, 'the field\'s label');
	pg_assert_same("lang('Product Name')", $types['product']['fields']['short_description'][2]->code);

	$guide = pg_test_product_guide(array('product', 'product_new'));

	foreach (array('product', 'product_new') as $kind) {
		$line = pg_test_product_guide_line($guide, $kind);

		pg_assert_contains('name is the Product ID / SKU', $line, $kind);
		pg_assert_contains('product_name is the Product Name, which customers see', $line, $kind);
	}

	pg_assert_same(1, substr_count($guide, 'Asked to rename a product, change name and product_name both where both hold the old name'), 'renaming, once');

	$bulk = pg_test_function_source('ws_bulk_guide');

	pg_assert_contains('name (its Product ID / SKU, unique)', $bulk, 'the bulk guide');
	pg_assert_contains('product_name (its Product Name, which customers see)', $bulk);
}

function test_product_guide_on_pictures()
{
	$text = ws_pr_guide('product', pg_test_ws_change_types()['product']['fields']);

	pg_assert_contains('files already on the site', $text);
	pg_assert_contains('Artifact Canvas drawing once it is saved into Files', $text);
	pg_assert_contains('nothing is fetched from another site', $text);
	pg_assert_contains('offer the choice in your answer (no pictures, files already on the site, or placeholders, which only a row of propose_bulk_change takes, one row for one product too) and add none on your own', $text);
	pg_assert_true(strlen($text) < 1400, 'short (' . strlen($text) . ')');
	pg_assert_same($text, ws_pr_guide('product', pg_test_ws_change_types()['product']['fields']), 'the same each time');

	// A drawing of the person's own talk is taken by the check, beside the
	// picker's files; a canvas is saved by a file create.
	pg_assert_contains('ws_talk_picture_named(', pg_test_function_source('ws_pr_check'));
	pg_assert_true(isset(pg_test_ws_change_types()['file']['create']['canvas']));
}

// Somebody without the right to change products is told nothing of them.
function test_product_guide_only_for_who_may_change_products()
{
	$guide = pg_test_product_guide(array('contact'));

	pg_assert_contains('- contact (', $guide);

	foreach (array('Product ID / SKU', 'product_name', 'images', 'rename a product', 'files already on the site') as $words) {
		pg_assert_false(strpos($guide, $words) !== false, 'no "' . $words . '"');
	}
}

// Claude reads the same of a product: every field, both names, the pictures.
function test_product_guide_claude_and_api_say_the_same()
{
	$claude = preg_replace('/\s+/', ' ', ws_claude_routine_text('https://example.test/integration.php', ''));
	$start = strpos($claude, 'product (update, create, delete): name');
	$claude = substr($claude, $start, strpos($claude, ' stock (update):') - $start);
	$api = ws_api_changes_param('The person')['description'];
	$start = strpos($api, ' product: name, title');
	$more = strpos($api, ' A product, a new one too, also takes barcode');
	pg_assert_true($more !== false, 'the parts of a product have a sentence of their own');
	$api = substr($api, $start, strpos($api, ' stock: quantity') - $start) . substr($api, (int) $more, strpos($api, ' Each create of the list') - (int) $more);

	foreach (array('Claude' => $claude, 'the API' => $api) as $who => $text) {
		foreach (array_keys(pg_test_ws_change_types()['product']['fields']) as $key) {
			$name = ws_change_field_called('product', $key);

			if (!preg_match('/^custom_field_[23]$/', $name)) {
				pg_assert_true(preg_match('/\b' . $name . '\b/', $text) === 1, $who . ' names ' . $name);
			}
		}

		pg_assert_contains('name is the Product ID / SKU', $text, $who);
		pg_assert_contains('the Product Name, which customers see', $text, $who);
	}

	pg_assert_contains('offer the choice in your answer (no pictures, or files already on the site) and add none on your own', $claude);
}

// The sample shows which name is which.
function test_product_guide_bulk_sample_shows_both_names()
{
	pg_assert_same(
		array('label' => 'Product Name: Ivory silk scarf', 'from' => '', 'to' => 'Product ID / SKU: SCARF-01 · 120.00'),
		ws_bulk_create_sample_row(array('name' => 'SCARF-01', 'short_description' => ' Ivory silk scarf '), '120.00')
	);
	pg_assert_same('Product ID / SKU: SCARF-01', ws_bulk_create_sample_row(array('name' => 'SCARF-01', 'short_description' => 'Scarf'), '')['to'], 'no price');
	pg_assert_same(
		array('label' => 'Product ID / SKU: SCARF-01', 'from' => '', 'to' => '120.00'),
		ws_bulk_create_sample_row(array('name' => 'SCARF-01'), '120.00'),
		'no Product Name'
	);
}

// A row's pictures reach the single create's check and writer.
function test_product_guide_bulk_row_takes_pictures()
{
	$types = pg_test_ws_change_types();
	$checked = ws_bulk_create_rows('product', array(array('name' => 'SCARF-01', 'images' => array('scarf.jpg'))), $types['product']);

	pg_assert_same(array('scarf.jpg'), $checked['rows'][0]['images'] ?? null);
	pg_assert_contains("ws_change_write(\$viewer, \$type, 'create', null, \$values, true)", pg_test_function_source('ws_bulk_create_row'));
	pg_assert_contains("ws_pr_write(array('id' => \$id), array_filter(", pg_test_function_source('ws_change_write_product'));
}
