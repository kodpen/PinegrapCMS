<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what tells the buyer and the shop's systems of a return on tables of
 * its own: one return of two gift sets, one of which the buyer kept a mug of
 * and one of which nothing came back, and a scarf that came back whole.
 *
 * Prints @@RESULT@@ and the answers as JSON (tests/returns_kept_told_test.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
require_once(__DIR__ . '/contact_since_none.php');
define('EMAIL_ADDRESS', 'shop@example.test');

class told_db
{
	public static $con = null;
	public static $parts = true;
	public static $events = array();
	public static $reads = 0;
	public static $language = 'en';
}

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function lang($text)
{
	$text = is_array($text) ? $text : array('string' => $text, 'vars' => array());

	if ((told_db::$language === 'tr') && ($text['string'] === 'Kept by the buyer: {var:1}')) {
		$text['string'] = 'Müşteride kalan: {var:1}';
	}

	foreach (array_values($text['vars']) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function pg_tr_data_text($text) { return ((told_db::$language === 'tr') && ($text === 'Mug <blue>')) ? 'Kupa' : $text; }

function db_items($sql)
{
	// Whose address the mail goes to is asked of the user table.
	if (strpos($sql, 'LEFT JOIN user ON') !== false) {
		return array(array('id' => '5', 'billing_email_address' => 'ann@example.test', 'user_id' => '7', 'contact_id' => '0', 'order_date' => '0', 'type' => '', 'contact_email_address' => '', 'account_id' => null, 'account_created' => null));
	}

	told_db::$reads++;

	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, told_db::$con->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function pg_schema_has($table, $column = '') { return told_db::$parts || ($table !== 'order_return_item_parts'); }
function pg_returns_ready() { return true; }
function pg_returns_customer_enabled() { return false; }
function pg_order_charged_ready() { return false; }
function pg_order_in_move($order) { return $order; }
function pg_event_tickets_ready() { return false; }
function pg_person_name($first, $last, $country = '') { return trim($first . ' ' . $last); }
function pg_return_pieces_lines($lines, $except = 0) { return $lines; }
function pg_return_rows_exchanged($returns) { return $returns; }
function pg_return_rows_waived($returns) { return $returns; }
function pg_return_rows_stated($returns) { return $returns; }
function pg_return_without_goods($return) { return false; }
function pg_return_without_money($return, $order) { return false; }
function pg_return_came_back($return) { return false; }
function pg_return_delivery_state($order_id, $ship_to_id, $today = '') { return null; }
function pg_return_shipping_of($return, $window) { return array('payer' => '', 'carrier' => ''); }
function pg_return_shipping_text($payer, $carrier) { return ''; }
function pg_return_refund_order_open($status) { return true; }
function pg_return_refund_due($return) { return ''; }
function pg_return_refund_waits($return) { return false; }
function pg_return_reasons() { return array('faulty' => 'It is faulty'); }
function pg_return_status_label($status) { return $status; }
function pg_return_carrier_label($carrier) { return $carrier; }
function pg_return_can_move($from, $to, $by) { return false; }
function pg_shipment_label_labelled_returns($order_id) { return array(); }
function pg_shipment_label_customer_offered($status, $has) { return false; }
function pg_announce($event, $payload) { told_db::$events[] = array($event, $payload); }


require_once(__DIR__ . '/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

$pieces = array('pg_return_pieces_list', 'pg_return_piece_label', 'pg_return_pieces_told', 'pg_return_line_html');
pg_test_functions_define(array(
	'includes/fn/return_pieces.php' => $pieces,
	'includes/fn/returns.php' => array('pg_return_mail_context', 'pg_return_mail_lines', 'pg_return_refund_mail_body', 'pg_return_present', 'pg_return_customer_view',
		'pg_return_load', 'pg_returns_of_order', 'pg_return_event_payload', 'pg_return_announce'),
));

function pg_return_items_of($ids)
{
	$items = array();

	foreach (db_items("SELECT order_return_items.return_id, order_return_items.order_item_id, order_return_items.quantity, products.short_description AS name
		FROM order_return_items INNER JOIN order_items ON order_items.id = order_return_items.order_item_id INNER JOIN products ON products.id = order_items.product_id
		WHERE return_id IN (" . implode(',', $ids) . ") ORDER BY order_return_items.id") as $row) {
		$items[(int) $row['return_id']][] = $row;
	}

	return $items;
}

told_db::$con = new PDO('sqlite::memory:');
told_db::$con->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
told_db::$con->exec("CREATE TABLE orders (id INT, order_number TEXT, status TEXT, user_id INT, billing_first_name TEXT, billing_last_name TEXT, billing_country TEXT, legal_acceptance TEXT, order_date INT);
	CREATE TABLE products (id INT, name TEXT, short_description TEXT);
	CREATE TABLE order_items (id INT, order_id INT, product_id INT, quantity INT);
	CREATE TABLE order_item_components (id INT, order_item_id INT, product_id INT, product_title TEXT, quantity INT);
	CREATE TABLE order_returns (id INT, order_id INT, ship_to_id INT, status TEXT, reason TEXT, customer_note TEXT DEFAULT '', decision_note TEXT DEFAULT '', carrier TEXT DEFAULT '', carrier_code TEXT DEFAULT '',
		tracking_number TEXT DEFAULT '', source TEXT DEFAULT 'customer', requested_at INT DEFAULT 1757000000, received_at INT DEFAULT 1757100000, refunded_at INT DEFAULT 0);
	CREATE TABLE order_return_items (id INT, return_id INT, order_item_id INT, quantity INT, fit_quantity INT);
	CREATE TABLE order_return_item_parts (id INT, return_item_id INT, product_id INT, quantity INT, kept_quantity INT, fit_quantity INT, kept_amount INT);
	INSERT INTO orders VALUES (5, '1042', 'complete', 7, 'Ann', 'Fox', '', '', 0);
	INSERT INTO products VALUES (1, 'SET', 'Gift set'), (2, 'BOX', 'Tea box'), (3, 'SCARF', 'Scarf'), (21, 'MUG', 'Mug, new name'), (22, 'TEA', 'Tea');
	INSERT INTO order_items VALUES (11, 5, 1, 2), (12, 5, 2, 1), (13, 5, 3, 1);
	INSERT INTO order_item_components VALUES (1, 11, 21, 'Mug <blue>', 1), (2, 11, 22, 'Tea', 1), (3, 12, 22, 'Tea', 2);
	INSERT INTO order_returns (id, order_id, ship_to_id, status, reason) VALUES (1, 5, 9, 'received', 'faulty'), (2, 5, 9, 'requested', 'faulty');
	INSERT INTO order_return_items VALUES (31, 1, 11, 1, 1), (32, 1, 12, 1, 0), (33, 1, 13, 1, 1), (34, 2, 11, 1, NULL);
	INSERT INTO order_return_item_parts VALUES (1, 31, 21, 1, 1, 0, 4000), (2, 31, 22, 1, 0, 1, 0), (3, 32, 22, 2, 2, 0, 3000)");

$mail = function () {
	$context = pg_return_mail_context(1);

	return pg_return_refund_mail_body(array('lines' => pg_return_mail_lines($context['lines'])) + $context + array('amount' => '10.00'));
};
$told = function () {
	return array_map(function ($return) {
		return array_map('pg_return_line_html', $return['lines']);
	}, pg_return_customer_view(5)['returns']);
};

$out = array('mail' => $mail(), 'account' => $told());
told_db::$reads = 0;
pg_return_customer_view(5);
$out['reads'] = told_db::$reads;
$out['kept'] = array_column(pg_return_customer_view(5)['returns'][1]['lines'], 'kept');

told_db::$language = 'tr';
$out['mail_tr'] = $mail();
told_db::$language = 'en';

pg_return_announce('order.return.received', 1);
pg_return_announce('order.return.requested', 2);
$out['events'] = told_db::$events;

// Before the table, and for a site without it.
told_db::$parts = false;
$out['mail_before'] = $mail();

echo '@@RESULT@@' . json_encode($out);
