<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the people chosen on "Limits and approval" of the flow box
 * "Complete with an assistant" who may not read the kinds of records it
 * proposes on: who is named for which kinds, which areas count, that the
 * card hides by the same rule, and the line on the card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// People of the tests: 4 reads forms, 5 reads the shop, 6 both, 7 neither.
function workspace_assist_deciders_unread_test_person($id)
{
	return array('id' => $id, 'role' => 3, 'forms' => in_array($id, array(4, 6), true), 'ecommerce' => in_array($id, array(5, 6), true));
}

function workspace_assist_deciders_unread_test($need, $ids, $kinds, $gone = array())
{
	$people = array();

	foreach ($ids as $id) {
		$people[$id] = in_array($id, $gone, true) ? null : workspace_assist_deciders_unread_test_person($id);
	}

	return ws_step_assist_deciders_unread(array('kind' => 'chosen', 'ids' => $ids, 'need' => $need), $people, $kinds);
}

// "Everyone approves": each person who does not read a kind, with the kinds.
function test_workspace_assist_deciders_unread_everyone()
{
	pg_assert_same(array(5 => array('form')), workspace_assist_deciders_unread_test('all', array(4, 5), array('form')), 'one of two may not read');
	pg_assert_same(array(), workspace_assist_deciders_unread_test('all', array(4, 6), array('form', 'page')), 'all may read');
	pg_assert_same(array(4 => array('product'), 5 => array('form'), 7 => array('form', 'product')),
		workspace_assist_deciders_unread_test('all', array(4, 5, 6, 7), array('form', 'product', 'page')), 'a mix of kinds: each with their own');
}

// "One of them is enough": only a kind none of them reads.
function test_workspace_assist_deciders_unread_one_is_enough()
{
	pg_assert_same(array(), workspace_assist_deciders_unread_test('one', array(4, 5), array('form')), 'one reads it');
	pg_assert_same(array(), workspace_assist_deciders_unread_test('one', array(4, 5), array('form', 'product')), 'each kind has a reader');
	pg_assert_same(array(5 => array('form'), 7 => array('form')), workspace_assist_deciders_unread_test('one', array(5, 7), array('form', 'product')), 'the kind nobody reads alone');
	pg_assert_same(array(7 => array('form')), workspace_assist_deciders_unread_test('one', array(7), array('form')), 'the only person chosen');
}

// Who is gone or does not write in the channel is the refusal's to name: not
// named here, and no reader either.
function test_workspace_assist_deciders_unread_gone()
{
	pg_assert_same(array(), workspace_assist_deciders_unread_test('all', array(4, 7), array('form'), array(7)));
	pg_assert_same(array(5 => array('form')), workspace_assist_deciders_unread_test('one', array(4, 5), array('form'), array(4)), 'a gone reader reads nothing');
	pg_assert_same(array(), workspace_assist_deciders_unread_test('one', array(4, 5), array('form'), array(4, 5)), 'all gone: the refusal alone');
	pg_assert_same(array(), ws_step_assist_deciders_unread(array('kind' => 'owner'), array(), array('form')));
	pg_assert_same(array(), ws_step_assist_deciders_unread(array('kind' => 'channel'), array(), array('form')));
}

// Only the areas that propose or apply give kinds, held to the site's
// ceiling, and only those the flow's owner reads.
function test_workspace_assist_deciders_unread_kinds()
{
	$areas = array_fill_keys(array_keys(ws_assist_area_rows()), 'read');
	$owner = workspace_assist_deciders_unread_test_person(6);

	pg_assert_same(array(), ws_step_assist_proposed_kinds($areas, 'apply', false, $owner), 'areas on Reads alone');
	pg_assert_same(array('form', 'record_new'), ws_step_assist_proposed_kinds(array('records' => 'propose') + $areas, 'apply', false, $owner));
	pg_assert_true(in_array('product', ws_step_assist_proposed_kinds(array('products' => 'apply') + $areas, 'apply', false, $owner), true));
	pg_assert_same(array(), ws_step_assist_proposed_kinds(array('records' => 'apply') + $areas, 'read', false, $owner), 'the site lets a job read alone');
	pg_assert_same(array(), ws_step_assist_proposed_kinds(array('records' => 'propose') + $areas, 'apply', false, workspace_assist_deciders_unread_test_person(5)), 'the job proposes none its owner may not read');
	pg_assert_same(array(), ws_step_assist_proposed_kinds(array('page_design' => 'propose') + $areas, 'apply', false, $owner), 'page design has its own check');
}

// One sentence a box: the names with their kinds, a label once.
function test_workspace_assist_deciders_unread_sentence()
{
	$labels = array('form' => 'Form', 'record_new' => 'New record', 'product' => 'Product', 'twin' => 'Form');

	pg_assert_same('The box Tidy up asks people to decide on proposals of kinds they may not read, so their work card hides the values: Mert (Form, New record), Ayşe (Product). Choose who decides again on “Limits and approval”.',
		ws_step_assist_deciders_unread_text('Tidy up', array(5 => array('form', 'record_new', 'twin'), 4 => array('product')), array(4 => 'Ayşe', 5 => 'Mert'), $labels));
	pg_assert_contains('#9 (Form)', ws_step_assist_deciders_unread_text('Tidy up', array(9 => array('form')), array(9 => ''), $labels));
}

// The card hides by the function the warning asks.
function test_workspace_assist_deciders_unread_one_rule()
{
	pg_assert_true(ws_change_right_held(array('id' => 7), ''), 'a kind without a right');
	pg_assert_false(ws_change_right_held(array('id' => 7, 'forms' => false), 'forms'));
	pg_assert_false(ws_change_right_held(array('id' => 7), 'forms'));
	pg_assert_true(ws_change_right_held(array('id' => 4, 'forms' => true), 'forms'));

	foreach (array('ws_change_sees', 'ws_change_sees_many') as $function) {
		pg_assert_contains('if (!ws_change_right_held($viewer, $right)) {', pg_test_function_source($function), $function);
	}

	foreach (array('ws_assist_record_kinds', 'ws_step_assist_proposed_kinds', 'ws_step_assist_deciders_unread') as $function) {
		pg_assert_contains('ws_change_right_held(', pg_test_function_source($function), $function);
	}

	pg_assert_contains('$sees = ws_assist_record_kinds($viewer);', pg_test_function_source('ws_assist_cards_map'));

	// Asked where the canvas checks and where it publishes.
	pg_assert_contains('ws_step_assist_deciders_warnings(', pg_test_function_source('ws_step_assist_left_warnings'));
}

// A decider whose card hides the values is told so beside the buttons.
function test_workspace_assist_deciders_unread_card_line()
{
	$change = array('id' => 7, 'status' => 'pending', 'error' => '');
	$told = 'You may not read this record, so the values are not shown.';
	$entry = array('type_label' => 'Form', 'can_apply' => true, 'can_dismiss' => true, 'hidden' => true);

	$row = ws_assist_card_change_row('waiting', 'A record', 'form', $change, $entry, false);
	pg_assert_same('Form · ' . $told, $row['line']);
	pg_assert_same(array('diff', 'apply', 'dismiss'), $row['buttons'], 'the buttons stay');

	pg_assert_same('Form', ws_assist_card_change_row('waiting', 'Contact', 'form', $change, array('hidden' => false) + $entry, true)['line'], 'who reads them');
	pg_assert_same('Form', ws_assist_card_change_row('waiting', 'A record', 'form', $change, array('can_apply' => false, 'can_dismiss' => false) + $entry, false)['line'], 'who decides nothing');
	pg_assert_same('Form', ws_assist_card_change_row('done', 'A record', 'form', array('status' => 'applied') + $change, $entry, false)['line'], 'nor once applied');
}
