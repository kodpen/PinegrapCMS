<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Speed and AI visibility sections' pure helpers
 * (includes/fn/visitor_insights.php): the period window, how a figure is
 * written and rated, the AI fetch summary, the most-read pages a bot and the
 * dashboard perf card's page speed tile.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_visitor_insight_window_ends_today_and_counts_whole_days()
{
	$now = strtotime('2026-11-02 09:30:00');
	$window = pg_visitor_insight_window('7d', $now);

	pg_assert_same('7d', $window['key']);
	pg_assert_same(7, $window['days']);
	pg_assert_same('2026-10-27', $window['from'], 'seven days with today');
	pg_assert_same('2026-11-02', $window['to']);

	$window = pg_visitor_insight_window('90d', $now);
	pg_assert_same('2026-08-05', $window['from']);
}

function test_visitor_insight_window_falls_back_to_30_days()
{
	$now = strtotime('2026-03-31 23:50:00');

	foreach (array('', 'x', array('7d'), null, '365d') as $bad) {
		$window = pg_visitor_insight_window($bad, $now);
		pg_assert_same('30d', $window['key']);
		pg_assert_same('2026-03-02', $window['from'], 'across the March clock change');
	}
}

function test_vitals_display_writes_each_figure_in_its_unit()
{
	pg_assert_same('-', pg_vitals_display('lcp', null));
	pg_assert_same(pg_format_number(850, 0) . ' ms', pg_vitals_display('lcp', 850));
	pg_assert_same(pg_format_number(2.4, 1) . ' s', pg_vitals_display('lcp', 2440));
	pg_assert_same(pg_format_number(1200, 0) . ' ms', pg_vitals_display('inp', 1200), 'INP stays in ms');
	pg_assert_same(pg_format_number(0.12, 2), pg_vitals_display('cls', 120));
}

function test_vitals_tone_follows_the_thresholds()
{
	pg_assert_same('good', pg_vitals_tone('lcp', 2500));
	pg_assert_same('warn', pg_vitals_tone('lcp', 2501));
	pg_assert_same('bad', pg_vitals_tone('lcp', 4001));
	pg_assert_same('warn', pg_vitals_tone('inp', 300));
	pg_assert_same('good', pg_vitals_tone('cls', 100));
	pg_assert_same('', pg_vitals_tone('cls', null));
	pg_assert_same('', pg_vitals_tone('ttfb', 10));
}

function test_visitor_insight_percent()
{
	pg_assert_same('-', pg_visitor_insight_percent(null));
	pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number(83, 0)))), pg_visitor_insight_percent(0.8274), 'through the language\'s percent form');
}

function test_visitor_insight_figure_cell_carries_tone_and_sort()
{
	$cell = pg_visitor_insight_figure_cell('lcp', 4600);

	pg_assert_contains('fg-danger', $cell['html'], 'a poor figure is red');
	pg_assert_contains('text-nowrap', $cell['html'], 'the figure and its unit stay together');
	pg_assert_contains(h(pg_vitals_display('lcp', 4600)), $cell['html']);
	pg_assert_same(4600, $cell['sort']);

	$cell = pg_visitor_insight_figure_cell('inp', null);

	pg_assert_same(-1, $cell['sort'], 'no figure sorts first');
	pg_assert_true(strpos($cell['html'], 'fg-') === false, 'no figure, no tone');
}

function test_visitor_ai_page_rows_give_a_row_a_bot()
{
	$bots = array(
		array('bot' => 'OAI-SearchBot', 'kind' => 'search', 'fetches' => 40),
		array('bot' => 'ChatGPT-User', 'kind' => 'agent', 'fetches' => 12),
		array('bot' => 'Claude-User', 'kind' => 'agent', 'fetches' => 0),
		array('bot' => 'unverified', 'kind' => 'unverified', 'fetches' => 9),
	);
	$pages = array(
		array('bot' => 'ChatGPT-User', 'label' => 'pricing', 'url' => '/pricing', 'fetches' => 7),
		array('bot' => 'ChatGPT-User', 'label' => '', 'url' => '', 'fetches' => 2),
		array('bot' => 'OAI-SearchBot', 'label' => 'blog <b>', 'url' => '/blog', 'fetches' => 30),
	);

	$rows = pg_visitor_ai_page_rows($bots, $pages);

	pg_assert_same(2, count($rows), 'bots without a page have no row');
	pg_assert_contains('OAI-SearchBot', $rows[0][0]['html'], 'in the order of the bots table');
	pg_assert_contains('ChatGPT-User', $rows[1][0]['html']);
	pg_assert_contains('href="/blog"', $rows[0][1]['html']);
	pg_assert_contains('blog &lt;b&gt;', $rows[0][1]['html'], 'names are escaped');
	pg_assert_contains('<span class="visually-hidden">' . h(lang('Fetches')) . ': </span>' . pg_format_number(30, 0), $rows[0][1]['html'], 'the count is named for screen readers');
	pg_assert_true(strpos($rows[1][1]['html'], 'pricing') < strpos($rows[1][1]['html'], h(lang('Deleted page'))), 'most read first, a deleted page named');
	pg_assert_same(array(), pg_visitor_ai_page_rows($bots, array()));
}

// The firewall counts the AI fetches and is off on a new site: with it off
// no bot is turned away or counted, and the table says so instead of
// "Allowed" or "Blocked by the firewall".
function test_visitor_ai_bot_state_follows_the_firewall_mode()
{
	$allowed = array('bot' => 'ChatGPT-User', 'kind' => 'agent', 'fetches' => 0, 'firewall_allowed' => true);
	$blocked = array('bot' => 'OAI-SearchBot', 'kind' => 'search', 'fetches' => 0, 'firewall_allowed' => false);
	$unverified = array('bot' => 'unverified', 'kind' => 'unverified', 'fetches' => 0, 'firewall_allowed' => false);

	pg_assert_contains(h(lang('Allowed')), pg_visitor_ai_bot_state($allowed, 'block'));
	pg_assert_contains(h(lang('Blocked by the firewall')), pg_visitor_ai_bot_state($blocked, 'block'));
	pg_assert_contains(h(lang('Counted only')), pg_visitor_ai_bot_state($unverified, 'block'));

	foreach (array($allowed, $blocked, $unverified) as $bot) {
		pg_assert_contains(h(lang('Firewall off')), pg_visitor_ai_bot_state($bot, 'off'));
	}
}

function test_ai_fetch_summary_keeps_unverified_apart()
{
	$summary = pg_ai_fetch_summary(array(
		array('bot' => 'ChatGPT-User', 'kind' => 'agent', 'fetches' => 12),
		array('bot' => 'OAI-SearchBot', 'kind' => 'search', 'fetches' => 3),
		array('bot' => 'Claude-User', 'kind' => 'agent', 'fetches' => 0),
		array('bot' => 'unverified', 'kind' => 'unverified', 'fetches' => 40),
	));

	pg_assert_same(array('fetches' => 15, 'bots' => 2, 'unverified' => 40), $summary);
}

function test_dashboard_perf_vitals_tile()
{
	if (!function_exists('pg_dashboard_v2_perf_vitals_tile')) {
		if (!defined('PG_DASHBOARD_V2')) {
			define('PG_DASHBOARD_V2', true);
		}

		require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/perf.php');
	}

	pg_assert_same(null, pg_dashboard_v2_perf_vitals_tile(pg_vitals_figures(array())), 'nothing measured, no tile');

	$tile = pg_dashboard_v2_perf_vitals_tile(pg_vitals_figures(array('views' => 10, 'lcp_good' => 6, 'lcp_needs' => 3, 'lcp_poor' => 1, 'lcp_sum' => 25000)));

	pg_assert_same('Page load (p75)', $tile['label']);
	pg_assert_same(pg_vitals_tone('lcp', pg_vitals_p75('lcp', 6, 3, 1, 25000)), $tile['tone']);
	pg_assert_true(strpos($tile['note'], pg_visitor_insight_percent(0.6)) === 0, 'the good share leads the note: ' . $tile['note']);
}

// A figure rounded onto a threshold read as that limit while its colour said
// otherwise: an LCP p75 of 2549 ms showed "2.5 s" in needs-work yellow,
// although Google calls up to 2.5 s good. One more place is shown until the
// text keeps the figure's rating.
function test_vitals_display_never_rounds_onto_the_other_side_of_a_threshold()
{
	pg_assert_same(pg_format_number(2.55, 2) . ' s', pg_vitals_display('lcp', 2549));
	pg_assert_same(pg_format_number(2.501, 3) . ' s', pg_vitals_display('lcp', 2501));
	pg_assert_same(pg_format_number(2.5, 1) . ' s', pg_vitals_display('lcp', 2500), 'on the limit is good');
	pg_assert_same(pg_format_number(2.5, 1) . ' s', pg_vitals_display('lcp', 2460), 'rounding up onto a good limit stays good');
	pg_assert_same(pg_format_number(4.0, 1) . ' s', pg_vitals_display('lcp', 3960), 'needs work up to 4 s');
	pg_assert_same(pg_format_number(4.05, 2) . ' s', pg_vitals_display('lcp', 4049));
	pg_assert_same(pg_format_number(0.104, 3), pg_vitals_display('cls', 104));
	pg_assert_same(pg_format_number(0.25, 2), pg_vitals_display('cls', 250));
	pg_assert_same(pg_format_number(0.251, 3), pg_vitals_display('cls', 251));
}

// A share rounded to a whole percent said "100% good" with a poor view among
// them, and "0%" with some good ones: only all or none reads 100% or 0%.
function test_visitor_insight_percent_keeps_all_and_none_for_all_and_none()
{
	$percent = function ($n) {
		return lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number($n, 0))));
	};

	pg_assert_same($percent(99), pg_visitor_insight_percent(0.9967));
	pg_assert_same($percent(100), pg_visitor_insight_percent(1));
	pg_assert_same($percent(1), pg_visitor_insight_percent(0.003));
	pg_assert_same($percent(0), pg_visitor_insight_percent(0));
	pg_assert_same($percent(50), pg_visitor_insight_percent(0.5));
}

// Monitor mode only records what it would refuse: a bot whose switch is off
// is served and its fetches counted, so the table no longer calls it
// "Blocked by the firewall" beside the fetches it made.
function test_visitor_ai_bot_state_in_monitor_mode_blocks_nothing()
{
	$blocked = array('bot' => 'OAI-SearchBot', 'kind' => 'search', 'fetches' => 12, 'firewall_allowed' => false);
	$allowed = array('bot' => 'ChatGPT-User', 'kind' => 'agent', 'fetches' => 3, 'firewall_allowed' => true);
	$state = pg_visitor_ai_bot_state($blocked, 'monitor');

	pg_assert_true(strpos($state, h(lang('Blocked by the firewall'))) === false, 'monitor mode blocks nothing: ' . $state);
	pg_assert_contains(h(lang('Would be blocked (Monitor mode)')), $state);
	pg_assert_contains(h(lang('Allowed')), pg_visitor_ai_bot_state($allowed, 'monitor'));
}

// A slowest page whose page row is gone reads "Deleted page" without a link,
// not "Homepage" linked to the home page; a page that is there keeps its name.
function test_visitor_speed_pages_name_a_deleted_page()
{
	$rows = pg_visitor_label_content_rows(pg_visitor_speed_content_rows(array(
		array('page_id' => 7, 'page_name' => '', 'deleted' => true, 'views' => 3),
		array('page_id' => 2, 'page_name' => 'about', 'deleted' => false, 'views' => 2),
	)));

	pg_assert_same(lang('Deleted page'), $rows[0]['label']);
	pg_assert_same('', $rows[0]['url']);
	pg_assert_same('about', $rows[1]['label']);
	pg_assert_true(substr($rows[1]['url'], -6) === '/about', 'a page links to itself');
}
