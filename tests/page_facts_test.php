<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for conditions on the facts of the visit (includes/fn/page_facts.php):
 * a page node outside any widget whose every condition reads a fact (signed
 * in, cart has items, cart count) is drawn between markers the stored body
 * keeps, and each request keeps or cuts it; any other node draws as before.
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

// A paragraph shown when $token passes $op (with $value), and more
// conditions in $more (token, op, value) joined by $join.
function _pf_node($text, $token, $op = '', $value = '', $more = array(), $join = '')
{
	$props = array('tag' => 'p', 'cssClass' => 'x', 'text' => $text,
		'_bindings' => array('show_if' => $token),
		'_bindParams' => array('show_if' => array('op' => $op, 'value' => $value)));
	foreach (array_values($more) as $i => $m) {
		$name = 'show_if_' . ($i + 2);
		$props['_bindings'][$name] = $m[0];
		$props['_bindParams'][$name] = array('op' => $m[1], 'value' => $m[2]);
	}
	if ($join !== '') $props['_bindParams']['show_if']['join'] = $join;
	return array('type' => 'semantic', 'props' => $props, 'children' => array());
}

function _pf_root($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

function _pf_facts($signed_in, $count)
{
	return array(
		'__visit_signed_in'      => $signed_in ? '1' : '',
		'__visit_cart_has_items' => ($count > 0) ? '1' : '',
		'__visit_cart_count'     => ($count > 0) ? (string)$count : '',
	);
}

// What a visitor with $facts sees of $tree: the stored body, decided.
function _pf_seen($tree, $facts)
{
	return pg_page_facts_resolve(_render_tree_node($tree, 0, 0), $facts);
}

function test_page_facts_signed_in_band()
{
	$tree = _pf_root(array(
		_pf_node('Welcome back', '__visit_signed_in'),
		_pf_node('Sign in to save', '__visit_signed_in', 'empty'),
	));
	$body = _render_tree_node($tree, 0, 0);
	pg_assert_contains('<!--pg-pf:', $body, 'the stored body keeps markers');
	pg_assert_same($body, _render_tree_node($tree, 0, 0), 'the body is drawn the same each time');

	$in = _pf_seen($tree, _pf_facts(true, 0));
	pg_assert_contains('Welcome back', $in);
	pg_assert_false(strpos($in, 'Sign in to save') !== false, 'the signed-out band goes');
	pg_assert_false(strpos($in, '<!--') !== false, 'no marker left: ' . $in);

	$out = _pf_seen($tree, _pf_facts(false, 0));
	pg_assert_same('<p class="x">Sign in to save</p>' . "\n", $out);
}

function test_page_facts_cart()
{
	$tree = _pf_root(array(
		_pf_node('Cart waiting', '__visit_cart_has_items'),
		_pf_node('Many', '__visit_cart_count', 'gte', '3'),
		_pf_node('Member or cart', '__visit_signed_in', 'not_empty', '', array(array('__visit_cart_has_items', 'not_empty', '')), 'any'),
	));
	$empty = _pf_seen($tree, _pf_facts(false, 0));
	pg_assert_same('', $empty, 'nothing for an empty cart');
	$two = _pf_seen($tree, _pf_facts(false, 2));
	pg_assert_contains('Cart waiting', $two);
	pg_assert_false(strpos($two, 'Many') !== false, '2 is not 3 or more');
	pg_assert_contains('Member or cart', $two);
	pg_assert_contains('Many', _pf_seen($tree, _pf_facts(false, 3)));
}

// A span inside a kept span is decided too; a cut span takes its inside.
function test_page_facts_nested()
{
	$outer = _pf_node('', '__visit_signed_in');
	$outer['props']['tag'] = 'div';
	$outer['children'] = array(_pf_node('Cart too', '__visit_cart_has_items'), _pf_node('Always', '', ''));
	unset($outer['children'][1]['props']['_bindings'], $outer['children'][1]['props']['_bindParams']);
	$tree = _pf_root(array($outer));

	$both = _pf_seen($tree, _pf_facts(true, 1));
	pg_assert_contains('Cart too', $both);
	pg_assert_contains('Always', $both);
	$no_cart = _pf_seen($tree, _pf_facts(true, 0));
	pg_assert_false(strpos($no_cart, 'Cart too') !== false, 'inner span cut');
	pg_assert_contains('Always', $no_cart);
	pg_assert_same('', _pf_seen($tree, _pf_facts(false, 1)), 'outer cut takes all');

	// Two identical siblings pair in turn.
	$twins = _pf_root(array(_pf_node('A', '__visit_signed_in'), _pf_node('A', '__visit_signed_in')));
	pg_assert_same(2, substr_count(_pf_seen($twins, _pf_facts(true, 0)), '<p class="x">A</p>'));
	pg_assert_same('', _pf_seen($twins, _pf_facts(false, 0)));
}

// A node mixing a fact with another value, or with no fact at all, draws
// as before outside a widget: unmarked, always shown.
function test_page_facts_other_conditions_unchanged()
{
	$mixed = _pf_node('Mixed', '__visit_signed_in', '', '', array(array('__price', 'gt', '0')));
	$plain = _pf_node('Plain', '__price', 'gt', '0');
	foreach (array($mixed, $plain) as $node) {
		$html = _render_tree_node($node, 0, 0);
		pg_assert_false(strpos($html, '<!--') !== false, $html);
	}
	pg_assert_same('<p class="x">Plain</p>' . "\n", _render_tree_node($plain, 0, 0));
}

// Inside a widget render the finish pass decides it, as any condition.
function test_page_facts_inside_a_widget_untouched()
{
	$scope = pg_sw_finish_open(array('sid' => 7, 'kind' => 'form_list_view', 'email' => false));
	try {
		$html = _render_tree_node(_pf_node('In widget', '__visit_signed_in'), 0, 0);
	} finally {
		pg_sw_finish_close();
	}
	pg_assert_false(strpos($html, '<!--pg-pf:') !== false, 'no page marker');
	pg_assert_contains('<!--pg-if:', $html);
}

// Markers that cannot be read: an open one without its close shows its
// node; a span whose conditions cannot be read, or name another value or
// operator, is cut.
function test_page_facts_fail_closed()
{
	$facts = _pf_facts(true, 1);
	$spec = function ($data) { return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '='); };
	$id = 'abcdef012345';
	pg_assert_same('a<b>x</b>', pg_page_facts_resolve('a<!--pg-pf:' . $id . ':' . $spec(array('j' => 'all', 'c' => array(array('__visit_signed_in', 'not_empty', '')))) . '--><b>x</b>', $facts));
	foreach (array(
		'junk',
		$spec(array('j' => 'all', 'c' => array(array('__price', 'not_empty', '')))),
		$spec(array('j' => 'all', 'c' => array(array('__visit_signed_in', 'nope', '')))),
		$spec(array('j' => 'all', 'c' => array(array('__visit_cart_count', 'gt', '')))),
		$spec(array('j' => 'all', 'c' => array())),
	) as $bad) {
		pg_assert_same('ab', pg_page_facts_resolve('a<!--pg-pf:' . $id . ':' . $bad . '-->x<!--/pg-pf:' . $id . '-->b', $facts), $bad);
	}
	pg_assert_same('plain <!-- other -->', pg_page_facts_apply('plain <!-- other -->'), 'a page without markers is left as it is');
}

// Background renders belong to no visit.
function test_page_facts_values_of_an_email()
{
	$prev = pg_page_record_begin();
	pg_assert_same(_pf_facts(false, 0) + pg_page_record_values(), pg_page_fact_values(true));
	pg_page_record_end($prev);
}

// The editor offers the facts the server reads (SD_PAGE_FACTS).
function test_page_facts_editor_list_matches()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, "\n    var SD_PAGE_FACTS = [");
	pg_assert_true($from !== false, 'SD_PAGE_FACTS is found');
	$block = substr($js, $from, strpos($js, "\n    ];\n", $from) - $from);
	preg_match_all("/\\['(__[a-z_]+)'/", $block, $m);
	pg_assert_same(pg_page_fact_tokens(), $m[1]);
}

// The page's record: whether it was found and its allow-listed values,
// published by the widget that opens it.
function test_page_facts_record()
{
	$tokens = pg_page_record_tokens();
	pg_assert_true(in_array('__record_found', $tokens, true));
	pg_assert_true(in_array('__record__is_free_shipping', $tokens, true), 'a product value');
	pg_assert_true(in_array('__record__event_reservations_open', $tokens, true), 'an event value');
	pg_assert_true(in_array('__record__quiz_score', $tokens, true), 'a form record value');
	pg_assert_false(in_array('__record__price', $tokens, true), 'only the allow-list');

	$tree = _pf_root(array(
		_pf_node('Free shipping', '__record__is_free_shipping'),
		_pf_node('Not found', '__record_found', 'empty'),
		_pf_node('Member and found', '__visit_signed_in', 'not_empty', '', array(array('__record_found', 'not_empty', ''))),
	));
	$body = _render_tree_node($tree, 0, 0);
	pg_assert_same(3, substr_count($body, '<!--pg-pf:'), 'record conditions are page conditions');

	$prev = pg_page_record_begin();
	try {
		$none = pg_page_facts_resolve($body, pg_page_record_values() + _pf_facts(true, 0));
		pg_assert_contains('Not found', $none, 'no record published');
		pg_assert_false(strpos($none, 'Free shipping') !== false);

		pg_page_record_publish('product', array('__is_free_shipping' => '1', '__price' => '9'));
		pg_page_record_publish('calendar_event', null);
		$found = pg_page_facts_resolve($body, pg_page_record_values() + _pf_facts(true, 0));
		pg_assert_contains('Free shipping', $found);
		pg_assert_contains('Member and found', $found);
		pg_assert_false(strpos($found, 'Not found') !== false, 'the first record counts');
		$values = pg_page_record_values();
		pg_assert_false(isset($values['__record__price']), 'a value off the list is not read');

		// An e-mail drawn meanwhile keeps its own record and gives the page's back.
		$inner = pg_page_record_begin();
		pg_page_record_publish('form_record', null);
		$mail = pg_page_record_values();
		pg_assert_same('', $mail['__record_found']);
		pg_page_record_end($inner);
		$again = pg_page_record_values();
		pg_assert_same('1', $again['__record__is_free_shipping']);
	} finally {
		pg_page_record_end($prev);
	}

	pg_page_record_begin();
	pg_page_record_publish('product', null);
	$missing = pg_page_facts_resolve($body, pg_page_record_values() + _pf_facts(false, 0));
	pg_assert_same('<p class="x">Not found</p>' . "\n", $missing);
	pg_page_record_end($prev);
}

// A value of the page's record bound to an element outside a widget: the
// stored body keeps a placeholder, each request fills it escaped; an
// address takes only an http(s) or site address; no record leaves it empty.
function test_page_facts_record_values()
{
	pg_assert_true(in_array('__record__post_title', pg_page_record_value_tokens(), true));
	pg_assert_false(in_array('__record_found', pg_page_record_value_tokens(), true));

	$tree = _pf_root(array(
		array('type' => 'content', 'props' => array('contentType' => 'heading', 'tag' => 'h1', 'text' => 'Title',
			'_bindings' => array('text' => '__record__post_title')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '#', 'text' => 'Picture',
			'_bindings' => array('href' => '__record__post_image')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'Kept',
			'_bindings' => array('text' => '__record__price')), 'children' => array()),
	));
	$body = _render_tree_node($tree, 0, 0);
	pg_assert_contains('{pg-rv:__record__post_title}', $body);
	pg_assert_contains('href="{pg-ru:__record__post_image}"', $body);
	pg_assert_false(strpos($body, 'data-pg-bind="text:record__post_title"') !== false, 'not a widget binding');
	pg_assert_false(strpos($body, '{pg-rv:__record__price}') !== false, 'a value off the list stays a binding');

	$prev = pg_page_record_begin();
	$body = pg_page_record_mark($body);
	try {
		pg_assert_contains('<h1></h1>', pg_page_facts_apply($body), 'no record: empty');

		pg_page_record_publish('form_record', array('__post_title' => 'Fish & <Chips>', '__post_image' => 'javascript:alert(1)'));
		$out = pg_page_facts_apply($body);
		pg_assert_contains('<h1>Fish &amp; &lt;Chips&gt;</h1>', $out, 'escaped once');
		pg_assert_contains('href=""', $out, 'no script address');
		pg_assert_false(strpos($out, '{pg-r') !== false, 'every placeholder filled');
	} finally {
		pg_page_record_end($prev);
	}

	$inner = pg_page_record_begin();
	pg_page_record_publish('form_record', array('__post_image' => '/files/a.jpg'));
	pg_assert_contains('href="/files/a.jpg"', pg_page_facts_apply($body));
	pg_page_record_end($inner);
}

// A form record's field by name (__record__field_<name>): printed and read
// by a condition like an allow-listed value; a field the record lacks reads
// as '' and does not fail the condition.
function test_page_facts_record_fields()
{
	$tree = _pf_root(array(
		array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'City',
			'_bindings' => array('text' => '__record__field_city')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'a', 'href' => '#', 'text' => 'Site',
			'_bindings' => array('href' => '__record__field_site')), 'children' => array()),
		_pf_node('Istanbul', '__record__field_city', 'eq', 'Istanbul'),
		_pf_node('No phone', '__record__field_phone', 'empty'),
		_pf_node('Bad name', '__record__field_', 'empty'),
	));
	$body = _render_tree_node($tree, 0, 0);
	pg_assert_contains('{pg-rv:__record__field_city}', $body);
	pg_assert_contains('href="{pg-ru:__record__field_site}"', $body);
	pg_assert_same(2, substr_count($body, '<!--pg-pf:'), 'a field token is a page condition; a bare prefix is not');

	$prev = pg_page_record_begin();
	$body = pg_page_record_mark($body);
	try {
		pg_page_record_publish('form_record', array('__field_city' => 'Istanbul', '__field_site' => 'https://x.test/', '__post_title' => 'T'));
		$values = pg_page_record_values();
		pg_assert_same('Istanbul', $values['__record__field_city']);
		pg_assert_same('T', $values['__record__post_title']);
		$out = pg_page_facts_apply($body);
		pg_assert_contains('<p>Istanbul</p>', $out);
		pg_assert_contains('href="https://x.test/"', $out);
		pg_assert_contains('>Istanbul<', $out);
		pg_assert_contains('No phone', $out, 'an absent field reads as empty');
		pg_assert_false(strpos($out, '{pg-r') !== false);
	} finally {
		pg_page_record_end($prev);
	}

	$inner = pg_page_record_begin();
	pg_page_record_publish('product', array('__field_city' => 'Ankara'));
	pg_assert_false(isset(pg_page_record_values()['__record__field_city']), 'only a form record has fields');
	pg_page_record_end($inner);
}

// A placeholder a visitor typed (a comment, a form answer drawn by a widget)
// carries no mark: it stays as typed and never prints the record's value.
function test_page_facts_record_placeholder_typed_by_a_visitor()
{
	pg_assert_same('{pg-rv.0123456789ab:__record__field_city} {pg-ru.0123456789ab:__record__post_image}',
		pg_page_record_mark('{pg-rv:__record__field_city} {pg-ru:__record__post_image}', '0123456789ab'));
	pg_assert_same('a {pg-rv:x}', pg_page_record_mark('a {pg-rv:x}', '0123456789ab'), 'only a record token');
	pg_assert_same('{pg-rv:__record__field_city}', pg_page_record_mark('{pg-rv:__record__field_city}', 'nope'), 'a bad mark changes nothing');
	pg_assert_same('<p>Ankara</p><p>{pg-rv:__record__field_phone}</p>',
		pg_page_record_fill('<p>{pg-rv.0123456789ab:__record__field_city}</p><p>{pg-rv:__record__field_phone}</p>',
			array('__record__field_city' => 'Ankara', '__record__field_phone' => '555'), '0123456789ab'));

	$prev = pg_page_record_begin();
	try {
		pg_assert_true(pg_page_record_pass_open());
		pg_page_record_publish('form_record', array('__field_city' => 'Ankara', '__field_phone' => '555'));
		$design = pg_page_record_mark('<h1>{pg-rv:__record__field_city}</h1>');
		$out = pg_page_facts_apply($design . '<div class="comment">{pg-rv:__record__field_phone}</div>');
		pg_assert_contains('<h1>Ankara</h1>', $out);
		pg_assert_false(strpos($out, '555') !== false, 'the comment does not print the field: ' . $out);
		pg_assert_contains('{pg-rv:__record__field_phone}', $out, 'the comment shows as typed');
	} finally {
		pg_page_record_end($prev);
	}
	pg_assert_false(pg_page_record_pass_open(), 'the pass is closed');
	pg_assert_true((bool)preg_match('/^[0-9a-f]{12}$/', pg_page_record_nonce()));
	pg_assert_same(pg_page_record_nonce(), pg_page_record_nonce(), 'one mark a request');
}

// A row on a fact of the visit or the audience that cannot be evaluated
// (its compared text left empty, an operator it does not know) cuts the
// element outside a widget, as inside one; rows on other values draw as
// before.
function test_page_facts_unreadable_condition_fails_closed()
{
	$tree = _pf_root(array(
		_pf_node('Turkey only', '__audience_country', 'eq', ''),
		_pf_node('Bad operator', '__visit_signed_in', 'nope'),
		_pf_node('Second row empty', '__visit_signed_in', '', '', array(array('__audience_device', 'eq', ' '))),
		_pf_node('Record row empty', '__record__field_city', 'eq', ''),
		_pf_node('Price row empty', '__price', 'eq', ''),
		_pf_node('Always', '__visit_signed_in', 'empty'),
	));
	$body = _render_tree_node($tree, 0, 0);
	foreach (array('Turkey only', 'Bad operator', 'Second row empty', 'Record row empty') as $text) {
		pg_assert_false(strpos($body, $text) !== false, $text . ' is cut: ' . $body);
	}
	pg_assert_contains('Price row empty', $body, 'a row on another value draws as before');
	pg_assert_contains('Always', _pf_seen($tree, _pf_facts(false, 0)));

	pg_assert_false(pg_page_fact_unreadable(array()), 'no condition');
	pg_assert_false(pg_page_fact_unreadable(_pf_node('x', '__visit_signed_in')['props']), 'a readable one');
	pg_assert_true(pg_page_fact_unreadable(_pf_node('x', '__audience_group_4', 'eq', '')['props']));
	pg_assert_false(pg_page_fact_unreadable(_pf_node('x', '__visit_signed_in', 'eq', '', array(array('__price', 'gt', '1')))['props']), 'mixed with another value');

	// A required form control keeps its node, whatever the condition.
	$required = _pf_node('Field', '__audience_country', 'eq', '');
	$required['props']['_attrs'] = array(array('name' => 'required', 'value' => ''));
	pg_assert_contains('Field', _render_tree_node($required, 0, 0));
}

// The shop's own fact is read only for a page with a condition on it.
function test_page_facts_shop_withdrawal_online()
{
	$body = _render_tree_node(_pf_root(array(_pf_node('Withdraw', '__shop_withdrawal_online'))), 0, 0);
	pg_assert_contains('<!--pg-pf:', $body);
	pg_assert_same(array('__shop_withdrawal_online' => ''), pg_page_shop_values_for($body), 'off: no order is taken here');
	pg_assert_false(strpos(pg_page_facts_resolve($body, pg_page_shop_values_for($body)), 'Withdraw') !== false);
	pg_assert_contains('Withdraw', pg_page_facts_resolve($body, array('__shop_withdrawal_online' => '1')));
	pg_assert_same(array(), pg_page_shop_values_for(_render_tree_node(_pf_root(array(_pf_node('Member', '__visit_signed_in'))), 0, 0)));
}
