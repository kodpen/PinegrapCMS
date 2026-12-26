<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the box of a price with up to four decimals (assets/js/
 * pg_price_box.js, includes/erp/price_box.php): one list of typed figures,
 * read by the server and by the script on a site that writes a comma and on
 * one that writes a point, how each is written out, and the line under a
 * figure that can be meant two ways.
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
require_once(__DIR__ . '/helpers/php_run.php');

// What is typed => the exact price (null is refused), the box once it is left,
// and the two figures the line under it names; where a comma is written.
function erp_price_box_cases()
{
	return array(
		array('0.085', '0.085', '0,085', null), array('1.085', '1085', '1.085,00', array('1.085,00', '1,085')), array('1.08', '1.08', '1,08', null),
		array('1.250', '1250', '1.250,00', array('1.250,00', '1,25')), array('12.500', '12500', '12.500,00', array('12.500,00', '12,50')),
		array('0,085', '0.085', '0,085', null), array('1,085', '1.085', '1,085', null), array('1,08', '1.08', '1,08', null),
		array('123.456', '123456', '123.456,00', array('123.456,00', '123,456')), array('1.000', '1000', '1.000,00', array('1.000,00', '1,00')),
		array('€1.085', '1085', '1.085,00', array('1.085,00', '1,085')), array('1.0850', '1.085', '1,085', null), array('1.250,00', '1250', '1.250,00', null),
		array('1.085,00', '1085', '1.085,00', null), array('1.234.567', '1234567', '1.234.567,00', null), array('1234.567', '1234.567', '1.234,567', null),
		array('1085', '1085', '1.085,00', null), array('8,5', '8.5', '8,50', null), array('0,0001', '0.0001', '0,0001', null), array('0', '0', '0,00', null),
		array('-1.085', '-1085', '-1.085,00', null), array('0,08501', null, '0,08501', null), array('abc', null, 'abc', null), array('', '0', '', null),
	);
}

function erp_price_box_swapped($cases)
{
	array_walk_recursive($cases, function (&$text, $key) {
		$text = is_string($text) ? strtr($text, ',.', '.,') : $text;
	});

	return $cases;
}

function test_erp_price_box_on_both_sides()
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));
	$told = 'Read as {var:1}. For the smaller price write {var:2}.';

	foreach (array(',' => '1.234,56', '.' => '1,234.56') as $mark => $sample) {
		$cases = erp_price_box_cases();

		if ($mark === '.') {
			$exact = array_column($cases, 1);
			$cases = erp_price_box_swapped($cases);
			foreach ($cases as $key => $case) {
				$cases[$key][1] = $exact[$key];
			}
		}

		$server = pg_test_php_run('$ask = ' . var_export(array($sample, array_column($cases, 0)), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'EUR');
function lang($text) { return ($text === '1,234.56') ? $GLOBALS['ask'][0] : (is_array($text) ? str_replace(array('{var:1}', '{var:2}'), (array) $text['vars'], $text['string']) : (string) $text); }
foreach (array('fn/order_currency', 'fn/ecommerce', 'erp/money', 'erp/price_box') as $file) { require_once $pg_dir . '/includes/' . $file . '.php'; }
$out = array();
foreach ($ask[1] as $typed) {
	$price = erp_price_typed($typed);
	$box = ($price === null) ? $typed : erp_price_box_text($price);
	$out[] = array($price, $box, ($price === null) ? null : erp_price_typed($box), erp_price_box_told($typed));
}
echo json_encode(array($out, erp_price_box_attributes()['data-pg-price-box']));
PHP
		);

		if (!isset($server[1])) {
			pg_assert_same(null, $server);
			return;
		}

		foreach ($cases as $key => $case) {
			$box = ($case[0] === '') ? '0' . $mark . '00' : $case[2];
			$line = ($case[3] === null) ? '' : str_replace(array('{var:1}', '{var:2}'), $case[3], $told);
			pg_assert_same(array($case[1], $box, $case[1], $line), $server[0][$key], 'server ' . $mark . ': ' . $case[0]);
		}

		if ($node === '') {
			continue;
		}

		// The box itself: typed, left, left again, and then another figure.
		$script = 'var window = globalThis, heard = {}, document = { addEventListener: function (name, run) { heard[name] = run; }, createElement: element };'
			. 'function element() { var had = {}; return { style: {}, setAttribute: function (n, v) { had[n] = String(v); }, getAttribute: function (n) { return n in had ? had[n] : null; }, hasAttribute: function (n) { return n in had; }, removeAttribute: function (n) { delete had[n]; } }; }'
			. 'var later = []; window.setTimeout = function (run) { later.push(run); };'
			. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_price_box.js')
			. "\nvar marks = " . json_encode($server[1]) . ';'
			. 'console.log(JSON.stringify(' . json_encode(array_column($cases, 0)) . '.map(function (typed) {'
			. 'var box = element(), note = null; box.id = "price"; box.name = "price"; box.value = typed; box.setAttribute("data-pg-price-box", marks); box.matches = function () { return true; };'
			. 'var parent = { insertBefore: function (one) { note = one; note.parentNode = parent; box.nextElementSibling = note; }, removeChild: function () { note = null; box.nextElementSibling = null; } };'
			. 'box.parentNode = parent; box.nextElementSibling = null;'
			. 'var price = window.pgPriceBox.read(typed, JSON.parse(marks));'
			. 'heard.change({ target: box }); later.splice(0).forEach(function (run) { run(); }); var out = [price, box.value, note ? note.textContent : "", box.getAttribute("aria-describedby")];'
			. 'heard.change({ target: box }); out.push(box.value === out[1] && !!note === (out[2] !== "")); box.value += "1"; heard.input({ target: box }); out.push(note === null && box.getAttribute("aria-describedby") === null); return out; })));';
		$file = (string) tempnam(sys_get_temp_dir(), 'pgbox');
		file_put_contents($file, $script);
		$answer = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
		unlink($file);
		$editor = json_decode($answer, true);
		pg_assert_true(is_array($editor), substr($answer, 0, 600));

		foreach ($cases as $key => $case) {
			$line = ($case[3] === null) ? '' : str_replace(array('{var:1}', '{var:2}'), $case[3], $told);
			pg_assert_same(array($case[1], $case[2], $line, ($line === '') ? null : 'price_read', true, true), $editor[$key] ?? null, 'box ' . $mark . ': ' . $case[0]);
		}
	}
}

// Whatever a box is filled with is read back as the same price, whichever way
// the site groups; a mark the reading does not take is left out.
function test_erp_price_box_fill_reads_back()
{
	$prices = array('0.085', '1.085', '1085', '1.25', '1250', '12.345', '12345', '999.999', '1234567.8901', '0');

	foreach (array('1.234,56', '1,234.56', "1\u{202F}234,56", '1 234,56', '1234,56', "1'234.56") as $sample) {
		$back = pg_test_php_run('$ask = ' . var_export(array($sample, $prices), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
define('BASE_CURRENCY_CODE', 'KWD');
function lang($text) { return ($text === '1,234.56') ? $GLOBALS['ask'][0] : (is_array($text) ? $text['string'] : (string) $text); }
foreach (array('fn/order_currency', 'fn/ecommerce', 'erp/money', 'erp/price_box') as $file) { require_once $pg_dir . '/includes/' . $file . '.php'; }
echo json_encode(array_map(function ($price) { return erp_price_typed(erp_price_box_text($price)); }, $ask[1]));
PHP
		);

		if ($back !== null) {
			pg_assert_same($prices, $back, $sample);
		}
	}
}

function test_erp_price_box_words_and_doors()
{
	pg_assert_contains('"Read as {var:1}. For the smaller price write {var:2}.": "{var:1} olarak okundu. Daha küçük fiyat için {var:2} yazın."', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/local/tr/r.json'));

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
	pg_assert_contains("lang('Unit price')) + erp_price_box_attributes())", $form);

	// Both pages of the line editor's script load the box's.
	foreach (array($form, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/waybill_form.php')) as $source) {
		pg_assert_true(strpos($source, 'erp_price_box_scripts()') < strpos($source, '/assets/js/erp_invoice_editor.js?v='));
		pg_assert_contains('erp_price_box_scripts()', $source);
	}
}

// A box in a frame with the currency's code: the line stands under the frame,
// not between the figure and the code.
function test_erp_price_box_line_stands_under_a_frame()
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return;
	}

	$script = 'var window = globalThis, heard = {}, document = { addEventListener: function (name, run) { heard[name] = run; }, createElement: element }; window.setTimeout = function (run) { run(); };'
		. 'function element() { var had = {}; return { style: {}, setAttribute: function (n, v) { had[n] = String(v); }, getAttribute: function (n) { return n in had ? had[n] : null; }, hasAttribute: function (n) { return n in had; }, removeAttribute: function (n) { delete had[n]; } }; }'
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_price_box.js')
		. "\n" . 'var frame = element(), box = element(), under = 0; box.name = "costs[7]"; box.value = "1,085";'
		. 'frame.nextElementSibling = null; frame.parentNode = { insertBefore: function (one) { under++; one.parentNode = this; frame.nextElementSibling = one; }, removeChild: function () { frame.nextElementSibling = null; } };'
		. 'box.parentNode = frame; box.closest = function (what) { return what === ".form-adorn" ? frame : null; };'
		. 'window.pgPriceBox.leave(box, { decimal: ".", thousands: ",", places: 4, told: "{var:1} or {var:2}" }); var line = frame.nextElementSibling.textContent;'
		. 'box.value = "2"; window.pgPriceBox.settle(box); console.log(JSON.stringify([under, line, frame.nextElementSibling]));';
	$file = (string) tempnam(sys_get_temp_dir(), 'pgbox');
	file_put_contents($file, $script);
	$answer = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	unlink($file);

	pg_assert_same('[1,"1,085.00 or 1.085",null]', $answer);
}
