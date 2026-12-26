<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Confirm my address" link of a welcome e-mail page: the one
 * rule for "the layout carries the link", asked by the designer's line
 * (_swAccountEmailLayoutConfirms() of assets/js/style_designer.src.js) and by
 * the sender's 'secret' mark (pg_account_email_layout_confirms() of
 * includes/fn/widgets_account.php) over one table of cases; which page the
 * line stands on; where the designer's button puts the link.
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

function _wpcl_cases()
{
	return json_decode((string) file_get_contents(__DIR__ . '/fixtures/designer/account_email_confirm_layouts.json'), true);
}

// Runs $script under Node after the designer's functions it calls. Null
// without Node, or when a function is missing (counted as a failure).
function _wpcl_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = pg_test_lf((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$source = "function _sdT(t) { return t; }\nvar _wpclId = 0;\n"
		. "function createNode(type, props, children) { return { _id: ++_wpclId, type: type, props: props || {}, children: children || [] }; }\n";
	foreach (array('SD_COND_NAMES', '_SW_CONFIRM_FLAGS', '_SW_CONFIRM_TOKEN') as $name) {
		if (!pg_assert_same(1, preg_match('/^    var ' . $name . ' = [^\n]*;$/m', $js, $m), $name)) {
			return null;
		}
		$source .= $m[0] . "\n";
	}
	foreach (array('_isInteractiveNode', '_sdCondPresent', '_swMailStyle', '_swMailPara', '_swMailButton', '_swConfirmAddressBlock',
		'_swAccountEmailLayoutConfirms', '_swAccountEmailFlag', '_swAccountEmailDrawnKids', '_swAccountEmailLinkPath', '_swAccountEmailIsWelcome',
		'_swMailBoxKind', '_swConfirmLinkPlace') as $name) {
		$start = strpos($js, "\n    function " . $name . '(');
		$end = ($start === false) ? false : strpos($js, "\n    }\n", $start);
		if (!pg_assert_true($start !== false && $end !== false, 'the designer has ' . $name . '()')) {
			return null;
		}
		$source .= substr($js, $start, $end - $start + 6) . "\n";
	}
	$file = tempnam(sys_get_temp_dir(), 'pgwpcl');
	file_put_contents($file, $source . $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	return json_decode(implode("\n", $out), true);
}

function test_welcome_page_confirm_link_layout_rule_server()
{
	if (!pg_assert_true(function_exists('pg_account_email_layout_confirms'), 'the rule exists')) {
		return;
	}
	foreach (_wpcl_cases() as $c) {
		pg_assert_same($c['carries'], pg_account_email_layout_confirms($c['tree']), $c['case']);
	}
	foreach (array(null, '', array(), array('children' => 'x'), array('children' => array('x', null))) as $odd) {
		pg_assert_same(false, pg_account_email_layout_confirms($odd), 'no layout');
	}
}

function test_welcome_page_confirm_link_layout_rule_designer()
{
	$cases = _wpcl_cases();
	$got = _wpcl_node('console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return _swAccountEmailLayoutConfirms(c.tree); })));');
	if ($got === null) {
		return;
	}
	foreach ($cases as $i => $c) {
		pg_assert_same($c['carries'], $got[$i], $c['case']);
	}
}

// The page is the welcome: used as one, or used as nothing known and not
// laid out for a reset.
function test_welcome_page_confirm_link_which_page_is_the_welcome()
{
	$got = _wpcl_node(<<<'JS'
function box(kids, flag) { return createNode('semantic', { tag: 'div', _bindings: flag ? { eo_visible_if: flag } : {} }, kids); }
function p(t) { return createNode('content', { contentType: 'paragraph', text: t }); }
var hi = function () { return p('Hello'); };
var go = function (t) { return _swMailButton('Go', t); };
var root = function (kids) { return createNode('root', {}, kids); };
var trees = {
	plain:  root([hi(), go('__my_account_url')]),
	reset:  root([hi(), go('__set_password_url')]),
	resetPart: root([box([hi(), go('__set_password_url')], 'is_password_reset'), createNode('loop_area')]),
	resetWrapped: root([box([box([hi()], 'is_password_reset')])]),
	greetingAndReset: root([hi(), box([go('__set_password_url')], 'is_password_reset')]),
	both:   root([box([hi()], 'is_welcome'), box([go('__set_password_url')], 'is_password_reset')]),
	empty:  root([])
};
var out = {};
Object.keys(trees).forEach(function (k) {
	out[k] = [{}, { welcome: true }, { reset: true }, { welcome: true, reset: true }].map(function (used) { return _swAccountEmailIsWelcome(trees[k], used); });
});
console.log(JSON.stringify(out));
JS
	);
	if ($got === null) {
		return;
	}
	// Used: not known, welcome, reset, both.
	pg_assert_same(array(true, true, false, true), $got['plain'], 'a layout without a part of its own');
	pg_assert_same(array(false, true, false, true), $got['reset'], 'a layout with the set password link');
	pg_assert_same(array(false, false, false, false), $got['resetPart'], 'laid out for the reset only');
	pg_assert_same(array(false, false, false, false), $got['resetWrapped'], 'laid out for the reset only, in a box');
	pg_assert_same(array(false, true, false, true), $got['greetingAndReset'], 'a shared greeting over a reset part');
	pg_assert_same(array(true, true, false, true), $got['both'], 'both parts');
	pg_assert_same(array(false, true, false, true), $got['empty'], 'an empty layout');
}

// Where the button puts the link: the path of child indexes it ends up at.
function test_welcome_page_confirm_link_place()
{
	$got = _wpcl_node(<<<'JS'
function el(tag, kids, props) { return createNode('semantic', Object.assign({ tag: tag }, props || {}), kids || []); }
function part(kids, flag) { return el('div', kids, { _bindings: { eo_visible_if: flag } }); }
function p(t) { return createNode('content', { contentType: 'paragraph', text: t }); }
function go(t) { return _swMailButton('Go', t || '__my_account_url'); }
function a() { return createNode('content', { contentType: 'link', text: 'x', href: '/x' }); }
var root = function (kids) { return createNode('root', {}, kids); };
var loop = function () { return createNode('loop_area', {}, []); };
var trees = {
	template: root([p('Welcome'), p('Ready'), go(), p('Questions?')]),
	parts: root([part([p('Hi'), go()], 'is_welcome'), part([p('Hi'), go('__set_password_url'), p('24 hours')], 'is_password_reset'), loop()]),
	partsSwapped: root([part([go('__set_password_url')], 'is_password_reset'), part([p('Hi'), go(), p('Bye')], 'is_welcome'), loop()]),
	partNoLink: root([part([p('Hi')], 'is_welcome'), part([go('__set_password_url')], 'is_password_reset'), go(), loop()]),
	noLink: root([p('Hi'), p('Ready'), loop()]),
	noLinkBox: root([el('div', [p('Hi'), p('Ready')]), loop()]),
	empty: root([]),
	row: root([p('Hi'), el('div', [a(), a()], { cssClass: 'd-flex gap-2' }), p('Bye')]),
	list: root([el('ul', [el('li', [a()])]), p('Bye')]),
	centred: root([el('div', [el('div', [a()], { cssClass: 'text-center' }), p('Bye')])]),
	table: root([el('table', [el('tbody', [el('tr', [el('td', [p('Hi'), go(), p('Bye')])])])])]),
	buttonTable: root([el('div', [p('Hi'), el('table', [el('tr', [el('td', [a()])])]), p('Bye')])]),
	conditional: root([p('Hi'), el('div', [p('x'), go()], { _bindings: { show_if: { token: '__username', op: 'filled' } } }), p('Bye')]),
	inText: root([p('Write to <a href="/x">us</a>'), p('Bye')])
};
var out = {};
Object.keys(trees).forEach(function (k) {
	var at = _swConfirmLinkPlace(trees[k]);
	var block = _swConfirmAddressBlock();
	at.parent.children.splice(at.index, 0, block);
	var path = null;
	(function walk(n, way) { if (n === block) path = way; n.children.forEach(function (c, i) { walk(c, way.concat(i)); }); })(trees[k], []);
	out[k] = [path, _swAccountEmailLayoutConfirms(trees[k])];
});
console.log(JSON.stringify(out));
JS
	);
	if ($got === null) {
		return;
	}
	foreach (array('template' => array(3), 'parts' => array(0, 2), 'partsSwapped' => array(1, 2), 'partNoLink' => array(0, 1), 'noLink' => array(2),
		'noLinkBox' => array(0, 2), 'empty' => array(0), 'row' => array(2), 'list' => array(1), 'centred' => array(0, 1), 'table' => array(0, 0, 0, 0, 2),
		'buttonTable' => array(0, 2), 'conditional' => array(2), 'inText' => array(1)) as $case => $path) {
		pg_assert_same(array($path, true), $got[$case], $case);
	}
}

// The starter layout and the button build the link with one function.
function test_welcome_page_confirm_link_one_source()
{
	$js = pg_test_lf((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	pg_assert_same(3, substr_count($js, '_swConfirmAddressBlock()'), 'declared once, built by the starter and the button');
	pg_assert_same(1, substr_count($js, "_sdT('Opened in the browser where you signed up, the link confirms your address and nothing else changes.')"), 'its words are written once');
	pg_assert_same(1, preg_match("/case 'account_email': \\{(.*?)\n            \\}\n/s", $js, $m), 'the starter');
	pg_assert_contains('_swConfirmAddressBlock()', $m[1], 'in the starter');
}

// The mail stays out of the failure log when the page carries the link by
// either reading: the drawn body holds it, or the layout names it.
function test_welcome_page_confirm_link_secret()
{
	$secret = function ($body, $layout, $token) {
		return function_exists('pg_account_email_confirm_secret') ? pg_account_email_confirm_secret($body, $layout, $token) : null;
	};
	pg_assert_same(true, $secret('<a href="https://example.com/p?k=Abc123">x</a>', false, 'Abc123'), 'in the body, wherever it came from');
	pg_assert_same(true, $secret('https://go.example/?u=https%3A%2F%2Fexample.com%2Fp%3Fk%3DAbc123', false, 'Abc123'), 'inside another address');
	pg_assert_same(true, $secret('<p>Hi</p>', true, 'Abc123'), 'the layout names it');
	pg_assert_same(false, $secret('<p>Hi</p>', false, 'Abc123'), 'neither');
	pg_assert_same(false, $secret('<p>Hi</p>', true, ''), 'no link was made');

	$render = pg_test_function_source('_render_system_widget_account_email');
	pg_assert_contains('pg_account_email_layout_confirms($tree)', $render, 'the widget answers for its layout');
	pg_assert_contains('pg_account_email_confirm_secret(', pg_test_function_source('pg_account_email_send_welcome'), 'the sender asks');
}
