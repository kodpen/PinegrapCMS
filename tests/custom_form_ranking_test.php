<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Ranking" form field (form_fields.rules `kind` = ranking,
 * includes/fn/custom_form_kind.php): the kind and its options, the pick
 * lists saved as one text area field named by the legend, the posted
 * places joined into the stored answer (the options in order, one per
 * line), the site check that refuses an answer that is not every option
 * exactly once, the binder's place marks, and the stylesheet shared with
 * the designer's canvas.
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

function _test_cf_ranking_field($options = array('Price', 'Speed', 'Service'))
{
	return array('id' => 7, 'type' => 'text area', 'label' => 'What matters most',
		'rules' => json_encode(array('kind' => array('is' => 'ranking', 'options' => $options))));
}

function test_custom_form_ranking_kind_clean()
{
	pg_assert_same(array('is' => 'ranking', 'options' => array('Price', 'Speed')),
		pg_cf_kind_clean(array('is' => 'ranking', 'options' => array(' Price ', "<b>Speed</b>\n", '', 'Price', array('x')), 'x' => 1), 'text area'),
		'options plain and trimmed; empty, repeated and non-text ones dropped; unknown keys dropped');
	pg_assert_same(array('is' => 'ranking', 'options' => array()), pg_cf_kind_clean(array('is' => 'ranking'), 'pick list'),
		'as drawn: a pick list, its options read from the markup');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'ranking'), 'radio button'), 'never on a radio group');
	pg_assert_same(null, pg_cf_kind_clean(array('is' => 'ranking'), 'text box'), 'never on a text box');
	$many = array();
	for ($i = 1; $i <= 25; $i++) $many[] = 'Option ' . $i;
	pg_assert_same(pg_cf_ranking_max(), count(pg_cf_ranking_options_clean($many)), 'at most pg_cf_ranking_max() options');
	pg_assert_same('ranking', pg_cf_field_kind(_test_cf_ranking_field())['is'], 'read from the stored JSON rules');
}

function test_custom_form_ranking_join()
{
	$field = _test_cf_ranking_field();
	pg_assert_same("Speed\nPrice\nService", pg_cf_ranking_join($field, array(' Speed', 'Price ', 'Service')), 'the places joined, one per line');
	pg_assert_same("Speed\nPrice", pg_cf_ranking_join($field, array('Speed', array('x'), 'Price')), 'a value that is not text is dropped');
	pg_assert_same("Speed\nPrice", pg_cf_ranking_join($field, "Speed\r\nPrice\r\n"), 'a text sent whole keeps its lines');
	pg_assert_same('', pg_cf_ranking_join($field, null), 'nothing sent is no answer');
	pg_assert_same(null, pg_cf_ranking_join(array('type' => 'text area', 'rules' => ''), array('a', 'b')), 'not a ranking: left as posted');
}

function test_custom_form_ranking_check()
{
	$options = array('Price', 'Speed', 'Service');
	pg_assert_true(pg_cf_ranking_ok("Service\nPrice\nSpeed", $options), 'every option once, in any order');
	pg_assert_true(pg_cf_ranking_ok('', $options), 'an empty answer is no answer');
	pg_assert_true(!pg_cf_ranking_ok("Service\nPrice", $options), 'one missing');
	pg_assert_true(!pg_cf_ranking_ok("Service\nPrice\nPrice", $options), 'one twice');
	pg_assert_true(!pg_cf_ranking_ok("Service\nPrice\nSpeed\nSpeed", $options), 'one twice beside all');
	pg_assert_true(!pg_cf_ranking_ok("Service\nPrice\nColour", $options), 'one the field does not have');
	pg_assert_true(!pg_cf_ranking_ok("Service\nPrice\nSpeed\nColour", $options), 'an unknown one added');

	$field = _test_cf_ranking_field();
	pg_assert_same(null, pg_cf_ranking_error($field, "Speed\nService\nPrice"), 'a whole ranking passes');
	$error = pg_cf_ranking_error($field, "Speed\nSpeed\nPrice");
	pg_assert_true(is_string($error) && strpos($error, 'What matters most') !== false, 'a repeated option is refused, naming the field');
	pg_assert_same(null, pg_cf_ranking_error(array('type' => 'text area', 'label' => 'x', 'rules' => ''), 'anything'), 'not a ranking');
}

// A ranking as the designer draws it: a fieldset titled $legend holding an
// <ol data-pg-ranking>, a row a place, each a place label and a pick list
// named $name listing $options with the place's option chosen; the kind on
// the first ($kind false leaves it out).
function _test_cf_ranking_tree($options, $name = 'siralama', $kind = true, $legend = 'What matters most')
{
	$node = function ($tag, $props, $children = array()) {
		return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag), $props), 'children' => $children);
	};
	$rows = array();
	foreach ($options as $i => $unused) {
		$opts = array();
		foreach ($options as $j => $o) {
			$attrs = array(array('name' => 'value', 'value' => $o));
			if ($i === $j) $attrs[] = array('name' => 'selected', 'value' => '');
			$opts[] = $node('option', array('text' => $o, '_attrs' => $attrs));
		}
		$props = array('cssClass' => 'form-select', 'id' => 'rk_' . $i, '_attrs' => array(array('name' => 'name', 'value' => $name)));
		if ($i === 0 && $kind) $props['_cf'] = array('rules' => array('kind' => array('is' => 'ranking')));
		$rows[] = $node('li', array('cssClass' => 'pg-ranking-row'), array(
			$node('label', array('cssClass' => 'pg-ranking-place', 'text' => (string)($i + 1), '_attrs' => array(array('name' => 'for', 'value' => 'rk_' . $i)))),
			$node('select', $props, $opts),
		));
	}
	return $node('fieldset', array(), array(
		$node('legend', array('text' => $legend)),
		$node('ol', array('cssClass' => 'list-unstyled pg-ranking', '_attrs' => array(array('name' => 'data-pg-ranking', 'value' => ''))), $rows),
	));
}

function test_custom_form_ranking_controls()
{
	$controls = _pg_cf_controls(_test_cf_ranking_tree(array('Price', 'Speed', 'Service')), 0);
	pg_assert_same(array('siralama'), array_keys($controls), 'the pick lists are one field');
	$c = $controls['siralama'];
	pg_assert_same('text area', $c['type'], 'stored as a text area');
	pg_assert_same('What matters most', $c['label'], 'named by the legend, not a place number');
	pg_assert_same(array(), $c['options'], 'no option rows');
	pg_assert_same(false, $c['multiple'], 'one value');
	pg_assert_same('', $c['default_value'], 'no default');
	pg_assert_same(3, $c['rows'], 'Edit Submitted Form shows every place: a line an option');
	pg_assert_same(20, pg_cf_ranking_control(array('rules' => array(), 'options' => array_fill(0, 30, array('value' => 'x')), 'rows' => 0))['rows'], 'at most the most options a ranking has');
	pg_assert_same(array('is' => 'ranking', 'options' => array('Price', 'Speed', 'Service')), $c['rules']['kind'], 'the kind holds the options in the design\'s order');
	pg_assert_same($c['rules']['kind'], pg_cf_kind_clean($c['rules']['kind'], $c['type']), 'the stored kind reads back unchanged');

	// Parity: the same markup without a kind is a pick list labelled by its place.
	$plain = _pg_cf_controls(_test_cf_ranking_tree(array('Price', 'Speed'), 'siralama', false), 0);
	pg_assert_same('pick list', $plain['siralama']['type'], 'a plain pick list');
	pg_assert_same('1', $plain['siralama']['label'], 'labelled as any pick list');
	pg_assert_same(array(), $plain['siralama']['rules'], 'no rules');
}

function test_custom_form_ranking_mark_and_pick()
{
	$tree = _test_cf_ranking_tree(array('Price', 'Speed', 'Service'));
	$map = array('siralama' => _test_cf_ranking_field());
	$list = $tree['children'][1];
	pg_cf_ranking_mark($list, $map);
	$places = array();
	foreach ($list['children'] as $li) $places[] = $li['children'][1]['props']['_pg_cf_rank'];
	pg_assert_same(array(0, 1, 2), $places, 'each pick list numbered by its place');

	$other = _test_cf_ranking_tree(array('A', 'B'));
	$olist = $other['children'][1];
	pg_cf_ranking_mark($olist, array('siralama' => array('type' => 'pick list', 'rules' => '')));
	pg_assert_true(!isset($olist['children'][0]['children'][1]['props']['_pg_cf_rank']), 'a field that is not a ranking is not marked');

	$row = _test_cf_ranking_field();
	pg_assert_same('Service', pg_cf_ranking_pick($row, "Service\nPrice\nSpeed", 0), 'the place\'s line of the answer sent back');
	pg_assert_same('Speed', pg_cf_ranking_pick($row, array('Price', 'Speed'), 1), 'a list kept as sent');
	pg_assert_same(null, pg_cf_ranking_pick($row, "Service\nColour", 1), 'an unknown option keeps the design\'s choice');
	pg_assert_same(null, pg_cf_ranking_pick($row, '', 0), 'no starting value keeps the design\'s choice');
	pg_assert_same(null, pg_cf_ranking_pick($row, "Service", 2), 'a place past the answer keeps the design\'s choice');
}

function test_custom_form_ranking_assets_once()
{
	$assets = pg_cf_ranking_assets();
	pg_assert_true(strpos($assets, '<style>' . pg_cf_ranking_css()) === 0, 'the stylesheet first');
	pg_assert_true(strpos($assets, '<script>') !== false && strpos($assets, 'pg-ranking-up') !== false, 'the script with the move buttons');
	pg_assert_same('', pg_cf_ranking_assets(), 'once per page');
}

// The canvas draws a ranking with the site's stylesheet text; the palette
// item, the site's asset hook, the binder and the site check are in place.
function test_custom_form_ranking_wiring_sources()
{
	$js = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($js, "'" . pg_cf_ranking_css() . "',") !== false, 'IFRAME_CSS carries pg_cf_ranking_css()');
	pg_assert_true(strpos($js, "ranking:    { label: _sdT('Ranking')") !== false, 'the palette item');
	pg_assert_true(strpos($js, "'scale', 'table', 'ranking',") !== false, 'in the palette order');
	$widgets = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(strpos($widgets, "strpos(\$rendered, 'data-pg-ranking') !== false ? pg_cf_ranking_assets()") !== false, 'assets only with a ranking');
	$binder = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_true(strpos($binder, 'pg_cf_ranking_mark($tree, $map);') !== false, 'the binder marks the places');
	$site = (string)file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');
	pg_assert_true(strpos($site, 'pg_cf_ranking_join($field,') < strpos($site, 'pg_liveform_single_values($liveform, $single_value_fields);'), 'joined before the single-value step');
	pg_assert_true(strpos($site, 'pg_cf_ranking_error($field,') !== false, 'checked on the site');
}

// "Start over" and a kept draft set the pick lists and tell the form: the
// rows' texts follow, else the visitor reads one order and sends another.
function test_custom_form_ranking_rows_follow_the_form()
{
	$src = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_kind.php');
	pg_assert_true(strpos($src, 'l.closest("form").addEventListener("change",function(){sync(l);});') !== false, 'a change told to the form redraws the rows');
	pg_assert_true(strpos($src, 'window.addEventListener("pageshow",function(){sync(l);});') !== false, 'and the browser\'s refill after Back');
}
