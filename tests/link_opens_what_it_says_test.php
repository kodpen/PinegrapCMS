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
