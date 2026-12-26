<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product group with many products on Edit Product Group: which members
 * get a row, the member_changes field the script posts and what a save makes
 * of it (includes/fn/product_group_members.php), and the script's own state
 * (assets/js/product_group_members.js, run in Node; skipped where Node
 * cannot run).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_group_members.php');

// Rows of products_groups_xref for products 1..$count: product => row.
function pg_test_group_members_rows($count)
{
	$rows = array();

	for ($id = 1; $id <= $count; $id++) {
		$rows[$id] = array('sort_order' => $id * 2, 'featured' => $id % 3, 'new_date' => ($id % 5) ? '' : '2026-01-01');
	}

	return $rows;
}

function pg_test_group_members_listed($rows)
{
	$members = array();

	foreach ($rows as $id => $row) {
		$members[] = array('id' => $id, 'name' => 'P' . $id, 'sort_order' => $row['sort_order']);
	}

	return $members;
}

function pg_test_group_members_stored($rows)
{
	$orders = array();

	foreach ($rows as $id => $row) {
		$orders['product_' . $id] = $row['sort_order'];
	}

	return array('members' => array_keys($rows), 'orders' => $orders);
}

// The form as it is drawn for $rows and posted untouched. $full: every
// member has its row, as in a tab opened before the update.
function pg_test_group_members_post($rows, $full = false)
{
	$drawn = $full ? array_keys($rows) : pg_product_group_members_drawn(pg_product_group_members_entries(pg_test_group_members_listed($rows)));
	$opened = pg_product_group_form_opened_values(pg_test_group_members_stored($rows));
	$post = array(
		'listed_product_ids' => implode(',', $drawn),
		'opened_values' => $full ? $opened : pg_product_group_members_opened_values($opened, $drawn),
		'products' => array_map('strval', $drawn),
	);

	if (!$full) {
		$post['member_changes'] = '';
	}

	foreach ($drawn as $id) {
		$post['sort_order_product_' . $id] = (string) $rows[$id]['sort_order'];
	}

	return $post;
}

// What the save of edit_product_group.php does to the rows, step by step.
function pg_test_group_members_save($rows, $post, &$broken = null)
{
	$stored = pg_test_group_members_stored($rows);
	$applied = pg_product_group_members_apply($post, $stored['members'], function ($ids) {
		return array_map('strval', array_filter($ids, function ($id) { return $id < 900000; }));
	});
	$broken = $applied['broken'];
	$kept = pg_product_group_form_keep_unmoved($applied['post'], $stored);
	$post = $kept['post'];
	$listed = pg_product_group_form_member_rows(isset($post['listed_product_ids']) ? $post['listed_product_ids'] : null, array_keys($rows));
	$changes = pg_product_group_form_member_changes($listed['delete'], $post['products']);

	foreach ($changes['remove'] as $id) {
		unset($rows[$id]);
	}

	foreach ($changes['stay'] as $id) {
		$rows[$id]['sort_order'] = (int) pg_product_group_form_sort_order($post['sort_order_product_' . $id] ?? '');
	}

	foreach (pg_product_group_form_link_ids($post['products']) as $id) {
		if (!isset($rows[$id])) {
			$rows[$id] = array('sort_order' => (int) pg_product_group_form_sort_order($post['sort_order_product_' . $id] ?? ''), 'featured' => 0, 'new_date' => '');
		}
	}

	ksort($rows);

	return $rows;
}

function pg_test_group_members_field($out = array(), $add = array(), $places = array())
{
	return (string) json_encode(array('out' => $out, 'add' => (object) $add, 'places' => (object) $places));
}

function test_product_group_members_untouched_save_changes_nothing_at_any_size()
{
	foreach (array(0, 1, 100, 101, 5000) as $count) {
		$rows = pg_test_group_members_rows($count);
		$post = pg_test_group_members_post($rows);

		pg_assert_same(min($count, 100), count($post['products']), $count . ' members: the rows drawn');
		pg_assert_same($rows, pg_test_group_members_save($rows, $post), $count . ' members: without the script');

		$post['member_changes'] = pg_test_group_members_field();
		pg_assert_same($rows, pg_test_group_members_save($rows, $post), $count . ' members: with it');
	}
}

function test_product_group_members_changes_are_the_rows_they_name()
{
	foreach (array(101, 5000) as $count) {
		$rows = pg_test_group_members_rows($count);
		$post = pg_test_group_members_post($rows);
		$post['member_changes'] = pg_test_group_members_field(array(3, 101), array(7001 => '4', 7002 => ''), array(5 => '900', 100 => 0));

		$expected = $rows;
		unset($expected[3], $expected[101]);
		$expected[5]['sort_order'] = 900;
		$expected[100]['sort_order'] = 0;
		$expected[7001] = array('sort_order' => 4, 'featured' => 0, 'new_date' => '');
		$expected[7002] = array('sort_order' => 0, 'featured' => 0, 'new_date' => '');
		ksort($expected);

		pg_assert_same($expected, pg_test_group_members_save($rows, $post), $count . ' members');

		// The same edits in a tab that posts the whole list.
		$old = pg_test_group_members_post($rows, true);
		$old['products'] = array_merge(array_diff($old['products'], array('3', '101')), array('7001', '7002'));
		$old = array_merge($old, array('sort_order_product_7001' => '4', 'sort_order_product_7002' => '', 'sort_order_product_5' => '900', 'sort_order_product_100' => '0'));
		pg_assert_same($expected, pg_test_group_members_save($rows, $old), $count . ' members, a tab opened before the update');
	}
}

function test_product_group_members_without_the_script_only_drawn_rows_change()
{
	$rows = pg_test_group_members_rows(5000);
	$post = pg_test_group_members_post($rows);
	$post['products'] = array_diff($post['products'], array('7'));
	$post['sort_order_product_9'] = '77';

	$expected = $rows;
	unset($expected[7]);
	$expected[9]['sort_order'] = 77;

	pg_assert_same($expected, pg_test_group_members_save($rows, $post), 'the 4,900 without a row stay');
}

function test_product_group_members_changed_meanwhile_and_by_two_people()
{
	$opened = pg_test_group_members_rows(300);
	$first = pg_test_group_members_post($opened);
	$second = $first;

	$now = $opened;
	unset($now[5], $now[250]);
	$now[8000] = array('sort_order' => 12, 'featured' => 1, 'new_date' => '2026-02-02');
	$now[200]['sort_order'] = 3;

	$first['member_changes'] = pg_test_group_members_field(array(9, 250), array(7001 => '4', 8000 => '1'), array(5 => '1', 260 => '2'));
	$after = pg_test_group_members_save($now, $first);

	$expected = $now;
	unset($expected[9]);
	$expected[260]['sort_order'] = 2;
	$expected[7001] = array('sort_order' => 4, 'featured' => 0, 'new_date' => '');
	ksort($expected);
	pg_assert_same($expected, $after, 'taken out elsewhere stays out, linked elsewhere keeps its place and mark');

	$second['member_changes'] = pg_test_group_members_field(array(20), array(7001 => '9'), array(30 => '1'));
	unset($expected[20]);
	$expected[30]['sort_order'] = 1;
	pg_assert_same($expected, pg_test_group_members_save($after, $second), 'the second save keeps what the first one did');

	// The opened values may be missing or broken: the rows named still rule.
	unset($first['opened_values']);
	pg_assert_same($after, pg_test_group_members_save($now, $first), 'without the opened values');
}

function test_product_group_members_a_field_that_cannot_be_read_changes_nothing()
{
	$rows = pg_test_group_members_rows(300);
	$bad = array('x', '{}', '[]', 'null', '1', array('1'), '{"out":[],"add":{}}', '{"out":[],"add":{},"places":{},"x":1}', '{"out":1,"add":{},"places":{}}',
		pg_test_group_members_field(array('a')), pg_test_group_members_field(array(-1)), pg_test_group_members_field(array(0)), pg_test_group_members_field(array(1.5)), pg_test_group_members_field(array("3\n")),
		pg_test_group_members_field(array(3, 3)), pg_test_group_members_field(array(3), array(), array(3 => '1')), pg_test_group_members_field(array(array(3))),
		pg_test_group_members_field(array(), array('1 OR 1=1' => '1')), pg_test_group_members_field(array(), array(7001 => '65536')), pg_test_group_members_field(array(), array(), array(3 => '-1')), pg_test_group_members_field(array(), array(), array(3 => null)),
		substr(pg_test_group_members_field(array(3)), 0, -2));

	foreach ($bad as $field) {
		$post = pg_test_group_members_post($rows);
		$post['member_changes'] = $field;
		// Posted beside it, the rows do not count.
		$post['products'] = array('1');
		$broken = null;

		pg_assert_same($rows, pg_test_group_members_save($rows, $post, $broken), 'no member changes: ' . json_encode($field));
		pg_assert_true($broken, 'and the save is refused: ' . json_encode($field));
	}

	$post = pg_test_group_members_post($rows);
	$post['member_changes'] = pg_test_group_members_field(array(4000), array(900001 => '1'), array(4001 => '2'));
	pg_assert_same($rows, pg_test_group_members_save($rows, $post, $broken), 'a product that does not exist is not linked, no stranger is moved');
	pg_assert_false($broken, 'a readable field');

	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_product_group.php');
	pg_assert_true(strpos($edit, 'pg_product_group_members_apply($_POST') < strpos($edit, 'pg_product_group_form_keep_unmoved('), 'read before every check');
	pg_assert_contains("|| \$members_posted['broken']) {", $edit, 'the screen refuses it');
	pg_assert_true(strpos($edit, 'name="member_changes"') < strpos($edit, 'name="max_input_vars_test"'), 'a post cut short misses the last field, never this one alone');
}

function test_product_group_members_entries_after_a_refused_save()
{
	$rows = pg_test_group_members_rows(300);
	$listed = pg_test_group_members_listed($rows);
	$redraw = array('ticked' => array_merge(array_diff(range(1, 300), array(250)), array(7001)), 'orders' => array('product_260' => '0', 'product_7001' => '601'));
	$entries = pg_product_group_members_entries($listed, array(array('id' => 7001, 'name' => 'New')), $redraw);

	pg_assert_same(260, $entries[0]['id'], 'ranked by the place on the form');
	pg_assert_same(100, count(pg_product_group_members_drawn($entries)), 'the script holds what has no row');
	$drawn = pg_product_group_members_drawn($entries, true);
	pg_assert_true(!array_diff(array(250, 260, 7001), $drawn), 'without the script every change has a row');
	pg_assert_same(102, count($drawn));

	$list = json_decode(pg_product_group_members_script_list($entries), true);
	pg_assert_same(array(260, 520, 'P260', '0', 1), $list[0], 'moved');
	pg_assert_true(in_array(array(250, 500, 'P250', '500', 0), $list, true), 'unticked');
	pg_assert_same(array(7001, null, 'New', '601', 1), $list[300], 'added');
	pg_assert_same(array(1, 2, 'P1'), $list[1], 'as stored');

	$json = pg_product_group_members_script_list(pg_product_group_members_entries(array(array('id' => 1, 'name' => '</script><b>&', 'sort_order' => 1))));
	pg_assert_false(strpos($json, '<') !== false, 'a name cannot end the script element');

	// Ties go by the name, as the browser ranks them.
	$ties = pg_product_group_members_entries(array(array('id' => 1, 'name' => 'b', 'sort_order' => 0), array('id' => 2, 'name' => 'B', 'sort_order' => 0), array('id' => 3, 'name' => 'a', 'sort_order' => 0)));
	pg_assert_same(array(2, 3, 1), array_column($ties, 'id'));
}

// Runs $body in Node with G = pgGroupMembers.create and P = the places
// function; null when Node cannot run.
function pg_test_group_members_node($body)
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmembers') . '.js';
	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_order_list.js') . "\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/product_group_members.js') . "\n"
		. 'var P = window.pgOrderList.places, G = function (list) { return window.pgGroupMembers.create(list, P); };'
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_product_group_members_script_moves_among_all_members()
{
	$out = pg_test_group_members_node('
		var list = []; for (var i = 1; i <= 6; i++) { list.push([i, i, "P" + i]); }
		var keys = function (g) { return g.ranked().map(function (e) { return e.id + ":" + e.place; }).join(" "); };
		var same = G(list), up = G(list), down = G(list), ends = G(list), ties = G([[1, 0, "b"], [2, 0, "a"], [3, 0, "c"]]), group = G(list);
		// 1, 2 and 6 have a row; 3, 4 and 5 stand between 2 and 6.
		up.move("product_6", "product_1", "product_2");
		down.move("product_1", "product_2", "product_6");
		ends.move("product_1", "product_6", null);
		ties.move("product_3", null, "product_2");
		group.add("product_group_9", 9, "Child", 3, "3", true);
		group.move("product_group_9", null, "product_1");
		var ticks = G(list);
		ticks.read("product_2", "2", false); ticks.add("product_70", 70, "N", null, "", false); ticks.read("product_70", "", true);
		ticks.read("product_4", "9", true); ticks.read("product_5", "5", false); ticks.read("product_5", "5", true);
		return { same: same.changes(), up: keys(up), upChanges: up.changes(), down: keys(down), ends: keys(ends), ties: keys(ties),
			group: group.changes(), ticks: ticks.changes(), again: G([[1, 1, "a", "5", 1], [2, 2, "b", "2", 0], [3, null, "c", "7", 1]]).changes(),
			waiting: same.waiting(function (e) { return e.id > 4; }).map(function (e) { return e.id; }) };');

	if ($out === null) {
		return;
	}

	$none = array('out' => array(), 'add' => array(), 'places' => array());
	pg_assert_same($none, $out['same'], 'nothing changed');
	pg_assert_same('1:1 6:2 2:3 3:4 4:5 5:6', $out['up'], 'right before the row it was dropped above');
	pg_assert_same(array(2 => '3', 3 => '4', 4 => '5', 5 => '6', 6 => '2'), $out['upChanges']['places'], 'the ones without a row are renumbered too');
	pg_assert_same('2:1 1:2 3:3 4:4 5:5 6:6', $out['down'], 'right after the row it was dropped below');
	pg_assert_same('2:1 3:2 4:3 5:4 6:5 1:6', $out['ends']);
	pg_assert_same('3:0 2:1 1:2', $out['ties'], 'ties go by name and are broken by the move');
	pg_assert_same(array(1 => '2', 2 => '3', 3 => '4', 4 => '5', 5 => '6', 6 => '7'), array_map('strval', $out['group']['places'] ?: array()), 'a child group takes a place among them and posts its own box');
	pg_assert_same(array('out' => array(2), 'add' => array(70 => ''), 'places' => array(4 => '9')), $out['ticks'], 'a tick taken off and set again is no change');
	pg_assert_same(array('out' => array(2), 'add' => array(3 => '7'), 'places' => array(1 => '5')), $out['again'], 'the changes of a refused save come back');
	pg_assert_same(array(5, 6), $out['waiting']);
}
