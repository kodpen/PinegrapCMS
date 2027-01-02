<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A classic form item view page without submitter security shows a record
 * that is not Complete to its sender and to whoever that page lets edit it;
 * what follows the record (comments, their files, watching, uploads, the
 * calls by id) answers by the same rule.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');
require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

function _classic_record_facts($overrides = array())
{
	return array_merge(array('sent_here' => false, 'user_id' => 0, 'submitter_id' => 20, 'form_editor_user_id' => 30, 'staff' => false, 'members_edit' => false), $overrides);
}

function _classic_record_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_classic_record_not_complete_is_shown_to_its_own_people()
{
	$shown = function ($facts) { return pg_classic_record_shown('0', '0', _classic_record_facts($facts)); };

	pg_assert_false($shown(array()), 'a visitor');
	pg_assert_false($shown(array('user_id' => 11)), 'another member');
	pg_assert_true($shown(array('sent_here' => true)), 'the browser session that sent it');
	pg_assert_true($shown(array('user_id' => 20)), 'the account it belongs to');
	pg_assert_true($shown(array('user_id' => '30')), 'its form editor');
	pg_assert_true($shown(array('user_id' => 11, 'staff' => true)), 'whoever manages the form\'s records');
	pg_assert_true($shown(array('user_id' => 11, 'members_edit' => true)), 'a member where the page lets members edit');
	pg_assert_false($shown(array('members_edit' => true)), 'not a visitor there');
	pg_assert_false($shown(array('submitter_id' => 0, 'form_editor_user_id' => 0)), 'a record without an account is no visitor\'s');
}

// Who may change a record, for the eight kinds of people: nobody signed out,
// a watcher only as the member they are.
function test_classic_record_edit_is_for_its_own_people()
{
	$edits = function ($complete, $facts, $enabled = '1') {
		$may = pg_classic_record_editing($complete, $enabled, _classic_record_facts($facts));
		return ($may['edit'] ? 'e' : '-') . ($may['delete'] ? 'd' : '-') . ($may['closed'] ? 'c' : '-');
	};
	$table = array(
		'signed out'        => array(array(), '---', '---', '---', '---'),
		'sent it, signed out' => array(array('sent_here' => true), '---', '---', '---', '---'),
		'a member'          => array(array('user_id' => 11), '---', '---', 'ed-', '---'),
		'the sender'        => array(array('user_id' => 20), '---', 'ed-', 'ed-', 'ed-'),
		'the form editor'   => array(array('user_id' => '30'), 'e--', 'e--', 'ed-', 'e--'),
		'staff'             => array(array('user_id' => 11, 'staff' => true), 'ed-', 'ed-', 'ed-', 'ed-'),
	);

	foreach ($table as $who => $row) {
		pg_assert_same($row[1], $edits('1', $row[0]), $who . ', complete');
		pg_assert_same($row[2], $edits('0', $row[0]), $who . ', not complete');
		pg_assert_same($row[3], $edits('1', $row[0] + array('members_edit' => true)), $who . ', members edit');
		pg_assert_same($row[4], $edits('1', $row[0] + array('submitter_edits' => true)), $who . ', the sender edits');
	}

	pg_assert_same('--c', $edits('1', array('user_id' => 20, 'submitter_edits' => true), '0'), 'a switched off form keeps a sent answer');
	pg_assert_same('ed-', $edits('1', array('user_id' => 20, 'staff' => true), '0'), 'not from staff');
}

function test_converted_record_page_asks_the_classic_rule()
{
	pg_assert_same(array('submitter_security' => 0, 'submitted_form_editable_by_registered_user' => 0, 'submitted_form_editable_by_submitter' => 0),
		pg_classic_record_widget_view(array('classic_row' => true)));
	pg_assert_same(array('submitter_security' => 1, 'submitted_form_editable_by_registered_user' => 1, 'submitted_form_editable_by_submitter' => 1),
		pg_classic_record_widget_view(array('access_control' => 'submitter_only', 'edit_by_members' => true, 'edit_by_submitter' => true)));

	$asked = pg_test_function_source('pg_sw_record_asked_complete_only');
	pg_assert_contains("empty(\$cfg['classic_row'])", $asked, 'a widget made by hand keeps its own rule');
	pg_assert_contains('pg_classic_record_sees(', $asked);
	pg_assert_contains('pg_classic_record_edits(', pg_test_function_source('pg_classic_record_widget_buttons'));
	pg_assert_contains('pg_classic_record_edits(', _classic_record_source('get_form_item_view.php'), 'the classic page asks the same one');

	$widget = pg_test_function_source('_render_system_widget_form_item_view');
	pg_assert_contains("!empty(\$cfg['classic_row']) && \$found_and_allowed && \$email_record_id === 0) {", $widget, 'the classic buttons of a converted page alone');
	pg_assert_contains("(empty(\$cfg['classic_row']) || !empty(\$form_row['complete'])) && \$access_control === 'public'", $widget, 'an unfinished record is not handed to an assistant');
}

function test_classic_record_complete_or_with_submitter_security_is_not_held()
{
	pg_assert_true(pg_classic_record_shown('0', '1', array()), 'a Complete record');
	pg_assert_true(pg_classic_record_shown('1', '0', array()), 'a page with submitter security keeps its own rule');
	pg_assert_false(pg_classic_record_shown(null, null, array()), 'nothing known');
}

function test_classic_record_page_answers_a_held_record_as_an_unknown_one()
{
	$page = _classic_record_source('get_form_item_view.php');
	$held = strpos($page, 'pg_classic_record_sees(');

	pg_assert_true($held !== false, 'the page asks the rule');
	pg_assert_true($held < strpos($page, 'The submitted form could not be found. Please check'), 'before the answer of an unknown record');
	pg_assert_true($held < strpos($page, "pg_track_content('form'"), 'and before the record is counted');
	pg_assert_contains('if (($editable == false) && !$submitted_form) {', $page, 'one answer for both');
}

function test_classic_record_comments_and_watching_follow_the_page()
{
	pg_assert_contains('pg_classic_record_hidden($page_id, $item_id)', pg_test_function_source('pg_comment_thread_verify'), 'a posted comment, a like, an edit and a watcher');
	pg_assert_contains('pg_classic_record_live($page_id, $form_id)', pg_test_function_source('pg_comment_record_view_state'), 'the watchers\' e-mail and the kept threads');
	pg_assert_contains('pg_classic_record_hidden(', _classic_record_source('get_page_content.php'), 'the comments drawn');

	foreach (array('add_comment.php', 'add_or_remove_watcher.php') as $file) {
		pg_assert_contains("['refusal'] === 'missing'", _classic_record_source($file), $file);
	}
}

function test_classic_record_drawn_by_id_for_everyone_is_complete()
{
	$seo = _classic_record_source('seo_structure.php');
	$from = strpos($seo, "if (\$page_type == 'form item view') {");
	pg_assert_contains('AND (complete = 1)', substr($seo, $from, 1800), 'the structure pass');

	$sees = pg_test_function_source('pg_classic_record_sees');
	pg_assert_true(strpos($sees, 'pg_seo_rendering()') < strpos($sees, 'pg_classic_record_person('), 'a pass is asked as nobody, whoever runs it');
}

function test_classic_record_upload_for_everyone_is_a_complete_record_s()
{
	$item = array('layout' => '^^cover^^', 'folder_public' => true, 'submitter_security' => 0);
	$view = array('layout' => '', 'folder_public' => true, 'viewer_filter' => 0, 'item' => $item);

	pg_assert_true(pg_record_file_classic_view_shows(array('complete' => 1) + $view, 'cover'));
	pg_assert_false(pg_record_file_classic_view_shows(array('complete' => 0) + $view, 'cover'));
}
