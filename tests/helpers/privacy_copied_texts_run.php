<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what an erasure does with the texts the software copied by itself,
 * and the list of what it leaves, over an in-memory SQLite copy of their
 * tables with the product's own functions, and prints both as JSON. The two
 * files are declared in a namespace, where stand-ins take the place of the
 * db() family; a process of its own, because the test runner has the real
 * ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyCopied;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);
require_once($root . '/includes/fn/site_keeper_number.php');
define('ERP_ENABLED', true);

class state
{
	public static $pdo;
}

function db($sql) { return state::$pdo->exec($sql); }
function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { return state::$pdo->query($sql)->fetchColumn(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function get_absolute_time($properties) { return date('Y-m-d', $properties['timestamp']); }
function pg_format_number($number) { return (string) $number; }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_json_encode_answer($value) { return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function pg_sms_number_variants($digits) { return array('+' . $digits, $digits, '0' . substr($digits, 2), substr($digits, 2)); }
function pg_audit_ready() { return true; }
function pg_user_ws_load() { return false; }
function pg_audit_json_flags() { return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES; }
function pg_privacy_person_token($email) { return hash('sha256', $email); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }

function pg_schema_has($table, $column = null)
{
	foreach (state::$pdo->query("PRAGMA table_info('" . $table . "')")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
		if (($column === null) || ($row['name'] === $column)) {
			return true;
		}
	}

	return false;
}

foreach (array(
	'includes/fn/privacy_export.php'        => array('_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'includes/fn/list_import_run_erase.php' => array('pg_list_run_row_of'),
	'includes/fn/privacy_copied_texts.php'  => null,
	'includes/fn/privacy_sent_copies.php'   => array('pg_privacy_note_numbers'),
	'includes/fn/privacy_own_memory.php'    => null,
	'includes/fn/privacy_names_left.php'    => null,
	'includes/fn/privacy_workspace_names.php' => null,
	'includes/fn/privacy_webhook_queue.php' => null,
	'includes/fn/privacy_waiting.php'       => null,
	'includes/fn/privacy_old_numbers.php'   => null,
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $all);
		$names = $all[1];
		preg_match_all('/^define\(.*$/m', $source, $constants);
		eval(implode("\n", $constants[0]));
	}

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match);
		// Read above, so not again from their files; a function named as a
		// callback is this namespace's.
		$body = preg_replace('/^\s*require_once\(.*$/m', '', $match[0]);
		eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace("/'(pg_privacy_name\\w+|h)'/", "'" . addslashes(__NAMESPACE__) . "\\\\$1'", $body));
	}
}

require_once(__DIR__ . '/sqlite.php');
state::$pdo = \pg_test_sqlite();
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
// Called as MySQL's operator is: the pattern first.
\pg_test_sqlite_function(state::$pdo, 'REGEXP', function ($pattern, $value) {
	return preg_match('/' . $pattern . '/', (string) $value);
}, 2);

$tables = array(
	'erp_accounts'             => 'id, title, notes',
	'erp_bank_statements'      => 'id, status, raw_rows',
	'files'                    => 'id, name, erp_doc_type, erp_doc_id',
	'erp_waybills'             => 'id, account_id, notes',
	'erp_waybill_items'        => 'id, waybill_id, description',
	'erp_expense_recurrences'  => 'id, source_expense_id, supplier, description',
	'erp_makes'                => 'id, note, cancel_reason',
	'bookings'                 => 'id, user_id, email, name, notes',
	'contacts'                 => 'id, first_name, last_name, description',
	'erp_reconciliation_log'   => 'id, account_id',
	'erp_accountant_packages'  => 'id, period_from, period_to',
	'api_webhook_queue'        => 'id, webhook_id, event, payload, attempts, next_attempt_at',
	'erp_cash_transactions'    => 'id, cash_account_id, doc_date, direction, amount, account_id, doc_type, doc_id, description',
	'erp_account_transactions' => 'id, account_id, doc_type, doc_id, description, direction, amount_base INTEGER, doc_date',
	'erp_bank_statement_lines' => 'id, statement_id, cash_account_id, doc_date, amount, description, status, cash_id',
	'erp_audit_log'            => 'id, created_at, event, object_type, object_id, label, description, detail',
	'erp_invoices'             => 'id, account_id, direction, gib_number, notes, status, issue_date',
	'erp_invoice_items'        => 'id, invoice_id, product_id, description',
	'erp_purchase_orders'      => 'id, account_id, line_data, notes',
	'products'                 => 'id, name, custom_field_1, notes',
	'audit_log'                => 'id, created_at, username, entity_type, entity_id, label, before_json, after_json',
	'log'                      => 'log_id, log_description, log_user, log_timestamp',
	'imports'                  => 'id, status, report, created_at, started_at',
	'import_items'             => 'id, import_id, kind, item_id, source_key',
	'orders'                   => 'id, billing_first_name, billing_last_name',
	'comments'                 => 'id, name, published, created_user_id, remote_actor',
	'order_documents'          => 'id, order_id, html',
	'ws_channel_memory'        => 'id, channel_id, user_id, title, text, tags, project',
	'user'                     => 'user_id, user_username',
);

foreach ($tables as $table => $columns) {
	$typed = preg_replace('/\b(id|\w+_id|amount|\w+_at|log_timestamp)\b/', '$1 INTEGER', $columns);
	state::$pdo->exec('CREATE TABLE ' . $table . ' (' . $typed . ')');
}

$rows = json_decode((string) stream_get_contents(STDIN), true);

foreach ($rows['tables'] as $table => $lines) {
	foreach ($lines as $line) {
		$columns = array_keys($line);
		state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (' . rtrim(str_repeat('?, ', count($line)), ', ') . ')')->execute(array_values($line));
	}
}

$scope = $rows['scope'] + array('account_ids' => array(), 'contact_ids' => array(), 'order_ids' => array(), 'audit_ids' => array(), 'erp_audit_ids' => array(), 'plain_emails' => array(), 'emails' => array());
$out = array();

// Twice: a second run finds nothing left to change.
for ($run = 1; $run <= 2; $run++) {
	$trail = array('changes' => $run === 1 ? ($rows['trail'] ?? array()) : array(), 'titles' => $rows['titles'] ?? array());
	$trail['changes'] += pg_privacy_bank_copies_trail(pg_privacy_bank_copies($scope['account_ids'])['cash'], 'Bank statement line');
	$now = pg_privacy_copied_scope($scope, array('contacts' => $rows['contacts'] ?? array(), 'users' => $rows['users'] ?? array()), $trail);
	$out['found' . $run] = array('cash' => $now['bank_cash_ids'], 'ledger' => $now['bank_ledger_ids'], 'log' => $now['site_log_ids'], 'product' => $now['product_audit_ids'], 'imports' => $now['import_report_ids'], 'trail' => array_keys($trail['changes']));
	$now = pg_privacy_webhook_scope($now);
	$out['found' . $run]['webhooks'] = $now['webhook_event_ids'];
	$out['left' . $run] = pg_privacy_names_left($now);
	$out['entry' . $run] = pg_privacy_names_left_entry($out['left' . $run]);
	$out['html' . $run] = pg_privacy_names_left_html($out['left' . $run], $now, 1, array(), true);

	_pg_privacy_erase_apply_webhook_queue('', array(), $now, '');
	pg_privacy_copied_write('log', 'log_id', $now['copied']['site_log']);
	pg_privacy_copied_write('audit_log', 'id', $now['copied']['product_audit']);
	pg_privacy_copied_write('imports', 'id', $now['copied']['import_reports']);
	pg_privacy_copied_write('erp_audit_log', 'id', $trail['changes']);

	foreach (array('erp_account_transactions' => 'bank_ledger_ids', 'erp_cash_transactions' => 'bank_cash_ids') as $table => $key) {
		foreach ($now[$key] as $id) {
			db("UPDATE " . $table . " SET description = 'Bank statement line' WHERE id = " . (int) $id);
		}
	}
}

foreach (array('erp_cash_transactions' => 'description', 'erp_account_transactions' => 'description', 'erp_bank_statement_lines' => 'description', 'products' => 'custom_field_1', 'audit_log' => 'after_json', 'erp_audit_log' => 'detail', 'imports' => 'report', 'erp_bank_statements' => 'raw_rows', 'api_webhook_queue' => 'payload') as $table => $column) {
	foreach (db_items('SELECT id, ' . $column . ' AS value FROM ' . $table) as $row) {
		$out['now'][$table][(int) $row['id']] = $row['value'];
	}
}

foreach (db_items('SELECT log_id, log_description FROM log') as $row) {
	$out['now']['log'][(int) $row['log_id']] = $row['log_description'];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
