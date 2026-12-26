<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's open screens show what an assistant has just changed
 * (docs/memory/ui/open-screen-join.md): which lists and forms joined, and
 * that the save of each writes over nothing nobody typed. The offer editor
 * and the Catalog Manager answer the listener by an object of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/gift_card_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/arrival_date_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(__DIR__ . '/open_screen_follows_test.php');

function test_open_shop_screens_joined()
{
	$lists = array(
		'product_builder' => 'product_group', 'view_offers' => 'offer', 'includes/fn/gift_card_list' => 'gift_card', 'view_cart_quotes' => 'cart_quote', 'view_returns' => 'return',
		'includes/fn/commission_list' => 'commission', 'includes/fn/erp_account_list' => 'erp_account', 'view_product_attributes' => 'product_attribute',
		'view_shipping_methods' => 'shipping_method', 'view_zones' => 'shipping_zone', 'view_tax_zones' => 'tax_zone', 'view_countries' => 'country', 'view_states' => 'state',
		'view_currencies' => 'currency', 'view_arrival_dates' => 'arrival_date', 'view_ship_date_adjustments' => 'ship_date_adjustment',
		'includes/fn/verified_shipping_address_list' => 'verified_address', 'view_referral_sources' => 'referral_source');
	$forms = array(
		'edit_product_group' => 'product_group', 'edit_offer' => 'offer', 'edit_gift_card' => 'gift_card', 'view_return' => 'return', 'edit_commission' => 'commission',
		'edit_erp_account' => 'erp_account', 'edit_erp_quote' => 'erp_quote', 'edit_product_attribute' => 'product_attribute', 'edit_shipping_method' => 'shipping_method',
		'edit_zone' => 'shipping_zone', 'edit_tax_zone' => 'tax_zone', 'edit_country' => 'country', 'edit_state' => 'state', 'edit_currency' => 'currency',
		'edit_arrival_date' => 'arrival_date', 'edit_ship_date_adjustment' => 'ship_date_adjustment', 'edit_verified_shipping_address' => 'verified_address',
		'edit_referral_source' => 'referral_source');

	foreach ($lists as $file => $kind) {
		pg_assert_contains("'records' => '" . $kind . "'", preg_replace('/\s+=>\s+/', ' => ', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php')), $file);
	}

	pg_assert_contains('data-pg-records="product_group product"', file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php'), 'the Catalog Manager');
	pg_assert_contains('data-pg-records="erp_quote"', file_get_contents(PG_FUNCTIONS_DIR . '/erp_quotes.php'), 'Quotes, a plain table');
	pg_assert_contains('<tr data-pg-id="', file_get_contents(PG_FUNCTIONS_DIR . '/erp_quotes.php'));

	foreach ($forms as $file => $kind) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php');
		// The offer's form is its template, required further down.
		$source = str_replace("require('includes/templates/edit_offer.php');", file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/edit_offer.php'), $source);
		$used = strpos($source, "pg_record_form_attributes('" . $kind . "', ");
		$loaded = strpos($source, "/includes/fn/assistant_panel.php');");
		pg_assert_true(($used !== false) && ($loaded !== false) && ($loaded < $used), $file . ' joined, with the file of the attributes loaded before the form');
	}
}

function test_open_shop_forms_send_what_they_opened_with()
{
	foreach (array('edit_shipping_method', 'edit_zone', 'edit_tax_zone', 'edit_country', 'edit_state', 'edit_arrival_date', 'edit_ship_date_adjustment',
		'edit_verified_shipping_address', 'edit_referral_source', 'edit_product_attribute') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file . '.php');
		pg_assert_same(array(1, 1), array(substr_count($source, 'pg_form_opened_fields($now'), substr_count($source, 'pg_form_opened_post(')), $file);
	}
}

function open_shop_posted($now, $own, $typed)
{
	preg_match('/value="([^"]*)"/', pg_form_opened_fields($now, $own), $match);

	return array('opened_values' => $match[1]) + $typed + array_filter(array_map(function ($value) {
		return is_bool($value) ? ($value ? '1' : null) : (is_array($value) ? $value : (string) $value);
	}, $now), function ($value) { return $value !== null; });
}

function open_shop_method($change = array())
{
	$row = array('variable_base_rate' => 0, 'base_rate' => 500, 'primary_weight_rate' => 210, 'secondary_weight_rate' => 0, 'item_rate' => 0, 'name' => 'Ground', 'description' => '', 'code' => 'G',
		'service' => '', 'realtime_rate' => 0, 'street_address' => 1, 'po_box' => 0, 'handle_days' => 1, 'end_of_day' => '00:00:00', 'base_transit_days' => 5, 'adjust_transit' => 0, 'transit_on_saturday' => 0,
		'transit_on_sunday' => 0, 'status' => 'enabled', 'protected' => 0, 'start_time' => '2026-01-01 00:00:00', 'end_time' => '2099-12-31 23:59:00', 'label_driver' => '', 'label_service' => '');

	foreach (array('primary_weight_rate', 'secondary_weight_rate', 'item_rate') as $rate) { $row[$rate . '_first_item_excluded'] = 0; }
	foreach (array(2, 3, 4) as $number) { $row['base_rate_' . $number] = 0; $row['base_rate_' . $number . '_subtotal'] = 0; }
	foreach (pg_shipping_method_form_days() as $short => $long) { $row += array('handle_' . $short => 1, 'ship_' . $short => 1, 'available_on_' . $long => 1, 'available_on_' . $long . '_cutoff_time' => '00:00:00'); }

	return pg_shipping_method_form_now(pg_shipping_method_form_row_values($change + $row, ''), $change['zones'] ?? array('1'), array('ups' => array('services' => array('03' => 'Ground')), 'free' => array('services' => array())));
}

function test_open_shipping_method_keeps_rates_and_rights_nobody_typed()
{
	$own = pg_shipping_method_form_money();
	$post = open_shop_posted(open_shop_method(), $own, array('description' => 'By road'));
	$kept = pg_form_opened_post($post, open_shop_method(array('base_rate' => 1200, 'status' => 'disabled', 'po_box' => 1, 'protected' => 1, 'label_driver' => 'ups', 'label_service' => '03', 'zones' => array('2'))), $own);

	pg_assert_same(array('By road', 1200, false, '1', '1', 'ups:03', array('2')), array($kept['description'], pg_shipping_method_amount_cents($kept['base_rate']), isset($kept['status']), $kept['po_box'], $kept['protected'], $kept['label_link'], $kept['allowed_zones']));
	pg_assert_same(array('free:', 'X1'), array_values(array_intersect_key(open_shop_method(array('label_driver' => 'free', 'label_service' => 'X1')), array('label_link' => 1, 'label_service_code' => 1))), 'a carrier whose service code is typed');

	$kept = pg_form_opened_post(open_shop_posted(open_shop_method(), $own, array('base_rate' => '9')), open_shop_method(array('base_rate' => 1200)), $own);
	pg_assert_same(900, pg_shipping_method_amount_cents($kept['base_rate']), 'a rate typed here is written');
}

function test_open_arrival_date_keeps_its_cut_offs()
{
	$row = array('name' => 'Eid', 'description' => '', 'code' => 'E', 'sort_order' => '1', 'status' => 'enabled', 'default_selected' => '0', 'custom' => '0',
		'arrival_date' => '2027-03-10', 'start_date' => '2027-02-01', 'end_date' => '2027-03-09', 'custom_maximum_arrival_date' => '0000-00-00');
	$opened = pg_arrival_date_form_now($row, array(array('shipping_method_id' => 3, 'date_and_time' => '2027-03-01 10:00:00')));
	$now = pg_arrival_date_form_now(array('end_date' => '2027-03-20') + $row, array(array('shipping_method_id' => 3, 'date_and_time' => '2027-03-02 11:00:00'), array('shipping_method_id' => 4, 'date_and_time' => '2027-03-03 12:00:00')));
	$own = array('shipping_cutoffs' => 'rows');
	$posted = function ($typed) use ($opened, $own, $now) {
		// As the browser sends the table: numbered fields, a deleted row leaves a gap.
		$post = pg_arrival_date_form_cutoffs_posted(open_shop_posted($opened, $own, array('name' => 'Holiday')));
		unset($post['shipping_cutoffs']);

		return pg_arrival_date_form_cutoffs_posted(pg_form_opened_post(pg_arrival_date_form_cutoffs_read($typed + $post), $now, $own));
	};

	$kept = $posted(array());
	pg_assert_same(array('Holiday', $now['end_date']), array($kept['name'], $kept['end_date']));
	pg_assert_same(array(array(3, '2027-03-02 11:00:00'), array(4, '2027-03-03 12:00:00')), array_map(function ($cutoff) {
		return array($cutoff[0], date('Y-m-d H:i:s', strtotime($cutoff[1])));
	}, pg_arrival_date_form_cutoffs($kept)[0]), 'the cut-offs as they are stored now');

	$kept = $posted(array('shipping_cutoff_1_shipping_method_id' => '5'));
	pg_assert_same(array(5), array_column(pg_arrival_date_form_cutoffs($kept)[0], 0), 'a table somebody changed is written as it stands');
}

function test_open_attribute_keeps_an_option_added_meanwhile()
{
	$was = array(array('id' => '1', 'label' => 'S', 'no_value' => '0', 'color' => ''), array('id' => '2', 'label' => 'M', 'no_value' => '0', 'color' => ''), array('id' => '3', 'label' => 'L', 'no_value' => '0', 'color' => ''));
	$stored = array(array('id' => '1', 'label' => 'Small', 'no_value' => '0', 'color' => ''), array('id' => '2', 'label' => 'M', 'no_value' => '0', 'color' => ''), array('id' => '4', 'label' => 'XL', 'no_value' => '0', 'color' => ''));
	$kept = function ($posted) use ($was, $stored) {
		return array_column(json_decode(pg_product_attribute_form_options_kept(json_encode($posted), json_encode($was), $stored), true), 'label', 'id');
	};

	pg_assert_same(array(1 => 'Small', 2 => 'M', 4 => 'XL'), $kept(array(array('id' => '1', 'label' => 'S', 'no_value' => ''), array('id' => 2, 'label' => 'M ', 'no_value' => ''), array('id' => '3', 'label' => 'L'))),
		'untouched: the renamed, the deleted and the added option as they are now');
	pg_assert_same(array(1 => 'Tiny', 4 => 'XL'), $kept(array(array('id' => '1', 'label' => 'Tiny'))), 'renamed here, two taken out here, the one added meanwhile stays');
	pg_assert_same(array(1 => 'Small', 0 => 'New', 4 => 'XL'), $kept(array(array('id' => '1', 'label' => 'S'), array('id' => '0', 'label' => 'New'))));
	pg_assert_same('[1]', pg_product_attribute_form_options_kept('[1]', null, $stored), 'a form without the opened options');
	pg_assert_same('x', pg_product_attribute_form_options_kept('x', '[]', $stored));
}

function open_shop_offer($change = array())
{
	return array(
		'offer' => $change + array('id' => 4, 'code' => 'SPRING', 'description' => 'Ten percent off', 'enabled' => 1, 'require_code' => 1, 'period' => 'range',
			'start_date' => '2027-03-01', 'end_date' => '2027-03-31', 'only_apply_best_offer' => 0, 'scope' => 'order', 'multiple_recipients' => 0,
			'upsell' => array('enabled' => 0, 'message' => '', 'trigger_subtotal' => 0, 'trigger_quantity' => 0, 'button_label' => '', 'page_id' => 0)),
		'conditions' => array(array('type' => 'subtotal', 'amount' => 25000)),
		'actions' => array(),
	);
}

function test_open_offer_save_keeps_what_nobody_changed()
{
	$opened = _pg_offer_opened(_pg_offer_validate(open_shop_offer())['clean']);
	$stored = open_shop_offer(array('description' => 'Twenty percent off', 'enabled' => 0, 'end_date' => '2027-04-30'));
	$stored['conditions'][0]['amount'] = 50000;

	// Only the code was typed, on a screen drawn before the change.
	$request = open_shop_offer(array('code' => 'SPRING27')) + array('opened' => $opened);
	$kept = _pg_offer_keep_unchanged($request, $stored);
	pg_assert_same(array('SPRING27', 'Twenty percent off', 0, '2027-04-30'),
		array($kept['offer']['code'], $kept['offer']['description'], $kept['offer']['enabled'], $kept['offer']['end_date']), 'the typed code, and the rest as it is stored');
	pg_assert_same(50000, $kept['conditions'][0]['amount'], 'the amount a cart must reach');

	// One of the dates typed: both are the person's, they only mean something together.
	$request = open_shop_offer(array('start_date' => '2027-03-05')) + array('opened' => $opened);
	$kept = _pg_offer_keep_unchanged($request, $stored);
	pg_assert_same(array('2027-03-05', '2027-03-31'), array($kept['offer']['start_date'], $kept['offer']['end_date']));

	$request = open_shop_offer() + array('opened' => $opened);
	$request['conditions'][0]['amount'] = 10000;
	pg_assert_same(10000, _pg_offer_keep_unchanged($request, $stored)['conditions'][0]['amount'], 'an amount typed here is written');

	unset($request['opened']);
	pg_assert_same($request, _pg_offer_keep_unchanged($request, $stored), 'a page opened before the digests existed is written as posted');
	pg_assert_same(array('opened' => $opened) + $request, _pg_offer_keep_unchanged(array('opened' => $opened) + $request, false), 'a new or deleted offer');
}

function test_open_gift_card_keeps_a_date_nobody_typed()
{
	pg_assert_same('2028-01-31', pg_gift_card_form_expiration_kept('2027-12-15', '2027-12-15', '2028-01-31'), 'set meanwhile');
	pg_assert_same('0000-00-00', pg_gift_card_form_expiration_kept('2027-12-15', '2027-12-15', '0000-00-00'));
	pg_assert_same('2028-01-31', pg_gift_card_form_expiration_kept('', '0000-00-00', '2028-01-31'));
	pg_assert_same('2027-06-01', pg_gift_card_form_expiration_kept('2027-06-01', '2027-12-15', '2028-01-31'), 'typed here');
	pg_assert_same('2027-12-15', pg_gift_card_form_expiration_kept('2027-12-15', null, '2028-01-31'), 'a form without the opened date');
}

function test_open_screen_with_an_editor_of_its_own()
{
	$editor = "var took = 0, left = 0, typed = false; live.pgRecordScreen = {typed: function () { return typed; }, follow: function (page) { took++; return !!page && window.can !== false; }, gone: function () { left++; }};\n";
	$tell = " await tell([{kind: 'product', id: 12}]); ";
	$print = 'console.log(JSON.stringify(Object.assign(out(), {took: took, left: left})));';
	$got = open_screen_follows_form($editor . $tell . $print);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1, 1, array()), array($got['took'], count($got['said']), $got['lines']), 'nothing typed: the editor takes the page as it is now');

	$got = open_screen_follows_form($editor . 'typed = true;' . $tell . $tell . $print);
	pg_assert_same(array(0, 0, array(array('alert', 'This record has changed.', 3))), array($got['took'], $got['fetched'], $got['lines']), 'typed: one line and nothing taken');

	$got = open_screen_follows_form($editor . 'window.can = false;' . $tell . $print);
	pg_assert_same(array(1, 0), array(count($got['lines']), count($got['said'])), 'an editor that cannot take it says so');

	$got = open_screen_follows_form($editor . "await tell([{kind: 'product', id: 12, gone: true}]); " . $print);
	pg_assert_same(array(1, 0, 'This record was deleted or put in the Recycle Bin.'), array($got['left'], $got['took'], $got['lines'][0][1]));

	$got = open_screen_follows_form("var heard = []; live.pgRecordsList = {again: function (ids, gone) { heard.push([ids, gone]); }}; await tell([{kind: 'product', id: 12, gone: true}]); console.log(JSON.stringify(Object.assign(out(), {list: heard})));");
	pg_assert_same(array(array(array('12'), array('12'))), $got['list'], 'a list of another kind is told the ids');
}
