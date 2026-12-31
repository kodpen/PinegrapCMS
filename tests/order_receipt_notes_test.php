<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an order's receipt adds to its lines
 * (includes/fn/order_receipt_notes.php): the member number and where the
 * membership is opened, and the sentence for a subscription no card was
 * saved for, with what the store is told about it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');

function order_receipt_notes_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The label of the member number, a setting init.php defines.
function order_receipt_notes_test_label()
{
	if (!defined('MEMBER_ID_LABEL')) {
		define('MEMBER_ID_LABEL', 'Member ID');
	}
}

function order_receipt_notes_test_line($id, $days, $quantity = '1')
{
	return array('order_item_id' => (string) $id, 'membership_renewal' => (string) $days, 'quantity' => $quantity);
}

function order_receipt_notes_test_member(array $changes = array())
{
	return $changes + array('completed' => true, 'waits' => false, 'number' => 'ABC123', 'number_shown' => true, 'account' => false, 'url' => 'https://shop.example/members');
}

// Nothing charged and no card kept, on a driver whose renewals the store charges.
function test_order_receipt_subscription_without_a_card_will_not_renew()
{
	$sold = array('recurring' => '1', 'price' => '1000', 'quantity' => 1);

	pg_assert_same(true, pg_order_receipt_will_not_renew(array($sold), 'store', false, false));
	pg_assert_same(false, pg_order_receipt_will_not_renew(array($sold), 'store', true, false), 'a card was saved');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array($sold), 'store', false, true), 'the payment kept the card');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array($sold), '', false, false), 'a legacy gateway or an offline payment');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array($sold), 'psp', false, false), 'the service charges the renewals');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array(array('quantity' => 0) + $sold), 'store', false, false), 'returned in full');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array(array('price' => '0') + $sold), 'store', false, false), 'nothing to charge later');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array(array('recurring' => '0') + $sold), 'store', false, false), 'no subscription');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array(), 'store', false, false));

	// A card gateway on which nothing runs renewals.
	pg_assert_same(true, pg_order_receipt_will_not_renew(array($sold), '', false, false, true));
	pg_assert_same(false, pg_order_receipt_will_not_renew(array($sold), '', true, false, true), 'a subscription or a profile was made all the same');
	pg_assert_same(true, pg_order_receipt_will_not_renew(array($sold), '', false, true, true), 'something was charged, and nothing charges the next payments');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array($sold), '', true, true, true), 'charged, and a subscription was made');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array($sold), '', false, true, false), 'charged by a gateway that makes a profile, or by nobody known');
	pg_assert_same(false, pg_order_receipt_will_not_renew(array(array('recurring' => '0') + $sold), '', false, false, true), 'no subscription');
}

function test_order_receipt_gateways_on_which_nothing_renews()
{
	$card = 'Credit/Debit Card';

	pg_assert_same(true, pg_order_receipt_gateway_renews_nothing($card, 'Stripe', '', ''), 'Stripe (classic) makes no profile');
	pg_assert_same(true, pg_order_receipt_gateway_renews_nothing($card, 'Iyzipay', 'iyzico', ''), 'iyzico with stored-card renewals off');
	pg_assert_same(false, pg_order_receipt_gateway_renews_nothing($card, 'Iyzipay', 'iyzico', 'store'), 'the store charges the renewals');
	pg_assert_same(false, pg_order_receipt_gateway_renews_nothing($card, 'Stripe PaymentIntents', 'stripe', 'psp'), 'the service does');
	pg_assert_same(false, pg_order_receipt_gateway_renews_nothing($card, '', '', ''), 'no gateway: the store charges the card by hand');
	pg_assert_same(false, pg_order_receipt_gateway_renews_nothing('Offline Payment', 'Stripe', '', ''), 'collected each time');

	foreach (array('Authorize.Net', 'ClearCommerce', 'First Data Global Gateway', 'PayPal Payflow Pro', 'PayPal Payments Pro', 'Sage') as $gateway) {
		pg_assert_same(false, pg_order_receipt_gateway_renews_nothing($card, $gateway, '', ''), $gateway . ' keeps a profile of its own');
	}

	// The checkout has recurring code for each of those and none for Stripe (classic).
	$submit = order_receipt_notes_test_source('submit_order.php');
	$recurring = substr($submit, (int) strpos($submit, '$recurring_gateway = '));
	pg_assert_contains("case 'Sage':", $recurring);
	pg_assert_same(false, strpos($recurring, "case 'Stripe':"));
}

// The service that charged the order is asked, never the one the shop has now.
function test_order_receipt_charge_nothing_renews()
{
	$card = array('payment_method' => 'Credit/Debit Card', 'transaction_id' => '', 'payment_driver' => '');
	$classic = array('transaction_id' => 'ch_3Kx') + $card;
	$iyzico = array('transaction_id' => '12345', 'payment_driver' => 'iyzico') + $card;
	$stripe = array('transaction_id' => 'pi_3Kx', 'payment_driver' => 'stripe') + $card;

	foreach (array('', 'store') as $mode) {
		foreach (array(true, false) as $placing) {
			pg_assert_same(true, pg_order_receipt_charge_renews_nothing($classic, $mode, $placing), 'Stripe (classic), whatever is chosen today');
			pg_assert_same(false, pg_order_receipt_charge_renews_nothing(array('transaction_id' => '40012345678') + $card, $mode, $placing), 'an older gateway or an order from before the column');
			pg_assert_same(false, pg_order_receipt_charge_renews_nothing(array('payment_method' => 'Offline Payment') + $card, $mode, $placing), 'a bank transfer');
			pg_assert_same(false, pg_order_receipt_charge_renews_nothing(array('payment_method' => '') + $card, $mode, $placing), 'a counter sale');
		}
	}

	pg_assert_same(true, pg_order_receipt_charge_renews_nothing($iyzico, '', true), 'stored-card renewals off at the sale');
	pg_assert_same(false, pg_order_receipt_charge_renews_nothing($iyzico, 'store', true), 'its subscription is made after the e-mail is drawn');
	pg_assert_same(false, pg_order_receipt_charge_renews_nothing($stripe, 'store', true));
	pg_assert_same(true, pg_order_receipt_charge_renews_nothing($iyzico, 'store', false), 'switched on since: the order has no subscription all the same');
	pg_assert_same(true, pg_order_receipt_charge_renews_nothing($stripe, 'store', false));
	pg_assert_same(false, pg_order_receipt_charge_renews_nothing($stripe, 'psp', false), 'the service charges the renewals');
}

// Only a line that still has a payment to come can miss a renewal.
function test_order_receipt_lines_with_a_payment_to_come()
{
	$day = mktime(12, 0, 0, 12, 24, 2026);
	$line = array('recurring' => '1', 'price' => '1000', 'quantity' => 1, 'recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => '0', 'recurring_start_date' => '2026-12-24');
	$left = function (array $changes, $charged = true) use ($line, $day) {
		return count(pg_order_receipt_lines_to_renew(array($changes + $line), $day, $charged));
	};

	pg_assert_same(1, $left(array()), 'until cancelled');
	pg_assert_same(1, $left(array('recurring_number_of_payments' => '2')));
	pg_assert_same(0, $left(array('recurring_number_of_payments' => '1')), 'one payment only: the order was it');
	pg_assert_same(0, $left(array('recurring_number_of_payments' => '1'), false), 'the same when it came to nothing');
	pg_assert_same(1, $left(array('recurring_number_of_payments' => '1', 'recurring_start_date' => '2027-01-24')), 'its one payment is still to come');
	pg_assert_same(0, $left(array('recurring_profile_id' => 'I-1')), 'a profile was made');
	pg_assert_same(0, $left(array('subscription_id' => '4')), 'the store renews it');
	pg_assert_same(0, $left(array('recurring_payment_period' => '')), 'sold before the product became a subscription');
}

function test_order_receipt_member_line_only_under_a_membership()
{
	$lines = array(order_receipt_notes_test_line(4, 0), order_receipt_notes_test_line(5, 365), order_receipt_notes_test_line(6, 30, 0));
	$page = array('number' => 'ABC123', 'where' => 'page', 'url' => 'https://shop.example/members');

	pg_assert_same(array(5 => $page), pg_order_receipt_member_lines($lines, order_receipt_notes_test_member()));
	pg_assert_same(array(5 => array('number' => 'ABC123', 'where' => '', 'url' => '')), pg_order_receipt_member_lines($lines, order_receipt_notes_test_member(array('url' => ''))), 'no page: only the number');
	pg_assert_same(array(5 => array('number' => 'ABC123', 'where' => 'account', 'url' => '')), pg_order_receipt_member_lines($lines, order_receipt_notes_test_member(array('account' => true))));
	pg_assert_same(array(5 => array('number' => '', 'where' => 'account', 'url' => '')), pg_order_receipt_member_lines($lines, order_receipt_notes_test_member(array('account' => true, 'number_shown' => false))));

	foreach (array(array('completed' => false), array('waits' => true), array('number' => ''), array('number_shown' => false)) as $none) {
		pg_assert_same(array(), pg_order_receipt_member_lines($lines, order_receipt_notes_test_member($none)), key($none));
	}
}

// An order's page is read long after its membership ran out.
function test_order_receipt_member_line_of_an_ended_membership()
{
	order_receipt_notes_test_label();

	$lines = array(order_receipt_notes_test_line(5, 365));
	$sentence = lang(array('string' => 'Your membership ended on {var:1}.', 'vars' => array(prepare_form_data_for_output('2026-12-01', 'date', false))));

	foreach (array('its account' => array('account' => true), 'the page to open it on' => array('account' => false)) as $what => $member) {
		$notes = array('members' => pg_order_receipt_member_lines($lines, order_receipt_notes_test_member($member + array('ended' => '2026-12-01'))));

		pg_assert_same('  ' . MEMBER_ID_LABEL . ': ABC123 - ' . $sentence . "\n", pg_order_receipt_member_text($notes, 5), $what);
		pg_assert_same('<div class="pg-order-receipt-member">' . h(MEMBER_ID_LABEL) . ': <strong>ABC123</strong> · ' . h($sentence) . '</div>', pg_order_receipt_member_html($notes, 5), $what);
	}

	pg_assert_same(array(), pg_order_receipt_member_lines($lines, order_receipt_notes_test_member(array('number_shown' => false, 'ended' => '2026-12-01'))), 'a reader the number is kept from is told nothing');
}

function order_receipt_notes_test_reader(array $changes)
{
	return $changes + array('audience' => 'screen', 'user_id' => 7, 'viewer_id' => 0, 'opened_id' => 0, 'sent_to' => 'ada@example.com', 'account_email' => 'ada@example.com', 'number' => 'M1', 'reference_code' => 'R1');
}

function test_order_receipt_member_number_on_the_page()
{
	pg_assert_same(true, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('viewer_id' => 7))), 'signed in to the account');
	pg_assert_same(true, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('opened_id' => 7))), 'the account this order opened');
	pg_assert_same(false, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array())), 'not signed in');
	pg_assert_same(false, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('viewer_id' => 8, 'opened_id' => 9))), 'another account');
	pg_assert_same(false, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('number' => 'R1'))), 'an account that was there before gets its first number');
}

function test_order_receipt_member_number_in_the_email()
{
	pg_assert_same(true, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('audience' => 'customer', 'sent_to' => ' Ada@Example.com'))));
	pg_assert_same(true, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('audience' => 'store'))));
	pg_assert_same(false, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('audience' => 'customer', 'viewer_id' => 7, 'sent_to' => 'other@example.com'))), 'another billing address');
	pg_assert_same(false, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('audience' => 'customer', 'sent_to' => '', 'account_email' => ''))));
}

function test_order_receipt_member_number_of_a_guest_order()
{
	$guest = array('user_id' => 0, 'account_email' => '');

	pg_assert_same(true, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('audience' => 'customer') + $guest)));
	pg_assert_same(true, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('number' => 'R1') + $guest)), 'the order gave it');
	pg_assert_same(false, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader($guest)));
	pg_assert_same(false, pg_order_receipt_member_number_shown(order_receipt_notes_test_reader(array('number' => '', 'reference_code' => '') + $guest)));
}

// The e-mail is drawn before the lines are carried out.
function test_order_receipt_member_after_the_order()
{
	$lines = array(order_receipt_notes_test_line(5, 30, 2), order_receipt_notes_test_line(6, 0));

	pg_assert_same(null, pg_order_receipt_member_after(null, $lines, 'R1', '2026-01-01'));
	pg_assert_same(
		array('member_id' => 'R1', 'expiration_date' => pg_order_membership_renewal_until('', '0000-00-00', '30', 2, '2026-01-01')),
		pg_order_receipt_member_after(array('member_id' => '', 'expiration_date' => '0000-00-00'), $lines, 'R1', '2026-01-01'), 'a first membership');
	pg_assert_same(
		array('member_id' => 'M1', 'expiration_date' => '0000-00-00'),
		pg_order_receipt_member_after(array('member_id' => 'M1', 'expiration_date' => '0000-00-00'), $lines, 'R1', '2026-01-01'), 'a membership without an end');
}

function test_order_receipt_notes_texts()
{
	order_receipt_notes_test_label();

	$label = MEMBER_ID_LABEL;
	$notes = array('no_renewal' => true, 'members' => array(
		5 => array('number' => 'A<1', 'where' => 'page', 'url' => 'https://shop.example/m?a=1&b=2'),
		6 => array('number' => 'A<1', 'where' => 'account', 'url' => ''),
		7 => array('number' => '', 'where' => 'account', 'url' => '')));

	pg_assert_same('', pg_order_receipt_member_text($notes, 4));
	pg_assert_same('', pg_order_receipt_member_html($notes, 4));
	pg_assert_same('  ' . $label . ': A<1 - ' . lang('Open your membership') . ": https://shop.example/m?a=1&b=2\n", pg_order_receipt_member_text($notes, '5'));
	pg_assert_same('<div class="pg-order-receipt-member">' . h($label) . ': <strong>A&lt;1</strong> · <a href="https://shop.example/m?a=1&amp;b=2">' . h(lang('Open your membership')) . '</a></div>', pg_order_receipt_member_html($notes, '5'));
	pg_assert_contains(h(lang('Your membership is open in your account.')), pg_order_receipt_member_html($notes, 6));
	pg_assert_same('  ' . lang('Your membership is open in your account.') . "\n", pg_order_receipt_member_text($notes, 7));

	pg_assert_same(lang('The subscription in this order will not renew by itself.'), pg_order_receipt_no_renewal_text($notes));
	pg_assert_same('', pg_order_receipt_no_renewal_text(array('no_renewal' => false)));
}

// A layout written before the member line has no place for it under the item.
function test_order_receipt_layout_messages()
{
	order_receipt_notes_test_label();

	$member = array('members' => array(5 => array('number' => 'M<1', 'where' => 'account', 'url' => '')), 'no_renewal' => false);
	$words = '<strong>M&lt;1</strong> · ' . h(lang('Your membership is open in your account.')) . '</p>';

	pg_assert_same(array(), pg_order_receipt_layout_messages($member, null), 'the generated layout prints it');
	pg_assert_same(array(), pg_order_receipt_layout_messages($member, "<?=\$item['member_line']?>"));
	pg_assert_same(array('member_line'), array_keys(pg_order_receipt_layout_messages($member, 'an older layout')));
	pg_assert_contains($words, pg_order_receipt_layout_messages($member, 'an older layout')['member_line']);
	pg_assert_same(array('no_renewal'), array_keys(pg_order_receipt_layout_messages(array('members' => array(), 'no_renewal' => true), 'an older layout')));
	pg_assert_same(array('no_renewal' => '<p>Saved &lt;4242&gt;.</p>'), pg_order_receipt_layout_messages(array('members' => array(), 'no_renewal' => false, 'card_saved' => 'Saved <4242>.'), null), 'the saved card, on any layout');
}

function test_order_receipt_says_one_thing_about_the_renewals()
{
	pg_assert_same('Saved.', pg_order_receipt_renewal_text(array('no_renewal' => false, 'card_saved' => 'Saved.')));
	pg_assert_same(lang('The subscription in this order will not renew by itself.'), pg_order_receipt_renewal_text(array('no_renewal' => true, 'card_saved' => '')));
	pg_assert_same('', pg_order_receipt_renewal_text(array('no_renewal' => false, 'card_saved' => '')));
}

function test_order_receipt_card_saved_is_kept_for_the_order()
{
	pg_assert_same(null, pg_order_receipt_card_saved(900001));
	pg_assert_same('4242', pg_order_receipt_card_saved('900001', true, '4242'));
	pg_assert_same('4242', pg_order_receipt_card_saved(900001));
	pg_assert_same('', pg_order_receipt_card_saved(900003, true, 'x4242'), 'saved, its digits not known');
	pg_assert_same(null, pg_order_receipt_card_saved(900002));
}

// Each receipt reads the notes, My Account's order does not; the store is
// told once, behind the completion's lock and never for a renewal.
function test_order_receipt_notes_are_read_where_they_belong()
{
	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php') as $file) {
		$source = order_receipt_notes_test_source($file);
		pg_assert_same(1, substr_count($source, 'pg_order_receipt_notes($order_id)'), $file);
		pg_assert_same(1, substr_count($source, 'pg_order_receipt_renewal_text($receipt_notes)'), $file);
	}

	pg_assert_same(2, substr_count(order_receipt_notes_test_source('includes/templates/order_receipt.php'), "\$item['member_line']"));
	pg_assert_same(false, strpos(order_receipt_notes_test_source('get_view_order_screen_content.php'), 'pg_order_receipt_notes('));

	$completion = order_receipt_notes_test_source('includes/fn/order_completion.php');
	$start = (int) strpos($completion, 'function pg_order_complete(');
	$lock = (int) strpos($completion, 'if (mysqli_affected_rows(db::$con) < 1) {', $start);
	$saved = (int) strpos($completion, 'pg_order_receipt_card_saved($order_id, true, ', $lock);
	$receipt = (int) strpos($completion, 'pg_order_complete_receipt($order_id, $order_number, $context', $lock);

	pg_assert_true(($lock > 0) && ($saved > $lock) && ($receipt > $saved), 'known before the e-mail is drawn');
	pg_assert_same(1, preg_match("/if \\(empty\\(\\\$context\\['renewal'\\]\\)\\) \\{\\s+pg_order_receipt_no_renewal_notify\\(\\\$order_id, \\\$order_number\\);/", $completion));
	pg_assert_same(1, substr_count($completion, 'pg_order_receipt_no_renewal_notify('), 'one place');
	pg_assert_contains("'card_saved' => !empty(\$paid['saved']),", $completion, 'a payment service\'s message that saved a card');
}

// What the bell row says, where it leads and what the API names.
function test_order_receipt_no_renewal_bell_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$display = pg_notification_display(array('action' => 'subscription_no_card', 'title' => '10<b>', 'order_id' => '9', 'target_user_id' => 0));

	pg_assert_same(lang(array('string' => 'No renewal #{var:1}', 'vars' => array('10&lt;b&gt;'))), $display['short'], 'the number, escaped');
	pg_assert_same(lang('The subscription will not renew'), $display['brief']);
	pg_assert_same('view_order.php?id=9', $display['url'], 'opens the order');
	pg_assert_same('subscription_no_card', $display['action']);
	pg_assert_same('shop', pg_notification_module('subscription_no_card'));
	pg_assert_contains("'subscription_no_card' => array('order', 'order_id')", order_receipt_notes_test_source('includes/api/resources/account.php'), 'the API names the order');
}

// A site with neither page of the entrance type still has its screen: the
// number is never given without the place it is typed in.
function test_order_receipt_member_number_always_has_a_place()
{
	pg_assert_contains("URL_SCHEME . HOSTNAME_SETTING . pg_order_receipt_member_path()", pg_test_function_source('pg_order_receipt_notes'));
	pg_assert_contains("/membership_entrance.php'", pg_test_function_source('pg_membership_entrance_url'), 'the screen of the software directory');
}
