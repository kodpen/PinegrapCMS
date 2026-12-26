<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which of an ERP account's two addresses a paper is e-mailed to: an invoice
 * goes to the invoice address first, every paper that is no invoice to the
 * account's main address first.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

// The subject opens with the shop's name.
if (!defined('ORGANIZATION_NAME')) {
	define('ORGANIZATION_NAME', 'Example Shop');
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');

// The addresses an account can have: [main, invoice, a paper that is no
// invoice, an invoice].
function erp_papers_recipient_test_accounts()
{
	return array(
		'both'         => array('head@example.com', 'books@example.com', 'head@example.com', 'books@example.com'),
		'main only'    => array('head@example.com', '', 'head@example.com', 'head@example.com'),
		'invoice only' => array('', 'books@example.com', 'books@example.com', 'books@example.com'),
		'spaces only'  => array('  ', ' books@example.com ', 'books@example.com', 'books@example.com'),
		'neither'      => array('', '', '', ''),
		'two in one'   => array('head@example.com, deputy@example.com', 'books@example.com', 'head@example.com, deputy@example.com', 'books@example.com'),
	);
}

function test_erp_papers_recipient_quote()
{
	foreach (erp_papers_recipient_test_accounts() as $case => $row) {
		$quote = array('account_id' => 0, 'full_number' => 'PGFT2026000000001', 'valid_until' => '2027-03-02', 'account_email' => $row[0], 'invoice_email' => $row[1]);
		pg_assert_same($row[2], erp_quote_mail_defaults($quote)['to'], $case);
	}
}

function test_erp_papers_recipient_purchase_order()
{
	foreach (erp_papers_recipient_test_accounts() as $case => $row) {
		$order = array('account_id' => 0, 'full_number' => 'PGFP2026000000001', 'expected_date' => '0000-00-00', 'account_email' => $row[0], 'invoice_email' => $row[1]);
		pg_assert_same($row[2], erp_purchase_order_mail_defaults($order)['to'], $case);
	}
}

// The reconciliation letter's box is filled on its screen, which no test can
// open: it asks the same function.
function test_erp_papers_recipient_reconciliation_letter()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_reconciliation.php');

	pg_assert_true(strpos($screen, "assign_field_value('to', erp_mail_paper_recipient(\$account['email'], \$account['invoice_email'] ?? ''))") !== false, 'the screen');

	foreach (erp_papers_recipient_test_accounts() as $case => $row) {
		pg_assert_same($row[2], erp_mail_paper_recipient($row[0], $row[1]), $case);
	}

	pg_assert_same('', erp_mail_paper_recipient(null, null), 'columns without a value');
}

function test_erp_papers_recipient_invoice_keeps_its_own()
{
	foreach (erp_papers_recipient_test_accounts() as $case => $row) {
		pg_assert_same($row[3], erp_mail_invoice_recipient(array('account_email' => $row[0], 'invoice_email' => $row[1])), $case);
	}
}

// A call without an address takes the paper's default, one with an address
// keeps it, and the answer and the rehearsal name where it went.
function test_erp_papers_recipient_api_calls()
{
	foreach (array('erp_api_quotes_email' => array('api_documents.php', 'erp_quote_mail_defaults($quote)'), 'erp_api_purchase_orders_email' => array('api_purchase_orders.php', 'erp_purchase_order_mail_defaults($order)')) as $function => $case) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $case[0]);
		$start = strpos($source, 'function ' . $function . '(');
		$end = strpos($source, "\nfunction ", $start);
		$body = ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);

		pg_assert_contains('$to = ($to !== \'\') ? $to : ' . $case[1] . '[\'to\'];', $body, $function);
		pg_assert_same(2, substr_count($body, "'to' => \$addresses['addresses']"), $function . ' names the addresses');
	}
}

function test_erp_papers_recipient_api_reference()
{
	$said = array();

	foreach (erp_api_routes() as $route) {
		foreach (in_array($route['id'], array('erp.invoices.email', 'erp.quotes.email', 'erp.purchase_orders.email'), true) ? $route['params'] : array() as $param) {
			if ($param['name'] === 'to') {
				$said[$route['id']] = $param['description'];
			}
		}
	}

	$paper = 'Addresses, separated by commas. The account\'s main address, or its invoice address when it has no other, when left out.';

	pg_assert_same($paper, $said['erp.quotes.email']);
	pg_assert_same($paper, $said['erp.purchase_orders.email']);
	pg_assert_contains('The account\'s invoice address, or its main address', $said['erp.invoices.email']);
}

// An account with an invoice address alone: its letters have somewhere to go,
// its payment reminders have not.
function test_erp_papers_recipient_notice_beside_an_invoice()
{
	$text = pg_erp_account_address_text(array('title' => 'Harbor', 'own' => '', 'invoice' => 'books@example.com', 'offered' => 'new@example.com'), true);

	pg_assert_contains('new@example.com', $text);
	pg_assert_same(lang(array('string' => 'The account has an invoice address only, and payment reminders are not sent there. The contact\'s address is {var:1}.', 'vars' => 'new@example.com')), $text);
}
