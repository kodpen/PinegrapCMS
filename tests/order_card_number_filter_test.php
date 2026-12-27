<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A filter compares the value the screen shows to that person: the Card
 * Number filter of the Orders list and of the Order Report, and the report's
 * groups by card number (includes/fn/order_card_data.php). The conditions run
 * over invented orders in an in-memory table.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report_rows.php');

function order_card_filter_masked_user()
{
	return array('role' => 3, 'view_card_data' => false);
}

function order_card_filter_open_users()
{
	return array(
		'administrator' => array('role' => 0, 'view_card_data' => false),
		'manager' => array('role' => 2, 'view_card_data' => false),
		'user with the right' => array('role' => 3, 'view_card_data' => true),
	);
}

function order_card_filter_orders()
{
	return array(
		'none' => '',
		'masked' => '************1111',
		'sixteen' => '4111111111111234',
		'fifteen' => '378282246310005',
		'four' => '1234',
		'sealed' => 'pgenc2:' . str_repeat('A1b2', 15),
	);
}

function order_card_filter_db()
{
	// PHP 8.4 has a class of its own for SQLite, and 8.5 no other way that is
	// not deprecated.
	$own = class_exists('Pdo\Sqlite', false);
	$class = $own ? 'Pdo\Sqlite' : 'PDO';
	$db = new $class('sqlite::memory:');
	$functions = array(
		'char_length' => 'mb_strlen',
		'repeat' => function ($text, $times) {
			return str_repeat($text, max(0, (int) $times));
		},
		'right_part' => function ($text, $length) {
			return substr($text, -$length);
		},
		'concat' => function () {
			return implode('', func_get_args());
		},
	);

	foreach ($functions as $name => $function) {
		$db->{$own ? 'createFunction' : 'sqliteCreateFunction'}($name, $function);
	}

	$db->exec('CREATE TABLE orders (name TEXT, card_number TEXT)');
	$insert = $db->prepare('INSERT INTO orders (name, card_number) VALUES (?, ?)');

	foreach (order_card_filter_orders() as $name => $number) {
		$insert->execute(array($name, $number));
	}

	return $db;
}

// The orders a condition keeps, by name.
function order_card_filter_named($where)
{
	return order_card_filter_db()->query('SELECT name FROM orders WHERE ' . str_replace('RIGHT(', 'right_part(', $where) . ' ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
}

function order_card_filter_list($typed, $user)
{
	if (!class_exists('db', false)) {
		eval('class db { public static $con; }');
	}

	foreach (array('AFFILIATE_PROGRAM' => true, 'ECOMMERCE_MULTICURRENCY' => false) as $setting => $value) {
		if (!defined($setting)) {
			define($setting, $value);
		}
	}

	return pg_order_page_list_advanced(array('card_number' => $typed, 'payment_method' => 'any', 'address_type' => 'any', 'shipping_status' => 'any'), '', $user)['where'];
}

function order_card_filter_report($operator, $typed, $user)
{
	return pg_order_report_filter_sql(pg_order_report_filter_column('card_number', null, null, $user), $operator, $typed);
}

function test_order_card_filter_list_compares_what_is_shown()
{
	$user = order_card_filter_masked_user();
	$found = function ($typed) use ($user) {
		return order_card_filter_named('1 = 1' . order_card_filter_list($typed, $user));
	};

	pg_assert_same(array('masked'), $found('1111'), 'the last four digits');
	pg_assert_same(array('sixteen', 'four'), $found('1234'), 'the last four digits of a plain number');
	pg_assert_same(array('fifteen'), $found('*0005'), 'as it is shown');
	pg_assert_same(array(), $found('4111'), 'what is not shown is not found');
	pg_assert_same(array(), $found('378282246310005'), 'nor a whole number');
	pg_assert_same(array(), $found('pgenc2'), 'nor a stored form');
}

function test_order_card_filter_report_compares_what_is_shown()
{
	$user = order_card_filter_masked_user();
	$found = function ($operator, $typed) use ($user) {
		return order_card_filter_named(order_card_filter_report($operator, $typed, $user));
	};

	pg_assert_same(array('sixteen', 'four'), $found('contains', '1234'), 'contains');
	pg_assert_same(array(), $found('contains', '4111'), 'contains what is not shown');
	pg_assert_same(array('sixteen'), $found('is equal to', '************1234'), 'is equal to');
	pg_assert_same(array(), $found('is equal to', '4111111111111234'), 'is equal to a whole number');
	pg_assert_same(array('none'), $found('is equal to', ''), 'an encrypted number is a number');
	pg_assert_same(array_keys(order_card_filter_orders()), $found('does not contain', '4111'), 'does not contain');
	pg_assert_same(array_keys(order_card_filter_orders()), $found('is not equal to', '4111111111111234'), 'is not equal to');
}

// A size comparison reads the shown form as well, whatever the digits hidden.
function test_order_card_filter_report_sizes_read_the_shown_form()
{
	$user = order_card_filter_masked_user();

	foreach (array('is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to') as $operator) {
		pg_assert_contains(pg_order_card_number_sql($user), order_card_filter_report($operator, '4000000000000000', $user), $operator);
	}
}

function test_order_card_filter_everybody_else_keeps_the_column()
{
	foreach (order_card_filter_open_users() as $name => $user) {
		pg_assert_same(" AND (orders.card_number LIKE '%4111%')", order_card_filter_list('4111', $user), 'the list, ' . $name);
		pg_assert_same("IFNULL(orders.card_number, '') LIKE '%4111%'", order_card_filter_report('contains', '4111', $user), 'the report, ' . $name);
		pg_assert_same('orders.card_number', pg_order_card_number_sql($user, true), 'the groups, ' . $name);
	}
}

// Without a known person nothing but the shown form is compared.
function test_order_card_filter_unknown_person_reads_as_without_the_right()
{
	$masked = pg_order_card_number_sql(order_card_filter_masked_user());

	pg_assert_same($masked, pg_order_card_number_sql(null));
	pg_assert_same($masked, pg_order_report_filter_column('card_number'));
	pg_assert_same($masked, pg_order_card_number_sql(array()));
}

function test_order_card_number_shown()
{
	$user = order_card_filter_masked_user();
	$open = order_card_filter_open_users()['manager'];
	$unread = '[' . lang('decryption error') . ']';

	pg_assert_same('', pg_order_card_number_shown(null, $user), 'no number');
	pg_assert_same('************1234', pg_order_card_number_shown('4111111111111234', $user), 'plain');
	pg_assert_same('4111111111111234', pg_order_card_number_shown('4111111111111234', $open), 'plain, with the right');
	pg_assert_same($unread, pg_order_card_number_shown('pgenc2:' . str_repeat('A1b2', 15), $user), 'one that does not open');

	foreach (array('************1234', $unread) as $shown) {
		pg_assert_same($shown, pg_order_card_number_shown($shown, $user), 'an answer given back in');
	}

	if (credit_card_encryption_is_available()) {
		$sealed = encrypt_credit_card_number('4111111111111234', ENCRYPTION_KEY);
		pg_assert_same('************1234', pg_order_card_number_shown($sealed, $user), 'encrypted');
		pg_assert_same('4111111111111234', pg_order_card_number_shown($sealed, $open), 'encrypted, with the right');
	}
}

// The groups by card number are one for each number shown, in its order,
// under any level and with the levels below it.
function test_order_report_groups_stand_on_the_shown_number()
{
	$user = order_card_filter_masked_user();
	$order = array_fill_keys(array_merge(pg_order_report_figure_names(), pg_order_report_sale_names()), 100);
	$results = array();
	$index = array();

	foreach (array(array('2025', '5555555555551111'), array('2025', '4111111111111234'), array('2026', '4111111111111111'), array('2026', '4222222222221111')) as $id => $row) {
		pg_order_report_file($results, $index, array(array(pg_order_card_number_shown($row[1], $user), $row[0])), array('id' => $id) + $order, $id);
	}

	$results = pg_order_report_sort_names($results, array(true, false));

	pg_assert_same(array('************1111', '************1234'), array_column($results, 'name'), 'one group for each number shown');
	pg_assert_same(array(3, 1), array_column($results, 'count'), 'with its orders');
	pg_assert_same(array('2025', '2026'), array_column($results[0]['results'], 'name'), 'the level below keeps its order');

	$under = array(
		array('name' => '2025', 'results' => array(array('name' => 'b'), array('name' => 'a'))),
		array('name' => '2024', 'results' => array(array('name' => 'd'), array('name' => 'c'))),
	);
	$sorted = pg_order_report_sort_names($under, array(false, true));

	pg_assert_same(array('2025', '2024'), array_column($sorted, 'name'), 'a level not marked stays');
	pg_assert_same(array('a', 'b'), array_column($sorted[0]['results'], 'name'), 'a marked level under it');
	pg_assert_same($under, pg_order_report_sort_names($under, array(false, false)), 'nothing marked');
	pg_assert_same($under, pg_order_report_sort_names($under, array()), 'no level');
}

function test_order_report_screen_groups_and_orders_by_the_shown_number()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');

	pg_assert_contains('return pg_order_card_number_sql($user, true);', $source, 'the column of the level');
	pg_assert_contains('$masked_levels[$level] ? pg_order_card_number_shown($summarize_by_name, $user) : $summarize_by_name;', $source, 'the group of a row');
	pg_assert_contains("ORDER BY\n            \$sql_order_by_1\n            \$sql_order_by_2\n            \$sql_order_by_3\n", $source, 'the order of the query');
	pg_assert_contains('$results = pg_order_report_sort_names($results, $masked_levels);', $source, 'the order of the groups');
	pg_assert_same(false, strpos($source, 'orders.card_number'), 'no reading of its own');
}

// The list's filter is given the person of the screen, the export and the
// whole-range choice alike.
function test_order_card_filter_list_is_given_the_person()
{
	pg_assert_contains(' + $state, $date_type, $user)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php'));
}
