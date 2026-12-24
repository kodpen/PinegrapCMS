<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the invoice draft made from a channel's time
 * (includes/workspace/task_time.php): what its customer reads on it, and who
 * may undo the tie of the time to it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/source_line.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');

function workspace_hours_draft_text_test_code($function)
{
	$code = '';

	foreach (pg_test_source_tokens(pg_test_function_source($function)) as $token) {
		$code .= pg_test_source_text($token);
	}

	return $code;
}

// The note named the channel and each line its task, and the customer read
// both on the PDF, in the e-mail and through the API.
function test_workspace_hours_draft_names_neither_channel_nor_task()
{
	$code = workspace_hours_draft_text_test_code('ws_task_time_invoice');

	pg_assert_same(false, strpos($code, "\$channel['name']"), 'the channel\'s name');
	pg_assert_same(false, strpos($code, "['title']"), 'a task\'s title');
	pg_assert_same(false, strpos($code, 'ws_task_number('), 'a task\'s number');
}

// The days are written as the invoice writes its own.
function test_workspace_hours_draft_says_the_days_worked()
{
	$first = erp_document_date('2026-11-28');
	$last = erp_document_date('2026-12-03');

	pg_assert_same($first . ' - ' . $last, ws_task_time_period_text('2026-11-28', '2026-12-03'));
	pg_assert_same($first, ws_task_time_period_text('2026-11-28', '2026-11-28'), 'one day is written once');
	pg_assert_same('', ws_task_time_period_text('', ''), 'days not known');
	pg_assert_same('', ws_task_time_period_text('0000-00-00', '2026-12-03'), 'a day not known');

	$texts = ws_task_time_bill_texts('2026-11-28', '2026-12-03');
	pg_assert_contains($first . ' - ' . $last, $texts['line']);
	pg_assert_contains($first . ' - ' . $last, $texts['note']);

	$unknown = ws_task_time_bill_texts('', '');
	pg_assert_same(lang('Time spent'), $unknown['line']);
	pg_assert_same('', $unknown['note'], 'nothing to say without the days');
}

// A text a pack lacks is English on a German customer's invoice.
function test_workspace_hours_draft_texts_are_in_every_language_pack()
{
	foreach (array('Period' => 'p', 'Time spent' => 't') as $text => $shard) {
		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/*', GLOB_ONLYDIR) as $folder) {
			if (!is_file($folder . '/' . $shard . '.json')) {
				continue;
			}

			pg_assert_contains('"' . $text . '":', (string) file_get_contents($folder . '/' . $shard . '.json'), basename($folder));
		}
	}
}

// Staff undo any tie; beside them only who may invoice, on their own invoice.
function test_workspace_hours_draft_tie_is_undone_by_its_maker()
{
	$staff = array('id' => 1, 'member' => true, 'role' => 2);
	$person = array('id' => 7, 'member' => true, 'role' => 3);

	pg_assert_true(ws_task_time_may_unlink($staff, false, 0), 'staff, maker not known');
	pg_assert_true(ws_task_time_may_unlink($person, true, 7), 'the maker');
	pg_assert_same(false, ws_task_time_may_unlink($person, true, 8), 'somebody else\'s invoice');
	pg_assert_same(false, ws_task_time_may_unlink($person, true, 0), 'maker not known');
	pg_assert_same(false, ws_task_time_may_unlink($person, false, 7), 'the maker without the invoice right');
	pg_assert_same(false, ws_task_time_may_unlink(array('id' => 0, 'member' => false, 'role' => 3), true, 0), 'nobody');
}

// A deleted draft's row is gone: its maker is read from the audit trail.
function test_workspace_hours_draft_maker_of_a_deleted_draft()
{
	$makers = ws_task_time_makers_from(array(
		array('object_id' => '12', 'detail' => '{"hours_draft_by":7}'),
		array('object_id' => '13', 'detail' => null),
		array('object_id' => '14', 'detail' => '{"hours_untied":3}'),
		array('object_id' => '15', 'detail' => '{"hours_draft_by":7}'),
		array('object_id' => '15', 'detail' => '{"hours_draft_by":9}'),
	));

	pg_assert_same(array(12 => 7, 15 => 9), $makers, 'the last draft that had the number counts');
}

// The button is not the guard: the server asks the same question, and both
// steps leave a line in the audit trail.
function test_workspace_hours_draft_server_checks_and_writes_the_trail()
{
	$unlink = workspace_hours_draft_text_test_code('ws_task_time_unlink');

	pg_assert_contains('ws_task_time_may_unlink(', $unlink);
	pg_assert_contains('ws_task_time_audit(', $unlink);
	pg_assert_contains('ws_task_time_may_unlink(', workspace_hours_draft_text_test_code('ws_task_time_channel'));
	pg_assert_contains('ws_task_time_audit(', workspace_hours_draft_text_test_code('ws_task_time_invoice'));

	// Another kind of record with the same number gives nobody a right.
	pg_assert_contains("object_type = 'invoice'", workspace_hours_draft_text_test_code('ws_task_time_deleted_makers'));
}
