<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page that mails its comments to somebody who may not open
 * it (includes/fn/comments.php): the one rule both texts are drawn from, the
 * line in the comment box and whom it is not shown to, and the submitter
 * e-mail of a form staff filled in for a customer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function comment_mail_says_test_source($relative)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $relative);
}

function test_comment_mail_says_which_pages()
{
	foreach (array('private', 'membership', 'registration', 'guest') as $access) {
		pg_assert_true(pg_comment_mails_past_access($access, '14'), $access . ' folder with a submitter e-mail page');
		pg_assert_false(pg_comment_mails_past_access($access, 0), $access . ' folder without one');
	}

	pg_assert_false(pg_comment_mails_past_access('public', 14), 'anybody opens a public page');
	pg_assert_false(pg_comment_mails_past_access('', 14), 'a folder that is not there');
	pg_assert_false(pg_comment_mails_past_access('private', null));
	pg_assert_false(pg_comment_mails_past_access('private', array(14)));
}

// The line in the box follows the mail: no mail to the sender, no line.
function test_comment_mail_says_line_in_the_box()
{
	pg_assert_true(pg_comment_box_mail_told('private', 14, true, 'customer@example.test', 'staff@example.test'), 'staff writing to a customer');
	pg_assert_true(pg_comment_box_mail_told('membership', 14, true, 'customer@example.test', ''), 'a guest');
	pg_assert_false(pg_comment_box_mail_told('public', 14, true, 'customer@example.test', 'staff@example.test'), 'a public page');
	pg_assert_false(pg_comment_box_mail_told('private', 0, true, 'customer@example.test', 'staff@example.test'), 'no e-mail page');
	pg_assert_false(pg_comment_box_mail_told('private', 14, false, 'customer@example.test', 'staff@example.test'), 'no mail is due');
	pg_assert_false(pg_comment_box_mail_told('private', 14, true, '', 'staff@example.test'), 'a sender without an address');
	pg_assert_false(pg_comment_box_mail_told('private', 14, true, 'Customer@Example.test', ' customer@example.test '), 'nobody is mailed about their own comment');
}

// Staff's own id is on a form they filled in for a customer: the address
// tells the two apart, and only for a form that is not the account's own.
function test_comment_mail_due_for_a_form_filled_in_for_somebody_else()
{
	pg_assert_true(pg_comment_submitter_mail_due('submitted_form', 9, 14, 7, 7, true), 'the customer is told');
	pg_assert_false(pg_comment_submitter_mail_due('submitted_form', 9, 14, 7, 7, false), 'the sender\'s own form');
	pg_assert_false(pg_comment_submitter_mail_due('submitted_form', 9, 0, 7, 7, true), 'no e-mail page');
	pg_assert_false(pg_comment_submitter_mail_due('product', 9, 14, 7, 7, true), 'no record');

	pg_assert_true(pg_comment_filled_for_other(false, 'customer@example.test', 'staff@example.test'), 'another address on a form filled in for somebody');
	pg_assert_false(pg_comment_filled_for_other(true, 'second@example.test', 'member@example.test'), 'a member who typed a second address of their own');
	pg_assert_false(pg_comment_filled_for_other(false, ' Staff@Example.test', 'staff@example.test'), 'staff\'s own address');
	pg_assert_false(pg_comment_filled_for_other(false, '', 'staff@example.test'), 'nobody to tell');
	pg_assert_false(pg_comment_filled_for_other(false, 'customer@example.test', ''), 'an account without an address cannot be told apart');

	$row = array('item_type' => 'submitted_form', 'item_id' => '12', 'created_user_id' => '8', 'submitter_user_id' => '8',
		'comments_submitter_email_page_id' => '5', 'comments_watcher_email_page_id' => '0');
	pg_assert_same(false, pg_comment_announce_targets($row)['submitter'], 'their own form');
	pg_assert_same(true, pg_comment_announce_targets($row + array('filled_for_other' => true))['submitter'], 'the customer\'s form');
}

// The mail, the followers left out of it and the line ask one question.
function test_comment_mail_says_every_path_asks_the_same()
{
	foreach (array('pg_comment_announce_row', 'pg_comment_submitter_mail_address', 'pg_comment_box_mail_note') as $function) {
		pg_assert_contains('pg_comment_form_filled_for_other(', pg_test_function_source($function), $function);
	}

	$text = "lang('The sender of the form gets the comment\\'s text by e-mail even if they cannot open this page.')";
	pg_assert_contains($text, comment_mail_says_test_source('edit_page.php'), 'beside the setting');
	pg_assert_contains('pg_comment_mails_past_access(', comment_mail_says_test_source('edit_page.php'), 'drawn from the rule');
	pg_assert_contains("_sdT('The sender of the form gets the comment\\'s text by e-mail even if they cannot open this page.')", comment_mail_says_test_source('assets/js/style_designer.src.js'), 'the Studio');
	pg_assert_contains("lang('Your comment is e-mailed to the person who sent this form.')", pg_test_function_source('pg_comment_box_mail_note'), 'in the box');
	pg_assert_contains('pg_comment_box_mail_note(', comment_mail_says_test_source('get_page_content.php'), 'the classic box');
	pg_assert_contains('pg_comment_box_mail_note(', pg_test_function_source('_render_system_widget_comments'), 'the widget\'s box');
}

// The widget's line stands before the box that holds the send button.
function test_comment_mail_says_line_in_the_widget_form()
{
	$tree = array('children' => array(array('type' => 'semantic', 'props' => array('tag' => 'form', '_bindings' => array('action' => 'comment_form')), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'textarea', '_bindings' => array('value' => 'comment_message')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'button', '_bindings' => array('action' => 'comment_submit')), 'children' => array()),
	))));
	$ctx = array('can_comment' => true, 'action_url' => '/add_comment.php', 'hidden_html' => '', 'state' => array());

	$with = $tree;
	pg_comments_apply_form_bindings($with, $ctx + array('mail_note' => 'Told <b>'));
	$children = $with['children'][0]['children'];
	pg_assert_same(4, count($children), 'the hidden fields, the box, the line, the button');
	pg_assert_contains('Told &lt;b&gt;', $children[2]['props']['html'], 'before the button, escaped');

	$without = $tree;
	pg_comments_apply_form_bindings($without, $ctx + array('mail_note' => ''));
	pg_assert_same(3, count($without['children'][0]['children']), 'no line');
}
