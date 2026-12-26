<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the readers of `orders` that tell an order that follows another
 * apart (includes/fn/order_follow_counts.php): the two questions and their
 * SQL twins on every kind, what a cancel or a refund takes back from such an
 * order and from the first one, and the readers that ask.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/pinegrap/includes/fn/order_follow_counts.php');
require_once(dirname(__DIR__) . '/pinegrap/includes/fn/order_follow.php');
require_once(dirname(__DIR__) . '/pinegrap/includes/erp/books_start.php');
require_once(__DIR__ . '/helpers/order_refund_rights.php');

// Lets an SQLite database answer a condition on one orders row.
function order_follow_counts_test_sql($condition, $kind)
{
	$db = new PDO('sqlite::memory:');
	$db->exec("CREATE TABLE orders (follows_kind TEXT)");
	$db->prepare("INSERT INTO orders VALUES (?)")->execute(array($kind));

	return (int) $db->query("SELECT COUNT(*) FROM orders WHERE (1 = 1)" . $condition)->fetchColumn() === 1;
}

function test_order_follow_counts_twins_agree_on_every_kind()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	list($own, $gave, $before) = $run['conditions'];

	pg_assert_same(array('', ''), $before, 'before the update has run');

	pg_assert_true(pg_order_is_own_sale(array()), 'a row without the column is a sale');
	pg_assert_true(pg_order_gave(array()));

	foreach (array_merge(array(''), pg_order_follow_kinds()) as $kind) {
		$order = array('follows_kind' => $kind);
		$left_out = ($kind === '') ? array() : pg_order_follow_leaves_out($kind);

		pg_assert_same($kind === '', pg_order_is_own_sale($order), $kind . ': its own sale');
		pg_assert_same(pg_order_is_own_sale($order), order_follow_counts_test_sql($own, $kind), $kind . ': its own sale, in SQL');
		pg_assert_same(!in_array('products', $left_out, true), pg_order_gave($order), $kind . ': what its completion gave');
		pg_assert_same(pg_order_gave($order), order_follow_counts_test_sql($gave, $kind), $kind . ': what it gave, in SQL');
		pg_assert_same(pg_order_gave($order), erp_order_kept_out($order, 0) !== 'sent_again', $kind . ': as the books read it');
	}
}

function test_order_follow_counts_goods_sent_again_take_nothing_back()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	$run = $run['follows']['resend_lost'];
	$all = array('lessons' => 60, 'patterns' => '', 'member' => 60, 'cards' => array());

	pg_assert_same(array(0, 0, 0), $run['points'], 'no points to take');
	pg_assert_same(array(10, 20, 30, 40, 50), $run['first_points'], 'the first order gave its own');
	pg_assert_same(false, $run['gave'], 'the refund dialog says nothing of access');
	pg_assert_same($all, $run['second'], 'cancelled');
	pg_assert_same(60, $run['lines']['lessons'], 'refunded by lines');
	pg_assert_same('', $run['lines']['patterns']);
	pg_assert_same(60, $run['lines']['member']);

	// The parcel sent again holds nothing of the first order's open.
	foreach (array('then_first', 'first') as $when) {
		pg_assert_same(null, $run[$when]['patterns'], $when . ': the endless folder');
		pg_assert_same(0, $run[$when]['lessons'], $when . ': the folder by days');
		pg_assert_same(0, $run[$when]['member'], $when . ': the membership');
	}
}

function test_order_follow_counts_an_exchange_gives_and_takes_as_a_sale()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	pg_assert_same($run['follows'][''], $run['follows']['exchange']);
	pg_assert_same(array(20, 30, 40), $run['follows']['exchange']['points']);
	pg_assert_same('', $run['follows']['exchange']['first']['patterns'], 'the exchange keeps its own folder open');
	pg_assert_same(60, $run['follows']['exchange']['second']['member'], 'its cancel leaves the first order\'s days');
	pg_assert_same(0, $run['follows']['exchange']['then_first']['member'], 'both cancelled');
}

// An order as the pages of the customer passes read it, $day days in.
function _order_follow_counts_order($id, $day, $total, $kind = '')
{
	return array('id' => $id, 'order_date' => mktime(12, 0, 0, 1, 1 + $day, 2026), 'order_number' => 1000 + $id, 'billing_email_address' => 'ada@x.com', 'contact_id' => 0,
		'total' => $total, 'refunded_amount' => 0, 'type' => 'online', 'currency_code' => 'TRY', 'status' => 'complete', 'cancelled_at' => null, 'follows_kind' => $kind);
}

function test_order_follow_counts_a_customers_value_takes_the_money_and_no_order()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_values.php');

	$all = function (array $rows) {
		$now = mktime(12, 0, 0, 6, 15, 2026);
		$state = pg_customer_value_state_new($now);

		// Read an order at a time, as a pass stopped after each.
		foreach ($rows as $row) {
			pg_customer_value_add_rows($state, array($row), 'TRY');
			$state = pg_customer_value_state_decode(pg_customer_value_state_encode($state));
		}

		return pg_customer_value_finish($state, 'TRY')['tiles']['all'];
	};
	$first = _order_follow_counts_order(1, 0, 1000);

	pg_assert_same(array(1, 0, 1, 1000, 0.0), $all(array($first)));
	pg_assert_same(array(1, 0, 1, 1000, 0.0), $all(array($first, _order_follow_counts_order(2, 5, 0, 'resend_lost'))), 'goods sent again');
	pg_assert_same(array(1, 0, 1, 1250, 0.0), $all(array($first, _order_follow_counts_order(2, 5, 250, 'exchange'))), 'an exchange with a difference to pay');
	pg_assert_same($all(array($first, _order_follow_counts_order(3, 30, 1250))), $all(array($first, _order_follow_counts_order(2, 5, 0, 'exchange'), _order_follow_counts_order(3, 30, 1250))), 'the time between two orders');
	pg_assert_same($all(array($first)), $all(array(_order_follow_counts_order(1, 0, 1000, 'exchange'))), 'the sale it follows was cancelled');
	pg_assert_same($all(array()), $all(array(_order_follow_counts_order(1, 0, 0, 'resend_lost'))));
}

function test_order_follow_counts_the_rhythm_leaves_such_an_order_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_pass.php');

	$walk = function (array $rows) {
		$state = pg_customer_rhythm_pass_state_new(mktime(12, 0, 0, 6, 15, 2026));
		pg_customer_rhythm_pass_add_rows($state, $rows, array());

		return $state;
	};
	$first = _order_follow_counts_order(1, 0, 1000);
	$plain = $walk(array($first));

	foreach (array('exchange', 'resend_broken') as $kind) {
		$state = $walk(array($first, _order_follow_counts_order(2, 5, 0, $kind)));

		pg_assert_same(2, $state['id'], $kind . ': the pass goes on after it');
		pg_assert_same(array_diff_key($plain, array('id' => 1, 'date' => 1, 'done' => 1)), array_diff_key($state, array('id' => 1, 'date' => 1, 'done' => 1)), $kind);
	}

	pg_assert_true($plain != $walk(array($first, _order_follow_counts_order(2, 5, 0))), 'an order of its own is walked');
}

// Counts of orders and customers take the condition, sums of money do not.
function test_order_follow_counts_the_figures_that_judge_ask()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

	$base = function ($sql) {
		return $sql;
	};

	foreach (array('customers', 'orders', 'aov') as $metric) {
		foreach (array(0, 5) as $only) {
			if (($metric !== 'customers') || ($only === 0)) {
				pg_assert_contains(' AND OWN', pg_dashboard_v2_goal_sql($metric, 100, $only, $base, array(), ' AND OWN'), $metric . ' ' . $only);
			}
		}
	}

	pg_assert_true(strpos(pg_dashboard_v2_goal_sql('revenue', 100, 0, $base, array(), ' AND OWN'), 'OWN') === false, 'revenue is a sum of money');
	pg_assert_true(strpos(pg_dashboard_v2_goal_sql('revenue', 100, 5, $base, array(), ' AND OWN'), 'OWN') === false);
	pg_assert_contains(' AND OWN', pg_dashboard_v2_pipeline_average_sql(100, $base, ' AND OWN'));
}

// A reader that writes a kind, or the column's test, out itself is not told
// when a kind is added.
function test_order_follow_counts_every_reader_asks()
{
	$readers = array(
		'pg_order_own_sale_sql(' => array(
			'get_cross_sell_items', 'mailchimp', 'view_order_report', 'includes/dashboard/v2/cards/goals', 'includes/dashboard/v2/cards/pipeline',
			'includes/dashboard/widgets/widget_3', 'includes/fn/audiences', 'includes/fn/ecommerce', 'includes/fn/lead_touch', 'includes/fn/order_view',
			'includes/fn/product_insights', 'includes/fn/referral', 'includes/fn/sales_watch', 'includes/fn/sales_watch_returns', 'includes/fn/sms',
			'includes/workspace/digest_sheet', 'includes/workspace/flow_no_order', 'includes/workspace/search_ai',
		),
		'pg_order_gave_sql(' => array('includes/fn/customer_quantity_limit', 'includes/fn/reviews', 'includes/fn/order_completion', 'includes/fn/order_membership_back', 'includes/fn/store_credit_points'),
	);

	foreach ($readers as $asks => $files) {
		foreach ($files as $file) {
			$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file . '.php');

			pg_assert_contains($asks, $source, $file);
			pg_assert_same(0, preg_match('/follows_kind\s*(=|<>|!=|IN|LIKE)\s*[\'(]/', $source), $file . ' writes no kind out');
		}
	}
}

// A return whose worth paid an exchange order gave no money back, yet its
// units are its own, not those the order screen refunded by lines.
function test_order_follow_counts_an_exchanged_return_counts_its_own_units()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	$exchanged = $run['returned']['exchanged'];
	$recorded = $run['returned']['recorded'];

	pg_assert_same(array('paid' => 1, 'screen' => 1), $exchanged['counted']['12'], 'both units');
	pg_assert_same(array('recorded' => 1, 'screen' => 1), $recorded['counted']['12'], 'the same unit named twice');
	pg_assert_same(0, $exchanged['member'], 'both units\' days are taken back');
	pg_assert_same(30, $recorded['member'], 'one unit\'s days are');
	pg_assert_same(30, $recorded['lessons']);
	pg_assert_true((int) $exchanged['lessons'] < 30, 'the folder closes with the second unit');
}
