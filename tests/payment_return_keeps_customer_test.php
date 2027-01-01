<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a paid order names one customer whichever request completes it:
 * the visitor's return from the payment page with nobody signed in
 * (submit_order()) and the payment service's own message
 * (pg_order_complete_from_payment()) both keep the account and the contact
 * the order left with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/checkout_source.php');
require_once(__DIR__ . '/helpers/php_run.php');

function _prkc_source($file)
{
	return pg_test_lf(pg_test_checkout_source($file));
}

// The part of submit_order() that chooses the order's customer.
function _prkc_choice()
{
	$source = _prkc_source('submit_order.php');
	$start = strpos($source, "    \$user_id = '';\n    \$contact_id = '';");
	$end = strpos($source, "    // A market's order is placed at the rate", (int) $start);

	return (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);
}

// The part of submit_order() that opens or finds an account for the order.
function _prkc_registration()
{
	$source = _prkc_source('submit_order.php');
	$start = strpos($source, "    // What auto-registration did, for the address book and the receipt.");
	$end = strpos($source, "    // The affiliate's commission is a value of the order", (int) $start);

	return (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);
}

/**
 * Runs one checkout request, or the service's message, on a shop in memory:
 * account 2 has contact 20 and account 4 contact 40; account 5 has no
 * contact; contact 30 is a guest's. The page's auto-registration finds
 * account 4 by the billing e-mail unless $request says otherwise.
 *
 * @param array $order     user_id, contact_id the order left with
 * @param array $request   mode, signed_in (array user_id, contact_id), ghost,
 *                         switch (the page's auto-registration), folder (a
 *                         line grants private access to it), registers (what
 *                         auto-registration answers: type and user_id)
 * @param bool  $message   the service's message instead of the visitor
 * @return array|null user_id, contact_id of the order, contacts (how many),
 *                    account_contact (of account 5), and with a switch or a
 *                    folder: asked (auto-registrations), sign_ins; null
 *                    without SQLite
 */
function _prkc_run($order, $request = array(), $message = false)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$source = _prkc_source('includes/fn/order_completion.php');
	$start = strpos($source, "\nfunction pg_order_complete_from_payment(");
	$completion = substr($source, $start, strpos($source, "\n}\n", $start) - $start + 3);
	$gone = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_contact_gone.php');
	$completion = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_contact_gone.php');", '', $completion);
	$input = array('gone' => $gone, 'stand_in' => __DIR__ . '/helpers/contact_insert_stand_in.php', 'order' => $order, 'message' => $message, 'choice' => _prkc_choice(), 'registration' => _prkc_registration(), 'completion' => $completion)
		+ $request + array('mode' => '', 'signed_in' => null, 'ghost' => false, 'switch' => 0, 'folder' => 0, 'registers' => array('existing', 4));

	return pg_test_php_run('$input = ' . var_export($input, true) . ";\n"
		. "define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n" . <<<'PHP'
// pg_payment_is_return_mode() and the shipped drivers' return modes.
require(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
define('USER_LOGGED_IN', $input['signed_in'] !== null);
define('USER_ID', $input['signed_in'][0] ?? '');
define('USER_CONTACT_ID', $input['signed_in'][1] ?? '');
define('AFFILIATE_PROGRAM', false);
define('ECOMMERCE_CREDIT_DEBIT_CARD', true);
define('ECOMMERCE_PAYMENT_GATEWAY', 'Stripe PaymentIntents');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_contact INTEGER)");
$pdo->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, description TEXT, opt_in INTEGER, user INTEGER, timestamp INTEGER, salutation TEXT, first_name TEXT, last_name TEXT, company TEXT,
	email_address TEXT, business_phone TEXT, business_address_1 TEXT, business_address_2 TEXT, business_city TEXT, business_state TEXT, business_zip_code TEXT, business_country TEXT)");
$pdo->exec("CREATE TABLE orders (id INTEGER, user_id INTEGER, contact_id INTEGER, order_date INTEGER, type TEXT DEFAULT 'online', billing_salutation TEXT, billing_first_name TEXT DEFAULT 'Ada',
	billing_last_name TEXT, billing_company TEXT, billing_address_1 TEXT, billing_address_2 TEXT, billing_city TEXT, billing_state TEXT, billing_zip_code TEXT, billing_country TEXT,
	billing_phone_number TEXT, billing_email_address TEXT)");
$pdo->exec("INSERT INTO user VALUES (2, 20), (4, 40), (5, 0)");
$pdo->exec("INSERT INTO contacts (id) VALUES (20), (30), (40)");
$pdo->exec("INSERT INTO orders (id, user_id, contact_id) VALUES (101, " . (int) $input['order'][0] . ", " . (int) $input['order'][1] . ")");
function prkc_query($sql, $params = array()) {
	global $pdo;
	// MySQL's clock, in SQLite's words.
	$sql = str_replace('UNIX_TIMESTAMP()', '1', $sql);
	$statement = $pdo->prepare($sql);
	$statement->execute($params);
	return $statement;
}
function db_value($sql) { $row = prkc_query($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db($sql) { return db_value($sql); }
function db_item($sql) { $row = prkc_query($sql)->fetch(PDO::FETCH_ASSOC); return $row ?: null; }
function pg_db_not_keeping($work) { return $work(); }
function db_q($sql, $params = array()) {
	// The service's message reads the order, its lines and its recipients.
	if (strpos($sql, 'billing_salutation') !== false) {
		$order = db_item("SELECT user_id, contact_id FROM orders WHERE id = 101");
		return new ArrayIterator(array($order + array('id' => 101, 'status' => 'incomplete', 'total' => 1000, 'subtotal' => 1000,
			'payment_method' => 'Credit/Debit Card') + array_fill_keys(array('ip_text', 'checkout_page_id', 'legal_acceptance', 'affiliate_code', 'special_offer_code',
			'shipping', 'discount', 'reference_code', 'card_type', 'card_number', 'billing_email_address'), '')));
	}
	if ($sql === 'lines') { return new ArrayIterator(array(prkc_line())); }
	if (strpos($sql, 'FROM ship_tos') !== false) { return new ArrayIterator(array()); }
	return new ArrayIterator(prkc_query($sql, $params)->fetchAll(PDO::FETCH_ASSOC));
}
function prkc_line() { global $input; return array('id' => 1, 'quantity' => 1, 'grant_private_access' => $input['folder'] ? 1 : 0, 'private_folder' => $input['folder']); }
function prkc_fetch($rows) { $row = $rows->current(); $rows->next(); return $row; }
require($input['stand_in']);
function e($value) { return (string) $value; }
function pg_contact_opt_in_sql() { return 'opt_in = 0'; }
function pg_audit_site_record() {}
function pg_privacy_order_erased($order) { return $order['billing_email_address'] === 'erased'; }
function pg_privacy_shown_address($address) { return ($address === 'erased') ? '' : $address; }
function pg_contact_since_holds() { return true; }
function pg_config_text($name) { return ''; }
function pg_audience_door_join() {}
function pg_audience_orders_group_id() { return 0; }
function pg_schema_has() { return true; }
function pg_log_lang($line) { return $line['string']; }
function pg_tr_in_language($language, $draw) { return $draw(); }
function pg_tr_served_languages() { return array(); }
function pg_order_payment_completion_transaction($order) { return $order; }
function pg_order_lines_sql() { return 'lines'; }
function pg_order_charged_at($total_at, $lines, $now) { return $now; }
function pg_order_lines_charged() { return array('subtotal' => 1000, 'nonrecurring' => array(), 'recurring' => array()); }
function pg_order_legal_acceptance_read() { return array('language' => '', 'types' => array(), 'ip' => '', 'user_agent' => '', 'at' => 0, 'shown' => false, 'source' => 'checkout'); }
function pg_order_payment_page_settings() { return array('auto_registration' => $GLOBALS['input']['switch'], 'receipt' => array()); }
function pg_order_checkout_page_row() { return array(); }
function pg_order_auto_register_none() { return array('type' => '', 'user_id' => 0, 'username' => '', 'account' => array()); }
function pg_order_auto_register() {
	global $input, $asked;
	$asked++;
	return array('type' => $input['registers'][0], 'user_id' => $input['registers'][1], 'username' => 'x', 'account' => array('user_id' => $input['registers'][1]));
}
function pg_form_account_in_kiosk() { return false; }
function pg_session_sign_in($user_id) { global $sign_ins; $sign_ins++; $_SESSION['sessionuserid'] = $user_id; }
function pg_login_set_device_cookie() {}
function log_activity() {}
$asked = 0;
$sign_ins = 0;
function pg_order_key_code() { return ''; }
// An order without a recipient: no shipping cost to settle.
function pg_order_shipping_costs() { return array(); }
function pg_order_shipping_costs_store() {}
function pg_order_shipping_less_step() { return null; }
function pg_order_payment_completion_values($order, $status, $now, $user_id) { return array('user_id' => $user_id); }
function pg_order_payment_card_type() { return array(); }
function pg_order_payment_card_digits() { return array(); }
function pg_erp_auto_invoice() {}
function pg_order_complete($order_id, $values, $legal, $context) {
	prkc_query("UPDATE orders SET user_id = ?, contact_id = ?", array((int) $values['user_id'], (int) $context['contact_id']));
	return 1;
}
if ($input['message']) {
	eval('?>' . str_replace(PG_TEST_CONTACT_NUMBER_LOAD, '', $input['gone']));
	eval(str_replace('mysqli_fetch_assoc(', 'prkc_fetch(', $input['completion']));
	pg_order_complete_from_payment(101, 'complete');
} else {
	$_GET['mode'] = $input['mode'];
	$_SESSION['ecommerce']['order_id'] = 101;
	$ghost = $input['ghost'];
	eval(str_replace(
		array('mysqli_fetch_assoc(', 'mysqli_num_rows(', PG_TEST_CONTACT_NUMBER_LOAD),
		array('prkc_fetch(', 'count(', ''),
		$input['choice']));
	$auto_registration = $input['switch'];
	$products = array(prkc_line());
	$billing_email_address = 'buyer@example.de';
	eval($input['registration']);
	// The completion writes the account again after auto-registration.
	prkc_query("UPDATE orders SET user_id = ?", array((int) $user_id));
}
$row = db_item("SELECT user_id, contact_id FROM orders");
echo json_encode(array_merge(array((int) $row['user_id'], (int) $row['contact_id'],
	(int) db_value("SELECT COUNT(*) FROM contacts"), (int) db_value("SELECT user_contact FROM user WHERE user_id = 5")),
	($input['switch'] || $input['folder']) ? array($asked, $sign_ins) : array()));
PHP
	);
}

function test_payment_return_keeps_customer_on_both_ways()
{
	pg_assert_true(_prkc_choice() !== '', 'the choice is found in submit_order()');
	pg_assert_true(_prkc_registration() !== '', 'auto-registration is found in submit_order()');

	$message = _prkc_run(array(2, 20), array(), true);

	if ($message === null) {
		return;
	}

	pg_assert_same(array(2, 20, 3, 0), $message, 'the service\'s message');

	foreach (array('stripe_return', 'paypal_express_checkout_return', 'iyzipay_threedsecure_return', 'pay_with_iyzico_return') as $mode) {
		pg_assert_same($message, _prkc_run(array(2, 20), array('mode' => $mode)), $mode . ' with nobody signed in');
	}

	// A staff member's "order for a customer" mark outlives their sign-in.
	pg_assert_same($message, _prkc_run(array(2, 20), array('mode' => 'stripe_return', 'ghost' => true)), 'nobody signed in, the mark left in the session');
}

function test_payment_return_keeps_a_guests_order_a_guests()
{
	if (($message = _prkc_run(array(0, 30), array(), true)) === null) {
		return;
	}

	pg_assert_same(array(0, 30, 3, 0), $message, 'the service\'s message');
	pg_assert_same($message, _prkc_run(array(0, 30), array('mode' => 'stripe_return')), 'the return');
}

// The contact was deleted during the payment: the account's own is taken, and
// an account without any gets the new one.
function test_payment_return_customer_contact_gone()
{
	if (($kept = _prkc_run(array(2, 99), array('mode' => 'stripe_return'))) === null) {
		return;
	}

	pg_assert_same(array(2, 20, 3, 0), $kept, 'the account\'s contact');
	pg_assert_same(array(5, 41, 4, 41), _prkc_run(array(5, 99), array('mode' => 'stripe_return')), 'a new contact, tied to the account');
	pg_assert_same(array(0, 41, 4, 0), _prkc_run(array(0, 99), array('mode' => 'stripe_return')), 'a guest\'s new contact');

	foreach (array(2, 5, 0) as $account) {
		pg_assert_same(_prkc_run(array($account, 99), array('mode' => 'stripe_return')), _prkc_run(array($account, 99), array(), true), 'the service\'s message, account ' . $account);
	}
}

// The account was deleted during the payment: a guest's order, whose access
// goes to an account as any guest's does and not to the number that is gone.
function test_payment_return_customer_account_gone()
{
	if (($message = _prkc_run(array(6, 30), array(), true)) === null) {
		return;
	}

	pg_assert_same(array(0, 30, 3, 0), $message, 'the service\'s message');
	pg_assert_same($message, _prkc_run(array(6, 30), array('mode' => 'stripe_return')), 'the return');
	pg_assert_same(array(9, 30, 3, 0, 1, 0), _prkc_run(array(6, 30), array('folder' => 7, 'registers' => array('new', 9)), true), 'a line granting private access opens one');
}

// A plain submit never binds an order to an account nobody is signed in to.
function test_payment_return_customer_plain_submit_is_unchanged()
{
	if (($plain = _prkc_run(array(2, 20))) === null) {
		return;
	}

	pg_assert_same(array(0, 41, 4, 0), $plain, 'a guest\'s submit: a contact of its own');
	pg_assert_same(array(0, 41, 4, 0), _prkc_run(array(2, 20), array('mode' => 'nonsense')), 'an unknown mode');
	pg_assert_same(array(0, 30, 3, 0), _prkc_run(array(0, 30)), 'a guest\'s own contact');
}

// Somebody signed in: the order goes to them, on a return too.
function test_payment_return_customer_signed_in_is_unchanged()
{
	if (($own = _prkc_run(array(2, 20), array('mode' => 'stripe_return', 'signed_in' => array(2, 20)))) === null) {
		return;
	}

	pg_assert_same(array(2, 20, 3, 0), $own, 'the same account');
	pg_assert_same(array(4, 40, 3, 0), _prkc_run(array(2, 20), array('mode' => 'stripe_return', 'signed_in' => array(4, 40))), 'another account');
	pg_assert_same(array(0, 41, 4, 0), _prkc_run(array(2, 20), array('mode' => 'stripe_return', 'signed_in' => array(4, 40), 'ghost' => true)), 'a staff member ordering for a customer');
}

// The order that kept its account is not given to the one with the billing
// e-mail, no account is opened for it and nobody is signed in.
function test_payment_return_customer_skips_auto_registration()
{
	$pages = array(
		'the page\'s switch'             => array('switch' => 1),
		'a line granting private access' => array('folder' => 7),
	);

	foreach ($pages as $what => $page) {
		foreach (array(array('existing', 4), array('new', 9), array('', 0)) as $registers) {
			$page['registers'] = $registers;
			$name = $what . ', ' . ($registers[0] ?: 'no account for the e-mail');

			if (($message = _prkc_run(array(2, 20), $page, true)) === null) {
				return;
			}

			pg_assert_same(array(2, 20, 3, 0, 0, 0), $message, $name . ': the service\'s message');
			pg_assert_same($message, _prkc_run(array(2, 20), $page + array('mode' => 'stripe_return')), $name . ': the return');
		}

		// A guest's order still gets its account on both ways; the visitor
		// who is there is signed in to a new one, as on a plain submit.
		$page['registers'] = array('new', 9);
		pg_assert_same(array(9, 30, 3, 0, 1, 0), _prkc_run(array(0, 30), $page, true), $what . ': a guest, the message');
		pg_assert_same(array(9, 30, 3, 0, 1, 1), _prkc_run(array(0, 30), $page + array('mode' => 'stripe_return')), $what . ': a guest, the return');
		pg_assert_same(array(9, 30, 3, 0, 1, 1), _prkc_run(array(0, 30), $page), $what . ': a guest\'s plain submit');
	}
}
