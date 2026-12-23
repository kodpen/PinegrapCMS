<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a visitor who signs in half way: what a session keeps when
 * another account signs in to it (includes/authentication.php), the cart a
 * sign-in binds to the account (connect_user_to_order.php) and prices again
 * (includes/fn/market_cart.php), and whose draft a stepped form shows
 * (includes/fn/custom_form_steps.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// ── Another account in the same session ────────────────────────────────

function _test_half_way_session($user_id)
{
	return array(
		'sessionuserid' => $user_id,
		'sessionusername' => $user_id ? 'ayse' : '',
		'ecommerce' => array(
			'order_id' => 7, 'completed_order_id' => 6, 'recipients' => array('Mum'),
			'special_offer_code' => 'TEN', 'currency_id' => 3, 'market_country' => 'TR',
		),
		'chat' => array('conversation' => 4),
		'software' => array(
			'token' => 'old', 'visitor_id' => 12, 'utm_source' => 'mail', 'device_type' => 'desktop',
			'signin_opened' => 9, 'auth_selector' => '0123456789abcdef01234567', 'auth_user_id' => 9,
			'submitted_form_reference_codes' => array('ABC'), 'added_comments' => array(5), 'ghost' => true,
			'api_new_credentials' => 'secret',
			'liveforms' => array(
				'set_password' => array('k' => 'x'),
				'billing_information' => array('billing_first_name' => 'Ayse'),
			),
		),
	);
}

function test_half_way_other_account_starts_clean()
{
	// A password reset link opened in a browser somebody else is signed in
	// to: the cart, its billing details and the last receipt were shown to
	// the person who signed in.
	$_SESSION = _test_half_way_session(5);
	pg_session_sign_in(9, 'bora');

	pg_assert_same(9, $_SESSION['sessionuserid']);
	pg_assert_same(array('currency_id' => 3, 'market_country' => 'TR'), $_SESSION['ecommerce'], 'no cart, receipt or recipient of the account before');
	pg_assert_true(!isset($_SESSION['chat']), 'nor its chat');

	foreach (array('submitted_form_reference_codes', 'added_comments', 'ghost', 'api_new_credentials') as $key) {
		pg_assert_true(!isset($_SESSION['software'][$key]), 'nor ' . $key);
	}

	pg_assert_same(array('set_password'), array_keys($_SESSION['software']['liveforms']), 'only the sign-in screens keep their form');
	pg_assert_same(12, $_SESSION['software']['visitor_id'], 'the visit goes on');
	pg_assert_same('mail', $_SESSION['software']['utm_source']);
	pg_assert_same(9, $_SESSION['software']['signin_opened'], 'what the sign-in under way left for itself stays');
	pg_assert_same('0123456789abcdef01234567', $_SESSION['software']['auth_selector'], 'the device token just made for the new account too');
	$_SESSION = array();
}

function test_half_way_guest_and_same_account_keep_the_session()
{
	foreach (array(0, 9) as $before) {
		$_SESSION = _test_half_way_session($before);
		pg_session_sign_in(9, 'bora');
		pg_assert_same(7, $_SESSION['ecommerce']['order_id'], 'the cart goes on');
		pg_assert_same(array('Mum'), $_SESSION['ecommerce']['recipients']);
		pg_assert_true(isset($_SESSION['software']['liveforms']['billing_information']), 'and what was typed');
	}
	$_SESSION = array();
}

// ── The guest's cart at the sign-in ────────────────────────────────────

function test_half_way_cart_past_billing_joins_the_account()
{
	// The billing step gives a guest's order a contact. The sign-in then
	// left the order as it was: not in the account's order history, and lost
	// with the session.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');

	pg_assert_true(pg_order_joins_at_sign_in(array('user_id' => '0', 'contact_id' => '0')), 'a cart before the billing step');
	pg_assert_true(pg_order_joins_at_sign_in(array('user_id' => '0', 'contact_id' => '7')), 'a cart past it');
	pg_assert_true(!pg_order_joins_at_sign_in(array('user_id' => '5', 'contact_id' => '7')), 'never an order that has an account');
	pg_assert_true(!pg_order_joins_at_sign_in(null), 'nor one that is gone');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/connect_user_to_order.php'), 'if (!pg_order_joins_at_sign_in($order)) {') !== false, 'every sign-in path asks it');
}

function test_half_way_cart_is_priced_for_the_account()
{
	// Signed in at the order preview, a member paid the guest's price: the
	// preview reads the lines and the offers as the cart left them.
	$code = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('ECOMMERCE_SHIPPING', false);
$GLOBALS['calls'] = array();
function pg_schema_has($table, $column) { return true; }
function db_item($sql) { return $GLOBALS['order']; }
function update_order_item_prices() { $GLOBALS['calls'][] = 'prices'; }
function apply_offers_to_cart() { $GLOBALS['calls'][] = 'offers'; }
function pg_order_display_begin($order_id) { return null; }
require PG_FUNCTIONS_DIR . '/includes/fn/market_cart.php';
$GLOBALS['order'] = json_decode($argv[2], true);
$_SESSION = array('ecommerce' => json_decode($argv[3], true));
pg_cart_follow_sign_in();
pg_cart_follow_sign_in();
echo json_encode(array($GLOBALS['calls'], isset($_SESSION['ecommerce']['signed_in_order_id'])));
PHP;
	$run = function ($order, $ecommerce) use ($code) {
		return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' -- '
			. escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg(json_encode($order)) . ' ' . escapeshellarg(json_encode($ecommerce)) . ' 2>&1'), true);
	};
	$open = array('status' => 'incomplete', 'type' => '');

	pg_assert_same(array(array('prices', 'offers'), false), $run($open, array('order_id' => 7, 'signed_in_order_id' => 7)), 'worked out again, once');
	pg_assert_same(array(array(), false), $run($open, array('order_id' => 7)), 'nobody signed in');
	pg_assert_same(array(array(), false), $run($open, array('order_id' => 8, 'signed_in_order_id' => 7)), 'another cart since');
	pg_assert_same(array(array(), false), $run(array('status' => 'complete', 'type' => ''), array('order_id' => 7, 'signed_in_order_id' => 7)), 'never a placed order');

	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/connect_user_to_order.php'), "\$_SESSION['ecommerce']['signed_in_order_id'] = ") !== false, 'the sign-in leaves the mark');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/market_cart.php');
	$begin = substr($src, (int) strpos($src, 'function pg_market_cart_display_begin()'), 200);
	pg_assert_true(strpos($begin, 'pg_cart_follow_sign_in();') !== false, 'every cart and checkout page asks before it draws');
}

// ── The draft of a form in steps ───────────────────────────────────────

function test_half_way_form_draft_belongs_to_its_person()
{
	// A member's answers stayed in the tab after the sign-out and filled the
	// form for the next person on the same computer.
	$html = _pg_cf_steps_progress_html(array(array('title' => 'One'), array('title' => 'Two')), 'pg-cf-draft:form:7');
	pg_assert_true(strpos($html, 'data-pg-draft="pg-cf-draft:form:7" data-pg-draft-person="0"') !== false, 'the page says whose draft it may show');
	pg_assert_true(strpos(_pg_cf_steps_progress_html(array(array('title' => 'One'), array('title' => 'Two'))), 'data-pg-draft-person') === false, 'nothing where no draft is kept');

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_steps.php');
	pg_assert_true(strpos($src, 'who:who,v:{}') !== false, 'the draft names its person');
	pg_assert_true(strpos($src, '((d.who||"0")!=="0"&&d.who!==who))return null;') !== false, 'an account\'s draft is shown to that account only');
	pg_assert_true(strpos($src, 'if(draft&&(draft.who||"0")!==who)save();') !== false, 'a guest\'s draft becomes the account\'s at the sign-in');
}
