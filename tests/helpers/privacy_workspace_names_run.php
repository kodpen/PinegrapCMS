<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what an erasure does with a person's names in the Workspace and the
 * list of what it leaves, over an in-memory SQLite copy of the tables with
 * the product's own functions, and prints both as JSON. The files are
 * declared in a namespace, where stand-ins take the place of the db()
 * family; a process of its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyWorkspace;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);

class state
{
	public static $pdo;
}

function db($sql) { return state::$pdo->exec($sql); }
function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { return state::$pdo->query($sql)->fetchColumn(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_user_ws_load() { return true; }
function ws_lead_channel_name($contact) { return trim($contact['first_name'] . ' ' . $contact['last_name']) ?: $contact['email_address']; }
function pg_privacy_ws_channel_name_held($name, $id) { return (int) db_value("SELECT COUNT(*) FROM ws_channels WHERE name = '" . e($name) . "' AND id <> " . (int) $id) > 0; }

function pg_privacy_address_where($table, $column, array $values, $meant) { return _pg_privacy_export_in($column, $values); }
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
	'includes/fn/privacy_export.php'          => array('_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'includes/fn/privacy_copied_texts.php'    => null,
	'includes/fn/privacy_names_left.php'      => array('pg_privacy_names_like'),
	'includes/fn/privacy_workspace_names.php' => null,
	'includes/fn/privacy_old_numbers.php'     => null,
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $all);
		$names = array_diff($all[1], array('pg_privacy_ws_channel_name_held'));
	}

	foreach ($names as $name) {
		if (!function_exists(__NAMESPACE__ . '\\' . $name) && preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// A function named as a callback is this namespace's.
			$body = preg_replace('/^\s*require_once\(.*$/m', '', $match[0]);
			eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace("/'(pg_privacy_name\w+)'/", "'" . addslashes(__NAMESPACE__) . "\\\\$1'", $body));
		}
	}
}

state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

foreach (array(
	'contacts'              => 'id INTEGER, first_name, last_name, company, email_address, business_country',
	'ws_channels'           => 'id INTEGER, name, kind, topic, contact_id INTEGER, customer_type, customer_id INTEGER',
	'ws_guests'             => 'id INTEGER, channel_id INTEGER, name',
	'ws_messages'           => 'id INTEGER, channel_id INTEGER, sender_kind, body, touched_at INTEGER',
	'ws_mail_conversations' => 'id INTEGER, contact_id INTEGER, user_id INTEGER, customer_email, customer_phone, customer_name',
) as $table => $columns) {
	state::$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

$rows = json_decode((string) stream_get_contents(STDIN), true);

foreach ($rows['tables'] as $table => $lines) {
	foreach ($lines as $line) {
		state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($line)) . ') VALUES (' . rtrim(str_repeat('?, ', count($line)), ', ') . ')')->execute(array_values($line));
	}
}

$scope = pg_privacy_ws_names_scope($rows['scope'] + array('names' => array(), 'contact_ids' => array(), 'user_ids' => array(), 'account_ids' => array(), 'emails' => array(), 'phones' => array()));
_pg_privacy_erase_apply_ws_channels('', array(), $scope, 'Deleted customer');

// What another section wrote after the scope was read.
foreach ($rows['later'] ?? array() as $id => $body) {
	state::$pdo->prepare('UPDATE ws_messages SET body = ? WHERE id = ?')->execute(array($body, $id));
}

_pg_privacy_erase_apply_ws_own_lines('', array(), $scope, 'Deleted customer');

echo json_encode(array('scope' => $scope, 'channels' => db_items('SELECT * FROM ws_channels ORDER BY id'), 'lines' => db_values('SELECT body FROM ws_messages ORDER BY id'),
	'conversations' => db_items('SELECT * FROM ws_mail_conversations ORDER BY id')), JSON_UNESCAPED_UNICODE);
