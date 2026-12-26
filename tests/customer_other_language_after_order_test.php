<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a customer who ordered in another of the site's languages is sent
 * after the order: the order keeps that language however it was paid, and
 * the messages about it speak it whoever sends them.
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

/**
 * Whether the parts stand in a function's source in the given order.
 *
 * @param string   $function
 * @param string[] $parts
 * @param string   $message
 * @return void
 */
function customer_other_language_test_order($function, array $parts, $message)
{
	$source = pg_test_function_source($function);
	$from = 0;

	foreach ($parts as $part) {
		$at = strpos($source, $part, $from);
		pg_assert_true($at !== false, $message . ': ' . $part);
		$from = (int) $at + strlen($part);
	}
}

// An order that never went to a payment service (a bank transfer, a card
// charged at once, nothing to pay) kept no language.
function test_customer_other_language_order_keeps_it()
{
	$json = pg_order_legal_acceptance_in_language(null, array('preinfo', 'contract'), 1800000000, 'de');

	pg_assert_same(
		array('types' => array('preinfo', 'contract'), 'ip' => '', 'user_agent' => '', 'at' => 1800000000, 'pg_lang' => 'de'),
		json_decode($json, true));
	pg_assert_same('de', pg_order_legal_acceptance_read($json, '', 0, array('de', 'en'))['language']);

	$json = pg_order_legal_acceptance_in_language(null, array(), 1800000000, 'de');
	$read = pg_order_legal_acceptance_read($json, '', 0, array('de'));
	pg_assert_same('de', $read['language'], 'a store without documents');
	pg_assert_false($read['shown'], 'no document was shown');

	$json = pg_order_legal_acceptance_in_language(null, array('preinfo', 'contract'), 1800000000, '');
	pg_assert_same('', pg_order_legal_acceptance_read($json, '', 0, array('de'))['language'], 'the site\'s own language is named by none');
	pg_assert_same(array('preinfo', 'contract'), json_decode($json, true)['types'], 'and the accepted documents are kept');
}

// A first try at a payment service in one language, the order completed in
// another: only the language of the row moves.
function test_customer_other_language_order_changed_it()
{
	$first = '{"types":["preinfo","contract","kvkk"],"ip":"192.0.2.1","user_agent":"Browser","at":5,"pg_lang":"en","sealed":{"base":"TRY","rate":"1.5"}}';

	$expected = json_decode($first, true);
	$expected['pg_lang'] = 'de';
	pg_assert_same($expected, json_decode(pg_order_legal_acceptance_in_language($first, array('preinfo'), 9, 'de'), true));

	$expected['pg_lang'] = '';
	pg_assert_same($expected, json_decode(pg_order_legal_acceptance_in_language($first, array('preinfo'), 9, ''), true));

	pg_assert_same(null, pg_order_legal_acceptance_in_language($first, array('preinfo'), 9, 'en'));
}

// Written before anything is sent, and only by the visitor's own request.
function test_customer_other_language_order_keeps_it_first()
{
	customer_other_language_test_order('pg_order_complete', array('pg_legal_documents_store(', 'pg_order_complete_keep_language($order_id, $documents, $context);', 'pg_sms_order_received(', 'pg_order_complete_receipt('), 'the order of the steps');
	pg_assert_contains("!empty(\$context['renewal']) || isset(\$context['legal_acceptance'])", pg_test_function_source('pg_order_complete_keep_language'));
}

// The order's text and WhatsApp messages were written in the language of
// whoever pressed the button, or of the job.
function test_customer_other_language_order_texts()
{
	customer_other_language_test_order('pg_sms_message_order', array(', legal_acceptance"', 'pg_order_mail_lang($language, function () use (', 'pg_sms_order_fields(', 'pg_sms_order_shipped_fields('), 'the fields');
	customer_other_language_test_order('pg_sms_order_message_queue', array("pg_order_mail_lang(\$order['language'], function () use (", 'pg_sms_message_queue('), 'the built-in text');

	foreach (array('received', 'shipped', 'delivered') as $event) {
		pg_assert_contains("pg_sms_order_message_queue('order_" . $event . "', \$order, ", pg_test_function_source('pg_sms_order_' . $event));
	}

	foreach (array('pg_sms_order_shipped', 'pg_whatsapp_order_shipped') as $function) {
		pg_assert_contains('pg_sms_message_order($order_id, $ship_to_id, $numbers)', pg_test_function_source($function), $function);
	}
}

// An order completed by the payment service's message has no page language:
// the tickets, the gift cards, the product's page and the reward went out in
// the site's own.
function test_customer_other_language_completion_mails()
{
	customer_other_language_test_order('pg_order_complete', array(
		'pg_order_complete_receipt(',
		'pg_tr_in_language($customer_language, function () use (', 'pg_order_complete_lines(', 'pg_event_tickets_order_mail(',
		'pg_tr_in_language($customer_language, function () use (', 'pg_order_complete_rewards(',
	), 'inside the language of the order');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

	foreach (array("\$line['gift_card_email_page_id']", "\$custom_form_page['submitter_email_page_id']", 'ECOMMERCE_REWARD_PROGRAM_EMAIL_PAGE_ID', "\$page_id, ''") as $page) {
		pg_assert_same(1, preg_match('/pg_tr_email\((?:pg_mail_decode_merge_fields\()?get_page_content\(' . preg_quote($page, '/') . '/', $source), $page . ': the page is translated');
	}

	pg_assert_contains("pg_order_line_fill(pg_tr_text(\$subject, 'text', 'seo'), \$variable_fields", $source, 'the subject before the customer\'s values');
}

// A form's e-mail to the administrator took the sender's language: only its
// page was held in the panel's, not the subject, the fields or the dates.
function test_customer_other_language_form_mail_to_staff()
{
	foreach (array('form_mails.php', 'order_completion.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		$start = strpos($source, "// The administrator's e-mail in the site's own language");
		pg_assert_true($start !== false, $file);
		$held = substr($source, (int) $start, (int) strpos($source, '});', (int) $start) - (int) $start);

		pg_assert_contains('pg_staff_lang(function () use (', $held, $file);
		pg_assert_contains("if (\$administrator_email_format == 'plain_text') {", $held, $file . ': the plain text');
		pg_assert_contains("administrator_email_page_id", $held, $file . ': the page');
	}
}

// The invoice of an order came to its customer in the language of the member
// of staff who issued it.
function test_customer_other_language_invoice_mail()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/mail.php');

	$said = function () {
		return 'said';
	};

	pg_assert_same('said', erp_mail_invoice_lang(array('order_id' => 0), $said), 'an invoice without an order');
	pg_assert_contains('pg_order_mail_lang($invoice, $build)', pg_test_function_source('erp_mail_invoice_lang'));
	pg_assert_contains('LEFT JOIN orders o ON o.id = i.order_id', pg_test_function_source('erp_mail_invoice'));
	customer_other_language_test_order('erp_mail_invoice_defaults', array('erp_mail_invoice_lang(', 'erp_mail_invoice_kind(', 'erp_mail_default_message('), 'the subject and the text');
	customer_other_language_test_order('erp_mail_invoice_send', array('erp_mail_invoice_attachments(', 'erp_mail_invoice_lang(', 'erp_mail_invoice_html(', 'email(array('), 'the document outside, the figures inside');
}

// A subscription the payment service ended is told by the job, which has no
// page language.
function test_customer_other_language_subscription_ended()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');
	$start = (int) strpos($source, 'pg_order_mail_lang($language, function ()');
	pg_assert_true($start > 0, 'held');
	$rest = substr($source, $start);

	pg_assert_contains("pg_tr_email(get_page_content(\$recurring_profile['recurring_profile_disabled_email_page_id']", $rest);
	pg_assert_contains("'subject' => \$subject,", $rest);
	pg_assert_contains('SELECT legal_acceptance FROM orders WHERE id = ', $source, 'read from the order');
}

// "Password Reset" sent from Site Users: a customer reads the site's
// language, an account that reaches the panel the panel's.
function test_customer_other_language_password_reset()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reset_password.php');

	pg_assert_contains('list($subject, $body) = $panel ? pg_staff_lang($build) : pg_site_lang($build);', $source);
	pg_assert_same(1, substr_count($source, "lang('Password Reset')"));
	pg_assert_true(strpos($source, "lang('Password Reset')") < strpos($source, '? pg_staff_lang($build)'), 'worded inside the builder');
}
