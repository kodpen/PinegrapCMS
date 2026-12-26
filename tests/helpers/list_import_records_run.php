<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Does the row an import of key codes or submitted forms was cut off in over
 * again (includes/fn/list_import_run_records.php), at each place it can be
 * cut, over an in-memory SQLite copy of its tables, and prints what stands
 * there as JSON. A process of its own, because the stand-ins take names the
 * test runner has. Usage: php list_import_records_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class S { public static $pdo; public static $forgotten = 0; }

function e($text) { return str_replace("'", "''", (string) $text); }
function db_items($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : false; }
function generate_form_reference_code() { static $n = 0; return 'CODE' . ++$n; }
function pg_record_revisions_forget($form_id) { S::$forgotten++; }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_records.php');

function fresh()
{
	S::$forgotten = 0;
	S::$pdo = new PDO('sqlite::memory:');
	S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach (array(
		'CREATE TABLE key_codes (id INTEGER PRIMARY KEY, code TEXT, offer_code TEXT, enabled INT, expiration_date TEXT, notes TEXT, single_use INT, report TEXT, user INT)',
		"INSERT INTO key_codes VALUES (5, 'OLD', 'TEN', 0, '0000-00-00', 'was', 1, 'key_code', 3)",
		'CREATE TABLE forms (id INTEGER PRIMARY KEY, reference_code TEXT)',
		'CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT)',
	) as $sql) {
		S::$pdo->exec($sql);
	}
}

// A run in the row whose earlier try left $was in the log.
function run(array $was = array())
{
	$run = array('log' => null, 'left' => array_map('pg_list_run_line', $was), 'was' => $was, 'head' => array('marks' => array('key_codes' => 5)), 'totals' => array('added' => 0, 'changed' => 0, 'key_codes' => array()));

	foreach ($was as $change) {
		pg_list_run_apply($run['totals'], $change);
	}

	return $run;
}

function key_code(array $was, $sql = '')
{
	fresh();

	if ($sql !== '') {
		S::$pdo->exec($sql);
	}

	$run = run($was);
	$values = array('code' => ($was && ($was[0][2] === 'change')) ? 'OLD' : 'NEW', 'offer_code' => 'TEN');
	$over = pg_list_run_key_code_written($run, $values, 74);

	return array($over, $run['totals']['added'], $run['totals']['changed']);
}

$insert = "INSERT INTO key_codes VALUES (6, 'NEW', 'TEN', 1, '0000-00-00', '', 0, 'key_code', 74)";
$add = array('=', 'doing', 'add');
fresh();
$change = array('=', 'doing', 'change', pg_list_run_key_code_rows('OLD'));
$out = array('key_codes' => array(
	'nothing written'       => key_code(array()),
	'before the insert'     => key_code(array($add)),
	'before its note'       => key_code(array($add), $insert),
	'somebody else\'s'      => key_code(array($add), str_replace('74', '75', $insert)),
	'before it is counted'  => key_code(array($add, array('=', 'key_codes', 6, 'new')), $insert),
	'counted'               => key_code(array($add, array('=', 'key_codes', 6, 'new'), array('+', 'added')), $insert),
	'deleted meanwhile'     => key_code(array($add, array('=', 'key_codes', 6, 'new'), array('+', 'added'))),
	'before the update'     => key_code(array($change)),
	'after the update'      => key_code(array($change), "UPDATE key_codes SET notes = 'now', enabled = 1"),
	'used after the update' => key_code(array($change, array('+', 'changed')), "UPDATE key_codes SET notes = 'now', enabled = 0"),
));

// The submitted form of a row: how many stand there, its code, its number.
function form(array $was, $sql = '')
{
	fresh();

	if ($sql !== '') {
		S::$pdo->exec($sql);
	}

	$run = run($was);
	$id = pg_list_run_form($run, function ($code) {
		S::$pdo->exec("INSERT INTO forms (reference_code) VALUES ('" . $code . "')");

		return (int) S::$pdo->lastInsertId();
	});

	return array($id, (int) db_value('SELECT COUNT(*) FROM forms'), S::$forgotten, array_map('intval', pg_list_run_form_answers($run, $id)));
}

$doing = array('=', 'doing', 'form', 'KNOWN');
$insert = "INSERT INTO forms VALUES (9, 'KNOWN'); INSERT INTO form_data (form_id, form_field_id) VALUES (9, 3), (9, 4), (9, 4)";
$out['forms'] = array(
	'a new row'         => form(array()),
	'before the insert' => form(array($doing)),
	'before its note'   => form(array($doing), $insert),
	'noted'             => form(array($doing, array('=', 'forms', 9, 1)), $insert),
	'deleted meanwhile' => form(array($doing, array('=', 'forms', 9, 1))),
);

echo json_encode($out);
