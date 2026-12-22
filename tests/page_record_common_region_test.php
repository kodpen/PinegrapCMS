<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page's record read by a converted common region and a
 * designed pop-up (get_page_content.php, includes/fn/designer.php): both are
 * drawn after the page conditions, so the record slot the page's widget
 * published stays open until they are drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// A paragraph shown when the record token $token is not empty.
function _prcr_node($text, $token, $op = 'not_empty')
{
	return array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => $text,
		'_bindings' => array('show_if' => $token),
		'_bindParams' => array('show_if' => array('op' => $op, 'value' => ''))), 'children' => array());
}

function test_page_record_kept_for_a_component_drawn_in_the_pass()
{
	$html = _render_tree_node(array('type' => 'root', 'props' => array(), 'children' => array(
		_prcr_node('Found', '__record_found'),
		_prcr_node('Not found', '__record_found', 'empty'),
		_prcr_node('Free shipping', '__record__is_free_shipping'),
	)), 0, 0);

	$prev = pg_page_record_begin();
	try {
		pg_page_record_publish('product', array('__is_free_shipping' => '1'));
		$drawn = pg_common_region_component_finish($html, false);
		pg_assert_contains('Found', $drawn, 'a component drawn while the slot is open reads the record');
		pg_assert_contains('Free shipping', $drawn);
		pg_assert_false(strpos($drawn, 'Not found') !== false);
	} finally {
		pg_page_record_end($prev);
	}
}

function test_page_record_slot_closes_after_regions_and_popups()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$begin = strpos($src, '$pg_pr_prev = pg_page_record_begin();');
	pg_assert_true($begin !== false, 'the pass opens the record slot');
	pg_assert_same(1, substr_count($src, 'pg_page_record_end($pg_pr_prev);'), 'the slot is given back once');
	$end = strpos($src, 'pg_page_record_end($pg_pr_prev);');
	$last_component = strrpos($src, 'pg_common_region_component_html(');
	pg_assert_true($last_component !== false && $end > $last_component, 'the slot stays open until the last region or pop-up is drawn');
	$return = strrpos($src, "\n    return \$content;\n}");
	pg_assert_true($return !== false && $end < $return, 'and is given back before the pass returns');
	pg_assert_same(false, strpos(substr($src, $begin, $return - $begin), "\n    return "), 'no other return leaves the slot open');
}
