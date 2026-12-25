<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a signed-in member's cart, checkout or site form sent between an
 * update's files and its database steps (includes/fn/maintenance_mode.php):
 * what is kept in the session, what never is, what the notice says, and that
 * the order screens ask before they write anything.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

// The form whose session fields a script's page is drawn from; no other
// script's post is held.
function test_update_post_form_name()
{
	pg_assert_same('shopping_cart', pg_upgrade_post_form('shopping_cart.php', array('page_id' => '7')));
	pg_assert_same('express_order', pg_upgrade_post_form('express_order.php', array()));
	pg_assert_same('order_preview', pg_upgrade_post_form('order_preview.php', array()));
	pg_assert_same('12', pg_upgrade_post_form('custom_form.php', array('page_id' => '12')));
	pg_assert_same('', pg_upgrade_post_form('custom_form.php', array('page_id' => 'express_order')), 'a site form is named by its page id only');
	pg_assert_same('', pg_upgrade_post_form('custom_form.php', array('page_id' => array('12'))));
	pg_assert_same('', pg_upgrade_post_form('custom_form.php', array()));
	pg_assert_same('', pg_upgrade_post_form('index.php', array('page_id' => '12')), 'the sign-in screen');
	pg_assert_same('', pg_upgrade_post_form('edit_page.php', array('page_id' => '12')), 'a panel screen');
}

// Card fields, passwords and one-use answers are never kept.
function test_update_post_secret_fields()
{
	foreach (array('card_number', 'card_verification_number', 'cardholder', 'expiration', 'expiration_month', 'expiration_year', 'payment_token', 'payment_blik_code') as $name) {
		pg_assert_same('card', pg_upgrade_post_field_kind($name), $name);
	}

	foreach (array('password', 'Password', 'new_password', 'password_verify', 'passcode', 'captcha_submitted_answer', 'captcha_validation', 'pg_form_issued', 'token') as $name) {
		pg_assert_same('drop', pg_upgrade_post_field_kind($name), $name);
	}

	foreach (array('12', 'billing_first_name', 'gift_card_code', 'payment_method', 'notes', 'terms', 'special_offer_code', 'submit_purchase_now', 'page_id', 'quantity') as $name) {
		pg_assert_same('keep', pg_upgrade_post_field_kind($name), $name);
	}
}

// The typed values reach the form's session fields, as after a refused
// submit; a secret kept by an earlier submit is cleared too.
function test_update_post_kept_in_session()
{
	$session = isset($_SESSION) ? $_SESSION : null;
	$request = $_REQUEST;

	$_SESSION = array('software' => array('liveforms' => array('express_order' => array(0 => array('card_number' => array('value' => '4111111111111111'))))));
	$_REQUEST = array('page_id' => '7', 'billing_first_name' => ' Ayşe ', 'notes' => "one\ntwo", 'card_number' => '5528790000000008', 'card_verification_number' => '123', 'expiration' => '12/30', 'password' => 'secret1', 'colors' => array('red', 'blue'), 'terms' => '1');

	$found = pg_upgrade_keep_post('express_order');
	$form = new liveform('express_order');
	$stored = serialize($_SESSION);

	$_SESSION = $session;
	$_REQUEST = $request;

	pg_assert_same(true, $found['card']);
	pg_assert_contains('Ayşe', $stored);
	pg_assert_contains("one\ntwo", $stored);
	pg_assert_contains('blue', $stored);

	foreach (array('5528790000000008', '4111111111111111', '12/30', 'secret1', '"123"') as $secret) {
		pg_assert_false(strpos($stored, $secret) !== false, $secret);
	}
}

// An empty card field is no card to type again.
function test_update_post_empty_card()
{
	$session = isset($_SESSION) ? $_SESSION : null;
	$request = $_REQUEST;

	$_SESSION = array();
	$_REQUEST = array('page_id' => '7', 'card_number' => '', 'payment_method' => 'Offline Payment');
	$found = pg_upgrade_keep_post('order_preview');

	$_SESSION = $session;
	$_REQUEST = $request;

	pg_assert_same(false, $found['card']);
}

function test_update_post_has_file()
{
	pg_assert_false(pg_upgrade_post_has_file(array()));
	pg_assert_false(pg_upgrade_post_has_file(array('12' => array('name' => '', 'error' => UPLOAD_ERR_NO_FILE))));
	pg_assert_true(pg_upgrade_post_has_file(array('12' => array('name' => 'cv.pdf', 'error' => UPLOAD_ERR_OK))));
	pg_assert_true(pg_upgrade_post_has_file(array('12' => array('name' => array('', 'a.pdf'), 'error' => array(4, 0)))));
}

// A line's own figure sent back is no change; another quantity or donation
// amount is.
function test_update_post_cart_figures()
{
	$separators = array('decimal' => ',', 'thousands' => '.');
	$lines = array(
		array('id' => '4', 'quantity' => '2', 'added_by_offer' => '0', 'amount' => 14.95),
		array('id' => '5', 'quantity' => '1', 'added_by_offer' => '0', 'amount' => 1250.0),
	);

	pg_assert_false(pg_upgrade_cart_figures_changed($lines, null, null, $separators));
	pg_assert_false(pg_upgrade_cart_figures_changed($lines, array('4' => '2'), array('5' => '1.250,00'), $separators));
	pg_assert_true(pg_upgrade_cart_figures_changed($lines, array('4' => '3'), null, $separators));
	pg_assert_true(pg_upgrade_cart_figures_changed($lines, array('4' => '2'), array('5' => '1.300,00'), $separators));
	pg_assert_false(pg_upgrade_cart_figures_changed($lines, 'x', array('5' => array('1')), $separators));
}

// The notice prints nothing that was typed and holds no form; its only
// address is the page's own, escaped.
function test_update_post_notice()
{
	$notice = pg_upgrade_post_notice('/checkout?a=1&b="x"', true, true, true, true);

	pg_assert_contains(h(lang('No order was placed and no payment was taken.')), $notice);
	pg_assert_contains(h(lang('Card details are not kept, please enter them again.')), $notice);
	pg_assert_contains(h(lang('Files are not kept, please choose them again.')), $notice);
	pg_assert_contains(h(lang('Quantities and amounts changed in the cart are not kept, please enter them again.')), $notice);
	pg_assert_contains('href="/checkout?a=1&amp;b=&quot;x&quot;"', $notice);
	pg_assert_false(stripos($notice, '<form') !== false);
	pg_assert_false(stripos($notice, '<input') !== false);

	// A designed error page strips the markup; the sentences stay apart.
	pg_assert_same(0, preg_match('/[.!?]\S/u', html_entity_decode(strip_tags($notice), ENT_QUOTES, 'UTF-8')));

	$plain = pg_upgrade_post_notice('', false, false, false, false);

	pg_assert_false(strpos($plain, '<a ') !== false, 'no page, no link');
	pg_assert_false(strpos($plain, h(lang('No order was placed and no payment was taken.'))) !== false);
	pg_assert_false(strpos($plain, h(lang('Card details are not kept, please enter them again.'))) !== false);
	pg_assert_false(strpos($plain, h(lang('Files are not kept, please choose them again.'))) !== false);
}

// The order screens ask after the token check and before anything is
// written: asked later, quick add lines and quantities were stored already
// and a second submit added them twice.
function test_update_post_gate_before_writes()
{
	foreach (array('shopping_cart.php', 'express_order.php', 'order_preview.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$token = strpos($source, 'validate_token_field();');
		$gate = strpos($source, "pg_upgrade_member_post_gate('" . $file . "');");
		$order = strpos($source, "\ninitialize_order();");

		pg_assert_true(($token !== false) && ($gate !== false) && ($order !== false) && ($token < $gate) && ($gate < $order), $file);
	}

	$auth = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$at = strpos($auth, 'function pg_require_current_schema()');
	$body = substr($auth, $at, strpos($auth, "\n}\n", $at) - $at);
	$gate = strpos($body, 'pg_upgrade_member_post_gate(');

	pg_assert_true(($gate !== false) && (strpos($body, 'if ($is_background)') < $gate) && ($gate < strpos($body, '/install/index.php')));
}

// A customer back from a payment service may have paid already: the return is
// never held, and express_order.php does not send it to the installer.
function test_update_payment_return_goes_on()
{
	foreach (array('express_order.php', 'order_preview.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$at = strpos($source, "if (!\$is_gateway_return) {\n    validate_token_field();");

		pg_assert_true($at !== false, $file);
		pg_assert_contains("pg_upgrade_member_post_gate('" . $file . "');", substr($source, $at, strpos($source, "\n}\n", $at) - $at), $file);
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');

	pg_assert_contains("&& !(\$is_gateway_return && pg_upgrade_member_waits())) {\n        \$user = validate_user();", $source);
}

// form_fields.rules comes with the update: a cart whose product has its own
// form is read without it, or an anonymous visitor's cart and a return from a
// payment service stop on the old table.
function test_update_product_form_read_on_old_table()
{
	foreach (array('includes/fn/cart_form_reads.php', 'express_order.php', 'cart_action.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains("(pg_schema_has('form_fields', 'rules') ? 'rules' : 'NULL AS rules')", $source, $file);
		pg_assert_same(0, preg_match('/^\s*rules,\s*$/m', $source), $file);
	}
}
