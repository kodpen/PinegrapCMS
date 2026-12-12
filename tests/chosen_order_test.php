<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A chosen list put in order by dragging (assets/js/pg_order_list.js): the
 * new order values a move writes (pgOrderList.places(), run in Node; skipped
 * where Node cannot run), the Featured view's places on Edit Featured & New
 * Items, and both screens' grips, with the names the forms post unchanged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body (JavaScript with L = pgOrderList) and returns what it prints as
// JSON; null when Node cannot run.
function chosen_order_test_run($body)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_order_list.js') . "\n"
		. "var L = window.pgOrderList;\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgchosen') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A move keeps the numbers the list held, in rising order, and breaks ties.
function test_chosen_order_places()
{
	$out = chosen_order_test_run('return {
		kept: L.places(["2", "1", "3"]),
		ties: L.places(["0", "0", "0"]),
		empty: L.places(["", "5", ""]),
		gaps: L.places(["30", "10", "20"]),
		mixed: L.places(["4", "4", "2", "9"]),
		junk: L.places(["x", "-1", "2.5"]),
		top: L.places(["65535", "65535"]),
		none: L.places([])
	};');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('1', '2', '3'), $out['kept'], 'a list numbered 1, 2, 3 stays so');
	pg_assert_same(array('0', '1', '2'), $out['ties'], 'ties are broken');
	pg_assert_same(array('0', '1', '5'), $out['empty'], 'an empty box reads 0');
	pg_assert_same(array('10', '20', '30'), $out['gaps'], 'the numbers held are kept');
	pg_assert_same(array('2', '4', '5', '9'), $out['mixed']);
	pg_assert_same(array('0', '1', '2'), $out['junk'], 'what is not a whole number reads 0');
	pg_assert_same(array('1', '2'), $out['top'], 'past 65535 the rows are numbered from 1');
	pg_assert_same(array(), $out['none']);
}

// The Featured view lists the featured items flat, in the catalog's order:
// by Featured Order, a tie by name; the groups above go in a line.
function test_chosen_order_featured_place_rows()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	$items = array(
		array('type' => 'product group', 'id' => 1, 'parent_product_group_id' => 0, 'level' => 0, 'name' => 'Root', 'featured' => 1, 'featured_sort_order' => 0),
		array('type' => 'product group', 'id' => 2, 'parent_product_group_id' => 1, 'level' => 1, 'name' => 'Lights', 'featured' => 1, 'featured_sort_order' => 3),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 2, 'level' => 2, 'name' => 'lamp', 'featured' => 1, 'featured_sort_order' => 1),
		array('type' => 'product', 'id' => 11, 'parent_product_group_id' => 2, 'level' => 2, 'name' => 'Bulb', 'featured' => 0, 'featured_sort_order' => 0),
		array('type' => 'product group', 'id' => 3, 'parent_product_group_id' => 2, 'level' => 2, 'name' => 'Desk', 'featured' => 0, 'featured_sort_order' => 0),
		array('type' => 'product', 'id' => 12, 'parent_product_group_id' => 3, 'level' => 3, 'name' => 'Arm', 'featured' => 1, 'featured_sort_order' => 1),
	);

	pg_assert_same(array(5, 2, 1), pg_featured_new_place_rows($items), 'by order, a tie by name in any case, the root never');
	pg_assert_same(array(), pg_featured_new_place_rows(array()));

	$names = pg_featured_new_row_group_names($items);
	pg_assert_same(array('Lights', 'Desk'), $names[5], 'the groups above, top first, the root left out');
	pg_assert_same(array(), $names[1]);

	// A flat list's later page is not led by groups.
	$page = pg_featured_new_page($items, array(5, 2, 1), 2, 2, false);
	pg_assert_same(array(1), $page['rows']);
}

// Both screens draw a grip that is a button, load the drag script, and post
// the same names: the order boxes keep theirs.
function test_chosen_order_screens()
{
	$group = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');
	pg_assert_contains('<button type="button" class="pg-icon-button pg-icon-button-sm pg-order-move"', $group);
	pg_assert_contains('<input type="hidden" name="sort_order_\' . h($item[\'type\']) . \'_\' . $id . \'"', $group, 'the order box keeps its name');
	pg_assert_contains('/assets/lib/sortablejs/Sortable.min.js', $group);
	pg_assert_contains('/assets/js/pg_order_list.js', $group);
	pg_assert_contains('window.pgOrderList.attach(', $group);

	$featured = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_featured_and_new_items.php');
	pg_assert_contains('class="pg-icon-button pg-icon-button-sm pg-order-move"', $featured);
	pg_assert_contains('$visible_rows = pg_featured_new_place_rows($items);', $featured);
	pg_assert_contains('/assets/js/pg_order_list.js', $featured);

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/featured_new_items.js');
	pg_assert_contains('window.pgOrderList.attach(', $script);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_order_list.js');
	pg_assert_true((bool) preg_match('/ArrowUp.*?announce\(row\)/s', $js), 'the arrow keys move and announce');
	pg_assert_contains('window.pgAnnounce(', $js);
	foreach (array('.remove(', 'removeChild', 'innerHTML', "setAttribute('name'", "removeAttribute('name'") as $never) {
		pg_assert_false(strpos($js, $never) !== false, 'the script never takes a box out of the post: ' . $never);
	}
}
