<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whom the review request e-mail leaves alone (includes/fn/reviews.php): an
 * item its buyer has reviewed or was refunded for, an order with nothing left
 * to ask about or whose goods went off sale, a date called off or still to come, a
 * pre-order that is not out yet, and a renewal of a subscription
 * that was asked. Runs on SQLite in a process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs a script in a shop where user 5 buys coffee (product 1), a mug
 * (product 2) and a shirt (products 3 and 4 of the select group 9).
 *
 * order($id, $products, $user, $type, $contact) places a paid order,
 * review($order, $type, $item, $published) writes a review from it,
 * ask($order) starts its request and says what the e-mail asks about, null
 * for no e-mail; subscription($id, $first, $renewals) ties orders together,
 * refund($order, $product, $units) gives units of a line back,
 * reserved($order, $product, $event, $number) puts a line on an event's date,
 * preordered($order, $product, $day) sells it ahead of the day it comes out.
 *
 * @param string $script fills $out
 * @return mixed pg_test_php_run(), null without SQLite
 */
function review_request_left_out_run($script)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
define('PATH', '/');
define('DB_DATABASE', 'shop');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array(
	'orders (id INTEGER, order_number INTEGER, user_id INTEGER, contact_id INTEGER, type TEXT, status TEXT, billing_email_address TEXT, order_date INTEGER)',
	'order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, quantity INTEGER, saved_for_later INTEGER, calendar_event_id INTEGER DEFAULT 0, recurrence_number INTEGER DEFAULT 0, preorder_date TEXT, shipped_quantity INTEGER DEFAULT 0, show_shipped_quantity INTEGER DEFAULT 0, ship_to_id INTEGER DEFAULT 0)',
	'parcels (ship_to_id INTEGER, shipped_at INTEGER)',
	'coming_dates (event_id INTEGER, number INTEGER)',
	'gone_dates (event_id INTEGER, number INTEGER)',
	'given_back (order_item_id INTEGER, units INTEGER)',
	'products (id INTEGER, name TEXT, short_description TEXT, address_name TEXT, enabled TEXT, selection_type TEXT)',
	'product_groups (id INTEGER, name TEXT, short_description TEXT, address_name TEXT, display_type TEXT, enabled TEXT)',
	'products_groups_xref (product INTEGER, product_group INTEGER)',
	'comments (id INTEGER PRIMARY KEY, item_type TEXT, item_id INTEGER, verified_order_id INTEGER, published TEXT)',
	'user (user_id INTEGER, user_contact INTEGER)',
	'subscriptions (id INTEGER, order_id INTEGER)',
	'subscription_events (id INTEGER PRIMARY KEY, subscription_id INTEGER, kind TEXT, order_id INTEGER)',
	'email_campaigns (id INTEGER PRIMARY KEY, action TEXT, order_id INTEGER, status TEXT, start_time TEXT, last_modified_user_id INTEGER, last_modified_timestamp INTEGER)',
	'email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INTEGER, complete TEXT)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

$pdo->exec("INSERT INTO products VALUES (1, 'C-1', 'Coffee', 'coffee', '1', 'quantity'), (2, 'M-1', 'Mug', 'mug', '1', 'quantity'), (3, 'S-S', 'Small', 'shirt-s', '1', 'quantity'), (4, 'S-L', 'Large', 'shirt-l', '1', 'quantity')");
$pdo->exec("INSERT INTO product_groups VALUES (9, 'S', 'Shirt', 'shirt', 'select', '1')");
$pdo->exec("INSERT INTO products_groups_xref VALUES (3, 9), (4, 9)");
$pdo->exec("INSERT INTO user VALUES (5, 50), (6, 60)");

function e($text) { return str_replace("'", "''", (string) $text); }
function pg_test_query($sql)
{
	global $pdo;
	// What SQLite has no word for: MySQL's locks, its clock and its null-safe comparison.
	$sql = preg_replace("/\b(GET|RELEASE)_LOCK\('[^']*'(, \d+)?\)/", '1', $sql);
	// Nor does it take a table's name before a column it sets.
	$sql = preg_match('/^\s*UPDATE\s+email_campaigns\s/', $sql) ? str_replace('email_campaigns.', '', $sql) : $sql;
	return $pdo->query(str_replace(array('<=>', 'UNIX_TIMESTAMP()', 'NOW()'), array('IS', '0', "'2026-12-25 12:00:00'"), $sql));
}
function db_items($sql) { return pg_test_query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db($sql) { pg_test_query($sql); }
function encode_url_path($path) { return rawurlencode($path); }
function pg_schema_has($table, $column = '') { return $column !== 'product_title'; }
function pg_subscriptions_ready() { return true; }
function pg_email_retry_ready() { return false; }
function pg_returns_ready() { return false; }
function pg_transfer_payment_unknown_sql() { return ''; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_sw_catalog_detail_page_name($id) { return 'product'; }
function pg_auto_campaign_translated() { return false; }
function pg_tr_data_text($text) { return $text; }
// How the units a refund gave back are read has its own tests
// (refunded_units_reviews_test.php).
function pg_order_line_given_back_sql($line = 'l') { return '(SELECT COALESCE(SUM(given_back.units), 0) FROM given_back WHERE given_back.order_item_id = ' . $line . '.id)'; }
// Whether a date still takes place has its own tests (calendar_event_changed.php).
function pg_calendar_event_date_gone_now($event_id, $number) { return (bool) db_value("SELECT 1 FROM gone_dates WHERE (event_id = " . (int) $event_id . ") AND (number = " . (int) $number . ")"); }
// When a date begins has its own tests (customer_order_cancel_event_test.php).
function pg_customer_order_cancel_event($event_id, $number, $now) { return array('begins' => db_value("SELECT 1 FROM coming_dates WHERE (event_id = " . (int) $event_id . ") AND (number = " . (int) $number . ")") ? $now + 3600 : $now - 3600); }
// Which pre-orders are not out yet has its own tests (preorder_address_wait_test.php).
function pg_preorder_address_ready() { return true; }
function pg_preorder_today() { return '2026-12-25'; }
function pg_preorder_line_waits_sql($today) { return "(COALESCE(order_items.preorder_date, '') > '" . $today . "')"; }
function pg_preorder_line_day_sql() { return 'order_items.preorder_date'; }
function pg_shipment_later_parcels($ship_to_id) { return db_items("SELECT shipped_at FROM parcels WHERE ship_to_id = " . (int) $ship_to_id); }
function pg_shipment_later_left($parcel) { return (int) $parcel['shipped_at']; }
// Which refunds count has its own tests (orders_units_refunded_test.php).
function pg_orders_units_refunded($ids)
{
	$out = array();
	foreach (db_items("SELECT order_items.order_id, given_back.order_item_id, SUM(units) AS units FROM given_back INNER JOIN order_items ON order_items.id = given_back.order_item_id GROUP BY given_back.order_item_id") as $row) {
		$out[(int) $row['order_id']][(int) $row['order_item_id']] = array('refunded' => (int) $row['units'], 'returned' => 0, 'recorded' => 0);
	}
	return $out;
}
function pg_page_cache_mark_dirty() {}
function pg_feedback_cancel_record($type, $id) {}
function pg_return_order_fully_refunded($order_id) { return !db_value("SELECT 1 FROM order_items WHERE (order_id = " . (int) $order_id . ") AND (quantity > " . pg_order_line_given_back_sql('order_items') . ")"); }
// Whether the customer was told of the shipment has its own tests (order_state_mails_test.php).
function pg_order_state_review_on_payment($order_id) { if (!empty($GLOBALS['told'])) { pg_review_request_start($order_id); } }
// A flow that waits for a due review ($waits), and what it is told ($told_flows).
define('WORKSPACE_ENABLED', false);
$waits = false;
$told_flows = array();
function pg_flows_enabled() { return true; }
function pg_event_workspace_waiting_rules($event) { global $waits; return $waits ? array($event) : array(); }
function pg_event_workspace_kept($event, $workspace, $rules) { return in_array($event, $rules, true); }
function pg_event_record($event, $payload) { global $told_flows; $told_flows[] = array($event, $payload); }
function pg_event_number($number) { return (string) $number; }
function pg_order_follow_event_fields($id) { return array('follows_kind' => '', 'follows_order_id' => null, 'follows_order_number' => null); }
// The rule of what is bought has its own tests.
function pg_test_bought_sql() { return "(orders.status = 'complete')"; }

$source = (string) file_get_contents($pg_dir . '/includes/fn/reviews.php');
$source = str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_cancel.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_later.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_flow_starts.php');"), '', $source);
eval('?>' . str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_fields.php');", '', (string) file_get_contents($pg_dir . '/includes/fn/order_flow_starts.php')));
eval('?>' . str_replace('function pg_orders_units_refunded(', 'function pg_test_units_refunded_unused(', (string) file_get_contents($pg_dir . '/includes/fn/units_to_send.php')));
$source = preg_replace('/(function pg_review_refresh_order\(\$order_id\)\s*\{)/', '$1 return;', $source, 1);
$source = preg_replace('/(function pg_review_bought_sql\(\)\s*\{)/', '$1 return pg_test_bought_sql();', $source, 1);
eval('?>' . $source);
require_once($pg_dir . '/includes/fn/order_completion.php');

function create_auto_email_campaigns($properties)
{
	global $pdo;
	$fields = $properties['fields']();
	$GLOBALS['asked'] = preg_replace('/: https\S+/', '', $fields[2]['data']);
	$pdo->exec("INSERT INTO email_campaigns (action, order_id, status, start_time) VALUES ('order_review_request', " . (int) $properties['order_id'] . ", 'ready', '2026-12-25 11:00:00')");
	$pdo->exec("INSERT INTO email_recipients (email_campaign_id, complete) VALUES (" . (int) $pdo->lastInsertId() . ", '0')");
}

function order($id, $products, $user = 5, $type = 'online', $contact = 50, $units = 1)
{
	db("INSERT INTO orders VALUES ($id, " . (1000 + $id) . ", $user, $contact, '$type', 'complete', 'a@example.test', $id)");
	foreach ($products as $product) {
		db("INSERT INTO order_items (order_id, product_id, quantity, saved_for_later) VALUES ($id, $product, $units, 0)");
	}
}
function reserved($order, $product, $event, $number)
{
	db("UPDATE order_items SET calendar_event_id = $event, recurrence_number = $number WHERE (order_id = $order) AND (product_id = $product)");
}
function preordered($order, $product, $day)
{
	db("UPDATE order_items SET preorder_date = '$day' WHERE (order_id = $order) AND (product_id = $product)");
}
function refund($order, $product, $units = 1)
{
	db("INSERT INTO given_back SELECT id, $units FROM order_items WHERE (order_id = $order) AND (product_id = $product)");
}
function sent($order, $product, $units)
{
	db("UPDATE order_items SET shipped_quantity = $units, show_shipped_quantity = 1 WHERE (order_id = $order) AND (product_id = $product)");
}
function given_back($order, $product, $units = 1)
{
	$GLOBALS['asked'] = null;
	refund($order, $product, $units);
	pg_review_order_refunded($order);
	return $GLOBALS['asked'];
}
function review($order, $type, $item, $published = '1')
{
	db("INSERT INTO comments (item_type, item_id, verified_order_id, published) VALUES ('$type', $item, $order, '$published')");
}
function subscription($id, $first, $renewals)
{
	db("INSERT INTO subscriptions VALUES ($id, $first)");
	foreach ($renewals as $renewal) {
		db("INSERT INTO subscription_events (subscription_id, kind, order_id) VALUES ($id, 'renewed', $renewal)");
	}
}
function ask($order)
{
	$GLOBALS['asked'] = null;
	pg_review_request_start($order);
	return $GLOBALS['asked'];
}
function status($order) { return db_value("SELECT status FROM email_campaigns WHERE order_id = $order"); }
function send_pass($number = 25)
{
	if (function_exists('pg_review_requests_close_reviewed')) {
		pg_review_requests_close_reviewed($number);
	}
}

$out = array();
PHP
	. "\n" . $script . "\necho json_encode(\$out);");
}

function review_request_left_out_assert($expected, $script, $message)
{
	$run = review_request_left_out_run($script);

	if ($run === null) {
		pg_assert_true(true, 'SQLite or a second PHP is not available here');
		return;
	}

	pg_assert_same($expected, $run, $message);
}

function test_review_request_left_out_reviewed_items()
{
	review_request_left_out_assert(array("Coffee\nMug", 'Mug', null, "Coffee\nMug"), <<<'PHP'
order(1, array(1, 2));
$out[] = ask(1);
review(1, 'product', 1);
order(2, array(1, 2));
$out[] = ask(2);
review(2, 'product', 2);
order(3, array(2, 1));
$out[] = ask(3);
order(4, array(1, 2), 6, 'online', 60);
$out[] = ask(4);
PHP
	, 'one of two reviewed, both reviewed, another customer');
}

// One awaiting approval was written; one deleted is asked about again.
function test_review_request_left_out_held_and_deleted_reviews()
{
	review_request_left_out_assert(array(null, 'Coffee'), <<<'PHP'
order(1, array(1));
review(1, 'product', 1, '0');
order(2, array(1));
$out[] = ask(2);
db("DELETE FROM comments");
$out[] = ask(2);
PHP
	, 'held, then deleted');
}

function test_review_request_left_out_variants_share_the_group()
{
	review_request_left_out_assert(array(null), <<<'PHP'
order(1, array(3));
review(1, 'product_group', 9);
order(2, array(4));
$out[] = ask(2);
PHP
	, 'the small shirt reviewed, the large one bought');
}

function test_review_request_left_out_renewals()
{
	review_request_left_out_assert(array(null, 'Coffee', null, 'Coffee', 'Coffee'), <<<'PHP'
// Reviewed after the first box.
order(1, array(1));
subscription(1, 1, array(2));
review(1, 'product', 1);
order(2, array(1));
$out[] = ask(2);
db("DELETE FROM comments");

// Nobody asked with the first box: the first renewal does, the next does not.
order(11, array(1), 6, 'online', 60);
order(12, array(1), 6, 'online', 60);
order(13, array(1), 6, 'online', 60);
subscription(2, 11, array(12, 13));
$out[] = ask(12);
$out[] = ask(13);

// A cancelled request asked nobody.
db("UPDATE email_campaigns SET status = 'cancelled' WHERE order_id = 12");
$out[] = ask(13);

// The same coffee ordered again by hand is no renewal.
order(14, array(1), 6, 'online', 60);
$out[] = ask(14);
PHP
	, 'renewals');
}

// A guest has no account to review with; a counter sale's cashier is not its
// buyer.
function test_review_request_left_out_guest_and_counter_sale()
{
	review_request_left_out_assert(array(null, 'Coffee', null), <<<'PHP'
order(1, array(1), 0, 'online', 0);
$out[] = ask(1);
order(2, array(1), 6, 'online', 60);
review(2, 'product', 1);
order(3, array(1), 6, 'local', 50);
$out[] = ask(3);
review(3, 'product', 1);
order(4, array(1), 6, 'local', 50);
$out[] = ask(4);
PHP
	, 'guest, counter sale, its buyer again');
}

// A review written while the e-mail waits.
function test_review_request_left_out_at_sending()
{
	review_request_left_out_assert(array('ready', 'cancelled', 'ready', 'ready', 'cancelled'), <<<'PHP'
order(1, array(1));
order(2, array(1, 2), 6, 'online', 60);
ask(1);
ask(2);
send_pass();
$out[] = status(1);
review(1, 'product', 1);
review(2, 'product', 1);
send_pass();
$out[] = status(1);
$out[] = status(2);

// Items that are gone decide nothing.
db("DELETE FROM products");
db("UPDATE email_campaigns SET status = 'ready'");
send_pass();
$out[] = status(1);

// The pass looks past what it closed until one run's e-mails are left.
db("INSERT INTO products VALUES (1, 'C-1', 'Coffee', 'coffee', '1', 'quantity')");
send_pass(1);
$out[] = status(2);
PHP
	, 'cancelled only once nothing is left');
}

// Goods shipped in the last week of the season: their review request comes
// due after they went off sale, when their page takes no review.
function test_review_request_left_out_off_sale_at_sending()
{
	review_request_left_out_assert(array('ready', 'cancelled', 'ready'), <<<'PHP'
order(1, array(1));
order(2, array(2, 1), 6, 'online', 60);
ask(1);
ask(2);
db("UPDATE products SET enabled = '0' WHERE id = 2");
send_pass();
$out[] = status(1);
db("UPDATE products SET enabled = '0' WHERE id = 1");
db("UPDATE products SET enabled = '1' WHERE id = 2");
send_pass();
$out[] = status(1);
$out[] = status(2);
PHP
	, 'nothing left on sale');
}

// A place on a date that was called off: nobody was there to say how it was,
// before the request starts or while it waits.
function test_review_request_left_out_date_called_off()
{
	review_request_left_out_assert(array('Mug', null, "Coffee\nMug", 'ready', 'cancelled', 'ready'), <<<'PHP'
db("INSERT INTO gone_dates VALUES (7, 3)");
order(1, array(1, 2));
reserved(1, 1, 7, 3);
$out[] = ask(1);
order(2, array(1), 6, 'online', 60);
reserved(2, 1, 7, 3);
$out[] = ask(2);
order(3, array(1, 2));
reserved(3, 1, 7, 4);
$out[] = ask(3);

order(4, array(1), 6, 'online', 60);
reserved(4, 1, 7, 4);
ask(4);
send_pass();
$out[] = status(4);
db("INSERT INTO gone_dates VALUES (7, 4)");
send_pass();
$out[] = status(4);
$out[] = status(3);
PHP
	, 'the trip that never sailed');
}

// What the customer has not had yet: a visit on a day to come, and goods sold
// ahead of the day they come out, beside bottles that were sent already.
function test_review_request_left_out_still_to_come()
{
	review_request_left_out_assert(array('Mug', null, null, "Coffee\nMug", 'Coffee', 'ready', 'cancelled'), <<<'PHP'
db("INSERT INTO coming_dates VALUES (7, 5)");
order(1, array(1, 2));
reserved(1, 1, 7, 5);
$out[] = ask(1);
order(2, array(1), 6, 'online', 60);
reserved(2, 1, 7, 5);
$out[] = ask(2);

order(3, array(1, 2));
preordered(3, 1, '2027-04-27');
$out[] = ask(3);
order(4, array(1, 2));
preordered(4, 1, '2026-12-01');
$out[] = ask(4);
// Sent ahead of its day all the same.
order(5, array(1), 6, 'online', 60);
preordered(5, 1, '2027-04-27');
db("UPDATE order_items SET shipped_quantity = 1 WHERE order_id = 5");
$out[] = ask(5);

// The visit was moved to a later day while the e-mail waited.
order(6, array(1), 6, 'online', 60);
reserved(6, 1, 7, 4);
ask(6);
send_pass();
$out[] = status(6);
reserved(6, 1, 7, 5);
send_pass();
$out[] = status(6);
PHP
	, 'a visit and a pre-order still to come');
}

// The mug is sent first, the coffee comes out months later: the request goes
// out once, so it waits for the coffee.
function test_review_request_left_out_preorder_holds_it()
{
	review_request_left_out_assert(array(null, '', null, "Coffee\nMug", null, "Coffee\nMug", null, "Coffee\nMug", 'Coffee'), <<<'PHP'
order(1, array(1, 2), 5, 'online', 50, 3);
preordered(1, 1, '2027-04-27');
sent(1, 1, 0);
sent(1, 2, 3);
$out[] = ask(1);
$out[] = status(1);
// A part of the line, then the rest.
sent(1, 1, 1);
$out[] = ask(1);
sent(1, 1, 3);
$out[] = ask(1);
$out[] = ask(1);

// The day passed, or was moved to an earlier one; moved to a later one.
order(2, array(1, 2));
preordered(2, 1, '2026-12-24');
$out[] = ask(2);
order(3, array(1, 2));
preordered(3, 1, '2027-06-01');
$out[] = ask(3);
preordered(3, 1, '2026-12-25');
$out[] = ask(3);

// A place on a date, sold ahead, holds nothing.
order(4, array(1, 2));
preordered(4, 2, '2027-04-27');
reserved(4, 2, 7, 4);
$out[] = ask(4);
PHP
	, 'the shipment that brings the pre-order starts it');
}

// The coffee is refunded before it is sent: no shipment is left to ask.
function test_review_request_left_out_preorder_given_back()
{
	review_request_left_out_assert(array('Mug', null, null, null, "Coffee\nMug", null, null, 'Mug', null, null), <<<'PHP'
$told = true;
order(1, array(1, 2));
preordered(1, 1, '2027-04-27');
sent(1, 2, 1);
$out[] = given_back(1, 1);

// The whole order goes back.
order(2, array(1, 2));
preordered(2, 1, '2027-04-27');
refund(2, 2);
$out[] = given_back(2, 1);

// One of three sent, the rest refunded in two steps; one that had been sent
// goes back while the rest still waits.
order(3, array(1, 2), 5, 'online', 50, 3);
preordered(3, 1, '2027-04-27');
sent(3, 1, 1);
sent(3, 2, 3);
$out[] = ask(3);
$out[] = given_back(3, 1);
$out[] = given_back(3, 1);

// Another pre-ordered line is still to come, out by now or not.
order(4, array(1, 2, 3));
preordered(4, 1, '2027-04-27');
preordered(4, 3, '2026-12-01');
sent(4, 2, 1);
$out[] = given_back(4, 1);

// No pre-order went back.
order(5, array(1, 2));
sent(5, 1, 1);
$out[] = given_back(5, 1);

// Refunded before the first shipment, which then starts it.
$told = false;
order(6, array(1, 2));
preordered(6, 1, '2027-04-27');
$first = given_back(6, 1);
$out[] = ask(6);
$out[] = $first;

// The customer was not told of the shipment.
order(7, array(1, 2));
preordered(7, 1, '2027-04-27');
sent(7, 2, 1);
$out[] = given_back(7, 1);
PHP
	, 'the refund of the last waiting units starts it');
}

// A parcel months after the first is a repaired piece, unless a pre-order's
// day lies between them.
function test_review_request_left_out_preorder_parcel_after_months()
{
	review_request_left_out_assert(array(true, false, false, false), <<<'PHP'
db("INSERT INTO parcels VALUES (1, " . strtotime('2026-09-01 12:00:00') . "), (1, " . strtotime('2026-12-24 12:00:00') . "), (2, " . strtotime('2026-12-21 12:00:00') . "), (3, " . strtotime('2026-09-01 12:00:00') . ")");
foreach (array(1, 2, 3, 4) as $id) {
	order($id, array(1, 2));
	db("UPDATE order_items SET ship_to_id = $id WHERE order_id = $id");
	if ($id !== 3) {
		preordered($id, 1, '2026-12-20');
	}
	$out[] = pg_review_preorder_after_parcel($id);
}
PHP
	, 'before the day, after it, no pre-order, no parcel');
}

// Refunded before the shipment that starts the request.
function test_review_request_left_out_refunded_items()
{
	review_request_left_out_assert(array(null, 'Mug', "Coffee\nMug", 'Mug', 'Shirt', null), <<<'PHP'
order(1, array(1, 2));
refund(1, 1);
refund(1, 2);
$out[] = ask(1);
order(2, array(1, 2));
refund(2, 1);
$out[] = ask(2);

// One unit of two stands; the other goes back too.
order(3, array(1, 2), 5, 'online', 50, 2);
refund(3, 1);
$out[] = ask(3);
order(4, array(1, 2), 5, 'online', 50, 2);
refund(4, 1);
refund(4, 1);
$out[] = ask(4);

// The small shirt went back, the large one of the same page did not.
order(5, array(3, 4));
refund(5, 3);
$out[] = ask(5);
order(6, array(3, 4));
refund(6, 3);
refund(6, 4);
$out[] = ask(6);
PHP
	, 'whole order, one item, one unit, both units, one variant, both variants');
}

// Refunded while the e-mail waits: what stands is reviewed, or nothing stands.
function test_review_request_left_out_refunded_at_sending()
{
	review_request_left_out_assert(array('ready', 'cancelled', 'cancelled'), <<<'PHP'
order(1, array(1, 2));
order(2, array(1), 6, 'online', 60);
ask(1);
ask(2);
refund(1, 1);
refund(2, 1);
send_pass();
$out[] = status(1);
$out[] = status(2);
review(1, 'product', 2);
send_pass();
$out[] = status(1);
PHP
	, 'closed once nothing that stands is left to ask about');
}

function test_review_request_left_out_places()
{
	pg_assert_contains('pg_review_request_targets_left(', pg_test_function_source('pg_campaign_present_action_data'), 'the waiting e-mail lists what is left');

	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$close = strpos($job, 'pg_review_requests_close_reviewed(');
	pg_assert_true(($close !== false) && ($close < strpos($job, 'pg_campaign_present_refresh_due(')), 'the job closes before it writes the text');

	$send = (string) file_get_contents(PG_FUNCTIONS_DIR . '/send_email_campaign.php');
	$close = strpos($send, 'pg_review_request_close_reviewed(');
	pg_assert_true(($close !== false) && ($close < strpos($send, 'get next 10 e-mail recipients')), 'the panel closes before it sends');
	pg_assert_true(strpos($send, 'access denied to send e-mail campaign') < $close, 'after the right was asked');
}

// A flow that waits hears of each order the e-mail asks about, once an
// order, and nothing of the orders the e-mail leaves alone.
function test_review_request_left_out_tells_the_waiting_flows()
{
	$start = function ($id, $key) {
		return array('order.review_due', array('_key' => (string) $key, 'id' => $id, 'order_number' => (string) (1000 + $id), 'follows_kind' => '', 'follows_order_id' => null, 'follows_order_number' => null));
	};

	review_request_left_out_assert(array('Coffee', array(), 'Coffee', null, null, array($start(2, 2))), <<<'PHP'
order(1, array(1));
$out[] = ask(1);
$out[] = $told_flows;
$waits = true;
order(2, array(1));
$out[] = ask(2);
// The order's second parcel.
$out[] = ask(2);
order(3, array(1));
review(3, 'product', 1);
$out[] = ask(3);
$out[] = $told_flows;
PHP
	, 'no flow waiting, a shipment, its second parcel, everything reviewed');

	review_request_left_out_assert(array($start(1, 1), $start(2, 1), $start(3, 1), $start(4, 4)), <<<'PHP'
$waits = true;
subscription(7, 1, array(2, 3));

foreach (array(1, 2, 3, 4) as $id) {
	order($id, array(1));
	pg_review_request_start($id, true);
}

$out = $told_flows;
PHP
	, 'a renewal goes under the order its subscription began with');
}

// A shop without the profile: the flows are asked and no campaign is made.
function test_review_request_left_out_asks_flows_alone()
{
	review_request_left_out_assert(array(true, null, 0, 1, false), <<<'PHP'
$waits = true;
order(1, array(1));
$asked = null;
$out[] = pg_review_request_start(1, true);
$out[] = $asked;
$out[] = (int) db_value("SELECT COUNT(*) FROM email_campaigns");
$out[] = count($told_flows);
order(2, array(1), 0);
$out[] = pg_review_request_start(2, true);
PHP
	, 'an order, and one placed without an account');
}
