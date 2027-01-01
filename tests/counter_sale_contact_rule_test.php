<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A counter sale is billed to a contact its maker may open
 * (pg_local_order_contact_scope_sql(), pg_local_order_customer()): the
 * Customer box, the picked customer, POST /orders and the sale's completion.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_counter_sale_contact_rule_is_the_contacts_own()
{
	foreach (array(0, 1, 2) as $role) {
		pg_assert_same('', pg_local_order_contact_scope_sql(array('id' => 5, 'role' => $role), 'c.id'), 'every contact from the manager role up');
	}

	pg_assert_same(' AND (' . pg_contact_owner_sql(5, 'c.id') . ')', pg_local_order_contact_scope_sql(array('id' => '5', 'role' => '3'), 'c.id'), 'the contacts of the groups given to the person');
	pg_assert_same(' AND (' . pg_contact_owner_sql(5, 'c.id') . ')', pg_local_order_contact_scope_sql(array('id' => 5), 'c.id'), 'a row without a role is the user role');
}

/**
 * Runs $body as the counter meets it, with stand-ins for the database: the
 * rep has contacts 1 and 2 in their groups, the manager every contact.
 * Contact 2 has no account and the tax number of account 30, contact 3's.
 */
function counter_sale_contact_rule_run($body)
{
	$file = tempnam(sys_get_temp_dir(), 'pgrule');
	$script = <<<'PHP'
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', $argv[1]);
define('ERP_ENABLED', true);
define('ERP_WALKIN_ACCOUNT_ID', 9);
define('BASE_CURRENCY_CODE', 'EUR');
define('BASE_CURRENCY_SYMBOL', '€');
$GLOBALS['mine'] = array(1, 2);
$GLOBALS['contacts'] = array(
	1 => array('first_name' => 'Ada', 'tax_number' => ''),
	2 => array('first_name' => 'Tom', 'tax_number' => 'de123456789'),
	3 => array('first_name' => 'Eva', 'tax_number' => 'DE123456789'),
);
$account = function ($id, $contact, $number) {
	return array('id' => $id, 'title' => 'Account ' . $id, 'kind' => 'customer', 'status' => 'active', 'tax_number' => $number, 'payment_days' => 45, 'contact_id' => $contact, 'credit_limit' => 100000, 'balance' => 90000, 'city' => 'Bremen', 'phone' => '555 0130', 'email' => '', 'einvoice_user' => 0);
};
$GLOBALS['accounts'] = array(9 => $account(9, 0, ''), 10 => $account(10, 1, ''), 30 => $account(30, 3, 'DE123456789'), 40 => $account(40, 0, '77'));
function escape($text) { return addslashes((string) $text); }
function e($text) { return escape($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function lang($text) {
	if (!is_array($text)) { return $text; }
	$said = $text['string'];
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $var) { $said = str_replace('{var:' . ($i + 1) . '}', $var, $said); }
	return preg_replace('/\{suffix:\d\}/', (string) ($text['suffix'] ?? ''), $said);
}
function pg_trim_letters($text, $letters) { return (string) preg_replace('/\A[' . $letters . ']+|[' . $letters . ']+\z/u', '', (string) $text); }
function waf_table_has_column($table, $column) { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_tax_exempt_offered() { return true; }
function pg_contact_tax_exempt($contact_id, $country, $state, $day, $switched = null, $offered = null) { return (bool) $switched; }
function pg_erp_store_country() { return 'DE'; }
function pg_shop_state() { return ''; }
function get_absolute_time($with) { return date('Y-m-d', $with['timestamp']); }
function pg_contact_heading_name($contact) { return $contact['first_name']; }
function pg_contact_owner_sql($user_id, $column) { return $column . ' IN (group of ' . (int) $user_id . ')'; }
function db_items($sql) {
	if (strpos($sql, 'FROM erp_accounts') === false) { return array(); }
	preg_match("/= '([^']*)'(\s+AND status = 'active')? AND id <> '(\d+)'/", $sql, $m);
	return array_values(array_filter($GLOBALS['accounts'], function ($row) use ($m) { return $row['id'] !== (int) $m[3] && ($m[2] === '' || $row['status'] === 'active') && strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $row['tax_number'])) === $m[1]; }));
}
function db_item($sql) {
	preg_match("/FROM (\w+) WHERE id = '(\d+)'/", $sql, $m);
	$row = ($m[1] === 'contacts') ? ($GLOBALS['contacts'][$m[2]] ?? null) : ($GLOBALS['accounts'][$m[2]] ?? null);
	return $row ? $row + array('id' => (int) $m[2], 'last_name' => '', 'company' => '', 'email_address' => '', 'business_city' => '') : array();
}
function db_value($sql) {
	if (preg_match("/^SELECT COUNT\(\*\) FROM contacts WHERE contacts\.id = '(\d+)' AND \(contacts\.id IN \(group of 8\)\)$/", $sql, $m)) { return (isset($GLOBALS['contacts'][$m[1]]) && in_array((int) $m[1], $GLOBALS['mine'], true)) ? 1 : 0; }
	if (preg_match("/^SELECT contact_id FROM erp_accounts WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['accounts'][$m[1]]['contact_id'] ?? ''; }
	if (strpos($sql, 'erp_credit_counter_mode') !== false) { return $GLOBALS['mode'] ?? 'warn'; }
	if (strpos($sql, 'erp_on_account = 1') !== false) { return 0; }
	if (preg_match("/SELECT payment_days FROM erp_accounts WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['accounts'][$m[1]]['payment_days'] ?? ''; }
	if (preg_match("/SELECT tax_number FROM contacts WHERE id = '(\d+)'/", $sql, $m)) { return $GLOBALS['contacts'][$m[1]]['tax_number'] ?? ''; }
	if (preg_match("/FROM erp_accounts WHERE contact_id = '(\d+)'/", $sql, $m)) {
		foreach ($GLOBALS['accounts'] as $row) { if ($row['contact_id'] === (int) $m[1]) { return $row['id']; } }
	}
	return '';
}
$GLOBALS['contact_accounts'] = array(1 => array(10), 3 => array(30));
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require PG_FUNCTIONS_DIR . '/includes/fn/config_text.php';
require PG_FUNCTIONS_DIR . '/includes/local_sale.php';
local_sale_erp_on();
$_SESSION = array();
$manager = array('id' => 7, 'role' => 2);
$rep = array('id' => 8, 'role' => 3, 'manage_erp' => 1);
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

function test_counter_sale_contact_rule_answers_as_for_an_id_that_is_not_there()
{
	$out = counter_sale_contact_rule_run('
$picked = function ($user, $contact, $account) { $c = pg_local_order_customer($user, $contact, $account); return $c === null ? null : array($c["contact_id"], $c["account_id"]); };
$out["manager"] = array($picked($manager, 3, 0), $picked($manager, 0, 30));
$out["rep"] = array($picked($rep, 1, 0), $picked($rep, 0, 10), $picked($rep, 2, 0), $picked($rep, 0, 40));
$out["outside"] = array($picked($rep, 3, 0), $picked($rep, 0, 30), $picked($rep, 99, 0), $picked($rep, 0, 99));
$said = array();
foreach (array(array(3, 0), array(99, 0), array(0, 30), array(0, 99)) as $ids) { $said[] = local_sale_set_customer($rep, $ids[0], $ids[1]); }
$out["said"] = array_values(array_unique($said, SORT_REGULAR));
$out["kept"] = local_sale_customer();
');

	pg_assert_same(array(array(3, 30), array(3, 30)), $out['manager'] ?? null);
	pg_assert_same(array(array(1, 10), array(1, 10), array(2, 30), array(0, 40)), $out['rep'] ?? null, 'a contact of the rep\'s groups, its account, the account of its tax number, an account of no contact');
	pg_assert_same(array(null, null, null, null), $out['outside'] ?? null);
	pg_assert_same(1, count($out['said'] ?? array()), 'one answer for all four');
	pg_assert_same('That customer could not be found.', $out['said'][0]['message'] ?? null);
	pg_assert_true(array_key_exists('kept', $out) && ($out['kept'] === null), 'nothing is picked');
}

function test_counter_sale_contact_rule_account_of_the_number_shows_its_title_only()
{
	$out = counter_sale_contact_rule_run('
$totals = array("gross" => 20000);
foreach (array("rep" => $rep, "manager" => $manager) as $who => $user) {
	local_sale_set_customer($user, 2, 0);
	$out[$who] = array("billed" => local_sale_billing_account(), "match" => local_sale_render_match($user), "ledger" => pg_local_order_account_open($user, 30) ? "open" : local_sale_render_ledger($user), "credit" => local_sale_credit_note($user, $totals)["html"], "invoice" => local_sale_render_invoice_note($user));
}
local_sale_set_customer($rep, 1, 0);
$out["own"] = array(pg_local_order_account_open($rep, 10), local_sale_credit_note($rep, $totals)["html"]);
$out["others"] = array(pg_local_order_account_open($rep, 40), pg_local_order_account_open($rep, 0), pg_local_order_account_open($rep, 99));
');
	$rep = $out['rep'] ?? array();

	pg_assert_same(30, $rep['billed'] ?? null, 'the books keep one account to a tax number');
	pg_assert_contains('Billed to Account 30, which already has this tax number.</div>', str_replace('<div><button', '</div><div><button', (string) ($rep['match'] ?? '')));
	pg_assert_false(strpos((string) ($rep['match'] ?? 'day'), 'day'), 'no term');
	pg_assert_same('', $rep['ledger'] ?? null, 'no account card');
	pg_assert_contains('past its credit limit', (string) ($rep['credit'] ?? ''), 'that the limit is passed');
	pg_assert_same(0, preg_match('/\d/', strip_tags((string) ($rep['credit'] ?? '1'))), 'and no figure');
	pg_assert_contains('Account 30', (string) ($rep['invoice'] ?? ''));
	pg_assert_contains('The amount is owed on the account.', (string) ($rep['invoice'] ?? ''), 'no due date');

	pg_assert_contains('45 days', (string) ($out['manager']['match'] ?? ''), 'who may open the contact reads the term');
	pg_assert_same('open', $out['manager']['ledger'] ?? null);
	pg_assert_same(1, preg_match('/\d/', strip_tags((string) ($out['manager']['credit'] ?? ''))), 'and the figures');
	pg_assert_contains('Due ', (string) ($out['manager']['invoice'] ?? ''));
	pg_assert_same(true, $out['own'][0] ?? null);
	pg_assert_same(1, preg_match('/\d/', strip_tags((string) ($out['own'][1] ?? ''))), 'the account of a contact of the rep');
	pg_assert_same(array(true, true, false), $out['others'] ?? null, 'of no contact, none, not there');
}

function test_counter_sale_contact_rule_groups_changed_while_the_cart_stood()
{
	$out = counter_sale_contact_rule_run('
$state = function () { $c = local_sale_customer(); return array($c ? $c["contact_id"] : 0, local_sale_customer_left(), local_sale_tax_exempt_switched()); };
$GLOBALS["mine"] = array(1, 2, 3);
local_sale_set_customer($rep, 3, 0); local_sale_set_tax_exempt($rep, true);
local_sale_check_customer($rep); $out["in reach"] = $state();
$GLOBALS["mine"] = array(1, 2);
local_sale_check_customer($rep); $out["gone"] = $state();
$out["said"] = local_sale_complete($rep, array("pay_method" => "cash")); $out["once"] = $state();
$out["then"] = local_sale_account_stands();
$_SESSION = array("ecommerce" => array("local_sale_customer" => array("contact_id" => 0, "account_id" => 30, "label" => "Account 30")));
local_sale_check_customer($rep); $out["account linked meanwhile"] = $state();
local_sale_set_customer($rep, 1, 0); $out["picked again"] = $state();
$_SESSION = array("ecommerce" => array("local_sale_customer" => array("contact_id" => 3, "account_id" => 30, "label" => "Eva")));
local_sale_check_customer($manager); $out["manager"] = $state();
$_SESSION = array(); local_sale_resume($rep, 0, 3, 0, true); $out["new session"] = $state();
$_SESSION = array(); local_sale_resume($rep, 0, 1, 0, true); $out["new session, in reach"] = $state();
$_SESSION = array("ecommerce" => array("local_sale_customer_left" => true)); local_sale_clear_customer(); $out["walk-in chosen"] = $state();
');

	pg_assert_same(array(3, false, true), $out['in reach'] ?? null);
	pg_assert_same(array(0, true, null), $out['gone'] ?? null, 'the exemption goes with its buyer');
	pg_assert_same(false, $out['said']['ok'] ?? null, 'the sale is not completed as a walk-in sale without a word');
	pg_assert_same('The account this sale is billed to changed meanwhile. Check the customer and complete the sale again.', $out['said']['message'] ?? null);
	pg_assert_same(true, $out['said']['customer_changed'] ?? null, 'the box is drawn again');
	pg_assert_same(array(0, false, null), $out['once'] ?? null);
	pg_assert_same(true, $out['then'] ?? null, 'the next press goes on as the screen shows');
	pg_assert_same(array(0, true, null), $out['account linked meanwhile'] ?? null);
	pg_assert_same(array(1, false, null), $out['picked again'] ?? null);
	pg_assert_same(array(3, false, null), $out['manager'] ?? null);
	pg_assert_same(array(0, true, null), $out['new session'] ?? null);
	pg_assert_same(array(1, false, true), $out['new session, in reach'] ?? null);
	pg_assert_same(array(0, false, null), $out['walk-in chosen'] ?? null);
}

function test_counter_sale_contact_rule_is_asked_at_every_door()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_order.php');
	$order = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');

	pg_assert_contains(") . \")\" . pg_local_order_contact_scope_sql(\$user, 'c.id')", str_replace(": '') . \")\"", ") . \")\"", $page), 'the search: every way it finds a contact, and the rule');
	pg_assert_true(strpos($page, 'local_sale_check_customer($user);') < strpos($page, "if (\$request === 'state')"), 'before the screen is drawn or a sale completed');
	pg_assert_contains('local_sale_set_customer($user, ', $page);
	pg_assert_contains('pg_local_order_customer($user, $contact_id, $account_id, $separate)', $api);
	pg_assert_contains("\$reads_accounts && pg_local_order_account_open(\$user, ", $api, 'the rehearsal\'s credit warning');
	pg_assert_contains("\$input['credit_figures'] = \$account_open && ", $order, 'and the completion\'s');
	pg_assert_contains('$phone_of = $account_open ? $customer', $order, 'the order takes no phone from that account');
}

// Two contacts of one person (a member, and the contact an order given without
// signing in made) must not read the same: the sale's days, points and account
// go to the one that is picked.
function test_counter_sale_customer_rows_that_read_the_same_are_told_apart()
{
	$row = function ($id, $label, $sub, $member = '') {
		return array('kind' => 'contact', 'contact_id' => $id, 'account_id' => 0, 'label' => $label, 'sub' => $sub, 'member' => $member);
	};

	$out = pg_local_order_customer_rows_told(array(
		$row(1, 'Ayse Kaya', 'ayse@example.test', 'Q6VX'),
		$row(6, 'Ayse Kaya', 'ayse@example.test'),
		$row(7, 'Ayse Kaya', '', 'ZZ11'),
		$row(8, 'Can Demir', ''),
		$row(9, 'Can Demir', ''),
	));

	pg_assert_same(array(
		'ayse@example.test · ' . lang('Member ID') . ': Q6VX',
		'ayse@example.test · #6',
		'',
		'#8',
		'#9',
	), array_column($out, 'sub'), 'only the rows that read the same say which they are');
	pg_assert_same(array(1, 6, 7, 8, 9), array_column($out, 'contact_id'), 'the rows and their order stay');
	pg_assert_same(array(), array_column($out, 'member'), 'a member number is told where it tells two rows apart');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_order.php');
	pg_assert_contains('$results = pg_local_order_customer_rows_told($results);', $source, 'the Customer box');
}
