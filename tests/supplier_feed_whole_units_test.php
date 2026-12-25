<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the amounts of a supplier feed in a currency without a smaller
 * unit (yen, won, Chilean peso) beside the ones with cents: the selling price
 * the rule gives in the pull, the draft, the reprice and the test pull, and
 * the amounts typed and shown on the feed's screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The prices of a shop with cents, dinars counted in hundredths included:
// fixed figures, so no change of the rule moves one of them.
function test_supplier_feed_prices_with_cents_stay_as_they_are()
{
	$cases = array(
		array(219890, 199900, array('margin' => 10), 1),
		array(1234, 1028, array('margin' => 20), 1),
		array(110018, 1999, array('margin' => 10), 50.0333),
		array(32, 1999, array('margin' => 5), 0.0153),
		array(12500, 12549, array('margin' => 0, 'rounding' => 'whole'), 1),
		array(12600, 12549, array('margin' => 0, 'rounding' => 'whole', 'floor_margin' => 0.1), 1),
		array(12590, 12549, array('margin' => 0, 'rounding' => '90'), 1),
		array(12499, 12540, array('margin' => 0, 'rounding' => '99'), 1),
		array(11090, 10000, array('margin' => 5, 'rounding' => '90', 'floor_margin' => 10), 1),
		array(1101, 1001, array('margin' => 0, 'floor_margin' => 10), 1),
		// The hundredths are settled before the whole unit: 100.4996 is 100.50, so 101.
		array(10100, 5000, array('margin' => 0, 'rounding' => 'whole'), 2.009992),
	);

	foreach ($cases as $index => $case) {
		pg_assert_same($case[0], pg_supplier_feed_price($case[1], $case[2], $case[3]), 'case ' . $index);
	}
}

function test_supplier_feed_price_is_whole_without_decimals()
{
	$cases = array(
		'1,999 yen and 10 %' => array(219900, 199900, array('margin' => 10), 1),
		'half a yen goes up' => array(100100, 100050, array('margin' => 0), 1),
		'a tie a float misses: 1,005 and 10 % is 1,105.5' => array(110600, 100500, array('margin' => 10), 1),
		// 100.4996 is 100: by way of 100.50 it would be 101.
		'rounded once' => array(10000, 5000, array('margin' => 0), 2.009992),
		'rounded once, the choice whole' => array(10000, 5000, array('margin' => 0, 'rounding' => 'whole'), 2.009992),
		'a euro feed: 12.35 at 160.5' => array(218000, 1235, array('margin' => 10), 160.5),
		'a fixed amount in euro' => array(202200, 1235, array('margin' => 0, 'fixed' => 25), 160.5),
		'a yen feed with a fraction' => array(134000, 121800, array('margin' => 10), 1),
		'ending ,90' => array(219900, 199900, array('margin' => 10, 'rounding' => '90'), 1),
		'ending ,99' => array(219900, 199900, array('margin' => 10, 'rounding' => '99'), 1),
		// 1,993 and 10 % is 2,192.3, which the nearest whole is under.
		'the floor goes up' => array(219300, 199300, array('margin' => 5, 'floor_margin' => 10), 1),
		'a floor of a whole amount stays' => array(220000, 200000, array('margin' => 0, 'floor_margin' => 10), 1),
		'never 0' => array(100, 1, array('margin' => 0), 20),
		'no buy price' => array(0, 0, array('margin' => 10), 1),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same($case[0], pg_supplier_feed_price($case[1], $case[2], $case[3], 100), $name);
	}

	pg_assert_same(array('price' => 219300, 'floor' => true), pg_supplier_feed_price_parts(199300, array('margin' => 10, 'floor_margin' => 10), 1, 100), 'the nearest whole amount is under the floor');
	pg_assert_same(array('price' => 219900, 'floor' => false), pg_supplier_feed_price_parts(199900, array('margin' => 10, 'floor_margin' => 10), 1, 100), 'the nearest whole amount is over the floor');
}

// Every whole-unit price: whole, within half a unit of the exact figure when
// no floor lifts it, never under the floor, and less than one unit above it.
function test_supplier_feed_price_whole_holds_for_many_amounts()
{
	$bad = array();

	for ($buy = 1; $buy < 400000; $buy += 1373) {
		foreach (array(1, 0.0067, 9.13, 160.5) as $rate) {
			foreach (array(0, 10, 33.3) as $margin) {
				$exact = $buy * (1 + $margin / 100) * $rate;
				$parts = pg_supplier_feed_price_parts($buy, array('margin' => $margin, 'floor_margin' => 10), $rate, 100);
				$floor = $buy * 1.1 * $rate;
				$near = $parts['floor'] ? ($parts['price'] < $floor + 100.001) : ((abs($parts['price'] - $exact) < 50.001) || ($parts['price'] === 100));

				if (($parts['price'] % 100 !== 0) || ($parts['price'] < $floor - 0.001) || !$near) {
					$bad[] = $buy . ' ' . $rate . ' ' . $margin . ': ' . $parts['price'];
				}
			}
		}
	}

	pg_assert_same(array(), $bad, 'every price is whole, near its figure and over the floor');
}

function test_supplier_feed_pull_draft_and_test_pull_say_the_same_whole_price()
{
	$rules = array('margin' => 10, 'fixed' => 0, 'rounding' => '90', 'floor_margin' => 0);
	$context = array('rules' => $rules, 'rule' => $rules, 'rate' => 1.0, 'vat_included' => false, 'step' => 100, 'home' => 'JPY');
	$item = array('buy_price' => 0, 'held_price' => 0, 'stock' => 1, 'follow_price' => 1, 'closed_by_feed' => 0);
	$product = array('id' => 1, 'name' => 'A-1', 'price' => 219890, 'inventory' => 1, 'inventory_quantity' => 5, 'enabled' => 1, 'tax_rate' => null);
	$plan = pg_supplier_feed_plan_item($item, $product, array('buy' => 199900, 'stock' => 5, 'vat' => null), $context);

	pg_assert_same(219900, $plan['price'], 'the pull, over a price kept with its fraction');
	pg_assert_same(219900, pg_supplier_feed_draft_price(199900, array('category' => '', 'brand' => ''), $context), 'the draft');

	$diff = pg_supplier_feed_test_diff(array(array('sku' => 'A-1', 'price' => '1999', 'stock' => '5')), array('supplier_key' => 'sku', 'buy_price' => 'price', 'stock' => 'stock'), array('a-1' => 1), array(), array(1 => $product), array(), $context);
	pg_assert_same(219900, $diff['changed']['rows'][0]['price'], 'the test pull');
	pg_assert_same('Price ' . pg_format_number(2198.9, 2) . ' → ' . pg_format_number(2199, 0), $diff['changed']['rows'][0]['note'], 'its note: the kept fraction is shown, a whole price has no decimals');

	$context['step'] = 1;
	$context['home'] = 'EUR';
	$diff = pg_supplier_feed_test_diff(array(array('sku' => 'A-1', 'price' => '1999', 'stock' => '5')), array('supplier_key' => 'sku', 'buy_price' => 'price', 'stock' => 'stock'), array('a-1' => 1), array(), array(1 => array('price' => 219900) + $product), array(), $context);
	pg_assert_same('Price ' . pg_format_number(2199, 2) . ' → ' . pg_format_number(2198.9, 2), $diff['changed']['rows'][0]['note'], 'a euro shop');
}

function test_supplier_feed_reprice_finds_the_rule_of_a_price_with_a_fraction()
{
	$rules = array('margin' => 10, 'rounding' => 'none', 'specific' => array(array('category' => 'Mutfak', 'margin' => 30)));

	// 12.35 euro at 160.5: 2,180.39 yen by the feed's own rule before, 2,180 now.
	pg_assert_same(217400, pg_supplier_feed_reprice(1235, $rules, 160.5, 160.0, 218039, 100), 'priced with a fraction');
	pg_assert_same(217400, pg_supplier_feed_reprice(1235, $rules, 160.5, 160.0, 218000, 100), 'priced whole');
	pg_assert_same(256900, pg_supplier_feed_reprice(1235, $rules, 160.5, 160.0, 257683, 100), 'the category\'s rule, with a fraction');
	pg_assert_same(217360, pg_supplier_feed_reprice(1235, $rules, 160.5, 160.0, 218039), 'a shop with cents');

	$ends90 = array('rounding' => '90') + $rules;
	pg_assert_same(217400, pg_supplier_feed_reprice(1235, $ends90, 160.5, 160.0, 217990, 100), 'priced to end in ,90');
	pg_assert_same(null, pg_supplier_feed_reprice(1235, $rules, 160.5, 160.0, 199900, 100), 'a price typed by hand is left');
}

function test_supplier_feed_fixed_amount_typed_with_a_fraction()
{
	$post = array('rule_margin' => '10', 'rule_fixed' => '12.50', 'rule_kind' => array('category'), 'rule_name' => array('Mutfak'), 'rule_row_margin' => array(''), 'rule_row_fixed' => array('7.25'));
	$count = function ($code, $stored = null, $change = array()) use ($post) {
		return count(pg_supplier_feed_rules_input($change + $post, $code, $stored)['errors']);
	};

	pg_assert_same(2, $count('JPY'), 'a yen feed: both amounts refused');
	pg_assert_same(0, $count('EUR'), 'a euro feed keeps cents, whatever the shop counts in');
	pg_assert_same(0, $count('KWD'), 'dinars are kept in hundredths');
	pg_assert_same(0, $count('JPY', null, array('rule_fixed' => '1,000', 'rule_row_fixed' => array('7'))), 'whole amounts');

	$errors = pg_supplier_feed_rules_input($post, 'JPY')['errors'];
	pg_assert_contains('(Mutfak)', $errors[1], 'the row is named');

	$stored = pg_supplier_feed_rules_decode(json_encode(array('margin' => 10, 'fixed' => 1250, 'specific' => array(array('category' => 'Mutfak', 'fixed' => 725)))));
	pg_assert_same(0, $count('JPY', $stored), 'amounts kept from before may stay');
	pg_assert_same(1, $count('JPY', $stored, array('rule_fixed' => '12.75')), 'another fraction may not');
}

function test_supplier_feed_rule_card_follows_the_currency()
{
	$rules = pg_supplier_feed_rules_decode(json_encode(array('margin' => 10, 'fixed' => 100000, 'rounding' => '90', 'specific' => array(array('category' => 'Mutfak', 'fixed' => 0)))));

	$yen = pg_supplier_feed_rule_fields_html($rules, 'JPY', 'JPY');
	pg_assert_contains('name="rule_fixed" value="' . pg_format_number(1000, 0) . '"', $yen, 'a whole amount has no decimals');
	pg_assert_contains('name="rule_row_fixed[]" value="0"', $yen, 'a row\'s 0');
	pg_assert_true(strpos($yen, 'data-pg-sf-round=') === false, 'no choice between roundings that give the same price');
	pg_assert_contains('id="sf_rule_rounding" value="90"', $yen, 'the saved choice is kept');
	pg_assert_same(100000, pg_supplier_feed_parse_amount(pg_supplier_feed_amount_text(100000, 'JPY')), 'the box is read back as it was');
	pg_assert_same(pg_format_number(12.5, 2), pg_supplier_feed_amount_text(1250, 'JPY'), 'a kept fraction is shown');

	$mixed = pg_supplier_feed_rule_fields_html($rules, 'EUR', 'JPY');
	pg_assert_contains('name="rule_fixed" value="' . pg_format_number(1000, 2) . '"', $mixed, 'a euro feed of a yen shop');
	pg_assert_true(strpos($mixed, 'data-pg-sf-round=') === false, 'its prices are in yen');

	foreach (array('EUR', 'TRY', 'KWD') as $code) {
		$html = pg_supplier_feed_rule_fields_html($rules, $code, $code);
		pg_assert_contains('name="rule_fixed" value="' . pg_format_number(1000, 2) . '"', $html, $code . ': two decimals');
		pg_assert_same(4, substr_count($html, 'data-pg-sf-round='), $code . ': the four choices');
	}
}

// No way to a price leaves the unit out: each caller hands it on.
function test_supplier_feed_every_price_takes_the_step()
{
	foreach (array('supplier_feed_sync', 'supplier_feed_drafts', 'supplier_feed_choice', 'supplier_feed_screen') as $name) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $name . '.php');
		preg_match_all('/pg_supplier_feed_(?:price|price_parts|reprice)\(\$?[^;{]*;/', $source, $calls);

		pg_assert_true($calls[0] !== array(), $name . ' works a price out');

		foreach ($calls[0] as $call) {
			pg_assert_contains('step', $call, $name . ': ' . $call);
		}
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');
	pg_assert_contains("'step'          => pg_shop_money_step()", $source, 'the pull counts in the shop\'s own currency');
}
