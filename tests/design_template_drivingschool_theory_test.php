<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Driving School design template's theory lessons
 * (includes/design_templates/pinegrap-drivingschool/theory.php) and the map
 * of its contact page: a lesson per theory topic in the theory folder, the
 * course blocks of each page as pg_course.js reads them (hidden, no display
 * utility), the way between the lessons, the links that lead there, and the
 * Map of places block over the School Places list with its staff form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/design_template_drivingschool_assembly_test.php');

// The template's page with the key.
function _test_dst_page($key)
{
	foreach (_test_ds_asm_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// The value of an attribute of a node's _attrs, or null.
function _test_dst_attr($node, $name)
{
	foreach ((array)($node['props']['_attrs'] ?? array()) as $a) if ($a['name'] === $name) return $a['value'];
	return null;
}

// The lessons' page keys, in the order of the theory topics.
function _test_dst_lessons()
{
	return array('theory_signs', 'theory_rules', 'theory_hazards', 'theory_first_aid', 'theory_vehicle', 'theory_eco');
}

function test_drivingschool_theory_lesson_per_topic()
{
	include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-drivingschool/parts.php';
	pg_assert_same(count($theory_topics), count(_test_dst_lessons()), 'a lesson a topic');
	foreach (_test_dst_lessons() as $n => $key) {
		$p = _test_dst_page($key);
		pg_assert_same($theory_topics[$n]['title'], $p['title'], "$key: named as its topic");
	}
	foreach (array_merge(array('theory_course', 'my_theory'), _test_dst_lessons()) as $key) {
		$p = _test_dst_page($key);
		pg_assert_same($key === 'my_theory' ? 'registration' : 'theory', $p['folder'], "$key: its folder");
		pg_assert_same(array(false, false), array($p['search'], $p['sitemap']), "$key: kept out of search");
	}
	pg_assert_same('private', _test_ds_asm_tpl()['folders']['theory']['access'], 'the lessons open only to a learner given the folder');
}

function test_drivingschool_theory_course_blocks()
{
	$wanted = array('theory_course' => array('progress', 'lessons'), 'my_theory' => array('mine'), 'theory' => array());
	foreach (_test_dst_lessons() as $key) $wanted[$key] = array('done');
	foreach ($wanted as $key => $kinds) {
		$nodes = array();
		_test_ds_asm_tpl_nodes(_test_dst_page($key)['tree'], $nodes);
		$found = array();
		foreach ($nodes as $n) {
			$no_display = !preg_match('/(^|\s)d-/', (string)($n['props']['cssClass'] ?? ''));
			if (_test_dst_attr($n, 'data-pg-course-item') !== null) pg_assert_true($no_display, "$key: the copied row has no display utility");
			$kind = _test_dst_attr($n, 'data-pg-course');
			if ($kind === null) continue;
			$found[] = $kind;
			pg_assert_same('section', $n['props']['tag'], "$key $kind: a section");
			pg_assert_same('', _test_dst_attr($n, 'hidden'), "$key $kind: hidden until filled");
			pg_assert_true($no_display, "$key $kind: no display utility");
		}
		pg_assert_same($kinds, $found, "$key: its blocks");
	}
	$json = json_encode(_test_dst_page('theory_course')['tree']);
	foreach (array('bar', 'fill', 'count', 'list', 'item', 'link', 'state', 'next') as $mark) pg_assert_contains('"data-pg-course-' . $mark . '"', $json, "classroom: $mark");
	$json = json_encode(_test_dst_page('theory_signs')['tree']);
	foreach (array('press', 'status') as $mark) pg_assert_contains('"data-pg-course-' . $mark . '"', $json, "lesson: $mark");
	pg_assert_contains('"data-pg-course-empty"', json_encode(_test_dst_page('my_theory')['tree']), 'My Theory Lessons: the empty line');
}

function test_drivingschool_theory_links()
{
	$classroom = json_encode(_test_dst_page('theory_course')['tree']);
	$lessons = _test_dst_lessons();
	foreach ($lessons as $n => $key) {
		$tree = json_encode(_test_dst_page($key)['tree']);
		pg_assert_contains('{{page:' . $key . '}}', $classroom, "the classroom opens $key");
		pg_assert_contains('{{page:theory_course}}', $tree, "$key leads back");
		pg_assert_contains('{{page:' . ($lessons[$n + 1] ?? 'lesson_request') . '}}', $tree, "$key leads on");
	}
	$tpl = _test_ds_asm_tpl();
	pg_assert_contains('{{page:my_theory}}', json_encode($tpl['shared']['footer']['tree']), 'the footer');
	pg_assert_contains('{{page:my_theory}}', json_encode(_test_dst_page('theory')['tree']), 'the theory page');
	pg_assert_contains('{{page:my_theory}}', json_encode($tpl['widgets']['my_account']['tree'] ?? $tpl['widgets']), 'the account menu');
}

function test_drivingschool_contact_map()
{
	$tpl = _test_ds_asm_tpl();
	$page = json_encode(_test_dst_page('contact')['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_contains('"' . $a . '"', $page, "the block's $a");
	}
	pg_assert_contains('.pg-map-list', $tpl['assets']['css'], 'the block\'s rules ship');
	pg_assert_contains('"templateWidget":"school_places"', $page, 'the places list');
	$w = $tpl['widgets']['school_places']['config'];
	pg_assert_same(array('form_list_view', '{{tab:place_entry}}'), array($w['regionType'], $w['custom_form_page_id']));
	$entry = _test_dst_page('place_entry');
	pg_assert_same(array('private', 1), array($entry['folder'], $entry['form']['collection']), 'a collection only the staff write');
	$form = json_encode($tpl['widgets']['place_form']['tree']);
	foreach ($entry['form']['sample_records'] as $r) {
		pg_assert_true(is_numeric($r['latitude']) && is_numeric($r['longitude']), $r['name'] . ': has its coordinates');
		foreach (array_keys($r) as $field) pg_assert_contains('"value":"' . $field . '"', $form, "the form asks for $field");
	}
}
