<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * functions.php loads the modules most requests need. Every other file, of
 * includes/fn/ and of the ERP, the Workspace, the API and their drivers, is
 * loaded by what names it, before that line: a missing load is an undefined
 * function on the one entry that has nothing else loading it, and a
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

require_once __DIR__ . '/helpers/file_loads_all.php';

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
		'widgets_accessibility', 'widgets_account', 'widgets_ad_region',
		'widgets_affiliate_sign_up', 'widgets_billing_information', 'widgets_booking',
		'widgets_calendar', 'widgets_cart', 'widgets_cart_link', 'widgets_catalog', 'widgets_comments',
		'widgets_comments_recent', 'widgets_data_view',
		'widgets_error', 'widgets_express_order', 'widgets_folder_view', 'widgets_gallery', 'widgets_google_reviews',
		'widgets_language', 'widgets_lists_cart', 'widgets_lists_checkout', 'widgets_lists_order', 'widgets_lists_sources',
		'widgets_menu', 'widgets_order_form', 'widgets_order_preview', 'widgets_parts_forms',
		'widgets_photo_gallery', 'widgets_shipping_address', 'widgets_shipping_method', 'widgets_starters',
		'widgets_tag_cloud', 'widgets_wishlist',
		'subscription_change', 'subscription_change_account',
		// pick_waves.php loads pick_pack.php.
		'pick_waves', 'pick_pack', 'record_edit', 'variant_set_whole',
		// file_picker_search.php loads the picker, and that the rest.
		'file_picker_search', 'picker', 'picker_all', 'picker_products',
		'email_campaign_got', 'email_campaign_recipients', 'turning_object',
		'product_own_picture', 'product_pictures', 'product_placeholder',
		'contact_account', 'print_paper', 'subscription_card_account',
		'subscription_folder_access', 'subscription_line',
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
		'includes/fn/campaign_hold.php pg_sms_campaign_hold_counts() -> sms_campaigns.php',
		'includes/fn/list_excel.php pg_list_excel_finish() -> export_hold.php',
		'includes/fn/order_export.php pg_order_export_tax_cell() -> tax_parts_lines.php',
		'includes/fn/returns_stock.php pg_return_stock_texts() -> stock_waiting.php',
		'includes/fn/widgets.php _render_system_widget_my_account() -> widgets_support_requests.php',
		'includes/fn/widgets.php pg_sw_form_list_field_order() -> form_option_answers.php',
		'includes/fn/widgets.php pg_sw_form_list_field_order() -> widgets_list_search.php',
		'includes/fn/widgets_lists_tree_reach.php _pg_sw_tree_reach_open() -> form_option_answers.php',
		'includes/templates/order_receipt.php () -> order_page_facts.php',
		'includes/templates/view_order.php () -> order_note.php',
		'includes/workspace/ai_store_setting_kinds.php ws_ai_setting_save() -> base_move_door.php',
		'includes/workspace/mail_phone.php ws_mail_phone_reply_file() -> whatsapp_reply.php',
		'submit_order.php submit_order() -> cart_restored_shipping.php',
		// What the call asks holds only where the branch that loads the file ran, by a
		// second variable or one a function fills.
		'get_page_content.php get_page_content() -> cart_header_late.php',
		'get_page_content.php get_page_content() -> legacy_bootstrap.php',
		'includes/api/resources/returns.php api_returns_update() -> returns_stock.php',
		'includes/dashboard/brief.php pg_dashboard_brief() -> form_visitor.php',
		'includes/explorer/recycle_pages_styles.php pg_recycle_style() -> design_leftovers.php',
		'includes/fn/calendar.php get_calendar() -> calendar_month.php',
		'includes/fn/designer.php pg_designer_delete_design() -> design_leftovers.php',
		'includes/fn/submitted_form_contacts.php pg_submitted_form_contacts_delete() -> user_write.php',
		'includes/fn/widgets.php _render_system_widget_calendar_view() -> widgets_calendar_day.php',
		'includes/fn/widgets.php _render_system_widget_form_list() -> widgets_list_search.php',
		'includes/panel/software.php pg_panel_software_backup() -> backup_full_disk.php',
		// Loaded by who hands over what it works on.
		'includes/fn/designer_ai_picture.php pg_design_ai_picture_draw() -> picture_drawing_3d.php',
		'includes/dashboard/brief.php pg_dashboard_brief_zone_method_advice() -> commerce_settings_fold.php',
		'includes/dashboard/brief.php pg_dashboard_brief_zone_method_advice() -> zone_without_method.php',
		'includes/explorer/handle_files.php pg_explorer_handle_paste() -> page_copy_parts.php',
		'includes/fn/designer_ai_picture.php pg_design_ai_picture_forget() -> picture_drawing_3d.php',
		'includes/fn/output.php pg_account_menu() -> assistant_panel.php',
		'includes/fn/privacy_imports.php pg_privacy_import_paths() -> importers.php',
		'includes/fn/subscription_customer_price.php pg_subscription_price_hint_html() -> product_off_sale.php',
		'includes/settings/contact.php () -> user_picker.php',
		// Loaded with the fee, the link or the picture there is something to say of;
		// without it there is nothing to say.
		'includes/api/resources/forms.php api_form_sender_left_present() -> form_fee_delete.php',
		'includes/fn/data_site.php pg_data_site_people_named() -> user_picker.php',
		'includes/fn/file_open.php pg_file_open_answer() -> order_proofs_buyer.php',
		'includes/fn/file_open.php pg_file_open_answer() -> product_form_uploads.php',
		'includes/fn/list_table_edit.php pg_list_table_record_row() -> list_table.php',
		'includes/fn/record_sender.php pg_record_sender_fee_notices() -> form_fee_delete.php',
		'includes/fn/record_sender_leave.php pg_record_sender_fee_line() -> form_fee_delete.php',
		// A name in a list; whoever calls it loads the file before.
		'includes/fn/connections_registry.php pg_connections_registry() -> activitypub.php',
		'includes/fn/encryption_key.php pg_encryption_key_link_kinds() -> application_jurors.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> list_import_run_erase.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_imports.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_mail_conversations.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_own_notes.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_own_tables.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_own_talks.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_public_addresses.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> privacy_waiting_imports.php',
		'includes/fn/privacy.php pg_privacy_erase_tables() -> record_import_erase.php',
		'includes/fn/privacy.php pg_privacy_erase_where() -> privacy_numbers.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> import_erased_marks.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> list_import_run_erase.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> privacy_imports.php',
		'includes/fn/privacy_inventory.php pg_privacy_inventory() -> record_import_erase.php',
	);
}

// 'file function() -> module' => what it names there: every place of the
// product that names something whose file may not be there. Read once.
function functions_manifest_load_test_all()
{
	static $all = null;

	if ($all === null) {
		list($seen, $missing) = file_loads_all_missing();
		$pairs = array();

		foreach ($missing as $pair => $names) {
			list($where, $home) = explode(' -> ', $pair);
			$pairs[$where . ' -> ' . basename($home)] = $home . ': ' . implode(', ', array_slice(array_keys($names), 0, 3));
		}

		$all = array($seen, $pairs);
	}

	return $all;
}

// The reader on a product of a few files: array(path => code after <?php).
function functions_manifest_load_test_product($files, $apart)
{
	$kept = $GLOBALS['file_loads'] ?? null;
	$folder = sys_get_temp_dir() . '/pg_manifest_' . uniqid('', true);
	mkdir($folder);
	$GLOBALS['file_loads'] = array('files' => array_keys($files), 'read' => array());

	foreach ($files as $file => $code) {
		$path = $folder . '/' . str_replace('/', '-', $file);
		file_put_contents($path, "<?php\n" . $code);
		$GLOBALS['file_loads']['read'][$file] = file_loads_read($path);
		unlink($path);
	}

	rmdir($folder);
	list(, $missing) = file_loads_all_missing();
	$GLOBALS['file_loads'] = $kept;
	$said = array();

	foreach ($missing as $pair => $names) {
		list($where, $home) = explode(' -> ', $pair);

		foreach (($home === $apart) ? array_keys($names) : array() as $name) {
			$said[] = $where . ' names ' . $name . ' of ' . basename($home);
		}
	}

	return $said;
}

function test_every_file_is_loaded_by_what_names_it()
{
	list($seen, $pairs) = functions_manifest_load_test_all();
	$known = array_flip(functions_manifest_load_test_known());

	pg_assert_true($seen > 200000, 'the callers are found: ' . $seen);
	pg_assert_same(array(), array_diff_key($pairs, $known), 'add require_once(PG_FUNCTIONS_DIR . \'/includes/...\') before the line that names it, in its branch or above it (of the ERP and the Workspace their bootstrap.php): a load in another branch leaves this one without the function');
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

	foreach (functions_manifest_load_test_known() as $place) {
		pg_assert_true(!isset($out['includes/fn/' . substr($place, strpos($place, ' -> ') + 4)]), $place . ': a module taken out has no place read and found right');
	}
}

// Every way of naming, from a file functions.php loads and from one beside it.
function test_every_way_of_naming_a_module_is_seen()
{
	$module = 'function pg_apart_door() {} function _pg_apart_inner() {} define("PG_APART_LIMIT", 5); class PgApartReader {}';
	$load = 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_apart.php");';
	$ways = array(
		'a call' => array('pg_apart_door();', 'pg_apart_door'),
		'a constant' => array('$limit = PG_APART_LIMIT;', 'pg_apart_limit'),
		'a class' => array('$reader = new PgApartReader();', 'pgapartreader'),
		'a class\'s method' => array('PgApartReader::read();', 'pgapartreader'),
		'call_user_func()' => array('call_user_func("pg_apart_door", 1);', 'pg_apart_door'),
		'a table of handlers' => array('$hooks = array("save" => "pg_apart_door");', 'pg_apart_door'),
		'a table of inner handlers' => array('$hooks = array("save" => "_pg_apart_inner");', '_pg_apart_inner'),
		'an inner one in call_user_func()' => array('call_user_func("_pg_apart_inner", 1);', '_pg_apart_inner'),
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
			if (strpos($way, 'a table of ') === 0) {
				continue;
			}

			pg_assert_same($says, $product('', $code('', $load)), $name . 'loaded after it');
			pg_assert_same($says, $product('', $code('if ($GLOBALS["other"]) { ' . $load . ' } ')), $name . 'loaded in another branch');
		}
	}
}

// A load in a branch counts for a call further down only where the call asks
// everything the branch asked, or for what only that branch fills.
function test_a_load_in_a_branch_counts_where_the_same_is_asked()
{
	$load = 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_apart.php");';
	$says = array('pg_screen.php pg_work() names pg_apart_door of pg_apart.php');
	$product = function ($code) {
		return functions_manifest_load_test_product(array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => 'function pg_kept_other() {}',
			'includes/fn/pg_apart.php' => 'function pg_apart_door() {}',
			'pg_screen.php' => 'include("init.php"); function pg_work($cards, $total, $lines) { ' . $code . ' } pg_work(1, 2, array());',
		), 'includes/fn/pg_apart.php');
	};
	$right = array(
		'the same if' => 'if ($cards) { ' . $load . ' } if ($cards) { pg_apart_door(); }',
		'the same and more' => 'if (($total > 0) && $cards) { ' . $load . ' } if ($cards && $lines && ($total > 0)) { pg_apart_door(); }',
		'one if in another' => 'if ($total > 0) { if ($cards) { ' . $load . ' } } if ($total > 0 and $cards) { pg_apart_door(); }',
		'above the branch' => $load . ' if ($cards) { pg_apart_door(); }',
		'what only the branch fills' => '$told = null; if ($total > 0) { ' . $load . ' $told = $total; } if ($told !== null) { pg_apart_door(); }',
		'the same in the line' => '$told = array(); if ($cards) { ' . $load . ' $told[] = 1; } return array($lines ? 1 : 2, $told ? pg_apart_door() : 0);',
		'an if without a block' => 'if ($cards) { ' . $load . ' } if ($cards) $told = pg_apart_door();',
		'the if again in the line' => 'if ($cards) { ' . $load . ' } return !($cards ? pg_apart_door() : false);',
	);
	$wrong = array(
		'less than the if' => 'if (($total > 0) && $cards) { ' . $load . ' } if ($cards) { pg_apart_door(); }',
		'either of two' => 'if ($total || $cards) { ' . $load . ' } if ($lines) { pg_apart_door(); }',
		'the other branch' => 'if ($cards) { ' . $load . ' } else { pg_apart_door(); }',
		'a list that may be empty' => 'if ($lines) { ' . $load . ' } foreach (pg_apart_door() as $line) {}',
		'filled before the branch too' => '$told = $lines; if ($total > 0) { ' . $load . ' $told = $total; } if ($told) { pg_apart_door(); }',
		'either of two without a block' => 'if ($cards) { ' . $load . ' } if ($total || $cards) $told = pg_apart_door();',
		'after the colon' => 'if ($cards) { ' . $load . ' } return $cards ? 1 : pg_apart_door();',
		'asked for another part of the line' => 'if ($cards) { ' . $load . ' } return array($cards && $total, pg_apart_door());',
		'a loop that may not run' => 'foreach ($lines as $line) { ' . $load . ' } pg_apart_door();',
	);

	foreach ($right as $name => $code) {
		pg_assert_same(array(), $product($code), $name);
	}

	foreach ($wrong as $name => $code) {
		pg_assert_same($says, $product($code), $name);
	}
}

// What a called function loads is there for the lines after it, unless it may
// have returned before that.
function test_a_load_after_a_return_is_not_there_for_the_caller()
{
	$product = function ($loader) {
		return functions_manifest_load_test_product(array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => 'function pg_kept_work() { pg_kept_told(); pg_apart_door(); } ' . $loader,
			'includes/fn/pg_apart.php' => 'function pg_apart_door() {}',
			'pg_screen.php' => 'include("init.php"); pg_kept_work();',
		), 'includes/fn/pg_apart.php');
	};
	$load = 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_apart.php"); }';
	$says = array('functions.php pg_kept_work() names pg_apart_door of pg_apart.php');

	pg_assert_same($says, $product('function pg_kept_told() { if ($GLOBALS["other"]) { return; } ' . $load), 'a return before it');
	pg_assert_same(array(), $product('function pg_kept_told() { ' . $load), 'a load at once');
	pg_assert_same(array(), $product('function pg_kept_told() { $one = function () { return 1; }; ' . $load), 'what an inner function returns');
	pg_assert_same(array(), $product('function pg_kept_told() { static $ran = false; if ($ran) { return; } $ran = true; ' . $load), 'a loader that ran before');
}

// function &name() gives a reference. PHP 8.1 reads its sign as a token of its
// own, before it was a character: the function has its own name on both.
function test_a_function_that_gives_a_reference_is_read_by_its_name()
{
	$product = function ($work) {
		return functions_manifest_load_test_product(array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => 'function &pg_kept_one() { ' . $work . ' } function & pg_kept_other() { static $row = 1; return $row; }',
			'includes/fn/pg_apart.php' => 'function &pg_apart_door() { static $door = 1; return $door; }',
			'pg_screen.php' => 'include("init.php"); pg_kept_other(); $one = &pg_kept_one();',
		), 'includes/fn/pg_apart.php');
	};
	$load = 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/pg_apart.php"); ';

	pg_assert_same(array('functions.php pg_kept_one() names pg_apart_door of pg_apart.php'), $product('$door = &pg_apart_door(); return $door;'), 'named without its file');
	pg_assert_same(array(), $product($load . '$door = &pg_apart_door(); return $door;'), 'its own load counts for it');

	$read = file_loads_file('includes/workspace/model_test_run.php');
	pg_assert_true(isset($read['functions']['ws_model_test_now']) && !isset($read['functions']['&']), 'no function is called &');
}

// A question that loads before it says yes: "is the ERP on". What stands
// after it has the file only where the answer was asked and was a yes.
function test_a_loader_behind_a_question_counts_where_it_said_yes()
{
	$product = function ($work, $asked = null) {
		return functions_manifest_load_test_product(array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => $asked ?? 'function pg_apart_on() { if (!defined("PG_ON")) { return false; } require_once(PG_FUNCTIONS_DIR . "/includes/erp/pg_apart.php"); return pg_kept_other(); } function pg_kept_other() { return true; }',
			'includes/erp/pg_apart.php' => 'function pg_apart_door() {}',
			'pg_screen.php' => 'include("init.php"); function pg_work($one, $rows) { ' . $work . ' } pg_work(1, array());',
		), 'includes/erp/pg_apart.php');
	};
	$says = array('pg_screen.php pg_work() names pg_apart_door of pg_apart.php');
	$right = array(
		'in its if' => 'if ($one && pg_apart_on()) { pg_apart_door(); }',
		'after leaving' => 'if (!pg_apart_on()) { return; } pg_apart_door();',
		'after leaving for either' => 'if (!$one || !pg_apart_on()) { return 1; } pg_apart_door();',
		'in the line' => '$told = pg_apart_on() && pg_apart_door();',
		'after an or' => '$told = !pg_apart_on() || pg_apart_door();',
		'held in a variable' => '$on = pg_apart_on(); if ($on) { pg_apart_door(); }',
		'held, and left without' => '$on = $one ? pg_apart_on() : null; if ($on === null) { return; } pg_apart_door();',
		'in the else' => 'if (!pg_apart_on()) { $one = 2; } else { pg_apart_door(); }',
		'a guard' => 'if (!function_exists("pg_apart_door")) { return; } pg_apart_door();',
	);
	$wrong = array(
		'asked and not heard' => 'pg_apart_on(); pg_apart_door();',
		'in the other branch' => 'if (pg_apart_on()) { $one = 2; } else { pg_apart_door(); }',
		'either of two' => 'if ($one || pg_apart_on()) { pg_apart_door(); }',
		'left for both only' => 'if (!$one && !pg_apart_on()) { return; } pg_apart_door();',
		'not left' => 'if (!pg_apart_on()) { $one = 2; } pg_apart_door();',
		'held and not asked' => '$on = pg_apart_on(); pg_apart_door();',
		'before it is asked' => 'pg_apart_door(); if (!pg_apart_on()) { return; }',
		'a list that is asked instead' => 'if ($rows) { pg_apart_door(); }',
	);

	foreach ($right as $name => $work) {
		pg_assert_same(array(), $product($work), $name);
	}

	foreach ($wrong as $name => $work) {
		pg_assert_same($says, $product($work), $name);
	}

	pg_assert_same($says, $product('if (pg_apart_on()) { pg_apart_door(); }', 'function pg_apart_on() { if (defined("PG_ON")) { return true; } require_once(PG_FUNCTIONS_DIR . "/includes/erp/pg_apart.php"); return true; }'), 'a yes before its load');
	pg_assert_same(array(), $product('if (pg_apart_on()) { pg_apart_door(); }', 'function pg_apart_on() { static $on = null; if ($on === null) { $on = defined("PG_ON"); if ($on) { require_once(PG_FUNCTIONS_DIR . "/includes/erp/pg_apart.php"); } } return $on; }'), 'an answer kept in a static');
	pg_assert_same(array(), $product('if (pg_apart_on()) { pg_apart_door(); }', 'function pg_apart_on() { if (defined("PG_ON")) { require_once(PG_FUNCTIONS_DIR . "/includes/erp/pg_apart.php"); } else { require_once(PG_FUNCTIONS_DIR . "/includes/erp/pg_apart.php"); } return true; }'), 'both branches load it');
}

// A caller nobody expects: one of two lacks the file, whatever the other has.
function test_a_function_is_read_from_every_place_that_calls_it()
{
	$product = function ($second) {
		return functions_manifest_load_test_product(array(
			'init.php' => 'require_once(PG_FUNCTIONS_DIR . "/functions.php");',
			'functions.php' => 'function pg_kept_work() { pg_apart_door(); } function pg_kept_table() { return array("one" => array("handler" => "pg_kept_work")); }',
			'includes/erp/pg_apart.php' => 'function pg_apart_door() {}',
			'pg_screen.php' => 'include("init.php"); require_once(PG_FUNCTIONS_DIR . "/includes/erp/pg_apart.php"); pg_kept_work();',
			'pg_other.php' => 'include("init.php"); ' . $second,
		), 'includes/erp/pg_apart.php');
	};
	$says = array('functions.php pg_kept_work() names pg_apart_door of pg_apart.php');

	pg_assert_same(array(), $product(''), 'the one that has it');
	pg_assert_same($says, $product('pg_kept_work();'), 'a call');
	pg_assert_same($says, $product('call_user_func("pg_kept_work");'), 'a call by its name');
	pg_assert_same($says, $product('pg_kept_table();'), 'a name in a table');
	pg_assert_same(array(), $product('$kind = array("pg_kept_work", "other"); if ($kind === "pg_kept_work") {}'), 'a mere word');
	pg_assert_same($says, $product('pg_kept_work(); require_once(PG_FUNCTIONS_DIR . "/includes/erp/pg_apart.php");'), 'loaded after the call');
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
