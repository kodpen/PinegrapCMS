<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs steps of an order's delivery in a PHP of its own over SQLite copies of
 * the tables: the functions under test are the product's, what they tell
 * (events, e-mails, messages) is written down instead of sent. Started by
 * tests/delivery_told_test.php with a JSON file: orders, addresses, lines,
 * parcels, refunds and steps. The product's clock stands at the input's "now".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if ((PHP_SAPI !== 'cli') || empty($argv[1]) || empty($argv[2])) {
	exit(1);
}

error_reporting(-1);
ini_set('display_errors', 'stderr');
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_PICK_WAITING_DAYS', 90);
define('PG_PACK_SHORT', 2);
define('PG_PACK_PACKED', 1);

require __DIR__ . '/sqlite.php';

$input = json_decode((string) file_get_contents($argv[2]), true);
$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => 'strtotime'));
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT DEFAULT '1003', type TEXT DEFAULT '', status TEXT DEFAULT 'complete', order_date INT DEFAULT 0, total INT DEFAULT 1000, refunded_amount INT DEFAULT 0, refund_status TEXT DEFAULT '', paid_at INT DEFAULT 1, payment_method TEXT DEFAULT '', transaction_id TEXT DEFAULT '', contact_id INT DEFAULT 5, billing_email_address TEXT DEFAULT 'buyer@example.test', last_modified_timestamp INT DEFAULT 0)");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, ship_to_name TEXT DEFAULT '', salutation TEXT DEFAULT '', company TEXT DEFAULT '', country TEXT DEFAULT '', first_name TEXT DEFAULT '', last_name TEXT DEFAULT '', ship_date TEXT DEFAULT '0000-00-00', delivery_date TEXT DEFAULT '0000-00-00', shipping_method_id INT DEFAULT 0, shipping_method_code TEXT DEFAULT '', complete INT DEFAULT 0" . (empty($input['before_upgrade']) ? ', delivered_told_at INT NOT NULL DEFAULT 0' : '') . ")");
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT DEFAULT 4, product_name TEXT DEFAULT '', stock_taken INT, quantity INT, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0)");
$pdo->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, carrier TEXT DEFAULT '', tracking_url TEXT DEFAULT '', status TEXT DEFAULT 'in_transit', status_at INT DEFAULT 0, shipped_at INT DEFAULT 0, delivered_at INT DEFAULT 0, created_at INT DEFAULT 0, source TEXT DEFAULT 'panel', format_warning INT DEFAULT 0)");
$pdo->exec("CREATE TABLE products (id INT, inventory INT)");
$pdo->exec('INSERT INTO products VALUES (4, 1)');
$pdo->exec("CREATE TABLE shipping_methods (id INTEGER PRIMARY KEY, name TEXT, code TEXT, carrier TEXT)");
$pdo->exec("CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, amount_cents INT, notes TEXT, created_at TEXT DEFAULT '2026-12-10 10:00:00')");

$told = array();
$affected = 0;
$rival = null;

function delivery_told_run_insert($table, $row)
{
	$quoted = array_map(function ($value) { return $GLOBALS['pdo']->quote((string) $value); }, $row);
	$GLOBALS['pdo']->exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', $quoted) . ')');
}

class db { public static $con = null; }

function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : array(); }
function db_value($sql) { if ($sql === 'SELECT ROW_COUNT()') { return $GLOBALS['affected']; } $row = db_item($sql); return $row ? reset($row) : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function e($value) { return str_replace("'", "''", (string) $value); }

function db($sql)
{
	// A second request that comes in between the reading and the write.
	if (($GLOBALS['rival'] !== null) && (strpos($sql, 'UPDATE ship_tos SET delivered_told_at') === 0)) {
		$rival = $GLOBALS['rival'];
		$GLOBALS['rival'] = null;
		delivery_told_run_step($rival);
	}

	// MySQL's UPDATE with a join, as SQLite writes it.
	$sql = preg_replace('/^UPDATE ship_tos\s+INNER JOIN (\(.*\) AS parcels) ON (\S+ = \S+)\s+SET ship_tos\.(.*?)\s+WHERE/s', 'UPDATE ship_tos SET $3 FROM $1 WHERE $2 AND', $sql);
	$sql = str_replace('IF(shipped_at > 0,', 'IIF(shipped_at > 0,', $sql);

	$GLOBALS['affected'] = $GLOBALS['pdo']->exec($sql);

	return true;
}

function delivery_told_run_affected() { return $GLOBALS['affected']; }

function pg_shop_off_delivery_changed() {}
function pg_order_touch_sql() { return 'last_modified_timestamp = last_modified_timestamp + 1'; }
function pg_schema_has($table, $column = '')
{
	return !in_array($table, array('order_returns', 'order_packs', 'order_item_components'), true) && !(($column === 'delivered_told_at') && !empty($GLOBALS['input']['before_upgrade']));
}

function lang($text) { return is_array($text) ? str_replace('{var:1}', (string) $text['vars'][0], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function log_activity($text) {}
function pg_order_item_active_sql() { return ''; }
function pg_credit_points_orders_counted($order_ids) { return array_fill_keys($order_ids, $GLOBALS['input']['refunded'] ?? array()); }
function pg_credit_points_screen_noted($notes) { return array(); }
function pg_order_item_preorder_ready() { return false; }
function pg_stock_taken_ready() { return true; }
function pg_pick_waves_ready() { return false; }
function pg_cod_event_on() { return false; }
function pg_order_is_cod_sql() { return '(0 = 1)'; }
function pg_audit() {}
function pg_audit_ready() { return false; }
function pg_preorder_address_ready() { return false; }
function pg_preorder_ships_sql() { return '1'; }
function pg_preorder_address_wait() { return array('day' => '', 'all' => false); }
function pg_pack_line_states() { return array(); }
function pg_pack_back_order_wait() { return array('waits' => false, 'all' => false); }
function pg_log_lang($text) { return lang($text); }
function pg_return_period_days_of($delivered) { return array('days' => 14, 'legal' => pg_return_add_days($delivered, 14), 'last' => pg_return_add_days($delivered, 14)); }
function pg_return_period_kept($order_id) { return null; }
function pg_order_gift_card_redeemed_sql() { return '0'; }
function pg_order_gift_card_owed_sql() { return '0'; }
function pg_order_refunded_in_full($order) { return ((int) $order['refunded_amount'] > 0) && ((int) $order['refunded_amount'] >= (int) $order['total']); }
function pg_order_cancellation_mails_customer($order) { return $order['type'] !== 'marketplace'; }
function pg_person_name($first, $last) { return trim($first . ' ' . $last); }

function pg_withdrawal_shipping_mail_ending($order_id) { return function () { return ''; }; }
function pg_auto_campaign_lang($order_id, $build) { return $build(); }
function pg_withdrawal_line_names($lines) { return array_fill_keys($lines, 'Mug'); }
function pg_shipping_default_carrier() { return ''; }
function pg_transliterate_to_ascii($text) { return (string) $text; }
function get_shipping_tracking_url() { return ''; }

function pg_announce($event, $data, $options = array())
{
	$GLOBALS['told'][] = $event . ' ' . $data['delivery_date'] . (empty($options['kept']['untold']) ? '' : ' untold');
}

function create_auto_email_campaigns($campaign) { $GLOBALS['told'][] = 'mail ' . $campaign['data']['order']['recipients'][0]['delivery_date']; }
function pg_sms_order_delivered() { $GLOBALS['told'][] = 'sms'; }
function pg_whatsapp_order_delivered() { $GLOBALS['told'][] = 'whatsapp'; }
function pg_site_push_order_moment() { $GLOBALS['told'][] = 'push'; }

/** The time the steps run at: what the product's files read as now. */
function delivery_told_run_now() { return (int) $GLOBALS['input']['now']; }

// A source of the product without the files it loads, its clock the input's.
function delivery_told_run_source($source)
{
	return preg_replace(array('/^\s*require_once\(.*\);$/m', '/(?<![\w>:$])time\(\)/', "/(?<![\\w>:$])date\\('([^']+)'\\)/"),
		array('', 'delivery_told_run_now()', "date('$1', delivery_told_run_now())"), $source);
}

// The product's files, their write counts read from SQLite. The files they
// load themselves are here already.
foreach (array('shipping', 'shipment_later', 'units_to_send', 'delivery_told', 'shipment_correction', 'shipment_returned', 'pack_parcels', 'units_left', 'shipment_tracking', 'returns') as $module) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	$source = str_replace('mysqli_affected_rows(db::$con)', 'delivery_told_run_affected()', $source);
	eval('?>' . delivery_told_run_source($source));
}

function delivery_told_run_step($step)
{
	switch ($step[0]) {
		case 'carrier':
			$row = db_item('SELECT * FROM shipping_tracking_numbers WHERE id = ' . (int) $step[1]) + array('order_number' => '1003');
			return pg_shipment_tracking_apply($row, $step[2]);
		case 'delivered':
			return pg_shipment_delivered($step[1], $step[2], $step[3]);
		case 'delivered_address':
			return pg_shipment_delivered_address($step[1], $step[2], $step[3]);
		case 'settle_order':
			return pg_delivery_told_order($step[1]);
		case 'owed':
			return (int) db_value('SELECT ' . pg_delivery_told_order_sql() . ' FROM orders WHERE id = ' . (int) $step[1]);
		case 'restored':
			pg_delivery_told_restored($step[1]);
			return null;
		case 'upgrade':
			$GLOBALS['filled'] = 0;
			upgrade_2026_11_0_delivered_told();
			return $GLOBALS['filled'];
		case 'sent_later':
			return pg_shipment_later_read($step[1]);
		case 'mark':
			return pg_delivery_told_mark($step[1], $step[2]);
		case 'reason':
			return pg_delivery_told_reason(pg_delivery_told_state($step[1], $step[2]));
		case 'date':
			// What update_order() does with a typed delivery date.
			$told = pg_delivery_told($step[1]);
			$before = pg_delivery_told_parcels($step[1]);
			$day = db_value('SELECT delivery_date FROM ship_tos WHERE id = ' . (int) $step[1]);
			db("UPDATE ship_tos SET delivery_date = '" . e($step[2]) . "' WHERE id = " . (int) $step[1]);
			$after = pg_delivery_told_sent_after($told, $before, $step[2]);
			if (!$after) {
				pg_shipment_correction_delivery_write($step[1], $day, $step[2]);
			}
			pg_delivery_told_follow($step[1], $told, $before, $day, $step[2], $after);
			return pg_shipment_delivery_entered($day, $step[2], date('Y-m-d', delivery_told_run_now()))
				? pg_shipment_delivered_address($step[1], pg_shipment_day_time($step[2], delivery_told_run_now()), array('notify' => true, 'first' => !pg_ship_to_part_sent($step[3], $step[1])))
				: null;
		case 'window':
			return pg_return_delivery_state($step[1], $step[2], $step[3])['window'];
		case 'rival':
			$GLOBALS['rival'] = $step[1];
			return null;
		case 'insert':
			delivery_told_run_insert($step[1], $step[2]);
			return null;
		case 'sql':
			$GLOBALS['pdo']->exec($step[1]);
			return null;
		case 'refunded':
			$GLOBALS['input']['refunded'] = $step[1];
			return null;
	}

	throw new Exception('Unknown step ' . $step[0]);
}

foreach (array('orders', 'ship_tos', 'order_items', 'shipping_tracking_numbers', 'order_refunds') as $table) {
	foreach ($input[$table] ?? array() as $row) {
		delivery_told_run_insert($table, $row);
	}
}

// The carriers' own functions stand together in ecommerce.php.
$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
$from = strpos($source, "\nfunction pg_shipping_carriers()");
eval(substr($source, $from, strpos($source, "\nfunction pg_shipping_default_carrier()") - $from));

// The upgrade's step, the last function of its file but for later ones.
function install_add_column() {}
function install_note() {}
function install_skipped() {}
function install_pass_seconds() { return 0; }
function install_pause_budget() { return 30; }
function install_ran($text) { $GLOBALS['filled'] = (int) preg_replace('/^\D*(\d+) older.*$/', '$1', $text); }

$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
$source = substr($source, strpos($source, "\nfunction upgrade_2026_11_0_delivered_told()"));
$source = substr($source, 0, strpos($source, "\n}\n") + 3);
eval(delivery_told_run_source(str_replace('mysqli_affected_rows(db::$con)', 'delivery_told_run_affected()', $source)));

$out = array();

foreach ($input['steps'] as $step) {
	$told = array();
	$answer = delivery_told_run_step($step);
	$out[] = array(
		'answer' => $answer,
		'said'   => $told,
		'moved'  => array_map('intval', db_values('SELECT last_modified_timestamp FROM orders ORDER BY id')),
		'told'   => empty($input['before_upgrade']) ? array_map('intval', db_values('SELECT delivered_told_at FROM ship_tos ORDER BY id')) : array(),
	);
}

echo json_encode($out);
