<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for changing a subscription's product, quantity and form answers
 * (includes/fn/subscription_change.php, subscription_change_account.php):
 * what the customer is shown is what the renewal charges, to the minor unit,
 * only the shown amount and day are written, and only on the customer's own
 * subscription.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');

const SUBSCRIPTION_CHANGE_NOW = 1800000000;

function subscription_change_test_row(array $over = array())
{
	return array_merge(array('id' => 7, 'user_id' => 3, 'status' => 'active', 'product_id' => 44, 'quantity' => null, 'line_answers' => null, 'amount' => 1200, 'currency' => 'USD',
		'next_charge_at' => SUBSCRIPTION_CHANGE_NOW + 5 * 86400, 'retry_count' => 0, 'period' => 'monthly', 'change_product_id' => 44, 'change_quantity' => 1, 'change_donation' => 0,
		'change_charge_sent' => 0, 'recurring_start_date' => '', 'recurring_number_of_payments' => 0, 'renewed_count' => 0,
		'told' => array(), 'created_at' => strtotime('-1 month', SUBSCRIPTION_CHANGE_NOW + 5 * 86400)), $over);
}

function subscription_change_test_product(array $over = array())
{
	return array_merge(array('id' => 45, 'name' => 'BOX', 'short_description' => 'Box', 'minimum_quantity' => 0, 'maximum_quantity' => 0, 'form' => 0, 'form_quantity_type' => '',
		'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0, 'selection_type' => 'quantity'), $over);
}

// Stand-ins for the database; $made collects the calls that write.
function subscription_change_test_io($row, &$made, array $over = array())
{
	return array_merge(array(
		'lock'    => function () use (&$made) { $made[] = 'lock'; return true; },
		'unlock'  => function () use (&$made) { $made[] = 'unlock'; },
		'read'    => function () use ($row) { return $row; },
		'product' => function ($row, $product_id) { return in_array($product_id, array(44, 45), true) ? subscription_change_test_product(array('id' => $product_id)) : null; },
		'quote'   => function ($row, $product_id, $quantity) { return array('amount' => 1500 * $quantity, 'today' => array('price' => 1500, 'rate' => 0.0)); },
		'write'   => function ($row, $fields) use (&$made) { $made[] = $fields; return true; },
		'event'   => function ($id, $amount, $detail) use (&$made) { $made[] = array($id, $amount, $detail); return 55; },
		'mail'    => function (...$told) use (&$made) { $made[] = array('mail' => $told); },
		'mails'   => function () { return true; },
		'notice'  => function ($id, $amount, $detail) use (&$made) { $made[] = array('notice' => array($amount, $detail)); return 56; },
	), $over);
}

// What the form showed of a row for an amount.
function subscription_change_test_shown($row, $amount, $by_shop = false, $same = false)
{
	return array('amount' => $amount, 'day' => date('Y-m-d', $row['next_charge_at']),
		'state' => pg_subscription_change_state($row, pg_subscription_change_effect($row, $amount, $by_shop, SUBSCRIPTION_CHANGE_NOW, $same)));
}

function subscription_change_test_set(array $asked, array $row = array(), array $shown = array(), $user_id = 3, array $io = array(), &$made = array())
{
	$row = subscription_change_test_row($row);
	$made = array();
	$asked += array('product_id' => 45, 'quantity' => 2, 'answers' => null);

	return pg_subscription_change_set(7, $user_id, $asked, $shown + subscription_change_test_shown($row, 3000, false, pg_subscription_change_is_same($row, $asked['product_id'], $asked['quantity'])), 'customer',
		subscription_change_test_io($row, $made, $io), SUBSCRIPTION_CHANGE_NOW);
}

function test_subscription_change_quote_is_what_the_renewal_charges()
{
	// price, tax of the first line, its rate, tax inside, today's price, today's rate, step, quantity => amount, tax
	$cases = array(
		'tax on top'                    => array(1000, 200, '20.000', 0, 1000, 20.0, 1, 3, 3600, 600),
		'tax on top, another price'     => array(1999, 165, '8.250', 0, 2499, 8.25, 1, 2, 5410, 412),
		'tax inside'                    => array(1200, 200, '20.000', 1, 1200, 20.0, 1, 3, 3600, 600),
		'no tax'                        => array(1000, 0, '0.000', 0, 1500, 0.0, 1, 2, 3000, 0),
		'yen: the tax is whole yen'     => array(9900, 1000, '10.000', 0, 9900, 10.0, 100, 3, 32700, 3000),
		'yen, tax inside'               => array(11000, 1000, '10.000', 1, 11000, 10.0, 100, 3, 33000, 3000),
		'the customer\'s own price'     => array(1000, 200, '20.000', 0, 800, 20.0, 1, 2, 1920, 320),
	);

	foreach ($cases as $name => $c) {
		list($price, $tax, $rate, $inside, $now_price, $now_rate, $step, $quantity, $want, $want_tax) = $c;
		$item = array('price' => (string) $price, 'quantity' => '1', 'tax_total' => (string) $tax, 'tax_rate' => $rate, 'include_tax' => $inside);
		$today = array('price' => (string) $now_price, 'rate' => $now_rate, 'step' => $step);
		$line = array('today' => $today) + pg_subscription_line_of($item, $quantity, $today, $step);
		$row = array('amount' => 1, 'currency' => ($step > 1) ? 'JPY' : 'USD', 'quantity' => $quantity);
		$quote = pg_subscription_change_quote_of($row, $line);

		pg_assert_same(array($want, $want_tax), array($quote['amount'] ?? null, $quote['tax'] ?? null), $name);

		// The renewal's order, drawn from the row once it holds the quote.
		$order = pg_subscription_renewal_figures(array('amount' => $quote['amount']) + $row, $line);
		pg_assert_same(array($quote['amount'], $quote['tax'], $quote['price'], $quantity), array($order['total'], $order['tax'], $order['price'], $order['quantity']), $name . ': the order');
	}
}

// A country's rate may be known before it begins.
function test_subscription_tax_is_the_rate_of_the_charge_day()
{
	$row = array('next_charge_at' => strtotime('2027-01-20 10:00:00'));

	pg_assert_same('2027-01-20', pg_subscription_rate_day($row, null, '2027-01-05'), 'a quote and a notice look at the next charge');
	pg_assert_same('2027-01-05', pg_subscription_rate_day($row, '2027-01-05', '2027-01-05'), 'a renewal at its own day');
	pg_assert_same('2027-02-01', pg_subscription_rate_day($row, null, '2027-02-01'), 'a paused one whose day has passed');
	pg_assert_same('2027-01-05', pg_subscription_rate_day(array('next_charge_at' => 0), null, '2027-01-05'));
}

function test_subscription_change_quote_needs_todays_price()
{
	$item = array('price' => '1000', 'quantity' => 2, 'tax_total' => '0', 'tax_rate' => '0.000', 'include_tax' => 0);

	pg_assert_same(null, pg_subscription_change_quote_of(array('amount' => 1, 'currency' => 'USD', 'quantity' => 2), $item), 'the product\'s price cannot be read');
	pg_assert_same(null, pg_subscription_change_quote_of(array('amount' => 1, 'currency' => 'USD', 'quantity' => 2), array('today' => array('price' => '0', 'rate' => 0.0, 'step' => 1)) + $item), 'nothing to charge');
}

function test_subscription_change_is_refused_while_a_charge_is_near()
{
	$refusal = function (array $over) {
		return pg_subscription_change_refusal(subscription_change_test_row($over), SUBSCRIPTION_CHANGE_NOW);
	};

	pg_assert_same('', $refusal(array()));
	pg_assert_same('', $refusal(array('status' => 'paused', 'next_charge_at' => SUBSCRIPTION_CHANGE_NOW - 86400)), 'nothing charges a paused one');
	pg_assert_same('today', $refusal(array('next_charge_at' => SUBSCRIPTION_CHANGE_NOW + 60)), 'charged today');
	pg_assert_same('due', $refusal(array('status' => 'past_due', 'retry_count' => 1)), 'a payment that failed');
	pg_assert_same('due', $refusal(array('next_charge_at' => 0)), 'held for the bank');
	pg_assert_same('due', $refusal(array('change_charge_sent' => 1)), 'a charge without an answer');
	pg_assert_same('closed', $refusal(array('status' => 'cancelled')));
	pg_assert_same('closed', $refusal(array('status' => 'ended')));
	pg_assert_same('donation', $refusal(array('change_donation' => 1)));
	pg_assert_same('gone', $refusal(array('change_product_id' => 0)));
}

function test_subscription_change_checks_the_line()
{
	$refusal = function ($product, $quantity, array $row = array()) {
		return pg_subscription_change_line_refusal(subscription_change_test_row($row), is_array($product) ? subscription_change_test_product($product) : $product, $quantity, 'USD');
	};

	pg_assert_same('', $refusal(array(), 2));
	pg_assert_same('product', $refusal(null, 1));
	pg_assert_same('quantity', $refusal(array(), 0));
	pg_assert_same('quantity', $refusal(array(), -3));
	pg_assert_same('quantity', $refusal(array(), 1000));
	pg_assert_same('quantity', $refusal(array('maximum_quantity' => 4), 5));
	pg_assert_same('quantity', $refusal(array('minimum_quantity' => 2), 1));
	pg_assert_same('stock', $refusal(array('inventory' => 1, 'inventory_quantity' => 1), 2));
	pg_assert_same('currency', $refusal(array(), 1, array('currency' => 'JPY')), 'another product in another currency');
	pg_assert_same('', $refusal(array('id' => 44), 3, array('currency' => 'JPY')), 'its quantity can be');
	pg_assert_same('', $refusal(array('id' => 44, 'minimum_quantity' => 2), 1), 'the line renewed now stays allowed');
}

function test_subscription_change_writes_the_shown_amount_under_the_lock()
{
	$result = subscription_change_test_set(array(), array(), array(), 3, array(), $made);

	pg_assert_same(array('done', 3000), array($result['result'], $result['amount']));
	pg_assert_same(array('lock', array('line_answers' => '[]', 'product_id' => 45, 'quantity' => 2, 'amount' => 3000),
		array(7, 3000, date('Y-m-d', SUBSCRIPTION_CHANGE_NOW) . '; customer; 1 × #44 → 2 × #45; holds ' . date('Y-m-d', subscription_change_test_row()['next_charge_at'])), 'unlock'), array_slice($made, 0, 4));
}

function test_subscription_change_writes_nothing_it_did_not_show()
{
	$refused = array(
		'another amount'     => array('amount', array(), array(), array('amount' => 2999), 3),
		'another day'        => array('amount', array(), array(), array('day' => '2020-01-01'), 3),
		'another customer'   => array('not_found', array(), array(), array(), 4),
		'nobody'             => array('not_found', array(), array(), array(), 0),
		'a product not sold' => array('product', array('product_id' => 99), array(), array(), 3),
		'no pieces'          => array('quantity', array('quantity' => 0), array(), array(), 3),
		'due today'          => array('today', array(), array('next_charge_at' => SUBSCRIPTION_CHANGE_NOW + 60), array(), 3),
		'nothing new'        => array('same', array('product_id' => 44, 'quantity' => 1), array(), subscription_change_test_shown(subscription_change_test_row(), 1200, false, true), 3),
		'no state'           => array('amount', array(), array(), array('state' => ''), 3),
	);

	foreach ($refused as $name => $c) {
		pg_assert_same($c[0], subscription_change_test_set($c[1], $c[2], $c[3], $c[4], array(), $made)['result'], $name);
		pg_assert_same(array('lock', 'unlock'), $made, $name . ': nothing written');
	}

	pg_assert_same('busy', subscription_change_test_set(array(), array(), array(), 3, array('lock' => function () { return false; }), $made)['result']);
	pg_assert_same(array(), $made, 'a renewal holds the lock');
	pg_assert_same('gone', subscription_change_test_set(array(), array(), array(), 3, array('quote' => function () { return null; }), $made)['result'], 'no renewal could charge it');
	pg_assert_same('busy', subscription_change_test_set(array(), array(), array(), 3, array('write' => function () { return false; }), $made)['result']);
	pg_assert_same(array('lock', 'unlock'), $made, 'the row moved: no event');
}

function test_subscription_change_of_the_answers_alone_keeps_the_amount()
{
	$answers = array(array('field_id' => 8, 'name' => 'grind', 'type' => 'standard', 'data' => 'Espresso', 'unit' => 1));
	$result = subscription_change_test_set(array('product_id' => 44, 'quantity' => 1, 'answers' => $answers), array(), subscription_change_test_shown(subscription_change_test_row(), 1200, false, true), 3, array(), $made);

	pg_assert_same(array('done', 1200), array($result['result'], $result['amount']));
	pg_assert_same(array('line_answers' => json_encode($answers)), $made[1], 'no amount, product or quantity');
	pg_assert_same(0, $made[2][1], 'no price is agreed to, so an increase told before stays told');

	pg_assert_same('same', subscription_change_test_set(array('product_id' => 44, 'quantity' => 1, 'answers' => $answers), array('line_answers' => json_encode($answers)),
		subscription_change_test_shown(subscription_change_test_row(array('line_answers' => json_encode($answers))), 1200, false, true))['result']);
}

function test_subscription_change_history_detail()
{
	$own = pg_subscription_change_detail('2027-01-15', null, 'customer', '');
	pg_assert_same('2027-01-15; customer', $own);
	pg_assert_same(array('who' => 'customer', 'lines' => ''), pg_subscription_change_detail_parts('changed', $own));
	pg_assert_same(null, pg_subscription_change_detail_parts('renewed', $own));

	$detail = pg_subscription_change_detail('2027-01-15', array('price' => 1500), 'customer', '1 × #44 → 2 × #45');
	pg_assert_same('1 × #44 → 2 × #45', pg_subscription_change_detail_parts('changed', $detail)['lines']);

	// The day its amount is held for is no part of the goods, and is never cut off.
	$detail = pg_subscription_change_detail('2027-01-15', array('price' => 1500), str_repeat('ş', 300), str_repeat('9', 200), '2027-01-20');
	pg_assert_same(array(255, '; holds 2027-01-20'), array(mb_strlen($detail), substr($detail, -18)));
	$detail = pg_subscription_change_detail('2027-01-15', array('price' => 1500), 'customer', '1 × #44 → 2 × #45', '2027-01-20');
	pg_assert_same(array('who' => 'customer', 'lines' => '1 × #44 → 2 × #45'), pg_subscription_change_detail_parts('changed', $detail));
	pg_assert_same('2027-01-15', pg_subscription_notice_parts($detail)['date'], 'the price functions read the day');
}

function subscription_change_test_fields()
{
	$field = array('label' => '', 'required' => 0, 'maxlength' => 0, 'multiple' => 0, 'size' => 0, 'default_value' => '');

	return array(
		array('id' => 8, 'name' => 'grind', 'label' => 'Grind', 'type' => 'pick list', 'required' => 1) + $field,
		array('id' => 9, 'name' => 'note', 'type' => 'text box') + $field,
	);
}

function test_subscription_change_answers_are_checked_as_in_the_cart()
{
	$options = array(8 => array(array('name' => 'Whole bean', 'value' => 'bean'), array('name' => 'Espresso', 'value' => 'espresso')));
	$posted = function (array $post) use ($options) {
		return pg_subscription_change_answers_posted(subscription_change_test_fields(), $options, 7, 2, $post);
	};
	$name = 'order_item_7_quantity_number_%d_form_field_%d';

	$good = $posted(array(sprintf($name, 1, 8) => 'bean', sprintf($name, 1, 9) => ' For <Ada> ', sprintf($name, 2, 8) => 'espresso'));
	pg_assert_same(array(), $good['errors']);
	pg_assert_same(array(array(8, 'bean', 1), array(9, 'For <Ada>', 1), array(8, 'espresso', 2), array(9, '', 2)), array_map(function ($answer) {
		return array($answer['field_id'], $answer['data'], $answer['unit']);
	}, $good['answers']));

	pg_assert_same(1, count($posted(array(sprintf($name, 1, 8) => 'bean'))['errors']), 'the second piece\'s grind is missing');
	pg_assert_same(1, count($posted(array(sprintf($name, 1, 8) => 'bean', sprintf($name, 2, 8) => 'forged'))['errors']), 'a choice the list does not have');
	pg_assert_same(1, count($posted(array('order_item_8_quantity_number_1_form_field_8' => 'bean'))['errors']), 'another subscription\'s names are not read');
}

function test_subscription_change_answers_follow_to_the_other_product_by_name()
{
	$answers = array(
		array('field_id' => 1, 'name' => 'Grind', 'data' => 'bean', 'unit' => 1),
		array('field_id' => 2, 'name' => 'colour', 'data' => 'red', 'unit' => 1),
		array('field_id' => 9, 'name' => 'old name', 'data' => 'Ada', 'unit' => 0),
	);

	pg_assert_same(array(array(8, 'bean', 1), array(9, 'Ada', 1)), array_map(function ($row) {
		return array($row['form_field_id'], $row['data'], $row['quantity_number']);
	}, pg_subscription_change_answers_dealt($answers, subscription_change_test_fields())));
}

function test_subscription_change_form_escapes_and_sends_what_it_shows()
{
	pg_assert_same('', pg_subscription_change_account_html(array('offered' => false), 7, 'Box', '/a', '/account', 't'));
	pg_assert_contains('href="/account?change_subscription=7#pg-subscription-change-7"', pg_subscription_change_account_html(array('offered' => true), 7, 'Box', '/a', '/account', 't'));

	$form = array('products' => array(44 => 'Box <b>', 45 => 'Tin'), 'product' => 45, 'quantity' => 2, 'refusal' => '', 'summary' => 'New <i>', 'lines' => array('Tax <u>'), 'blocks' => array(),
		'saves' => true, 'amount' => 3000, 'day' => '2027-01-20', 'state' => 'ab"12');
	$html = pg_subscription_change_account_html(array('offered' => true, 'form' => $form), 7, 'Box <b>', '/a', '/account', 'to"ken');

	foreach (array('name="amount" value="3000"', 'name="day" value="2027-01-20"', 'name="state" value="ab&quot;12"', 'name="product" value="45"', 'name="quantity" value="2"', 'value="to&quot;ken"', '<option value="45" selected>') as $part) {
		pg_assert_contains($part, $html);
	}

	foreach (array('<b>', '<i>', '<u>') as $raw) {
		pg_assert_false(strpos($html, $raw), 'escaped');
	}

	pg_assert_false(strpos(pg_subscription_change_account_html(array('offered' => true, 'form' => array('refusal' => 'No') + $form), 7, 'Box', '/a', '/account', 't'), 'name="amount"'), 'a refused line cannot be saved');
}

// After a change to three the amount alone would hint at it.
function test_subscription_says_how_many_it_renews()
{
	pg_assert_same('', pg_subscription_quantity_text('1'), 'a single one as before');
	pg_assert_same('', pg_subscription_quantity_text(0), 'not known');
	pg_assert_contains('3', pg_subscription_quantity_text('3'));
	pg_assert_contains(h(pg_subscription_quantity_text(3)), pg_subscription_operator_product_html(array('product_name' => 'Box', 'product_code' => 'B', 'line_quantity' => '3')));
	pg_assert_same('Box', pg_subscription_operator_product_html(array('product_name' => 'Box', 'product_code' => 'Box', 'line_quantity' => '1')));
}

// The shop may send no mail about a change, so the page says all of it.
function test_subscription_change_saved_names_the_line_the_day_and_the_charge()
{
	$row = array('next_charge_at' => mktime(12, 0, 0, 1, 9, 2027), 'currency' => 'USD');
	$text = pg_subscription_change_done_text($row, 'Dark Roast', 3, 8116);

	pg_assert_contains('3 × Dark Roast', $text);
	pg_assert_contains(_pg_sw_short_date($row['next_charge_at'], pg_sw_default_date_format('date')), $text);
	pg_assert_contains(pg_money_figure(81.16, 'USD') . ' USD', $text);
}

// One mail a written change, once the renewal's lock is let go; none for a
// change that is refused.
function test_subscription_change_mails_the_customer()
{
	subscription_change_test_set(array(), array(), array(), 3, array(), $made);
	pg_assert_same(array('unlock', array('mail' => array(7, 55, 'changed', 'active', 'active'))), array_slice($made, -2));

	pg_assert_same('amount', subscription_change_test_set(array(), array(), array('amount' => 1), 3, array(), $made)['result']);
	pg_assert_same(array('lock', 'unlock'), $made);

	pg_assert_same('subscription_updated', pg_subscription_mail_action('changed', 'active', 'active'));
	pg_assert_same('', pg_subscription_webhook_event('changed', 'active', 'active'), 'no webhook of another event\'s name');

	require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	pg_assert_contains('$commerce_options[lang(\'Subscription Changed\')] = \'subscription_updated\';', str_replace('\\$', '$', $form), 'offered in the form');
}

// The customer agrees by saving. The shop cannot agree for them, so dearer
// goods go out at the old amount until the new one was told in time.
function test_subscription_change_by_the_shop_tells_a_rise_first()
{
	$soon = subscription_change_test_row();
	$later = subscription_change_test_row(array('next_charge_at' => SUBSCRIPTION_CHANGE_NOW + 20 * 86400));

	$at_once = array('until' => 3000, 'from' => 0, 'reason' => '', 'steps' => array(), 'ends' => false, 'holds' => date('Y-m-d', $soon['next_charge_at']));
	pg_assert_same(array('amount' => 3000, 'charged' => 3000) + $at_once, pg_subscription_change_effect($soon, 3000, false, SUBSCRIPTION_CHANGE_NOW), 'the customer');
	pg_assert_same(array('amount' => 900, 'charged' => 900, 'until' => 900) + $at_once, pg_subscription_change_effect($soon, 900, true, SUBSCRIPTION_CHANGE_NOW), 'less counts at once');

	$rise = pg_subscription_change_effect($soon, 3000, true, SUBSCRIPTION_CHANGE_NOW);
	pg_assert_same(array(1200, false), array($rise['charged'], $rise['ends']));
	pg_assert_true($rise['from'] >= SUBSCRIPTION_CHANGE_NOW + 13 * 86400, 'told two weeks before it is charged');
	pg_assert_same($later['next_charge_at'], pg_subscription_change_effect($later, 3000, true, SUBSCRIPTION_CHANGE_NOW)['from'], 'a charge that far away takes it');
}

function test_subscription_change_by_the_shop_writes_the_goods_and_the_notice()
{
	$row = subscription_change_test_row();
	$set = function (array $io, &$made) use ($row) {
		$made = array();

		return pg_subscription_change_set(7, null, array('product_id' => 45, 'quantity' => 2, 'answers' => null), subscription_change_test_shown($row, 3000, true),
			'operator: ayse (#5)', subscription_change_test_io($row, $made, $io), SUBSCRIPTION_CHANGE_NOW);
	};
	$result = $set(array(), $made);

	pg_assert_same('done', $result['result']);
	pg_assert_same(array(45, 2, 1200), array($made[1]['product_id'], $made[1]['quantity'], $made[1]['amount']), 'the goods at once, the amount as it was');
	pg_assert_same(1200, $made[2][1], 'its own event');
	pg_assert_same(array('notice' => array(3000, date('Y-m-d', $result['effect']['from']) . '; stands')), $made[3]);
	pg_assert_same(array('mail' => array(7, 55, 'changed', 'active', 'active')), $made[5], 'one mail');

	$set(array('mails' => function () { return false; }), $made);
	pg_assert_same(array('mail' => array(7, 56, 'price_notice', 'active', 'active')), $made[5], 'the price mail when the shop sends none about a change');
	pg_assert_same(array(array('mail' => array(7, 55, 'changed', 'active', 'active'))), array_slice($made, 6), 'the change too, for a flow that mails nobody');

	// A flow stands in for the profile only when it mails at every run.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
	$flow = function ($edges) {
		return array('nodes' => array(
			array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'subscription.updated')),
			array('id' => 'asks', 'kind' => 'condition', 'config' => array()),
			array('id' => 'mail', 'kind' => 'email', 'config' => array('recipient' => 'record_person', 'page_id' => 0))), 'edges' => $edges);
	};

	foreach (array(
		array(array(array('from' => 'start', 'to' => 'asks', 'on' => 'next'), array('from' => 'asks', 'to' => 'mail', 'on' => 'yes')), array('price_notice', 'changed')),
		array(array(array('from' => 'start', 'to' => 'mail', 'on' => 'next')), array('changed')),
	) as $case) {
		$graph = $flow($case[0]);
		$set(array('mails' => function () use ($graph) { return pg_event_flow_mails_of($graph, 'subscription.updated', array(), true); }), $made);
		$told = array();

		foreach ($made as $step) {
			if (isset($step['mail'])) {
				$told[] = $step['mail'][2];
			}
		}

		pg_assert_same($case[1], $told, (count($case[1]) === 2) ? 'behind a condition: the price mail goes as well' : 'at every run: one mail');
	}
}

// Asked for without the screen: what is not given stays, by the field.
function test_subscription_change_shop_answers_keep_what_is_not_given()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

	$fields = array(
		array('id' => 8, 'name' => 'grind', 'type' => 'pick list', 'multiple' => 0),
		array('id' => 9, 'name' => 'extras', 'type' => 'check box', 'multiple' => 0),
		array('id' => 10, 'name' => 'read', 'type' => 'information', 'multiple' => 0),
	);
	$dealt = array(
		array('form_field_id' => 8, 'data' => 'bean', 'quantity_number' => 1),
		array('form_field_id' => 9, 'data' => 'a', 'quantity_number' => 1),
		array('form_field_id' => 9, 'data' => 'b', 'quantity_number' => 1),
	);
	$name = 'order_item_7_quantity_number_';

	pg_assert_same(array($name . '1_form_field_8' => 'bean', $name . '1_form_field_9' => array('a', 'b')), pg_subscription_change_shop_answers($fields, $dealt, array(), 7, 2)['post']);

	$given = pg_subscription_change_shop_answers($fields, $dealt, array(array('field_id' => 8, 'unit' => 2, 'value' => 'fine'), array('field_id' => 9, 'value' => 'c')), 7, 2);
	pg_assert_same(array(), $given['errors']);
	pg_assert_same(array('fine', array('c'), 'bean'), array($given['post'][$name . '2_form_field_8'], $given['post'][$name . '1_form_field_9'], $given['post'][$name . '1_form_field_8']));

	pg_assert_same(3, count(pg_subscription_change_shop_answers($fields, $dealt, array(array('field_id' => 10, 'value' => 'x'), array('field_id' => 8, 'unit' => 3, 'value' => 'x'), array('field_id' => 99, 'value' => 'x')), 7, 2)['errors']), 'no field of the product, or no such piece');
}

// An answer that does not say what it is changes nothing: a list was kept as
// the word Array, one without a value emptied the answer, and of two for a
// field that takes one the first was dropped without a word.
function test_subscription_change_shop_answers_refuse_what_is_no_answer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

	$fields = array(
		array('id' => 8, 'name' => 'engraving', 'label' => 'Engraving', 'type' => 'text box', 'multiple' => 0),
		array('id' => 9, 'name' => 'extras', 'label' => 'Extras', 'type' => 'check box', 'multiple' => 0),
	);
	$dealt = array(array('form_field_id' => 8, 'data' => 'Deniz', 'quantity_number' => 1));
	$name = 'order_item_7_quantity_number_1_form_field_';

	foreach (array('a list' => array('field_id' => 8, 'value' => array('Ada')), 'no value' => array('field_id' => 8), 'yes or no' => array('field_id' => 8, 'value' => true),
		'a text' => 'Ada', 'a list as the field' => array('field_id' => array(8), 'value' => 'Ada'), 'a list as the piece' => array('field_id' => 8, 'unit' => array(1), 'value' => 'Ada')) as $what => $answer) {
		$got = pg_subscription_change_shop_answers($fields, $dealt, array($answer), 7, 1);
		pg_assert_same(array(lang('Each answer must be an object of {field_id, value}.')), $got['errors'], $what);
		pg_assert_same('Deniz', $got['post'][$name . '8'], $what . ': the stored answer stays');
	}

	$twice = pg_subscription_change_shop_answers($fields, $dealt, array(array('field_id' => 8, 'value' => 'Ada'), array('field_id' => 8, 'value' => 'Can')), 7, 1);
	pg_assert_same(array(lang(array('string' => 'The field {var:1} takes one answer and was sent more than once.', 'vars' => 'Engraving'))), $twice['errors']);

	$fine = pg_subscription_change_shop_answers($fields, $dealt, array(array('field_id' => 8, 'value' => null), array('field_id' => 9, 'value' => 'a'), array('field_id' => 9, 'value' => 5)), 7, 1);
	pg_assert_same(array(array(), '', array('a', '5')), array($fine['errors'], $fine['post'][$name . '8'], $fine['post'][$name . '9']), 'null empties it, several choices are several');
}

// A day is written one way, whatever order the site shows dates in: 03.02.2027
// was read as 2 March where the site writes the month first.
function test_subscription_change_shop_answers_take_a_day_one_way()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

	$fields = array(
		array('id' => 8, 'name' => 'until', 'label' => 'Until', 'type' => 'date', 'multiple' => 0),
		array('id' => 9, 'name' => 'when', 'label' => 'When', 'type' => 'date and time', 'multiple' => 0),
	);
	$errors = function ($field_id, $value) use ($fields) {
		return pg_subscription_change_shop_answers($fields, array(array('form_field_id' => 9, 'data' => '2027-02-03 14:30:00', 'quantity_number' => 1)), array(array('field_id' => $field_id, 'value' => $value)), 7, 1)['errors'];
	};

	foreach (array('2027-02-03', '', null) as $value) {
		pg_assert_same(array(), $errors(8, $value), var_export($value, true));
	}

	pg_assert_same(array(), $errors(9, '2027-02-03 14:30'));

	foreach (array('03.02.2027', '02/03/2027', '3 February 2027') as $value) {
		pg_assert_same(array(lang(array('string' => '{var:1} must be a day in YYYY-MM-DD form.', 'vars' => array('Until')))), $errors(8, $value), $value);
		pg_assert_same(1, count($errors(9, $value . ' 14:30')), $value . ' with a time');
	}
}

// The rehearsal said "changed" of answers that already stood, and the real
// call then that nothing had changed.
function test_subscription_change_shop_answers_sent_again_change_nothing()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

	$answers = array(array('field_id' => 8, 'name' => 'grind', 'type' => 'standard', 'data' => 'bean', 'unit' => 1));
	$row = subscription_change_test_row(array('line_answers' => json_encode($answers)));

	pg_assert_same('same', pg_subscription_change_shop_result($row, true, $answers), 'the answers that stand');
	pg_assert_same('same', pg_subscription_change_shop_result($row, true, null), 'none given');
	pg_assert_same('', pg_subscription_change_shop_result($row, false, $answers), 'other goods');
	pg_assert_same('', pg_subscription_change_shop_result($row, true, array(array('data' => 'fine') + $answers[0])), 'another answer');
	pg_assert_same('', pg_subscription_change_shop_result(subscription_change_test_row(), true, $answers), 'the first order\'s are still read: the write keeps them on the subscription');

	// As the write itself decides it.
	$made = array();
	$io = subscription_change_test_io($row, $made);
	pg_assert_same('same', pg_subscription_change_set(7, null, array('product_id' => 44, 'quantity' => 1, 'answers' => $answers), subscription_change_test_shown($row, 1200, true, true), 'api: Shop (#5)', $io, SUBSCRIPTION_CHANGE_NOW)['result']);
}


// The row after a change written through the stand-ins, its events in told.
function subscription_change_test_changed($row, $amount, $who = 'operator: ayse (#5)')
{
	$made = array();
	$now = SUBSCRIPTION_CHANGE_NOW;
	$io = subscription_change_test_io($row, $made, array('quote' => function () use ($amount) { return array('amount' => $amount, 'today' => array('price' => $amount, 'rate' => 0.0)); }));
	$result = pg_subscription_change_set(7, null, array('product_id' => 45, 'quantity' => 1, 'answers' => null), subscription_change_test_shown($row, $amount, $who !== 'customer'), $who, $io, $now);
	pg_assert_same('done', $result['result']);

	$events = $row['told'];

	foreach ($made as $one) {
		if (is_array($one) && isset($one['notice'])) {
			array_unshift($events, array('amount' => $one['notice'][0], 'detail' => $one['notice'][1]));
		} elseif (is_array($one) && isset($one[2])) {
			array_unshift($events, array('amount' => $one[1], 'detail' => $one[2]));
		}
	}

	return array('amount' => $made[1]['amount'], 'told' => $events) + $row;
}

// What is charged on each charge day of the next months, read from the events
// as the renewal reads it.
function subscription_change_test_charges($row, $amount, $who = 'operator: ayse (#5)')
{
	return subscription_change_test_months(subscription_change_test_changed($row, $amount, $who));
}

function subscription_change_test_months($row)
{
	$after = $row;
	$events = $row['told'];
	$charges = array();
	$at = $row['next_charge_at'];
	$left = pg_subscription_renewal_payments_left($row, $row, $row['renewed_count']);

	for ($count = 0; ($count < 4) && ($count !== $left); $count++) {
		$after['amount'] = pg_subscription_price_due($after, $events, $at, 'USD') ?: $after['amount'];
		$charges[] = $after['amount'];
		$at = pg_subscription_price_series_after($row, $row, $at);
	}

	return $charges;
}

function subscription_change_test_told_row(array $told, array $over = array())
{
	$notices = array();

	foreach ($told as $charge => $amount) {
		$at = subscription_change_test_row()['next_charge_at'];

		for ($step = 0; $step < $charge; $step++) {
			$at = pg_subscription_price_series_after(subscription_change_test_row(), array(), $at);
		}

		array_unshift($notices, array('amount' => $amount, 'detail' => date('Y-m-d', $at)));
	}

	return subscription_change_test_row(array('amount' => 2000, 'told' => $notices) + $over);
}

// What the customer was told for a day is charged on that day, whatever the
// shop puts in the place of the goods; more waits for its own notice.
function test_subscription_change_by_the_shop_keeps_what_was_told()
{
	$cases = array(
		'a decrease, then goods between the two' => array(array(1500), 1800, array(1500, 1800, 1800, 1800)),
		'a decrease, then dearer goods'          => array(array(1500), 3000, array(1500, 3000, 3000, 3000)),
		'a decrease, then cheaper goods'         => array(array(1500), 1200, array(1200, 1200, 1200, 1200)),
		'a rise, then dearer goods'              => array(array(2500), 3000, array(2500, 3000, 3000, 3000)),
		'a rise, then goods below it'            => array(array(2500), 2200, array(2200, 2200, 2200, 2200)),
		'a later rise, then dearer goods'        => array(array(1 => 2500), 3000, array(2000, 2500, 3000, 3000)),
		'a later rise to the same amount'        => array(array(1 => 2500), 2500, array(2000, 2500, 2500, 2500)),
		'a later decrease, then goods between'   => array(array(1 => 1500), 1800, array(1800, 1500, 1800, 1800)),
		'a decrease and a later rise'            => array(array(1500, 1800), 3000, array(1500, 1800, 3000, 3000)),
		'nothing told'                           => array(array(), 3000, array(2000, 3000, 3000, 3000)),
	);

	foreach ($cases as $name => $c) {
		pg_assert_same($c[2], subscription_change_test_charges(subscription_change_test_told_row($c[0]), $c[1]), $name);
	}

	pg_assert_same(array(3000, 3000, 3000, 3000), subscription_change_test_charges(subscription_change_test_told_row(array(1500)), 3000, 'customer'), 'the customer agrees by saving');

	// The payments end before the new amount could begin.
	$short = subscription_change_test_told_row(array(1500), array('recurring_number_of_payments' => 2, 'renewed_count' => 0));
	pg_assert_same(array(1500), array_values(array_unique(subscription_change_test_charges($short, 1800))));
	pg_assert_true(pg_subscription_change_effect($short, 1800, true, SUBSCRIPTION_CHANGE_NOW)['ends']);
	$short = subscription_change_test_told_row(array(1 => 2500), array('recurring_number_of_payments' => 3));
	pg_assert_same(array(2000, 2500), subscription_change_test_charges($short, 3000), 'the told rise is the last');
	$after = array('told' => array(array('amount' => 2500, 'detail' => $short['told'][0]['detail'] . '; stands'), array('amount' => 2000, 'detail' => date('Y-m-d', SUBSCRIPTION_CHANGE_NOW) . '; operator; x'))) + $short;
	pg_assert_same(null, pg_subscription_price_notice_plan($after, array('price' => '2500', 'quantity' => '1', 'tax_total' => '0') + $after, 3000, 2500, SUBSCRIPTION_CHANGE_NOW, 'USD', $after['told']), 'no notice of an amount never reached');

	// Skipped meanwhile, a told rise is not charged before its day.
	$effect = pg_subscription_change_effect(subscription_change_test_told_row(array(2500)), 3000, true, SUBSCRIPTION_CHANGE_NOW);
	pg_assert_same(array(2000, 2500), array($effect['charged'], $effect['until']));
}

// What a change said of the next charge holds through what comes after it.
function test_subscription_change_holds_its_day_through_a_later_change()
{
	$told = subscription_change_test_told_row(array(1500), array('next_charge_at' => SUBSCRIPTION_CHANGE_NOW + 20 * 86400));
	$told['told'][0]['detail'] = date('Y-m-d', $told['next_charge_at']);
	$none = array('told' => array()) + $told;
	$changed = function ($row, array $steps, $who = 'operator: ayse (#5)') {
		foreach ($steps as $amount) {
			$row = subscription_change_test_changed($row, $amount, $who);
		}

		return $row;
	};
	$priced = function ($row, $price) {
		$plan = pg_subscription_price_notice_plan($row, array('price' => (string) $price, 'quantity' => '1', 'tax_total' => '0') + $row, $price, $row['told'][0]['amount'], SUBSCRIPTION_CHANGE_NOW, 'USD', $row['told']);
		pg_assert_same($price, $plan['amount'] ?? null);

		return array('told' => array_merge(array($plan), $row['told'])) + $row;
	};

	pg_assert_same(array(1500, 3000, 3500, 3500), subscription_change_test_months($priced($changed($told, array(3000)), 3500)), 'the new goods grow dearer');
	pg_assert_same(array(1500, 3000, 3000, 3000), subscription_change_test_months($changed($told, array(1500, 3000))), 'goods at the told amount, then dearer ones');
	pg_assert_same(array(1500, 3000, 3000, 3000), subscription_change_test_months($changed($told, array(6000, 3000))));
	pg_assert_same(array(1500), subscription_change_test_months($changed(array('recurring_number_of_payments' => 2) + $told, array(6000, 3000))), 'said to stay to the end, one payment left');
	pg_assert_same(array(1000, 3000, 3000, 3000), subscription_change_test_months($changed($none, array(1000, 3000))), 'cheaper goods, then dearer ones');
	pg_assert_same(array(3000, 3500, 3500, 3500), subscription_change_test_months($priced($changed($none, array(3000)), 3500)), 'a rise the change told, then a dearer price');
	pg_assert_same(array(2500, 2500, 2500, 2500), subscription_change_test_months($priced($changed($none, array(3000)), 2500)), 'a lower price counts instead of it');
	pg_assert_same(array(1000, 1200, 1200, 1200), subscription_change_test_months($priced($changed($none, array(1000)), 1200)));
	pg_assert_same(array(1500, 1800, 1800, 1800), subscription_change_test_months($priced($changed($none, array(1500), 'customer'), 1800)), 'the amount the customer agreed to');

	// Three changes and two price runs: said once, 15.00 is what that day takes.
	$row = $priced($changed($priced($changed($told, array(3000)), 3500), array(6000)), 6500);
	pg_assert_same(array(1500, 2800, 2800, 2800), subscription_change_test_months($changed($row, array(2800))));
	$row = $priced($changed($priced($changed($none, array(1000)), 1200), array(3000)), 3300);
	pg_assert_same(array(1000, 1200, 3000, 3300), subscription_change_test_months($changed($row, array(4000))));

	// A rise told and then taken back by a second notice: today's amount was
	// said for that day.
	$back = array('told' => array(array('amount' => 2000) + $told['told'][0], array('amount' => 2500) + $told['told'][0])) + $told;
	pg_assert_same(array(2000, 3000, 3000, 3000), subscription_change_test_months($changed($back, array(3000))), 'told to stay, then dearer goods');
	pg_assert_same(array(1800, 1800, 1800, 1800), subscription_change_test_months($changed($back, array(1800))));

	// The day it was told for is skipped: it goes with the charge the change names.
	$skipped = function ($amount) use ($told) {
		$row = array('next_charge_at' => SUBSCRIPTION_CHANGE_NOW + 50 * 86400) + $told;
		$row['told'][0]['amount'] = $amount;

		return $row;
	};
	$row = $changed($skipped(2500), array(2500));
	pg_assert_same(date('Y-m-d', $row['next_charge_at']) . '; stands', $row['told'][0]['detail']);
	pg_assert_same(array(2500, 3000, 3000, 3000), subscription_change_test_months($priced($row, 3000)), 'goods at the told amount, then a dearer price');
	pg_assert_same(array(2500, 3000, 3500, 3500), subscription_change_test_months($priced($changed($skipped(2500), array(3000)), 3500)), 'dearer goods, then a dearer price');
	pg_assert_same(array(1500, 3000, 3000, 3000), subscription_change_test_months($changed($skipped(1500), array(1500, 3000))), 'a decrease');
	$effect = pg_subscription_change_effect($skipped(2500), 2000, true, SUBSCRIPTION_CHANGE_NOW, true);
	pg_assert_same(date('Y-m-d', SUBSCRIPTION_CHANGE_NOW + 20 * 86400), date('Y-m-d', $effect['from']), 'the answers alone move no day');

	// Lower still counts at once, and the customer always agrees by saving.
	pg_assert_same(array(900, 900, 900, 900), subscription_change_test_months($changed($told, array(3000, 900))));
	pg_assert_same(array(800, 800, 800, 800), subscription_change_test_months($priced($changed($none, array(1000)), 800)));
	pg_assert_same(array(6000, 6000, 6000, 6000), subscription_change_test_months($changed($none, array(3000, 6000), 'customer')));

	// Nothing is held any more once the day has come.
	$row = $changed($none, array(1000));
	pg_assert_same(array(), pg_subscription_price_open_notices(1000, $row['told'], date('Y-m-d', $row['next_charge_at'])));
}

function test_subscription_change_says_what_was_told()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

	$words = function (array $told, $amount, array $over = array(), $same = false) {
		$row = subscription_change_test_told_row($told, $over);

		return implode(' ', pg_subscription_change_shop_words($row, pg_subscription_change_effect($row, $amount, true, SUBSCRIPTION_CHANGE_NOW, $same), '1 × Box'));
	};
	$money = function ($amount) { return pg_money_figure($amount, 'USD') . ' USD'; };

	pg_assert_contains($money(15), $words(array(1500), 1800), 'what is charged until then');
	pg_assert_false(strpos($words(array(1500), 1800), $money(20)), 'not the amount before the told one');
	$both = $words(array(1 => 2500), 3000);

	foreach (array(20, 25, 30) as $amount) {
		pg_assert_contains($money($amount), $both);
	}

	// The answers alone: what was told is said.
	$effect = pg_subscription_change_effect(subscription_change_test_told_row(array(1 => 2500)), 2000, true, SUBSCRIPTION_CHANGE_NOW, true);
	pg_assert_same(array(2500, 2000, true), array($effect['amount'], $effect['until'], $effect['from'] > 0));

	// A day that has passed is not named.
	$paused = $words(array(), 1800, array('status' => 'paused', 'next_charge_at' => time() - 40 * 86400));
	pg_assert_contains(lang(array('string' => '{var:1} from the first renewal after the subscription is resumed.', 'vars' => array('1 × Box'))), $paused);
	$row = subscription_change_test_row(array('status' => 'paused', 'next_charge_at' => time() - 40 * 86400));
	pg_assert_contains(lang(array('string' => 'New amount from the first renewal after you resume it: {var:1}', 'vars' => array($money(30)))),
		pg_subscription_change_words($row, 'Box', 1, array('amount' => 3000, 'tax' => 0), false)[0]);

	// The customer sees the amount they would have had.
	$row = subscription_change_test_told_row(array(1500), array('next_charge_at' => time() + 5 * 86400));
	$row['told'][0]['detail'] = date('Y-m-d', $row['next_charge_at']);
	pg_assert_contains($money(15), implode(' ', pg_subscription_change_words($row, 'Tin', 1, array('amount' => 1800, 'tax' => 0), false)[1]));
}

// A page left open never undoes what was changed since.
function test_subscription_change_is_refused_once_what_was_shown_moved()
{
	$answers = array(array('field_id' => 8, 'name' => 'grind', 'type' => 'standard', 'data' => 'Espresso', 'unit' => 1));
	$save = function ($seen, $now, array $asked, $amount, $same) use ($answers) {
		$made = array();
		$result = pg_subscription_change_set(7, null, $asked + array('answers' => $answers), subscription_change_test_shown($seen, $amount, true, $same), 'operator: ayse (#5)',
			subscription_change_test_io($now, $made, array('quote' => function () use ($amount) { return array('amount' => $amount, 'today' => array('price' => $amount, 'rate' => 0.0)); })), SUBSCRIPTION_CHANGE_NOW);
		pg_assert_same(($result['result'] === 'done'), in_array('lock', $made, true) && (count($made) > 2));

		return $result['result'];
	};
	$open = subscription_change_test_row(array('amount' => 2000));
	$goods = array('product_id' => 45, 'quantity' => 1, 'change_product_id' => 45);
	$a = array('product_id' => 44, 'quantity' => 1);
	$b = array('product_id' => 45, 'quantity' => 1);

	pg_assert_same('done', $save($open, $open, $a, 2000, true));
	pg_assert_same('amount', $save($open, $goods + $open, $a, 2000, true), 'the customer took other goods at the same price');
	pg_assert_same('amount', $save($open, array('product_id' => 46, 'change_product_id' => 46, 'amount' => 3000) + $open, $b, 2000, false), 'the customer agreed to dearer goods');
	pg_assert_same('amount', $save($open, array('amount' => 3000) + $goods + $open, array('product_id' => 45, 'quantity' => 2), 6000, false), 'another amount until the new one begins');
	pg_assert_same('amount', $save($open, array('line_answers' => '[]') + $open, $b, 2000, false), 'other answers');
	pg_assert_same('amount', $save($open, array('told' => array(array('amount' => 1500, 'detail' => date('Y-m-d', $open['next_charge_at'])))) + $open, $b, 2000, false), 'a price told since');
}

// A request that ends between them would leave a dearer line no one was told of.
function test_subscription_change_line_history_and_notice_are_written_as_one()
{
	$row = array('amount' => 2000) + subscription_change_test_row();
	$made = array();
	$result = pg_subscription_change_set(7, null, array('product_id' => 45, 'quantity' => 2, 'answers' => null), subscription_change_test_shown($row, 3000, true),
		'operator: ayse (#5)', subscription_change_test_io($row, $made, array('together' => function ($write) use (&$made) {
			$made[] = 'begin';
			$answer = $write();
			$made[] = 'commit';

			return $answer;
		})), SUBSCRIPTION_CHANGE_NOW);
	pg_assert_same('done', $result['result']);
	$kinds = array_map(function ($one) {
		return is_string($one) ? $one : (isset($one['mail']) ? 'mail' : (isset($one['notice']) ? 'notice' : (isset($one['product_id']) ? 'row' : 'event')));
	}, $made);
	pg_assert_same(array('lock', 'begin', 'row', 'event', 'notice', 'commit', 'unlock', 'mail'), $kinds);
}
