<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order without tax from the checkout to the credit note: the
 * VAT check's notices never stop an order, an old confirmation is asked about
 * again, a placed order keeps saying why it carries no tax, and the tax
 * number box takes an EU VAT id wherever a store outside Turkey draws it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php';
require_once PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php';

function buyer_pays_no_tax_test_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// A form that keeps its notices, as the checkout's liveform does.
class buyer_pays_no_tax_test_form
{
	public $notices = array();

	public function get_notices()
	{
		return $this->notices;
	}

	public function add_notice($notice)
	{
		$this->notices[] = $notice;
	}

	public function clear_notices()
	{
		$this->notices = array();
	}
}

function test_no_tax_vat_notice_leaves_the_form_and_others_stay()
{
	$form = new buyer_pays_no_tax_test_form();
	$confirmed = h(pg_vat_checkout_outcome(array('status' => 'valid'), array('exempt' => true, 'reason' => 'exempt'))['notice']);
	$down = h(pg_vat_checkout_outcome(array(), array('exempt' => false, 'reason' => 'unavailable'))['notice']);
	$form->notices = array($confirmed, 'An item was removed.', $down);

	pg_assert_same(array($confirmed, $down), pg_vat_checkout_notices_take($form), 'both answers of the check are taken');
	pg_assert_same(array('An item was removed.'), $form->get_notices(), 'another notice still sends the order back');
	pg_assert_same(array(), pg_vat_checkout_notices_take($form), 'nothing left to take');
}

function test_no_tax_express_order_is_judged_without_the_vat_notice()
{
	$source = buyer_pays_no_tax_test_source('submit_order.php');
	$check = strpos($source, 'pg_vat_checkout_apply($liveform');
	$take = strpos($source, 'pg_vat_checkout_notices_take($liveform)');
	$back = strpos($source, 'if (($liveform->check_form_errors() == TRUE) || ($liveform->check_form_notices() == TRUE))');
	$put = strpos($source, '$liveform->add_notice($vat_notice);');

	pg_assert_true(($check !== false) && ($check < $take) && ($take < $back), 'taken after the check, before the order is judged');
	pg_assert_true($back < $put, 'shown again only when the order goes back');
}

function test_no_tax_old_confirmation_is_stale()
{
	$now = 1762200000;
	$order = array('tax_exempt' => '1', 'vat_id' => 'FR40303265045', 'vat_checked_at' => $now - PG_VAT_CACHE_TTL);

	pg_assert_true(pg_vat_order_stale($order, $now), 'a day old');
	pg_assert_false(pg_vat_order_stale(array('vat_checked_at' => $now - 3600) + $order, $now), 'of the day');
	pg_assert_false(pg_vat_order_stale(array('vat_id' => '') + $order, $now), 'the box has nothing to ask');
	pg_assert_false(pg_vat_order_stale(array('tax_exempt' => '0') + $order, $now), 'taxed already');
	pg_assert_false(pg_vat_order_stale(null, $now), 'no open order');
}

function test_no_tax_withdrawn_id_taxes_the_order_and_says_so()
{
	$outcome = pg_vat_checkout_outcome(array('status' => 'invalid'), array('exempt' => false, 'reason' => 'withdrawn'));

	pg_assert_same(null, $outcome['tax_exempt']);
	pg_assert_same(pg_vat_order_fields_empty(), $outcome['fields']);
	pg_assert_same('', $outcome['error'], 'the preview page has no box to correct');
	pg_assert_true($outcome['notice'] !== '');
	pg_assert_contains(h($outcome['notice']), implode("\n", pg_vat_checkout_notices()), 'known to the notice list');

	foreach (array('get_order_preview.php', 'submit_order.php') as $file) {
		$source = buyer_pays_no_tax_test_source($file);
		$asked = strpos($source, 'pg_vat_order_recheck(');
		pg_assert_true(($asked !== false) && ($asked < strpos($source, 'update_order_item_taxes();', $asked)), $file . ' asks before it takes the tax');
	}
}

function test_no_tax_placed_order_keeps_its_reason()
{
	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php', 'get_view_order_screen_content.php') as $file) {
		$source = buyer_pays_no_tax_test_source($file);
		pg_assert_false(strpos($source, 'ECOMMERCE_TAX_EXEMPT'), $file . ' does not follow the setting of today');
		pg_assert_contains("\$vat_billing['note']", $source, $file . ' prints the reverse charge');
	}

	pg_assert_contains('h($vat_note)', buyer_pays_no_tax_test_source('includes/templates/view_order.php'));
}

function test_no_tax_invoice_and_credit_note_name_the_reason()
{
	$box = array('id' => '0', 'tax_exempt' => '1', 'vat_id' => '');

	pg_assert_same(lang('Tax-Exempt'), erp_order_invoice_notes($box, false), 'the box, as the receipt says it');
	pg_assert_same('', erp_order_invoice_notes($box, true), 'a Turkish document has its exemption code');
	pg_assert_same('', erp_order_invoice_notes(array('tax_exempt' => '0') + $box, false), 'a taxed order');

	pg_assert_same('', erp_order_return_notes(5, array(array('tax_rate' => '19.000'))), 'only taxed goods come back');
	pg_assert_same('', erp_order_return_notes(0, array(array('tax_rate' => '0.000'))), 'an invoice without an order');
	pg_assert_contains("erp_order_return_notes((int) \$parent['order_id'], \$built['lines'])", buyer_pays_no_tax_test_source('includes/erp/returns.php'));
}

function test_no_tax_api_order_says_tax_exempt()
{
	$row = array_fill_keys(array('id', 'order_number', 'order_date', 'last_modified_timestamp', 'status', 'contact_id', 'member_id',
		'billing_first_name', 'billing_last_name', 'billing_email_address', 'billing_company', 'billing_address_1', 'billing_address_2',
		'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number', 'payment_method', 'card_type',
		'transaction_id', 'special_offer_code'), '');

	pg_assert_same(true, api_order_present(array('tax_exempt' => '1') + $row)['tax_exempt']);
	pg_assert_same(false, api_order_present(array('tax_exempt' => '0') + $row)['tax_exempt']);
	pg_assert_contains('orders.tax_exempt', api_order_select(array()));
}

function test_no_tax_number_box_outside_turkey()
{
	foreach (array('AFFILIATE_PROGRAM' => true, 'MEMBER_ID_LABEL' => 'Member ID', 'AFFILIATE_DEFAULT_COMMISSION_RATE' => 10) as $name => $value) {
		if (!defined($name)) {
			define($name, $value);
		}
	}

	pg_assert_same(lang('Tax number'), pg_vat_tax_number_label('US'));
	pg_assert_same(lang('VKN / TCKN'), pg_vat_tax_number_label('tr'));
	pg_assert_true(pg_vat_tax_boxes_offered('DE'));
	pg_assert_true(pg_vat_tax_boxes_offered('TR'));
	pg_assert_false(pg_vat_tax_boxes_offered('US'), 'a US checkout is not asked');

	$abroad = pg_contact_form_detail_cards(array(), '', '', array(), 'DE');
	pg_assert_true((bool) preg_match('/id="tax_number" class="pg-input" maxlength="20" aria/', $abroad), 'a French VAT id has 13 characters');
	pg_assert_false(strpos($abroad, 'VKN'));

	$turkish = pg_contact_form_detail_cards(array(), '', '', array(), 'TR');
	pg_assert_true((bool) preg_match('/id="tax_number" class="pg-input" maxlength="11" inputmode="numeric"/', $turkish));

	pg_assert_false(strpos(buyer_pays_no_tax_test_source('get_my_account_profile.php'), "'tax_number', 'maxlength', 11"));
	pg_assert_contains('pg_bi_fit_tax_number($tree', buyer_pays_no_tax_test_source('includes/fn/widgets_account.php'));
}

function test_no_tax_starter_checkouts_ask_the_vat_id()
{
	foreach (array('179', '256', '497', '1076') as $layout) {
		$source = buyer_pays_no_tax_test_source('data/backups/english_default/layouts/' . $layout . '.php');
		$offered = strpos($source, 'if (pg_vat_tax_boxes_offered())');
		pg_assert_true(($offered !== false) && ($offered < strpos($source, 'name="tax_number"')), 'layout ' . $layout);
	}
}
