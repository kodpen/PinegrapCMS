<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Order Preview asks of the buyer on a site without a page that
 * takes the billing details, and what an order takes of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
require_once(__DIR__ . '/submit_order_incomplete_step_test.php');
require_once(__DIR__ . '/tax_exemption_checkout_test.php');

function test_order_preview_billing_asks_who_and_where_it_is_needed_the_address()
{
	$who = array('billing_email_address', 'billing_first_name', 'billing_last_name', 'billing_phone_number');
	$all = array_merge($who, pg_order_preview_billing_address_columns());
	$ask = function ($facts) {
		return pg_order_preview_billing_columns($facts + array('billing_page' => false, 'lines' => 1, 'recipients' => 0, 'tax_unshipped' => false, 'address_service' => false));
	};

	pg_assert_same(array(), $ask(array('billing_page' => true, 'tax_unshipped' => true, 'address_service' => true)), 'a site with a billing page is asked nothing');
	pg_assert_same(array(), $ask(array('lines' => 0)), 'nor is an empty cart');
	pg_assert_same($who, $ask(array()), 'who the buyer is, always');
	pg_assert_same($all, $ask(array('tax_unshipped' => true)), 'a taxed line that is not shipped');
	pg_assert_same($all, $ask(array('tax_unshipped' => true, 'recipients' => 1)), 'also beside a recipient');
	pg_assert_same($all, $ask(array('address_service' => true)), 'a service that reads the address, nothing shipped');
	pg_assert_same($who, $ask(array('address_service' => true, 'recipients' => 1)), 'one recipient\'s address does for the service');
	pg_assert_same($all, $ask(array('address_service' => true, 'recipients' => 2)), 'two recipients name no one address');
}

function test_order_preview_billing_services_that_read_the_address()
{
	$reads = 'pg_order_preview_billing_service_reads_address';

	pg_assert_true($reads(array('Credit/Debit Card'), 'Iyzipay') && $reads(array('Credit/Debit Card'), 'Authorize.Net'));
	pg_assert_true($reads(array('Offline Payment', 'PayTR'), '') && $reads(array('Pay With Iyzico'), ''));
	pg_assert_false($reads(array('Credit/Debit Card'), 'Stripe') || $reads(array('Credit/Debit Card'), ''));
	pg_assert_false($reads(array('Offline Payment', 'PayPal Express Checkout'), 'Iyzipay'), 'the gateway is not on for the page');
}

function test_order_preview_billing_sentences_are_the_checkouts()
{
	$needs = array('state' => true, 'zip_code' => true);
	$all = pg_order_billing_missing(array(), $needs);

	pg_assert_same($all, pg_order_preview_billing_missing(array_merge(array('billing_email_address', 'billing_first_name', 'billing_last_name', 'billing_phone_number'), pg_order_preview_billing_address_columns()), array(), $needs));
	pg_assert_same(array('billing_phone_number' => $all['billing_phone_number']), pg_order_preview_billing_missing(array('billing_phone_number'), array(), $needs), 'what is not asked is not missing');
}

function test_order_preview_billing_starts_with_the_contact_before_a_drawn_country()
{
	$contact = array('business_country' => 'CA');
	$drawn = array('billing_country' => 'US', 'billing_state' => 'TX');

	pg_assert_same('', pg_order_preview_billing_order_start($drawn, $contact)['billing_country']);
	pg_assert_same($drawn, pg_order_preview_billing_order_start($drawn, array()), 'a guest keeps it');
	pg_assert_same('US', pg_order_preview_billing_order_start($drawn + array('billing_city' => 'Austin'), $contact)['billing_country'], 'an address on the order stays');
}

function test_order_preview_billing_takes_the_one_recipients_address()
{
	$to = array('address_1' => '9 Ship St', 'address_2' => '', 'city' => 'Austin', 'state' => 'TX', 'zip_code' => '78701', 'country' => 'US', 'first_name' => 'Rec');
	$taken = pg_order_preview_billing_recipient_address(array('billing_country' => 'US'), array($to), null);

	pg_assert_same(pg_order_preview_billing_address_columns(), array_keys($taken), 'the address alone, never a name');
	pg_assert_same('9 Ship St', $taken['billing_address_1']);
	pg_assert_same(array(), pg_order_preview_billing_recipient_address(array(), array($to, $to), null), 'two recipients');
	pg_assert_same(array(), pg_order_preview_billing_recipient_address(array(), array(), null), 'none');
	pg_assert_same(array(), pg_order_preview_billing_recipient_address($taken, array($to), null), 'an address of the order\'s own stays');

	$moved = array('address_1' => '7 New St') + $to;
	pg_assert_same('7 New St', pg_order_preview_billing_recipient_address($taken, array($moved), $taken)['billing_address_1'], 'one taken before follows the recipient');
}

function test_order_preview_billing_contact_keeps_what_was_not_asked()
{
	$contact = array('salutation' => 'Dr.', 'company' => 'AkCo', 'business_address_1' => '5 King', 'business_address_2' => 'B', 'business_city' => 'Toronto', 'lead_source' => 'fair', 'business_phone' => '1');
	$order = array('billing_first_name' => 'Ada', 'billing_phone_number' => '5125550100', 'billing_company' => null);
	$values = pg_order_preview_billing_contact_values($order, $contact);

	pg_assert_same(array('Ada', '5125550100', 'Dr.', 'AkCo', '5 King', 'fair'), array($values['billing_first_name'], $values['billing_phone_number'], $values['billing_salutation'], $values['billing_company'], $values['billing_address_1'], $values['referral_source']));
	pg_assert_false(isset($values['billing_fax_number']), 'no field, so the fax stays');

	$values = pg_order_preview_billing_contact_values($order + array('billing_address_1' => '1 Main', 'billing_city' => 'Austin'), $contact);
	pg_assert_same(array('1 Main', ''), array($values['billing_address_1'], $values['billing_address_2']), 'an address is taken whole');
}

function test_order_preview_billing_stands_in_a_layout_files_billing_block()
{
	$html = '<a href="">Top</a><h4>Billing <a href="" class="btn">Update</a></h4><div> ' . PG_ORDER_PREVIEW_BILLING_PLACE . ' <br></div><button name="submit_purchase_now">';

	pg_assert_same('<a href="">Top</a><h4>Billing </h4><div> FIELDS <br></div><button name="submit_purchase_now">', pg_order_preview_billing_into_layout($html, 'FIELDS'));
	pg_assert_same('<p>x</p>', pg_order_preview_billing_into_layout('<p>x</p>', ''), 'nothing asked, nothing changed');

	$without = pg_order_preview_billing_into_layout('<form><button name="submit_purchase_now"></form>', 'FIELDS');
	pg_assert_true(strpos($without, 'FIELDS<button') !== false, 'a layout without the block: before the purchase button');
}

function test_order_preview_billing_is_opened_for_every_order_preview()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_order_preview.php');
	$open = strpos($source, 'pg_order_preview_billing_open(');

	pg_assert_true(($open !== false) && ($open < strpos($source, 'update_order_item_taxes();')), 'before the tax is taken');
	pg_assert_false(strpos($source, "if (!\$layout_data_only) {\n        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');") !== false, 'the widget is asked for too');
	pg_assert_contains("'billing_asked' => \$billing_asked,", $source, 'and told what is asked');
}

// 60 is a classic order preview page, 61 carries the designer's widget. A page
// drawn before it had the fields does not post the mark that comes with them.
function test_order_preview_billing_no_page_is_let_through_without_them()
{
	foreach (array(60 => '/shop/preview', 61 => '/shop/designed%20preview') as $page_id => $address) {
		foreach (array('without the mark' => array(), 'with the mark' => array('billing_asked' => '1')) as $name => $post) {
			$back = submit_order_step(0, 11, 20, array(20, 31), '', $page_id, $post);

			if ($back === null) {
				return;
			}

			pg_assert_same(array($address . '#order_preview_billing', array('order_preview')), $back, $address . ' ' . $name);
		}
	}
}

// Instalments skip the check of the total, but not for an address that moved.
function test_order_preview_billing_moved_address_asks_the_total_again()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_true(preg_match('/\$_pg_skip_total_check =\s+empty\(\$billing_block\[\'moved\'\]\)\s+&& \$_pg_inst_chosen >= 2/', $source) === 1);
}

// A purchase can come back before submit_order() reads the fields: what was
// typed is on the order by then.
function test_order_preview_billing_is_kept_when_a_purchase_comes_back_early()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_preview.php');
	$keep = 'pg_order_preview_billing_keep((int) ($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0));';
	$gift_card = strpos($page, 'if ($gift_card_sent_with_purchase) {');
	$recipients = strpos($page, 'if (pg_order_gift_card_recipients_missing(');

	pg_assert_contains($keep, substr($page, (int) $gift_card, (int) strpos($page, '$liveform->add_fields_to_session();') - (int) $gift_card), 'a gift card code sent with the purchase');
	pg_assert_contains($keep, substr($page, (int) $recipients, (int) strpos($page, "require(dirname(__FILE__) . '/submit_order.php');") - (int) $recipients), 'a gift card without its recipient');

	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$incomplete = strpos($submit, 'if ($incomplete_recipient_id) {');

	pg_assert_contains($keep, substr($submit, (int) $incomplete, (int) strpos($submit, '$ask_shipping_again($incomplete_recipient_id') - (int) $incomplete), 'a recipient whose shipping is asked again');
}

// The page has no tax-exempt box: the buyer's certificate answers for it.
function test_order_preview_billing_certificate_holds_without_a_box()
{
	$texas = array('certificates' => array(array('US', 'TX', null)), 'lines' => array(11 => array(0, 10000)), 'ship_tos' => array());

	$ran = exempt_checkout_test_run($texas + array('billing' => array('US', 'TX'), 'steps' => array(array('preview'), array('settle'))));
	pg_assert_same(array(1, 1, ''), array($ran[0]['flag'], $ran[1]['flag'], $ran[1]['answer']), 'drawn, then sent');

	$ran = exempt_checkout_test_run($texas + array('billing' => array('US', 'CA'), 'steps' => array(array('preview'), array('bill', 'US', 'TX'), array('settle'))));
	pg_assert_same(array(0, 1, ''), array($ran[0]['flag'], $ran[2]['flag'], $ran[2]['answer']), 'the covered address typed on the page');

	$ran = exempt_checkout_test_run($texas + array('billing' => array('US', 'TX'), 'steps' => array(array('preview'), array('bill', 'US', 'CA'), array('settle'), array('preview'))));
	pg_assert_same(array(1, 0, 0), array($ran[0]['flag'], $ran[2]['flag'], $ran[3]['flag']), 'another address');
	pg_assert_contains('does not hold where it goes', (string) $ran[2]['answer']);

	$ran = exempt_checkout_test_run(array('certificates' => array()) + $texas + array('billing' => array('US', 'TX'), 'steps' => array(array('preview'), array('settle'))));
	pg_assert_same(array(0, 0, ''), array($ran[0]['flag'], $ran[1]['flag'], $ran[1]['answer']), 'no certificate');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_order_preview.php');
	$settled = (int) strpos($source, '$vat_notice = pg_checkout_exempt_settle($order_id);');
	$asked = strpos($source, "if (\$billing_asked) {\n            pg_order_preview_billing_exempt((int) \$order_id);");
	pg_assert_true(($settled > 0) && ($asked > $settled) && ($asked < strpos($source, 'update_order_item_taxes();')), 'only where the page asks, before the tax');
}

// The box "My billing address is the same as this shipping address." of the
// shipping step takes the recipient's title and company too, and the page
// shows neither: another person's name on it takes neither along.
function test_order_preview_billing_shipping_box_names_another_person()
{
	$kept = array('order_id' => 5, 'billing_salutation' => 'Dr.', 'billing_first_name' => 'Rec', 'billing_last_name' => 'Doe', 'billing_company' => 'RecCo');
	$none = array('billing_salutation' => '', 'billing_company' => '');
	$own = array('billing_salutation' => 'Dr.', 'billing_company' => 'RecCo');
	$person = 'pg_order_preview_billing_shipping_person';

	pg_assert_same($none, $person(array('billing_first_name' => 'Cee', 'billing_last_name' => 'Doe'), $kept, 5));
	pg_assert_same($own, $person(array('billing_first_name' => ' rec', 'billing_last_name' => 'DOE '), $kept, 5), 'the recipient, also after another name was refused');
	pg_assert_same(array(), $person(array('billing_first_name' => 'Cee', 'billing_last_name' => 'Doe'), $kept, 6), 'another cart');
	pg_assert_same(array(), $person(array('billing_first_name' => 'Cee', 'billing_last_name' => 'Doe'), null, 5), 'the box was not ticked');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipping_address_and_arrival.php');
	$ticked = (int) strpos($source, "get_field_value('shipping_same_as_billing') == '1'");
	pg_assert_true(strpos($source, 'pg_order_preview_billing_same_as_shipping(', $ticked) < strpos($source, 'No shipping method page', $ticked), 'kept where the box is read');
}

// The page does not show the address the box took, so nobody could correct it:
// it follows the recipient it was taken from.
function test_order_preview_billing_shipping_box_follows_its_recipient()
{
	$mine = array('id' => '3', 'address_1' => '9 Oak Rd', 'address_2' => '', 'city' => 'Austin', 'state' => 'TX', 'zip_code' => '78701', 'country' => 'US');
	$other = array('id' => '4', 'address_1' => '1 Gift St') + $mine;
	$address = 'pg_order_preview_billing_recipient_address';
	$taken = $address(array(), array($mine), null);
	$moved = array('address_1' => '99 Oak Rd') + $mine;

	pg_assert_same('99 Oak Rd', $address($taken, array($moved), $taken, 3)['billing_address_1'] ?? null);
	pg_assert_same('99 Oak Rd', $address($taken, array($moved, $other), $taken, 3)['billing_address_1'] ?? null, 'beside another recipient');
	pg_assert_same(array(), $address($taken, array($other), $taken, 3), 'never the address of another one, once it is gone');
	pg_assert_same('1 Gift St', $address(array(), array($other), $taken, 3)['billing_address_1'] ?? null, 'an emptied order takes its one recipient');
}

// The country is written while the page is drawn, for the tax. Once the taxed
// line is gone no address is asked, and the order names no country either.
function test_order_preview_billing_drawn_country_does_not_stay_alone()
{
	$place = 'pg_order_preview_billing_drawn_place';

	pg_assert_same(array('billing_country' => '', 'billing_state' => ''), $place(array('billing_country' => 'US', 'billing_state' => '', 'billing_address_1' => '')));
	pg_assert_same(array(), $place(array('billing_country' => 'US', 'billing_state' => 'TX', 'billing_address_1' => '5 Elm St')), 'an address of the order stays');
	pg_assert_same(array(), $place(array('billing_country' => null, 'billing_state' => '')), 'nothing to take off');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
	$write = (int) strpos($source, 'function pg_order_preview_billing_from_recipient(');
	pg_assert_contains('pg_order_preview_billing_drawn_place($order)', substr($source, $write, 2500));
}
