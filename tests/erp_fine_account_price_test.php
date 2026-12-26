<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an account's own price finer than a hundredth, 0.085 a word
 * (includes/erp/price_lists.php, storefront.php, list_export.php and the line
 * editor's picker): what the box takes and shows, what the shop charges for
 * it, what an ERP line gets, and that a price written to a file reads back.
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
require_once(__DIR__ . '/erp_fine_price_test.php');
require_once(__DIR__ . '/erp_account_reprice_test.php');
require_once(__DIR__ . '/list_table_js_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_excel.php');

// The terms of a product as erp_account_price_terms() gives them.
function erp_fine_account_price_terms($price, $rate = 0.0)
{
	$pair = erp_price_pair($price);

	return array('price' => $pair['price'], 'price_fine' => $pair['fine'], 'discount_rate' => $rate, 'source' => 'product');
}

function test_erp_fine_account_price_box_takes_four_decimals()
{
	$typed = array('0,085', '0.085', '0.0085', '0.00851', '0,004', 'abc', '--', '-0.085', '12.50', '', '21474836.47', '21474836.48', '9999999999999.5');
	$code = 'require_once PG_FUNCTIONS_DIR . "/includes/erp/fx.php"; require_once PG_FUNCTIONS_DIR . "/includes/erp/price_lists.php"; foreach ($cases as $typed) { $out[] = erp_account_price_terms_read(array("price" => $typed, "discount" => ""), 0); }';

	foreach (array('1,234.56', '1.234,56') as $sample) {
		$out = erp_fine_price_site($sample, $typed, $code);
		$got = array_combine($typed, $out);

		foreach (array('0,085' => array(9, 85000), '0.085' => array(9, 85000), '0.0085' => array(1, 8500), '0,004' => array(0, 4000), '12.50' => array(1250, 0), '' => array(0, 0), '21474836.47' => array(2147483647, 0)) as $text => $pair) {
			pg_assert_same('', $got[$text]['error'], $sample . ': ' . $text);
			pg_assert_same($pair, array($got[$text]['price'], $got[$text]['price_fine'] ?? 0), $sample . ': ' . $text);
		}

		foreach (array('0.00851', 'abc', '--', '-0.085', '21474836.48', '9999999999999.5') as $text) {
			pg_assert_true($got[$text]['error'] !== '', $sample . ': refused ' . $text);
			pg_assert_same(0, $got[$text]['price'], $text);
		}
	}
}

// What the box shows, and the stored terms as text, are read back exactly:
// "1.085" itself is 1085 where a comma is written.
function test_erp_fine_account_price_reads_back_on_both_sites()
{
	$prices = array('0.085', '1.085', '0.0085', '0.004', '1234.567', '12.5', '5');
	$code = 'require_once PG_FUNCTIONS_DIR . "/includes/erp/fx.php"; require_once PG_FUNCTIONS_DIR . "/includes/erp/price_lists.php"; foreach ($cases as $price) { $pair = erp_price_pair($price);
		$box = erp_account_price_input($pair["price"], $pair["fine"]);
		$text = erp_account_price_terms_text($pair["price"], 0, $pair["fine"])["price"];
		$out[] = array($box, erp_price_typed($box), erp_price_typed($text)); }';

	foreach (array('1,234.56' => '0.085', '1.234,56' => '0,085') as $sample => $box) {
		$out = erp_fine_price_site($sample, $prices, $code);
		pg_assert_same($box, $out[0][0], 'the box is as typed');

		foreach ($prices as $key => $price) {
			pg_assert_same(array($price, $price), array_slice($out[$key], 1), $sample . ': ' . $price);
		}
	}
}

// The shop charges the nearest hundredth.
function test_erp_fine_account_price_in_the_shop()
{
	pg_assert_same(array('price' => 9, 'source' => 'account'), erp_storefront_price(50, erp_fine_account_price_terms('0.085')));

	foreach (array('0.085' => 9, '0.0849' => 8, '0.0085' => 1, '12.5' => 1250, '0' => null) as $price => $wanted) {
		pg_assert_same($wanted, erp_storefront_own_price(erp_fine_account_price_terms((string) $price)), (string) $price);
	}
}

function test_erp_fine_account_price_that_rounds_to_zero_is_a_price()
{
	$terms = erp_fine_account_price_terms('0.004', 10.0);
	pg_assert_same(0, $terms['price']);
	pg_assert_same($terms, erp_account_price_terms_pick(array('entries' => array(7 => $terms), 'discount_rate' => 25.0), 7), 'not the discount on everything else');
	pg_assert_same(1, erp_storefront_own_price($terms), 'never free');

	$figures = erp_storefront_line_figures(erp_storefront_line_product(array('price' => 50, 'account_terms' => $terms, 'offer' => null)));
	pg_assert_same(array(0, 4000, 0.0), array($figures['unit_price'], $figures['unit_price_fine'], $figures['discount_rate']));
}

// A line gets the exact price, weighed as it is against the list and the campaign.
function test_erp_fine_account_price_fills_a_line()
{
	$line = function ($list, $price, $offer = null) {
		return erp_storefront_line_product(array('price' => $list, 'account_terms' => erp_fine_account_price_terms($price), 'offer' => $offer));
	};

	pg_assert_same('0.085', $line(9, '0.085')['account_terms']['price_exact'], 'lower than a list price of 0.09');
	pg_assert_same(null, $line(8, '0.085')['account_terms'], 'above the list price');
	pg_assert_same(false, isset($line(50, '0.08')['account_terms']['price_exact']), 'whole hundredths as before');

	$offer = array('id' => 4, 'rate' => 50.0);
	pg_assert_same(null, $line(18, '0.085', $offer)['offer'], '0.085 is below a campaign of 0.09');
	pg_assert_same($offer, $line(16, '0.085', $offer)['offer'], 'the campaign of 0.08 is lower');

	$figures = erp_storefront_line_figures($line(50, '0.085'));
	pg_assert_same(array('unit_price' => 9, 'discount_rate' => 0.0, 'offer_id' => 0, 'offer_discount_rate' => 0.0, 'unit_price_fine' => 85000), $figures);
	pg_assert_same(71655, erp_price_line_total(erp_price_exact($figures, 'unit_price'), 8430));
}

function test_erp_fine_account_price_net_and_its_shop_note()
{
	$row = array('list_price' => '50', 'price' => '9', 'price_fine' => '85000', 'discount_rate' => '0.000');
	pg_assert_same(9, erp_account_price_net($row, 0), 'the shop\'s');
	pg_assert_same('0.085', erp_account_price_net_exact($row, 0), 'an ERP line\'s');
	pg_assert_same('0.08', erp_account_price_net_exact(array('list_price' => '8') + $row, 0), 'above the list price');
	pg_assert_same('0.45', erp_account_price_net_exact(array('price' => '0', 'price_fine' => '0') + $row, 10));
}

function test_erp_fine_account_price_shop_note()
{
	$cases = array(array('0.085', 9, true), array('0.085', 9, false), array('0.09', 9, true));
	$out = erp_fine_price_site('1.234,56', $cases, 'require_once PG_FUNCTIONS_DIR . "/includes/erp/fx.php"; require_once PG_FUNCTIONS_DIR . "/includes/erp/price_lists.php";
		foreach ($cases as $case) { $out[] = erp_account_price_shop_note($case[0], $case[1], $case[2]); }');
	pg_assert_contains('shop: €0,09', $out[0]);
	pg_assert_contains('counter: €0,09', $out[1], 'the shop does not use account prices, an order made by staff does');
	pg_assert_same('', $out[2], 'one figure');
}

// The figure in the file is a machine's: a point, on a comma site too.
function test_erp_fine_account_price_file_reads_back()
{
	foreach (array('0.085', '0.0085', '0.004', '12.5', '1234.567') as $price) {
		$pair = erp_price_pair($price);
		$cells = erp_list_export_account_price(
			array('price' => pg_list_cell('x'), 'net' => pg_list_cell('x')),
			array('list_price' => '999999', 'price' => (string) $pair['price'], 'price_fine' => (string) $pair['fine'], 'discount_rate' => '0', 'net' => $price)
		);

		foreach (array('price', 'net') as $key) {
			$written = pg_list_view_export_cell($cells[$key], array());
			pg_assert_same($price, erp_price_decimal($written['v']), $key . ' ' . $price);
		}
	}
}

// The picker fills the box with the exact text and compares it as text.
function test_erp_fine_account_price_in_the_picker()
{
	$out = erp_account_reprice_test_run('[pickFigures({price: 50, account_terms: {price: 9, price_exact: "0.085", discount_rate: 0}, offer: null}, true),'
		. 'pickFigures({price: 50, account_terms: {price: 0, price_exact: "0.004", discount_rate: 5}, offer: null}, true)]');

	if ($out !== null) {
		pg_assert_same(array(array('price' => '0.085', 'discount' => 0, 'offer' => 0), array('price' => '0.004', 'discount' => 0, 'offer' => 0)), $out);
	}

	$source = erp_account_reprice_test_source();
	pg_assert_contains('terms.price_exact ? priceInput(terms.price_exact)', $source);
	pg_assert_contains('comparedPrice(priceText)', $source);
}

// The cell of the list: what is typed is written out as it is read before it
// is sent, a figure that can be meant two ways says so and is saved all the
// same, and the line stays until the box holds another figure.
function test_erp_fine_account_price_cell_says_what_it_read()
{
	$told = 'Read as {var:1}. For the smaller price write {var:2}.';
	$line = function ($first, $second) {
		return 'Read as ' . $first . '. For the smaller price write ' . $second . '.';
	};
	$sites = array(
		array(array('decimal' => ',', 'thousands' => '.', 'places' => 4, 'told' => $told), array(
			array('1.085', '1.085,00', $line('1.085,00', '1,085')), array('1.08', '1,08', ''),
			array('1.250', '1.250,00', $line('1.250,00', '1,25')), array('0,085', '0,085', ''),
		)),
		array(array('decimal' => '.', 'thousands' => ',', 'places' => 4, 'told' => $told), array(
			array('1.085', '1.085', ''), array('1,085', '1,085.00', $line('1,085.00', '1.085')), array('1,08', '1.08', ''),
		)),
	);

	foreach ($sites as $site) {
		$result = list_table_js_test_node('var document = { addEventListener: function () {}, createElement: function () { return element(); } };'
			. 'window.setTimeout = function (run) { run(); };'
			. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_price_box.js')
			. "\nvar marks = " . json_encode($site[0]) . ', cases = ' . json_encode(array_column($site[1], 0)) . ";\n" . <<<'JS'
window.CustomEvent = globalThis.CustomEvent = function () {};
function element(had) {
	had = had || {};
	return { had: had, textContent: '', classList: { toggle: function () {}, remove: function () {}, add: function () {}, contains: function () { return false; } },
		setAttribute: function (n, v) { had[n] = String(v); }, getAttribute: function (n) { return n in had ? had[n] : null; },
		hasAttribute: function (n) { return n in had; }, removeAttribute: function (n) { delete had[n]; } };
}
function run(typed, person) {
	var box = element(), told = null, sent = [];
	var row = element({ 'data-pg-id': '7' });
	var cell = element({ 'data-pg-edit': 'price', 'data-pg-edit-id': '7', 'data-pg-edit-value': marks.decimal === ',' ? '5,00' : '5.00' });
	var parent = { insertBefore: function (one) { told = one; one.parentNode = parent; box.nextElementSibling = one; }, removeChild: function () { told = null; box.nextElementSibling = null; } };
	box.id = 'pg-quick-1-box'; box.value = typed; box.parentNode = parent; box.nextElementSibling = null;
	cell.closest = function () { return row; };
	cell.pgQuick = { control: box, note: element(), def: { type: 'money', label: 'Account price', price_box: marks } };
	cell.pgQuickTyped = person;
	var driver = Object.create(T.Driver.prototype);
	driver.model = []; driver.texts = {}; driver.edits = new T.QuickEdits(); driver.root = { dispatchEvent: function () {} };
	driver.say = driver.drawApply = function () {};
	driver.post = function (field, id, value) { sent.push(value); return { then: function (done) { done({ ok: true, value: value }); } }; };
	driver.quickSave(cell);
	var out = [sent, box.value, told ? told.textContent : ''];
	// Left again without a change: nothing is sent and the line stays.
	driver.quickSave(cell);
	out.push(sent.length, told ? told.textContent : '');
	// The next answer holds another price: the line is not about it.
	driver.paintCell(cell, { value: '9' });
	out.push(told === null);
	return out;
}
console.log(JSON.stringify([cases.map(function (typed) { return run(typed, true); }), run('1.085', false), run('0,08501', true)[0]]));
JS
		);

		if ($result === null) {
			return;
		}

		foreach ($site[1] as $key => $case) {
			pg_assert_same(array(array($case[1]), $case[1], $case[2], 1, $case[2], true), $result[0][$key], $site[0]['decimal'] . ': ' . $case[0]);
		}

		pg_assert_same(array(), $result[1][0], 'a box the browser filled is not read');
		pg_assert_same(array('0,08501'), $result[2], 'a fifth decimal goes as typed, for the server to refuse');
	}
}

function test_erp_fine_account_price_cell_gets_the_box()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_account_prices.php');
	pg_assert_contains("\$quick_edit['price']['price_box'] = erp_price_box_marks_told();", $screen);
	pg_assert_true(strpos($screen, 'erp_price_box_scripts()') < strpos($screen, 'pg_list_table.min.js'));

	$marks = array('decimal' => ',', 'thousands' => '.', 'places' => 4, 'told' => 'x');
	pg_assert_contains(h('"price_box":' . json_encode($marks)), pg_list_edit_table('a.php', array('price' => array('type' => 'money', 'label' => 'Price', 'price_box' => $marks))));
}
