<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer signature drawn on the quote screen
 * (edit_erp_quote.php, action sign): the form carries the hash of the quote
 * it showed and the signature is refused when the quote was changed since,
 * as the guest link refuses it (erp_quote_link_shown_matches()), so the
 * customer never signs lines or totals they were not shown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function erp_quote_panel_sign_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
}

function test_erp_quote_panel_sign_form_carries_the_shown_quote()
{
	$source = erp_quote_panel_sign_test_source();
	$form = strpos($source, '<input type="hidden" name="erp_action" value="sign" />');

	pg_assert_true($form !== false, 'the sign form is drawn');
	pg_assert_contains('name="d" value="\' . h(erp_signature_document_hash_quote($quote))', substr($source, (int) $form, 400), 'with the hash of the quote it shows');
}

function test_erp_quote_panel_sign_refuses_a_quote_changed_since_it_was_shown()
{
	$source = erp_quote_panel_sign_test_source();
	$action = strpos($source, "if (\$action === 'sign') {");
	$check = strpos($source, "erp_quote_link_shown_matches((string) (\$_POST['d'] ?? ''), \$quote)");
	$store = strpos($source, '$stored = erp_quote_panel_sign(');

	pg_assert_true(($action !== false) && ($check !== false) && ($check > $action), 'the sign action compares what was shown');
	pg_assert_true(($store !== false) && ($store > $check), 'before the signature is kept');
	pg_assert_contains("'d', 'signer_name'", $source, 'the posted hash is one value');

	$sign = pg_test_function_source('erp_quote_panel_sign');
	$shown = strpos($sign, 'erp_quote_link_shown_matches($shown_hash, $quote)');
	pg_assert_true(($shown !== false) && ($shown < strpos($sign, "erp_signature_store('quote'")), 'and compares it again under the lock');
}

// The screen's signature is written as the guest link writes it: one
// transaction under the quote's row lock, the state read again under it, and
// a refused move rolls the signature back instead of leaving it on a quote a
// Cancel or an invoice pressed in the same instant has closed.
function test_erp_quote_panel_sign_under_the_quote_lock()
{
	$page = erp_quote_panel_sign_test_source();
	$action = strpos($page, "if (\$action === 'sign') {");
	$call = strpos($page, 'erp_quote_panel_sign($quote_id, $png, $signer_name');

	pg_assert_true(($action !== false) && ($call !== false) && ($call > $action), 'the sign action writes through erp_quote_panel_sign()');
	pg_assert_false(strpos(substr($page, (int) $action, 4000), "erp_signature_store('quote'") !== false, 'never the signature on its own');
	pg_assert_false(strpos(substr($page, (int) $action, 4000), "erp_quote_set_status(\$quote_id, 'accepted'") !== false, 'nor a move whose answer is dropped');

	$source = pg_test_function_source('erp_quote_panel_sign');
	$begin = strpos($source, 'erp_tx_begin()');
	$lock = strpos($source, 'FOR UPDATE');
	$state = strpos($source, 'erp_quote_state(');
	$shown = strpos($source, 'erp_quote_link_shown_matches(');
	$store = strpos($source, "erp_signature_store('quote'");
	$move = strpos($source, '$moved = erp_quote_set_status(');
	$commit = strpos($source, 'erp_tx_commit()');

	pg_assert_true(($begin !== false) && ($lock !== false) && ($begin < $lock), 'the transaction opens, then the quote row is locked');
	pg_assert_true(($state !== false) && ($shown !== false) && ($lock < $state) && ($lock < $shown), 'the state and the shown quote are read under the lock');
	pg_assert_true(($store !== false) && ($state < $store) && ($shown < $store), 'before the signature is kept');
	pg_assert_true(($move !== false) && ($store < $move), 'the move follows the signature');
	pg_assert_contains("if (!\$moved['success'])", $source, 'and its answer is kept');
	pg_assert_contains('erp_quote_signature_undo(', $source, 'a refusal undoes the signature');
	pg_assert_true(($commit !== false) && ($move < $commit), 'the commit comes last');
}
