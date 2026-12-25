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
	public static $con = null;
	public static $changed = 0;
	public static $language = 'site';
	public static $mails = array();
	public static $mail_fails = false;
	public static $gone = array();
	public static $account = true;
}

function lang($value)
{
	foreach (is_array($value) ? $value['vars'] : array() as $at => $var) {
		$value['string'] = str_replace('{var:' . ($at + 1) . '}', $var, $value['string']);
	}

	return is_array($value) ? $value['string'] : $value;
}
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
function pg_order_line_refunded_sql($line) { return ''; }
function pg_returns_ready() { return false; }
function pg_order_touch_sql() { return 'last_modified_timestamp = 1'; }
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

// What the modules load is here already, or has its stand-in above.
foreach (array('order_proofs', 'order_proofs_buyer', 'order_proofs_mail') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	eval('namespace PgOrderProofsBuyer; ' . preg_replace(array('/^<\?php/', '/^\s*require_once\(.*$/m'), '', $source));
}

// Of the panel's module the one function that mails.
preg_match('/^function pg_order_proof_tell_buyer\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php')), $tell);
eval('namespace PgOrderProofsBuyer; ' . preg_replace('/^\s*require_once\(.*$/m', '', $tell[0]));

db::$con = new \PDO('sqlite::memory:');
db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

// Order 10 is account 9's, placed in German; 11 a guest's without an address;
// 12 is cancelled. Line 102 is marked and has no proof, 103 has none and no
// mark.
foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, order_number INT, reference_code TEXT, user_id INT, contact_id INT DEFAULT 0, type TEXT DEFAULT '', billing_first_name TEXT DEFAULT 'Ada', billing_last_name TEXT DEFAULT 'Berg', billing_country TEXT DEFAULT 'DE', billing_email_address TEXT, legal_acceptance TEXT, last_modified_timestamp INT DEFAULT 0)",
	"CREATE TABLE products (id INTEGER PRIMARY KEY, short_description TEXT, proof_required INT, order_receipt_bcc_email_address TEXT)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT DEFAULT 0, product_id INT, product_name TEXT, saved_for_later INT DEFAULT 0, proof_required INT DEFAULT 0, quantity INT DEFAULT 1, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0)",
	"CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, ship_date TEXT DEFAULT '0000-00-00')",
	"CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT)",
	"CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT)",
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

$first = pg_order_proof_send(101, 1, "See the \"A\"\n<b>", 7, $now)['proof']['id'];
$result['mail sent'] = array(pg_order_proof_mail_sent($first), $mails());
$result['page sent'] = $page(101);
$result['refused'] = array($answer(101, $first, 'approved', ''), $answer(101, $first, 'changes', 'Ada', ' '), $answer(101, $first, '', 'Ada'), $answer(101, 999, 'approved', 'Ada'), $answer(101, 0, 'approved', 'Ada'), count(db::$mails));

db::$gone = array('ring one.png');
$result['file gone'] = array($page(101), $answer(101, $first, 'approved', 'Ada'));
db::$gone = array();

$result['changes'] = array($answer(101, $first, 'changes', 'Ada', 'Another typeface'), $mails(), $answer(101, $first, 'changes', 'Ada', 'Another typeface'), $answer(101, $first, 'approved', 'Eve'), count(db::$mails));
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
db::$con->exec("UPDATE orders SET status = 'cancelled' WHERE id = 10");
$result['cancelled'] = array($state(101, $token(101), 0, 0), pg_order_proof_mail_sent($third), $answer(101, $third, 'approved', 'Ada'));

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
