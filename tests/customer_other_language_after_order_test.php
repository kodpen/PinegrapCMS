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

	pg_assert_same(null, pg_order_legal_acceptance_in_language(null, array('preinfo', 'contract'), 1800000000, ''), 'the site\'s own language writes nothing');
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
