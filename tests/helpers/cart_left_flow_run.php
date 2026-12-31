<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the general job's left-cart pass (job.php, as it stands) in a process
 * of its own, over carts given by the test in SQLite, with the real functions
 * that tell the flows. Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');

/**
 * @param array $world profile (an enabled one is there), flow (a live flow
 *                     waits), workspace; carts (id => array(contact, hours
 *                     ago)), sql (run before), lapsed (carts whose places
 *                     lapsed), since (contact => hours ago its number was
 *                     given again), passes
 * @return array|null events (order => payload), campaigns (order ids),
 *                    asked (the reading queries of the last pass)
 */
function pg_test_cart_left_flow_run(array $world)
{
	if (!class_exists('SQLite3')) {
		return null;
	}

	return pg_test_php_run('$world = ' . var_export($world, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ECOMMERCE', true);
$world += array('profile' => false, 'flow' => true, 'workspace' => true, 'carts' => array(), 'sql' => array(), 'lapsed' => array(), 'since' => array(), 'passes' => 1);
define('WORKSPACE_ENABLED', $world['workspace']);
$asked = array();
$sqlite = new SQLite3(':memory:');
$sqlite->enableExceptions(true);
$sqlite->createFunction('UNIX_TIMESTAMP', 'time');
$sqlite->createFunction('SUBSTRING_INDEX', function ($text, $mark, $count) { $parts = explode($mark, $text); return end($parts); });

function db_items($sql) { global $sqlite, $asked; $asked[] = $sql; $rows = array(); $result = $sqlite->query($sql); while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; } return $rows; }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : null; }
function db($sql) { global $sqlite; $sqlite->exec($sql); }
function e($text) { return SQLite3::escapeString((string) $text); }
function pg_schema_has($table, $column = null) { return true; }
function pg_flows_enabled() { return true; }
function pg_cron_claim($name, $seconds) { return true; }
function pg_cron_release($name) {}
function pg_job_part($name) {}
function pg_job_part_failed($thrown) { throw $thrown; }
function pg_order_item_active_sql() { return ''; }
function pg_abandoned_order_lines_sql($active) { return '1 = 1'; }
function pg_abandoned_order_places_lapsed($id) { global $world; return in_array($id, $world['lapsed'], true); }
function pg_email_spellings($addresses) { return array_map('strtolower', $addresses); }
function pg_email_address_sql($column, $address) { return 'LOWER(' . $column . ") = '" . e(strtolower($address)) . "'"; }
function pg_event_workspace_payload($event, $payload) { return $payload; }
function pg_contact_since_rows($table, $rows) {
	global $world;
	foreach ($rows as $at => $row) {
		if (isset($world['since'][$row['contact_id']]) && ($row['order_date'] < time() - $world['since'][$row['contact_id']] * 3600)) { $rows[$at]['contact_id'] = 0; }
	}
	return $rows;
}
function pg_contact_since_sql($table, $contacts) {
	global $world;
	$sql = '';
	foreach ($world['since'] as $id => $hours) { $sql .= ' AND NOT ((' . $table . '.contact_id = ' . (int) $id . ') AND (' . $table . '.order_date < ' . (time() - $hours * 3600) . '))'; }
	return $sql;
}
function create_auto_email_campaigns($request) {
	global $world;
	if (!$world['profile']) { return; }
	db('INSERT INTO email_campaigns (action, order_id, status, created_timestamp) VALUES (\'order_abandoned\', ' . (int) $request['order_id'] . ', \'ready\', ' . time() . ')');
	db('INSERT INTO email_recipients (email_campaign_id, contact_id, email_address) SELECT MAX(email_campaigns.id), ' . (int) $request['contact_id'] . ', (SELECT email_address FROM contacts WHERE id = ' . (int) $request['contact_id'] . ') FROM email_campaigns');
}

$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/fn/events.php'));
foreach (array('pg_event_record', 'pg_event_payload_depth', 'pg_event_workspace_kept', 'pg_event_workspace_awaited', 'pg_event_rules_name', 'pg_event_workspace_waiting_rules', 'pg_event_workspace_on_demand', 'pg_event_workspace_events', 'pg_event_mail_starts') as $name) {
	if (preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match)) { eval($match[0]); }
}

foreach (array(
	'CREATE TABLE orders (id INTEGER PRIMARY KEY, contact_id INT, status TEXT, order_date INT)',
	'CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT)',
	'CREATE TABLE email_campaign_profiles (id INTEGER PRIMARY KEY, enabled INT, action TEXT)',
	'CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, action TEXT, order_id INT, status TEXT, created_timestamp INT)',
	'CREATE TABLE email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INT, contact_id INT, email_address TEXT)',
	'CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY, status TEXT, flow_id INT, rules TEXT)',
	'CREATE TABLE ws_events_in (id INTEGER PRIMARY KEY, event TEXT, payload TEXT, created_at INT, taken_at INT)',
	'CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, start_key TEXT, started_at INT)',
	"INSERT INTO contacts VALUES (4, 'ece@example.com'), (5, 'Ece@Example.com'), (6, 'deniz@example.com')",
) as $sql) { db($sql); }

if ($world['profile']) { db("INSERT INTO email_campaign_profiles VALUES (1, 1, 'order_abandoned')"); }
if ($world['flow']) { db("INSERT INTO ws_scheduled_actions VALUES (1, 'active', 3, '[{\"type\":\"event\",\"event\":\"order.abandoned\"}]')"); }
foreach ($world['carts'] as $id => $cart) { db('INSERT INTO orders VALUES (' . $id . ', ' . $cart[0] . ", 'incomplete', " . (time() - $cart[1] * 3600) . ')'); }
foreach ($world['sql'] as $sql) { db($sql); }

$job = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/job.php'));
$start = strpos($job, "pg_job_part('order_abandoned');");
$part = substr($job, $start, strpos($job, "pg_job_part('offline_payment_cancel');") - $start);
$part = str_replace("define('PG_ORDER_ABANDONED_LOCK', 'job_order_abandoned');", '', $part);
define('PG_ORDER_ABANDONED_LOCK', 'job_order_abandoned');
for ($pass = 0; $pass < $world['passes']; $pass++) { $asked = array(); eval($part); }

$last = $asked;
$events = array();
foreach (db_items('SELECT event, payload FROM ws_events_in WHERE taken_at = 0') as $row) { $events[] = array('event' => $row['event'], 'payload' => json_decode($row['payload'], true)); }

echo json_encode(array('events' => $events, 'campaigns' => array_column(db_items('SELECT order_id FROM email_campaigns ORDER BY id'), 'order_id'), 'asked' => $last));
PHP
	);
}
