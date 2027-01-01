<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the buyer's side of the proofs (includes/fn/order_proofs_buyer.php and
 * order_proofs_mail.php) with the real model over an SQLite database held in
 * memory. Prints what each story leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_proofs_buyer_test.php runs it as a process of
 * its own. The modules are read into a namespace where the stand-ins below
 * take the place of the database, language and mail helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderProofsBuyer;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example.test');
define('ORGANIZATION_NAME', 'Ring & Co');
define('EMAIL_ADDRESS', 'site@example.test');
define('ECOMMERCE_EMAIL_ADDRESS', 'orders@example.test');
define('ENCRYPTION_KEY', 'a key of the test');

class db
{
	public static $told = array();
	public static $bell = array();
	public static $back = '0';
	public static $con = null;
	public static $changed = 0;
	public static $language = 'site';
	public static $mails = array();
	public static $mail_fails = false;
	public static $gone = array();
	public static $account = true;
	public static $key = 'a key of the test';
	public static $waits = false;
	public static $texts = array();
	public static $shopper = 0;
	public static $dry = false;
	public static $asked = array();
	public static $closed = array();
	public static $queries = 0;
	public static $typed = array();
}

function pg_order_item_preorder_ready() { return false; }
// What the buyer typed for a line's pieces: order_line_apart_run.php reads it.
function pg_return_pieces_lines(array $lines)
{
	return array_map(function ($line) { return $line + array('texts' => db::$typed[$line['order_item_id']] ?? array()); }, $lines);
}
function lang($value)
{
	foreach (is_array($value) ? $value['vars'] : array() as $at => $var) {
		$value['string'] = str_replace('{var:' . ($at + 1) . '}', $var, $value['string']);
	}

	return is_array($value) ? $value['string'] : $value;
}
function pg_privacy_order_erased($order) { return strlen((string) ($order['billing_email_address'] ?? '')) === 64; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_schema_has($table, $column = '') { return true; }
function pg_order_item_active_sql($table = 'order_items') { return ' AND (' . $table . '.saved_for_later = 0)'; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function mysqli_affected_rows($con) { return db::$changed; }
function pg_tr_data_text($text) { return $text; }
function pg_tr_script_url($url) { return $url . ((db::$language === 'site') ? '' : '&pg_lang=' . db::$language); }
function pg_product_store_name($short, $name) { return ((string) $short !== '') ? $short : $name; }
function encode_url_path($path) { return rawurlencode($path); }
function get_absolute_time($properties) { return date('Y-m-d', $properties['timestamp']); }
function get_token_field() { return '<input type="hidden" name="token" value="form">'; }
function pg_guest_page_html_attrs() { return ' lang="en"'; }
function pg_order_rights_user_id($order) { return (int) $order['user_id']; }
function pg_file_reader_path($name) { return in_array($name, db::$gone, true) ? '' : '/files/' . $name; }
function pg_person_name($first, $last) { return trim($first . ' ' . $last); }
function pg_order_mail_address($id) { return (string) db_value('SELECT billing_email_address FROM orders WHERE id = ' . (int) $id); }
function pg_order_mail_button_drawn($id) { return db::$account; }
function pg_order_receipt_bcc_list($store, array $products) { return array_values(array_unique(array_filter(array_merge(array($store), $products)))); }
function pg_staff_lang(callable $build) { return in_language('staff', $build); }
function pg_order_mail_lang(array $order, callable $build) { return in_language($order['legal_acceptance'] ?: 'site', $build); }
// What is sent, refunded and returned: order_proofs_run.php reads it for real.
function pg_shipment_rows_ready() { return false; }
function pg_shipment_left_shop_sql($alias, $ready = null) { return "(TRIM(" . $alias . ".number) <> '')"; }
function pg_order_line_refunded_sql($line) { return '(CASE WHEN ' . $line . '.id IN (' . db::$back . ') THEN ' . $line . '.quantity ELSE 0 END)'; }
function create_notification($row) { db::$bell[] = $row['title'] . ' ' . $row['order_total']; return count(db::$bell); }
function pg_returns_ready() { return false; }
function pg_announce($event, $data) { db::$told[] = array($event, $data); }
function pg_order_touch_sql() { return 'last_modified_timestamp = 1'; }
function pg_encryption_key_own() { return db::$key; }
function pg_config_text($name) { return db::$texts[$name] ?? ''; }
function pg_cron_waits($name) { return db::$waits; }
function pg_order_mail_addresses(array $ids) { $found = array(); foreach ($ids as $id) { $found[(int) $id] = pg_order_mail_address($id); } return $found; }
function email($mail) { db::$mails[] = $mail; return !db::$mail_fails; }

function in_language($language, callable $build)
{
	$before = db::$language;
	db::$language = $language;
	$built = $build();
	db::$language = $before;

	return $built;
}

function db_q($sql, array $params = array())
{
	$statement = db::$con->prepare(str_replace('START TRANSACTION', 'BEGIN', $sql));
	foreach (array_values($params) as $index => $value) {
		$statement->bindValue($index + 1, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
	}
	$statement->execute();
	db::$queries++;
	db::$changed = $statement->rowCount();

	return $statement;
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_values($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? '' : $value; }

require(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

// Asked for with function_exists(), which reads the global name.
eval('function pg_booking_deposit_ready() { return true; }');

// What the modules load is here already, or has its stand-in above.
foreach (array('order_line_title', 'order_line_apart', 'order_proofs', 'order_proofs_buyer', 'order_proofs_mail', 'order_proofs_reminder') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	eval('namespace PgOrderProofsBuyer; ' . preg_replace(array('/^<\?php/', '/^\s*require_once\(.*$/m'), '', $source));
}

// Of the panel's module the one function that mails.
preg_match('/^function pg_order_proof_tell_buyer\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php')), $tell);
eval('namespace PgOrderProofsBuyer; ' . preg_replace('/^\s*require_once\(.*$/m', '', $tell[0]));

// The storefront API's routes over the same model. An answer or a refusal ends
// a call, so both are thrown; whose order it is, is api_storefront_order_row()'s.
class Answered extends \Exception
{
	public $sent;
	public function __construct(array $sent) { parent::__construct(''); $this->sent = $sent; }
}
function api_storefront_customer() { return array('user_id' => db::$shopper); }
function api_storefront_order_row($user_id, $number)
{
	$row = db_item("SELECT id, status FROM orders WHERE user_id = " . (int) $user_id . " AND user_id > 0 AND order_number = " . (int) $number);

	return $row ?: api_fail_not_found('Order');
}
function api_time($time) { return ($time > 0) ? gmdate('Y-m-d\TH:i:s\Z', $time) : null; }
function api_order_label_base_url() { return 'https://shop.example.test/pinegrap/integration.php'; }
function api_fail($status, $code, $message, $field = null) { throw new Answered(array($status, $code, $field, $message)); }
function api_fail_not_found($what) { api_fail(404, 'not_found', $what); }
function api_ok($data, $status = 200) { throw new Answered(array($status, $data)); }
function api_send_file($path, $mime, $name, $inline = false) { throw new Answered(array(200, $path, $name, $inline)); }
function api_dry_run_stop($would, $resource, $detail = array()) { if (db::$dry) { throw new Answered(array('dry', $would, $detail)); } }
function detect_mime_type($path) { return 'image/png'; }
function pg_file_refused($id, $person = null) { db::$asked[] = array($id, $person); return in_array($id, db::$closed, true); }

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/order_proofs.php'));
preg_match_all('/^function (?:api_order_proof_refusal|api_order_proof_refuse)\(.*?^}/ms', $source, $refusals);
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_proofs.php'));
eval('namespace PgOrderProofsBuyer; ' . implode("\n", $refusals[0]) . preg_replace(array('/^<\?php/', '/^\s*require_once\(.*$/m'), '', $source));

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

// Order 10 is account 9's, placed in German; 11 a guest's without an address;
// 12 is cancelled. Line 102 is marked and has no proof, 103 has none and no
// mark.
foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, order_number INT, reference_code TEXT, user_id INT, contact_id INT DEFAULT 0, type TEXT DEFAULT '', billing_first_name TEXT DEFAULT 'Ada', billing_last_name TEXT DEFAULT 'Berg', billing_country TEXT DEFAULT 'DE', billing_email_address TEXT, legal_acceptance TEXT, last_modified_timestamp INT DEFAULT 0)",
	"CREATE TABLE products (id INTEGER PRIMARY KEY, short_description TEXT, proof_required INT, order_receipt_bcc_email_address TEXT)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT DEFAULT 0, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', saved_for_later INT DEFAULT 0, proof_required INT DEFAULT 0, quantity INT DEFAULT 1, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0)",
	"CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, ship_date TEXT DEFAULT '0000-00-00')",
	"CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT)",
	"CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT)",
	"CREATE TABLE bookings (id INTEGER PRIMARY KEY, order_id INT, status TEXT, end_at INT)",
	"CREATE TABLE order_item_proofs (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, version INT, file_id INT, note TEXT, status TEXT, sent_by INT DEFAULT 0, sent_at INT DEFAULT 0, answered_by INT DEFAULT 0, answer_name TEXT DEFAULT '', answer_note TEXT, answered_at INT DEFAULT 0, reminded_at INT DEFAULT 0, reminders INT DEFAULT 0, updated_at INT DEFAULT 0, UNIQUE (order_item_id, version))",
	"INSERT INTO orders (id, status, order_number, reference_code, user_id, billing_email_address, legal_acceptance) VALUES (10, 'complete', 1010, 'R10', 9, 'ada@example.test', 'de'), (11, 'complete', 1011, 'R11', 0, '', ''), (12, 'cancelled', 1012, 'R12', 9, 'ada@example.test', '')",
	"INSERT INTO products VALUES (1, 'Ring <gold>', 1, 'engraver@example.test'), (2, '', 0, '')",
	"INSERT INTO order_items (id, order_id, product_id, product_name, proof_required) VALUES (101, 10, 1, 'RNG-1', 1), (102, 10, 1, 'RNG-1', 1), (103, 10, 2, 'BOX', 0), (111, 11, 2, 'BOX', 0), (121, 12, 1, 'RNG-1', 1)",
	"INSERT INTO files VALUES (1, 'ring one.png'), (2, 'ring-2.pdf'), (3, 'ring.ai')",
) as $sql) {
	db::$con->exec($sql);
}

$now = time();
$result = array();
$key = pg_encryption_key_own();
$state = function ($line_id, $token, $user, $owner) use ($key) { return pg_order_proof_opened_by(pg_order_proof_line($line_id), $token, $key, $user, $owner); };
$token = function ($line_id) use ($key) { return pg_order_proof_link_token(pg_order_proof_line($line_id), $key); };
$mails = function () {
	$sent = array_map(function ($mail) { return array($mail['to'], $mail['subject'], $mail['body'], $mail['source'], $mail['queue']); }, db::$mails);
	db::$mails = array();

	return $sent;
};
$page = function ($line_id, array $more = array()) {
	$line = pg_order_proof_line($line_id);

	return pg_order_proof_body_html(pg_order_proof_page_rows($line), $more + array('order_number' => $line['order_number'], 'open' => pg_order_proof_order_open($line['order_status']),
		'asked' => 0, 'action' => pg_order_proof_page_url($line, true), 'typed' => array('name' => '', 'note' => ''), 'error' => ''));
};
$answer = function ($line_id, $proof_id, $kind, $name, $note = '') {
	$answered = pg_order_proof_buyer_answer(pg_order_proof_page_rows(pg_order_proof_line($line_id)), $proof_id, $kind, $name, $note);

	return $answered['ok'] ? 'ok' : $answered['code'];
};

$result['opened by'] = array(
	$state(101, $token(101), 0, 0), $state(101, $token(101), 7, 9), $state(101, '', 9, 9), $state(101, '', 7, 9), $state(101, '', 0, 0),
	$state(999, '', 0, 0), $state(101, $token(102), 0, 0), $state(101, substr($token(101), 0, 63), 0, 0), $state(101, array('x'), 0, 0), $state(999, $token(101), 0, 0),
	$state(121, $token(121), 0, 0), $state(121, 'x', 0, 0), $state(121, '', 9, 9), $state(111, '', 0, 0));

$result['nothing sent'] = $page(102);

// Shipped all the same, before a proof was sent.
$label = function () { return array_column(pg_order_proof_buyer_rows(10, false, 102), 'label'); };
$result['sent without one'] = array($label());
db("UPDATE order_items SET shipped_quantity = 1, show_shipped_quantity = 1 WHERE id = 102");
$result['sent without one'][] = $label();
db("UPDATE order_items SET shipped_quantity = 0, show_shipped_quantity = 0 WHERE id = 102");

$first = pg_order_proof_send(101, 1, "See the \"A\"\n<b>", 7, $now)['proof']['id'];
$result['mail sent'] = array(pg_order_proof_mail_sent($first), $mails());
$result['page sent'] = $page(101);
$result['refused'] = array($answer(101, $first, 'approved', ''), $answer(101, $first, 'changes', 'Ada', ' '), $answer(101, $first, '', 'Ada'), $answer(101, 999, 'approved', 'Ada'), $answer(101, 0, 'approved', 'Ada'), count(db::$mails));

// Two rings of one product, each with a name to engrave.
db::$typed = array(101 => array(1 => 'Name: Ann'), 102 => array(1 => 'Name: <Ben>'));
pg_order_proof_mail_sent($first);
$result['alike'] = array($mails()[0][2], $page(102), array_column(pg_order_proof_buyer_rows(10, false), 'product'));
db::$typed = array();

db::$gone = array('ring one.png');
$result['file gone'] = array($page(101), $answer(101, $first, 'approved', 'Ada'));
db::$gone = array();

$result['changes'] = array($answer(101, $first, 'changes', 'Ada', 'Another typeface'), $mails(), $answer(101, $first, 'changes', 'Ada', 'Another typeface'), $answer(101, $first, 'approved', 'Eve'), count(db::$mails));
$result['bell'] = db::$bell;
$result['page changes'] = $page(101);

$second = pg_order_proof_send(101, 2, '', 7, $now)['proof']['id'];
$result['second'] = array(pg_order_proof_mail_sent($second), $mails()[0][1], $answer(101, $first, 'approved', 'Ada'), $page(101, array('asked' => 1)), strpos($page(101, array('asked' => 2)), 'earlier version') !== false);
$result['approved'] = array($answer(101, $second, 'approved', str_repeat('ş', 300)), mb_strlen((string) db_value("SELECT answer_name FROM order_item_proofs WHERE id = " . (int) $second), 'UTF-8'),
	$answer(101, $second, 'approved', str_repeat('ş', 300)), $mails());
$result['page approved'] = $page(101);

$third = pg_order_proof_send(101, 3, '', 7, $now)['proof']['id'];
$result['page download'] = $page(101);
$result['not approved for them'] = pg_order_proof_mail_approved($third);
pg_order_proof_answer($third, 'approved', 'Shop', 'By phone', 7, $now);
$result['approved for them'] = array(pg_order_proof_mail_approved($third), $mails());

// What View Order says after "Send a proof" and "Approve for the buyer".
$row_of = function ($id) { return db_item("SELECT * FROM order_item_proofs WHERE id = " . (int) $id); };
$result['told'] = array(pg_order_proof_tell_buyer(array('status' => 'sent') + $row_of($third)), $mails()[0][1], pg_order_proof_tell_buyer($row_of($third)), $mails()[0][1]);
db::$mail_fails = true;
$result['told'][] = pg_order_proof_tell_buyer($row_of($third));
db::$mail_fails = false;
$mails();

$rows = pg_order_proof_buyer_rows(10, true);
$result['rows'] = array_map(function ($row) { return array($row['line_id'], $row['version'], $row['newest'], $row['state'], $row['page_url'] !== '', strpos($row['page_url'], 'token') !== false); }, $rows);
$result['classic'] = array(pg_order_proofs_classic_block($rows), pg_order_proofs_classic_block(pg_order_proof_buyer_rows(11, true)));

// No address, a mail that is not taken, a cancelled order.
$guest = pg_order_proof_send(111, 1, '', 7, $now)['proof']['id'];
$result['no address'] = array(pg_order_proof_mail_sent($guest), $mails(), pg_order_proof_tell_buyer($row_of($guest)));
db::$mail_fails = true;
$result['mail fails'] = array($answer(111, $guest, 'approved', 'Ada'), (string) db_value("SELECT status FROM order_item_proofs WHERE id = " . (int) $guest));
db::$mail_fails = false;
$mails();

// The reminder. Order 13 has one line with a proof sent at noon and four days
// gone; 11, of a buyer without an address, stands before it.
$noon = mktime(12, 0, 0, 6, 15, 2026);
$day = 86400;
db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code, user_id, billing_email_address, legal_acceptance) VALUES (13, 'complete', 1013, 'R13', 0, 'eve@example.test', 'de')");
db::$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name, proof_required) VALUES (131, 13, 1, 'RNG-1', 1)");
$again = pg_order_proof_send(111, 1, '', 7, $noon - 9 * $day)['proof']['id'];
$open = pg_order_proof_send(131, 1, 'Look', 7, $noon - 3 * $day)['proof']['id'];
$counted = function ($id) { $row = db_item("SELECT reminders, reminded_at FROM order_item_proofs WHERE id = " . (int) $id); return array((int) $row['reminders'], (int) $row['reminded_at']); };
$run = function ($at) use ($mails) { return array(pg_order_proof_reminders_run($at), count($mails())); };

$result['reminder held'] = array($run($noon - 1), $run($noon - 5 * 3600), $run($noon + 8 * 3600));
db::$waits = true;
$result['reminder held'][] = $run($noon);
db::$waits = false;
db::$key = '';
$result['reminder held'][] = $run($noon);
db::$key = $key;
foreach (array('order_proof_reminder_days', 'order_proof_reminder_times') as $name) {
	db::$texts = array($name => '0');
	$result['reminder held'][] = $run($noon);
}
db::$texts = array();
$result['reminder held'][] = $counted($open);

$result['reminder'] = array(pg_order_proof_reminders_run($noon), $mails(), $counted($open) === array(1, $noon), $counted($again));
$result['reminder again'] = array($run($noon), $run($noon + 3 * $day - 1), $run($noon + 3 * $day), $run($noon + 30 * $day), $counted($open)[0]);
$stale = array('id' => $open, 'reminders' => 1);
db::$con->exec("UPDATE order_item_proofs SET reminders = 1, reminded_at = 0 WHERE id = " . (int) $open);
$result['reminder two runs'] = array(pg_order_proof_reminder_claim($stale, $noon), pg_order_proof_reminder_claim($stale, $noon));

// It ends with an answer, a new version, what was sent all the same, and the order.
$ends = array();
foreach (array(
	'answer' => "UPDATE order_item_proofs SET status = 'changes' WHERE id = " . (int) $open,
	'replaced' => "UPDATE order_item_proofs SET status = 'replaced' WHERE id = " . (int) $open,
	'shipped' => "UPDATE order_items SET shipped_quantity = 1 WHERE id = 131",
	'cancelled' => "UPDATE orders SET status = 'cancelled' WHERE id = 13",
) as $end => $sql) {
	db::$con->exec("UPDATE order_item_proofs SET status = 'sent', reminders = 0, reminded_at = 0 WHERE id = " . (int) $open);
	db::$con->exec("UPDATE order_items SET shipped_quantity = 0 WHERE id = 131");
	db::$con->exec("UPDATE orders SET status = 'complete' WHERE id = 13");
	db::$con->exec($sql);
	$ends[$end] = $run($noon);
}
$result['reminder ends'] = $ends;

// Many old open proofs: a few a run, those without an address passed over.
db::$con->exec("DELETE FROM order_item_proofs WHERE id = " . (int) $open);
for ($id = 1000; $id < 1300; $id++) {
	db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code, user_id, billing_email_address, legal_acceptance) VALUES (" . $id . ", 'complete', " . $id . ", 'R" . $id . "', 0, '" . (($id < 1230) ? '' : 'b' . $id . '@example.test') . "', '')");
	db::$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name, proof_required) VALUES (" . $id . ", " . $id . ", 1, 'RNG-1', 1)");
	db::$con->exec("INSERT INTO order_item_proofs (order_id, order_item_id, version, file_id, note, status, sent_at) VALUES (" . $id . ", " . $id . ", 1, 1, '', 'sent', " . ($noon - 40 * $day) . ")");
}
$result['reminder many'] = array($run($noon), $run($noon + 60), $run($noon + 120), $run($noon + 180));

// The storefront API. Order 20 is account 9's, its line 201 has two versions
// and 202 none; order 21 is account 8's.
db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code, user_id, billing_email_address, legal_acceptance) VALUES (20, 'complete', 2020, 'R20', 9, 'ada@example.test', 'de'), (21, 'complete', 2021, 'R21', 8, 'eve@example.test', '')");
db::$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name, proof_required) VALUES (201, 20, 1, 'RNG-1', 1), (202, 20, 1, 'RNG-1', 1), (203, 20, 2, 'BOX', 0), (211, 21, 1, 'RNG-1', 1)");
$call = function ($handler, array $params, $shopper = 9, $dry = false) {
	db::$shopper = $shopper;
	db::$dry = $dry;

	try {
		call_user_func(__NAMESPACE__ . '\\' . $handler, $params);
	} catch (Answered $answered) {
		return $answered->sent;
	}

	return 'fell through';
};
$reply = function ($id, $answer, $name = 'Ada', $note = '', $more = array()) use ($call) {
	return $call('api_storefront_customer_proof_answer', $more + array('number' => 2020, 'id' => $id, 'answer' => $answer, 'name' => $name, 'note' => $note), $more['shopper'] ?? 9, $more['dry'] ?? false);
};
$file = function ($id, $shopper = 9, $number = 2020) use ($call) { return $call('api_storefront_customer_proof_file', array('number' => $number, 'id' => $id), $shopper); };
$lines = function ($status = 'complete') { return api_storefront_order_proofs(array('id' => 20, 'status' => $status), 2020); };
$mails();
db::$told = array();

$api_first = pg_order_proof_send(201, 1, 'Look', 7, $noon)['proof']['id'];
$foreign = pg_order_proof_send(211, 3, '', 7, $noon)['proof']['id'];
// Before PHP 8.1 the test database gives numbers back as text.
$api = array('ids' => array((int) $api_first, (int) $foreign), 'waiting' => $lines(), 'cancelled' => $lines('cancelled')[201]['versions'][0]['can_answer']);
$api['file'] = array($file($api_first), db::$asked);
$api['not theirs'] = array($file($api_first, 8), $file($foreign), $file($foreign, 9, 2021), $file($foreign, 9, 9999), $file(9999), $file($api_first, 0),
	$reply($api_first, 'approved', 'Eve', '', array('shopper' => 8)), $reply($foreign, 'approved'), $reply($foreign, 'approved', 'Ada', '', array('number' => 2021)));
db::$closed = array(1);
$api['closed file'] = array($file($api_first), $reply($api_first, 'approved'));
db::$closed = array();
$api['fields'] = array($reply($api_first, 'approved', ' '), $reply($api_first, 'changes', 'Ada', ' '), $reply($api_first, 'changes', 'Ada', str_repeat('x', 5001)));
db::$gone = array('ring one.png');
$api['gone'] = array($file($api_first), $reply($api_first, 'approved'));
db::$gone = array();
$api['dry'] = array($reply($api_first, 'changes', 'Ada', 'Bigger', array('dry' => true)), $reply($api_first, 'approved', '', '', array('dry' => true))[2]);
db::$told = array();
$api['untouched'] = array((string) db_value("SELECT status FROM order_item_proofs WHERE id = " . (int) $api_first), $mails());
$api['changes'] = array($reply($api_first, 'changes', 'Ada', 'Bigger'), $reply($api_first, 'changes', 'Ada', 'Bigger')[0], $reply($api_first, 'changes', 'Ada', 'Bigger', array('dry' => true))[0],
	array_column($mails(), 0), array_column(db::$told, 0));
$api['answered'] = $reply($api_first, 'approved');
$api_second = pg_order_proof_send(201, 2, 'Bigger now', 7, $noon + 60)['proof']['id'];
$api['newer'] = array($reply($api_first, 'approved'), $lines()[201]['state'], array_column($lines()[201]['versions'], 'status'), array_column($lines()[201]['versions'], 'can_answer'));
db::$told = array();
$api['approved'] = array($reply($api_second, 'approved'), count($mails()), array_column(db::$told, 0), $lines()[201]['waits']);
$staff = pg_order_proof_send(202, 3, '', 7, $noon)['proof']['id'];
pg_order_proof_answer($staff, 'approved', 'Staff Name', 'By phone', 7, $noon + 5);
$api['staff'] = $lines()[202];
$often = pg_order_proof_send(202, 3, '', 7, $noon)['proof']['id'];
for ($version = 100; $version < 110; $version++) {
	db::$con->exec("INSERT INTO order_item_proofs (order_id, order_item_id, version, file_id, note, status, answered_at) VALUES (20, 202, " . (-$version) . ", 1, '', 'replaced', 4102444800)");
}
$api['often'] = $reply($often, 'approved');
db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 20");
$api['order cancelled'] = $reply($often, 'approved');
db::$queries = 0;
$lines();
$api['queries'] = array(db::$queries);
for ($id = 2001; $id <= 2050; $id++) {
	db::$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name, proof_required) VALUES (" . $id . ", 20, 1, 'RNG-1', 1)");
	db::$con->exec("INSERT INTO order_item_proofs (order_id, order_item_id, version, file_id, note, status, sent_at) VALUES (20, " . $id . ", 1, 1, '', 'sent', " . $noon . ")");
}
db::$queries = 0;
$api['queries'][] = count($lines());
$api['queries'][] = db::$queries;
$result['api'] = $api;
$mails();

db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 10");
$result['cancelled'] = array($state(101, $token(101), 0, 0), pg_order_proof_mail_sent($third), $answer(101, $third, 'approved', 'Ada'));

// A cancelled order: a version that waited, one that came back, one that is
// approved and a line nothing was sent for.
db::$con->exec("INSERT INTO orders (id, status, order_number, reference_code, user_id, billing_email_address, legal_acceptance) VALUES (14, 'complete', 1014, 'R14', 9, 'ada@example.test', '')");
db::$con->exec("INSERT INTO order_items (id, order_id, product_id, product_name, proof_required) VALUES (141, 14, 1, 'RNG-1', 1), (142, 14, 1, 'RNG-1', 1), (143, 14, 1, 'RNG-1', 1), (144, 14, 1, 'RNG-1', 1)");
foreach (array(141, 142, 143) as $line_id) {
	$last = pg_order_proof_send($line_id, 1, '', 7, $now)['proof']['id'];
	if ($line_id > 141) {
		pg_order_proof_answer($last, ($line_id === 142) ? 'changes' : 'approved', 'Ada', 'Words', 0, $now);
	}
}
db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 14");
$closed = pg_order_proof_buyer_rows(14, true);
$result['closed'] = array('labels' => array_column($closed, 'label'), 'states' => array_column($closed, 'state'), 'classic' => pg_order_proofs_classic_block($closed), 'pages' => array_map($page, array(141, 142, 143, 144)));

// The same order open again, its lines but the last refunded in full.
db::$con->exec("UPDATE orders SET status = 'complete' WHERE id = 14");
db::$back = '141, 142, 143';
db::$told = array();
$mails();
$back = pg_order_proof_buyer_rows(14, true);
$waiting = (int) db_value("SELECT id FROM order_item_proofs WHERE order_item_id = 141");
$result['given back'] = array('labels' => array_column($back, 'label'), 'pages' => array_map($page, array(141, 142, 143)), 'link' => $state(141, $token(141), 0, 0), 'refused' => array($answer(141, $waiting, 'approved', 'Ada'), pg_order_proof_answer($waiting, 'approved', 'Shop', 'By phone', 7)['code'], pg_order_proof_send(141, 1, '', 7)['code']),
	'told' => array(db::$told, $mails()), 'can answer' => array(api_storefront_proof_present($back[0], true, '')['can_answer']));
db::$back = '0';
$result['given back']['can answer'][] = api_storefront_proof_present(pg_order_proof_buyer_rows(14, true)[0], true, '')['can_answer'];

// The same order, the deposit of a booking: still ahead, then over in each way.
db::$told = array();
$mails();
$result['booking'] = array();
foreach (array('ahead' => array('confirmed', 86400), 'cancelled' => array('cancelled', 86400), 'no show' => array('no_show', 86400), 'done' => array('done', 86400), 'past' => array('confirmed', -60)) as $word => $booking) {
	db::$con->exec("DELETE FROM bookings");
	db::$con->exec("INSERT INTO bookings (order_id, status, end_at) VALUES (14, '" . $booking[0] . "', " . (time() + $booking[1]) . ")");
	$rows = pg_order_proof_buyer_rows(14, true);
	$one = array('labels' => array_column($rows, 'label'), 'waits' => array_column($rows, 'waits'), 'can answer' => api_storefront_proof_present($rows[0], true, '')['can_answer'],
		'classic' => pg_order_proofs_classic_block($rows), 'pages' => array_map($page, array(141, 142, 143, 144)), 'link' => $state(141, $token(141), 0, 0));
	if ($word !== 'ahead') {
		$one['refused'] = array($answer(141, $waiting, 'approved', 'Ada'), pg_order_proof_answer($waiting, 'approved', 'Shop', 'By phone', 7)['code'], pg_order_proof_send(141, 1, '', 7)['code']);
	}
	$result['booking'][$word] = $one;
}
$result['booking told'] = array(db::$told, $mails(), (string) db_value("SELECT status FROM order_item_proofs WHERE id = " . $waiting));
db::$back = '141';
$result['booking and refunded'] = $page(141, array('error' => pg_order_proof_refusal('given_back')));
db::$back = '0';
db::$con->exec("DELETE FROM bookings");

// Who opens the file: the link in the session ends with the order.
$held = pg_order_proof_file_rows(array(1, 2, 0), function ($sql) { return db_items($sql); });
$guest_viewer = pg_pfu_viewer(null, 0, 0);
$row = function ($status) use ($held) { return array(array('order_status' => $status) + $held[2][0]); };
$result['file'] = array(
	array_keys($held), $held[2][0]['order_user_id'],
	pg_order_proof_file_verdict($row('complete'), $guest_viewer, array(101 => $token(101)), $key),
	pg_order_proof_file_verdict($row('cancelled'), $guest_viewer, array(101 => $token(101)), $key),
	pg_order_proof_file_verdict($row('complete'), $guest_viewer, array(102 => $token(102)), $key),
	pg_order_proof_file_verdict($row('complete'), $guest_viewer, array(101 => $token(102)), $key),
	pg_order_proof_file_verdict($row('complete'), $guest_viewer, 'x', $key),
	pg_order_proof_file_verdict($row('complete'), $guest_viewer, array(101 => ''), ''),
	pg_order_proof_file_verdict($row('cancelled'), pg_pfu_viewer(array('id' => 9, 'role' => 3), 0, 0), array(), $key),
	pg_order_proof_file_verdict($row('complete'), pg_pfu_viewer(array('id' => 7, 'role' => 3), 0, 0), array(), $key),
	pg_order_proof_file_verdict($row('complete'), pg_pfu_viewer(array('id' => 7, 'role' => 3, 'manage_ecommerce' => 'yes'), 0, 0), array(), $key),
	pg_order_proof_file_verdict($row('complete'), pg_pfu_viewer(null, 0, 10), array(), $key));

$_SESSION = array('software' => array('order_proof_links' => 'broken'));

for ($id = 1; $id <= 25; $id++) {
	pg_order_proof_session_keep($id, 't' . $id);
}

pg_order_proof_session_keep(10, 'again');
$links = $_SESSION['software']['order_proof_links'];
$result['session'] = array(count($links), isset($links[5]), $links[10], $links[25]);

echo '@@RESULT@@' . json_encode($result);
