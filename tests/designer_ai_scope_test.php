<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the scope a request to the Page Design Studio's Assistant tab
 * carries (pg_design_ai_ask_scope()): Selection with the selected element's
 * id, Page, Whole design.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function test_designer_ai_scope_selection_keeps_the_node()
{
	$s = pg_design_ai_ask_scope('selection', ' n42 ');

	pg_assert_same(false, $s['site'], 'a selection is not the whole design');
	pg_assert_same('n42', $s['node_id'], 'the selected element goes with the request');
	pg_assert_same('', $s['error'], 'no error');
}

function test_designer_ai_scope_selection_needs_an_element()
{
	$s = pg_design_ai_ask_scope('selection', '');

	pg_assert_true($s['error'] !== '', 'a selection with nothing selected is refused');
}

function test_designer_ai_scope_page_drops_the_node()
{
	$s = pg_design_ai_ask_scope('page', '');

	pg_assert_same(false, $s['site'], 'a page is not the whole design');
	pg_assert_same('', $s['node_id'], 'the whole page');
	pg_assert_same('', $s['error'], 'no error');
}

function test_designer_ai_scope_whole_design_is_the_site()
{
	$s = pg_design_ai_ask_scope('site', 'n42');

	pg_assert_same(true, $s['site'], 'the whole design');
	pg_assert_same('', $s['node_id'], 'no element: the site request names its own place');
}

function test_designer_ai_scope_unknown_is_the_page_as_before()
{
	// An editor opened before the tab sent "page" with the selected id.
	$s = pg_design_ai_ask_scope('page', 'n7');
	pg_assert_same('n7', $s['node_id'], 'an older editor keeps its element');

	$s = pg_design_ai_ask_scope('anything', 'n7');
	pg_assert_same(false, $s['site'], 'an unknown scope is a page');
}
