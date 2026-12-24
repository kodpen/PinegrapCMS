<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Taxable box of a gift card product
 * (includes/fn/gift_card_product_tax.php): what a new product starts with,
 * the product screen's switch run in node, which writers can make a gift
 * card product, and the Site health hint. No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/health_gauge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_product_tax.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_product_tax.php');
}

function test_gift_card_product_tax_new_product()
{
	pg_assert_same(true, pg_new_product_taxable(true, false), 'an ordinary product of a shop that charges tax');
	pg_assert_same(false, pg_new_product_taxable(true, true), 'a gift card');
	pg_assert_same(false, pg_new_product_taxable(false, false), 'a shop that charges no tax');
	pg_assert_same(false, pg_new_product_taxable(false, true));
}

// Add Product's box asks the rule, and the sentence stands with the box.
function test_gift_card_product_tax_form()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	pg_assert_contains("'taxable'   => pg_new_product_taxable(", $source);
	pg_assert_contains('Tax is taken when the card is spent. Tick this only if the card buys goods of one known rate', $source);
}

// The product screen's switch, run as product_builder.js holds it.
function pg_test_gift_card_tax_steps($creating, $taxed, $steps)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');
	$start = strpos($source, 'function pgGiftCardTax(');
	$end = ($start === false) ? false : strpos($source, "\n    }\n", $start);

	pg_assert_true($end !== false, 'the switch is one function');

	if ($end === false) {
		return null;
	}

	$script = substr($source, $start, $end - $start + 6)
		. "\nvar tax = pgGiftCardTax(" . json_encode($creating) . "); var on = false;"
		. "\nvar box = " . json_encode($taxed) . "; var out = [];"
		. "\n" . json_encode($steps) . ".forEach(function (step) {"
		. " if (step[0] === 'card') { on = step[1]; box = tax.card(on, box); } else { box = step[1]; tax.chosen(on); }"
		. " out.push(box); });"
		. "\nconsole.log(JSON.stringify(out));";

	$file = tempnam(sys_get_temp_dir(), 'pgtax');
	file_put_contents($file, $script);
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same(0, $status, implode("\n", $out));

	return json_decode(implode('', $out), true);
}

function test_gift_card_product_tax_switch()
{
	$version = array();
	$status = 1;
	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return;
	}

	$on = array('card', true);
	$off = array('card', false);
	$tick = array('tax', true);
	$untick = array('tax', false);

	pg_assert_same(array(false), pg_test_gift_card_tax_steps(true, true, array($on)), 'the box unticks itself');
	pg_assert_same(array(false, true), pg_test_gift_card_tax_steps(true, true, array($on, $off)), 'the switch turned back: the tick it took returns');
	pg_assert_same(array(false, true, true), pg_test_gift_card_tax_steps(true, true, array($on, $tick, $off)), 'a tick made on purpose stays');
	pg_assert_same(array(false, true, true, true), pg_test_gift_card_tax_steps(true, true, array($on, $tick, $off, $on)), 'and is not taken a second time');
	pg_assert_same(array(false, true, false, false), pg_test_gift_card_tax_steps(true, true, array($on, $tick, $untick, $off)), 'nor given back once taken off by hand');
	pg_assert_same(array(false, false, false), pg_test_gift_card_tax_steps(true, true, array($untick, $on, $off)), 'a box unticked before the card stays off');
	pg_assert_same(array(true, false), pg_test_gift_card_tax_steps(true, false, array($tick, $on)), 'a tick made before the product was a card is no choice about a card');
	pg_assert_same(array(true, true), pg_test_gift_card_tax_steps(false, true, array($on, $off)), 'a saved product keeps its box');
	pg_assert_same(array(false, false), pg_test_gift_card_tax_steps(false, false, array($on, $off)), 'a saved untaxed product too');
}

// A writer that can make a gift card product has to ask
// pg_new_product_taxable() for the box it was sent no value for. The
// proposals ask it through ws_ps_new_taxable().
function test_gift_card_product_tax_writers()
{
	foreach (array(
		'/includes/import/write_product.php',
		'/includes/api/resources/products.php',
		'/includes/api/resources/product_groups.php',
		'/includes/workspace/changes.php',
		'/includes/workspace/quick_edit.php',
	) as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . $file);

		if (strpos($source, 'ws_ps_new_taxable(') !== false) {
			$source .= pg_test_function_source('ws_ps_new_taxable');
		}

		$makes_cards = (bool) preg_match("/'gift_card'\s*(=>|\])/", $source);

		pg_assert_true(!$makes_cards || (strpos($source, 'pg_new_product_taxable(') !== false), $file);
	}
}

// Any country's shop: the rows name products only, never a rate or a rule.
function test_gift_card_product_tax_health()
{
	pg_assert_same(null, pg_gift_card_taxed_hint(array(), 0, '/pinegrap/'), 'no taxed card, no line');

	$hint = pg_gift_card_taxed_hint(array(
		array('id' => 7, 'name' => 'GC-50', 'short_description' => 'Dinner <card>'),
		array('id' => 9, 'name' => 'GC-90', 'short_description' => ''),
	), 2, '/pinegrap/');

	pg_assert_same(2, count($hint));
	pg_assert_same('Dinner <card> (GC-50)', $hint[0]['label']);
	pg_assert_same('/pinegrap/edit_product.php?id=7', $hint[0]['href']);
	pg_assert_same('GC-90', $hint[1]['label'], 'a product without a name is told by its code');
	pg_assert_same('info', $hint[0]['state'], 'a hint, never a fault');

	$many = array();

	for ($id = 1; $id <= PG_GIFT_CARD_TAXED_NAMED; $id++) {
		$many[] = array('id' => $id, 'name' => 'GC-' . $id, 'short_description' => '');
	}

	$hint = pg_gift_card_taxed_hint($many, 34, '/pinegrap/');
	pg_assert_same(PG_GIFT_CARD_TAXED_NAMED + 1, count($hint));
	pg_assert_same(lang(array('string' => '{var:1} more', 'vars' => '14')), $hint[PG_GIFT_CARD_TAXED_NAMED]['label'], 'the rest is counted');
	pg_assert_true(empty($hint[PG_GIFT_CARD_TAXED_NAMED]['href']));
}

function test_gift_card_product_tax_health_sql()
{
	$where = pg_gift_card_taxed_where(true);
	pg_assert_contains("products.gift_card = '1'", $where);
	pg_assert_contains("products.taxable = '1'", $where);
	pg_assert_contains("products.recycled = '0'", $where);
	pg_assert_contains('products.tax_rate IS NULL OR products.tax_rate > 0', $where, 'a rate of 0 takes no tax');
	pg_assert_false(strpos(pg_gift_card_taxed_where(false), 'recycled'), 'before the Recycle Bin column');
}

// The chip opens its rows, says under them what they mean, and costs nothing.
function test_gift_card_product_tax_health_chip()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	pg_assert_contains("'Taxed Gift Cards'", $source);
	pg_assert_same(0, preg_match("/'Taxed Gift Cards'\s*=> \\\$weights/", $source), 'reported, not scored');
	pg_assert_true(isset(pg_maintenance_scan_fix_map()['check']['Taxed Gift Cards']));

	$html = pg_system_status_chips(array(array(
		'key' => 'Taxed Gift Cards', 'state' => 'info', 'icon' => 'bi-gift', 'title' => 'Taxed Gift Cards', 'label' => 'Gift cards',
		'message' => 'What it means', 'value' => '1 taxed', 'generic' => false, 'href' => '',
		'detail' => pg_gift_card_taxed_hint(array(array('id' => 7, 'name' => 'GC-50', 'short_description' => 'Dinner <card>')), 1, '/pinegrap/'),
	)), 2);

	pg_assert_contains('pg-check-secondary', $html);
	pg_assert_contains('href="/pinegrap/edit_product.php?id=7"', $html);
	pg_assert_contains('Dinner &lt;card&gt; (GC-50)', $html);
	pg_assert_contains('What it means', $html);
}

// Site health's answer is cached: a product that joins, leaves or is renamed
// on its list drops it, any other save does not.
function test_gift_card_product_tax_health_refresh()
{
	$card = array('name' => 'GC-50', 'short_description' => 'Dinner', 'gift_card' => '1', 'taxable' => '1', 'tax_rate' => null, 'recycled' => '0', 'price' => '5000');

	pg_assert_true(pg_gift_card_row_taxed($card));
	pg_assert_false(pg_gift_card_row_taxed(array('tax_rate' => '0.000') + $card), 'a rate of 0 takes no tax');
	pg_assert_true(pg_gift_card_row_taxed(array('tax_rate' => '8.875') + $card));
	pg_assert_false(pg_gift_card_row_taxed(array()));

	pg_assert_true(pg_gift_card_taxed_changed(array(), $card), 'made');
	pg_assert_true(pg_gift_card_taxed_changed($card, array('taxable' => '0') + $card), 'tax taken off');
	pg_assert_true(pg_gift_card_taxed_changed(array('gift_card' => '0') + $card, $card), 'became a card');
	pg_assert_true(pg_gift_card_taxed_changed($card, array('recycled' => '1') + $card), 'binned');
	pg_assert_true(pg_gift_card_taxed_changed($card, array()), 'deleted');
	pg_assert_true(pg_gift_card_taxed_changed($card, array('short_description' => 'Lunch') + $card), 'renamed');
	pg_assert_false(pg_gift_card_taxed_changed($card, array('price' => '6000') + $card));
	pg_assert_false(pg_gift_card_taxed_changed(array('gift_card' => '0') + $card, array('gift_card' => '0', 'taxable' => '0') + $card), 'an ordinary product');
}
