<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for labels on the task screens (includes/workspace/labels.php,
 * channel_board.php) that need no database: the chips' cut, the "Label"
 * filter, a drop on the Board's "By label" and its columns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');

function test_workspace_label_screens_chips_cut()
{
	$labels = array();

	foreach (array('Bug', 'Design', 'Launch', 'Copy', 'Legal') as $index => $name) {
		$labels[] = array('id' => $index + 1, 'name' => $name, 'tone' => 'blue');
	}

	$cut = ws_label_chips_cut($labels, 3);
	pg_assert_same(3, count($cut['shown']), 'three chips at most');
	pg_assert_same(array('Copy', 'Legal'), $cut['rest'], 'the rest named for the "+n" title');

	$few = ws_label_chips_cut(array_slice($labels, 0, 3), 3);
	pg_assert_same(3, count($few['shown']), 'three fit');
	pg_assert_same(array(), $few['rest'], 'no "+n" for three');
	pg_assert_same(array('shown' => array(), 'rest' => array()), ws_label_chips_cut(array(), 3), 'no labels');

	pg_assert_same('Customer request…', ws_label_chip_name('Customer requests'), 'a name cut at 16 characters');
	pg_assert_same('Çağrı merkezi iş', ws_label_chip_name('Çağrı merkezi iş'), '16 multibyte characters stay whole');
	pg_assert_same('ws-lb-tone-rose', ws_label_tone_class('rose'), 'a tone class');
	pg_assert_same('ws-lb-tone-gray', ws_label_tone_class('pink'), 'an unknown tone is gray');
}

function test_workspace_label_screens_filter()
{
	$tasks = array(
		array('id' => 1, 'labels' => array(array('id' => 3), array('id' => 9))),
		array('id' => 2, 'labels' => array()),
		array('id' => 3, 'labels' => array(array('id' => 9))),
		array('id' => 4),
	);
	$ids = function ($rows) {
		return array_map(function ($row) { return $row['id']; }, $rows);
	};

	pg_assert_same(array(1, 2, 3, 4), $ids(ws_tasks_for_label($tasks, 0)), '0 keeps every task');
	pg_assert_same(array(1, 3), $ids(ws_tasks_for_label($tasks, 9)), 'a label keeps the tasks carrying it');
	pg_assert_same(array(1), $ids(ws_tasks_for_label($tasks, 3)), 'one of two labels is enough');
	pg_assert_same(array(2, 4), $ids(ws_tasks_for_label($tasks, -1)), '-1 keeps the tasks without a label');
	pg_assert_same(array(1, 3), $ids(ws_tasks_for_label(array(array('id' => 1, 'labels' => array(9)), array('id' => 3, 'labels' => array('9'))), 9)), 'bare ids read too');
}

function test_workspace_label_screens_drop()
{
	pg_assert_same(array(3, 5), ws_task_labels_moved(array(3, 4), 5, 4), 'the column it came from off, the new one on');
	pg_assert_same(array(3, 4, 5), ws_task_labels_moved(array(3, 4), 5, 0), 'from "No label" only adds');
	pg_assert_same(array(3), ws_task_labels_moved(array(3, 4), 0, 4), 'onto "No label" only takes off');
	pg_assert_same(array(3, 4), ws_task_labels_moved(array(3, 4, 4), 4, 0), 'a label carried already is not doubled');
	pg_assert_same(array(5), ws_task_labels_moved(array(), 5, 9), 'a label not carried is not missed');
}

function test_workspace_label_screens_board_columns()
{
	pg_assert_same('By label', ws_channel_board_groupings()['label'] ?? '', 'the fourth grouping');
	pg_assert_same(array('status', 'person', 'date', 'label'), array_keys(ws_channel_board_groupings()), '"By label" after "By date"');

	$labels = array(
		array('id' => 3, 'name' => 'Bug', 'tone' => 'rose', 'scope' => 'team'),
		array('id' => 9, 'name' => 'Design', 'tone' => 'violet', 'scope' => 'channel'),
		array('id' => 12, 'name' => 'Empty', 'tone' => 'teal', 'scope' => 'channel'),
	);
	$cards = array(
		array('id' => 138, 'labels' => array(array('id' => 3), array('id' => 9))),
		array('id' => 140, 'labels' => array()),
		array('id' => 141, 'labels' => array(array('id' => 77, 'archived' => true))),
		array('id' => 142, 'labels' => array(array('id' => 9))),
	);
	$columns = ws_channel_board_label_columns($labels, $cards);
	$items = function ($column) {
		return array_map(function ($card) { return $card['id']; }, $column['items']);
	};

	pg_assert_same(array('label:3', 'label:9', 'label:12', 'label:0'), array_map(function ($column) { return $column['key']; }, $columns), 'a column a label in the order given, "No label" last');
	pg_assert_same(array(138), $items($columns[0]), 'the first label\'s cards');
	pg_assert_same(array(138, 142), $items($columns[1]), 'a task with two labels stands in both');
	pg_assert_same(array(), $items($columns[2]), 'a label no task carries keeps its empty column');
	pg_assert_same(array(140, 141), $items($columns[3]), '"No label" holds the tasks without a label and those with an archived one only');
	pg_assert_same(9, $columns[1]['drop'], 'a drop names the label');
	pg_assert_same(0, $columns[3]['drop'], '"No label" drops 0');
	pg_assert_same(array('labels' => array(9)), $columns[1]['add'], 'New task in this column carries the label');
	pg_assert_same('violet', $columns[1]['label']['tone'], 'the head\'s dot takes the label\'s tone');
	pg_assert_same('gray', $columns[3]['label']['tone'], '"No label" has a gray dot');
}
