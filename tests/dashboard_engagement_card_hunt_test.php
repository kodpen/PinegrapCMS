<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's Online Engagement card: the home page's names folded
 * into one row of "Pages they came in on" and "Last visits", the minute bars
 * ending on the current second, and its figures and bar labels in the
 * panel's language.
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/engagement.php');

function test_dashboard_engagement_landing_label_folds_home_aliases()
{
	pg_assert_same('home', pg_dashboard_v2_landing_label('/', array('home')), 'the root is the home page');
	pg_assert_same('home', pg_dashboard_v2_landing_label('index.php', array('home')), 'index.php is the home page');
	pg_assert_same('home', pg_dashboard_v2_landing_label('example.com/', array('home')), 'the legacy alias is the home page');
	pg_assert_same('home', pg_dashboard_v2_landing_label('start', array('home', 'start')), 'a second home page shows under the first');
	pg_assert_same('/', pg_dashboard_v2_landing_label('index.php', array()), 'with no home page the aliases show as the root');
	pg_assert_same('shop', pg_dashboard_v2_landing_label(' shop ', array('home')), 'any other page keeps its name');
	pg_assert_same('', pg_dashboard_v2_landing_label('', array('home')), 'no page, no name');
}

function test_dashboard_engagement_entry_pages_one_home_row()
{
	$rows = pg_dashboard_v2_entry_pages(array(
		array('name' => 'shop', 'visits' => 4),
		array('name' => 'home', 'visits' => 3),
		array('name' => '/', 'visits' => 2),
		array('name' => 'Blog', 'visits' => 2),
		array('name' => 'about', 'visits' => 2),
		array('name' => 'index.php', 'visits' => 1),
		array('name' => '', 'visits' => 9),
	), array('home'), 3);

	pg_assert_same(array(
		array('name' => 'home', 'visits' => 6),
		array('name' => 'shop', 'visits' => 4),
		array('name' => 'about', 'visits' => 2),
	), $rows, 'the home page once with every alias counted, most first, ties by name, at most the limit');

	pg_assert_same(array(), pg_dashboard_v2_entry_pages(array(), array('home'), 5), 'no visits, no rows');
}

// The source of the card's function, up to the next one.
function dashboard_engagement_hunt_card_source()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/engagement.php');
	$start = (int) strpos($source, "\nfunction pg_dashboard_v2_card_engagement(");
	pg_assert_true($start > 0, 'the card function');

	return (string) substr($source, $start);
}

function test_dashboard_engagement_bars_end_on_this_second()
{
	$card = dashboard_engagement_hunt_card_source();
	$now = 100000;
	$from = $now - (30 * 60) + 1;

	pg_assert_contains('$from = $now - ($minutes * 60) + 1;', $card, 'the window holds 1,800 seconds up to now');
	pg_assert_contains('AND start_timestamp <= " . $now', $card, 'no visit from the future');
	pg_assert_same(29, (int) floor(($now - $from) / 60), 'a visit started this second lands on the newest bar');
	pg_assert_same(0, (int) floor(($from - $from) / 60), 'the window\'s first second is the oldest bar');

	pg_assert_contains('LIMIT " . PG_DASHBOARD_V2_ENTRY_PAGES_READ', $card, 'enough groups are read to fold the home page');
	pg_assert_contains('pg_dashboard_v2_entry_pages(', $card, 'the pages are folded before they are drawn');
}

function test_dashboard_engagement_figure_and_bar_labels_in_panel_language()
{
	$card = dashboard_engagement_hunt_card_source();

	pg_assert_contains("'figure'     => pg_format_number(\$active, 0),", $card, 'the round figure in the panel\'s number format');
	pg_assert_contains("'{var:1} minute{suffix:1} ago'", $card, 'the newest bar says "1 minute ago"');
	pg_assert_false(strpos($card, "'{var:1} minutes ago'") !== false, 'no "1 minutes ago"');
}
