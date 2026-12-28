<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs one request to a panel page that asks an outside service: a copy of
 * the page itself in a directory of its own, beside empty files for what it
 * requires and with every function it calls and does not declare answered from
 * here. The session is a real one with a file of its own. While the service
 * is asked, another request of the same browser takes the session if it can.
 * Prints the outcome as JSON after @@RESULT@@.
 *
 * Usage: php outside_call_session_run.php <case> [free|taken|gone] [token]
 *   taken: a lock of the database is held by another request;
 *   gone: the person signs out while the service is asked.
 *
 * Not a test file: tests/outside_call_session_test.php runs it as a process
 * of its own, because the page ends the process.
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
ini_set('display_errors', 'stderr');

$run_account = array('id' => 3, 'name' => 'Shop', 'provider' => 'trendyol', 'status' => 'active', 'credentials' => array('api_key' => 'kept'));
$run_done = array('ok' => true, 'success' => true, 'error' => '');
$run_package = array('mp_account' => $run_account, 'mp_can' => true, 'mp_invoiced_offer' => true, 'mp_invoiced_number_problem' => '',
	'mp_claim_waiting' => array('u1'), 'mp_provider_name' => 'Trendyol', 'mp_webhook_register_problem' => '',
	'mp_sync_package_from_row' => array('remote_status' => 'Picking', 'lines' => array()), 'db_item' => array('id' => 5, 'remote_order_id' => 'R5'));
// The last read of the returns and the questions, as the session keeps it.
$run_last_read = array(3 => array(
	'claims'        => array('read' => 1, 'claims' => array(array('claim_id' => 'c1', 'order_number' => 'R1')), 'more' => false),
	'claim_reasons' => array('read' => 1, 'claim_reasons' => array(array('id' => '7', 'name' => 'Used')), 'more' => false),
	'questions'     => array('read' => 1, 'questions' => array(array('id' => '71', 'waiting' => true, 'product' => 'P')), 'more' => false)));

// page, posted fields, the function that asks the service with its answer,
// and what the page's other functions answer (null when not named).
$run_cases = array(
	'marketplace_read' => array('marketplace_products.php', array('account' => 3, 'mp_action' => 'read'),
		'mp_remote_products_read', array('ok' => true, 'data' => array('done' => false)),
		array('mp_account' => $run_account, 'mp_remote_products_supported' => true, 'mp_remote_products_read_start' => array(0, 1))),
	'marketplace_categories' => array('marketplace_products.php', array('account' => 3, 'mp_action' => 'list_fetch_categories'),
		'mp_categories_refresh', array('ok' => true, 'data' => array('count' => 2)), array('mp_account' => $run_account, 'mp_can' => true)),
	'marketplace_shop_step' => array('marketplace_products.php', array('account' => 3, 'mp_action' => 'shop_remove'),
		'mp_matches_remove', 1, array('mp_account' => $run_account, 'pg_product_rows_pictures_shown' => array())),
	'marketplace_test' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'test'),
		'mp_call', $run_done, array('mp_account' => $run_account)),
	'marketplace_invoice_link' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'invoice_link', 'map_id' => 5, 'invoice_url' => 'https://example.com/i.pdf'),
		'mp_call', $run_done, array('mp_account' => $run_account, 'mp_can' => true, 'mp_invoice_sent_ready' => true, 'db_item' => array('id' => 5, 'remote_order_id' => 'R5', 'order_id' => 9))),
	'mark_invoiced' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'mark_invoiced', 'map_id' => 5, 'invoice_number' => 'I-1'),
		'mp_call', $run_done, $run_package),
	'common_label' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'common_label', 'map_id' => 5, 'boxes' => 1),
		'mp_label_create', $run_done + array('existing' => false, 'pending' => false), $run_package),
	'webhook_register' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'webhook_register'),
		'mp_call', $run_done + array('data' => array('webhook_id' => 'w1')), $run_package),
	'webhook_remove' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'webhook_remove'),
		'mp_call', $run_done, $run_package + array('mp_webhook_dropped' => array())),
	'claims_read' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'claims_read'),
		'mp_call', array('ok' => false, 'error' => 'closed'), $run_package),
	'claim_approve' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'claim_approve', 'claim_id' => 'c1'),
		'mp_call', $run_done, $run_package),
	'claim_reject' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'claim_reject', 'claim_id' => 'c1', 'reason_id' => '7', 'unit_ids' => array('u1')),
		'mp_call', $run_done, $run_package),
	'questions_read' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'questions_read'),
		'mp_call', $run_done + array('data' => array('questions' => array(array('id' => '72')))), $run_package),
	'question_answer' => array('marketplace_settings.php', array('account_id' => 3, 'mp_action' => 'question_answer', 'question_id' => '71', 'answer' => 'Yes'),
		'mp_call', $run_done, $run_package),
	'search_console' => array('search_console.php', array('search_console_action' => 'sync'),
		'pg_gsc_sync', array('ok' => true), array('pg_gsc_schema_ready' => true, 'pg_gsc_linked' => true)),
	'label' => array('shipment_label.php', array('label_request' => 'create-4'),
		'pg_shipment_label_create', $run_done + array('number' => 'N1'),
		array('pg_shipment_labels_ready' => true, 'pg_send_to_url' => '', 'db_value' => 9, 'pg_shipment_label_confirm_names' => array())),
	'label_question' => array('shipment_label.php', array('label_request' => 'create-4'),
		'pg_shipment_label_create', array('ok' => false, 'code' => 'asked_before', 'error' => 'Ask', 'number' => ''),
		array('pg_shipment_labels_ready' => true, 'pg_send_to_url' => '', 'db_value' => 9, 'pg_shipment_label_confirm_names' => array('asked_before' => 'confirm_unclear'))),
	'label_cancel' => array('shipment_label.php', array('label_request' => 'cancel-4'),
		'pg_shipment_label_cancel', $run_done, array('pg_shipment_labels_ready' => true, 'pg_send_to_url' => '', 'db_value' => 9)),
	'label_bulk' => array('shipment_label.php', array('label_request' => 'bulk_create', 'orders' => array(1)),
		'pg_shipment_label_bulk_create', array('created' => 1, 'left' => 0), array('pg_shipment_labels_ready' => true, 'pg_send_to_url' => '')),
	'label_pickup' => array('shipment_label.php', array('label_request' => 'bulk_pickup', 'orders' => array(1)),
		'pg_shipment_label_pickup_request', array('booked' => 1, 'requests' => 1, 'failed' => array(), 'warning' => ''),
		array('pg_shipment_labels_ready' => true, 'pg_send_to_url' => '', 'pg_shipment_label_pickup_input' => array('date' => '', 'from' => '', 'to' => '', 'again' => false))),
	'rates' => array('update_exchange_rates.php', array(),
		'pg_store_currency_rates_refresh', array('wanted' => array('EUR'), 'updated' => 1, 'reached' => true, 'failed' => array(), 'refused' => array(), 'kept' => array()),
		array('validate_user' => array('id' => 7, 'role' => 1))),
	'inbox' => array('erp_inbox.php', array('erp_action' => 'fetch', 'from' => '2026-01-01', 'to' => '2026-01-02'),
		'erp_edoc_inbox_fetch', $run_done + array('found' => 1, 'added' => 1, 'truncated' => false),
		array('validate_erp_access' => true, 'erp_edoc_inbox_provider' => 'isbasi')),
	'accounts_fetch' => array('erp_account_sync.php', array('erp_action' => 'fetch'),
		'erp_edoc_accounts_fetch', $run_done + array('found' => 1, 'added' => 1, 'linked' => 0, 'truncated' => false),
		array('validate_erp_access' => true, 'erp_edoc_accounts_provider' => 'isbasi', 'erp_edoc_info' => array('label' => 'P'), 'erp_edoc_accounts_tabs' => array())),
	'accounts_push' => array('erp_account_sync.php', array('erp_action' => 'bulk_push'),
		'erp_edoc_account_push', $run_done,
		array('validate_erp_access' => true, 'erp_edoc_accounts_provider' => 'isbasi', 'erp_edoc_info' => array('label' => 'P'), 'erp_edoc_accounts_tabs' => array(),
			'erp_edoc_accounts_bulk_ids' => array('card' => array(), 'account' => array(4)))),
	'account_align' => array('erp_account_sync_item.php', array('erp_action' => 'align', 'id' => 6),
		'erp_edoc_account_align', $run_done + array('message' => 'Written'),
		array('validate_erp_access' => true, 'erp_edoc_info' => array('label' => 'P'), 'erp_account' => array('id' => 4),
			'erp_edoc_account_row' => array('id' => 6, 'provider' => 'isbasi', 'status' => 'linked', 'account_id' => 4))),
	'edoc_test' => array('get_erp_edoc_test.php', array('edoc_provider' => 'isbasi', 'format' => 'json'),
		'erp_edoc_test', array('success' => true, 'message' => 'Signed in'),
		array('validate_erp_access' => true, 'erp_edoc_load' => true, 'erp_edoc_info' => array('label' => 'P'), 'erp_edoc_credentials' => array(), 'erp_edoc_fields' => array(), 'erp_edoc_supports' => true)),
	'feed_pull' => array('edit_supplier_feed.php', array('pull_now' => 2),
		'pg_supplier_feed_pull_now', array('result' => 'locked', 'run' => null),
		array('pg_supplier_feed_ready' => true, 'pg_supplier_feed_get' => array('id' => 2, 'name' => 'F', 'secret' => '', 'mapping' => '', 'rules' => ''),
			'pg_supplier_feed_mapping_decode' => array('confirmed' => 1, 'keys' => array()))),
	'whatsapp' => array('messages_templates.php', array('templates_action' => 'whatsapp_refresh'),
		'pg_whatsapp_templates_refresh', $run_done + array('added' => 1, 'changed' => 0, 'removed' => 0), array()),
	'cloudflare' => array('cloudflare.php', array('action' => 'toggle_dev', 'value' => 'on'),
		'pg_curl_run', array('status' => 200, 'body' => '{"success":true}'),
		array('pg_cloudflare_connection' => array('token' => 't', 'zone_id' => 'z'))),
);

$run_case = (string) ($argv[1] ?? '');
$run_lock_mode = (string) ($argv[2] ?? 'free');
$run_lock_taken = ($run_lock_mode === 'taken');
$run_token = (string) ($argv[3] ?? 'form-token');
list($run_page, $run_post, $run_call, $run_answer, $run_answers) = $run_cases[$run_case];
$run_answers += array('validate_user' => array('id' => 7, 'role' => 1, 'username' => 'manager'));
$run_calls = 0;
$run_lock_free = array();
$run_order = array();

$run_root = dirname(dirname(__DIR__)) . '/pinegrap';
$run_directory = sys_get_temp_dir() . '/pg_outside_call_' . getmypid() . '_' . bin2hex(random_bytes(4));
$run_source = (string) file_get_contents($run_root . '/' . $run_page);
mkdir($run_directory, 0700);

// The files the page requires, empty but for the session's own.
preg_match_all("~'(/includes/[a-z0-9_/]+\\.php)'~i", $run_source, $run_files);

foreach (array_merge($run_files[1], array('/init.php', '/liveform.class.php', '/includes/fn/ini_set.php')) as $run_file) {
	if (!is_dir(dirname($run_directory . $run_file))) {
		mkdir(dirname($run_directory . $run_file), 0700, true);
	}

	file_put_contents($run_directory . $run_file, in_array($run_file, array('/includes/fn/session_release.php', '/includes/fn/ini_set.php'), true) ? '<?php require_once(' . var_export($run_root . $run_file, true) . ');' : '');
}

copy($run_root . '/' . $run_page, $run_directory . '/' . $run_page);

define('PG_FUNCTIONS_DIR', $run_directory);

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'URL_SCHEME' => 'https://',
	'HOSTNAME' => 'example.test', 'HOSTNAME_SETTING' => 'example.test', 'USER_ID' => 7, 'USER_LOGGED_IN' => true, 'DB_HOST' => 'h', 'DB_DATABASE' => 'd',
	'ERP_EDOC_ACCOUNTS_BULK' => 20) as $run_name => $run_value) {
	define($run_name, $run_value);
}

require_once($run_root . '/includes/fn/session_install.php');

/**
 * Answers a function the page calls. The one that asks the service notes
 * whether another request gets the session meanwhile, lets it write into it
 * and writes into this one's too.
 */
function outside_call_session_answer($name, $arguments)
{
	if (in_array($name, array('db_value', 'db_item', 'db'), true) && preg_match('/(GET|RELEASE)_LOCK/', (string) $arguments[0], $match)) {
		$GLOBALS['run_order'][] = $match[1];

		return ($match[1] === 'GET') ? ($GLOBALS['run_lock_taken'] ? 0 : 1) : null;
	}

	if ($name === 'validate_token_field') {
		if ($_REQUEST['token'] !== $_SESSION['software']['token']) {
			exit;
		}

		return null;
	}

	if ($name === $GLOBALS['run_call']) {
		$handle = fopen($GLOBALS['run_session_file'], 'r+');
		$free = flock($handle, LOCK_EX | LOCK_NB);
		$GLOBALS['run_calls']++;
		$GLOBALS['run_lock_free'][] = $free;
		$GLOBALS['run_order'][] = 'call';

		if ($free) {
			fseek($handle, 0, SEEK_END);
			fwrite($handle, 'other_request|s:4:"kept";');
			fflush($handle);
			flock($handle, LOCK_UN);
		}

		fclose($handle);

		if ($GLOBALS['run_lock_mode'] === 'gone') {
			unlink($GLOBALS['run_session_file']);
		}

		$_SESSION['software']['late'] = 'written';

		return $GLOBALS['run_answer'];
	}

	return $GLOBALS['run_answers'][$name] ?? null;
}

function lang($text = '') { return is_array($text) ? (string) $text['string'] : (string) $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return addslashes((string) $text); }
function go($url) { exit; }
function pg_connect_flash($kind, $text) { $_SESSION['software']['connect_flash'] = array('kind' => $kind, 'text' => $text); }
function pg_shipment_label_confirm_keep($order_id, $request) { $_SESSION['software']['shipment_label_confirm'] = array('request' => $request); }
function pg_bulk_result_errors($liveform, $errors) {}
function pg_request_unexpected_lists($post, $lists) { return array(); }

class db
{
	public static $con = null;
}

class liveform
{
	private $form;
	public function __construct($form) { $this->form = $form; }
	private function add($text) { $_SESSION['software']['liveforms'][$this->form][0]['notices'][] = $text; }
	public function mark_error($field, $text) { $this->add($text); }
	public function add_error($text) { $this->add($text); }
	public function add_warning($text) { $this->add($text); }
	public function add_notice($text) { $this->add($text); }
	public function assign_field_value($field, $value) { $_SESSION['software']['liveforms'][$this->form][0][$field]['value'] = $value; }
	public function check_form_errors() { return false; }
	public function remove_form() { unset($_SESSION['software']['liveforms'][$this->form]); }
}

// Every other function the page calls and does not declare.
$run_tokens = array_values(array_filter(token_get_all($run_source), function ($token) {
	return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
}));
$run_called = array();
$run_declared = array();

foreach ($run_tokens as $run_index => $run_item) {
	if (!is_array($run_item) || ($run_item[0] !== T_STRING) || (($run_tokens[$run_index + 1] ?? '') !== '(')) {
		continue;
	}

	$run_before = $run_tokens[$run_index - 1] ?? '';
	$run_before = is_array($run_before) ? $run_before[0] : $run_before;

	if ($run_before === T_FUNCTION) {
		$run_declared[$run_item[1]] = true;
	} elseif (!in_array($run_before, array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW), true)) {
		$run_called[$run_item[1]] = true;
	}
}

foreach (array_keys(array_diff_key($run_called, $run_declared)) as $run_name) {
	if (!function_exists($run_name) && (strpos($run_name, 'pg_session_') !== 0)) {
		eval('function ' . $run_name . '(...$arguments) { return outside_call_session_answer(' . var_export($run_name, true) . ', $arguments); }');
	}
}

$_POST = ($run_case === 'rates') ? array() : $run_post + array('token' => $run_token);
$_GET = ($run_case === 'rates') ? array('send_to' => '/pinegrap/view_currencies.php', 'token' => $run_token) : array();
$_REQUEST = $_GET + $_POST;
$_SERVER['REQUEST_METHOD'] = $_POST ? 'POST' : 'GET';
$_SERVER['HTTP_HOST'] = 'example.test';

ini_set('session.save_handler', 'files');
ini_set('session.save_path', $run_directory);
ini_set('session.serialize_handler', 'php');
ini_set('session.use_strict_mode', ($run_lock_mode === 'gone') ? '1' : '0');
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_id('outsidecall');

$run_session_file = $run_directory . '/sess_outsidecall';
file_put_contents($run_session_file, 'sessionusername|' . serialize('manager')
	. 'sessionuserid|' . serialize('7')
	. 'software|' . serialize(array('token' => 'form-token', 'cart' => 'untouched', 'marketplace_read' => $run_last_read)));

ob_start();

register_shutdown_function(function () {
	$output = (string) ob_get_clean();
	$error = error_get_last();
	$failed = $error && in_array($error['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR), true);

	if (session_status() === PHP_SESSION_ACTIVE) {
		session_write_close();
	}

	// Every session left on the disk, then the stored one read back as the
	// next request would.
	$left = count(glob($GLOBALS['run_directory'] . '/sess_*'));
	$_SESSION = array();
	session_id('outsidecall');
	session_start();
	$stored = $_SESSION;
	session_write_close();

	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($GLOBALS['run_directory'], FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

	foreach ($files as $file) {
		$file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
	}

	rmdir($GLOBALS['run_directory']);

	echo '@@RESULT@@' . json_encode(array(
		'error'     => $failed ? strtok($error['message'], "\n") : '',
		'answer'    => json_decode($output, true),
		'calls'     => $GLOBALS['run_calls'],
		'lock_free' => $GLOBALS['run_lock_free'],
		'order'     => $GLOBALS['run_order'],
		'session'   => $stored,
		'left'      => $left,
	));
});

// The session is open, and locked, when the page goes on.
pg_session_install_open();
chdir($run_directory);
set_include_path($run_directory);
include($run_directory . '/' . $run_page);
