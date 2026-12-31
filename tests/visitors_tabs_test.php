<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tabs of the Visitors screen (visitors.php): every section in one tab,
 * the addresses that open a tab at a section, a tab with nothing in it left
 * out, the period field, and the Overview's cards.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_periods.php');

defined('PG_VISITORS_SCREEN') || define('PG_VISITORS_SCREEN', true);

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/overview.php');

function visitors_tabs_test_period($request = array())
{
	return pg_visitor_period($request + array('p' => '30d'), strtotime('2026-12-29 12:00:00'));
}

function visitors_tabs_test_all()
{
	return array('site_search' => true, 'speed' => true, 'ai' => true, 'cart_recovery' => true);
}

function test_visitors_tabs_hold_every_section_once()
{
	$tabs = pg_visitors_tabs();
	$held = array();

	foreach ($tabs as $tab) {
		$held = array_merge($held, $tab['sections']);
	}

	$sections = array_keys(pg_visitors_sections());
	sort($held);
	sort($sections);

	pg_assert_same($sections, $held);
	pg_assert_same(array('overview', 'visitors', 'content', 'search', 'conversions', 'experience'), array_keys($tabs));
	pg_assert_same('experience', pg_visitors_section_tab('speed'));
	pg_assert_same('overview', pg_visitors_section_tab('alerts'));
	pg_assert_same('overview', pg_visitors_section_tab('unknown'));
}

function test_visitors_tab_addresses_keep_the_period()
{
	pg_assert_same('visitors.php', pg_visitors_tab_url('overview'));
	pg_assert_same('visitors.php?p=30d', pg_visitors_tab_url('overview', 'p=30d'));
	pg_assert_same('visitors.php?tab=search', pg_visitors_tab_url('search'));
	pg_assert_same('visitors.php?tab=search&p=30d', pg_visitors_tab_url('search', 'p=30d'));
	pg_assert_same('visitors.php?tab=content&p=30d#content_section', pg_visitors_section_url('content', 'p=30d'));
	pg_assert_same('visitors.php#alerts', pg_visitors_section_url('alerts'));
}

function test_visitors_tab_without_a_section_is_not_drawn()
{
	pg_assert_same(6, count(pg_visitors_open_tabs(visitors_tabs_test_all())));

	$less = pg_visitors_open_tabs(array('site_search' => false, 'speed' => false, 'ai' => false, 'cart_recovery' => false));
	pg_assert_same(array('google', 'pages'), $less['search']['sections']);
	pg_assert_same(array('clicks'), $less['experience']['sections']);

	$none = pg_visitors_open_tabs(array('clicks' => false, 'speed' => false) + visitors_tabs_test_all());
	pg_assert_false(isset($none['experience']), 'nothing left in the tab');
	pg_assert_same('overview', pg_visitors_tab_asked(array('tab' => 'experience'), $none));
	pg_assert_same(5, substr_count(pg_visitors_tab_strip($none, 'overview', visitors_tabs_test_period()), '<a '));
}

function test_visitors_tab_asked_reads_old_addresses()
{
	$tabs = pg_visitors_open_tabs(visitors_tabs_test_all());

	pg_assert_same('overview', pg_visitors_tab_asked(array(), $tabs));
	pg_assert_same('search', pg_visitors_tab_asked(array('tab' => 'search'), $tabs));
	pg_assert_same('overview', pg_visitors_tab_asked(array('tab' => array('search')), $tabs));
	pg_assert_same('overview', pg_visitors_tab_asked(array('tab' => '../x'), $tabs));
	pg_assert_same('experience', pg_visitors_tab_asked(array('p' => 'custom', 'clicks_page' => '4'), $tabs), 'the assistant\'s link to a page\'s clicks');
	pg_assert_same('experience', pg_visitors_tab_asked(array('speed_device' => 'mobile'), $tabs));
	pg_assert_same('search', pg_visitors_tab_asked(array('pages_sort' => 'visits'), $tabs));
	pg_assert_same('content', pg_visitors_tab_asked(array('tab' => 'content', 'pages_sort' => 'visits'), $tabs), 'the tab named wins');
}

// A fragment never reaches the server: the page carries where each section
// of another tab is, and the script goes there.
function test_visitors_anchors_name_the_other_tabs()
{
	$map = pg_visitors_anchor_map(pg_visitors_open_tabs(visitors_tabs_test_all()), 'search', 'p=30d');

	pg_assert_same('visitors.php?tab=content&p=30d#content_section', $map['content_section']);
	pg_assert_same('visitors.php?tab=experience&p=30d#speed', $map['speed']);
	pg_assert_same('visitors.php?p=30d#alerts', $map['alerts']);
	pg_assert_false(isset($map['google']), 'a section of this tab stays here');

	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_visitors.src.js');
	pg_assert_contains('data-pg-visitors-anchors', $script);
	pg_assert_contains('location.replace', $script);
}

function test_visitors_tab_strip_marks_the_open_tab()
{
	$html = pg_visitors_tab_strip(pg_visitors_open_tabs(visitors_tabs_test_all()), 'content', visitors_tabs_test_period(array('p' => '7d', 'compare' => '0')));

	pg_assert_same(1, substr_count($html, 'aria-current="page"'));
	pg_assert_contains('is-active" aria-current="page" href="visitors.php?tab=content&amp;p=7d&amp;compare=0"', $html);
	pg_assert_contains('<nav ', $html);
}

function test_visitors_period_field()
{
	$html = pg_visitors_period_field(visitors_tabs_test_period(), 'content');

	pg_assert_contains('menu">' . "\n                " . '<a class="menu-item"', $html, 'the arrow keys find an item straight in the menu alone');

	foreach (array('today', '7d', '90d') as $key) {
		pg_assert_contains('href="visitors.php?tab=content&amp;p=' . $key . '"', $html);
	}

	pg_assert_same(1, substr_count($html, 'aria-current="true"'));
	pg_assert_contains('data-pg-visitors-go="visitors.php?tab=content&amp;p=30d&amp;compare=0"', $html, 'the switch turns comparing off');
	pg_assert_contains('role="switch"', $html);
	pg_assert_contains('name="tab" value="content"', $html);
	pg_assert_contains('data-pg-date', $html);
	pg_assert_false(strpos($html, 'p=yesterday'), 'five choices only');

	pg_assert_contains('p=7d&amp;pages_sort=visits"', pg_visitors_period_field(visitors_tabs_test_period(), 'search', array('pages_sort' => 'visits')), 'a section keeps its own choice');

	$month = pg_visitors_period_field(visitors_tabs_test_period(array('p' => 'last_month', 'compare' => '0')), 'overview');
	pg_assert_contains(h(lang('Last month')), $month, 'an address kept from before still names its period');
	pg_assert_contains('data-pg-visitors-go="visitors.php?p=last_month"', $month);
	pg_assert_false(strpos($month, ' checked'), 'comparing is off');
}

function test_visitors_late_parts_of_the_open_tab_only()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/visitors/later.php');

	$always = function () {
		return true;
	};
	$later = pg_visitors_later(visitors_tabs_test_period(), array('tab' => 'experience'), $always, 'experience', array('clicks', 'speed'));

	pg_assert_same(array('speed' => 'visitors.php?tab=experience&p=30d&later=speed'), $later);
	pg_assert_same(array(), pg_visitors_later(visitors_tabs_test_period(), array(), $always, 'overview', array('alerts')));
}

function test_visitors_overview_attention_card()
{
	$alert = array('rule' => 'landing', 'section' => 'content', 'page' => 'a<b', 'now' => 24, 'before' => 101, 'percent' => 76);
	$quiet = array('rule' => 'quiet', 'section' => 'traffic', 'now' => 0, 'before' => 5, 'percent' => 100);
	$html = pg_visitors_overview_attention(array($alert, $alert, $alert, $quiet), visitors_tabs_test_period());

	pg_assert_contains('id="alerts"', $html);
	pg_assert_same(1, substr_count($html, 'pg-visitors-extra'), 'three rows show, the rest wait');
	pg_assert_contains('data-pg-more="pg_visitors_attention"', $html);
	pg_assert_contains('pg-tone-rose', $html);
	pg_assert_contains('href="visitors.php?tab=content&amp;p=30d&amp;content_kind=landing&amp;content_sort=change_up#content_records"', $html, 'the list that holds the landing pages, the largest losses first');
	pg_assert_contains('href="visitors.php?tab=visitors&amp;p=30d#traffic"', $html);
	pg_assert_contains('a&lt;b', $html);

	$none = pg_visitors_overview_attention(array(), visitors_tabs_test_period());
	pg_assert_contains('id="alerts"', $none, 'an old link lands on it whatever the period');
	pg_assert_contains('pg-visitors-empty', $none);
	pg_assert_false(strpos($none, 'data-pg-more'));
}

function test_visitors_overview_figures()
{
	$figure = array('label' => 'Visitors', 'icon' => 'bi-people', 'tone' => 'blue', 'value' => '10', 'now' => 10, 'before' => 5);
	$html = pg_visitors_overview_figures(array($figure), visitors_tabs_test_period());

	pg_assert_contains('pg-report-fig', $html);
	pg_assert_contains('is-good', $html);
	pg_assert_contains(h(lang(array('string' => 'against the previous {var:1} days', 'vars' => array(30)))), $html);

	$off = pg_visitors_overview_figures(array($figure), visitors_tabs_test_period(array('compare' => '0')));
	pg_assert_false(strpos($off, 'pg-visitors-change'), 'comparing is off');
}

function test_visitors_overview_sources_first_five()
{
	$rows = array();

	foreach (array('paid' => 1, 'organic' => 9, 'social' => 2, 'ai' => 3, 'referral' => 4, 'direct' => 5) as $name => $visits) {
		$rows[] = array('channel' => $name, 'visits' => $visits, 'share' => $visits, 'before' => null);
	}

	$html = pg_visitors_overview_sources($rows, array('organic' => 'Organic'), visitors_tabs_test_period());

	pg_assert_same(5, substr_count($html, 'class="pg-report-bar"'));
	pg_assert_true(strpos($html, 'Organic') < strpos($html, 'direct'), 'the most visits first');
	pg_assert_contains('width:100%', $html);
	pg_assert_contains('href="visitors.php?tab=visitors&amp;p=30d#sources"', $html);
	pg_assert_contains('pg-visitors-empty', pg_visitors_overview_sources(array(), array(), visitors_tabs_test_period()));
}

function test_visitors_overview_moves()
{
	$row = array('text' => 'Lamp', 'note' => 'Product', 'value' => '12', 'label' => 'Views: 12', 'move' => 'falling', 'change' => '44%', 'spoken' => 'Falling');
	$html = pg_visitors_overview_moves(array($row), visitors_tabs_test_period());

	pg_assert_contains('Lamp', $html);
	pg_assert_contains('bi-arrow-down-short', $html);
	pg_assert_contains('#content_section', $html);
	pg_assert_contains('pg-visitors-empty', pg_visitors_overview_moves(array(), visitors_tabs_test_period()));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/visitors/overview.php');
	pg_assert_contains('pg_content_moves(', $source, 'the rule of the dashboard card, not one of its own');
}

// The menu lists the tabs in place of the sections, and no link in the panel
// names a section without its tab.
function test_visitors_menu_and_links_name_the_tab()
{
	$menu = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains('pg_visitors_open_tabs(', $menu);
	pg_assert_false(strpos($menu, "pg_visitors_sections()"));

	foreach (visitors_tabs_test_palette_rows() as $url) {
		pg_assert_contains('tab=', $url);
	}
}

function visitors_tabs_test_palette_rows()
{
	preg_match_all('/\'(visitors\.php[^\']*#[a-z_]+)\'/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/panel_screens.php'), $found);

	return $found[1];
}

// Words for screen readers are placed absolutely: a table's box holds them,
// or they stay past its edge and the page scrolls sideways on a phone.
function test_visitors_tables_hold_their_hidden_words()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_visitors.src.css');

	pg_assert_true(preg_match('/\n  \.pg-visitors \.pg-report-frame-body \{\s*position: relative;/', $css) === 1);
}
