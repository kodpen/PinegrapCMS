<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for marking the controls of a designed form that failed a server
 * check (pg_form_mark_invalid_controls(), includes/fn/custom_form.php), the
 * liveform's list of failed fields (liveform::field_error_texts()) and the
 * id that ties a classic field's inline error text to the field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

// A semantic node with the given tag, attributes, id and children.
function _test_fic_node($tag, $attrs = array(), $id = '', $children = array())
{
	$list = array();
	foreach ($attrs as $name => $value) {
		$list[] = array('name' => $name, 'value' => $value);
	}
	$props = array('tag' => $tag, '_attrs' => $list);
	if ($id !== '') {
		$props['id'] = $id;
	}
	return array('type' => 'semantic', 'props' => $props, 'children' => $children);
}

// A failed text field gets is-invalid, aria-invalid and a linked text after it.
function test_fic_marks_text_control()
{
	$tree = _test_fic_node('form', array(), '', array(
		_test_fic_node('label', array('for' => 'cf-name')),
		_test_fic_node('input', array('type' => 'text', 'name' => '12', 'aria-describedby' => 'hint'), 'cf-name'),
		_test_fic_node('div', array(), 'hint'),
	));
	$tree['children'][1]['props']['cssClass'] = 'form-control';

	pg_assert_same(1, pg_form_mark_invalid_controls($tree, array(12 => 'Name is required.')));

	$input = $tree['children'][1];
	$attrs = _pg_cf_node_attrs($input);
	pg_assert_same('form-control is-invalid', $input['props']['cssClass']);
	pg_assert_same('true', $attrs['aria-invalid']);
	pg_assert_same('hint cf-name-feedback', $attrs['aria-describedby'], 'existing hint kept');

	$feedback = $tree['children'][2];
	pg_assert_same('cf-name-feedback', $feedback['props']['id']);
	pg_assert_same('Name is required.', $feedback['props']['text']);
	pg_assert_contains('invalid-feedback', $feedback['props']['cssClass']);
	pg_assert_same('hint', $tree['children'][3]['props']['id'], 'later sibling moved, not lost');
}

// Untouched fields stay as drawn; no errors leave the tree as it was.
function test_fic_leaves_other_controls()
{
	$tree = _test_fic_node('form', array(), '', array(
		_test_fic_node('input', array('type' => 'text', 'name' => 'first_name'), 'a'),
		_test_fic_node('input', array('type' => 'hidden', 'name' => 'email')),
		_test_fic_node('input', array('type' => 'email', 'name' => 'email_ok'), 'b'),
	));
	$before = $tree;
	pg_assert_same(0, pg_form_mark_invalid_controls($tree, array()));
	pg_assert_same($before, $tree, 'no errors');

	pg_assert_same(0, pg_form_mark_invalid_controls($tree, array('email' => 'x')), 'hidden control is not marked');
	pg_assert_same($before, $tree);
}

// A box in an input group (the newsletter's e-mail box and its button): the
// text goes last in the group, which Bootstrap wraps onto a line of its own
// (has-validation), not between the box and the button.
function test_fic_input_group_feedback_last()
{
	$group = _test_fic_node('div', array(), '', array(
		_test_fic_node('label', array('for' => 'nl-email')),
		_test_fic_node('input', array('type' => 'email', 'name' => 'email'), 'nl-email'),
		_test_fic_node('button', array('type' => 'submit')),
	));
	$group['props']['cssClass'] = 'input-group input-group-lg mb-3';
	$tree = _test_fic_node('form', array(), '', array($group));

	pg_assert_same(1, pg_form_mark_invalid_controls($tree, array('email' => 'Please enter a valid e-mail address for Email')));

	$group = $tree['children'][0];
	pg_assert_same('input-group input-group-lg mb-3 has-validation', $group['props']['cssClass']);
	pg_assert_same(4, count($group['children']));
	pg_assert_same('button', $group['children'][2]['props']['tag'], 'the button stays beside the box');
	pg_assert_same('nl-email-feedback', $group['children'][3]['props']['id'], 'the text last');

	// Marked again (a second refusal): has-validation once.
	$tree['children'][0]['children'] = array_slice($tree['children'][0]['children'], 0, 3);
	pg_form_mark_invalid_controls($tree, array('email' => 'x'));
	pg_assert_same('input-group input-group-lg mb-3 has-validation', $tree['children'][0]['props']['cssClass']);
}

// A check box group: every box is marked, one text after the last box's label.
function test_fic_checkbox_group_one_feedback()
{
	$box = function ($value, $id) {
		return _test_fic_node('div', array(), '', array(
			_test_fic_node('input', array('type' => 'checkbox', 'name' => '7[]', 'value' => $value), $id),
			_test_fic_node('label', array('for' => $id)),
		));
	};
	$tree = _test_fic_node('fieldset', array(), '', array($box('a', 'c1'), $box('b', 'c2')));

	pg_assert_same(1, pg_form_mark_invalid_controls($tree, array('7' => 'Choose one.')));

	$first = $tree['children'][0]['children'];
	$last  = $tree['children'][1]['children'];
	pg_assert_same(2, count($first), 'no text after the first box');
	pg_assert_same(3, count($last));
	pg_assert_same('label', $last[1]['props']['tag'], 'label stays beside its box');
	pg_assert_same('c1-feedback', $last[2]['props']['id'], 'id from the first box');
	pg_assert_same('c1-feedback', _pg_cf_node_attrs($first[0])['aria-describedby']);
	pg_assert_same('c1-feedback', _pg_cf_node_attrs($last[0])['aria-describedby']);
}

// A picture choice ending with "Other": the text goes last in the "Other"
// tile's box, after its text box, never between the tile and the box the
// error asks to fill.
function test_fic_picture_other_feedback_last()
{
	$tile = function ($value, $id, $other = false) {
		$kids = array(
			_test_fic_node('input', array('type' => 'radio', 'name' => '9', 'value' => $value), $id),
			_test_fic_node('label', array('for' => $id)),
		);
		if ($other) {
			$kids[] = _test_fic_node('input', array('type' => 'text', 'name' => '9_other', 'data-pg-other-text' => ''), 'cf_9_other');
		}
		$box = _test_fic_node('div', array(), '', $kids);
		$box['props']['cssClass'] = 'pg-picture-opt' . ($other ? ' pg-other' : '');
		return $box;
	};
	$tree = _test_fic_node('div', array('data-pg-picture' => ''), '', array($tile('Sea', 'p1'), $tile('pg-other', 'p2', true)));
	$tree['props']['cssClass'] = 'pg-picture';

	pg_assert_same(1, pg_form_mark_invalid_controls($tree, array('9' => 'Please tell us your other answer.')));

	$other = $tree['children'][1]['children'];
	pg_assert_same(4, count($other), 'the text joins the "Other" box');
	pg_assert_same('cf_9_other', $other[2]['props']['id'], 'the text box stays under its tile');
	pg_assert_same('p1-feedback', $other[3]['props']['id'], 'the error last');
}

// A table question's row: the text goes last in the row's statement cell,
// never into an answer's cell, where it pushes that radio off the row's
// line and widens its column.
function test_fic_table_row_feedback_in_statement()
{
	$cell = function ($value, $id) {
		return _test_fic_node('td', array(), '', array(
			_test_fic_node('input', array('type' => 'radio', 'name' => '7', 'value' => $value), $id),
			_test_fic_node('label', array('for' => $id)),
		));
	};
	$row = _test_fic_node('tr', array(), '', array(
		_test_fic_node('th', array('scope' => 'row')),
		$cell('Disagree', 't1'),
		$cell('Agree', 't2'),
	));
	$row['children'][0]['props']['text'] = 'Service speed';
	$tree = _test_fic_node('table', array('data-pg-table' => 'tq1'), '', array(_test_fic_node('tbody', array(), '', array($row))));

	pg_assert_same(1, pg_form_mark_invalid_controls($tree, array('7' => 'Our service · Service speed is required.')));

	$cells = $tree['children'][0]['children'][0]['children'];
	pg_assert_same(3, count($cells), 'no cell added to the row');
	pg_assert_same(1, count($cells[0]['children']), 'the text joins the statement cell');
	pg_assert_same('t1-feedback', $cells[0]['children'][0]['props']['id']);
	pg_assert_same(2, count($cells[2]['children']), 'the last answer\'s cell keeps its radio and label only');
	pg_assert_same('t1-feedback', _pg_cf_node_attrs($cells[2]['children'][0])['aria-describedby'], 'every radio names the text');
}

// A ranking: the text goes after its list, never into its last row, whose
// line holds the place number, the option's text and the move buttons.
function test_fic_ranking_feedback_after_list()
{
	$row = function ($place, $id) {
		$li = _test_fic_node('li', array(), '', array(
			_test_fic_node('label', array('for' => $id)),
			_test_fic_node('select', array('name' => '5[]'), $id),
		));
		$li['props']['cssClass'] = 'pg-ranking-row';
		return $li;
	};
	$list = _test_fic_node('ol', array('data-pg-ranking' => ''), '', array($row(1, 'r1'), $row(2, 'r2')));
	$list['props']['cssClass'] = 'list-unstyled pg-ranking';
	$tree = _test_fic_node('fieldset', array(), '', array(_test_fic_node('legend'), $list, _test_fic_node('p', array(), 'after')));

	pg_assert_same(1, pg_form_mark_invalid_controls($tree, array('5' => 'Please rank every option of Priorities once.')));

	pg_assert_same(2, count($tree['children'][1]['children'][1]['children']), 'the last row keeps its label and pick list only');
	pg_assert_same('r1-feedback', $tree['children'][2]['props']['id'], 'the text right after the list');
	pg_assert_same('after', $tree['children'][3]['props']['id'], 'what followed the list moved, not lost');
}

// Two fields in one parent: both texts land after their own control.
function test_fic_two_fields_same_parent()
{
	$tree = _test_fic_node('form', array(), '', array(
		_test_fic_node('input', array('name' => 'first_name'), 'fn'),
		_test_fic_node('input', array('name' => 'last_name'), 'ln'),
		_test_fic_node('textarea', array('name' => 'body'), 'bd'),
	));
	pg_assert_same(3, pg_form_mark_invalid_controls($tree, array('first_name' => 'A', 'last_name' => 'B', 'body' => '')));

	$ids = array();
	foreach ($tree['children'] as $c) $ids[] = $c['props']['id'];
	pg_assert_same(array('fn', 'fn-feedback', 'ln', 'ln-feedback', 'bd'), $ids);
	$body = _pg_cf_node_attrs($tree['children'][4]);
	pg_assert_same('true', $body['aria-invalid'], 'marked without a text');
	pg_assert_true(!isset($body['aria-describedby']), 'nothing to describe it');
}

// A control without an id gets a feedback id from its name.
function test_fic_control_without_id()
{
	$tree = _test_fic_node('form', array(), '', array(_test_fic_node('input', array('name' => 'pass word'))));
	pg_form_mark_invalid_controls($tree, array('pass word' => 'Too short.'));
	$fb_id = $tree['children'][1]['props']['id'];
	pg_assert_true((bool)preg_match('/^pg-field-pass-word-\d+-feedback$/', $fb_id), $fb_id);
	pg_assert_same($fb_id, _pg_cf_node_attrs($tree['children'][0])['aria-describedby']);
}

// The liveform lists failed fields with plain text, not the form-wide error.
function test_fic_liveform_field_error_texts()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();
	$form = new liveform('fic_test');
	$form->mark_error('email', '<b>E-mail</b> is required.');
	$form->mark_error('', 'Check your entries.');
	$form->set('first_name', 'Ann');
	$texts = $form->field_error_texts();

	$html = $form->output_field(array('type' => 'email', 'name' => 'email', 'id' => 'em'));

	if ($saved === null) unset($_SESSION); else $_SESSION = $saved;

	pg_assert_same(array('email' => 'E-mail is required.'), $texts);
	pg_assert_contains('aria-describedby="em-feedback"', $html);
	pg_assert_contains('<div id="em-feedback" class="invalid-feedback', $html);
}
