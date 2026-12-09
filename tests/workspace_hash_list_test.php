<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the # list of the Workspace writing boxes. The server's part
 * (includes/workspace/refs.php): the tone of a record's status pill
 * (ws_ref_status_tone()), what a found record's row draws
 * (ws_ref_search_row()), and the grouped answer to words typed with no
 * kind. The client's part (assets/js/workspace.js), run under Node: the
 * results grouped by kind (hashGroups()), the recent list's order and cap
 * (hashRecentAdd()), the kind word typed with a space (hashTypedKind()),
 * and the order and tone of the kinds' cells (hashKinds()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Each kind's stored codes take the look's tones; a code with no pill, or a
// kind with none, answers ''.
function test_workspace_hash_list_status_tone()
{
	pg_assert_same('teal', ws_ref_status_tone('order', 'complete'), 'a complete order');
	pg_assert_same('rose', ws_ref_status_tone('order', 'cancelled'), 'a cancelled order');
	pg_assert_same('amber', ws_ref_status_tone('invoice', 'partially_paid'), 'a part-paid invoice');
	pg_assert_same('teal', ws_ref_status_tone('invoice', 'paid'), 'a paid invoice');
	pg_assert_same('violet', ws_ref_status_tone('erp_quote', 'invoiced'), 'an invoiced quote');
	pg_assert_same('gray', ws_ref_status_tone('product', 'disabled'), 'a switched-off product');
	pg_assert_same('', ws_ref_status_tone('product', ''), 'a product that is on');
	pg_assert_same('blue', ws_ref_status_tone('task', 'doing'), 'a task under way');
	pg_assert_same('', ws_ref_status_tone('user_account', 'Manager'), 'a user has no status pill');
	pg_assert_same('', ws_ref_status_tone('order', 'unknown'), 'a code no map knows');
}

// The end text leaves the detail; a status with a tone becomes the pill, one
// without stays in the detail.
function test_workspace_hash_list_search_row()
{
	$order = ws_ref_search_row(array('meta' => 'Kodpen · ₺767,69', 'status' => 'Complete', 'end' => '₺767,69', 'tone' => 'teal'));

	pg_assert_same('Kodpen', $order['detail'], 'the total leaves the detail');
	pg_assert_same('₺767,69', $order['end'], 'the total is the end');
	pg_assert_same(array('label' => 'Complete', 'tone' => 'teal'), $order['status'], 'the status is a pill');

	$user = ws_ref_search_row(array('meta' => 'ayse@example.com', 'status' => 'Manager'));

	pg_assert_same('ayse@example.com · Manager', $user['detail'], 'a status with no tone stays in the detail');
	pg_assert_same('', $user['end'], 'no end');
	pg_assert_same(null, $user['status'], 'no pill');

	$task = ws_ref_search_row(array('meta' => '12.12.2026', 'status' => 'To do', 'end' => '12.12.2026', 'tone' => 'gray'));

	pg_assert_same('', $task['detail'], 'the due date is the end, not the detail too');
	pg_assert_same('12.12.2026', $task['end'], 'the due date');

	$page = ws_ref_search_row(array('meta' => '', 'status' => ''));

	pg_assert_same(array('detail' => '', 'end' => '', 'status' => null), $page, 'a page has nothing beside its name');
}

// ws_ref_search() hands each row the list's parts; the resolver gives the
// ends and tones of the kinds that have them; the action answers the
// grouped search only for the # list's words with no kind.
function test_workspace_hash_list_wiring()
{
	pg_assert_true(strpos(pg_test_function_source('ws_ref_search'), '+ ws_ref_search_row($ref)') !== false, 'each found row carries detail, end and status');

	$resolve = pg_test_function_source('ws_refs_resolve');

	foreach (array('order', 'product', 'invoice', 'erp_account', 'receipt', 'edoc', 'erp_quote', 'cart_quote', 'waybill', 'booking', 'task') as $kind) {
		pg_assert_true(strpos($resolve, "\$finish('" . $kind . "'") !== false, $kind . ' gives its end and tone');
	}

	$grouped = pg_test_function_source('ws_ref_search_grouped');

	pg_assert_true(strpos($grouped, 'ws_ref_types($viewer)') !== false, 'only the kinds the reader may tag');
	pg_assert_true(strpos($grouped, '< 2') !== false, 'two characters at least');

	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_true(strpos($actions, 'ws_ref_search_grouped($viewer') !== false, 'ws_ref_search answers the grouped search');
}
