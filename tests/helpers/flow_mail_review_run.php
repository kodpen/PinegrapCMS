<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends the e-mail box of a flow's run about an order ready to be reviewed
 * in a process of its own: the box's action is made and carried out by the
 * real functions, over an order given by the test, and the mail and the
 * result the run keeps are read back. Not a test file: a test requires it.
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
 * @param array $world order (status, billing_email_address, bought; null for
 *                     a gone one), left (the items not reviewed), readable
 *                     (the owner's right to the order), reviews (the site
 *                     takes them), page (its product page), refunded,
 *                     returned (every parcel came back), shipped, numbered (a
 *                     parcel has a number), disabled (addresses whose account
 *                     is), language (of the order), config (the box's
 *                     settings beside its recipient)
 * @return array|null mail (null when none went), result, not_due, person,
 *                    context
 */
function pg_test_flow_mail_review_run(array $world)
{
	return pg_test_php_run('$world = ' . var_export($world, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
define('PATH', '/');
define('WS_STEP_TRIGGER', 'trigger');
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
$mail = null;
$held = '';

function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text['vars'] ?? array()) as $at => $value) { $text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']); } return $text['string']; }
function e($text) { return addslashes((string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function db_item($sql) {
	global $world;
	if (strpos($sql, 'AS bought') !== false) { return $world['order']; }
	if (strpos($sql, 'FROM orders') !== false) { return $world['order'] ? array('email' => $world['order']['billing_email_address'], 'contact_id' => 9, 'type' => '') : null; }
	// The contact of the order's number: somebody else's since.
	if (strpos($sql, 'FROM contacts') !== false) { return array('email' => 'today@example.com', 'contact_id' => 9, 'first_name' => 'Kim', 'last_name' => 'Example'); }
	throw new Exception('db_item: ' . $sql);
}
function db_value($sql) {
	global $world;
	if (strpos($sql, 'FROM shipping_tracking_numbers') !== false) { return $world['numbered'] ? '1' : ''; }
	throw new Exception('db_value: ' . $sql);
}
function encode_url_path($path) { return rawurlencode($path); }
function pg_reviews_ready() { global $world; return $world['reviews']; }
function pg_review_bought_sql() { return '(1 = 1)'; }
function pg_sw_catalog_detail_page_name($id) { global $world; return $world['page']; }
function pg_review_request_targets($order_id) { global $world; return $world['left']; }
function pg_review_request_targets_left($order_id, $targets) { return $targets; }
function pg_return_order_fully_refunded($order_id) { global $world; return $world['refunded']; }
function pg_shipment_order_returned($order_id) { global $world; return $world['returned']; }
function pg_shipment_correction_state_read($order_id) { global $world; return array('shipped' => $world['shipped'], 'delivered' => false); }
function pg_comment_mail_accounts($ids, $addresses) { return $addresses; }
function pg_comment_address_disabled($address, $accounts) { global $world; return ($accounts === array($address)) && in_array($address, $world['disabled'], true); }
function pg_auto_campaign_translated() { return false; }
function pg_auto_campaign_lang($order_id, $build) { global $world; return pg_tr_hold_language($world['language'], $build); }
function pg_tr_script_url($url) { return $url; }
function pg_tr_data_text($text) { global $held; return ($held === 'de') ? $text . ' (de)' : $text; }
function pg_site_lang($build) { return pg_tr_hold_language('', $build); }
function pg_tr_hold_language($code, $build) { global $held; $before = $held; $held = $code; $out = $build(); $held = $before; return $out; }
function pg_order_cancellation_mails_customer($row) { return true; }
function pg_email_one_spelling($text) { return $text; }
function pg_person_name() { return 'Deniz Example'; }
function pg_contact_of_address($email) { return 0; }
function pg_withdrawal_flow_url() { return ''; }
function ws_step_record_get_read($owner, $kind, $id) { global $world; return ($world['readable'] && $world['order']) ? array('id' => $id) : null; }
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
$read('workspace/flow_mail_fields_review');
$read('workspace/scheduled', array('ws_scheduled_do'));
$read('workspace/watch', array('ws_events_record_of'));
$read('fn/mail', array('replace_variables', 'pg_auto_campaign_unless_named', 'pg_mail_body_ended', 'pg_mail_merge_contact_fields'));
$read('fn/reviews', array('pg_review_request_url', 'pg_review_request_links', 'pg_review_request_fields'));
$read('fn/email_campaign_send', array('pg_email_campaign_account_disabled'));
function ws_flow_run_context($run) { return json_decode($run['context'], true); }

$owner = array('id' => 1, 'role' => 0);
$payload = array('id' => 12, 'order_number' => '1012');
$run = array('id' => 9, 'subject_type' => 'order', 'subject_id' => 12, 'started_at' => 1, 'context' => json_encode(array('event' => 'order.review_due', 'event_payload' => $payload)));
$config = $world['config'] + array('recipient' => 'record_person', 'to' => 'staff@example.com', 'subject' => '', 'body' => '', 'page_id' => 0, 'bcc' => '');
$person = ($config['recipient'] === 'record_person') ? ws_flow_mail_person($owner, $run) : array();
$action = ws_flow_mail_campaign_action(array('type' => 'email', 'to' => array(($person['email'] ?? '') ?: $config['to'])) + $config, $config, $owner, $run, array('trigger' => $payload), $person);
$result = ($action['not_due'] === '') ? ws_scheduled_do($owner, array(), $action, array('flow' => array('id' => 3))) : null;

echo json_encode(array('mail' => $mail, 'result' => $result, 'not_due' => $action['not_due'], 'person' => $person, 'context' => $run['context']));
PHP
	);
}
