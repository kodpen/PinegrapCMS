<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the ad conversion writers and pg_cart_staff_unreminded() against a
 * small SQLite database and prints the rows left as JSON, with the carts the
 * general job would remind (its own query, read out of job.php). A process of
 * its own, because the test runner has the real db_q(). Order 7 is the cart
 * the steps are about, order 8 another cart of the same customer.
 * Usage: php staff_filled_cart_run.php <json: list of steps>; a step is
 * {"sql": "..."}, {"session": {}}, {"cookies": {}}, {"browser": {software
 * flags}, "mark": "text in every id"} or {"call": name, "args": []}.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require(__DIR__ . '/contact_since_none.php');
define('BASE_CURRENCY_CODE', 'TRY');

$pg_staff_db = new SQLite3(':memory:');
$pg_staff_db->enableExceptions(true);
$pg_staff_db->createFunction('NOW', function () { return date('Y-m-d H:i:s'); });
$pg_staff_db->createFunction('UNIX_TIMESTAMP', 'time');
$pg_staff_db->createFunction('GREATEST', 'max');
$pg_staff_asked = array();
$pg_staff_count = false;
// A live flow waits for left carts.
$pg_staff_flow = false;

function db_q($sql, array $params = array())
{
	global $pg_staff_db, $pg_staff_asked, $pg_staff_count;

	if ($pg_staff_count) {
		$pg_staff_asked[] = preg_replace('/\s+/', ' ', $sql);
	}

	$statement = $pg_staff_db->prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql));

	foreach (array_values($params) as $at => $value) {
		$statement->bindValue($at + 1, $value);
	}

	return $statement->execute();
}

function pg_staff_rows($sql)
{
	global $pg_staff_db;
	$rows = array();
	$result = $pg_staff_db->query($sql);

	while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
		$rows[] = $row;
	}

	return $rows;
}

function pg_staff_fetch($result) { return $result->fetchArray(SQLITE3_ASSOC) ?: null; }
function pg_staff_fetch_row($result) { return $result->fetchArray(SQLITE3_NUM) ?: null; }
function pg_staff_affected() { global $pg_staff_db; return $pg_staff_db->changes(); }
function pg_staff_insert_id() { global $pg_staff_db; return $pg_staff_db->lastInsertRowID(); }

function pg_schema_has($table, $column = null) { return true; }
function pg_order_item_active_sql($table = '') { return ' AND (order_items.saved_for_later = 0)'; }
function pg_stock_web_sql($table, $kind) { return $table . '.inventory_quantity'; }
function pg_consent_enabled() { return true; }
function pg_consent_choices() { return array('marketing' => empty($_COOKIE['refused'])); }
function pg_order_amount_currency($order, $base) { return $base; }
function pg_phone_number_pasted($phone) { return trim($phone); }
function pg_config_text($name) { return (string) (pg_staff_rows("SELECT value FROM config_text WHERE name = '" . $name . "'")[0]['value'] ?? ''); }
function pg_flows_enabled() { return true; }
function pg_event_workspace_waiting_rules($event, $flows_only = false) { return array(); }
function pg_event_workspace_kept($event, $workspace_on, $rules) { global $pg_staff_flow; return $pg_staff_flow; }
function waf_client_ip() { return $_SERVER['REMOTE_ADDR']; }

class db { public static $con = null; }

/** A module with its readers of a mysqli result put on SQLite. */
function pg_staff_load($file, array $only = array())
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);

	if ($only) {
		$found = '';

		foreach ($only as $name) {
			preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $match);
			$found .= $match[0] . "\n";
		}

		$source = "<?php\n" . $found;
	}

	eval('?>' . strtr($source, array(
		'mysqli_fetch_assoc(' => 'pg_staff_fetch(',
		'mysqli_fetch_row(' => 'pg_staff_fetch_row(',
		'mysqli_affected_rows(db::$con)' => 'pg_staff_affected()',
		'mysqli_insert_id(db::$con)' => 'pg_staff_insert_id()',
	)));
}

pg_staff_load('ad_click_ids.php');
pg_staff_load('ad_conversions.php');
require PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered.php';
pg_staff_load('cart_recovery.php');
pg_staff_load('privacy.php', array('pg_consent_staff_session'));
pg_staff_load('lead_journey.php', array('pg_lead_session_is_staff'));

$left = time() - 8 * 3600;

foreach (array(
	'CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)',
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, contact_id INT, user_id INT DEFAULT 4, status TEXT DEFAULT 'incomplete', type TEXT DEFAULT 'online', order_date INT, reference_code TEXT, currency_code TEXT DEFAULT 'TRY', charged_currency TEXT DEFAULT '', transaction_id TEXT DEFAULT '', payment_currency_code TEXT DEFAULT '', order_number TEXT DEFAULT '', billing_email_address TEXT DEFAULT 'ece@example.com', billing_phone_number TEXT DEFAULT '', billing_country TEXT DEFAULT '')",
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, product_name TEXT, quantity INT, price INT, saved_for_later INT DEFAULT 0)',
	'CREATE TABLE products (id INTEGER PRIMARY KEY, enabled INT, inventory INT, backorder INT, inventory_quantity INT, minimum_quantity INT)',
	'CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT)',
	"CREATE TABLE email_campaign_profiles (id INTEGER PRIMARY KEY, enabled INT, action TEXT, subject TEXT, from_name TEXT, from_email_address TEXT, reply_email_address TEXT, purpose TEXT, created_user_id INT)",
	"CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, type TEXT, email_campaign_profile_id INT DEFAULT 0, action TEXT, action_item_id INT DEFAULT 0, order_id INT, from_name TEXT, from_email_address TEXT, reply_email_address TEXT, subject TEXT, format TEXT, body TEXT, start_time TEXT, status TEXT, purpose TEXT, created_user_id INT, created_timestamp INT DEFAULT 0, last_modified_user_id INT, last_modified_timestamp INT)",
	'CREATE TABLE email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INT, type TEXT, email_address TEXT, contact_id INT, complete INT DEFAULT 0)',
	"CREATE TABLE ad_conversion_events (id INTEGER PRIMARY KEY, service TEXT, event TEXT, order_id INT, event_id TEXT, ids TEXT, detail TEXT, person INT, status INT, attempts INT DEFAULT 0, next_attempt_at INT, last_status_code INT DEFAULT 0, last_error TEXT DEFAULT '', created_at INT, sent_at INT DEFAULT 0, UNIQUE (service, event_id))",
	"INSERT INTO contacts VALUES (4, 'ece@example.com')",
	"INSERT INTO orders (id, contact_id, order_date, reference_code) VALUES (7, 4, $left, 'STAFFCART7'), (8, 4, $left, 'OWNCART008')",
	"INSERT INTO products VALUES (1, 1, 0, 0, 0, 1)",
	"INSERT INTO order_items (order_id, product_id, product_name, quantity, price) VALUES (7, 1, 'SKU-1', 1, 5000), (8, 1, 'SKU-1', 1, 5000)",
	"INSERT INTO email_campaign_profiles VALUES (3, 1, 'order_abandoned', 'Your cart', 'Shop', 'shop@example.com', '', 'commercial', 1), (5, 1, 'order_completed', 'Thank you', 'Shop', 'shop@example.com', '', 'transactional', 1)",
) as $sql) {
	$pg_staff_db->exec($sql);
}

foreach (array('meta_capi', 'ga4_mp', 'tiktok_events') as $service) {
	$pg_staff_db->exec("INSERT INTO config_text VALUES ('ad_conversions_$service', '" . json_encode(array('connected' => true, 'events' => array('purchase', 'add_to_cart', 'begin_checkout', 'lead', 'complete_registration'), 'lead_forms' => array(12), 'without_person' => ($service === 'ga4_mp') ? array('purchase') : array())) . "')");
}

$_SESSION = array();
$_COOKIE = array();
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = '';

foreach ((array) json_decode((string) $argv[1], true) as $step) {
	if (isset($step['sql'])) {
		$pg_staff_db->exec($step['sql']);
	} elseif (isset($step['flow'])) {
		$pg_staff_flow = $step['flow'];
	} elseif (isset($step['session'])) {
		$_SESSION = $step['session'];
	} elseif (isset($step['cookies'])) {
		$_COOKIE = $step['cookies'];
	} elseif (isset($step['browser'])) {
		$mark = $step['mark'] ?? 'someone';
		$_COOKIE = array('_fbp' => 'fb.1.1.' . $mark, '_ga' => 'GA1.1.11.22', '_ttp' => 'tt' . $mark);
		$_SERVER['HTTP_USER_AGENT'] = 'Browser of ' . $mark;
		$_SESSION = array('ecommerce' => array('order_id' => 7), 'software' => $step['browser'], 'ad_click_ids' => pg_ad_click_ids_found(array('fbclid' => 'fb' . $mark, 'gclid' => 'g' . $mark, 'ttclid' => 'tt' . $mark), time()));
	} elseif (function_exists($step['call'])) {
		$pg_staff_count = true;
		call_user_func_array($step['call'], $step['args']);
		$pg_staff_count = false;
	}
}

// The job's query as it stands, between its two marks.
$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
preg_match('/\$orders = db_items\(\s*("SELECT\s+orders\.id,\s+orders\.contact_id.*?pg_order_item_active_sql\(\)\))\);/s', $job, $match);
$six_hours_ago_timestamp = time() - 21600;
$week_ago_timestamp = time() - 604800;
$due = pg_staff_rows(eval('return ' . $match[1] . ';'));

$ads = pg_staff_rows('SELECT * FROM ad_conversion_events ORDER BY id');

echo json_encode(array(
	'ads' => $ads,
	// What a sender is given of the person.
	'users' => array_map(function ($row) {
		return pg_ad_conversion_event($row, pg_ad_conversion_order_row($row['order_id']) ?: array())['user'];
	}, $ads),
	'campaigns' => pg_staff_rows('SELECT * FROM email_campaigns ORDER BY id'),
	'recipients' => pg_staff_rows('SELECT * FROM email_recipients ORDER BY id'),
	'due' => array_column($due, 'id'),
	// The job's week rule: a reminder of the contact that was not cancelled.
	'held_back' => array_column(pg_staff_rows("SELECT COUNT(*) AS n FROM email_campaigns LEFT JOIN email_recipients ON email_campaigns.id = email_recipients.email_campaign_id WHERE (email_campaigns.action = 'order_abandoned') AND (email_campaigns.status != 'cancelled') AND (email_recipients.contact_id = 4)"), 'n'),
	'asked' => $pg_staff_asked,
));
