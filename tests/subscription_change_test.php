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
		'change_charge_sent' => 0, 'recurring_start_date' => '', 'recurring_number_of_payments' => 0, 'renewed_count' => 0), $over);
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

function subscription_change_test_set(array $asked, array $row = array(), array $shown = array(), $user_id = 3, array $io = array(), &$made = array())
{
	$row = subscription_change_test_row($row);
	$made = array();
	$asked += array('product_id' => 45, 'quantity' => 2, 'answers' => null);

	return pg_subscription_change_set(7, $user_id, $asked, $shown + array('amount' => 3000, 'day' => date('Y-m-d', $row['next_charge_at'])), 'customer',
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
		array(7, 3000, date('Y-m-d', SUBSCRIPTION_CHANGE_NOW) . '; customer; 1 × #44 → 2 × #45'), 'unlock'), array_slice($made, 0, 4));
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
		'nothing new'        => array('same', array('product_id' => 44, 'quantity' => 1), array(), array('amount' => 1200), 3),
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
	$result = subscription_change_test_set(array('product_id' => 44, 'quantity' => 1, 'answers' => $answers), array(), array('amount' => 1200), 3, array(), $made);

	pg_assert_same(array('done', 1200), array($result['result'], $result['amount']));
	pg_assert_same(array('line_answers' => json_encode($answers)), $made[1], 'no amount, product or quantity');
	pg_assert_same(0, $made[2][1], 'no price is agreed to, so an increase told before stays told');

	pg_assert_same('same', subscription_change_test_set(array('product_id' => 44, 'quantity' => 1, 'answers' => $answers), array('line_answers' => json_encode($answers)), array('amount' => 1200))['result']);
}

function test_subscription_change_history_detail()
{
	$own = pg_subscription_change_detail('2027-01-15', null, 'customer', '');
	pg_assert_same('2027-01-15; customer', $own);
	pg_assert_same(array('who' => 'customer', 'lines' => ''), pg_subscription_change_detail_parts('changed', $own));
	pg_assert_same(null, pg_subscription_change_detail_parts('renewed', $own));

	$detail = pg_subscription_change_detail('2027-01-15', array('price' => 1500), 'customer', '1 × #44 → 2 × #45');
	pg_assert_same('1 × #44 → 2 × #45', pg_subscription_change_detail_parts('changed', $detail)['lines']);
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
		'saves' => true, 'amount' => 3000, 'day' => '2027-01-20');
	$html = pg_subscription_change_account_html(array('offered' => true, 'form' => $form), 7, 'Box <b>', '/a', '/account', 'to"ken');

	foreach (array('name="amount" value="3000"', 'name="day" value="2027-01-20"', 'name="product" value="45"', 'name="quantity" value="2"', 'value="to&quot;ken"', '<option value="45" selected>') as $part) {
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

	pg_assert_same(array('amount' => 3000, 'charged' => 3000, 'from' => 0, 'ends' => false), pg_subscription_change_effect($soon, 3000, false, SUBSCRIPTION_CHANGE_NOW), 'the customer');
	pg_assert_same(array('amount' => 900, 'charged' => 900, 'from' => 0, 'ends' => false), pg_subscription_change_effect($soon, 900, true, SUBSCRIPTION_CHANGE_NOW), 'less counts at once');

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

		return pg_subscription_change_set(7, null, array('product_id' => 45, 'quantity' => 2, 'answers' => null), array('amount' => 3000, 'day' => date('Y-m-d', $row['next_charge_at'])),
			'operator: ayse (#5)', subscription_change_test_io($row, $made, $io), SUBSCRIPTION_CHANGE_NOW);
	};
	$result = $set(array(), $made);

	pg_assert_same('done', $result['result']);
	pg_assert_same(array(45, 2, 1200), array($made[1]['product_id'], $made[1]['quantity'], $made[1]['amount']), 'the goods at once, the amount as it was');
	pg_assert_same(1200, $made[2][1], 'settles what was told for the old goods');
	pg_assert_same(array('notice' => array(3000, date('Y-m-d', $result['effect']['from']))), $made[3]);
	pg_assert_same(array('mail' => array(7, 55, 'changed', 'active', 'active')), $made[5], 'one mail');

	$set(array('mails' => function () { return false; }), $made);
	pg_assert_same(array('mail' => array(7, 56, 'price_notice', 'active', 'active')), $made[5], 'the price mail when the shop sends none about a change');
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

