<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the panel list searches build their LIKE pattern with
 * pg_list_like_pattern(), so % and _ typed into a search box are plain
 * characters: no file keeps a raw '%' . term . '%' pattern.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_list_like_sites()
{
	return array(
		'includes/fn/order_page_list.php',
		'includes/fn/contact_list.php',
		'includes/fn/submitted_form_list.php',
		'includes/panel/search.php',
	);
}

function test_list_like_sites_bind_no_raw_pattern()
{
	foreach (pg_test_list_like_sites() as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match('/LIKE \'%" \. escape\(/', $source), $file . ': raw LIKE pattern in the query');
		pg_assert_same(0, preg_match('/\'%\' \. (?:\$[a-z_]+|[a-z_]+\(.*?\)) \. \'%\'/', $source), $file . ': raw LIKE pattern as a value');
		pg_assert_true((strpos($source, 'pg_list_like_pattern(') !== false) || (strpos($source, 'pg_list_search_where(') !== false), $file . ': pattern from pg_list_like_pattern() or pg_list_search_where()');
	}
}

// Every filter box of the Orders list, by its name in the panel: the typed
// % and _ are plain characters. The product name box matches the SKU and the
// product name with one escaped pattern each.
function test_list_like_sites_order_filters_all_escaped()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	if (!class_exists('db', false)) {
		eval('class db { public static $con; }');
	}

	foreach (array('AFFILIATE_PROGRAM' => true, 'ECOMMERCE_MULTICURRENCY' => false) as $setting => $value) {
		if (!defined($setting)) {
			define($setting, $value);
		}
	}

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');
	$boxes = array(
		'ip_address', 'order_number', 'transaction_id', 'authorization_code', 'special_offer_code', 'referral_source_code', 'reference_code', 'tracking_code', 'http_referer',
		'card_type', 'cardholder', 'card_number', 'custom_field_1', 'custom_field_2', 'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
		'billing_address_1', 'billing_address_2', 'billing_city', 'billing_zip_code', 'billing_phone_number', 'billing_fax_number', 'billing_email_address', 'po_number', 'affiliate_code',
		'ship_to_name', 'shipping_salutation', 'shipping_first_name', 'shipping_last_name', 'shipping_company', 'shipping_address_1', 'shipping_address_2', 'shipping_city',
		'shipping_zip_code', 'shipping_phone_number', 'arrival_date_code', 'shipping_method_code', 'product_name',
	);
	$pattern = "LIKE '" . escape(pg_list_like_pattern('5%_x')) . "'";

	foreach ($boxes as $box) {
		$read = pg_order_page_list_advanced(array($box => '5%_x'), '');

		pg_assert_contains($box, $screen, $box . ': a box of the screen');
		pg_assert_same(($box === 'product_name') ? 2 : 1, substr_count($read['where'], $pattern), $box . ': escaped');
		pg_assert_same(false, strpos($read['where'], "5%_x'"), $box . ': never as typed');
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	foreach (array('billing_state', 'billing_country', 'shipping_state', 'shipping_country') as $box) {
		pg_assert_same(1, preg_match('/\$like\(\'[a-z_.]+\', \$value\(\'' . $box . '\'\)\) \. \' OR \' \. \$like\(/', $source), $box . ': its code and its name escaped');
	}
}
