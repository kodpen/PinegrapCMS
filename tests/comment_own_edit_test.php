<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the writer's own Edit and Delete of a comment
 * (includes/fn/comment_own.php): who may change which comment
 * (pg_comment_own_refusal()), the switch a comments widget stores, the
 * "Edited" mark, the text an edit takes, and the door comment_own.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function comment_own_test_facts($change = array(), $comment = array())
{
	return array_merge(array(
		'user_id' => 7,
		'comment' => array_merge(array('id' => '12', 'page_id' => '3', 'created_user_id' => '7', 'kind' => 'comment'), $comment),
		'may_read' => true,
		'own_on' => true,
		'review' => false,
		'allow_new' => true,
	), $change);
}

function comment_own_test_source($file)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
}

function test_comment_own_the_writer_may_change_their_comment()
{
	pg_assert_same('', pg_comment_own_refusal(comment_own_test_facts()), 'signed in, their own, switch on, thread open');
	pg_assert_same('', pg_comment_own_refusal(comment_own_test_facts(array(), array('id' => 12, 'page_id' => 3, 'created_user_id' => 7))), 'numbers as ints');
	pg_assert_same('', pg_comment_own_refusal(comment_own_test_facts(array(), array('kind' => ''))), 'a row read without the kind');
}

function test_comment_own_a_visitor_who_is_not_signed_in_may_not()
{
	pg_assert_same('sign_in', pg_comment_own_refusal(comment_own_test_facts(array('user_id' => 0))), 'no account');
	pg_assert_same('sign_in', pg_comment_own_refusal(comment_own_test_facts(array('user_id' => '7'))), 'an id that is not an int');
	pg_assert_same('sign_in', pg_comment_own_refusal(comment_own_test_facts(array('user_id' => 0, 'comment' => null))), 'asked before the comment');
}

function test_comment_own_a_missing_or_hidden_comment_is_not_found()
{
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array('comment' => null))), 'no row');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array(), array('page_id' => 0))), 'a panel reply sits on no page');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array(), array('id' => 0))), 'no id');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array('may_read' => false))), 'a page the member may not read');
	pg_assert_same('not_found', pg_comment_own_refusal(comment_own_test_facts(array('may_read' => false, 'own_on' => false))), 'before the switch');
	pg_assert_same('not_found', pg_comment_own_refusal('nothing'), 'facts that are not an array');
}

function test_comment_own_a_page_without_the_switch_takes_no_change()
{
	pg_assert_same('off', pg_comment_own_refusal(comment_own_test_facts(array('own_on' => false))), 'switch off, or the classic block');
	pg_assert_same('off', pg_comment_own_refusal(comment_own_test_facts(array('own_on' => '1'))), 'only true turns it on');
}

function test_comment_own_another_members_comment_is_never_changed()
{
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array(), array('created_user_id' => '9'))), 'another member wrote it');
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array(), array('created_user_id' => '0'))), 'written without an account');
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array(), array('created_user_id' => null))), 'an account deleted since');
	pg_assert_same('not_own', pg_comment_own_refusal(comment_own_test_facts(array('own_on' => true, 'allow_new' => false), array('created_user_id' => '9'))), 'before the closed thread');
}

function test_comment_own_a_review_or_a_question_is_locked()
{
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array('review' => true))), "a product's review");
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array(), array('kind' => 'question'))), 'a question');
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array(), array('kind' => 'answer'))), 'an answer');
	pg_assert_same('locked', pg_comment_own_refusal(comment_own_test_facts(array('review' => true, 'allow_new' => false))), 'before the closed thread');
}

function test_comment_own_a_closed_thread_takes_no_change()
{
	pg_assert_same('closed', pg_comment_own_refusal(comment_own_test_facts(array('allow_new' => false))), 'no longer takes comments');
}

function test_comment_own_the_switch_is_read_from_the_widget_row()
{
	pg_assert_same(false, pg_comment_own_switch(array()), 'a widget stored before the switch');
	pg_assert_same(false, pg_comment_own_switch(array('own_edit' => false)), 'off');
	pg_assert_same(false, pg_comment_own_switch(array('own_edit' => '0')), "'0'");
	pg_assert_same(false, pg_comment_own_switch('own_edit'), 'not an array');
	pg_assert_same(true, pg_comment_own_switch(array('own_edit' => true)), 'true');
	pg_assert_same(true, pg_comment_own_switch(array('own_edit' => '1')), "'1'");
	pg_assert_same(true, pg_comment_own_switch(array('own_edit' => 1)), '1');
	pg_assert_same(false, pg_comments_widget_options(array())['own_edit'], 'the option is off by default');
	pg_assert_same(true, pg_comments_widget_options(array('own_edit' => '1'))['own_edit'], 'and on when stored');
}

function test_comment_own_a_page_is_on_only_when_every_thread_widget_has_the_switch()
{
	$on = array('regionType' => 'comments', 'own_edit' => true);
	$off = array('regionType' => 'comments');

	pg_assert_same(true, pg_comment_likes_page_decision(array($on), 0, 'standard', 'pg_comment_own_switch'), 'one widget, on');
	pg_assert_same(false, pg_comment_likes_page_decision(array($on, $off), 0, 'standard', 'pg_comment_own_switch'), 'a second without it');
	pg_assert_same(false, pg_comment_likes_page_decision(array($on), 1, 'standard', 'pg_comment_own_switch'), 'a classic block beside it');
	pg_assert_same(false, pg_comment_likes_page_decision(array(), 0, 'standard', 'pg_comment_own_switch'), 'no widget');
	pg_assert_same(false, pg_comment_likes_page_decision(array($on), 0, 'standard'), 'the likes switch is another');
}

function test_comment_own_the_edited_mark()
{
	$row = array('user_id' => '7', 'created_timestamp' => '1000', 'last_modified_user_id' => '7', 'last_modified_timestamp' => '1300');

	pg_assert_same(true, pg_comment_own_edited($row), 'the writer changed it later');
	pg_assert_same(false, pg_comment_own_edited(array('last_modified_timestamp' => '1000') + $row), 'written, never changed');
	pg_assert_same(false, pg_comment_own_edited(array('last_modified_user_id' => '1') + $row), 'staff changed it');
	pg_assert_same(false, pg_comment_own_edited(array('user_id' => '0', 'last_modified_user_id' => '0') + $row), 'no account');
	pg_assert_same(false, pg_comment_own_edited(array('user_id' => null) + $row), 'the account is gone');
	pg_assert_same(false, pg_comment_own_edited(array('id' => '3')), 'read without the columns');
	pg_assert_same(false, pg_comment_own_edited('row'), 'not a row');
}

function test_comment_own_the_text_an_edit_takes()
{
	pg_assert_same('New words', pg_comment_own_message("  New words \n"), 'trimmed');
	pg_assert_same("Two\nlines", pg_comment_own_message("Two\r\nlines"), 'line ends as a textarea sends them');
	pg_assert_same('', pg_comment_own_message("   \n "), 'only spaces');
	pg_assert_same('', pg_comment_own_message(array('x')), 'an array');
	pg_assert_same('', pg_comment_own_message(null), 'nothing');
}

function test_comment_own_the_door_reads_edit_or_delete()
{
	pg_assert_same('edit', pg_comment_own_action('edit'), 'edit');
	pg_assert_same('delete', pg_comment_own_action('delete'), 'delete');
	pg_assert_same('', pg_comment_own_action('Delete'), 'case');
	pg_assert_same('', pg_comment_own_action(array('edit')), 'an array');
}

function test_comment_own_the_door_checks_the_token_and_the_rule_before_writing()
{
	$door = comment_own_test_source('comment_own.php');

	$token = strpos($door, 'hash_equals($session_token, $post_token)');
	$rule = strpos($door, '$refusal = pg_comment_own_refusal($facts);');
	$edit = strpos($door, 'pg_comment_own_save(');
	$delete = strpos($door, 'pg_comment_own_delete(');

	pg_assert_true(($token !== false) && ($rule !== false) && ($edit !== false) && ($delete !== false), 'all four are there');
	pg_assert_true(($token < $rule) && ($rule < $edit) && ($rule < $delete), 'token, rule, then the write');
	pg_assert_contains("header('Allow: POST');", $door, 'POST only');
	preg_match_all('/\$_POST\[\'(\w+)\'\]/', $door, $posted);
	$names = array_values(array_unique($posted[1]));
	sort($names);
	pg_assert_same(array('action', 'comment_id', 'message', 'send_to', 'token'), $names, 'the words only: no name, stars, file or parent');
}

function test_comment_own_the_delete_takes_the_likes_the_file_and_the_counters()
{
	$module = comment_own_test_source('includes/fn/comment_own.php');

	pg_assert_same(substr_count($module, 'DELETE FROM comments WHERE'), substr_count($module, 'pg_comment_likes_forget_ids('), 'the likes go with the comment');
	pg_assert_contains('DELETE FROM files WHERE', $module, 'its file, when no other comment shares it');
	pg_assert_contains('DELETE FROM notifications WHERE comment_id', $module, 'its notification');
	pg_assert_contains('pg_comment_refresh_record_info(', $module, "the record's counters");
	pg_assert_contains('AND (created_user_id = ?)', $module, 'only the writer\'s own row is written');
}
