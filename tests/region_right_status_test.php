<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site health hint of the System regions a visitor who is not
 * signed in sees nothing in (includes/fn/region_right_status.php): where such
 * a region may stand, which pages count, and how the tile reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/region_right_status.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/health_gauge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _region_right_run($case)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/region_right_run.php') . ' ' . escapeshellarg($case) . ' 2>&1');
	$parts = explode('@@RESULT@@', $output);

	if ((count($parts) !== 2) || ($parts[0] !== '')) {
		throw new Exception('region_right_run.php printed: ' . substr($output, 0, 2000));
	}

	return json_decode($parts[1], true);
}

// The named pages with the pages they are named on.
function _region_right_labels($case)
{
	return array_map(function ($row) { return $row['label']; }, _region_right_run($case)['rows'] ?? array());
}

function test_region_right_status_names_the_page_and_where()
{
	$run = _region_right_run('all');

	pg_assert_same(2, $run['count'], 'the closed pages, not the public one the design names too');
	pg_assert_same('/pinegrap/edit_page.php?id=11', $run['rows'][0]['href']);
	pg_assert_same(array(
		'join, in a region on own',
		// The design's pages, by the folder above too, then through a designer
		// region in another and a component in another. Not an archived page,
		// a closed one, or one with a layout or a design of its own.
		'Staff-List, in a region on about, contact, by-region and 1 more',
	), _region_right_labels('all'));
}

function test_region_right_status_mobile_design_counts_while_it_is_drawn()
{
	pg_assert_same('join, in a region on news, about, contact and 2 more', _region_right_labels('mobile')[0]);
}

function test_region_right_status_has_no_tile_without_one()
{
	pg_assert_same(null, _region_right_run('unnamed'), 'no layout names a page');
	pg_assert_same(array('join, in a region on own'), _region_right_labels('open'), 'the page was opened to everybody');
}

function test_region_right_places()
{
	pg_assert_same(array('system' => array('staff' => true), 'cregion' => array('foot' => true), 'shared' => array(4 => true)),
		pg_region_right_places('<system></system><p>x</p><System>Staff</System><cregion>Foot</cregion><!--pg-shared-ref:4-->'));
	pg_assert_same(array('system' => array('typed' => true), 'cregion' => array(), 'shared' => array()),
		pg_region_right_places('{"type":"custom_html","props":{"html":"<system>typed<\/system>"}}'), 'a tag typed into a component');
	pg_assert_same(array('system' => array(), 'cregion' => array(), 'shared' => array()), pg_region_right_places(''));
}

// Components that place each other end.
function test_region_right_spread_ends_on_a_loop()
{
	$holders = array(
		1 => array('system' => array('a' => true), 'cregion' => array(), 'shared' => array(2 => true)),
		2 => array('system' => array(), 'cregion' => array(), 'shared' => array(1 => true)),
		3 => array('system' => array('b' => true), 'cregion' => array(), 'shared' => array()),
	);

	pg_assert_same(array(1 => array('a' => true), 2 => array('a' => true)), pg_region_right_spread($holders, 'shared', array('a' => array()), array(), 8));
}

// The hint counts the page types the loop draws for another page.
function test_region_right_types_are_those_the_page_draws()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$start = strpos($source, '($primary_system_region == TRUE)');
	preg_match_all("/\['page_type'\] == '([^']+)'\)/", substr($source, $start, strpos($source, ') {', $start) - $start), $matches);

	pg_assert_same($matches[1], pg_region_right_types());
}

function test_region_right_site_health()
{
	$named = array('name' => 'staff <b>', 'pages' => array('about'), 'href' => '/pinegrap/edit_page.php?id=3');

	pg_assert_same(PG_REGION_RIGHT_NAMED + 1, count(pg_region_right_rows(array_fill(0, PG_REGION_RIGHT_NAMED + 3, $named))), 'the rest are one row');

	$html = pg_system_status_chips(array(array(
		'key' => 'Regions of Closed Pages', 'state' => 'info', 'icon' => 'bi-eye-slash', 'title' => 'Regions of Closed Pages', 'label' => 'Closed pages',
		'message' => 'What it means', 'value' => '1 page', 'generic' => false, 'href' => '', 'detail' => pg_region_right_rows(array($named)),
	)), 2);

	pg_assert_contains('staff &lt;b&gt;', $html);
	pg_assert_contains('What it means', $html);

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
	pg_assert_contains("'Regions of Closed Pages'", $source);
	pg_assert_same(0, preg_match("/'Regions of Closed Pages'\s*=> \\\$weights/", $source), 'reported, not scored');
	pg_assert_true(isset(pg_maintenance_scan_fix_map()['check']['Regions of Closed Pages']));
}
