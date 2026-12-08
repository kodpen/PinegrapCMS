<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Community Forum & Docs design template since 1.4.0: the
 * home's popular tags strip (the News: Trending Topics structure) and the
 * motion of its public lists. Pure: the template file is read as the
 * template loader reads it, and the trees are walked, with no database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_forummotion_tpl()
{
	static $tpl = null;
	if ($tpl === null) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-forum.php');
	}
	return $tpl;
}

function _test_forummotion_page($key)
{
	foreach (_test_forummotion_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// Every node of a tree, depth first.
function _test_forummotion_nodes($node)
{
	$out = array($node);
	if (!empty($node['children'])) {
		foreach ($node['children'] as $child) {
			$out = array_merge($out, _test_forummotion_nodes($child));
		}
	}
	return $out;
}

function _test_forummotion_attr($node, $name)
{
	if (empty($node['props']['_attrs'])) return null;
	foreach ($node['props']['_attrs'] as $a) {
		if ($a['name'] === $name) return $a['value'];
	}
	return null;
}

function _test_forummotion_has_class($node, $class)
{
	$cls = isset($node['props']['cssClass']) ? $node['props']['cssClass'] : '';
	return in_array($class, preg_split('/\s+/', $cls), true);
}

function test_forum_motion_where_it_moves()
{
	$tpl = _test_forummotion_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version moved for the polish');

	$moving = array('home', 'forum', 'board', 'tag', 'member', 'unanswered', 'docs', 'docs_section', 'blog');
	foreach ($tpl['pages'] as $page) {
		$effects = 0;
		foreach (_test_forummotion_nodes($page['tree']) as $n) {
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			// Every interaction is one the platform keeps as written.
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, $page['key'] . ": $field is kept as written");
			}
			pg_assert_true(in_array($n['props']['_fx']['effect'], array('fade', 'slide-up'), true), $page['key'] . ': quiet effects only');
			// A widget's own tree is the widget's: motion sits on a wrapper.
			pg_assert_false(isset($n['props']['templateWidget']), $page['key'] . ': no motion on a widget node');
		}
		if (in_array($page['key'], $moving, true)) {
			pg_assert_true($effects > 0, $page['key'] . ' moves');
		} else {
			// The pages people read, the forms, the account and the staff
			// pages, the e-mails stay still.
			pg_assert_same(0, $effects, $page['key'] . ' stays still');
		}
	}

	// The home: the hero fades in on load, the boards rise one after another.
	$home = _test_forummotion_page('home');
	$hero = null;
	$boards_rise = false;
	foreach (_test_forummotion_nodes($home['tree']) as $n) {
		if (isset($n['props']['_label']) && $n['props']['_label'] === lang('Hero')) $hero = $n;
		if (isset($n['props']['_fx']['stagger']) && isset($n['props']['_label']) && $n['props']['_label'] === lang('Boards')) $boards_rise = true;
	}
	pg_assert_true(is_array($hero), 'the hero is found');
	pg_assert_same('load', $hero['children'][0]['props']['_fx']['trigger'], 'the hero fades in with the page');
	pg_assert_true($boards_rise, 'the board tiles rise one after another');
}

function test_forum_popular_tags_strip()
{
	$home = _test_forummotion_page('home');
	$strips = array();
	foreach (_test_forummotion_nodes($home['tree']) as $n) {
		if (_test_forummotion_has_class($n, 'pf-strip')) $strips[] = $n;
	}
	pg_assert_same(1, count($strips), 'one tags strip on the home');
	$strip = $strips[0];
	// A named region a keyboard can scroll.
	pg_assert_same('region', _test_forummotion_attr($strip, 'role'), 'the strip is a region');
	pg_assert_same(lang('Popular tags'), _test_forummotion_attr($strip, 'aria-label'), 'the region is named');
	pg_assert_same('0', _test_forummotion_attr($strip, 'tabindex'), 'a keyboard can scroll it');
	pg_assert_true(count($strip['children']) >= 4, 'the tags are listed');
	foreach ($strip['children'] as $tag) {
		pg_assert_same('link', $tag['props']['contentType'], 'each tag is a link');
		pg_assert_true(_test_forummotion_has_class($tag, 'pf-tag'), 'each tag is the template\'s own pf-tag');
		pg_assert_false(strpos($tag['props']['cssClass'], 'btn-outline') !== false, 'no outlined button with words');
		pg_assert_same('{{page:tag}}?tag=' . rawurlencode($tag['props']['text']), $tag['props']['href'], 'each tag opens the topics that carry it');
	}

	// It sits right under the hero, before the announcements.
	$main = null;
	foreach (_test_forummotion_nodes($home['tree']) as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'main') $main = $n;
	}
	pg_assert_true(is_array($main), 'the main is found');
	$second = $main['children'][1];
	pg_assert_same(lang('Popular tags'), $second['props']['_label'], 'the tags follow the hero');

	// Its rule: one line that scrolls, a focus ring, no wrap of a tag.
	$css = _test_forummotion_tpl()['assets']['css'];
	pg_assert_contains('.pf-strip{display:flex;', $css, 'the strip is one row');
	pg_assert_contains('overflow-x:auto', $css, 'the strip scrolls sideways');
	pg_assert_contains('.pf-strip:focus-visible{outline:2px solid var(--bs-emphasis-color)', $css, 'the strip shows keyboard focus');
	pg_assert_contains('.pf-strip .pf-tag{flex:none;white-space:nowrap}', $css, 'a tag stays on one line');
}
