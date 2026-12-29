<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the step that widens the amounts of an order
 * (upgrade_2026_11_0_order_amounts(), 11.0.461): 34 columns to bigint and two
 * texts. It runs in a child process on the real runner, against a database
 * layer answered from an array.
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

// Table => column => how SHOW FULL COLUMNS gives it before the step: the
// type, NULL or not, the default. The list the step has to keep to.
function order_amounts_test_shapes()
{
	$sum = array('int(11)', 'NO', '0');
	$plus = array('int(10) unsigned', 'NO', '0');
	$open = array('int(11)', 'YES', '0');
	$bare = array('int(11)', 'NO', null);

	return array(
		'orders' => array('tax' => array('int(10) unsigned', 'YES', null), 'discount' => $plus, 'shipping' => $plus, 'commission' => $plus, 'gift_card_discount' => $plus, 'surcharge' => $plus, 'installment_charges' => $plus, 'gift_card_short' => $plus, 'return_paid' => $plus, 'billing_company' => array('varchar(50)', 'YES', null)),
		'ship_tos' => array('shipping_cost' => $plus, 'original_shipping_cost' => $plus),
		'order_items' => array('price' => $sum, 'tax' => $sum, 'tax_total' => $sum, 'shipping' => $plus),
		'order_tax_parts' => array('amount' => $sum),
		'order_refunds' => array('amount_cents' => $bare),
		'order_refund_attempts' => array('amount' => $sum),
		'order_returns' => array('refund_amount' => $plus),
		'order_return_item_parts' => array('kept_amount' => $sum),
		'iyzipay_3ds_state' => array('subtotal_cents' => $bare, 'discount_cents' => $open, 'installment_charge_cents' => $open, 'base_total_cents' => $sum),
		'applied_gift_cards' => array('amount' => $plus, 'old_balance' => $plus, 'new_balance' => $plus),
		'commissions' => array('amount' => $plus),
		'recurring_commission_profiles' => array('amount' => $plus),
		'subscriptions' => array('amount' => $plus),
		'subscription_events' => array('amount' => $plus),
		'cart_recovery_touch' => array('completed_total' => $sum),
		'customer_rhythm' => array('expected_value' => $plus),
		'target_options' => array('value' => array('varchar(255)', 'NO', '')),
		'visitors' => array('order_total' => $sum),
	);
}

function order_amounts_test_tables()
{
	$tables = array();

	foreach (order_amounts_test_shapes() as $table => $columns) {
		foreach ($columns as $name => $shape) {
			$tables[$table][$name] = array('Type' => $shape[0], 'Collation' => (strpos($shape[0], 'varchar') === 0) ? 'utf8mb4_unicode_ci' : null,
				'Null' => $shape[1], 'Default' => $shape[2], 'Comment' => '');
		}
	}

	return $tables;
}

// Runs a step $runs times; null when PHP cannot be started again. $spent: true
// for a pass that has used its budget before the step starts, 'each' for
// passes that have it used up by their first statement.
function order_amounts_test_step($tables, $spent = false, $runs = 2, $step = 'upgrade_2026_11_0_order_amounts')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$script = <<<'PHP'
define('INSTALL_OR_UPDATE', true);

function e($value) { return addslashes((string) $value); }

function lang($text)
{
	return is_array($text) ? str_replace('{var:1}', (string) $text['vars'], $text['string']) : $text;
}

function db_value($sql)
{
	if (preg_match("/TABLE_NAME = '(\w+)'/", $sql, $m)) {
		return isset($GLOBALS['fake_tables'][$m[1]]) ? 1 : 0;
	}
	throw new Exception('unexpected db_value: ' . $sql);
}

function db_item($sql)
{
	if (!preg_match("/^SHOW COLUMNS FROM `(\w+)` WHERE Field = '(\w+)'$/", $sql, $m)) {
		throw new Exception('unexpected db_item: ' . $sql);
	}
	return isset($GLOBALS['fake_tables'][$m[1]][$m[2]]) ? array('Field' => $m[2]) : array();
}

function db_items($sql)
{
	if (!preg_match("/^SHOW FULL COLUMNS FROM `(\w+)` WHERE Field IN \(([\w', ]+)\)$/", $sql, $m)) {
		throw new Exception('unexpected db_items: ' . $sql);
	}
	$rows = array();
	foreach ($GLOBALS['fake_tables'][$m[1]] as $name => $column) {
		if (strpos($m[2], "'" . $name . "'") !== false) {
			$rows[] = array('Field' => $name) + $column;
		}
	}
	return $rows;
}

function db($sql)
{
	$GLOBALS['fake_writes'][] = $sql;
	$GLOBALS['install_runner']['executed']++;
	if (!preg_match('/^ALTER TABLE `(\w+)` (?:ADD|MODIFY) /', $sql, $m)) {
		throw new Exception('unexpected db: ' . $sql);
	}
	preg_match_all('/(?:ADD|MODIFY) `(\w+)` (VARCHAR\(\d+\)|BIGINT(?: UNSIGNED)?|\w+)/', $sql, $columns, PREG_SET_ORDER);
	foreach ($columns as $column) {
		$GLOBALS['fake_tables'][$m[1]][$column[1]]['Type'] = strtolower($column[2]);
	}
	return true;
}

require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.11.0.php';

if ($spent === true) {
	$install_runner['pass_executed'] = 0;
	$install_runner['executed'] = 1;
	$install_runner['pass_started'] = microtime(true) - 1000;
}

$answer = array('writes' => array(), 'paused' => array(), 'tables' => array(), 'heavy' => install_heavy_tables(), 'columns' => upgrade_2026_11_0_order_amount_columns());
for ($run = 1; $run <= $runs; $run++) {
	$GLOBALS['fake_writes'] = array();
	$paused = false;
	if ($spent === 'each') {
		$install_runner['pass_executed'] = 0;
		$install_runner['executed'] = 0;
		$install_runner['pass_started'] = microtime(true) - 1000;
	}
	try {
		$step();
	} catch (InstallPauseException $e) {
		$paused = true;
	}
	$answer['writes'][] = $GLOBALS['fake_writes'];
	$answer['paused'][] = $paused;
	$answer['tables'] = $GLOBALS['fake_tables'];
}

echo "\n" . json_encode($answer);
PHP;

	$file = @tempnam(sys_get_temp_dir(), 'pgamounts');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$spent = " . var_export($spent, true)
		. ";\n\$runs = " . (int) $runs . ";\n\$step = " . var_export($step, true)
		. ";\n\$GLOBALS['fake_tables'] = " . var_export($tables, true) . ";\n" . $script);

	$output = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);

	return is_array($answer) ? $answer : array('output' => $output);
}

// The ALTER a table's columns get, written from the list above.
function order_amounts_test_alter($table)
{
	$changes = array();

	foreach (order_amounts_test_shapes()[$table] as $name => $shape) {
		$text = strpos($shape[0], 'varchar') === 0;
		$changes[] = 'MODIFY `' . $name . '` ' . ($text ? 'VARCHAR(' . (($table === 'orders') ? 255 : 1000) . ') COLLATE utf8mb4_unicode_ci' : 'BIGINT' . (strpos($shape[0], 'unsigned') ? ' UNSIGNED' : ''))
			. (($shape[1] === 'YES') ? ' NULL' : ' NOT NULL')
			. (($shape[2] !== null) ? " DEFAULT '" . $shape[2] . "'" : (($shape[1] === 'YES') ? ' DEFAULT NULL' : ''));
	}

	return 'ALTER TABLE `' . $table . '` ' . implode(', ', $changes);
}

function test_order_amounts_step_is_called_once_before_the_end_of_the_version()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_order_amounts\(\);\s+\/\/ 11\.0\.461$/m', $source), 'called once, its label beside the call');
	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	pg_assert_same(1, preg_match_all('#// 11\.0\.461\n#', isset($entry[1]) ? $entry[1] : ''), 'no other step carries 11.0.461');
}

function test_order_amounts_step_alters_each_table_once_and_runs_twice()
{
	$answer = order_amounts_test_step(order_amounts_test_tables());

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array_map('order_amounts_test_alter', array_keys(order_amounts_test_shapes())), array()), $answer['writes'] ?? $answer, 'one ALTER a table, then nothing');

	$types = array();

	foreach ($answer['columns'] as $table => $columns) {
		pg_assert_same(array_keys(order_amounts_test_shapes()[$table]), array_keys($columns), $table);
		pg_assert_true(in_array($table, $answer['heavy']['2026.11.0'], true) || in_array($table, array('order_refund_attempts', 'order_return_item_parts', 'recurring_commission_profiles', 'subscriptions'), true), $table . ' is named to the upgrade screen');
		$types = array_merge($types, array_values($columns));
	}

	pg_assert_same(34, count(array_keys($types, 'bigint', true)));
	pg_assert_same(array(255, 1000), array_values(array_filter($types, 'is_int')));
}

function test_order_amounts_step_keeps_what_a_site_changed_by_hand()
{
	$tables = array_intersect_key(order_amounts_test_tables(), array_flip(array('orders', 'order_items', 'visitors', 'target_options')));
	// MySQL 8.0.19 and later give an INT without a display width.
	$tables['order_items']['price']['Type'] = 'int';
	$tables['order_items']['tax']['Type'] = 'decimal(20,0)';
	$tables['order_items']['tax_total']['Type'] = 'bigint';
	unset($tables['order_items']['shipping']);
	$tables['visitors']['order_total']['Type'] = 'bigint(20)';
	$tables['target_options']['value']['Type'] = 'text';
	$tables['orders'] = array('billing_company' => array('Type' => 'varchar(300)') + $tables['orders']['billing_company'], 'tax' => array('Type' => 'int(10) unsigned') + $tables['orders']['tax']);
	$answer = order_amounts_test_step($tables);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(
		"ALTER TABLE `orders` MODIFY `tax` BIGINT UNSIGNED" . (($tables['orders']['tax']['Null'] === 'YES') ? ' NULL' : ' NOT NULL') . (($tables['orders']['tax']['Default'] === null) ? ' DEFAULT NULL' : " DEFAULT '0'"),
		"ALTER TABLE `order_items` MODIFY `price` BIGINT NOT NULL DEFAULT '0'",
	), array()), $answer['writes'] ?? $answer, 'nothing is narrowed, a missing table is passed');
}

function test_order_amounts_step_pauses_before_every_alter()
{
	$answer = order_amounts_test_step(order_amounts_test_tables(), true);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $answer['writes'] ?? $answer);
	pg_assert_same(array(true, true), $answer['paused']);

	// A pass that a single ALTER uses up: the next goes on with the next table.
	$tables = array_keys(order_amounts_test_shapes());
	$answer = order_amounts_test_step(order_amounts_test_tables(), 'each', count($tables) + 1);
	$whole = order_amounts_test_step(order_amounts_test_tables());

	foreach ($tables as $i => $table) {
		pg_assert_same(array(order_amounts_test_alter($table)), $answer['writes'][$i] ?? $answer, $table);
		pg_assert_same($i < count($tables) - 1, $answer['paused'][$i], $table);
	}

	pg_assert_same(array(), end($answer['writes']));
	pg_assert_same($whole['tables'], $answer['tables'], 'the same columns as in one pass');
}

// A site of a released version has its orders copied by 11.0.346: that one
// ALTER takes the amounts along, and what is not there yet is left out.
function test_order_amounts_go_with_the_address_lines()
{
	$tables = array_intersect_key(order_amounts_test_tables(), array('orders' => 1, 'ship_tos' => 1));
	unset($tables['orders']['gift_card_short'], $tables['orders']['return_paid']);
	$line = array('Type' => 'varchar(50)', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'YES', 'Default' => null, 'Comment' => '');
	$tables['orders'] += array('billing_address_1' => $line, 'billing_address_2' => $line, 'total' => $tables['orders']['tax']);
	$tables['ship_tos'] += array('address_1' => $line, 'address_2' => $line);
	$answer = order_amounts_test_step($tables, false, 1, 'upgrade_2026_11_0_address_line_widths');

	if ($answer === null) {
		return;
	}

	pg_assert_same(2, count($answer['writes'][0] ?? array()), json_encode($answer));

	foreach ($tables as $table => $columns) {
		foreach (array_keys($columns) as $name) {
			pg_assert_same(1, preg_match('/^(?:bigint|varchar\(255\))/', $answer['tables'][$table][$name]['Type']), $table . '.' . $name);
		}
	}

	$after = order_amounts_test_step($answer['tables'], false, 1);
	pg_assert_same(array(array()), $after['writes'], 'no second copy');
}

function test_order_amounts_are_in_the_installation_baseline()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach (order_amounts_test_shapes() as $table => $columns) {
		pg_assert_same(1, preg_match('/CREATE TABLE `' . $table . '` \((.*?)\n\) ENGINE/s', $sql, $match), $table);

		foreach ($columns as $name => $shape) {
			$text = strpos($shape[0], 'varchar') === 0;
			$type = $text ? 'varchar(' . (($table === 'orders') ? 255 : 1000) . ')' : 'bigint(20)' . (strpos($shape[0], 'unsigned') ? ' unsigned' : '');
			$end = ($shape[1] === 'YES') ? '' : ' NOT NULL';
			$end .= ($shape[2] !== null) ? ' DEFAULT ' . ($text ? "''" : '0') : (($shape[1] === 'YES') ? ' DEFAULT NULL' : '');
			pg_assert_contains("\n  `" . $name . '` ' . $type . $end . ',', $match[1], $table . '.' . $name);
		}
	}
}
