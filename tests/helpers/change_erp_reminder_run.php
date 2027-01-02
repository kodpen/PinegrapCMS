<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs a scene over one account's payment reminder for
 * tests/workspace_change_erp_reminder_test.php, or over a card of many
 * accounts' for tests/workspace_bulk_reminders_test.php, and prints it as
 * JSON: the real change_erp_reminder.php and the overdue run's own writer,
 * over documents kept in memory, with the mail and the lock noted down. A
 * process of its own, as the test runner has the real ones.
 *
 * The scene is PHP with $GLOBALS['account'] (['many'] by id for a card), ['documents'], ['mailed'] and
 * ['site'] to set; it returns a value.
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
define('PG_ERP_ENTRY', true);
define('ORGANIZATION_NAME', 'Shop & Co');

require_once(__DIR__ . '/function_text.php');

$account = array('id' => 5, 'title' => 'ABC Ltd', 'email' => 'buyer@example.test', 'phone' => '+1 555 0123', 'overdue_notify_customer' => 1);
$many = array();
$mailed = 0;
$site = array('ready' => true, 'sender' => 'shop@example.test', 'locked' => false, 'refuse' => false);
$did = array();
// The rows of orders the invoices are of, by id, and the paid counter sales the run leaves out first.
$orders = array();
$counter = array();

function document($id, $open, $more = array())
{
	return $more + array('id' => $id, 'account_id' => 5, 'title' => 'ABC Ltd', 'direction' => 'sales', 'full_number' => 'INV-' . $id, 'issue_date' => '2026-01-02', 'effective_due' => '2026-02-01', 'days' => 3, 'open' => $open,
		'open_base' => $open, 'money_left' => $open, 'money_held' => 0, 'own_debt' => 0, 'currency' => 'USD', 'order_id' => 0, 'phase' => 'new', 'account_email' => 'buyer@example.test',
		'customer_wanted' => true, 'held_deposits' => array());
}

$documents = array(document(1, 10000), document(2, 2550));

function did($what) { $GLOBALS['did'][] = $what; }
function lang($text)
{
	return is_array($text) ? preg_replace_callback('/\{var:(\d+)\}/', function ($m) use ($text) { return (string) (((array) $text['vars'])[$m[1] - 1] ?? ''); }, $text['string']) : $text;
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function prepare_form_data_for_output($value, $type) { return $value; }
function pg_config_text($name) { return ''; }
function pg_db_guard_wait_back($seconds) {}
function pg_command_line() { return true; }
function pg_cron_claim($name, $seconds) { did('claim ' . $name); return !$GLOBALS['site']['locked']; }
function pg_cron_release($name) { did('release ' . $name); }
function ws_change_log($text) { did('log ' . $text); }
function ws_erp_money_out($amount, $currency) { return number_format($amount / 100, 2) . ' ' . $currency; }

// The mail server and the stamp it leaves.
function email($mail)
{
	did(array('to' => $mail['to'], 'body' => trim(preg_replace('/\s+/', ' ', strip_tags($mail['body'])))));

	return !$GLOBALS['site']['refuse'];
}
function db($sql)
{
	did('stamp');
	$GLOBALS['mailed'] = time();

	return true;
}

function erp_account($id) { return $GLOBALS['many'] ? ($GLOBALS['many'][$id] ?? null) : $GLOBALS['account']; }
function erp_account_language($id) { return ''; }
function erp_outsider_lang($code, callable $build) { return $build(); }
function erp_overdue_notify_followups_ready() { return $GLOBALS['site']['ready']; }
function erp_overdue_notify_sender() { return $GLOBALS['site']['sender']; }
function erp_overdue_customers_mailed_at($ids) { return is_array($GLOBALS['mailed']) ? array_intersect_key($GLOBALS['mailed'], array_flip($ids)) : ($GLOBALS['mailed'] ? array(5 => $GLOBALS['mailed']) : array()); }
function erp_overdue_notify_candidates($now, $account_id, $every)
{
	did('candidates ' . $account_id . ' ' . var_export($every, true));

	$found = array('new' => array(), 'snoozed' => array(), 'covered' => array());

	foreach ($GLOBALS['documents'] as $row) {
		if (!$account_id || ($row['account_id'] === $account_id)) {
			$found[$row['phase']][] = $row;
		}
	}

	return $found;
}
function erp_aging_invoices($direction, $as_of, $filters)
{
	return array_values(array_filter(array_merge($GLOBALS['documents'], $GLOBALS['counter']), function ($row) use ($filters) { return $row['account_id'] === $filters['account_id']; }));
}
function erp_overdue_orders($rows) { return array_values(array_intersect_key($GLOBALS['orders'], array_flip(array_column($rows, 'order_id')))); }
function erp_fx_money_currency($row) { return strtoupper((string) $row['currency']); }
function erp_money_out_currency($amount, $currency, $html = true) { return number_format($amount / 100, 2) . ' ' . $currency; }
function erp_document_date($date) { return $date; }
function erp_held_deposit_texts($deposits) { return array(); }

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php');
// The ERP's own bootstrap reads the database; its reminder stands here.
$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
$file = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');", '', $file);
pg_test_functions_define(array('includes/erp/notify.php' => array('erp_overdue_notify_customer', 'erp_overdue_money_owed', 'erp_overdue_unpaid_documents', 'erp_overdue_cancelled_orders', 'erp_overdue_asked_of_customer', 'erp_overdue_notify_enabled', 'erp_overdue_customer_address', 'erp_overdue_money_lines')));
eval(substr($file, strlen('<?php')));

// Of a card of many: its rows' check, by the same reader.
define('WS_BULK_CREATE_MAX', 200);
$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');
eval(substr(str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');"), '', $file), strlen('<?php')));

function db_items($sql)
{
	preg_match('/IN \(([\d,]+)\)/', $sql, $m);

	return array_values(array_intersect_key((strpos($sql, 'FROM orders') !== false) ? $GLOBALS['orders'] : $GLOBALS['many'], array_flip(explode(',', $m[1]))));
}
// As ws_changes_input() names an order to an asker who may see it.
function ws_changes_input($changes)
{
	$read = ws_erp_reminder_read($changes[0]['id'], true);

	return ($read['why'] !== '') ? array('ok' => false, 'error' => 'changes[0]: ' . $read['why'])
		: array('ok' => true, 'error' => '', 'rows' => array(array('fields' => ws_erp_reminder_fill(array('id' => $changes[0]['id']), array()))));
}
// An account with one overdue invoice, of 100.00 an id.
function many($id, $more = array(), $document = array())
{
	$GLOBALS['many'][$id] = $more + array('id' => $id, 'title' => 'Account ' . $id, 'email' => 'a' . $id . '@example.test', 'phone' => '', 'overdue_notify_customer' => 1);
	$account = $GLOBALS['many'][$id];
	$GLOBALS['documents'][] = document($id, 10000 * $id, $document + array('account_id' => $id, 'title' => $account['title'], 'account_email' => $account['email'], 'customer_wanted' => !empty($account['overdue_notify_customer']), 'days' => $id));
}
function bulk($bulk) { return ws_bulk_reminders_input(array('id' => 1), $bulk + array('type' => 'erp_account', 'action' => 'update', 'operation' => 'run', 'value' => 'remind')); }

// The card as ws_changes_check() keeps it, through JSON as the table does.
function card() { return json_decode(json_encode(ws_erp_reminder_fill($GLOBALS['account'], array())), true); }
function press($fields) { return ws_erp_reminder_send(5, (array) (array_column($fields, 'seen', 'name')['reminder'] ?? array())); }
function shown($fields) { return array_map(function ($row) { return $row['label'] . ': ' . $row['to']; }, ws_erp_reminder_rows($fields)); }
function mails() { return array_values(array_filter($GLOBALS['did'], 'is_array')); }

$scene = $argv[1];
define('ERP_ENABLED', strpos($scene, '/* off */') === false);
define('ERP_OVERDUE_NOTIFY_DAYS', 10);
define('ERP_OVERDUE_NOTIFY_PANEL', true);
define('ERP_OVERDUE_NOTIFY_CUSTOMER', strpos($scene, '/* automatic */') !== false);
$out = eval($scene);
echo json_encode(array('out' => $out, 'did' => $did), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
