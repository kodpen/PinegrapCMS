<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who tells the customer and the staff that a cancelled order's
 * payment goes back by hand (includes/fn/ecommerce.php): the cancellation
 * itself, by what its payment step found, and nobody by a rule of their own.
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
 * The cancellation e-mail's body, built in a run of its own whose database
 * and mail functions are stand-ins.
 *
 * @param string $refund_status
 * @param bool   $payment_by_hand
 * @param array  $parts           pg_order_cancel_parts() keys that differ from 0
 * @return string
 */
function _ocbh_mail($refund_status, $payment_by_hand, array $parts)
{
	$parts += array('payment' => 0, 'refunded' => 0, 'gift_card' => 0, 'store_credit' => 0, 'cards' => 0, 'closed' => 0, 'provider' => 0);
	$dir = sys_get_temp_dir() . '/pgocbh' . getmypid();
	@mkdir($dir . '/includes/fn', 0777, true);
	file_put_contents($dir . '/includes/fn/order_mail_address.php', '');
	file_put_contents($dir . '/includes/fn/order_cancel_parts.php', '');
	$file = $dir . '/run.php';
	file_put_contents($file, "<?php\ndefine('PG_FUNCTIONS_DIR', " . var_export($dir, true) . ");\ndefine('EMAIL_ADDRESS', 'shop@example.test');\n"
		. "function pg_order_mail_address() { return 'ada@example.test'; }\nfunction pg_person_name() { return 'Ada'; }\nfunction pg_schema_has() { return false; }\n"
		. "function lang(\$text) { return is_array(\$text) ? \$text['string'] : \$text; }\nfunction h(\$text) { return htmlspecialchars((string) \$text, ENT_QUOTES); }\n"
		. "function pg_order_money(\$order, \$cents) { return (string) \$cents; }\nfunction pg_order_mail_lang(\$language, \$build) { return \$build(); }\n"
		. "function pg_order_cancel_reason_text(\$reason) { return (string) \$reason; }\nfunction pg_order_cancel_parts_of() { return " . var_export($parts, true) . "; }\n"
		. "function email(\$mail) { echo \$mail['body']; return true; }\n"
		. pg_test_function_source('pg_order_cancel_cards_text')
		. "\n" . pg_test_function_source('pg_order_cancel_parts_mail_html')
		. "\n" . pg_test_function_source('_send_order_cancellation_email')
		. "\n_send_order_cancellation_email(array('id' => 5, 'order_number' => '1001', 'total' => 5000), '', " . var_export($refund_status, true) . ', ' . var_export($payment_by_hand, true) . ');');
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	unlink($dir . '/includes/fn/order_mail_address.php');
	unlink($dir . '/includes/fn/order_cancel_parts.php');
	rmdir($dir . '/includes/fn');
	rmdir($dir . '/includes');
	rmdir($dir);
	$body = implode("\n", $out);
	pg_assert_contains('Your order #{var:1} has been cancelled.', $body, 'the mail was built');

	return $body;
}

function test_order_cancel_mail_speaks_of_the_payment_by_what_the_cancel_found()
{
	$payment = 'Payment refunds are processed manually.';
	$cards = 'What was paid by gift card or store credit is returned separately, by hand.';

	foreach (array(
		'a transfer that never arrived'                                 => array(false, false, '', false, array()),
		'the same beside a gift card'                                   => array(false, true, 'manual_required', false, array('gift_card' => 2000, 'cards' => 2000)),
		'card money alone'                                              => array(false, true, 'manual_required', false, array('store_credit' => 7000, 'cards' => 7000)),
		'a payment staff give back'                                     => array(true, false, 'manual_required', true, array('payment' => 5000)),
		'a pending payment whose void was refused'                      => array(true, false, 'manual_required', true, array()),
		'a pending payment whose void was refused, beside a gift card'  => array(true, true, 'manual_required', true, array('gift_card' => 2000, 'cards' => 2000)),
		'a payment the service gave back, beside a gift card'           => array(false, true, 'refunded', false, array('payment' => 5000, 'gift_card' => 2000, 'cards' => 2000)),
	) as $case => $c) {
		$body = _ocbh_mail($c[2], $c[3], $c[4]);
		pg_assert_same($c[0], strpos($body, $payment) !== false, $case . ': the payment');
		pg_assert_same($c[1], strpos($body, $cards) !== false, $case . ': the card money');
		pg_assert_same($c[2] === 'refunded', strpos($body, 'Your payment has been refunded') !== false, $case . ': already back');
	}
}

// The cancellation keeps what its payment step found before the card money
// sets the same refund status, and hands it to everybody who speaks of it.
function test_order_cancel_payment_by_hand_is_kept_and_handed_on()
{
	$cancel = pg_test_function_source('process_order_cancellation_locked');
	$kept = strpos($cancel, "\$payment_by_hand = (\$refund_status_outcome === 'manual_required');");
	pg_assert_true($kept !== false, 'kept');
	pg_assert_true(strpos($cancel, "elseif (\$payment_plan['action'] === 'manual')") < $kept, 'after the payment step');
	pg_assert_true($kept < strpos($cancel, 'pg_order_gift_card_refund_line('), 'before the card money');
	pg_assert_contains("'payment_by_hand' => \$payment_by_hand,", $cancel, 'returned');

	foreach (array('cancel_order.php' => '$result', 'view_order.php' => '$response', 'edit_orders.php' => '$res') as $file => $answer) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("!empty(" . $answer . "['payment_by_hand'])", $source, $file);
	}
}
