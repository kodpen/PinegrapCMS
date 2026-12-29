<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the step that adds eight columns and widens twelve
 * (upgrade_2026_11_0_waited_columns(), 11.0.460): an order's three sums as
 * bigint, and the texts of contacts, form options and verified addresses. It
 * runs in a child process on the real runner, against a database layer
 * answered from an array.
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

// The columns the step widens, as SHOW FULL COLUMNS gives them before it.
function waited_columns_test_tables()
{
	$text = function ($width, $nullable) {
		return array('Type' => 'varchar(' . $width . ')', 'Collation' => 'utf8mb4_unicode_ci',
			'Null' => $nullable ? 'YES' : 'NO', 'Default' => $nullable ? null : '', 'Comment' => '');
	};
	$sum = array('Type' => 'int(11)', 'Collation' => null, 'Null' => 'YES', 'Default' => null, 'Comment' => '');

	return array(
		'erp_invoices' => array(),
		'order_return_items' => array(),
		'erp_account_transactions' => array(),
		'ws_personal_plans' => array(),
		'order_items' => array(),
		'orders' => array('subtotal' => $sum, 'total' => $sum,
			'refunded_amount' => array('Null' => 'NO', 'Default' => '0') + $sum, 'tax_number' => $text(20, false)),
		'contacts' => array('company' => $text(50, true), 'business_zip_code' => $text(10, true), 'tax_number' => $text(20, false)),
		'form_field_options' => array('label' => $text(255, false), 'value' => $text(255, false), 'email_address' => $text(100, false)),
		'verified_shipping_addresses' => array('address_1' => $text(50, false), 'address_2' => $text(50, false)),
	);
}

// Runs the step twice; null when PHP cannot be started again. With $spent the
// pass has run a statement and used its budget before the step starts.
function waited_columns_test_step($tables, $spent = false)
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

if ($spent) {
	$install_runner['pass_executed'] = 0;
	$install_runner['executed'] = 1;
	$install_runner['pass_started'] = microtime(true) - 1000;
}

$answer = array('writes' => array(), 'paused' => array());
foreach (array(1, 2) as $run) {
	$GLOBALS['fake_writes'] = array();
	$paused = false;
	try {
		upgrade_2026_11_0_waited_columns();
	} catch (InstallPauseException $e) {
		$paused = true;
	}
	$answer['writes'][] = $GLOBALS['fake_writes'];
	$answer['paused'][] = $paused;
}

echo "\n" . json_encode($answer);
PHP;

	$file = @tempnam(sys_get_temp_dir(), 'pgwaited');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$spent = " . var_export($spent, true)
		. ";\n\$GLOBALS['fake_tables'] = " . var_export($tables, true) . ";\n" . $script);

	$output = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);

	return is_array($answer) ? $answer : array('output' => $output);
}

function test_waited_columns_step_is_called_once_under_a_label_of_its_own()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_waited_columns\(\);\s+\/\/ 11\.0\.460$/m', $source), 'called once, its label beside the call');
	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	pg_assert_same(1, preg_match_all('#// 11\.0\.460\n#', isset($entry[1]) ? $entry[1] : ''), 'no other step carries 11.0.460');
}

function test_waited_columns_step_alters_each_table_once_and_runs_twice()
{
	$answer = waited_columns_test_step(waited_columns_test_tables());

	if ($answer === null) {
		return;
	}

	$text = ' COLLATE utf8mb4_unicode_ci';
	$moment = ' INT(10) UNSIGNED NOT NULL DEFAULT 0';

	pg_assert_same(array(
		array(
			'ALTER TABLE `erp_invoices` ADD `no_tax_charged` TINYINT(1) NOT NULL DEFAULT 0',
			'ALTER TABLE `order_return_items` ADD `unsent_quantity` INT(10) UNSIGNED NULL DEFAULT NULL',
			'ALTER TABLE `erp_account_transactions` ADD `overdue_notified_at`' . $moment . ', ADD `overdue_second_notified_at`' . $moment
				. ', ADD `overdue_snoozed_until`' . $moment . ', ADD `customer_notified_at`' . $moment,
			'ALTER TABLE `ws_personal_plans` ADD `repeat_day` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0',
			'ALTER TABLE `order_items` ADD `piece_places` INT(10) UNSIGNED NULL DEFAULT NULL',
			'ALTER TABLE `orders` MODIFY `subtotal` BIGINT NULL DEFAULT NULL, MODIFY `total` BIGINT NULL DEFAULT NULL'
				. ", MODIFY `refunded_amount` BIGINT NOT NULL DEFAULT '0', MODIFY `tax_number` VARCHAR(32)" . $text . " NOT NULL DEFAULT ''",
			'ALTER TABLE `contacts` MODIFY `company` VARCHAR(255)' . $text . ' NULL DEFAULT NULL, MODIFY `business_zip_code` VARCHAR(50)' . $text
				. ' NULL DEFAULT NULL, MODIFY `tax_number` VARCHAR(32)' . $text . " NOT NULL DEFAULT ''",
			'ALTER TABLE `form_field_options` MODIFY `label` VARCHAR(1000)' . $text . " NOT NULL DEFAULT '', MODIFY `value` VARCHAR(1000)" . $text
				. " NOT NULL DEFAULT '', MODIFY `email_address` VARCHAR(255)" . $text . " NOT NULL DEFAULT ''",
			'ALTER TABLE `verified_shipping_addresses` MODIFY `address_1` VARCHAR(255)' . $text . " NOT NULL DEFAULT '', MODIFY `address_2` VARCHAR(255)" . $text . " NOT NULL DEFAULT ''",
		),
		array(),
	), $answer['writes'] ?? $answer, 'one ALTER a table, then nothing');
}

function test_waited_columns_step_keeps_what_a_site_changed_by_hand()
{
	$tables = waited_columns_test_tables();
	unset($tables['ws_personal_plans'], $tables['order_items'], $tables['verified_shipping_addresses'], $tables['contacts']['company']);
	$tables['erp_invoices']['no_tax_charged'] = array('Type' => 'tinyint(1)');
	$tables['order_return_items']['unsent_quantity'] = array('Type' => 'int(10) unsigned');
	$tables['erp_account_transactions'] = array_fill_keys(array('overdue_notified_at', 'overdue_second_notified_at', 'overdue_snoozed_until'), array('Type' => 'int(10) unsigned'));
	// MySQL 8.0.19 and later give an INT without a display width.
	$tables['orders']['subtotal']['Type'] = 'int';
	$tables['orders']['total']['Type'] = 'int(10) unsigned';
	$tables['orders']['refunded_amount']['Type'] = 'decimal(20,0)';
	$tables['orders']['tax_number']['Type'] = 'varchar(64)';
	$tables['contacts']['tax_number'] = array('Collation' => 'latin5_turkish_ci', 'Comment' => "the shop's") + $tables['contacts']['tax_number'];
	$tables['form_field_options']['label']['Type'] = 'text';
	$tables['form_field_options']['value']['Type'] = 'varchar(1000)';
	$tables['form_field_options']['email_address']['Type'] = 'varchar(255)';
	$answer = waited_columns_test_step($tables);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		'ALTER TABLE `erp_account_transactions` ADD `customer_notified_at` INT(10) UNSIGNED NOT NULL DEFAULT 0',
		'ALTER TABLE `orders` MODIFY `subtotal` BIGINT NULL DEFAULT NULL, MODIFY `total` BIGINT UNSIGNED NULL DEFAULT NULL',
		"ALTER TABLE `contacts` MODIFY `business_zip_code` VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, MODIFY `tax_number` VARCHAR(32) COLLATE latin5_turkish_ci NOT NULL DEFAULT '' COMMENT 'the shop\\'s'",
	), $answer['writes'][0] ?? $answer, 'nothing is narrowed or added twice, a missing table is passed');
	pg_assert_same(array(), $answer['writes'][1]);
}

function test_waited_columns_step_starts_no_alter_in_a_spent_pass()
{
	$answer = waited_columns_test_step(waited_columns_test_tables(), true);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $answer['writes'] ?? $answer);
	pg_assert_same(array(true, true), $answer['paused']);
}

function test_waited_columns_are_in_the_installation_baseline()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$moment = 'int(10) unsigned NOT NULL DEFAULT 0';

	foreach (array(
		'erp_invoices' => array('no_tax_charged' => 'tinyint(1) NOT NULL DEFAULT 0'),
		'order_return_items' => array('unsent_quantity' => 'int(10) unsigned DEFAULT NULL'),
		'erp_account_transactions' => array('overdue_notified_at' => $moment, 'overdue_second_notified_at' => $moment,
			'overdue_snoozed_until' => $moment, 'customer_notified_at' => $moment),
		'ws_personal_plans' => array('repeat_day' => 'tinyint(3) unsigned NOT NULL DEFAULT 0'),
		'order_items' => array('piece_places' => 'int(10) unsigned DEFAULT NULL'),
		'orders' => array('subtotal' => 'bigint(20)', 'total' => 'bigint(20)', 'refunded_amount' => 'bigint(20)', 'tax_number' => 'varchar(32)'),
		'contacts' => array('company' => 'varchar(255)', 'business_zip_code' => 'varchar(50)', 'tax_number' => 'varchar(32)'),
		'form_field_options' => array('label' => 'varchar(1000)', 'value' => 'varchar(1000)', 'email_address' => 'varchar(255)'),
		'verified_shipping_addresses' => array('address_1' => 'varchar(255)', 'address_2' => 'varchar(255)'),
	) as $table => $columns) {
		pg_assert_same(1, preg_match('/CREATE TABLE `' . $table . '` \((.*?)\n\) ENGINE/s', $sql, $match), $table);

		foreach ($columns as $column => $type) {
			pg_assert_contains("\n  `" . $column . '` ' . $type, $match[1], $table . '.' . $column);
		}
	}
}
