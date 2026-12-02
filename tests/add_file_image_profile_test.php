<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rules add_file.php holds an upload to
 * (pg_upload_image_profile() in includes/fn/files.php): a product photo
 * only when asked and the shop's product pipeline is on, otherwise the
 * file is stored as sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');

function test_add_file_profile_only_when_asked_and_on()
{
	$on = array('product_optimize' => 1);
	$off = array('product_optimize' => 0);

	pg_assert_same('product', pg_upload_image_profile('product', $on), 'asked, shop on');
	pg_assert_same('', pg_upload_image_profile('', $on), 'not asked (the switch off): stored as sent');
	pg_assert_same('', pg_upload_image_profile(null, $on), 'no field at all');
	pg_assert_same('', pg_upload_image_profile('product', $off), 'shop off');
	pg_assert_same('', pg_upload_image_profile('logo', $on), 'an unknown profile');
	pg_assert_same('', pg_upload_image_profile(array('product'), $on), 'an array');
}

function test_add_file_stores_as_sent_without_the_profile()
{
	$add_file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_file.php');

	pg_assert_contains("pg_upload_image_profile(\$_POST['image_profile'] ?? '', \$image_settings)", $add_file, 'add_file.php asks the one function');

	$store = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/files.php');
	$store = substr($store, strpos($store, 'function pg_file_store_upload('));

	pg_assert_true(strpos($store, "if (\$image_profile === 'product') {") < strpos($store, 'pg_process_image_file('), 'only a product photo is processed');
}
