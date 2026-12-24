<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Use my store credit" box of the designed Express Order page
 * (pg_eo_store_credit_html(), pg_eo_add_store_credit(),
 * includes/fn/widgets_express_order.php): when it is drawn, where it stands
 * in a layout saved without it, and the script's part while the browser has
 * no connection.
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

foreach (array('VISITOR_CURRENCY_EXCHANGE_RATE' => 1, 'VISITOR_CURRENCY_SYMBOL' => '$', 'VISITOR_CURRENCY_CODE_FOR_OUTPUT' => '') as $name => $value) {
	defined($name) || define($name, $value);
}

function checkout_store_credit_box_test_el($tag, $children = array(), $bindings = array(), $class = '')
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class, '_bindings' => $bindings), 'children' => $children);
}

function checkout_store_credit_box_test_field($name)
{
	return checkout_store_credit_box_test_el('input', array(), array('eo_field' => $name));
}

// The tree's outline: each node as its field, action, token, section or tag.
function checkout_store_credit_box_test_outline($node)
{
	$b = isset($node['props']['_bindings']) ? $node['props']['_bindings'] : array();
	$name = isset($node['props']['tag']) ? $node['props']['tag'] : $node['type'];
	foreach (array('eo_field', 'action', 'text', 'section') as $key) {
		if (!empty($b[$key])) $name = $b[$key];
	}
	$kids = array_map('checkout_store_credit_box_test_outline', $node['children']);

	return $kids ? $name . '(' . implode(' ', $kids) . ')' : $name;
}

function checkout_store_credit_box_test_box($checked = true)
{
	return array('show' => true, 'checked' => $checked, 'balance' => 3000);
}

function test_checkout_store_credit_box_is_the_built_in_one_in_the_pages_look()
{
	$html = pg_eo_store_credit_html(checkout_store_credit_box_test_box(), 5000, false);
	$plain = function ($markup) { return preg_replace('/ (class|style)="[^"]*"/', '', $markup); };
	pg_assert_same($plain(pg_credit_checkout_box_html(checkout_store_credit_box_test_box())), $plain($html), 'the built-in box but for its classes');
	foreach (array('name="store_credit_shown" value="1"', 'name="use_store_credit" value="1"', 'name="submit_store_credit"', 'formnovalidate', 'form-check-input', ' checked', h(lang('Use my store credit'))) as $part) {
		pg_assert_contains($part, $html);
	}
	pg_assert_false(strpos($html, 'software_input') !== false, 'no class of the classic pages');
	pg_assert_false(strpos(pg_eo_store_credit_html(checkout_store_credit_box_test_box(false), 5000, false), ' checked') !== false, 'taken off: not ticked');
}

// The classic pages keep their markup.
function test_checkout_store_credit_box_of_the_classic_pages_keeps_its_classes()
{
	$html = pg_credit_checkout_box_html(checkout_store_credit_box_test_box());
	pg_assert_contains('class="software_input_checkbox"', $html);
	pg_assert_contains('class="software_input_submit_small_secondary"', $html);
	pg_assert_false(strpos($html, 'form-check') !== false);
	pg_assert_same('', pg_credit_checkout_box_html(array('show' => false)));
}

function test_checkout_store_credit_box_is_drawn_only_where_credit_can_pay()
{
	$box = checkout_store_credit_box_test_box();
	pg_assert_same('', pg_eo_store_credit_html(array('show' => false, 'checked' => true, 'balance' => 0), 5000, true), 'no credit');
	pg_assert_same('', pg_eo_store_credit_html($box, 0, false), 'nothing is due today');
	pg_assert_true(pg_eo_store_credit_html($box, 0, true) !== '', 'a shipping cost can still come');
	pg_assert_true(pg_eo_store_credit_html($box, 100, false) !== '', 'an amount is due, whatever the credit leaves of it');
}

// The page asks with the total before the cards, so the box stays when the
// credit pays all of it.
function test_checkout_store_credit_box_stays_when_the_credit_pays_everything()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_contains('pg_eo_store_credit_html($_eo_credit_box, $total_cents + $gc_disc_cents, $needs_shipping)', $source);
}

function test_checkout_store_credit_box_stands_in_both_forms_of_the_gift_card_block()
{
	$outline = checkout_store_credit_box_test_outline(pg_eo_gift_card_box(true, true));
	pg_assert_true(strpos($outline, 'div(div(h2) div(eo_store_credit div(gift_card_code ') === 0, $outline);
	$outline = checkout_store_credit_box_test_outline(pg_eo_gift_card_box(false, true));
	pg_assert_true(strpos($outline, 'div(eo_store_credit label div(gift_card_code ') === 0, $outline);
}

function test_checkout_store_credit_box_is_put_above_the_gift_card_code_of_a_saved_page()
{
	$el = 'checkout_store_credit_box_test_el';
	$apply = $el('button', array(), array('action' => 'eo_submit_update'));
	$group = $el('div', array(checkout_store_credit_box_test_field('gift_card_code'), $apply));

	$cases = array(
		'the starter without it'    => array($el('div', array($el('div', array($el('h2'), $el('div', array($group, $el('ul'))))))), 'div(div(h2 div(eo_store_credit div(gift_card_code eo_submit_update) ul)))'),
		'under a label'             => array($el('div', array($el('label'), $group)), 'div(eo_store_credit label div(gift_card_code eo_submit_update))'),
		'a bare control'            => array($el('div', array(checkout_store_credit_box_test_field('billing_city'), checkout_store_credit_box_test_field('gift_card_code'))), 'div(billing_city eo_store_credit gift_card_code)'),
		'in a table'                => array($el('div', array($el('p'), $el('table', array($el('tr', array($el('td', array(checkout_store_credit_box_test_field('gift_card_code'))))))))), 'div(p eo_store_credit table(tr(td(gift_card_code))))'),
	);
	foreach ($cases as $name => $case) {
		$tree = $case[0];
		pg_eo_add_store_credit($tree);
		pg_assert_same($case[1], checkout_store_credit_box_test_outline($tree), $name);
	}
}

function test_checkout_store_credit_box_follows_what_the_design_draws()
{
	$el = 'checkout_store_credit_box_test_el';
	$own = $el('div', array($el('div', array(), array('section' => 'eo_store_credit')), checkout_store_credit_box_test_field('gift_card_code')));
	$gift = $el('div', array(checkout_store_credit_box_test_field('gift_card_code')));
	$none = $el('div', array(checkout_store_credit_box_test_field('billing_city')));

	pg_assert_false(pg_eo_store_credit_wanted($own, '<box>'), 'the design has a place of its own, hidden or not');
	pg_assert_false(pg_eo_store_credit_wanted($gift, ''), 'no box to draw');
	pg_assert_true(pg_eo_store_credit_wanted($gift, '<box>'), 'a page saved before the box');

	$tree = $none;
	pg_eo_add_store_credit($tree);
	pg_assert_same($none, $tree, 'a gift card block the design hides takes the box with it');
}

function test_checkout_store_credit_box_is_added_after_the_gift_card_box()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	$at = 0;
	foreach (array("pg_eo_store_credit_wanted(\$tree_decoded_for_eo, \$sections_html['store_credit'])", '_eo_apply_visibility_bindings($tree_decoded_for_eo, $_eo_vis_ctx',
		'pg_eo_add_gift_card_box($tree_decoded_for_eo)', 'pg_eo_add_store_credit($tree_decoded_for_eo)', '_eo_apply_section_bindings($tree_decoded_for_eo, $sections_html)') as $step) {
		$next = strpos($source, $step, $at);
		pg_assert_true($next !== false, $step);
		$at = (int) $next;
	}
}

// Two quick clicks send the form once; offline the choice waits for the
// connection.
function test_checkout_store_credit_box_sends_the_last_choice_once_and_waits_for_a_connection()
{
	$out = array();
	$code = 1;
	if (function_exists('exec')) @exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return;

	$js = _eo_render_widget_js(7, 'eo_form', false, array(), '/', array('total' => 2700));
	pg_assert_true(preg_match('~// ── Store credit.*?(?=\n    // ── )~s', $js, $found) === 1, 'the part is found');
	$script = 'var on = {}, sent = 0, stopped = 0, note = null, timer = null;
var navigator = { onLine: true }, wrap = { appendChild: function (n) { note = n; } };
var form = { elements: { submit_store_credit: { click: function () { sent++; } } }, querySelector: function () { return wrap; }, addEventListener: function (t, f, c) { on["form " + t + (c ? " capture" : "")] = f; } };
var window = { addEventListener: function (t, f) { on["window " + t] = f; } };
var document = { createElement: function () { return { setAttribute: function () {} }; } };
function setTimeout(f) { timer = f; return 1; } function clearTimeout() { timer = null; } function wait() { var f = timer; timer = null; if (f) f(); }
' . $found[0] . '
var r = [], look = function () { r.push([stopped, sent, note === null]); };
var change = function (name) { on["form change capture"]({ target: { name: name }, stopPropagation: function () { stopped++; } }); };
on["window online"](); change("billing_city"); wait(); look();
change("use_store_credit"); change("use_store_credit"); look(); wait(); wait(); look();
navigator.onLine = false; change("use_store_credit"); wait(); look();
navigator.onLine = true; on["window online"](); on["window online"](); look();
console.log(JSON.stringify(r));';
	$file = tempnam(sys_get_temp_dir(), 'pgcredit');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(array(array(0, 0, true), array(2, 0, true), array(2, 1, true), array(3, 1, false), array(3, 2, false)), json_decode(implode("\n", $out), true), implode("\n", $out));
}
