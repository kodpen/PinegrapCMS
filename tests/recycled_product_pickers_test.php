<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a product in the Recycle Bin leaves the deposit product and the
 * form fee product lists, but where the setting already names it, and the
 * Tag Cloud, and that a restore writes back the keywords a cloud rebuild
 * dropped. The pure parts are called; the queries' source is read.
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

function recycled_product_pickers_test_part($relative, $from, $to)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, $from);

	pg_assert_true($start !== false, $from . ' found');

	return substr($source, (int) $start, (int) strpos($source, $to, (int) $start + strlen($from)) - (int) $start);
}

function test_deposit_picker_keeps_a_deleted_product_to_its_service()
{
	$products = array(1 => 'Deposit', 2 => 'Hidden deposit', 3 => 'Old deposit');

	pg_assert_same(array(1 => 'Deposit', 2 => 'Hidden deposit'), pg_booking_settings_deposit_choices($products, array(3), 1), 'another service is not offered it');
	pg_assert_same(array(1 => 'Deposit', 2 => 'Hidden deposit'), pg_booking_settings_deposit_choices($products, array(3), 0), 'nor a new one');
	pg_assert_same(array(1 => 'Deposit', 2 => 'Hidden deposit', 3 => 'Old deposit ' . lang('(deleted)')), pg_booking_settings_deposit_choices($products, array(3), 3), 'its own service keeps it');
	pg_assert_same($products, pg_booking_settings_deposit_choices($products, array(), 1), 'no bin: every product');
	pg_assert_same(array(), pg_booking_settings_deposit_choices(array(), array(3), 3));
}

function test_deposit_picker_reads_live_products()
{
	$body = recycled_product_pickers_test_part('includes/fn/booking_settings.php', 'function pg_booking_settings_deposit_products()', "\n}");

	pg_assert_same(1, substr_count($body, "pg_catalog_bin_live_sql('products')"), 'the list only; a named product is read whatever its state');
	pg_assert_true(strpos($body, 'enabled') === false, 'a product off sale stays');
	pg_assert_contains('pg_booking_settings_deposit_choices($booking_deposit_products, $booking_deposit_binned, $product_id)',
		(string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/bookings.php'), 'the pane draws the choices');
}

function test_fee_setting_named_products()
{
	pg_assert_same(array(7, 9), pg_form_fee_named_product_ids(array('{"product_id":7}', '', null, 'broken', '{"product_id":"9"}', '{"product_id":7}', '{"product_id":0}')));
	pg_assert_same(array(), pg_form_fee_named_product_ids(array()));
}

function test_fee_picker_keeps_a_deleted_product_to_its_form()
{
	$body = recycled_product_pickers_test_part('includes/panel/shared_component.php', "case 'list_fee_products':", "case 'list_folders':");

	pg_assert_contains("pg_catalog_bin_live_sql('products')", $body, 'the list leaves the bin out');
	pg_assert_contains("'deleted' => !empty(\$row['recycled'])", $body, 'a named one is marked');
	pg_assert_true(strpos($body, 'enabled') === false, 'a product off sale stays');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("if (pr.deleted && pr.id !== pay.product_id) return '';", $js, 'another form is not offered it');
	pg_assert_contains("if (pr.deleted) label = _sdT('(deleted)') + ' ' + label;", $js, 'its own form shows it as deleted');
}

function test_tag_cloud_leaves_binned_items_out()
{
	pg_assert_true(strpos(pg_tcw_binned_item_sql(false), 'recycled') === false, 'before the upgrade that adds the bin');

	$sql = pg_tcw_binned_item_sql(true);

	pg_assert_contains("item_type = 'product' AND tag_cloud_keywords.item_id IN (SELECT id FROM products WHERE recycled = '1')", $sql);
	pg_assert_contains("item_type = 'product_group' AND tag_cloud_keywords.item_id IN (SELECT id FROM product_groups WHERE recycled = '1')", $sql, 'a variant set keeps its words on its group');

	$read = 'pg_tcw_binned_item_sql(pg_catalog_bin_ready())';

	pg_assert_contains($read, recycled_product_pickers_test_part('includes/fn/widgets_tag_cloud.php', 'function pg_tcw_keywords(', "\n}"), 'the widget');
	pg_assert_contains($read, recycled_product_pickers_test_part('get_page_content.php', "preg_match_all('/<tcloud>", "preg_replace('/<tcloud>"), 'the classic region');
	pg_assert_contains("pg_catalog_bin_live_sql('product_groups')", recycled_product_pickers_test_part('includes/fn/widgets_tag_cloud.php', 'function pg_tcw_widget_keywords(', "\n}"), 'a page with the Search Results widget');
}

// After the write that takes the row out of the bin: the enabled state that
// came back decides whether the words are written.
function test_restore_writes_the_keywords_back()
{
	$body = recycled_product_pickers_test_part('includes/explorer/handle_catalog.php', "\nfunction pg_explorer_handle_catalog_restore(", "\nfunction ");

	foreach (array('$variant_ids', '$item_id') as $ids) {
		$call = strpos($body, 'pg_explorer_catalog_restore_keywords(' . $ids . ');');

		pg_assert_true($call !== false, $ids . ' synced');
		pg_assert_true(strrpos(substr($body, 0, (int) $call), 'enabled = recycled_enabled') !== false, 'after the restore of ' . $ids);
	}
}
