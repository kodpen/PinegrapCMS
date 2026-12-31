<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the conditions of includes/fn/tax_exemption_order.php over an SQLite
 * database held in memory. Prints the answers as JSON after @@RESULT@@.
 *
 * Not a test file: tests/tax_exemption_order_test.php runs it as a process
 * of its own. The module is read into a namespace where the stand-ins below
 * take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgTaxExemptionOrder;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');

class db
{
	public static $con = null;
	public static $ready = true;
	public static $queries = 0;
}

function pg_schema_has($table, $column = '') { return db::$ready; }
function pg_tax_exemptions_ready() { return db::$ready; }
function pg_erp_store_country() { return 'US'; }
function pg_order_item_active_sql($table = 'order_items') { return ' AND (' . $table . '.saved_for_later = 0)'; }
// The site stands five hours west of UTC.
function pg_site_datetime_sql($column) { return "datetime(" . $column . " - 18000, 'unixepoch')"; }
function e($value) { return str_replace("'", "''", (string) $value); }

function db_items($sql)
{
	db::$queries++;

	return db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
}

eval('namespace PgTaxExemptionOrder; ?>' . file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_order.php'));

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
db::$con->exec("CREATE TABLE orders (id INTEGER, status TEXT, type TEXT, contact_id INTEGER, tax_exempt INTEGER, vat_id TEXT, billing_country TEXT COLLATE NOCASE, billing_state TEXT COLLATE NOCASE, order_date INTEGER);
	CREATE TABLE order_items (order_id INTEGER, ship_to_id INTEGER, saved_for_later INTEGER);
	CREATE TABLE ship_tos (id INTEGER, country TEXT COLLATE NOCASE, state TEXT COLLATE NOCASE);
	CREATE TABLE contact_tax_exemptions (id INTEGER, contact_id INTEGER, country TEXT COLLATE NOCASE, state TEXT COLLATE NOCASE, certificate_number TEXT, valid_until TEXT);
	INSERT INTO ship_tos VALUES (1, 'US', 'TX'), (2, 'US', 'CA'), (3, 'DE', '');
	INSERT INTO contact_tax_exemptions VALUES
		(1, 10, 'us', 'tx', 'TX-1', '2026-12-10'), (2, 11, '', '', 'ALL-1', NULL), (3, 12, 'US', '', 'US-1', NULL),
		(4, 13, 'DE', '', 'DE-1', NULL), (5, 0, '', '', 'NOBODY', NULL), (6, 14, 'US', '', 'OLD', '2025-01-01'), (7, 14, 'US', '', 'NEW', NULL)");

// 03:30 UTC on 11 December 2026: 22:30 on the 10th at the site.
$last_evening = gmmktime(3, 30, 0, 12, 11, 2026);
$cases = array(
	'taxed' => array(0, '', 'complete', 'online', 0, 1),
	'exempt, no contact' => array(1, '', 'complete', 'online', 0, 1),
	'exempt, contact gone' => array(1, '', 'complete', 'online', 999, 1),
	'exempt, contact null' => array(1, '', 'complete', 'online', null, 1),
	'reverse charge' => array(1, 'DE123456789', 'complete', 'online', 0, 3),
	'open cart' => array(1, '', 'incomplete', 'online', 0, 1),
	'state, last day' => array(1, '', 'complete', 'online', 10, 1),
	'state, day after' => array(1, '', 'complete', 'online', 10, 1, $last_evening + 7200),
	'another state' => array(1, '', 'complete', 'online', 10, 2),
	'everywhere' => array(1, '', 'exported', 'online', 11, 3),
	'whole country' => array(1, '', 'complete', 'online', 12, 2),
	'another country' => array(1, '', 'complete', 'online', 13, 1),
	'by the billing address' => array(1, '', 'complete', 'online', 13, 0),
	'counter, the shop\'s place' => array(1, '', 'complete', 'local', 12, 0),
	'counter, not the billing address' => array(1, '', 'complete', 'local', 13, 0),
	'ended and live' => array(1, '', 'complete', 'online', 14, 1),
);
$result = array();
$id = 0;

foreach ($cases as $name => $case) {
	$id++;
	db::$con->prepare("INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, 'DE', '', ?)")->execute(array($id, $case[2], $case[3], $case[4], $case[0], $case[1], $case[6] ?? $last_evening));
	db::$con->prepare("INSERT INTO order_items VALUES (?, ?, 0)")->execute(array($id, $case[5]));
	// Put aside for later: it speaks for nobody's place.
	db::$con->exec("INSERT INTO order_items VALUES (" . $id . ", 3, 1)");
}

foreach (db_items("SELECT id, " . pg_order_no_certificate_sql() . " AS bare" . pg_order_no_certificate_column() . " FROM orders ORDER BY id") as $row) {
	$result['bare'][array_keys($cases)[$row['id'] - 1]] = (int) $row['bare'];
	$result['column'][array_keys($cases)[$row['id'] - 1]] = ($row['no_certificate'] === null) ? null : (int) $row['no_certificate'];
}

db::$queries = 0;

foreach (array_keys($cases) as $index => $name) {
	$answer = pg_order_certificates($index + 1);
	$result['certificates'][$name] = ($answer === null) ? null : array_column($answer, 'certificate_number');
}

$result['queries'] = db::$queries;
db::$ready = false;
$result['before'] = array(pg_order_no_certificate_sql(), pg_order_certificates(2));

echo '@@RESULT@@' . json_encode($result);
