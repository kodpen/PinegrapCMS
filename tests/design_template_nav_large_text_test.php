<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the design templates' header menu at a large browser text size:
 * the menu opens in one row from a px breakpoint while its links are in rem,
 * so every header lets it wrap, by Bootstrap's class or by
 * pg_design_template_large_text_nav_css(), whose rule never holds at the
 * usual 16 px.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// Whether one of the rule's bands holds in a window $px wide at $font px text.
function _test_tpl_nav_large_holds($css, $px, $font)
{
	preg_match_all('/\(min-width:(\d+)px\) and \(max-width:([\d.]+)rem\)/', $css, $m, PREG_SET_ORDER);
	foreach ($m as $band) {
		if ($px >= (int)$band[1] && $px <= (float)$band[2] * $font) return true;
	}
	return false;
}

function test_design_template_nav_large_text_rule_leaves_the_usual_size()
{
	foreach (array('lg' => 992, 'xl' => 1200) as $expand => $start) {
		$css = pg_design_template_large_text_nav_css($expand);
		pg_assert_contains('{.navbar-expand-' . $expand . ' .navbar-nav{flex-wrap:wrap}}', $css, "$expand: the open menu wraps");
		$usual = array();
		for ($px = 320; $px <= 3840; $px++) {
			if (_test_tpl_nav_large_holds($css, $px, 16)) $usual[] = $px;
		}
		pg_assert_same(array(), $usual, "$expand: no window at 16 px");
		pg_assert_false(_test_tpl_nav_large_holds($css, $start - 1, 24), "$expand: not while the menu is folded");
		foreach (array($start, 1280, 1366, 1440, 1536, 1920) as $px) {
			pg_assert_true(_test_tpl_nav_large_holds($css, $px, 24), "$expand: $px px at 24 px");
		}
	}
}

function test_design_template_nav_large_text_every_header_wraps()
{
	// Launch and Ski Resort have no wrapping menu yet.
	$left = array('pinegrap-launch', 'pinegrap-skiresort');
	$seen = 0;
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		if (in_array($id, $left, true)) continue;
		$tpl = _tpl_threads_tpl($id);
		$expand = '';
		$menu = null;
		foreach (_tpl_threads_nodes(isset($tpl['shared']['header']['tree']) ? $tpl['shared']['header']['tree'] : null) as $node) {
			$class = isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '';
			if ($expand === '' && preg_match('/\bnavbar-expand-(\w+)/', $class, $m)) $expand = $m[1];
			if ($menu === null && preg_match('/\bnavbar-nav\b/', $class)) $menu = $class;
		}
		if ($expand === '') continue;
		$seen++;
		$css = isset($tpl['assets']['css']) ? (string)$tpl['assets']['css'] : '';
		$by_class = strpos(' ' . $menu . ' ', ' flex-' . $expand . '-wrap ') !== false;
		$by_rule = in_array($expand, array('lg', 'xl'), true) && strpos($css, pg_design_template_large_text_nav_css($expand)) !== false;
		pg_assert_true($by_class || $by_rule, "$id: the header's menu wraps at a large text size");
	}
	pg_assert_true($seen >= 50, "the headers were found ($seen)");
}

// News has a sections bar of its own instead of a navbar.
function test_design_template_nav_large_text_news_bar_wraps()
{
	$json = json_encode(_tpl_threads_tpl('pinegrap-news')['shared']);
	pg_assert_true(strpos($json, 'pn-navlink') !== false, 'the sections bar');
	pg_assert_false(strpos($json, 'nav flex-nowrap') !== false, 'its row may wrap');
}
