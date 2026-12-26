<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose account a cart becomes when it is opened through its
 * saved-cart link (?r=): the signed-in opener's, or no account for a guest.
 * The order used to stay on the account that built the cart, which then saw
 * the buyer's billing details in its order history and View Order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php');

// The classic pages' link and what it runs: retrieve_order() opens the order
// with pg_cart_link_open(), as a cart that comes back by itself does.
function cart_link_open_source()
{
	$retrieve = file_get_contents(PG_FUNCTIONS_DIR . '/retrieve_order.php');
	pg_assert_true(strpos($retrieve, 'pg_cart_link_open(') !== false, 'retrieve_order() opens the order');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php');
	$start = (int) strpos($source, 'function pg_cart_link_open(');

	return substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}

// A signed-in opener takes the order over; the same account on another
// device writes nothing.
function test_cart_link_owner_signed_in_opener()
{
	pg_assert_same(array('user_id' => 7, 'contact_id' => 70), pg_cart_link_owner(array('user_id' => 3, 'contact_id' => 30), true, false, 7, 70));
	pg_assert_same(array('user_id' => 7, 'contact_id' => 0), pg_cart_link_owner(array('user_id' => 0, 'contact_id' => 0), true, false, '7', null));
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => '3', 'contact_id' => '30'), true, false, 3, 30));
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => '3', 'contact_id' => '0'), true, false, '3', null));
}

// A guest opener leaves the order with no account; a guest cart stays so.
function test_cart_link_owner_guest_opener()
{
	pg_assert_same(array('user_id' => 0, 'contact_id' => 0), pg_cart_link_owner(array('user_id' => 3, 'contact_id' => 30), false, false, '', ''));
	pg_assert_same(array('user_id' => 0, 'contact_id' => 0), pg_cart_link_owner(array('user_id' => 0, 'contact_id' => 30), false, false, '', ''));
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => '0', 'contact_id' => '0'), false, false, '', ''));
}

// Staff ghosting a customer act as that customer: the order is not moved,
// as initialize_order() does not rebind it either.
function test_cart_link_owner_ghost_keeps_owner()
{
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => 3, 'contact_id' => 30), true, true, 7, 70));
}

// A builder completing their own cart after someone else opened the link gets
// it back: the checkout's initialize_order() rebinds a session order to the
// signed-in visitor, and the pages that open a link call the take-over.
function test_cart_link_owner_wired_into_both_entry_points()
{
	$ecommerce = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_true(strpos($ecommerce, "db_q(\"UPDATE orders SET user_id = ?, contact_id = ? WHERE id = ?\"") !== false, 'initialize_order() rebinds a session order');

	$retrieve = cart_link_open_source();
	pg_assert_true(strpos($retrieve, 'pg_cart_link_take_over(') !== false, 'retrieve_order() takes the order over');

	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_true(strpos($widget, 'pg_cart_link_take_over(') !== false, 'the designer widgets take the order over');
}

// An opened link clears the billing details whoever filled the cart before
// left on the row, on every checkout screen: the designer cart and express
// order widgets kept them and prefilled the builder's name, address, phone
// and e-mail for the opener, who then sent them with their own order.
function test_cart_link_reset_columns_cover_the_prefilled_billing_fields()
{
	$columns = function_exists('pg_cart_link_reset_columns') ? pg_cart_link_reset_columns() : array();

	foreach (array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
		'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code',
		'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address',
		'referral_source_code', 'custom_field_1', 'custom_field_2', 'po_number') as $column) {
		pg_assert_same('', $columns[$column] ?? null, $column . ' is cleared');
	}

	pg_assert_same('0', $columns['billing_complete'] ?? null, 'the billing step is open again');
	pg_assert_same('0', $columns['billing_address_verified'] ?? null, 'the verified address is not kept');
}

// The builder's tax position goes with their billing details: a kept
// tax-exempt flag or VIES-confirmed VAT id priced the opener's cart without
// tax and drew the billing form with the builder's VAT id and ticked box.
function test_cart_link_reset_columns_clear_the_tax_exemption_and_vat_id()
{
	$with_vat = function_exists('pg_cart_link_reset_columns') ? pg_cart_link_reset_columns(true) : array();

	pg_assert_same('0', $with_vat['tax_exempt'] ?? null, 'the tax exemption is cleared');
	pg_assert_same('', $with_vat['vat_id'] ?? null, 'the VAT id is cleared');
	pg_assert_same('0', $with_vat['vat_checked_at'] ?? null, 'the VAT check time is cleared');
	pg_assert_same('', $with_vat['vat_request_id'] ?? null, 'the VIES consultation number is cleared');

	$without_vat = function_exists('pg_cart_link_reset_columns') ? pg_cart_link_reset_columns(false) : array();

	pg_assert_same('0', $without_vat['tax_exempt'] ?? null, 'the tax exemption is cleared before the VAT columns exist');
	pg_assert_true(!array_key_exists('vat_id', $without_vat) && !array_key_exists('vat_checked_at', $without_vat)
		&& !array_key_exists('vat_request_id', $without_vat), 'no VAT column is written before the migration step adds them');
}

// Opens an order through its link, the take-over and the reset as both entry
// points run them, in a PHP process of its own with db_q() replaced by a
// recorder, and answers the calls made (SQL, parameters). $order is the row
// (null: not an incomplete order), $user_id the signed-in opener (0: guest).
function cart_link_reset_billing_calls($order_id, $order = null, $user_id = 0)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgclrb');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$order_id = ' . var_export($order_id, true) . ';' . "\n"
		. '$GLOBALS["order"] = ' . var_export($order, true) . ';' . "\n"
		. 'define("USER_LOGGED_IN", ' . var_export($user_id > 0, true) . ');' . "\n"
		. 'define("USER_ID", ' . var_export($user_id, true) . ');' . "\n"
		. 'define("USER_CONTACT_ID", ' . var_export($user_id * 10, true) . ');' . "\n"
		. <<<'PHP'
$GLOBALS['calls'] = array();
function pg_db_not_keeping($work) { return $work(); }
function pg_schema_has($table, $column) { return true; }
function db_q($sql, array $params = array()) { $GLOBALS['calls'][] = array(preg_replace('/\s+/', ' ', trim($sql)), $params); return true; }
function db_item($sql) { return $GLOBALS['order']; }
function db_items($sql) { return array(); }
function pg_vat_order_ready() { return true; }
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php');
$own = pg_cart_link_take_over($order_id);
pg_cart_link_reset_billing($order_id, $own);
echo json_encode($GLOBALS['calls']);
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the recorded run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

// The custom billing form's answers (form_data rows of the order with no
// recipient and no line) were prefilled for the opener: a store asking for a
// national ID or a tax number showed the builder's to whoever opened the link.
function test_cart_link_reset_billing_removes_the_custom_billing_answers()
{
	$calls = cart_link_reset_billing_calls(42);

	if ($calls === null) {
		return;
	}

	$deletes = array();

	foreach ($calls as $call) {
		if (stripos($call[0], 'DELETE FROM form_data') === 0) {
			$deletes[] = $call;
		}
	}

	pg_assert_same(1, count($deletes), 'the custom billing answers are deleted');

	if ($deletes) {
		$sql = $deletes[0][0];
		pg_assert_true(strpos($sql, 'ship_to_id = 0') !== false && strpos($sql, 'order_item_id = 0') !== false, 'only the billing answers, not a recipient\'s or a line\'s');
		pg_assert_true(strpos($sql, "status = 'incomplete'") !== false, 'only while the order is incomplete');
		pg_assert_same(array(42, 42), $deletes[0][1], 'bound to the order');
	}

	pg_assert_same(array(), cart_link_reset_billing_calls(0), 'no order, nothing written');
}

// The applied_gift_cards deletes among the recorded calls.
function cart_link_gift_card_deletes($calls)
{
	$deletes = array();

	foreach ($calls as $call) {
		if (stripos($call[0], 'DELETE FROM applied_gift_cards') === 0) {
			$deletes[] = $call;
		}
	}

	return $deletes;
}

// The gift cards on the order are the builder's money: they stayed, and the
// opener's checkout showed them and spent them (#17592).
function test_cart_link_reset_billing_takes_the_gift_cards_off_for_another_person()
{
	$openers = array(
		'a guest opening an account\'s cart'        => array(array('user_id' => '3', 'contact_id' => '30'), 0),
		'another account opening an account\'s cart' => array(array('user_id' => '3', 'contact_id' => '30'), 7),
		'a guest opening a guest\'s cart'            => array(array('user_id' => '0', 'contact_id' => '0'), 0),
		'an account opening a guest\'s cart'         => array(array('user_id' => '0', 'contact_id' => '0'), 7),
	);

	foreach ($openers as $who => $case) {
		$calls = cart_link_reset_billing_calls(42, $case[0], $case[1]);

		if ($calls === null) {
			return;
		}

		$deletes = cart_link_gift_card_deletes($calls);
		pg_assert_same(1, count($deletes), $who . ': the applied gift cards are taken off');

		if ($deletes) {
			pg_assert_true(strpos($deletes[0][0], "status = 'incomplete'") !== false, 'a completed order keeps the cards that paid it');
			pg_assert_same(array(42, 42), $deletes[0][1], 'bound to the order');
		}
	}
}

// The account the cart already belongs to, on another device, keeps the gift
// card it applied; its billing details are asked again as for everybody.
function test_cart_link_reset_billing_keeps_the_gift_cards_of_the_same_account()
{
	$calls = cart_link_reset_billing_calls(42, array('user_id' => '3', 'contact_id' => '30'), 3);

	if ($calls === null) {
		return;
	}

	pg_assert_same(array(), cart_link_gift_card_deletes($calls), 'the own gift card stays');
	pg_assert_true(isset($calls[0]) && strpos($calls[0][0], 'UPDATE orders SET billing_salutation') === 0, 'the billing details are cleared');

	// A changed contact on the account moves the row, not the person.
	$calls = cart_link_reset_billing_calls(42, array('user_id' => '3', 'contact_id' => '99'), 3);
	pg_assert_same(array(), cart_link_gift_card_deletes((array) $calls), 'the own gift card stays with another contact on the row');
}

// Both entry points hand the take-over's answer to the reset.
function test_cart_link_gift_cards_wired_into_both_entry_points()
{
	foreach (array(
		'/retrieve_order.php'                    => cart_link_open_source(),
		'/includes/fn/widgets_express_order.php' => file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php'),
	) as $file => $code) {
		pg_assert_true((bool) preg_match('/\$own_cart = pg_cart_link_take_over\(([^()]+)\);.*pg_cart_link_reset_billing\(\1, \$own_cart\);/s', $code), $file . ' tells the reset whose cart it is');
	}
}

function test_cart_link_reset_billing_wired_into_both_entry_points()
{
	$retrieve = cart_link_open_source();
	pg_assert_true(strpos($retrieve, 'pg_cart_link_reset_billing(') !== false, 'retrieve_order() clears the billing details');

	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_true(strpos($widget, 'pg_cart_link_reset_billing(') !== false, 'the designer widgets clear the billing details');
}

// A left-cart message's link opened on a classic cart or express order page
// counts as the cart coming back, as on the designer widgets: the classic
// pages recorded no restore, so Recovered carts showed fewer carts coming
// back and the touch never got its click.
function test_cart_link_classic_pages_record_the_restore()
{
	$retrieve = file_get_contents(PG_FUNCTIONS_DIR . '/retrieve_order.php');
	pg_assert_true(strpos($retrieve, 'pg_cart_recovery_restored(') !== false, 'retrieve_order() marks the touch restored');
}

// The visit that opened the link is the cart's: a campaign code it came with
// replaces the order's, an empty one keeps the earlier code; the UTM fields
// move together, only when the visit carries a source.
function test_cart_link_visit_columns()
{
	$utm = array('utm_source' => 'mail', 'utm_medium' => 'email', 'utm_campaign' => 'cart', 'utm_term' => '', 'utm_content' => 'button');
	$columns = function_exists('pg_cart_link_visit_columns') ? pg_cart_link_visit_columns('SPRING', $utm) : null;

	pg_assert_same(array('tracking_code' => 'SPRING') + $utm, $columns, 'code and UTM written');
	pg_assert_same(array(), function_exists('pg_cart_link_visit_columns') ? pg_cart_link_visit_columns('', array('utm_source' => '')) : null, 'nothing new: nothing written');
	pg_assert_same(array('tracking_code' => 'X'), function_exists('pg_cart_link_visit_columns') ? pg_cart_link_visit_columns('X', array()) : null, 'no UTM source: the UTM fields stay');
}

// Both entry points record the visit (the order's address, campaign code and
// UTM, the visit's "order retrieved"): the designer cart and express order
// widgets wrote none of it, so a cart restored there from the reminder
// e-mail kept the builder's address and the visit report missed it.
function test_cart_link_visit_wired_into_both_entry_points()
{
	$retrieve = cart_link_open_source();
	pg_assert_true(strpos($retrieve, 'pg_cart_link_record_visit(') !== false, 'retrieve_order() records the visit');

	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_true(strpos($widget, 'pg_cart_link_record_visit(') !== false, 'the designer widgets record the visit');
}
