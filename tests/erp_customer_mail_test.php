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
