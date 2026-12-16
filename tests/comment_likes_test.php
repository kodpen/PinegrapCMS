<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a member's like of a comment (includes/fn/comment_likes.php):
 * who may like which comment (pg_comment_like_refusal()), the switch a
 * comments widget stores, the answer the door gives a script, the count's
 * text, and the 2026.11.0 step that adds the table and the count column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function comment_likes_test_facts($change = array())
{
	return array_merge(array(
		'user_id' => 7,
		'comment' => array('id' => '12', 'page_id' => '3', 'published' => '1', 'created_user_id' => '9'),
		'likes_on' => true,
		'may_read' => true,
	), $change);
}

function test_comment_likes_a_member_may_like_another_members_published_comment()
{
	pg_assert_same('', pg_comment_like_refusal(comment_likes_test_facts()), 'signed in, page readable, switch on');
	pg_assert_same('', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 3, 'published' => 1, 'created_user_id' => 0)))), 'a comment without an account');
}

function test_comment_likes_a_visitor_who_is_not_signed_in_is_sent_to_sign_in()
{
	pg_assert_same('sign_in', pg_comment_like_refusal(comment_likes_test_facts(array('user_id' => 0))), 'no account');
	pg_assert_same('sign_in', pg_comment_like_refusal(comment_likes_test_facts(array('user_id' => '7'))), 'an id that is not an int');
	pg_assert_same('sign_in', pg_comment_like_refusal(comment_likes_test_facts(array('user_id' => 0, 'comment' => null))), 'asked before the comment');
}

function test_comment_likes_a_missing_comment_or_a_form_reply_is_not_found()
{
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => null))), 'no row');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 0, 'published' => 1, 'created_user_id' => 9)))), 'a panel reply to a submission sits on no page');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 0, 'page_id' => 3, 'published' => 1, 'created_user_id' => 9)))), 'no id');
	pg_assert_same('not_found', pg_comment_like_refusal('nothing'), 'facts that are not an array');
}

function test_comment_likes_a_page_the_member_may_not_read_hides_the_comment()
{
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('may_read' => false))), 'same answer as a missing comment');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('may_read' => false, 'likes_on' => false))), 'before the switch');
	pg_assert_same('not_found', pg_comment_like_refusal(comment_likes_test_facts(array('may_read' => false, 'comment' => array('id' => 12, 'page_id' => 3, 'published' => 0, 'created_user_id' => 9)))), 'before the published state');
}

function test_comment_likes_a_page_without_the_switch_takes_no_like()
{
	pg_assert_same('off', pg_comment_like_refusal(comment_likes_test_facts(array('likes_on' => false))), 'switch off, classic block');
	pg_assert_same('off', pg_comment_like_refusal(comment_likes_test_facts(array('likes_on' => 1))), 'only true turns it on');
}

function test_comment_likes_a_comment_waiting_for_approval_takes_no_like()
{
	pg_assert_same('not_published', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 3, 'published' => '0', 'created_user_id' => 9)))), 'pending or scheduled');
}

function test_comment_likes_a_member_never_likes_their_own_comment()
{
	pg_assert_same('own', pg_comment_like_refusal(comment_likes_test_facts(array('comment' => array('id' => 12, 'page_id' => 3, 'published' => 1, 'created_user_id' => '7')))), 'the writer');
}

function test_comment_likes_the_switch_is_read_from_the_widget_row()
{
	pg_assert_true(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => true)), 'true');
	pg_assert_true(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => '1')), 'stored as text');
	pg_assert_false(pg_comment_likes_switch(array('regionType' => 'comments')), 'a widget stored before the switch draws as today');
	pg_assert_false(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => false)), 'off');
	pg_assert_false(pg_comment_likes_switch(array('regionType' => 'comments', 'likes' => 'yes')), 'anything else');
	pg_assert_false(pg_comment_likes_switch(null), 'no config');
}

function test_comment_likes_a_page_is_on_only_when_every_thread_widget_it_draws_has_the_switch()
{
	$on = array('regionType' => 'comments', 'likes' => true);
	$off = array('regionType' => 'comments');

	pg_assert_true(pg_comment_likes_page_decision(array($on), 0, 'standard'), 'one widget, switch on');
	pg_assert_false(pg_comment_likes_page_decision(array($off), 0, 'standard'), 'switch off');
	pg_assert_false(pg_comment_likes_page_decision(array($on, $off), 0, 'standard'), 'two widgets, one off');
	pg_assert_false(pg_comment_likes_page_decision(array(), 0, 'standard'), 'no widget');
	pg_assert_false(pg_comment_likes_page_decision(array($on), 1, 'standard'), 'a classic block beside it');
	pg_assert_false(pg_comment_likes_page_decision(array($on), 0, 'form item view'), 'a page the classic block draws');
	pg_assert_true(pg_comment_likes_page_decision(array($on, array('regionType' => 'comments', 'mode' => 'recent')), 0, 'standard'), 'a list of recent comments is no thread');
	pg_assert_true(pg_comment_likes_page_decision(array($on, array('regionType' => 'comments', 'shows' => 'questions')), 0, 'catalog detail'), 'nor a product question widget');
}

function test_comment_likes_the_door_reads_like_or_unlike()
{
	pg_assert_same('like', pg_comment_like_action('like'), 'like');
	pg_assert_same('unlike', pg_comment_like_action('unlike'), 'unlike');
	pg_assert_same('', pg_comment_like_action('LIKE'), 'case kept');
	pg_assert_same('', pg_comment_like_action(array('like')), 'an array');
	pg_assert_same('', pg_comment_like_action(null), 'nothing');
}

function test_comment_likes_the_count_is_text()
{
	pg_assert_same('0', pg_comment_like_count_text(0), 'none');
	pg_assert_same('3', pg_comment_like_count_text('3'), 'from the row');
	pg_assert_same('0', pg_comment_like_count_text(-2), 'never below zero');
	pg_assert_same('0', pg_comment_like_count_text(null), 'no row');
}

function test_comment_likes_the_comment_id_is_a_positive_int()
{
	pg_assert_same(12, pg_comment_like_comment_id('12'), 'text');
	pg_assert_same(12, pg_comment_like_comment_id(12), 'int');
	pg_assert_same(0, pg_comment_like_comment_id('12abc'), 'not only digits');
	pg_assert_same(0, pg_comment_like_comment_id('-3'), 'negative');
	pg_assert_same(0, pg_comment_like_comment_id(array(12)), 'an array');
}
