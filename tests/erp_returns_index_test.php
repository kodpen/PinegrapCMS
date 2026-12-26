<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reads of an invoice's returns: erp_invoices has an index that
 * starts with parent_invoice_id (upgrade_2026_11_0_erp_returns_index(),
 * 11.0.344, and the installation baseline), the step changes nothing the
 * second time, and the Invoices list asks for the returns of all its rows
 * with one query. The step runs in a child process on the real runner,
 * against a database layer answered from an array.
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

// Runs a script in a process of its own and answers what it printed as JSON;
// null when PHP cannot be started again.
function erp_returns_index_test_child($script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgreturns');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script);

	$output = array();
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);

	$answer = json_decode((string) end($output), true);

	return is_array($answer) ? $answer : array('output' => $output);
}

// Runs the step twice on the given tables (table => index names). With $spent
// the pass has run a statement and used its budget before the step starts.
function erp_returns_index_test_step($tables, $spent = false)
{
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

function db_items($sql)
{
	if (!preg_match("/^SHOW INDEX FROM `?(\w+)`? WHERE Key_name = '(\w+)'$/", $sql, $m) || !isset($GLOBALS['fake_tables'][$m[1]])) {
		throw new Exception('unexpected db_items: ' . $sql);
	}
	return in_array($m[2], $GLOBALS['fake_tables'][$m[1]], true) ? array(array('Key_name' => $m[2])) : array();
}

function db_item($sql)
{
	$rows = db_items($sql);
	return $rows ? $rows[0] : array();
}

function db($sql)
{
	$GLOBALS['fake_writes'][] = $sql;
	if (!preg_match('/^ALTER TABLE `?(\w+)`? ADD INDEX (\w+) \([\w, ]+\)$/', $sql, $m) || !isset($GLOBALS['fake_tables'][$m[1]])
		|| in_array($m[2], $GLOBALS['fake_tables'][$m[1]], true)) {
		throw new Exception('unexpected db: ' . $sql);
	}
	$GLOBALS['fake_tables'][$m[1]][] = $m[2];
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
		upgrade_2026_11_0_erp_returns_index();
	} catch (InstallPauseException $e) {
		$paused = true;
	}
	$answer['writes'][] = $GLOBALS['fake_writes'];
	$answer['skipped'][] = (int) $install_runner['skipped'] - $before;
	$answer['paused'][] = $paused;
}
$answer['tables'] = $GLOBALS['fake_tables'];

echo json_encode($answer);
PHP;

	return erp_returns_index_test_child("\$spent = " . var_export($spent, true) . ";\n\$GLOBALS['fake_tables'] = " . var_export($tables, true) . ";\n" . $script);
}

function test_erp_returns_index_step_is_called_once_under_a_label_of_its_own()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_erp_returns_index\(\);\s+\/\/ 11\.0\.344$/m', $source), 'called once, its label beside the call');
	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $labels);
	pg_assert_same(1, count(array_keys($labels[1], '11.0.344', true)), 'no other step carries 11.0.344');
}

function test_erp_returns_index_step_adds_one_index_and_runs_twice()
{
	$answer = erp_returns_index_test_step(array('erp_invoices' => array('PRIMARY', 'uniq_number', 'idx_status')));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('ALTER TABLE `erp_invoices` ADD INDEX idx_parent_invoice (parent_invoice_id, doc_type, status, grand_total)'),
		array(),
	), $answer['writes'] ?? $answer, 'one plain index, then nothing');
	pg_assert_same(array(0, 1), $answer['skipped'], 'the second run counts it as in place');
}

function test_erp_returns_index_step_skips_a_missing_table_and_pauses_when_spent()
{
	$none = erp_returns_index_test_step(array());

	if ($none === null) {
		return;
	}

	pg_assert_same(array(array(), array()), $none['writes'] ?? $none, 'no statement without the table');

	$missing = erp_returns_index_test_step(array('erp_invoices' => array('PRIMARY')), true);
	pg_assert_same(array(array(), array()), $missing['writes'] ?? $missing, 'no ALTER starts in a spent pass');
	pg_assert_same(array(true, true), $missing['paused']);

	$done = erp_returns_index_test_step(array('erp_invoices' => array('PRIMARY', 'idx_parent_invoice')), true);
	pg_assert_same(array(false, false), $done['paused'] ?? $done, 'an index in place is passed');
}

function test_erp_returns_index_is_in_the_installation_baseline()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	pg_assert_same(1, preg_match('/CREATE TABLE `erp_invoices` \((.*?)\n\) ENGINE/s', $sql, $table));
	pg_assert_contains('KEY `idx_parent_invoice` (`parent_invoice_id`,`doc_type`,`status`,`grand_total`)', $table[1]);
}

// The returns of a page of invoices come with one query, and the open amount
// of a row that was given them asks for none.
function test_erp_invoice_list_reads_the_returns_once()
{
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$GLOBALS['reads'] = array();
function db_items($sql) { $GLOBALS['reads'][] = $sql; return array(array('parent_invoice_id' => '2', 'returned' => '300')); }
function db_value($sql) { $GLOBALS['reads'][] = $sql; return 0; }
function erp_invoice_returned_total($id) { $GLOBALS['reads'][] = 'one ' . $id; return 40; }
require $pg_dir . '/includes/erp/settlement.php';

$rows = array();
foreach (array(1, 2, 3) as $id) {
	$rows[] = array('id' => (string) $id, 'doc_type' => 'invoice', 'status' => 'issued', 'grand_total' => '1000', 'paid_total' => '100');
}
$returned = erp_invoices_returned_totals($rows);
$open = array();
foreach ($rows as $row) {
	$open[] = erp_invoice_open_amount($row, $returned[(int) $row['id']] ?? 0);
}
$answer = array('returned' => $returned, 'open' => $open, 'reads' => $GLOBALS['reads']);
$GLOBALS['reads'] = array();
$answer['none'] = erp_invoices_returned_totals(array());
$answer['none_reads'] = count($GLOBALS['reads']);
$answer['alone'] = erp_invoice_open_amount($rows[0]);
$answer['alone_reads'] = $GLOBALS['reads'];
echo json_encode($answer);
PHP;
	$answer = erp_returns_index_test_child($script);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(900, 600, 900), $answer['open'] ?? $answer);
	pg_assert_same(array('2' => 300), $answer['returned']);
	pg_assert_same(1, count($answer['reads']), 'one read for three invoices');
	pg_assert_contains('parent_invoice_id IN (1,2,3)', $answer['reads'][0]);
	pg_assert_contains("doc_type = 'return'", $answer['reads'][0]);
	pg_assert_contains("status <> 'cancelled'", $answer['reads'][0]);
	pg_assert_same(0, $answer['none_reads'], 'an empty list asks nothing');
	pg_assert_same(860, $answer['alone'], 'without the figure the invoice is asked for its own');
	pg_assert_same(array('one 1'), $answer['alone_reads']);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_invoices.php');
	pg_assert_contains('$returned_totals = erp_invoices_returned_totals($invoices);', $source);
	pg_assert_contains('erp_invoice_open_amount($invoice, $returned_totals[$id] ?? 0)', $source);
	pg_assert_false(strpos($source, 'erp_invoice_open_amount($invoice)') !== false, 'no read an invoice');
}
