<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends the e-mail box of a flow's run about a subscription, a left cart or
 * store credit in a process of
 * its own: the box's action is made and carried out by the real functions,
 * over records given by the test, and the mail and the result the run keeps
 * are read back. Not a test file: a test requires it.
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
 * @param array $world event, payload; row (subscriptions, null for a gone
 *                     one), item (false for a gone first order), newest (its
 *                     newest event), told (its told events, latest first: kind,
 *                     amount, detail), moved (its newest event about the day of
 *                     a delivery), account (the account's address), contact
 *                     (the contact's address, null for none), readable (the
 *                     owner's right to the order), language (of the orders),
 *                     config (the box's settings beside its recipient);
 *                     subject (the run's record, a contact when not given);
 *                     cart (a left cart's row, null for a gone one), again
 *                     (its contact's number was given again), empty, lapsed,
 *                     ordered, called_off, disabled (what stops a reminder);
 *                     card (a store credit card's row, null for a gone one)
 * @return array|null mail (null when none went), result, action, person,
 *                    languages (each the texts were built in)
 */
function pg_test_flow_mail_fields_run(array $world)
{
	return pg_test_php_run('$world = ' . var_export($world, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ENCRYPTION_KEY', 'invented-key');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('WS_STEP_TRIGGER', 'trigger');
define('DATE_FORMAT', 'month_day');
$world += array('row' => null, 'item' => true, 'newest' => null, 'told' => array(), 'moved' => '', 'account' => '', 'contact' => null, 'readable' => true, 'language' => '', 'config' => array(), 'subject' => array('contact', 5), 'cart' => null, 'again' => false, 'empty' => false, 'lapsed' => false, 'ordered' => false, 'called_off' => false, 'disabled' => false, 'card' => null, 'idle' => false);
define('ECOMMERCE', true);
define('PG_CREDIT_EXPIRING_DAYS', 7);
$mail = null;
$held = null;
$languages = array();

function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text['vars'] ?? array()) as $at => $value) { $text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']); } return $text['string']; }
function e($text) { return addslashes((string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function db_item($sql) {
	global $world;
	if (strpos($sql, 'FROM subscriptions') !== false) { return $world['row']; }
	if (strpos($sql, 'orders.reference_code') !== false) { return $world['cart']; }
	if (strpos($sql, 'FROM gift_cards') !== false) { return $world['card']; }
	if (strpos($sql, 'FROM contacts') !== false) { return ($world['contact'] === null) ? null : array('email' => $world['contact'], 'contact_id' => 5, 'first_name' => 'Deniz', 'last_name' => 'Example'); }
	if (strpos($sql, 'FROM orders') !== false) { return array('email' => 'billing@example.com', 'contact_id' => 0, 'type' => ''); }
	if (strpos($sql, 'SELECT kind, amount, detail FROM subscription_events') === 0) { return $world['told'][0] ?? null; }
	throw new Exception('db_item: ' . $sql);
}
function db_value($sql) {
	global $world;
	if (strpos($sql, 'SELECT order_id FROM subscriptions') === 0) { return $world['row']['order_id'] ?? null; }
	if (strpos($sql, 'SELECT PRODUCT_NAME') === 0) { return 'Coffee box'; }
	if (strpos($sql, 'SELECT order_number') === 0) { return 'R-1042'; }
	if (strpos($sql, 'SELECT status FROM orders') === 0) { return 'complete'; }
	if (strpos($sql, 'SELECT user.user_email') === 0) { return $world['card']['user_email'] ?? null; }
	if (strpos($sql, 'SELECT orders.id FROM orders WHERE') === 0) { return $world['empty'] ? null : 7; }
	if (strpos($sql, 'SELECT id FROM email_campaigns') === 0) { return $world['called_off'] ? 1 : null; }
	throw new Exception('db_value: ' . $sql);
}
function db_items($sql) {
	global $world;
	if (strpos($sql, 'SELECT amount, detail FROM subscription_events') === 0) { return $world['told']; }
	throw new Exception('db_items: ' . $sql);
}
function pg_subscription_change_io() { global $world; return array('read' => function ($id) use ($world) { return array('told' => $world['told']) + $world['row']; }); }
function pg_subscription_vat_idle_read($ids) { global $world; return array_fill_keys($ids, array('profile' => $world['idle'], 'cards' => $world['idle'])); }
function pg_subscription_price_comparable($row) { return true; }
function pg_subscription_price_reached($row, $line, $at) { return true; }
function pg_subscription_skip_amount_text($row, $at) { return ''; }
function pg_subscription_with_skip_facts_sql($id) { return 'SELECT s.* FROM subscriptions AS s WHERE s.id = ' . (int) $id; }
function pg_contact_since_of($table, $id, $contact_id) { return (int) $contact_id; }
function pg_contact_since_rows($table, $rows) { global $world; if ($world['again']) { $rows[0]['contact_id'] = 0; } return $rows; }
function pg_cart_left_ordered_since($order) { global $world; return $world['ordered']; }
function pg_abandoned_order_lines_sql($active) { return '1 = 1'; }
function pg_order_item_active_sql() { return ''; }
function pg_abandoned_order_places_lapsed($id) { global $world; return $world['lapsed']; }
function pg_email_campaign_account_disabled($action, $email) { global $world; return $world['disabled']; }
function pg_credit_ready() { return true; }
function pg_credit_mail_content($id) { global $world; return $world['card'] ? array('card' => $world['card'], 'fields' => pg_credit_mail_fields(array('left' => '12.50', 'last_day' => 'May 3', 'account_url' => 'https://shop.example/account'))) : null; }
function pg_subscriptions_ready() { return true; }
function pg_subscription_product_name_sql() { return 'PRODUCT_NAME'; }
function pg_subscription_renewal_first_order($row) { global $world; return $world['item'] ? array('order' => array(), 'item' => array('quantity' => 2), 'vat' => array('id' => 'DE123')) : null; }
function pg_subscription_last_events($ids, $kinds) { global $world; if (strpos($kinds, 'skip_taken_back') !== false) { return array($ids[0] => array('kind' => $world['moved'])); } return $world['newest'] ? array($ids[0] => $world['newest']) : array(); }
function pg_subscription_account_email($row) { global $world; return $world['account']; }
function pg_subscription_mail_order_id($row, $order_id) { return $order_id ?: $row['order_id']; }
function pg_subscription_operator_next_charge($row) { return (int) ($row['next_charge_at'] ?? 0); }
function pg_auto_campaign_order_language($id) { global $world; return $world['language']; }
function pg_auto_campaign_translated() { return false; }
function pg_encryption_key_own() { return ENCRYPTION_KEY; }
function pg_tr_script_url($url) { return $url; }
function pg_tr_data_text($text) { return $text; }
function pg_tr_language() { return ''; }
function pg_site_lang($build) { return pg_tr_hold_language('', $build); }
function pg_tr_hold_language($code, $build) { global $held, $languages; $before = $held; $held = $code; $languages[] = $code; $out = $build(); $held = $before; return $out; }
function pg_money_figure($amount, $currency) { return number_format($amount, 2, '.', ''); }
function pg_order_cancellation_mails_customer($row) { return true; }
function pg_email_one_spelling($text) { return $text; }
function pg_person_name() { return 'Deniz Example'; }
function pg_contact_of_address($email) { return 0; }
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_flow.php');
function pg_withdrawal_flow_url() { return ''; }
function ws_step_record_get_read($owner, $kind, $id) { global $world; return ($world['readable'] || (($kind === 'contact') && !$world['card'])) ? array('id' => $id) : null; }
function ws_scheduled_fill($text, $context) { return $text; }
function ws_scheduled_fill_cut($text, $limit) { return $text; }
function ws_scheduled_text_limits() { return array('email_subject' => 250, 'email_body' => 20000); }
function ws_scheduled_mail($to, $subject, $body) { global $mail; $mail = array('to' => $to, 'subject' => $subject, 'body' => $body); return count($to); }
function prepare_form_data_for_output($value, $type, $html = true) { global $held; return ($type === 'date' && $value !== '') ? $value . '/' . $held : ($html ? h($value) : $value); }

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
$read('workspace/flow_mail_fields_subscription');
$read('workspace/flow_mail_fields_cart');
$read('workspace/flow_mail_fields_credit');
$read('fn/store_credit_mails', array('pg_credit_mail_fields', 'pg_credit_mail_field_meanings'));
$read('fn/store_credit_mail_not_due', array('pg_credit_expiring_not_due'));
$read('fn/store_credit', array('pg_credit_card_open'));
$read('workspace/scheduled', array('ws_scheduled_do'));
$read('workspace/watch', array('ws_events_record_of'));
$read('fn/mail', array('replace_variables', 'pg_auto_campaign_unless_named', 'pg_mail_body_ended', 'pg_mail_merge_contact_fields'));
$read('fn/subscription_renewal', array('pg_subscription_mail_fields', 'pg_subscription_card_url', 'pg_subscription_card_token', 'pg_subscription_price_mail_fields', 'pg_subscription_price_notices', 'pg_subscription_price_changes', 'pg_subscription_price_open_notices', 'pg_subscription_price_on', 'pg_subscription_price_next_change'));
$read('fn/subscription_line', array('pg_subscription_price_told_sql'));
$read('fn/subscription_customer_price', array('pg_subscription_price_before'));
$read('fn/subscription_own_currency', array('pg_subscription_own_notices'));
$read('fn/subscription_vat', array('pg_subscription_notice_parts', 'pg_subscription_notice_reason_text'));
$read('fn/subscription_vat_other', array('pg_subscription_notice_reason_of'));
$read('fn/subscription_change', array('pg_subscription_change_told', 'pg_subscription_change_due', 'pg_subscription_change_mail_fields'));
$read('fn/subscription_skip', array('pg_subscription_skip_moved_text'));
$read('fn/subscriptions_account', array('pg_subscription_customer_confirm_url'));
$read('fn/subscription_card_account', array('pg_subscription_card_unknown_text'));
function ws_flow_run_context($run) { return json_decode($run['context'], true); }

$owner = array('id' => 1, 'role' => 0);
$run = array('id' => 9, 'subject_type' => $world['subject'][0], 'subject_id' => $world['subject'][1], 'started_at' => 1, 'context' => json_encode(array('event' => $world['event'], 'event_payload' => $world['payload'])));
$config = $world['config'] + array('recipient' => 'record_person', 'to' => 'staff@example.com', 'subject' => '', 'body' => '', 'page_id' => 0, 'bcc' => '');
$person = ($config['recipient'] === 'record_person') ? ws_flow_mail_person($owner, $run) : array();
$action = ws_flow_mail_campaign_action(array('type' => 'email', 'to' => array(($person['email'] ?? '') ?: $config['to'])) + $config, $config, $owner, $run, array('trigger' => $world['payload']), $person);
$result = ($action['not_due'] === '') ? ws_scheduled_do($owner, array(), $action, array('flow' => array('id' => 3))) : null;

echo json_encode(array('mail' => $mail, 'result' => $result, 'not_due' => $action['not_due'], 'person' => $person, 'languages' => $languages, 'context' => $run['context']));
PHP
	);
}
