<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends the messages of automation flows in a process of its own, over left
 * carts given by the test in SQLite: the SMS and WhatsApp queues' runs, the
 * sender of a flow's e-mail and the mail queue's outcome call are the real
 * functions, the services that take a message are the test's. Not a test
 * file: a test requires it.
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
 * @param array $steps each one of: sql (run), sms or whatsapp (a pass of that
 *                     queue; the value lists the service's answers: sent,
 *                     refused, later), both (whether a second pass starts
 *                     while the message is being sent), mail (the box's
 *                     action, with flow, answer: sent, queued, refused),
 *                     outcome (a queued mail's end: outcome, properties of
 *                     the last mail), restored (order), touch (the writer's
 *                     arguments), labels (messages to name)
 * @return array|null touches (every row), sent (how many the services took),
 *                    mail (the properties of the last e-mail), labels
 */
function pg_test_cart_recovery_flow_run(array $steps)
{
	if (!class_exists('SQLite3')) {
		return null;
	}

	return pg_test_php_run('$steps = ' . var_export($steps, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('PG_WHATSAPP_QUEUE_STUCK', 900);
class db { public static $con = null; }
$sqlite = new SQLite3(':memory:');
$sqlite->enableExceptions(true);
$sqlite->createFunction('UNIX_TIMESTAMP', 'time');
$sqlite->createFunction('IF', function ($is, $yes, $no) { return $is ? $yes : $no; });
$answers = array();
$both = '';
$sent = 0;
$mail = null;
$labels = array();
$mail_answer = 'sent';
$mail_queued = false;

function t_rows($sql) { global $sqlite; $rows = array(); $result = $sqlite->query($sql); while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; } return $rows; }
function db_items($sql) { return t_rows($sql); }
function db_item($sql) { return t_rows($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db($sql) { global $sqlite; $sqlite->exec($sql); }
function db_q($sql, $params = array()) { global $sqlite; $statement = $sqlite->prepare($sql); foreach (array_values($params) as $at => $value) { $statement->bindValue($at + 1, is_numeric($value) ? (int) $value : $value); } return $statement->execute(); }
function t_assoc($result) { return $result->fetchArray(SQLITE3_ASSOC) ?: null; }
function t_row($result) { return $result->fetchArray(SQLITE3_NUM) ?: null; }
function t_affected() { global $sqlite; return $sqlite->changes(); }
function t_insert_id() { global $sqlite; return $sqlite->lastInsertRowID(); }
function e($text) { return SQLite3::escapeString((string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text) {}
function pg_schema_has($table, $column = null) { return true; }
function pg_order_item_active_sql($table = '') { return ' AND (order_items.saved_for_later = 0)'; }
function pg_mail_clip($text, $length) { return substr((string) $text, 0, $length); }
function pg_mail_max_attempts() { return 5; }
function pg_mail_backoff($attempts) { return 60; }
function pg_sms_queue_ready() { return true; }
function pg_sms_provider() { return 'test'; }
function pg_sms_dial($number) { return '+' . $number; }
function pg_whatsapp_queue_ready() { return true; }
function pg_whatsapp_app() { return array(); }
function pg_whatsapp_driver() {}
function pg_whatsapp_queue_due_condition($marketing) { return ''; }
function pg_whatsapp_queue_row_marketing($id, $category) { return false; }
function pg_whatsapp_queue_refusal($row, $app, $consent, $marketing) { return null; }
function pg_cron_waits($name) { return false; }
function pg_contact_of_address($address) { return 0; }

// The service's answer; a second pass of the queue starts meanwhile when the
// test asks for one.
function t_answer() {
	global $answers, $both, $sent;
	if ($both !== '') { $again = $both; $both = ''; call_user_func($again); }
	$answer = $answers ? array_shift($answers) : 'sent';
	if ($answer === 'sent') { $sent++; }
	return array('ok' => ($answer === 'sent'), 'error' => ($answer === 'sent') ? '' : $answer, 'retry' => ($answer === 'later'), 'uncertain' => false, 'code' => '', 'id' => 'x', 'provider_id' => 'x');
}
function pg_sms_send($to, $text, $kind, $queued = false) { return t_answer(); }
function pg_whatsapp_cloud_send($app, $to, $name, $language, $payload) { return t_answer(); }

function email($properties) {
	global $mail, $mail_answer, $mail_queued, $sent;
	$mail = $properties;
	$mail_queued = ($mail_answer === 'queued');
	if ($mail_answer === 'sent') { $sent++; }
	return $mail_answer !== 'refused';
}
function pg_mail_last_queued($set = null) { global $mail_queued; return $mail_queued; }

function t_load($file, $only = array()) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	if ($only) {
		$found = '';
		foreach ($only as $name) {
			if (!preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $match)) { continue; }
			$found .= $match[0] . "\n";
		}
		$source = "<?php\n" . $found;
	}
	// The driver of the service is the test's.
	$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/whatsapp/cloud_api.php');", '', $source);
	$source = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_flow.php');", '', $source);
	eval('?>' . strtr($source, array('mysqli_fetch_assoc(' => 't_assoc(', 'mysqli_fetch_row(' => 't_row(', 'mysqli_affected_rows(db::$con)' => 't_affected()', 'mysqli_insert_id(db::$con)' => 't_insert_id()')));
}

t_load('includes/fn/cart_recovery.php');
if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_flow.php')) { t_load('includes/fn/cart_recovery_flow.php'); }
t_load('includes/fn/cart_recovery_figures.php', array('pg_cart_recovery_message_labels', 'pg_cart_recovery_source_label'));
t_load('includes/fn/sms.php', array('pg_sms_queue_run', 'pg_sms_queue_send_row', 'pg_sms_queue_outcome', 'pg_sms_queue_next_id', 'pg_sms_queue_pass_lanes', 'pg_sms_queue_lanes', 'pg_sms_queue_lane_sql', 'pg_sms_queue_sent_kept', 'pg_sms_queue_marketing_per_pass'));
t_load('includes/fn/whatsapp.php', array('pg_whatsapp_queue_run', 'pg_whatsapp_queue_sent_touch', 'pg_whatsapp_queue_stuck_outcomes'));
t_load('includes/workspace/scheduled.php', array('ws_scheduled_mail'));

// The file a handler names is loaded already, by the lines above.
function t_outcome($outcome) {
	global $mail;
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php'));
	preg_match('/^function pg_mail_outcome_handlers\(.*?^}/ms', $source, $match);
	$handler = pg_mail_outcome_handlers()[$mail['on_outcome'] ?? ''] ?? null;
	if ($handler) { call_user_func($handler['function'], 12, $outcome, (string) ($mail['outcome_ref'] ?? ''), '', ''); }
}
$queue = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php'));
preg_match('/^function pg_mail_outcome_handlers\(.*?^}/ms', $queue, $match);
eval($match[0]);
function pg_mail_outcome_call($properties, $outbox_id, $outcome, $error, $mime) { global $mail; $mail = $properties; t_outcome($outcome); return true; }

$left = time() - 8 * 3600;
foreach (array(
	"CREATE TABLE orders (id INTEGER PRIMARY KEY, contact_id INT, status TEXT DEFAULT 'incomplete', type TEXT DEFAULT 'online', order_date INT, last_modified_timestamp INT, total INT DEFAULT 0)",
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, saved_for_later INT DEFAULT 0)',
	"CREATE TABLE cart_recovery_touch (id INTEGER PRIMARY KEY, order_id INT, channel TEXT DEFAULT '', source_type TEXT DEFAULT '', source_id INT DEFAULT 0, sent_at INT DEFAULT 0, clicked_at INT DEFAULT 0, restored_at INT DEFAULT 0, completed_at INT DEFAULT 0, completed_total INT DEFAULT 0, recovered INT DEFAULT 0)",
	"CREATE TABLE sms_outbox (id INTEGER PRIMARY KEY, created_at INT DEFAULT 0, send_after INT DEFAULT 0, expires_at INT DEFAULT 0, status TEXT DEFAULT 'queued', attempts INT DEFAULT 0, last_error TEXT DEFAULT '', claimed_at INT DEFAULT 0, sent_at INT DEFAULT 0, kind TEXT DEFAULT '', recipient TEXT DEFAULT '905000000000', body TEXT DEFAULT '', reference TEXT UNIQUE, provider TEXT DEFAULT '', provider_id TEXT DEFAULT '')",
	"CREATE TABLE whatsapp_outbox (id INTEGER PRIMARY KEY, created_at INT DEFAULT 0, send_after INT DEFAULT 0, expires_at INT DEFAULT 0, status TEXT DEFAULT 'queued', attempts INT DEFAULT 0, last_error TEXT DEFAULT '', claimed_at INT DEFAULT 0, sent_at INT DEFAULT 0, kind TEXT DEFAULT 'flow', recipient TEXT DEFAULT '905000000000', reference TEXT UNIQUE, contact_id INT DEFAULT 0, template_id INT DEFAULT 0, template_name TEXT DEFAULT '', template_language TEXT DEFAULT '', category TEXT DEFAULT '', payload TEXT DEFAULT '{}', key_code_id INT DEFAULT 0, wamid TEXT DEFAULT '', error_code TEXT DEFAULT '')",
	'CREATE TABLE whatsapp_templates (id INTEGER PRIMARY KEY, category TEXT)',
	'CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, flow_id INT, version_id INT, context TEXT)',
	"CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, name TEXT, status TEXT)",
	"INSERT INTO ws_flows VALUES (3, 'Remind of the cart', 'live'), (4, 'An old one', 'binned')",
	'CREATE TABLE ws_flow_versions (id INTEGER PRIMARY KEY, graph TEXT)',
	"INSERT INTO orders (id, contact_id, order_date, last_modified_timestamp) VALUES (7, 4, $left, $left), (8, 5, $left, $left)",
	'INSERT INTO order_items (order_id) VALUES (7), (8)',
	"INSERT INTO ws_flow_versions VALUES (2, '" . json_encode(array('nodes' => array(
		array('id' => 'n1', 'kind' => 'sms', 'config' => array('recipient' => 'record_person')),
		array('id' => 'n2', 'kind' => 'sms', 'config' => array('recipient' => 'record_person')),
		array('id' => 'n3', 'kind' => 'sms', 'config' => array('to' => '905000000001')),
		array('id' => 'w1', 'kind' => 'whatsapp', 'config' => array('recipient' => 'record_person')),
	))) . "')",
	"INSERT INTO ws_flow_runs VALUES (30, 3, 2, '" . json_encode(array('event' => 'order.abandoned', 'event_payload' => array('id' => 7))) . "')",
	"INSERT INTO ws_flow_runs VALUES (31, 3, 2, '" . json_encode(array('event' => 'order.completed', 'event_payload' => array('id' => 7))) . "')",
) as $sql) { db($sql); }

foreach ($steps as $step) {
	if (isset($step['sql'])) { db($step['sql']); }
	foreach (array('sms' => 'pg_sms_queue_run', 'whatsapp' => 'pg_whatsapp_queue_run') as $kind => $run) {
		if (isset($step[$kind])) { $answers = $step[$kind]; $both = !empty($step['both']) ? $run : ''; $run(); }
	}
	if (isset($step['mail'])) {
		$mail_answer = $step['answer'] ?? 'sent';
		ws_scheduled_mail(array('ece@example.com'), 'Your cart', 'Text', 'plain_text', false, 'flow:3', function_exists('pg_cart_recovery_flow_mail') ? pg_cart_recovery_flow_mail($step['mail']['context'], 3, $step['mail']['config']) : array());
	}
	if (isset($step['outcome'])) { t_outcome($step['outcome']); }
	if (isset($step['labels'])) { $labels = array_column(pg_cart_recovery_message_labels($step['labels']), 'label'); }
	if (isset($step['restored'])) { pg_cart_recovery_restored($step['restored']); }
	if (isset($step['touch'])) { call_user_func_array('pg_cart_recovery_touch', $step['touch']); }
}

echo json_encode(array('touches' => t_rows('SELECT order_id, channel, source_type, source_id, sent_at, clicked_at FROM cart_recovery_touch ORDER BY id'), 'sent' => $sent, 'mail' => $mail, 'labels' => $labels));
PHP
	);
}
