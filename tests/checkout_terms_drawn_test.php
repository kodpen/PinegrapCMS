<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the terms and conditions checkbox of a checkout page
 * (includes/fn/legal_documents.php): the server asks for it only when the
 * page last drawn for the visitor carried it, a posted value cannot skip a
 * drawn control, and every checkout renderer records what it drew.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_checkout_terms_drawn_reads_the_control()
{
	pg_assert_true(pg_checkout_terms_drawn('<div class="order_terms"><input type="checkbox" id="terms" name="terms" value="1" required></div>'), 'the classic control');
	pg_assert_true(pg_checkout_terms_drawn("<input name='terms' type=checkbox>"), 'single quotes');
	pg_assert_true(pg_checkout_terms_drawn('<INPUT type="checkbox" name=terms>'), 'unquoted, upper case');
	pg_assert_false(pg_checkout_terms_drawn('<input type="checkbox" name="legal_contract" value="1">'), 'a legal document box');
	pg_assert_true(pg_checkout_terms_drawn('<input type="checkbox" name="agree_terms" value="1">'), 'the designer express order\'s box');
	pg_assert_false(pg_checkout_terms_drawn('<input type="checkbox" name="my_terms" value="1">'), 'another field ending in terms');
	pg_assert_false(pg_checkout_terms_drawn('<input type="checkbox" name="terms_extra">'), 'another field starting with terms');
	pg_assert_false(pg_checkout_terms_drawn('<a href="/terms">terms and conditions</a>'), 'a link only');
}

function test_checkout_terms_note_keeps_what_the_page_drew()
{
	$saved = $_SESSION ?? null;
	$_SESSION = array();

	$button = '<input type="submit" name="submit_purchase_now" value="Purchase">';

	pg_checkout_terms_note(12, '<form><input type="checkbox" name="terms">' . $button . '</form>');
	pg_assert_same(true, $_SESSION['ecommerce']['terms_drawn'][12], 'drawn');

	pg_checkout_terms_note(12, '<form>' . $button . '</form>');
	pg_assert_same(false, $_SESSION['ecommerce']['terms_drawn'][12], 'the layout without the control');

	pg_checkout_terms_note(12, '<p>Your cart is empty.</p>');
	pg_assert_same(false, $_SESSION['ecommerce']['terms_drawn'][12], 'no purchase button: the last checkout draw stays');

	pg_checkout_terms_note(0, '<form>' . $button . '</form>');
	pg_assert_false(isset($_SESSION['ecommerce']['terms_drawn'][0]), 'no page id, nothing kept');

	$_SESSION = $saved;
}

function test_checkout_terms_required_rule()
{
	pg_assert_false(pg_checkout_terms_required('', 12, array()), 'no terms page');
	pg_assert_false(pg_checkout_terms_required('', 12, array('terms_drawn' => array(12 => true))), 'no terms page, drawn before');
	pg_assert_true(pg_checkout_terms_required('terms', 12, array()), 'nothing recorded: required');
	pg_assert_true(pg_checkout_terms_required('terms', 12, null), 'no cart session: required');
	pg_assert_true(pg_checkout_terms_required('terms', 12, array('terms_drawn' => array(12 => true))), 'drawn: required');
	pg_assert_false(pg_checkout_terms_required('terms', 12, array('terms_drawn' => array(12 => false))), 'drawn without it: not required');
	pg_assert_false(pg_checkout_terms_required('terms', '12', array('terms_drawn' => array(12 => false))), 'posted page id string');
	pg_assert_true(pg_checkout_terms_required('terms', 13, array('terms_drawn' => array(12 => false))), 'another page drawn without it');
	pg_assert_true(pg_checkout_terms_required('terms', 12, array('terms_drawn' => 'x')), 'a malformed record: required');
}

// submit_order.php asks the rule, never the posted fields, and every
// checkout renderer records what it drew.
function test_checkout_terms_wiring()
{
	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_true(strpos($submit, "pg_checkout_terms_required(\$terms_page_name, \$page_id, \$_SESSION['ecommerce'] ?? null)") !== false, 'submit_order.php asks the rule');
	pg_assert_false(strpos($submit, 'if ($terms_page_name) {') !== false, 'no bare terms page check left');

	$content = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_same(2, substr_count($content, 'pg_checkout_terms_note('), 'classic express order and order preview');

	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_preview.php');
	pg_assert_true(strpos($widget, 'pg_checkout_terms_note($page_id, $rendered)') !== false, 'the designer order preview widget');
}
