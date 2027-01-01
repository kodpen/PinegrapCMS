<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Checks that the external API describes what it answers with.
 *
 * The OpenAPI document is what generated clients, Postman collections and
 * contract tests are built from. A route whose 200 carries no schema produces
 * a client that knows the address and nothing about the answer, and a test
 * suite that asserts fields the endpoint never had - which is how a working
 * endpoint comes back as a page of red assertions.
 *
 * Six contracts are enforced:
 *   1. Every route in api_schema() declares 'returns', except the few that
 *      answer with a document rather than a record (the OpenAPI file itself,
 *      the console page and its fragment), with a file ('binary' => true) or
 *      with no content at all.
 *   2. Every object name a route or a declaration refers to is registered in
 *      api_openapi_objects() and the function behind it exists.
 *   3. Every field a presenter puts in its answer is declared. This is the one
 *      that rots: a field added to api_product_present() without a line in
 *      api_product_schema() is a field no client can see.
 *   4. A handler that answers 201 has a route that says so ('status' => 201,
 *      or array(201, 200)), and a route that says so has a handler that does.
 *      The document promises 200 otherwise, and a generated client reads the
 *      201 of a create as an answer it was never told about.
 *   5. Every route row carries a 'params' list, empty when it takes none:
 *      the router, the document and the console read it unguarded.
 *   6. Every type word a field declaration uses is one the document can say
 *      (the keys of api_openapi_field_words(): datetime for a moment, date
 *      for a day). OpenAPI has no type datetime.
 *
 * Static on purpose - it reads the files rather than running the API, so it
 * needs no database, no credentials and no site.
 *
 * Usage:  php tools/check_api_schema.php [directory]   (default: pinegrap/)
 * Exit:   0 when everything is declared, 1 otherwise.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

$root = isset($argv[1]) ? rtrim($argv[1], '/\\') : 'pinegrap';

if (!is_dir($root . '/includes/api')) {
	fwrite(STDERR, "No API folder under " . $root . "\n");
	exit(1);
}

// Routes that answer with something other than a record: the OpenAPI document
// itself, the console page, the fragment it loads, and the webhook delete and
// its POST twin, which answer 204 with an empty body.
$without_body = array('openapi', 'docs', 'docs.endpoints', 'webhooks.delete', 'webhooks.delete_post');

// Which presenter builds the shape each declaration describes. Only the pairs
// that exist - meta and the stock endpoints build their answers inline.
$presenters = array(
	'api_product_schema'       => 'api_product_present',
	'api_product_with_texts_schema' => 'api_product_texts_present',
	'api_user_schema'          => 'api_user_present',
	'api_user_permissions_schema' => 'api_user_permissions_present',
	'api_user_two_step_schema' => 'api_user_two_step_present',
	'api_price_history_entry_schema' => 'api_price_history_entry_present',
	'api_product_marketplace_schema' => 'api_product_marketplace_present',
	'api_marketplace_repricing_schema' => 'api_marketplace_repricing_present',
	'api_supplier_feed_schema' => 'api_supplier_feed_present',
	'api_supplier_feed_run_schema' => 'api_supplier_feed_run_present',
	'api_supplier_feed_run_line_schema' => 'api_supplier_feed_run_line_present',
	'api_product_group_schema' => 'api_product_group_present',
	'api_order_schema'         => 'api_order_present',
	'api_order_answers_schema' => 'api_order_answers_present',
	'api_order_answer_field_schema' => 'api_order_answer_field_present',
	'api_order_answer_unit_schema' => 'api_order_answer_unit_present',
	'api_shipment_problem_schema' => 'api_shipment_problem_present',
	'api_pick_wave_schema'     => 'api_pick_wave_present',
	'api_order_pack_schema'    => 'api_order_pack_present',
	'api_feedback_response_schema' => 'api_feedback_response_present',
	'api_volunteer_programme_schema' => 'api_volunteer_programme_present',
	'api_volunteer_shift_schema' => 'api_volunteer_shift_present',
	'api_volunteer_hours_schema' => 'api_volunteer_hours_present',
	'api_customer_rhythm_customer_schema' => 'api_customer_rhythm_customer_present',
	'api_order_document_schema' => 'api_order_document_present',
	'api_cart_quote_schema'    => 'api_cart_quote_present',
	'api_cart_quote_line_schema' => 'api_cart_quote_line_present',
	'api_customer_schema'      => 'api_customer_present',
	'api_customer_affiliate_schema' => 'api_customer_affiliate_present',
	'api_page_schema'          => 'api_page_present',
	'api_folder_schema'        => 'api_folder_present',
	'api_menu_schema'          => 'api_menu_present',
	'api_menu_item_schema'     => 'api_menu_item_present',
	'api_comment_schema'       => 'api_comment_present',
	'api_short_link_schema'    => 'api_short_link_present',
	'api_store_shipping_method_schema' => 'api_store_shipping_method_present',
	'api_store_zone_schema'    => 'api_store_zone_present',
	'api_store_tax_zone_schema' => 'api_store_tax_zone_present',
	'api_store_country_schema' => 'api_store_country_present',
	'api_store_currency_schema' => 'api_store_currency_present',
	'api_store_market_schema' => 'api_store_market_present',
	'api_store_feed_schema'    => 'api_store_feed_present',
	'api_gift_card_schema'     => 'api_gift_card_present',
	'api_gift_card_redemption_schema' => 'api_gift_card_redemption_present',
	'api_commission_schema'    => 'api_commission_present',
	'api_top_content_schema'   => 'api_top_content_present',
	'api_site_log_schema'      => 'api_site_log_present',
	'api_campaign_schema'      => 'api_campaign_present',
	'api_campaign_unfilled_field_schema' => 'api_campaign_unfilled_present',
	'api_campaign_recipient_schema' => 'api_campaign_recipient_present',
	'api_contact_group_schema' => 'api_contact_group_present',
	'api_contact_group_member_schema' => 'api_contact_group_member_present',
	'api_key_code_schema'      => 'api_key_code_present',
	'api_product_attribute_schema' => 'api_product_attribute_present',
	'api_product_attribute_option_schema' => 'api_product_attribute_option_present',
	'api_file_schema'          => 'api_file_present',
	'api_offer_schema'         => 'api_offer_present',
	'api_webhook_schema'       => 'api_webhook_present',
	'api_calendar_event_schema' => 'api_calendar_event_present',
	'api_calendar_reserved_told_schema' => 'api_calendar_reserved_told_present',
	'api_form_schema'            => 'api_form_present',
	'api_form_field_schema'      => 'api_form_field_present',
	'api_form_html_allowed_schema' => 'api_form_html_allowed',
	'api_form_submission_schema' => 'api_form_submission_present',
	'api_seo_schema'           => 'api_seo_block',
	'api_seo_not_found_schema' => 'api_seo_not_found_present',
	'api_design_schema'          => 'api_design_present',
	'api_design_page_schema'     => 'api_design_page_present',
	'api_design_view_schema'     => 'api_design_view_present',
	'api_design_outline_item_schema' => 'api_design_outline_item_present',
	'api_design_proposal_schema' => 'api_design_proposal_out',
	'api_design_revision_schema' => 'api_design_revision_present',
	'api_design_bundle_schema' => 'api_design_bundle_present',
	'api_design_bundle_page_schema' => 'api_design_bundle_page_present',
	'api_design_restore_schema'  => 'api_design_restore_present',
	'ws_api_claude_change_type_schema' => 'ws_api_claude_change_type_present',
	'ws_api_claude_record_schema'      => 'ws_api_claude_record_present',
	'ws_api_proposal_schema'           => 'ws_api_proposal_present',
	'erp_api_quote_schema'            => 'erp_api_quote_present',
	'erp_api_purchase_order_schema'   => 'erp_api_purchase_order_present',
	'erp_api_cheque_schema'           => 'erp_api_cheque_present',
	'erp_api_stock_level_schema'      => 'erp_api_stock_level_present',
	'erp_api_stock_move_schema'       => 'erp_api_stock_move_present',
	'erp_api_stock_count_schema'      => 'erp_api_stock_count_present',
	'erp_api_stock_count_item_schema' => 'erp_api_stock_count_item_present',
	'erp_api_make_schema'             => 'erp_api_make_present',
	'erp_api_make_product_schema'     => 'erp_api_make_product_present',
	'erp_api_stock_plan_schema'       => 'erp_api_stock_plan_present',
	'erp_api_aging_report_schema'     => 'erp_api_aging_report_present',
	'erp_api_vat_report_schema'       => 'erp_api_vat_report_present',
	'erp_api_cash_transfer_schema'    => 'erp_api_cash_transfer_present',
	'erp_api_profit_report_schema'    => 'erp_api_profit_report_present',
	'erp_api_cashflow_report_schema'  => 'erp_api_cashflow_report_present',
	'erp_api_cash_forecast_schema'    => 'erp_api_cash_forecast_present',
	'erp_api_late_fee_schema'         => 'erp_api_late_fee_present',
	'erp_api_dashboard_schema'        => 'erp_api_dashboard_present',
	'erp_api_dashboard_cash_schema'   => 'erp_api_dashboard_cash_present',
	'ws_api_channel_schema'           => 'ws_api_channel_present',
	'ws_api_channel_customer_schema'  => 'ws_api_channel_customer_present',
	'ws_api_customer_record_schema'   => 'ws_api_customer_record_present',
	'ws_api_customer_orders_schema'   => 'ws_api_customer_orders_present',
	'ws_api_customer_order_schema'    => 'ws_api_customer_order_present',
	'ws_api_customer_account_schema'  => 'ws_api_customer_account_present',
	'ws_api_customer_quotes_schema'   => 'ws_api_customer_quotes_present',
	'ws_api_customer_quote_schema'    => 'ws_api_customer_quote_present',
	'ws_api_customer_form_schema'     => 'ws_api_customer_form_present',
	'ws_api_customer_cart_quotes_schema' => 'ws_api_customer_cart_quotes_present',
	'ws_api_customer_cart_quote_schema'  => 'ws_api_customer_cart_quote_present',
	'ws_api_customer_history_schema'  => 'ws_api_customer_history_present',
	'ws_api_customer_history_entry_schema' => 'ws_api_customer_history_entry_present',
	'ws_api_channel_member_schema'    => 'ws_api_channel_member_present',
	'ws_api_channel_members_schema'   => 'ws_api_channel_members_present',
	'ws_api_change_schema'            => 'ws_api_change_present',
	'ws_api_assistant_request_schema' => 'ws_api_assistant_request_present',
	'ws_api_note_schema'              => 'ws_api_note_present',
	'ws_api_template_schema'          => 'ws_api_template_present',
	'ws_api_template_applied_schema'  => 'ws_api_template_applied_present',
	'ws_api_command_schema'           => 'ws_api_command_present',
	'ws_api_command_argument_schema'  => 'ws_api_command_argument_present',
	'ws_api_approval_schema'          => 'ws_api_approval_present',
	'ws_api_plan_item_schema'         => 'ws_api_plan_item_present',
	'ws_api_search_hit_schema'        => 'ws_api_search_hit_present',
	'ws_api_my_day_schema'            => 'ws_api_my_day_present',
	'ws_api_sync_schema'              => 'ws_api_sync_present',
	'ws_api_sync_thread_schema'       => 'ws_api_sync_thread_present',
	'ws_api_sync_channel_state_schema' => 'ws_api_sync_channel_state_present',
	'ws_api_sync_pin_schema'          => 'ws_api_sync_pin_present',
	'ws_api_sync_tab_counts_schema'   => 'ws_api_sync_tab_counts_present',
	'ws_api_poll_schema'              => 'ws_api_poll_present',
	'ws_api_channel_group_schema'     => 'ws_api_channel_group_present',
	'ws_api_channel_group_move_schema' => 'ws_api_channel_group_move_present',
	'ws_api_channel_group_memberships_schema'   => 'ws_api_channel_group_memberships_present',
	'ws_api_channel_group_change_schema'        => 'ws_api_channel_group_change_present',
	'ws_api_channel_group_removal_schema'       => 'ws_api_channel_group_removal_present',
	'ws_api_channel_group_access_schema'        => 'ws_api_channel_group_access_present',
	'ws_api_channel_group_access_change_schema' => 'ws_api_channel_group_access_change_present',
	'ws_api_note_source_schema'       => 'ws_api_note_source_present',
	'ws_api_flow_schema'              => 'ws_api_flow_present',
	'ws_api_flow_version_schema'      => 'ws_api_flow_version_present',
	'ws_api_flow_problem_schema'      => 'ws_api_flow_problem_present',
	'ws_api_flow_run_schema'          => 'ws_api_flow_run_present',
	'ws_api_flow_run_step_schema'     => 'ws_api_flow_run_step_present',
	'ws_api_flow_share_schema'        => 'ws_api_flow_share_present',
	'ws_api_flow_box_try_schema'      => 'ws_api_flow_box_try_present',
	'ws_api_flow_trial_schema'        => 'ws_api_flow_trial_present',
	'ws_api_flow_trial_step_schema'   => 'ws_api_flow_trial_step_present',
	'api_device_schema'               => 'api_device_present',
	'api_notification_schema'         => 'api_notification_present',
	'api_auth_session_schema'         => 'api_auth_session_present',
	'translate_api_language_schema'   => 'translate_api_language_present',
	'translate_api_string_schema'     => 'translate_api_string_present',
	'translate_api_page_schema'       => 'translate_api_page_present',
	'translate_api_job_schema'        => 'translate_api_job_present',
	'translate_api_glossary_schema'   => 'translate_api_glossary_present',
);

$problems = array();
$warnings = array();

/**
 * The source of one function, from its signature to its closing brace.
 */
function pg_api_function_body($source, $name)
{
	if (!preg_match('/function\s+' . preg_quote($name, '/') . '\s*\(/', $source, $found, PREG_OFFSET_CAPTURE)) {
		return null;
	}

	$start = strpos($source, '{', $found[0][1]);

	if ($start === false) {
		return null;
	}

	$depth = 0;
	$length = strlen($source);

	for ($i = $start; $i < $length; $i++) {
		if ($source[$i] === '{') { $depth++; }
		elseif ($source[$i] === '}') {
			$depth--;
			if ($depth === 0) {
				return substr($source, $start, $i - $start + 1);
			}
		}
	}

	return null;
}

/**
 * Whether code holds this whole number outside its comments and strings - a
 * status the handler passes on, not a "201" in a sentence about it.
 */
function pg_api_code_has_number($body, $number)
{
	foreach (token_get_all('<?php ' . $body) as $token) {
		if (is_array($token) && ($token[0] === T_LNUMBER) && ($token[1] === (string) $number)) {
			return true;
		}
	}

	return false;
}

/**
 * The keys a function names, at the outermost level of the array it builds.
 *
 * Tokenised rather than scanned for quotes: a comment with an apostrophe in it
 * ("the shop's own copy") reads as the start of a string to anything simpler,
 * and everything after it is then misread - which is exactly the kind of quiet
 * wrong answer a checker must not give.
 *
 * Depth is counted over parentheses, so a nested array inside a field does not
 * contribute its own keys. Assignments made after the array was built
 * ($out['extra'] = ...) count too: a field added that way is as visible to a
 * client as one written inside the literal.
 */
function pg_api_array_keys($body, $base_depth = 1)
{
	$tokens = token_get_all('<?php ' . $body);

	$clean = array();

	foreach ($tokens as $token) {

		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT, T_WHITESPACE), true)) {
			continue;
		}

		$clean[] = $token;

	}

	$keys = array();
	$depth = 0;
	$count = count($clean);

	for ($i = 0; $i < $count; $i++) {

		$token = $clean[$i];

		if ($token === '(') { $depth++; continue; }
		if ($token === ')') { $depth--; continue; }

		if (!is_array($token) || ($token[0] !== T_CONSTANT_ENCAPSED_STRING)) { continue; }

		$word = trim($token[1], "'\"");

		if (!preg_match('/^[a-z][a-z0-9_]*$/', $word)) { continue; }

		$next = isset($clean[$i + 1]) ? $clean[$i + 1] : null;

		// 'name' => value, at the level the literal itself sits on.
		if (($depth === $base_depth) && is_array($next) && ($next[0] === T_DOUBLE_ARROW)) {
			$keys[$word] = true;
			continue;
		}

		// $out['name'] = value, written after the literal was built.
		$previous = isset($clean[$i - 1]) ? $clean[$i - 1] : null;
		$after = isset($clean[$i + 2]) ? $clean[$i + 2] : null;

		if (($previous === '[') && ($next === ']') && ($after === '=')) {

			$holder = isset($clean[$i - 2]) ? $clean[$i - 2] : null;

			if (is_array($holder) && ($holder[0] === T_VARIABLE)) {
				$keys[$word] = true;
			}

		}

	}

	return array_keys($keys);
}

// ── The routes ───────────────────────────────────────────────────────────
$schema_source = file_get_contents($root . '/includes/api/schema.php');

// A route block, not every 'id' => in the file: an inline shape that happens to
// describe an id field is not a route.
// A module contributes its own routes from its own file (see
// includes/api/modules.php). They answer on the same API, so they are read here
// too and held to the same contract.
$module_sources = '';

foreach (glob($root . '/includes/*/api.php') as $module_file) {

	$module_sources .= "\n" . file_get_contents($module_file);

}

$blocks = preg_split("/'id'\s*=> '/", $schema_source . $module_sources);

array_shift($blocks);

$routes = 0;
$referenced = array();
$dry_flagged = 0;
$created = 0;

// Where the handlers live: the API's own resource files and whatever a module
// keeps beside its declaration.
$handler_sources = '';

foreach (array_merge(
	glob($root . '/includes/api/resources/*.php'),
	glob($root . '/includes/*/api.php'),
	glob($root . '/includes/*/api_*.php')) as $handler_file) {

	$handler_sources .= "\n" . file_get_contents($handler_file);

}

// Every row carries its parameter list, empty when it takes none. The router
// walks it while matching any path, and the document and the console walk it
// for every route, so a row without it warns on every unknown address.
// Readers do not guard the key: this check does. An inline shape with an id
// field ('returns' => array('id' => 'integer', ...)) splits a route into more
// than one block, so the key is looked for up to the next route.
$params_route = null;
$params_seen = true;

foreach ($blocks as $block) {

	$head = substr($block, 0, 400);

	if ((strpos($head, "'method'") !== false) && (strpos($head, "'handler'") !== false)) {

		if (!$params_seen) {
			$problems[] = $params_route . ': no \'params\' - a route without parameters declares \'params\' => array().';
		}

		$params_route = substr($block, 0, strpos($block, "'"));
		$params_seen = false;

	}

	if (preg_match("/'params'\s*=>/", $block)) {
		$params_seen = true;
	}

}

if (!$params_seen) {
	$problems[] = $params_route . ': no \'params\' - a route without parameters declares \'params\' => array().';
}

foreach ($blocks as $block) {

	$id = substr($block, 0, strpos($block, "'"));

	$head = substr($block, 0, 400);

	if ((strpos($head, "'method'") === false) || (strpos($head, "'handler'") === false)) {

		continue;

	}

	$routes++;

	// A route that advertises a rehearsal must have a line to stop on.
	//
	// X-Dry-Run is offered per route, and the offer is the whole promise: a
	// handler that takes the header and writes anyway is worse than one that
	// refuses it, because the caller asked precisely so that nothing would
	// happen. The flag and the stop are in different files, which is exactly
	// the pair that drifts, so they are checked against each other here.
	if (strpos($block, "'dry_run' => true") !== false) {

		$dry_flagged++;

		if (preg_match("/'handler'\s*=> '([a-z_]+)'/", $head, $found)) {

			$body = pg_api_function_body($handler_sources, $found[1]);

			if ($body === '') {

				$problems[] = $id . ': declares dry_run but ' . $found[1] . '() was not found to check.';

			} elseif ((strpos($body, 'api_dry_run_stop(') === false)
				&& (strpos($body, 'api_dry_run_requested(') === false)) {

				$problems[] = $id . ': declares dry_run, but ' . $found[1] . '() never stops for it - X-Dry-Run would write.';

			}

		}

	}

	// The status of a create. The handler sends it and the route table
	// declares it for the document, and nothing else ties the two together.
	if (preg_match("/'handler'\s*=> '([a-z_]+)'/", $head, $found)) {

		$body = pg_api_function_body($handler_sources, $found[1]);

		if ($body !== null) {

			$answers_201 = pg_api_code_has_number($body, 201);

			$declares_201 = (bool) preg_match("/'status'\s*=>\s*(array\([0-9, ]*\b201\b|201\b)/", $block);

			if ($answers_201) {

				$created++;

			}

			if ($answers_201 && !$declares_201) {

				$problems[] = $id . ': ' . $found[1] . '() answers 201, but the route declares no \'status\' => 201 - the document promises 200.';

			} elseif ($declares_201 && !$answers_201) {

				$problems[] = $id . ': declares \'status\' => 201, but ' . $found[1] . '() never answers 201.';

			}

		}

	}

	$declares = (strpos($block, "'returns'") !== false);

	// A route that answers with a file (api_send_file()) says so instead, and
	// the document describes its 200 as the file's bytes.
	$binary = (bool) preg_match("/'binary'\s*=> true/", $block);

	if (!$declares && !$binary && !in_array($id, $without_body, true)) {
		$problems[] = $id . ': no \'returns\' - nothing describes what this endpoint answers with.';
		continue;
	}

	if (!$declares) {
		continue;
	}

	$line_start = strpos($block, "'returns'");
	$line = substr($block, $line_start, strpos($block, "\n", $line_start) - $line_start);

	if (preg_match_all("/'([A-Z][A-Za-z]*)(\[\])?'/", $line, $names)) {
		foreach ($names[1] as $name) { $referenced[$name] = $id; }
	}

}

// ── The registry ─────────────────────────────────────────────────────────
$openapi_source = file_get_contents($root . '/includes/api/openapi.php');

$registry_body = pg_api_function_body($openapi_source, 'api_openapi_objects');

$registry = array();

if ($registry_body === null) {
	$problems[] = 'api_openapi_objects() is missing from includes/api/openapi.php.';
} elseif (preg_match_all("/'([A-Za-z]+)'\s*=> '([a-z_]+)'/", $registry_body, $pairs, PREG_SET_ORDER)) {
	foreach ($pairs as $pair) { $registry[$pair[1]] = $pair[2]; }
}

// The modules' own objects, declared the same way in their own files.
foreach (glob($root . '/includes/*/api.php') as $module_file) {

	$module_source = file_get_contents($module_file);

	if (!preg_match('/function\s+([a-z_]*openapi_objects)\s*\(/', $module_source, $named)) {
		continue;
	}

	$module_body = pg_api_function_body($module_source, $named[1]);

	if (($module_body !== null) && preg_match_all("/'([A-Za-z]+)'\s*=> '([a-z_]+)'/", $module_body, $pairs, PREG_SET_ORDER)) {
		foreach ($pairs as $pair) { $registry[$pair[1]] = $pair[2]; }
	}

}

// Names that are built by the document itself rather than declared by a file.
$built_in = array('Paging', 'Error');

foreach ($referenced as $name => $route_id) {
	if (!isset($registry[$name]) && !in_array($name, $built_in, true)) {
		$problems[] = $route_id . ': returns ' . $name . ', which no entry in api_openapi_objects() declares.';
	}
}

// ── The declarations, and the presenters beside them ─────────────────────
$sources = array();

foreach (array_merge(
	glob($root . '/includes/api/*.php'),
	glob($root . '/includes/api/resources/*.php'),
	// A module's own files, by the naming the seam expects: api.php declares
	// what it contributes, api_*.php holds the code behind it.
	glob($root . '/includes/*/api*.php')
) as $file) {
	$sources[$file] = file_get_contents($file);
}

$checked = 0;

foreach ($registry as $name => $declare) {

	$body = null;

	foreach ($sources as $file => $source) {
		$found = pg_api_function_body($source, $declare);
		if ($found !== null) { $body = $found; $file_of = $file; break; }
	}

	if ($body === null) {
		$problems[] = $name . ': api_openapi_objects() names ' . $declare . '(), which does not exist.';
		continue;
	}

	$declared = pg_api_array_keys($body);

	if (empty($declared)) {
		$problems[] = $declare . '(): declares no fields.';
		continue;
	}

	$checked++;

	// Every object this declaration points at has to be registered too.
	if (preg_match_all("/'([A-Z][A-Za-z]*)(\[\])?'/", $body, $names)) {
		foreach ($names[1] as $referred) {
			if (!isset($registry[$referred]) && !in_array($referred, $built_in, true)) {
				$problems[] = $declare . '(): refers to ' . $referred . ', which is not registered.';
			}
		}
	}

	if (!isset($presenters[$declare])) {
		continue;
	}

	$presenter = $presenters[$declare];
	$presenter_body = null;

	foreach ($sources as $source) {
		$found = pg_api_function_body($source, $presenter);
		if ($found !== null) { $presenter_body = $found; break; }
	}

	if ($presenter_body === null) {
		$warnings[] = $declare . '(): its presenter ' . $presenter . '() was not found; the field list was not compared.';
		continue;
	}

	$built = pg_api_array_keys($presenter_body);

	$undeclared = array_diff($built, $declared);

	if (!empty($undeclared)) {
		$problems[] = $presenter . '() answers with ' . implode(', ', $undeclared)
			. ' - add ' . (count($undeclared) === 1 ? 'that line' : 'those lines') . ' to ' . $declare . '().';
	}

	$stale = array_diff($declared, $built);

	if (!empty($stale)) {
		$warnings[] = $declare . '() declares ' . implode(', ', $stale)
			. ', which ' . $presenter . '() does not build - fine when the endpoint adds them, stale otherwise.';
	}

}

// ── The error codes ──────────────────────────────────────────────────────
// A code is what a client branches on, so one that appears in an answer and
// nowhere in the catalogue is a code nobody can look up. The 409s are exempt:
// they are named by the endpoint that can produce them, because
// 'order_already_shipped' means nothing on a page about pages.
$catalogue_body = pg_api_function_body($schema_source, 'api_error_catalogue');

$documented = array();

if ($catalogue_body === null) {

	$problems[] = 'api_error_catalogue() is missing from includes/api/schema.php.';

} elseif (preg_match_all("/'([a-z_]+)'\s*=> array\(/", $catalogue_body, $found)) {

	$documented = $found[1];

}

$used = array();

// The 409s an endpoint answers: free to stay out of the catalogue, and not
// stale when one is explained there.
$conflicts = array();

foreach ($sources as $file => $source) {

	if (preg_match_all("/api_fail\(\s*([0-9]{3})\s*,\s*'([a-z_]+)'/", $source, $calls, PREG_SET_ORDER)) {

		foreach ($calls as $call) {

			if ((int)$call[1] === 409) { $conflicts[$call[2]] = true; continue; }

			$used[$call[2]] = (int)$call[1];

		}

	}

}

// A lost database connection answers through api_fail_database_unavailable(),
// which takes its status and code from api_database_unavailable_answer() in
// includes/api/schema.php (includes/db_guard.php writes the same code while
// its breaker is open).
$unavailable_body = pg_api_function_body($schema_source, 'api_database_unavailable_answer');

if (($unavailable_body !== null)
	&& preg_match("/'status'\s*=>\s*([0-9]{3})/", $unavailable_body, $status_found)
	&& preg_match("/'code'\s*=>\s*'([a-z_]+)'/", $unavailable_body, $code_found)) {

	foreach ($sources as $source) {

		if (strpos($source, 'api_fail_database_unavailable();') !== false) {

			$used[$code_found[1]] = (int)$status_found[1];

			break;

		}

	}

}

foreach ($used as $code => $status) {

	if (!in_array($code, $documented, true)) {

		$problems[] = 'api_fail() answers ' . $code . ' (' . $status . '), which api_error_catalogue() does not explain.';

	}

}

foreach ($documented as $code) {

	if (!isset($used[$code]) && !isset($conflicts[$code]) && !in_array($code, array('idempotency_key_reused'), true)) {

		$warnings[] = 'api_error_catalogue() explains ' . $code . ', which nothing answers with any more.';

	}

}

// ── Field type words ─────────────────────────────────────────────────────
// A declaration's field is a type word, an object name, or a list of either.
// The words the document can say are the keys of api_openapi_field_words();
// any other lower-case word would reach the document as a type OpenAPI does
// not have (three User times once said type: datetime).
$openapi_source = (string)file_get_contents($root . '/includes/api/openapi.php');
$words_body = pg_api_function_body($openapi_source, 'api_openapi_field_words');
$field_words = array();

if ($words_body !== null && preg_match_all("/'([a-z]+)'\s*=>\s*array\(/", $words_body, $word_matches)) {
	$field_words = $word_matches[1];
}

if (empty($field_words)) {

	$problems[] = 'api_openapi_field_words() was not found in includes/api/openapi.php: the field type words cannot be checked.';

} else {

	$declaration_sources = $handler_sources
		. "\n" . file_get_contents($root . '/includes/api/seo.php')
		. "\n" . file_get_contents($root . '/includes/api/devices.php');

	preg_match_all('/function\s+([a-z0-9_]+_schema)\s*\(/', $declaration_sources, $declarations);

	foreach (array_unique($declarations[1]) as $declaration) {

		$body = pg_api_function_body($declaration_sources, $declaration);

		if ($body === null) {
			continue;
		}

		// Values after => and the one member of a list: array('string').
		preg_match_all("/(?:=>\s*|array\(\s*)'([a-z][a-z]*)((?:\[\])*)(\??)'(?!\s*=>)/", $body, $values);

		foreach ($values[1] as $word) {

			if (!in_array($word, $field_words, true)) {

				$problems[] = $declaration . '(): the type word \'' . $word . '\' is not one the document can say - use one of ' . implode(', ', $field_words) . '.';

			}

		}

	}

}

// ── Report ───────────────────────────────────────────────────────────────
foreach ($warnings as $warning) {
	echo "WARN  " . $warning . "\n";
}

foreach ($problems as $problem) {
	echo "FAIL  " . $problem . "\n";
}

echo "\nChecked " . $routes . " route(s), " . $checked . " object declaration(s), "
	. count($used) . " error code(s), " . $dry_flagged . " rehearsable write(s) and " . $created . " create(s) answering 201.\n";

if (empty($problems)) {
	echo "OK: every endpoint says what it answers with.\n";
	exit(0);
}

echo "FAILED: " . count($problems) . " problem(s).\n";
exit(1);
