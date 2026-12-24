<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the express order page's order summary
 * (includes/fn/widgets_express_order.php): every figure of a designed page
 * is marked for the page's script whatever markup it stands in, and the
 * script moves all of them together when the address or the shipping method
 * changes, so the summary adds up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every figure the script rewrites gets its class, in the designer's markup
// and in plain text alike; one that has its class already is left alone.
function test_express_order_summary_figures_marked()
{
	$classes = array(
		'__cart_subtotal' => 'pg-eo-subtotal-formatted',
		'__cart_discount' => 'pg-eo-discount-formatted',
		'__cart_tax' => 'pg-eo-tax-formatted',
		'__cart_shipping' => 'pg-eo-shipping-formatted',
		'__cart_gift_card_discount' => 'pg-eo-gift-card-formatted',
		'__cart_surcharge' => 'pg-eo-surcharge-formatted',
		'__cart_total' => 'pg-eo-total-base-formatted',
		'__cart_total_with_surcharge' => 'pg-eo-total-formatted',
		'__cart_total_charged' => 'pg-eo-charged-formatted',
	);
	foreach ($classes as $token => $class) {
		pg_assert_same(
			'<td><span class="pg-eo-tot-value "><span class="' . $class . '">^^' . $token . '^^</span></span></td>',
			_eo_mark_summary_figures('<td><span class="pg-eo-tot-value ">^^' . $token . '^^</span></td>'),
			$token
		);
		$marked = '<span class="pg-eo-tot-value ' . $class . '">^^' . $token . '^^</span>';
		pg_assert_same($marked, _eo_mark_summary_figures($marked), $token . ' marked already');
	}
	pg_assert_same(
		'<p>VAT: <span class="pg-eo-tax-formatted">^^__cart_tax^^</span> included</p>',
		_eo_mark_summary_figures('<p>VAT: ^^__cart_tax^^ included</p>'),
		'inside a sentence'
	);
}

// A token in an attribute, a script, a form control or a comment is no place
// for markup, and one with a format keeps it.
function test_express_order_summary_figures_left_alone()
{
	foreach (array(
		'<a title="^^__cart_tax^^" data-a=\'1 > ^^__cart_total^^\'>x</a>',
		'<script>var a = 1 < 2, t = "^^__cart_total^^";</script>',
		'<option value="1">^^__cart_total^^</option>',
		'<textarea>^^__cart_total^^</textarea>',
		'<!-- it\'s ^^__cart_tax^^ -->',
		'<b>^^__cart_total^^%%upper%%</b>',
		'<b>^^__cart_total_cents^^ ^^__cart_count^^</b>',
		'',
	) as $html) {
		pg_assert_same($html, _eo_mark_summary_figures($html), $html);
	}
}

// A row that may come with the address or the shipping method stays in the
// page, hidden; one that cannot come is left to the visibility pass.
function test_express_order_summary_live_rows()
{
	$tree = array('children' => array(
		_eo_sem('tr', 'x', 'Gift', array('bindings' => array('eo_visible_if' => 'has_gift_card'))),
		_eo_sem('tr', '', 'Surcharge', array('bindings' => array('eo_visible_if' => 'has_surcharge'), 'style' => 'color:red')),
	));

	$possible = $tree;
	$ctx = array('has_gift_card' => false, 'has_surcharge' => false);
	_eo_keep_live_rows($possible, $ctx, array('has_gift_card' => true, 'has_surcharge' => true));
	_eo_apply_visibility_bindings($possible, $ctx);
	pg_assert_same(2, count($possible['children']), 'both stay');
	$html = _render_tree_node($possible['children'][0], 0, 0) . _render_tree_node($possible['children'][1], 0, 0);
	pg_assert_contains('pg-eo-gift-card-row', $html);
	pg_assert_contains('pg-eo-surcharge-row', $html);
	pg_assert_same(2, substr_count($html, 'display:none !important'), 'both hidden');
	pg_assert_contains('color:red', $html, 'the own style stays');

	$never = $tree;
	_eo_keep_live_rows($never, $ctx, array());
	_eo_apply_visibility_bindings($never, $ctx);
	pg_assert_same(0, count($never['children']), 'neither can come');

	$shown = $tree;
	$ctx = array('has_gift_card' => true, 'has_surcharge' => true);
	_eo_keep_live_rows($shown, $ctx, array('has_gift_card' => true, 'has_surcharge' => true));
	_eo_apply_visibility_bindings($shown, $ctx);
	$html = _render_tree_node($shown['children'][0], 0, 0);
	pg_assert_contains('pg-eo-gift-card-row', $html, 'marked while shown');
	pg_assert_false(strpos($html, 'display:none') !== false, 'not hidden');
}

// Runs the page script over a page that holds the summary's figures and
// returns what each shows after the steps; null without Node.
function express_order_summary_test_run($totals, $steps, $surcharge_units = 0, $rate = 0)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$js = _eo_render_widget_js(7, 'eo_form', true, array(array('id' => 3)), '/', $totals);
	// The page's own script is the last one; what stands before it (the
	// district box) needs a browser.
	preg_match_all('#<script>(.*?)</script>#s', $js, $m);
	$script = str_replace('var SURCHARGE_UNITS = 0;', 'var SURCHARGE_UNITS = ' . (int)$surcharge_units . ';', end($m[1]));
	$total = number_format(($totals['total'] - ($totals['surcharge'] ?? 0)) / 100, 2, '.', '');

	$page = '
var els = {}, listeners = {}, answers = [], events = [];
function el(sel, text) {
	var e = { sel: sel, textContent: text || "", value: "", attrs: {}, style: { display: "",
		setProperty: function (k, v) { this[k] = v; }, removeProperty: function (k) { this[k] = ""; } },
		setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
		hasAttribute: function (k) { return k in this.attrs; }, removeAttribute: function (k) { delete this.attrs[k]; },
		addEventListener: function () {}, querySelectorAll: function () { return []; }, querySelector: function () { return null; } };
	els[sel] = [e];
	return e;
}
function all(sel) { return sel.split(",").reduce(function (a, s) { return a.concat(els[s.trim()] || []); }, []); }
["subtotal", "discount", "tax", "shipping", "gift-card", "surcharge", "total-base", "total", "charged"].forEach(function (n) { el(".pg-eo-" + n + "-formatted", "1"); });
["gift-card", "surcharge", "subtotal"].forEach(function (n) { el(".pg-eo-" + n + "-row"); });
var hidden = el("input[name=\"total\"]"), hiddenCard = el("input[name=\"total_with_surcharge\"]");
hidden.value = ' . json_encode($total) . ';
var form = el("form");
form.querySelector = function (s) { return all(s)[0] || null; };
form.querySelectorAll = all;
form.addEventListener = function (t, f) { (listeners[t] = listeners[t] || []).push(f); };
form.dispatchEvent = function (e) { events.push(e.detail); };
form.parentNode = form;
function CustomEvent(t, o) { this.type = t; this.detail = o.detail; }
var document = { getElementById: function () { return form; }, querySelector: function (s) { return all(s)[0] || null; }, querySelectorAll: all, addEventListener: function () {} };
var software_money_format = ' . ($rate > 0 ? '{ symbol: "", suffix: "", rate: ' . $rate . ' }' : 'null') . ';
var window = { addEventListener: function () {} };
function setTimeout(f) { f(); return 1; }
function clearTimeout() {}
function thenable(v) { return { then: function (f) { return thenable(f(v)); }, catch: function () { return this; } }; }
function fetch() { return thenable({ json: function () { return answers.shift(); } }); }
function fire(name, target) { target.name = name; (listeners.change || []).forEach(function (f) { f({ target: target }); }); }
function pick(cost) {
	var hid = el(".pg-eo-shipping-methods[data-pg-eo-rid=\"3\"] .pg-eo-method-input");
	var r = el("input.pg-eo-method-radio:checked");
	r.value = "9"; r.attrs = { "data-pg-eo-cost": String(cost), "data-pg-eo-rid": "3" };
	r.classList = { contains: function (c) { return c === "pg-eo-method-radio"; } };
	fire("pg_eo_ship_picker_3", r);
}
function address(answer) { answer.status = "success"; answers.push(answer); fire("billing_country", { value: "XX" }); }
function pay(method) { var p = el("input[name=\"payment_method\"]:checked"); p.value = method; fire("payment_method", p); }
' . $script . '
' . $steps . '
var show = {};
Object.keys(els).forEach(function (s) {
	var m = s.match(/^\.pg-eo-(.*)-(formatted|row)$/);
	if (m) show[m[2] === "row" ? m[1] + " row" : m[1]] = m[2] === "row" ? els[s][0].style.display !== "none" : els[s][0].textContent;
});
show.posted = hidden.value; show.posted_card = hiddenCard.value; show.events = events;
console.log(JSON.stringify(show));';

	$file = tempnam(sys_get_temp_dir(), 'pgeosum');
	file_put_contents($file, $page);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function express_order_summary_test_totals($over = array())
{
	return $over + array(
		'shipping_drawn' => 0, 'shipping' => 0, 'total' => 27063, 'surcharge' => 0,
		'gift_card_discount' => 0, 'gift_card_credit' => 0, 'gift_card_cards' => 0, 'gift_card_lines' => 0,
	);
}

// An address that takes no tax, and one that takes it on a cart that had none.
function test_express_order_summary_tax_follows_address()
{
	$answer = '{subtotal: 25000, discount: 0, tax: %d, shipping: 0, shipping_drawn: 0, gift_card_discount: 0, gift_card_credit: 0, gift_card_cards: 0, gift_card_lines: 0, surcharge: 0, total: %d, total_with_surcharge: %d}';
	$show = express_order_summary_test_run(express_order_summary_test_totals(), 'address(' . sprintf($answer, 0, 25000, 25000) . ');');
	if ($show === null) return;
	pg_assert_same(array('250.00', '0.00', '250.00', '250.00', '250.00'), array($show['subtotal'], $show['tax'], $show['total'], $show['total-base'], $show['posted']), 'no tax');
	pg_assert_contains('250.00', $show['charged'], 'the amount charged');

	$show = express_order_summary_test_run(express_order_summary_test_totals(array('total' => 25000)), 'address(' . sprintf($answer, 2063, 27063, 27063) . ');');
	pg_assert_same(array('20.63', '270.63', '270.63'), array($show['tax'], $show['total'], $show['posted']), 'tax on a cart that had none');
}

// Shipping from nothing to a paid method and back.
function test_express_order_summary_shipping_pick()
{
	$show = express_order_summary_test_run(express_order_summary_test_totals(), 'pick(49.9);');
	if ($show === null) return;
	pg_assert_same(array('49.90', '320.53', '320.53', '320.53'), array($show['shipping'], $show['total'], $show['total-base'], $show['posted']), 'a paid method');
	pg_assert_contains('320.53', $show['charged'], 'the amount charged');

	$show = express_order_summary_test_run(express_order_summary_test_totals(), 'pick(49.9); pick(0);');
	pg_assert_same(array(lang('Free'), '270.63', '270.63'), array($show['shipping'], $show['total'], $show['posted']), 'a free one again');
}

// While the method picked is the stored one, the shipping stays the one the
// order is charged, a minor unit below the method's cost; another moves the
// total by the difference.
function test_express_order_summary_settled_shipping()
{
	$totals = express_order_summary_test_totals(array('shipping_drawn' => 999, 'shipping' => 998, 'total' => 5792));
	$show = express_order_summary_test_run($totals, 'pick(9.99);');
	if ($show === null) return;
	pg_assert_same(array('9.98', '57.92'), array($show['shipping'], $show['total']), 'the stored method');
	$show = express_order_summary_test_run($totals, 'pick(20);');
	pg_assert_same(array('20.00', '67.94'), array($show['shipping'], $show['total']), 'another method');
}

// The card surcharge, its row, the total and the amount charged follow the
// payment method and the shipping; the total without it stays beside them.
function test_express_order_summary_surcharge()
{
	$totals = express_order_summary_test_totals(array('total' => 10200, 'surcharge' => 200));
	$show = express_order_summary_test_run($totals, 'pick(50);', 2000);
	if ($show === null) return;
	pg_assert_same(array(true, '3.00', '150.00', '153.00', '150.00', '153.00'),
		array($show['surcharge row'], $show['surcharge'], $show['total-base'], $show['total'], $show['posted'], $show['posted_card']), 'the card');
	pg_assert_contains('153.00', $show['charged'], 'the amount charged');

	$show = express_order_summary_test_run($totals, 'pick(50); pay("Offline Payment");', 2000);
	pg_assert_same(array(false, '150.00'), array($show['surcharge row'], $show['total']), 'another method');
	pg_assert_contains('150.00', $show['charged'], 'the amount charged by another method');
}

// What the cards could pay of another total: their balances, none on an
// order of gift cards alone, and the gift card lines no card pays.
function test_express_order_gift_card_room()
{
	$line = array('price' => 1000, 'quantity' => 2, 'tax_total' => 0, 'tax_rate' => null, 'recurring' => 0,
		'recurring_start_date' => '', 'start_days' => 0, 'gift_card' => 0);
	$card = array('price' => 5000, 'quantity' => 1, 'gift_card' => 1) + $line;
	$balance = array('credit' => 300, 'cards' => 700);
	$none = array('gift_card_credit' => 0, 'gift_card_cards' => 0, 'gift_card_lines' => 0);
	pg_assert_same(array('gift_card_credit' => 300, 'gift_card_cards' => 700, 'gift_card_lines' => 5000),
		pg_express_order_gift_card_room(array($line, $card), 0, $balance, '2026-10-21', false), 'a mixed order');
	pg_assert_same($none, pg_express_order_gift_card_room(array($card), 0, $balance, '2026-10-21', false), 'gift cards alone');
	pg_assert_same($none, pg_express_order_gift_card_room(array($line), 0, array('credit' => 0, 'cards' => 0), '2026-10-21', false), 'no card applied');
}

// A free cart takes the cost of a paid method too.
function test_express_order_summary_shipping_on_a_free_cart()
{
	$show = express_order_summary_test_run(express_order_summary_test_totals(array('total' => 0)), 'pick(12.5);');
	if ($show === null) return;
	pg_assert_same(array('12.50', '12.50', '12.50'), array($show['shipping'], $show['total'], $show['posted']));
}

// A gift card pays what it holds of the new total, and its row comes and
// goes with what it pays.
function test_express_order_summary_gift_card()
{
	// 100.00 of goods paid whole by a card of 120.00.
	$totals = express_order_summary_test_totals(array('total' => 0, 'gift_card_discount' => 10000, 'gift_card_cards' => 12000));
	$show = express_order_summary_test_run($totals, 'pick(50);');
	if ($show === null) return;
	pg_assert_same(array('50.00', '-120.00', '30.00', '30.00'), array($show['shipping'], $show['gift-card'], $show['total'], $show['posted']), 'the rest of the card');

	$totals = express_order_summary_test_totals(array('total' => 0, 'gift_card_cards' => 1000));
	$show = express_order_summary_test_run($totals, 'pick(50);');
	pg_assert_same(array(true, '-10.00', '40.00'), array($show['gift-card row'], $show['gift-card'], $show['total']), 'the row comes');
	$show = express_order_summary_test_run($totals, 'pick(50); pick(0);');
	pg_assert_same(array(false, '0.00'), array($show['gift-card row'], $show['total']), 'the row goes');

	// Store credit does not pay the gift card lines (80.00).
	$totals = express_order_summary_test_totals(array('total' => 8000, 'gift_card_discount' => 2000, 'gift_card_credit' => 50000, 'gift_card_lines' => 8000));
	$show = express_order_summary_test_run($totals, 'pick(5);');
	pg_assert_same(array('-25.00', '80.00'), array($show['gift-card'], $show['total']), 'credit pays the shipping only');
}

// The tax answer keeps the method picked on the page and the gift card.
function test_express_order_summary_address_after_pick()
{
	$show = express_order_summary_test_run(express_order_summary_test_totals(),
		'pick(10); address({subtotal: 25000, discount: 1000, tax: 0, shipping: 0, shipping_drawn: 0, gift_card_discount: 4000, gift_card_credit: 0, gift_card_cards: 4000, gift_card_lines: 0, surcharge: 0, total: 20000, total_with_surcharge: 20000});');
	if ($show === null) return;
	pg_assert_same(
		array('250.00', '-10.00', '0.00', '10.00', '-40.00', '210.00', '210.00'),
		array($show['subtotal'], $show['discount'], $show['tax'], $show['shipping'], $show['gift-card'], $show['total'], $show['posted'])
	);
}

// A converted figure is rounded as the server rounds it.
function test_express_order_summary_converted_rounding()
{
	$show = express_order_summary_test_run(express_order_summary_test_totals(array('total' => 29995)), 'pick(0.55);', 0, 0.9);
	if ($show === null) return;
	pg_assert_same(array('0.50', '270.45'), array($show['shipping'], $show['total']));
}

// A market's cart is kept in the currency it is printed in: the page's rate,
// which turns base amounts into it, is not taken a second time.
function test_express_order_summary_market_cart_not_converted_again()
{
	$before = pg_order_display();
	pg_order_display(array('code' => 'PLN', 'symbol' => 'zł', 'suffix' => ' PLN', 'rate' => 1));
	try {
		$show = express_order_summary_test_run(express_order_summary_test_totals(array('total' => 145428)), 'pick(42.57);', 0, 4.3);
		$plans = _eo_installment_sync_js();
	} finally {
		pg_order_display($before === null ? false : $before);
	}
	pg_assert_contains('var rate=1;', $plans, 'the instalment plans too');
	pg_assert_contains('mf.rate', _eo_installment_sync_js(), 'a base cart is converted');
	if ($show === null) return;
	pg_assert_same(array('42.57', '1496.85'), array($show['shipping'], $show['total']));
}

// The chosen plan is put back on the same total; another total forgets the
// plans and asks for them again.
function test_express_order_summary_instalment_listener()
{
	$out = array();
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return;
	$script = 'var handler, lastBin = "123456", asked = 0, fee = { style: { display: "" } }, total = { textContent: "", setAttribute: function () {} };
var document = { addEventListener: function (t, f) { handler = f; } }, window = {};
var form = { __pgEoBaseCents: 10000, parentNode: { querySelector: function (s) { return s === ".pg-eo-total-formatted" ? total : (s === ".pg-eo-installment-fee-row" ? fee : null); } },
	querySelector: function (s) { return s === "[data-pg-eo-installments]" ? block : (s === "#card_number" ? {} : null); } };
var block = { __pgEoInstData: { installments: [{ number: 3, total: "110.00", increase: "10.00" }] }, closest: function () { return form; }, querySelector: function () { return { value: "3" }; } };
function fetchInst() { asked++; }
' . _eo_installment_sync_js() . '
var seen = [];
handler({ target: form, detail: 10000 }); seen.push(total.textContent, asked);
handler({ target: form, detail: 12000 }); seen.push(asked, lastBin, form.__pgEoBaseCents, fee.style.display);
console.log(JSON.stringify(seen));';
	$file = tempnam(sys_get_temp_dir(), 'pgeoinst');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(array('110.00', 0, 1, '', 0, 'none'), json_decode(implode("\n", $out), true), implode("\n", $out));
}

// Instalment plans asked for the old total are told of the new one.
function test_express_order_summary_tells_the_instalments()
{
	$show = express_order_summary_test_run(express_order_summary_test_totals(), 'pick(10);');
	if ($show === null) return;
	pg_assert_same(array(28063), $show['events']);
	pg_assert_contains('addEventListener("pg-eo-total"', _eo_installment_sync_js(), 'the instalment scripts listen');
}

// The widget's own summary keeps a tax row while the site takes tax, and
// hidden rows for a gift card and a surcharge that may come.
function test_express_order_summary_own_markup_rows()
{
	$fmt = function ($c) { return number_format($c / 100, 2, '.', ''); };
	$html = _eo_render_order_totals(1000, 0, 0, 0, 0, 1000, 0, 1000, $fmt, true, array('tax' => true, 'gift_card' => true, 'surcharge' => true));
	pg_assert_contains('pg-eo-tax-formatted', $html, 'tax');
	pg_assert_contains('<tr class="pg-eo-gift-card-row" style="display:none !important">', $html, 'gift card');
	pg_assert_contains('<tr class="pg-eo-surcharge-row" style="display:none !important">', $html, 'surcharge');
	$html = _eo_render_order_totals(1000, 0, 0, 0, 0, 1000, 0, 1000, $fmt, true);
	pg_assert_false(strpos($html, 'pg-eo-tax-formatted') !== false, 'no tax row while tax is off');
	pg_assert_false(strpos($html, 'pg-eo-gift-card-row') !== false, 'no gift card row');
}
