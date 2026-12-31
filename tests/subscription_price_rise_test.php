<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that changes the price of its running subscriptions
 * (includes/fn/subscription_renewal.php, subscription_customer_price.php):
 * the price a renewal is held against, the amount the notice mail names, who
 * is told, and the renewals one run leaves for the next.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function subscription_price_rise_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'status' => 'active', 'period' => 'monthly', 'amount' => '3992', 'currency' => 'USD', 'retry_count' => '0',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 5, 2027), 'created_at' => (string) mktime(10, 0, 0, 12, 5, 2026),
		'price' => '3992', 'quantity' => '1', 'tax_total' => '0', 'tax_rate' => '0.000', 'recurring_start_date' => '',
		'recurring_number_of_payments' => '0', 'renewed_count' => '1', 'notice_amount' => null,
	), $over);
}

// The product costs 49.90; the customer's account has 20% off, or its own
// price, or the first order's market a fixed one.
function test_subscription_customer_price()
{
	$market = pg_market_cart_state_for(3, '', 1, 'none', 'USD');
	$end99 = pg_market_cart_state_for(3, '', 1, 'end99', 'USD');

	pg_assert_same(4990, pg_subscription_customer_price_for(null, '4990', null, null), 'the shop\'s price');
	pg_assert_same(3992, pg_subscription_customer_price_for(null, '4990', null, 3992), 'the agreed price');
	pg_assert_same(4500, pg_subscription_customer_price_for($market, '4990', 4500, null), 'the market\'s fixed price');
	pg_assert_same(4999, pg_subscription_customer_price_for($end99, '4990', null, null), 'the market\'s rounding');
	pg_assert_same(3992, pg_subscription_customer_price_for($market, '4990', 4500, 3992), 'an agreed price stands over a fixed one, as in the cart');
}

// Before, the shop's own price was held against it: a customer with 20% off
// was told, and then charged, 49.90 although no price had changed.
function test_subscription_agreed_price_is_no_price_change()
{
	$now = mktime(3, 0, 0, 2, 10, 2027);
	$told = function ($price, $today) use ($now) {
		$row = subscription_price_rise_test_row(array('product_price' => (string) $price));
		$told = null;
		pg_subscription_price_notice_run_row($row, $now, array(
			'lock' => function ($id, $wait = 0) { return true; },
			'unlock' => function ($id) {},
			'notice_read' => function ($id) use ($row) { return $row; },
			'today' => function ($row) use ($today) { return ($today === null) ? null : array('price' => (string) $today, 'rate' => 0.0, 'step' => 1); },
			'event' => function ($id, $kind, $order_id, $amount, $detail, $remote = '') use (&$told) { $told = $amount . '@' . $detail; return 900; },
			'mail' => function () {},
		));

		return $told;
	};

	pg_assert_same(null, $told(4990, 3992), 'the agreed price stands');
	pg_assert_same('4792@2027-03-05', $told(5990, 4792), '20% off the new price');
	pg_assert_same('4990@2027-03-05', $told(4990, null), 'without today\'s price the product\'s counts');
}

function test_subscription_price_today_asks_the_customer_price()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$start = strpos($source, 'function pg_subscription_price_today(');
	pg_assert_contains('pg_subscription_customer_price(', substr($source, $start, strpos($source, "\n}\n", $start) - $start));
	pg_assert_contains('pg_subscription_customer_price(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_saved.php'), 'the checkout names the amount the renewal takes');
}

// 49.90, told 4.99 from 3 February by a wrong price, corrected: the mail says
// what is charged until the date it names.
function test_subscription_price_mail_names_the_amount_before_the_date()
{
	$row = subscription_price_rise_test_row(array('amount' => '4990'));
	$before = function (array $notices, array $over = array()) use ($row) {
		return pg_subscription_price_before(array_merge($row, $over), $notices, 'USD', '2027-01-12');
	};

	pg_assert_same(4990, $before(array(array('amount' => '499', 'detail' => '2027-02-03')), array('amount' => '4990')), 'the first change');
	pg_assert_same(499, $before(array(array('amount' => '4990', 'detail' => '2027-03-03'), array('amount' => '499', 'detail' => '2027-02-03'))), 'after a told decrease');
	pg_assert_same(4990, $before(array(array('amount' => '5500', 'detail' => '2027-03-03'), array('amount' => '5990', 'detail' => '2027-02-03'))), 'a told increase that is replaced is never charged');
	pg_assert_same(4990, $before(array(array('amount' => '5990', 'detail' => '2027-03-03'), array('amount' => '4990', 'detail' => '2027-01-03'), array('amount' => '3990', 'detail' => '2026-12-03'))), 'the changes charged already are over');
	pg_assert_same(4990, $before(array()), 'no notice');
}

// Six hundred due on one day: a run takes two hundred and says that some are
// left, so the job comes back in a minute and not a day later.
function test_subscription_renewals_say_what_is_left()
{
	$now = mktime(3, 0, 0, 3, 1, 2027);
	$run = function ($count, $limit, $lock = true) use ($now) {
		$rows = array();

		for ($id = 1; $id <= $count; $id++) {
			$rows[$id] = subscription_price_rise_test_row(array('id' => (string) $id, 'order_id' => '501', 'order_item_id' => '9001', 'product_id' => '44',
				'driver' => 'stripe', 'card_ref' => 'x', 'next_charge_at' => (string) ($now - 60)));
		}

		return pg_subscription_renewals_charge_due($now, $limit, array(
			'due' => function ($now, $after_at, $after_id, $size) use (&$rows) {
				return array_slice(array_values(array_filter($rows, function ($row) use ($after_id) { return (int) $row['id'] > $after_id; })), 0, $size);
			},
			'lock' => function ($id, $wait = 0) use ($lock) { return $lock; },
			'unlock' => function ($id) {},
			'read' => function ($id) use (&$rows) { return $rows[$id]; },
			'first_order' => function ($row) { return array('order' => array('id' => '501'), 'item' => $row); },
			'charge' => function ($driver, $row) { return array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_' . $row['id']); },
			'seal' => function ($token) { return $token; },
			'save' => function ($row, $plan) { return true; },
			'write_order' => function ($row, $first, $answer, $now) { return 880; },
			'log' => function ($message) {},
			'event' => function ($id, $kind, $order_id, $amount, $detail, $remote = '') { return 900; },
			'mail' => function () {},
		));
	};

	$counts = $run(60, 40);
	pg_assert_same(40, $counts['paid']);
	pg_assert_same(20, $counts['left']);
	pg_assert_same(0, $run(40, 40)['left'], 'nothing is left');
	pg_assert_same(0, $run(60, 40, false)['left'], 'rows another run holds are no reason to come back');

	$job = pg_test_read_source(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');
	pg_assert_true(strpos($job, "pg_cron_due_again('recurring_payment_job', 60)") > strpos($job, "pg_cron_ran('recurring_payment_job')"));
	pg_assert_true(strpos($job, "pg_cron_due_again('recurring_payment_job', 60)") !== false);
}

// The Site Log said "customers were told" also when no campaign profile sent
// a mail.
function test_subscription_price_log_says_whether_a_mail_goes()
{
	$told = pg_subscription_price_notices_log(8, true);
	$silent = pg_subscription_price_notices_log(8, false);

	pg_assert_contains('were told of a new amount', $told['string']);
	pg_assert_false(strpos($silent['string'], 'were told') !== false);
	pg_assert_contains('no e-mail', $silent['string']);
	pg_assert_same(array(8), $silent['vars']);
}

// What the product screen says beside the price of a product with running
// subscriptions.
function test_subscription_price_hint_on_the_product()
{
	pg_assert_same('', pg_subscription_price_hint_html(44, 0, true, ''), 'no subscription, no sentence');

	$html = pg_subscription_price_hint_html(44, 600, true, '');
	pg_assert_contains('600 subscriptions go on renewing it.', $html);
	pg_assert_contains('at least 14 days', $html);
	pg_assert_contains('view_subscriptions.php?renews=44', $html);
	pg_assert_false(strpos($html, 'view_email_campaign_profiles.php') !== false);
	pg_assert_contains('view_email_campaign_profiles.php', pg_subscription_price_hint_html(44, 600, false, 'view_email_campaign_profiles.php'), 'nobody is mailed');
	pg_assert_false(strpos(pg_subscription_price_hint_html(44, 600, false, ''), 'view_email_campaign_profiles.php') !== false, 'no link for staff without the e-mail right');
	pg_assert_contains('1 subscription goes on renewing it.', pg_subscription_price_hint_html(44, 1, true, ''));
}

// A cancelled subscription cannot be resumed: the customer reads it before.
function test_subscription_customer_cancel_says_it_is_final()
{
	foreach (array('active', 'past_due', 'paused') as $status) {
		$row = subscription_price_rise_test_row(array('status' => $status, 'next_charge_at' => (string) (time() + 86400 * 20)));
		pg_assert_contains('This cannot be undone.', pg_subscription_customer_actions_html($row, '/s', '/account', 'tok'), $status);
	}

	$canvas = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($canvas, 'function _sdAccountSubscriptionActionsHtml(');
	pg_assert_contains("_sdT('This cannot be undone.')", substr($canvas, $start, 1600));
}
