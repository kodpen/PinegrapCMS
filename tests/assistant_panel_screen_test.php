<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the top bar's "Ask the assistant" button carries to the
 * panel's Assistant column (includes/fn/assistant_panel.php): when it is
 * drawn, its markup and the account menu's item, the record a screen names
 * and the list or report it shows, and what the column's about line shows
 * of them for the person asking.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

function test_assistant_panel_screen_shown_when_an_assistant_is_on()
{
	$member = array('member' => true);
	$ai = array('ws_ai_enabled' => '1', 'ws_ai_app_id' => '4');
	$claude = array('ws_claude_enabled' => 1, 'ws_claude_app_id' => 9);

	pg_assert_true(pg_assistant_panel_offered($member, $ai, false), 'Pinegrap AI on');
	pg_assert_true(pg_assistant_panel_offered($member, $claude, false), 'Claude on');
	pg_assert_true(pg_assistant_panel_offered($member, array(), true), 'a model assistant to talk with');
	pg_assert_false(pg_assistant_panel_offered($member, array('ws_ai_enabled' => 1, 'ws_ai_app_id' => 0, 'ws_claude_enabled' => 0, 'ws_claude_app_id' => 3), false), 'on without its application, or an application switched off');
	pg_assert_false(pg_assistant_panel_offered($member, null, false), 'no assistant');
	pg_assert_false(pg_assistant_panel_offered(array('member' => false), $ai, true), 'not a member of the team');
	pg_assert_false(pg_assistant_panel_offered(null, $ai, true), 'no Workspace');
}

function test_assistant_panel_screen_header_draws_it()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');

	// Not in the toolbar over a site page nor in the Page Design Studio,
	// whose bar stands in the menu's drawer.
	pg_assert_contains("if ((\$toolbar != true) && !\$bar_in_drawer && \$output_workspace_rights && !empty(\$output_workspace_rights['member'])) {", $source, 'the gate of the button');
	pg_assert_contains("\$output_ask_shown = pg_assistant_panel_shown(true, \$user)\n            && (pg_assistant_panel_offered(\$output_workspace_rights, \$output_ask_config, false)\n                || pg_assistant_panel_offered(\$output_workspace_rights, \$output_ask_config, pg_assistant_panel_models()));", $source, 'the right off the row validate_user() loaded first, then the config row, the model assistants only when it says no');
	pg_assert_contains('return (bool) ws_talk_model_rows();', pg_test_function_source('pg_assistant_panel_models'), 'the button reads the list the column draws');
	pg_assert_false(strpos($source, "(\$output_assistant_screen !== 'workspace.php')") !== false, 'on the Workspace screen as on every other');

	// Just before the bell in the bar; never in the drawer's tools.
	pg_assert_contains("' . \$output_ask_button . '\n                ' . \$output_bell_button . '", $source, 'the button before the bell');
	pg_assert_same(1, substr_count($source, '$output_ask_button . '), 'drawn in the bar only');
	pg_assert_false(strpos($source, "'tools' => array(\$output_search_button, \$output_quick_note, \$output_help_button, \$output_settings_button, \$output_bell_button),") === false, 'the menu drawer\'s tools are unchanged');

	// The column beside the bell's drawer, after the header, not inside .navbar.
	pg_assert_contains("' . \$output_bell_drawer . \$output_software_sidebar . \$output_settings_modal . \$output_ask_drawer . '", $source, 'the column beside the bell\'s drawer');
	pg_assert_contains("\$output_ask_drawer = pg_assistant_panel_column(\$output_assistant_open, \$output_assistant_screen);", $source, 'the Assistant column, not the drawer');
	pg_assert_contains("\$output_ask_script = pg_js_bundle_tags_once('assets/js/pg_assistant.min.js');", $source, 'the bundle once, deferred');
	pg_assert_contains("'ask' => \$output_ask_shown,", $source, 'the account menu is told');
}

function test_assistant_panel_screen_button_markup()
{
	$button = pg_assistant_panel_button();

	pg_assert_contains('<ul class="navbar-nav pg-assistant-nav">', $button, 'its list carries the class the phone rule hides');
	pg_assert_contains('<button type="button" id="assistant_toggle" class="nav-link nav-link-sm no-popover" aria-controls="assistant_panel" aria-pressed="false" data-pg-assistant-toggle', $button, 'it toggles the column');
	pg_assert_contains('aria-pressed="true"', pg_assistant_panel_button(true), 'pressed while the column is open');
	pg_assert_false(strpos($button, 'data-bs-toggle') !== false, 'it opens no drawer');
	pg_assert_contains('<span class="bi bi-stars" aria-hidden="true"></span>', $button, 'the Assistant card\'s icon');
	pg_assert_contains('<span class="visually-hidden">Ask the assistant</span>', $button, 'a hidden label');
	pg_assert_contains('title="Ask the assistant"', $button, 'a title');

	$row = pg_assistant_panel_menu_row();

	pg_assert_contains('<li class="pg-assistant-menu-row">', $row, 'the account menu\'s item shows at every width');
	pg_assert_contains('data-pg-assistant-open', $row, 'the column\'s script answers it');
	pg_assert_contains('Ask the assistant', $row, 'its label');
}

function test_assistant_panel_screen_bundle_tags_once()
{
	$first = pg_js_bundle_tags_once('assets/js/pg_assistant.min.js');

	pg_assert_contains('pg_assistant', $first, 'the first call prints the bundle');
	pg_assert_contains(' defer>', $first, 'deferred');
	pg_assert_same('', pg_js_bundle_tags_once('assets/js/pg_assistant.min.js'), 'a second call prints nothing');
}

/**
 * The record kinds of ws_ref_types() no panel screen names, each with why.
 */
function assistant_panel_screen_test_kinds_left_out()
{
	return array(
		'file'    => 'no screen of its own in the panel',
		'label'   => 'a document handed out (shipment_label.php), read on its order\'s screen',
		'task'    => 'a kind of the Workspace, asked in the Workspace',
		'plan'    => 'a kind of the Workspace, asked in the Workspace',
		'channel' => 'a kind of the Workspace, asked in the Workspace',
	);
}

// A Workspace member holding every right a tag asks.
function assistant_panel_screen_test_viewer($rights = true)
{
	$viewer = array('id' => 1, 'role' => 3, 'member' => true);

	foreach (array('ecommerce', 'contacts', 'users', 'erp', 'erp_cash', 'forms', 'calendars') as $right) {
		$viewer[$right] = $rights;
	}

	return $viewer;
}

function test_assistant_panel_screen_every_record_kind_is_named_or_left_out()
{
	$kinds = pg_assistant_panel_kinds();
	$out = assistant_panel_screen_test_kinds_left_out();

	foreach (ws_ref_types(assistant_panel_screen_test_viewer()) as $kind => $type) {
		pg_assert_true(isset($kinds[$kind]) !== isset($out[$kind]), $kind . ': named by a screen (pg_assistant_panel_kinds()) or left out with its reason (assistant_panel_screen_test_kinds_left_out()), not both');

		if (isset($kinds[$kind])) {
			pg_assert_true(!empty($type['record']), $kind . ': a screen names a record kind only');
		}
	}

	foreach ($kinds as $kind => $screen) {
		pg_assert_true(isset(ws_ref_types(assistant_panel_screen_test_viewer())[$kind]), $kind . ' is a kind of ws_ref_types()');

		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		$call = strpos($source, "pg_assistant_panel_subject('" . $kind . "', ");
		$shell = ($call === false) ? false : strpos($source, 'pg_page_shell(', $call);

		pg_assert_true($call !== false, $screen . ' names its ' . $kind);
		pg_assert_true($call === false || strpos($source, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');") < $call, $screen . ' loads the module first');
		pg_assert_true(($shell !== false) || ($screen === 'edit_product.php' && strpos($source, 'pg_pb_render_product_screen(', $call) !== false), $screen . ' names it before the header is printed');
	}

	pg_assert_same(false, strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_product.php'), 'pg_assistant_panel_subject('), 'a new product names nothing');
}

function test_assistant_panel_screen_subject_pair()
{
	pg_assert_same(array('kind' => 'order', 'id' => 1042), pg_assistant_panel_subject_of('order', '1042'), 'a record kind and its id');
	pg_assert_same(null, pg_assistant_panel_subject_of('product', 0), 'a record not yet saved names nothing');
	pg_assert_same(null, pg_assistant_panel_subject_of('product', ''), 'nor an empty id');
	pg_assert_same(null, pg_assistant_panel_subject_of('order', '12abc'), 'nor a mangled one');
	pg_assert_same(null, pg_assistant_panel_subject_of('order', array(5)), 'nor a list');
	pg_assert_same(null, pg_assistant_panel_subject_of('task', 5), 'a Workspace kind is asked in the Workspace');
	pg_assert_same(null, pg_assistant_panel_subject_of('file', 5), 'a file has no screen');
	pg_assert_same(null, pg_assistant_panel_subject_of(array('order'), 5), 'nor a kind sent as a list');

	pg_assistant_panel_subject('product', 0);
	pg_assert_same(0, preg_match('/data-pg-assistant-(kind|id|view|source)=/', pg_assistant_panel_button()), 'a new record\'s screen puts nothing on the button');

	pg_assistant_panel_subject('order', 1042);
	pg_assert_contains('data-pg-assistant-toggle data-pg-assistant-kind="order" data-pg-assistant-id="1042">', pg_assistant_panel_button(), 'the pair on the button, nothing else');

	pg_assistant_panel_subject('task', 3);
	pg_assert_same(null, pg_assistant_panel_subject_pair(), 'another kind names nothing');
	pg_assert_same('', pg_assistant_panel_subject_attributes(null), 'and adds no attribute');
}

function test_assistant_panel_screen_about_only_what_the_person_may_open()
{
	$resolved = array('order:1042' => array('type' => 'order', 'id' => 1042, 'label' => 'Order #1042', 'known' => true, 'icon' => 'bi-bag-check'));
	$about = pg_assistant_panel_record_about(ws_ref_types(assistant_panel_screen_test_viewer()), 'order', 1042, $resolved);

	pg_assert_same('Order #1042', $about['label'] ?? null, 'the record\'s label');
	pg_assert_same('bi-bag-check', $about['icon'] ?? null, 'the kind\'s icon');
	$keys = array_keys((array) $about);
	sort($keys);
	pg_assert_same(array('icon', 'id', 'kind', 'label'), $keys, 'nothing of the record but its label');

	// View Order opened by a person without the store's right: no order tag
	// is theirs, so no chip and no tag, whatever the screen named.
	pg_assert_same(null, pg_assistant_panel_record_about(ws_ref_types(assistant_panel_screen_test_viewer(false)), 'order', 1042, $resolved), 'no store right, no chip');
	pg_assert_same(null, pg_assistant_panel_record_about(ws_ref_types(assistant_panel_screen_test_viewer()), 'order', 1042, array('order:1042' => array('label' => 'Order', 'known' => false))), 'a record they may not open');
	pg_assert_same(null, pg_assistant_panel_record_about(ws_ref_types(assistant_panel_screen_test_viewer()), 'order', 1042, array('order:1042' => array('label' => 'Order #1042', 'known' => true, 'gone' => true))), 'a deleted record');
	pg_assert_same(null, pg_assistant_panel_record_about(ws_ref_types(assistant_panel_screen_test_viewer()), 'order', 1042, array()), 'a record not resolved');
	pg_assert_same(null, pg_assistant_panel_record_about(ws_ref_types(assistant_panel_screen_test_viewer()), 'order', 0, $resolved), 'a new record');
}

/**
 * The record kinds no list screen names, each with why.
 */
function assistant_panel_screen_test_list_kinds_left_out()
{
	return array(
		'file'           => 'no screen of its own in the panel',
		'product_group'  => 'view_product_groups.php is the folder tree of view_folders.php, not a list of groups',
		'cart_quote'     => 'its screen view_cart_quotes.php shows one cart\'s quotes and names that record',
		'receipt'        => 'no list screen of its own: receipts stand on the account\'s and the till\'s screens',
		'edoc'           => 'the e-document inbox is the provider\'s mailbox, read live; search_records reads stored documents only',
		'label'          => 'no list screen of its own: a label stands on its order\'s screen',
		'calendar_event' => 'the calendar screen draws a month, not a list; its events are read by date with search_records',
	);
}

/**
 * The reports of ws_report_ai_catalogue() no screen names, each with why.
 */
function assistant_panel_screen_test_reports_left_out()
{
	return array(
		'traffic'       => 'a section of the Visitors overview, which names the visitors report under the same right',
		'top_content'   => 'a section of the Visitors overview (Content)',
		'page_clicks'   => 'a section of the Visitors overview (Clicks and scrolling)',
		'page'          => 'one page\'s figures, read for the page a record screen or the Studio names (assistant_talk_screen.php)',
		'lead_sources'  => 'a section of the Visitors overview (Sources)',
		'cart_recovery' => 'a section of the Visitors overview (Recovered carts)',
		'vitals'        => 'a section of the Visitors overview (Page Speed)',
		'products_sold' => 'the Order Report\'s screen names the sales report under the same right; the products are one of its groupings',
		'delivery'      => 'no screen draws the whole report: the carrier scorecard and the problems list are parts of it',
		'customer_value' => 'the Customers Report\'s parts and stages change what it shows and are not yet named in words',
		'cash_flow'     => 'erp_cashflow.php draws two screens (the forecast and the flow) from one file; left for a step that names each',
		'erp_dashboard' => 'the accounting\'s first screen is cards over several reports, each with its own screen',
		'cash_forecast' => 'the forecast of erp_cashflow.php, which draws the flow from the same file; left with cash_flow',
		'seo_issues'    => 'the SEO findings sit on each page\'s and product\'s screen, not on one list',
	);
}

// The text of the screen's pg_assistant_panel_view(...) call, '' for none.
function assistant_panel_screen_test_view_call($source)
{
	$at = strpos($source, 'pg_assistant_panel_view(');

	if ($at === false) {
		return '';
	}

	$depth = 0;

	for ($i = $at + strlen('pg_assistant_panel_view'), $n = strlen($source); $i < $n; $i++) {
		if ($source[$i] === '(') {
			$depth++;
		} elseif ($source[$i] === ')' && --$depth === 0) {
			return substr($source, $at, $i - $at + 1);
		}
	}

	return '';
}

function test_assistant_panel_screen_view_line()
{
	pg_assert_same('Orders · Status: Unpaid · Period: This month', pg_assistant_panel_view_line('Orders', array('Status' => 'Unpaid', 'Period' => 'This month')), 'the name, then each filter as label and value');
	pg_assert_same('Orders', pg_assistant_panel_view_line('Orders', array('Status' => '', 'Type' => null, 'Period' => '  ')), 'a filter left at "all" is left out');
	pg_assert_same('Orders · Status: Not paid', pg_assistant_panel_view_line(" Orders\n", array("Status\t" => "<b>Not</b>\n  paid")), 'one line of plain words');
	pg_assert_same('Siparişler · Durum: Ödenmedi', pg_assistant_panel_view_line('Siparişler', array('Durum' => 'Ödenmedi')), 'in the person\'s language');
	pg_assert_same('', pg_assistant_panel_view_line('', array('Status' => 'Unpaid')), 'no name, no line');
	pg_assert_same('', pg_assistant_panel_view_line(array('Orders'), array()), 'nor a name sent as a list');

	$long = pg_assistant_panel_view_line('Products', array('Group' => str_repeat('ü', 400)));
	pg_assert_same(300, mb_strlen($long, 'UTF-8'), 'at most 300 characters');
	pg_assert_same('…', mb_substr($long, -1, 1, 'UTF-8'), 'cut with an ellipsis');
}

function test_assistant_panel_screen_view_on_the_button()
{
	pg_assistant_panel_subject('task', 3);
	pg_assistant_panel_view('View Orders', array('Status' => 'Complete', 'Order Type' => 'Online'), 'view_orders.php');
	pg_assert_contains('data-pg-assistant-toggle data-pg-assistant-view="View Orders · Status: Complete · Order Type: Online" data-pg-assistant-source="order">', pg_assistant_panel_button(), 'the line and the source on the button');

	pg_assistant_panel_view('View Orders', array('Status' => '<script>'), 'view_orders.php');
	pg_assert_same(false, strpos(pg_assistant_panel_button(), '<script>'), 'escaped');

	pg_assistant_panel_subject('order', 1042);
	pg_assert_contains('data-pg-assistant-kind="order" data-pg-assistant-id="1042">', pg_assistant_panel_button(), 'a screen that names a record');
	pg_assert_same(false, strpos(pg_assistant_panel_button(), 'data-pg-assistant-view'), 'names no view');
	pg_assistant_panel_subject('task', 3);

	pg_assistant_panel_view('Settings', array(), 'settings.php');
	pg_assert_same(null, pg_assistant_panel_view_named(), 'a screen no tool reads names nothing');
	pg_assert_same(0, preg_match('/data-pg-assistant-(kind|id|view|source)=/', pg_assistant_panel_button()), 'and puts nothing on the button');

	pg_assert_same('', pg_assistant_panel_view_source_of('report:settings'), 'an unknown source');
	pg_assert_same('', pg_assistant_panel_view_source_of(array('order')), 'nor a list');
	pg_assert_same('report:sales', pg_assistant_panel_view_source_of('report:sales'), 'a source of a screen');
}

function test_assistant_panel_screen_view_every_screen_maps_to_a_tool()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

	$types = ws_ref_types(assistant_panel_screen_test_viewer());
	$catalogue = ws_report_ai_catalogue();
	$screens = pg_assistant_panel_view_screens();
	$named = array();

	foreach ($screens as $screen => $source) {
		if (strpos($source, 'report:') === 0) {
			pg_assert_true(isset($catalogue[substr($source, 7)]), $screen . ': ' . $source . ' is a report read_report reads');
		} else {
			pg_assert_true(!empty($types[$source]['record']), $screen . ': ' . $source . ' is a record kind search_records looks for');
		}
		$named[$source] = true;

		$file = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		$call = assistant_panel_screen_test_view_call($file);
		$at = strpos($file, 'pg_assistant_panel_view(');

		pg_assert_true($call !== '', $screen . ' names its view');
		pg_assert_true($at === false || (strpos($file, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');") !== false && strpos($file, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');") < $at), $screen . ' loads the module first');
		pg_assert_true($at === false || strpos($file, 'pg_page_shell(', $at) !== false, $screen . ' names it before the header is printed');

		// A search text typed into the list is never a filter, nor anything
		// of the address bar's query read in the call.
		pg_assert_same(0, preg_match('/\$\w*(search|query|keyword)|\[\'(search|query|q|keyword)\'\]|\$_(GET|POST|REQUEST|COOKIE)/i', $call), $screen . ': no search text and no raw request in the line');
	}

	foreach ($types as $kind => $type) {
		if (empty($type['record'])) {
			continue;
		}
		pg_assert_true(isset($named[$kind]) !== isset(assistant_panel_screen_test_list_kinds_left_out()[$kind]), $kind . ': named by a list screen or left out with its reason, not both');
	}

	foreach ($catalogue as $key => $report) {
		pg_assert_true(isset($named['report:' . $key]) !== isset(assistant_panel_screen_test_reports_left_out()[$key]), $key . ': named by a report screen or left out with its reason, not both');
	}
}

function test_assistant_panel_screen_view_about_only_what_the_person_may_read()
{
	$types = ws_ref_types(assistant_panel_screen_test_viewer());
	$list = pg_assistant_panel_view_about('order', $types, array(), false);

	pg_assert_same(array('icon' => 'bi-list-ul'), $list, 'a list');
	pg_assert_same(null, pg_assistant_panel_view_about('order', ws_ref_types(assistant_panel_screen_test_viewer(false)), array(), false), 'no store right, no chip');

	$report = pg_assistant_panel_view_about('report:sales', $types, array('orders:read'), false);

		pg_assert_same('bi-bar-chart', $report['icon'] ?? null, 'its icon');
	pg_assert_same(null, pg_assistant_panel_view_about('report:visitors', $types, array('orders:read'), false), 'a report the person may not open names nothing');
	pg_assert_same(null, pg_assistant_panel_view_about('report:vat', $types, array('erp:read'), false), 'nor an ERP report while the ERP is off');
	pg_assert_same('bi-bar-chart', pg_assistant_panel_view_about('report:vat', $types, array('erp:read'), true)['icon'] ?? null, 'it is, while it runs');
	pg_assert_same(null, pg_assistant_panel_view_about('report:cash_flow', $types, array('erp:read'), true), 'the cash flow asks the cash right');
	pg_assert_same(null, pg_assistant_panel_view_about('settings', $types, array('orders:read'), true), 'an unknown source');
}
