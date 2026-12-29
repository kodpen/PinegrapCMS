<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a create form saved, gone back to and saved again
 * (includes/fn/form_saved_once.php): the same form made a second record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
}

function test_form_saved_once_the_same_form_sent_again_is_found()
{
	$post = array('amount' => '25', 'notes' => 'Birthday', 'token' => 'aa', 'saved_once_key' => str_repeat('ab', 16));
	$kept = pg_form_saved_once_keep(array(), 'add_gift_card', $post, '/pinegrap/view_gift_cards.php', 'view_gift_cards');

	$found = pg_form_saved_once_find($kept, 'add_gift_card', $post);
	pg_assert_same('/pinegrap/view_gift_cards.php', $found['url'] ?? null, 'sent again as it was');

	$renewed = array('token' => 'bb') + $post;
	pg_assert_same('view_gift_cards', pg_form_saved_once_find($kept, 'add_gift_card', $renewed)['form'] ?? null, 'a renewed form token is the same form');
}

function test_form_saved_once_a_changed_or_new_form_is_saved()
{
	$post = array('amount' => '25', 'saved_once_key' => str_repeat('ab', 16));
	$kept = pg_form_saved_once_keep(array(), 'add_gift_card', $post, '/x', 'view_gift_cards');

	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('amount' => '30') + $post), 'another amount');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('saved_once_key' => str_repeat('cd', 16)) + $post), 'the form opened anew, same values');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_contact', $post), 'another screen');
	pg_assert_same(null, pg_form_saved_once_find(null, 'add_gift_card', $post), 'nothing kept');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('amount' => '25')), 'no key posted');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_gift_card', array('amount' => '25', 'saved_once_key' => array('x'))), 'a key posted as a list');
	pg_assert_same(array(), pg_form_saved_once_keep(array(), 'add_gift_card', array('amount' => '25', 'saved_once_key' => 'short'), '/x', 'f'), 'no usable key, nothing kept');
}

function test_form_saved_once_keeps_the_last_ones_only()
{
	$kept = array();

	for ($i = 0; $i < PG_FORM_SAVED_ONCE_KEPT + 5; $i++) {
		$kept = pg_form_saved_once_keep($kept, 'add_contact', array('n' => $i, 'saved_once_key' => str_pad(dechex($i), 32, '0', STR_PAD_LEFT)), '/x', 'f');
	}

	pg_assert_same(PG_FORM_SAVED_ONCE_KEPT, count($kept));
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_contact', array('n' => 0, 'saved_once_key' => str_repeat('0', 32))), 'the oldest is gone');
}

function test_form_saved_once_screens_print_ask_and_keep()
{
	foreach (array('add_gift_card', 'add_erp_receipt', 'add_erp_till', 'add_erp_transfer', 'add_erp_expense', 'add_erp_purchase_order', 'add_contact', 'add_email_campaign', 'add_calendar_event',
		'add_erp_manual_invoice', 'add_erp_quote', 'add_erp_waybill', 'add_erp_make', 'add_submitted_form', 'import_submitted_forms',
		'erp_cheques', 'add_erp_account') as $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '.php');

		pg_assert_true(strpos($source, 'pg_form_saved_once_field()') !== false, $screen . ' prints the key');
		$ask = strpos($source, "pg_form_saved_once_open('" . $screen . "')");
		$keep = strpos($source, "pg_form_saved_once_remember('" . $screen . "'");
		pg_assert_true(($ask !== false) && ($keep !== false) && ($ask < $keep), $screen . ' asks before it saves and keeps after');
		pg_assert_true(strrpos(substr($source, 0, (int) $ask), 'validate_token_field()') !== false, $screen . ' checks the form token first');
	}
}

// Sends a form that ends on its own screen through the product's function.
function form_saved_once_test_send($post, $answer, &$runs)
{
	$_POST = $post;

	return pg_form_saved_once_answer('erp_invoice_mail', function () use ($answer, &$runs) {
		$runs++;

		return $answer;
	});
}

function test_form_saved_once_an_answer_lost_is_given_again()
{
	$before = array($_POST, $_SESSION ?? null);
	$_SESSION = array('software' => array());
	$runs = 0;
	$post = array('mail_to' => 'jane@example.com', 'token' => 'aa', 'saved_once_key' => str_repeat('ab', 16));
	$sent = array('success' => true, 'id' => 4);

	pg_assert_same($sent, form_saved_once_test_send($post, $sent, $runs), 'the first sending');
	pg_assert_same($sent, form_saved_once_test_send($post, array('success' => true, 'id' => 5), $runs), 'the same form is answered as before');
	pg_assert_same(1, $runs, 'and the work is done once');

	form_saved_once_test_send(array('mail_to' => 'joe@example.com') + $post, $sent, $runs);
	pg_assert_same(2, $runs, 'another address is another mail');
	form_saved_once_test_send(array('saved_once_key' => str_repeat('cd', 16)) + $post, $sent, $runs);
	pg_assert_same(3, $runs, 'the screen opened anew sends the same once more');
	unset($post['saved_once_key']);
	form_saved_once_test_send($post, $sent, $runs);
	form_saved_once_test_send($post, $sent, $runs);
	pg_assert_same(5, $runs, 'a form without a key is always done');

	list($_POST, $_SESSION) = $before;
}

function test_form_saved_once_a_refused_form_runs_again()
{
	$before = array($_POST, $_SESSION ?? null);
	$_SESSION = array('software' => array());
	$runs = 0;
	$post = array('mail_to' => 'jane@example.com', 'saved_once_key' => str_repeat('ab', 16));

	form_saved_once_test_send($post, array('success' => false, 'error' => 'No mail server'), $runs);
	$again = form_saved_once_test_send($post, array('success' => true), $runs);
	pg_assert_same(array(2, array('success' => true)), array($runs, $again), 'tried again after a refusal');

	list($_POST, $_SESSION) = $before;
}

// The work of each form stands inside the kept answer, and its form carries
// the key.
function form_saved_once_test_answered($file, $name, $work, $printed_in = '')
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$ask = strpos($source, "pg_form_saved_once_answer('" . $name . "'");

	pg_assert_true($ask !== false, $file . ' asks for the kept answer');
	pg_assert_same(1, preg_match('/function \(\) use \([^)]*\) \{.*?' . preg_quote($work, '/') . '\(.*?\n\s*\}\)/s', substr($source, (int) $ask)), $file . ' does the work inside it');
	$form = ($printed_in === '') ? $source : pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $printed_in);
	pg_assert_true((strpos($form, 'pg_form_saved_once_field()') !== false) || (strpos($form, 'name="saved_once_key"') !== false), $file . ' has the key in its form');
}

function test_form_saved_once_erp_mails_go_out_once()
{
	form_saved_once_test_answered('edit_erp_invoice.php', 'erp_invoice_mail', 'erp_mail_invoice_send');
	form_saved_once_test_answered('edit_erp_quote.php', 'erp_quote_mail', 'erp_quote_mail_send_linked');
	form_saved_once_test_answered('edit_erp_purchase_order.php', 'erp_purchase_order_mail', 'erp_purchase_order_mail_send');
	form_saved_once_test_answered('includes/erp/receipt_paper_screen.php', 'erp_receipt_mail', 'erp_receipt_mail_send');
	form_saved_once_test_answered('erp_reconciliation.php', 'erp_reconciliation', 'erp_reconciliation_send');
}

function test_form_saved_once_quick_account_is_opened_once()
{
	form_saved_once_test_answered('erp_account_quick.php', 'erp_account_quick', 'erp_account_quick_create', 'includes/erp/account_quick.php');
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_account_quick.js');
	$open = strpos($source, 'function open(trigger)');
	$key = strpos($source, 'form.elements.saved_once_key.value = newKey();');
	pg_assert_true(($open !== false) && ($key > $open) && ($key < strpos($source, 'pgUI.dialog.show(modal)')), 'each opened window has a key of its own');
}

function test_form_saved_once_a_stock_count_scan_counts_once()
{
	form_saved_once_test_answered('erp_stock_count.php', 'erp_stock_count_scan', 'erp_stock_count_scan');
}

function test_form_saved_once_a_stock_transfer_moves_once()
{
	form_saved_once_test_answered('view_stock_moves.php', 'stock_transfer', 'pg_stock_transfer');
}

function test_form_saved_once_a_visitor_notification_goes_out_once()
{
	form_saved_once_test_answered('messages_notifications.php', 'site_push', 'pg_site_push_message_send');

	// The script fills the browser's address in some time after the page is
	// drawn: news sent before and after that is the same news.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/messages_notifications.php');
	$drop = strpos($source, "unset(\$_POST['endpoint'])");
	pg_assert_true(($drop !== false) && ($drop < strpos($source, 'pg_form_saved_once_answer(')), 'the address of a test is no part of the news');
}

function test_form_saved_once_a_submission_reply_goes_out_once()
{
	form_saved_once_test_answered('edit_submitted_form.php', 'form_reply', 'pg_form_reply_send', 'includes/fn/form_reply.php');
}

function test_form_saved_once_store_credit_is_issued_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_staff.php');
	$ask = strpos($source, 'pg_form_saved_once_find(');
	$issue = strpos($source, "pg_credit_issue((int) \$user_id, \$input['amount']");
	$keep = strpos($source, 'pg_form_saved_once_keep(');

	pg_assert_true(($ask !== false) && ($ask < $issue) && ($issue < $keep), 'asked before the card is made, kept after');
	pg_assert_true(strpos($source, '. $keys . pg_form_saved_once_field()') !== false, 'the issue form carries the key');
}

function test_form_saved_once_a_file_chosen_anew_is_a_change()
{
	$one = tempnam(sys_get_temp_dir(), 'pg_once_');
	$two = tempnam(sys_get_temp_dir(), 'pg_once_');
	file_put_contents($one, 'first');
	file_put_contents($two, 'second');

	$files = function ($path) {
		return array(
			'5' => array('name' => 'a.pdf', 'tmp_name' => $path, 'error' => 0, 'size' => 1),
			'6' => array('name' => array('', 'b.pdf'), 'tmp_name' => array('', $path), 'error' => array(4, 0), 'size' => array(0, 1)),
		);
	};

	$sent = pg_form_saved_once_files($files($one));
	pg_assert_same(array('5.0', '6.1'), array_keys($sent), 'the files sent, by field');
	pg_assert_same(array(), pg_form_saved_once_files(array('5' => array('name' => '', 'tmp_name' => '', 'error' => 4, 'size' => 0))), 'an empty file field is no file');

	$post = array('title' => 'x', 'saved_once_key' => str_repeat('ab', 16));
	$kept = pg_form_saved_once_keep(array(), 'add_submitted_form', $post, '/x', 'f', $sent);

	pg_assert_true(pg_form_saved_once_find($kept, 'add_submitted_form', $post, $sent) !== null, 'the same files');
	pg_assert_true(pg_form_saved_once_find($kept, 'add_submitted_form', $post) !== null, 'Back emptied the file fields');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_submitted_form', $post, pg_form_saved_once_files($files($two))), 'another file');

	$kept = pg_form_saved_once_keep(array(), 'add_submitted_form', $post, '/x', 'f');
	pg_assert_same(null, pg_form_saved_once_find($kept, 'add_submitted_form', $post, $sent), 'a file added to a form saved without one');

	unlink($one);
	unlink($two);
}

function form_saved_once_test_comment($changes = array())
{
	return $changes + array('id' => 7, 'message' => 'Thanks', 'name' => 'Jane', 'created_user_id' => 0, 'rating' => 0, 'parent_id' => 0, 'kind' => 'comment', 'file' => '');
}

function test_form_saved_once_a_comment_sent_again_is_found()
{
	$sent = array('message' => 'Thanks', 'name' => 'Jane', 'user_id' => 0, 'rating' => 0, 'parent_id' => 0, 'question' => false, 'file' => '');
	$rows = array(form_saved_once_test_comment(array('id' => 5, 'message' => 'Other')), form_saved_once_test_comment());

	pg_assert_same(7, pg_comment_sent_already_id($rows, $sent), 'the same text of the same sender');
	pg_assert_same(0, pg_comment_sent_already_id(array(), $sent), 'nothing sent yet in this thread');
	pg_assert_same(0, pg_comment_sent_already_id($rows, array('message' => 'thanks') + $sent), 'another text');
	pg_assert_same(0, pg_comment_sent_already_id($rows, array('name' => 'Joe') + $sent), 'another name');
	pg_assert_same(0, pg_comment_sent_already_id($rows, array('user_id' => 3) + $sent), 'signed in meanwhile');
	pg_assert_same(0, pg_comment_sent_already_id($rows, array('rating' => 4) + $sent), 'other stars');
	pg_assert_same(0, pg_comment_sent_already_id($rows, array('question' => true) + $sent), 'a question beside a review');
	pg_assert_same(7, pg_comment_sent_already_id(array(form_saved_once_test_comment(array('name' => 'Anonymous'))), array('name' => '') + $sent), 'no name given');
	pg_assert_same(7, pg_comment_sent_already_id(array(form_saved_once_test_comment(array('name' => 'jane.doe', 'created_user_id' => 3))), array('user_id' => 3, 'name' => '') + $sent), 'an account is one sender whatever the name');
}

function test_form_saved_once_a_reply_and_a_file_sent_again()
{
	$sent = array('message' => 'Thanks', 'name' => 'Jane', 'user_id' => 0, 'rating' => 0, 'parent_id' => 4, 'question' => false, 'file' => '');
	$reply = form_saved_once_test_comment(array('parent_id' => 4));

	pg_assert_same(7, pg_comment_sent_already_id(array($reply), $sent), 'the same reply');
	pg_assert_same(0, pg_comment_sent_already_id(array($reply), array('parent_id' => 9) + $sent), 'the same words to another comment');
	pg_assert_same(7, pg_comment_sent_already_id(array(array('kind' => 'answer') + $reply), array('question' => true) + $sent), 'an answer from the questions form');

	$photo = array(form_saved_once_test_comment(array('parent_id' => 4, 'file' => 'aa')));
	pg_assert_same(7, pg_comment_sent_already_id($photo, array('file' => 'aa') + $sent), 'the same file');
	pg_assert_same(7, pg_comment_sent_already_id($photo, $sent), 'Back emptied the file field');
	pg_assert_same(0, pg_comment_sent_already_id($photo, array('file' => 'bb') + $sent), 'another file');
	pg_assert_same(0, pg_comment_sent_already_id(array($reply), array('file' => 'aa') + $sent), 'the file forgotten the first time');
}

function test_form_saved_once_add_comment_asks_before_it_writes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_comment.php');
	$ask = strpos($source, 'pg_comment_sent_already(');

	pg_assert_true($ask !== false, 'asks');
	pg_assert_true($ask > strpos($source, 'validate_token_field()'), 'after the form token');

	foreach (array('validate_captcha_answer(', 'pg_review_eligibility(', 'pg_photo_copy_new(', '"INSERT INTO comments (', 'email(array(') as $step) {
		pg_assert_true($ask < strpos($source, $step), 'before ' . $step);
	}
}
