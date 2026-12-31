<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A sale staff make to a second person of a firm goes to the firm's account
 * (includes/erp/account_match.php, pg_local_order_customer()): which account
 * that is, the choice of a separate one at the till and through the API, the
 * credit limit it is weighed against, and what a web order says instead. Run
 * in a PHP process of its own against stand-ins for the database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs $body with contacts and accounts to pick from; what it puts in $out.
 */
function erp_firm_second_person_run($body)
{
	$file = tempnam(sys_get_temp_dir(), 'pgfirm');
	$script = <<<'PHP'
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', $argv[1]);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('ERP_ENABLED', true);
define('ERP_WALKIN_ACCOUNT_ID', 9);
define('BASE_CURRENCY_CODE', 'EUR');
define('BASE_CURRENCY_SYMBOL', '€');
$GLOBALS['mode'] = 'warn';
$GLOBALS['order_type'] = 'web';
$GLOBALS['contacts'] = array(
	1 => array('first_name' => 'Ada', 'last_name' => 'Berg', 'company' => 'Nord GmbH', 'tax_number' => 'DE 123.456.789'),
	2 => array('first_name' => 'Tom', 'last_name' => 'Holt', 'company' => 'Nord GmbH', 'tax_number' => 'de123456789'),
	3 => array('first_name' => 'No', 'last_name' => 'Number', 'company' => '', 'tax_number' => ''),
	4 => array('first_name' => 'End', 'last_name' => 'Buyer', 'company' => '', 'tax_number' => '11111111111'),
	5 => array('first_name' => 'Two', 'last_name' => 'Accounts', 'company' => '', 'tax_number' => '12-3456789'),
	6 => array('first_name' => 'Only', 'last_name' => 'Supplier', 'company' => '', 'tax_number' => '7345128907'),
);
$account = function ($id, $contact, $number, $with = array()) {
	return $with + array('id' => $id, 'title' => 'Account ' . $id, 'kind' => 'customer', 'status' => 'active', 'tax_number' => $number, 'payment_days' => 0, 'contact_id' => $contact, 'credit_limit' => 0, 'balance' => 0);
};
$GLOBALS['accounts'] = array(
	10 => $account(10, 1, 'DE123456789', array('payment_days' => 30, 'credit_limit' => 100000, 'balance' => 90000)),
	11 => $account(11, 0, '12-3456789'),
	12 => $account(12, 0, '123456789', array('kind' => 'both')),
	13 => $account(13, 0, '7345128907', array('kind' => 'supplier')),
	14 => $account(14, 0, 'DE123456789', array('status' => 'passive')),
	9 => $account(9, 0, 'DE123456789'),
	15 => $account(15, 0, '11111111111'),
);
function escape($text) { return addslashes((string) $text); }
function e($text) { return escape($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function lang($text) {
	if (!is_array($text)) { return $text; }
	$said = $text['string'];
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $var) { $said = str_replace('{var:' . ($i + 1) . '}', $var, $said); }
	return preg_replace('/\{suffix:\d\}/', (string) ($text['suffix'] ?? ''), $said);
}
function waf_table_has_column($table, $column) { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_contact_heading_name($contact) { return trim($contact['first_name'] . ' ' . $contact['last_name']); }
function db_items($sql) {
	if (strpos($sql, 'FROM erp_accounts') === false) { return array(); }
	preg_match("/= '([^']*)'\s+AND status = 'active' AND id <> '(\d+)'/", $sql, $m);
	return array_values(array_filter($GLOBALS['accounts'], function ($row) use ($m) {
		return $row['status'] === 'active' && $row['id'] !== (int) $m[2] && str_replace(array(' ', '.', '-', '/'), '', strtoupper($row['tax_number'])) === $m[1];
	}));
}
function db_item($sql) {
	preg_match("/FROM (\w+) WHERE id = '(\d+)'/", $sql, $m);
	$row = ($m[1] === 'contacts') ? ($GLOBALS['contacts'][$m[2]] ?? null) : ($GLOBALS['accounts'][$m[2]] ?? null);
	return $row ? $row + array('id' => (int) $m[2], 'email_address' => '', 'business_city' => '') : array();
}
function pg_contact_owner_sql($user_id, $column) { return $column . ' IN (group of ' . (int) $user_id . ')'; }
function db_value($sql) {
	// Every contact is in the operator's groups here (counter_sale_contact_rule_test.php).
	if (strpos($sql, 'SELECT COUNT(*) FROM contacts') === 0) { return 1; }
	if (preg_match("/^SELECT contact_id FROM erp_accounts WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['accounts'][$m[1]]['contact_id'] ?? ''; }
	if (strpos($sql, 'erp_credit_counter_mode') !== false) { return $GLOBALS['mode']; }
	if (strpos($sql, 'erp_on_account = 1') !== false) { return $GLOBALS['pending'] ?? 0; }
	if (strpos($sql, 'SELECT type FROM orders') === 0) { return $GLOBALS['order_type']; }
	if (preg_match("/SELECT tax_number FROM contacts WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['contacts'][$m[1]]['tax_number'] ?? ''; }
	if (preg_match("/FROM erp_accounts WHERE contact_id = '(\d+)'/", $sql, $m)) {
		foreach ($GLOBALS['accounts'] as $row) { if ($row['contact_id'] === (int) $m[1]) { return $row['id']; } }
	}
	return '';
}
$GLOBALS['contact_accounts'] = array(1 => array(10));
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require PG_FUNCTIONS_DIR . '/includes/fn/config_text.php';
require PG_FUNCTIONS_DIR . '/includes/local_sale.php';
local_sale_erp_on();
$_SESSION = array();
$manager = array('id' => 7, 'role' => 3, 'manage_erp' => 1);
$cashier = array('id' => 8, 'role' => 3);
$out = array();
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho json_encode(\$out);");
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode((string) end($output), true);
	pg_assert_true(is_array($result), 'the run answers: ' . substr(implode("\n", $output), 0, 600));

	return is_array($result) ? $result : array();
}

function test_erp_firm_second_person_is_sold_to_the_firms_account()
{
	$out = erp_firm_second_person_run('foreach (array(1, 2, 3, 4, 5, 6) as $id) { $c = pg_local_order_customer($manager, $id, 0); $out[] = array($c["contact_id"], $c["account_id"], $c["match_id"]); }');

	pg_assert_same(array(1, 10, 0), $out[0] ?? null, 'the first person has the account');
	pg_assert_same(array(2, 10, 10), $out[1] ?? null, 'the second is sold to it and stays the contact; the walk-in and the passive account do not count');
	pg_assert_same(array(3, 0, 0), $out[2] ?? null, 'no number');
	pg_assert_same(array(4, 0, 0), $out[3] ?? null, 'the final consumer\'s number');
	pg_assert_same(array(5, 0, 0), $out[4] ?? null, 'two accounts of one number');
	pg_assert_same(array(6, 0, 0), $out[5] ?? null, 'a supplier account sells nothing');
}

function test_erp_firm_second_person_separate_account_at_the_till()
{
	$out = erp_firm_second_person_run('
$state = function () { $c = local_sale_customer(); return array($c["account_id"], $c["separate"], local_sale_billing_account(), local_sale_price_account()); };
local_sale_set_customer($manager, 2, 0); $out["picked"] = $state();
$out["cashier"] = array(local_sale_set_separate($cashier, true)["ok"], $state());
$out["chosen"] = array(local_sale_set_separate($manager, true)["ok"], $state());
$out["stands"] = local_sale_account_stands();
$out["html"] = local_sale_render_match($manager);
$_SESSION = array(); local_sale_resume($manager, 0, 2, 0, false, true); $out["resumed"] = $state();
$_SESSION = array(); local_sale_resume($cashier, 0, 2, 0, false, true); $out["cashier resumed"] = $state();
local_sale_set_separate($manager, true); local_sale_set_separate($manager, false); $out["back"] = $state();
$GLOBALS["accounts"][10]["status"] = "passive"; $out["closed"] = array(local_sale_account_stands(), $state());
');

	pg_assert_same(array(10, false, 10, 10), $out['picked'] ?? null, 'the firm\'s account, its prices too');
	pg_assert_same(array(false, array(10, false, 10, 10)), $out['cashier'] ?? null, 'only who may open accounts chooses');
	pg_assert_same(array(true, array(0, true, 0, 0)), $out['chosen'] ?? null, 'list prices, and the invoice opens the contact\'s own');
	pg_assert_same(true, $out['stands'] ?? null, 'the choice is not taken back as the sale completes');
	pg_assert_contains('data-sale-separate="0"', (string) ($out['html'] ?? ''), 'the way back is offered');
	pg_assert_same(array(0, true, 0, 0), $out['resumed'] ?? null, 'a new session keeps the choice');
	pg_assert_same(array(10, false, 10, 10), $out['cashier resumed'] ?? null);
	pg_assert_same(array(10, false, 10, 10), $out['back'] ?? null);
	pg_assert_same(array(false, array(0, false, 0, 0)), $out['closed'] ?? null, 'an account closed meanwhile is said, not billed');
}

function test_erp_firm_second_person_who_reads_the_account()
{
	$out = erp_firm_second_person_run('
local_sale_set_customer($manager, 2, 0);
$line = array(array("agreed" => true));
$out = array(local_sale_render_match($manager), local_sale_render_match($cashier), local_sale_agreed_text($line, $cashier));');

	pg_assert_contains('Account 10', $out[0] ?? '', 'named');
	pg_assert_contains('30 days', $out[0] ?? '', 'with its term');
	pg_assert_contains('Open a separate account', $out[0] ?? '');
	pg_assert_contains('firm&#039;s existing account', $out[1] ?? '');

	foreach (array($out[1] ?? 'Account', $out[2] ?? 'Account') as $text) {
		pg_assert_false(strpos($text, 'Account 10'), 'no name');
		pg_assert_false(strpos($text, 'day'), 'no term');
		pg_assert_false(strpos($text, 'data-sale-separate'), 'no choice');
	}
}

function test_erp_firm_second_person_credit_limit_before_the_sale()
{
	$body = '
$GLOBALS["mode"] = "%s";
function firm_check($user, $contact, $method, $total, $with = array()) {
	$c = pg_local_order_customer($user, $contact, 0);
	$credit = pg_local_order_credit($c["account_id"], pg_local_order_owed($method, $total, $with["split"] ?? null), local_sale_can_erp($user), erp_credit_counter_mode());
	return array($credit["text"] !== "", $credit["block"], $credit["key"], (bool) preg_match("/\d/", $credit["text"]));
}
$out = array(
	firm_check($manager, 1, "later", 10001), firm_check($manager, 2, "later", 10001),
	firm_check($manager, 2, "later", 10000), firm_check($manager, 2, "cash", 99999),
	firm_check($manager, 2, "split", 20000, array("split" => array("parts" => array(array("amount" => 5000), array("amount" => 4000))))),
	firm_check($cashier, 2, "later", 10001));';

	foreach (array('warn' => false, 'block' => true) as $mode => $block) {
		$out = erp_firm_second_person_run(sprintf($body, $mode));

		pg_assert_same(array(true, $block, '10-10001', true), $out[0] ?? null, $mode . ': the first person');
		pg_assert_same($out[0] ?? 0, $out[1] ?? null, $mode . ': the second meets the same');
		pg_assert_same(false, $out[2][0] ?? null, 'the limit reached exactly');
		pg_assert_same(false, $out[3][0] ?? null, 'paid in cash, nothing stays owed');
		pg_assert_same('10-11000', $out[4][2] ?? null, 'what the parts leave');
		pg_assert_same(array(true, $block, '10-10001', false), $out[5] ?? null, 'a cashier reads no figure');
	}
}

function test_erp_firm_second_person_credit_answers_by_the_mode_it_is_given()
{
	$account = array('credit_limit' => 1000, 'balance' => 600);
	$answer = function ($pending, $owed, $mode, $with = array()) use ($account) {
		return pg_local_order_credit_answer($with + $account, $pending, $owed, $mode)['answer'];
	};

	pg_assert_same('', $answer(0, 400, 'block'), 'reached exactly');
	pg_assert_same('warn', $answer(0, 401, 'warn'));
	pg_assert_same('refuse', $answer(0, 401, 'block'));
	pg_assert_same('refuse', $answer(1, 400, 'block'), 'orders on account not invoiced yet count, as at checkout');
	pg_assert_same('', $answer(0, 0, 'block', array('balance' => 5000)), 'nothing stays owed');
	pg_assert_same('', $answer(0, 9999, 'block', array('credit_limit' => 0)), 'no limit');
}

function test_erp_firm_second_person_credit_is_asked_before_the_claim()
{
	$order = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	$claim = strpos($order, "UPDATE orders SET status = 'complete', type = 'local'");

	pg_assert_true(strpos($order, "\$input['billing_account_id'] = ") < $claim, 'the account is named');
	pg_assert_true(strpos($order, 'erp_credit_lock(') < $claim, 'two sales wait for each other');
	pg_assert_contains("array('code' => 'credit_limit'", $order);
	pg_assert_contains('erp_account_id = \'" . (int) $account_id . "\'', $order, 'the order names the account every paper reads');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');
	pg_assert_contains('credit_seen: state.creditKey', $script, 'the screen says which warning it showed');
	pg_assert_contains("body.append('cart_separate', state.customer.separate ? 1 : 0);", $script, 'and the choice');
}

function test_erp_firm_second_person_through_the_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');

	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');

	pg_assert_contains('pg_local_order_customer($user, $contact_id, $account_id, $separate)', $code, 'the till\'s own rule and choice');
	pg_assert_true(strpos($code, "api_require_scope('erp:write')") < strpos($code, 'pg_local_order_open('), 'who may open accounts');
	pg_assert_contains("'credit_figures'   => \$reads_accounts", $code, 'figures only to a key that reads accounts');
	pg_assert_same(null, api_local_sale_account(array('id' => 7, 'role' => 3), 10, false), 'no name without erp:read');

	$refused = api_local_sale_refusal(array('code' => 'credit_limit', 'message' => 'Past the limit'), array(), 'later');
	pg_assert_same(array(422, 'credit_limit', 'payment_method'), array($refused['status'], $refused['code'], $refused['field']));

	$answer = api_local_sale_present(array('total' => 1, 'method' => 'later', 'receipts' => array(), 'warnings' => array(), 'account' => array('id' => 10, 'title' => 'Nord', 'payment_days' => 30), 'existing_account' => true), null);
	pg_assert_same(array(10, true), array($answer['account']['id'], $answer['existing_account']), 'the answer carries the account used');
}

function test_erp_firm_second_person_web_order_is_only_pointed_out()
{
	$out = erp_firm_second_person_run('
$GLOBALS["accounts"][20] = $account(20, 2, "DE123456789", array("title" => "Tom Holt"));
$order = array("id" => 5, "contact_id" => 2, "erp_account_id" => 0);
$out["opened"] = erp_order_shared_number_note($order, null);
$out["billed elsewhere"] = erp_order_shared_number_note(array("erp_account_id" => 10) + $order, null);
$out["page"] = erp_account_shared_number_html($GLOBALS["accounts"][20]);
$out["alone"] = erp_account_shared_number_html($GLOBALS["accounts"][13]);
$GLOBALS["order_type"] = "local"; $out["counter"] = erp_order_shared_number_note($order, null);
$GLOBALS["order_type"] = "web"; unset($GLOBALS["accounts"][20]); $out["to open"] = erp_order_shared_number_note($order, null);
');

	pg_assert_contains('Tom Holt', $out['opened']['text'] ?? '');
	pg_assert_contains('Account 10', $out['opened']['text'] ?? '', 'the other account is named');
	pg_assert_true(in_array('edit_erp_account.php?id=10', array_column($out['opened']['links'] ?? array(), 'url'), true), 'with a link');
	pg_assert_true(array_key_exists('billed elsewhere', $out) && ($out['billed elsewhere'] === null), 'an account someone chose');
	pg_assert_contains('edit_erp_account.php?id=10', $out['page'] ?? '');
	pg_assert_same('', $out['alone'] ?? null);
	pg_assert_true(array_key_exists('counter', $out) && ($out['counter'] === null), 'staff saw it as they sold');
	pg_assert_contains('Account 10', $out['to open']['text'] ?? '', 'said before the account is opened too');

	// The web order's own writer never matches.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
	$start = (int) strpos($source, 'function erp_account_for_contact(');
	pg_assert_false(strpos(substr($source, $start, 2500), 'erp_account_match'), 'a visitor may type another firm\'s number');
}
