<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the width of an address line: the step that widens Address 1 and
 * Address 2 of orders, ship_tos, address_book and contacts
 * (upgrade_2026_11_0_address_line_widths(), 11.0.346) and the function that
 * says the limit (pg_address_line_length()), which answers 255 only where
 * all ten columns are that wide. The step runs in a child process on the
 * real runner, against a database layer answered from an array.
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

function address_line_widths_test_columns()
{
	return array(
		'orders'       => array('billing_address_1', 'billing_address_2'),
		'ship_tos'     => array('address_1', 'address_2'),
		'address_book' => array('address_1', 'address_2'),
		'contacts'     => array('business_address_1', 'business_address_2', 'home_address_1', 'home_address_2'),
	);
}

// The four tables as SHOW FULL COLUMNS gives them before the step.
function address_line_widths_test_tables($type = 'varchar(50)')
{
	$tables = array();

	foreach (address_line_widths_test_columns() as $table => $columns) {
		$nullable = in_array($table, array('orders', 'contacts'), true);

		foreach ($columns as $column) {
			$tables[$table][$column] = array('Type' => $type, 'Collation' => 'utf8mb4_unicode_ci',
				'Null' => $nullable ? 'YES' : 'NO', 'Default' => $nullable ? null : '', 'Comment' => '');
		}
	}

	return $tables;
}

// Runs the step twice; null when PHP cannot be started again. With $spent the
// pass has run a statement and used its budget before the step starts.
function address_line_widths_test_step($tables, $spent = false)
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
	return isset($GLOBALS['fake_tables'][$m[1]][$m[2]]) ? array('Field' => $m[2]) + $GLOBALS['fake_tables'][$m[1]][$m[2]] : false;
}

function db_items($sql)
{
	if (!preg_match("/^SHOW FULL COLUMNS FROM `(\w+)` WHERE Field IN \(([\w', ]+)\)$/", $sql, $m) || !isset($GLOBALS['fake_tables'][$m[1]])) {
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
	if (!preg_match('/^ALTER TABLE `(\w+)` MODIFY /', $sql, $m)) {
		throw new Exception('unexpected db: ' . $sql);
	}
	preg_match_all('/MODIFY `(\w+)` VARCHAR\((\d+)\)/', $sql, $columns, PREG_SET_ORDER);
	foreach ($columns as $column) {
		$GLOBALS['fake_tables'][$m[1]][$column[1]]['Type'] = 'varchar(' . $column[2] . ')';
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

$answer = array('writes' => array(), 'skipped' => array(), 'paused' => array());
foreach (array(1, 2) as $run) {
	$GLOBALS['fake_writes'] = array();
	$before = (int) $install_runner['skipped'];
	$paused = false;
	try {
		upgrade_2026_11_0_address_line_widths();
	} catch (InstallPauseException $e) {
		$paused = true;
	}
	$answer['writes'][] = $GLOBALS['fake_writes'];
	$answer['skipped'][] = (int) $install_runner['skipped'] - $before;
	$answer['paused'][] = $paused;
}

echo json_encode($answer);
PHP;

	$file = @tempnam(sys_get_temp_dir(), 'pgaddress');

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

function test_address_line_widths_step_is_called_once_under_a_label_of_its_own()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_address_line_widths\(\);\s+\/\/ 11\.0\.346$/m', $source), 'called once, its label beside the call');
	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $labels);
	pg_assert_same(1, count(array_keys($labels[1], '11.0.346', true)), 'no other step carries 11.0.346');
}

function test_address_line_widths_step_alters_each_table_once_and_runs_twice()
{
	$answer = address_line_widths_test_step(address_line_widths_test_tables());

	if ($answer === null) {
		return;
	}

	$nullable = ' VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL';
	$filled = " VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''";

	pg_assert_same(array(
		array(
			'ALTER TABLE `orders` MODIFY `billing_address_1`' . $nullable . ', MODIFY `billing_address_2`' . $nullable,
			'ALTER TABLE `ship_tos` MODIFY `address_1`' . $filled . ', MODIFY `address_2`' . $filled,
			'ALTER TABLE `address_book` MODIFY `address_1`' . $filled . ', MODIFY `address_2`' . $filled,
			'ALTER TABLE `contacts` MODIFY `business_address_1`' . $nullable . ', MODIFY `business_address_2`' . $nullable
				. ', MODIFY `home_address_1`' . $nullable . ', MODIFY `home_address_2`' . $nullable,
		),
		array(),
	), $answer['writes'] ?? $answer, 'one ALTER a table, then nothing');
	pg_assert_same(array(0, 10), $answer['skipped'], 'the second run counts all ten as in place');
}

function test_address_line_widths_step_keeps_each_columns_own_definition()
{
	$tables = address_line_widths_test_tables();
	unset($tables['orders'], $tables['contacts']['home_address_2']);
	$tables['ship_tos']['address_1'] = array('Type' => 'varchar(50)', 'Collation' => 'latin5_turkish_ci', 'Null' => 'NO', 'Default' => null, 'Comment' => "the shop's");
	$tables['ship_tos']['address_2']['Type'] = 'varchar(400)';
	$tables['address_book']['address_1']['Type'] = 'varchar(255)';
	$tables['contacts']['business_address_1']['Type'] = 'text';
	$answer = address_line_widths_test_step($tables);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		"ALTER TABLE `ship_tos` MODIFY `address_1` VARCHAR(255) COLLATE latin5_turkish_ci NOT NULL COMMENT 'the shop\\'s'",
		"ALTER TABLE `address_book` MODIFY `address_2` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''",
		'ALTER TABLE `contacts` MODIFY `business_address_2` VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL, MODIFY `home_address_1` VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL',
	), $answer['writes'][0] ?? $answer, 'a wider or a TEXT column is never narrowed, a missing one is passed');
	pg_assert_same(array(), $answer['writes'][1]);
}

function test_address_line_widths_step_starts_no_alter_in_a_spent_pass()
{
	$short = address_line_widths_test_step(address_line_widths_test_tables(), true);

	if ($short === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $short['writes'] ?? $short);
	pg_assert_same(array(true, true), $short['paused']);

	$done = address_line_widths_test_step(address_line_widths_test_tables('varchar(255)'), true);
	pg_assert_same(array(false, false), $done['paused'] ?? $done, 'columns in place are not waited for');
}

function test_address_line_widths_are_in_the_installation_baseline()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach (address_line_widths_test_columns() as $table => $columns) {
		pg_assert_same(1, preg_match('/CREATE TABLE `' . $table . '` \((.*?)\n\) ENGINE/s', $sql, $match), $table);

		foreach ($columns as $column) {
			$rest = in_array($table, array('orders', 'contacts'), true) ? 'DEFAULT NULL' : "NOT NULL DEFAULT ''";
			pg_assert_contains('`' . $column . '` varchar(255) ' . $rest . ',', $match[1], $table . '.' . $column);
		}
	}
}

function test_address_line_length_is_the_narrowest_columns()
{
	$types = array_fill(0, 10, 'varchar(255)');
	pg_assert_same(255, pg_address_line_length_from_types($types), 'all ten are wide');

	$types[7] = 'varchar(50)';
	pg_assert_same(50, pg_address_line_length_from_types($types), 'one still short: an upgrade cut in the middle');

	$types[7] = '';
	pg_assert_same(50, pg_address_line_length_from_types($types), 'one that cannot be read');
	pg_assert_same(50, pg_address_line_length_from_types(array()));

	$types[7] = 'varchar(400)';
	$types[8] = 'text';
	pg_assert_same(255, pg_address_line_length_from_types($types), 'wider by hand: still 255');

	$types[8] = 'enum(\'a\')';
	pg_assert_same(50, pg_address_line_length_from_types($types), 'a type that is no text');
}

function test_address_line_length_asks_about_the_ten_columns()
{
	pg_assert_same(address_line_widths_test_columns(), pg_address_line_columns());
	pg_assert_same(50, pg_address_line_length(), 'no database to ask: the width of the last release');

	$fields = pg_address_text_fields();
	pg_assert_same(50, $fields['address_1'][0]);
	pg_assert_same(50, $fields['address_2'][0]);

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return $text; }
function pg_address_labels($country) { return array('city' => 'City', 'state' => 'State / Province'); }
function pg_schema_column_type($table, $column)
{
	return (($table . '.' . $column) === $GLOBALS['short']) ? 'varchar(50)' : 'varchar(255)';
}
require $pg_dir . '/includes/fn/address_lengths.php';

$answer = array();
foreach (array('', 'ship_tos.address_2') as $short) {
	$fields = pg_address_text_fields();
	$line = pg_address_text_field('shipping_12_address_2');
	$answer[] = array($fields['address_1'][0], $fields['address_2'][0], $line[0], $fields['company'][0]);
}
echo json_encode($answer);
PHP;

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . '; ' . $script) . ' 2>&1', $output);

	pg_assert_same(array(array(255, 255, 255, 50), array(50, 50, 50, 50)), json_decode(implode("\n", $output), true),
		'wide where all ten columns are, short while one is not; names and company stay');
}
