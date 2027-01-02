<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sent answers of a switched off form: a page's edit rights change or
 * delete none; staff, and whoever they named for one record, go on. Before, the edit rights of a form item view page went on
 * working after the form was closed, so a sender could rewrite an answer
 * after the closing day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers_closed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

/** A sent record of form 7 by account 20, its form as switched. */
function _fac_record($enabled, $overrides = array())
{
	return array_merge(array('page_id' => '7', 'user_id' => '20', 'complete' => '1', 'form_editor_user_id' => '0', 'enabled' => $enabled), $overrides);
}

/** A form item view page of form 7 with one of the two edit rights. */
function _fac_page($right)
{
	return array(
		'custom_form_page_id'                        => '7',
		'submitted_form_editable_by_registered_user' => ($right === 'registered') ? '1' : '0',
		'submitted_form_editable_by_submitter'       => ($right === 'submitter') ? '1' : '0',
		'can_view'                                   => true,
	);
}

function test_a_closed_form_refuses_the_change_of_a_sent_answer()
{
	foreach (array(false, true) as $deleting) {
		pg_assert_same('closed', pg_submitted_form_item_view_edit_refusal(_fac_page('submitter'), _fac_record('0'), 20, $deleting), 'the submitter');
		pg_assert_same('closed', pg_submitted_form_item_view_edit_refusal(_fac_page('registered'), _fac_record('0'), 30, $deleting), 'any registered user');
		pg_assert_same('', pg_submitted_form_item_view_edit_refusal(_fac_page('submitter'), _fac_record('1'), 20, $deleting), 'the submitter, the form on again');
		pg_assert_same('', pg_submitted_form_item_view_edit_refusal(_fac_page('registered'), _fac_record('1'), 30, $deleting), 'a registered user, the form on again');
	}

	pg_assert_same('denied', pg_submitted_form_item_view_edit_refusal(_fac_page(''), _fac_record('0'), 20), 'who had no right is told nothing of the form');
}

function test_a_closed_form_leaves_drafts_and_the_editor_staff_named()
{
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal(_fac_page(''), _fac_record('0', array('complete' => '0')), 20), 'a draft is not a sent answer');

	$assigned = _fac_record('0', array('form_editor_user_id' => '30'));
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal(_fac_page(''), $assigned, 30), 'the form editor edits');
	pg_assert_same('closed', pg_submitted_form_item_view_edit_refusal(_fac_page('registered'), $assigned, 30, true), 'and does not delete');

	$own = _fac_record('0', array('form_editor_user_id' => '20'));
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal(_fac_page('submitter'), $own, 20), 'an editor who sent the record too edits it');
	pg_assert_same('closed', pg_submitted_form_item_view_edit_refusal(_fac_page('submitter'), $own, 20, true), 'and does not delete it');
	pg_assert_same('closed', pg_submitted_form_item_view_edit_refusal(_fac_page('registered'), $assigned, 20), 'another member is no editor');

	pg_assert_true(pg_form_answers_closed('0', _fac_record('0'), 0), 'no account is no editor of a record without one');
	pg_assert_false(pg_form_answers_closed(null, _fac_record('0'), 20), 'a form that is gone is not switched off');
	pg_assert_true(pg_form_answers_closed('0', array('complete' => 'Complete', 'user_id' => '20'), 20), 'the page reads complete as a word');
}

function test_the_page_and_its_post_ask_the_one_rule()
{
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$gate = strpos($edit, "if (\$item_view_refusal === 'closed') {");
	pg_assert_true($gate !== false, 'the posted save is refused');
	pg_assert_contains("isset(\$_POST['delete_button']));", substr($edit, 0, $gate), 'a deletion is asked as one');
	pg_assert_true($gate > strpos($edit, '$submitted_forms_manager = FALSE;') && $gate < strpos($edit, '$submitted_forms_manager = TRUE;'), 'staff are not asked');
	pg_assert_true($gate < strpos($edit, 'pg_submitted_form_delete('), 'before the deletion');

	$view = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_form_item_view.php');
	pg_assert_contains('pg_form_answers_closed(', pg_test_function_source('pg_classic_record_editing'), 'the rule asks the form\'s switch');
	pg_assert_true(strpos($view, 'pg_classic_record_edits(') < strpos($view, "\$_GET['edit_submitted_form'] == 'true'"), 'the page asks before it draws the edit form');
	pg_assert_contains('pg_form_answers_closed_sentence()', $view, 'and says why');

}

function test_a_closed_form_leaves_the_correction_link_of_an_open_programme()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_jurors.php');

	// Staff opened the named fields of one entry: the programme's own period
	// ends the link, not the form's switch.
	$fix = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/application_fix.php');
	$send = (string) pg_test_function_source('pg_application_fix_send');

	pg_assert_contains('pg_application_fix_link_state(', $fix);

	foreach (array('the page of the link' => $fix, 'sending one' => $send) as $label => $source) {
		pg_assert_true($source !== '', $label);
		pg_assert_false(strpos($source, 'pg_form_answers_closed'), $label);
		pg_assert_false(strpos($source, 'custom_form_pages.enabled'), $label);
	}
}

function test_the_form_switch_says_what_senders_lose()
{
	pg_assert_contains('id="custom_form_enabled_help"', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php'));
}
