<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the record pages of the requests of the Campsite, City Hall,
 * Library and Marina design templates: a detail the sender or the office
 * left empty takes its label with it, and the file rows, whose value is a
 * link, are judged by the file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/design_template_campsite_stays_test.php');
require_once(__DIR__ . '/design_template_cityhall_requests_test.php');
require_once(__DIR__ . '/design_template_library_membership_test.php');
require_once(__DIR__ . '/design_template_library_rooms_test.php');
require_once(__DIR__ . '/design_template_library_events_test.php');
require_once(__DIR__ . '/design_template_marina_requests_test.php');
require_once(__DIR__ . '/design_template_marina_events_test.php');

// A tree as the record page prints it: each bound text and address takes
// its value from $record, a field it does not name is empty.
function _test_rql_html($node, $record)
{
	$p = $node['props'];
	$tag = $p['tag'] ?? 'div';
	$bound = $p['_bindings'] ?? array();
	$inner = isset($bound['text']) ? ($record[$bound['text']] ?? '') : ($p['text'] ?? '');
	foreach ($node['children'] ?? array() as $child) $inner .= _test_rql_html($child, $record);
	$href = isset($bound['href']) ? ' href="' . h($record[$bound['href']] ?? '') . '"' : '';
	return '<' . $tag . ' class="' . h($p['cssClass'] ?? '') . '"' . $href . '>' . $inner . '</' . $tag . '>';
}

// The details list (dl) of a record widget's tree.
function _test_rql_details($node)
{
	if (($node['props']['tag'] ?? '') === 'dl') return $node;
	foreach ($node['children'] ?? array() as $child) {
		$found = _test_rql_details($child);
		if ($found !== null) return $found;
	}
	return null;
}

// Every field a tree prints.
function _test_rql_fields($node, &$out)
{
	foreach (array('text', 'href') as $k) if (isset($node['props']['_bindings'][$k])) $out[$node['props']['_bindings'][$k]] = true;
	foreach ($node['children'] ?? array() as $child) _test_rql_fields($child, $out);
}

function test_request_details_leave_no_bare_label()
{
	$cases = array(
		array(_test_cps_load(), 'request_detail', ''), array(_test_cps_load(), 'enquiry_detail', 'documents'),
		array(_test_cyr_load(), 'request_detail', 'photo'), array(_test_cyr_load(), 'meeting_detail', ''),
		array(_test_lbm_load(), 'membership_detail', 'proof_of_address'), array(_test_lbm_load(), 'reservation_detail', ''),
		array(_test_lbr_load(), 'room_booking_detail', ''), array(_test_lbe_load(), 'booking_detail', ''),
		array(_test_mnr_load(), 'request_detail', ''), array(_test_mnr_load(), 'enquiry_detail', ''),
		array(_test_mne_load(), 'entry_detail', ''),
	);
	// Several fields in one line, whose words stay beside them.
	$together = array('first_name', 'last_name', 'arrival_date', 'departure_date', 'start_date', 'end_date');
	foreach ($cases as $n => $case) {
		list($d, $widget, $file) = $case;
		$name = "$n $widget";
		$list = isset($d['widgets'][$widget]) ? _test_rql_details($d['widgets'][$widget]['tree']) : null;
		pg_assert_true($list !== null, "$name: a details list");
		if ($list === null) continue;
		$fields = array();
		_test_rql_fields($list, $fields);
		$full = array_fill_keys(array_keys($fields), 'Value');
		$all = substr_count(pg_sw_hide_empty_fields(_test_rql_html($list, $full)), '<dt ');
		pg_assert_same(substr_count(_test_rql_html($list, $full), '<dt '), $all, "$name: a filled record shows every detail");
		if ($file !== '') pg_assert_true(isset($fields[$file]), "$name: shows the file");
		foreach (array_diff(array_keys($fields), $together) as $field) {
			// A file's address and its name are empty together.
			$base = preg_replace('/__file_name$/', '', $field);
			$html = pg_sw_hide_empty_fields(_test_rql_html($list, array($base => '', $base . '__file_name' => '') + $full));
			pg_assert_same(array($all - 1, $all - 1), array(substr_count($html, '<dt '), substr_count($html, '<dd ')), "$name: no label for an empty $field");
		}
	}
}
