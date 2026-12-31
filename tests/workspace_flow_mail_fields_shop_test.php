<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields a flow's e-mail box builds in a run a left cart or
 * store credit started (includes/workspace/flow_mail_fields_cart.php and
 * flow_mail_fields_credit.php): what the mail holds, who it goes to, the
 * links in the mail to the customer alone and nowhere the run keeps, and
 * when a mail is no longer due.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/flow_mail_fields_run.php');

// The box's answer for a world, failing with what the process said.
function workspace_flow_mail_shop_sent(array $world, array $over)
{
	$sent = pg_test_flow_mail_fields_run(array_replace_recursive($world, $over));

	if (is_array($sent) && isset($sent['error'])) {
		pg_assert_same('', $sent['error'], 'the box ran');
	}

	return $sent;
}

// A run a left cart started.
function workspace_flow_mail_shop_cart(array $over = array())
{
	return workspace_flow_mail_shop_sent(array(
		'event'    => 'order.abandoned',
		'payload'  => array('id' => 7, 'order_number' => null, 'found_at' => 1900000000),
		'subject'  => array('order', 7),
		'cart'     => array('id' => 7, 'status' => 'incomplete', 'contact_id' => 5, 'order_date' => 1, 'reference_code' => 'CARTCODE77', 'contact_email_address' => 'ece@example.com'),
		'contact'  => 'ece@example.com',
		'language' => 'de',
		'config'   => array('subject' => 'Cart ^^order_reference_code^^', 'body' => 'open=?r=^^order_reference_code^^ at=^^action_date_and_time^^'),
	), $over);
}

// A run store credit about to end started.
function workspace_flow_mail_shop_credit(array $over = array())
{
	return workspace_flow_mail_shop_sent(array(
		'event'   => 'credit.expiring',
		'payload' => array('id' => 3, 'customer_id' => 5),
		'card'    => array('id' => 3, 'user_id' => 4, 'user_contact' => 5, 'user_email' => 'account@example.com', 'balance' => 1250, 'expires_at' => time() + 5 * 86400, 'expiration_date' => '0000-00-00'),
		'contact' => 'contact@example.com',
		'config'  => array('subject' => 'Credit ^^credit_account_url^^', 'body' => 'left=^^credit_left^^ until=^^credit_last_day^^ go=^^credit_account_url^^'),
	), $over);
}

function test_workspace_flow_mail_shop_cart_fills_and_goes_to_the_contact()
{
	$sent = workspace_flow_mail_shop_cart();

	if ($sent === null) {
		return;
	}

	pg_assert_same(array('ece@example.com'), $sent['mail']['to']);
	pg_assert_same('de', $sent['person']['language'], 'the cart\'s language');
	pg_assert_contains('open=?r=CARTCODE77 at=' . date('Y-m-d H:i:s', 1900000000), $sent['mail']['body']);

	foreach (array($sent['mail']['subject'], json_encode($sent['result']), $sent['context'], json_encode($sent['person'])) as $kept) {
		pg_assert_false(strpos($kept, 'CARTCODE77'), 'the code is in no subject, result, start value or person');
	}
}

function test_workspace_flow_mail_shop_cart_code_goes_to_the_customer_alone()
{
	$typed = workspace_flow_mail_shop_cart(array('config' => array('recipient' => 'address')));

	if ($typed === null) {
		return;
	}

	pg_assert_same(array('staff@example.com'), $typed['mail']['to']);
	pg_assert_contains('open=?r= at=' . date('Y-m-d H:i:s', 1900000000), $typed['mail']['body'], 'a typed address');
	pg_assert_contains('open=?r= at=', workspace_flow_mail_shop_cart(array('config' => array('bcc' => 'boss@example.com')))['mail']['body'], 'a mail with a copy');
}

function test_workspace_flow_mail_shop_cart_not_due()
{
	$worlds = array(
		'ordered' => array('cart' => array('status' => 'complete')),
		'emptied' => array('empty' => true),
		'places lapsed' => array('lapsed' => true),
		'another order since' => array('ordered' => true),
		'called off' => array('called_off' => true),
		'account disabled' => array('disabled' => true),
	);

	foreach ($worlds as $name => $over) {
		$sent = workspace_flow_mail_shop_cart($over);

		if ($sent === null) {
			return;
		}

		pg_assert_same(null, $sent['mail'], $name);
		pg_assert_true($sent['not_due'] !== '', $name . ' is told');

		// A notice to staff goes on, every field there and empty.
		$typed = workspace_flow_mail_shop_cart($over + array('config' => array('recipient' => 'address')));
		pg_assert_same('open=?r= at=', trim($typed['mail']['body']), $name . ', to a typed address');
	}

	$unread = workspace_flow_mail_shop_cart(array('readable' => false));
	pg_assert_true($unread['person']['error'] !== '', 'an owner who may not read the order writes to nobody');
	$typed = workspace_flow_mail_shop_cart(array('readable' => false, 'config' => array('recipient' => 'address')));
	pg_assert_same('open=?r= at=', trim($typed['mail']['body']), 'and tells nothing of it');
}

// The contact's number was given again since the cart was left.
function test_workspace_flow_mail_shop_cart_of_an_earlier_holder()
{
	$sent = workspace_flow_mail_shop_cart(array('again' => true));

	if ($sent === null) {
		return;
	}

	pg_assert_same('', $sent['person']['email'], 'today\'s holder is not written to');
	pg_assert_same(0, $sent['person']['contact_id']);
	pg_assert_true($sent['person']['error'] !== '', 'the box says why');
}

function test_workspace_flow_mail_shop_credit_fills()
{
	foreach (array('credit.issued', 'credit.expiring', 'credit.expired') as $event) {
		$sent = workspace_flow_mail_shop_credit(array('event' => $event));

		if ($sent === null) {
			return;
		}

		pg_assert_same(array('account@example.com'), $sent['mail']['to'], $event . ' goes to the account');
		pg_assert_contains('left=12.50 until=May 3 go=https://shop.example/account', $sent['mail']['body'], $event);
		pg_assert_false(strpos($sent['mail']['subject'] . json_encode($sent['result']) . $sent['context'], 'shop.example/account'), $event . ' keeps no link');
	}

	$typed = workspace_flow_mail_shop_credit(array('config' => array('recipient' => 'address')));
	pg_assert_same('left=12.50 until=May 3 go=', trim($typed['mail']['body']), 'a typed address gets no link');
}

function test_workspace_flow_mail_shop_credit_not_due()
{
	foreach (array('spent' => array('card' => array('balance' => 0)), 'ended' => array('card' => array('expires_at' => time() - 10)), 'disabled' => array('disabled' => true)) as $name => $over) {
		$sent = workspace_flow_mail_shop_credit($over);

		if ($sent === null) {
			return;
		}

		pg_assert_same(null, $sent['mail'], $name);
		pg_assert_true($sent['not_due'] !== '', $name . ' is told');
		pg_assert_same('left= until= go=', trim(workspace_flow_mail_shop_credit($over + array('config' => array('recipient' => 'address')))['mail']['body']), $name . ', to a typed address');
	}

	// An issued or ended card is told whatever is left on it.
	pg_assert_true(workspace_flow_mail_shop_credit(array('event' => 'credit.expired', 'card' => array('balance' => 0)))['mail'] !== null, 'a card that ended');
	pg_assert_same('left= until= go=', trim(workspace_flow_mail_shop_credit(array('readable' => false, 'config' => array('recipient' => 'address')))['mail']['body']), 'nothing of a customer the owner may not read');
}

function test_workspace_flow_mail_shop_words_of_the_editor()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_fields.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');

	$words = ws_flow_mail_family_words();
	pg_assert_same(array('order_reference_code', 'action_date_and_time'), array_column($words['order.abandoned'], 'key'));

	foreach (array('credit.issued', 'credit.expiring', 'credit.expired') as $event) {
		pg_assert_same(array_keys(pg_credit_mail_field_meanings()), array_column($words[$event], 'key'), $event);
	}

	// What the box builds is no value of the start.
	foreach (array('order.abandoned', 'credit.issued', 'credit.expiring', 'credit.expired') as $event) {
		pg_assert_same(array(), array_intersect(array_column($words[$event], 'key'), array_column(ws_flow_event_outputs($event), 'key')), $event);

		foreach ($words[$event] as $word) {
			pg_assert_true(($word['label'] !== '') && ($word['word'] !== ''), $event . ' ' . $word['key']);
		}
	}
}

// Announced by the pass that finds the card, to the flows alone, a card and
// its end once.
function test_workspace_flow_mail_shop_credit_expiring_is_told()
{
	$run = pg_test_function_source('pg_credit_mails_run');
	pg_assert_contains("pg_credit_expiring_announce((int) \$card['id']);", $run);
	pg_assert_true(strpos($run, 'if (!pg_credit_expiring_due($card, $last, $now))') < strpos($run, 'pg_credit_expiring_announce('), 'the cards that are due alone');

	$told = pg_test_function_source('pg_credit_expiring_announce');
	pg_assert_contains("array('_key' => (int) \$card['id'] . ':' . (int) \$card['expires_at'])", $told);
	pg_assert_contains('pg_credit_event_data($card)', $told, 'the values of credit.issued');
	pg_assert_same(0, preg_match('/code|url/', $told), 'neither the card\'s code nor a link');
}
