<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page's own regions moved into its tree: one block marked
 * editable per page region node, in the order the page fills them
 * (includes/designer_region_import.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');

function test_page_region_blocks_one_per_node_in_order()
{
	$r = pg_di_page_region_blocks(array('<h2>First</h2>', '<p>Second</p>'), 2, null, array('php' => true));
	pg_assert_same(2, count($r['blocks']));
	foreach ($r['blocks'] as $b) {
		pg_assert_same('semantic', $b['type']);
		pg_assert_same(1, $b['props']['_editable'], 'each block is an editable area');
	}
	pg_assert_same('First', $r['blocks'][0]['children'][0]['props']['text']);
	pg_assert_same('Second', $r['blocks'][1]['children'][0]['props']['text']);
}

function test_page_region_blocks_missing_and_extra_rows()
{
	$r = pg_di_page_region_blocks(array('<p>Only</p>'), 3, null);
	pg_assert_same(3, count($r['blocks']), 'a node without a row still gets a block');
	pg_assert_same(array(), $r['blocks'][1]['children']);
	pg_assert_same(array(), $r['blocks'][2]['children']);

	$extra = pg_di_page_region_blocks(array('<p>A</p>', '<p>B</p>'), 1, null);
	pg_assert_same(1, count($extra['blocks']), 'a row no node draws is left out, as the page left it out');

	$none = pg_di_page_region_blocks(array(), 0, null);
	pg_assert_same(array(), $none['blocks']);
}

function test_page_region_blocks_php_stays_text()
{
	foreach (array(true, false) as $php) {
		$r = pg_di_page_region_blocks(array('<p>x</p>', '<?php echo 1; ?><p>y</p>'), 2, null, array('php' => $php, 'hosted' => true));
		$json = json_encode($r['blocks'], JSON_UNESCAPED_SLASHES);
		pg_assert_false(strpos($json, 'custom_php') !== false, 'no Custom PHP element is made: ' . $json);
		pg_assert_same('<!--?php echo 1; ?-->', $r['blocks'][1]['children'][0]['props']['html'], 'the comment a browser reads the tag as');
		pg_assert_same('y', $r['blocks'][1]['children'][1]['props']['text'], 'what stands beside it is still elements');
		pg_assert_same(array(), $r['warnings'], 'nothing changed for the page: no warning');
	}
}

// A page region tag inside a row takes the next row, as the page fills its
// tags from the top: the region after it gets what is left.
function test_page_region_blocks_tag_in_a_row()
{
	$r = pg_di_page_region_blocks(array('<p>A</p><div>x <pregion></pregion></div>', '<p>B</p>', '<p>C</p>'), 2, null);
	$json = array(json_encode($r['blocks'][0]), json_encode($r['blocks'][1]));
	pg_assert_contains('"B"', $json[0], 'the second row stands in the first');
	pg_assert_same(array(), $r['blocks'][1]['children']);
	pg_assert_false(strpos(implode('', $json), '"region"') !== false, 'no region node is left');
	pg_assert_false(strpos(implode('', $json), '"C"') !== false, 'two tags, two rows');

	$one = pg_di_page_region_blocks(array('<div>x <pregion></pregion> y</div>'), 1, null);
	pg_assert_false(strpos(json_encode($one['blocks']), 'region') !== false, 'one tag, one row: the inner one stays empty');
}

// The two functions that read the rows ask for no PHP.
function test_region_rows_are_converted_as_content()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
	foreach (array('pg_common_region_component', 'pg_page_region_blocks') as $name) {
		$at = strpos($src, 'function ' . $name . '(');
		pg_assert_true($at !== false, $name);
		$end = strpos($src, "\n}", $at);
		pg_assert_false(strpos(substr($src, $at, $end - $at), 'PHP_REGIONS') !== false, $name . ' does not ask whether PHP runs');
	}
}
