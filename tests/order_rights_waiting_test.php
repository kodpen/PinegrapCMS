<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the access of an order's lines while a refund of them waits for
 * its answer (includes/fn/order_rights_waiting.php): it ends when the order
 * is cancelled, and once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/order_refund_rights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php');

function test_order_rights_waiting_which_return()
{
	$attempt = array('return_id' => '9', 'order_refund_id' => '0');

	pg_assert_same(9, pg_order_rights_waiting_return($attempt, array('freed' => array())));
	pg_assert_same(0, pg_order_rights_waiting_return(null, array()), 'nothing is open');
	pg_assert_same(0, pg_order_rights_waiting_return(array('return_id' => '0') + $attempt, array()), 'a refund of the order screen');
	pg_assert_same(0, pg_order_rights_waiting_return(array('order_refund_id' => '3') + $attempt, array()), 'a booked one sent again');
	pg_assert_same(0, pg_order_rights_waiting_return($attempt, array('freed' => array('given' => 0))), 'the rest of an earlier one');
}

function test_order_rights_waiting_a_cancel_ends_all_of_it_once()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	$waiting = $run['waiting'];
	$cancelled = $waiting['plain_cancel'];

	pg_assert_same(array(2, 1), $waiting['first']['units'], 'nothing was taken back yet');
	pg_assert_same(array(1, 0), $waiting['none']['units'], 'a booked refund took its units');
	pg_assert_same($cancelled, $waiting['first']['cancelled'], 'the cancel takes what a plain one takes');
	pg_assert_same($cancelled, $waiting['first']['closed'], 'and the close takes nothing more');
	pg_assert_same($waiting['none']['points'], $waiting['first']['points'], 'the points keep their own count');

	foreach (array('booked', 'rest') as $kind) {
		pg_assert_same($waiting['none'], $waiting[$kind], $kind);
	}

	pg_assert_same($cancelled + array('noted' => array('12' => array('screen' => 1), '13' => array('screen' => 1))), $waiting['cancel_beside_lines'], 'nor does a refund by lines that waited for the cancel, whose lines are noted');
}

// A cancellation and a refund, of a return or of lines, take their steps one
// after the other: the lock is taken before the status and the attempt are written and
// let go after the last step that reads them.
function test_order_rights_waiting_steps_are_taken_in_turn()
{
	$order = function ($source, array $steps) {
		$at = 0;

		foreach ($steps as $step) {
			$found = strpos($source, $step, $at);
			pg_assert_true($found !== false, 'in this order: ' . $step);
			$at = (int) $found + 1;
		}
	};
	$lock = '$unlock_rights = pg_order_rights_lock(';
	$free = '$unlock_rights();';
	$source = function ($module, $function) {
		$text = (string) strstr(str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php')), 'function ' . $function . '(');

		return (string) substr($text, 0, (int) strpos($text, "\n}"));
	};

	$order($source('ecommerce', 'process_order_cancellation_locked'), array($lock, "status              = 'cancelled'", $free, 'pg_credit_points_order_cancelled(', 'pg_order_folder_access_cancelled(', 'pg_order_membership_take_back(', 'pg_order_event_places_cancelled(', $free));
	$order($source('returns', 'pg_return_refund'), array($lock, 'pg_return_refund_order_open(db_value(', 'pg_return_move(', 'pg_refund_attempt_start(', $free, "pg_payment_call(", $lock, 'pg_credit_points_return_undone('));
	$order($source('returns', 'pg_return_refund_book'), array($lock, '$rights_stay = ', 'pg_refund_attempt_close(', 'pg_order_refund_rights_back(', 'pg_event_tickets_return_refunded(', '$release();'));
	$order($source('order_refund', 'pg_order_refund_book'), array($lock, 'SELECT status FROM orders', 'pg_credit_points_lines_refunded(', 'INSERT INTO order_refunds', 'if (!$stays) {', $free, 'pg_refund_attempt_order_paid_back(', 'pg_event_tickets_return_refunded(', 'pg_order_refund_rights_back(', $free));
	$order($source('order_refund_attempts', 'pg_refund_attempt_not_paid'), array('pg_order_rights_lock(', 'pg_refund_attempt_close(', 'pg_return_refund_undone(', '$unlock();'));
}
