<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the counter sale says (add_order.php, assets/js/add_order.js,
 * includes/fn/local_order.php, includes/erp/account_quick.php): who owes what
 * a sale without a customer leaves unpaid, what an operator can do about cash
 * short of the total, and where a tax number already on an account leads.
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
require_once(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
require_once(__DIR__ . '/add_order_cash_test.php');
require_once(__DIR__ . '/counter_sale_contact_rule_test.php');

// "Collect later" with nobody picked is owed by the walk-in account, and the
// payment card did not say so.
function test_counter_sale_who_owes_is_said_while_nobody_is_picked()
{
	$sale = 'function (method, customer, total, count) { return { method: method, customer: customer, total: total, count: count }; }';
	$said = add_order_cash_test_run(array('walkinOwes'), '(function (s) { return ['
		. 'walkinOwes(s("later", {}, 5000, 1), 0),'
		. 'walkinOwes(s("later", { contact_id: 0, account_id: 0 }, 0, 0), 0),'
		. 'walkinOwes(s("split", {}, 5000, 1), 2000),'
		. 'walkinOwes(s("later", { contact_id: 4, account_id: 0 }, 5000, 1), 0),'
		. 'walkinOwes(s("later", { contact_id: 0, account_id: 9 }, 5000, 1), 0),'
		. 'walkinOwes(s("split", { contact_id: 0, account_id: 9 }, 5000, 1), 2000),'
		. 'walkinOwes(s("split", {}, 5000, 1), 5000),'
		. 'walkinOwes(s("split", {}, 5000, 1), 6000),'
		. 'walkinOwes(s("split", {}, 5000, 1), 0),'
		. 'walkinOwes(s("cash", {}, 5000, 1), 0),'
		. 'walkinOwes(s("later", {}, 0, 1), 0)'
		. ']; })(' . $sale . ')');

	if ($said === null) {
		return;
	}

	pg_assert_same(array(true, true, true), array_slice($said, 0, 3), 'collected later, chosen before the first scan, a split that leaves a rest');
	pg_assert_same(array(false, false, false), array_slice($said, 3, 3), 'a contact or an account is picked');
	pg_assert_same(array(false, false, false), array_slice($said, 6, 3), 'a split that covers the total, passes it, or has no part yet');
	pg_assert_same(array(false, false), array_slice($said, 9, 2), 'paid now, and a sale of nothing');
}

function test_counter_sale_who_owes_line_is_on_the_payment_card()
{
	$sale = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');

	pg_assert_same(1, preg_match('/\(\$erp \? \'<div>\' \. \$invoice \. \'<div aria-live="polite"><div class="pg-sale-note" id="pg_sale_walkin" hidden>/', $sale), 'a line that is read out, with the ERP on only');

	foreach (array('renderCustomer', 'refreshSplit', 'refreshChange') as $name) {
		pg_assert_contains('refreshWalkin();', add_order_cash_test_function($name), $name . '() draws it again');
	}

	pg_assert_contains("setMethod(state.method, false);\n    renderFoot();", $script, 'the first paint goes through setMethod()');
	pg_assert_contains('refreshChange();', add_order_cash_test_function('setMethod'));
}

// "Split the payment" was said to an operator who has no such button.
function test_counter_sale_short_cash_names_only_what_the_operator_can_do()
{
	pg_assert_same('The amount received is 4.00 short of the total. Correct it or split the payment.', pg_local_order_cash_short_text('4.00', true));
	pg_assert_same('The amount received is 4.00 short of the total. Correct it to complete the sale.', pg_local_order_cash_short_text('4.00', false));
	pg_assert_contains('{var:1}', pg_local_order_cash_short_text('{var:1}', false), 'the screen fills the amount in itself');

	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_order.php');
	$order = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	$sale = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

	pg_assert_contains("'cashShort' => pg_local_order_cash_short_text('{var:1}', \$can_record)", $page, 'the screen');
	pg_assert_contains('$can_record = local_sale_can_record($user);', $page);
	pg_assert_contains('pg_local_order_cash_short_text(local_sale_money_text($short), local_sale_can_record($user))', $order, 'the server and the API');
	pg_assert_true(strpos($sale, 'if ($can_record) {') < strpos($sale, 'data-sale-method="split"'), 'the right and a till draw the Split payment button');
}

// "Search for it instead" was said of accounts the counter's search does not
// list: a passive one, a supplier's.
function test_counter_sale_taken_number_leads_to_a_way_that_works()
{
	$account = function ($set = array()) {
		return $set + array('id' => 5, 'title' => 'Blue Ltd', 'kind' => 'customer', 'status' => 'active', 'contact_id' => 0);
	};
	$search = 'This number already belongs to the account “Blue Ltd”. Search for it instead.';
	$passive = 'This number belongs to the account “Blue Ltd”, which is passive. Set it to Active on its card, then search for it.';
	$supplier = 'This number belongs to the account “Blue Ltd”, a supplier only. Set it to Customer and supplier on its card, then search for it.';

	pg_assert_same($search, erp_account_number_taken_text(array($account()), true));
	pg_assert_same($search, erp_account_number_taken_text(array($account(array('kind' => 'both'))), true));
	pg_assert_same($passive, erp_account_number_taken_text(array($account(array('status' => 'passive'))), true));
	pg_assert_same($passive, erp_account_number_taken_text(array($account(array('status' => 'passive'))), false), 'no document screen lists a passive account either');
	pg_assert_same($supplier, erp_account_number_taken_text(array($account(array('kind' => 'supplier'))), true));
	pg_assert_same($search, erp_account_number_taken_text(array($account(array('kind' => 'supplier'))), false), 'the document screens list suppliers');
	pg_assert_same($search, erp_account_number_taken_text(array($account(array('status' => 'passive', 'title' => 'Old')), $account()), true), 'the one the search lists is named');
	pg_assert_same($search, erp_account_number_taken_text(array($account(array('status' => 'passive', 'contact_id' => 3))), true), 'the counter lists the contact it is linked to');
	pg_assert_same('', erp_account_number_taken_text(array(), true));
}

function test_counter_sale_search_offers_no_new_account_for_a_number_that_has_one()
{
	$out = counter_sale_contact_rule_run('
$GLOBALS["accounts"][50] = array_merge($GLOBALS["accounts"][40], array("id" => 50, "title" => "Blue Ltd", "tax_number" => "FR40303265045"));
$GLOBALS["accounts"][51] = array_merge($GLOBALS["accounts"][50], array("id" => 51, "status" => "passive", "tax_number" => "12-3456789"));
$GLOBALS["accounts"][10]["tax_number"] = "NL123456789B01";
$reader = array("role" => 3, "id" => 8, "manage_erp" => 1, "manage_erp_readonly" => 1);
foreach (array("FR 40 303265045", "123456789", "12-3456789", "NL123456789B01", "Blue Ltd", "77", "") as $q) { $out[] = local_sale_number_held($rep, $q); }
$out[] = local_sale_number_held($reader, "FR40303265045");
$out[] = local_sale_number_held(array("role" => 3, "id" => 8), "FR40303265045");
');
	$none = array('held' => false, 'note' => '');

	pg_assert_same(array('held' => true, 'note' => ''), $out[0] ?? null, 'the search lists it: no word is needed');
	pg_assert_same('This number belongs to the account “Blue Ltd”, which is passive. Set it to Active on its card, then search for it.', $out[2]['note'] ?? null);
	pg_assert_same(array(true, true), array($out[1]['held'] ?? null, $out[2]['held'] ?? null), 'typed with and without its separator');
	pg_assert_same(array('held' => true, 'note' => ''), $out[3] ?? null, 'the account of a contact the sale may be made to');
	pg_assert_same(array($none, $none, $none), array_slice($out, 4, 3), 'a name, a number too short to be searched for, nothing');
	pg_assert_same(array($none, $none), array_slice($out, 7, 2), 'who opens no accounts here is told nothing');
}

// A contact whose card has no number was not found by the number of the
// account it is linked to, nor by that account's title, e-mail or phone.
function test_counter_sale_search_finds_a_contact_by_its_account()
{
	$sql = local_sale_account_or_sql('c.id', 'fr 40-303265045');
	pg_assert_same(0, strpos($sql, ' OR c.id IN (SELECT card.id FROM erp_accounts a JOIN contacts card ON (card.id = a.contact_id) AND (card.erp_account_id = a.id) WHERE ('), $sql);
	pg_assert_contains("LIKE '%FR40303265045%'", $sql);

	$sql = local_sale_account_or_sql('c.id', 'Suppl');
	pg_assert_contains("(a.status = 'active' AND a.kind IN ('customer', 'both') AND (a.title LIKE '%Suppl%' OR a.email LIKE '%Suppl%'))", $sql, 'an active customer account');
	pg_assert_false(strpos($sql, 'tax_number'), 'a name is no number');
	pg_assert_contains('a.phone', local_sale_account_or_sql('c.id', '0421 555 0130'));
	pg_assert_contains("LIKE '%50\\\\%%'", local_sale_account_or_sql('c.id', '50%'), 'a sign of LIKE is a letter here');

	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_order.php');
	pg_assert_contains("local_sale_account_or_sql('c.id', \$q) : '') . \")\" . pg_local_order_contact_scope_sql(\$user, 'c.id')", $page, 'inside the rule of the contacts a sale may be made to');
	pg_assert_contains("add_order_json(array('results' => \$results, 'number' => local_sale_number_held(\$user, \$q)));", $page);

	$script = add_order_cash_test_function('showCustomers');
	pg_assert_contains('!number.held', $script, 'the last row is left out');
	pg_assert_contains('esc(number.note)', $script);
}

function test_counter_sale_search_row_names_the_account()
{
	$row = array('company' => '', 'email_address' => 'bea@example.com', 'mobile_phone' => '', 'business_phone' => '', 'home_phone' => '', 'business_state' => '');

	pg_assert_same('bea@example.com · Ledger account: Buyer Supplies Ltd', local_sale_contact_row_sub($row, 'Bea Buyer', 'Buyer Supplies Ltd', 'Suppl'));
	pg_assert_same('bea@example.com', local_sale_contact_row_sub($row, 'Bea Buyer', '', 'Bea'), 'no account');
	pg_assert_same('bea@example.com', local_sale_contact_row_sub($row, 'Bea Buyer', 'Bea Buyer', 'Bea'), 'not the name a second time');
	pg_assert_same('Buyer Supplies Ltd · bea@example.com', local_sale_contact_row_sub(array_merge($row, array('company' => 'Buyer Supplies Ltd')), 'Bea Buyer', 'Buyer Supplies Ltd', 'Suppl'), 'nor the company');
}
