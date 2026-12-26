<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the payment part of the Express Order widget
 * (includes/fn/widgets_express_order.php): the card fields show, and are
 * required, only while the order is paid by card, and at a total of 0 no
 * payment method is asked, as submit_order() takes the order.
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

// Runs the widget's script on a form with the payment part and returns, after
// each step, whether the methods, the "nothing to pay" line and the card
// fields show, whether the card fields are required and whether a method is
// posted; null without Node. $method: the one picked, or the only one as a
// hidden field ('single:<method>').
function _eopf_run($total, $method, $steps = array(), $box_attrs = array(), $hosted_box = false)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return null;

	$js = _eo_render_widget_js(7, 'eo_form', true, array(array('id' => 3)), '/', array('shipping_drawn' => 0, 'shipping' => 0, 'total' => $total));
	preg_match_all('#<script>(.*?)</script>#s', $js, $m);
	$single = strpos($method, 'single:') === 0;

	$page = '
var listeners = {}, answers = [], states = [];
function node(attrs) {
	return { attrs: attrs || {}, value: "", disabled: false, style: { display: "", setProperty: function (k, v) { this[k] = v; }, removeProperty: function (k) { this[k] = ""; } },
		setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
		hasAttribute: function (k) { return k in this.attrs; }, removeAttribute: function (k) { delete this.attrs[k]; },
		addEventListener: function () {}, querySelectorAll: function () { return []; }, querySelector: function () { return null; },
		dispatchEvent: function (e) { fire(this); } };
}
function fire(target) { (listeners.change || []).forEach(function (f) { f({ target: target }); }); }
function Event() {}
function CustomEvent() {}
var form = node(), box = node(' . json_encode((object)$box_attrs) . '), note = node(), method = node(), cc = node(), buy = node();
var number = node({ required: "" }), code = node({ "data-pg-cc-required": "1" }), span = node(), total = node(), hosted = node();
method.name = "payment_method"; method.value = ' . json_encode($single ? substr($method, 7) : $method) . ';
total.value = ' . json_encode(number_format($total / 100, 2, '.', '')) . ';
cc.querySelectorAll = function (s) {
	return [number, code].filter(function (el) {
		return s === "[data-pg-cc-required]" ? el.hasAttribute("data-pg-cc-required") : el.hasAttribute("required") && !el.hasAttribute("data-pg-cc-required");
	});
};
var picks = [];
function all(s) {
	if (s === "[data-pg-eo-methods]") return [box];
	if (s === "[data-pg-eo-nothing-due]") return [note];
	if (s === "[data-pg-eo-cc-fields]") return [cc];
	if (s === "[name=\"submit_purchase_now\"]") return [buy];
	if (s === "[data-pg-payment-hosted]") return ' . ($hosted_box ? '[hosted]' : '[]') . ';
	if (s === "input[name=\"payment_method\"]") return [method];
	if (s === "input[name=\"payment_method\"]:checked") return ' . ($single ? '[]' : '[method]') . ';
	if (s === "input[type=\"hidden\"][name=\"payment_method\"]") return ' . ($single ? '[method]' : '[]') . ';
	if (s === "input[name=\"total\"]") return [total];
	if (s === ".pg-eo-total-formatted") return [span];
	if (s === "input.pg-eo-method-radio:checked") return picks;
	if (s.indexOf(".pg-eo-method-input") > 0) return [node()];
	return [];
}
form.querySelectorAll = all;
form.querySelector = function (s) { return all(s)[0] || null; };
form.addEventListener = function (t, f) { (listeners[t] = listeners[t] || []).push(f); };
form.dispatchEvent = function () {};
var document = { getElementById: function () { return form; }, querySelector: form.querySelector, querySelectorAll: all, addEventListener: function () {} };
var software_money_format = null, window = { addEventListener: function () {} };
function setTimeout(f) { f(); return 1; }
function clearTimeout() {}
function thenable(v) { return { then: function (f) { return thenable(f(v)); }, catch: function () { return this; } }; }
function fetch() { return thenable({ json: function () { return answers.shift(); } }); }
function ship(cost) {
	var r = node({ "data-pg-eo-cost": String(cost), "data-pg-eo-rid": "3" });
	r.classList = { contains: function (c) { return c === "pg-eo-method-radio"; } };
	picks = [r];
	fire(r);
}
function pay(value) { method.value = value; fire(method); }
function tax(cents) {
	answers.push({ status: "success", subtotal: 0, discount: 0, tax: cents, shipping: 0, shipping_drawn: 0, gift_card_discount: 0,
		gift_card_credit: 0, gift_card_cards: 0, gift_card_lines: 0, surcharge: 0, total: cents, total_with_surcharge: cents });
	fire({ name: "billing_country", value: "XX" });
}
function state() {
	var shows = function (el) { return el.style.display !== "none"; };
	states.push([shows(box), shows(note), shows(cc), number.hasAttribute("required") && code.hasAttribute("required"), !method.disabled].concat(box.hasAttribute("data-pg-eo-none") ? [shows(buy) && !buy.disabled] : []));
}
' . end($m[1]) . '
state();
' . implode("\nstate();\n", $steps) . '
' . ($steps ? 'state();' : '') . '
console.log(JSON.stringify(states));';

	$file = tempnam(sys_get_temp_dir(), 'pgeopay');
	file_put_contents($file, $page);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	return json_decode(implode("\n", $out), true);
}

// methods, "nothing to pay" line, card fields, card required, method posted
function _eopf_card()  { return array(true, false, true, true, true); }
function _eopf_other() { return array(true, false, false, false, true); }
function _eopf_free()  { return array(false, true, false, false, false); }

function test_eo_payment_card_fields_follow_the_method()
{
	$states = _eopf_run(5000, 'Credit/Debit Card', array('pay("Offline Payment");', 'pay("Credit/Debit Card");'));
	if ($states === null) return;
	pg_assert_same(array(_eopf_card(), _eopf_other(), _eopf_card()), $states, 'several methods');
	pg_assert_same(array(_eopf_other()), _eopf_run(5000, 'single:Offline Payment'), 'one other method');
	pg_assert_same(array(_eopf_card()), _eopf_run(5000, 'single:Credit/Debit Card'), 'the card alone');
}

function test_eo_payment_nothing_to_pay_asks_no_method()
{
	$states = _eopf_run(0, 'Credit/Debit Card');
	if ($states === null) return;
	pg_assert_same(array(_eopf_free()), $states);
	pg_assert_same(array(_eopf_free()), _eopf_run(0, 'single:Credit/Debit Card'));
}

function test_eo_payment_follows_the_total_on_the_page()
{
	$states = _eopf_run(0, 'Credit/Debit Card', array('ship(12.5);', 'ship(0);', 'tax(300);', 'tax(0);'));
	if ($states === null) return;
	pg_assert_same(array(_eopf_free(), _eopf_card(), _eopf_free(), _eopf_card(), _eopf_free()), $states, 'the shipping, then the tax');
	pg_assert_same(array(_eopf_free(), _eopf_other()), _eopf_run(0, 'Offline Payment', array('ship(12.5);')));
}

// submit_order() asks for a method when a line is paid again later, whatever
// is charged today.
function test_eo_payment_paid_again_later_asks_for_a_method()
{
	$states = _eopf_run(0, 'Credit/Debit Card', array(), array('data-pg-eo-recurring' => '1'));
	if ($states === null) return;
	pg_assert_same(array(_eopf_card()), $states);

	$line = array('recurring' => 1, 'price' => 1000, 'quantity' => 1);
	pg_assert_true(pg_eo_layout_flags(array($line), array('total' => 0))['has_payment'], 'a converted layout');
	pg_assert_false(pg_eo_layout_flags(array(array('price' => 0) + $line), array('total' => 0))['has_payment'], 'a free one');
}

// The payment service's fields are drawn for an amount: where the page came
// with nothing to pay they are not there, and the site's own take no card.
function test_eo_payment_hosted_card_never_falls_back()
{
	$states = _eopf_run(0, 'Credit/Debit Card', array('ship(5);'), array('data-pg-eo-hosted' => '1'));
	if ($states === null) return;
	pg_assert_same(array(_eopf_free(), _eopf_other()), $states);
	pg_assert_same(array(_eopf_card()), _eopf_run(5000, 'Credit/Debit Card', array(), array('data-pg-eo-hosted' => '1'), true));
}

// No method is left: no purchase button while there is something to pay.
function test_eo_payment_no_method_left_no_purchase_button()
{
	$button = function ($states) { return array_map(function ($state) { return $state[5]; }, $states); };
	$states = _eopf_run(5000, 'single:', array('tax(0);', 'tax(300);'), array('data-pg-eo-none' => '1'));
	if ($states === null) return;
	pg_assert_same(array(false, true, false), $button($states), 'it follows the total');
	pg_assert_same(array(false), $button(_eopf_run(0, 'single:', array(), array('data-pg-eo-none' => '1', 'data-pg-eo-recurring' => '1'))), 'a line paid again later');

	pg_assert_contains('data-pg-eo-none="1"', _eo_payment_box_html('', true));
	pg_assert_false(strpos(_eo_payment_box_html(''), 'data-pg-eo-none'));
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(2, substr_count($source, '_eo_payment_box_html(_eo_no_payment_method_html($recurring || !$offline_offered), true)'), 'both ways the methods are drawn');
}

function test_eo_payment_box_markup()
{
	foreach (array(_eo_render_payment_methods_only(null), _eo_render_payment_methods(null, array())) as $html) {
		pg_assert_contains('data-pg-eo-methods="1"', $html);
		pg_assert_contains('data-pg-eo-nothing-due="1" style="display:none"', $html);
	}
	// The parts with a script of their own leave a switched off method alone.
	pg_assert_contains('(p&&!p.disabled)?p.value:""', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sms_codes.php'));
	pg_assert_contains('radio.disabled ? \'\' : radio.value', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/payment_hosted.js'));
}
