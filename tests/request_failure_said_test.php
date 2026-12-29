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

// Product form: the stored fields of the custom form outlive a list that
// could not be read, so saving the product does not empty them.
function test_request_failure_product_form_keeps_its_stored_fields()
{
	$source = request_failure_source('assets/js/backend.src.js');
	$code = request_failure_part($source, 'function product_submit_form_update_custom_form_fields() {', "\n    $('#submit_form_update_where_field').html(options);\n}\n");
	$out = request_failure_run(<<<'JS'
var window = globalThis, said = [], html = {}, failing = true, last_submit_form_field_number = { create: 0 };
window.pgToast = function (toast) { said.push(toast.message); };
window.pg_submit_form_fields_missing_text = 'not loaded';
function lang(t) { return t; } function h(t) { return String(t); } function prepare_content_for_html(t) { return String(t); }
var document = { getElementById: function () { return {}; } };
function $(selector) { return { val: function () { return '9'; }, append: function (t) { html[selector] = (html[selector] || '') + t; }, html: function (t) { html[selector] = t; }, change: function () {} }; }
$.ajax = function (settings) { if (failing) { if (settings.error) { settings.error({}); } } else { settings.success([{ id: 319, name: 'Subject', type: 'text box' }]); } };
JS
		. "\n" . $code . "\n" . <<<'JS'
function run() {
	html = {}; said = [];
	product_submit_form_update_custom_form_fields();
	product_submit_form_add_field({ action: 'create', form_field_id: 319, value: "one\ntwo" });
	init_product_submit_form_update_where('320');
	return [said, (html['#submit_form_create_field'].match(/<option value="319" selected="selected">([^<]*)/) || [])[1] || null,
		/<textarea/.test(html['#submit_form_create_field']), (html['#submit_form_update_where_field'].match(/<option value="320" selected="selected">/) || []).length];
}
var failed = run(); failing = false; var read = run();
console.log(JSON.stringify([failed, read]));
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('not loaded'), '#319', true, 1), $out[0], 'the list could not be read');
	pg_assert_same(array(array(), 'Subject', false, 0), $out[1], 'the list was read');
}

// The cards of the older dashboard: an order that is not kept is said.
function test_request_failure_dashboard_order_says_it_is_not_kept()
{
	$source = request_failure_source('welcome.php');
	$end = "\n        });\n    }\n";
	$code = request_failure_part($source, '    function pg_save_widget_order(', $end);

	if (strpos($source, '    function pg_widget_order_failed(') !== false) {
		$code .= request_failure_part($source, '    function pg_widget_order_failed(', $end);
	}

	$out = request_failure_run('var window = globalThis, said = [], sent = null, software_token = "t", $ = { ajax: function (s) { sent = s; } };'
		. 'function lang(t) { return t; } window.pgToast = function (t) { said.push(t.message); };' . "\n" . $code . "\n"
		. 'function none() {} pg_save_widget_order([1], ""); (sent.success || none)({ status: "success" }); (sent.success || none)({ status: "error", message: "no" }); (sent.success || none)("<html>"); (sent.error || none)({}); console.log(JSON.stringify(said));');

	if ($out === null) {
		return;
	}

	$line = 'The change could not be saved. Check the connection and try again.';
	pg_assert_same(array('no', $line, $line), $out);
}

// A line ticked on a pick wave: the server's words, or the panel's.
function test_request_failure_pick_tick_says_it_in_the_panels_words()
{
	$out = request_failure_run(<<<'JS'
var window = globalThis, said = [], next = null;
window.pgToast = function (t) { said.push(t.message); };
window.pgLang = function (t) { return 'panel: ' + t; };
window.pgPanelToken = { ask: function (run) { return run(); } };
window.fetch = function () { return next(); };
function part() { return { checked: true, getAttribute: function () { return 'x'; }, querySelectorAll: function () { return []; }, closest: function () { return part(); } }; }
function page(status, body) { return function () { return Promise.resolve({ ok: status < 400, json: function () { return Promise.resolve().then(function () { return JSON.parse(body); }); } }); }; }
JS
		. "\n" . request_failure_part(request_failure_source('assets/js/pick_waves.js'), '    function send(tick) {', "\n    }\n") . "\n" . <<<'JS'
var ticks = [];
function run(list) {
	if (!list.length) { console.log(JSON.stringify([said, ticks])); return; }
	var tick = part(); next = list.shift(); send(tick);
	setTimeout(function () { ticks.push([tick.checked, tick.disabled]); run(list); }, 5);
}
run([function () { return Promise.reject(new TypeError('Failed to fetch')); }, page(500, '<b>x</b>'), page(200, '<html>'), page(409, '{"ok":false,"message":"The wave is closed."}')]);
JS
	);

	if ($out === null) {
		return;
	}

	$line = 'panel: The change could not be saved. Check the connection and try again.';
	pg_assert_same(array($line, $line, $line, 'The wave is closed.'), $out[0]);
	pg_assert_same(array_fill(0, 4, array(false, false)), $out[1], 'the tick goes back and can be pressed again');
}

// A chat opened by its address or from a name: a list that did not come is
// neither an empty place nor "this conversation could not be found".
function test_request_failure_chat_that_could_not_be_opened_says_so()
{
	$source = request_failure_source('assets/js/chat_backend.src.js');
	$code = '';

	foreach (array('renderEmptyTalk', 'openById', 'openWithUser', 'alertRequestFailed') as $name) {
		$code .= request_failure_part($source, '    function ' . $name . '(', "\n    }\n") . "\n";
	}

	$out = request_failure_run(<<<'JS'
var shown, asked = '', next, hasTalk = true, frame = {}, state = { conversation: null };
var window = { alert: function (t) { shown = 'alert ' + t; }, location: {} };
var STR = { choose_conversation: 'choose', conversation_missing: 'missing', request_failed: 'failed' };
var panel = { textContent: '', appendChild: function (n) { shown = n; } }, root = { classList: { remove: function () {} } };
function el(tag, name, text) { return text; }
function openConversationView(talk) { shown = 'talk ' + talk.id; }
function api(action, data, done, fail) { if (next) { done(next); } else if (fail) { fail(); } }
JS
		. "\n" . $code . "\n" . <<<'JS'
var out = [];
function run(call, answer, open) { shown = ''; next = answer; state.conversation = open || null; call(); out.push(shown); }
run(function () { openById(9); }, null);
run(function () { openById(9); }, { status: 'error', message: 'signed out' });
run(function () { openById(9); }, {});
run(function () { openById(9); }, null, { id: 4 });
run(function () { openWithUser({ id: 9 }); }, null);
console.log(JSON.stringify(out));
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('failed', 'signed out', 'failed', '', 'alert failed'), $out);
}

// Invoice form: a barcode that could not be asked is no unknown barcode, and
// the terms of the account chosen that did not come are said under the lines.
function test_request_failure_invoice_form_says_what_was_not_read()
{
	$source = request_failure_source('assets/js/erp_invoice_editor.js');
	$start = strpos($source, '    function answerOf(');
	$code = ($start !== false) ? request_failure_part($source, '    function answerOf(', "\n    }\n") : '';
	$code .= "\n" . request_failure_part($source, '    function markBarcode(', "\n    }\n");
	$code .= "\n" . request_failure_part($source, '    function scan(', "\n    }\n");
	$code .= "\n" . request_failure_part($source, '    function refreshZoneRates(', "\n    }\n");
	$code .= "\n" . request_failure_part($source, '    var repriceRequest = 0;', "    function currencyChanged() {");
	$code .= "\n    }\n";
	$out = request_failure_run(<<<'JS'
var window = globalThis, marks = [], next, productsUrl = '/p', zoneRequest = 0, accountSelect = null, currencySelect = { value: 'TRY' }, fxOn = true;
var baseCurrency = 'TRY', texts = { notFound: 'unknown', requestFailed: 'failed', termsMissing: 'terms', repriced: '', repriceDiffering: '' };
window.pgFieldInvalid = function (box, on, text) { marks.push(on ? text : ''); };
window.fetch = function () { return next(); };
var barcodeInput = { value: '123', focus: function () {}, select: function () {} };
var repriceNote = { textContent: '', classList: { toggle: function () {} } };
var root = { getAttribute: function () { return '1'; } };
var line = { dataset: { erpZoneRate: '1' }, querySelector: function () { return { value: '7' }; } };
function rows() { return [line]; } function zoneRows() { return [line]; } function field() { return { value: '1' }; }
function accountParam() { return '&account_id=2'; } function isPurchase() { return false; } function currentCurrency() { return 'TRY'; }
function recalc() {} function trimNumber(t) { return t; } function placeProduct() {}
JS
		. "\n" . $code . "\n" . <<<'JS'
function down() { return Promise.reject(new TypeError('Failed to fetch')); }
function refused() { return Promise.resolve({ ok: false, json: function () { return Promise.resolve({}); } }); }
function none() { return Promise.resolve({ ok: true, json: function () { return Promise.resolve({ product: null }); } }); }
function wait() { return new Promise(function (done) { setTimeout(done, 5); }); }
(async function () {
	var notes = [];
	for (var way of [down, refused, none]) {
		next = way; barcodeInput.value = '123'; scan('123'); await wait(); marks.push(barcodeInput.value, barcodeInput.disabled);
	}
	for (var call of [refreshZoneRates, repriceForAccount, followAccountCurrency]) {
		for (way of [down, refused, none]) {
			next = none; repriceForAccount(); await wait(); repriceNote.textContent = '';
			next = way; call(); await wait(); notes.push(repriceNote.textContent);
		}
	}
	next = down; repriceForAccount(); next = none; repriceForAccount(); await wait(); notes.push(repriceNote.textContent);
	console.log(JSON.stringify([marks, notes]));
})();
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('failed', '123', false, 'failed', '123', false, 'unknown', '123', false), $out[0], 'the barcode box');
	pg_assert_same(array('terms', 'terms', '', 'terms', 'terms', '', 'terms', 'terms', '', ''), $out[1], 'the note under the lines');
}

// Express checkout: the plans of a card that could not be read. Both copies
// of the script, the one of the payment box and the one of the bound part.
function test_request_failure_checkout_plans_of_the_card_before_go()
{
	$source = request_failure_source('includes/fn/widgets_express_order.php');
	$first = request_failure_part($source, "'function fetchInst(inp){var", "\n");
	$second = request_failure_part($source, "'function fetchInst(inp){'\n", ".   '}'\n");

	foreach (array('bound part' => $first, 'payment box' => $second) as $copy => $code) {
		$code = eval('return ' . $code . ';');
		$out = request_failure_run(<<<'JS'
var window = {}, next, sent = 0, apiUrl = '/a', lastBin = '', aborter = null;
var document = { addEventListener: function () {} };
function fetch() { sent++; return next(); }
var parts = {}, form = { parentNode: { querySelector: function (s) { return parts[s] || null; } }, querySelector: function () { return null; } };
var block = { closest: function () { return form; }, querySelector: function (s) { return (parts[s] = parts[s] || { style: {}, innerHTML: '', textContent: '', value: '6' }); } };
function blockFor() { return block; } function currentPriceCents() { return 10000; }
function render(b, data) { b.__pgEoInstData = data; block.querySelector('.pg-eo-installment-list').innerHTML = 'plans'; block.querySelector('.pg-eo-installment-status').textContent = ''; }
JS
			. "\n" . _eo_installment_sync_js() . "\n" . $code . "\n" . <<<'JS'
var plans = { status: 'success', installments: [{ number: 1, total: '100', increase: '0' }, { number: 6, total: '120', increase: '20' }] };
function good() { return Promise.resolve({ ok: true, json: function () { return Promise.resolve(plans); } }); }
function down() { return Promise.reject(new TypeError('Failed to fetch')); }
function refused() { return Promise.resolve({ ok: false, json: function () { return Promise.resolve({ status: 'error' }); } }); }
function wait() { return new Promise(function (done) { setTimeout(done, 5); }); }
var total = parts['.pg-eo-total-formatted'] = { textContent: '', setAttribute: function () {} };
(async function () {
	var out = [];
	for (var way of [down, refused]) {
		next = good; block.querySelector('.pg-eo-installment-input').value = '6'; fetchInst({ value: '552879', closest: function () { return form; } }); await wait(); syncTotals(block);
		next = way; fetchInst({ value: '454671', closest: function () { return form; } }); await wait();
		var asked = sent; fetchInst({ value: '454671', closest: function () { return form; } }); await wait();
		out.push([parts['.pg-eo-installment-status'].textContent, parts['.pg-eo-installment-list'].innerHTML, parts['.pg-eo-installment-input'].value, total.textContent, sent - asked]);
	}
	console.log(JSON.stringify(out));
})();
JS
		);

		if ($out === null) {
			return;
		}

		$row = array(lang('Could not load installments.'), '', '1', '100.00', 1);
		pg_assert_same(array($row, $row), $out, $copy);
	}
}

// A like or an own comment sent in place: no answer asks the page first,
// a refusal goes the plain way, whose answer says why.
function test_request_failure_comment_in_place_asks_before_the_plain_way()
{
	$source = request_failure_source('frontend.src.js');
	$small = request_failure_source('frontend.min.js');
	$copies = array(
		'source' => array(request_failure_part($source, 'var redraw_comment = ', "software_$(document).on('submit', 'form[data-pg-comment-like-form]'"), 'redraw_comment', 'like_comment'),
		'twin' => array('var ' . request_failure_part($small, 'pgCR=function', ';software_$(document).on("submit","form[data-pg-comment-like-form]"'), 'pgCR', 'pgCL'),
	);

	foreach ($copies as $copy => $parts) {
		$code = substr($parts[0], 0, (int) strrpos($parts[0], 'software_$(document)'));
		$out = request_failure_run(<<<'JS'
var log = [], next, taken = true, asked = null;
var row = { querySelector: function () { return null; } };
var window = { DOMParser: 1, FormData: 1, CustomEvent: 1, fetch: function () { return next(); }, dispatchEvent: function (e) { log.push(e.type); asked = e.detail; return !taken; } };
window.CustomEvent = function (type, more) { this.type = type; this.detail = more.detail; };
var CustomEvent = window.CustomEvent, FormData = function () {}, document = { getElementById: function () { return row; } };
function DOMParser() {} DOMParser.prototype.parseFromString = function () { return { getElementById: function () { return null; } }; };
function HTMLFormElement() {} HTMLFormElement.prototype.submit = function () { log.push('plain'); };
var busy = {}, form = { 0: {}, attr: function (n, v) { if (v === undefined) { return n === 'aria-busy' ? busy[n] : '5'; } busy[n] = v; return form; }, removeAttr: function (n) { delete busy[n]; return form; }, find: function () { return { prop: function () {} }; } };
JS
			. "\n" . $code . "\n" . 'var redraw = ' . $parts[1] . ', like = ' . $parts[2] . ";\n" . <<<'JS'
function down() { return Promise.reject(new TypeError('Failed to fetch')); }
function refused() { return Promise.resolve({ ok: false, text: function () { return Promise.resolve(''); }, json: function () { return Promise.resolve({ error: 'x' }); } }); }
function other() { return Promise.resolve({ ok: true, text: function () { return Promise.resolve('<p>sign in</p>'); } }); }
function wait() { return new Promise(function (done) { setTimeout(done, 5); }); }
(async function () {
	var out = [];
	next = down; like(form); await wait(); out.push(log.join(), busy['aria-busy'] || ''); asked && asked.stay(); out.push(busy['aria-busy'] || ''); asked && asked.go(); out.push(log.join());
	log = []; taken = false; like(form); await wait(); out.push(log.join());
	log = []; taken = true; next = refused; like(form); await wait(); out.push(log.join());
	for (var way of [down, refused, other]) { log = []; next = way; redraw('5', '/x', '', function (answered) { log.push(answered); }); await wait(); out.push(log.join()); }
	console.log(JSON.stringify(out));
})();
JS
		);

		if ($out === null) {
			return;
		}

		pg_assert_same(array('pg-send-lost', 'true', '', 'pg-send-lost,plain', 'pg-send-lost,plain', 'plain', 'false', 'true', 'true'), $out, $copy);
	}
}

// The like of a record, and the line at the foot of the window that answers.
function test_request_failure_no_answer_is_said_at_the_foot_of_the_window()
{
	$record = request_failure_source('assets/js/pg_record_like.js');
	$once = request_failure_source('assets/js/pg_send_once.js');
	$out = request_failure_run(<<<'JS'
var on = {}, line = null, log = [], heard = {}, net = 'down', attrs = { 'data-pg-record-like-form': '7', action: '/r' };
var form = { hasAttribute: function (n) { return n in attrs; }, getAttribute: function (n) { return attrs[n] || null; }, setAttribute: function (n, v) { attrs[n] = v; }, removeAttribute: function (n) { delete attrs[n]; } };
var window = { name: '', navigator: { onLine: true }, FormData: 1, addEventListener: function (t, f) { on[t] = f; },
	fetch: function (url, o) { return (o.method === 'HEAD' && net === 'up') ? Promise.resolve({}) : Promise.reject(new TypeError('Failed to fetch')); },
	dispatchEvent: function (e) { var kept = true; e.preventDefault = function () { kept = false; }; if (on[e.type]) { on[e.type](e); } return kept; } };
window.CustomEvent = function (type, more) { this.type = type; this.detail = more.detail; };
var CustomEvent = window.CustomEvent, FormData = function () {}, timers = [];
var navigator = window.navigator, realTimer = setTimeout; setTimeout = function (f, ms) { timers.push(f); return timers.length; };
function HTMLFormElement() {} HTMLFormElement.prototype.submit = function () { log.push('plain'); };
var document = { currentScript: { src: '/s', getAttribute: function (n) { return n === 'data-offline' ? 'no line' : 'wait'; } }, addEventListener: function (t, f) { heard[t] = f; },
	createElement: function () { line = { style: {}, setAttribute: function () {}, textContent: '' }; return line; }, body: { appendChild: function () {} } };
JS
		. "\n" . $once . "\n" . $record . "\n" . <<<'JS'
function press() { heard.submit({ target: form, preventDefault: function () {} }); return new Promise(function (done) { realTimer(done, 5); }); }
function now() { return [line ? line.textContent : '', log.length, 'aria-busy' in attrs]; }
(async function () {
	var out = [];
	await press(); out.push(now());
	timers.forEach(function (f) { f(); }); out.push(now());
	net = 'up'; await press(); out.push(now());
	console.log(JSON.stringify(out));
})();
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('no line', 0, false),
		array('', 0, false),
		// The site answers: the like goes the plain way, as before.
		array('', 1, false),
	), $out);
}

// A page built from a document whose pictures were not stored says how many.
function test_request_failure_document_pictures_not_stored_are_said()
{
	$source = request_failure_source('assets/js/style_designer_document.js');
	$out = request_failure_run(<<<'JS'
var next, said = [], window = { PGDocumentPage: {
	pictures: function () { return ['picture:1', 'picture:2']; },
	build: function (rows, tools) { return ['picture:1', 'picture:2', 'picture:2'].map(tools.src); } } };
var K = { createNode: null, _pgToken: function () { return 't'; }, sdToast: function (text, tone) { said.push(tone + ': ' + text); } }, texts = { built: 'built' };
function esc(t) { return String(t); } function _sdT(t, v) { return t.replace('{var}', v); }
function url() { return '/d'; } function FormData() { this.append = function () {}; }
function fetch() { return next(); }
var host = { make: null, builder: function () { return Promise.resolve(); }, insert: function (nodes) { said.push(nodes.join()); } };
JS
		. "\n" . request_failure_part($source, "    function post(fields) {", "\n    }\n")
		. request_failure_part($source, "    function store(rows, keep, name) {", "\n    }\n")
		. request_failure_part($source, "    function build(host, rows, keep, name) {", "\n    }\n") . <<<'JS'
function answer(body) { return function () { return Promise.resolve({ json: function () { return Promise.resolve().then(function () { return JSON.parse(body); }); } }); }; }
(async function () {
	var out = [], ways = [answer('{"status":"success","pictures":{"1":"/a","2":"/b"}}'), answer('{"status":"success","pictures":{"1":"/a"}}'),
		answer('{"status":"error"}'), answer('<p>sign in</p>'), function () { return Promise.reject(new TypeError('Failed to fetch')); }];
	for (var way of ways) { said = []; next = way; await build(host, [], 'k', 'n'); out.push(said); }
	console.log(JSON.stringify(out));
})();
JS
	);

	if ($out === null) {
		return;
	}

	$lost = "warning: {n} of the document's pictures could not be stored, so the page was built without them. Add them to the page yourself.";
	pg_assert_same(array(
		array('/a,/b,/b', 'success: built'),
		array('/a,,', str_replace('{n}', '1', $lost)),
		array(',,', str_replace('{n}', '2', $lost)),
		array(',,', str_replace('{n}', '2', $lost)),
		array(',,', str_replace('{n}', '2', $lost)),
	), $out);
}

// The palette's Shared and System tabs: a list that was not read is not an empty one.
function test_request_failure_designer_palette_is_not_drawn_empty()
{
	$source = request_failure_source('assets/js/style_designer.src.js');
	$read = request_failure_part($source, "        function _sharedListRead(xhr) {", "\n        }\n");
	$out = request_failure_run($read . <<<'JS'
console.log(JSON.stringify(['', '<p>sign in</p>', '{"status":"error","message":"x"}', '{"status":"success"}', '{"status":"success","items":[{"id":1}]}'].map(function (t) { return _sharedListRead({ responseText: t }); })));
JS
	);

	if ($out !== null) {
		pg_assert_same(array(null, null, null, array(), array(array('id' => 1))), $out);
	}

	$shared = request_failure_part($source, "        function loadSharedTab() {", "\n        }\n");
	$system = request_failure_part($source, "        function _refreshSystemTabFromServer() {", "\n        }\n");
	$tools = <<<'JS'
var body, sent = 0, said = [], again = null, path = '/', _systemWidgetItems = [{ id: 7, is_system_widget: 1 }], _systemTabFetched = false, _sdPalSearchAsked = false, _sharedCache = {};
var list = { innerHTML: '' };
var document = { getElementById: function (id) { return id === 'sd-shared-list' ? list : id === 'sd-shared-refresh' && list.innerHTML.indexOf('id="sd-shared-refresh"') > 0 ? { addEventListener: function (t, f) { again = f; } } : null; } };
function XMLHttpRequest() { this.open = this.setRequestHeader = function () {}; this.send = function () { sent++; this.readyState = 4; this.responseText = body; this.onreadystatechange(); }; }
function esc(t) { return String(t); } function _sdT(t) { return t; }
function sdToast(text, tone) { said.push(tone + ': ' + text); } function loadSystemTab() { said.push('drawn'); } function _sdPalSearchDrawn() {}
JS;
	$out = request_failure_run($tools . "\n" . $read . $shared . $system . <<<'JS'
var out = [];
['', '<p>sign in</p>', '{"status":"error"}'].forEach(function (t) {
	body = t; list.innerHTML = ''; again = null; said = [];
	loadSharedTab(); var before = sent; if (again) { again(); }
	_refreshSystemTabFromServer();
	out.push([list.innerHTML.indexOf('The list could not be loaded.') > 0, list.innerHTML.indexOf('no shared component') > 0, sent - before, _systemWidgetItems.length, said.join()]);
});
console.log(JSON.stringify(out));
JS
	);

	if ($out !== null) {
		$failed = array(true, false, 2, 1, 'error: The list could not be loaded.,drawn');
		pg_assert_same(array($failed, $failed, $failed), $out);
	}
}
