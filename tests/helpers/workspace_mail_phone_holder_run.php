<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs ws_mail_phone_ingest() over an in-memory SQLite copy of the tables
 * with the product's own reading of numbers, merges and contacts, and prints
 * where each message went as JSON: handed to it with the contact its caller
 * found, or taken as the SMS inbox and WhatsApp's webhook take it, from the
 * number, the profile name and the WhatsApp user id. The functions are declared in a namespace,
 * where stand-ins take the place of the db() family and of the notices; a
 * process of its own, because the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgMailPhoneHolder;

if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/sqlite.php';

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);
define('WS_MAIL_SENDER_HOURLY', 20);
define('WORKSPACE_ENABLED', true);

class db
{
	public static $con;
	public static $locks = array();
	public static $changed = 0;
	public static $told = array();
	public static $announced = array();
	public static $lines = array();
	public static $boxes = true;
}

function db_items($sql) { return db::$con->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db($sql) { return db::$con->exec($sql); }
function db_q($sql, $values = array())
{
	$query = db::$con->prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql));
	$done = $query->execute($values);
	db::$changed = $query->rowCount();

	return $done;
}
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return $con->lastInsertId(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return $text; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }
// The product nests one REPLACE a separator, deeper than SQLite reads.
function pg_sms_number_sql($column) { return 'BARE(' . $column . ')'; }
function pg_audit_ready() { return true; }
function pg_sms_site_country() { return 'DE'; }
function ws_channel($id) { return array('id' => $id, 'archived_at' => 0); }
function ws_message($id) { return null; }
function ws_message_touch($id) { }
function ws_mail_message_body($text) { return $text; }
function ws_mail_message_write() { return 1; }
function ws_mail_customer_lines($conversation) { db::$lines[] = (int) $conversation['contact_id']; }
function ws_gone_mail_take_back($conversation) { return $conversation; }
function ws_mail_notice_tell() { }
function ws_mail_notice_phone_facts() { return array(); }
function ws_mail_phone_received_event() { }
function ws_enabled() { return true; }
function ws_mail_phone_ready() { return true; }
function ws_mail_phone_box($transport) { return db::$boxes ? array('id' => ($transport === 'sms') ? 1 : 2, 'transport' => $transport, 'enabled' => 1, 'channel_id' => 5) : null; }
function create_notification($notice) { db::$told[] = $notice; return count(db::$told); }
function pg_whatsapp_inbox_wake() { }
function pg_announce($event, $payload) { db::$announced[] = $payload; }
function pg_sms_stop_refusal() { return 0; }

foreach (array(
	'includes/workspace/mail_phone.php'      => array('ws_mail_phone_ingest', 'ws_mail_phone_ingest_place', 'ws_mail_phone_received_at', 'ws_mail_phone_number_left', 'ws_mail_phone_turn'),
	'includes/fn/contact_phone_held.php'     => null,
	'includes/fn/contact_merged_into.php'    => null,
	'includes/fn/contact_number_since.php'   => null,
	'includes/fn/privacy_people.php'         => array('pg_privacy_people_shared'),
	'includes/fn/ad_conversions.php' => array('pg_ad_conversion_calling_codes'),
	'includes/fn/sms_inbox.php'              => array('pg_sms_incoming_receive', 'pg_sms_is_stop_word', 'pg_sms_stop_words'),
	'includes/fn/whatsapp_webhook.php'       => array('pg_whatsapp_inbox_receive', 'pg_whatsapp_message_contact', 'pg_whatsapp_contact_by_user_id', 'pg_whatsapp_inbox_to_channel',
		'pg_whatsapp_inbox_in_conversation', 'pg_whatsapp_inbox_notice', 'pg_whatsapp_inbox_stops', 'pg_whatsapp_clip'),
	'includes/fn/events.php'                 => array('pg_whatsapp_received_event'),
	'includes/fn/contact_of_person.php'      => null,
	'includes/fn/address_order.php'          => null,
	'includes/fn/content.php'                => array('pg_transliterate_to_ascii', 'pg_transliterate_ascii_table'),
	'includes/fn/sms.php'                    => null,
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $all);
		$names = $all[1];
	}

	foreach ($names as $name) {
		if (!function_exists(__NAMESPACE__ . '\\' . $name) && preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// A callback named in a string is looked for outside the namespace.
			$body = preg_replace("/array_map\('(?=(?:pg_\w+|e)')/", 'array_map(__NAMESPACE__ . "\\\\\\\\" . \'', $match[0]);
			$body = str_replace('Normalizer::', '\\Normalizer::', $body);
			eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace('/^\s*require_once\(.*$/m', '', $body));
		}
	}
}

db::$con = pg_test_sqlite(array(
	'GREATEST'     => 'max',
	'CONCAT'       => function () { return implode('', func_get_args()); },
	'BARE'         => function ($value) { return str_replace(pg_sms_number_separators(), '', (string) $value); },
	'MD5'          => 'md5',
	'DATABASE'     => function () { return 'test'; },
	'GET_LOCK'     => function ($name) { db::$locks[$name] = (db::$locks[$name] ?? 0) + 1; return 1; },
	'RELEASE_LOCK' => function ($name) { db::$locks[$name]--; return 1; },
));

foreach (array(
	'contacts'              => "id INTEGER PRIMARY KEY, first_name DEFAULT '', last_name DEFAULT '', company DEFAULT '', email_address DEFAULT '', mobile_phone DEFAULT '', home_phone DEFAULT '', business_phone DEFAULT '', business_fax DEFAULT '', home_country DEFAULT 'DE', business_country DEFAULT ''",
	'audit_log'             => "id INTEGER PRIMARY KEY, created_at INTEGER, request_id DEFAULT '', entity_type, entity_id INTEGER, action, label DEFAULT '', before_json DEFAULT '', after_json DEFAULT ''",
	'ws_mail_conversations' => "id INTEGER PRIMARY KEY, box_id, channel_id, subject, customer_email, customer_name, customer_phone, contact_id INTEGER, user_id, status, assignee_id INTEGER DEFAULT 0, first_in_at, last_in_at INTEGER, created_at INTEGER, updated_at, message_id, closed_at",
	'ws_mail_items'         => 'id INTEGER PRIMARY KEY, box_id INTEGER, direction, rfc_message_id, rfc_message_hash UNIQUE, from_email, from_name, subject, body_text, auth, sent_at, created_at INTEGER, conversation_id, message_id',
	'whatsapp_inbox'        => 'id INTEGER PRIMARY KEY, wamid UNIQUE, received_at INTEGER, from_number, from_user_id, profile_name, contact_id INTEGER, type, body, media_id, media_mime, context_wamid',
) as $table => $columns) {
	db::$con->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

// steps: a query, 'no box' (no channel chosen), a message (transport, from,
// the contact its caller found), or one as it arrives (transport, 'arrives',
// from, the profile name, the WhatsApp user id).
$in = json_decode((string) stream_get_contents(STDIN), true);
$out = array('messages' => array());

foreach ($in as $index => $step) {
	if ($step === 'no box') {
		db::$boxes = false;
		continue;
	}

	if (is_string($step)) {
		db($step);
		continue;
	}

	if ($step[1] === 'arrives') {
		if ($step[0] === 'sms') {
			pg_sms_incoming_receive(array('wamid' => 'm' . $index, 'from' => $step[2], 'name' => '', 'text' => 'text ' . $index, 'kind' => 'text', 'at' => 2000 + $index), 2000 + $index);
		} else {
			pg_whatsapp_inbox_receive(array('wamid' => 'm' . $index, 'from' => $step[2], 'profile_name' => $step[3], 'from_user_id' => $step[4] ?? '', 'at' => 2000 + $index,
				'kind' => 'text', 'body' => 'text ' . $index, 'media_id' => '', 'media_mime' => '', 'context_wamid' => ''), 2000 + $index);
		}

		$out['arrived'][] = array_map('intval', array(
			db_value('SELECT conversation_id FROM ws_mail_items WHERE rfc_message_id = \'m' . $index . '\''),
			db_value('SELECT contact_id FROM ws_mail_conversations WHERE id = (SELECT conversation_id FROM ws_mail_items WHERE rfc_message_id = \'m' . $index . '\')'),
			db_value('SELECT contact_id FROM whatsapp_inbox WHERE wamid = \'m' . $index . '\''),
		));
		continue;
	}

	$got = ws_mail_phone_ingest(array('id' => ($step[0] === 'sms') ? 1 : 2, 'transport' => $step[0], 'enabled' => 1, 'channel_id' => 5), array(
		'wamid' => 'm' . $index, 'from' => $step[1], 'name' => '', 'text' => 'text ' . $index, 'kind' => 'text', 'contact_id' => $step[2], 'at' => 2000 + $index,
	), 2000 + $index);
	$out['messages'][] = array($got['status'], $got['conversation_id'], (int) db_value("SELECT contact_id FROM ws_mail_conversations WHERE id = '" . $got['conversation_id'] . "'"));
}

$out['conversations'] = db_items('SELECT id, contact_id, status, assignee_id FROM ws_mail_conversations ORDER BY id');
$out['left'] = array_map(__NAMESPACE__ . '\ws_mail_phone_number_left', db_items('SELECT * FROM ws_mail_conversations ORDER BY id'));
$out['told'] = count(db::$told);
$out['announced'] = array_column(db::$announced, 'contact_id');
$out['lines'] = db::$lines;
$out['locks'] = array_values(array_unique(db::$locks));

echo json_encode($out);
