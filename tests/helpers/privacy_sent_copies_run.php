<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what an erasure does with key code notes and reconciliation letters
 * (includes/fn/privacy_sent_copies.php) over an in-memory SQLite copy of
 * their tables, with the product's own functions, twice, and prints the
 * tables as JSON. A process of its own, because the test runner has the real
 * db(). Read by tests/privacy_sent_copies_test.php.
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
define('ENCRYPTION_KEY', 'a key of the test');
define('PG_VAT_ID_ERASED', '*erased*');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$reads = 0;
$most = 0;

function db($sql) { global $pdo; return $pdo->exec($sql); }
function db_items($sql)
{
	global $pdo, $reads, $most;

	$rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	$reads++;
	$most = max($most, count($rows));

	return $rows;
}
function db_values($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_email_addresses_sql($column, array $addresses) { return 'LOWER(' . $column . ") IN ('" . implode("', '", array_map('e', array_map('strtolower', $addresses))) . "')"; }
function pg_privacy_normalize_email($email) { return (strpos((string) $email, '@') > 0) ? strtolower(trim((string) $email)) : ''; }

foreach (array(
	'includes/fn/privacy_export.php'     => array('_pg_privacy_export_in', '_pg_privacy_export_any'),
	'includes/fn/privacy.php'            => array('pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_token', 'pg_privacy_erase_set', '_pg_privacy_erase_write', 'pg_privacy_erase_tables'),
) as $file => $names) {
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found);
		eval($found[0]);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_sent_copies.php');

$pdo->exec('CREATE TABLE key_codes (id INTEGER PRIMARY KEY, code, enabled, notes)');
$pdo->exec('CREATE TABLE erp_reconciliation_log (id INTEGER PRIMARY KEY, account_id INTEGER, sent_to)');

$rows = json_decode((string) stream_get_contents(STDIN), true);
$pdo->beginTransaction();

foreach ($rows['notes'] ?? array() as $id => $note) {
	$pdo->prepare('INSERT INTO key_codes VALUES (?, ?, 1, ?)')->execute(array($id, 'CODE' . $id, $note));
}

foreach ($rows['letters'] ?? array() as $id => $letter) {
	$pdo->prepare('INSERT INTO erp_reconciliation_log VALUES (?, ?, ?)')->execute(array($id, $letter[0], $letter[1]));
}

$pdo->commit();

$scope = $rows['scope'] + array('phones' => array(), 'number_meant' => null, 'account_ids' => array(), 'plain_emails' => array());
$out = array('token' => pg_privacy_person_token('ayse@example.com'));

foreach (array('first', 'second') as $run) {
	$now = pg_privacy_sent_copies_scope($scope);
	$out[$run] = array('notes' => $now['key_code_note_ids'], 'letters' => $now['reconciliation_letter_ids']);
	_pg_privacy_erase_apply_key_code_notes('', array(), $now, '');

	if ($now['reconciliation_letter_ids']) {
		_pg_privacy_erase_write('erp_reconciliation_log', _pg_privacy_export_in('id', $now['reconciliation_letter_ids']), pg_privacy_erase_tables()['erp_reconciliation_log']['fields'], '');
	}
}

$out['reads'] = $reads;
$out['most'] = $most;
$out['codes'] = $pdo->query("SELECT COUNT(*) FROM key_codes WHERE enabled = 1 AND code = 'CODE' || id")->fetchColumn();
$out['notes'] = $pdo->query('SELECT id, notes FROM key_codes WHERE id < 100')->fetchAll(PDO::FETCH_KEY_PAIR);
$out['letters'] = $pdo->query('SELECT id, sent_to FROM erp_reconciliation_log')->fetchAll(PDO::FETCH_KEY_PAIR);

echo json_encode($out, JSON_UNESCAPED_UNICODE);
