<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a parcel nobody collected (includes/fn/shipment_returned.php):
 * what the order screens, the e-mails, the label of a second attempt, the
 * review request and the return say once the carrier has brought it back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_view.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_list.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/returns.php';

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php';
}

// One address's parcels: the first was sent on the 1st and back on the 8th.
// One travelled beside it, one was sent again on the 10th.
function parcel_not_collected_rows()
{
	$row = function ($id, $source, $status, $status_at, $shipped_at, $delivered_at) {
		return array('id' => $id, 'number' => 'A' . $id, 'source' => $source, 'status' => $status, 'status_at' => strtotime($status_at),
			'shipped_at' => strtotime($shipped_at), 'created_at' => strtotime($shipped_at), 'delivered_at' => ($delivered_at === '') ? 0 : strtotime($delivered_at));
	};

	return array(
		'first'  => $row(1, 'carrier', 'returned', '2026-06-08 15:00:00', '2026-06-01 12:00:00', ''),
		'beside' => $row(2, 'panel', 'delivered', '2026-06-04 12:00:00', '2026-06-01 12:00:00', '2026-06-04 12:00:00'),
		'again'  => $row(3, 'panel', 'delivered', '2026-06-12 12:00:00', '2026-06-10 12:00:00', '2026-06-12 12:00:00'),
	);
}

// Runs $code in a PHP of its own over the parcels on an SQLite copy of the
// tables (address 7 of order 3) and returns the JSON it prints. Null when
// that cannot be run here.
function parcel_not_collected_child($rows, $code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')
		|| !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgnotcol');

	if ($file === false) {
		return null;
	}

	$script = <<<'CHILD'
date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT DEFAULT 3, ship_to_id INT DEFAULT 7, number TEXT, carrier TEXT DEFAULT 'ups', tracking_url TEXT DEFAULT '', status TEXT, status_at INT, shipped_at INT, delivered_at INT, created_at INT, source TEXT, format_warning INT DEFAULT 0)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT)");
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, shipped_quantity INT)");
$pdo->exec("INSERT INTO order_items VALUES (1, 3, 7, 0)");
$pdo->exec("CREATE TABLE shipment_labels (id INTEGER PRIMARY KEY, ship_to_id INT, number TEXT)");
$pdo->exec("INSERT INTO shipment_labels VALUES (1, 7, 'A1'), (2, 7, 'A2'), (3, 7, 'A3')");
$pdo->exec("CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, order_id INT, action TEXT, status TEXT, last_modified_user_id INT DEFAULT 0, last_modified_timestamp INT DEFAULT 0)");
$pdo->exec("INSERT INTO email_campaigns (id, order_id, action, status) VALUES (1, 3, 'order_review_request', 'ready'), (2, 3, 'order_shipped', 'ready')");
foreach ($rows as $row) {
	$pdo->prepare('INSERT INTO shipping_tracking_numbers (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}
function pg_schema_has($table, $column = '') { return true; }
function pg_shipping_default_carrier() { return ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) { $GLOBALS['pdo']->exec($sql); }
function db_items($sql) { return (strpos($sql, 'ship_tos') !== false) ? array() : $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : array(); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
CHILD;

	file_put_contents($file, "<?php\nerror_reporting(E_ALL & ~E_DEPRECATED);\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$rows = " . var_export(array_values($rows), true) . ";\n" . $script . "\n" . $code);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	@unlink($file);
	$text = implode("\n", $output);
	$answer = json_decode($text, true);

	return ($answer === null) ? array('error: ' . $text) : $answer;
}

function test_parcel_not_collected_which_parcel_is_spoken_of()
{
	$rows = parcel_not_collected_rows();

	pg_assert_same(array(3), array_column(pg_shipment_without_returned(array($rows['first'], $rows['again'])), 'id'));
	pg_assert_same(array(1), array_column(pg_shipment_without_returned(array($rows['first'])), 'id'), 'all came back: a person can still say the carrier was wrong');
	pg_assert_true(pg_shipment_made_good($rows['first'], $rows), 'the one sent after it came back arrived');
	pg_assert_false(pg_shipment_made_good($rows['first'], array($rows['first'], $rows['beside'])), 'the half that travelled beside it arrived');
	pg_assert_false(pg_shipment_made_good($rows['first'], array($rows['first'], array('status' => 'in_transit') + $rows['again'])), 'still on its way');
	pg_assert_false(pg_shipment_made_good(array('status_at' => 0) + $rows['first'], $rows), 'nobody knows when it came back');
}

// A delivery date typed for the address is the second parcel's: the first
// stays returned, for the order screen, the desk and the carrier's scorecard.
function test_parcel_not_collected_stays_returned_when_the_next_one_arrives()
{
	$rows = parcel_not_collected_rows();
	$code = <<<'CHILD'
$calls = array();
function pg_shipment_rows_ready() { return true; }
function pg_shipment_delivered($ship_to_id, $time, $opts = array()) { $GLOBALS['calls'][] = array($ship_to_id, (int) ($opts['parcel'] ?? 0), !empty($opts['notify'])); return true; }
require PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php';
$told = pg_shipment_delivered_address(7, 100, array('notify' => true));
echo json_encode(array($told, $calls));
CHILD;
	$waiting = array('status' => 'created', 'delivered_at' => 0) + $rows['again'];
	$result = parcel_not_collected_child(array($rows['first'], $waiting), $code);

	if ($result !== null) {
		pg_assert_same(array(true, array(array(7, 3, true))), $result, 'the second parcel alone');
		pg_assert_same(array(true, array(array(7, 0, true))), parcel_not_collected_child(array($rows['first']), $code), 'only the returned one: staff know better than the carrier');
		pg_assert_same(array(false, array()), parcel_not_collected_child(array($rows['first'], $rows['beside']), $code), 'the other half has arrived already');
	}

	foreach (array('update_order.php', 'includes/api/outbound/orders.php') as $caller) {
		pg_assert_contains('pg_shipment_delivered_address(', file_get_contents(PG_FUNCTIONS_DIR . '/' . $caller), $caller);
	}
}

function test_parcel_not_collected_corrected_days_are_the_next_parcels()
{
	$rows = parcel_not_collected_rows();
	$pair = array($rows['first'], $rows['again']);
	$now = strtotime('2026-06-20 09:00:00');

	pg_assert_same(array(3 => strtotime('2026-06-11 12:00:00')), pg_shipment_correction_delivery($pair, '2026-06-12', '2026-06-11', $now), 'a corrected delivery day');
	pg_assert_same(array(), pg_shipment_correction_shipped(array($rows['first'], array('created_at' => 5) + $rows['again']), '2026-06-01'), 'the first parcel keeps the day it left');
	pg_assert_same(array(3), pg_shipment_correction_shipped($pair, '2026-06-05'), 'the only parcel left takes a day nobody stated');
}

// The first thing heard of a labelled parcel is that it came back.
function test_parcel_not_collected_return_is_not_the_day_it_left()
{
	pg_assert_false(strpos(pg_shipment_status_set_sql('returned', 1000), 'shipped_at') !== false);
	pg_assert_contains('shipped_at', pg_shipment_status_set_sql('in_transit', 1000));
	pg_assert_contains('shipped_at', pg_shipment_status_set_sql('exception', 1000));
}

function test_parcel_not_collected_timeline()
{
	$rows = parcel_not_collected_rows();
	$address = array('ship_date' => '2026-06-01', 'delivery_date' => '2026-06-04', 'shipped_quantity' => 0, 'lines' => array(), 'name' => 'Ann Lee');
	$steps = function ($parcels, $over = array()) use ($address) {
		return pg_shipment_timeline_steps(array(array('parcels' => $parcels) + $over + $address));
	};
	$waiting = array('status' => 'in_transit', 'delivered_at' => 0) + $rows['again'];

	$delivered = $steps(array($rows['first'], $rows['again']))['delivered'];
	pg_assert_same($rows['again']['delivered_at'], $delivered['ts']);
	pg_assert_same('', pg_shipment_delivered_note($delivered), 'all the buyer waits for is there');

	$delivered = $steps(array($rows['first'], $rows['beside']))['delivered'];
	pg_assert_same(array(1, 2), array($delivered['arrived'], $delivered['parcels']), 'half of it came back');

	pg_assert_same(0, $steps(array($rows['first'], $waiting))['delivered']['ts'], 'the estimate was about the first parcel');
	pg_assert_same(strtotime('2026-06-14'), $steps(array($rows['first'], $waiting), array('delivery_date' => '2026-06-14'))['delivered']['ts'], 'a day staff gave the second one');
	pg_assert_same(strtotime('2026-06-04'), $steps(array($waiting))['delivered']['ts'], 'nothing came back: a late parcel keeps its estimate');
}

// The pill and the quick filters agree: Delivered once the second parcel is
// there, Shipped while half of the order is back at the shop.
function test_parcel_not_collected_pill_and_filter()
{
	$rows = parcel_not_collected_rows();
	$orders = array(
		1 => array(array('first', 'again'), 'delivered', 1),
		2 => array(array('first', 'beside'), 'shipped', 2),
		3 => array(array('first'), 'returned', 2),
		4 => array(array('again'), 'delivered', 1),
	);
	$db = (class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true)) ? new PDO('sqlite::memory:') : null;

	if ($db) {
		$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$db->exec('CREATE TABLE orders (id INT)');
		$db->exec('CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
		$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, status_at INT, shipped_at INT, delivered_at INT)');
	}

	foreach ($orders as $id => $order) {
		$ship_to_id = $id * 10;
		$lines = array(array('id' => $id, 'order_id' => $id, 'ship_to_id' => $ship_to_id, 'quantity' => 1, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0));
		$parcels = array();

		foreach ($order[0] as $name) {
			$parcels[] = array('ship_to_id' => $ship_to_id) + $rows[$name];
		}

		pg_assert_same($order[1], pg_order_view_address_shipping(pg_order_list_addresses($lines, $parcels)[$id][$ship_to_id]), 'order ' . $id);

		if (!$db) {
			continue;
		}

		$db->exec('INSERT INTO orders VALUES (' . $id . ')');
		$db->exec('INSERT INTO order_items VALUES (' . $id . ', ' . $id . ', ' . $ship_to_id . ', 1, 0, 0)');

		foreach ($parcels as $parcel) {
			$db->prepare('INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, source, status, status_at, shipped_at, delivered_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
				->execute(array($id, $ship_to_id, $parcel['number'], $parcel['source'], $parcel['status'], $parcel['status_at'], $parcel['shipped_at'], $parcel['delivered_at']));
		}

		$state = $db->query('SELECT ' . pg_order_list_quick_sql('state', '2026-06-20', true, true, false, false, false, false, false) . ' FROM orders WHERE id = ' . $id)->fetchColumn();
		pg_assert_same($order[2], intval($state), 'the SQL of order ' . $id);
	}
}

// The e-mail and the text message of the second parcel name it and link to
// it, not to the one that went back.
function test_parcel_not_collected_mail_names_the_parcel_on_its_way()
{
	foreach (array('shipping.php', 'sms_messages.php') as $file) {
		pg_assert_contains('foreach (pg_shipment_without_returned(pg_shipment_rows($ship_to_id)) as $row)', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}

// The label of the parcel that came back leaves the address free for another;
// its number is not offered as one to mark shipped.
function test_parcel_not_collected_label_and_mark()
{
	$rows = parcel_not_collected_rows();
	$labels = parcel_not_collected_child($rows, <<<'CHILD'
require PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php';
echo json_encode(array_map('intval', db_values('SELECT id FROM shipment_labels WHERE NOT ' . pg_shipment_label_returned_sql() . ' ORDER BY id')));
CHILD
	);

	if ($labels === null) {
		return;
	}

	pg_assert_same(array(2, 3), $labels);

	// Paid at the door: the first label of the order was to collect. Labels
	// made before an address's own are asked about, or all without one.
	$first = parcel_not_collected_child($rows, pg_test_function_source('pg_shipment_label_own_first_sql') . <<<'CHILD'

$pdo->exec("ALTER TABLE shipment_labels ADD COLUMN state TEXT DEFAULT 'active'");
$pdo->exec("ALTER TABLE shipment_labels ADD COLUMN is_return INT DEFAULT 0");
$pdo->exec("INSERT INTO shipment_labels (id, ship_to_id, number) VALUES (9, 8, 'B1')");
echo json_encode(array_map(function ($id) { return db_value(pg_shipment_label_own_first_sql($id)); }, array(7, 8, 10)));
CHILD
	);
	pg_assert_same(array(1, 9, 0), array_map('intval', $first));

	$mark = "require PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';\nrequire PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php';\necho json_encode(array(pg_order_ship_mark_has_told(3, 7)));";
	$label = array('source' => 'carrier', 'status' => 'created', 'delivered_at' => 0) + $rows['again'];
	pg_assert_same(array(true), parcel_not_collected_child(array($rows['first']), $mark), 'nothing to mark');
	pg_assert_same(array(false), parcel_not_collected_child(array($rows['first'], $label), $mark), 'the second label has still to be told');
}

// What the buyer never had is not asked about; the next parcel asks again.
function test_parcel_not_collected_review_request_lets_go()
{
	$rows = parcel_not_collected_rows();
	$code = <<<'CHILD'
require PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php';
pg_shipment_returned_reported(3);
echo json_encode(array_map(function ($row) { return array(intval($row['order_id']), $row['status']); }, db_items('SELECT order_id, status FROM email_campaigns ORDER BY id')));
CHILD;
	$kept = array(array(3, 'ready'), array(3, 'ready'));
	$result = parcel_not_collected_child(array($rows['first']), $code);

	if ($result !== null) {
		pg_assert_same(array(array(0, 'cancelled'), array(3, 'ready')), $result);
		pg_assert_same($kept, parcel_not_collected_child(array($rows['first'], $rows['beside']), $code), 'half of the order is with the buyer');
		pg_assert_same($kept, parcel_not_collected_child(array($rows['first']), "\$pdo->exec('INSERT INTO order_items VALUES (2, 3, 8, 1)');\n" . $code), 'another address was sent without a number');
	}

	pg_assert_contains('pg_shipment_returned_reported(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipment_tracking.php'));
}

// A return approved for goods the buyer never had asks nobody to send them.
function test_parcel_not_collected_return_asks_for_nothing()
{
	$text = lang('The carrier is bringing the parcel back to us, so there is nothing for you to send.');
	$return = array('carrier' => 'UPS', 'carrier_code' => 'C-123', 'send_to' => 'Main Street 1', 'shipping' => 'The shop pays.');

	pg_assert_same(array('text' => $text, 'code' => ''), pg_return_how(array('came_back' => true) + $return));
	pg_assert_same('C-123', pg_return_how($return)['code']);

	$mail = array('status' => 'approved', 'order_number' => '5', 'lines' => array(), 'decision_note' => '', 'can_mark_sent' => true) + $return;
	$sent = h(lang('Once the parcel is on its way, you can tell us so on your order page.'));
	$body = pg_return_decision_mail_body(array('came_back' => true) + $mail);

	pg_assert_contains(h($text), $body);
	pg_assert_false(strpos($body, 'C-123') !== false, 'no return code');
	pg_assert_false(strpos($body, $sent) !== false);
	pg_assert_contains($sent, pg_return_decision_mail_body($mail));
}
