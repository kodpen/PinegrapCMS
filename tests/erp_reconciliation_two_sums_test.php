<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sums the reconciliation letter asks for while a deposit that
 * is to be given back is held (includes/erp/reconciliation_sums.php): what is
 * owed without it and each deposit by itself, and the letter as it always was
 * without one. The books are kept by the module's own functions in SQLite.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(__DIR__ . '/erp_held_deposit_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/reconciliation_sums.php');

// The books of erp_held_deposit_test_run() with letter(n), what the letter to
// an account says, and paper(n), the words of the printed letter from the
// greeting on. Accounts 6 and up are for the test's own movements.
function erp_reconciliation_two_sums_run($steps)
{
	return erp_held_deposit_test_answers(<<<'PHP'
function erp_account($id) { $row = db_item("SELECT * FROM erp_accounts WHERE id = " . (int) $id); return $row ? $row + array('tax_office' => '', 'address' => '', 'district' => '', 'city' => '', 'country_code' => 'GB', 'postcode' => '', 'email' => '') : null; }
function erp_document_logo() { return array('url' => '', 'data_uri' => ''); }
function erp_seller_locality($row) { return ''; }
function erp_seller_lines($row) { return array(); }
function erp_address_locality($row, $country) { return ''; }
function erp_address_lines($row, $country) { return array(); }
function erp_template_text_rows($rows) { return array(); }
function erp_tax_id_label($country = '') { return 'Tax ID'; }
function erp_document_date($day, $type = '') { return (string) $day; }
function erp_paper_size() { return 'A4'; }
function erp_outsider_statement_rows($rows) { return $rows; }
function pg_privacy_shown_address($address) { return (string) $address; }
function pg_pdf_rtl_mirror_attr($language) { return ''; }
if (!function_exists('h')) { function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); } }
foreach (array('document', 'reconciliation_sums', 'reconciliation') as $file) {
	$code = preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/' . $file . '.php'));
	$code = preg_replace('/^require_once\(.*fiscal_year.*$|^    require_once\(.*reconciliation_sums.*$/m', '', $code);
	$code = preg_replace_callback('/^function (\w+)\(/m', function ($m) { return 'function ' . (function_exists($m[1]) ? 'real_' : '') . $m[1] . '('; }, $code);
	eval(str_replace("date('Y-m-d')", 'TODAY', $code));
}
$pdo->exec("INSERT INTO erp_accounts (id, title, currency) VALUES (6, 'Customer', 'GBP'), (7, 'Euros', 'EUR'), (8, 'Other', 'GBP')");
function letter($account, $options = array())
{
	$data = erp_reconciliation_data($account, $options + array('from' => '2026-01-01'));
	$sums = array_map(function ($row) { return trim($row['name'] . ' ' . $row['amount'] . ' ' . $row['side'] . ' ' . $row['amount_fc']); }, $data['letter']['sums']);
	return array('sentence' => $data['letter']['sentence'], 'sums' => $sums, 'balance' => $data['letter']['balance_signed'], 'closing' => $data['letter']['closing_balance'],
		'opening' => $data['letter']['opening_balance'], 'folded' => $data['letter']['folded_sentence'], 'intro' => $data['label']['intro'], 'reply' => $data['letter']['reply_sentence'],
		'headings' => array_values(array_map(function ($row) { return $row['description'] . ' ' . $row['balance']; }, array_filter($data['movements'], function ($row) { return !empty($row['heading']); }))));
}
function paper($account, $template = null)
{
	$data = array('generated_at' => 'now') + erp_reconciliation_data($account, array('from' => '2026-01-01'));
	$html = erp_template_render(($template === null) ? erp_reconciliation_default_template() : $template, $data);
	return trim(preg_replace('/\s+/', ' ', html_entity_decode(str_replace('&nbsp;', ' ', strip_tags(str_replace('<', ' <', substr($html, strpos($html, '<div class="body">'))))), ENT_QUOTES, 'UTF-8')));
}
// 1,000.00 owed and 200.00 paid.
function owes($account) { invoice(60 + $account, $account, 70, 100000); money($account, 20000, 60); }

PHP
		. $steps);
}

// The four cases of one account: before the deposit, with it, after a part of
// it was set against the invoice, after the rest was given back.
function test_erp_reconciliation_two_sums_through_a_deposits_life()
{
	$run = erp_reconciliation_two_sums_run('owes(6); $answers["before"] = letter(6);
		$id = deposit(6, 50000, 50); $answers["with"] = letter(6);
		$answers["set"] = erp_held_deposit_set_against($id, 66, 20000)["error"]; $answers["part"] = letter(6);
		back($id, 30000); $answers["back"] = letter(6);');

	if ($run === null) {
		return;
	}

	$owed = 'As of 2026-06-15, your account in our records shows a debit balance of £%s in our favour.';
	pg_assert_contains(sprintf($owed, '800.00'), $run['before']['sentence']);
	pg_assert_same(array(), $run['before']['sums'], 'one sum, as it was');

	pg_assert_same(0, strpos($run['with']['sentence'], 'Without the deposits: ' . sprintf($owed, '800.00')), 'the letter opens with the debt');
	pg_assert_contains('We hold a deposit of £500.00 from you.', $run['with']['sentence']);
	pg_assert_contains('The closing balance of £300.00 is what is left when the deposits are counted too.', $run['with']['sentence']);
	pg_assert_same(array('Without the deposits: £800.00 Debit', 'Deposit we hold for you: £500.00'), $run['with']['sums']);
	pg_assert_same(array('£300.00', '£300.00'), array($run['with']['balance'], $run['with']['closing']), 'the balance stays the ledger\'s');

	pg_assert_same('', $run['set']);
	pg_assert_same(array('Without the deposits: £600.00 Debit', 'Deposit we hold for you: £300.00'), $run['part']['sums']);
	pg_assert_same('£300.00', $run['part']['balance']);

	pg_assert_contains(sprintf($owed, '600.00'), $run['back']['sentence']);
	pg_assert_same(0, strpos($run['back']['sentence'], 'As of '), 'nothing is held: the letter as it was');
	pg_assert_same(array(array(), '£600.00'), array($run['back']['sums'], $run['back']['balance']));
}

// Every sum is asked for by itself, on the paper and in its terms.
function test_erp_reconciliation_two_sums_have_a_reply_each()
{
	$run = erp_reconciliation_two_sums_run('owes(6); deposit(6, 50000, 50); $answers["letter"] = letter(6); $answers["paper"] = paper(6);
		$answers["saved"] = paper(6, "<div class=\"body\">{{letter.sentence}} {{letter.balance}} {{label.intro}}</div>");
		$answers["mail"] = strip_tags(erp_reconciliation_mail_html(erp_reconciliation_data(6, array())));');

	if ($run === null) {
		return;
	}

	pg_assert_contains('Please compare each of these sums', $run['letter']['intro']);
	pg_assert_contains('we will take each of these sums as agreed', $run['letter']['reply']);
	pg_assert_same(array(2, 2, 2), array(substr_count($run['paper'], 'WE AGREE'), substr_count($run['paper'], 'WE DO NOT AGREE'), substr_count($run['paper'], 'Our records show a balance of:')));
	pg_assert_same(array(2, 2), array(substr_count($run['paper'], 'Without the deposits: £800.00 Debit'), substr_count($run['paper'], 'Deposit we hold for you: £500.00')), 'in the box and in the reply');
	pg_assert_contains('Opening balance, without the deposits £0.00', $run['paper']);
	pg_assert_same(0, strpos($run['saved'], $run['letter']['sentence'] . ' £300.00 Please compare each of these sums'), 'a template saved before tells both sums');
	pg_assert_contains($run['letter']['sentence'], html_entity_decode($run['mail'], ENT_QUOTES, 'UTF-8'));
	pg_assert_contains('Please compare each of these sums', $run['mail']);
}

// Without a held deposit nothing on the paper is another word than before.
function test_erp_reconciliation_without_a_deposit_is_word_for_word_the_same()
{
	$run = erp_reconciliation_two_sums_run('owes(6); $answers["owes"] = paper(6); $answers["empty"] = paper(8);
		$answers["mail"] = strip_tags(erp_reconciliation_mail_html(erp_reconciliation_data(6, array())));');

	if ($run === null) {
		return;
	}

	$paper = function ($sentence, $balance, $rows, $closing) {
		return 'Dear Sirs, As of 2026-06-15, your account in our records shows ' . $sentence . ' Balance as of 2026-06-15 ' . $balance
			. ' Please compare this balance with your own records and let us know whether you agree.'
			. ' Please reply within 7 days, by 2026-06-22. If we receive no reply by that date, we will take the balance as agreed.'
			. ' Movements from 2026-01-01 to 2026-06-15 Date Description Debit Credit Balance Opening Balance £0.00 ' . $rows . ' Closing Balance ' . $closing
			. ' WE AGREE WE DO NOT AGREE Our records show a balance of: Name, date Stamp and signature Yours faithfully,';
	};

	pg_assert_same(0, strpos($run['owes'], $paper('a debit balance of £800.00 in our favour. Your account holds £200.00 that is not yet matched to an invoice.'
		. ' Your open invoices come to £1,000.00; after this money £800.00 is left to pay. Please let us know what this money is for.',
		'£800.00 Debit', '2026-04-06 £1,000.00 £1,000.00 2026-04-16 Receipt #1 £200.00 £800.00', '£800.00')), $run['owes']);
	pg_assert_same(0, strpos($run['empty'], $paper('a zero balance.', '£0.00', 'There were no movements in this period.', '£0.00')), $run['empty']);
	pg_assert_contains('Please compare this balance with your own records and let us know whether you agree.', $run['mail']);
}

// A deposit and nothing owed, on either side, and a debt of its very amount.
function test_erp_reconciliation_two_sums_of_a_deposit_alone()
{
	$run = erp_reconciliation_two_sums_run('deposit(6, 50000, 50); $answers["customer"] = letter(6);
		deposit(8, 30000, 50, array("direction" => "payment")); $answers["theirs"] = letter(8);
		deposit(5, 30000, 20, array("direction" => "payment")); $answers["supplier"] = letter(5);
		deposit(3, 200000, 20); $answers["zero"] = letter(3);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Without the deposits: £0.00', 'Deposit we hold for you: £500.00'), $run['customer']['sums']);
	pg_assert_same(0, strpos($run['customer']['sentence'], 'Without the deposits: As of 2026-06-15, your account in our records shows a zero balance.'), $run['customer']['sentence']);
	pg_assert_same(array('Without the deposits: £0.00', 'Deposit you hold for us: £300.00'), $run['theirs']['sums']);
	pg_assert_same(array('Without the deposits: £700.00 Credit', 'Deposit you hold for us: £300.00'), $run['supplier']['sums']);
	pg_assert_contains('a credit balance of £700.00 in your favour. You hold a deposit of £300.00 from us.', $run['supplier']['sentence']);
	pg_assert_same('-£400.00', $run['supplier']['balance']);
	pg_assert_same(array('Without the deposits: £2,000.00 Debit', 'Deposit we hold for you: £2,000.00'), $run['zero']['sums'], 'a balance of 0 still has two sums');
	pg_assert_same('£0.00', $run['zero']['balance']);
}

// Each currency by itself, also on an account kept in another one.
function test_erp_reconciliation_two_sums_in_two_currencies()
{
	$run = erp_reconciliation_two_sums_run('$euro = array("currency" => "EUR", "cash_account_id" => 2, "exchange_rate" => 0.9);
		owes(6); deposit(6, 50000, 50); deposit(6, 40000, 49, $euro); $answers["both"] = letter(6);
		invoice(90, 7, 70, 100000, "EUR"); deposit(7, 40000, 50, $euro); $answers["own"] = letter(7);
		deposit(7, 10000, 40); $answers["mixed"] = letter(7);');

	if ($run === null) {
		return;
	}

	$euro = html_entity_decode('&euro;', ENT_QUOTES, 'UTF-8');
	$money = function ($text) use ($euro) {
		return preg_replace('/(?:EUR ?|' . $euro . ')([\d.,]+)|([\d.,]+) EUR/', 'EUR$1$2', $text);
	};

	pg_assert_same(array('Without the deposits: £800.00 Debit', 'Deposit we hold for you: £500.00', 'Deposit we hold for you: EUR400.00'), array_map($money, $run['both']['sums']));
	pg_assert_same('-£60.00', $run['both']['balance']);
	pg_assert_same(array('Without the deposits: £860.00 Debit EUR1,000.00', 'Deposit we hold for you: EUR400.00'), array_map($money, $run['own']['sums']));
	pg_assert_same(array('Without the deposits: £860.00 Debit EUR1,000.00', 'Deposit we hold for you: EUR400.00', 'Deposit we hold for you: £100.00'), array_map($money, $run['mixed']['sums']));
	pg_assert_contains('In the currency of your account that is EUR1,000.00.', $money($run['mixed']['sentence']), 'a pound deposit is no part of the debt in euros');
}

// Past the row limit each part of the list is cut by itself.
function test_erp_reconciliation_fold_keeps_the_total_owed()
{
	$rows = function ($payments, $deposits, $apart = true) {
		$rows = array();
		$balance = 0;

		for ($i = 1; $i <= $payments + $deposits; $i++) {
			if ($apart && ($i === $payments + 1)) {
				$rows[] = array('heading' => true, 'description' => 'total', 'running_balance' => $balance);
				$rows[] = array('heading' => true, 'description' => 'before', 'running_balance' => $balance);
			}

			$balance += ($i <= $payments) ? 10 : -1;
			$rows[] = array('description' => 'row ' . $i, 'running_balance' => $balance);
		}

		return $rows;
	};
	$told = function ($fold) {
		$headings = array_filter($fold['rows'], function ($row) { return !empty($row['heading']); });
		return array(count($fold['rows']) - count($headings), $fold['folded'], $fold['folded_deposits'], $fold['opening'], array_values(array_column($headings, 'running_balance')));
	};

	pg_assert_same(array(6, 0, 0, null, array()), $told(erp_reconciliation_fold($rows(6, 0, false), 6)));
	pg_assert_same(array(6, 3, 0, 30, array()), $told(erp_reconciliation_fold($rows(9, 0, false), 6)), 'without a deposit the earliest are in the opening balance');
	pg_assert_same(array(6, 0, 3, null, array(10, 7)), $told(erp_reconciliation_fold($rows(1, 8), 6)), 'many deposits: the total owed stays');
	pg_assert_same(array(6, 5, 5, 50, array(80, 75)), $told(erp_reconciliation_fold($rows(8, 8), 6)), 'half each');
	pg_assert_same(array(6, 4, 0, 40, array(80, 80)), $told(erp_reconciliation_fold($rows(8, 2), 6)));
}

// The API names the same sums, and nothing of the file's answer is gone.
function test_erp_reconciliation_api_names_the_sums()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');

	$file = array('filename' => 'a.pdf', 'content_type' => 'application/pdf', 'size' => 1, 'content_base64' => 'YQ==');
	$balance = array('base' => 30000, 'fc' => 30000, 'other' => 0, 'currency' => '');
	$sums = array('owed' => array('base' => 60000, 'fc' => 60000) + $balance, 'deposits' => array(
		array('direction' => 'sales', 'currency' => 'EUR', 'amount' => 100), array('direction' => 'purchase', 'currency' => 'USD', 'amount' => 200)));
	$with = erp_api_reconciliation_present($file, '2026-06-15', $balance, $sums);
	$without = erp_api_reconciliation_present($file, '2026-06-15', $balance, null);

	pg_assert_same($file, array_intersect_key($with, $file));
	pg_assert_same(array(60000, 30000), array($with['owed'], $with['balance']));
	pg_assert_same(array(array('direction' => 'collection', 'currency' => 'EUR', 'amount' => 100), array('direction' => 'payment', 'currency' => 'USD', 'amount' => 200)), $with['held_deposits']);
	pg_assert_same(array(30000, array()), array($without['owed'], $without['held_deposits']));
	pg_assert_same(array_keys(erp_api_reconciliation_schema()), array_keys($with));
}
