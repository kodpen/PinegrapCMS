<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Submitted Form posted from a site's form item view page by someone who
 * does not manage the form: the page must be one the person may open. Before,
 * only the page's own settings were read, so a signed-in member could post
 * the id of a form item view page in a private folder they cannot open
 * ("editable by any registered user") and edit or delete every record of
 * its form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

/**
 * A form item view page that lets any registered user edit, of form 7, which
 * the person may open.
 */
function _sf_item_view_page($overrides = array())
{
	return array_merge(array(
		'custom_form_page_id'                         => '7',
		'submitted_form_editable_by_registered_user' => '1',
		'submitted_form_editable_by_submitter'        => '0',
		'can_view'                                    => true,
	), $overrides);
}

function _sf_item_view_record($overrides = array())
{
	return array_merge(array(
		'page_id'             => '7',
		'user_id'             => '20',
		'complete'            => '1',
		'form_editor_user_id' => '0',
	), $overrides);
}

function test_item_view_edit_refuses_a_page_the_person_cannot_open()
{
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal(_sf_item_view_page(), _sf_item_view_record(), 30), 'an open page lets any member edit');
	pg_assert_same('denied', pg_submitted_form_item_view_edit_refusal(_sf_item_view_page(array('can_view' => false)), _sf_item_view_record(), 30), 'a page the member cannot open lets nobody edit');
	pg_assert_same('denied', pg_submitted_form_item_view_edit_refusal(_sf_item_view_page(array('can_view' => false)), _sf_item_view_record(array('user_id' => '30')), 30), 'not even the submitter');
}

function test_item_view_edit_keeps_the_page_settings()
{
	pg_assert_same('mismatch', pg_submitted_form_item_view_edit_refusal(_sf_item_view_page(array('custom_form_page_id' => '8')), _sf_item_view_record(), 30), 'a page of another form');
	pg_assert_same('mismatch', pg_submitted_form_item_view_edit_refusal(null, _sf_item_view_record(), 30), 'no form item view page');

	$own_only = _sf_item_view_page(array('submitted_form_editable_by_registered_user' => '0'));
	pg_assert_same('denied', pg_submitted_form_item_view_edit_refusal($own_only, _sf_item_view_record(), 30), 'somebody else\'s complete record');
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal($own_only, _sf_item_view_record(array('user_id' => '30', 'complete' => '0')), 30), 'the submitter\'s incomplete record');
	pg_assert_same('denied', pg_submitted_form_item_view_edit_refusal($own_only, _sf_item_view_record(array('user_id' => '30')), 30), 'the submitter\'s complete record without the page setting');
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal(array_merge($own_only, array('submitted_form_editable_by_submitter' => '1')), _sf_item_view_record(array('user_id' => '30')), 30), 'the submitter with the page setting');
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal($own_only, _sf_item_view_record(array('form_editor_user_id' => '30')), 30), 'the form editor');
}

function test_edit_submitted_form_asks_the_item_view_page_access()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/edit_submitted_form.php');

	pg_assert_contains('pg_submitted_form_item_view_edit_refusal(', $source, 'the screen asks the shared rule');
	pg_assert_contains('pg_page_view_access(', $source, 'with the page\'s folder access');
}

/**
 * Who a form item view page with submitter security shows a record to: the
 * browser session that sent it, the custom form's editors, the record's form
 * editor and submitter, the account of its contact e-mail and a watcher.
 */
function _sf_item_view_facts($overrides = array())
{
	return array_merge(array(
		'session_submitted' => false,
		'logged_in'         => true,
		'form_edit_access'  => false,
		'user_id'           => '30',
		'submitter_id'      => '20',
		'form_editor_user_id' => '0',
		'email_matches'     => false,
		'watcher'           => false,
	), $overrides);
}

function test_item_view_record_visible_without_submitter_security()
{
	pg_assert_true(pg_submitted_form_item_view_record_visible(0, _sf_item_view_facts()), 'no submitter security shows the record');
	pg_assert_true(pg_submitted_form_item_view_record_visible('0', _sf_item_view_facts(array('logged_in' => false))), 'to a visitor too');
}

function test_item_view_record_visible_with_submitter_security()
{
	pg_assert_false(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts()), 'another member');
	pg_assert_false(pg_submitted_form_item_view_record_visible('1', _sf_item_view_facts(array('logged_in' => false, 'user_id' => '0', 'submitter_id' => '0'))), 'a visitor, though the record has no submitter account');
	pg_assert_true(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts(array('session_submitted' => true, 'logged_in' => false))), 'the session that sent it');
	pg_assert_true(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts(array('form_edit_access' => true))), 'an editor of the custom form');
	pg_assert_true(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts(array('submitter_id' => '30'))), 'the submitter');
	pg_assert_true(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts(array('form_editor_user_id' => '30'))), 'the form editor');
	pg_assert_true(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts(array('email_matches' => true))), 'the contact e-mail account');
	pg_assert_true(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts(array('watcher' => true))), 'a watcher');
	pg_assert_false(pg_submitted_form_item_view_record_visible(1, _sf_item_view_facts(array('logged_in' => false, 'submitter_id' => '30', 'watcher' => true))), 'signed out, no account fact counts');
}

function test_item_view_edit_refuses_a_record_submitter_security_hides()
{
	$secured = _sf_item_view_page(array('submitter_security' => '1', 'can_see_record' => false));

	pg_assert_same('denied', pg_submitted_form_item_view_edit_refusal($secured, _sf_item_view_record(), 30), 'editable by any member, but the page hides the record from this one');
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal(array_merge($secured, array('can_see_record' => true)), _sf_item_view_record(), 30), 'a member the page shows the record to');
	pg_assert_same('', pg_submitted_form_item_view_edit_refusal(_sf_item_view_page(array('submitter_security' => '0', 'can_see_record' => false)), _sf_item_view_record(), 30), 'without submitter security the record is not asked');
}

function test_item_view_and_edit_screen_ask_the_same_record_rule()
{
	$edit = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/edit_submitted_form.php');
	pg_assert_contains('form_item_view_pages.submitter_security', $edit, 'the edit screen reads the page\'s submitter security');
	pg_assert_contains('pg_submitted_form_item_view_sees_record(', $edit, 'and asks whether the page shows the record');

	$view = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_form_item_view.php');
	pg_assert_contains('pg_submitted_form_item_view_sees_record(', $view, 'the page shows the record by the same rule');
}
