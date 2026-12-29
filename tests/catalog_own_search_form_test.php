<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Catalog widget's "Search box width" and "Search label" in the
 * Visual Page Editor (assets/js/style_designer.src.js): a design that draws its
 * own search form replaces the ready-made box on the server, so the two rows
 * are left out there (_swOwnSearchForm()). Run under Node; skipped without it.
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

function test_catalog_own_search_form_is_found_as_the_server_finds_it()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function _swOwnSearchForm(');
	$to = ($from === false) ? false : strpos($source, "\n    }\n", $from);
	pg_assert_true($to !== false, 'the editor looks for the design\'s own search form');
	if ($to === false || !function_exists('exec')) return;

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return;

	$tree = function ($bindings) {
		return array('type' => 'root', 'children' => array(array('type' => 'semantic', 'children' => array(array('type' => 'semantic', 'props' => array('_bindings' => $bindings))))));
	};
	$cases = array(
		$tree(array('action' => 'search_form')), $tree(array('action' => 'submit_search')), $tree(array('value' => 'search_query')),
		$tree(array('action' => 'open_filters')), array('type' => 'root', 'children' => array()), null,
	);
	$file = tempnam(sys_get_temp_dir(), 'pgsearch');
	file_put_contents($file, substr($source, $from, $to - $from + 7) . "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(_swOwnSearchForm)));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same('[true,true,true,false,false,false]', implode("\n", $out), 'the bindings the server reads, and no other');
}

function test_catalog_search_box_rows_wait_for_the_ready_made_box()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	foreach (array('Search box width', 'Search label') as $label) {
		pg_assert_true(strpos($source, "(_searchOn && !_searchOwn ? row(_sdT('" . $label . "')") !== false, $label . ' is offered only where the ready-made box is drawn');
	}
}
