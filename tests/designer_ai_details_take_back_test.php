<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page details an applied Assistant proposal keeps for Take
 * back (includes/designer_ai.php): a title or an address a person wrote
 * after Apply is never written over.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function _designer_ai_take_back_page($changes = array())
{
	return array_merge(array('page_id' => '12', 'page_name' => 'team', 'page_title' => 'Our team', 'page_sitemap' => '1', 'page_noindex' => '0'), $changes);
}

function _designer_ai_take_back_row($details, $after)
{
	$steps = pg_design_ai_details_kept($details, _designer_ai_take_back_page(), $after);

	return array('ops' => '[]', 'steps' => json_encode($steps));
}

function test_designer_ai_take_back_keeps_newer_details()
{
	$applied = _designer_ai_take_back_page(array('page_title' => 'Our people'));
	$row = _designer_ai_take_back_row(array('page_title' => 'Our people'), $applied);

	pg_assert_false(pg_design_ai_details_moved($row, $applied), 'as it was applied');
	pg_assert_true(pg_design_ai_details_moved($row, _designer_ai_take_back_page(array('page_title' => 'Meet us'))), 'a title written since');
	pg_assert_false(pg_design_ai_details_moved($row, array('page_name' => 'people') + $applied), 'a field the proposal did not write');
}

function test_designer_ai_take_back_asks_an_older_row_by_its_operations()
{
	$row = array(
		'ops'   => json_encode(array(array('op' => 'page_details', 'title' => 'Our people', 'noindex' => true, 'sitemap' => true))),
		'steps' => json_encode(array('details_before' => array('page_title' => 'Our team', 'page_noindex' => '0', 'page_sitemap' => '0'))),
	);
	$applied = _designer_ai_take_back_page(array('page_title' => 'Our people', 'page_noindex' => '1', 'page_sitemap' => '0'));

	pg_assert_false(pg_design_ai_details_moved($row, $applied));
	pg_assert_true(pg_design_ai_details_moved($row, array('page_title' => 'Meet us') + $applied));
	pg_assert_false(pg_design_ai_details_moved(array('ops' => '[]', 'steps' => ''), $applied), 'no details written');
}

function test_designer_ai_take_back_and_its_button_ask_the_same()
{
	foreach (array('pg_design_ai_revert', 'pg_design_ai_revertible') as $function) {
		pg_assert_contains('pg_design_ai_as_applied(', pg_test_function_source($function));
	}
}

function test_designer_ai_take_back_keeps_what_the_save_changed_beside_them()
{
	$applied = _designer_ai_take_back_page(array('page_noindex' => '1', 'page_sitemap' => '0', 'page_timestamp' => '9'));
	$kept = pg_design_ai_details_kept(array('page_noindex' => 1), _designer_ai_take_back_page(), $applied);

	pg_assert_same(array('page_sitemap' => '1', 'page_noindex' => '0'), $kept['details_before'], 'a page kept off search engines leaves the sitemap with it');
	pg_assert_same(array('page_sitemap' => '0', 'page_noindex' => '1'), $kept['details_after']);
}
