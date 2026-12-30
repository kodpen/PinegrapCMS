<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the export's read of a person's conversations over an in-memory
 * SQLite copy of the tables with the product's own functions, and prints it
 * as JSON. The files are declared in a namespace, where stand-ins take the
 * place of the db() family and of the Workspace's read rights; a process of
 * its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyExportMail;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);

class state
{
	public static $pdo;
	public static $reads = array();
}

function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_privacy_export_clean($row) { return $row; }
function pg_privacy_address_where($table, $column, $values, $meant) { return _pg_privacy_export_in($column, $values); }
function _pg_privacy_export_select($sql, $any) { return array('rows' => db_items($sql), 'truncated' => false); }
function pg_user_ws_load() { return true; }
function pg_load_user_row($id) { return array('id' => $id); }
function ws_rights($user) { return $user; }
function ws_channel($id) { return array('id' => $id); }
// state::$reads: operator id => the channels they read.
function ws_can_read_channel($rights, $channel) { return in_array($channel['id'], state::$reads[$rights['id']] ?? array(), true); }

foreach (array(
	'includes/fn/privacy_export.php'      => array('_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'includes/workspace/frame.php'        => array('ws_mail_box_is_support'),
	'includes/fn/privacy_export_mail.php' => null,
	'includes/fn/privacy_old_numbers.php' => null,
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $all);
		$names = $all[1];
	}

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace('/^\s*require_once\(.*$/m', '', $match[0]));
		}
	}
}

function pg_email_addresses_sql($column, $values) { return $column . " IN ('" . implode("','", array_map(__NAMESPACE__ . '\e', $values)) . "')"; }

state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

foreach (array(
	'ws_mail_boxes'         => "id INTEGER, name, settings, transport DEFAULT 'imap', channel_id INTEGER",
	'ws_mail_conversations' => "id INTEGER, box_id INTEGER, channel_id INTEGER, subject, status, customer_email DEFAULT '', customer_phone DEFAULT '', customer_name DEFAULT '', contact_id INTEGER DEFAULT 0, user_id INTEGER DEFAULT 0, first_in_at INTEGER, first_reply_at INTEGER, last_in_at INTEGER, last_out_at INTEGER, closed_at INTEGER",
	'ws_mail_items'         => 'id INTEGER, conversation_id INTEGER, direction, from_email, from_name, to_list, cc_list, subject, body_text, sent_at INTEGER, created_at INTEGER, send_state, box_id INTEGER, rfc_message_hash, outbox_id INTEGER',
	'ws_messages'           => 'id INTEGER, sender_kind, sender_id INTEGER, file_id INTEGER, file_name, deleted_at INTEGER',
) as $table => $columns) {
	state::$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

$in = json_decode((string) stream_get_contents(STDIN), true);
state::$reads = $in['reads'];

foreach ($in['tables'] as $table => $lines) {
	foreach ($lines as $line) {
		state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($line)) . ') VALUES (' . rtrim(str_repeat('?, ', count($line)), ', ') . ')')->execute(array_values($line));
	}
}

$sections = pg_privacy_export_conversations(array(), array(7), array('ada@example.com'), array('+905550001122'), 100, $in['operator']);

$sections += pg_privacy_export_mailbox_sections($in['sections'] ?? array(), $in['operator']);

echo json_encode($sections + array('line' => pg_privacy_export_conversations_line($sections)), JSON_UNESCAPED_UNICODE);
