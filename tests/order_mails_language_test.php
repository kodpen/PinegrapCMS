<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cancellation e-mail and the e-mails about a return are written in the
 * language the customer ordered in, not in that of the request that sends
 * them (pg_order_mail_lang()).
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
 * Whether $inside stands after $around in a function's source.
 *
 * @param string $function
 * @param string $around
 * @param string $inside
 * @param string $message
 * @return void
 */
function order_mails_language_test_inside($function, $around, $inside, $message)
{
	$source = pg_test_function_source($function);
	$start = strpos($source, $around);
	$at = strpos($source, $inside);

	pg_assert_true(($start !== false) && ($at !== false) && ($start < $at), $message);
}

// A cancelled order's e-mail is sent by staff; the order's row names the
// customer's language, which the caller does not hand over.
function test_order_mails_language_order_cancellation()
{
	$function = '_send_order_cancellation_email';
	$holder = '$mail = pg_order_mail_lang($language, function () use (';

	pg_assert_contains("db_value(\"SELECT legal_acceptance FROM orders WHERE id = '\" . \$order_id . \"'\")", pg_test_function_source($function), 'the kept language is read');

	foreach (array('$amount_str = ', '$subject = lang(', '$parts_rows = ', "lang('Cancellation reason')", "lang('Order Cancelled')") as $inside) {
		order_mails_language_test_inside($function, $holder, $inside, $inside);
	}

	order_mails_language_test_inside($function, "return array('subject' => \$subject, 'body' => \$body);\n    });", 'return email(', 'sent after the request has its language back');
}

// The four e-mails about a return: words, reason, amount and product names.
function test_order_mails_language_return_mails()
{
	$holder = '$mail = pg_order_mail_lang($context[\'language\'], function () use (';
	$mails = array(
		'pg_return_send_decision_mail' => array("'Your return request for order #{var:1} was approved'", 'pg_return_decision_mail_body(', 'pg_return_mail_lines(', 'pg_return_carrier_label('),
		'pg_return_send_label_mail'    => array("'The return code for order #{var:1}'", 'pg_return_label_mail_body(', 'pg_return_carrier_label('),
		'pg_return_send_refund_mail'   => array("'Your refund for order #{var:1}'", 'pg_return_refund_mail_body(', 'pg_return_mail_lines(', 'pg_return_money_text($amount'),
	);

	foreach ($mails as $function => $texts) {
		foreach ($texts as $inside) {
			order_mails_language_test_inside($function, $holder, $inside, $function . ': ' . $inside);
		}

		order_mails_language_test_inside($function, "\n    });", 'email(array(', $function . ': sent after the request has its language back');
	}

	foreach (array('pg_return_reasons()', "'We received your return request for order #{var:1}'", 'pg_return_request_mail_body(', 'pg_return_mail_lines(') as $inside) {
		order_mails_language_test_inside('pg_return_send_request_mail', '$build = function () use (', $inside, 'the request: ' . $inside);
	}

	$request = pg_test_function_source('pg_return_send_request_mail');
	pg_assert_contains("\$return['source'] === 'customer')\n        ? pg_site_lang(\$build, true)\n        : pg_order_mail_lang(\$context['language'], \$build);", $request, 'the customer\'s own page, else the order\'s language');
	pg_assert_contains("(pg_schema_has('orders', 'legal_acceptance') ? ', legal_acceptance' : '')", pg_test_function_source('pg_return_mail_context'), 'the kept language is read');
}

// A name with no translation stays as the shop wrote it, the rest untouched.
function test_order_mails_language_return_mail_lines()
{
	$lines = array(array('name' => 'Blaue Tasse', 'quantity' => 2));

	pg_assert_same($lines, pg_return_mail_lines($lines));
	pg_assert_same(array(), pg_return_mail_lines(array()));
}
