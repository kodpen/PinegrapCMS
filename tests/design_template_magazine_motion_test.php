<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Long-Read Magazine design template (includes/
 * design_templates/pinegrap-magazine.php) since 1.4.0: the sections'
 * ribbon on the home page (the Marquee: Big Words block's pg-marquee
 * structure), a section page's chips (the News: Trending Topics block's
 * structure), the story's writer card (the News: Author Box block's card)
 * and the motion on the home, section, issues and contributors pages.
 * The rest of the template is tested in design_template_magazine_test.php
 * and design_template_magazine_refresh_test.php.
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

function _test_magm_tpl()
{
	return _tpl_threads_tpl('pinegrap-magazine');
}

// A node's attribute from its _attrs, null when it has none.
function _test_magm_attr($node, $name)
{
	foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
		if (isset($a['name']) && $a['name'] === $name) {
			return (string) $a['value'];
		}
	}
	return null;
}

function _test_magm_classes($node)
{
	$class = isset($node['props']['cssClass']) ? (string) $node['props']['cssClass'] : '';
	return $class === '' ? array() : preg_split('/\s+/', trim($class));
}

// The first node of a tree whose classes hold $class, null without one.
function _test_magm_find($tree, $class)
{
	foreach (_tpl_threads_nodes($tree) as $n) {
		if (in_array($class, _test_magm_classes($n), true)) {
			return $n;
		}
	}
	return null;
}

// The pages' section keys, in the masthead's order.
function _test_magm_section_keys()
{
	return array('culture', 'ideas', 'travel', 'food', 'design_home', 'wellbeing');
}

// The version records the edition with the ribbon, chips and motion.
function test_magazine_motion_version()
{
	pg_assert_true(version_compare(_test_magm_tpl()['version'], '1.4.0', '>='), 'version');
}

// The ribbon: a marquee band under the cover with a named, focusable
// viewport, two groups of the same section links (the second hidden and
// out of the tab order), the pause control and the block's rules in the
// User Styles.
function test_magazine_ribbon_is_a_marquee_of_the_sections()
{
	$tpl = _test_magm_tpl();
	$home = _tpl_threads_page($tpl, 'home');
	$band = _test_magm_find($home['tree'], 'pg-marquee');
	pg_assert_true($band !== null, 'the home page has a marquee band');
	pg_assert_same('section', $band['props']['tag'], 'the band is a section');
	pg_assert_same('The sections', _test_magm_attr($band, 'aria-label'), 'the band is named');

	$viewport = _test_magm_find($band, 'pg-marquee-viewport');
	pg_assert_same('region', _test_magm_attr($viewport, 'role'), 'viewport role');
	pg_assert_same('0', _test_magm_attr($viewport, 'tabindex'), 'viewport scrolls with the keyboard');
	pg_assert_true(_test_magm_attr($viewport, 'aria-label') !== null, 'viewport is named');

	$track = _test_magm_find($band, 'pg-marquee-track');
	pg_assert_same(2, count($track['children']), 'two groups');
	foreach ($track['children'] as $i => $group) {
		$classes = _test_magm_classes($group);
		pg_assert_true(in_array('pg-marquee-group', $classes, true), 'group ' . $i);
		pg_assert_false(in_array('d-flex', $classes, true), 'the rule lays out the group, not d-flex');
		$hrefs = array();
		foreach (_tpl_threads_nodes($group) as $n) {
			if (isset($n['props']['contentType']) && $n['props']['contentType'] === 'link') {
				$hrefs[] = $n['props']['href'];
				pg_assert_same($i === 1 ? '-1' : null, _test_magm_attr($n, 'tabindex'), 'copy links leave the tab order: ' . $i);
			}
		}
		$want = array();
		foreach (_test_magm_section_keys() as $key) {
			$want[] = '{{page:' . $key . '}}';
		}
		pg_assert_same($want, $hrefs, 'a link to each section: ' . $i);
	}
	pg_assert_false(in_array('pg-marquee-copy', _test_magm_classes($track['children'][0]), true), 'the first group is read');
	pg_assert_true(in_array('pg-marquee-copy', _test_magm_classes($track['children'][1]), true), 'the second group is the copy');
	pg_assert_same('true', _test_magm_attr($track['children'][1], 'aria-hidden'), 'the copy is hidden from screen readers');

	$toggle = _test_magm_find($band, 'pg-marquee-toggle');
	$pause = _test_magm_find($toggle, 'pg-marquee-pause');
	pg_assert_same('checkbox', _test_magm_attr($pause, 'type'), 'pause checkbox');
	$label = null;
	foreach (_tpl_threads_nodes($toggle) as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'label') $label = $n;
	}
	pg_assert_same($pause['props']['id'], _test_magm_attr($label, 'for'), 'the button names the checkbox');
	pg_assert_true(_test_magm_find($label, 'visually-hidden') !== null, 'the button has words for screen readers');

	// The ribbon sits right under the cover's band.
	$main = null;
	foreach (_tpl_threads_nodes($home['tree']) as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'main') $main = $n;
	}
	pg_assert_same('pg-marquee', _test_magm_classes($main['children'][2])[0], 'the ribbon follows the cover');

	$css = json_decode($tpl['assets']['css'], true);
	$styles = '';
	foreach ($css as $entry) {
		if (isset($entry['meta']) && $entry['meta'] === 'user-styles') $styles .= $entry['content'];
	}
	pg_assert_contains('.pg-marquee-track', $styles, 'the block rules ship');
	pg_assert_contains('.pm-ribbon .pg-marquee-group{min-width:100vw;justify-content:space-around}', $styles, 'a group is wider than the screen');
	pg_assert_contains('.pm-ribbon .pg-marquee-viewport:focus-visible,.pm-chips:focus-visible{outline:', $styles, 'the strips show their focus');
}

// A section page's other sections: a nav of filled chips in a named,
// focusable strip, one per section, the page's own marked current.
function test_magazine_section_chips()
{
	$tpl = _test_magm_tpl();
	foreach (_test_magm_section_keys() as $key) {
		$page = _tpl_threads_page($tpl, $key);
		$strip = _test_magm_find($page['tree'], 'pm-chips');
		pg_assert_true($strip !== null, 'chips on ' . $key);
		pg_assert_same('region', _test_magm_attr($strip, 'role'), 'strip role: ' . $key);
		pg_assert_same('0', _test_magm_attr($strip, 'tabindex'), 'strip tabindex: ' . $key);
		pg_assert_same(count(_test_magm_section_keys()), count($strip['children']), 'one chip per section: ' . $key);
		$current = array();
		foreach ($strip['children'] as $chip) {
			$classes = _test_magm_classes($chip);
			foreach ($classes as $c) {
				pg_assert_same(0, strpos($c, 'btn-outline-') === 0 ? 1 : 0, 'no outlined text button: ' . $c);
			}
			if (_test_magm_attr($chip, 'aria-current') !== null) {
				$current[] = $chip['props']['href'];
				pg_assert_true(in_array('btn-primary', $classes, true), 'the current chip stands out');
			}
		}
		pg_assert_same(array('{{page:' . $key . '}}'), $current, 'the page\'s own section is current: ' . $key);
	}
}

// The story's writer card: the Author Box card with the byline's link and a
// button to the writer's own stories (?author= from the byline).
function test_magazine_story_writer_card()
{
	$tpl = _test_magm_tpl();
	$card = null;
	foreach (_tpl_threads_nodes($tpl['widgets']['blog_post']['tree']) as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'aside' && in_array('card', _test_magm_classes($n), true)) $card = $n;
	}
	pg_assert_true($card !== null, 'the story has a writer card');
	pg_assert_same('About the writer', _test_magm_attr($card, 'aria-label'), 'the card is named');
	pg_assert_same('fade', $card['props']['_fx']['effect'], 'the card fades in');
	$button = _test_magm_find($card, 'btn');
	pg_assert_same('__page_link', $button['props']['_bindings']['href'], 'the button opens a page');
	pg_assert_same(array(array('name' => 'author', 'token' => 'byline')), $button['props']['_bindParams']['href']['params'], 'with the byline as ?author=');
	pg_assert_same('{{tab:author}}', $button['props']['_bindParams']['href']['page_id'], 'on the contributors page');
}

// Motion only from the interactions on nodes, never on a widget's own
// node, and the cover's list fades in on load.
function test_magazine_motion_on_nodes()
{
	$tpl = _test_magm_tpl();
	$counts = array();
	foreach (array('home', 'culture', 'issues', 'author') as $key) {
		$page = _tpl_threads_page($tpl, $key);
		$counts[$key] = 0;
		foreach (_tpl_threads_nodes($page['tree']) as $n) {
			if (!isset($n['props']['_fx'])) continue;
			$counts[$key]++;
			pg_assert_true($n['type'] !== 'shared_ref', 'no motion on a widget node: ' . $key);
			pg_assert_true(in_array($n['props']['_fx']['effect'], array('fade', 'slide-up'), true), 'a quiet effect: ' . $key);
			if (isset($n['children'][0]['props']['templateWidget']) && $n['children'][0]['props']['templateWidget'] === 'home_cover') {
				pg_assert_same('load', $n['props']['_fx']['trigger'], 'the cover fades in on load');
			}
		}
	}
	pg_assert_true($counts['home'] >= 5, 'the home page moves');
	foreach (array('culture', 'issues', 'author') as $key) {
		pg_assert_true($counts[$key] >= 1, 'motion on ' . $key);
	}
}
