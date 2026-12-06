<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Picture choice" form field (form_fields.rules `kind` =
 * picture, includes/fn/custom_form_kind.php): the kind on a radio group or
 * check boxes, the option read from its tile (text and picture), the
 * options saved with the option's text as their value, the site's draw
 * (values and alternative texts), and the stylesheet shared with the
 * designer's canvas.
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

// One option box as the designer draws it (_cfPictureBlock()).
function _test_cf_picture_block($name, $id, $text, $value, $src = '', $type = 'radio', $kind = false)
{
	$node = function ($tag, $props, $children = array()) {
		return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag), $props), 'children' => $children);
	};
	$props = array('cssClass' => 'btn-check', 'id' => $id, '_attrs' => array(
		array('name' => 'type', 'value' => $type), array('name' => 'name', 'value' => $name),
		array('name' => 'value', 'value' => $value)));
	if ($kind) $props['_cf'] = array('rules' => array('kind' => array('is' => 'picture')));
	return $node('div', array('cssClass' => 'pg-picture-opt'), array(
		$node('input', $props),
		$node('label', array('cssClass' => 'pg-picture-tile', '_attrs' => array(array('name' => 'for', 'value' => $id))), array(
			$node('div', array('cssClass' => 'pg-picture-frame'), array(
				array('type' => 'content', 'props' => array('contentType' => 'image', 'src' => $src, 'alt' => 'old', 'aspectRatio' => '4x3'), 'children' => array()),
			)),
			$node('span', array('cssClass' => 'pg-picture-text', 'text' => $text)),
		)),
	));
}

function _test_cf_picture_tree($type = 'radio', $kind = true)
{
	return array('type' => 'semantic', 'props' => array('tag' => 'fieldset'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'legend', 'text' => 'Which room?'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-picture',
			'_attrs' => array(array('name' => 'data-pg-picture', 'value' => ''))), 'children' => array(
			_test_cf_picture_block('oda', 'oda', 'Sea view', 'secenek_1', '/files/sea.jpg', $type, $kind),
			_test_cf_picture_block('oda', 'oda_2', 'Garden', 'Garden', '', $type),
			_test_cf_picture_block('oda', 'oda_3', '  ', 'empty', '', $type),
			_test_cf_picture_block('oda', 'oda_4', 'Garden', 'Garden 2', '', $type),
		)),
	));
}

function test_custom_form_picture_kind_clean()
{
	pg_assert_same(array('is' => 'picture'), pg_cf_kind_clean(array('is' => 'picture', 'x' => 1), 'radio button'), 'on a radio group; unknown keys dropped');
	pg_assert_same(array('is' => 'picture'), pg_cf_kind_clean(array('is' => 'picture'), 'check box'), 'on check boxes ("Several")');
	pg_assert_same(array('is' => 'picture'), pg_cf_kind_clean(array('is' => 'picture')), 'type not known');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'picture'), 'pick list'), 'never on a pick list');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'picture'), 'text box'), 'never on a text box');
	pg_assert_same('picture', pg_cf_field_kind(array('type' => 'check box', 'rules' => '{"kind":{"is":"picture"}}'))['is'], 'read from the stored JSON rules');
}

// The picture stored on an option: the tile's image address and its text.
function test_custom_form_picture_option()
{
	pg_assert_same(array('text' => 'Sea view', 'picture' => '/files/sea.jpg'),
		pg_cf_picture_option(_test_cf_picture_block('oda', 'oda', 'Sea view', 'x', ' /files/sea.jpg ')), 'the text and the picture');
	pg_assert_same(array('text' => 'Garden', 'picture' => ''),
		pg_cf_picture_option(_test_cf_picture_block('oda', 'oda', " Gar<b>den</b>\n", 'x')), 'no picture yet; the text plain');
	$img = _test_cf_picture_block('oda', 'oda', 'Pool', 'x');
	$img['children'][1]['children'][0]['children'][0] = array('type' => 'semantic', 'props' => array('tag' => 'img', 'src' => '/files/pool.jpg'), 'children' => array());
	pg_assert_same(array('text' => 'Pool', 'picture' => '/files/pool.jpg'), pg_cf_picture_option($img), 'an <img> in place of the Image element');
	pg_assert_same(null, pg_cf_picture_option(array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array())), 'an empty box');
	pg_assert_same(null, pg_cf_picture_option('x'), 'not a node');
}

// The answer stored is the option's text: the save writes each option's
// text as its value, whatever the markup holds.
function test_custom_form_picture_controls()
{
	$controls = _pg_cf_controls(_test_cf_picture_tree(), 0);
	pg_assert_same(array('oda'), array_keys($controls), 'one field');
	$c = $controls['oda'];
	pg_assert_same('radio button', $c['type'], 'One: a radio group');
	pg_assert_same('Which room?', $c['label'], 'named by the legend');
	pg_assert_same(array('is' => 'picture'), $c['rules']['kind'], 'the kind kept');
	$values = array();
	foreach ($c['options'] as $o) $values[] = array($o['label'], $o['value']);
	pg_assert_same(array(array('Sea view', 'Sea view'), array('Garden', 'Garden')), $values,
		'each value is the text; an option without text and a second one with the same text left out');

	$several = _pg_cf_controls(_test_cf_picture_tree('checkbox'), 0);
	pg_assert_same('check box', $several['oda']['type'], 'Several: check boxes');
	pg_assert_same(true, $several['oda']['multiple'], 'several answers');
	pg_assert_same('Sea view', $several['oda']['options'][0]['value'], 'the text as the value');

	// Parity: the same markup without the kind keeps the markup's values.
	$plain = _pg_cf_controls(_test_cf_picture_tree('radio', false), 0);
	pg_assert_same(array(), $plain['oda']['rules'], 'no rules');
	pg_assert_same('secenek_1', $plain['oda']['options'][0]['value'], 'values as drawn');
	pg_assert_same(4, count($plain['oda']['options']), 'every drawn value an option');
}

function test_custom_form_picture_options_default()
{
	$control = array('type' => 'radio button', 'rules' => array('kind' => array('is' => 'picture')), 'options' => array(
		array('label' => 'A', 'value' => 'x', 'default' => false),
		array('label' => 'B', 'value' => 'y', 'default' => true),
	));
	$out = pg_cf_kind_options($control);
	pg_assert_same('B', $out['options'][1]['value'], 'the value is the text');
	pg_assert_same(true, $out['options'][1]['default'], 'the default kept');
	$text = array('type' => 'radio button', 'rules' => array(), 'options' => $control['options']);
	pg_assert_same($text, pg_cf_kind_options($text), 'any other field unchanged');
}

function test_custom_form_picture_draw()
{
	$tree = _test_cf_picture_tree();
	$row = $tree['children'][1];
	pg_cf_picture_draw($row, array('oda' => array('type' => 'radio button', 'rules' => '{"kind":{"is":"picture"}}')));
	$first = $row['children'][0];
	$attrs = _pg_cf_node_attrs($first['children'][0]);
	pg_assert_same('Sea view', $attrs['value'], 'the radio sends the option\'s text');
	pg_assert_same('Sea view', $first['children'][1]['children'][0]['children'][0]['props']['alt'], 'the picture\'s alternative text is the text');
	pg_assert_same('/files/sea.jpg', $first['children'][1]['children'][0]['children'][0]['props']['src'], 'the picture kept');

	$other = _test_cf_picture_tree();
	$orow = $other['children'][1];
	pg_cf_picture_draw($orow, array('oda' => array('type' => 'radio button', 'rules' => '')));
	pg_assert_same($other['children'][1], $orow, 'a field that is not a picture choice is left alone');
}

function test_custom_form_picture_assets_once()
{
	pg_assert_same('<style>' . pg_cf_picture_css() . '</style>', pg_cf_picture_assets(), 'the stylesheet, no script');
	pg_assert_same('', pg_cf_picture_assets(), 'once per page');
}

// The canvas draws a picture choice with the site's stylesheet text; the
// palette item, the site's asset hook and the binder are in place.
function test_custom_form_picture_wiring_sources()
{
	$js = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, "'" . str_replace('\\', '\\\\', pg_cf_picture_css()) . "',") !== false, 'IFRAME_CSS carries pg_cf_picture_css()');
	pg_assert_true(strpos($js, "picture:    { label: _sdT('Picture choice')") !== false, 'the palette item');
	pg_assert_true(strpos($js, "'ranking', 'picture', 'toggle',") !== false, 'in the palette order');
	$widgets = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(strpos($widgets, "strpos(\$rendered, 'data-pg-picture') !== false ? pg_cf_picture_assets()") !== false, 'assets only with a picture choice');
	$binder = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_true(strpos($binder, 'pg_cf_picture_draw($tree, $map);') !== false, 'the binder draws the values');
}
