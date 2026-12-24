<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order that charges nothing today and saves its card
 * (includes/fn/subscription_card_saved.php): what the first renewal will
 * charge and when, and the sentences that say so.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_saved.php');

function subscription_card_saved_test_line(array $changes = array())
{
	return $changes + array(
		'order_item_id' => '7', 'product_id' => '3', 'product' => 'Box', 'recurring' => '1', 'price' => '10000', 'quantity' => '1',
		'tax_total' => '2000', 'tax_rate' => '20.000', 'product_price' => '10000', 'selection_type' => 'checkbox',
		'recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => '0', 'recurring_start_date' => '2027-01-31',
		'payment_period' => 'Monthly', 'number_of_payments' => '0', 'start_days' => '0', 'recurring_schedule_editable_by_customer' => '0');
}

// The first renewal of a line as a checkout at $now would promise it.
function subscription_card_saved_test_first(array $line, $now, $currency = 'TRY', array $notices = array(), array $row = array())
{
	$rows = pg_subscription_card_saved_rows(array($line), $currency, $now);
	$line['today'] = array('price' => $line['product_price'], 'rate' => (float) $line['tax_rate'], 'step' => 1);
	$first = isset($rows[7]) ? pg_subscription_first_renewal($row + $rows[7], $line, $notices, $now, 'TRY') : null;

	return ($first === null) ? null : array(date('Y-m-d', $first['at']), $first['amount']);
}

function test_subscription_card_saved_first_renewal_is_the_rows_own_charge()
{
	$now = mktime(15, 0, 0, 1, 31, 2027);

	pg_assert_same(array('2027-02-28', 12000), subscription_card_saved_test_first(subscription_card_saved_test_line(), $now), 'a month later, clamped, tax included');
	pg_assert_same(array('2027-02-10', 12000), subscription_card_saved_test_first(subscription_card_saved_test_line(array('recurring_start_date' => '2027-02-10')), $now), 'a later start is charged on its day');
	pg_assert_same(array('2027-02-28', 32000), subscription_card_saved_test_first(subscription_card_saved_test_line(array('quantity' => '3')), $now));

	// The same figures the subscriptions row is written with.
	$sealed = 'pgenc2:' . base64_encode(str_repeat('a', 40));
	$row = pg_subscription_row_from_order_line(array('id' => 5), array('id' => 7) + subscription_card_saved_test_line(), 'stripe', 'monthly', 'TRY', $sealed, '4242', $now);
	pg_assert_same(array('2027-02-28', 12000), array(date('Y-m-d', $row['next_charge_at']), $row['amount']));
}

// A line sold below the product's price: the daily run tells the product's
// price, which reaches the first renewal when that is far enough away.
function test_subscription_card_saved_first_renewal_follows_the_products_price()
{
	$now = mktime(15, 0, 0, 1, 31, 2027);
	$cheap = array('price' => '5000', 'tax_total' => '1000');

	pg_assert_same(array('2027-02-28', 12000), subscription_card_saved_test_first(subscription_card_saved_test_line($cheap), $now));
	pg_assert_same(array('2027-02-07', 6000), subscription_card_saved_test_first(subscription_card_saved_test_line($cheap + array('recurring_payment_period' => 'Weekly')), $now), 'too near for the notice');
	pg_assert_same(array('2027-02-28', 6000), subscription_card_saved_test_first(subscription_card_saved_test_line($cheap), $now, 'EUR'), 'a market\'s order keeps its amount');
	pg_assert_same(array('2027-02-28', 6000), subscription_card_saved_test_first(subscription_card_saved_test_line($cheap + array('selection_type' => 'donation')), $now), 'a donation is the giver\'s');
}

function test_subscription_card_saved_nothing_is_promised_without_a_renewal_ahead()
{
	$now = mktime(15, 0, 0, 1, 31, 2027);
	$line = subscription_card_saved_test_line();

	pg_assert_same(null, subscription_card_saved_test_first(subscription_card_saved_test_line(array('recurring_number_of_payments' => '1')), $now), 'the order was its only payment');
	pg_assert_same(array('2027-02-10', 12000), subscription_card_saved_test_first(subscription_card_saved_test_line(array('recurring_number_of_payments' => '1', 'recurring_start_date' => '2027-02-10')), $now));
	pg_assert_same(null, subscription_card_saved_test_first(subscription_card_saved_test_line(array('price' => '0')), $now));
	pg_assert_same(null, subscription_card_saved_test_first($line, $now, 'TRY', array(), array('renewed_count' => 1)), 'the first renewal is past');
	pg_assert_same(null, subscription_card_saved_test_first($line, $now, 'TRY', array(), array('status' => 'cancelled')));
	pg_assert_same(null, subscription_card_saved_test_first($line, $now, 'TRY', array(), array('next_charge_at' => 0)), 'held');
}

function test_subscription_card_saved_schedule_the_order_will_be_placed_with()
{
	$new = subscription_card_saved_test_line(array('recurring_payment_period' => '', 'recurring_start_date' => '0000-00-00', 'payment_period' => '', 'number_of_payments' => '6', 'start_days' => '10'));
	$first = pg_subscription_card_saved_scheduled(array($new), false, '2027-01-25')[0];

	pg_assert_same(array('Monthly', 6, '2027-02-04'), array($first['recurring_payment_period'], $first['recurring_number_of_payments'], $first['recurring_start_date']), 'no page wrote one yet: the product\'s');

	$old = subscription_card_saved_test_line(array('recurring_start_date' => '2027-01-20'));
	pg_assert_same('2027-01-20', pg_subscription_card_saved_scheduled(array($old), false, '2027-01-25')[0]['recurring_start_date'], 'the preview places the order as the cart wrote it');
	pg_assert_same('2027-01-25', pg_subscription_card_saved_scheduled(array($old), true, '2027-01-25')[0]['recurring_start_date'], 'a one-page checkout writes it again');
	pg_assert_same('2027-01-20', pg_subscription_card_saved_scheduled(array(array('recurring_schedule_editable_by_customer' => '1') + $old), true, '2027-01-25')[0]['recurring_start_date'], 'the customer\'s own choice');
}

function test_subscription_card_saved_words()
{
	$money = function ($amount) { return '#' . $amount; };
	$date = function ($at) { return 'day' . $at; };
	$one = array(array('product' => 'Box', 'at' => 1, 'amount' => 100));
	$two = array_merge($one, array(array('product' => 'Tea', 'at' => 2, 'amount' => 200)));
	$list = lang(array('string' => '{var:1}: {var:2} on {var:3}', 'vars' => array('Box', '#100', 'day1'))) . '; ' . lang(array('string' => '{var:1}: {var:2} on {var:3}', 'vars' => array('Tea', '#200', 'day2')));

	pg_assert_same(lang(array('string' => 'Nothing is charged today. Your card is saved and charged {var:1} on {var:2}.', 'vars' => array('#100', 'day1'))), pg_subscription_card_saved_checkout_words($one, false, $money, $date));
	pg_assert_contains($list, pg_subscription_card_saved_checkout_words($two, false, $money, $date), 'each line its own amount and date');
	pg_assert_same(lang('Nothing is charged today. Your card is saved for the subscription.'), pg_subscription_card_saved_checkout_words(array(), false, $money, $date));
	pg_assert_same(false, strpos(pg_subscription_card_saved_checkout_words($one, true, $money, $date), 'day1'), 'the customer still chooses the schedule');

	pg_assert_contains('4242', pg_subscription_card_saved_receipt_words($one, '4242', $money, $date));
	pg_assert_contains(lang(array('string' => 'It will be charged {var:1} on {var:2}.', 'vars' => array('#100', 'day1'))), pg_subscription_card_saved_receipt_words($one, '4242', $money, $date));
	pg_assert_contains($list, pg_subscription_card_saved_receipt_words($two, '', $money, $date));
	pg_assert_same(lang('Nothing was charged when the order was placed. Your card was saved.'), pg_subscription_card_saved_receipt_words(array(), '', $money, $date));
}

function test_subscription_card_saved_order_screen_line()
{
	$said = h(lang('Card saved, nothing charged'));

	pg_assert_same('Visa ****4242', pg_subscription_card_saved_line_html(null, 'Visa ****4242'), 'any other order as before');
	pg_assert_same($said . ' · Visa ****4242', pg_subscription_card_saved_line_html(array('last4' => '4242'), 'Visa ****4242'));
	pg_assert_same($said . ' · ' . h(lang(array('string' => 'Card ending {var:1}', 'vars' => array('4242')))), pg_subscription_card_saved_line_html(array('last4' => '4242'), ''), 'the order keeps no number');
	pg_assert_same($said, pg_subscription_card_saved_line_html(array('last4' => ''), ''));
}

function test_subscription_card_saved_message_of_an_own_layout()
{
	pg_assert_same('', pg_subscription_card_saved_layout_message('A <b>', null, false), 'the generated layout prints it');
	pg_assert_same('', pg_subscription_card_saved_layout_message('A <b>', '<?=h($card_saved_text)?>', false));
	pg_assert_same('', pg_subscription_card_saved_layout_message('', 'an older layout', false));
	pg_assert_same('<p class="card_saved_message">A &lt;b&gt;</p>', pg_subscription_card_saved_layout_message('A <b>', 'an older layout', false));
	pg_assert_contains(h(lang('Credit/Debit Card')) . ': A', pg_subscription_card_saved_layout_message('A <b>', 'an older layout', true), 'other methods stand beside the card');

	foreach (array('order_preview', 'express_order') as $template) {
		pg_assert_contains('h($card_saved_text)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $template . '.php'));
	}
}

// The designed Order Preview: first in the card's own block.
function test_subscription_card_saved_stands_above_the_designed_preview_card()
{
	$input = array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(array('name' => 'name', 'value' => 'card_number'))), 'children' => array());
	$tree = array('type' => 'container', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => 'pays_by_card')), 'children' => array($input))));
	$plain = array('type' => 'container', 'props' => array(), 'children' => array($input));

	pg_assert_same(true, pg_op_add_above_card($tree, '<p>x</p>'));
	pg_assert_same('<p>x</p>', $tree['children'][0]['children'][0]['props']['html']);
	pg_assert_same(false, pg_op_add_above_card($plain, '<p>x</p>'));
}
