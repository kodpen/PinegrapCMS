<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Other" option of a designed form field (form_fields.rules
 * `other`, includes/fn/custom_form_kind.php): which kinds take it, the rule
 * written by the design save from the markup, the site's check of the typed
 * text, the answer stored with its mark, the summary's read of it, the
 * site's draw and the stylesheet shared with the designer's canvas.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!function_exists('pg_cf_field_kind')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_kind.php');
}

function _test_cf_other_node($tag, $props, $children = array())
{
	return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag), $props), 'children' => $children);
}

// One option box of a radio group or check boxes (the palette's group).
function _test_cf_other_option($name, $id, $value, $text, $type = 'radio')
{
	return _test_cf_other_node('div', array('cssClass' => 'form-check'), array(
		_test_cf_other_node('input', array('cssClass' => 'form-check-input', 'id' => $id, '_attrs' => array(
			array('name' => 'type', 'value' => $type), array('name' => 'name', 'value' => $name),
			array('name' => 'value', 'value' => $value)))),
		_test_cf_other_node('label', array('cssClass' => 'form-check-label', 'text' => $text, '_attrs' => array(array('name' => 'for', 'value' => $id)))),
	));
}

// The "Other" box as the designer builds it (_cfOtherBlock()).
function _test_cf_other_box($name, $id, $text = 'Other', $type = 'radio')
{
	return _test_cf_other_node('div', array('cssClass' => 'form-check pg-other'), array(
		_test_cf_other_node('input', array('cssClass' => 'form-check-input', 'id' => $id, '_attrs' => array(
			array('name' => 'type', 'value' => $type), array('name' => 'name', 'value' => $name),
			array('name' => 'value', 'value' => 'pg-other'), array('name' => 'data-pg-other', 'value' => '')))),
		_test_cf_other_node('label', array('cssClass' => 'form-check-label', 'text' => $text, '_attrs' => array(array('name' => 'for', 'value' => $id)))),
		_test_cf_other_node('input', array('cssClass' => 'form-control pg-other-text', '_attrs' => array(
			array('name' => 'type', 'value' => 'text'), array('name' => 'placeholder', 'value' => 'Please tell us'),
			array('name' => 'data-pg-other-text', 'value' => '')))),
	));
}

function _test_cf_other_tree($type = 'radio', $with_other = true)
{
	$kids = array(
		_test_cf_other_node('legend', array('text' => 'How did you hear of us?')),
		_test_cf_other_option('kaynak', 'kaynak', 'friend', 'A friend', $type),
		_test_cf_other_option('kaynak', 'kaynak_2', 'web', 'The web', $type),
	);
	if ($with_other) $kids[] = _test_cf_other_box('kaynak', 'kaynak_other', 'Something else', $type);
	return _test_cf_other_node('fieldset', array(), $kids);
}

function _test_cf_other_field($type = 'radio button', $other = '{"label":"Other"}')
{
	return array('id' => 12, 'type' => $type, 'label' => 'How did you hear of us?',
		'rules' => '{"other":' . $other . '}');
}

class _test_cf_other_lf
{
	public $values;
	function __construct($values) { $this->values = $values; }
	function get_field_value($field) { return isset($this->values[$field]) ? $this->values[$field] : null; }
}

function test_custom_form_other_kinds()
{
	pg_assert_true(pg_cf_kind_takes_other('radio button'), 'a radio group');
	pg_assert_true(pg_cf_kind_takes_other('check box'), 'check boxes');
	pg_assert_true(pg_cf_kind_takes_other('picture'), 'a picture choice');
	foreach (array('rating', 'scale', 'table', 'ranking', 'pick list', 'text box') as $kind) {
		pg_assert_true(!pg_cf_kind_takes_other($kind), $kind . ' takes none');
	}
}

function test_custom_form_other_clean()
{
	pg_assert_same(array('label' => 'Something else'), pg_cf_other_clean(array('label' => " Some<b>thing</b>\n else "), 'radio button'), 'the text plain, one line');
	pg_assert_same(array('label' => 'Other'), pg_cf_other_clean(array('label' => ''), 'check box'), 'an empty text is "Other"');
	pg_assert_same(array('label' => 'Other'), pg_cf_other_clean(true), 'type not known');
	pg_assert_same(200, mb_strlen(pg_cf_other_clean(array('label' => str_repeat('é', 250)))['label'], 'UTF-8'), 'at most 200 characters');
	pg_assert_same(array('label' => 'Other'), pg_cf_other_clean(array(), 'radio button', 'picture'), 'on a picture choice');
	pg_assert_same(null, pg_cf_other_clean(array('label' => 'x'), 'pick list'), 'never on a pick list');
	pg_assert_same(null, pg_cf_other_clean(array('label' => 'x'), 'radio button', 'rating'), 'never on a rating');
	pg_assert_same(null, pg_cf_other_clean(null, 'radio button'), 'none');

	pg_assert_same(array('other' => array('label' => 'Else')), pg_cf_rules_clean('{"other":{"label":"Else"}}', 'radio button'), 'kept by pg_cf_rules_clean()');
	pg_assert_same(array(), pg_cf_rules_clean('{"other":{"label":"Else"}}', 'text box'), 'dropped on a text box');
	$rating = pg_cf_rules_clean(array('kind' => array('is' => 'rating'), 'other' => array('label' => 'x')), 'radio button');
	pg_assert_true(!isset($rating['other']), 'dropped on a rating');
	$picture = pg_cf_rules_clean(array('kind' => array('is' => 'picture'), 'other' => array('label' => 'x')), 'check box');
	pg_assert_same(array('label' => 'x'), $picture['other'], 'kept on a picture choice');

	pg_assert_same(array('label' => 'Other'), pg_cf_field_other(_test_cf_other_field()), 'read from the stored JSON rules');
	pg_assert_same(null, pg_cf_field_other(array('type' => 'radio button', 'rules' => '')), 'a field without it');
	pg_assert_same(null, pg_cf_field_other(array('type' => 'radio button', 'rules' => '{"kind":{"is":"scale"},"other":{}}')), 'a scale with a stray rule');
}

// The design save: the "Other" box is no option and its text box no field;
// the field keeps the option's text as `rules.other`.
function test_custom_form_other_controls()
{
	$controls = _pg_cf_controls(_test_cf_other_tree(), 0);
	pg_assert_same(array('kaynak'), array_keys($controls), 'one field: the text box is part of the group');
	$c = $controls['kaynak'];
	pg_assert_same('radio button', $c['type'], 'a radio group');
	pg_assert_same(array('other' => array('label' => 'Something else')), $c['rules'], 'the option\'s text as rules.other');
	$values = array();
	foreach ($c['options'] as $o) $values[] = $o['value'];
	pg_assert_same(array('friend', 'web'), $values, '"Other" is no option of the list');

	$several = _pg_cf_controls(_test_cf_other_tree('checkbox'), 0);
	pg_assert_same('check box', $several['kaynak']['type'], 'check boxes');
	pg_assert_same('Something else', $several['kaynak']['rules']['other']['label'], 'on check boxes too');

	// Parity: the same group without the box has no rule.
	$plain = _pg_cf_controls(_test_cf_other_tree('radio', false), 0);
	pg_assert_same(array(), $plain['kaynak']['rules'], 'no rules');
	pg_assert_same($c['options'], $plain['kaynak']['options'], 'the same options');
}

// A picture choice's "Other" tile: no option, and its text no picture's.
function test_custom_form_other_picture_controls()
{
	$tile = function ($id, $text, $value, $other = false) {
		$input = array(array('name' => 'type', 'value' => 'radio'), array('name' => 'name', 'value' => 'oda'), array('name' => 'value', 'value' => $value));
		if ($other) $input[] = array('name' => 'data-pg-other', 'value' => '');
		$props = array('cssClass' => 'btn-check', 'id' => $id, '_attrs' => $input);
		if ($id === 'oda') $props['_cf'] = array('rules' => array('kind' => array('is' => 'picture')));
		$kids = array(
			_test_cf_other_node('input', $props),
			_test_cf_other_node('label', array('cssClass' => 'pg-picture-tile', '_attrs' => array(array('name' => 'for', 'value' => $id))), array(
				_test_cf_other_node('span', array('cssClass' => 'pg-picture-text', 'text' => $text)),
			)),
		);
		if ($other) $kids[] = _test_cf_other_node('input', array('cssClass' => 'form-control pg-other-text', '_attrs' => array(
			array('name' => 'type', 'value' => 'text'), array('name' => 'data-pg-other-text', 'value' => ''))));
		return _test_cf_other_node('div', array('cssClass' => 'pg-picture-opt' . ($other ? ' pg-other' : '')), $kids);
	};
	$row = _test_cf_other_node('div', array('cssClass' => 'pg-picture'), array(
		$tile('oda', 'Sea view', 'Sea view'), $tile('oda_2', 'Garden', 'Garden'), $tile('oda_other', 'Other', 'pg-other', true)));
	$tree = _test_cf_other_node('fieldset', array(), array(_test_cf_other_node('legend', array('text' => 'Which room?')), $row));

	$c = _pg_cf_controls($tree, 0)['oda'];
	pg_assert_same(array('kind' => array('is' => 'picture'), 'other' => array('label' => 'Other')), $c['rules'], 'the kind and the "Other" rule');
	pg_assert_same(2, count($c['options']), 'the tile is no option');

	$drawn = $row;
	pg_cf_picture_draw($drawn, array('oda' => array('type' => 'radio button', 'rules' => '{"kind":{"is":"picture"}}')));
	$attrs = _pg_cf_node_attrs($drawn['children'][2]['children'][0]);
	pg_assert_same('pg-other', $attrs['value'], 'the picture draw leaves the "Other" tile\'s mark');
}

function test_custom_form_other_check()
{
	$field = _test_cf_other_field();
	pg_assert_same(array('friend', 'web', 'pg-other'), pg_cf_other_option_values($field, array('friend', 'web')), 'the mark is a valid answer');
	pg_assert_same(array('friend'), pg_cf_other_option_values(array('type' => 'radio button', 'rules' => ''), array('friend')), 'only with the option');
	pg_assert_true(pg_cf_option_value_error(array('type' => 'radio button', 'label' => 'x'), 'pg-other', array('friend')) !== null, 'a group without "Other" refuses the mark');

	pg_assert_same(null, pg_cf_other_error($field, 'friend', ''), 'not chosen: no text asked');
	pg_assert_same(null, pg_cf_other_error($field, 'pg-other', 'A podcast'), 'chosen with a text');
	$empty = pg_cf_other_error($field, 'pg-other', "  \n ");
	pg_assert_true(is_string($empty) && strpos($empty, 'How did you hear of us?') !== false, 'chosen without a text: refused, naming the field');
	pg_assert_true(pg_cf_other_error($field, array('web', 'pg-other'), '') !== null, 'a check box group too');
	pg_assert_true(pg_cf_other_error($field, 'pg-other', array('x')) !== null, 'a text that is not text is none');
	pg_assert_same(null, pg_cf_other_error($field, 'pg-other', '', false), 'saving for later asks no text');
	pg_assert_same(null, pg_cf_other_error($field, 'pg-other', str_repeat('é', 200)), '200 characters pass');
	pg_assert_true(pg_cf_other_error($field, 'pg-other', str_repeat('é', 201)) !== null, '201 characters are refused');
	pg_assert_true(pg_cf_other_error($field, 'pg-other', str_repeat('é', 201), false) !== null, 'too long while saving for later too');
	pg_assert_same(null, pg_cf_other_error(array('type' => 'radio button', 'label' => 'x', 'rules' => ''), 'pg-other', ''), 'a field without the option');
}

function test_custom_form_other_answer()
{
	$field = _test_cf_other_field('radio button', '{"label":"Something else"}');
	pg_assert_same('Something else: A podcast', pg_cf_other_answer($field, 'pg-other', "  A  podcast\n"), 'the text marked with the option\'s text');
	pg_assert_same('friend', pg_cf_other_answer($field, 'friend', 'A podcast'), 'not chosen: the text is ignored');
	pg_assert_same('Something else', pg_cf_other_answer($field, 'pg-other', ''), 'no text: the option\'s text alone');
	pg_assert_same(array('web', 'Something else: Radio'), pg_cf_other_answer(_test_cf_other_field('check box', '{"label":"Something else"}'), array('web', 'pg-other'), 'Radio'), 'in a check box group\'s list');
	pg_assert_same('pg-other', pg_cf_other_answer(array('type' => 'radio button', 'rules' => ''), 'pg-other', 'x'), 'a field without the option: as it came');

	pg_assert_same('A podcast', pg_cf_other_text($field, 'Something else: A podcast'), 'the summary reads the typed text');
	pg_assert_same('', pg_cf_other_text($field, 'Something else'), 'an "Other" without text');
	pg_assert_same(null, pg_cf_other_text($field, 'friend'), 'an option is no "Other" answer');
	pg_assert_same(null, pg_cf_other_text(array('type' => 'radio button', 'rules' => ''), 'Other: x'), 'a field without the option');
}

function test_custom_form_other_draw()
{
	$map = array('kaynak' => _test_cf_other_field());
	$tree = _test_cf_other_tree();
	pg_cf_other_draw($tree, $map, new _test_cf_other_lf(array('12_other' => " A  podcast ")));
	$box = $tree['children'][3];
	$radio = _pg_cf_node_attrs($box['children'][0]);
	pg_assert_same('pg-other', $radio['value'], 'the option sends the mark');
	$text = _pg_cf_node_attrs($box['children'][2]);
	pg_assert_same('12_other', $text['name'], 'the text box is named after the field');
	pg_assert_same('200', $text['maxlength'], 'at most 200 characters');
	pg_assert_same('A podcast', $text['value'], 'the text sent back');
	pg_assert_same('cf_12_other', $box['children'][2]['props']['id'], 'an id for the box');

	$boxes = _test_cf_other_tree('checkbox');
	$boxes['children'][3]['children'][0]['props']['_attrs'][] = array('name' => 'required', 'value' => '');
	pg_cf_other_draw($boxes, array('kaynak' => _test_cf_other_field('check box')));
	pg_assert_true(!array_key_exists('required', _pg_cf_node_attrs($boxes['children'][3]['children'][0])), 'a check box keeps no required');
	pg_assert_true(!array_key_exists('value', _pg_cf_node_attrs($boxes['children'][3]['children'][2])), 'no text sent back: no value');

	$stale = _test_cf_other_tree();
	pg_cf_other_draw($stale, array('kaynak' => array('id' => 12, 'type' => 'radio button', 'rules' => '')));
	pg_assert_same(3, count($stale['children']), 'a field without the option: the box is taken out');

	$plain = _test_cf_other_tree('radio', false);
	$copy = $plain;
	pg_cf_other_draw($copy, $map);
	pg_assert_same($plain, $copy, 'a group without the box is left alone');
}

function test_custom_form_other_assets_once()
{
	$assets = pg_cf_other_assets();
	pg_assert_true(strpos($assets, '<style>' . pg_cf_other_css() . '</style>') === 0, 'the stylesheet first');
	pg_assert_true(strpos($assets, '<script>') !== false, 'and the script that asks for the text');
	pg_assert_same('', pg_cf_other_assets(), 'once per page');
}

// The canvas draws the box with the site's stylesheet text; the site's
// asset hook, the binder and the site's checks are in place.
function test_custom_form_other_wiring_sources()
{
	$js = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, "'" . str_replace('\\', '\\\\', pg_cf_other_css()) . "',") !== false, 'IFRAME_CSS carries pg_cf_other_css()');
	pg_assert_true(strpos($js, "{ name: 'value', value: 'pg-other' }") !== false, 'the designer\'s box sends pg_cf_other_value()');
	pg_assert_same('pg-other', pg_cf_other_value(), 'the mark');
	$widgets = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(strpos($widgets, "strpos(\$rendered, 'data-pg-other') !== false ? pg_cf_other_assets()") !== false, 'assets only with an "Other" box');
	$binder = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_true(strpos($binder, 'pg_cf_other_draw($tree, $map, $lf);') !== false, 'the binder draws the box');
	$site = (string)file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');
	pg_assert_true(strpos($site, 'pg_cf_other_option_values($field, $option_values)') !== false, 'the mark passes the option check');
	pg_assert_true(strpos($site, 'pg_cf_other_error($field,') !== false, 'the text is checked on the site');
	pg_assert_true(strpos($site, 'pg_cf_other_answer($field,') !== false, 'the answer is stored with its mark');
}

// A design save read the option's text from the markup and forgot the one
// before, behind which every earlier answer is stored.
function test_custom_form_other_reworded_keeps_its_earlier_texts()
{
	$save = function ($label, $stored, $type = 'radio button') {
		return pg_cf_rules_json(pg_cf_other_keep_earlier(array('other' => array('label' => $label)), $type, $stored), $type);
	};
	$row = function ($rules, $type = 'radio button') {
		return array('type' => $type, 'rules' => $rules);
	};

	pg_assert_same('{"other":{"label":"Other"}}', $save('Other', null), 'a new field has none');
	pg_assert_same('{"other":{"label":"Other"}}', $save('Other', $row('{"other":{"label":"Other"}}')), 'a save that changes nothing writes nothing new');
	pg_assert_same('{"other":{"label":"Other"}}', $save('Other', $row('{"kind":{"is":"rating"}}')), 'the option is new');

	$second = $save('Something else', $row('{"other":{"label":"Other"}}'));
	pg_assert_same('{"other":{"label":"Something else","earlier":["Other"]}}', $second);
	pg_assert_same($second, $save('Something else', $row($second)), 'kept by every save after it');
	$third = $save('Another', $row($second), 'check box');
	pg_assert_same('{"other":{"label":"Another","earlier":["Something else","Other"]}}', $third, 'the latest first, on check boxes too');
	pg_assert_same('{"other":{"label":"Other","earlier":["Another","Something else"]}}', $save('Other', $row($third)), 'worded back: the text of today is no earlier one');
	pg_assert_same(null, pg_cf_rules_json(pg_cf_other_keep_earlier(array(), 'radio button', $row($third)), 'radio button'), 'the option taken out takes its texts with it');

	$many = $row('{"other":{"label":"L0"}}');
	for ($i = 1; $i <= 30; $i++) {
		$many = $row($save('L' . $i, $many));
	}
	$earlier = json_decode($many['rules'], true)['other']['earlier'];
	pg_assert_same(array('L29', 'L10', 20), array($earlier[0], end($earlier), count($earlier)), 'the latest twenty');

	pg_assert_same('Radio', pg_cf_other_text($row($third), 'Other: Radio'), 'the readers know the text it had');
	pg_assert_same('Radio', pg_cf_other_text($row($third), 'Another: Radio'));
	pg_assert_same('', pg_cf_other_text($row($third), 'Something else'));
	pg_assert_same(null, pg_cf_other_text($row($third), 'Others'));
	pg_assert_same('Another: Fax', pg_cf_other_answer($row($third), 'pg-other', 'Fax'), 'a new answer is stored behind the text of today');

	$sync = substr($source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php'), strpos($source, 'function pg_cf_sync_page_form('), 12000);
	pg_assert_contains('"SELECT * FROM form_fields', $sync, 'the save reads the stored rules');
	pg_assert_contains('pg_cf_other_keep_earlier(', $sync);
}
