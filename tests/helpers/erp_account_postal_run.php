<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the accounts list and Edit Account about the same accounts, given as
 * JSON in the file named by the first argument (a list of rows a table), on
 * an in-memory SQLite copy of the tables they read. A PHP of its own, because
 * the test runner has the real db_items(). Prints one JSON object for
 * tests/erp_account_postal_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);

$shop = json_decode((string) file_get_contents($argv[1]), true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = 0;

$tables = array(
	'countries' => 'id INTEGER PRIMARY KEY, code, name, default_selected INTEGER DEFAULT 0',
	'states' => 'id INTEGER PRIMARY KEY, country_id INTEGER, code, name',
	'contacts' => 'id INTEGER PRIMARY KEY, business_address_1, business_address_2, business_city, business_state, business_zip_code, business_country,'
		. ' company, home_address_1, home_address_2, home_city, home_state, home_zip_code, home_country, erp_account_id INTEGER',
	'erp_accounts' => 'id INTEGER PRIMARY KEY, contact_id INTEGER DEFAULT 0, is_person INTEGER DEFAULT 1, address DEFAULT \'\', district DEFAULT \'\','
		. ' city DEFAULT \'\', state DEFAULT \'\', postcode DEFAULT \'\', country_code DEFAULT \'\'',
);

foreach ($tables as $name => $columns) {
	$pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');

	foreach ($shop[$name] ?? array() as $row) {
		$pdo->prepare('INSERT INTO ' . $name . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
			->execute(array_values($row));
	}
}

// A card names its account unless the shop says otherwise.
$pdo->exec('UPDATE contacts SET erp_account_id = (SELECT MIN(a.id) FROM erp_accounts a WHERE a.contact_id = contacts.id) WHERE erp_account_id IS NULL');

function db_items($sql)
{
	global $pdo, $queries;
	$queries++;

	return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', is_array($text['vars']) ? $text['vars'][0] : $text['vars'], $text['string']) : $text; }
function waf_table_has_column($table, $column) { return true; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function encode_json($value) { return json_encode($value, JSON_UNESCAPED_UNICODE); }
function pg_geo_country_label_site($code) { return $code; }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_postal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');

$list = array_map('intval', pg_erp_account_list_postal_ids());
$list_queries = $queries;
$screen = array();

foreach (array_map('intval', array_column(db_items('SELECT id FROM erp_accounts ORDER BY id'), 'id')) as $id) {
	if (pg_erp_account_postal($id) !== null) {
		$screen[] = $id;
	}
}

$notice = $screen ? pg_erp_account_postal($screen[0]) : null;

echo json_encode(array(
	'list' => $list,
	'screen' => $screen,
	'queries' => $list_queries,
	'notice' => pg_erp_account_postal_html($notice, true, 'f'),
	'read' => pg_erp_account_postal_html($notice, false, 'f'),
));
