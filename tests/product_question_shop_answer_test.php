<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shop's answer to a product question: signed with the site's
 * name and marked "Answer from the shop" whichever way it was written, the
 * page's answer form, the moderators' e-mail about a question and the
 * answer's author in the structured data
 * (includes/fn/product_questions.php).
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
require_once(__DIR__ . '/helpers/template_threads.php');

function _shop_answer_function($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . ' is found');
	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, $end - $start);
}

// The panel, the API and a Workspace flow write through the one save, which
// decides the name itself; the page's form asks for the same name.
function test_shop_answer_name_from_every_door()
{
	$save = _shop_answer_function('includes/fn/product_questions.php', 'pg_product_question_answer_save');
	pg_assert_contains('$name = pg_product_question_shop_name();', $save, 'the save names the site, whatever the caller passed');
	pg_assert_true(strpos($save, '$name = pg_product_question_shop_name(') < strpos($save, 'INSERT INTO comments'), 'before the write');

	$update = substr($save, strpos($save, 'UPDATE comments'), 260);
	pg_assert_false(strpos($update, 'name = ?') !== false, 'a changed answer keeps the name it has');

	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_comment.php');
	$named = strpos($add, "if (\$comment_kind === 'answer') {\n    \$name = pg_product_question_shop_name();");
	pg_assert_true($named !== false, 'an answer from the page');
	pg_assert_true($named < strpos($add, "\$name = 'Anonymous';"), 'before the nameless rule');
}

// The mark takes the place of the writer's own badge, on an answer only.
function test_shop_answer_mark()
{
	$draw = function ($row) {
		$flags = pg_comments_widget_row_flags($row, false, array('badge_label' => 'Pro'));
		$values = pg_comments_widget_row_values($row, $flags, array('badge_label' => 'Pro', 'label_lower' => 'question'));
		return array($flags['comment_has_badge'], $values['__comment_badge']);
	};
	$row = array('id' => '3', 'name' => 'Shop', 'message' => 'Yes', 'created_timestamp' => '1700000000');

	pg_assert_same(array(true, lang('Answer from the shop')), $draw($row + array('kind' => 'answer')), 'an answer');
	pg_assert_same(array(true, lang('Answer from the shop')), $draw($row + array('kind' => 'answer', 'user_badge' => '1', 'user_badge_label' => 'Boss')), 'over the writer\'s badge');
	pg_assert_same(array(false, ''), $draw($row + array('kind' => 'question')), 'a question');
	pg_assert_same(array(false, ''), $draw($row), 'a row read without its kind');
	pg_assert_same(array(true, 'Boss'), $draw($row + array('kind' => 'comment', 'user_badge' => '1', 'user_badge_label' => 'Boss')), 'a comment keeps the writer\'s badge');
}

// Every shipped questions widget becomes an answer form: the words, no name.
function test_shop_answer_form()
{
	foreach (array('pinegrap-store', 'pinegrap-boutique', 'pinegrap-bookshop', 'hello-pinegrap', 'pinegrap-launch', 'pinegrap-courses', 'pinegrap-market') as $id) {
		$tpl = _tpl_threads_tpl($id);
		$tree = $tpl['widgets']['product_questions']['tree'];
		$before = json_encode($tree, JSON_UNESCAPED_UNICODE);
		pg_assert_contains(lang('Send question'), $before, $id . ': asks');
		pg_product_question_answer_form($tree);
		$after = json_encode($tree, JSON_UNESCAPED_UNICODE);

		pg_assert_contains('"text":"' . lang('Your answer') . '"', $after, $id . ': the box');
		pg_assert_contains('"text":"' . lang('Send answer') . '"', $after, $id . ': the button');
		pg_assert_contains('"text":"' . lang('Answer the question') . '"', $after, $id . ': the heading');
		foreach (array('Send question', 'Your question', 'Ask a question') as $gone) {
			pg_assert_false(strpos($after, '"text":"' . lang($gone) . '"') !== false, $id . ': no "' . $gone . '"');
		}
	}

	$flags = pg_comments_widget_thread_flags(array('allow_new' => true, 'signed_in' => true, 'staff' => true, 'name_mode' => ''));
	pg_assert_same(array(true, false, false, false), array($flags['can_comment'], $flags['name_is_typed'], $flags['name_is_chosen'], $flags['name_is_fixed']), 'no name part');

	$plain = array('type' => 'root', 'children' => array());
	pg_product_question_answer_form($plain);
	pg_assert_same(array('type' => 'root', 'children' => array()), $plain, 'a design without a form is left alone');
}

// An answer opens the page's own answer form: the link carries no data
// attribute for the script that would move the question form.
function test_shop_answer_reply_link()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'content', 'props' => array('contentType' => 'link', 'href' => '#', '_bindings' => array('action' => 'comment_reply')), 'children' => array()),
	));
	$comment = $tree;
	_pg_comments_row_walk($comment, array('can_reply' => true));
	pg_assert_contains('data-pg-comment-reply', json_encode($comment), 'a comment is answered in place');

	$question = $tree;
	_pg_comments_row_walk($question, array('can_reply' => true, 'reply_loads' => true));
	pg_assert_false(strpos((string) json_encode($question), 'data-pg-comment-reply') !== false, 'a question loads the answer form');
	pg_assert_contains('^^__comment_reply_url^^', (string) json_encode($question), 'at its address');
}

// What the moderators' e-mail calls the comment.
function test_shop_answer_moderator_mail()
{
	pg_assert_same('Question', pg_product_question_mail_label('question', 'Review'), 'a question');
	pg_assert_same('Answer', pg_product_question_mail_label('answer', 'Review'), 'an answer');
	pg_assert_same('Review', pg_product_question_mail_label('comment', 'Review'), 'a review');
	pg_assert_same('', pg_product_question_mail_label('comment', ''), 'the default label');

	pg_assert_same('New question about Mug', pg_product_question_mail_subject('question', ' Mug '), 'the product is named');
	pg_assert_same('New product question', pg_product_question_mail_subject('question', ''), 'a product without a name');
	pg_assert_same('', pg_product_question_mail_subject('answer', 'Mug'), 'an answer keeps the subject of its label');
	pg_assert_same('', pg_product_question_mail_subject('comment', 'Mug'), 'a review too');

	$mail = _shop_answer_function('includes/fn/mail.php', 'send_comment_email_to_administrators');
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_comment.php');
	foreach (array('mail.php' => $mail, 'add_comment.php' => $add) as $where => $source) {
		pg_assert_contains('pg_product_question_mail_label(', $source, $where);
		pg_assert_contains('pg_product_question_mail_subject(', $source, $where);
	}
}

// An answer stored earlier under a sign-in name is read as the shop's: the
// name, the picture and the mark; its row is not asked to change.
function test_shop_answer_stored_under_a_sign_in_name()
{
	$row = array('id' => '3', 'name' => 'jane.admin', 'message' => 'Yes', 'created_timestamp' => '1700000000', 'user_id' => '7', 'username' => 'jane.admin');
	$draw = function ($row, $staff) {
		return pg_comments_widget_row_values($row, pg_comments_widget_row_flags($row, false, array()), array('is_staff' => $staff, 'badge_label' => '', 'label_lower' => 'question'));
	};
	$answer = $draw($row + array('kind' => 'answer'), false);

	// The runner may have no site name; the row's values then read it as no name.
	$shop = pg_comment_display_name(pg_product_question_shop_name());
	pg_assert_same($shop, $answer['__comment_name'], 'the site\'s name');
	pg_assert_same(lang('Answer from the shop'), $answer['__comment_badge'], 'the mark');
	pg_assert_false(strpos((string) json_encode($answer), 'jane.admin') !== false, 'the sign-in name is nowhere');
	pg_assert_same(pg_comments_avatar_url($shop, '', 0), $answer['__comment_avatar_url'], 'the shop\'s picture');
	pg_assert_same('jane.admin', $draw($row + array('kind' => 'answer'), true)['__comment_staff_name'], 'staff still see who wrote it');
	pg_assert_same('jane.admin', $draw($row + array('kind' => 'question'), false)['__comment_name'], 'a question keeps its name');

	foreach (array('widgets_comments.php' => "\$entry['row']", 'widgets_comments_recent.php' => '$row') as $file => $drawn) {
		$widget = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_contains('$writer = _pg_comments_row_int(' . $drawn . ", 'user_id');", $widget, $file . ': the writer of the row drawn');
		pg_assert_contains("if (isset(\$photos[\$writer]) && (_pg_comments_row_text(" . $drawn . ", 'kind') !== 'answer'))", $widget, $file . ': no photo of the writer');
	}
}

// The shop is an organization, also for an answer stored under a person's
// name.
function test_shop_answer_jsonld_author()
{
	$row = array('question' => 'Size?', 'question_name' => 'Shop', 'answer' => 'Large', 'answer_name' => 'Shop');
	$items = pg_product_question_jsonld_items(array($row), 10, 'Shop');
	pg_assert_same(array('@type' => 'Organization', 'name' => 'Shop'), $items[0]['acceptedAnswer']['author'], 'the shop');
	pg_assert_same('Person', $items[0]['author']['@type'], 'the asker is a person');

	$items = pg_product_question_jsonld_items(array(array('answer_name' => 'jane') + $row), 10, 'Shop');
	pg_assert_same(array('@type' => 'Organization', 'name' => 'Shop'), $items[0]['acceptedAnswer']['author'], 'an answer stored under a sign-in name');
}
