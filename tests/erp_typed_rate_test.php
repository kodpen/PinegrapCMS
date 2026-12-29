<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP line editor when the server's answer comes late: a rate typed while
 * the recorded one was being fetched stays, the answer to an earlier request
 * never lands over a later one, a VAT rate typed while the account's zone was
 * being asked stays, and a product scanned for the account before is asked
 * again (assets/js/erp_invoice_editor.js, its functions run under Node with
 * answers the test lets go in the order it wants).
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

function erp_typed_rate_test_part($pattern)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');

	return preg_match($pattern, $source, $match) ? $match[0] : '';
}

function erp_typed_rate_test_function($name)
{
	return erp_typed_rate_test_part('/\n    function ' . $name . '\(.*?\n    }\n/s');
}

// Runs one scenario; its return value, or null without Node.
function erp_typed_rate_test_run($scenario)
{
	static $node = null;

	if ($node === null) {
		$out = array();
		$code = 1;
		if (function_exists('exec')) {
			@exec('node --version 2>&1', $out, $code);
		}
		$node = ($code === 0);
	}

	if (!$node) {
		return null;
	}

	$stubs = <<<'JS'
var asked = [];
function fetch(url) {
	return new Promise(function (resolve) {
		asked.push({ url: url, answer: function (data) {
			resolve({ ok: true, json: function () { return data; } });
			return new Promise(function (done) { setTimeout(done, 0); });
		} });
	});
}
function box(value) {
	return { value: value, disabled: false, attributes: {}, listeners: {},
		getAttribute: function (n) { return n in this.attributes ? this.attributes[n] : null; },
		setAttribute: function (n, v) { this.attributes[n] = v; },
		removeAttribute: function (n) { delete this.attributes[n]; },
		addEventListener: function (n, f) { this.listeners[n] = f; },
		focus: function () {}, select: function () {},
		type: function (v) { this.value = v; this.listeners.input(); } };
}
var fxOn = true, rateUrl = 'rate', productsUrl = 'products', baseCurrency = 'USD';
var currencySelect = box('EUR'), rateInput = box(''), issueDateInput = box('2026-12-20'), barcodeInput = box('');
var accountSelect = box('1'), lineRows = [], placed = [];
function isoDate(typed) { return typed; }
function rows() { return lineRows; }
function field(row, name) { return row[name]; }
function trimNumber(text) { return String(Number(text)); }
function recalc() {}
function markBarcode() {}
function termsNotRead() {}
function placeProduct(product) { placed.push(product.rate); }
JS;

	$file = @tempnam(sys_get_temp_dir(), 'pgerp');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $stubs . "\nvar rateRequest = 0, zoneRequest = 0;\n"
		. erp_typed_rate_test_function('accountParam')
		. erp_typed_rate_test_function('answerOf')
		. erp_typed_rate_test_function('scan')
		. erp_typed_rate_test_function('zoneRows')
		. erp_typed_rate_test_function('refreshZoneRates')
		. erp_typed_rate_test_function('refreshRate')
		. erp_typed_rate_test_part('/\n    if \(rateInput\) \{.*?\n    }\n/s')
		. "\n(async function () {" . $scenario . "})().then(function (result) { console.log(JSON.stringify(result)); });\n");

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$text = implode("\n", $out);
	$result = json_decode($text, true);

	return ($result === null) ? $text : $result;
}

function erp_typed_rate_test_same($expected, $scenario, $message)
{
	$result = erp_typed_rate_test_run($scenario);

	if ($result !== null) {
		pg_assert_same($expected, $result, $message);
	}
}

function test_erp_typed_rate_stays_when_the_answer_comes()
{
	erp_typed_rate_test_same('1.3', '
		refreshRate();
		rateInput.type("1.3");
		await asked[0].answer({ found: true, rate: "1.1200" });
		return rateInput.value;', 'a rate typed while the recorded one was fetched stays');

	erp_typed_rate_test_same(array('1.1200', '1'), '
		refreshRate();
		await asked[0].answer({ found: true, rate: "1.1200" });
		return [rateInput.value, rateInput.getAttribute("data-erp-rate-auto")];', 'an empty box is filled');
}

function test_erp_typed_rate_late_answer_does_not_win()
{
	erp_typed_rate_test_same('1.1800', '
		refreshRate();
		refreshRate();
		await asked[1].answer({ found: true, rate: "1.1800" });
		await asked[0].answer({ found: true, rate: "1.1200" });
		return rateInput.value;', 'the later request wins over a slower earlier one');

	erp_typed_rate_test_same('', '
		refreshRate();
		currencySelect.value = "USD";
		refreshRate();
		await asked[0].answer({ found: true, rate: "1.1200" });
		return rateInput.value;', 'the home currency takes no late rate of another one');
}

function test_erp_typed_rate_old_rate_does_not_wait_in_the_box()
{
	erp_typed_rate_test_same(array('', '1.1200'), '
		rateInput.value = "1.1800";
		rateInput.setAttribute("data-erp-rate-auto", "1");
		refreshRate();
		var waiting = rateInput.value;
		await asked[0].answer({ found: true, rate: "1.1200" });
		return [waiting, rateInput.value];', 'a form saved while waiting does not send the rate of the date before');
}

function test_erp_typed_zone_rate_stays()
{
	$lines = 'lineRows = [{ dataset: { erpZoneRate: "1" }, tax_rate: box("19") }, { dataset: { erpZoneRate: "1" }, tax_rate: box("19") }];';

	erp_typed_rate_test_same(array('7', '20'), $lines . '
		refreshZoneRates();
		lineRows[0].tax_rate.value = "7";
		lineRows[0].dataset.erpZoneRate = "0";
		await asked[0].answer({ rate: 20 });
		return [lineRows[0].tax_rate.value, lineRows[1].tax_rate.value];', 'a VAT rate typed meanwhile stays, the other line follows');

	erp_typed_rate_test_same('19', $lines . '
		refreshZoneRates();
		refreshZoneRates();
		await asked[1].answer({ rate: 19 });
		await asked[0].answer({ rate: 20 });
		return lineRows[0].tax_rate.value;', 'the account chosen last wins over a slower earlier answer');
}

function test_erp_scan_is_asked_again_for_a_new_account()
{
	erp_typed_rate_test_same(array(1, array(20)), '
		scan("DL2");
		accountSelect.value = "2";
		await asked[0].answer({ product: { rate: 19 } });
		var again = asked.length - 1;
		await asked[1].answer({ product: { rate: 20 } });
		return [again, placed];', 'a product read for the account before is read again');
}
