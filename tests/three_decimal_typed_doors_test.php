<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the places outside the panel's forms where an amount is typed in
 * a currency counted in thousandths: a product file and its market prices,
 * refunds, a minimum order, the Catalog Manager and Edit Products, a form's
 * fee, reward points, Workspace flows and scheduled actions, and a supplier
 * feed. Each takes 1.250 and refuses 1.255 by name; a flow, a scheduled
 * action and a feed leave a currency with two decimals or none as it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/three_decimal_currencies_test.php');

// The same code in a shop of each kind: dinars written with a point and with
// a comma, then currencies the rule does not reach. $m is the site's decimal
// mark, $files the modules the code asks.
function three_decimal_doors_shops($files, $code)
{
	$load = '$m = pg_number_separators()["decimal"];';

	foreach ($files as $file) {
		$load .= 'require_once PG_FUNCTIONS_DIR . "/' . $file . '";';
	}

	$shops = array();

	foreach (array('KWD' => '1,234.56', 'TND' => '1 234,56', 'USD' => '1,234.56', 'TRY' => '1.234,56', 'JPY' => '1,234.56') as $base => $sample) {
		$shops[$base] = three_decimals_shop($base, $sample, $load . $code);
	}

	return ($shops['KWD'] === null) ? array() : $shops;
}

// What 1.255 rounds to in hundredths: 126, or 125 from PHP 8.4 on, whose round()
// no longer lifts the float 125.4999... of 1.255 * 100.
function three_decimal_doors_rounded()
{
	return (int) round(1.255 * 100);
}

// The sentence of a refused 1.255, as each site writes the figure.
function three_decimal_doors_not($base)
{
	$mark = ($base === 'TND') ? ',' : '.';

	return 'enter 1' . $mark . '25, not 1' . $mark . '255';
}

function test_three_decimal_doors_product_file()
{
	$shops = three_decimal_doors_shops(array('product_builder.php'), '
$read = function ($row, $comma = false) { return pg_products_import_row_prices(array_merge(array("A-1"), $row), array("price" => 1, "compare_at_price" => 2), $comma); };
$out = array(
	"good" => $read(array("1.250", "2.500")), "bad" => $read(array("1.255", "2.345")), "one" => $read(array("3.5", "2.345")), "typed" => $read(array("KD 1{$m}255", "")),
	"digits" => $read(array("0.30000000000000004", "")), "power" => $read(array("1.2555E+1", "")), "comma" => $read(array("1,250", "1.234"), true), "comma_bad" => $read(array("1,255", ""), true),
);');

	foreach ($shops as $base => $got) {
		$step = ($base === 'JPY') ? 100 : 1;
		pg_assert_same(pg_round_to_step(125, $step), $got['good']['prices']['price'], $base);
		pg_assert_same(pg_round_to_step(30, $step), $got['digits']['prices']['price'] ?? null, $base . ': the digits of a workbook are no third decimal');

		if (!in_array($base, array('KWD', 'TND'), true)) {
			pg_assert_same(array(array(), true, 2), array($got['bad']['prices'], $got['bad']['refused'], count($got['bad']['fractions'] ?? array())), $base . ': the row stays out, each cell named');
			pg_assert_same(array(1, 1), array(count($got['typed']['fractions'] ?? array()), count($got['comma_bad']['fractions'] ?? array())), $base);
			pg_assert_same(array(pg_round_to_step(125, $step), 123400), array_values($got['comma']['prices']), $base . ': 1,250 beside 1.234 in a file written with a comma');
			continue;
		}

		pg_assert_same(array(array(), true, 2), array($got['bad']['prices'], $got['bad']['refused'], count($got['bad']['fractions'] ?? array())), $base . ': the row stays out, each cell named');
		pg_assert_contains('price: ', $got['bad']['fractions'][0], $base);
		pg_assert_contains(three_decimal_doors_not($base), $got['bad']['fractions'][0], $base);
		pg_assert_contains('compare_at_price: ', $got['bad']['fractions'][1], $base);
		pg_assert_same(array(1, 1, 1), array(count($got['one']['fractions'] ?? array()), count($got['typed']['fractions'] ?? array()), count($got['power']['fractions'] ?? array())), $base);
		pg_assert_same(array(125, 123400), array_values($got['comma']['prices']), $base . ': 1,250 beside 1.234 in a file written with a comma');
		pg_assert_contains(three_decimal_doors_not($base), $got['comma_bad']['fractions'][0] ?? '', $base);
	}
}

// A market's price is asked in the market's currency, whatever the shop's is.
function test_three_decimal_doors_market_prices_of_a_file()
{
	$shops = three_decimal_doors_shops(array('product_builder.php'), '
$markets = array(3 => array("name" => "Gulf", "currency_code" => "BHD"), 5 => array("name" => "Europe", "currency_code" => "EUR"));
$both = array(0 => 3, 1 => 5);
$out = array(
	"good" => pg_market_price_import_row(array("1.250", "1.250"), $both, $markets), "none" => pg_market_price_import_refusals(array("1.250", "x"), $both, $markets),
	"bad" => pg_market_price_import_refusals(array("1.255", "1.255"), $both, $markets),
	"comma" => pg_market_price_import_row(array("1,250"), array(0 => 3), $markets, true), "comma_bad" => count(pg_market_price_import_refusals(array("1,255"), array(0 => 3), $markets, true)),
);');

	foreach ($shops as $base => $got) {
		pg_assert_same(array(3 => 125, 5 => 125), $got['good'], $base);
		pg_assert_same(array(array(), 1), array($got['none'], count($got['bad']) - 1), $base . ': the euro price is refused too');
		pg_assert_contains('Gulf: ', $got['bad'][0], $base);
		pg_assert_contains('BHD', $got['bad'][0], $base);
		pg_assert_same(array(array(3 => 125), 1), array($got['comma'], $got['comma_bad']), $base);
	}

	$import = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_contains('$rows_fractions[] = $row_label', $import, 'the report names the row and its product');
	pg_assert_contains('pg_market_price_import_refusals($row, $market_price_positions, $market_price_markets, $prices_with_comma)', $import);
}

function test_three_decimal_doors_panel_boxes()
{
	$shops = three_decimal_doors_shops(array('includes/fn/returns.php', 'includes/explorer/handle_catalog_edit.php', 'includes/explorer/handle_products_bulk.php', 'includes/fn/form_payments.php', 'includes/fn/form_payment_step.php', 'includes/fn/typed_submission_fee.php', 'includes/fn/store_credit_points.php'), '
$fee = array("product_id" => 7, "amount_source" => "field", "amount_field" => "a");
$ask = function ($typed) use ($fee) {
	$paid = pg_form_fee($fee, array("a" => $typed));
	$staff = pg_typed_fee_owed($fee, array("a" => $typed));
	return array(
		"return" => array(pg_return_amount_cents($typed, BASE_CURRENCY_CODE), pg_money_fraction_refusal("Refund", pg_return_amount_cents($typed, BASE_CURRENCY_CODE), BASE_CURRENCY_CODE, null, $typed)),
		"minimum" => array(pg_minimum_order_posted($typed), pg_minimum_order_refusal(pg_minimum_order_posted($typed), 0, $typed)),
		"bulk" => array((int) round(pg_explorer_bulk_price_value("increase", $typed)), pg_products_mass_price_refusal("increase", pg_explorer_bulk_price_value("increase", $typed), $typed)),
		"edit" => array(pg_products_mass_price_value("2", $typed), pg_products_mass_price_refusal("2", pg_products_mass_price_value("2", $typed), $typed)),
		"fee" => array($paid["amount"], $paid["ok"] ? "" : pg_form_payment_amount_message($paid["error"])),
		"staff" => array($staff["amount"], $staff["ok"] ? "" : pg_form_payment_amount_message($staff["error"])),
		"points" => array(pg_credit_points_parse_smallest($typed), pg_credit_points_smallest_refusal($typed)),
	);
};
$out = array("good" => $ask("1{$m}250"), "bad" => $ask("1{$m}255"), "percent" => pg_products_mass_price_refusal("increase_percent", 12.555, "12.555"),
	"other" => pg_return_amount_cents("1" . (($m === ".") ? "," : ".") . "250", BASE_CURRENCY_CODE), "euro" => pg_return_amount_cents("1{$m}250", "EUR"));');

	foreach ($shops as $base => $got) {
		$dinar = in_array($base, array('KWD', 'TND'), true);
		pg_assert_same(array('', -1, -1), array($got['percent'], $got['other'], $got['euro']), $base);

		foreach ($got['good'] as $door => $answer) {
			// Any other currency's return box refuses three decimals, and a
			// yen shop its fraction.
			if (($base !== 'JPY') && ($dinar || ($door !== 'return'))) {
				pg_assert_same(array(125, ''), $answer, $base . ': ' . $door . ' takes 1.250');
			}

			$refusal = $got['bad'][$door][1];
			pg_assert_same($dinar, strpos($refusal, three_decimal_doors_not($base)) !== false, $base . ': ' . $door . ' at 1.255: ' . $refusal);
			pg_assert_true($refusal !== '', $base . ': ' . $door . ' refuses 1.255');
		}
	}

	foreach (array(
		'view_order.php' => "'typed'           => !\$refund_typed_counts ? null : \$liveform->get_field_value('refund_amount')",
		'includes/fn/order_refund.php' => "\$plan['remaining'], \$ask['typed'] ?? null)",
		'view_return.php' => "\$refund_asked['suggested'], \$refund_typed)",
		'edit_contact_group.php' => "pg_minimum_order_of_group(\$id), \$_POST['minimum_order'] ?? '')",
		'edit_products.php' => "\$price_value, \$_POST['edit_price_value'] ?? '')",
		'includes/explorer/handle_catalog_edit.php' => "\$quick_row['price'], \$quick_value)",
		'includes/explorer/handle_products_bulk.php' => '$bulk_price_value, $bulk_price_typed)',
		'includes/settings/commerce.save.php' => "\$liveform->mark_error('credit_points_smallest'",
	) as $file => $asked) {
		pg_assert_contains($asked, pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' hands over what was typed');
	}
}

// The Workspace's checks need the whole of functions.php, so these shops run
// it in a process of their own: English writes a decimal point, Turkish a
// comma.
function three_decimal_doors_workspace($base, $language, $code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdoors');
	file_put_contents($file, '<?php
define("SOFTWARE_LANGUAGE", ' . var_export($language, true) . ');
define("BASE_CURRENCY_CODE", ' . var_export($base, true) . ');
define("ECOMMERCE", true);
require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';
if (!class_exists("db")) { class db { public static $con; } }
require_once PG_FUNCTIONS_DIR . "/includes/workspace/bootstrap.php"; require_once PG_FUNCTIONS_DIR . "/includes/workspace/calc.php";
$m = pg_number_separators()["decimal"];
' . $code . '
echo "\n@@" . json_encode($out);');
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$text = implode("\n", $lines);
	$at = strrpos($text, '@@');
	pg_assert_true($at !== false, 'the shop answered: ' . substr($text, 0, 600));

	return json_decode(substr($text, (int) $at + 2), true);
}

function test_three_decimal_doors_flows_and_scheduled_actions()
{
	$code = '
$viewer = array("id" => 5, "role" => 0, "member" => true, "ecommerce" => true);
$sum = function ($typed) use ($viewer) { $got = ws_scheduled_rule_input($viewer, array("type" => "metric", "metric" => "sales_today", "op" => "gt", "value" => $typed)); return $got["ok"] ? $got["rule"]["value"] : $got["error"]; };
$box = function ($rule) { return ws_flow_condition_problems(ws_flow_condition_normalize(array("rule" => $rule)), "Box"); };
$count = array("type" => "metric", "metric" => "sales_today", "op" => "gt");
$price = array("type" => "record", "record" => "product", "id" => 3, "field" => "price", "op" => "gt");
$out = array(
	"good" => $sum("1{$m}250"), "bad" => $sum("1{$m}255"), "read" => $sum(1.25), "read_bad" => $sum(1.255), "whole" => $sum(1500),
	"box" => array($box($count + array("value" => "1{$m}250")), $box($price + array("value" => "125")), $box(array("metric" => "orders_today") + $count + array("value" => "1{$m}255"))),
	"box_bad" => array_merge($box($count + array("value" => "1{$m}255")), $box($price + array("value" => "1{$m}255"))),
	"runs" => ws_flow_condition_check($viewer, array("rule" => $count + array("value" => "1{$m}255"))),
	"change" => array(ws_step_change_money_problems(array("record" => "product", "fields" => array("price" => 125, "title" => "1{$m}255"))), ws_step_change_money_problems(array("record" => "product", "fields" => array("price" => "1{$m}255")))),
);';

	foreach (array(array('KWD', 'en'), array('TND', 'tr'), array('USD', 'en'), array('TRY', 'tr')) as $shop) {
		list($base, $language) = $shop;
		$got = three_decimal_doors_workspace($base, $language, $code);

		if ($got === null) {
			return;
		}

		$typed = ($language === 'tr') ? array('1,25', '1,255') : array('1.25', '1.255');
		pg_assert_same(array(125, 125, 150000), array($got['good'], $got['read'], $got['whole']), $base);
		pg_assert_same(array(array(), array(), array()), $got['box'], $base);
		pg_assert_same(three_decimal_doors_rounded(), $got['runs']['rule']['value'] ?? $got['runs'], $base . ': a flow that runs goes on');
		pg_assert_same(array(), $got['change'][0], $base);

		if (!in_array($base, array('KWD', 'TND'), true)) {
			pg_assert_same(array(three_decimal_doors_rounded(), three_decimal_doors_rounded(), array(), array()), array($got['bad'], $got['read_bad'], $got['box_bad'], $got['change'][1]), $base . ' is asked nothing');
			continue;
		}

		foreach (array_merge(array($got['bad'], $got['read_bad']), $got['box_bad'], $got['change'][1]) as $refusal) {
			pg_assert_contains($typed[0], (string) $refusal, $base);
			pg_assert_contains($typed[1], (string) $refusal, $base);
		}

		pg_assert_same(array(2, 1), array(count($got['box_bad']), count($got['change'][1])), $base);
	}
}

// The canvas's money box: kept in hundredths, a third decimal kept as typed.
function test_three_decimal_doors_flow_box_script()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return;
	}

	$js = '';

	foreach (array('siteDecimal', 'siteNumber', 'siteShown', 'changeInput', 'dinarInput') as $name) {
		pg_assert_same(1, preg_match('/^    function ' . $name . '\(.*?^    }$/ms', $source, $match), $name);
		$js .= $match[0] . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdoors');
	file_put_contents($file, $js . '
var FL = {};
function el(tag, look, text) {
	return { look: look, text: text, invalid: false, classList: { toggle: function (name, on) { this.on = on; } }, setAttribute: function () {}, addEventListener: function (name, fn) { this.fire = fn; } };
}
function box(kept, typed, meta) {
	var got = [], notes = 0;
	var input = changeInput(meta, kept, function (value) { got.push(value); });
	input.closest = function () { return null; };
	input.parentNode = { insertBefore: function (note) { notes++; note.parentNode = this; }, removeChild: function (note) { notes--; note.parentNode = null; } };
	var shown = input.value;
	input.value = typed;
	input.fire();
	return [shown, got[got.length - 1], notes, input.type];
}
var out = {};
[".", ","].forEach(function (mark) {
	FL.decimal = mark;
	var dinar = { kind: "money", thousandths: { decimal: mark, note: "limit" } };
	out[mark] = ["1" + mark + "250", "1" + mark + "255", "950", "", "abc", "1e3"].map(function (typed) { return box(125, typed, dinar); });
	out["kept" + mark] = box("1" + mark + "255", "1" + mark + "5", dinar);
});
out.euro = box(125, "1.255", { kind: "money" });
console.log(JSON.stringify(out));');
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), implode("\n", array_slice($lines, 0, 6)));

	foreach (array('.', ',') as $mark) {
		$shown = '1' . $mark . '250';
		pg_assert_same(array(
			array($shown, 125, 0, 'text'), array($shown, '1' . $mark . '255', 1, 'text'), array($shown, 95000, 0, 'text'),
			array($shown, '', 0, 'text'), array($shown, '', 1, 'text'), array($shown, '', 1, 'text'),
		), $got[$mark] ?? null, 'the mark ' . $mark);
		pg_assert_same(array('1' . $mark . '255', 150, 0, 'text'), $got['kept' . $mark], 'a refused figure stays in the box until it is put right');
	}

	pg_assert_same(array('1.25', 125, 0, 'number'), $got['euro'], 'any other currency as before');
}

// How a feed's prices say which mark is the decimal one.
function test_three_decimal_doors_supplier_feed_mark()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed.php';

	$mark = function ($prices, $currency = 'KWD') {
		return pg_supplier_feed_price_mark(array_reduce($prices, 'pg_supplier_feed_price_seen', array()), $currency);
	};

	foreach (array(
		array('.', array('1.250', '12.5', '950'), 'a price such as 12.5 shows it'),
		array(',', array('1,250', '0,500'), 'and one under 1'),
		array('.', array('1,234.500', '1.250'), 'and one with both marks'),
		array('.', array('1.250', 'KD 2.500', '0', ''), 'every price has it before three digits; 0 is a placeholder'),
		array('.', array('1.250', '12.3750'), 'a JSON number'),
		array('', array('1.250', '950'), 'a whole price beside it'),
		array('', array('1.250', '1.250.000'), 'a repeated mark'),
		array('', array('1.250', '1,250'), 'one of each'),
		array('', array('12.5', '12,5', '1.250'), 'prices that contradict each other'),
		array('', array('950', '1200'), 'no mark at all'),
		array('', array(), 'no price'),
	) as $case) {
		pg_assert_same($case[0], $mark($case[1]), $case[2]);
	}

	pg_assert_same(array('', '', '.'), array($mark(array('1.250', '12.5'), 'IQD'), $mark(array('1.250', '12.5'), 'USD'), $mark(array('1.250', '12.5'), 'TND')));
	pg_assert_same(array(125000, 125, 125000, 123450), array(
		pg_supplier_feed_parse_amount('1.250'), pg_supplier_feed_parse_amount('1.250', 2, '.'), pg_supplier_feed_parse_amount('1,250', 2, '.'), pg_supplier_feed_parse_amount('1,234.500', 2, '.')));
}

function test_three_decimal_doors_supplier_feed()
{
	$shops = three_decimal_doors_shops(array('includes/fn/supplier_feed.php', 'includes/fn/supplier_feed_sync.php'), '
function pg_trim_letters($text, $letters) { return trim($text, $letters); }
$fields = array("supplier_key" => "sku", "buy_price" => "cost", "stock" => "qty", "name" => "title");
$records = array();
foreach (array("A" => "1.250", "B" => "1.255", "C" => "12.5") as $sku => $cost) { $records[] = array("sku" => $sku, "cost" => $cost, "qty" => "4", "title" => "Tea " . $sku); }
$mark = pg_supplier_feed_price_mark(array_reduce(array_column($records, "cost"), "pg_supplier_feed_price_seen", array()), BASE_CURRENCY_CODE);
$product = array("id" => 2, "name" => "B", "enabled" => 1, "inventory" => 1, "inventory_quantity" => 4, "price" => 900, "tax_rate" => "");
$diff = pg_supplier_feed_test_diff($records, $fields, array("b" => 2), array(), array(2 => $product), array(), array("rules" => array("margin" => 0), "rate" => 1, "vat_included" => false, "step" => 1, "home" => BASE_CURRENCY_CODE, "currency" => BASE_CURRENCY_CODE));
$out = array(
	"values" => array_map(function ($record) use ($fields, $mark) { $value = pg_supplier_feed_record_values($record, $fields, BASE_CURRENCY_CODE, $mark); return array($value["buy"], $value["stock"], $value["refused"]); }, $records),
	"plan" => pg_supplier_feed_plan_item(array("buy_price" => 800, "stock" => 1, "follow_price" => 1), array("inventory_quantity" => 1) + $product, pg_supplier_feed_record_values($records[1], $fields, BASE_CURRENCY_CODE, $mark), array("rule" => array("margin" => 0), "rate" => 1, "vat_included" => false, "step" => 1)),
	"refused" => $diff["refused"], "added" => array_column($diff["added"]["rows"], "buy"),
	"drawer" => pg_supplier_feed_test_drawer_html(array("diff" => $diff, "cut" => false), "", BASE_CURRENCY_CODE, BASE_CURRENCY_CODE),
	"rule" => array(pg_supplier_feed_rules_input(array("rule_fixed" => "1{$m}250"), BASE_CURRENCY_CODE), pg_supplier_feed_rules_input(array("rule_fixed" => "1{$m}255", "rule_name" => array("Tea"), "rule_row_fixed" => array("1{$m}255")), BASE_CURRENCY_CODE)),
);');

	foreach ($shops as $base => $got) {
		if (!in_array($base, array('KWD', 'TND'), true)) {
			pg_assert_same(array(array(125000, 4, ''), array(125500, 4, ''), array(1250, 4, '')), $got['values'], $base . ' reads as before');
			pg_assert_same(array('count' => 0, 'rows' => array()), $got['refused'], $base);
			pg_assert_same(false, strpos($got['drawer'], 'data-pg-sf-refused'), $base);
			pg_assert_same(125000, $got['rule'][0]['rules']['fixed'], $base);
			continue;
		}

		pg_assert_same(array(array(125, 4, ''), array(1250, 4, '')), array($got['values'][0], $got['values'][2]), $base);
		pg_assert_same(array(null, 4), array_slice($got['values'][1], 0, 2), $base . ': the price stays out, the stock follows');
		pg_assert_contains(three_decimal_doors_not($base), $got['values'][1][2], $base);
		pg_assert_same(array(null, 4), array($got['plan']['price'], $got['plan']['stock']), $base . ': the product keeps its price');
		pg_assert_false(isset($got['plan']['item']['buy_price']), $base . ': and its last buy price');
		pg_assert_same(array(1, 'B', 'Tea B'), array($got['refused']['count'], $got['refused']['rows'][0]['code'], $got['refused']['rows'][0]['name']), $base . ': the test pull names a product nothing else changes on');
		pg_assert_same(array(125, 1250), $got['added'], $base);
		pg_assert_contains(three_decimal_doors_not($base), $got['drawer'], $base);
		pg_assert_same(array(125, array()), array($got['rule'][0]['rules']['fixed'], $got['rule'][0]['errors']), $base);
		pg_assert_same(2, count($got['rule'][1]['errors']), $base . ': the feed\'s own amount and a rule\'s');
		pg_assert_contains(three_decimal_doors_not($base), $got['rule'][1]['errors'][0], $base);
		pg_assert_same(three_decimal_doors_not($base), 'enter ' . str_replace('255', '25', $got['rule'][1]['shown']['fixed']) . ', not ' . $got['rule'][1]['shown']['fixed'], $base . ': the box keeps what was typed');
	}

	$sync = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_sync.php');
	pg_assert_contains("\$state['price_seen'] = pg_supplier_feed_price_seen(", $sync, 'the scan reads how every price is written');
	pg_assert_contains("(\$value['refused'] !== '') ? \$value['refused'] : lang('No buy price')", $sync, 'the run names the reason');
}

function test_three_decimal_doors_print()
{
	$shops = three_decimal_doors_shops(array('includes/local_sale.php', 'includes/fn/order_completion.php', 'includes/workspace/changes.php'), '
$out = array("hint" => local_sale_amount_hint(), "mail" => array(pg_gift_card_mail_amount(125), pg_gift_card_mail_amount(500000)), "line" => ws_change_erp_line_text(array("unit_price" => 125, "quantity" => 1, "description" => "Tea"), BASE_CURRENCY_CODE));');
	$expected = array('KWD' => array('0.000', '1.250', '5,000'), 'TND' => array('0,000', '1,250', '5 000'), 'USD' => array('0.00', '1.25', '5,000'), 'TRY' => array('0,00', '1,25', '5.000'), 'JPY' => array('0.00', '1.25', '5,000'));

	foreach ($shops as $base => $got) {
		pg_assert_same($expected[$base], array($got['hint'], $got['mail'][0], str_replace(array("\u{00A0}", "\u{202F}"), ' ', $got['mail'][1])), $base);
		pg_assert_contains($expected[$base][1], $got['line'], $base . ': a line of an ERP document');
	}

	pg_assert_contains("pg_money_decimals(\$figures['own_price'] / 100, pg_shop_currency_code())", pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_products.php'));
}
