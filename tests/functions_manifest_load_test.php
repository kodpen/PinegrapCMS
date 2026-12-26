<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * functions.php loads the modules most requests need. A module that is not in
 * its list is loaded by what names it, before that line: a missing load is an
 * undefined function on the one entry that has nothing else loading it, and a
 * function_exists() that finds nothing leaves its check out without a word.
 *
 * To take a module out: remove its line in functions.php, name it in
 * functions_manifest_load_test_out() and add the loads the test asks for
 * (docs/memory/core/functions-manifest-load.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/file_loads.php';

// The modules taken out of functions.php. Every place that names one has it
// loaded on the way it stands on, not only in another branch.
function functions_manifest_load_test_out()
{
	return array(
		'parasut',
		// Loaded together by pg_office_load() (includes/fn/office_load.php).
		'office', 'office_pptx_design', 'office_edit', 'office_formula', 'office_shift',
		'office_sheets', 'office_format', 'office_size', 'office_docx_format',
		'office_docx_kind', 'office_docx_paragraphs', 'office_docx_link',
		'office_docx_table', 'office_docx_picture', 'office_new',
		// Loaded together by pg_picture_load() (includes/fn/picture_load.php);
		// image_editor.php requires the drawings, the report and the push broker.
		'image_editor', 'image_editor_data', 'image_editor_design', 'image_editor_drop',
		'image_editor_unkept', 'image_editor_words', 'picture_translation', 'picture_drawing',
		'drawing_3d', 'drawing_3d_layer', 'drawing_3d_things', 'problem_report',
		'problem_report_send', 'push_broker',
		// Loaded a family at a time by pg_widget_load() (includes/fn/widget_load.php).
		'widgets_accessibility', 'widgets_ad_region', 'widgets_calendar', 'widgets_data_view',
		'widgets_error', 'widgets_folder_view', 'widgets_google_reviews', 'widgets_language',
		'widgets_menu', 'widgets_photo_gallery', 'widgets_tag_cloud',
	);
}

// Where a module is there by a way a reading of the lines does not follow, or
// where nothing is left out without it: 'file function() -> module'.
function functions_manifest_load_test_known()
{
	return array(
		// Loaded under the condition the function asks again further down, or by the
		// function that hands it what it works on.
		'cancel_order.php () -> order_cancel_subscriptions.php',
		'duplicate_product_group.php () -> product_copy_parts.php',
		'duplicate_products.php () -> product_copy_parts.php',
		'edit_orders.php () -> order_cancel_subscriptions.php',
		'get_page_content.php get_page_content() -> layouts.php',
		'get_page_content.php get_page_content() -> legacy_bootstrap_trial.php',
		'get_page_content.php get_page_content() -> seo_draft.php',
		'includes/api/resources/file_drawings.php api_file_drawings_create() -> picture_drawing_3d.php',
		'includes/designer_screen.php pg_designer_screen_render() -> classic_style_design.php',
		'includes/fn/base_move_sale.php pg_base_move_form_behind() -> base_move_in_flight.php',
		'includes/fn/base_move_sale.php pg_base_move_payment_step() -> base_move_in_flight.php',
		'includes/fn/campaign_hold.php pg_sms_campaign_hold_counts() -> sms_campaigns.php',
		'includes/fn/customer_rhythm.php pg_customer_rhythm_counted() -> shop_closed_periods.php',
		'includes/fn/designer_ai_picture.php pg_design_ai_picture_draw() -> picture_drawing_3d.php',
		'includes/fn/list_excel.php pg_list_excel_finish() -> export_hold.php',
		'includes/fn/order_export.php pg_order_export_multiple() -> tax_parts_lines.php',
		'includes/fn/order_export.php pg_order_export_single() -> tax_parts_lines.php',
		'includes/fn/order_export.php pg_order_export_tax_cell() -> tax_parts_lines.php',
		'includes/fn/returns.php pg_return_check_lines() -> return_sent.php',
		'includes/fn/returns_stock.php pg_return_stock_texts() -> stock_waiting.php',
		'includes/fn/widgets.php _render_system_widget_my_account() -> widgets_support_requests.php',
		'includes/fn/widgets.php pg_sw_form_list_field_order() -> form_option_answers.php',
		'includes/fn/widgets.php pg_sw_form_list_field_order() -> widgets_list_search.php',
		'includes/fn/widgets_cart.php pg_express_order_live_tax_answer() -> tax_parts_lines.php',
		'includes/fn/widgets_lists_tree_reach.php _pg_sw_tree_reach_open() -> form_option_answers.php',
		'includes/templates/order_receipt.php () -> order_page_facts.php',
		'includes/templates/view_order.php () -> order_note.php',
		'includes/workspace/ai_store_setting_kinds.php ws_ai_setting_save() -> base_move_door.php',
		'includes/workspace/assist_page_new.php ws_assist_pn_draft_fields() -> collection_pages.php',
		'includes/workspace/mail_phone.php ws_mail_phone_reply_file() -> whatsapp_reply.php',
		'includes/workspace/mail_phone.php ws_mail_phone_resend_send() -> whatsapp_reply.php',
		'submit_order.php submit_order() -> cart_restored_shipping.php',
		'view_order.php () -> order_state_mails.php',
		// Loaded with the fee, the link or the picture there is something to say of;
		// without it there is nothing to say.
		'includes/api/resources/forms.php api_form_sender_left_present() -> form_fee_delete.php',
		'includes/dashboard/v2/cards/shop.php pg_dashboard_v2_shop_stock() -> stock_closed_report.php',
		'includes/fn/data_site.php pg_data_site_people_named() -> user_picker.php',
		'includes/fn/file_open.php pg_file_open_answer() -> order_proofs_buyer.php',
		'includes/fn/file_open.php pg_file_open_answer() -> product_form_uploads.php',
		'includes/fn/list_table_edit.php pg_list_table_record_row() -> list_table.php',
		'includes/fn/record_sender.php pg_record_sender_fee_notices() -> form_fee_delete.php',
		'includes/fn/record_sender_leave.php pg_record_sender_fee_line() -> form_fee_delete.php',
		'includes/shipping/kargonomi.php pg_label_kargonomi_webhook_register() -> carrier_webhook.php',
		'includes/shipping/kargonomi.php pg_label_kargonomi_webhook_remove() -> carrier_webhook.php',
		// A name in a list; whoever calls it loads the file before.
		'includes/erp/edoc/registry.php erp_edoc_supports() -> erp_notice_texts.php',
		'includes/fn/connections_registry.php pg_connections_registry() -> activitypub.php',
		'includes/fn/encryption_key.php pg_encryption_key_link_kinds() -> application_jurors.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> list_import_run_erase.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_imports.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_own_notes.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_own_tables.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_public_addresses.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_waiting_imports.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> record_import_erase.php',
		'includes/fn/privacy.php pg_privacy_erase_where() -> privacy_numbers.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> import_erased_marks.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> list_import_run_erase.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> privacy_imports.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> record_import_erase.php',
		'includes/fn/site_capability.php pg_site_capability_cannot() -> site_plan.php',
		'includes/fn/site_capability.php pg_site_capability_cannot() -> sketch_ai.php',
		// Loaded by the one that asks it: the installer, the assistant's job.
		'includes/install/regions/ae.php () -> install_region.php',
		'includes/install/regions/cz.php () -> install_region.php',
		'includes/install/regions/gr.php () -> install_region.php',
		'includes/install/regions/mx.php () -> install_region.php',
		'includes/install/regions/pl.php () -> install_region.php',
		'includes/install/regions/ro.php () -> install_region.php',
		'includes/workspace/ai_agenda_kinds.php ws_ai_agenda_booking_create_refusal() -> booking_agenda.php',
		'includes/workspace/ai_agenda_kinds.php ws_ai_agenda_form_customer() -> submission_customer.php',
		'includes/workspace/ai_agenda_kinds.php ws_ai_agenda_services() -> booking_agenda.php',
		'includes/workspace/ai_files.php ws_ai_file_parts_flush() -> designer_ai_console.php',
		'includes/workspace/ai_screen_fill.php ws_ai_fill_line_keep() -> assistant_panel.php',
		'includes/workspace/ai_screen_outside.php ws_ai_outside_act() -> assistant_panel.php',
	);
}

// The modules functions.php does not load, itself or through another file.
function functions_manifest_load_test_apart()
{
	$apart = array();

	foreach (glob(dirname(__DIR__) . '/pinegrap/includes/fn/*.php') as $path) {
		$apart['includes/fn/' . basename($path)] = true;
	}

	return array_diff_key($apart, file_loads_reach('functions.php'));
}

// 'file function() -> module' => what it names there and how it is reached.
function functions_manifest_load_test_pairs($missing)
{
	$pairs = array();

	foreach ($missing as $line) {
		if (preg_match('~^(.*) names (\S+) of (\S+)$~', $line, $part)) {
			$pairs[$part[1] . ' -> ' . $part[3]][] = $part[2] . ($GLOBALS['file_loads']['way'][$line] ?? '');
		}
	}

	return array_map(function ($names) {
		return implode(', ', array_slice($names, 0, 3));
	}, $pairs);
}

// The reader on a product of a few files: array(path => code after <?php).
function functions_manifest_load_test_product($files, $apart, $strict = false)
{
	$kept = $GLOBALS['file_loads'] ?? null;
	$folder = sys_get_temp_dir() . '/pg_manifest_' . uniqid('', true);
	mkdir($folder);
	$GLOBALS['file_loads'] = array('files' => array_keys($files), 'read' => array(), 'strict' => $strict);

	foreach ($files as $file => $code) {
		$path = $folder . '/' . str_replace('/', '-', $file);
		file_put_contents($path, "<?php\n" . $code);
		$GLOBALS['file_loads']['read'][$file] = file_loads_read($path);
		unlink($path);
	}

	rmdir($folder);
	list(, $missing) = file_loads_missing(array($apart => true));
	$GLOBALS['file_loads'] = $kept;

	return $missing;
}

function test_a_module_apart_is_loaded_by_what_names_it()
{
	$apart = functions_manifest_load_test_apart();

	pg_assert_true(count($apart) > 600, 'the modules apart are found: ' . count($apart));

	list($seen, $missing) = file_loads_missing($apart, array(), array(), array(), true);
	$pairs = functions_manifest_load_test_pairs($missing);
	$known = array_flip(functions_manifest_load_test_known());

	pg_assert_true($seen > 10000, 'the callers are found: ' . $seen);
	pg_assert_same(array(), array_diff_key($pairs, $known), 'add require_once(PG_FUNCTIONS_DIR . \'/includes/fn/<module>\') before the line that names it');
	pg_assert_same(array(), array_keys(array_diff_key($known, $pairs)), 'loaded now: take these off functions_manifest_load_test_known()');
}

function test_a_module_taken_out_is_loaded_on_every_way_to_it()
{
	$out = array();

	foreach (functions_manifest_load_test_out() as $module) {
		$out['includes/fn/' . $module . '.php'] = true;
		pg_assert_true(is_file(dirname(__DIR__) . '/pinegrap/includes/fn/' . $module . '.php'), $module . '.php is there');
	}

	pg_assert_same(array(), array_keys(array_intersect_key($out, file_loads_reach('functions.php'))), 'functions.php loads none of them, nor does a file it loads');

	file_loads_strict(true);
	list($seen, $missing) = file_loads_missing($out);
	file_loads_strict(false);

	pg_assert_true($seen > 50, 'the callers are found: ' . $seen);
	pg_assert_same(array(), functions_manifest_load_test_pairs($missing), 'add require_once(PG_FUNCTIONS_DIR . \'/includes/fn/<module>\') before the line that names it, outside the branches it does not stand in');
}

// The product as it is, with one line of functions.php taken out.
function test_a_line_taken_out_of_functions_php_is_seen()
{
	$module = 'includes/fn/update.php';

	pg_assert_true(isset(file_loads_reach('functions.php')[$module]), 'functions.php loads it');

	file_loads_take_out('functions.php', $module);
	list(, $missing) = file_loads_missing(array($module => true));
	file_loads_take_out('functions.php');

	pg_assert_true(count($missing) > 50, 'its callers are named: ' . count($missing));
	pg_assert_true(isset(file_loads_reach('functions.php')[$module]), 'the line is back');
}

// Every way of naming, from a file functions.php loads and from one beside it.
function test_every_way_of_naming_a_module_is_seen()
{
	$module = 'function pg_apart_door() {} define("PG_APART_LIMIT", 5); class PgApartReader {}';
	$load = 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_apart.php");';
	$ways = array(
		'a call' => array('pg_apart_door();', 'pg_apart_door'),
		'a constant' => array('$limit = PG_APART_LIMIT;', 'pg_apart_limit'),
		'a class' => array('$reader = new PgApartReader();', 'pgapartreader'),
		'a class\'s method' => array('PgApartReader::read();', 'pgapartreader'),
		'call_user_func()' => array('call_user_func("pg_apart_door", 1);', 'pg_apart_door'),
		'a table of handlers' => array('$hooks = array("save" => "pg_apart_door");', 'pg_apart_door'),
		'a guard' => array('if (function_exists("pg_apart_door") && !pg_apart_door()) { return; }', 'pg_apart_door'),
		'a guard alone' => array('$may = !function_exists("pg_apart_door");', 'pg_apart_door'),
		'a constant\'s guard' => array('$limit = defined("PG_APART_LIMIT") ? 1 : 0;', 'pg_apart_limit'),
	);

	foreach ($ways as $way => $one) {
		foreach (array('includes/fn/pg_kept.php', 'pg_screen.php') as $file) {
			// Each entry of the site: init.php loads functions.php.
			$product = function ($manifest, $code) use ($file, $module) {
				return functions_manifest_load_test_product(array(
					'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
					'functions.php' => 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_kept.php");' . $manifest,
					'includes/fn/pg_apart.php' => $module,
					'includes/fn/pg_kept.php' => ($file === 'includes/fn/pg_kept.php') ? $code : 'function pg_kept_other() {}',
					'pg_screen.php' => 'include("init.php");' . (($file === 'pg_screen.php') ? $code : ' pg_kept_work();'),
				), 'includes/fn/pg_apart.php');
			};
			$says = array($file . ' pg_kept_work() names ' . $one[1] . ' of pg_apart.php');
			$code = function ($before, $after = '') use ($one) {
				return 'function pg_kept_work() { ' . $before . $one[0] . $after . ' }';
			};
			$name = $way . ' in ' . $file . ': ';

			pg_assert_same(array(), $product($load, $code('')), $name . 'in functions.php');
			pg_assert_same($says, $product('', $code('')), $name . 'taken out');
			pg_assert_same(array(), $product('', $code($load)), $name . 'loaded before it');

			// A table may name the file beside the function.
			if ($way === 'a table of handlers') {
				continue;
			}

			pg_assert_same($says, $product('', $code('', $load)), $name . 'loaded after it');
			pg_assert_same($says, $product('', $code('if ($GLOBALS["other"]) { ' . $load . ' } ')), $name . 'loaded in another branch');
		}
	}
}

// What a called function loads is there for the lines after it, unless it may
// have returned before that: only the strict reading asks.
function test_a_load_after_a_return_is_not_there_for_the_caller()
{
	$product = function ($loader, $strict) {
		$files = array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => 'function pg_kept_work() { pg_kept_told(); pg_apart_door(); } ' . $loader,
			'includes/fn/pg_apart.php' => 'function pg_apart_door() {}',
			'pg_screen.php' => 'include("init.php"); pg_kept_work();',
		);

		return functions_manifest_load_test_product($files, 'includes/fn/pg_apart.php', $strict);
	};
	$load = 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_apart.php"); }';
	$says = array('functions.php pg_kept_work() names pg_apart_door of pg_apart.php');
	$returns = 'function pg_kept_told() { if ($GLOBALS["other"]) { return; } ' . $load;

	pg_assert_same(array(), $product($returns, false), 'the plain reading counts it');
	pg_assert_same($says, $product($returns, true), 'the strict one does not');
	pg_assert_same(array(), $product('function pg_kept_told() { ' . $load, true), 'a load at once');
	pg_assert_same(array(), $product('function pg_kept_told() { $one = function () { return 1; }; ' . $load, true), 'what an inner function returns');
	pg_assert_same(array(), $product('function pg_kept_told() { static $ran = false; if ($ran) { return; } $ran = true; ' . $load, true), 'a loader that ran before');
}

// A driver is loaded by the name in a list, with nothing of the module beside
// it, though the module itself loads the driver too.
function test_a_driver_loaded_by_name_has_only_its_own_loads()
{
	$product = function ($driver) {
		return functions_manifest_load_test_product(array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => 'function pg_kept_other() {}',
			'includes/fn/pg_apart.php' => 'function pg_apart_door() { require_once(PG_FUNCTIONS_DIR . "/includes/pg_drivers/one.php"); }',
			'includes/pg_drivers/one.php' => $driver . 'function pg_one_send() { return function_exists("pg_apart_door") ? pg_apart_door() : false; }',
			'pg_screen.php' => 'include("init.php"); $file = $_GET["driver"]; require_once(PG_FUNCTIONS_DIR . "/includes/pg_drivers/" . $file . ".php"); pg_one_send();',
		), 'includes/fn/pg_apart.php');
	};

	pg_assert_same(array('includes/pg_drivers/one.php pg_one_send() names pg_apart_door of pg_apart.php'), $product(''));
	pg_assert_same(array(), $product('require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_apart.php");'));
}
