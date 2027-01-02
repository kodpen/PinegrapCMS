<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The queues of the general job that send to the outside, run on an SQLite
 * database with a clock of their own and a stand-in for whatever answers.
 * Their functions are copied into this namespace, so the copies call the
 * stand-ins below where there is one and the runner's own functions where
 * there is none. Not a test file: tests/queue_attempts_test.php requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_queue_attempts;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/push.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

class db
{
	public static $con = null;
	public static $changed = 0;
	public static $now = 0;
	// A pattern of the writes the database refuses, '' for none, and whether
	// db() then ends the part, as output_error() does in the general job.
	public static $refuse = '';
	public static $throws = false;
	// What the other side answers, what is called while it does, and the
	// moments something was sent.
	public static $answer = array();
	public static $during = null;
	public static $sent = array();
	public static $log = array();
}

function time() { return db::$now; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function log_activity($text, $user = '') { db::$log[] = $text; }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC); }
function register_shutdown_function() { }
function pg_db_guard_wait_back($seconds) { }
function pg_command_line() { return true; }
function pg_schema_has($table, $column = '') { return false; }

function db_q($sql, array $params = array())
{
	if ((db::$refuse !== '') && preg_match(db::$refuse, $sql)) {
		db::$changed = -1;
		return false;
	}

	// The joined writes are MySQL's own; no scenario here needs what they do.
	if (preg_match('/^\s*(UPDATE|DELETE)\b.*\bINNER JOIN\b/s', $sql)) {
		db::$changed = 0;
		return true;
	}

	// MySQL's clock and its larger of two, as SQLite writes them.
	$result = db::$con->prepare(str_replace(array('UNIX_TIMESTAMP()', 'GREATEST('), array((string) db::$now, 'MAX('), $sql));
	$result->execute(array_values($params));

	if (!preg_match('/^\s*SELECT\b/', $sql)) {
		db::$changed = $result->rowCount();
	}

	return $result;
}

function db($sql)
{
	$result = db_q($sql);

	if (($result === false) && db::$throws) {
		throw new \RuntimeException('Query failed.');
	}

	return $result !== false;
}

function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { $value = db_q($sql)->fetchColumn(); return ($value === false) ? null : $value; }

// Something is sent: noted, answered as the scenario says.
function send()
{
	db::$sent[] = db::$now;

	if (db::$during) {
		$during = db::$during;
		db::$during = null;
		$during();
	}

	return db::$answer + array('ok' => false, 'status' => 0, 'error' => '', 'retry_after' => 0);
}

// Webhooks and the chat rows beside them.
function api_http_post($url, $body, $headers, $timeout) { return send(); }
function api_app_state_columns($prefix) { return '1 AS app_state'; }
function api_app_state_join() { return ''; }
function api_app_state_row($hook, $prefix) { return array(); }
function api_webhook_app_usable($app, $now) { return true; }
function api_webhook_hook_app($hook) { return array(); }
function api_webhook_app_scopes($app) { return array(); }
function api_webhook_event_scopes() { return array(); }
function api_webhook_scope_lost($scopes, $event, $needed) { return ''; }
function pg_notify_targets($reload = false) { return array('t1' => array('kind' => 'slack', 'label' => 'Orders')); }
function pg_notify_post($target, $body) { return send(); }
function pg_notify_target_note($id, $failure) { }

// Staff devices.
function pg_push_queue_available() { return true; }
function pg_push_schema_available() { return true; }
function pg_push_account($user_id) { return array('user_id' => $user_id, 'user_disabled_at' => 0); }
function pg_push_queue_still_relevant($row) { return true; }
function pg_push_notify_user($user_id, $urgency = 'normal', $rows = array()) { return array(send()); }

// The visitor push queue.
function pg_site_push_ready() { return true; }
function pg_site_push_switch_on() { return true; }
function pg_push_available() { return true; }
function pg_push_vapid_public_key() { return 'key'; }
function pg_cron_claim($name, $seconds) { return true; }
function pg_cron_release($name) { }
function pg_site_push_watch_tidy($now) { }
function pg_site_push_deliver_many(array $endpoints) { return array_map(function () { return send(); }, $endpoints); }

// ActivityPub.
function pg_ap_enabled() { return true; }
function pg_ap_outbox_ready() { return true; }
function pg_config_text($name) { return ($name === 'ap_outbox_swept') ? (string) db::$now : ''; }
function pg_ap_deliver($row) { return send(); }

// Ad conversions.
function pg_ad_conversions_ready() { return true; }
function pg_ad_conversion_sweep_daily() { }
function pg_ad_conversion_settings_all() { return array('meta_capi' => array('connected' => true)); }
function pg_ad_conversion_sender($service) { return __NAMESPACE__ . '\send'; }

// The accounting service.
function pg_accounting_sync_target() { return array('service' => 'xero', 'company' => 'c1'); }
function pg_accounting_sync_driver($service) { return __NAMESPACE__ . '\send'; }
function pg_accounting_sync_held() { return false; }

foreach (array(
	'api_webhook_due_row_sql', 'api_webhook_give_up_spent', 'api_webhook_deliver', 'api_webhook_dispatch',
	'pg_notify_deliver', 'pg_notify_row_target',
	'pg_push_queue_run',
	'pg_site_push_claim', 'pg_site_push_count', 'pg_site_push_queue_tidy', 'pg_site_push_queue_run',
	'pg_ap_outbox_run',
	'pg_ad_conversion_dispatch',
	'pg_accounting_sync_attempt', 'pg_accounting_sync_update', 'pg_accounting_sync_dispatch',
) as $name) {
	if (function_exists($name)) {
		eval('namespace ' . __NAMESPACE__ . '; ' . str_replace("!defined('DB_CONNECTED')", 'false', \pg_test_function_source($name)));
	}
}

/**
 * What differs between the queues: how one pass is run, the tries before a
 * row is given up, the write of the outcome and that of the claim, and the
 * row as SELECTed: attempts, due, state.
 */
function queues()
{
	$row = function ($table, $due, $state, $where = '1 = 1') {
		return 'SELECT attempts, ' . $due . ' AS due, ' . $state . ' AS state FROM ' . $table . ' WHERE ' . $where;
	};

	return array(
		'webhook' => array(
			'run' => function () { api_webhook_dispatch(); },
			'limit' => 7, 'waits' => array(60, 300, 1800, 7200, 21600, 86400),
			'add' => "INSERT INTO api_webhook_queue (webhook_id, event, payload, next_attempt_at, created_timestamp) VALUES (1, 'order.created', '{}', :now, :now)",
			'outcome' => '/^\s*(DELETE FROM api_webhook_queue WHERE id|UPDATE api_webhook_queue SET\s+attempts)/',
			'claim' => '/UPDATE api_webhook_queue SET next_attempt_at = UNIX_TIMESTAMP/',
			'row' => $row('api_webhook_queue', 'next_attempt_at', 'last_error'),
			'given_up' => 'A webhook delivery to',
		),
		'chat' => array(
			'run' => function () { api_webhook_dispatch(); },
			'limit' => 7, 'waits' => array(60, 300, 1800, 7200, 21600, 86400),
			'add' => "INSERT INTO api_webhook_queue (webhook_id, event, payload, next_attempt_at, created_timestamp) VALUES (0, 'disk', '{\"target\":\"t1\",\"body\":{}}', :now, :now)",
			'outcome' => '/^\s*(DELETE FROM api_webhook_queue WHERE id|UPDATE api_webhook_queue SET\s+attempts)/',
			'claim' => '/UPDATE api_webhook_queue SET next_attempt_at = UNIX_TIMESTAMP/',
			'row' => $row('api_webhook_queue', 'next_attempt_at', 'last_error'),
			'given_up' => 'A chat notification to Orders',
		),
		'device' => array(
			'run' => function () { pg_push_queue_run(); },
			'limit' => 6, 'waits' => array(60, 300, 1800, 7200, 21600),
			'add' => "INSERT INTO push_queue (user_id, source, reference_id, send_after, created_timestamp) VALUES (3, 'notification', 5, :now, :now)",
			'outcome' => '/^\s*(DELETE FROM push_queue|UPDATE push_queue\s+SET send_after = .* GREATEST)/s',
			'claim' => '/UPDATE push_queue SET send_after = \'\d+\'(, attempts = attempts \+ 1)?\s+WHERE id IN/',
			'row' => $row('push_queue', 'send_after', 'last_error'),
		),
		'visitor' => array(
			'run' => function () { pg_site_push_queue_run(); },
			'limit' => 5, 'waits' => array(60, 300, 1800, 7200),
			'add' => "INSERT INTO site_push_queue (message_id, subscription_id, next_at) VALUES (1, 1, :now)",
			'outcome' => '/UPDATE site_push_queue SET status = /',
			'claim' => '/UPDATE site_push_queue SET sent_at = \?/',
			'row' => $row('site_push_queue', 'next_at', 'status'),
		),
		'activitypub' => array(
			'run' => function () { pg_ap_outbox_run(); },
			'limit' => 6, 'waits' => array(60, 300, 1800, 7200, 21600),
			'add' => "INSERT INTO ap_outbox (inbox, body, next_at) VALUES ('https://social.example/inbox', '{}', :now)",
			'outcome' => '/UPDATE ap_outbox SET state = \'\w+\', attempts/',
			'claim' => '/UPDATE ap_outbox SET next_at/',
			'row' => $row('ap_outbox', 'next_at', 'state'),
		),
		'ads' => array(
			'run' => function () { pg_ad_conversion_dispatch(10); },
			'limit' => 7, 'waits' => array(60, 300, 1800, 7200, 21600, 86400),
			'add' => "INSERT INTO ad_conversion_events (service, ids, next_attempt_at) VALUES ('meta_capi', '{}', :now)",
			'outcome' => '/UPDATE ad_conversion_events SET attempts = \?/',
			'claim' => '/UPDATE ad_conversion_events SET next_attempt_at/',
			'row' => $row('ad_conversion_events', 'next_attempt_at', 'status'),
		),
		'accounting' => array(
			'run' => function () { pg_accounting_sync_dispatch(10); },
			'limit' => 7, 'waits' => array(60, 300, 1800, 7200, 21600, 86400),
			'add' => "INSERT INTO accounting_sync (service, company, next_try_at) VALUES ('xero', 'c1', :now)",
			'outcome' => '/UPDATE accounting_sync SET updated_at/',
			'claim' => '/UPDATE accounting_sync SET next_try_at/',
			'row' => $row('accounting_sync', 'next_try_at', 'status'),
		),
	);
}

/**
 * A database with one due row in the queue.
 *
 * @param array $queue  one of queues()
 * @param array $answer what the other side answers
 * @return void
 */
function start(array $queue, array $answer)
{
	db::$con = new \PDO('sqlite::memory:');
	db::$con->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	db::$now = 1800000000;
	db::$refuse = '';
	db::$throws = false;
	db::$during = null;
	db::$answer = $answer;
	db::$sent = db::$log = array();

	foreach (array(
		"api_webhooks (id INTEGER PRIMARY KEY, app_id INT DEFAULT 1, url TEXT DEFAULT 'https://shop.example/hook/secret', secret TEXT DEFAULT '', status TEXT DEFAULT 'active', last_success INT DEFAULT 0, last_failure INT DEFAULT 0)",
		"api_apps (id INTEGER PRIMARY KEY, scopes TEXT DEFAULT '', owner_user_id INT DEFAULT 1)",
		"api_webhook_queue (id INTEGER PRIMARY KEY, webhook_id INT, event TEXT, payload TEXT, attempts INT DEFAULT 0, next_attempt_at INT, last_status_code INT DEFAULT 0, last_error TEXT DEFAULT '', created_timestamp INT)",
		"push_queue (id INTEGER PRIMARY KEY, user_id INT, source TEXT, reference_id INT, send_after INT, attempts INT DEFAULT 0, created_timestamp INT, last_error TEXT DEFAULT '')",
		'site_push_queue (message_id INT, subscription_id INT, status INT DEFAULT 0, attempts INT DEFAULT 0, next_at INT, sent_at INT DEFAULT 0, fetched_at INT DEFAULT 0)',
		'site_push_message (id INTEGER PRIMARY KEY, created_at INT, sent_count INT DEFAULT 0, failed_count INT DEFAULT 0, removed_count INT DEFAULT 0)',
		"site_push_subscription (id INTEGER PRIMARY KEY, endpoint TEXT DEFAULT 'https://push.example/1', service TEXT DEFAULT 'fcm', fail_count INT DEFAULT 0, last_seen_at INT DEFAULT 0)",
		"ap_outbox (id INTEGER PRIMARY KEY, inbox TEXT, body TEXT, attempts INT DEFAULT 0, next_at INT, state TEXT DEFAULT 'queued', created_at INT DEFAULT 0)",
		"ad_conversion_events (id INTEGER PRIMARY KEY, service TEXT, event TEXT DEFAULT 'purchase', order_id INT DEFAULT 0, event_id TEXT DEFAULT 'E1', ids TEXT, detail TEXT, person INT DEFAULT 0, status INT DEFAULT 1, attempts INT DEFAULT 0, next_attempt_at INT, last_status_code INT DEFAULT 0, last_error TEXT DEFAULT '', created_at INT DEFAULT 0, sent_at INT DEFAULT 0)",
		"accounting_sync (id INTEGER PRIMARY KEY, service TEXT, company TEXT, kind TEXT DEFAULT 'sale', local_table TEXT DEFAULT 'orders', local_id INT DEFAULT 1, remote_id TEXT DEFAULT '', sync_token TEXT DEFAULT '', status TEXT DEFAULT 'waiting', attempts INT DEFAULT 0, next_try_at INT, last_error TEXT DEFAULT '', updated_at INT DEFAULT 0, sent_at INT DEFAULT 0)",
	) as $table) {
		db::$con->exec('CREATE TABLE ' . $table);
	}

	db::$con->exec('INSERT INTO api_webhooks (id) VALUES (1)');
	db::$con->exec('INSERT INTO api_apps (id) VALUES (1)');
	db::$con->exec('INSERT INTO site_push_message (id, created_at) VALUES (1, ' . db::$now . ')');
	db::$con->exec('INSERT INTO site_push_subscription (id, last_seen_at) VALUES (1, ' . db::$now . ')');
	db::$con->exec(str_replace(':now', (string) db::$now, $queue['add']));
}

/** One run of the general job; a refused db() ends the part. */
function pass(array $queue)
{
	try {
		$queue['run']();
	} catch (\RuntimeException $stopped) {
		return false;
	}

	return true;
}

/** The queue's row as attempts, due, state; null when there is none. */
function row(array $queue)
{
	$row = db::$con->query($queue['row'])->fetch(\PDO::FETCH_NUM);

	return $row ? array((int) $row[0], (int) $row[1], (string) $row[2]) : null;
}
