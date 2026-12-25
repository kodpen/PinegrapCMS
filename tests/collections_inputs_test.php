<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the inputs of a collection's fields by kind
 * (includes/fn/collections.php): a number as typed and as stored
 * (pg_coll_number_value()), an image's file name (pg_coll_image_name_ok()),
 * a reference against the records of the form it points into
 * (pg_coll_reference_ok()), the attributes a control gets by kind
 * (pg_coll_input_attrs()) and the attributes and choices the site form's
 * controls are drawn with (pg_cf_apply_field_bindings(), a reference radio
 * button or check box group by pg_cf_reference_choice_nodes()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_collections_number_value()
{
	pg_assert_same('12', pg_coll_number_value('12'));
	pg_assert_same('12', pg_coll_number_value(' 12 '), 'trimmed');
	pg_assert_same('-3.5', pg_coll_number_value('-3.5'));
	pg_assert_same('3.5', pg_coll_number_value('3,5'), 'a decimal comma is stored as a point');
	pg_assert_same('0.25', pg_coll_number_value('.25'), 'a leading point gets its zero');
	pg_assert_same('7', pg_coll_number_value('+7'), 'a plus sign is dropped');
	pg_assert_same('', pg_coll_number_value(''), 'empty stays empty (the required check is elsewhere)');

	pg_assert_same(null, pg_coll_number_value('12a'));
	pg_assert_same(null, pg_coll_number_value('1,234.5'), 'a thousands separator is not a number');
	pg_assert_same(null, pg_coll_number_value('1e3'), 'no exponent');
	pg_assert_same(null, pg_coll_number_value('-'));
	pg_assert_same(null, pg_coll_number_value('.'));
	pg_assert_same(null, pg_coll_number_value(array('1')), 'not a string');
	pg_assert_same(null, pg_coll_number_value(str_repeat('9', 40)), 'longer than a stored number');
}

function test_collections_image_name()
{
	foreach (array('a.jpg', 'B.JPEG', 'c.png', 'd.gif', 'e.webp', 'photo.final.Png') as $name) {
		pg_assert_true(pg_coll_image_name_ok($name), $name);
	}
	foreach (array('a.svg', 'a.pdf', 'a', 'a.jpg.php', 'png', '', 'a.png ') as $name) {
		pg_assert_false(pg_coll_image_name_ok($name), $name);
	}
	pg_assert_false(pg_coll_image_name_ok(array('a.png')), 'not a string');
}

function test_collections_reference_ok()
{
	$codes = array('abc123' => 'News', 'def456' => 'Sport');

	pg_assert_true(pg_coll_reference_ok('', $codes), 'empty: nothing to check');
	pg_assert_true(pg_coll_reference_ok('abc123', $codes));
	pg_assert_true(pg_coll_reference_ok(' abc123 ', $codes), 'trimmed');
	pg_assert_true(pg_coll_reference_ok('abc123, def456', $codes), 'several in a text box');
	pg_assert_true(pg_coll_reference_ok(array('abc123', 'def456'), $codes), 'several from a check box group');
	pg_assert_true(pg_coll_reference_ok(array('abc123', ''), $codes), 'an empty box of a group is left out');

	pg_assert_false(pg_coll_reference_ok('zzz', $codes), 'not a record of that form');
	pg_assert_false(pg_coll_reference_ok('abc123, zzz', $codes), 'one unknown among known ones');
	pg_assert_false(pg_coll_reference_ok(array('abc123', 'zzz'), $codes));
	pg_assert_false(pg_coll_reference_ok(array(array('abc123')), $codes), 'a nested array');
	pg_assert_false(pg_coll_reference_ok('News', $codes), 'a label is not a code');
	pg_assert_false(pg_coll_reference_ok('abc123', array()), 'a form with no records');
}

function test_collections_input_attrs()
{
	pg_assert_same(array('type' => 'text', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'data-pg-number' => pg_number_separators()['decimal']), pg_coll_input_attrs('number', 'text box'));
	pg_assert_same(array('accept' => 'image/jpeg,image/png,image/gif,image/webp', 'data-pg-image-preview' => ''), pg_coll_input_attrs('image', 'file upload'));
	pg_assert_same(array(), pg_coll_input_attrs('reference', 'text box'), 'a reference is drawn by its choices');
	pg_assert_same(array(), pg_coll_input_attrs('number', 'text area'), 'a kind the type cannot have');
	pg_assert_same(array(), pg_coll_input_attrs('', 'text box'));
}

function _collections_inputs_attr($node, $name)
{
	foreach ((array)$node['props']['_attrs'] as $a) {
		if (is_array($a) && isset($a['name']) && $a['name'] === $name) return $a['value'];
	}
	return null;
}

function _collections_inputs_control($tag, $attrs, $children = array())
{
	$list = array();
	foreach ($attrs as $name => $value) $list[] = array('name' => $name, 'value' => $value);
	return array('type' => 'semantic', 'props' => array('tag' => $tag, '_attrs' => $list), 'children' => $children);
}

function _collections_inputs_row($id, $name, $type, $kind, $options = null)
{
	return array(
		'id' => $id, 'name' => $name, 'label' => ucfirst($name), 'type' => $type, 'required' => 0,
		'multiple' => 0, 'maxlength' => 0, 'size' => 0, 'rows' => 0, 'cols' => 0, 'default_value' => '',
		'use_folder_name_for_default_value' => 0, 'contact_field' => '', 'office_use_only' => 0,
		'wysiwyg' => 0, 'information' => '', 'rss_field' => '', 'validation_regex' => '', 'validation_message' => '',
		'collection_kind' => $kind, 'reference_page_id' => 0, 'reference_options' => $options,
	);
}

function test_collections_site_controls_by_kind()
{
	$price = _collections_inputs_control('input', array('type' => 'text', 'name' => 'price'));
	$photo = _collections_inputs_control('input', array('type' => 'file', 'name' => 'photo'));
	$prompt = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => 'Choose', '_attrs' => array(array('name' => 'value', 'value' => ''))), 'children' => array());
	$category = _collections_inputs_control('select', array('name' => 'category'), array($prompt));
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array($price, $photo, $category));

	$map = array(
		'price'    => _collections_inputs_row(901, 'price', 'text box', 'number'),
		'photo'    => _collections_inputs_row(902, 'photo', 'file upload', 'image'),
		'category' => _collections_inputs_row(903, 'category', 'pick list', 'reference', array('abc123' => 'News', 'def456' => 'Sport & <Life>')),
	);
	pg_cf_apply_field_bindings($tree, $map, null, 0, false, array());
	list($price, $photo, $category) = $tree['children'];

	pg_assert_same('text', _collections_inputs_attr($price, 'type'), 'a number box drops a comma in an English browser');
	pg_assert_same(null, _collections_inputs_attr($price, 'step'));
	pg_assert_same('decimal', _collections_inputs_attr($price, 'inputmode'));
	pg_assert_same('image/jpeg,image/png,image/gif,image/webp', _collections_inputs_attr($photo, 'accept'));

	pg_assert_same(3, count($category['children']), 'the prompt and one choice per record');
	pg_assert_same('', _collections_inputs_attr($category['children'][0], 'value'), 'the prompt is kept');
	pg_assert_same('abc123', _collections_inputs_attr($category['children'][1], 'value'));
	pg_assert_same('News', $category['children'][1]['props']['text']);
	pg_assert_same('Sport & <Life>', $category['children'][2]['props']['text'], 'text as stored; the renderer escapes it');
}

function test_collections_site_reference_without_records()
{
	$prompt = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => 'Choose', '_attrs' => array(array('name' => 'value', 'value' => ''))), 'children' => array());
	$drawn = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => 'Old', '_attrs' => array(array('name' => 'value', 'value' => 'old'))), 'children' => array());
	$tree = _collections_inputs_control('select', array('name' => 'category'), array($prompt, $drawn));
	$map = array('category' => _collections_inputs_row(904, 'category', 'pick list', 'reference', array()));
	pg_cf_apply_field_bindings($tree, $map, null, 0, false, array());

	pg_assert_same(1, count($tree['children']), 'only the prompt: a drawn choice the server would refuse is dropped');
	pg_assert_same('', _collections_inputs_attr($tree['children'][0], 'value'));
}

function test_collections_reference_labels()
{
	pg_assert_same(
		array('b2' => 'Alpha', 'a1' => 'beta'),
		pg_coll_reference_labels(array('a1' => 'beta', 'b2' => 'Alpha')),
		'sorted by label, case left alone'
	);
	pg_assert_same(
		array('x1' => 'News (x1)', 'x2' => 'News (x2)', 'y3' => 'Sport'),
		pg_coll_reference_labels(array('x2' => 'News', 'y3' => 'Sport', 'x1' => 'News')),
		'a shared label gets each code'
	);
	pg_assert_same(array('c9' => 'c9'), pg_coll_reference_labels(array('c9' => 'c9')), 'a code shown as its own label stays as is');
}

function _collections_inputs_label($for, $text)
{
	$node = _collections_inputs_control('label', array('for' => $for));
	$node['props']['text'] = $text;
	return $node;
}

function test_collections_site_reference_radio_group()
{
	// The palette's group: a legend and one div.form-check per option.
	$legend = array('type' => 'semantic', 'props' => array('tag' => 'legend', 'text' => 'Category'), 'children' => array());
	$option = function ($id, $value, $text, $checked = false) {
		$attrs = array('type' => 'radio', 'name' => 'category', 'value' => $value);
		if ($checked) $attrs['checked'] = '';
		$box = _collections_inputs_control('input', $attrs);
		$box['props']['id'] = $id;
		$wrap = _collections_inputs_control('div', array(), array($box, _collections_inputs_label($id, $text)));
		$wrap['props']['cssClass'] = 'form-check';
		return $wrap;
	};
	$tree = _collections_inputs_control('fieldset', array(), array($legend, $option('f_a', 'one', 'Option 1', true), $option('f_a_2', 'two', 'Option 2')));
	$row = _collections_inputs_row(905, 'category', 'radio button', 'reference', array('abc123' => 'News', 'def456' => 'Sport', 'ghi789' => 'Life'));
	pg_cf_apply_field_bindings($tree, array('category' => $row), null, 0, false, array());

	pg_assert_same(4, count($tree['children']), 'the legend and one option per record');
	pg_assert_same('legend', $tree['children'][0]['props']['tag']);
	$ids = array();
	foreach (array(1 => array('abc123', 'News'), 2 => array('def456', 'Sport'), 3 => array('ghi789', 'Life')) as $i => $want) {
		list($box, $label) = $tree['children'][$i]['children'];
		pg_assert_same('form-check', $tree['children'][$i]['props']['cssClass'], 'the wrapper is kept');
		pg_assert_same($want[0], _collections_inputs_attr($box, 'value'));
		pg_assert_same('905', _collections_inputs_attr($box, 'name'), 'named by the field id');
		pg_assert_same(null, _collections_inputs_attr($box, 'checked'), 'the drawn default is not a record');
		pg_assert_same($want[1], $label['props']['text']);
		pg_assert_same($box['props']['id'], _collections_inputs_attr($label, 'for'), 'the label points at its own box');
		$ids[$box['props']['id']] = true;
	}
	pg_assert_same(3, count($ids), 'every box has an id of its own');
	pg_assert_true(isset($ids['f_a']), 'the first keeps the drawn id');
}

function test_collections_site_reference_check_boxes_bare()
{
	// Boxes straight in the fieldset, each with its label after it.
	$box = _collections_inputs_control('input', array('type' => 'checkbox', 'name' => 'tags[]', 'value' => 'x'));
	$hint = array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'Pick any'), 'children' => array());
	$tree = _collections_inputs_control('fieldset', array(), array($box, _collections_inputs_label('', 'X'), $hint, $box, _collections_inputs_label('', 'Y')));
	$row = _collections_inputs_row(906, 'tags', 'check box', 'reference', array('abc123' => 'News', 'def456' => 'Sport'));
	$row['multiple'] = 1;
	pg_cf_apply_field_bindings($tree, array('tags' => $row), null, 0, false, array());

	pg_assert_same(5, count($tree['children']), 'two boxes with their labels, the hint kept');
	pg_assert_same('abc123', _collections_inputs_attr($tree['children'][0], 'value'));
	pg_assert_same('906[]', _collections_inputs_attr($tree['children'][0], 'name'), 'a group posts a list');
	pg_assert_same('News', $tree['children'][1]['props']['text']);
	pg_assert_same('def456', _collections_inputs_attr($tree['children'][2], 'value'));
	pg_assert_same('cf_906_r1', $tree['children'][2]['props']['id']);
	pg_assert_same('cf_906_r1', _collections_inputs_attr($tree['children'][3], 'for'));
	pg_assert_same('Pick any', $tree['children'][4]['props']['text'], 'what is not an option stays, after the group');
}

function test_collections_site_reference_group_edges()
{
	$box = _collections_inputs_control('input', array('type' => 'radio', 'name' => 'category', 'value' => 'old'));

	$tree = _collections_inputs_control('fieldset', array(), array($box, _collections_inputs_label('', 'Old')));
	$row = _collections_inputs_row(907, 'category', 'radio button', 'reference', array());
	pg_cf_apply_field_bindings($tree, array('category' => $row), null, 0, false, array());
	pg_assert_same(array(), $tree['children'], 'no records: no drawn value the server would refuse');

	$tree = _collections_inputs_control('fieldset', array(), array($box, _collections_inputs_label('', 'Old')));
	$row = _collections_inputs_row(908, 'category', 'radio button', 'reference');
	pg_cf_apply_field_bindings($tree, array('category' => $row), null, 0, false, array());
	pg_assert_same('old', _collections_inputs_attr($tree['children'][0], 'value'), 'a reference whose form is gone keeps its drawn choices');

	$tree = _collections_inputs_control('fieldset', array(), array($box, _collections_inputs_label('', 'Old')));
	$row = _collections_inputs_row(909, 'category', 'radio button', '', array('abc123' => 'News'));
	pg_cf_apply_field_bindings($tree, array('category' => $row), null, 0, false, array());
	pg_assert_same('old', _collections_inputs_attr($tree['children'][0], 'value'), 'not a reference: the drawn choices stay');
}

function test_collections_pick_options()
{
	$rows = array(
		array('id' => '12', 'label' => 'Shoes', 'folder' => 1),
		array('id' => 7, 'label' => ' Bags ', 'folder' => 2),
		array('id' => 9, 'label' => 'Shoes', 'folder' => 1),
		array('id' => 3, 'label' => '', 'folder' => 1),
		array('id' => 0, 'label' => 'No id'),
		array('id' => array(1), 'label' => 'Not a number'),
		'not a row',
	);
	pg_assert_same(array(3 => '3', 7 => 'Bags', 9 => 'Shoes (9)', 12 => 'Shoes (12)'), pg_coll_pick_options($rows),
		'id => label, an empty label is the id, one name twice reads differently, sorted');

	$visible = pg_coll_pick_options($rows, function ($row) { return $row['folder'] === 1; });
	pg_assert_same(array(3 => '3', 9 => 'Shoes (9)', 12 => 'Shoes (12)'), $visible, 'a row the visitor may not see is left out');
	pg_assert_same(array(), pg_coll_pick_options(null));
}

function test_collections_kind_options()
{
	pg_assert_same(null, pg_coll_kind_options(array('kind' => 'number')), 'not a kind with choices');
	pg_assert_same(null, pg_coll_kind_options(array('kind' => 'reference', 'reference_page_id' => 0)), 'a reference whose form is gone');
	foreach (array('reference', 'product', 'page') as $kind) {
		pg_assert_same(array(5 => 'Five'), pg_coll_kind_options(array('kind' => $kind, 'options' => array(5 => 'Five'))), $kind);
	}
}

class _CollectionsInputsLiveform
{
	public $values = array();
	public $errors = array();
	public function check_field_error($id) { return isset($this->errors[$id]); }
	public function mark_error($id, $message) { $this->errors[$id] = $message; }
	public function get_field_value($id) { return isset($this->values[$id]) ? $this->values[$id] : ''; }
	public function assign_field_value($id, $value) { $this->values[$id] = $value; }
}

// A picked product or page must be one of the listed ids.
function test_collections_check_product_and_page()
{
	$kinds = array(
		31 => array('kind' => 'product', 'reference_page_id' => 0, 'options' => array(12 => 'Shoes', 7 => 'Bags')),
		32 => array('kind' => 'page', 'reference_page_id' => 0, 'options' => array(4 => 'about-us')),
	);
	$cases = array(
		array(31, '12', false), array(31, '', false), array(31, '99', true), array(31, '12x', true),
		array(31, array('12', '7'), false), array(31, array('12', '5'), true), array(31, array(array('12')), true),
		array(32, '4', false), array(32, '12', true), array(32, ' 4 ', false),
	);
	foreach ($cases as $case) {
		list($id, $value, $refused) = $case;
		$liveform = new _CollectionsInputsLiveform();
		$liveform->values[$id] = $value;
		pg_coll_check_field($liveform, array('id' => $id, 'label' => 'Item'), $kinds);
		pg_assert_same($refused, isset($liveform->errors[$id]), $id . ' ' . var_export($value, true));
	}
}

// The script that holds a text box to its min and max reads a typed number as
// the server does (typedNumber() in pg_form_rules.js), in either language.
function test_collections_number_script_reads_as_the_server()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
	$typed = array('41,03', '41.03', '-2,5', '7', '+7', '.5', '1.234,56', '1,234.56', '1,500', '1.500', '1.234.567', '1,234,567', '1.2.3', 'abc', '', "100\u{202F}000,5", "100\u{2019}000");
	$out = array();
	$code = 1;
	@exec('node -e ' . escapeshellarg('var r=require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_form_rules.js') . ');console.log(JSON.stringify([".", ","].map(function(m){return '
		. json_encode($typed) . '.map(function(t){return r.typedNumber(t,m);});})));') . ' 2>&1', $out, $code);
	if ($code === 127) return;
	$read = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($read), 'the script ran: ' . implode(' ', $out));

	foreach (array(false, true) as $i => $comma) {
		foreach ($typed as $j => $text) {
			$server = pg_submitted_form_import_number($text, $comma);
			$server = ($server === null || $server === '') ? '' : (string) (float) $server;
			pg_assert_same($server, $read[$i][$j], '"' . $text . '" on a page with a decimal ' . ($comma ? 'comma' : 'point'));
		}
	}
}

// The number arrives as it was typed: a comma or a point is the decimal mark,
// thousands are left out, and what is no number is refused.
function test_collections_check_number_as_typed()
{
	$kinds = array(33 => array('kind' => 'number', 'reference_page_id' => 0));
	$thousand = (pg_number_separators()['decimal'] === ',') ? '1.500' : '1500';
	$cases = array(
		'41,03' => '41.03', '41.03' => '41.03', '-2,5' => '-2.5', '7' => '7', '' => '',
		'1.234,56' => '1234.56', '1,234.56' => '1234.56', '1,500' => $thousand, 'abc' => null, '1e3' => null,
	);
	foreach ($cases as $typed => $stored) {
		$liveform = new _CollectionsInputsLiveform();
		$liveform->values[33] = (string) $typed;
		pg_coll_check_field($liveform, array('id' => 33, 'label' => 'Latitude'), $kinds);
		pg_assert_same($stored === null, isset($liveform->errors[33]), '"' . $typed . '" is refused or not');
		if ($stored !== null) pg_assert_same($stored, $liveform->values[33], '"' . $typed . '"');
	}
}

// 250.000 on a page with a decimal comma: 250000 with its thousands marked, or
// 250 with three decimals. Every other way of writing a number says which.
function test_collections_number_read_two_ways()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
	$read = array('250.000' => array('250000', '250,000'), ' 1.500 ' => array('1500', '1,500'), '-41.034' => array('-41034', '-41,034'), '+7.125' => array('7125', '7,125'));

	foreach ($read as $text => $ways) {
		pg_assert_same($ways, pg_submitted_form_number_ways((string) $text, true), $text);
		pg_assert_same(null, pg_submitted_form_number_ways((string) $text, false), $text . ' where the point is the decimal mark');
	}

	foreach (array('', '250000', '250,000', '250.00', '250.0000', '0.250', '1234.567', '1.234.567', '1.234,50', 'abc') as $text) {
		pg_assert_same(null, pg_submitted_form_number_ways($text, true), '"' . $text . '"');
	}
}

function test_collections_check_number_read_two_ways()
{
	$kinds = array(33 => array('kind' => 'number', 'reference_page_id' => 0));
	$comma = (pg_number_separators()['decimal'] === ',');
	$check = function ($value, $field = array(), $was = null) use ($kinds) {
		$liveform = new _CollectionsInputsLiveform();
		$liveform->values[33] = $value;
		if ($was !== null) $liveform->values['33_was'] = json_encode(array($was));
		pg_coll_check_field($liveform, $field + array('id' => 33, 'label' => 'Price'), $kinds, true);
		return isset($liveform->errors[33]) ? $liveform->errors[33] : $liveform->values[33];
	};

	pg_assert_contains('250000', $check('250.000'), 'refused, with both ways to write it');
	pg_assert_contains('250,000', $check('250.000'));
	pg_assert_same('41.034', $check('41.034', array(), '41.034'), 'the stored value the box opened with');
	pg_assert_contains('250000', $check('250.000', array(), '41.034'), 'typed over another value');
	pg_assert_same('41.034', $check('41,034'), 'a decimal comma says which');
	pg_assert_same('41.034', $check('41.034', array('number_read' => true)), 'a value the API or an assistant already read');
	pg_assert_same('1.250', $check('1.250', array('default_value' => '1.250')), 'the value the form starts with');

	$liveform = new _CollectionsInputsLiveform();
	$liveform->values[33] = '250.000';
	pg_coll_check_field($liveform, array('id' => 33, 'label' => 'Price'), $kinds);
	pg_assert_same($comma, isset($liveform->errors[33]), 'the page\'s own decimal mark decides');
}

function test_collections_number_doors_that_read_before()
{
	foreach (array('includes/api/resources/forms.php', 'includes/workspace/ai_agenda_kinds.php', 'includes/fn/record_new.php') as $file) {
		pg_assert_contains("'number_read'", file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_collections_site_product_pick_list()
{
	$prompt = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => 'Choose', '_attrs' => array(array('name' => 'value', 'value' => ''))), 'children' => array());
	$drawn = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => 'Old', '_attrs' => array(array('name' => 'value', 'value' => 'old'))), 'children' => array());
	$tree = _collections_inputs_control('select', array('name' => 'product'), array($prompt, $drawn));
	$map = array('product' => _collections_inputs_row(905, 'product', 'pick list', 'product', array(12 => 'Shoes')));
	pg_cf_apply_field_bindings($tree, $map, null, 0, false, array());

	pg_assert_same(2, count($tree['children']), 'the prompt and the product, the drawn choice dropped');
	pg_assert_same('12', _collections_inputs_attr($tree['children'][1], 'value'));
	pg_assert_same('Shoes', $tree['children'][1]['props']['text']);
}
