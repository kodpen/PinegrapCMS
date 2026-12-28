<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the payment reminder of one ERP account as a change
 * (includes/workspace/change_erp_reminder.php): the card says what the mail
 * says, a person sends it, and it goes once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _workspace_erp_reminder_run($scene)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_erp_reminder_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

function test_workspace_erp_reminder_is_a_persons_press()
{
	$types = pg_test_ws_change_types();
	$kind = $types['erp_account'];

	pg_assert_same(array('update', 'create', 'remind'), $kind['actions']);
	pg_assert_true(ws_change_document_is('erp_account', 'remind'), 'no way back, applied alone and by a person');
	pg_assert_false(ws_change_document_is('erp_account', 'update'));
	pg_assert_same(3, ws_change_tier('erp_account', 'remind', array(), $types));
	pg_assert_same(array(), ws_change_fields_for($kind, 'remind'), 'it takes no value of an assistant\'s');
	pg_assert_true(is_array(ws_change_field($kind, 'reminder')), 'its item is known when it is applied');
	pg_assert_true(ws_change_no_way_back(array('record_type' => 'erp_account', 'action' => 'remind', 'fields' => '[]'), $types));
	pg_assert_same(array('remind'), array_keys(ws_erp_reminder_words()));
	pg_assert_contains('ws_change_document_is(', pg_test_function_source('ws_change_apply'), 'a job never applies one');
}

function test_workspace_erp_reminder_card_says_what_the_mail_says()
{
	$ran = _workspace_erp_reminder_run('$GLOBALS["documents"][0] = document(1, 10000, array("money_left" => 6000, "money_held" => 4000)); $GLOBALS["documents"][1]["money_held"] = 4000;
		$card = card(); $shown = shown($card); $sent = press($card); return array($shown, $sent, mails(), shown($card));');
	list($shown, $sent, $mails, $after) = $ran['out'];

	pg_assert_same(array('Overdue sales invoices: 2', 'Overdue total: 125.50 USD', 'Unallocated: 40.00 USD', 'Still to pay: 85.50 USD', 'Last reminder: None yet'), $shown);
	pg_assert_same(true, $sent['ok'], $sent['error']);
	pg_assert_same(1, count($mails));
	pg_assert_same('buyer@example.test', $mails[0]['to']);

	foreach (array('INV-1', 'INV-2', 'Total outstanding: 125.50 USD', '40.00 USD', '85.50 USD') as $said) {
		pg_assert_contains($said, $mails[0]['body']);
	}

	pg_assert_true(strpos($mails[0]['body'], 'second reminder') === false, 'it is no notice of the run\'s');
	pg_assert_same($shown, $after, 'the card keeps what it said once the mail is gone');
	pg_assert_contains('candidates 5 true', implode("\n", array_filter($ran['did'], 'is_string')), 'under the threshold and announced ones too');
	pg_assert_same(array('claim erp_overdue_job', 'stamp', 'release erp_overdue_job'), array_values(array_filter($ran['did'], function ($what) {
		return is_string($what) && preg_match('/^(claim|stamp|release)/', $what);
	})), 'the run waits while it goes');
}

function test_workspace_erp_reminder_sums_each_currency_apart()
{
	$ran = _workspace_erp_reminder_run('$GLOBALS["documents"][] = document(3, 700, array("currency" => "EUR", "own_debt" => 200, "money_left" => 500)); return shown(card());');

	pg_assert_same(array('Overdue sales invoices: 3', 'Overdue total: 125.50 USD', 'Overdue total: 7.00 EUR', 'We owe, due: 2.00 EUR', 'Still to pay: 5.00 EUR', 'Last reminder: None yet'), $ran['out']);
}

// A card in a channel is read by people who may not see the account.
function test_workspace_erp_reminder_shows_no_address()
{
	$ran = _workspace_erp_reminder_run('return array(card(), ws_erp_reminder_rows(card()), ws_erp_reminder_warning());');
	$said = json_encode($ran['out']);

	foreach (array('buyer@example.test', '555', 'shop@example.test') as $private) {
		pg_assert_true(strpos($said, $private) === false, $private);
	}
}

function test_workspace_erp_reminder_goes_once()
{
	$ran = _workspace_erp_reminder_run('$first = card(); $second = card(); return array(press($first)["ok"], press($second), ws_erp_reminder_read(5)["key"], count(mails()));');
	pg_assert_same(true, $ran['out'][0]);
	pg_assert_same(false, $ran['out'][1]['ok']);
	pg_assert_contains('already e-mailed to this account today', $ran['out'][1]['error']);
	pg_assert_same(array('already', 1), array_slice($ran['out'], 2));

	// The run mailed it on an earlier day than today, after the card.
	$ran = _workspace_erp_reminder_run('$card = card(); $GLOBALS["mailed"] = time() - 86400 * 2; return array(press($card)["error"], count(mails()));');
	pg_assert_contains('after this was proposed', $ran['out'][0]);
	pg_assert_same(0, $ran['out'][1]);

	$ran = _workspace_erp_reminder_run('$GLOBALS["mailed"] = strtotime("yesterday 23:59"); $card = card(); return array(shown($card), press($card)["ok"]);');
	pg_assert_contains('Last reminder: ' . date('Y-m-d', strtotime('yesterday')), implode("\n", $ran['out'][0]));
	pg_assert_same(true, $ran['out'][1], 'the next day it goes');
}

function test_workspace_erp_reminder_changed_figures_are_not_mailed()
{
	foreach (array('$GLOBALS["documents"][0]["open"] = 9000;', 'array_pop($GLOBALS["documents"]);', '$GLOBALS["documents"][1]["money_left"] = 1;') as $change) {
		$ran = _workspace_erp_reminder_run('$card = card(); ' . $change . ' return array(press($card)["error"], count(mails()));');
		pg_assert_contains('changed after this was proposed', $ran['out'][0], $change);
		pg_assert_same(0, $ran['out'][1], $change);
	}

	$ran = _workspace_erp_reminder_run('return array(press(array())["error"], count(mails()));');
	pg_assert_same(0, $ran['out'][1], 'nor a card that kept no figures');
}

function test_workspace_erp_reminder_says_what_stands_in_the_way()
{
	$scenes = array(
		'/* off */' => 'ERP module is off',
		'$GLOBALS["site"]["ready"] = false;' => 'run the update',
		'$GLOBALS["site"]["sender"] = "";' => 'no e-mail address to send from',
		'$GLOBALS["account"] = null;' => 'could not be found',
		'$GLOBALS["account"]["overdue_notify_customer"] = "0";' => 'does not receive reminder',
		'$GLOBALS["account"]["email"] = " ";' => 'has no e-mail address',
		'$GLOBALS["account"]["email"] = "not an address";' => 'has no e-mail address',
		'$GLOBALS["mailed"] = time();' => 'already e-mailed to this account today',
		'$GLOBALS["documents"] = array();' => 'This account has no overdue sales invoice.',
		'$GLOBALS["documents"] = array(document(1, 500, array("money_left" => 0, "money_used" => 500, "money_held" => 500, "phase" => "covered")));' => 'Invoice INV-1: covered by the unallocated money on the account (5.00 USD).',
	);

	foreach ($scenes as $scene => $why) {
		$ran = _workspace_erp_reminder_run($scene . ' return array(ws_erp_reminder_read(5)["why"], ws_erp_reminder_fill(array("id" => 5), array()), press(array())["ok"], count(mails()));');
		pg_assert_contains($why, $ran['out'][0], $scene);
		pg_assert_same(array(array(), false, 0), array_slice($ran['out'], 1), $scene);
	}
}

function test_workspace_erp_reminder_a_failed_mail_and_a_busy_run_are_told()
{
	$ran = _workspace_erp_reminder_run('$GLOBALS["site"]["refuse"] = true; return press(card());');
	pg_assert_same('The e-mail could not be sent.', $ran['out']['error']);
	pg_assert_true(!in_array('stamp', $ran['did'], true), 'nothing says it went');
	pg_assert_true(in_array('release erp_overdue_job', $ran['did'], true));

	$ran = _workspace_erp_reminder_run('$GLOBALS["site"]["locked"] = true; $said = press(card()); return array($said, count(mails()));');
	pg_assert_contains('being sent right now', $ran['out'][0]['error']);
	pg_assert_same(0, $ran['out'][1]);
	pg_assert_true(!in_array('release erp_overdue_job', $ran['did'], true), 'another\'s lock is left alone');
}

function test_workspace_erp_reminder_warns_and_says_the_site_sends_none()
{
	$ran = _workspace_erp_reminder_run('return ws_erp_reminder_warning();');
	pg_assert_contains('is not taken back', $ran['out']);
	pg_assert_contains('automatic reminders are off', $ran['out']);

	$ran = _workspace_erp_reminder_run('/* automatic */ return ws_erp_reminder_warning();');
	pg_assert_true(strpos($ran['out'], 'automatic reminders') === false);
}

// Reaches lang() through a variable, where tools/check_lang.php cannot see it.
function test_workspace_erp_reminder_decision_is_translated()
{
	$known = (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/a.json'), true);
	pg_assert_true(isset($known[ws_erp_reminder_words()['remind'][2]]));
}
