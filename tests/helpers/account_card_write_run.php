<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The writers of the link between a contact and an ERP account
 * (includes/erp/accounts.php) over SQLite, in a process of their own. The
 * transaction is a real one; $fails is a piece of the statement that fails.
 * Not a test file: tests/erp_account_card_write_test.php requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');

/**
 * Contacts 1 and 2 have no account, 3 has the account 9; the account 8 has
 * no contact. $since is number => day of a number given again.
 *
 * @param string $code PHP that echoes one JSON value
 * @return mixed pg_test_php_run(), null without SQLite
 */
function pg_test_account_card_write_run($code)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, erp_account_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE erp_accounts (id INTEGER PRIMARY KEY, title TEXT, contact_id INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0, created_at INTEGER DEFAULT 100)");
$pdo->exec("INSERT INTO contacts VALUES (1, 0), (2, 0), (3, 9)");
$pdo->exec("INSERT INTO erp_accounts (id, title, contact_id, updated_at) VALUES (8, 'Free', 0, 0), (9, 'Third', 3, 0)");
$fails = '';
$failed = false;
$begins = true;
$before_lock = '';
$locked = array();
$logged = array();
$since = array();
$queries = 0;

define('PG_FUNCTIONS_DIR', $pg_dir);
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');
function pg_audit_ready() { return false; }
function pg_contact_since($id) { global $since; return $since[$id] ?? 0; }
function erp_notice_key($key, $vars = array()) { return array($key, $vars); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_contact_since_list(array $ids) { global $since; return array_intersect_key($since, array_flip($ids)); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', ((array) $text['vars'])[0], $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) {}
function escape($text) { return str_replace("'", "''", (string) $text); }
function erp_query($sql) {
	global $pdo, $fails, $failed, $queries;
	$queries++;
	if (($fails !== '') && (strpos($sql, $fails) !== false)) { return !($failed = true); }
	return $pdo->query(str_replace(' FOR UPDATE', '', $sql));
}
function db_item($sql) { $rows = erp_query($sql); $row = $rows ? $rows->fetch(PDO::FETCH_ASSOC) : false; return $row ? $row : ''; }
function db_items($sql) { $rows = erp_query($sql); return $rows ? $rows->fetchAll(PDO::FETCH_ASSOC) : array(); }
function db_value($sql) { $row = db_item($sql); return is_array($row) ? reset($row) : ''; }
function erp_db_error() { global $failed; return $failed ? 'the database said no' : ''; }
function erp_tx_error() { return 'no transaction'; }
function erp_tx_begin() { global $pdo, $depth, $begins; if (!$begins) { return false; } if ((int) $depth === 0) { $pdo->beginTransaction(); } $depth++; return true; }
function erp_tx_commit() { global $pdo, $depth, $fails, $failed; if ($depth > 1) { $depth--; return true; } if ($fails === 'COMMIT') { return !($failed = true); } $depth = 0; return $pdo->commit(); }
function erp_tx_rollback() { global $pdo, $depth; $depth = 0; return $pdo->inTransaction() ? $pdo->rollBack() : true; }
function erp_lock_rows($table, array $ids) {
	global $pdo, $locked, $before_lock, $fails, $failed;
	$locked[] = $table . ' ' . implode(',', $ids);
	if ($before_lock !== '') { $pdo->exec($before_lock); $before_lock = ''; }
	$failed = $failed || ($fails === 'LOCK');
	return $fails !== 'LOCK';
}
function erp_account($id) { $row = db_item("SELECT * FROM erp_accounts WHERE id = '" . (int) $id . "'"); return is_array($row) ? $row : null; }
function erp_account_data_for_contact($id, $order = null) { return array('title' => 'Contact ' . $id, 'address' => '', 'contact_id' => $id); }
function erp_account_address_too_long($address) { return false; }
function erp_account_contact_log($account, $before, $after) { global $logged; if ($before !== $after) { $logged[] = array($account, $before, $after); } }
function erp_account_save($data) {
	global $pdo;
	$done = erp_query("INSERT INTO erp_accounts (title, contact_id) VALUES ('" . escape($data['title']) . "', '" . (int) $data['contact_id'] . "')");
	return ($done === false) ? array('success' => false, 'id' => 0, 'error' => 'not saved') : array('success' => true, 'id' => (int) $pdo->lastInsertId(), 'error' => '');
}
function state() {
	global $pdo, $depth;
	return array(
		'cards' => array_map('intval', $pdo->query("SELECT erp_account_id FROM contacts ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)),
		'accounts' => array_map('intval', $pdo->query("SELECT contact_id FROM erp_accounts ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)),
		'open' => (int) $depth,
	);
}

$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/erp/accounts.php') . file_get_contents($pg_dir . '/includes/erp/account_form.php'));

foreach (array('erp_account_contact_lock', 'erp_account_contact_lock_error', 'erp_account_for_contact', 'erp_account_link_contact', 'erp_account_card_write', 'erp_account_card_repair', 'erp_account_contact_other', 'erp_account_save_linked', 'erp_order_no_account_key', 'erp_account_contact_choice_html', 'erp_account_contact_choose', 'erp_account_form_contact_shown') as $name) {
	if (preg_match('/^function ' . $name . '\(.*?^}$/ms', $source, $found)) {
		eval($found[0]);
	}
}

PHP
	. $code);
}
