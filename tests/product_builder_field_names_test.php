<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pins the set of field names the Product screen posts (Create Product and
 * Edit Product, drawn by pg_pb_render_product_screen() and the
 * pg_pb_render_*() parts in product_builder.php). A layout change moves
 * fields between cards; it never adds, drops or renames a posted name, or
 * the save and the API read a different form.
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

/**
 * Every name="…", 'name' => '…' and picker field in the screen's drawing
 * functions,
 * sorted and without repeats.
 */
function pg_pb_field_names_drawn()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/product_builder.php');
	// The Content row is drawn by a function of its own file.
	$source .= (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/product_content_screen.php');
	preg_match_all('/\nfunction (pg_pb_render_[a-z_]+|pg_content_row)\(/', $source, $functions);

	$names = array();
	foreach ($functions[1] as $function) {
		$start = strpos($source, "\nfunction " . $function . '(');
		$end = strpos($source, "\nfunction ", $start + 10);
		$body = substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);

		preg_match_all('/\bname="([A-Za-z0-9_\[\]]+)"/', $body, $plain);
		preg_match_all("/'name'\s*=>\s*'([A-Za-z0-9_\[\]]+)'/", $body, $switches);
		preg_match_all("/pg_picker_field\('[a-z]+', '([A-Za-z0-9_]+)'/", $body, $pickers);
		$names = array_merge($names, $plain[1], $switches[1], $pickers[1]);
	}

	$names = array_values(array_unique($names));
	sort($names);
	return $names;
}

function test_product_builder_field_names_unchanged()
{
	$expected = array(
		'access_when_paid',
		'add_comment',
		'add_comment_message',
		'add_comment_name',
		'add_comment_only_for_submit_form_update',
		'add_comment_page_id',
		'address_name',
		'allowed_zones[]',
		'attributes_meta_json',
		'backorder',
		'brand',
		'bundle',
		'bundle_card',
		'bundle_discount',
		'bundle_item_product_id[]',
		'bundle_item_quantity[]',
		'bundle_pricing',
		'catalog_group_ids[]',
		'catalog_group_ids_was',
		'code',
		'commission_rate_limit',
		'commissionable',
		'compare_at_price',
		'compare_at_price_enabled',
		'compare_at_price_was',
		'contact_group_id',
		'container_required',
		'content_amount',
		'content_enabled',
		'content_unit',
		'default_quantity',
		'details',
		'email_bcc',
		'email_page',
		'enabled',
		'enabled_was',
		'extra_shipping_cost',
		'extra_shipping_cost_was',
		'form',
		'form_label_column_width',
		'form_name',
		'form_quantity_type',
		'free_shipping',
		'full_description',
		'gift_card',
		'gift_card_email_body',
		'gift_card_email_format',
		'gift_card_email_page_id',
		'gift_card_email_subject',
		'gives_tickets',
		'google_product_category',
		'grant_private_access',
		'gtin',
		'height',
		'height_was',
		'hs_code',
		'id',
		'inventory',
		'inventory_quantity',
		'inventory_quantity_was',
		'keywords',
		'last_submit_form_create_field_number',
		'last_submit_form_update_field_number',
		'length',
		'length_was',
		'maximum_quantity',
		'maximum_quantity_days',
		'maximum_quantity_scope',
		'measures_metric_was',
		'membership_renewal',
		'meta_description',
		'minimum_quantity',
		'mpn',
		'name',
		'notes',
		'number_of_payments',
		'on_behalf',
		'order_receipt_bcc_email_address',
		'order_receipt_message',
		'origin_country',
		'out_of_stock_message',
		'parent_group_id',
		'payment_period',
		'pg_pb_attributes_posted',
		'pg_pb_barcode',
		'pg_pb_barcode_auto',
		'pg_pb_upload_folder',
		'preorder',
		'preorder_date',
		'preorder_limit',
		'preparation_time',
		'price',
		'price_was',
		'primary_weight_points',
		'private_days',
		'private_folder',
		'product_form',
		'proof_required',
		'withdrawal_exempt',
		'recurring',
		'recurring_profile_disabled_email',
		'recurring_profile_disabled_email_page_id',
		'recurring_profile_disabled_email_subject',
		'recurring_profile_disabled_expire_membership',
		'recurring_profile_disabled_perform_actions',
		'recurring_profile_disabled_revoke_private_access',
		'recurring_schedule_editable_by_customer',
		'required_product',
		'reward_points',
		'sage_group_id',
		'secondary_weight_points',
		'selected_images[]',
		'selected_images_was',
		'allowed_zones_was',
		'options_was',
		'selection_type',
		'send_to',
		'send_to_page',
		'shippable',
		'short_description',
		'short_description_template',
		'sku_template',
		'start',
		'submit_create',
		'submit_delete',
		'submit_form',
		'submit_form_create',
		'submit_form_quantity_type',
		'submit_form_update',
		'submit_form_update_where_field',
		'submit_form_update_where_value',
		'submit_save_and_stay',
		'tax_class',
		'tax_rate',
		'taxable',
		'title',
		'variant_price_rules',
		'variants_json',
		'weight',
		'weight_was',
		'width',
		'width_was',
	);

	$drawn = pg_pb_field_names_drawn();

	pg_assert_same(array(), array_values(array_diff($expected, $drawn)), 'no posted name is dropped or renamed');
	pg_assert_same(array(), array_values(array_diff($drawn, $expected)), 'no posted name is added');
}
