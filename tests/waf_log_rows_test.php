<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rows of the firewall log (waf.php): a repeated event takes no
 * new id, its row holds the reference of the newest refusal, and the row cap
 * counts rows, not ids. The product's functions run
 * in a namespace where stand-ins for mysqli answer from an SQLite table.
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
require_once(PG_FUNCTIONS_DIR . '/waf.php');

function pg_test_waf_log_world()
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$code = 'namespace PgTestWafLog;
			class db { public static $con; public static $changed = 0; public static $inserts = 0; public static $cap = 20000; public static $reference = ""; }
			function mysqli_query($con, $sql) {
				db::$inserts += (strncmp($sql, "INSERT", 6) === 0) ? 1 : 0;
				$sql = str_replace(array("ON DUPLICATE KEY UPDATE", "GREATEST("), array("ON CONFLICT(event_key, window_start) DO UPDATE SET", "max("), $sql);
				$result = $con->query($sql);
				db::$changed = $result ? $result->rowCount() : -1;
				return $result;
			}
			function mysqli_affected_rows($con) { return db::$changed; }
			function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC) ?: null; }
			function waf_escape($value) { return str_replace("\'", "\'\'", (string) $value); }
			function waf_schema_ready() { return true; }
			function waf_client_ip() { return "203.0.113.7"; }
			function waf_reference() { return db::$reference; }
			function waf_setting($name, $default) { return db::$cap; }
		';

		foreach (array('waf_log_event', 'waf_log_repeat', 'waf_log_reference_set', 'waf_log_cap_cut_off', 'waf_enforce_log_cap') as $function) {
			if (function_exists($function)) {
				$code .= pg_test_function_source($function);
			}
		}

		// SQLite has no DELETE ... LIMIT; the slice is not what is asked here.
		eval(str_replace(' LIMIT 10000', '', $code));
	}

	$con = new PDO('sqlite::memory:');
	$con->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$con->exec('CREATE TABLE waf_log (id INTEGER PRIMARY KEY AUTOINCREMENT, event_key TEXT, window_start INT, hit_count INT, ip_address TEXT,
		action TEXT, rule_id TEXT, category TEXT, score INT, method TEXT, request_url TEXT, target TEXT, matched TEXT, user_agent TEXT,
		user_id INT, reference TEXT, log_timestamp INT, last_seen INT, UNIQUE (event_key, window_start))');

	\PgTestWafLog\db::$con = $con;
	\PgTestWafLog\db::$inserts = 0;
	\PgTestWafLog\db::$cap = 20000;
	\PgTestWafLog\db::$reference = 'FIRST';

	return $con;
}

// InnoDB takes an id for every INSERT, the ones that end as an update too.
function test_waf_log_repeat_takes_no_new_id()
{
	$con = pg_test_waf_log_world();

	for ($i = 0; $i < 5; $i++) {
		\PgTestWafLog\waf_log_event('block', 'sqli-x', 'sqli', 5 + $i, 'q', 'x');
	}

	$rows = $con->query('SELECT hit_count, score FROM waf_log ORDER BY id')->fetchAll(PDO::FETCH_NUM);
	pg_assert_same(5, (int) array_sum(array_column($rows, 0)), 'every occurrence is counted');
	pg_assert_same(9, (int) max(array_column($rows, 1)), 'the highest score');

	// The five may straddle two windows of the log.
	pg_assert_same(count($rows), \PgTestWafLog\db::$inserts, 'one INSERT a row');
}

// A reader who was refused twice quotes the code of the page they see last.
function test_waf_log_row_holds_the_newest_refusals_reference()
{
	foreach (array('block' => 'LAST', 'rate' => 'LAST', 'would-block' => 'FIRST', 'log' => 'FIRST') as $action => $expected) {
		$con = pg_test_waf_log_world();
		\PgTestWafLog\waf_log_event($action, 'x', 'sqli', 5, 'q', 'x');
		\PgTestWafLog\db::$reference = 'LAST';
		\PgTestWafLog\waf_log_event($action, 'x', 'sqli', 5, 'q', 'x');

		// Two rows only when the two fell on either side of a window's end.
		$references = $con->query('SELECT reference FROM waf_log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
		pg_assert_same((count($references) === 2) ? array('FIRST', 'LAST') : array($expected), $references, $action);
	}
}

function test_waf_log_cap_counts_rows_not_ids()
{
	$con = pg_test_waf_log_world();
	\PgTestWafLog\db::$cap = 5;

	foreach (array(1, 2, 3, 90000) as $id) {
		$con->exec("INSERT INTO waf_log (id, event_key, window_start) VALUES ($id, 'k$id', 0)");
	}

	pg_assert_same(0, \PgTestWafLog\waf_log_cap_cut_off(), 'four rows under a cap of five, far apart in their ids');

	foreach (array(90010, 90020, 90030) as $id) {
		$con->exec("INSERT INTO waf_log (id, event_key, window_start) VALUES ($id, 'k$id', 0)");
	}

	pg_assert_same(2, \PgTestWafLog\waf_log_cap_cut_off(), 'two rows over it');
	\PgTestWafLog\waf_enforce_log_cap();
	pg_assert_same(array(3, 90000, 90010, 90020, 90030), array_map('intval', $con->query('SELECT id FROM waf_log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));

	\PgTestWafLog\db::$cap = 0;
	pg_assert_same(0, \PgTestWafLog\waf_log_cap_cut_off(), 'no cap');
}
