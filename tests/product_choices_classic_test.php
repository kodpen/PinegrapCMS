<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shopper's choice drawn by its attribute's kind on the classic
 * product page (includes/fn/product_choices_classic.php and
 * assets/js/pg_product_choices.js). Attribute 1 is a text, 2 a color, 3 a
 * swatch, 4 buttons, 5 a color that is a quality.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_choices_classic.php');

function product_choices_classic_test_shop($work)
{
	$state = &pg_product_attribute_settings_state();
	$before = $state;
	$state = array(
		1 => pg_product_attribute_settings_of(array('kind' => 'text')),
		2 => pg_product_attribute_settings_of(array('kind' => 'color')),
		3 => pg_product_attribute_settings_of(array('kind' => 'swatch')),
		4 => pg_product_attribute_settings_of(array('kind' => 'button')),
		5 => pg_product_attribute_settings_of(array('kind' => 'color', 'role' => 'quality', 'several' => 1)),
	);

	try {
		return $work();
	} finally {
		$state = $before;
	}
}

function product_choices_classic_test_option($id, $label, $more = array())
{
	return array('id' => $id, 'label' => $label, 'no_value' => '0') + $more;
}

function test_product_choices_classic_text_only_page_is_unchanged()
{
	product_choices_classic_test_shop(function () {
		$attributes = array(array('id' => 1, 'label' => 'Fit', 'options' => array(product_choices_classic_test_option(10, 'Slim'))));

		pg_assert_same($attributes, pg_product_choices_drawn($attributes));
		pg_assert_same('', pg_product_choices_script($attributes), 'no script and no styles');
		pg_assert_same('{ a: 1 }', pg_product_choices_call($attributes, '{ a: 1 }'));
	});
}

function test_product_choices_classic_marks_the_drawn_kinds()
{
	product_choices_classic_test_shop(function () {
		$attributes = array(
			array('id' => 1, 'label' => 'Fit', 'options' => array(product_choices_classic_test_option(10, 'Slim'))),
			array('id' => 2, 'label' => 'Color', 'options' => array(product_choices_classic_test_option(20, 'Red'), product_choices_classic_test_option(21, 'Blue'))),
		);
		$drawn = pg_product_choices_marked($attributes, array(2 => array('kind' => 'color', 'options' => array(20 => array('color' => 'D62828', 'color2' => '', 'image_name' => '')))));
		$look = $drawn[1]['options'][0]['look'];

		pg_assert_same($attributes[0], $drawn[0], 'the text attribute beside it stays a drop-down');
		pg_assert_true($drawn[1]['drawn']);
		pg_assert_same(array('id', 'label', 'no_value', 'look'), array_keys($drawn[1]['options'][0]));
		pg_assert_contains('<input type="radio" class="pg-attr-input" form="" name="pg_choice_2" id="pg_choice_2_20" value="20"><label class="pg-attr-option pg-attr-color" for="pg_choice_2_20"', $look, 'the radio is in no form: the drop-down is sent');
		pg_assert_contains('D62828', $look);
		pg_assert_contains('pg-attr-button', $drawn[1]['options'][1]['look'], 'an option without a color');
		pg_assert_contains('pg_product_choices.js?v=', pg_product_choices_script($drawn));
		pg_assert_contains(pg_product_attribute_option_styles(), pg_product_choices_script($drawn));
		pg_assert_same('(window.pg_product_choices || Object)({ a: 1 }, "Not available with {option}")', pg_product_choices_call($drawn, '{ a: 1 }'));
	});
}

function test_product_choices_classic_quality_has_its_dot()
{
	product_choices_classic_test_shop(function () {
		$row = array('attribute_id' => 5, 'name' => 'Sole', 'label' => 'Sole', 'no_value' => '0', 'sort_order' => 1);
		$options = array(
			51 => array('option_id' => 51, 'option_label' => 'Black & grey', 'option_sort' => 2) + $row,
			50 => array('option_id' => 50, 'option_label' => 'Gum', 'option_sort' => 1) + $row,
		);
		$mark = pg_product_attribute_option_mark('color', array('color' => 'C68642'), null, true);
		$lines = pg_product_several_drawn_lines(array(7 => $options), array(50 => $mark));
		$plain = pg_product_several_lines_of($options);

		pg_assert_same($plain, array_keys($lines), 'found by the line the page prints');
		pg_assert_same($plain[0], html_entity_decode(strip_tags($lines[$plain[0]])), 'the words stay');
		pg_assert_same(1, substr_count($lines[$plain[0]], 'pg-attr-mark'), 'none for an option without a color');
		pg_assert_contains('Black &amp; grey', $lines[$plain[0]]);
		pg_assert_contains('C68642', pg_product_several_lines_html(array(7 => $plain), array(7 => 'Shoe'), false, $lines));
		pg_assert_same(array(), pg_product_several_drawn_lines(array(7 => $options), array()), 'no dot, the plain lines');
	});
}

// Both layouts of the page, and a way to look at a product is no choice.
function test_product_choices_classic_both_layouts()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	$page = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_catalog_detail.php');

	foreach (array('pg_product_choices_drawn(', 'pg_product_choices_script(', 'pg_product_choices_call(', 'pg_product_attribute_several_sql(') as $call) {
		pg_assert_same(2, substr_count($page, $call), $call);
	}
}

// The script over a small stand-in for the page: colors Red and Blue, sizes S
// and M; Red comes in S, Blue in M. $code reads and drives it.
function product_choices_classic_test_node($code)
{
	$out = array();
	$status = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $status);
	}

	if ($status !== 0) {
		return null;
	}

	$script = <<<'JS'
function El(tag) { this.tag = tag; this.nodeType = tag === '#text' ? 3 : 1; this.attrs = {}; this.children = []; this.style = {}; this.on = {}; this.own = ''; this.value = ''; this.className = ''; }
El.prototype = {
	setAttribute: function (n, v) { this.attrs[n] = String(v); }, getAttribute: function (n) { return n in this.attrs ? this.attrs[n] : null; }, removeAttribute: function (n) { delete this[n]; },
	add: function (o) { this.options.push(o); },
	appendChild: function (c) { c.parentNode = this; this.children.push(c); return c; },
	insertBefore: function (c, b) { c.parentNode = this; this.children.splice(this.children.indexOf(b), 0, c); return c; },
	addEventListener: function (n, f) { this.on[n] = f; }, closest: function () { return null; }, focus: function () { document.activeElement = this; },
	querySelector: function (s) { var hit = null; this.children.forEach(function (c) { hit = hit || (c.is(s) ? c : c.querySelector(s)); }); return hit; },
	is: function (s) { var m = s.match(/^input\[value="(\d+)"\]$/); return m ? this.tag === 'input' && this.value === m[1] : (s.charAt(0) === '.' ? this.className === s.slice(1) : this.tag === s); },
	get classList() { var el = this; return { toggle: function (n, on) { el.closed = on; } }; },
	get nextElementSibling() { return this.parentNode.children[this.parentNode.children.indexOf(this) + 1]; },
	// Each option's look is here its id and its name.
	set innerHTML(t) { var el = this; t.split(';').filter(Boolean).forEach(function (one) {
		var radio = el.appendChild(new El('input')), label = el.appendChild(new El('label')), name = label.appendChild(new El('span'));
		radio.value = one.split('=')[0]; name.textContent = one.split('=')[1];
		if (name.textContent !== 'M') { label.appendChild(new El('i')).className = 'pg-attr-mark'; }
	}); },
	get lastChild() { return this.children[this.children.length - 1]; },
	get textContent() { return this.own + this.children.map(function (c) { return c.textContent; }).join(''); }, set textContent(t) { this.own = t; }
};
function Option(t, v) { this.value = v; }
var boxes = {}, listeners = [];
function box(id, title, field) {
	var row = boxes[id] = new El('div'), label = row.appendChild(new El('label')), text = label.appendChild(new El('#text')), select = row.appendChild(new El(field));
	text.textContent = title; select.options = []; select.name = 'attribute_' + id;
}
box(2, 'Color: ', 'select'); box(4, 'Size', 'select'); box(9, 'Own', 'input');
var document = { activeElement: null, createElement: function (t) { return new El(t); }, querySelector: function (s) {
	var m = s.match(/attribute_(\d+)/), row = m && boxes[m[1]];
	return !row ? null : (s.charAt(0) === '[' ? row.children.filter(function (c) { return c.name; })[0] : (/ select$/.test(s) ? row.querySelector('select') : row));
} };
var window = { software_$: function () { return { on: function (n, f) { listeners.push(f); }, trigger: function () { fill(); } }; } };
var data = {
	attributes: [
		{ id: '2', label: 'Color', drawn: true, options: [{ id: '20', label: 'Red', no_value: '0', look: '20=Red;' }, { id: '21', label: 'Blue', no_value: '0', look: '21=Blue;' }] },
		{ id: '4', label: 'Size', drawn: true, options: [{ id: '40', label: 'S', no_value: '0', look: '40=S;' }, { id: '41', label: 'M', no_value: '0', look: '41=M;' }] },
		{ id: '9', label: 'Own', drawn: true, options: [] }
	],
	products: [{ attributes: [{ id: '2', option_id: '20' }, { id: '4', option_id: '40' }] }, { attributes: [{ id: '2', option_id: '21' }, { id: '4', option_id: '41' }] }]
};
// As software.init_product_attributes(): each drop-down keeps what exists with the others.
function fill() {
	['2', '4'].forEach(function (id) {
		var other = id === '2' ? '4' : '2', at = id === '2' ? 0 : 1, value = field(other).value;
		field(id).options = data.products.filter(function (p) { return !value || p.attributes[1 - at].option_id === value; }).map(function (p) { return { value: p.attributes[at].option_id }; });
	});
	listeners.forEach(function (f) { f(); });
}
function field(id) { return boxes[id].querySelector('select'); }
function group(id) { return boxes[id].children.filter(function (c) { return c.className === 'pg-attr-options'; })[0]; }
function radios(id) { return group(id).children.filter(function (c) { return c.tag === 'input'; }); }
function said(id) { return radios(id).map(function (c) { var l = c.nextElementSibling; return l.textContent + (c.checked ? '*' : '') + (c.disabled && l.closed ? '-' : '') + (l.title ? ' [' + l.title + ']' : ''); }).join(' | '); }
function pick(id, at) { group(id).on.change({ target: radios(id)[at], stopPropagation: function () {} }); }
JS;
	$script .= "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_product_choices.js')
		. "\nvar same = window.pg_product_choices(data, 'Not available with {option}') === data, out = null; fill();\n" . $code . "\nconsole.log(JSON.stringify(out));";
	$file = tempnam(sys_get_temp_dir(), 'pgchoice');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_product_choices_classic_script_strikes_what_does_not_exist()
{
	$got = product_choices_classic_test_node(<<<'JS'
out = [same, said('2'), said('4'), field('2').style.display, group('2').getAttribute('role') + ' ' + group('2').getAttribute('aria-label')];
pick('2', 0);
out.push(field('2').value, boxes['2'].children[0].textContent, boxes['2'].children[0].lastChild.className, said('2'), said('4'));
pick('4', 0);
out.push(field('4').value, boxes['4'].children[0].lastChild.textContent, boxes['4'].children[0].lastChild.className);
pick('2', 1);
out.push(field('2').value, field('4').value, said('2'), said('4'));
out.push(boxes['9'].children.length, boxes['9'].children[1].style.display === undefined);
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		true, 'Red [Red] | Blue [Blue]', 'S [S] | M', 'none', 'radiogroup Color',
		'20', 'Color:Red', 'pg-attr-chosen', 'Red* [Red] | Blue [Blue]', 'S [S] | M (Not available with Red)- [M (Not available with Red)]',
		'40', 'S', 'pg-attr-chosen pg-attr-colon',
		'21', '', 'Red [Red] | Blue* [Blue]', 'S (Not available with Blue)- [S (Not available with Blue)] | M', 2, true,
	), $got, 'the drop-down is the field sent; a later choice gives way to an earlier one; a row without a drop-down is left alone');
}
