<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the facts of a record page in the Events and Library design
 * templates: a field the record leaves empty takes its label with it.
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
require_once(__DIR__ . '/design_template_request_labels_test.php');

function test_design_template_facts_leave_no_bare_label()
{
	$cases = array(
		array('pinegrap-events', 'event_detail', lang('Details'), array('event_time', 'location', 'price')),
		array('pinegrap-library', 'item_detail', lang('Title Facts'), array('format', 'audience', 'genre', 'shelf', 'branch')),
		array('pinegrap-library', 'item_detail', lang('Reserve Card'), array('availability')),
	);
	foreach ($cases as $case) {
		list($id, $widget, $list_name, $fields) = $case;
		$tpl = _tpl_threads_tpl($id);
		$list = null;
		foreach (_tpl_threads_nodes($tpl['widgets'][$widget]['tree']) as $node) {
			if (($node['props']['_label'] ?? '') === $list_name) $list = $node;
		}
		pg_assert_true($list !== null, "$id: the facts of $widget");
		if ($list === null) continue;
		$bound = array();
		_test_rql_fields($list, $bound);
		$full = array_fill_keys(array_keys($bound), 'Value');
		$draw = function ($record) use ($list) {
			return trim(strip_tags(str_replace('<', ' <', pg_sw_hide_empty_fields(_test_rql_html($list, $record)))));
		};
		$words = function ($text) {
			return preg_split('/\s{2,}/', $text);
		};
		$all = $words($draw($full));
		foreach ($fields as $field) {
			pg_assert_true(isset($bound[$field]), "$id: shows $field");
			pg_assert_same(count($all) - 2, count($words($draw(array($field => '') + $full))), "$id: no label for an empty $field");
		}
	}
}
