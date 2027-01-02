<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the automatic reminder's part for customers for
 * tests/erp_overdue_customer_account_test.php and prints what it did as JSON:
 * the real erp_overdue_notify_customers() and everything of notify.php it
 * calls, with the mail, the text message and the database noted down. A
 * process of its own, as the test runner has the real ones.
 *
 * The scene is PHP with $rows, $site and $orders to set.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ORGANIZATION_NAME', 'Shop & Co');
define('EMAIL_ADDRESS', 'site@example.test');

require_once(__DIR__ . '/function_text.php');

$language = 'site';
$did = array();
$orders = array();
$site = array('switch' => 1, 'sender' => 'shop@example.test', 'ready' => true, 'refuse' => array(), 'languages' => array(2 => 'tr'));

function did($what) { $GLOBALS['did'][] = $what; }
function lang($text)
{
	$said = is_array($text) ? preg_replace_callback('/\{var:(\d+)\}/', function ($m) use ($text) { return (string) (((array) $text['vars'])[$m[1] - 1] ?? ''); }, $text['string']) : $text;

	return '[' . $GLOBALS['language'] . '] ' . $said;
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function db($sql) { did(array('db' => $sql)); return true; }
function email($mail) { did(array('email' => $mail)); return !in_array($mail['to'], $GLOBALS['site']['refuse'], true); }
function pg_config_text($name) { return '+1 555 0100'; }
function pg_db_guard_wait_back($seconds) { did(array('wait' => $seconds)); }
function pg_command_line() { return true; }
function erp_overdue_notify_followups_ready() { return $GLOBALS['site']['ready']; }
function erp_overdue_orders($rows) { return $GLOBALS['orders']; }
function erp_overdue_sms_queue($by_account, $now) { did(array('text' => array_map(function ($rows) { return array_column($rows, 'id'); }, $by_account))); return count($by_account); }
function erp_fx_money_currency($row) { return strtoupper((string) $row['currency']); }
function erp_money_out_currency($amount, $currency, $html = true) { return number_format($amount / 100, 2) . ' ' . $currency; }
function erp_document_date($date) { return $date; }
function erp_held_deposit_texts($deposits) { return array_map(function ($amount) { return 'Deposit ' . $amount; }, array_values($deposits)); }
function erp_account_language($id) { return $GLOBALS['site']['languages'][$id] ?? ''; }
function erp_outsider_lang($code, callable $build)
{
	$GLOBALS['language'] = ($code === '') ? 'site' : $code;
	$built = $build();
	$GLOBALS['language'] = 'site';

	return $built;
}
function document($id, $account, $more = array())
{
	return $more + array('id' => $id, 'account_id' => $account, 'title' => 'Account ' . $account, 'full_number' => 'INV-' . $id, 'issue_date' => '2026-01-02', 'effective_due' => '2026-02-01',
		'days' => 40, 'open' => 10000, 'open_base' => 10000, 'money_left' => 10000, 'money_held' => 0, 'own_debt' => 0, 'currency' => 'USD', 'order_id' => 0, 'phase' => 'new', 'notified_at' => 0,
		'customer_notified_at' => 0, 'account_email' => 'account' . $account . '@example.test', 'customer_wanted' => true, 'held_deposits' => array());
}

eval($argv[1]);
define('ERP_OVERDUE_NOTIFY_CUSTOMER', $site['switch']);
define('ECOMMERCE_EMAIL_ADDRESS', $site['sender']);
pg_test_functions_define(array('includes/erp/notify.php' => array('erp_overdue_notify_customers')));
$result = erp_overdue_notify_customers($rows, 1764800000);
echo json_encode(array('result' => $result, 'did' => $did, 'digest' => erp_overdue_notify_table_html($rows, true, false)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
