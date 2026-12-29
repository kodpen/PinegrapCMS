<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for amounts of a currency without a smaller unit (yen, won, Chilean
 * peso): a whole amount prints without decimals, a stored fraction is
 * printed and never hidden, and every other currency prints as before
 * (pg_money_decimals() in includes/fn/order_currency.php, its callers and
 * their JavaScript twins).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');

// What a shop whose own currency is $base prints on each path, from the
// product's own functions in a fresh PHP (the currencies are constants).
// $visitor: code, symbol, rate of the visitor's currency; $market: the
// visitor is in a market; $sample: how the site's language writes 1,234.56.
// Null without exec().
function whole_unit_test_shop($base, $symbol, $visitor = array(), $market = false, $sample = '1,234.56')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	list($code, $visitor_symbol, $rate) = $visitor ?: array($base, $symbol, 1);
	$script = '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("PG_ERP_ENTRY", true);
define("PG_DASHBOARD_V2", true);
define("BASE_CURRENCY_CODE", ' . var_export($base, true) . ');
define("BASE_CURRENCY_SYMBOL", ' . var_export($symbol, true) . ');
define("VISITOR_CURRENCY_CODE", ' . var_export($code, true) . ');
define("VISITOR_CURRENCY_SYMBOL", ' . var_export($visitor_symbol, true) . ');
define("VISITOR_CURRENCY_CODE_FOR_OUTPUT", ' . var_export(($code === $base) ? '' : ' ' . $code, true) . ');
define("VISITOR_CURRENCY_EXCHANGE_RATE", ' . var_export($rate, true) . ');
define("VISITOR_MARKET_ID", ' . ($market ? 3 : 0) . ');
define("VISITOR_MARKET_ROUNDING", "none");
$sample = ' . var_export($sample, true) . ';
function lang($text) { global $sample; if ($text === "1,234.56") { return $sample; } return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), $text["vars"], $text["string"]) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8"); }
function e($value) { return addslashes((string) $value); }
function db_item($sql) { return array(); }
function db_items($sql) { return array(); }
function db_value($sql) { return ""; }
function pg_schema_has($table, $column = null) { return true; }
';

	foreach (array('fn/order_currency.php', 'fn/forms.php', 'fn/markets.php', 'fn/ecommerce.php', 'fn/market_cart.php', 'fn/market_prices.php', 'fn/markets_site.php', 'erp/money.php', 'dashboard/v2/run.php') as $name) {
		$script .= 'require_once ' . var_export(PG_FUNCTIONS_DIR . '/includes/' . $name, true) . ";\n";
	}

	$script .= '
$out = array();
foreach (array("whole" => 330000, "fraction" => 330050, "minus" => -330000, "zero" => 0) as $name => $minor) {
	$out[$name] = array(
		"prepare" => prepare_amount($minor / 100),
		"base" => pg_format_money($minor / 100, BASE_CURRENCY_SYMBOL),
		"text" => pg_money_text($minor / 100, BASE_CURRENCY_SYMBOL),
		"after" => pg_format_money($minor / 100, "", " " . BASE_CURRENCY_CODE),
		"visitor" => pg_visitor_money($minor / 100),
		"price" => prepare_price_for_output($minor, false, "", "plain_text"),
		"html" => prepare_price_for_output($minor, false, "", "html"),
		"dashboard" => pg_dashboard_v2_money($minor),
		"erp" => erp_money_out_currency($minor, BASE_CURRENCY_CODE),
	);
}
$out["offer"] = prepare_price_for_output(330000, true, 299900, "plain_text");
$out["charged"] = pg_visitor_money(pg_market_own_minor(1999) / 100);
$out["format"] = json_decode(pg_money_format_json(), true);
foreach (array("JPY" => "¥", "CNY" => "¥", "EUR" => "€") as $kept => $mark) {
	$parts = pg_order_money_parts($kept, BASE_CURRENCY_CODE, BASE_CURRENCY_SYMBOL, array("JPY" => "¥", "CNY" => "¥", "EUR" => "€"));
	$out["order"][$kept] = pg_format_money(3300, $parts["symbol"], $parts["suffix"], $parts["code"]);
	pg_order_display(pg_order_display_for(array("charged_currency" => $kept), BASE_CURRENCY_CODE, array("JPY" => "¥", "CNY" => "¥", "EUR" => "€")) ?: false);
	$out["shown"][$kept] = pg_visitor_money(3300);
	pg_order_display(false);
}
echo json_encode($out);';

	$file = tempnam(sys_get_temp_dir(), 'pgwhole');
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	unlink($file);
	$answer = json_decode((string) end($lines), true);
	pg_assert_true(($status === 0) && is_array($answer), $base . ': ' . implode("\n", array_slice($lines, 0, 8)));

	return is_array($answer) ? $answer : null;
}

// Every path of a yen shop writes "¥3,300"; half a yen that is stored is
// printed, and the sign and the zero lose the decimals too.
function test_whole_unit_yen_shop_prints_whole_amounts()
{
	$shop = whole_unit_test_shop('JPY', '&yen;');

	if ($shop === null) {
		return;
	}

	foreach (array('whole' => '¥3,300', 'fraction' => '¥3,300.50', 'minus' => '-¥3,300', 'zero' => '¥0') as $name => $expected) {
		foreach (array('prepare', 'base', 'text', 'visitor', 'price', 'dashboard') as $path) {
			pg_assert_same($expected, html_entity_decode($shop[$name][$path], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $name . ', ' . $path);
		}
	}

	pg_assert_same('3,300 JPY', $shop['whole']['after'], 'the code after the figure');
	pg_assert_same('-3,300 JPY', $shop['minus']['after']);
	pg_assert_contains('3,300', $shop['whole']['erp']);
	pg_assert_false(strpos($shop['whole']['erp'], '.00') !== false, 'the ERP: ' . $shop['whole']['erp']);
	pg_assert_contains('3,300.50', $shop['fraction']['erp']);
	pg_assert_same('¥2,999 (was ¥3,300)', html_entity_decode($shop['offer'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	pg_assert_same('¥20', html_entity_decode($shop['charged'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'a price typed as 19.99 is shown as it is charged');
	pg_assert_same('€3,300.00', $shop['order']['EUR'], 'a euro market\'s order beside a yen base');
	pg_assert_same('€3,300.00 EUR', $shop['shown']['EUR']);
	pg_assert_same('¥3,300.00', $shop['order']['CNY'], 'the yuan shares the symbol and keeps its decimals');
	pg_assert_same('¥3,300.00 CNY', $shop['shown']['CNY']);
}

// The figure's separators follow the language: a point groups in German,
// Turkish and Spanish.
function test_whole_unit_follows_the_language()
{
	$shop = whole_unit_test_shop('JPY', '¥', array(), false, '1.234,56');

	if ($shop !== null) {
		pg_assert_same('¥3.300', $shop['whole']['prepare']);
		pg_assert_same('¥3.300,50', $shop['fraction']['prepare']);
	}

	$chile = whole_unit_test_shop('CLP', '$', array(), false, '1.234,56');

	if ($chile !== null) {
		pg_assert_same('$3.300', $chile['whole']['visitor']);
		pg_assert_same('-$3.300', $chile['minus']['price']);
	}
}

// Dollars, euros, lira and a currency of three decimals print as they always
// did: two decimals, whatever the amount.
function test_whole_unit_other_currencies_unchanged()
{
	foreach (array(array('USD', '$', '1,234.56', '3,300.00', '0.00'), array('EUR', '&euro;', '1.234,56', '3.300,00', '0,00'), array('TRY', '&#8378;', '1.234,56', '3.300,00', '0,00'), array('KWD', 'KD', '1,234.56', '3,300.000', '0.000')) as $case) {
		list($base, $symbol, $sample, $figure, $zero) = $case;
		$shop = whole_unit_test_shop($base, $symbol, array(), false, $sample);

		if ($shop === null) {
			return;
		}

		pg_assert_same($symbol . $figure, $shop['whole']['prepare'], $base);
		pg_assert_same('-' . $symbol . $figure, $shop['minus']['base'], $base);
		pg_assert_same($symbol . $zero, $shop['zero']['visitor'], $base);
		pg_assert_same($figure . ' ' . $base, $shop['whole']['after'], $base);
		pg_assert_same('<span style="white-space: nowrap">' . $symbol . $figure . '</span>', $shop['whole']['html'], $base);
		pg_assert_contains($figure, $shop['whole']['erp'], $base);
		pg_assert_same('¥' . str_replace(array('.000', '.00', ',00'), '', $figure), $shop['order']['JPY'], $base . ' shop, a yen market\'s order');
	}
}

// The classic picker converts for display: the yen it works out is whole, the
// euro of a yen shop keeps its cents.
function test_whole_unit_picked_and_market_currency()
{
	$picked = whole_unit_test_shop('EUR', '€', array('JPY', '¥', 161.237));

	if ($picked === null) {
		return;
	}

	pg_assert_same('¥532,082 JPY', $picked['whole']['price'], '3,300 euro at 161.237 is 532,082.1');
	pg_assert_same('¥532,082 JPY', $picked['whole']['visitor']);
	pg_assert_same('€3,300.00', $picked['whole']['prepare'], 'the shop\'s own amounts');
	pg_assert_same(true, $picked['format']['whole'], 'the scripts round it as well');

	$euro = whole_unit_test_shop('JPY', '¥', array('EUR', '€', 0.0062));
	pg_assert_same('€20.46 EUR', $euro['whole']['price']);
	pg_assert_same('¥3,300', $euro['whole']['prepare']);

	$market = whole_unit_test_shop('EUR', '€', array('JPY', '¥', 161.237), true);
	pg_assert_same('¥532,082 JPY', $market['whole']['visitor'], 'a yen market beside a euro base');
	pg_assert_same(false, $market['format']['whole'], 'its prices come rounded by the market');

	$back = whole_unit_test_shop('JPY', '¥', array('EUR', '€', 0.0062), true);
	pg_assert_same('€20.46 EUR', $back['whole']['visitor'], 'a euro market beside a yen base');
}

function test_whole_unit_reader()
{
	pg_assert_same(0, pg_money_decimals(3300, 'JPY'));
	pg_assert_same(0, pg_money_decimals('3300.00', 'jpy'), 'a stored string, any case');
	pg_assert_same(2, pg_money_decimals(3300.5, 'JPY'));
	pg_assert_same(0, pg_money_decimals(0.1 + 0.2 + 2.7, 'KRW'), 'binary dust is no fraction');
	pg_assert_same(2, pg_money_decimals(3300, 'USD'));
	pg_assert_same(3, pg_money_decimals(3300, 'KWD'));
	pg_assert_same(2, pg_money_decimals(3300, ''), 'no code: as before');
	pg_assert_same('XOF', pg_money_code_of('', ' XOF'));
	pg_assert_same('', pg_money_code_of('zł'), 'a symbol nobody knows');
}

// What a shop in yen prints as missing for its minimum order is whole and
// never below what has to be added.
function test_whole_unit_minimum_order_missing()
{
	pg_assert_same(16200, pg_minimum_order_shown_missing(100, 161.237, 100), '161.24 yen missing: 162');
	pg_assert_same(100, pg_minimum_order_shown_missing(1, 0.03, 100));
	pg_assert_same(0, pg_minimum_order_shown_missing(0, 161.237, 100));
}

function test_whole_unit_erp_editor_currencies()
{
	$form = file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
	$editor = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	pg_assert_contains('data-currency-steps=', $form, 'the editor is handed the step of each currency');
	pg_assert_contains('(currencySteps[code] === 100)', $editor, 'and prints by it');
	pg_assert_false(strpos($form . $editor, 'whole-currencies'), 'with no second list');
}

// The storefront script reads the decimals the server hands it by currency
// code, in the source and in its hand-kept twin.
function test_whole_unit_storefront_script()
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return;
	}

	$yen = array('decimal' => '.', 'thousands' => ',', 'symbol' => '¥', 'suffix' => '', 'rate' => 1, 'decimals' => 0, 'whole' => false, 'base' => array('symbol' => '¥', 'code' => 'JPY', 'decimals' => 0));
	$euro = array('decimal' => ',', 'thousands' => '.', 'symbol' => '€', 'suffix' => '', 'rate' => 1, 'decimals' => 2, 'whole' => false, 'base' => array('symbol' => '€', 'code' => 'EUR', 'decimals' => 2));
	$picked = array('symbol' => '¥', 'suffix' => ' JPY', 'decimals' => 0, 'whole' => true) + $euro;
	$yuan = array('symbol' => '¥', 'suffix' => ' CNY', 'decimals' => 2, 'whole' => false) + $yen;
	$cases = array(
		array($yen, 3300, '¥', '', '¥3,300'),
		array($yen, 1234567, '¥', '', '¥1,234,567'),
		array($yen, 3300.5, '¥', '', '¥3,300.50'),
		array($yen, -3300, '¥', '', '-¥3,300'),
		array($yen, 0, '¥', '', '¥0'),
		array($yen, 3300, '', ' JPY', '3,300 JPY'),
		array($yuan, 3300, '¥', ' CNY', '¥3,300.00 CNY'),
		array($yuan, 3300, '¥', '', '¥3,300'),
		array($euro, 1234.5, '€', '', '€1.234,50'),
		array($euro, 3300, '€', '', '€3.300,00'),
		array($picked, 532082.1, '¥', ' JPY', '¥532.082 JPY'),
		array($picked, 3300, '€', '', '€3.300,00'),
		array(null, 3300, '$', '', '$3,300.00'),
	);

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script);
		$start = strpos($source, 'function software_number_separator(');
		$end = strpos($source, 'function software_parse_money(');
		pg_assert_true(($start !== false) && ($end > $start), $script . ': the money functions are found');
		$js = 'var software_money_format;' . substr($source, $start, $end - $start) . "\n"
			. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { software_money_format = c[0] || undefined; return software_format_money(c[1], c[2], c[3]); })));';
		$file = tempnam(sys_get_temp_dir(), 'pgwhole');
		file_put_contents($file, $js);
		$lines = array();
		exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
		unlink($file);
		pg_assert_same(array_column($cases, 4), json_decode(implode("\n", $lines), true), $script . ': ' . implode("\n", array_slice($lines, 0, 5)));
		pg_assert_same(0, preg_match('/\.toFixed\(2\)\.replace\(/', $source), $script . ': no amount is written past software_money_figure()');
	}
}

// One list says which currencies have no smaller unit. The other places that
// name such currencies hold what a payment provider, a marketplace or the
// API's clients count in, which is theirs and not what a page prints.
function test_whole_unit_no_second_list()
{
	$allowed = array(
		'includes/fn/order_currency.php'      => 'pg_currency_decimals(), the list',
		'includes/api/resources/meta.php'     => 'ISO minor units told to the API\'s clients',
		'includes/install/countries.php'      => 'install data, held equal by install_region_country_test.php',
		'includes/payments/stripe.php'        => 'the provider\'s own list',
		'includes/payments/driver.php'        => 'the providers\' common list',
		'includes/payments/paypal.php'        => 'the provider\'s own list',
		'includes/fn/amazon.php'              => 'the marketplace\'s list',
		'includes/fn/tiktok_shop.php'         => 'the marketplace\'s list',
		'includes/erp/bank_currency_places.php' => 'which currencies a sign or a word can stand for, decimals or not',
	);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($item) {
			return !($item->isDir() && in_array($item->getFilename(), array('local', 'vendor', 'node_modules', 'data', 'files'), true));
		}
	));

	foreach ($files as $item) {
		$name = $item->getFilename();

		if (!preg_match('/\.(php|js)$/', $name) || preg_match('/\.min\.js$/', $name)) {
			continue;
		}

		$source = (string) file_get_contents($item->getPathname());

		// Two such codes quoted side by side, or words of one string.
		if (preg_match('/[\'"](?:JPY|KRW|CLP|VND|ISK|XOF|XAF|PYG|UGX|BIF)[\'"]\s*(?:=>\s*\w+\s*)?,\s*[\'"](?:JPY|KRW|CLP|VND|ISK|XOF|XAF|PYG|UGX|DJF|GNF|KMF|TWD|HUF)[\'"]|\b(?:JPY|KRW|CLP|VND|XOF)[ ,|](?:JPY|KRW|KMF|CLP|VND|XOF|XPF|VUV)\b/', $source)) {
			$found[] = str_replace('\\', '/', substr($item->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	sort($found);
	pg_assert_same(array(), array_values(array_diff($found, array_keys($allowed))), 'a new list of currencies without decimals: read pg_currency_decimals()');
	pg_assert_true(in_array('includes/fn/order_currency.php', $found, true), 'the search finds the list itself');
}
