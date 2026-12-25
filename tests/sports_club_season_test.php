<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what one season of a sports club met: the help text of a field
 * a visitor is not shown (pg_cf_apply_field_bindings(),
 * includes/fn/custom_form.php), and in the Sports Club design template the
 * order of the matches of one day, the sample scores read home side first,
 * the shirt numbers 0 and 00, and the page a new match opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// _test_spc_load(), _test_spc_nodes().
require_once __DIR__ . '/design_template_sportsclub_collections_test.php';

// A form element with its attributes, id and class.
function _test_scs_node($tag, $attrs = array(), $props = array(), $children = array())
{
	$list = array();
	foreach ($attrs as $name => $value) $list[] = array('name' => $name, 'value' => $value);
	return array('type' => 'semantic', 'props' => array('tag' => $tag, '_attrs' => $list) + $props, 'children' => $children);
}

// A help text under a control.
function _test_scs_hint($text, $id = '')
{
	return array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $text,
		'cssClass' => 'form-text') + ($id !== '' ? array('id' => $id) : array()), 'children' => array());
}

// The field map of an open field and one hidden from the visitor.
function _test_scs_map()
{
	$row = array('wysiwyg' => '0', 'multiple' => '0', 'office_use_only' => '0', 'contact_field' => '', 'maxlength' => '0',
		'use_folder_name_for_default_value' => '0', 'default_value' => '', 'validation_message' => '', 'type' => 'text box');
	return array(
		'title'    => array('id' => 11, 'name' => 'title') + $row,
		'featured' => array('id' => 12, 'name' => 'featured', 'office_use_only' => '1') + $row,
	);
}

// The texts left in a tree once its fields are bound.
function _test_scs_texts($tree, $staff)
{
	pg_cf_apply_field_bindings($tree, _test_scs_map(), null, 0, $staff);
	$nodes = array();
	_test_spc_nodes($tree, $nodes);
	$out = array();
	foreach ($nodes as $n) if (isset($n['props']['text'])) $out[] = $n['props']['text'];
	return $out;
}

function test_sports_club_season_hidden_field_takes_its_help_text_along()
{
	$field = function ($name, $hint_id) {
		return array(
			_test_scs_node('label', array('for' => 'f-' . $name), array('text' => 'Label ' . $name)),
			_test_scs_node('input', array('type' => 'text', 'name' => $name), array('id' => 'f-' . $name)),
			_test_scs_hint('Help ' . $name, $hint_id),
		);
	};
	$form = _test_scs_node('div', array(), array(), array(
		_test_scs_node('div', array(), array(), $field('title', 'f-title-help')),
		_test_scs_node('div', array(), array(), $field('featured', 'f-featured-help')),
	));
	pg_assert_same(array('Label title', 'Help title'), _test_scs_texts($form, false), 'the hidden field leaves nothing behind');
	pg_assert_same(array('Label title', 'Help title', 'Label featured', 'Help featured'), _test_scs_texts($form, true), 'staff see both');

	// A help text without an id, alone in the field's wrapper.
	$form = _test_scs_node('div', array(), array(), array(
		_test_scs_node('div', array(), array(), $field('featured', '')),
	));
	pg_assert_same(array(), _test_scs_texts($form, false), 'a wrapper holding only help text is emptied');

	// Fields beside each other in one wrapper: only the hidden one's goes.
	$form = _test_scs_node('div', array(), array(), array_merge($field('title', ''), $field('featured', 'f-featured-help')));
	pg_assert_same(array('Label title', 'Help title'), _test_scs_texts($form, false), 'the open field keeps its help text');

	// A help text the control names in aria-describedby.
	$form = _test_scs_node('div', array(), array(), array(
		_test_scs_node('p', array(), array('text' => 'Words of the page')),
		_test_scs_node('input', array('type' => 'text', 'name' => 'featured', 'aria-describedby' => 'about-featured')),
		_test_scs_node('small', array(), array('text' => 'Named', 'id' => 'about-featured')),
	));
	pg_assert_same(array('Words of the page'), _test_scs_texts($form, false), 'the named help text goes, other words stay');
}

function test_sports_club_season_matches_of_one_day_by_kick_off()
{
	$w = _test_spc_load()['widgets'];
	foreach (array('fixtures_list' => 'ASC', 'home_fixtures' => 'ASC', 'results_list' => 'DESC', 'home_results' => 'DESC') as $key => $dir) {
		pg_assert_same('kickoff', $w[$key]['config']['order_by_2_field'] ?? '', $key . ' orders one day by the kick-off');
		pg_assert_same($dir, $w[$key]['config']['order_by_2_direction'] ?? '', $key . ' in the direction of its dates');
	}
}

function test_sports_club_season_sample_scores_home_side_first()
{
	foreach (_test_spc_load()['matches'] as $key => $m) {
		if ($m['score'] === '') continue;
		list($home, $away) = array_map('intval', explode('–', $m['score']));
		$ours = $m['venue'] === 'home' ? $home - $away : $away - $home;
		pg_assert_same($ours > 0 ? 'win' : ($ours < 0 ? 'loss' : 'draw'), $m['outcome'], $key . ': the outcome is the score\'s');
	}
}

function test_sports_club_season_last_result_card_home_side_first()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-sportsclub';
	include $dir . '/parts.php';
	include $dir . '/blocks.php';
	$nodes = array();
	_test_spc_nodes($sc_matchday(array(), array(), 'view', 'x', ''), $nodes);
	foreach ($nodes as $n) {
		if (($n['props']['_label'] ?? '') !== lang('Score Line')) continue;
		$words = array();
		foreach ($n['children'] as $c) $words[] = $c['props']['text'];
		$m = $matches['last_first'];
		$sides = array('{{site_name}}', $opponents[$m['opponent']]);
		if ($m['venue'] === 'away') $sides = array_reverse($sides);
		pg_assert_same(array($sides[0], $m['score'], $sides[1]), $words, 'the side at home stands before the score');
		return;
	}
	pg_assert_true(false, 'the card has a score line');
}

function test_sports_club_season_shirt_number_zero_and_a_new_match_opens_itself()
{
	$d = _test_spc_load();
	$nodes = array();
	_test_spc_nodes($d['widgets']['player_form']['tree'], $nodes);
	$min = null;
	foreach ($nodes as $n) {
		if (($n['props']['id'] ?? '') !== 'sp-player-number') continue;
		foreach ($n['props']['_attrs'] as $a) if ($a['name'] === 'min') $min = $a['value'];
	}
	pg_assert_same('0', $min, 'a basketball player may wear 0 or 00');
	pg_assert_same('{{tab:match}}', $d['pages']['match_new']['form']['confirmation_page_id'], 'a match already played is not on the fixtures');
}
