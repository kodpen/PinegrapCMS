<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a payment reminder to many ERP accounts as a card of rows
 * (includes/workspace/bulk_reminders.php): who is written to and who is left
 * out with why, a run that is killed and carried on, and that only a person
 * sends them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');

// A scene over many accounts, none of them there at its start.
function pg_test_bulk_reminders_scene($scene)
{
	$lines = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/change_erp_reminder_run.php', '$GLOBALS["documents"] = array(); $GLOBALS["mailed"] = array(); ' . $scene))) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran['out'];
}

// One request over a shared database file; null where PHP cannot be started.
function pg_test_bulk_reminders_run($file, $ids, $dies = '')
{
	if (!function_exists('exec') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$rows = json_encode(array_map(function ($id) {
		return array($id, 'remind');
	}, $ids));
	$lines = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/bulk_orders_run.php', $file, $rows, $dies))) . ' 2>&1', $lines, $code);

	if ($dies !== '') {
		pg_assert_same(3, $code, implode("\n", $lines));

		return array();
	}

	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

function pg_test_bulk_reminders_card($ids)
{
	$spec = array('type' => 'erp_account', 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'field' => '', 'fields' => array(), 'rows' => array());

	foreach ($ids as $at => $id) {
		$spec['rows'][$at + 1] = array('id' => $id, 'action' => 'remind', 'fields' => array(array('name' => 'reminder', 'from' => null, 'to' => 1,
			'seen' => array('documents' => 'x', 'mailed' => 0, 'sums' => array(array('currency' => 'USD', 'open' => 10000, 'held' => 0, 'own' => 0, 'left' => 10000))))));
	}

	return $spec;
}

function pg_test_bulk_reminders_change($ids)
{
	return array('id' => 1, 'record_type' => 'erp_account', 'action' => 'bulk', 'record_id' => 0, 'requested_by' => 1, 'fields' => json_encode(pg_test_bulk_reminders_card($ids)), 'snapshot' => '{}');
}

function test_ws_bulk_reminders_is_told_from_a_change_of_fields()
{
	$fields = array('type' => 'erp_account', 'action' => 'update', 'operation' => 'set', 'field' => 'city', 'scope' => 'all');

	pg_assert_true(ws_bulk_work_is(pg_test_bulk_reminders_card(array(5))));
	pg_assert_true(ws_bulk_work_row_is(pg_test_bulk_reminders_change(array(5))));
	pg_assert_false(ws_bulk_work_is($fields), 'accounts\' fields stay a bulk change with an Undo');
	pg_assert_false(ws_bulk_work_row_is(array('record_type' => 'erp_account', 'action' => 'bulk', 'fields' => json_encode($fields))));
	pg_assert_false(ws_bulk_reminders_is(array('type' => 'order', 'operation' => 'run')));
}

function test_ws_bulk_reminders_only_a_person_sends()
{
	pg_assert_contains("(\$by_kind !== '') && (\$type === 'erp_account') && ws_bulk_work_row_is(\$change)", pg_test_function_source('ws_change_apply'), 'never by a job, a flow, an application or a tier');
	pg_assert_false(ws_bulk_work_leave_may(array(), pg_test_bulk_reminders_card(array(5))), 'nor by a leave to apply');
	pg_assert_true(ws_change_no_way_back(pg_test_bulk_reminders_change(array(5, 6)), ws_change_types()));
	pg_assert_same(3, ws_change_tier('erp_account', 'bulk', pg_test_bulk_reminders_card(array(5)), ws_change_types()));
}

function test_ws_bulk_reminders_every_overdue_account()
{
	$checked = pg_test_bulk_reminders_scene('many(1); many(2); many(3, array("email" => "")); many(4, array("overdue_notify_customer" => 0)); many(5, array("overdue_notify_customer" => 0)); many(6); $GLOBALS["mailed"][6] = time(); return bulk(array("scope" => "all"));');

	pg_assert_same(true, $checked['ok'], $checked['error']);
	pg_assert_same(array(2, 1), array_column($checked['spec']['rows'], 'id'), 'the longest overdue first');
	pg_assert_same(array(1, 2), array_keys($checked['spec']['rows']));
	pg_assert_same(2, $checked['matched']);
	pg_assert_same(6, count($checked['sample']), 'the others are told');
	pg_assert_contains('200.00 USD', $checked['sample'][0]['to']);

	$left = array_column(array_slice($checked['sample'], 2), 'to', 'label');
	ksort($left);
	pg_assert_same(array('Account 3', 'Account 4', 'Account 5', 'Account 6'), array_keys($left));
	pg_assert_contains('has no e-mail address', $left['Account 3']);
	pg_assert_contains('does not receive reminder', $left['Account 4']);
	pg_assert_contains('already e-mailed to this account today', $left['Account 6']);

	$confirm = ws_bulk_reminders_confirm($checked, 2);
	pg_assert_contains(' 2 account', $confirm);
	pg_assert_contains('4 account', $confirm);
	pg_assert_contains('2 × ' . $left['Account 4'], $confirm);
	pg_assert_same('', ws_bulk_reminders_confirm($checked, 0));
	pg_assert_true(ws_bulk_reminders_confirm($checked, 1) !== '', 'one row left is asked about too');
	pg_assert_true(strpos(json_encode($checked), 'example.test') === false, 'no address on the card');
}

function test_ws_bulk_reminders_a_cut_list_is_told()
{
	$checked = pg_test_bulk_reminders_scene('for ($id = 1; $id <= 203; $id++) { many($id, ($id > 201) ? array("email" => "") : array()); } $all = bulk(array("scope" => "all")); $GLOBALS["documents"] = array(); return array($all, bulk(array("ids" => range(1, 201))));');
	$last = array_slice($checked[0]['sample'], -1)[0];

	pg_assert_same(200, count($checked[0]['spec']['rows']), 'those it can go to come before the others');
	pg_assert_same(array(201, 2), array($checked[0]['spec']['rows'][1]['id'], $checked[0]['spec']['rows'][200]['id']));
	pg_assert_same(array('refused', 3), array($last['state'], $last['count']));
	pg_assert_contains('3 account', ws_bulk_reminders_confirm($checked[0], 200));
	pg_assert_same(false, $checked[1]['ok']);
	pg_assert_contains('201', $checked[1]['error']);
}

function test_ws_bulk_reminders_named_accounts()
{
	$out = pg_test_bulk_reminders_scene('many(1); many(2); many(3, array("email" => "")); return array(bulk(array("ids" => "2,3")), bulk(array("scope" => "ids", "ids" => array(1, 99))), bulk(array("ids" => array(3))), bulk(array()), bulk(array("scope" => "search", "search" => "a")), bulk(array("scope" => "all", "value" => "invoice")), bulk(array("scope" => "all", "value" => array("remind"))), bulk(array("scope" => "all", "action" => "delete")));');

	pg_assert_same(array(2), array_column($out[0]['spec']['rows'], 'id'));
	pg_assert_same('refused', $out[0]['sample'][1]['state']);
	pg_assert_contains('99', $out[1]['error']);

	foreach (array_slice($out, 1) as $index => $checked) {
		pg_assert_same(false, $checked['ok'], (string) $index);
		pg_assert_true($checked['error'] !== '', (string) $index);
	}

	$none = pg_test_bulk_reminders_scene('return bulk(array("scope" => "all"));');
	pg_assert_contains('No account has an overdue', $none['error']);
	$off = pg_test_bulk_reminders_scene('/* off */ many(1); return bulk(array("scope" => "all"));');
	pg_assert_contains('ERP module is off', $off['error']);
}

function test_ws_bulk_reminders_each_account_once()
{
	$file = tempnam(sys_get_temp_dir(), 'pgbr');
	unlink($file);
	$ran = pg_test_bulk_reminders_run($file, array(12, 13, 66, 14));

	if ($ran === null) {
		return;
	}

	pg_assert_same('applied', $ran['status']);
	pg_assert_same(array('12:remind', '14:remind'), $ran['did'], 'a row that fails holds no other');
	pg_assert_same(array('failed', 'No stock.'), $ran['rows'][2]);
	pg_assert_same('failed', $ran['rows'][3][0], 'an account the person may not change');
	unlink($file);
}

function test_ws_bulk_reminders_killed_run_mails_nobody_twice()
{
	foreach (array('after:14:remind' => array('done', array('12:remind', '14:remind', '15:remind')), 'before:14:remind' => array('lost', array('12:remind', '15:remind'))) as $dies => $want) {
		$file = tempnam(sys_get_temp_dir(), 'pgbr');
		unlink($file);

		if (pg_test_bulk_reminders_run($file, array(12, 14, 15), $dies) === null) {
			return;
		}

		$ran = pg_test_bulk_reminders_run($file, array(12, 14, 15));
		pg_assert_same($want[1], $ran['did'], $dies);
		pg_assert_same($want[0], $ran['rows'][2][0], $dies);
		pg_assert_same('applied', $ran['status'], $dies);
		unlink($file);
	}
}

function test_ws_bulk_reminders_shown_to_readers()
{
	$spec = pg_test_bulk_reminders_card(array(5, 6));
	$change = pg_test_bulk_reminders_change(array(5, 6));
	$rows = array(array('row' => 1, 'state' => ''), array('row' => 2, 'state' => 'done'), array('row' => 0, 'state' => 'refused'));
	$shown = ws_bulk_reminders_rows_for(array('id' => 1, 'role' => 0, 'erp' => true), $change, $spec, $rows, true);

	pg_assert_same(3, count($shown));
	pg_assert_same(ws_erp_reminder_warning(), $shown[0]['asks'] ?? '');
	pg_assert_false(isset($shown[1]['asks']) || isset($shown[2]['asks']));
	pg_assert_same(array(), ws_bulk_reminders_rows_for(array('id' => 2, 'role' => 3), $change, $spec, $rows, false), 'nothing without the ERP right');

	// The money's words are the ERP's, which reads its currencies: a process of its own.
	list($told, $short) = pg_test_bulk_reminders_scene('many(1); many(2, array(), array("currency" => "EUR")); many(3); $spec = bulk(array("scope" => "all"))["spec"]; return array(ws_bulk_reminders_summary($spec), ws_bulk_reminders_summary($spec, false));');
	pg_assert_contains('200.00 EUR, 400.00 USD', $told);
	pg_assert_contains('3 account', $short);
	pg_assert_true(strpos($short, '.00') === false, 'no amount for readers who may not open accounts');
}

function test_ws_bulk_reminders_corrected_row_leaves_the_card()
{
	$lines = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/change_twins_run.php', 'reminders'))) . ' 2>&1', $lines);
	$ran = json_decode((string) substr((string) strstr(implode("\n", $lines), '@@RESULT@@'), 10), true);

	pg_assert_true(is_array($ran), implode("\n", $lines));
	pg_assert_same(array(2, 3), $ran['rows'], 'the account proposed again leaves, whatever its count was');
	pg_assert_same(array('pending', 'pending'), array_slice($ran['stands'], 1), 'a change of its fields is another thing');
}

function test_ws_bulk_reminders_refusal_and_guide()
{
	$bulk = array('type' => 'erp_account', 'operation' => 'run', 'value' => 'remind');

	pg_assert_true(ws_bulk_work_refusal($bulk + array('scope' => 'all'), array(), array()) !== '', 'without erp:read');
	pg_assert_same('', ws_bulk_work_refusal($bulk + array('scope' => 'all'), array(), array('erp:read')));
	pg_assert_true(ws_bulk_work_refusal($bulk + array('ids' => '5,6'), array('erp_account:5'), array('erp:read')) !== '', 'an id it did not read');
	pg_assert_same('', ws_bulk_work_refusal($bulk + array('ids' => array(5)), array('erp_account:5'), array('erp:read')));
	pg_assert_contains("\$has('erp_account') ? ws_bulk_reminders_guide()", pg_test_function_source('ws_bulk_guide'));
	pg_assert_contains('value remind', ws_bulk_reminders_guide());
	pg_assert_contains('two named ones as well, is one call', ws_bulk_reminders_guide());
	pg_assert_contains('Leave no account out on your own judgement', ws_bulk_reminders_guide());
	pg_assert_contains('erp_account: remind.', pg_test_function_source('ws_bulk_ai_tool'), 'the tool names it with no kind told');
	pg_assert_contains('are one propose_bulk_change (operation run, value remind)', pg_test_function_source('ws_ai_changes_guide'));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reach.php');
	$page = array('type' => 'erp_account', 'ids' => array(5, 6), 'query' => null, 'total' => 40);
	pg_assert_same($page, ws_bulk_page_named(array('bulk_pages' => array($page)), $bulk + array('ids' => '5,6')), 'a cut search is told');
	pg_assert_same(null, ws_bulk_page_named(array('bulk_pages' => array($page)), $bulk + array('ids' => '5,6', 'scope' => 'all')));
}
