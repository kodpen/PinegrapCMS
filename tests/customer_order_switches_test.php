<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two switches of what a customer may do with an order
 * (includes/fn/customer_order_switches.php) and for the migration step that
 * copies them from data/config.php (helpers/returns_choices_run.php).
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

function customer_order_switches_test_run($returns, $cancel, $rows = array(), $runs = 1)
{
	$site = json_encode(array('returns' => $returns, 'cancel' => $cancel, 'rows' => (object) $rows, 'runs' => $runs));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_choices_run.php') . ' ' . escapeshellarg($site) . ' 2>&1');
	$result = json_decode($output, true);

	pg_assert_true(is_array($result), 'the step runs: ' . substr($output, 0, 300));

	return is_array($result) ? $result : array('returns' => null, 'cancel' => null, 'rows' => null, 'columns' => 0);
}

// A site keeps what its configuration file said at that moment.
function test_customer_order_switches_start_as_the_file_said()
{
	$site = customer_order_switches_test_run(true, false);
	pg_assert_same(true, $site['returns'], 'true is copied');
	pg_assert_same(false, $site['cancel'], 'false stays off');
	pg_assert_same(array('customer_returns' => '1'), $site['rows'], 'only the true one is written');

	$site = customer_order_switches_test_run(null, true);
	pg_assert_same(false, $site['returns'], 'no line: off');
	pg_assert_same(true, $site['cancel'], 'the other on its own');

	$site = customer_order_switches_test_run(null, null);
	pg_assert_same(array(), $site['rows'], 'a new site starts with both off');
	pg_assert_same(false, $site['returns'] || $site['cancel'], 'both off');
}

// The step run again changes nothing, whatever the shop chose since.
function test_customer_order_switches_a_rerun_keeps_the_shops_choice()
{
	$once = customer_order_switches_test_run(true, true, array(), 1);
	$twice = customer_order_switches_test_run(true, true, array(), 2);
	pg_assert_same($once['rows'], $twice['rows'], 'twice is once');

	$site = customer_order_switches_test_run(true, true, array('customer_returns' => '0', 'customer_order_cancel' => '0'));
	pg_assert_same(false, $site['returns'], 'switched off afterwards stays off');
	pg_assert_same(false, $site['cancel'], 'the cancel too');

	$site = customer_order_switches_test_run(false, null, array('customer_returns' => '1'));
	pg_assert_same(true, $site['returns'], 'switched on afterwards stays on');
}

// "Off" is kept as a row, or the rerun above would turn it on again.
function test_customer_order_switches_save_keeps_off()
{
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.save.php');

	foreach (array('customer_returns', 'customer_order_cancel') as $name) {
		pg_assert_contains("pg_config_text_save('" . $name . "', post_value('" . $name . "') ? '1' : '0');", $save, $name . ' is written on and off');
	}

	pg_assert_contains("if (post_value('customer_order_switches_card')", $save, 'only when the screen drew them');
}

// The constants decide nothing any more: the migration step alone names them.
function test_customer_order_switches_no_reader_of_the_constants()
{
	foreach (array('cancel_order.php', 'order_return.php', 'view_returns.php', 'data/config(default).php', 'includes/fn/returns.php', 'includes/fn/widgets.php') as $file) {
		$path = PG_FUNCTIONS_DIR . '/' . $file;

		if (is_file($path)) {
			$source = (string) file_get_contents($path);
			pg_assert_same(0, preg_match('/ECOMMERCE_ORDER_(RETURNS|CANCEL)_ALLOWED/', $source), $file);
		}
	}

	pg_assert_contains('pg_customer_returns_on()', pg_test_function_source('pg_returns_customer_enabled'), 'returns ask the switch');
	pg_assert_contains('pg_customer_cancel_on()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/cancel_order.php'), 'the cancel asks the switch');
	pg_assert_contains('!$shop_off && pg_customer_cancel_on()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'), 'the order page asks it too');
}

// The switch is in Site Settings, which open from the manager role up: the
// store right alone reads who turns it on.
function test_customer_order_switches_the_returns_list_links_only_who_may_switch()
{
	$screen = preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_returns.php'));

	pg_assert_contains("((int) \$user['role'] < 3) ? '<a href=\"#settings/commerce/pgset-store\">'", $screen);
	pg_assert_contains("h(lang('A manager can turn it on.'))", $screen);
}
