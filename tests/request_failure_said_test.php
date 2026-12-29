<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests what a screen does when a request it sends in the background fails:
 * no connection, a server error, a page instead of JSON, or a late answer.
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

// What the script prints as JSON, or null when Node is not here.
function request_failure_run($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfail');
	file_put_contents($file, $script);
	$lines = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	if ($code === 127) {
		return null;
	}

	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), substr(implode("\n", $lines), 0, 800));

	return $out;
}

function request_failure_source($file)
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));
}

// The source from $from up to and with $to.
function request_failure_part($source, $from, $to)
{
	$start = strpos($source, $from);
	pg_assert_true($start !== false, $from);
	$end = strpos($source, $to, $start);
	pg_assert_true($end !== false, $to);

	return substr($source, $start, $end - $start + strlen($to));
}

// The classic product page: the description belongs to the colour picked.
function test_request_failure_product_choice_keeps_no_other_description()
{
	$page = <<<'JS'
var window = globalThis, software_path = '/', software_directory = 'pinegrap', texts = {}, asked = [], picked = '';
var document = { documentElement: { getAttribute: function () { return null; } } }, change = null;
function software_$(selector) {
	if (selector instanceof Object) { return selector; }
	var box = new Proxy({}, { get: function (t, name) {
		if (name === 'length') { return /select/.test(selector) ? 1 : 0; }
		if (name === 'val') { return function (v) { return v === undefined ? picked : box; }; }
		if (name === 'change') { return function (run) { change = run; return box; }; }
		if (name === 'html') { return function (t) { texts[selector] = t; return box; }; }
		if (name === 'fadeOut') { return function (run) { if (run) { run.call(box); } return box; }; }
		if (name === 'each') { return function () { return box; }; }
		return function () { return box; };
	} });
	return box;
}
software_$.each = function (list, run) { for (var i in list) { if (run.call(list[i], i, list[i]) === false) { break; } } };
software_$.ajax = function (settings) { asked.push(settings); };
function software_money_figure(n) { return String(n); }
function software_place_money(n) { return String(n); }
var software = { h: String, init_accordions: function () {}, init_tabs: function () {}, PAGE };
function told() { return texts['.software_catalog_detail .full_description']; }
function answer(i, id, words) { asked[i].success({ product: { id: id, full_description: words, details: '', code: '' } }); }
function pick(option) { picked = option; change(); }
software.init_product_attributes({
	attributes: [{ id: 4, options: [{ id: 11, label: 'Green' }, { id: 12, label: 'Orange' }] }],
	products: [{ id: 71, price: '100', attributes: [{ id: 4, option_id: 11 }] }, { id: 72, price: '100', attributes: [{ id: 4, option_id: 12 }] }],
	default_image_name: '', default_short_description: '', default_full_description: 'any colour', default_details: '', default_code: '',
	discounted_product_prices: {}, visitor_currency_symbol: '$', visitor_currency_exchange_rate: 1, visitor_currency_code_for_output: ''
});
var out = {};
pick('11'); pick('12'); answer(1, 72, 'orange'); answer(0, 71, 'green'); out.late = told();
pick('11'); answer(2, 71, 'green'); pick('12');
if (asked[3].error) { asked[3].error({ status: 0 }); } out.failed = told();
pick('12'); answer(4, 72, 'orange'); out.again = told();
pick('11'); asked[5].success({ status: 'error' }); out.gone = told();
console.log(JSON.stringify(out));
JS;

	$source = request_failure_part(request_failure_source('frontend.src.js'), '    init_product_attributes: function(properties) {', "\n    },\n");
	$small = request_failure_source('frontend.min.js');
	$twin = request_failure_part($small, 'init_product_attributes:function(', '},init_quick_add:');
	$twin = substr($twin, 0, -strlen(',init_quick_add:'));

	foreach (array('source' => rtrim(trim($source), ','), 'twin' => $twin) as $which => $code) {
		$out = request_failure_run(str_replace('PAGE', $code, $page));

		if ($out === null) {
			return;
		}

		pg_assert_same(array('late' => 'orange', 'failed' => 'any colour', 'again' => 'orange', 'gone' => 'any colour'), $out, $which);
	}
}
