<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the step of 2026.11.0 that cuts the Card Number filters of the
 * Order Reports saved before a save kept the last four digits only: what is
 * cut, what stays, the second run, the count of reports, and that a failed
 * write names no digit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/migration_step_run.php');

// Runs $body over saved filters of report, field, operator and value; the
// values travel in base64, since one of them is not UTF-8. Null without SQLite.
function order_report_card_numbers_step_run(array $rows, $body)
{
	foreach ($rows as $index => $row) {
		$rows[$index][3] = base64_encode($row[3]);
	}

	return pg_test_migration_step_run('$rows = ' . var_export($rows, true) . ';' . <<<'PHP'

$pdo->exec("CREATE TABLE order_report_filters (id INTEGER PRIMARY KEY, order_report_id INT, field TEXT, operator TEXT, value TEXT)");
$insert = $pdo->prepare('INSERT INTO order_report_filters (order_report_id, field, operator, value) VALUES (?, ?, ?, ?)');
foreach ($rows as $row) { $row[3] = base64_decode($row[3]); $insert->execute($row); }
$step = 'upgrade_2026_11_0_report_card_numbers';
$values = function () { return array_map('base64_encode', array_column(db_items('SELECT value FROM order_report_filters ORDER BY id'), 'value')); };

PHP
		. $body);
}

function test_order_report_card_numbers_step_cuts_once()
{
	$rows = array();
	$expected = array();
	$cut = array(
		'4111111111111111' => '1111', '4111 1111 1111 1234' => '1234', '4111-1111-1111-1234' => '1234', '*4111111111111234' => '1234',
		'12345' => '2345', '４１１１１１１１１１１１１２３４' => '１２３４', "4111111111111234\xff" => '1234',
	);

	foreach ($cut as $value => $kept) {
		$rows[] = array(1, 'card_number', 'is equal to', (string) $value);
		$expected[] = $kept;
	}

	foreach (array('contains', 'does not contain', 'is not equal to', 'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to') as $operator) {
		$rows[] = array(2, 'card_number', $operator, '4111111111111234');
		$expected[] = '1234';
	}

	foreach (array('1234', ' 12 34 ', '12', '', 'abc', '************1234', "abc\xff", "12\xff34") as $value) {
		$rows[] = array(3, 'card_number', 'is equal to', $value);
		$expected[] = $value;
	}

	foreach (array('order_number', 'billing_phone_number', '') as $field) {
		$rows[] = array(4, $field, 'contains', '4111111111111111');
		$expected[] = '4111111111111111';
	}

	$out = order_report_card_numbers_step_run($rows, '$first = run($step); $after = $values(); $written = count($writes); $said = $writes;'
		. ' $second = run($step); $out = array($first, $after, $written, $second, $values(), count($writes), $said);');

	if ($out === null) {
		return;
	}

	foreach ($expected as $index => $value) {
		pg_assert_same(bin2hex($value), bin2hex(base64_decode($out[1][$index])), 'row ' . ($index + 1) . ', ' . $rows[$index][2]);
	}

	pg_assert_same(array('Order Reports: 2 saved reports now keep only the last four digits of a card number.'), $out[0], 'the reports are counted, not their filters');
	pg_assert_same(count($cut) + 7, $out[2], 'only what is cut is written');
	pg_assert_same(false, strpos(implode("\n", $out[6]), '4111'), 'no old value stands in a statement');
	pg_assert_same(array('order_report_filters.value: no card number to cut'), $out[3], 'the second run');
	pg_assert_same($out[1], $out[4], 'the second run changes nothing');
	pg_assert_same($out[2], $out[5], 'the second run writes nothing');
}

function test_order_report_card_numbers_step_one_none_and_no_table()
{
	$one = order_report_card_numbers_step_run(array(array(5, 'card_number', 'contains', '4111111111111111')), '$out = run($step);');

	if ($one === null) {
		return;
	}

	pg_assert_same(array('Order Reports: 1 saved report now keeps only the last four digits of a card number.'), $one);
	pg_assert_same(array('order_report_filters.value: no card number to cut'), order_report_card_numbers_step_run(array(), '$out = run($step);'), 'an empty table');
	pg_assert_same(array('order_report_filters does not exist, skipped'), order_report_card_numbers_step_run(array(), '$pdo->exec("DROP TABLE order_report_filters"); $out = run($step);'), 'no table');
}

// The runner would print the head of the statement and the server's message.
function test_order_report_card_numbers_step_failed_write_names_no_digit()
{
	$out = order_report_card_numbers_step_run(array(array(5, 'card_number', 'contains', '4111111111119876')), <<<'PHP'
$pdo = new class($pdo) {
	private $pdo;
	public function __construct($pdo) { $this->pdo = $pdo; }
	public function query($sql) { return $this->pdo->query($sql); }
	public function exec($sql) { return install_query_failed($sql, 1366, "Incorrect string value: '9876'"); }
};
$install_runner['active'] = true;
try { $step(); $out = 'no error'; } catch (Exception $e) { $out = install_describe_error($e); }
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('message' => 'MySQL error 1366: order_report_filters.value, id 1', 'statement' => ''), $out);
}
