<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for labels outside the task screens that need no database: "#name"
 * in /task, the tone dots' cut, the Flows condition and box field, channel
 * templates and the channel export.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

function test_workspace_label_places_hash_word()
{
	pg_assert_same('design', ws_command_label_word('#design'), 'a # word');
	pg_assert_same('Müşteri-talebi', ws_command_label_word('#Müşteri-talebi,'), 'punctuation after it dropped');
	pg_assert_same('v1.2', ws_command_label_word('#v1.2.'), 'a dot inside kept, the last one dropped');
	pg_assert_same('', ws_command_label_word('#42'), 'a number is no label');
	pg_assert_same('', ws_command_label_word('design'), 'no #');
	pg_assert_same('', ws_command_label_word('#'), 'a bare #');
	pg_assert_same('customerrequest', ws_command_label_fold('Customer request'), 'spaces do not count');
	pg_assert_same('customerrequest', ws_command_label_fold('customer-REQUEST'), 'dashes and case do not count');
	pg_assert_same('musteri', ws_command_label_fold('Müşteri'), 'Turkish letters folded');
}

function test_workspace_label_places_task_parse()
{
	$parsed = ws_command_parse_task('Logo #design revizyonu #Customer-request #nope yarın', '2026-12-04');
	pg_assert_same(array('design', 'Customer-request', 'nope'), $parsed['typed_labels'], 'the # names read');
	pg_assert_same('Logo #design revizyonu #Customer-request #nope', $parsed['title'], 'kept in the title until resolved');

	$labels = array(
		array('id' => 3, 'name' => 'Design'),
		array('id' => 7, 'name' => 'Customer request'),
		array('id' => 8, 'name' => 'Twin'),
		array('id' => 9, 'name' => 'twin'),
	);
	$typed = ws_command_typed_labels($parsed, $labels);
	pg_assert_same(array(3, 7), $typed['label_ids'], 'only labels that exist, in the order typed');
	pg_assert_same('Logo revizyonu #nope', $typed['title'], 'a label that exists leaves the title, another stays');

	$twin = ws_command_typed_labels(ws_command_parse_task('Fix #twin', '2026-12-04'), $labels);
	pg_assert_same(array(), $twin['label_ids'], 'a name two labels share puts none on');
	pg_assert_same('Fix #twin', $twin['title'], 'and stays in the title');

	$none = ws_command_typed_labels(ws_command_parse_task('Call #design', '2026-12-04'), array());
	pg_assert_same(array(), $none['label_ids'], 'no labels offered');
	pg_assert_same('Call #design', $none['title'], 'the word stays');

	$many = array();
	$words = array();

	for ($i = 1; $i <= 12; $i++) {
		$many[] = array('id' => $i, 'name' => 'L' . $i);
		$words[] = '#L' . $i;
	}

	$ten = ws_command_typed_labels(ws_command_parse_task('Task ' . implode(' ', $words), '2026-12-04'), $many);
	pg_assert_same(10, count($ten['label_ids']), 'ten labels at most');
	pg_assert_same('Task #L11 #L12', $ten['title'], 'the ones past ten stay in the title');

	$number = ws_command_parse_task('Ticket #42 again', '2026-12-04');
	pg_assert_same(array(), $number['typed_labels'], '#42 is no label');
}

function test_workspace_label_places_export_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_export.php');

	pg_assert_same('Task: T-44 · Write the brief · To do · Labels: Design, Legal', ws_channel_export_task_line(array(
		'number' => 'T-44', 'title' => 'Write the brief', 'status' => 'To do', 'due' => '', 'people' => array(), 'labels' => array('Design', 'Legal'),
	)), 'the labels named last');
	pg_assert_same('Task: T-45 · Call back · Done', ws_channel_export_task_line(array(
		'number' => 'T-45', 'title' => 'Call back', 'status' => 'Done', 'labels' => array(),
	)), 'no labels, no part');
	pg_assert_same('Task: T-46', ws_channel_export_task_line(array('number' => 'T-46', 'hidden' => true, 'labels' => array('Design'))), 'a hidden task names none');
}

function test_workspace_label_places_template_rows()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');

	$clean = ws_template_body_clean(array(
		'tasks'  => array(array('title' => 'Brief', 'labels' => array('Design', ' design ', '', 'Legal', 5))),
		'labels' => array(
			array('name' => 'Design', 'tone' => 'blue'),
			array('name' => 'DESIGN', 'tone' => 'rose'),
			array('name' => 'Odd', 'tone' => 'neon'),
			array('name' => ''),
			'junk',
		),
	));
	pg_assert_true($clean['ok'], 'a body with labels is kept');
	pg_assert_same(array('Design', 'Legal', '5'), $clean['body']['tasks'][0]['labels'], 'a task\'s names, each once');
	pg_assert_same(array(array('name' => 'Design', 'tone' => 'blue'), array('name' => 'Odd', 'tone' => 'gray')), $clean['body']['labels'], 'the channel\'s labels, each once, an unknown tone gray');

	$old = ws_template_body_clean(array('tasks' => array(array('title' => 'Brief'))));
	pg_assert_same(array(), $old['body']['labels'], 'a template from before labels carries none');
	pg_assert_same(array(), $old['body']['tasks'][0]['labels'], 'nor its tasks');

	$names = array();

	for ($i = 1; $i <= 12; $i++) {
		$names[] = 'L' . $i;
	}

	pg_assert_same(10, count(ws_template_task_labels_clean($names)), 'ten a task at most');

	$offered = array(array('id' => 1, 'name' => 'Design'), array('id' => 9, 'name' => 'design'), array('id' => 4, 'name' => 'Legal'));
	pg_assert_same(array(1, 4), ws_template_label_ids(array('DESIGN', 'Legal', 'Missing', 'Design'), $offered), 'names to the first offered label, unknown ones left out');

	$missing = ws_template_labels_missing(array(array('name' => 'Design', 'tone' => 'blue'), array('name' => 'Copy', 'tone' => 'teal')), array(array('name' => 'design')));
	pg_assert_same(array(array('name' => 'Copy', 'tone' => 'teal')), $missing, 'only the labels the channel lacks are made');

	pg_assert_same(array('Design'), ws_template_task_label_names(array(
		array('name' => 'Design', 'archived' => false),
		array('name' => 'Old idea', 'archived' => true),
	)), 'an archived label is not carried');
}

function test_workspace_label_places_dots_cut()
{
	$labels = array();

	foreach (array('Bug', 'Design', 'Launch', 'Copy') as $index => $name) {
		$labels[] = array('id' => $index + 1, 'name' => $name, 'tone' => ($index === 2) ? 'neon' : 'blue', 'archived' => false);
	}

	$dots = ws_label_dots($labels);
	pg_assert_same(3, count($dots), 'three dots at most');
	pg_assert_same(array('name' => 'Bug', 'tone' => 'blue'), $dots[0], 'name and tone only');
	pg_assert_same('gray', $dots[2]['tone'], 'an unknown tone gray');
	pg_assert_same(array(), ws_label_dots(array()), 'no labels, no dots');
	pg_assert_same(2, count(ws_label_dots(array_slice($labels, 0, 2))), 'two stay two');
}

function test_workspace_label_places_customer_history()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/customer_history.php');

	pg_assert_same(array(array('name' => 'Design', 'tone' => 'blue')), ws_customer_history_task_labels(array(
		array('id' => 3, 'name' => 'Design', 'tone' => 'blue', 'archived' => false),
		array('id' => 4, 'name' => ''),
		'junk',
	)), 'name and tone of each label');
	pg_assert_same(array(), ws_customer_history_task_labels(array()), 'no labels, none');

	$built = ws_customer_history_build(array('workspace' => true), array(
		'tasks' => array(array('id' => 9, 'title' => 'Call back', 'status_label' => 'To do', 'created_at' => 100, 'labels' => array(array('name' => 'Legal', 'tone' => 'rose')))),
	), function ($minor, $currency) { return (string) $minor; }, '/', 10);
	pg_assert_same(array(array('name' => 'Legal', 'tone' => 'rose')), $built['entries'][0]['labels'], 'a task\'s entry carries its labels');
}
