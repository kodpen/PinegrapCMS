<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for amounts typed on the panel in a currency without a smaller unit
 * (yen, won, Chilean peso): a new fraction is refused with a sentence that
 * names the currency, one stored before is still saved, and the box shows a
 * whole amount without decimals (pg_money_fraction_refusal(), pg_money_box()
 * and pg_money_box_mask() in includes/fn/order_currency.php and the forms
 * that call them).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in a fresh PHP of a shop whose own currency is $base (the
// currency is a constant) and returns what it puts in $out; null without
// exec().
function whole_typed_test_shop($base, $code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$script = '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("PG_ERP_ENTRY", true);
define("PG_CREDIT_REASON_LENGTH", 255);
define("BASE_CURRENCY_CODE", ' . var_export($base, true) . ');
define("BASE_CURRENCY_SYMBOL", "¤");
define("VISITOR_CURRENCY_CODE", BASE_CURRENCY_CODE);
define("VISITOR_CURRENCY_SYMBOL", "¤");
define("VISITOR_CURRENCY_CODE_FOR_OUTPUT", "");
define("VISITOR_CURRENCY_EXCHANGE_RATE", 1);
function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), (array) $text["vars"], $text["string"]) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function e($value) { return addslashes((string) $value); }
function db_q($sql, $params = array()) { return false; }
function db_item($sql) { return array(); }
function db_items($sql) { return array(); }
function db_value($sql) { return ""; }
function pg_config_text($name) { return ""; }
function erp_account_opening_refusal($opening) { return ""; }
function pg_schema_has($table, $column = null) { return true; }
class whole_typed_form {
	public $values; public $errors = array();
	function __construct($values) { $this->values = $values; }
	function get_field_value($field) { return $this->values[$field] ?? ""; }
	function validate_required_field($field, $message) { }
	function check_field_error($field) { return isset($this->errors[$field]); }
	function mark_error($field, $message = "", $heading = true) { $this->errors[$field] = $message; }
}
';

	foreach (array('fn/order_currency.php', 'fn/forms.php', 'fn/ecommerce.php', 'fn/minimum_order.php', 'fn/referral.php', 'fn/store_credit_staff.php', 'forms/zone_form.php', 'forms/gift_card_form.php', 'fn/gift_card_list_edit.php', 'fn/zone_list_edit.php', 'erp/money.php', 'erp/fx.php', 'erp/price_lists.php', 'fn/erp_openings.php', 'fn/market_prices.php', 'forms/shipping_method_form.php') as $name) {
		$script .= 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/' . $name, true) . ";\n";
	}

	$script .= '$out = null;' . "\n" . $code . "\n" . 'echo "\n@@" . json_encode($out);';
	$file = tempnam(sys_get_temp_dir(), 'pgtyped');
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$text = implode("\n", $lines);
	$at = strrpos($text, '@@');
	pg_assert_true($at !== false, 'the shop answered: ' . substr($text, 0, 600));

	return json_decode(substr($text, (int) $at + 2), true);
}

function test_whole_typed_fraction_is_refused_by_name()
{
	$got = whole_typed_test_shop('JPY', '$ask = function (...$of) { return pg_money_fraction_refusal("Price", ...$of); };
$out = array(
	"yen" => $ask(1999, "JPY"), "whole" => $ask(2000, "JPY"), "nothing" => $ask(0, "JPY"), "below" => $ask(-1999, "CLP"),
	"yuan" => $ask(1999, "CNY"), "lira" => $ask(1999, "TRY"), "unnamed" => $ask(1999, ""),
	"kept" => $ask(1999, "JPY", 1999), "kept_text" => $ask(1999, "JPY", "1999"),
	"other" => $ask(1950, "JPY", 1999), "first" => $ask(1950, "JPY", 0), "made_whole" => $ask(2000, "JPY", 1999),
);');

	if ($got === null) {
		return;
	}

	pg_assert_contains('Price', $got['yen'], 'the box is named');
	pg_assert_contains('JPY', $got['yen'], 'the currency is named');
	pg_assert_contains('CLP', $got['below'], 'below zero too');
	pg_assert_same('', $got['whole']);
	pg_assert_same('', $got['nothing']);
	pg_assert_same('', $got['yuan'], 'the yuan shares the yen\'s symbol and has a smaller unit');
	pg_assert_same('', $got['lira']);
	pg_assert_same('', $got['unnamed'], 'a currency nobody named');
	pg_assert_same('', $got['kept'], 'a stored fraction not changed');
	pg_assert_same('', $got['kept_text'], 'as the row gives it');
	pg_assert_contains('JPY', $got['other'], 'another fraction');
	pg_assert_contains('JPY', $got['first'], 'the first figure');
	pg_assert_same('', $got['made_whole']);
}

function test_whole_typed_box_and_mask()
{
	pg_assert_same('1999', pg_money_box(199900, 'JPY'), 'whole, no decimals');
	pg_assert_same(pg_format_input_amount(19.99), pg_money_box(1999, 'JPY'), 'a stored fraction is shown');
	pg_assert_same(pg_format_input_amount(1999), pg_money_box(199900, 'EUR'), 'two decimals as before');
	// The mask still takes a fraction: with no decimals "12.50" would be
	// read as 1250 and saved without a word.
	pg_assert_same('6', pg_money_box_mask('JPY')['data-inputmask-digits']);
	pg_assert_same('true', pg_money_box_mask('JPY')['data-inputmask-digitsOptional']);
	pg_assert_same(array('6', 'true', '2'), array(pg_money_box_mask('EUR')['data-inputmask-digits'], pg_money_box_mask('EUR')['data-inputmask-digitsOptional'], pg_money_box_mask('EUR')['data-inputmask-pgDecimals']), 'a third decimal can be typed, and the box is left with two');
	pg_assert_contains('data-inputmask-pgDecimals="2"', pg_money_box_mask_html('EUR'));
	pg_assert_contains('data-inputmask-digitsOptional="true"', pg_money_box_mask_html('KRW'));
	pg_assert_same('500', erp_money_input(50000, 'JPY'), 'the accounting boxes');
	pg_assert_same(erp_money_input(1999), erp_money_input(1999, 'JPY'), 'their stored fraction');
	pg_assert_same(erp_money_input(199900), erp_money_input(199900, 'EUR'));
}

function test_whole_typed_shop_forms()
{
	$code = '
$zone = array("base_rate" => 550, "primary_weight_rate" => 0, "secondary_weight_rate" => 0, "item_rate" => 0, "name" => "Asia");
$card = function ($mode, $values, $stored = null) { $form = new whole_typed_form($values + array("expiration_date" => "")); pg_gift_card_form_check($form, $mode, $stored); return $form->errors; };
$offer = function ($id) { return true; };
$out = array(
	"zone_new" => pg_zone_form_rate_errors(array("base_rate" => "5.50", "item_rate" => "5")),
	"zone_kept" => pg_zone_form_rate_errors(array("base_rate" => "5.50", "item_rate" => "5"), $zone),
	"zone_changed" => pg_zone_form_rate_errors(array("base_rate" => "5.75"), $zone),
	"zone_box" => pg_zone_quick_value("base_rate", array("base_rate" => 50000)),
	"card_new" => $card("add", array("amount" => "19.99")),
	"card_whole" => $card("add", array("amount" => "20")),
	"card_kept" => $card("edit", array("balance" => "19.99"), 1999),
	"card_changed" => $card("edit", array("balance" => "18.99"), 1999),
	"card_box" => pg_gift_card_quick_value(array("balance" => 50000), "balance"),
	"credit" => pg_credit_staff_issue_input("19.99", "", "Late", 1000)["error"],
	"credit_text" => pg_credit_staff_issue_error("fraction"),
	"credit_field" => pg_credit_staff_issue_field("fraction"),
	"referral" => pg_referral_settings_check(array("referral_reward" => "19.99", "referral_smallest" => "19.99"), $offer)["errors"],
	"referral_kept" => pg_referral_settings_check(array("referral_reward" => "19.99", "referral_smallest" => "500"), $offer, array("referral_reward" => "1999"))["errors"],
	"terms" => erp_account_price_terms_read(array("price" => "19.99", "discount" => ""), 0)["error"],
	"terms_kept" => erp_account_price_terms_read(array("price" => "19.99", "discount" => ""), 1999)["error"],
	"terms_api" => erp_account_price_terms_read(array("price" => "19.99", "discount" => ""))["error"],
	"terms_box" => erp_account_price_input(50000),
	"opening" => array_keys(erp_openings_read(array(7 => array("side" => "debit", "amount" => "19.99")), array(7 => array("id" => 7, "title" => "A", "currency" => BASE_CURRENCY_CODE)), "2026-01-01", BASE_CURRENCY_CODE, function () { return null; })["errors"]),
);';

	$yen = whole_typed_test_shop('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_same(array('base_rate'), array_keys($yen['zone_new']), 'a new zone');
	pg_assert_contains('JPY', $yen['zone_new']['base_rate']);
	pg_assert_same(array(), $yen['zone_kept'], 'an old rate left as it was');
	pg_assert_same(array('base_rate'), array_keys($yen['zone_changed']));
	pg_assert_same('500', $yen['zone_box']);
	pg_assert_contains('JPY', $yen['card_new']['amount'] ?? '');
	pg_assert_same(array(), $yen['card_whole']);
	pg_assert_same(array(), $yen['card_kept']);
	pg_assert_contains('JPY', $yen['card_changed']['balance'] ?? '');
	pg_assert_same('500', $yen['card_box']);
	pg_assert_same('fraction', $yen['credit']);
	pg_assert_contains('JPY', $yen['credit_text']);
	pg_assert_same('credit_amount', $yen['credit_field']);
	pg_assert_same(array('referral_reward' => 'reward_fraction', 'referral_smallest' => 'smallest_fraction'), $yen['referral']);
	pg_assert_same(array(), $yen['referral_kept']);
	pg_assert_contains('JPY', $yen['terms']);
	pg_assert_same('', $yen['terms_kept']);
	pg_assert_same('', $yen['terms_api'], 'the API stores what it is sent');
	pg_assert_same('500.00', $yen['terms_box'], 'as the price box writes itself out');
	pg_assert_same(array(7), $yen['opening']);

	$euro = whole_typed_test_shop('EUR', $code);
	pg_assert_same(array(), $euro['zone_new'], 'a shop with cents is not asked anything');
	pg_assert_same(array(), $euro['card_new']);
	pg_assert_same('', $euro['credit']);
	pg_assert_same(array(), $euro['referral']);
	pg_assert_same('', $euro['terms']);
	pg_assert_same(array(), $euro['opening']);
	pg_assert_same('500.00', str_replace(',', '.', $euro['zone_box']));
}

// The API shares _pg_offer_validate() and stores what it is sent, so the
// editor asks for whole amounts apart from it.
function test_whole_typed_offer_editor()
{
	$code = '
require_once PG_FUNCTIONS_DIR . "/edit_offer_f.php";
$offer = function ($subtotal, $value, $tier, $trigger, $upsell = 1) {
	return array(
		"offer" => array("id" => 5, "upsell" => array("enabled" => $upsell, "trigger_subtotal" => $trigger)),
		"conditions" => array(array("type" => "products"), array("type" => "subtotal", "amount" => $subtotal)),
		"actions" => array(
			array("id" => 9, "unit" => "amount", "value" => $value, "tiers" => array()),
			array("id" => 0, "unit" => "percent", "value" => 5, "tiers" => array(array("min" => $tier, "percent" => 5)))),
	);
};
$out = array(
	"new" => _pg_offer_fraction_errors($offer(1999, 1999, 1999, 1999), null),
	"whole" => _pg_offer_fraction_errors($offer(2000, 2000, 2000, 2000), null),
	"kept" => _pg_offer_fraction_errors($offer(1999, 1999, 1999, 1999), $offer(1999, 1999, 1999, 1999)),
	"changed" => _pg_offer_fraction_errors($offer(1999, 1950, 1999, 1999), $offer(1999, 1999, 1999, 1999)),
	"upsell_off" => _pg_offer_fraction_errors($offer(2000, 2000, 2000, 1999, 0), null),
);';
	$yen = whole_typed_test_shop('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_same(array('offer.upsell.trigger_subtotal', 'conditions.1.amount', 'actions.0.value', 'actions.1'), array_keys($yen['new']));
	pg_assert_contains('JPY', $yen['new']['conditions.1.amount']);
	pg_assert_same(array(), $yen['whole']);
	pg_assert_same(array(), $yen['kept'], 'an old offer still saves');
	pg_assert_same(array('actions.0.value'), array_keys($yen['changed']));
	pg_assert_same(array(), $yen['upsell_off'], 'a box that is not shown is not asked');
	pg_assert_same(array(), whole_typed_test_shop('EUR', $code)['new']);

	// An empty amount box of the editor shows "0", not "0.00".
	pg_assert_contains("(C.money_decimals === 0) ? '0' : '0' +", file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/offer_editor.js'));
}

function test_whole_typed_products_and_shipping()
{
	$code = 'require_once PG_FUNCTIONS_DIR . "/product_builder.php";
$columns = pg_pb_quick_edit_more_fields();
$money = "";
foreach ($columns as $key => $field) { if ($field["kind"] === "money") { $money = $key; break; } }
$quick = function ($value, $stored) use ($columns, $money) {
	return pg_pb_quick_more_change($money, $value, array($columns[$money]["column"] => $stored), $columns, true)["message"];
};
$rows = function ($price) { return array(array("name" => "A-1", "price" => $price)); };
$ship = function ($value, $stored = null) { return pg_shipping_method_form_amount_error("item_rate", "Item Rate", $value, $stored); };
$markets = array(3 => array("name" => "Japan", "currency_code" => "JPY"), 5 => array("name" => "Europe", "currency_code" => "EUR"));
$out = array(
	"variant" => pg_pb_variant_prices_problem($rows("19.99")), "variant_whole" => pg_pb_variant_prices_problem($rows("1999")),
	"variant_kept" => pg_pb_variant_prices_problem($rows("19.99"), 1999),
	"cell" => $money === "" ? null : $quick("19.99", 500), "cell_kept" => $money === "" ? null : $quick("19.99", 1999),
	"ship" => $ship("4.50"), "ship_kept" => $ship("4.50", "450"), "ship_whole" => $ship("450"),
	"import" => pg_products_import_row_prices(array("A-1", "19.99", "20"), array("price" => 1, "extra_shipping_cost" => 2)),
	"markets" => pg_market_prices_whole(array(3 => 1999, 5 => 1999), $markets),
	"market_typed" => pg_market_prices_posted(array(
		"market_price_drawn_3" => 1, "market_price_3" => "19.99", "market_price_was_3" => "5",
		"market_price_drawn_5" => 1, "market_price_5" => "19.99", "market_price_was_5" => "5"), $markets),
	"market_kept" => pg_market_prices_posted(array(
		"market_price_drawn_3" => 1, "market_price_3" => "19.99", "market_price_was_3" => "19.99"), $markets),
);';
	$yen = whole_typed_test_shop('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_contains('A-1: Unit Price: ', $yen['variant']);
	pg_assert_contains('JPY', $yen['variant']);
	pg_assert_same('', $yen['variant_whole']);
	pg_assert_same('', $yen['variant_kept'], 'the price it has already');
	pg_assert_contains('JPY', $yen['cell']);
	pg_assert_same('', $yen['cell_kept']);
	pg_assert_contains('JPY', $yen['ship']['item_rate'] ?? '');
	pg_assert_same(array(), $yen['ship_kept']);
	pg_assert_same(array(), $yen['ship_whole']);
	pg_assert_same(array('price' => 2000, 'extra_shipping_cost' => 2000), $yen['import']['prices'], 'the import rounds');
	pg_assert_same(true, $yen['import']['rounded'], 'and says so');

	foreach (array('JPY' => $yen, 'EUR' => whole_typed_test_shop('EUR', $code)) as $base => $got) {
		pg_assert_same(array('prices' => array(3 => 2000, 5 => 1999), 'rounded' => true), $got['markets'], $base . ': by the market\'s currency');
		pg_assert_same(array(5 => 1999), $got['market_typed']['prices'], $base);
		pg_assert_same(1, count($got['market_typed']['fractions']), $base);
		pg_assert_contains('JPY', $got['market_typed']['fractions'][0], $base);
		pg_assert_same(array(), $got['market_kept']['fractions'], $base . ': a price nobody changed');
	}

	pg_assert_same('', $got['variant'], 'a shop with cents is not asked anything');
	pg_assert_same('', $got['cell']);
	pg_assert_same(array(), $got['ship']);
	pg_assert_same(array('prices' => array('price' => 1999, 'extra_shipping_cost' => 2000), 'refused' => false, 'too_large' => false, 'rounded' => false), $got['import']);
}

// A currency with three decimals is kept in hundredths like the others: two
// decimals are taken and the box shows three
// (three_decimal_currencies_test.php).
function test_whole_typed_three_decimals_are_not_refused()
{
	$got = whole_typed_test_shop('KWD', 'require_once PG_FUNCTIONS_DIR . "/product_builder.php";
$out = array(
	"cents" => pg_money_fraction_refusal("Price", 125, "KWD"),
	"typed" => pg_pb_variant_prices_problem(array(array("name" => "A-1", "price" => "1.25"))),
	"box" => pg_money_box(125, "KWD"),
);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('cents' => '', 'typed' => '', 'box' => '1.250'), str_replace(',', '.', $got));
}

function test_whole_typed_refund_screens_ask_in_the_order_currency()
{
	// View Order's refund and the Site API's share one check.
	$order = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
	$return = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');
	$receipt = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_receipt.php');

	pg_assert_contains("pg_money_fraction_refusal(lang('Refund Amount'), \$plan['cents'], pg_order_amount_currency(\$order, BASE_CURRENCY_CODE), \$plan['remaining'], ", $order);
	pg_assert_same(false, strpos($order, "'vars' => array(pg_format_number(\$done['cents'] / 100, 2)"), 'the log line has the currency\'s decimals');
	pg_assert_contains("pg_money_fraction_refusal(lang('Amount to refund'), \$cents, \$refund_currency, ", $return);
	pg_assert_contains("pg_order_amount_currency(\$refund_asked['order'], BASE_CURRENCY_CODE)", $return);
	pg_assert_contains("pg_money_fraction_refusal(lang('Amount'), erp_kurus(", $receipt);
}

// Prices the panel works out (a bulk change, a variant rule) come out whole,
// a typed amount with a fraction is refused, and a group's minimum order is
// asked the same. The shops are a yen, a euro, a lira and a dinar one.
function test_whole_typed_worked_out_prices_and_minimum_order()
{
	$code = '
require_once PG_FUNCTIONS_DIR . "/includes/explorer/handle_products_bulk.php";
if (!function_exists("ws_change_current_value")) {
	function ws_change_current_value($field, $record) { return $record["price"]; }
	function ws_change_value($field, $value) { return $value; }
}
require_once PG_FUNCTIONS_DIR . "/includes/workspace/bulk.php";
$step = pg_shop_money_step();
$bulk = function ($price, $method, $value) use ($step) { return pg_bulk_price_change($price, $method, $value, $step)["price"]; };
$list = function ($price, $method, $value) use ($step) { return pg_explorer_bulk_product_new_price($price, $method, $value, $step); };
$ws = function ($price, $operation, $value, $round = "") { return ws_bulk_new_value(array("operation" => $operation, "value" => $value, "round" => $round), array("money", 2147483647, "Price", "price"), array("id" => 1, "price" => $price)); };
$typed = function ($method, $value) { return pg_products_mass_price_refusal($method, pg_products_mass_price_value($method, $value)); };
$rules = array("attributes" => array(array("attribute_id" => 3, "mode" => "adjust", "options" => array(array("option_id" => 7, "percent" => 10.0)))));
$out = array(
	"up" => $bulk(199900, "4", 10.0), "down" => $bulk(199900, "3", 12.5), "list_up" => $list(199900, "increase_percent", 10.0),
	"list_down" => $list(199900, "decrease_percent", 12.5), "ws_up" => $ws(199900, "percent", 10.0), "ws_down" => $ws(199900, "percent", -12.5),
	"ws_whole" => $ws(199900, "percent", 10.0, "whole"), "ws_nothing" => $ws(100, "percent", -60.0),
	"rule" => pg_variant_price_compute(199900, $rules, array(3 => 7), $step)["cents"],
	"rule_none" => pg_variant_price_compute(1999, $rules, array(3 => 8), $step)["cents"],
	"typed" => $typed("2", "19.99"), "typed_whole" => $typed("1", "20"), "typed_percent" => $typed("4", "12.5"), "typed_none" => $typed("1", ""),
	"typed_word" => pg_products_mass_price_refusal("decrease", pg_explorer_bulk_price_value("decrease", "19.99")),
	"note" => pg_products_mass_price_note("2", 50000),
	"minimum" => pg_minimum_order_refusal(pg_minimum_order_posted("19.99")), "minimum_whole" => pg_minimum_order_refusal(pg_minimum_order_posted("20")),
	"minimum_none" => pg_minimum_order_refusal(pg_minimum_order_posted("")), "minimum_kept" => pg_minimum_order_refusal(1999, 1999),
	"minimum_other" => pg_minimum_order_refusal(1950, 1999), "minimum_small" => pg_minimum_order_refusal(pg_minimum_order_posted("0.4")),
	"minimum_range" => pg_minimum_order_refusal(null),
);';
	$yen = whole_typed_test_shop('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_same(array(219900, 174900), array($yen['up'], $yen['down']), 'Edit Products');
	pg_assert_same(array(219900, 174900), array($yen['list_up'], $yen['list_down']), 'the Catalog Manager');
	pg_assert_same(array(219900, 174900), array($yen['ws_up'], $yen['ws_down']), 'the Workspace');
	pg_assert_same(null, $yen['ws_nothing'], 'a price that would round to nothing stays');
	pg_assert_same(219900, $yen['rule'], 'a variant rule');
	pg_assert_same(1999, $yen['rule_none'], 'no rule for the option: the price as it was sent');
	pg_assert_contains('JPY', $yen['typed']);
	pg_assert_contains('JPY', $yen['typed_word']);
	pg_assert_same('', $yen['typed_whole']);
	pg_assert_same('', $yen['typed_percent'], 'a percentage may have a fraction');
	pg_assert_same('price raised by ¤500', $yen['note']);
	pg_assert_contains('JPY', $yen['minimum']);
	pg_assert_contains('JPY', $yen['minimum_other']);
	pg_assert_contains('JPY', $yen['minimum_small']);
	pg_assert_same(array('', '', ''), array($yen['minimum_whole'], $yen['minimum_none'], $yen['minimum_kept']));
	pg_assert_contains('from 1 to', $yen['minimum_range']);

	foreach (array('EUR', 'TRY', 'KWD') as $base) {
		$got = whole_typed_test_shop($base, $code);
		pg_assert_same(array(219890, 174913), array($got['up'], $got['down']), $base);
		pg_assert_same(array(219890, 174913), array($got['list_up'], $got['list_down']), $base);
		pg_assert_same(array(219890, 219900), array($got['ws_up'], $got['ws_whole']), $base);
		pg_assert_same(219890, $got['rule'], $base);
		pg_assert_same(array('', '', '', ''), array($got['typed'], $got['typed_word'], $got['minimum'], $got['minimum_small']), $base);
		pg_assert_same('Enter an amount for the price change.', $got['typed_none'], $base);
		pg_assert_contains('0.01', str_replace(',', '.', $got['minimum_range']), $base);
	}
}

// The screens ask the helpers above, and their boxes have the decimals of the
// shop's currency.
function test_whole_typed_bulk_and_minimum_order_screens()
{
	$read = function ($file) { return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file); };

	pg_assert_contains('pg_products_mass_price_refusal($edit_change_price_method, $price_value, ', $read('edit_products.php'));
	pg_assert_contains("pg_bulk_price_change(\$row['price'], \$edit_change_price_method, \$price_value, pg_shop_money_step())", $read('edit_products.php'));
	pg_assert_contains('name="edit_price_value" inputmode="decimal" class="form-control"<?=pg_money_box_mask_html(pg_shop_currency_code())?>', $read('includes/templates/edit_products.php'));
	pg_assert_contains('$bulk_price_method, $bulk_price_value, pg_shop_money_step())', $read('includes/explorer/handle_products_bulk.php'));
	pg_assert_contains("pg_money_fraction_refusal(lang('Price'), \$quick_number, pg_shop_currency_code(), \$quick_row['price'], \$quick_value)", $read('includes/explorer/handle_catalog_edit.php'));
	pg_assert_contains('pg_variant_price_compute($base_cents, $rules, $selection, pg_shop_money_step())', $read('includes/fn/ecommerce.php'));
	pg_assert_contains('(applied && (cfg.moneyDecimals === 0)) ? 100 : 1', $read('assets/js/product_builder.js'), 'the preview of a variant rule');
	pg_assert_contains('pg_minimum_order_refusal($minimum_order_posted, pg_minimum_order_of_group($id), ', $read('edit_contact_group.php'));
	pg_assert_contains('pg_money_box($minimum_order_stored, pg_shop_currency_code())', $read('edit_contact_group.php'));
	pg_assert_contains('pg_money_box_mask(pg_shop_currency_code())', $read('includes/fn/minimum_order.php'));
}
