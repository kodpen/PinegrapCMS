<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the map of places the Veterinary Clinic, Film Studio and Craft
 * Brewery design templates carry (includes/design_templates/): the marks
 * pg_map.js reads, the list under the map and the staff form behind it, the
 * sample places, the map's styles and the Maps feature.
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

function test_practice_studio_and_taproom_pages_carry_a_map_of_places()
{
	foreach (array(
		'pinegrap-veterinary' => array('location', 'practice_places'),
		'pinegrap-filmstudio' => array('studio', 'studio_places'),
		'pinegrap-brewery'    => array('taproom', 'taproom_places'),
	) as $name => list($page, $widget)) {
		$tpl = _tpl_threads_tpl($name);
		pg_assert_true(in_array('maps', pg_design_template_features($tpl), true), "$name: Publish switches the map on");
		$tree = json_encode(_tpl_threads_page($tpl, $page)['tree']);
		foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $mark) {
			pg_assert_contains('"' . $mark . '"', $tree, "$name: the map carries $mark");
		}
		pg_assert_contains('"templateWidget":"' . $widget . '"', $tree, "$name: the places list under the map");
		$list = $tpl['widgets'][$widget]['config'];
		pg_assert_same(array('form_list_view', '{{tab:place_entry}}'), array($list['regionType'], $list['custom_form_page_id']), "$name: the list reads the places");

		$entry = _tpl_threads_page($tpl, 'place_entry');
		pg_assert_same('private', $entry['folder'], "$name: only the staff add a place");
		$records = $entry['form']['sample_records'];
		pg_assert_same(2, count($records), "$name: two sample places");
		$form = json_encode($tpl['widgets']['place_form']['tree']);
		foreach ($records as $r) {
			pg_assert_true(is_numeric($r['latitude']) && is_numeric($r['longitude']), "$name: {$r['name']} is on the map");
			foreach (array_keys($r) as $field) pg_assert_contains('"' . $field . '"', $form, "$name: the form asks $field");
		}
		pg_assert_contains('.pg-map-', (string)$tpl['assets']['css'], "$name: the map's styles");
	}
}
