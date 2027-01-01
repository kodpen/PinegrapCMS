<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends the e-mail box of a flow's run about bought access that ends soon in
 * a process of its own: the box's action is made and carried out by the real
 * functions, over records given by the test, and the mail and the result the
 * run keeps are read back. Not a test file: a test requires it.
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
 * @param array $world last_day (of the access now, null for none), sold
 *                     (whether an order still gives it), account (whether it
 *                     is there), held, subscribed (counts), readable (the
 *                     owner's right to the order), language (of the order),
 *                     config (the box's settings beside its texts)
 * @return array|null mail (null when none went), result, not_due, person,
 *                    context
 */
function pg_test_flow_mail_access_run(array $world)
{
	return pg_test_php_run('$world = ' . var_export($world, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
define('WS_STEP_TRIGGER', 'trigger');
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
$world += array('last_day' => '2027-05-10', 'sold' => true, 'account' => true, 'held' => 0, 'subscribed' => 0, 'readable' => true, 'language' => '', 'config' => array());
$mail = null;
$held = null;

function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text['vars'] ?? array()) as $at => $value) { $text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']); } return $text['string']; }
function e($text) { return addslashes((string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function db_item($sql) {
	global $world;
	if (strpos($sql, 'FROM order_items') !== false) { return array('order_date' => 1, 'order_number' => 'R-3', 'legal_acceptance' => $world['language'], 'product_id' => 8, 'short_description' => 'Yoga course', 'enabled' => '1'); }
	if (strpos($sql, 'FROM user') !== false) { return $world['account'] ? array('user_id' => 11, 'user_email' => 'account@example.com', 'user_contact' => 21, 'first_name' => 'Ada', 'last_name' => 'L') : null; }
	if (strpos($sql, 'FROM orders') !== false) { return array('email' => 'billing@example.com', 'contact_id' => 5, 'type' => ''); }
	if (strpos($sql, 'FROM contacts') !== false) { return array('email' => 'contact@example.com', 'contact_id' => 21, 'first_name' => 'Ada', 'last_name' => 'L'); }
	throw new Exception('db_item: ' . $sql);
}
function db_value($sql) {
	global $world;
	if (strpos($sql, 'SELECT aclfolder.expiration_date FROM aclfolder') !== false) { return $world['last_day']; }
	if (strpos($sql, 'FROM aclfolder') !== false) { return $world['held']; }
	if (strpos($sql, 'FROM subscriptions') !== false) { return $world['subscribed']; }
	if (strpos($sql, 'recurring_profile_enabled') !== false) { return 0; }
	if (strpos($sql, 'SELECT legal_acceptance') !== false) { return $world['language']; }
	throw new Exception('db_value: ' . $sql);
}
function pg_user_enabled_sql() { return ''; }
function pg_schema_has() { return true; }
function pg_subscriptions_ready() { return true; }
function pg_order_access_folder_and_above($id) { return array((int) $id); }
function pg_order_folder_access_bought_lines($user, $folder) { global $world; return $world['sold'] ? array(array('order_id' => 3, 'order_item_id' => 30, 'quantity' => 1, 'private_days' => 30)) : array(); }
function pg_order_line_title_sql() { return 'products.short_description'; }
function pg_stock_web_sql() { return 'products.inventory_quantity'; }
function pg_order_legal_acceptance_read($json) { return array('language' => (string) $json); }
function pg_tr_served_languages() { return array('de'); }
function pg_customer_rhythm_product_available() { return true; }
function pg_customer_rhythm_link_url($lines) { return 'https://shop.example/reorder.php?p=' . $lines[0]['product_id']; }
function pg_subscription_running_names($user_id, $product_ids) { return array(); }
function get_absolute_time($p) { global $held; return date('Y-m-d', $p['timestamp']) . '/' . $held; }
function pg_auto_campaign_translated() { return false; }
function pg_tr_script_url($url) { return $url; }
function pg_tr_data_text($text) { return $text; }
function pg_tr_language() { return ''; }
function pg_site_lang($build) { return pg_tr_hold_language('', $build); }
function pg_tr_hold_language($code, $build) { global $held; $before = $held; $held = $code; $out = $build(); $held = $before; return $out; }
function pg_order_cancellation_mails_customer($row) { return true; }
function pg_email_one_spelling($text) { return $text; }
function pg_person_name() { return 'Ada L'; }
function pg_contact_of_address($email) { return 0; }
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_flow.php');
function pg_withdrawal_flow_url() { return ''; }
function ws_step_record_get_read($owner, $kind, $id) { global $world; return ((($kind === 'order') && $world['readable']) || ($kind === 'contact')) ? array('id' => $id) : null; }
function ws_scheduled_fill($text, $context) { return $text; }
function ws_scheduled_fill_cut($text, $limit) { return $text; }
function ws_scheduled_text_limits() { return array('email_subject' => 250, 'email_body' => 20000); }
function ws_scheduled_mail($to, $subject, $body) { global $mail; $mail = array('to' => $to, 'subject' => $subject, 'body' => $body); return count($to); }
function prepare_form_data_for_output($value, $type, $html) { return $html ? h($value) : $value; }

// The real functions of a file, but those stood in for above.
$read = function ($file, $names = array()) use ($pg_dir) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/' . $file . '.php'));
	$source = (string) preg_replace('/^\s*require_once\(.*$/m', '', $source);
	preg_match_all('/^function (\w+)\(.*?^\}/ms', $source, $found, PREG_SET_ORDER);

	foreach ($found as $function) {
		if (!function_exists($function[1]) && (!$names || in_array($function[1], $names, true))) {
			eval($function[0]);
		}
	}
};
$read('workspace/flow_mail_person');
$read('workspace/flow_mail_campaign');
$read('workspace/flow_mail_fields');
$read('workspace/flow_mail_fields_access');
$read('workspace/scheduled', array('ws_scheduled_do'));
$read('workspace/watch', array('ws_events_record_of'));
$read('fn/access_ending_mails');
$read('fn/mail', array('replace_variables', 'pg_auto_campaign_unless_named', 'pg_auto_campaign_order_language', 'pg_mail_body_ended', 'pg_mail_merge_contact_fields'));
function ws_flow_run_context($run) { return json_decode($run['context'], true); }

$owner = array('id' => 1, 'role' => 0);
$payload = array('user_id' => 11, 'folder_id' => 5, 'folder_name' => 'Yoga', 'last_day' => '2027-05-10', 'days_before' => 7, 'order_id' => 3, 'order_number' => 'R-3');
$run = array('id' => 9, 'subject_type' => 'order', 'subject_id' => 3, 'started_at' => 1, 'context' => json_encode(array('event' => 'access.ending', 'event_payload' => $payload)));
$config = $world['config'] + array('recipient' => 'record_person', 'to' => 'staff@example.com', 'page_id' => 0, 'bcc' => '', 'subject' => 'Soon [[^^access_buy_url^^||no link]]',
	'body' => '^^access_product^^ until ^^access_last_day^^ buy=[[^^access_buy_url^^||none]] for ^^access_name^^');
$person = ($config['recipient'] === 'record_person') ? ws_flow_mail_person($owner, $run) : array();
$out = array('mail' => null, 'result' => null, 'not_due' => '', 'person' => $person, 'context' => $run['context']);

if (($person['error'] ?? '') === '') {
	$action = ws_flow_mail_campaign_action(array('type' => 'email', 'to' => array(($person['email'] ?? '') ?: $config['to'])) + $config, $config, $owner, $run, array('trigger' => $payload), $person);
	$out['not_due'] = $action['not_due'];
	$out['result'] = ($action['not_due'] === '') ? ws_scheduled_do($owner, array(), $action, array('flow' => array('id' => 3))) : null;
	$out['mail'] = $mail;
}

echo json_encode($out);
PHP
	);
}
