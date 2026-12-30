<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the scope of an erasure's submissions and its list of where a name
 * may still stand against small SQLite tables, with the product's own
 * functions: two records that both list one row, each a row of its own, a
 * record whose rows no other record lists, and a row that lists rows itself.
 * Prints JSON: each case's submissions that go, the rows that stay, all the
 * records list, the list and the queries the scope takes; and what of a row
 * that stays points to whom before and after its link is cut. A process of its own, because the test
 * runner has the real db_items().
 * Usage: php privacy_erasure_shared_row_run.php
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
define('ERP_ENABLED', false);

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$run_count = 0;
$run_fail = false;
$run_db = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$run_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$run_find = function ($code, $list) {
	$place = array_search((string) $code, explode(',', (string) $list), true);

	return ($place === false) ? 0 : $place + 1;
};
($run_db instanceof \Pdo\Sqlite) ? $run_db->createFunction('FIND_IN_SET', $run_find, 2) : $run_db->sqliteCreateFunction('FIND_IN_SET', $run_find, 2);

function db_items($sql)
{
	global $run_db, $run_count, $run_fail;

	$run_count++;

	return $run_fail ? false : $run_db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_values($sql)
{
	$rows = db_items($sql);

	return is_array($rows) ? array_map(function ($row) { return reset($row); }, $rows) : $rows;
}

function get_absolute_time($properties) { return date('Y-m-d', $properties['timestamp']); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function db($sql) { global $run_db; $run_db->exec($sql); }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_audit_ready() { return false; }
function pg_schema_has($table, $column = null) { return in_array($table, array('forms', 'form_fields', 'form_data', 'custom_form_pages'), true); }

// No submission here has a thread.
function pg_privacy_kept_threads(array $form_ids, array $user_ids, array $actors = array())
{
	return array('kept' => array(), 'gone' => array_fill_keys($form_ids, 0));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/collections.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');

foreach (array(
	'privacy.php'        => array('pg_privacy_erase_form_scope', 'pg_privacy_linked_row_ids', '_pg_privacy_erase_apply_shared_rows', '_pg_privacy_erase_write', 'pg_privacy_erase_set'),
	'privacy_old_numbers.php' => array('pg_privacy_old_tables', 'pg_privacy_scope_plain_contacts', 'pg_privacy_contact_rows_where', 'pg_privacy_scope_contact_rows'),
	'privacy_export.php' => array('_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids'),
) as $run_file => $run_names) {
	$run_source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $run_file));

	foreach ($run_names as $run_name) {
		preg_match('/^function ' . $run_name . '\(.*?^\}$/ms', $run_source, $run_match);
		// The file it names has the real threads.
		eval(preg_replace('/^\s*require_once\(.*$/m', '', $run_match[0]));
	}
}

// Form 30 lists rows of form 40, and form 40 lists rows of form 50.
$run_db->exec('CREATE TABLE custom_form_pages (page_id INT, collection INT, pretty_urls INT)');
$run_db->exec('CREATE TABLE form_fields (id INT, page_id INT, name TEXT, type TEXT, collection_kind TEXT, reference_page_id INT)');
$run_db->exec('CREATE TABLE forms (id INT, page_id INT, reference_code TEXT, complete INT)');
$run_db->exec('CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT)');
$run_db->exec('INSERT INTO custom_form_pages VALUES (30, 1, 0), (40, 1, 0), (50, 1, 0)');
$run_db->exec("INSERT INTO form_fields VALUES (32, 30, 'steps', 'text box', 'rows', 40), (42, 40, 'parts', 'text box', 'rows', 50)");
$run_db->exec("INSERT INTO forms VALUES
	(1, 40, 'OWN1', 1), (2, 40, 'OWN2', 1), (3, 40, 'SHARED', 1), (4, 40, 'PLAIN1', 1), (5, 40, 'PLAIN2', 1), (6, 50, 'PARTOWN', 1), (7, 50, 'PARTSHARED', 1),
	(11, 30, 'FIRST', 1), (12, 30, 'SECOND', 1), (13, 30, 'ORDINARY', 1)");
$run_db->exec("INSERT INTO form_data (form_id, form_field_id, data) VALUES
	(11, 32, 'OWN1, SHARED'), (12, 32, 'SHARED, OWN2'), (13, 32, 'PLAIN1, PLAIN2'), (1, 42, 'PARTOWN'), (3, 42, 'PARTSHARED')");

$run_out = array();
// What the list of names reads of the scope beside the submissions.
$run_lists = array('account_ids', 'order_ids', 'audit_ids', 'erp_audit_ids', 'plain_emails', 'bank_line_ids', 'bank_cash_ids', 'site_log_ids', 'product_audit_ids', 'import_report_ids', 'copied', 'names', 'usernames');

foreach (array(
	'first'            => array(11),
	'second'           => array(12),
	'both'             => array(11, 12),
	'ordinary'         => array(13),
	'first, row too'   => array(11, 3),
	'row alone'        => array(3),
	'none'             => array(),
) as $run_case => $run_ids) {
	$run_count = 0;
	$run_scope = pg_privacy_erase_form_scope($run_ids, array());
	$run_queries = $run_count;
	$run_left = pg_privacy_names_left($run_scope + array_fill_keys($run_lists, array()));
	$run_out[$run_case] = array('go' => $run_scope['gone_form_ids'], 'stay' => $run_scope['shared_row_ids'] ?? null, 'listed' => $run_scope['listed_form_ids'] ?? null, 'left' => $run_left, 'queries' => $run_queries);
}

// The retention rule takes a submission at a time: the second when the first
// is gone.
$run_db->exec('DELETE FROM form_data WHERE form_id = 11');
$run_scope = pg_privacy_erase_form_scope(array(12), array());
$run_out['second, first gone'] = array('go' => $run_scope['gone_form_ids'], 'stay' => $run_scope['shared_row_ids'] ?? null);

// A read that fails ends the search: the submissions themselves are named.
$run_fail = true;
$run_out['failed read'] = pg_privacy_erase_form_scope(array(11), array())['gone_form_ids'];
$run_fail = false;

// Accounts 1 and contact 10 are the person's, 2 and 20 somebody else's.
$run_db->exec('DROP TABLE forms');
$run_db->exec('CREATE TABLE forms (id INT, user_id INT, contact_id INT, last_modified_user_id INT, ip_address INT, http_referer TEXT, address_name TEXT)');
$run_db->exec("INSERT INTO forms VALUES (1, 1, 10, 1, 7, 'r', 'a'), (2, 2, 20, 2, 7, 'r', 'a'), (3, 2, 10, 2, 7, 'r', 'a'), (4, 1, 20, 2, 7, 'r', 'a'), (5, 0, 10, 0, 7, 'r', 'a'), (6, 2, 0, 1, 7, 'r', 'a'), (7, 0, 0, 0, 7, 'r', 'a'), (8, 1, 10, 1, 7, 'r', 'a')");
$run_people = array('user_ids' => array(1), 'contact_ids' => array(10));
$run_linked = function () use ($run_people) { return pg_privacy_linked_row_ids(array(1, 2, 3, 4, 5, 6, 7), $run_people['user_ids'], $run_people['contact_ids']); };
$run_out['linked'] = array('before' => $run_linked());
_pg_privacy_erase_apply_shared_rows(_pg_privacy_export_in('id', $run_out['linked']['before']), array('user_id' => 0, 'contact_id' => 0, 'last_modified_user_id' => 0, 'ip_address' => 0, 'http_referer' => ''), $run_people, '');
$run_out['linked']['after'] = $run_linked();
$run_out['linked']['nobody'] = pg_privacy_linked_row_ids(array(1), array(), array());

foreach (db_items('SELECT * FROM forms ORDER BY id') as $run_row) {
	$run_out['linked']['rows'][] = implode(' ', $run_row);
}

echo json_encode($run_out);
