<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the submit of the classic checkout's first step
 * (shipping_address_and_arrival.php, the Shipping Address and Arrival
 * widget's handler): the requested arrival date is held to a pre-order of
 * the recipient's lines, and the shipping cut-off counts only an offered
 * arrival date, as the shipping method step reads them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function shipping_address_step_test_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/shipping_address_and_arrival.php');
}

function test_shipping_address_step_preorder_message()
{
	pg_assert_same('', pg_sa_preorder_arrival_message('2027-01-10', ''), 'no pre-order line');
	pg_assert_same('', pg_sa_preorder_arrival_message('0000-00-00', '2027-01-15'), 'At once: no day to hold');
	pg_assert_same('', pg_sa_preorder_arrival_message('', '2027-01-15'), 'no date');
	pg_assert_same('', pg_sa_preorder_arrival_message('2027-01-15', '2027-01-15'), 'the pre-order day itself');
	pg_assert_same('', pg_sa_preorder_arrival_message('2027-02-01', '2027-01-15'), 'a later day');

	$message = pg_sa_preorder_arrival_message('2027-01-10', '2027-01-15');
	pg_assert_true($message !== '', 'a day before the pre-order ships is refused');
	pg_assert_true(strpos($message, 'pre-order') !== false, 'the pre-order sentence');
}

function test_shipping_address_step_checks_the_preorder_day()
{
	$source = shipping_address_step_test_source();

	pg_assert_true(
		preg_match('/pg_sa_preorder_arrival_message\(\$arrival_date, pg_preorder_order_earliest_arrival\(/', $source) === 1,
		'the step holds the date to the recipient\'s pre-order lines, as the shipping method step does');
}

function test_shipping_address_step_cutoff_counts_an_offered_arrival_date()
{
	$source = shipping_address_step_test_source();

	pg_assert_true(strpos($source, 'pg_arrival_date_cutoff($arrival_date, $shipping_method_id)') !== false, 'the shared cut-off lookup');
	pg_assert_true(strpos($source, 'FROM shipping_cutoffs') === false, 'no own cut-off query by the day alone');
}
