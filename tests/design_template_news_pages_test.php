<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the News Portal design template since 1.4.0: the front page on
 * the News & Magazine blocks (Trending Topics, Category Columns) and the
 * motion of its front, section, Opinion, writers and article pages. Pure:
 * the template file is read as the template loader reads it, and the trees
 * are walked, with no database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_newspages_tpl()
{
	static $tpl = null;
	if ($tpl === null) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-news.php');
	}
	return $tpl;
}

function _test_newspages_page($key)
{
	foreach (_test_newspages_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// Every node of a tree, depth first.
function _test_newspages_nodes($node)
{
	$out = array($node);
	if (!empty($node['children'])) {
		foreach ($node['children'] as $child) {
			$out = array_merge($out, _test_newspages_nodes($child));
		}
	}
	return $out;
}

function _test_newspages_attr($node, $name)
{
	if (empty($node['props']['_attrs'])) return null;
	foreach ($node['props']['_attrs'] as $a) {
		if ($a['name'] === $name) return $a['value'];
	}
	return null;
}

function _test_newspages_has_class($node, $class)
{
	$cls = isset($node['props']['cssClass']) ? $node['props']['cssClass'] : '';
	return in_array($class, preg_split('/\s+/', $cls), true);
}

// The widgets a node holds, by key.
function _test_newspages_widgets($node)
{
	$out = array();
	foreach (_test_newspages_nodes($node) as $n) {
		if (isset($n['props']['templateWidget'])) $out[] = $n['props']['templateWidget'];
	}
	return $out;
}

function test_news_pages_version_and_motion()
{
	$tpl = _test_newspages_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version moved for the rebuild');

	$moving = array('home', 'politics', 'arts', 'opinion', 'author', 'blog_post');
	foreach ($moving as $key) {
		$page = _test_newspages_page($key);
		pg_assert_true(is_array($page), "$key is a page");
		$effects = 0;
		foreach (_test_newspages_nodes($page['tree']) as $n) {
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
			// The motion sits on the template's own nodes, never on a
			// widget, whose tree is the widget's.
			pg_assert_false(isset($n['props']['templateWidget']), "$key: no motion on a widget node");
		}
		pg_assert_true($effects > 0, "$key: the page moves");
	}

	// The article is read standing still: its widget's tree has no motion.
	foreach (_test_newspages_nodes($tpl['widgets']['blog_post']['tree']) as $n) {
		pg_assert_false(isset($n['props']['_fx']), 'the article itself stays still');
	}
	// Forms and the desk stay still.
	foreach (array('blog_new', 'tips', 'contact', 'staff') as $key) {
		foreach (_test_newspages_nodes(_test_newspages_page($key)['tree']) as $n) {
			pg_assert_false(isset($n['props']['_fx']), "$key stays still");
		}
	}
}

function test_news_pages_trending_topics()
{
	$home = _test_newspages_page('home');
	$trend = null;
	foreach (_test_newspages_nodes($home['tree']) as $n) {
		if (isset($n['props']['_label']) && $n['props']['_label'] === lang('News (Trending Topics)')) $trend = $n;
	}
	pg_assert_true($trend !== null, 'the front page carries Trending Topics');

	$region = null;
	$topics = 0;
	foreach (_test_newspages_nodes($trend) as $n) {
		if (_test_newspages_attr($n, 'role') === 'region') $region = $n;
		if (isset($n['props']['contentType']) && $n['props']['contentType'] === 'link') {
			$topics++;
			pg_assert_same(0, strpos($n['props']['href'], '{{page:search}}?query='), 'a topic searches the site');
			pg_assert_same(rawurlencode($n['props']['text']), substr($n['props']['href'], strlen('{{page:search}}?query=')), 'the search is for the topic\'s own words');
			pg_assert_true(_test_newspages_has_class($n, 'pn-pill'), 'a topic is the template\'s own pill, drawn in the theme\'s colours');
		}
	}
	pg_assert_true($topics >= 6, 'several topics');
	pg_assert_true($region !== null, 'the topics are a named region');
	pg_assert_same(lang('Trending topics'), _test_newspages_attr($region, 'aria-label'), 'the region is named');
	pg_assert_same('0', _test_newspages_attr($region, 'tabindex'), 'a keyboard can scroll the region');
	pg_assert_true(_test_newspages_has_class($region, 'pn-strip'), 'the topics scroll sideways in the template\'s strip');

	$h1 = 0;
	foreach (_test_newspages_nodes($home['tree']) as $n) {
		if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
	}
	pg_assert_same(1, $h1, 'one h1 on the front page');
}

function test_news_pages_category_columns()
{
	$home = _test_newspages_page('home');
	$band = null;
	foreach (_test_newspages_nodes($home['tree']) as $n) {
		if (isset($n['props']['_label']) && $n['props']['_label'] === lang('News (Category Columns)')) $band = $n;
	}
	pg_assert_true($band !== null, 'the sections are Category Columns');

	$widgets = _test_newspages_widgets($band);
	$heads = 0;
	foreach (array('politics', 'economy', 'tech', 'science', 'health', 'sports', 'arts') as $key) {
		pg_assert_true(in_array('home_' . $key, $widgets, true), "the $key column lists its stories");
	}
	foreach (_test_newspages_nodes($band) as $n) {
		if (!isset($n['props']['_label']) || $n['props']['_label'] !== lang('Column Header')) continue;
		$heads++;
		$hrefs = array();
		$hidden = '';
		$title = '';
		foreach (_test_newspages_nodes($n) as $m) {
			if (isset($m['props']['href'])) $hrefs[] = $m['props']['href'];
			if (_test_newspages_has_class($m, 'visually-hidden')) $hidden = $m['props']['text'];
			if ((isset($m['props']['tag']) ? $m['props']['tag'] : '') === 'h2') {
				foreach ($m['children'] as $c) $title = $c['props']['text'];
			}
		}
		pg_assert_same(2, count($hrefs), 'a column head has its title and See all');
		pg_assert_same($hrefs[0], $hrefs[1], 'both open the section\'s page');
		pg_assert_same($title, $hidden, 'See all names its section for a screen reader');
	}
	pg_assert_same(7, $heads, 'one head per section column');
	pg_assert_true(isset($band['children'][0]['children'][0]['props']['_fx']), 'the columns rise one after another');
}
