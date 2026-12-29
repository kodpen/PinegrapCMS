<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a sales invoice as a kind of change
 * (includes/workspace/change_erp_invoice.php): who applies one, what stands
 * in the way of each action and which earlier step ends it, that the amounts
 * of the card are the invoice's own, that nothing is issued or e-mailed
 * twice, and what the card says about taking it back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What a scene returned, and what was done meanwhile without the log.
function workspace_change_erp_invoice_test_run($scene)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_erp_invoice_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

function test_workspace_change_erp_invoice_is_a_persons_press()
{
	$types = pg_test_ws_change_types();
	$kind = $types['erp_invoice'];

	pg_assert_same(array('create', 'issue', 'edocument', 'email', 'payment'), $kind['actions']);

	foreach (array('issue', 'edocument', 'email', 'payment') as $action) {
		pg_assert_true(ws_change_document_is('erp_invoice', $action), $action . ' is a person\'s press');
		pg_assert_same(3, ws_change_tier('erp_invoice', $action, array(), $types), $action . ' is tier 3');
	}

	pg_assert_same(false, ws_change_document_is('erp_invoice', 'create'), 'a draft is deleted on its own screen');
	pg_assert_same(false, ws_change_document_is('erp_quote', 'create'), 'another kind is not asked');
	pg_assert_same(array_keys(ws_erp_invoice_words()), $kind['actions'], 'every action has its words');
	pg_assert_same(array(), array_diff(array_keys(ws_change_fields_for($kind, 'issue')), array('total')), 'issuing takes no value of its own');
}

function test_workspace_change_erp_invoice_amounts_are_the_invoices_own()
{
	$ran = workspace_change_erp_invoice_test_run('$card = card("issue"); return array($card["fields"][0]["to"], erp_manual_lines_build($GLOBALS["lines"], 1, "sales")["totals"]["grand_total"]);');

	// 99.99 less 7% is 92.99, its 18% 16.74; 39.98 and its 8% 3.20.
	pg_assert_same(array(15291, 15291), $ran['out']);

	$built = 'erp_manual_lines_build(';
	pg_assert_contains($built, pg_test_function_source('ws_erp_invoice_built'));
	pg_assert_contains($built, pg_test_function_source('erp_invoice_draft_save'), 'the draft is worked out by the same function');
	pg_assert_contains($built, pg_test_function_source('erp_invoice_issue'), 'and so is the invoice');
}

function test_workspace_change_erp_invoice_is_issued_once()
{
	// The second card, pressed after the first.
	$ran = workspace_change_erp_invoice_test_run('$a = card("issue"); $b = card("issue"); return array(press($a), press($b));');
	pg_assert_same(array('numbered', 'Only a draft can be issued.'), $ran['out']);
	pg_assert_same(array('number'), $ran['did'], 'one number is taken');

	// Two at once: the one that waited for the row finds it issued.
	$ran = workspace_change_erp_invoice_test_run('$GLOBALS["at_lock"] = function () { $GLOBALS["invoice"]["status"] = "issued"; }; return press(card("issue"));');
	pg_assert_same('Only a draft can be issued.', $ran['out']);
	pg_assert_same(array(), $ran['did'], 'no number is taken');

	$issue = pg_test_function_source('erp_invoice_issue');
	$at = array_map(function ($text) use ($issue) { return (int) strpos($issue, $text); }, array('erp_tx_begin()', 'FOR UPDATE', "!== 'draft'", 'erp_invoice_draft_digest(', 'erp_next_number(', "AND status = 'draft'", 'erp_tx_commit()'));
	$sorted = $at;
	sort($sorted);
	pg_assert_true(($at[0] > 0) && ($at === $sorted), 'the row is locked, read and judged before a number is taken');
}

function test_workspace_change_erp_invoice_changed_draft_is_not_issued()
{
	$moved = 'The draft changed after this was proposed';

	foreach (array('$GLOBALS["lines"][0]["unit_price"] = 9999;', '$GLOBALS["invoice"]["notes"] = "Other";', 'array_pop($GLOBALS["lines"]);') as $change) {
		$before = workspace_change_erp_invoice_test_run('$card = card("issue"); ' . $change . ' return press($card);');
		pg_assert_contains($moved, $before['out'], $change);
		$during = workspace_change_erp_invoice_test_run('$card = card("issue"); $GLOBALS["at_lock"] = function () { ' . $change . ' }; return press($card);');
		pg_assert_contains($moved, $during['out'], $change . ' while the press waits');
		pg_assert_same(array(array(), array()), array($before['did'], $during['did']), 'no number is taken');
	}

	// A step that issues what an earlier one wrote is held to what it wrote.
	$step = array('action' => 'issue', 'fields' => '[]');
	$now = array(array('name' => 'total', 'to' => 5, 'seen' => array('draft' => 'b')));
	pg_assert_same('', ws_erp_invoice_step_moved($step, array('seen' => 'b'), $now));
	pg_assert_true(ws_erp_invoice_step_moved($step, array('seen' => 'a'), $now) !== '');
	pg_assert_same('', ws_erp_invoice_step_moved(array('fields' => json_encode($now)) + $step, array('seen' => 'a'), $now), 'the card shows the draft as it is by now');
	pg_assert_same('', ws_erp_invoice_step_moved(array('action' => 'email') + $step, array('seen' => 'a'), $now));
}

function test_workspace_change_erp_invoice_what_stands_in_the_way()
{
	$cases = array(
		array('issue', '', '', ''),
		array('email', '', 'A draft is not a document yet; issue it first.', 'not_issued'),
		array('edocument', '$GLOBALS["site"]["provider"] = "x";', 'A draft is not a document yet; issue it first.', 'not_issued'),
		array('edocument', '', 'No e-document provider is selected on the E-Invoice card of the accounting settings.', ''),
		array('issue', '$GLOBALS["invoice"]["status"] = "issued";', 'Only a draft can be issued.', 'already'),
		array('issue', '$GLOBALS["invoice"]["status"] = "cancelled";', 'Only a draft can be issued.', ''),
		array('issue', '$GLOBALS["invoice"]["direction"] = "purchase";', 'Only a sales invoice is issued, sent or e-mailed from here; the others have their own screens.', ''),
		array('issue', '$GLOBALS["invoice"]["doc_type"] = "return";', 'Only a sales invoice is issued, sent or e-mailed from here; the others have their own screens.', ''),
		array('issue', '$GLOBALS["account"]["status"] = "passive";', 'That account is passive. Make it active before invoicing it.', ''),
		array('issue', '$GLOBALS["invoice"]["due_date"] = "2026-11-01";', 'The invoice cannot fall due before its date.', ''),
		array('issue', '$GLOBALS["lines"][1]["unit_price"] = 0;', 'A line of this invoice has a price of 0, which the invoice\'s own screen asks about: issue it there.', ''),
		array('issue', '$GLOBALS["lines"] = array();', 'Enter at least one line.', ''),
		array('issue', '$GLOBALS["site"]["lock"] = "Closed month.";', 'Closed month.', ''),
		array('issue', '$GLOBALS["site"]["series"] = "";', 'No invoice series is set.', ''),
		array('issue', '$GLOBALS["site"]["credit"] = "Past the limit.";', 'Past the limit.', ''),
		array('issue', '$GLOBALS["site"]["off"] = true;', 'The ERP module is off.', ''),
		array('edocument', '$GLOBALS["site"]["provider"] = "x"; $GLOBALS["invoice"]["status"] = "issued"; $GLOBALS["invoice"]["edoc_status"] = "sent";', 'Already sent.', 'already'),
		array('edocument', '$GLOBALS["site"]["provider"] = "x"; $GLOBALS["invoice"]["status"] = "issued"; $GLOBALS["site"]["lost"] = true;', 'The last send of this invoice ended without an answer, so the document may already be at the e-document provider. Look there first; when it is not there, send it on the invoice\'s own screen.', ''),
		array('email', '$GLOBALS["invoice"]["status"] = "issued"; $GLOBALS["account"]["email"] = "";', 'No address.', ''),
	);
	$scene = '$out = array(); $kept = array($GLOBALS["invoice"], $GLOBALS["lines"], $GLOBALS["account"], $GLOBALS["site"]);';

	foreach ($cases as $case) {
		$scene .= ' list($GLOBALS["invoice"], $GLOBALS["lines"], $GLOBALS["account"], $GLOBALS["site"]) = $kept; ' . $case[1]
			. ' $read = ws_erp_invoice_read("' . $case[0] . '", 4); $out[] = array($read["why"], $read["key"]);';
	}

	$out = workspace_change_erp_invoice_test_run($scene . ' return $out;')['out'];

	foreach ($cases as $index => $case) {
		pg_assert_same(array($case[2], $case[3]), $out[$index], $case[0] . ' ' . $case[1]);
	}

	$lifts = pg_test_ws_change_types()['erp_invoice']['lifts'];
	pg_assert_same(array('issue' => array('not_issued' => true)), $lifts, 'an earlier step that issues ends the one refusal');
}

function test_workspace_change_erp_invoice_is_mailed_once()
{
	$issued = '$GLOBALS["invoice"]["status"] = "issued"; ';

	$ran = workspace_change_erp_invoice_test_run($issued . '$a = card("email", array("subject" => "Hi")); $b = card("email"); return array(press($a), press($b));');
	pg_assert_same('The invoice was e-mailed.', $ran['out'][0][0]);
	pg_assert_contains('was e-mailed after this was proposed', $ran['out'][1]);
	pg_assert_same(array('GET_LOCK', 'mail buyer@example.test Hi', 'RELEASE_LOCK'), array_slice($ran['did'], 0, 3), 'to the account\'s address, under the lock');
	pg_assert_same(1, count(preg_grep('/^mail /', $ran['did'])));

	// Another press sent it between the card's check and the lock.
	$ran = workspace_change_erp_invoice_test_run($issued . '$GLOBALS["mails"][] = array("id" => 7, "status" => "sent", "mode" => "manual", "to_address" => ""); return ws_erp_invoice_email(4, 9, array(), 0)["error"];');
	pg_assert_contains('was e-mailed after this was proposed', $ran['out']);
	pg_assert_same(array('GET_LOCK', 'RELEASE_LOCK'), $ran['did']);

	$ran = workspace_change_erp_invoice_test_run($issued . '$GLOBALS["site"]["mail_locked"] = true; return press(card("email"));');
	pg_assert_same('Somebody else is sending this invoice right now.', $ran['out']);

	$ran = workspace_change_erp_invoice_test_run($issued . '$card = card("email"); $GLOBALS["account"]["email"] = "other@example.test"; return press($card);');
	pg_assert_contains('address changed', $ran['out']);

	// The site's own e-mail counts: a chain takes the step for done.
	$ran = workspace_change_erp_invoice_test_run($issued . '$GLOBALS["mails"][] = array("id" => 1, "status" => "sent", "mode" => "auto"); $read = ws_erp_invoice_read("email", 4); $GLOBALS["mails"][0]["status"] = "failed"; return array($read["key"], ws_erp_invoice_read("email", 4)["why"]);');
	pg_assert_same(array('already', ''), $ran['out'], 'one that failed does not');

	$ran = workspace_change_erp_invoice_test_run($issued . 'return ws_erp_invoice_check("email", $GLOBALS["invoice"], array("message" => "See <#order:5>"));');
	pg_assert_contains('without tags', $ran['out']);
}

function test_workspace_change_erp_invoice_document_waits_at_the_provider()
{
	$ready = '$GLOBALS["site"]["provider"] = "x"; $GLOBALS["invoice"]["status"] = "issued"; ';

	$ran = workspace_change_erp_invoice_test_run($ready . 'return array(press(card("edocument")), press(card("edocument")));');
	pg_assert_same(array(array('Sent.'), 'Already sent.'), $ran['out']);
	pg_assert_same(1, count(array_keys($ran['did'], 'sent')));

	$ran = workspace_change_erp_invoice_test_run($ready . '$GLOBALS["site"]["send"] = "created"; return array(press(card("edocument")), press(card("edocument")));');
	pg_assert_contains('waits as a draft at the provider', $ran['out'][0]);
	pg_assert_same(array('sent', 'handed over'), array_slice($ran['did'], 0, 2), 'the second press hands the same document over');
}

function test_workspace_change_erp_invoice_tells_the_truth_about_undoing()
{
	$row = 'array("action" => $action, "record_id" => 4, "fields" => "[]")';
	$ran = workspace_change_erp_invoice_test_run('$out = array(); foreach (array("create", "issue", "email") as $action) { $out[] = ws_erp_invoice_warning(' . $row . '); }
		$GLOBALS["site"]["auto"] = true; $action = "issue"; $out[] = ws_erp_invoice_warning(' . $row . '); $GLOBALS["site"]["provider"] = "x"; $out[] = ws_erp_invoice_warning(' . $row . '); $action = "edocument"; $out[] = ws_erp_invoice_mails_itself(' . $row . ');
		$GLOBALS["account"]["invoice_mail"] = 0; $GLOBALS["site"]["provider"] = ""; $action = "issue"; $out[] = ws_erp_invoice_mails_itself(' . $row . '); return $out;');

	pg_assert_contains('it has no number', $ran['out'][0]);
	pg_assert_same('invoice has no way back.', $ran['out'][1]);
	pg_assert_contains('is not taken back', $ran['out'][2]);
	pg_assert_contains('e-mails it to buyer@example.test by itself', $ran['out'][3], 'the site\'s own e-mail is told');
	pg_assert_same('invoice has no way back.', $ran['out'][4], 'none while an e-document is waited for');
	pg_assert_same(array('', ''), array_slice($ran['out'], 5), 'nor to an account that takes none');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
	$lasting = array();

	foreach (array('create', 'issue', 'edocument', 'email', 'payment') as $action) {
		$lasting[$action] = ws_change_no_way_back(array('record_type' => 'erp_invoice', 'action' => $action, 'fields' => '[]'), pg_test_ws_change_types());
	}

	pg_assert_same(array('create' => false, 'issue' => true, 'edocument' => true, 'email' => true, 'payment' => false), $lasting);
}

// A press runs in a request that has not opened the invoice's screen.
function test_workspace_change_erp_invoice_loads_what_it_calls()
{
	$issue = pg_test_function_source('ws_erp_invoice_issue');
	pg_assert_contains("/includes/erp/hours_list.php'", $issue);
	pg_assert_contains("/includes/erp/stock_measure.php'", $issue);
	pg_assert_contains('ws_change_erp_price_load()', pg_test_function_source('ws_change_erp_quote_data'), 'the lines of a draft');
}

// These reach lang() through a variable, where tools/check_lang.php cannot
// see them.
function test_workspace_change_erp_invoice_sentences_are_translated()
{
	preg_match_all('/\'(\{var:1\} was|The e-document of|Invoice \{var:1\})[^\n]*?\.\'/', pg_test_function_source('ws_erp_invoice_words') . pg_test_function_source('ws_change_write_erp_invoice'), $found);
	$known = array();

	foreach (array('_', 'i', 't') as $shard) {
		$known += (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/' . $shard . '.json'), true);
	}

	pg_assert_same(6, count($found[0]), 'three decisions and three log lines');

	foreach ($found[0] as $text) {
		$text = stripslashes(trim($text, "'"));
		pg_assert_true(isset($known[$text]), $text);
	}
}

function test_workspace_change_erp_invoice_email_names_no_stored_address()
{
	$ran = workspace_change_erp_invoice_test_run('$GLOBALS["invoice"]["status"] = "issued"; $out = array();
		foreach (array("buyer.example.test", "", "buyer@example.test") as $email) { $GLOBALS["account"]["email"] = $email; $out[] = ws_erp_invoice_read(4, "email")["why"]; }
		return $out;');

	pg_assert_contains('cannot be used', $ran['out'][0], 'one that is no address');
	pg_assert_same(false, strpos($ran['out'][0], 'buyer'), 'the stored one is not repeated');
	pg_assert_same('No address.', $ran['out'][1]);
	pg_assert_same('', $ran['out'][2]);
}

function test_workspace_change_erp_invoice_email_recipient_is_a_contact_value()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
	pg_assert_true(ws_contact_value_told('erp_invoice', 'to', array('a@example.test, b@example.test')));
}
