<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * With a payment gateway chosen an order keeps the card's last four digits
 * (includes/fn/order_card_data.php): each part of the one condition the
 * count, the Orders list's filter and the bulk action read, who the filter
 * and the bell line are for, that the line is written once, and what the
 * question says.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

// The labels of the orders a condition names, from an in-memory table.
function order_card_data_named(array $cases, $where)
{
	$columns = array('status' => 'complete', 'total' => 0, 'transaction_id' => '', 'card_number' => 'pgc1:abc', 'card_verification_number' => '');
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, total INT, transaction_id TEXT, card_number TEXT, card_verification_number TEXT)');
	$insert = $db->prepare('INSERT INTO orders (status, total, transaction_id, card_number, card_verification_number) VALUES (?, ?, ?, ?, ?)');

	foreach ($cases as $case) {
		$insert->execute(array_values(array_merge($columns, $case)));
	}

	return array_map(function ($id) use ($cases) {
		return array_keys($cases)[(int) $id - 1];
	}, $db->query('SELECT id FROM orders WHERE ' . $where . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
}

function order_card_data_cases()
{
	return array(
		'kept'                    => array(),
		'kept, plain digits'      => array('card_number' => '4111111111111111'),
		'kept, transaction NULL'  => array('transaction_id' => null),
		'a cart'                  => array('status' => 'incomplete'),
		'exported'                => array('status' => 'exported'),
		'cancelled'               => array('status' => 'cancelled'),
		'an amount to charge'     => array('total' => 4714),
		'charged by the gateway'  => array('transaction_id' => 'pi_3Abc'),
		'no card'                 => array('card_number' => ''),
		'masked'                  => array('card_number' => '************1111'),
	);
}

function test_order_card_data_where_each_part_alone()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	pg_assert_same(array('kept', 'kept, plain digits', 'kept, transaction NULL'), order_card_data_named(order_card_data_cases(), pg_order_card_data_kept_where('Stripe')));
}

function test_order_card_data_where_names_none_without_a_gateway()
{
	pg_assert_same('(1 = 0)', pg_order_card_data_kept_where(''));

	if (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_same(array(), order_card_data_named(order_card_data_cases(), pg_order_card_data_kept_where('')));
	}
}

// Beside the hourly sweep: no order is named by both for its number, and an
// amount still to charge keeps an order out of both.
function test_order_card_data_where_beside_the_sweep()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$kept = order_card_data_named(order_card_data_cases(), pg_order_card_data_kept_where('Stripe'));
	$swept = order_card_data_named(order_card_data_cases(), pg_order_card_data_sweep_where());

	pg_assert_same(array('exported', 'cancelled'), $swept);
	pg_assert_same(array(), array_values(array_intersect($kept, $swept)));
	pg_assert_false(in_array('an amount to charge', array_merge($kept, $swept), true), 'the number is what staff charge from');
}

// Who the filter and the action are for: the rule of pg_card_number_for_user().
function test_order_card_data_open_to_those_who_see_card_data()
{
	pg_assert_false(pg_order_card_data_open_to(array('role' => 3, 'view_card_data' => false)), 'a user without the right');
	pg_assert_true(pg_order_card_data_open_to(array('role' => 3, 'view_card_data' => true)), 'a user with the right');

	foreach (array(0, 1, 2) as $role) {
		pg_assert_true(pg_order_card_data_open_to(array('role' => $role, 'view_card_data' => false)), 'role ' . $role);
	}

	pg_assert_false(pg_order_card_data_open_to(null), 'nobody');
}

function test_order_card_data_filter_on_only_with_the_right()
{
	$with = array('role' => 3, 'view_card_data' => true);
	$without = array('role' => 3, 'view_card_data' => false);

	pg_assert_true(pg_order_card_data_filter_on(array('card_data' => 'kept'), $with));
	pg_assert_false(pg_order_card_data_filter_on(array('card_data' => 'kept'), $without), 'a user without the right');
	pg_assert_false(pg_order_card_data_filter_on(array('card_data' => ''), $with), 'taken off');
	pg_assert_false(pg_order_card_data_filter_on(array(), $with), 'never set');
}

// A later batch, an export and a selection over the whole range read the
// filter from the kept names.
function test_order_card_data_filter_kept_for_the_whole_range()
{
	pg_assert_same(array('card_data' => 'kept'), pg_order_page_list_state(array('card_data' => 'kept')));

	$filter = pg_test_function_source('pg_order_page_list_filter');
	pg_assert_contains('pg_order_card_data_filter_on($state, $user)', $filter);
	pg_assert_contains('pg_order_card_data_kept_where()', $filter);
}

// One bell line in all, also when the count falls to none and rises again.
function test_order_card_data_told_once()
{
	pg_assert_false(pg_order_card_data_tells(array('count' => 0, 'oldest' => 0, 'told' => 0)), 'nothing yet');
	pg_assert_true(pg_order_card_data_tells(array('count' => 3, 'oldest' => 9, 'told' => 0)), 'the first count');
	pg_assert_false(pg_order_card_data_tells(array('count' => 3, 'oldest' => 9, 'told' => 1)), 'told already');
	pg_assert_false(pg_order_card_data_tells(array('count' => 0, 'oldest' => 0, 'told' => 1)), 'none left');
}

function test_order_card_data_left_read_with_its_default()
{
	$left = array('count' => 4, 'oldest' => 1700000000, 'told' => 1);

	pg_assert_same($left, pg_order_card_data_left_parse(pg_order_card_data_left_text($left)));

	foreach (array('', 'x', '[]', '{"count":-1,"oldest":"a"}') as $text) {
		pg_assert_same(array('count' => 0, 'oldest' => 0, 'told' => 0), pg_order_card_data_left_parse($text));
	}
}

// The bell line is the administrators', while an order is left.
function test_order_card_data_bell_line_goes_with_the_last_order()
{
	$administrator = array('id' => 1, 'role' => 0, 'manage_ecommerce' => true);

	pg_assert_true(pg_order_card_data_bell_open($administrator, 2, 'Stripe'));
	pg_assert_false(pg_order_card_data_bell_open($administrator, 0, 'Stripe'), 'none left');
	pg_assert_false(pg_order_card_data_bell_open($administrator, 2, ''), 'no gateway');
	pg_assert_false(pg_order_card_data_bell_open(array('role' => 2) + $administrator, 2, 'Stripe'), 'a manager');
	pg_assert_false(pg_order_card_data_bell_open(array('role' => 3) + $administrator, 2, 'Stripe'), 'a user');
	pg_assert_false(pg_order_card_data_bell_open($administrator + array('orders_read' => false), 2, 'Stripe'), 'an application without orders:read');
	pg_assert_contains("if (\$action == 'order_card_data')", pg_test_function_source('pg_notification_visible'));
}

function test_order_card_data_status_line_and_its_places()
{
	$source = pg_test_function_source('get_system_status_checks');

	pg_assert_contains('pg_order_card_data_status()', $source);
	pg_assert_contains("'Card Data'", $source);
	pg_assert_true(in_array('check:Card Data', pg_maintenance_scan_untold_ids(), true), 'the bell tells it already');
	pg_assert_true(isset(pg_maintenance_scan_fix_map()['check']['Card Data']), 'the scan knows the line');
}

// The link opens the list afresh with the filter, back to the oldest order.
function test_order_card_data_orders_url()
{
	$now = mktime(12, 0, 0, 12, 24, 2026);

	pg_assert_same('view_orders.php?reset=true&card_data=kept&status=complete&start_month=03&start_day=05&start_year=2021', pg_order_card_data_orders_url(mktime(9, 0, 0, 3, 5, 2021), $now));
	pg_assert_same('view_orders.php?reset=true&card_data=kept&status=complete', pg_order_card_data_orders_url($now - 3600, $now), 'inside the default month');
}

function test_order_card_data_note_says_the_filter_and_takes_it_off()
{
	$note = pg_order_card_data_note_html('abc');

	pg_assert_contains(h(lang('Show every order')), $note);
	pg_assert_contains('href="view_orders.php?card_data=&amp;list_tab=abc"', $note);
}

// The question: how many, and what becomes of a subscription charged by hand.
function test_order_card_data_question_names_the_count()
{
	$subscription = lang('A subscription charged by hand from such a card number needs another card afterwards.');

	$question = pg_order_card_data_question(1200, 0);
	pg_assert_contains(pg_format_number(1200, 0), $question['message']);
	pg_assert_contains($subscription, $question['message']);
	pg_assert_same(null, $question['check']);

	$left = pg_order_card_data_question(5, 2);
	pg_assert_contains(pg_order_card_data_left_alone_text(2), $left['message']);
	pg_assert_contains($subscription, $left['message']);
	pg_assert_false(strpos($question['message'], pg_order_card_data_left_alone_text(0)), 'nothing said of none');
}

// The action keeps the way of one order at a time, and leaves the orders of
// the condition to those with the right.
function test_order_card_data_action_order_by_order()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php');
	$start = (int) strpos($source, "case 'remove_card_data':");
	$block = substr($source, $start, (int) strpos($source, "case 'delete':", $start) - $start);

	pg_assert_contains('pg_order_card_data_split($_POST[\'orders\'], $user)', $block);
	pg_assert_contains('pg_order_card_data_clear($order_id)', $block);

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');
	pg_assert_contains('data-confirm-ask="card_data_question"', $list);
	pg_assert_true(strpos($list, 'pg_order_page_list_selected_ids(') < strpos($list, "\$_POST['card_data_question']"), 'the whole selection is counted');
}

// Nothing is cleared by a job or an update.
function test_order_card_data_cleared_by_staff_alone()
{
	pg_assert_false(strpos(pg_test_function_source('pg_order_card_data_sweep'), 'pg_order_card_data_kept_where'));
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'pg_order_card_data_kept'));
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php'), 'pg_order_card_data_clear('));
}
