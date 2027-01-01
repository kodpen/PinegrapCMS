<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the return invoices on the order screen's documents card
 * (includes/erp/order_flow_returns.php): which are listed, what each row
 * says, and that the card stays behind the ERP's access.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php');
require_once(__DIR__ . '/helpers/php_run.php');

function erp_order_flow_returns_row($id, $number, $day, $total, $status = 'issued')
{
	return array('id' => (string) $id, 'full_number' => $number, 'issue_date' => $day, 'currency' => 'eur', 'grand_total' => (string) $total, 'status' => $status);
}

// The rows as a PHP of its own draws them: an amount reads "<code> <minor
// units>", a day "day <Y-m-d>", without the currencies table and a site.
function erp_order_flow_returns_html(array $returns)
{
	return pg_test_php_run('$returns = ' . var_export($returns, true) . ";\n" . <<<'PHP'
define('PG_ERP_ENTRY', true);
function lang($text) { return $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function prepare_form_data_for_output($day, $type) { return 'day ' . $day; }
function erp_money_out_currency($amount, $code) { return $code . ' ' . $amount; }
function erp_invoice_status_label($status) { return 'state ' . $status; }
function pg_pill($text, $theme) { return '[' . $text . '|' . $theme . ']'; }
require $pg_dir . '/includes/erp/order_flow_returns.php';
print json_encode(erp_order_flow_returns_rows($returns));
PHP
	);
}

function test_erp_order_flow_returns_row_says_number_day_amount_state_and_way()
{
	$html = erp_order_flow_returns_html(array(erp_order_flow_returns_row(12, 'R-2026-1', '2026-12-03', 2050)));

	pg_assert_contains('Return invoice R-2026-1', $html, 'the number');
	pg_assert_contains('day 2026-12-03 · EUR 2050', $html, 'the day and the amount in its currency');
	pg_assert_contains('[state issued|success]', $html, 'the state');
	pg_assert_contains('href="edit_erp_invoice.php?id=12"', $html, 'the way');
}

function test_erp_order_flow_returns_lists_each_partial_return()
{
	$html = erp_order_flow_returns_html(array(
		erp_order_flow_returns_row(12, 'R-1', '2026-12-03', 2050),
		erp_order_flow_returns_row(15, 'R-2', '2026-12-09', 1000, 'cancelled'),
		erp_order_flow_returns_row(16, 'R-3', '2026-12-10', 1000),
	));

	pg_assert_same(3, substr_count($html, '<li '), 'a row each');
	pg_assert_true(strpos($html, 'R-1') < strpos($html, 'R-2') && strpos($html, 'R-2') < strpos($html, 'R-3'), 'in the order given');
	pg_assert_same(1, substr_count($html, '[state cancelled|secondary]'), 'the cancelled one says so');
}

function test_erp_order_flow_returns_escapes_and_is_empty_without_one()
{
	pg_assert_same('', erp_order_flow_returns_html(array()), 'nothing is drawn');
	pg_assert_same(false, strpos(erp_order_flow_returns_html(array(erp_order_flow_returns_row(1, '<b>x</b>', '2026-12-03', 1))), '<b>x'), 'a number is text');
	pg_assert_same(array(), erp_order_flow_returns(null), 'no invoice, nothing read');
	pg_assert_same(array(), erp_order_flow_returns(array('id' => 5, 'status' => 'draft')), 'a draft has no return');
}

// The card draws them inside the invoice step, for the invoice it shows.
function test_erp_order_flow_returns_are_read_for_the_invoice_alone()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$found = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, parent_invoice_id INTEGER, doc_type, full_number, issue_date, currency, grand_total INTEGER, status)");
$pdo->exec("INSERT INTO erp_invoices VALUES (5, 0, 'invoice', 'A-5', '2026-12-01', 'EUR', 9000, 'issued'), (6, 0, 'invoice', 'A-6', '2026-12-01', 'EUR', 9000, 'issued'),
	(9, 5, 'return', 'R-3', '2026-12-10', 'EUR', 1000, 'issued'), (7, 5, 'return', 'R-1', '2026-12-03', 'EUR', 2050, 'issued'), (8, 5, 'return', 'R-2', '2026-12-03', 'EUR', 500, 'cancelled'),
	(10, 6, 'return', 'R-4', '2026-12-03', 'EUR', 700, 'issued'), (11, 5, 'invoice', 'A-7', '2026-12-03', 'EUR', 700, 'issued')");
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
require PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php';
print json_encode(array_map(function ($row) { return array($row['full_number'], (int) $row['grand_total'], $row['status']); }, erp_order_flow_returns(array('id' => 5, 'status' => 'issued'))));
PHP
	);

	pg_assert_same(array(array('R-1', 2050, 'issued'), array('R-2', 500, 'cancelled'), array('R-3', 1000, 'issued')), $found, 'the oldest first, no other invoice\'s');
}

function test_erp_order_flow_card_draws_the_returns_in_the_invoice_step()
{
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
	$card = substr($card, (int) strpos($card, 'function erp_order_flow_card('));

	pg_assert_contains("(\$key === 'invoice') ? erp_order_flow_returns_rows(erp_order_flow_returns(\$state['invoice'] ?? null, \$order_id)) : ''", $card, 'under the invoice');
}

// Whoever may not open the ERP is not shown the card at all.
function test_erp_order_flow_returns_stay_behind_the_erp_access()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_same(1, substr_count($screen, 'erp_order_flow_card('), 'drawn once');
	$gate = substr($screen, (int) strrpos(substr($screen, 0, (int) strpos($screen, 'erp_order_flow_card(')), "\n    if ("), 220);
	pg_assert_contains("ERP_ENABLED && (((int) \$user['role'] < 3) || !empty(\$user['manage_erp']))", $gate, 'the ERP\'s own right');
}
