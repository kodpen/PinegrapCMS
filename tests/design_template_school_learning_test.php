<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Private School design template's home learning, school
 * calendar and accessibility statement
 * (includes/design_templates/pinegrap-school/learning.php, events.php and
 * standard.php): the classroom and the lessons sit in the learning folder
 * with the course blocks each page needs, each block a hidden section
 * without a display utility holding the marks pg_course.js fills; the
 * calendar places the calendar widgets; the new pages move on view; the
 * footer and the account menu link them; every literal has its Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/design_template_school_test.php');

// The parts as the template file reads them, in its order. Read once.
function _test_shl_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-school';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$pages = array();
	$widgets = array();
	$parts = array();
	foreach (array('pages_public', 'events', 'admissions', 'standard', 'learning', 'account') as $name) {
		$parts[$name] = include $dir . '/' . $name . '.php';
		foreach ($parts[$name]['pages'] as $p) $pages[$p['key']] = $p;
		$widgets += $parts[$name]['widgets'];
	}
	$out = array('parts' => $parts, 'pages' => $pages, 'widgets' => $widgets, 'footer' => $footer());
	return $out;
}

function _test_shl_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	foreach ((array)($node['children'] ?? array()) as $c) _test_shl_nodes($c, $out);
}

// The value of an attribute of a node's _attrs, or null.
function _test_shl_attr($node, $name)
{
	foreach ((array)($node['props']['_attrs'] ?? array()) as $a) if ($a['name'] === $name) return $a['value'];
	return null;
}

// The course blocks of a page: kind => node.
function _test_shl_blocks($page)
{
	$nodes = array();
	_test_shl_nodes($page['tree'], $nodes);
	$out = array();
	foreach ($nodes as $n) {
		$kind = _test_shl_attr($n, 'data-pg-course');
		if ($kind !== null) $out[$kind] = $n;
	}
	return $out;
}

function test_school_learning_pages_and_folder()
{
	$d = _test_shl_load();
	$keys = array();
	foreach ($d['parts']['learning']['pages'] as $p) $keys[] = $p['key'];
	pg_assert_same(array('learning', 'learning_choose', 'learning_aloud', 'learning_talk', 'my_learning'), $keys);
	pg_assert_same(array(), $d['parts']['learning']['widgets'], 'the part places no widget');
	foreach ($d['parts']['learning']['pages'] as $p) {
		$folder = $p['key'] === 'my_learning' ? 'registration' : 'learning';
		pg_assert_same($folder, $p['folder'], $p['key'] . ': its folder');
		pg_assert_same(false, $p['sitemap'], $p['key'] . ': no sitemap');
		pg_assert_same(false, $p['search'], $p['key'] . ': no search');
	}
}

// Each page carries the blocks it needs, each a hidden section without a
// display utility, with the marks the script fills.
function test_school_learning_course_blocks()
{
	$d = _test_shl_load();
	$wanted = array(
		'learning'        => array('progress', 'lessons'),
		'learning_choose' => array('done'),
		'learning_aloud'  => array('done'),
		'learning_talk'   => array('done'),
		'my_learning'     => array('mine'),
	);
	foreach ($wanted as $key => $kinds) {
		$blocks = _test_shl_blocks($d['pages'][$key]);
		pg_assert_same($kinds, array_keys($blocks), "$key: its blocks");
		foreach ($blocks as $kind => $n) {
			pg_assert_same('section', $n['props']['tag'], "$key $kind: a section");
			pg_assert_same('', _test_shl_attr($n, 'hidden'), "$key $kind: hidden until filled");
			pg_assert_false((bool)preg_match('/(^|\s)d-/', (string)$n['props']['cssClass']), "$key $kind: no display utility");
		}
	}
	$json = json_encode($d['pages']['learning']['tree']);
	foreach (array('data-pg-course-bar', 'data-pg-course-fill', 'data-pg-course-count', 'data-pg-course-list', 'data-pg-course-item', 'data-pg-course-next') as $mark) {
		pg_assert_contains('"' . $mark . '"', $json, "classroom: $mark");
	}
	pg_assert_contains('"data-pg-course-press"', json_encode($d['pages']['learning_choose']['tree']), 'lesson: the press');
	pg_assert_contains('"data-pg-course-empty"', json_encode($d['pages']['my_learning']['tree']), 'My Learning: the empty line');
	// The row the script copies carries no display utility either.
	$nodes = array();
	_test_shl_nodes($d['pages']['my_learning']['tree'], $nodes);
	foreach ($nodes as $n) {
		if (_test_shl_attr($n, 'data-pg-course-item') !== null) pg_assert_false((bool)preg_match('/(^|\s)d-/', (string)$n['props']['cssClass']), 'the copied row has no display utility');
	}
	// No other page of the template carries a block.
	foreach ($d['pages'] as $key => $p) {
		if (isset($wanted[$key])) continue;
		pg_assert_same(array(), _test_shl_blocks($p), "$key: no course block");
	}
}

function test_school_calendar_pages_and_widgets()
{
	$d = _test_shl_load();
	$w = $d['widgets'];
	pg_assert_same('calendar_view', $w['school_calendar']['config']['regionType']);
	pg_assert_same('monthly', $w['school_calendar']['config']['default_view']);
	pg_assert_same('{{tab:calendar_date}}', $w['school_calendar']['config']['event_page_id'], 'a date opens its page');
	pg_assert_same('calendar_event_view', $w['calendar_event']['config']['regionType']);
	pg_assert_contains('"templateWidget":"school_calendar"', json_encode($d['pages']['calendar']['tree']));
	pg_assert_contains('"templateWidget":"calendar_event"', json_encode($d['pages']['calendar_date']['tree']));
	pg_assert_contains('{{page:calendar}}', json_encode($d['pages']['events']['tree']), 'the events page links the calendar');
}

// The new pages move on view; the footer and the account menu link them.
function test_school_new_pages_move_and_are_linked()
{
	$d = _test_shl_load();
	foreach (array('calendar', 'calendar_date', 'accessibility', 'learning', 'learning_choose', 'my_learning') as $key) {
		pg_assert_contains('"_fx":{', json_encode($d['pages'][$key]['tree']), "$key: motion");
	}
	$footer = json_encode($d['footer']);
	foreach (array('calendar', 'accessibility', 'my_learning') as $key) pg_assert_contains('{{page:' . $key . '}}', $footer, "the footer links $key");
	$account = json_encode($d['parts']['account']['widgets']);
	foreach (array('calendar', 'my_learning') as $key) pg_assert_contains('{{page:' . $key . '}}', $account, "the account menu links $key");
	pg_assert_same('public', $d['pages']['accessibility']['folder']);
	pg_assert_contains('{{page:contact}}', json_encode($d['pages']['accessibility']['tree']), 'the statement says where to ask');
}

function test_school_learning_turkish_words()
{
	$map = pg_test_language_map('tr');
	foreach (array('learning.php', 'standard.php', 'parts.php', 'account.php') as $file) {
		$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-school/' . $file);
		preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
		foreach (array_unique($m[1]) as $raw) {
			$key = stripslashes($raw);
			pg_assert_true(isset($map[$key]) && $map[$key] !== '', "$file: Turkish for '$key'");
		}
	}
}
