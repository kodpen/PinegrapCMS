<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a skip or a change of product made for every subscription of a
 * product (includes/fn/subscription_bulk.php, edit_subscriptions.php): the
 * list fixed at the start, a refusal that stops no other, a run cut off
 * between or inside two subscriptions, a second person, the run ended by
 * hand, the sweep, and that each subscription goes through the functions of
 * the single move. A cut is a run whose request ended at that point: its
 * files as they stand.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_bulk.php');

// A product no real run is about.
function subscription_bulk_test_product($number)
{
	return 1900000000 + (getmypid() % 100000) * 100 + $number;
}

function subscription_bulk_test_clean($product_id)
{
	foreach (glob(PG_FUNCTIONS_DIR . '/data/subscription_runs/' . $product_id . '[.-]*') as $path) {
		unlink($path);
	}
}

function subscription_bulk_test_head($product_id, array $ids, array $over = array())
{
	return array_merge(array('product_id' => $product_id, 'move' => 'skip', 'target' => 0, 'price' => 0, 'user_id' => 5, 'started' => 1000,
		'items' => array_map(function ($id) { return array($id, '2097-02-28'); }, $ids)), $over);
}

// Stand-ins for the database: which subscriptions were moved, in order.
function subscription_bulk_test_io(array &$moved, array $refused = array(), $cut_at = 0)
{
	return array(
		'was' => function ($run, $id) use (&$moved) {
			return in_array($id, $moved, true);
		},
		'act' => function ($run, $item, $user) use (&$moved, $refused, $cut_at) {
			if (isset($refused[$item[0]])) {
				return array('result' => 'refused', 'text' => $refused[$item[0]]);
			}

			$moved[] = $item[0];

			if ($item[0] === $cut_at) {
				throw new RuntimeException('cut');
			}

			return array('result' => 'done', 'text' => 'moved ' . $item[1]);
		},
	);
}

function test_subscription_bulk_a_refused_one_stops_no_other()
{
	$product = subscription_bulk_test_product(1);
	$moved = array();

	try {
		pg_assert_same('started', pg_subscription_bulk_start(subscription_bulk_test_head($product, array(11, 12, 13))));
		$step = pg_subscription_bulk_step($product, array('id' => 5), 8, subscription_bulk_test_io($moved, array(12 => 'It is paused.')));
		pg_assert_same('done', $step['status']);
		pg_assert_same(array(11, 13), $moved, 'the two others are moved');
		$run = pg_subscription_bulk_read($product);
		pg_assert_same(array(11 => array('done', 'moved 2097-02-28'), 12 => array('refused', 'It is paused.'), 13 => array('done', 'moved 2097-02-28')), $run['results']);
		pg_assert_same(array('total' => 3, 'done' => 2, 'refused' => 1, 'left' => 0), $run['counts']);
		pg_assert_true($run['finished']);
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_runs_in_pieces()
{
	$product = subscription_bulk_test_product(2);
	$moved = array();
	$io = subscription_bulk_test_io($moved);

	try {
		pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1, 2, 3)));

		foreach (array('running', 'running', 'done') as $number => $status) {
			$step = pg_subscription_bulk_step($product, array('id' => 5), 0, $io);
			pg_assert_same($status, $step['status'], 'with no time left a step still moves one');
			pg_assert_same($number + 1, $step['counts']['done']);
		}

		pg_assert_same(array(1, 2, 3), $moved);
		pg_assert_same('done', pg_subscription_bulk_step($product, array('id' => 5), 8, $io)['status'], 'a step after the end writes nothing');
		pg_assert_same(array(1, 2, 3), $moved);
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_cut_inside_a_subscription_moves_it_once()
{
	$product = subscription_bulk_test_product(3);
	$moved = array();

	try {
		pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1, 2, 3)));

		try {
			pg_subscription_bulk_step($product, array('id' => 5), 8, subscription_bulk_test_io($moved, array(), 2));
			pg_assert_true(false, 'the cut is not swallowed');
		} catch (RuntimeException $cut) {
			pg_assert_same('cut', $cut->getMessage());
		}

		$run = pg_subscription_bulk_read($product);
		pg_assert_same(false, $run['finished']);
		pg_assert_same(2, $run['open'], 'the one it was cut off in');
		$step = pg_subscription_bulk_step($product, array('id' => 9), 8, subscription_bulk_test_io($moved));
		pg_assert_same('done', $step['status']);
		pg_assert_same(array(1, 2, 3), $moved, 'the second is not moved again');
		pg_assert_same(3, $step['counts']['done'], 'and counts as done');
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_a_line_cut_short_is_no_result()
{
	$product = subscription_bulk_test_product(4);
	$moved = array(1);

	try {
		pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1, 2)));
		$run = pg_subscription_bulk_read($product);
		file_put_contents(pg_subscription_bulk_path($product, $run['token'] . '.log'), "[\"b\",1]\n[\"d\",1,\"do");
		pg_assert_same(1, pg_subscription_bulk_read($product)['open']);
		pg_subscription_bulk_step($product, array('id' => 5), 8, subscription_bulk_test_io($moved));
		pg_assert_same(array(1, 2), $moved);
		pg_assert_same(2, pg_subscription_bulk_read($product)['counts']['done'], 'the next line does not run into the broken one');
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_one_that_cuts_it_off_twice_is_left_out()
{
	$product = subscription_bulk_test_product(5);
	$moved = array();
	$io = subscription_bulk_test_io($moved);
	$io['act'] = function ($run, $item, $user) use (&$moved) {
		if ($item[0] === 1) {
			throw new RuntimeException('cut');
		}

		$moved[] = $item[0];

		return array('result' => 'done', 'text' => '');
	};

	try {
		pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1, 2)));

		for ($try = 0; $try < 2; $try++) {
			try {
				pg_subscription_bulk_step($product, array('id' => 5), 8, $io);
			} catch (RuntimeException $cut) {
			}
		}

		pg_assert_same('done', pg_subscription_bulk_step($product, array('id' => 5), 8, $io)['status']);
		pg_assert_same(array(2), $moved);
		pg_assert_same('refused', pg_subscription_bulk_read($product)['results'][1][0]);
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_a_second_person()
{
	$product = subscription_bulk_test_product(6);
	$moved = array();
	$io = subscription_bulk_test_io($moved);

	try {
		pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1, 2)));
		pg_assert_same('running', pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1, 2), array('user_id' => 6))), 'no second run of the product');
		pg_assert_same(5, pg_subscription_bulk_read($product)['user_id'], 'the first stands');

		$lock = pg_subscription_bulk_lock($product);
		pg_assert_same('busy', pg_subscription_bulk_step($product, array('id' => 6), 8, $io)['status'], 'while another request works on it');
		pg_assert_same('busy', pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1)), 0));
		pg_assert_same('busy', pg_subscription_bulk_end($product, array('id' => 6), 0));
		pg_assert_same(array(), $moved);
		fclose($lock);

		pg_subscription_bulk_step($product, array('id' => 6), 8, $io);
		pg_assert_same(array(1, 2), $moved);
		$first = pg_subscription_bulk_read($product)['token'];
		pg_assert_same('started', pg_subscription_bulk_start(subscription_bulk_test_head($product, array(3))), 'a finished run makes room');
		pg_assert_same(1, pg_subscription_bulk_read($product)['counts']['left'], 'and nothing of it is read into the next');
		pg_assert_same(false, is_file(pg_subscription_bulk_path($product, $first . '.log')));
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_ended_by_hand()
{
	$product = subscription_bulk_test_product(7);
	$moved = array();
	$io = subscription_bulk_test_io($moved);

	try {
		pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1, 2, 3)));
		pg_subscription_bulk_step($product, array('id' => 5), 0, $io);
		pg_assert_same('ended', pg_subscription_bulk_end($product, array('id' => 6)));
		pg_assert_same('done', pg_subscription_bulk_step($product, array('id' => 5), 8, $io)['status']);
		pg_assert_same(array(1), $moved, 'the page still open moves none');
		$run = pg_subscription_bulk_read($product);
		pg_assert_same(6, $run['ended_by']);
		pg_assert_same(2, $run['counts']['left'], 'those not reached are said');
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_sweep_keeps_a_month()
{
	$product = subscription_bulk_test_product(8);

	try {
		pg_subscription_bulk_start(subscription_bulk_test_head($product, array(1), array('started' => time())));
		pg_subscription_bulk_sweep(time() + 29 * 86400);
		pg_assert_true(pg_subscription_bulk_read($product) !== null);
		pg_subscription_bulk_sweep(time() + 31 * 86400);
		pg_assert_same(null, pg_subscription_bulk_read($product));
	} finally {
		subscription_bulk_test_clean($product);
	}
}

function test_subscription_bulk_the_question_is_about_what_was_shown()
{
	$rows = array(array('id' => 1, 'next_charge_at' => mktime(10, 0, 0, 2, 28, 2097)), array('id' => 2, 'next_charge_at' => mktime(10, 0, 0, 3, 1, 2097)));
	$items = pg_subscription_bulk_items($rows);
	pg_assert_same(array(array(1, '2097-02-28'), array(2, '2097-03-01')), $items);
	$state = pg_subscription_bulk_state('skip', 7, 0, 0, $items);
	pg_assert_same($state, pg_subscription_bulk_state('skip', 7, 0, 0, $items));

	foreach (array(array('change', 7, 0, 0, $items), array('skip', 7, 8, 0, $items), array('skip', 7, 0, 100, $items), array('skip', 7, 0, 0, array($items[0]))) as $other) {
		pg_assert_true($state !== call_user_func_array('pg_subscription_bulk_state', $other));
	}
}

function test_subscription_bulk_counts_what_can_be_moved_now()
{
	$now = (int) mktime(9, 0, 0, 2, 10, 2097);
	$row = array('id' => '7', 'status' => 'active', 'period' => 'monthly', 'next_charge_at' => (string) mktime(10, 0, 0, 2, 28, 2097), 'retry_count' => '0',
		'created_at' => (string) mktime(10, 0, 0, 1, 31, 2097), 'skip_ship_to_id' => '31', 'recurring_start_date' => '', 'skip_last_kind' => '', 'skip_last_detail' => '',
		'skip_charge_sent' => '0', 'change_product_id' => '4', 'change_quantity' => '1', 'recurring_number_of_payments' => '0', 'renewed_count' => '0');
	$rows = array($row, array('status' => 'paused') + $row, array('status' => 'paused') + $row, array('skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-01-31 customer') + $row);
	$seen = pg_subscription_bulk_preview('skip', $rows, $now);
	pg_assert_same(4, $seen['total']);
	pg_assert_same(1, $seen['can']);
	pg_assert_same(array('paused' => 2, 'skipped' => 1), $seen['refused']);
	pg_assert_same(4, pg_subscription_bulk_preview('change', $rows, $now)['can'], 'a paused one can be changed');
}

function test_subscription_bulk_counts_only_those_the_new_product_fits()
{
	$now = (int) mktime(9, 0, 0, 2, 10, 2097);
	$row = array('id' => '7', 'status' => 'active', 'period' => 'monthly', 'currency' => 'USD', 'next_charge_at' => (string) mktime(10, 0, 0, 2, 28, 2097), 'retry_count' => '0',
		'created_at' => (string) mktime(10, 0, 0, 1, 31, 2097), 'recurring_start_date' => '', 'change_ship_to_id' => '31',
		'change_product_id' => '4', 'change_quantity' => '1', 'recurring_number_of_payments' => '0', 'renewed_count' => '0');
	$other = array('currency' => 'JPY') + $row;
	$three = array('recurring_number_of_payments' => '3') + $row;
	$rows = array($row, $row, $other, $three, array('status' => 'past_due') + $row);
	$offers = array(
		pg_subscription_bulk_kind($row)   => array(9 => array('id' => 9), 10 => array('id' => 10)),
		pg_subscription_bulk_kind($other) => array(),
		pg_subscription_bulk_kind($three) => array(10 => array('id' => 10)),
	);

	$seen = pg_subscription_bulk_preview('change', $rows, $now, $offers, 9, 'USD');
	pg_assert_same(2, $seen['can'], 'the two that renew as the new product does');
	pg_assert_same(array('currency' => 1, 'due' => 1, 'product' => 1), array_replace(array('currency' => 0, 'due' => 0, 'product' => 0), $seen['refused']));
	pg_assert_same(3, pg_subscription_bulk_preview('change', $rows, $now, $offers, 10, 'USD')['can']);

	$seen = pg_subscription_bulk_preview('change', $rows, $now, $offers, 0, 'USD');
	pg_assert_same(3, $seen['can'], 'before one is chosen another currency alone says no');
	pg_assert_same(1, $seen['refused']['currency']);
}

function test_subscription_bulk_speaks_of_others_only_where_some_are_left()
{
	pg_assert_same('', pg_subscription_bulk_lead_text(array('total' => 3, 'can' => 3, 'refused' => array())), 'all of them: there are no others');
	pg_assert_same(lang('On the others:'), pg_subscription_bulk_lead_text(array('total' => 3, 'can' => 2, 'refused' => array('paused' => 1))));
}

function test_subscription_bulk_says_who_is_mailed_about_a_change()
{
	$all = pg_subscription_bulk_mail_text(true, false);
	$some = pg_subscription_bulk_mail_text(false, true);
	$none = pg_subscription_bulk_mail_text(false, false);
	pg_assert_same($all, pg_subscription_bulk_mail_text(true, true), 'the mail about a change goes to each');
	pg_assert_same(lang('The customer is e-mailed.'), $all);
	pg_assert_same(3, count(array_unique(array($all, $some, $none))), 'with the mail about a price alone only a rise is mailed');
}

function test_subscription_bulk_knows_its_own_move_in_a_history()
{
	$skip = array('move' => 'skip', 'target' => 0);
	pg_assert_true(pg_subscription_bulk_is_own($skip, '2097-02-28', array('kind' => 'skipped', 'detail' => '2097-02-28 operator: admin (#5)')));
	pg_assert_true(!pg_subscription_bulk_is_own($skip, '2097-02-28', array('kind' => 'skipped', 'detail' => '2097-02-28 customer')), 'the customer\'s own skip');
	pg_assert_true(!pg_subscription_bulk_is_own($skip, '2097-02-28', array('kind' => 'skipped', 'detail' => '2097-03-28 operator: admin (#5)')), 'another day');

	$change = array('move' => 'change', 'target' => 9);
	$detail = function ($who, $lines) {
		return pg_subscription_change_detail('2097-02-28', array('free_rate' => 0, 'taxed_rate' => 0), $who, $lines, '2097-02-28');
	};
	pg_assert_true(pg_subscription_bulk_is_own($change, '', array('kind' => 'changed', 'detail' => $detail('operator: admin (#5)', '2 × #4 → 2 × #9'))));
	pg_assert_true(!pg_subscription_bulk_is_own($change, '', array('kind' => 'changed', 'detail' => $detail('operator: admin (#5)', '2 × #4 → 2 × #99'))));
	pg_assert_true(!pg_subscription_bulk_is_own($change, '', array('kind' => 'changed', 'detail' => $detail('customer', '2 × #4 → 2 × #9'))));
}

function test_subscription_bulk_uses_the_single_moves_functions()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/subscription_bulk.php');
	pg_assert_contains("pg_subscription_operator_action(\$user, \$id, 'skip', null, \$item[1])", $source);
	pg_assert_contains('pg_subscription_change_shop_plan($id, (int) $run[\'target\'], 0)', $source);
	pg_assert_contains('pg_subscription_change_posted(null, $id, $plan[\'post\'], pg_subscription_operator_detail($user))', $source);
	pg_assert_same(0, preg_match('/UPDATE subscriptions|INSERT INTO/', $source), 'no write of its own');
}

function test_subscription_bulk_screen_has_the_single_moves_gate()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_subscriptions.php');
	$single = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_subscription.php');

	foreach (array('$user = validate_user();', 'validate_ecommerce_access($user);', "pg_shop_part_refuse('subscriptions');", 'validate_token_field();', 'pg_post_body_discarded()') as $gate) {
		pg_assert_contains($gate, $single);
		pg_assert_contains($gate, $screen);
	}

	pg_assert_true(strpos($screen, "pg_shop_part_refuse('subscriptions');") < strpos($screen, 'pg_subscription_bulk_step('), 'the gate comes before a step');
	pg_assert_contains('edit_subscriptions.php', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php'));
	pg_assert_contains('pg_subscription_bulk_sweep()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php'));
}
