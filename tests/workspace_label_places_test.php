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
