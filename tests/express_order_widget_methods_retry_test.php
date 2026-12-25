<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping methods of the designed Express Order page
 * (_eo_render_widget_js(), includes/fn/widgets_express_order.php), its script
 * run under Node: only the answer of the last request is drawn, and an
 * address whose methods could not be read is asked for again, and the method
 * the visitor chose is never replaced by the page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _eo_widget_methods_run($steps)
{
	$out = array();
	$code = 1;
	if (function_exists('exec')) @exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return null;

	$js = _eo_render_widget_js(7, 'eo_form', true, array(array('id' => 3)), '/', array('shipping_drawn' => 0, 'shipping' => 0, 'total' => 2700));
	pg_assert_true(preg_match('~<script>\s*(\(function\(\)\{\s*var FORM_ID.*?\}\)\(\);)\s*</script>~s', $js, $found) === 1, 'the script is found');

	$harness = <<<'JS'
var listeners = { form: {}, window: {} }, timers = [], clock = 0, requests = [];
function listen(where) { return function (t, f) { (listeners[where][t] = listeners[where][t] || []).push(f); }; }
function fire(where, type, target) { (listeners[where][type] || []).forEach(function (f) { f({ type: type, target: target }); }); }
function node(name, value) {
	return { name: name || '', value: value || '', innerHTML: '', textContent: '', disabled: false, attrs: {},
		style: { display: '', setProperty: function (k, v) { this[k] = v; }, removeProperty: function (k) { this[k] = ''; } },
		classList: { contains: function () { return false; } },
		setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return k === 'data-pg-eo-rid' ? '3' : (k in this.attrs ? this.attrs[k] : null); },
		hasAttribute: function () { return false; }, removeAttribute: function () {}, dispatchEvent: function () {},
		addEventListener: function () {}, querySelector: function () { return null; }, querySelectorAll: function () { return []; } };
}
var fields = {}, status = node(), list = node(), picked = node(), wanted = node(), shipping = node();
['address_1', 'city', 'state', 'zip_code', 'country'].forEach(function (f) { fields[f] = node('shipping_3_' + f, 'x'); });
var form = node();
form.addEventListener = listen('form');
form.querySelector = function (s) {
	if (s.indexOf('.pg-eo-methods-status') > 0) return status;
	if (s.indexOf('.pg-eo-methods-list') > 0) return list;
	if (s.indexOf('.pg-eo-method-input') > 0) return picked;
	if (s.indexOf('.pg-eo-method-wanted') > 0) return wanted;
	var m = /name="shipping_3_(\w+)"\]/.exec(s);
	return (m && s.indexOf('input') !== 0 && fields[m[1]]) || null;
};
form.querySelectorAll = function (s) {
	if (s !== 'input.pg-eo-method-radio:checked' || !picked.value) return [];
	var radio = node();
	radio.setAttribute('data-pg-eo-cost', 5);
	return [radio];
};
var document = { getElementById: function () { return form; }, querySelector: function () { return null; }, querySelectorAll: function (s) { return s === '.pg-eo-shipping-formatted' ? [shipping] : []; }, addEventListener: function () {} };
var window = { addEventListener: listen('window') }, software_money_format = null;
function Event() {} function CustomEvent() {}
function setTimeout(f, ms) { timers.push({ f: f, at: clock + (ms || 0) }); return timers.length; }
function clearTimeout(id) { if (id && timers[id - 1]) timers[id - 1].f = null; }
function fetch(url, options) {
	var body = JSON.parse(options.body);
	return new Promise(function (yes, no) { if (body.action === 'get_shipping_methods') requests.push({ body: body, yes: yes, no: no }); });
}
function settle() { return new Promise(function (r) { setImmediate(r); }); }
var says = {
	set: function (f, v) { fields[f].value = v; },
	change: function (f) { fire('form', 'change', fields[f]); },
	leave: function (f) { fire('form', 'focusout', fields[f]); },
	online: function () { fire('window', 'online'); },
	wait: function (ms) { clock += ms; timers.slice().forEach(function (t) { if (t.f && t.at <= clock) { var f = t.f; t.f = null; f(); } }); },
	answer: function (n, name, choice) { requests[n].yes({ json: function () { return Promise.resolve({ status: 'success', shipping_methods: [{ id: 1, name: name, cost: 5 }, { id: 2, name: name + ' 2', cost: 5 }],
		choice: choice || { chosen: '', default: '1', state: '', notice: '' } }); } }); },
	pick: function (id) { var radio = node('', id); radio.classList.contains = function () { return true; }; fire('form', 'change', radio); },
	refuse: function (n, why) { requests[n].yes({ json: function () { return Promise.resolve({ status: 'error', message: why }); } }); },
	lost: function (n) { requests[n].no(new TypeError('Failed to fetch')); },
	broken: function (n) { requests[n].yes({ json: function () { return Promise.reject(new SyntaxError('html')); } }); }
};
JS;
	$script = $harness . "\n" . $found[1] . "\n(async function () { var steps = " . json_encode($steps) . ";\n"
		. "for (var i = 0; i < steps.length; i++) { says[steps[i][0]].apply(null, steps[i].slice(1)); await settle(); await settle(); }\n"
		. "var names = (list.innerHTML.match(/<strong>[^<]*/g) || []).map(function (s) { return s.slice(8); });\n"
		. "console.log(JSON.stringify({ asked: requests.map(function (r) { return r.body.zip_code; }), own: requests.map(function (r) { return r.body.chosen_method_id; }), posted: picked.value, wanted: wanted.value, shipping: shipping.textContent, methods: names, status: status.style.display === 'none' ? '' : (status.innerHTML || status.textContent) })); })();";
	$file = tempnam(sys_get_temp_dir(), 'pgship');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), implode("\n", $out));

	return is_array($answer) ? $answer : null;
}

function _eo_widget_methods_lost_words()
{
	return lang('The shipping methods cannot be read now. They will be asked for again when there is a connection.');
}

function test_express_order_widget_methods_are_drawn_and_not_asked_for_again()
{
	$r = _eo_widget_methods_run(array(array('answer', 0, 'Ground'), array('leave', 'zip_code'), array('online'), array('wait', 60000)));
	if ($r === null) return;
	pg_assert_same(array('Ground', 'Ground 2'), $r['methods']);
	pg_assert_same(array('x'), $r['asked']);
	pg_assert_same('', $r['status']);
}

function test_express_order_widget_methods_older_answer_is_not_drawn()
{
	$change = array(array('set', 'zip_code', '10001'), array('change', 'zip_code'), array('wait', 600));
	$r = _eo_widget_methods_run(array_merge($change, array(array('answer', 1, 'New'), array('answer', 0, 'Old'))));
	if ($r === null) return;
	pg_assert_same(array('x', '10001'), $r['asked']);
	pg_assert_same(array('New', 'New 2'), $r['methods'], 'the older answer lands last');

	$r = _eo_widget_methods_run(array_merge($change, array(array('answer', 1, 'New'), array('lost', 0), array('wait', 60000))));
	pg_assert_same(array('New', 'New 2'), $r['methods'], 'the older request fails last');
	pg_assert_same('', $r['status']);
	pg_assert_same(array('x', '10001'), $r['asked'], 'and asks for nothing');

	$r = _eo_widget_methods_run(array_merge($change, array(array('refuse', 1, 'Not there.'), array('answer', 0, 'Old'))));
	pg_assert_same(array(), $r['methods'], 'the newer address is refused');
	pg_assert_contains('Not there.', $r['status']);

	$r = _eo_widget_methods_run(array(array('set', 'zip_code', '10001'), array('change', 'zip_code'), array('answer', 0, 'Old')));
	pg_assert_same(array(), $r['methods'], 'the new address is not asked for yet');

	$r = _eo_widget_methods_run(array(array('set', 'country', ''), array('change', 'zip_code'), array('wait', 600), array('answer', 0, 'Old')));
	pg_assert_same(array(), $r['methods'], 'no country is on the page');
}

function test_express_order_widget_methods_are_asked_for_again_after_a_lost_connection()
{
	$ways = array('the connection is back' => array('online'), 'a field is left unchanged' => array('leave', 'zip_code'), 'the clock' => array('wait', 10000));
	foreach ($ways as $name => $way) {
		$r = _eo_widget_methods_run(array(array('lost', 0), $way));
		if ($r === null) return;
		pg_assert_same(array('x', 'x'), $r['asked'], $name);

		$r = _eo_widget_methods_run(array(array('lost', 0), $way, array('answer', 1, 'Ground'), array('wait', 60000)));
		pg_assert_same(array('Ground', 'Ground 2'), $r['methods'], $name);
		pg_assert_same('', $r['status'], $name . ': the sentence is gone');
		pg_assert_same(array('x', 'x'), $r['asked'], $name . ': asked once');
	}
}

function test_express_order_widget_methods_failure_is_said()
{
	foreach (array('lost', 'broken') as $how) {
		$r = _eo_widget_methods_run(array(array($how, 0)));
		if ($r === null) return;
		pg_assert_same(_eo_widget_methods_lost_words(), $r['status'], $how);
	}
	$r = _eo_widget_methods_run(array(array('broken', 0), array('wait', 60000)));
	pg_assert_same(array('x'), $r['asked'], 'an answer that cannot be read is not repeated by the clock');
}

// A field changed and then left is one request, not two.
function test_express_order_widget_methods_change_after_a_failure_asks_once()
{
	$r = _eo_widget_methods_run(array(array('lost', 0), array('set', 'zip_code', '10001'), array('change', 'zip_code'), array('leave', 'zip_code'), array('wait', 600)));
	if ($r === null) return;
	pg_assert_same(array('x', '10001'), $r['asked']);
}

// The answer to a date that does not offer the visitor's method 2.
function _eo_widget_methods_gone()
{
	return array('chosen' => '', 'default' => '', 'state' => 'gone', 'notice' => 'Not for this date.');
}

function test_express_order_widget_methods_default_is_no_choice()
{
	$date = array(array('set', 'zip_code', '10001'), array('change', 'zip_code'), array('wait', 600));
	$r = _eo_widget_methods_run(array_merge(array(array('answer', 0, 'Ground')), $date,
		array(array('answer', 1, 'Ground', array('chosen' => '', 'default' => '2', 'state' => '', 'notice' => '')))));
	if ($r === null) return;
	pg_assert_same(array('', ''), $r['own'], 'the page sends no choice of the visitor');
	pg_assert_same('2', $r['posted'], 'the next default takes its place');
	pg_assert_same('', $r['wanted']);
	pg_assert_same('', $r['status'], 'without a word');
}

function test_express_order_widget_methods_a_chosen_one_that_goes_is_asked_for_again()
{
	$date = array(array('set', 'zip_code', '10001'), array('change', 'zip_code'), array('wait', 600));
	$gone = array_merge(array(array('answer', 0, 'Ground'), array('pick', '2')), $date, array(array('answer', 1, 'Ground', _eo_widget_methods_gone())));
	$r = _eo_widget_methods_run($gone);
	if ($r === null) return;
	pg_assert_same(array('', '2'), $r['own'], 'the visitor\'s own method is sent');
	pg_assert_same('', $r['posted'], 'nothing is chosen for them');
	pg_assert_same('2', $r['wanted'], 'the choice is kept');
	pg_assert_same('—', $r['shipping'], 'no shipping in the totals');
	pg_assert_contains('Not for this date.', $r['status']);

	$back = array_merge($gone, array(array('set', 'zip_code', 'x'), array('change', 'zip_code'), array('wait', 600),
		array('answer', 2, 'Ground', array('chosen' => '2', 'default' => '', 'state' => '', 'notice' => ''))));
	$r = _eo_widget_methods_run($back);
	pg_assert_same(array('', '2', '2'), $r['own'], 'asked for with the first choice');
	pg_assert_same('2', $r['posted'], 'and it is back');
	pg_assert_same('', $r['status']);

	$r = _eo_widget_methods_run(array_merge($gone, array(array('pick', '1'))));
	pg_assert_same('1', $r['posted']);
	pg_assert_same('1', $r['wanted'], 'another pick replaces the first');
	pg_assert_same('', $r['status'], 'the sentence is answered');
}

// Every method is a pickup: none is ticked, and the page asks.
function test_express_order_widget_methods_asks_when_there_is_no_default()
{
	$r = _eo_widget_methods_run(array(array('answer', 0, 'Shop', array('chosen' => '', 'default' => '', 'state' => '', 'notice' => ''))));
	if ($r === null) return;
	pg_assert_same('', $r['posted']);
	pg_assert_same(lang('Please select a shipping method.'), $r['status']);
}
