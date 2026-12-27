<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The fields of a record whose change waits for a person: who may open a
 * file, where a form's answers are sent, what a customer pays. Read through
 * the gate of the flow box "Complete with an assistant"
 * (ws_assist_change_tier()) and the tier of an application's agent
 * (ws_change_tier()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function workspace_change_tier_fields_test_types()
{
	$types = pg_test_ws_change_types();

	return $types + ws_assist_fn_kinds() + ws_assist_rn_kinds($types) + ws_ai_wf_kinds();
}

function test_workspace_change_tier_fields_wait_for_a_person()
{
	$types = workspace_change_tier_fields_test_types();
	$sale = array('taxable', 'tax_rate', 'tax_class', 'shippable', 'free_shipping', 'selection_type', 'vat_exemption_code', 'reward_points', 'zone_ids', 'gives_tickets');
	$waits = array(
		array('file', 'update', array('folder_id')),
		array('file', 'create', array('folder_id')),
		array('product', 'update', $sale),
		array('product', 'create', $sale),
		array('product_new', 'create', array('taxable', 'tax_rate', 'shippable', 'free_shipping', 'vat_exemption_code', 'reward_points', 'zone_ids')),
		array('variant_set', 'create', array('taxable', 'tax_rate', 'shippable', 'free_shipping', 'price_rules', 'variants')),
		array('offer', 'update', array('start_date', 'end_date')),
		array('offer', 'create', array('start_date', 'end_date')),
		array('form_new', 'create', array('notify_email')),
		array('form', 'update', array('remove_sender')),
		array('channel_file', 'create', array('channel_id')),
	);

	foreach ($waits as $wait) {
		foreach ($wait[2] as $field) {
			$name = $wait[0] . '.' . $field . ' (' . $wait[1] . ')';
			pg_assert_true(isset($types[$wait[0]]['fields'][$field]) || isset($types[$wait[0]]['create'][$field]) || isset($types[$wait[0]]['update'][$field]), $name . ' is a field');
			pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier($wait[0], $wait[1], array($field), $types), $name . ' in the box');
			pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($wait[0], $wait[1], array($field), $types), $name . ' for an agent');
		}
	}

	// Beside another field, the whole change waits.
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('file', 'update', array('description', 'folder_id'), $types));
}

// The fields of the kinds that sell, open or send something which an
// assistant may write without a person. A field new to one of these kinds
// fails here until its tier is chosen: under tier3 of its kind when it
// changes who may open or read something, where data is sent or what a
// customer pays, else in this list.
function test_workspace_change_tier_fields_are_chosen_by_name()
{
	$types = workspace_change_tier_fields_test_types();
	$free = array(
		'product'     => 'name title short_description full_description details meta_description meta_keywords keywords brand gtin mpn google_product_category enabled'
			. ' weight length width height out_of_stock_message minimum_quantity maximum_quantity maximum_quantity_scope maximum_quantity_days order_receipt_message'
			. ' custom_field_1 custom_field_2 custom_field_3 custom_field_4 notes images options address hs_code origin_country shelf primary_weight_points'
			. ' secondary_weight_points container_required preparation_time default_quantity gift_card_email_subject gift_card_email_format gift_card_email_body gift_card_email_page_id'
			. ' email_page_id submit_form submit_form_custom_form_page_id submit_form_create submit_form_create_fields submit_form_update submit_form_update_fields'
			. ' submit_form_update_where_field submit_form_update_where_value submit_form_quantity_type add_comment add_comment_page_id add_comment_name add_comment_message'
			. ' add_comment_only_for_submit_form_update product_form form_name form_label_column_width form_quantity_type quantity group_ids',
		'variant_set' => 'name short_description full_description enabled parent_id parent_name title meta_description keywords details images brand mpn google_product_category'
			. ' weight length width height notes axes remove',
		'offer'       => 'status description code require_code conditions actions',
		'file'        => 'description content canvas name format',
		'page'        => 'title meta_description search search_keywords sitemap noindex meta_keywords comments comments_open comments_publish comments_login nofollow canonical_url'
			. ' noarchive max_snippet style mobile_style share_image',
		'form_new'    => 'name fields message',
		'form'        => 'answers files form_id contact_id',
		'channel_file' => 'file_id new name content text parent_id',
	);
	$free['product_new'] = $free['product'];

	foreach ($free as $type => $names) {
		$fields = array_keys((array) $types[$type]['fields'] + (array) ($types[$type]['create'] ?? array()) + (array) ($types[$type]['update'] ?? array()));
		$action = in_array('update', $types[$type]['actions'], true) ? 'update' : 'create';
		$open = array_values(array_filter($fields, function ($field) use ($type, $action, $types) {
			return ws_assist_change_tier($type, $action, array($field), $types) < WS_TIER_IRREVERSIBLE;
		}));

		pg_assert_same(array(), array_values(array_diff($open, explode(' ', $names))), $type . ': choose the tier of these fields');
		pg_assert_same(array(), array_values(array_diff((array) ($types[$type]['tier3'] ?? array()), ($type === 'product_new') ? array_keys($types['product']['fields']) : $fields)), $type . ': tier3 names fields of the kind');
	}
}
