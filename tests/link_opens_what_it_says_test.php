<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for links that open a list on what their text says: the lists keep
 * their filters for the session, so a link that names a filter says the
 * others too, and a link never sends a filter its screen does not read.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_tab.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

// "Shopping Carts" kept its status for the session, so "All Online Orders"
// and "All Orders" listed carts afterwards. Every entry of the Orders panel
// that opens the order list opens it afresh.
function test_orders_menu_entries_open_the_order_list_afresh()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	$found = preg_match_all('~OUTPUT_SOFTWARE_DIRECTORY \. \'/view_orders\.php(\?[^\\\\]*)?~', $source, $links);
	pg_assert_same(4, $found, 'All Orders, carts, online and local');

	$kept = array('status' => 'incomplete', 'type' => 'local', 'query' => 'zzz', 'advanced_filters' => 'true');

	foreach ($links[1] as $query) {
		parse_str(ltrim($query, '?'), $request);
		$named = $request;
		unset($named['reset']);
		pg_assert_same($named, pg_order_page_list_opening_state($kept, $request), 'view_orders.php' . $query);
	}
}

// The menu marks the entry whose parameters the address carries; "reset" asks
// for a fresh list and names no place, so All Orders stays marked after a
// filter is sent from the list.
function test_menu_mark_leaves_reset_out()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($source, 'function menuEntryScore(');
	$end = strpos($source, "\n    }\n", $start);
	$script = substr($source, $start, $end - $start + 7) . '
var score = function (href, at) {
	var here = new URL(at, "https://site.test/pinegrap/");
	var params = new URLSearchParams(here.search);
	params.delete("reset");
	return menuEntryScore({getAttribute: function () { return href; }}, here, params, Array.from(params.keys()).length);
};
console.log(JSON.stringify([
	score("view_orders.php?reset=true", "view_orders.php"),
	score("view_orders.php?reset=true&type=online", "view_orders.php?type=online&status=any"),
	score("view_orders.php?reset=true&type=online", "view_orders.php?type=local"),
	score("view_orders.php?reset=true", "view_orders.php?type=local")
]));';
	exec('node -e ' . escapeshellarg($script) . ' 2>&1', $lines, $code);
	pg_assert_same(0, $code, implode("\n", $lines));
	pg_assert_same('[1,2,-1,0]', $lines[0]);
	pg_assert_contains("params.delete('reset');", $source, 'the page address is read without it too');
}

// All Comments keeps the "verified purchase" and question filters, so a card
// that counts every waiting comment opened a list without them.
function test_dashboard_comment_links_open_every_comment()
{
	$files = array(
		'v2/cards/queue.php', 'v2/cards/pipeline.php', 'v2/cards/comments.php', 'v2/figures.php',
		'brief.php', 'widgets/widget_7.php', 'widgets/widget_25.php',
	);

	foreach ($files as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/' . $file);
		pg_assert_true(preg_match('~[\'"]view_comments\.php\?verified=&(amp;)?questions=[\'"]~', $source) === 1, $file . ' opens every comment');
		pg_assert_same(0, preg_match('~[\'"]view_comments\.php[\'"]~', $source), $file . ' has no plain link');
	}
}

// All Returns keeps its status; a count of the open ones opens them, and the
// alert on a product's returns opens every one of them.
function test_return_links_say_their_status()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_switch.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');
	pg_assert_contains('view_returns.php?status=open">', pg_shop_switch_goes_on_sentence(array('returns' => 2), false));

	$codes = pg_ops_alert_codes();
	pg_assert_same('view_returns.php?status=all', $codes['return_spike']['url']);
}

// The hot contacts alert: a group or a search kept by the list hid them.
function test_hot_contacts_alert_opens_every_hot_contact()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');
	$codes = pg_ops_alert_codes();
	parse_str((string) parse_url($codes['contacts_hot']['url'], PHP_URL_QUERY), $query);
	pg_assert_same(array('filter' => 'hot_contacts', 'advanced_filters' => 'false', 'contact_group' => '', 'query' => ''), $query);
}

// A calendar in the dashboard's recent changes opened the calendar view,
// which reads no "id", instead of the calendar that was changed.
function test_recent_changes_open_the_calendar()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_7.php');
	pg_assert_contains("\$href = 'edit_calendar.php?id=' . \$id;", $source);
	pg_assert_contains("\$_GET['id']", pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar.php'));
	pg_assert_same(0, preg_match("~_(GET|REQUEST)\['id'\]~", pg_test_read_source(PG_FUNCTIONS_DIR . '/calendars.php')));
}

// Submitted Forms keeps its form, search, dates and other filters: a link to
// a form's submissions sets each, by the last change, which every one has.
function test_links_to_a_forms_submissions_set_every_filter()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
	$now = mktime(14, 0, 0, 12, 29, 2026);
	parse_str((string) parse_url(pg_form_pages_list_url(array('9', 3, 9, 0), mktime(9, 0, 0, 5, 4, 2024), $now), PHP_URL_QUERY), $query);
	pg_assert_same(array(
		'advanced_filters' => 'false', 'custom_form' => '3,9', 'query' => '', 'date_type' => 'last modified', 'unread' => '0',
		'payment' => 'any', 'answered' => 'any', 'recent' => '0', 'sender' => 'any',
		'start_month' => '05', 'start_day' => '04', 'start_year' => '2024', 'stop_month' => '12', 'stop_day' => '29', 'stop_year' => '2026',
	), $query);

	pg_assert_contains("\$list_url = PATH . SOFTWARE_DIRECTORY . '/' . pg_form_pages_list_url(array(\$page_id),", pg_test_read_source(PG_FUNCTIONS_DIR . '/add_submitted_form.php'), 'the submission just saved');
	pg_assert_contains("'forms_url' => ", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php'), 'the pages the bin keeps for their submissions');
	pg_assert_contains('window.location.href = response.forms_url;', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php'), 'Open Forms');
	pg_assert_contains('pg_form_pages_list_url($records[\'forms\'],', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/seo.php'), 'the SEO card\'s records');
}

// A product just made: a kept view (out of stock, no picture) hid it.
function test_a_new_product_lands_on_all_products()
{
	pg_assert_contains("go(PATH . SOFTWARE_DIRECTORY . '/view_products.php?mode=products&filter=all_products');", pg_test_read_source(PG_FUNCTIONS_DIR . '/add_product.php'));
}

// New Page in the File Manager: the page is offered for the folder on screen
// and Cancel goes back there. The designer's "Create New Form" opens the
// screen on the custom form type.
function test_create_page_reads_what_its_links_send()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_page.php');
	$explorer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("'add_page.php?folder=' + ", $explorer);
	pg_assert_contains("\$_GET['folder']", $screen);
	pg_assert_same(3, substr_count($screen, "pg_send_to_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_pages.php')") + substr_count($screen, "h(pg_send_to_url(''))"), 'Cancel, the breadcrumb and the form keep send_to');
	pg_assert_contains('add_page.php?preset_type=custom+form', $designer);
	pg_assert_contains("\$_GET['preset_type']", $screen);
}

// After Import ZIP File the user lands in the folder the import filed its
// items in: the page list's search box reads nothing from the address, so
// "?query=<tag>" showed every page.
function test_import_zip_ends_in_the_folder_it_made()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_zip.php');

	pg_assert_true(strpos($screen, 'view_pages.php?query=') === false, 'a parameter the page list does not read');
	pg_assert_contains("(\$folder_id ? '/view_folders.php?folder=' . (int) \$folder_id : '/view_pages.php')", $screen);
}

// Stock history refuses everyone while e-commerce is off, and the E-Commerce
// settings stay open then.
function test_stock_history_is_offered_only_where_it_opens()
{
	$tab = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php');
	$link = strpos($tab, 'href="view_stock_moves.php"');

	pg_assert_true($link !== false);
	pg_assert_contains('pg_stock_moves_user_may($user)', substr($tab, $link - 200, 200));
}
