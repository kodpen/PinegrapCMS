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
require_once(__DIR__ . '/helpers/php_run.php');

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

	foreach (array('$amount_str = ', '$subject = lang(', '$parts_rows = ', '$reason_text = pg_order_cancel_reason_text($reason);', "lang('Cancellation reason')", "lang('Order Cancelled')") as $inside) {
		order_mails_language_test_inside($function, $holder, $inside, $inside);
	}

	order_mails_language_test_inside($function, "return array('subject' => \$subject, 'body' => \$body);\n    });", 'return email(', 'sent after the request has its language back');
}

// A reason of the software's own is worded in the language held, a typed one
// is never touched, not even when it is a function's name.
function test_order_mails_language_cancellation_reason_text()
{
	$own = function () {
		return trim(lang('The full amount was refunded.') . ' ' . 'Bitte entschuldigen Sie.');
	};
	$read = function ($language, $reason) {
		return pg_tr_hold_language($language, function () use ($reason) {
			return pg_order_cancel_reason_text($reason);
		});
	};

	pg_assert_same('Der gesamte Betrag wurde erstattet. Bitte entschuldigen Sie.', $read('de', $own), 'the buyer\'s e-mail');
	pg_assert_same('Tutarın tamamı iade edildi. Bitte entschuldigen Sie.', $read('tr', $own), 'the order\'s record');
	pg_assert_same('Tutarın tamamı iade edildi.', $read('de', ' Tutarın tamamı iade edildi. '), 'a typed text');
	pg_assert_same('phpversion', $read('de', 'phpversion'), 'a typed word is not run');
	pg_assert_same('', $read('de', ''));
	pg_assert_same(500, mb_strlen($read('de', function () {
		return str_repeat('ü', 600);
	})), 'as long as the column');
}

// The record takes the panel's words, and every caller with a sentence of its
// own hands over its builder, not the finished text.
function test_order_mails_language_cancellation_reason_callers()
{
	$cancel = pg_test_function_source('process_order_cancellation_locked');

	pg_assert_contains("\$reason = pg_staff_lang(function () use (\$mail_reason) {\n        return pg_order_cancel_reason_text(\$mail_reason);", $cancel, 'the panel\'s language');
	pg_assert_contains('_send_order_cancellation_email($order, $mail_reason, $refund_status_outcome, $payment_by_hand)', $cancel, 'the e-mail words it itself');

	$callers = array(
		'includes/fn/order_refund.php' => "/function \(\) use \(\\\$mail\) \{\s+return trim\(lang\('The full amount was refunded\.'\)/",
		'job.php' => "/\\\$cancel_reason = function \(\) use \(\\\$cancel_days\) \{\s+return lang\(array\('string' => 'Cancelled automatically: bank transfer/",
		'includes/api/resources/orders.php' => "/: function \(\) use \(\\\$app\) \{\s+return lang\(array\('string' => 'Cancelled through the API by/",
		'includes/workspace/changes.php' => "/\\\$reason = function \(\) \{\s+return ws_change_sentence\('Cancelled in the Workspace, on/",
	);

	foreach ($callers as $file => $pattern) {
		pg_assert_same(1, preg_match($pattern, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}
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

// The marks of a figure follow the language held at the moment and go back
// with it: neither the mail nor the screen after it borrows the other's.
function test_order_mails_language_number_marks()
{
	$money = function () {
		return pg_money_text(1234.5, '$');
	};
	$typed = function () {
		return pg_parse_amount('12.500');
	};

	pg_assert_same('$1.234,50', pg_tr_hold_language('tr', $money), 'Turkish first');
	pg_assert_same('$1,234.50', pg_tr_hold_language('en', $money), 'then English');
	pg_assert_same('$1.234,50', pg_tr_hold_language('tr', $money), 'Turkish again');

	$seen = pg_tr_hold_language('tr', function () use ($money, $typed) {
		return array($typed(), pg_tr_hold_language('en', $typed), $money(), $typed());
	});

	pg_assert_same(12500.0, $seen[0], 'typed before the mail');
	pg_assert_same(12.5, $seen[1], 'read in English');
	pg_assert_same('$1.234,50', $seen[2], 'the screen\'s figure after the mail');
	pg_assert_same(12500.0, $seen[3], 'typed after the mail');
}

// A Turkish panel's request that writes an English mail, in a process of its
// own, so that the first figure of the request is the one the test says.
function order_mails_language_test_request($mail_first)
{
	return pg_test_php_run('$mail_first = ' . var_export($mail_first, true) . ";\n" . <<<'PHP'
define('SOFTWARE_LANGUAGE', 'tr');
require_once($pg_dir . '/functions.php');

$panel = function () {
	return array(
		'figure' => pg_money_text(1234.5, '$'),
		'typed'  => pg_parse_amount('12.500'),
		'mask'   => pg_money_mask_attributes()['data-inputmask-radixPoint'] . pg_money_mask_attributes()['data-inputmask-groupSeparator'],
		'json'   => json_decode(pg_money_format_json(), true)['decimal'] . json_decode(pg_money_format_json(), true)['thousands'],
	);
};

$before = $mail_first ? null : $panel();
$mail = pg_tr_hold_language('en', function () {
	return pg_money_text(1234.5, '$');
});

echo json_encode(array('before' => $before, 'mail' => $mail, 'after' => $panel()));
PHP
	);
}

// Whichever figure comes first, the mail has its marks and the panel its own.
function test_order_mails_language_number_marks_both_orders()
{
	$panel = array('figure' => '$1.234,50', 'typed' => 12500, 'mask' => ',.', 'json' => ',.');

	foreach (array('the panel first' => false, 'the mail first' => true) as $order => $mail_first) {
		$seen = order_mails_language_test_request($mail_first);

		if ($seen === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array('before' => $mail_first ? null : $panel, 'mail' => '$1,234.50', 'after' => $panel), $seen, $order);
	}
}
