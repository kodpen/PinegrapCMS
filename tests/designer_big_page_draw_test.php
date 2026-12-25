<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the visual designer (assets/js/style_designer.src.js) draws
 * a big page: the canvas's loop areas are read a depth at a time and written
 * after, a draw asks for a node's parent from one index, and the records of
 * several widgets are drawn together. tests/js/designer_big_page_draw.js
 * runs the designer's own functions under Node; without Node those checks
 * are skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What the node script prints for $part; null without Node.
function designer_big_page_draw_test_part($part)
{
	static $got = null;

	if ($got === null) {
		$out = array();
		$code = 1;
		@exec('node --version 2>&1', $out, $code);

		if ($code !== 0) {
			$got = false;
		} else {
			$out = array();
			exec('node ' . escapeshellarg(__DIR__ . '/js/designer_big_page_draw.js') . ' 2>&1', $out, $code);
			pg_assert_same(0, $code, implode("\n", $out));
			$got = json_decode(implode("\n", $out), true);
		}
	}

	return $got === false ? null : $got[$part];
}

// Every area of one depth is read before any is written, the outer depth
// before the inner; the pictures are sized once all are laid out.
function test_designer_big_page_draw_loop_order()
{
	$got = designer_big_page_draw_test_part('loops');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'read outerWrap', 'read rowA', 'read otherWrap', 'read rowB',
		'write outer', 'write other',
		'read innerWrap', 'read outer',
		'write inner',
		'pictures outer', 'pictures inner', 'pictures other',
	), $got['first'], 'reads first, writes after, outer before inner');
	pg_assert_same(array(), $got['again'], 'a pass that finds nothing new writes nothing');
}

// A list whose layout parent is the outer list gets the layout the same
// pass wrote on that one.
function test_designer_big_page_draw_inner_list_follows_the_outer()
{
	$got = designer_big_page_draw_test_part('loops');

	if ($got === null) {
		return;
	}

	pg_assert_same('flex', $got['outer']['display'], 'the outer list takes its row');
	pg_assert_same('flex', $got['inner']['display'], 'the inner list takes what the outer one was given');
	pg_assert_same('12px', $got['inner']['column-gap'], 'its gap too');
	pg_assert_same('grid', $got['other']['display'], 'a list in a grid is a grid');
	pg_assert_same('5px', $got['other']['row-gap'], 'with the grid\'s gap');
}

// One index answers a whole draw as the walk does, for far fewer reads, and
// is gone when the draw ends, however it ends.
function test_designer_big_page_draw_parent_index()
{
	$got = designer_big_page_draw_test_part('index');

	if ($got === null) {
		return;
	}

	pg_assert_true($got['same'], 'every node has the parent the walk finds');
	pg_assert_same(null, $got['root'], 'the root has none');
	pg_assert_same(null, $got['stranger'], 'nor has a node of another tree');
	pg_assert_true($got['heldReads'] * 20 < $got['walkReads'], $got['heldReads'] . ' reads against ' . $got['walkReads']);
	pg_assert_true($got['openInside'], 'a draw inside the draw leaves the index');
	pg_assert_false($got['openAfter'], 'the end of the draw drops it');
	pg_assert_same('draw', $got['threw'], 'an error in the draw is passed on');
	pg_assert_false($got['openAfterThrow'], 'and drops the index');
	pg_assert_true($got['afterDrop'], 'dropped in between, a changed tree is walked');
}

// The canvas and the Layers tree are drawn with the index held.
function test_designer_big_page_draw_index_wiring()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains('_parentIndexHeld(function () { return buildNodeEl(tree); })', $js, 'renderCanvas()');
	pg_assert_contains('_parentIndexHeld(function () { return buildNodeEl(node); })', $js, '_sdCanvasRedrawNode()');
	pg_assert_true((bool) preg_match('/_parentIndexHeld\(function \(\) \{\s*tree\.children\.forEach\(function\(child\) \{ buildTreeItems/', $js), 'renderTree()');
}

// [draws, timers waiting] after each answer: one widget's records are drawn
// at once, several when the last answer is in, and a slow one holds the
// others back a second at most.
function test_designer_big_page_draw_records_together()
{
	$got = designer_big_page_draw_test_part('ghosts');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1, 0), $got['single'], 'one widget: at once');
	pg_assert_same(array(array(0, 1), array(0, 1), array(1, 0)), $got['three'], 'three widgets: one draw');
	pg_assert_same(1000, $got['wait'], 'a slow one is waited for one second');
	pg_assert_same(array(1, 0), $got['slow'], 'then the others are drawn');
	pg_assert_same(array(2, 0), $got['slowLast'], 'and it when it comes');
	pg_assert_same(array(1, 0), $got['failedLast'], 'a failed last request still draws what came');
	pg_assert_same(array(0, 0), $got['failedAlone'], 'nothing came, nothing is drawn');
}
