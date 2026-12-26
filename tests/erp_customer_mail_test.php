<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail that sends an ERP document to the customer, on the invoice and
 * the quote screens: what was typed is kept when it did not go, the answer
 * stands where the page lands, and the covering text fits the document.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A quote e-mail that did not go gives back what was typed and the guest
// link switch, whether the link was refused or the send failed.
function test_erp_quote_mail_keeps_what_was_typed()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
	$start = strpos($page, "if (\$action === 'mail') {");
	$branch = substr($page, (int) $start, strpos($page, "lang('The quote was e-mailed.')", (int) $start) - (int) $start);

	$issue = strpos($branch, 'erp_quote_link_issue(');
	$refused = strpos($branch, "\$go_card('mail');", (int) $issue);
	$kept = strpos($branch, '$keep_mail_draft();', (int) $issue);
	pg_assert_true(($kept !== false) && ($kept < $refused), 'a refused guest link keeps the words');
	pg_assert_same(2, substr_count($branch, '$keep_mail_draft();'), 'and so does a failed send');
	pg_assert_contains("'link' => !empty(\$_POST['mail_guest_link'])", $branch, 'the switch is kept too');
	pg_assert_contains('name="mail_guest_link" value="1"\' . (!empty($defaults[\'link\']) ? \' checked\' : \'\') . \'', $page, 'and drawn as it was left');
}

// Send the e-mail on the invoice screen lands on its card: the answer, a
// refused address above all, is drawn there and not at the page top.
function test_erp_invoice_mail_answers_in_its_card()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	$start = strpos($page, "if ((\$_POST['erp_action'] ?? '') === 'mail') {");
	$branch = substr($page, (int) $start, strpos($page, "#erp-mail');", (int) $start) - (int) $start);

	pg_assert_same(1, substr_count($branch, "\$_SESSION['software']['erp_invoice_mail_result'][\$invoice_id] = array("), 'the answer waits for the card');
	pg_assert_false(strpos($branch, '$liveform->') !== false, 'nothing goes to the page top');

	$card = strpos($page, '<div class="card my-7" id="erp-mail">');
	pg_assert_contains('$output_mail_result . $output_mail_form', substr($page, (int) $card, 500), 'drawn above the form');
	pg_assert_contains("((\$output_mail === '') ? \$output_mail_result : '')", $page, 'at the top when there is no card');
}

// On a phone the Recipient cell was squeezed to a few letters by the table's
// auto layout; it keeps a width and the table scrolls sideways.
function test_erp_invoice_mail_recipient_keeps_a_width()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');

	pg_assert_contains('<td class="text-break" style="min-width:14rem">\' . h(pg_privacy_shown_address($mail[\'to_address\'], \'words\'))', $page);
}

// A return invoice does not thank the customer for a purchase they sent
// back; the store's own text, once written, goes with every invoice.
function test_erp_return_invoice_mail_text()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/mail.php');

	$invoice = erp_mail_default_message(array('doc_type' => 'invoice'));
	$return = erp_mail_default_message(array('doc_type' => 'return'));

	pg_assert_same('Thank you for your purchase. Your invoice is attached to this e-mail.', $invoice);
	pg_assert_same('Your return invoice is attached to this e-mail.', $return);

	$source = pg_test_function_source('erp_mail_default_message');
	pg_assert_true(strpos($source, "if (\$stored !== '')") < strpos($source, "'return'"), 'the store\'s own text comes first');
	pg_assert_contains('erp_mail_default_message($invoice)', pg_test_function_source('erp_mail_invoice_defaults'));
}
