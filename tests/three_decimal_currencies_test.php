<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currencies counted in thousandths (Kuwaiti and Tunisian
 * dinar and their like): an amount is kept to two decimals, a third one
 * other than 0 is refused by name at every box, "1.250" is taken, and an
 * amount prints with three (pg_currency_thousandths() in
 * includes/fn/order_currency.php, its callers and their JavaScript twins).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in a fresh PHP of a shop whose own currency is $base and whose
// site language writes 1,234.56 as $sample; returns what it puts in $out,
// null without exec().
function three_decimals_shop($base, $sample, $code)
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
$sample = ' . var_export($sample, true) . ';
function lang($text) { global $sample; if ($text === "1,234.56") { return $sample; } return is_array($text) ? str_replace(array("{var:1}", "{var:2}", "{var:3}", "{var:4}"), (array) $text["vars"], $text["string"]) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function e($value) { return addslashes((string) $value); }
function db_q($sql, $params = array()) { return false; }
function db_item($sql) { return array(); }
function db_items($sql) { return array(); }
function db_value($sql) { return ""; }
function pg_config_text($name) { return ""; }
function erp_account_opening_refusal($opening) { return ""; }
function pg_schema_has($table, $column = null) { return true; }
function pg_schema_column_type($table, $column) { return "bigint(20)"; }
class three_decimals_form {
	public $values; public $errors = array();
	function __construct($values) { $this->values = $values; }
	function get_field_value($field) { return $this->values[$field] ?? ""; }
	function validate_required_field($field, $message) { }
	function check_field_error($field) { return isset($this->errors[$field]); }
	function mark_error($field, $message = "", $heading = true) { $this->errors[$field] = $message; }
}
';

	foreach (array('fn/order_currency.php', 'fn/forms.php', 'fn/ecommerce.php', 'fn/minimum_order.php', 'fn/referral.php', 'fn/store_credit_staff.php', 'forms/zone_form.php', 'forms/gift_card_form.php', 'fn/gift_card_list_edit.php', 'fn/zone_list_edit.php', 'erp/money.php', 'erp/fx.php', 'erp/price_lists.php', 'fn/erp_openings.php', 'fn/market_prices.php', 'fn/markets.php', 'fn/marketplace_pricing_settings.php', 'fn/donation_amount.php', 'forms/shipping_method_form.php') as $name) {
		$script .= 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/' . $name, true) . ";\n";
	}

	$script .= '$out = null;' . "\n" . $code . "\n" . 'echo "\n@@" . json_encode($out);';
	$file = tempnam(sys_get_temp_dir(), 'pgthree');
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$text = implode("\n", $lines);
	$at = strrpos($text, '@@');
	pg_assert_true($at !== false, 'the shop answered: ' . substr($text, 0, 600));

	return json_decode(substr($text, (int) $at + 2), true);
}

// Equal as numbers: JSON makes 125.0 an integer.
function pg_assert_loose($expected, $actual, $label = '')
{
	pg_assert_same(json_encode($expected), json_encode($actual), $label);
}

// Kuwait writes a decimal point and Tunisia, in French, a decimal comma.
function three_decimals_shops($code)
{
	return array(
		'KWD' => three_decimals_shop('KWD', '1,234.56', '$m = ".";' . $code),
		'TND' => three_decimals_shop('TND', '1 234,56', '$m = ",";' . $code),
	);
}

// A box of the accounting screens is filled as the site writes money, and the
// figure it shows is read back.
function test_accounting_box_follows_the_site_separators()
{
	foreach (array('1.234,56' => '1.048,92', '1,234.56' => '1,048.92', '1 234,56' => "1\u{00A0}048,92") as $sample => $shown) {
		$got = three_decimals_shop('TRY', $sample, '$out = array(erp_money_input(104892, "TRY"), erp_kurus(erp_money_input(104892, "TRY"), "TRY"), erp_kurus("1048,92", "TRY"), erp_kurus("1048.92", "TRY"));');

		if ($got === null) {
			return;
		}

		pg_assert_same(array($shown, 104892, 104892, 104892), $got, $sample);
	}
}

function test_three_decimals_typed_amounts()
{
	$code = '
$ask = function ($typed) { return pg_money_fraction_refusal("Price", (int) round(pg_parse_amount($typed) * 100), BASE_CURRENCY_CODE, null, $typed); };
$out = array();
foreach (array("1{$m}250", "1{$m}25", "1{$m}2550", "12{$m}500", "125", "0{$m}500") as $typed) { $out["taken"][] = array(pg_parse_amount($typed), $ask($typed)); }
foreach (array("1{$m}255", "1{$m}005", "-3{$m}001", "0{$m}999", "1{$m}2501") as $typed) { $out["refused"][] = $ask($typed); }
$out["kurus"] = array(erp_kurus("1{$m}250"), erp_kurus("1{$m}250", "EUR"), erp_kurus("-1{$m}250"));
$out["reads_back"] = array(pg_parse_amount(pg_money_box(125, BASE_CURRENCY_CODE)), erp_kurus(erp_money_input(125, BASE_CURRENCY_CODE)), pg_parse_amount(pg_money_box(123456789, BASE_CURRENCY_CODE)));
$out["box"] = array(pg_money_box(125, BASE_CURRENCY_CODE), pg_money_box_mask(BASE_CURRENCY_CODE)["data-inputmask-digits"]);
';

	foreach (three_decimals_shops($code) as $base => $got) {
		if ($got === null) {
			return;
		}

		$mark = ($base === 'KWD') ? '.' : ',';
		pg_assert_loose(array(array(1.25, ''), array(1.25, ''), array(1.255, $got['taken'][2][1]), array(12.5, ''), array(125, ''), array(0.5, '')), $got['taken'], $base);
		pg_assert_contains('enter 1' . $mark . '25, not 1' . $mark . '255', $got['taken'][2][1], $base . ': a fourth digit does not hide the third');
		pg_assert_contains('enter 1' . $mark . '25, not 1' . $mark . '255', $got['refused'][0], $base);
		pg_assert_contains($base, $got['refused'][0], $base . ': the currency is named');
		pg_assert_contains('enter 1' . $mark . '00, not 1' . $mark . '005', $got['refused'][1], $base);
		pg_assert_contains('enter -3' . $mark . '00, not -3' . $mark . '001', $got['refused'][2], $base);
		pg_assert_contains('enter 0' . $mark . '99, not 0' . $mark . '999', $got['refused'][3], $base);
		pg_assert_true($got['refused'][4] !== '', $base);
		pg_assert_same(array(125, 125000, -125), $got['kurus'], $base . ': another currency reads as before');
		pg_assert_loose(array(1.25, 125, 1234567.89), $got['reads_back'], $base . ': a filled box is read as what it shows');
		pg_assert_same(array('1' . $mark . '250', '3'), $got['box'], $base);
	}

	foreach (array('TRY' => '1.234,56') as $base => $sample) {
		$got = three_decimals_shop($base, $sample, '$m = pg_number_separators()["decimal"];' . $code);

		foreach ($got['refused'] as $refusal) {
			pg_assert_contains('has more than two decimals.', $refusal, $base . ' has the plain sentence, not the one of a currency counted in thousandths');
		}

		pg_assert_same('6', $got['box'][1], $base . ': the box takes a third decimal, for the refusal to name');
	}
}

// How the same four texts are read: by the site's language alone, in every
// currency, so a shop with two decimals or none reads them as it always did.
// Only a dinar's box writes its amount so that the text and the reading meet.
function test_three_decimals_reading_table()
{
	$code = '
$out = array();
foreach (array("1.250", "1,250", "1.250,00", "0,125") as $typed) {
	$out["read"][] = pg_parse_amount($typed);
	$out["asked"][] = pg_money_fraction_refusal("Price", (int) round(pg_parse_amount($typed) * 100), BASE_CURRENCY_CODE, null, $typed) !== "";
	$out["command"][] = ws_command_parse_amount($typed);
	$out["dinar_box"][] = pg_money_fraction_refusal("Price", 0, "KWD", null, $typed) !== "";
	$out["euro_box"][] = pg_money_fraction_refusal("Price", 0, "EUR", null, $typed) !== "";
}
foreach (array("", "-", "12", "-1.250", "1.250.000", "1,234.56", "1 250,5", "1234.567", "12,5,0", ".5", "KD 7.5", "1.2505") as $typed) { $out["others"][] = pg_parse_amount($typed); }
$markets = array(3 => array("name" => "Gulf", "currency_code" => "BHD"), 5 => array("name" => "Europe", "currency_code" => "EUR"));
$typed = "1" . pg_number_separators()["decimal"] . "255";
foreach (array(3, 5) as $id) { $out["market"][] = count(pg_market_prices_posted(array("market_price_drawn_" . $id => 1, "market_price_" . $id => $typed, "market_price_was_" . $id => ""), $markets)["fractions"]); }
require_once PG_FUNCTIONS_DIR . "/includes/workspace/changes.php";
require_once PG_FUNCTIONS_DIR . "/includes/workspace/change_measures.php";
require_once PG_FUNCTIONS_DIR . "/includes/workspace/quick_edit.php";
$out["card"] = array_map(function ($code) { return ws_quick_edit_field_meta("product", "price", array("money", 100, "Price", "price"), $code)["thousandths"]["decimal"] ?? ""; }, array("", "KWD", "EUR"));
';
	$code = 'require_once PG_FUNCTIONS_DIR . "/product_builder.php"; require_once PG_FUNCTIONS_DIR . "/includes/workspace/commands.php";' . $code;
	$point = array(1.25, 1250, 1250, 0.125);
	$comma = array(1250, 1.25, 1250, 0.125);
	$others = array(0, 0, 12, -1.25, 1250000, 1234.56, 1250.5, 1234.567, 1250, 0.5, 7.5, 1.2505);
	$others_comma = array_replace($others, array(3 => -1250));
	$last = array(false, false, false, true);
	$rows = array(
		// currency, a number as the language writes it, read, refused, /price, others
		array('USD', '1,234.56', $point, $last, array(125, 125000, 125000, null), $others),
		array('TRY', '1.234,56', $comma, $last, array(125000, 125, 125000, null), $others_comma),
		array('JPY', '1,234.56', $point, array(true, false, false, true), array(125, 125000, 125000, null), $others),
		array('JPY', '1.234,56', $comma, array(false, true, false, true), array(125000, 125, 125000, null), $others_comma),
		array('KWD', '1,234.56', $point, $last, array(125, 125000, 125000, null), $others),
		array('TND', '1.234,56', $comma, $last, array(125000, 125, 125000, null), $others_comma),
	);

	foreach ($rows as $row) {
		list($base, $sample, $read, $refused, $command, $rest) = $row;
		$got = three_decimals_shop($base, $sample, $code);

		if ($got === null) {
			return;
		}

		$name = $base . ' in ' . $sample;
		pg_assert_loose($read, $got['read'], $name);
		pg_assert_same($refused, $got['asked'], $name . ': refused');
		pg_assert_same($command, $got['command'], $name . ': /price');
		pg_assert_loose($rest, $got['others'], $name . ': other texts');
		pg_assert_same(array($last, $last), array($got['dinar_box'], $got['euro_box']), $name . ': 0,125 is refused in every currency');
		pg_assert_same(array(1, 1), $got['market'], $name . ': a market price too');
		$mark = substr($sample, -3, 1);
		pg_assert_same(array(in_array($base, array('KWD', 'TND'), true) ? $mark : '', $mark, ''), $got['card'], $name . ': the record card');
	}
}

// The record card's money box reads an amount by the site's decimal mark and
// refuses a third decimal other than 0.
function test_three_decimals_record_card_box()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')
		|| (preg_match('/^    function typedNumber\(.*?^    }$/ms', $source, $match) !== 1)) {
		return;
	}

	$typed = array('1.250', '1,250', '1.250,00', '0,125', '0.500', '1.255', '1,234.500', '1.250.000', '12.5', '1.0850', '1.0800');
	$file = tempnam(sys_get_temp_dir(), 'pgthree');
	file_put_contents($file, $match[0] . "\nconsole.log(JSON.stringify(['.', ','].map(function (box) { return "
		. json_encode($typed) . ".map(function (text) { return typedNumber(text, 'money', box); }); })));");
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	pg_assert_same(array(
		array('1.25', '1250', '1250.00', null, '0.50', null, '1234.50', '1250000', '12.5', null, '1.08'),
		array('1250', '1.25', '1250.00', null, '0.50', '1255', '1234.50', '1250000', '12.5', null, '1.08'),
	), json_decode(implode("\n", $lines), true), implode("\n", array_slice($lines, 0, 5)));
}

function test_three_decimals_panel_doors()
{
	$code = '
require_once PG_FUNCTIONS_DIR . "/product_builder.php";
require_once PG_FUNCTIONS_DIR . "/edit_offer_f.php";
$card = function ($values) { $form = new three_decimals_form($values + array("expiration_date" => "")); pg_gift_card_form_check($form, "add", null); return $form->errors; };
$offer = function ($id) { return true; };
$columns = pg_pb_quick_edit_more_fields();
$money = "";
foreach ($columns as $key => $field) { if ($field["kind"] === "money") { $money = $key; break; } }
$markets = array(3 => array("name" => "Gulf", "currency_code" => "BHD"), 5 => array("name" => "Europe", "currency_code" => "EUR"));
$posted = function ($typed, $was) use ($markets) {
	return pg_market_prices_posted(array("market_price_drawn_3" => 1, "market_price_3" => $typed, "market_price_was_3" => $was), $markets);
};
$out = array();
// An account price takes four decimals: its bad one has five.
foreach (array("bad" => "1{$m}255", "good" => "1{$m}250") as $name => $typed) {
	$out[$name] = array(
		"zone" => pg_zone_form_rate_errors(array("base_rate" => $typed)),
		"card" => $card(array("amount" => $typed)),
		"credit" => pg_credit_staff_issue_input($typed, "", "Late", 1000)["error"],
		"referral" => pg_referral_settings_check(array("referral_reward" => $typed, "referral_smallest" => $typed), $offer)["errors"],
		"terms" => erp_account_price_terms_read(array("price" => $typed . (($name === "bad") ? "55" : ""), "discount" => ""), 0)["error"],
		"api_terms" => erp_account_price_terms_read(array("price" => $typed . (($name === "bad") ? "55" : ""), "discount" => ""))["error"],
		"opening" => array_keys(erp_openings_read(array(7 => array("side" => "debit", "amount" => $typed)), array(7 => array("id" => 7, "title" => "A", "currency" => BASE_CURRENCY_CODE)), "2026-01-01", BASE_CURRENCY_CODE, function () { return null; })["errors"]),
		"variant" => pg_pb_variant_prices_problem(array(array("name" => "A-1", "price" => $typed))),
		"cell" => pg_pb_quick_more_change($money, $typed, array($columns[$money]["column"] => 500), $columns, true)["message"],
		"ship" => pg_shipping_method_form_amount_error("item_rate", "Item Rate", $typed, null),
		"own_price" => mp_pricing_listing_parse($typed, 0, "trendyol")["error"],
		"fixed" => mp_pricing_settings_parse(array("pr_fixed" => $typed), array())["errors"],
	);
}
$out["market"] = array($posted("1{$m}255", ""), $posted("1{$m}250", ""));
$offer = function ($minor) { return array("offer" => array("upsell" => array("enabled" => 1, "trigger_subtotal" => $minor)), "conditions" => array(array("type" => "subtotal", "amount" => $minor)), "actions" => array(array("unit" => "amount", "value" => $minor, "tiers" => array(array("min" => $minor)))), ); };
$out["offer"] = array(array_keys(_pg_offer_thousandth_errors($offer(125.5))), _pg_offer_thousandth_errors($offer(125)));
$out["file"] = array(pg_money_cell_refusal("Price", "1.255", BASE_CURRENCY_CODE), pg_money_cell_refusal("Price", "1.250", BASE_CURRENCY_CODE));
';

	foreach (three_decimals_shops($code) as $base => $got) {
		if ($got === null) {
			return;
		}

		foreach ($got['bad'] as $door => $answer) {
			pg_assert_true(!empty($answer), $base . ': ' . $door . ' refuses a third decimal');
			pg_assert_true(empty($got['good'][$door]), $base . ': ' . $door . ' takes one that is 0: ' . json_encode($got['good'][$door]));
		}

		pg_assert_contains('two decimals', $got['bad']['zone']['base_rate'], $base);
		pg_assert_contains('two decimals', $got['bad']['variant'], $base);
		pg_assert_contains('BHD', $got['market'][0]['fractions'][0] ?? '', $base . ': a market is asked in its own currency');
		pg_assert_same(array(), $got['market'][1]['fractions'], $base);
		pg_assert_same(array(3 => 125), $got['market'][1]['prices'], $base);
		pg_assert_same(array('offer.upsell.trigger_subtotal', 'conditions.0.amount', 'actions.0.value', 'actions.0'), $got['offer'][0], $base);
		pg_assert_same(array(), $got['offer'][1], $base);
		pg_assert_true(($got['file'][0] !== '') && ($got['file'][1] === ''), $base . ': a file writes a point in every language');
	}

	$lira = three_decimals_shop('TRY', '1.234,56', '$m = ",";' . $code);

	// The ERP's own reader takes 1,255 for 1,255.00 (erp_kurus()).
	unset($lira['good']['api_terms']);

	foreach ($lira['good'] as $door => $answer) {
		pg_assert_true(empty($answer) && !empty($lira['bad'][$door]), 'a lira shop refuses the third decimal too: ' . $door);
	}
}

function test_three_decimals_print()
{
	$code = '$out = array(
	"base" => pg_format_money(1.25, BASE_CURRENCY_SYMBOL), "round" => pg_money_figure(1.256, BASE_CURRENCY_CODE), "big" => prepare_amount(3300),
	"erp" => erp_money_out_currency(125, BASE_CURRENCY_CODE), "lira" => erp_money_out_currency(125, "TRY"), "yen" => pg_money_decimals(3300, "JPY"),
	"format" => json_decode(pg_money_format_json(), true)["base"]["decimals"], "step" => pg_currency_minor_step(BASE_CURRENCY_CODE), "stored" => pg_currency_decimals(BASE_CURRENCY_CODE),
	"note" => pg_currency_thousandths_note());';
	$shops = three_decimals_shops($code);

	if ($shops['KWD'] === null) {
		return;
	}

	pg_assert_same('¤1.250', $shops['KWD']['base']);
	pg_assert_same('¤1,250', $shops['TND']['base']);
	pg_assert_same('1.260', $shops['KWD']['round'], 'the third decimal is always 0');
	pg_assert_contains('3,300.000', $shops['KWD']['big']);

	foreach ($shops as $base => $got) {
		$mark = ($base === 'KWD') ? '.' : ',';
		pg_assert_contains('1' . $mark . '250', $got['erp'], $base);
		pg_assert_same(0, preg_match('/1.250/', $got['lira']), $base . ': the lira beside it');
		pg_assert_same(array(0, 3, 1, 2), array($got['yen'], $got['format'], $got['step'], $got['stored']), $base . ': stored in hundredths as before');
		pg_assert_contains('1' . $mark . '250 can be entered, 1' . $mark . '255 cannot', $got['note'], $base);
	}
}

// The country table of the setup names the decimals of ISO 4217; its rows
// with three are the currencies of the one list.
function test_three_decimals_one_list()
{
	$countries = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/countries.php');
	preg_match_all("/'([A-Z]{3})' => array\('name' [^\n]*'decimals' => 3/", $countries, $rows);
	$codes = array_values(array_unique($rows[1]));
	sort($codes);
	pg_assert_same(pg_currency_thousandths_codes(), $codes);

	foreach (array('includes/api/resources/meta.php', 'includes/erp/remainder.php') as $file) {
		pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), "'KWD'"), $file);
	}
}

function test_three_decimals_scripts()
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return;
	}

	$kuwait = array('decimal' => '.', 'thousands' => ',', 'symbol' => 'KD', 'suffix' => '', 'rate' => 1, 'decimals' => 3, 'whole' => false, 'base' => array('symbol' => 'KD', 'code' => 'KWD', 'decimals' => 3));
	$tunis = array('decimal' => ',', 'thousands' => ' ', 'symbol' => 'DT', 'base' => array('symbol' => 'DT', 'code' => 'TND', 'decimals' => 3)) + $kuwait;
	$cases = array(
		array($kuwait, 3300, 'KD', '', 'KD3,300.000'),
		array($kuwait, 1.256, 'KD', '', 'KD1.260'),
		array($tunis, 1234.5, 'DT', '', 'DT1 234,500'),
		array(array('symbol' => '€', 'suffix' => ' EUR', 'decimals' => 2) + $kuwait, 3300, '€', ' EUR', '€3,300.00 EUR'),
	);

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script);
		$start = strpos($source, 'function software_number_separator(');
		$js = 'var software_money_format;' . substr($source, $start, strpos($source, 'function software_parse_money(') - $start) . "\n"
			. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { software_money_format = c[0]; return software_format_money(c[1], c[2], c[3]); })));';
		$file = tempnam(sys_get_temp_dir(), 'pgthree');
		file_put_contents($file, $js);
		$lines = array();
		exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
		unlink($file);
		pg_assert_same(array_column($cases, 4), json_decode(implode("\n", $lines), true), $script . ': ' . implode("\n", array_slice($lines, 0, 5)));
	}
}

// The setup's summary holds the sentence hidden and shows it by the currency
// code of the chosen country, not by the currency's name.
function test_three_decimal_currencies_setup_summary_tells_the_limit()
{
	pg_assert_contains('.attr("data-codes").split(" ").indexOf(country.code) < 0', pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'));

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$data = array(
		'countries' => array('KW' => array('KWD', 'Asia/Kuwait', 0)),
		'currencies' => array('KWD' => 'Kuwaiti Dinar'),
		'places' => array('Asia/Kuwait' => 'Kuwait'),
		'sentences' => array('{currency}, {place}'),
	);
	$file = tempnam(sys_get_temp_dir(), 'pg3d');
	file_put_contents($file, 'var win = {}; var doc = { readyState: "loading", addEventListener: function () {} };'
		. 'new Function("window", "document", ' . json_encode((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_install.js')) . ')(win, doc);'
		. 'var start = win.PGInstall.countryLine(' . json_encode($data) . ', "KW", "");'
		. 'process.stdout.write(start.code + "|" + start.currency);');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same('KWD|Kuwaiti Dinar', implode("\n", $out));
}
