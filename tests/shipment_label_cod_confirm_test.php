<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a cash-on-delivery label with a label service that does not
 * collect (includes/fn/shipment_labels.php): the refusal until a person
 * confirms, which driver collects (info() collects), the order screen's
 * question and the API's answer. No database is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/carrier_labels.php');

function test_shipment_label_cod_refusal()
{
	$refusal = pg_shipment_label_collect_refusal(12550, false, false, 'Aras Kargo', '₺125,50');

	pg_assert_same('cod_not_collected', $refusal['code'], 'an amount, a driver that does not collect, no confirmation');
	pg_assert_true(strpos($refusal['error'], 'Aras Kargo') !== false, 'the sentence names the service');
	pg_assert_true(strpos($refusal['error'], '₺125,50') !== false, 'the sentence names the amount');

	pg_assert_same('', pg_shipment_label_collect_refusal(12550, false, true, 'Aras Kargo', '₺125,50')['code'], 'confirmed: the label is made');
	pg_assert_same('', pg_shipment_label_collect_refusal(12550, true, false, 'Geliver', '₺125,50')['code'], 'a driver that collects is not asked');
	pg_assert_same('', pg_shipment_label_collect_refusal(0, false, false, 'Aras Kargo', '')['code'], 'nothing to collect: a paid order, a return, a second label');
	pg_assert_same('', pg_shipment_label_collect_refusal(-5, false, false, 'Aras Kargo', '')['code'], 'below 0 is nothing');
}

function test_shipment_label_cod_driver_declares_collects()
{
	pg_assert_same(false, pg_label_info_normalize(array())['collects'], 'undeclared: does not collect');
	pg_assert_same(false, pg_label_info_normalize(null)['collects'], 'no info: does not collect');
	pg_assert_same(false, pg_label_info_normalize(array('collects' => 1))['collects'], 'only true counts');
	pg_assert_same(false, pg_label_info_normalize(array('collects' => 'yes'))['collects'], 'a text is not true');
	pg_assert_same(true, pg_label_info_normalize(array('collects' => true))['collects'], 'declared true');

	require_once(PG_FUNCTIONS_DIR . '/includes/shipping/geliver.php');

	pg_assert_same(true, pg_label_info_normalize(pg_label_geliver_info())['collects'], 'Geliver collects');

	foreach (array('aras', 'basitkargo', 'kargonomi', 'sendcloud', 'shippo') as $key) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/shipping/' . $key . '.php');
		pg_assert_true(strpos($source, "'collects'") === false, $key . ' does not declare collects');
	}
}

function test_shipment_label_cod_one_check()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
	$start = strpos($source, 'function pg_shipment_label_create_check(');
	$end = strpos($source, "\nfunction ", $start + 1);
	$body = substr($source, $start, $end - $start);

	pg_assert_true(strpos($body, 'pg_shipment_label_collect_refusal(') !== false, 'the check asks the refusal');
	pg_assert_true(strpos($body, "&& !\$return) {\n        \$collect = pg_shipment_label_collect_for(") !== false, 'a return label is not asked');
	pg_assert_true(strpos($body, "pg_label_info(\$driver)['collects']") !== false, 'the driver declares whether it collects');

	// Bulk Create Labels, the Pack screen and the automatic run never confirm.
	pg_assert_true(strpos($source, ': pg_shipment_label_create((int) $ship_to_id, $user_id);') !== false, 'bulk create gives no confirmation');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php'), 'pg_shipment_label_create((int) $candidate[\'ship_to_id\'], 0);') !== false, 'the automatic run gives none');
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/pack.php'), "pg_shipment_label_create(\$address['ship_to_id'], \$user_id)") !== false, 'the Pack screen gives none');
}

function test_shipment_label_cod_api_answer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

	pg_assert_same(array(409, 'cod_not_collected', 'x'), api_order_label_refusal(array('code' => 'cod_not_collected', 'error' => 'x')));
}

function test_shipment_label_cod_confirm_markup()
{
	pg_assert_same('', pg_shipment_label_confirm_markup(null, '', ''), 'nothing kept');
	pg_assert_same('', pg_shipment_label_confirm_markup(array('request' => 'return-4', 'driver' => '', 'question' => 'q'), '', ''), 'only a Create Label request');

	$markup = pg_shipment_label_confirm_markup(array('request' => 'create-4', 'driver' => 'aras', 'question' => 'Aras Kargo does not collect "cash" </script>'), '<input type="hidden" name="token" value="t">', '');

	pg_assert_true(strpos($markup, 'name="label_request" value="create-4"') !== false, 'the same request');
	pg_assert_true(strpos($markup, 'name="label_driver" value="aras"') !== false, 'the chosen driver');
	pg_assert_true(strpos($markup, 'name="confirm_no_collection" value="1"') !== false, 'with the confirmation');
	pg_assert_true(strpos($markup, '</script>"') === false && strpos($markup, '\u003C\/script\u003E') !== false, 'the sentence cannot close the script');
}
