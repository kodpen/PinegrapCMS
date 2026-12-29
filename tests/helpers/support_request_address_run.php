<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/support_request_address.php over an in-memory SQLite copy
 * of the accounts, the conversations, their mails and the channel's
 * messages, a list of steps one after the other, and prints what is left, as
 * JSON. The product's functions are read from their files and declared in a
 * namespace, where stand-ins take the place of the database. A process of
 * its own, because the test runner has the real ones.
 * Usage: php support_request_address_run.php <json: list of steps, each
 *        ["change", account, address], ["prove", account],
 *        ["unproven", account], ["begin", conversation, address],
 *        ["status", conversation, status], ["user", conversation, account] or
 *        ["form", conversation]: it was sent from the site's form 50>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgRequestAddress;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';

class state
{
	public static $pdo;
}

function db($sql) { return state::$pdo->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function pg_schema_has($table, $column) { return true; }
function pg_user_email_verified_at_column() { return true; }
function pg_staff_lang($build) { return $build(); }

// The product's is MySQL's own spelling of the same comparison (address_compared_exactly_test.php).
function pg_email_address_sql($column, $address) { return 'LOWER(' . $column . ") = '" . escape(mb_strtolower(pg_email_one_spelling($address))) . "'"; }

function pg_email_addresses_sql($column, array $addresses)
{
	return $addresses ? '(' . implode(' OR ', array_map(function ($address) use ($column) { return pg_email_address_sql($column, $address); }, $addresses)) . ')' : '(1 = 0)';
}

function pg_proven_email_address($user_id, $email) { return pg_email_account_proven($user_id) ? trim((string) $email) : ''; }
function pg_support_request_ready() { return true; }
function pg_record_sender_fee($sender) { return null; }
function ws_mail_plain_box_ids() { return array(); }

// The marketing answers that waited for the proof (email_answers_unproven_test.php).
function pg_email_answers_kept_apply() {}

// Named as a string by array_filter(), so read outside the namespace.
eval('function pg_support_request_box_shown($row) { return true; }');
define('PG_SUPPORT_REQUEST_ACCOUNT_LIMIT', 50);

function lang($text)
{
	return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'] + array('', ''), $text['string']) : $text;
}

$wanted = array(
	'includes/authentication.php' => array('pg_email_idn_ready', 'pg_email_domain_ascii', 'pg_email_one_spelling', 'pg_email_address_matches'),
	'includes/fn/email_preference_lists.php' => array('pg_email_account_proven'),
	'includes/fn/auth.php' => array('pg_user_email_verified_stamp'),
	'includes/fn/support_requests.php' => array('pg_support_request_items_where', 'pg_support_request_item_visible', 'pg_support_request_item_of',
		'pg_support_request_own_sources', 'pg_support_request_account_addresses', 'pg_support_request_address_proven', 'pg_support_request_sender_unproven',
		'pg_support_request_account_where', 'pg_support_request_account_rows', 'pg_support_request_told', 'pg_support_request_rows_told'),
	'includes/fn/record_sender_leave.php' => array('pg_record_sender_effects', 'pg_record_sender_request_goes'),
	'includes/fn/support_request_address.php' => null,
);

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));
	preg_match_all('/^function (\w+)\(.*?^\}$/ms', $source, $found);

	foreach ($found[1] as $index => $name) {
		if (($names === null) || in_array($name, $names, true)) {
			eval('namespace PgRequestAddress; ' . preg_replace('/^\s*require_once\(.*$/m', '', $found[0][$index]));
		}
	}
}

state::$pdo = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

$functions = array(
	'LOCATE'         => function ($needle, $text) { $at = strpos((string) $text, (string) $needle); return ($at === false) ? 0 : $at + 1; },
	'CONCAT'         => function () { return implode('', func_get_args()); },
	'UNIX_TIMESTAMP' => function () { return 1700000000; },
	'GREATEST'       => function () { return max(func_get_args()); },
	'LAST_INSERT_ID' => function () { return (int) state::$pdo->lastInsertId(); },
);

foreach ($functions as $name => $callback) {
	if (method_exists(state::$pdo, 'createFunction')) {
		state::$pdo->createFunction($name, $callback);
	} else {
		state::$pdo->sqliteCreateFunction($name, $callback);
	}
}

db('CREATE TABLE user (user_id INT, user_email TEXT, user_contact INT, user_email_verified_at INT)');
db("INSERT INTO user VALUES (1, 'ana@example.com', 0, 5), (2, 'cem@example.com', 42, 5)");
db('CREATE TABLE ws_channels (id INT, last_message_id INT, last_message_at INT)');
db('INSERT INTO ws_channels VALUES (7, 0, 0)');
db('CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, parent_id INT, sender_kind TEXT, sender_id INT, kind TEXT, body TEXT,
	file_id INT DEFAULT 0, file_name TEXT DEFAULT \'\', deleted_at INT DEFAULT 0, touched_at INT DEFAULT 0, created_at INT)');
db('CREATE TABLE ws_mail_conversations (id INT, channel_id INT, message_id INT, customer_email TEXT, user_id INT, contact_id INT, status TEXT)');
db('CREATE TABLE ws_mail_items (id INT, conversation_id INT, direction TEXT, from_email TEXT, to_list TEXT, cc_list TEXT, send_state TEXT)');

// 1 open, 2 closed, 3 waiting: ana's. 4 ana's from another mailbox. 5 tied to
// a contact alone. 6 cem's. 12 shares the first figure of 1's number.
foreach (array(
	array(1, 'Ana@Example.com', 1, 0, 'open'), array(2, 'ana@example.com', 1, 0, 'closed'), array(3, 'ana@example.com', 1, 0, 'waiting'),
	array(4, 'ana@work.example', 1, 0, 'open'), array(5, 'ana@example.com', 0, 41, 'open'), array(6, 'cem@example.com', 2, 42, 'open'),
	array(12, 'ana@home.example', 1, 0, 'open'),
) as $row) {
	db("INSERT INTO ws_messages (id, channel_id, parent_id, sender_kind, sender_id, kind, body, created_at) VALUES (" . (100 + $row[0]) . ", 7, 0, 'mail', 0, 'text', 'card', 1)");
	db("INSERT INTO ws_mail_conversations VALUES (" . $row[0] . ', 7, ' . (100 + $row[0]) . ", '" . $row[1] . "', " . $row[2] . ', ' . $row[3] . ", '" . $row[4] . "')");
}

// Every request came by mail but 12, which the site's form 50 sent.
db('CREATE TABLE ws_mail_boxes (id INT, transport TEXT, settings TEXT)');
db("INSERT INTO ws_mail_boxes VALUES (1, 'imap', '')");
db('CREATE TABLE watchers (item_type TEXT, item_id INT, user_id INT, email_address TEXT)');

foreach (array("source TEXT DEFAULT 'mail'", 'source_id INT DEFAULT 0', 'box_id INT DEFAULT 1', "subject TEXT DEFAULT ''",
	'created_at INT DEFAULT 1', 'last_in_at INT DEFAULT 1', 'last_out_at INT DEFAULT 0') as $column) {
	db('ALTER TABLE ws_mail_conversations ADD COLUMN ' . $column);
}

db("UPDATE ws_mail_conversations SET source = 'form', source_id = 50 WHERE id = 12");

// Mails of request 1: ana's and the answer, a supplier's and the answer to
// them alone, and one of each at the later addresses.
foreach (array(
	array(1, 'in', 'ana@example.com', '', ''), array(2, 'out', '', 'ana@example.com', 'sent'), array(3, 'in', 'supplier@example.net', '', ''),
	array(4, 'out', '', 'supplier@example.net', 'sent'), array(5, 'in', 'bea@example.org', '', ''), array(6, 'out', '', 'bea@example.org', 'sent'),
	array(7, 'in', 'eda@example.org', '', ''),
) as $row) {
	db("INSERT INTO ws_mail_items VALUES (" . $row[0] . ", 1, '" . $row[1] . "', '" . $row[2] . "', '" . $row[3] . "', '', '" . $row[4] . "')");
}

function conversation($id) { return db_item('SELECT * FROM ws_mail_conversations WHERE id = ' . (int) $id); }

$out = array();

foreach ((array) json_decode((string) $argv[1], true) as $step) {
	if ($step[0] === 'change') {
		// What a door does, and what pg_account_address_changed() calls.
		$old = (string) db_value('SELECT user_email FROM user WHERE user_id = ' . (int) $step[1]);
		$was_proven = pg_email_account_proven((int) $step[1]);
		db("UPDATE user SET user_email = '" . escape($step[2]) . "', user_email_verified_at = 0 WHERE user_id = " . (int) $step[1]);
		pg_support_request_address_lines((int) $step[1], $old, $was_proven);
		pg_support_requests_follow_account((int) $step[1]);
	} elseif ($step[0] === 'unproven') {
		db('UPDATE user SET user_email_verified_at = 0 WHERE user_id = ' . (int) $step[1]);
	} elseif ($step[0] === 'begin') {
		db("UPDATE ws_mail_conversations SET customer_email = '" . escape($step[2]) . "' WHERE id = " . (int) $step[1]);
	} elseif ($step[0] === 'prove') {
		pg_user_email_verified_stamp((int) $step[1]);
	} elseif ($step[0] === 'status') {
		db("UPDATE ws_mail_conversations SET status = '" . escape($step[2]) . "' WHERE id = " . (int) $step[1]);
		pg_support_request_address_follow((int) $step[1]);
	} elseif ($step[0] === 'form') {
		db("UPDATE ws_mail_conversations SET source = 'form', source_id = 50 WHERE id = " . (int) $step[1]);
	} elseif ($step[0] === 'user') {
		db('UPDATE ws_mail_conversations SET user_id = ' . (int) $step[2] . ' WHERE id = ' . (int) $step[1]);
	}
}

foreach (array(1, 2, 3, 4, 5, 6, 12) as $id) {
	$row = conversation($id);
	$out['kept'][$id] = $row['customer_email'];
	$out['answered'][$id] = pg_support_request_address_now($row);
	$out['notice'][$id] = pg_support_request_address_notice($row);
	$out['lines'][$id] = array_column(pg_support_request_address_history($row), 'address');
}

// My Account of both, what staff read at the reply box, and whom each request
// of form 50 belongs to when its record passes from account 1 to account 2.
foreach (array(1, 2) as $account) {
	$out['opens'][$account] = array_column(pg_support_request_account_rows($account), 'proven', 'id');
	ksort($out['opens'][$account]);
}

foreach (array(1, 2, 3, 4, 5, 6, 12) as $id) {
	$out['unproven'][$id] = pg_support_request_sender_unproven(conversation($id));
}

$account = db_item('SELECT * FROM user WHERE user_id = 1');
$other = db_item('SELECT * FROM user WHERE user_id = 2');
$effects = pg_record_sender_effects(array('id' => 50, 'user_id' => 1, 'user_email' => $account['user_email'], 'contact_id' => 41, 'user_contact' => 41, 'ip_address' => 0));

foreach ($effects['requests'] as $request) {
	$goes = pg_record_sender_request_goes($request, array('user_id' => 2, 'contact_id' => 42, 'address' => $other['user_email']));
	$out['goes'][(int) $request['id']] = ($goes === null) ? null : (int) $goes['user_id'];
}

$addresses = pg_support_request_addresses(conversation(1));
$items = db_items('SELECT * FROM ws_mail_items WHERE ' . pg_support_request_items_where(conversation(1), true, $addresses) . ' ORDER BY id');
$out['shown'] = array_map('intval', array_column($items, 'id'));
$out['visible'] = array_map('intval', array_column(array_filter(db_items('SELECT * FROM ws_mail_items ORDER BY id'), function ($item) use ($addresses) {
	return pg_support_request_item_visible($item, $addresses);
}), 'id'));
$out['words'] = db_values("SELECT body FROM ws_messages WHERE kind = 'system' ORDER BY id");
$out['parents'] = array_map('intval', db_values("SELECT parent_id FROM ws_messages WHERE kind = 'system' ORDER BY id"));
$out['channel_last'] = (int) db_value('SELECT last_message_id FROM ws_channels');
$out['newest'] = (int) db_value('SELECT MAX(id) FROM ws_messages');

echo json_encode($out);
