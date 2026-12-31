<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The places that go from a contact number to an ERP account, or from an
 * order to one, follow includes/fn/contact_account.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/account_card_write_run.php');

/**
 * Runs code over the accounts of account_card_write_run.php, with orders and
 * the functions named beside them.
 *
 * @param string   $code      PHP that echoes one JSON value
 * @param string[] $functions function => its file
 * @return mixed null without SQLite
 */
function _contact_account_readers_run($code, array $functions = array())
{
	return pg_test_account_card_write_run(<<<'PHP'
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, contact_id INTEGER, order_date INTEGER, status TEXT DEFAULT 'complete', erp_account_id INTEGER DEFAULT 0, erp_invoice_id INTEGER DEFAULT 0, erp_invoiced_outside INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '')");
$pdo->exec("ALTER TABLE erp_accounts ADD COLUMN kind TEXT DEFAULT 'customer'");
$pdo->exec("ALTER TABLE erp_accounts ADD COLUMN status TEXT DEFAULT 'active'");
$pdo->exec("ALTER TABLE erp_accounts ADD COLUMN language TEXT DEFAULT ''");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, account_id INTEGER, kind TEXT, amount INTEGER, doc_date TEXT)");
function db_values($sql) { $rows = erp_query($sql); return $rows ? $rows->fetchAll(PDO::FETCH_COLUMN) : array(); }
function pg_schema_has($table, $column = null) { return true; }
function pg_contact_since_all() { global $since; return $since; }
function pg_contact_since_sql($table, $contacts, $alias = '', $keep = '') {
	global $since;
	$name = ($alias === '') ? $table : $alias;
	$day = ($table === 'orders') ? 'order_date' : 'created_at';
	$sql = '';
	foreach (($contacts === null) ? $since : pg_contact_since_list((array) $contacts) as $id => $at) {
		$sql .= " AND NOT (COALESCE($name.contact_id, 0) = $id AND COALESCE($name.$day, 0) <= $at)";
	}
	return $sql;
}

PHP
		. 'foreach (' . var_export($functions, true) . ' as $name => $file) {
	if (preg_match(\'/^function \' . $name . \'\(.*?^}$/ms\', str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . \'/\' . $file)), $found)) {
		eval(str_replace("require_once(PG_FUNCTIONS_DIR . \'/includes/erp/bootstrap.php\');", "", $found[0]));
	}
}
' . $code);
}

function _contact_account_readers_check($expected, $code, array $functions, $message = '')
{
	$got = _contact_account_readers_run($code, $functions);

	if ($got !== null) {
		pg_assert_same($expected, $got, $message);
	}
}

// Contact 1 has the number since 500: 20 is older, 22 newer; $more adds rows.
function _contact_account_readers_rows($card, $more = '')
{
	return '$pdo->exec("INSERT INTO erp_accounts (id, contact_id, created_at) VALUES (20, 1, 100), (22, 1, 501)' . $more . '"); $pdo->exec("UPDATE contacts SET erp_account_id = ' . $card . ' WHERE id = 1"); $since = array(1 => 500); ';
}

// An account is opened for whoever made the order, today's holder alone.
function test_contact_account_readers_accounts_opened_for_the_orders()
{
	$functions = array('erp_accounts_unlinked_contacts_sql' => 'includes/erp/accounts.php');
	$ask = 'echo json_encode(array_map("intval", db_values(erp_accounts_unlinked_contacts_sql("DISTINCT orders.contact_id") . " ORDER BY 1")));';
	$orders = function ($rows) { return '$pdo->exec("INSERT INTO orders (contact_id, order_date) VALUES ' . $rows . '"); '; };

	_contact_account_readers_check(array(1, 2), $orders('(1, 400), (2, 400), (3, 400)') . $ask, $functions, 'numbers never given again');
	_contact_account_readers_check(array(2), '$since = array(1 => 500); ' . $orders('(1, 400), (1, 500), (2, 400)') . $ask, $functions, 'orders up to the day of the number open none');
	_contact_account_readers_check(array(1), '$since = array(1 => 500); ' . $orders('(1, 400), (1, 501)') . $ask, $functions, 'one made after it does');
}

// The form for a new account, filled from a contact and an order.
function test_contact_account_readers_the_form_of_a_new_account()
{
	$functions = array('erp_account_form_prefill' => 'includes/erp/accounts.php');
	$stubs = 'function erp_account_data_from_contact($id) { return array("title" => "Contact " . $id, "city" => "", "contact_id" => $id); }
		function erp_account_data_names_only($data) { return $data; }
		function erp_account_data_with_order($data, $order, $contact_id) { return array("city" => $order["billing_city"]) + $data; } ';
	$ask = function ($at) { return '$order = array("contact_id" => 1, "order_date" => ' . $at . ', "billing_city" => "Bursa"); echo json_encode(array_map(function ($all) use ($order) { $data = erp_account_form_prefill(1, $order, $all, true); return is_array($data) ? $data["title"] : null; }, array(true, false)));'; };

	_contact_account_readers_check(array('Contact 1', 'Contact 1'), $stubs . $ask(400), $functions, 'a number never given again');
	_contact_account_readers_check(array('Contact 1', 'Contact 1'), $stubs . '$since = array(1 => 500); ' . $ask(501), $functions, 'an order after the day of the number');
	_contact_account_readers_check(array(null, null), $stubs . '$since = array(1 => 500); ' . $ask(400), $functions, 'one before it, whoever looks');
	_contact_account_readers_check(array(null, null), $stubs . _contact_account_readers_rows(22) . $ask(400), $functions, 'one that has its account');

	pg_assert_contains('erp_account_form_prefill(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_account.php'), 'the screen fills the form with it');
}

// The list of accounts shows the contact pg_contact_of_account() answers.
function test_contact_account_readers_the_contact_in_the_list()
{
	$functions = array('pg_erp_account_list_from' => 'includes/fn/erp_account_list.php');
	$ask = '$shown = array(); $told = array();
		foreach (db_items("SELECT erp_accounts.id, contacts.id AS live FROM " . pg_erp_account_list_from() . " ORDER BY erp_accounts.id") as $row) { $shown[$row["id"]] = (int) $row["live"]; }
		foreach (array_keys($shown) as $id) { $told[$id] = pg_contact_of_account($id); }
		echo json_encode(array($shown, $shown === $told));';

	_contact_account_readers_check(array(array('8' => 0, '9' => 3, '20' => 0, '22' => 1), true), _contact_account_readers_rows(22) . $ask, $functions, 'the card names the newer one');
	_contact_account_readers_check(array(array('8' => 0, '9' => 3, '20' => 1, '22' => 1), true), _contact_account_readers_rows(20) . $ask, $functions, 'the card names the older one');
	_contact_account_readers_check(array(array('8' => 0, '9' => 3, '20' => 0, '22' => 1), true), _contact_account_readers_rows(0) . $ask, $functions, 'a silent card, one newer');
	_contact_account_readers_check(array(array('8' => 0, '9' => 3, '20' => 0, '22' => 0, '23' => 0), true), _contact_account_readers_rows(0, ', (23, 1, 900)') . $ask, $functions, 'a silent card, two newer');
	_contact_account_readers_check(array(array('8' => 0, '9' => 3, '20' => 0, '22' => 0), true), _contact_account_readers_rows(0) . '$since = array(); ' . $ask, $functions, 'a silent card, no day');
	_contact_account_readers_check(array(array('8' => 0, '9' => 3, '20' => 1, '22' => 1), true), _contact_account_readers_rows(22) . '$since = array(); ' . $ask, $functions, 'a number never given again');
}

// The opening balance an order may be part of is that of its own account.
function test_contact_account_readers_the_opening_balance_of_an_order()
{
	$functions = array('erp_openings_dates' => 'includes/fn/erp_openings.php', 'erp_opening_covers_order' => 'includes/fn/erp_openings.php');
	$open = function ($rows) { return '$pdo->exec("INSERT INTO erp_account_transactions (account_id, kind, amount, doc_date) VALUES ' . $rows . '"); '; };
	$ask = function ($at) { return '$order = array("contact_id" => 1, "erp_account_id" => 0, "order_date" => ' . $at . '); echo json_encode(array(erp_opening_covers_order($order, erp_openings_dates()), erp_opening_covers_order($order, erp_openings_dates(0, 1))));'; };
	$today = $open("(22, 'opening', 5, '2026-02-01')");

	_contact_account_readers_check(array('2026-02-01', '2026-02-01'), _contact_account_readers_rows(22) . $today . $ask(600), $functions, 'an order of today\'s holder');
	_contact_account_readers_check(array('', ''), _contact_account_readers_rows(22) . $today . $ask(400), $functions, 'an older one is not in their balance');
	_contact_account_readers_check(array('2026-01-01', '2026-01-01'), _contact_account_readers_rows(22) . $today . $open("(20, 'opening', 5, '2026-01-01')") . $ask(400), $functions, 'but in that of the account it had then');
	_contact_account_readers_check(array('2026-02-01', '2026-02-01'), _contact_account_readers_rows(22) . '$since = array(); ' . $today . $ask(400), $functions, 'a number never given again');
}

/**
 * The account each state of a contact's card leads to: state => rows and the
 * account, 0 for none.
 */
function _contact_account_readers_states()
{
	return array(
		'the card names one of two newer' => array(_contact_account_readers_rows(23, ', (23, 1, 900)'), 23),
		'the card names an older one' => array(_contact_account_readers_rows(20), 20),
		'a silent card, one newer' => array(_contact_account_readers_rows(0), 22),
		'a silent card, two newer' => array(_contact_account_readers_rows(0, ', (23, 1, 900)'), 0),
		'a silent card, no day' => array(_contact_account_readers_rows(0) . '$since = array(); ', 0),
		'a number never given again' => array(_contact_account_readers_rows(20) . '$since = array(); ', 20),
	);
}

function test_contact_account_readers_the_member_s_account()
{
	foreach (_contact_account_readers_states() as $state => $case) {
		_contact_account_readers_check(array($case[1], 0), $case[0] . 'define("ERP_ENABLED", true); function pg_buyer() { return array("contact_id" => 1, "signed_in" => true); }
			$before = state(); $account = pg_erp_member_account(); echo json_encode(array($account["id"] ?? 0, ($before === state()) ? 0 : 1));',
			array('pg_erp_member_account' => 'includes/fn/ecommerce.php'), $state);
	}
}

// The terms stand for the account they are read of.
function test_contact_account_readers_the_agreed_price()
{
	foreach (_contact_account_readers_states() as $state => $case) {
		_contact_account_readers_check($case[1], $case[0] . 'define("ERP_ENABLED", true); define("ERP_STOREFRONT_ACCOUNT_PRICES", true);
			$pdo->exec("CREATE TABLE products (id INTEGER, gift_card INTEGER, selection_type TEXT)"); $pdo->exec("INSERT INTO products VALUES (5, 0, \'\')");
			function erp_account_price_terms($account_id, $product_id) { return $account_id; }
			function erp_storefront_price($list, $terms) { return array("source" => "account", "price" => $terms); }
			echo json_encode((int) pg_subscription_agreed_price(1, 5, 1000));',
			array('pg_subscription_agreed_price' => 'includes/fn/subscription_customer_price.php'), $state);
	}
}

// Each account's language is its own number here.
function test_contact_account_readers_the_language_of_a_mail()
{
	foreach (_contact_account_readers_states() as $state => $case) {
		_contact_account_readers_check($case[1] ? 'l' . $case[1] : '', $case[0] . '$pdo->exec("UPDATE erp_accounts SET language = \'l\' || id");
			function pg_tr_source_language() { return "en"; }
			function pg_tr_served_languages() { return array("de"); }
			function pg_outside_mail_last_order($person) { return ""; }
			function pg_outside_mail_language_pick($page, $order, $account, $source, $served) { return $account; }
			echo json_encode(pg_outside_mail_language(array("contact_id" => 1)));',
			array('pg_outside_mail_language' => 'includes/fn/outside_mail_language.php'), $state);
	}
}

// The day of an order decides whose it is, so it is read with its contact.
function test_contact_account_readers_an_order_is_read_with_its_day()
{
	$asks = '/\b(?:pg_contact_account_of_order|erp_order_invoice_account_id|erp_account_for_contact|erp_account_data_for_contact|erp_order_no_account_key|erp_order_tax_number_difference|erp_auto_invoice_buyer_tax_number|erp_store_credit_order_accounts|erp_api_order_invoice_check|erp_invoice_order_facts|erp_order_flow_invoice_buyer|erp_order_shared_number_note|erp_opening_covers_order)\(/';
	$seen = 0;
	$without = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$source = ($file->getExtension() === 'php') ? (string) file_get_contents($file->getPathname()) : '';

		foreach (preg_match($asks, $source) ? preg_split('/^(?=function )/m', str_replace("\r", '', $source)) : array() as $part) {
			if (!preg_match($asks, $part) || !preg_match_all('/\bSELECT\s([^;]*?)\sFROM\s+orders\b/s', $part, $reads)) {
				continue;
			}

			foreach ($reads[1] as $columns) {
				$whole = preg_match('/^(?:orders\.)?\*/', trim($columns));
				$seen += $whole || (strpos($columns, 'contact_id') !== false) ? 1 : 0;

				if (!$whole && (strpos($columns, 'contact_id') !== false) && (strpos($columns, 'order_date') === false)) {
					$without[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1)) . ': ' . (preg_match('/^function (\w+)/', $part, $name) ? $name[1] : '');
				}
			}
		}
	}

	pg_assert_true($seen > 5, 'the reads are found: ' . $seen);
	pg_assert_same(array(), $without);
}

// An order whose account a person has to name still waits for its invoice.
function test_contact_account_readers_such_an_order_is_still_counted()
{
	$functions = array('erp_order_billable_statuses' => 'includes/erp/order_bridge.php', 'erp_order_billable_sql' => 'includes/erp/order_bridge.php');

	foreach (array('erp_order_outside_sql', 'erp_order_sent_again_sql', 'erp_order_before_books_sql', 'erp_order_to_invoice_sql', 'erp_order_has_buyer_sql', 'erp_order_to_invoice_counts') as $name) {
		$functions[$name] = 'includes/erp/books_start.php';
	}

	$functions['pg_privacy_orders_to_invoice_sql'] = 'includes/fn/privacy_open_books.php';
	$ask = '$facts = erp_order_kept_out_facts(); $pdo->exec("ALTER TABLE orders ADD COLUMN order_number TEXT"); $pdo->exec("INSERT INTO orders (id, contact_id, order_date) VALUES (1, 1, 400), (2, 1, 600)");
		echo json_encode(array(erp_order_to_invoice_counts()["waiting"], array_map("intval", array_column(db_items(pg_privacy_orders_to_invoice_sql("orders.id > 0", $facts)), "id"))));';
	$facts = 'function erp_order_kept_out_facts() { return array("start" => 0, "outside" => true, "resent" => true); } ';

	_contact_account_readers_check(array(2, array(1, 2)), $facts . '$since = array(1 => 500); ' . $ask, $functions, 'no account at all');
	_contact_account_readers_check(array(2, array(1, 2)), $facts . _contact_account_readers_rows(22, ', (21, 1, 200)') . $ask, $functions, 'two that carried the number then');
}

// The lists of orders to invoice and to deliver: an earlier holder's order
// stays in them and takes nothing from the card of today's.
function test_contact_account_readers_the_lists_of_open_orders()
{
	$functions = array('erp_order_billable_statuses' => 'includes/erp/order_bridge.php', 'erp_order_billable_sql' => 'includes/erp/order_bridge.php',
		'erp_order_has_buyer_sql' => 'includes/erp/books_start.php', 'erp_waybill_open_orders' => 'includes/erp/waybill_addresses.php',
		'erp_waybill_open_orders_take' => 'includes/erp/waybill_addresses.php', 'pg_erp_order_invoice_list_from' => 'includes/fn/erp_order_invoice_list.php');
	$ask = 'function waf_table_has_column($table, $column) { return false; }
		function erp_waybill_goods_line_sql() { return "1 = 1"; }
		function erp_waybill_addresses_read_many($ids) { return array(); }
		foreach (array("first_name", "last_name", "company", "business_country") as $name) { $pdo->exec("ALTER TABLE contacts ADD COLUMN $name TEXT DEFAULT \'\'"); }
		foreach (array("order_number", "billing_first_name", "billing_last_name", "billing_country", "billing_company", "billing_email_address") as $name) { $pdo->exec("ALTER TABLE orders ADD COLUMN $name TEXT DEFAULT \'\'"); }
		$pdo->exec("CREATE TABLE erp_waybills (order_id INTEGER, status TEXT)");
		$pdo->exec("CREATE TABLE order_items (order_id INTEGER, saved_for_later INTEGER)");
		$pdo->exec("UPDATE contacts SET company = \'Card \' || id");
		$pdo->exec("INSERT INTO orders (id, contact_id, order_date) VALUES (1, 1, 400), (2, 1, 600), (3, 2, 400), (4, 0, 400)");
		$pdo->exec("INSERT INTO order_items VALUES (1, 0), (2, 0), (3, 0), (4, 0)");
		echo json_encode(array(
			array_column(db_items("SELECT orders.id, COALESCE(contacts.company, \'\') AS company FROM " . pg_erp_order_invoice_list_from() . " WHERE " . erp_order_has_buyer_sql() . " ORDER BY orders.id"), "company", "id"),
			array_column(array_reverse(erp_waybill_open_orders(10)["orders"]), "contact_company", "id")));';
	$all = array(1 => 'Card 1', 2 => 'Card 1', 3 => 'Card 2');
	$earlier = array(1 => '') + $all;

	// The orders of the delivery notes come the newest first, then by id.
	$sorted = function ($code) { return str_replace('echo json_encode(array(', 'echo json_encode(array_map(function ($list) { ksort($list); return $list; }, array(', substr($code, 0, -2)) . '));'; };

	_contact_account_readers_check(array($all, $all), $sorted($ask), $functions, 'numbers never given again');
	_contact_account_readers_check(array($earlier, $earlier), '$since = array(1 => 500); ' . $sorted($ask), $functions, 'an order up to the day of the number');

	pg_assert_contains("contacts.id = orders.contact_id\" . pg_contact_since_sql('orders', null)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_invoice.php'), 'the picker asks too');
}

// The card of a proposed change: the contact the account had by the account's
// own day, the one it is to have by the day of the proposal.
function test_contact_account_readers_the_card_of_a_proposed_change()
{
	$functions = array('ws_change_ea_entry' => 'includes/workspace/change_erp_account.php');
	$stubs = 'function ws_change_ea_load() { return true; }
		function ws_change_ea_scope($viewer, $id) { return "all"; }
		function pg_contact_since_holds($id, $at) { return (pg_contact_since($id) === 0) || ($at > pg_contact_since($id)); }
		function erp_account_data_from_contact($id) { return array("title" => "Contact " . $id); } ';
	$ask = function ($account, $from, $to, $at) {
		return '$row = array("record_id" => ' . $account . ', "created_at" => ' . $at . '); $entry = ws_change_ea_entry(array(), "contact_id", array("from" => array(' . $from . '), "to" => array(' . $to . ')), array("from" => "x", "to" => "y", "html" => "tag"), array("contact:' . $to . '" => array("url" => "u")), $row);
			echo json_encode(array($entry["from"], $entry["to"], $entry["html"]));';
	};

	_contact_account_readers_check(array('Contact 3', 'Contact 1', 'tag'), $stubs . $ask(9, 3, 1, 400), $functions, 'numbers never given again');
	_contact_account_readers_check(array('Contact 1', 'Contact 2', 'tag'), $stubs . _contact_account_readers_rows(22) . $ask(22, 1, 2, 600), $functions, 'the account of the present holder');
	_contact_account_readers_check(array('#1', 'Contact 2', 'tag'), $stubs . _contact_account_readers_rows(22) . $ask(20, 1, 2, 600), $functions, 'an older account');
	_contact_account_readers_check(array('#1', 'Contact 2', 'tag'), $stubs . _contact_account_readers_rows(22) . '$pdo->exec("UPDATE erp_accounts SET contact_id = 2 WHERE id = 20"); ' . $ask(20, 1, 2, 600), $functions, 'an older account that has the new contact by now');
	_contact_account_readers_check(array('Contact 1', 'Contact 2', 'tag'), $stubs . _contact_account_readers_rows(22) . '$pdo->exec("UPDATE erp_accounts SET contact_id = 2 WHERE id = 22"); ' . $ask(22, 1, 2, 600), $functions, 'a newer one that has');
	_contact_account_readers_check(array('Contact 3', '#1', ''), $stubs . '$since = array(1 => 500); ' . $ask(9, 3, 1, 400), $functions, 'a proposal older than the number\'s day');
	_contact_account_readers_check(array('Contact 3', 'Contact 1', 'tag'), $stubs . '$since = array(1 => 500); ' . $ask(9, 3, 1, 501), $functions, 'one made after it');
}
