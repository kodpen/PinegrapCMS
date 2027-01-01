<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ^^fields^^ a flow's e-mail box builds from the record that
 * started the run (includes/workspace/flow_mail_fields.php and its
 * subscription family): what a campaign profile on the same moment fills,
 * read as the mail is sent, the two links in the mail to the customer alone
 * and nowhere else, the sentence of a mail that is not due, and what the
 * editor offers.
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
require_once(__DIR__ . '/helpers/flow_mail_fields_run.php');

// A run a failed charge the bank wants confirmed started, changed by $over.
function workspace_flow_mail_fields_world(array $over = array())
{
	return array_replace_recursive(array(
		'event'   => 'subscription.failed',
		'payload' => array('id' => 7, 'customer_id' => 5, 'order_id' => null, 'order_number' => '', 'product_name' => 'Coffee box', 'amount' => 1250),
		'row'     => array('id' => 7, 'user_id' => 3, 'order_id' => 40, 'status' => 'past_due', 'amount' => 1250, 'currency' => 'EUR', 'next_charge_at' => 1900000000),
		'newest'  => array('kind' => 'confirm_needed', 'detail' => 'https://pay.example/confirm/abc', 'created_at' => 1),
		'account' => 'account@example.com',
		'contact' => 'contact@example.com',
		'config'  => array(
			'subject' => 'Card ^^subscription_card_url^^ [[^^subscription_confirm_url^^||no link]] ^^subscription_product^^',
			'body'    => '^^subscription_quantity^^ x ^^subscription_product^^ ^^subscription_amount^^ ^^subscription_next_date^^ card=^^subscription_card_url^^ confirm=[[^^subscription_confirm_url^^||none]] order=^^order_number^^',
		),
	), $over);
}

// The answer of the helper, failing with what the process said.
function workspace_flow_mail_fields_sent(array $over = array())
{
	$sent = pg_test_flow_mail_fields_run(workspace_flow_mail_fields_world($over));

	if (is_array($sent) && isset($sent['error'])) {
		pg_assert_same('', $sent['error'], 'the box ran');
	}

	return $sent;
}

function test_workspace_flow_mail_fields_fill_as_the_profile_does()
{
	$sent = workspace_flow_mail_fields_sent();

	if ($sent === null) {
		return;
	}

	$body = $sent['mail']['body'];
	pg_assert_contains('2 x Coffee box 12.50 EUR ' . date('Y-m-d', 1900000000) . '/', $body, 'product, quantity, amount and next charge');
	pg_assert_contains('card=https://shop.example/pinegrap/subscription_card.php?s=7&t=', $body, 'the card link');
	pg_assert_contains('confirm=https://pay.example/confirm/abc', $body, 'the confirm link');
	pg_assert_same(array('account@example.com'), $sent['mail']['to'], 'to the account\'s address');

	$renewed = workspace_flow_mail_fields_sent(array('event' => 'subscription.renewed', 'payload' => array('order_id' => 44), 'row' => array('status' => 'active'), 'newest' => array('kind' => 'renewed', 'detail' => '')));
	pg_assert_contains('card= confirm=none order=R-1042', $renewed['mail']['body'], 'the renewal order, no link');

	$cancelled = workspace_flow_mail_fields_sent(array('event' => 'subscription.cancelled', 'row' => array('status' => 'cancelled', 'next_charge_at' => 0)));
	pg_assert_contains('2 x Coffee box 12.50 EUR  card= confirm=none order=', $cancelled['mail']['body'], 'cancelled: no next charge, no link');
}

// The run keeps the subject and the result of the box: neither holds a link,
// nor does what the run was started with.
function test_workspace_flow_mail_fields_links_are_in_the_mail_alone()
{
	$sent = workspace_flow_mail_fields_sent();

	if ($sent === null) {
		return;
	}

	pg_assert_same('Card  no link Coffee box', $sent['mail']['subject'], 'the subject takes the else part');

	foreach (array('result', 'context') as $kept) {
		$text = json_encode($sent[$kept], JSON_UNESCAPED_SLASHES);
		pg_assert_false(strpos($text, 'pay.example'), $kept . ' without the confirm link');
		pg_assert_false(strpos($text, 'subscription_card.php'), $kept . ' without the card link');
	}
}

// Nobody but the customer gets a link: not an address typed in the box, not
// a copy.
function test_workspace_flow_mail_fields_links_go_to_the_customer_alone()
{
	foreach (array('typed' => array('recipient' => 'typed'), 'copied' => array('bcc' => 'copy@example.com')) as $case => $config) {
		$sent = workspace_flow_mail_fields_sent(array('config' => $config));

		if ($sent === null) {
			return;
		}

		pg_assert_contains('2 x Coffee box 12.50 EUR', $sent['mail']['body'], $case . ': the other fields');
		pg_assert_contains('card= confirm=none', $sent['mail']['body'], $case . ': no link');
	}
}

// A box after a Wait reads the subscription as it is then.
function test_workspace_flow_mail_fields_are_read_as_the_mail_goes()
{
	$paid = workspace_flow_mail_fields_sent(array('row' => array('status' => 'active'), 'newest' => array('kind' => 'renewed', 'detail' => '')));

	if ($paid === null) {
		return;
	}

	pg_assert_contains('confirm=none', $paid['mail']['body'], 'paid meanwhile: no confirm link');

	$ended = workspace_flow_mail_fields_sent(array('row' => array('status' => 'ended')));
	pg_assert_contains('card= confirm=none', $ended['mail']['body'], 'ended meanwhile: neither link');

	$unknown = workspace_flow_mail_fields_sent(array('newest' => array('kind' => 'card_unknown', 'detail' => ''), 'config' => array('body' => 'Hello')));
	pg_assert_true(strlen($unknown['mail']['body']) > strlen("Hello\n\n"), 'the reason at the end of a text that leaves it out');
	pg_assert_same(0, strpos($unknown['mail']['body'], "Hello\n\n"), 'after the text');
}

function test_workspace_flow_mail_fields_not_due()
{
	$gone = workspace_flow_mail_fields_sent(array('item' => false));

	if ($gone === null) {
		return;
	}

	pg_assert_same(null, $gone['mail'], 'the first order gone: no mail');
	pg_assert_same('The subscription or the order it began with is no longer there, so nothing was sent.', $gone['not_due']);

	$refused = workspace_flow_mail_fields_sent(array('readable' => false, 'account' => '', 'payload' => array('customer_id' => 5)));
	pg_assert_same(null, $refused['mail'], 'the owner may not read the order: no mail');
	pg_assert_contains('may not read the record', $refused['not_due']);

	$steps = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
	pg_assert_contains("ws_flow_step_settle(\$step, 'running', 'done', 'done', \$action['not_due'], array('sent' => 0));", $steps, 'the run says it and goes on');
	pg_assert_contains("return array('outcome' => 'done', 'said' => \$not_due, 'idle' => true) + \$answer;", $steps, 'and so does a try');
	pg_assert_contains("ws_flow_mail_campaign_action(\$action, \$config, \$owner, \$run, \$values, ((\$config['recipient'] ?? '') === 'record_person') ? \$person : array())['not_due'];", $steps, 'which knows who the box writes to');
}

// A notice to an address typed in the box, or to a group, goes whatever
// became of the order: the fields are empty, and nothing of an order the
// owner may not read is in it.
function test_workspace_flow_mail_fields_a_notice_to_others_goes_on()
{
	$cases = array(
		'the first order gone'          => array('item' => false),
		'the subscription gone'         => array('row' => null),
		'an order the owner cannot read' => array('readable' => false),
	);

	foreach ($cases as $case => $over) {
		foreach (array('subscription.failed', 'subscription.renewed', 'subscription.cancelled', 'subscription.price_changed', 'subscription.updated') as $event) {
			$world = workspace_flow_mail_fields_world(array('event' => $event, 'payload' => array('order_number' => 'S-7')));
			$world['config']['recipient'] = 'typed';
			$world['config']['subject'] = 'Notice [[^^subscription_product^^||about a subscription]]';
			$world['config']['body'] .= ' why=^^subscription_card_reason^^ start=^^product_name^^';
			$sent = pg_test_flow_mail_fields_run(array_merge($world, $over));

			if ($sent === null) {
				return;
			}

			$name = $event . ', ' . $case;
			pg_assert_same('', $sent['not_due'] ?? null, $name . ': the mail goes');
			pg_assert_same(array('staff@example.com'), $sent['mail']['to'] ?? null, $name . ': to the typed address');
			pg_assert_same('Notice about a subscription', $sent['mail']['subject'] ?? null, $name . ': the else part');
			pg_assert_same(' x    card= confirm=none order=S-7 why= start=Coffee box', $sent['mail']['body'] ?? null, $name . ': the fields empty, the start values as they were');
		}
	}
}

function test_workspace_flow_mail_fields_person()
{
	$sent = workspace_flow_mail_fields_sent(array('language' => 'de'));

	if ($sent === null) {
		return;
	}

	pg_assert_same('de', $sent['person']['language'], 'written in the language of the orders');
	pg_assert_contains('/de ', $sent['mail']['body'], 'its date too');

	$no_account = workspace_flow_mail_fields_sent(array('account' => ''));
	pg_assert_same(array('contact@example.com'), $no_account['mail']['to'], 'no address on the account: the contact\'s');

	$no_contact = workspace_flow_mail_fields_sent(array('account' => '', 'payload' => array('customer_id' => null)));
	pg_assert_same(array('billing@example.com'), $no_contact['mail']['to'], 'no contact: the order the subscription began with');
}

// A start of another kind builds nothing, and its box sends as it did.
function test_workspace_flow_mail_fields_other_starts()
{
	$sent = workspace_flow_mail_fields_sent(array('event' => 'order.created', 'payload' => array('id' => 40), 'config' => array('subject' => 'Hi', 'body' => 'Hi ^^subscription_card_url^^')));

	if ($sent === null) {
		return;
	}

	pg_assert_same('Hi ^^subscription_card_url^^', $sent['mail']['body'], 'a name nothing fills stays as typed');
	pg_assert_same('', $sent['not_due']);
}

// The start values and the webhook of a subscription's event hold no field
// the box builds as a link.
function test_workspace_flow_mail_fields_are_no_start_values()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_fields.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');

	$data = array_keys(pg_subscription_webhook_data(array('id' => 7), 5, 'confirm_needed', 'active', 0, 1900000000));

	foreach (preg_grep('/^(subscription|access)\./', array_keys(ws_flow_mail_families())) as $event) {
		$outputs = array_column(ws_flow_event_outputs($event), 'key');

		foreach (array('subscription_card_url', 'subscription_confirm_url', 'subscription_card_reason', 'subscription_change_reason', 'access_buy_url') as $key) {
			pg_assert_false(in_array($key, $outputs, true), $event . ' starts without ' . $key);
			pg_assert_false(in_array($key, $data, true), 'the webhook goes without ' . $key);
		}
	}

	pg_assert_same(0, count(preg_grep('/url|link/', $data)), 'no address of any kind in the webhook');
}

// A run a told price started; the amount charged until its date stands beside
// the new one.
function workspace_flow_mail_fields_price_world(array $over = array())
{
	return array_replace(workspace_flow_mail_fields_world(array('row' => array('status' => 'active'))), array(
		'event'   => 'subscription.price_changed',
		'payload' => array('id' => 7, 'customer_id' => 5, 'new_amount' => 1500, 'new_amount_date' => '2099-05-04'),
		'told'    => array(array('kind' => 'price_notice', 'amount' => 1500, 'detail' => '2099-05-04 vat_ended')),
		'config'  => array('subject' => 'S', 'body' => 'now=^^subscription_amount^^ new=[[^^subscription_new_amount^^||none]] from=^^subscription_new_date^^ card=^^subscription_card_url^^ confirm=[[^^subscription_confirm_url^^||none]] why=^^subscription_change_reason^^'),
	), $over);
}

function test_workspace_flow_mail_fields_price_change()
{
	$sent = pg_test_flow_mail_fields_run(workspace_flow_mail_fields_price_world());

	if ($sent === null) {
		return;
	}

	$body = $sent['mail']['body'] ?? json_encode($sent);
	pg_assert_contains('now=12.50 EUR new=15.00 EUR from=2099-05-04/ card= confirm=none why=The EU VAT service (VIES) no longer confirms the VAT id DE123', $body, 'told, with its reason and no link');

	$idle = pg_test_flow_mail_fields_run(workspace_flow_mail_fields_price_world(array('idle' => true)));
	pg_assert_contains('DE123, so VAT is charged from that date on. If you have any questions, please write to us.', $idle['mail']['body'], 'the order names another person');

	// The newest notice is the one that counts when the mail goes.
	$later = pg_test_flow_mail_fields_run(workspace_flow_mail_fields_price_world(array('told' => array(
		array('kind' => 'price_notice', 'amount' => 1700, 'detail' => '2099-06-04'), array('kind' => 'price_notice', 'amount' => 1500, 'detail' => '2099-05-04')))));
	pg_assert_contains('new=17.00 EUR from=2099-06-04/', $later['mail']['body'], 'told again meanwhile');

	$left_out = pg_test_flow_mail_fields_run(workspace_flow_mail_fields_price_world(array('config' => array('subject' => 'S', 'body' => 'Hello'))));
	pg_assert_same(0, strpos($left_out['mail']['body'], "Hello\n\nThe EU VAT service"), 'the reason ends a text that leaves it out');
	$typed = pg_test_flow_mail_fields_run(workspace_flow_mail_fields_price_world(array('config' => array('recipient' => 'typed', 'subject' => 'S', 'body' => 'Hello'))));
	pg_assert_same('Hello', $typed['mail']['body'], 'and no mail to anybody else');
}

// Settled by a change, or the subscription is over: the customer is not
// written to, anybody else is, with no new amount.
function test_workspace_flow_mail_fields_price_change_that_no_longer_applies()
{
	$row = workspace_flow_mail_fields_price_world()['row'];
	$cases = array(
		'settled by a change' => array('told' => array(array('kind' => 'changed', 'amount' => 1250, 'detail' => ''))),
		'cancelled'           => array('row' => array('status' => 'cancelled') + $row),
		'ended'               => array('row' => array('status' => 'ended') + $row),
	);

	foreach ($cases as $case => $over) {
		$world = workspace_flow_mail_fields_price_world($over);
		$sent = pg_test_flow_mail_fields_run($world);

		if ($sent === null) {
			return;
		}

		pg_assert_same(null, $sent['mail'] ?? null, $case . ': no mail');
		pg_assert_same('The price change the customer was to be told of no longer applies, so nothing was sent.', $sent['not_due'] ?? $sent, $case);

		$world['config']['recipient'] = 'typed';
		$typed = pg_test_flow_mail_fields_run($world);
		pg_assert_same('now=12.50 EUR new=none from= card= confirm=none why=', $typed['mail']['body'] ?? $typed, $case . ': a notice to others goes');
	}
}

function test_workspace_flow_mail_fields_change()
{
	$world = workspace_flow_mail_fields_price_world(array('event' => 'subscription.updated', 'told' => array(), 'payload' => array('id' => 7, 'customer_id' => 5)));

	foreach (array('no confirmation asked' => array('kind' => 'renewed', 'detail' => ''), 'a confirmation asked' => $world['newest']) as $case => $newest) {
		$plain = pg_test_flow_mail_fields_run(array('newest' => $newest) + $world);

		if ($plain === null) {
			return;
		}

		pg_assert_same('now=12.50 EUR new=none from= card= confirm=none why=', $plain['mail']['body'] ?? $plain, $case);
	}

	$dearer = pg_test_flow_mail_fields_run(array('told' => array(array('kind' => 'price_notice', 'amount' => 1500, 'detail' => '2099-05-04'))) + $world);
	pg_assert_same('now=12.50 EUR new=15.00 EUR from=2099-05-04/ card= confirm=none why=New amount from 2099-05-04/: 15.00 EUR.', rtrim($dearer['mail']['body'] ?? json_encode($dearer)), 'a rise with the change');

	$world['payload']['moved_from_date'] = '2099-04-30';
	$moved = pg_test_flow_mail_fields_run(array('moved' => 'skip_taken_back') + $world);
	pg_assert_contains('why=The skipped delivery is made after all: the next charge is on ' . date('Y-m-d', 1900000000) . '/, not on 2099-04-30/.', $moved['mail']['body'] ?? json_encode($moved), 'a moved charge');

	foreach (array('skipped again' => array('moved' => 'skipped'), 'charged since' => array('moved' => 'renewed'), 'cancelled since' => array('moved' => 'skip_taken_back', 'row' => array('status' => 'cancelled') + $world['row'])) as $case => $over) {
		$old = pg_test_flow_mail_fields_run($over + $world);
		pg_assert_contains('why=', $old['mail']['body'] ?? json_encode($old), $case);
		pg_assert_false(strpos($old['mail']['body'], 'made after all'), $case . ': the moved day is no longer said');
	}
}

function test_workspace_flow_mail_fields_words_of_the_editor()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_fields.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

	$words = ws_flow_mail_family_words();
	$meanings = pg_email_campaign_profile_subscription_fields() + pg_access_ending_field_meanings();

	pg_assert_same(array_keys(ws_flow_mail_families()), array_keys($words), 'every start with a family');
	pg_assert_same(array('subscription_product', 'subscription_quantity', 'subscription_amount', 'subscription_next_date', 'subscription_card_url', 'subscription_card_reason', 'subscription_confirm_url'),
		array_column($words['subscription.failed'], 'key'), 'a failed charge');
	pg_assert_same(array('subscription_product', 'subscription_quantity', 'subscription_amount', 'subscription_next_date', 'order_number'), array_column($words['subscription.renewed'], 'key'), 'a renewal');
	pg_assert_same(array('subscription_product', 'subscription_quantity', 'subscription_amount', 'subscription_next_date'), array_column($words['subscription.cancelled'], 'key'), 'a cancellation');

	foreach (array('subscription.price_changed', 'subscription.updated') as $event) {
		pg_assert_same(array('subscription_product', 'subscription_quantity', 'subscription_amount', 'subscription_next_date', 'subscription_new_amount', 'subscription_new_date', 'subscription_change_reason'),
			array_column($words[$event], 'key'), $event);
	}

	foreach ($words as $event => $list) {
		foreach ($list as $word) {
			if (strpos($event, 'subscription.') === 0) {
				pg_assert_same($meanings[$word['key']], $word['word'], $event . ': the profile form\'s words for ' . $word['key']);
			}

			pg_assert_true($word['label'] !== '', 'a name for its chip');
		}
	}

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains("valuesListGroup(list, mailFieldsName(), t('fl_values_at_send'), mailFields(node)", $js, 'a group named after the start\'s event');
	pg_assert_contains("\$steps['mail_fields'] = function_exists('ws_flow_mail_family_words') ? ws_flow_mail_family_words() : array();",
		(string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php'), 'given to the editor');
}
