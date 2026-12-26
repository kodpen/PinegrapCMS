<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the upgrade step that gives the receipts, payments, cheques and
 * notes from before the update the name and tax number of their account: only
 * empty copies, only the two columns, one name on both sides of a
 * cancellation and a bounce, in pieces, after a cut and twice.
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

// Accounts 4 (a German firm), 5 (a person without a tax number), 6 (a UK firm)
// and 7 (no name); account 9 is gone. all() is every row of both tables,
// names($ids) "name|number" of till movements, $fill the step.
function erp_account_copy_fill_run($body)
{
	return pg_test_migration_step_run(<<<'PHP'
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title TEXT, tax_number TEXT)");
$pdo->exec("INSERT INTO erp_accounts VALUES (4, ' Weber GmbH ', 'DE129273398'), (5, 'Jane Miller', ''), (6, 'Harris & Sons Ltd', 'GB340558812'), (7, ' ', '55')");
$pdo->exec("CREATE TABLE erp_cash_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, doc_type TEXT, doc_id INTEGER, amount INTEGER, created_at INTEGER, account_title TEXT DEFAULT '', account_tax_number TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE erp_cheques (id INTEGER PRIMARY KEY, account_id INTEGER, status TEXT, close_cash_id INTEGER, updated_at INTEGER, account_title TEXT DEFAULT '', account_tax_number TEXT DEFAULT '')");
$pdo->exec("INSERT INTO erp_cash_transactions VALUES
	(1, 4, 'collection', 0, 1000, 11, '', ''),
	(2, 5, 'payment', 0, 2000, 12, '', ''),
	(3, 0, 'expense', 0, 300, 13, '', ''),
	(4, 9, 'collection', 0, 400, 14, '', ''),
	(5, 7, 'collection', 0, 500, 15, '', ''),
	(6, 6, 'collection', 0, 600, 16, 'Harris Brothers', ''),
	(7, 4, 'cancel', 1, 1000, 17, '', ''),
	(8, 6, 'payment', 0, 800, 18, '', ''),
	(9, 6, 'cancel', 6, 600, 19, '', ''),
	(10, 4, 'cancel', 99, 100, 20, '', '')");
$pdo->exec("INSERT INTO erp_cheques VALUES (1, 6, 'bounced', 8, 21, 'Harris & Co', 'GB1'), (2, 5, 'portfolio', 0, 22, '', ''), (3, 9, 'given', 0, 23, '', '')");
$fill = 'upgrade_2026_11_0_erp_account_copy_fill';
function all() { return array(db_items('SELECT * FROM erp_cash_transactions ORDER BY id'), db_items('SELECT * FROM erp_cheques ORDER BY id')); }
function names($ids, $table = 'erp_cash_transactions') {
	return array_column(db_items("SELECT account_title || '|' || account_tax_number AS name FROM " . $table . " WHERE id IN (" . $ids . ") ORDER BY id"), 'name');
}
PHP
		. "\n" . $body);
}

function test_erp_account_copy_fill_takes_the_account_once()
{
	$run = erp_account_copy_fill_run(<<<'PHP'
$before = all();
run($fill);
$out = array('cash' => names('1,2,3,4,5,6'), 'cheques' => names('1,2,3', 'erp_cheques'));
$after = all();
foreach (array(0, 1) as $t) { foreach ($after[$t] as $i => $row) { unset($row['account_title'], $row['account_tax_number'], $before[$t][$i]['account_title'], $before[$t][$i]['account_tax_number']); $out['others'][] = ($row === $before[$t][$i]); } }
$pdo->exec("UPDATE erp_accounts SET title = 'Weber Holding SE', tax_number = 'DE811907980' WHERE id = 4");
$writes = array();
$notes = run($fill);
$out['again'] = array(count($writes), $after === all(), count($notes));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Weber GmbH|DE129273398', 'Jane Miller|', '|', '|', '|', 'Harris Brothers|'), $run['cash'] ?? $run, 'the account, both columns from it; no account, a gone one or one without a name stays empty; a copy is kept');
	pg_assert_same(array('Harris & Co|GB1', 'Jane Miller|', '|'), $run['cheques']);
	pg_assert_same(array(), array_values(array_diff(array_map('intval', $run['others']), array(1))), 'no other column changes');
	pg_assert_same(array(0, true, 1), $run['again'], 'the second run writes nothing, and a renamed account leaves the paper as it was');
}

// A cancellation reads the movement it takes back and a bounce its cheque,
// not the account as it is now.
function test_erp_account_copy_fill_gives_both_sides_one_name()
{
	$run = erp_account_copy_fill_run('run($fill); $out = names("7,8,9,10");');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Weber GmbH|DE129273398', 'Harris & Co|GB1', 'Harris Brothers|', 'Weber GmbH|DE129273398'), $run, 'a cancellation whose movement is gone reads the account');
}

// Cut after any of its writes, with the account renamed before the next run.
function test_erp_account_copy_fill_after_a_cut()
{
	$run = erp_account_copy_fill_run(<<<'PHP'
$pdo->exec("UPDATE erp_cheques SET account_title = '', account_tax_number = ''");
$start = all();
for ($cut = 0; $cut < 9; $cut++) {
	$pdo->exec("UPDATE erp_accounts SET title = 'Harris & Sons Ltd' WHERE id = 6");
	$pdo->exec("UPDATE erp_accounts SET title = 'Weber GmbH' WHERE id = 4");
	foreach (array('erp_cash_transactions', 'erp_cheques') as $t => $table) { foreach ($start[$t] as $row) { $pdo->exec("UPDATE $table SET account_title = '" . e($row['account_title']) . "', account_tax_number = '' WHERE id = " . $row['id']); } }
	$writes = array();
	$stop_after = $cut;
	$notes = run($fill);
	$pdo->exec("UPDATE erp_accounts SET title = 'Harris Group plc' WHERE id = 6");
	$pdo->exec("UPDATE erp_accounts SET title = 'Weber Holding SE' WHERE id = 4");
	$stop_after = null;
	run($fill);
	$cash = names('1,7,8');
	$out[] = array(end($notes) === 'cut', $cash[0] === $cash[1], names('1', 'erp_cheques')[0] === $cash[2], strpos($cash[0], 'Weber') === 0);
}
PHP
	);

	if ($run === null) {
		return;
	}

	foreach ($run as $cut => $answer) {
		pg_assert_same(array($cut < 5, true, true, true), $answer, 'cut after write ' . $cut);
	}
}

// Rows of three pieces, with the time of every pass used up.
function test_erp_account_copy_fill_goes_in_pieces()
{
	$run = erp_account_copy_fill_run(<<<'PHP'
$pdo->exec('DELETE FROM erp_cheques');
$pdo->beginTransaction();
for ($id = 11; $id <= 12000; $id++) { $pdo->exec("INSERT INTO erp_cash_transactions (id, account_id, doc_type, doc_id, amount, created_at) VALUES ($id, 4, 'collection', 0, 1, 1)"); }
$pdo->commit();
$spent = true;
$passes = 0;
do { $notes = run($fill); $passes++; } while ((end($notes) === 'paused') && ($passes < 20));
$out = array($passes, (int) db_value("SELECT COUNT(*) FROM erp_cash_transactions WHERE account_id = 4 AND account_title = 'Weber GmbH'"));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(3, 11993), $run, 'a pass fills one piece and the next goes on with the rows still empty');
}

// A new site has no row to fill: nothing is written and no file loaded.
function test_erp_account_copy_fill_leaves_a_new_site_at_once()
{
	$run = erp_account_copy_fill_run(<<<'PHP'
$pdo->exec('DELETE FROM erp_cheques'); $pdo->exec('DELETE FROM erp_cash_transactions'); $pdo->exec('DELETE FROM erp_accounts');
$files = count(get_included_files());
$memory = memory_get_usage();
run($fill);
$out = array(count($writes), count(get_included_files()) - $files, (memory_get_usage() - $memory) < 100000);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, 0, true), $run);
}
