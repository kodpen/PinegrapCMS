<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page that stands for a design on its card and in the editor
 * (includes/fn/design_front_page.php), and for the classic styles the move
 * screen counts as moved (pg_ltd_moved_styles()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_front_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer.php');

function _dfp_page($type, $extra = array())
{
	return $extra + array('type' => $type, 'home' => false, 'draft' => false, 'folder' => 1);
}

function test_design_front_page_order()
{
	$access = function ($folder) { return ($folder === 1) ? 'public' : 'membership'; };
	$pages = array(
		_dfp_page('form item view'),
		_dfp_page('standard', array('folder' => 2)),
		_dfp_page('standard', array('draft' => true)),
		_dfp_page('calendar view'),
		_dfp_page('standard'),
		_dfp_page('standard', array('home' => true, 'folder' => 2)),
	);
	pg_assert_same(5, pg_design_front_page_key($pages, $access), 'the home page');
	unset($pages[5]);
	pg_assert_same(4, pg_design_front_page_key($pages, $access), 'a standard page every visitor may open');
	unset($pages[4]);
	pg_assert_same(3, pg_design_front_page_key($pages, $access), 'another page that shows itself');
	unset($pages[3]);
	pg_assert_same(0, pg_design_front_page_key($pages, $access), 'else the first');
	pg_assert_same(null, pg_design_front_page_key(array(), $access));
}

// Neither reads the folders for a design with a home page.
function test_design_front_page_reads_no_folder_for_a_home_page()
{
	$asked = 0;
	pg_design_front_page_key(array(_dfp_page('standard'), _dfp_page('standard', array('home' => true))), function () use (&$asked) { $asked++; return 'public'; });
	pg_assert_same(0, $asked);
	pg_assert_contains('pg_designer_open_page(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_system_style.php'), 'the editor opens on it');
	pg_assert_contains('pg_design_front_page_key(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_access.php'), 'which asks the same function');
}

function test_moved_styles()
{
	$style = function ($id, $own = array()) { return array('id' => $id, 'own' => $own, 'folder' => array()); };
	$report = array($style(1), $style(2, array('p')), $style(3), $style(4), $style(5));
	$designs = array(array('id' => 90, 'pages' => array(array('origin' => 1), array('origin' => 2))), array('id' => 91, 'pages' => array()));
	$runs = array(array('sets' => array(array('design' => 90, 'styles' => array(1, 2, 3)), array('design' => 91, 'styles' => array(4)))));
	pg_assert_same(array(1 => true, 3 => true), pg_ltd_moved_styles($report, $designs, $runs), 'not one with pages, one sent back or one never moved');
	pg_assert_same(array(), pg_ltd_moved_styles($report, array(), $runs));
}
