<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the page of the online withdrawal (includes/fn/withdrawal_page.php),
 * its receipt mail and pg_return_held() with the real model over an SQLite
 * database held in memory. Prints what each story leaves as JSON after
 * @@RESULT@@.
 *
 * Not a test file: tests/withdrawal_page_test.php runs it as a process of its
 * own. The modules are read into a namespace where the stand-ins below take
 * the place of the database and mail helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawalPage;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once(__DIR__ . '/sqlite.php');
require_once(dirname(__DIR__, 2) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

date_default_timezone_set('Europe/Berlin');

foreach (array('PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example.test', 'ORGANIZATION_NAME' => 'Tassen & Co',
	'EMAIL_ADDRESS' => 'site@example.test', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours', 'ECOMMERCE' => true, 'ECOMMERCE_SHIPPING' => true) as $name => $value) {
	define($name, $value);
}

class db
{
	public static $con = null;
	public static $queries = 0;
	public static $switch = '1';
	public static $legal = 14;
	public static $country = 'DE';
	public static $job = true;
	public static $mail_goes = true;
	public static $mails = array();
	public static $now = 0;
	public static $ready = true;
	public static $throttled = false;
	public static $locked = 0;
	public static $failed = array();
}

function pg_schema_has($table, $column = '') { return db::$ready || !in_array('order_withdrawals', array($table), true); }
function pg_returns_ready() { return true; }
function pg_config_text($name) { return ($name === 'withdrawal_online') ? db::$switch : ''; }
function pg_return_shop_country() { return db::$country; }
function mysqli_insert_id($con) { return (int) $con->lastInsertId(); }
function e($value) { return $value; }
function pg_legal_withdrawal_of_order($order_id, $today) { return null; }
function pg_credit_points_lines_counted($order_id) { return array(); }
function pg_order_item_active_sql($table) { return ' AND (' . $table . '.saved_for_later = 0)'; }
function pg_return_lock_name($order_id) { return 'lock_' . $order_id; }
function pg_tr_data_text($text) { return $text; }
function pg_order_mail_address($order_id) { return 'home@example.com'; }
function pg_encryption_key_own() { return 'a key of the test'; }
function get_token_field() { return '<input type="hidden" name="token" value="t">'; }
function pg_mail_queue_ready() { return true; }
function pg_mail_last_queued() { return db::$job; }

function pg_return_period_days_of($day)
{
	return \pg_return_period_days_of($day, array('saved' => true, 'legal' => db::$legal, 'own' => -1, 'days' => db::$legal));
}

function db_q($sql, array $params = array())
{
	db::$queries++;
	$statement = db::$con->prepare(str_replace('START TRANSACTION', 'BEGIN', $sql));

	foreach (array_values($params) as $index => $value) {
		$statement->bindValue($index + 1, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
	}

	$statement->execute();

	return $statement;
}

function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_q($sql)->fetch(\PDO::FETCH_ASSOC) ?: null; }
function db_value($sql) { return (strpos($sql, '_LOCK(') !== false) ? 1 : db_q($sql)->fetchColumn(); }

function pg_mail_enqueue(array $message, $state = array('queued', 0))
{
	db_q("INSERT INTO mail_outbox (created_at, mail_type, recipient, status, attempts, properties) VALUES (?, 'order', ?, ?, ?, ?)",
		array(db::$now, $message['to'], $state[0], $state[1], json_encode($message)));

	return mysqli_insert_id(db::$con);
}

// As email() with 'queue': kept in the queue while the job works it, else sent
// at once, and kept as refused when it does not go.
function email(array $message)
{
	if (empty($message['queue'])) {
		throw new \Exception('not queued');
	}

	unset($message['queue']);
	db::$mails[] = $message;

	if (db::$job) {
		return pg_mail_enqueue($message) > 0;
	}

	if (!db::$mail_goes) {
		pg_mail_enqueue($message, array('failed', 0));
	}

	return db::$mail_goes;
}

function pg_shipment_lookup_throttled() { return db::$throttled; }
function pg_shipment_lookup_email_locked($email) { return db::$locked; }
function pg_shipment_lookup_email_failed($email) { db::$failed[] = $email; }

function source($path) { return preg_replace('/^require_once\(.*$/m', '', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $path))); }

foreach (array('withdrawals.php', 'withdrawal_online.php', 'order_line_apart.php', 'withdrawal_receipt.php', 'withdrawal_page.php', 'guest_order_lookup.php') as $path) {
	eval('namespace PgWithdrawalPage; ' . preg_replace('/^<\?php/', '', source($path)));
}

preg_match('/^function pg_shipment_lookup_order_id\(.*?^\}/ms', source('shipment_lookup.php'), $found);
eval('namespace PgWithdrawalPage; ' . $found[0]);
preg_match('/^function pg_return_held\(.*?^\}/ms', source('returns.php'), $found);
eval('namespace PgWithdrawalPage; ' . preg_replace('/^\s*require_once\(.*$/m', '', $found[0]));

db::$con = \pg_test_sqlite();
$day = strtotime('2026-12-01 10:00:00');

foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, reference_code TEXT, status TEXT, type TEXT, user_id INT, contact_id INT, order_date INT, billing_email_address TEXT, billing_first_name TEXT, billing_last_name TEXT, billing_country TEXT)",
	"CREATE TABLE products (id INTEGER PRIMARY KEY, short_description TEXT, withdrawal_exempt TEXT, shippable INT, selection_type TEXT, membership_renewal INT DEFAULT 0, grant_private_access INT DEFAULT 0, recurring INT DEFAULT 0, gives_tickets INT DEFAULT 0)",
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, product_title TEXT DEFAULT '', quantity INT, saved_for_later INT DEFAULT 0)",
	"CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, status TEXT, shipped_at INT DEFAULT 0, received_at INT DEFAULT 0, refunded_at INT DEFAULT 0, withdrawal_id INT DEFAULT 0)",
	"CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)",
	"CREATE TABLE order_withdrawals (id INTEGER PRIMARY KEY, order_id INT, user_id INT, name TEXT, email TEXT, whole INT, note TEXT, source TEXT, language TEXT, status TEXT, staff_note TEXT, submitted_at INT, receipt_sent_at INT DEFAULT 0, updated_at INT)",
	"CREATE TABLE order_withdrawal_items (id INTEGER PRIMARY KEY, withdrawal_id INT, order_item_id INT, quantity INT)",
	"CREATE TABLE mail_outbox (id INTEGER PRIMARY KEY, created_at INT, mail_type TEXT, recipient TEXT, status TEXT, attempts INT, properties TEXT)",
	"CREATE TABLE express_order_pages (page_id INT)",
	"CREATE TABLE page (page_id INT, page_type TEXT)",
	"INSERT INTO products (id, short_description, withdrawal_exempt, shippable, selection_type) VALUES (1, 'Mug <blue>', '', 1, 'quantity'), (2, 'Ring', 'made_to_order', 1, 'quantity')",
	"INSERT INTO orders VALUES (10, '1010', 'REF10', 'complete', 'online', 7, 0, " . $day . ", 'zoe@example.com', 'Zoë', 'Weiß', 'DE'), (11, '1011', 'REF11', 'incomplete', 'online', 7, 0, " . $day . ", 'zoe@example.com', 'Zoë', 'Weiß', 'DE'), (12, '1012', 'REF12', 'complete', 'local', 0, 0, " . $day . ", '', '', '', '')",
	"INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity) VALUES (101, 10, 5, 1, 'MUG', 5), (102, 10, 5, 2, 'RING', 1)",
) as $sql) {
	db::$con->exec($sql);
}

$result = array();
$at = function ($time) { return strtotime('2026-12-10 ' . $time); };
$order = pg_withdrawal_order(10);
$key = pg_encryption_key_own();
$token = pg_withdrawal_link_token($order, $key);

// The doors.
$open = function ($token, $user = 0, $looked = false, $of = null) use ($order, $key) { return pg_withdrawal_opened_by($of ?? $order, $token, $key, $user, 7, $looked); };
$erased = array('billing_email_address' => '', 'billing_first_name' => 'Deleted customer') + $order;
$result['opened by'] = array($open($token), $open($token, 9), $open('', 7), $open('', 9), $open(''), $open('', 0, true), $open(array($token)), $open(substr($token, 1)), $open($token, 0, false, $erased),
	$open($token, 0, false, array('id' => 12) + $order), pg_withdrawal_opened_by($order, '', '', 0, 0, false), pg_withdrawal_opened_by(array('status' => 'incomplete') + $order, $token, $key, 7, 7, true), pg_withdrawal_opened_by(null, $token, $key, 7, 7, true));

// The number and the address: every wrong pair reads the same.
$result['looked up'] = array(pg_guest_order_lookup(' #1010 ', 'Zoe@Example.com')['order_id'], count(db::$failed));

foreach (array(array('9999', 'zoe@example.com'), array('1010', 'eve@example.com'), array('1011', 'zoe@example.com'), array('1010', ''), array('x', 'zoe@example.com')) as $pair) {
	$result['wrong pairs'][] = pg_guest_order_lookup($pair[0], $pair[1]);
}

$result['failures counted'] = count(db::$failed);
db::$locked = 60;
$result['limits'] = array(pg_guest_order_lookup('1010', 'zoe@example.com'), pg_guest_order_lookup('9999', 'zoe@example.com'));
$result['many'] = array(pg_guest_order_lookup('1010', 'zoe@example.com', 'Own advice.')['error'], pg_withdrawal_lookup_many_text());
db::$locked = 0;
db::$throttled = true;
$result['limits'][] = pg_guest_order_lookup('1010', 'zoe@example.com')['order_id'];
db::$throttled = false;
$result['cart'] = pg_withdrawal_order(11);
$result['url'] = pg_withdrawal_signed_url(10) === 'https://shop.example.test/pinegrap/withdraw.php?order=10&token=' . $token;
$result['first words'] = array(pg_withdrawal_first_words($order, 'link'), pg_withdrawal_first_words($order, 'lookup'), pg_withdrawal_first_words($erased, 'account'));

// One form, its two steps, and the same form again and again.
$form = function (array $with = array()) { return pg_withdrawal_posted($with + array('name' => 'Zoë Weiß', 'email' => 'zoe@example.com', 'what' => 'some', 'pieces' => array('101' => '1'), 'note' => "Zu <groß>\nDanke", 'once' => str_repeat('a', 32))); };
$maker = array('source' => 'link', 'user_id' => 0, 'language' => 'de');
$short = function ($answer) { return array($answer['view'], $answer['id'], $answer['new'], $answer['checked']['code'] ?? null); };
$statements = function () { return (int) db_value("SELECT COUNT(*) FROM order_withdrawals"); };
$made = array();
$step = function ($typed, $step, $time) use (&$made, $order, $maker, $short, $at) {
	$answer = pg_withdrawal_page_step($order, $typed, $step, $made, $maker, $at($time));

	if ($answer['view'] === 'receipt') {
		$made[$typed['once']] = $answer['id'];
	}

	return $short($answer);
};
$result['wrong'] = array($step($form(array('name' => '')), 'check', '09:00:00'), $step($form(array('pieces' => array(102 => '1'))), 'check', '09:00:00'), $step($form(array('pieces' => 'x')), 'confirm', '09:00:00'), $statements());
$result['step one'] = array($step($form(), 'check', '09:00:00'), $statements());
$result['step two'] = array($step($form(), 'confirm', '09:01:00'), $statements());
$result['pressed again'] = array($step($form(), 'confirm', '09:01:02'), $step($form(), 'confirm', '09:20:00'), $step($form(array('once' => 'forged')), 'confirm', '09:01:30'), $statements());
$result['back'] = $step($form(), 'edit', '09:21:00');
$result['row'] = array_map('strval', array_intersect_key(pg_withdrawal_load(1), array_flip(array('source', 'language', 'name', 'note', 'whole'))));

// The receipt: in the language of the statement, to both addresses.
db::$now = $at('09:01:00');
$result['handed'] = pg_withdrawal_receipt_send(1);
$result['mails'] = array_map(function ($mail) { return array($mail['to'], $mail['subject'], $mail['from_name'], $mail['type'], $mail['outcome_ref']); }, db::$mails);
$result['body'] = db::$mails[0]['body'];
$stamp = function ($id) { return (int) db_value("SELECT receipt_sent_at FROM order_withdrawals WHERE id = " . (int) $id) > 0; };
$result['stamped'] = array($stamp(1));
pg_withdrawal_receipt_sent(5, 'sent', '1:order');
pg_withdrawal_receipt_sent(5, 'failed', '1:given');
pg_withdrawal_receipt_sent(5, 'sent', 'x1:given');
$result['stamped'][] = $stamp(1);
$result['waits in the queue'] = array(pg_withdrawal_receipts_run($at('09:05:00')));
pg_withdrawal_receipt_sent(5, 'sent', '1:given');
$result['stamped'][] = $stamp(1);

// No job and a mail server that refuses: kept, then put into the queue once.
db::$job = false;
db::$mail_goes = false;
$step($form(array('once' => str_repeat('b', 32))), 'confirm', '10:00:00');
db::$now = $at('10:00:00');
$outbox = function () { return (int) db_value("SELECT COUNT(*) FROM mail_outbox WHERE properties LIKE '%\"2:%'"); };
$result['refused'] = array(pg_withdrawal_receipt_send(2), $stamp(2), $outbox());
$result['too young'] = pg_withdrawal_receipts_run($at('10:00:30'));
db::$now = $at('10:05:00');
$result['tried again'] = array(pg_withdrawal_receipts_run($at('10:05:00')), $outbox(), pg_withdrawal_receipts_run($at('10:06:00')), pg_withdrawal_receipts_run($at('10:05:00') + 400000));
db::$mail_goes = true;
$step($form(array('once' => str_repeat('c', 32), 'email' => 'HOME@example.com')), 'confirm', '10:10:00');
db::$mails = array();
$result['sent at once'] = array(pg_withdrawal_receipt_send(3), $stamp(3), count(db::$mails), pg_withdrawal_receipts_run($at('10:20:00')));
db::$job = true;

// Never handed over at all, as when the request ended after the write.
$step($form(array('once' => str_repeat('d', 32))), 'confirm', '10:30:00');
db::$now = $at('10:35:00');
$result['never handed over'] = array(pg_withdrawal_receipts_run($at('10:35:00')), pg_withdrawal_receipts_run($at('10:36:00')));

// What a return request may still name: 4 of 5 are stated.
$held = function () { return pg_return_held(10); };
$result['held'] = array('stated' => $held());
$withdrawn = function () { pg_return_held(10, 0, $lines); return array_keys($lines); };
$result['withdrawn'] = array($withdrawn());
db::$con->exec("INSERT INTO order_returns (id, order_id, status, withdrawal_id) VALUES (1, 10, 'approved', 1)");
db::$con->exec("INSERT INTO order_return_items VALUES (1, 101, 1)");
$result['held']['its own return'] = $held();
$result['withdrawn'][] = $withdrawn();
db::$con->exec("UPDATE order_return_items SET quantity = 2");
$result['held']['a larger return'] = $held();
db::$con->exec("INSERT INTO order_returns (id, order_id, status) VALUES (2, 10, 'requested')");
db::$con->exec("INSERT INTO order_return_items VALUES (2, 102, 1)");
$result['held']['another return'] = $held();
db::$con->exec("UPDATE order_withdrawals SET status = 'refused'");
$result['held']['refused'] = $held();
db::$con->exec("DELETE FROM order_withdrawals");
db::$queries = 0;
$result['held']['none stated'] = $held();
$result['withdrawn'][] = $withdrawn();
db::$queries--;
$result['held']['queries'] = db::$queries;
db::$ready = false;
$result['held']['before the upgrade'] = $held();
db::$ready = true;

// The page's HTML.
$state = pg_withdrawal_order_state(10, '2026-12-10');
$names = pg_withdrawal_line_names(array_keys($state['lines']));
$result['form'] = pg_withdrawal_form_html($order, $state, $names, $form(array('name' => '"><script>', 'pieces' => array(101 => '"x'))), 'No <b>', '/pinegrap/withdraw.php?order=10&token=t');

// One line's period ends before the others': the date over the list is the latest.
$lines_of = function ($until, $sooner, $estimated = false) use ($order, $state, $names, $form) {
	$line = array('taken' => 0, 'exempt' => '', 'can' => 3, 'open' => true, 'estimated' => $estimated, 'until' => $until) + $state['lines'][101];
	$lines = array(101 => $line, 102 => array('id' => 102, 'until' => $sooner, 'estimated' => false) + $line);
	$html = pg_withdrawal_form_html($order, array('lines' => $lines) + pg_withdrawal_state_of_lines($lines), $names, $form(array()), '', '/x');

	return array_map(function ($part) { return preg_match('/Last day of the right of withdrawal: [^<]+/', $part, $found) ? $found[0] : ''; },
		array(strstr($html, '<fieldset>', true), strstr(strstr($html, 'id="pieces_101_help"'), 'id="pieces_102_help"', true), strstr($html, 'id="pieces_102_help"')));
};
$result['line days'] = array($lines_of('2026-12-24', '2026-12-15'), $lines_of('2026-12-24', '2026-12-24'), $lines_of('', '2026-12-15'));
$typed = $form(array('pieces' => array(101 => '2', 102 => array('x'))));
$result['confirm'] = pg_withdrawal_confirm_html(pg_withdrawal_receipt_rows($typed, '1010', pg_withdrawal_lines_text(array(101 => 2), $names), ''), $typed, str_repeat('e', 32), '/x');
$result['time'] = array(pg_withdrawal_time_text($at('09:01:00')));
date_default_timezone_set('UTC');
$result['time'][] = pg_withdrawal_time_text($at('09:01:00'));

// The switch, the setting and System Status.
$wanted = function () { return pg_withdrawal_online_wanted(); };
$result['on'] = array(pg_withdrawal_online_on());
db::$legal = 0;
$result['on'][] = pg_withdrawal_online_on();
$result['on'][] = pg_withdrawal_signed_url(10);
db::$legal = 14;
$result['wanted'] = array('on' => $wanted());
db::$switch = '';
$result['on'][] = pg_withdrawal_online_on();
$result['on'][] = pg_withdrawal_signed_url(10);
$result['wanted']['off in the EU'] = $wanted();

foreach (array('GB', 'TR', 'US', '') as $country) {
	db::$country = $country;
	$result['wanted'][$country] = $wanted();
}

db::$country = 'DE';
db::$con->exec("UPDATE orders SET type = 'local'");
$result['wanted']['the till alone'] = $wanted();
db::$con->exec("INSERT INTO express_order_pages VALUES (4)");
$result['wanted']['a checkout, no order yet'] = $wanted();
$result['receipt shown'] = array_map(function ($case) use ($order) { return pg_withdrawal_receipt_shown(array('id' => 4, 'order_id' => $case[0]), $order, $case[1], $case[2]); }, array(
	array(10, 'link', array()), array(10, 'account', array()), array(10, 'lookup', array('x' => 4)), array(10, 'lookup', array('x' => 5)), array(9, 'link', array('x' => 4)), array(10, '', array('x' => 4))));
$result['terms'] = pg_withdrawal_online_terms();

echo '@@RESULT@@' . json_encode($result);
