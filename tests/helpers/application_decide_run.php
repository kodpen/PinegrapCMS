<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_application_decide() over SQLite for
 * tests/application_decide_shown_test.php: two people save from the same
 * list, the second after the first has written. The
 * function runs in a namespace of its own, beside small stand-ins of what it
 * calls. Prints JSON.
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

class db { public static $con; public static $rows = 0; }

function decide_rows($sql, array $params = array())
{
	$statement = db::$con->prepare($sql);
	$statement->execute($params);
	db::$rows = $statement->rowCount();

	return $statement;
}

$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');
$code = '';

foreach (array('pg_application_decision_allowed', 'pg_application_decision_key', 'pg_application_decide') as $function) {
	preg_match('/^function ' . $function . '\(.*?^\}/ms', $source, $match);
	$code .= $match[0] . "\n";
}

eval('namespace PgDecide; use db;
	function _pg_application_rows($sql, $params) { return \decide_rows($sql, $params)->fetchAll(\PDO::FETCH_ASSOC); }
	function db_q($sql, $params) { return (bool) \decide_rows(str_replace("UNIX_TIMESTAMP()", "1", $sql), $params); }
	function mysqli_affected_rows($con) { return db::$rows; }
	function pg_application_entry_counts_sql() { return "1 = 1"; }
	function pg_application_event_row($id) { return null; }
	function pg_audit() {}
	' . $code);

db::$con = new PDO('sqlite::memory:');
db::$con->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
db::$con->exec('CREATE TABLE application_entries (id INT, program_id INT, decision INT, decided_at INT, decided_by INT, mailed_at INT, updated_at INT)');

// The page showed no decision on any of the four. Meanwhile a colleague
// accepted 1 and rejected 2.
db::$con->exec('INSERT INTO application_entries VALUES (1, 7, 1, 1, 30, 0, 1), (2, 7, 2, 1, 30, 0, 1), (3, 7, 0, 0, 0, 0, 0), (4, 7, 0, 0, 0, 0, 0)');

$result = PgDecide\pg_application_decide(array('id' => 7, 'waitlist_auto' => 0), array(1, 2, 3), 2, 40, array(1 => '0', 2 => '0', 3 => '0', 4 => '0'));

echo json_encode(array(
	'result' => $result,
	'stored' => array_map(function ($row) {
		return $row['decision'] . ' by ' . $row['decided_by'];
	}, decide_rows('SELECT decision, decided_by FROM application_entries ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)),
));
