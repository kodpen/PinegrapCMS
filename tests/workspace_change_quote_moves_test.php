<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A sales quote marked, opened again and e-mailed by a proposed change
 * (includes/workspace/change_quote_moves.php): the address is the person's
 * at the press and stands in no answer, the e-mail goes once, and the card
 * says what each does. The real functions run in a process of their own;
 * the quote and the sender are the test's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/function_text.php');

// Runs $scene with quote 30 of an account with an address of its own and one for invoices.
function workspace_change_quote_moves_test_run($scene)
{
	$code = '';

	foreach (array('quotes.php' => array('erp_quote_state', 'erp_quote_status_refusal', 'erp_quote_invoice_refusal', 'erp_quote_mail_refusal'), 'mail.php' => array('erp_mail_paper_recipient', 'erp_mail_addresses')) as $file => $names) {
		foreach ($names as $name) {
			$code .= pg_test_function_text('includes/erp/' . $file, $name) . "\n";
		}
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . $code . <<<'PHP'
$quote = array('id' => 30, 'full_number' => 'TKL-30', 'status' => 'open', 'valid_until' => '2999-01-01', 'invoice_id' => 0, 'invoice_status' => '', 'account_email' => 'info@example.com', 'invoice_email' => 'books@example.com');
$did = array();
$mails = array();
$sends = array('success' => true, 'error' => '');
$signed = null;
define('ERP_QUOTE_VALID_DAYS', 30);
define('ERP_MAIL_MAX_RECIPIENTS', 5);
function pg_email_list_spelling($text) { return $text; }
function pg_privacy_shown_address($address) { return $address; }
function lang($text) { if (!is_array($text)) { return $text; } $out = $text['string']; foreach ((array) $text['vars'] as $i => $var) { $out = str_replace('{var:' . ($i + 1) . '}', $var, $out); } return $out; }
function h($text) { return htmlspecialchars((string) $text); }
function ws_change_erp_quote_load() { return true; }
function erp_quote($id) { return ($id === 30) ? $GLOBALS['quote'] : null; }
function erp_quote_statuses() { return array('open' => array('Open'), 'accepted' => array('Accepted'), 'rejected' => array('Rejected')); }
function erp_mail_ready() { return true; }
function erp_reconciliation_sender() { return 'store@example.com'; }
function erp_quote_links_ready() { return true; }
function erp_signature($type, $id) { return $GLOBALS['signed']; }
function erp_quote_mail_defaults($quote) { return array('to' => 'books@example.com', 'subject' => 'Your quote', 'message' => "Hello\nthere"); }
function erp_quote_set_status($id, $to, $user) { $GLOBALS['did'][] = "$id $to by $user"; return array('success' => true, 'error' => ''); }
function erp_quote_mail_send_linked($id, $to, $subject, $message, $user, $link) {
	$GLOBALS['did'][] = "$id > $to [$subject|$message] " . ($link ? 'link' : 'plain');
	$GLOBALS['mails'][] = array('status' => $GLOBALS['sends']['success'] ? 'sent' : 'failed', 'created_at' => 200);
	return $GLOBALS['sends'];
}
function ws_customer_date_text($date) { return 'on ' . $date; }
function ws_change_log($text) { $GLOBALS['did'][] = $text; }
function db_value($sql) { if (preg_match('/(GET|RELEASE)_LOCK/', $sql, $m)) { $GLOBALS['did'][] = $m[1]; } return 1; }
function db_items($sql) { return $GLOBALS['before'] ?? array(); }
function db_item($sql) {
	preg_match("/created_at > '([0-9]+)'/", $sql, $m);
	$left = array_filter($GLOBALS['mails'], function ($mail) use ($m) { return ($mail['status'] !== 'failed') && ($mail['created_at'] > (int) $m[1]); });
	return $left ? end($left) : null;
}
require $pg_dir . '/includes/workspace/change_choices.php';
require $pg_dir . '/includes/workspace/change_quote_moves.php';
$choices = array(
	'to' => array('form' => 'text', 'actions' => array('email'), 'file' => 'change_quote_moves.php', 'label' => 'Recipient e-mail', 'shows' => 'ws_quote_to_shows', 'refuses' => 'ws_quote_to_refusal'),
	'guest_link' => array('form' => 'switch', 'actions' => array('email'), 'file' => 'change_quote_moves.php', 'label' => 'Link', 'shows' => 'ws_quote_link_shows', 'said' => 'ws_quote_link_said'),
);
$row = array('record_id' => 30, 'action' => 'email', 'status' => 'pending', 'created_at' => 100);
$shown = function () use ($choices, $row) { return ws_change_choices_shown($choices, 'email', 30, array(), $row); };
$press = function ($given, $values = array()) use ($shown, $row) {
	$set = ws_change_choices_set($shown(), $given);
	$missing = ws_change_choices_missing($shown(), $set);
	return ($missing !== '') ? $missing : ws_quote_write(array('id' => 5), 'email', ws_quote_pressed($GLOBALS['quote'], $row, $set), $values)['error'];
};
PHP
	. "\nprint json_encode((function () use (\$choices, \$row, \$shown, \$press) { global \$quote, \$did, \$mails, \$sends, \$signed;\n" . $scene . "\n})());");

	pg_assert_true(!isset($ran['error']), 'the scene ran: ' . substr($ran['error'] ?? '', 0, 600));

	return $ran;
}

function test_workspace_change_quote_moves_the_address_is_given_at_the_press()
{
	$out = workspace_change_quote_moves_test_run('
$mine = ws_change_choices_html($shown(), 9, true);
$others = ws_change_choices_html($shown(), 9, false);
$answers = array($press(array()), $press(array("to=")), $press(array("to=nobody")), $press("to=a@b.co"));
$none = $did;
$answers[] = $press(array("to= a@example.com, b@example.com ", "guest_link", "other"), array("subject" => "S", "message" => "M"));
return array($mine, $others, $answers, $none, $did, ws_change_choices_finish($shown(), ws_change_choices_set($shown(), array("to=a@example.com")), array()));');

	if ($out === null) {
		return;
	}

	list($mine, $others, $answers, $none, $did, $kept) = $out;
	pg_assert_contains('value="info@example.com"', $mine, 'filled in as the screen fills it: a paper to accept goes to the account\'s main address');
	pg_assert_contains('type="email" multiple required', $mine);
	pg_assert_true(strpos($others, '@') === false, 'who does not press reads no address');
	pg_assert_same(4, count(array_filter(array_slice($answers, 0, 4))), 'no address, no mail');
	pg_assert_same(array(), $none);
	pg_assert_same('', $answers[4]);
	pg_assert_same(array('GET', '30 > a@example.com, b@example.com [S|M] link', 'RELEASE', "Sales quote TKL-30 was e-mailed in the Workspace, on Claude's proposal."), $did);
	pg_assert_true(strpos(json_encode($kept), '@') === false, 'what is kept of the press names no address');
}

function test_workspace_change_quote_moves_an_email_goes_once()
{
	$out = workspace_change_quote_moves_test_run('
$sends = array("success" => false, "error" => "The server said: <a@example.com> is unknown");
$out = array($press(array("to=a@example.com")), ws_quote_already($row, $quote));
$sends = array("success" => true, "error" => "");
array_push($out, $press(array("to=a@example.com")), ws_quote_already($row, $quote), $press(array("to=a@example.com")));
$out[] = count(preg_grep("/ > /", $did));
$out[] = ws_quote_write(array("id" => 5), "email", $quote, array())["error"];
$mails = array(array("status" => "queued", "created_at" => 150));
array_push($out, ws_quote_already($row, $quote), $press(array("to=a@example.com")));
$mails = array(array("status" => "sent", "created_at" => 50));
array_push($out, $press(array("to=a@example.com")), ws_quote_warning("email", 30));
return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same('The server said: <…> is unknown', $out[0], 'why it did not go, without whom it was for');
	pg_assert_false($out[1]);
	pg_assert_same('', $out[2], 'one that failed is sent again');
	pg_assert_true($out[3], 'a chain goes on after it');
	pg_assert_contains('was not sent again', $out[4]);
	pg_assert_same(2, $out[5]);
	pg_assert_contains('Only a person', $out[6], 'nothing but a press sends it');
	pg_assert_false($out[7], 'one still on its way is not told as sent');
	pg_assert_contains('was not sent again', $out[8], 'nor sent beside it');
	pg_assert_same('', $out[9], 'an earlier one does not stop it');
	pg_assert_contains('e-mailed before, last on on ', $out[10]);
}

function test_workspace_change_quote_moves_follow_the_quotes_screen()
{
	$out = workspace_change_quote_moves_test_run('
$out = array();
foreach (array("open", "accepted", "rejected", "cancelled", "invoiced") as $status) {
	$quote["status"] = $status;
	$quote["invoice_status"] = ($status === "invoiced") ? "draft" : "";
	foreach (array("accept", "reject", "reopen", "email") as $action) { $out[$status][$action] = (ws_quote_refusal($action, ws_quote_as_left($quote), array()) === ""); }
}
$quote["status"] = "open";
$out["tag"] = ws_quote_refusal("email", $quote, array("message" => "Ask <@user:3>"));
$out["write"] = array(ws_quote_write(array("id" => 5), "accept", $quote, array()), ws_quote_already(array("action" => "accept"), $quote), ws_quote_already(array("action" => "reopen"), $quote));
$quote["valid_until"] = "2000-01-01";
$out["rows"] = array(ws_quote_rows(array("action" => "reopen") + $row, array()), ws_quote_rows(array("action" => "accept") + $row, array()), ws_quote_rows($row, array("subject" => "Mine")));
$out["left"] = ws_quote_left("reopen", $quote);
$signed = array("id" => 1);
$out["signed"] = array_keys($shown());
$out["now"] = ws_quote_now($quote, "");
$out["did"] = $did;
return $out;');

	if ($out === null) {
		return;
	}

	$takes = function ($status) use ($out) { return array_keys(array_filter($out[$status])); };
	pg_assert_same(array('accept', 'reject', 'email'), $takes('open'));
	pg_assert_same(array('reject', 'reopen', 'email'), $takes('accepted'));
	pg_assert_same(array('reopen'), $takes('rejected'));
	pg_assert_same(array('reopen'), $takes('cancelled'));
	pg_assert_same(array('email'), $takes('invoiced'), 'an invoiced quote moves no more');
	pg_assert_contains('without tags', $out['tag']);
	pg_assert_same(array(array('ok' => true, 'error' => '', 'id' => 30), false, true), $out['write']);
	pg_assert_same('30 accepted by 5', $out['did'][0], 'by who applies it');
	pg_assert_same(array('Open', 'on ' . date('Y-m-d', strtotime('+30 days'))), array_column($out['rows'][0], 'to'), 'an expired quote opened again gets a new day');
	pg_assert_same(array('Accepted'), array_column($out['rows'][1], 'to'));
	pg_assert_same(array('Mine', "Hello\nthere"), array_column($out['rows'][2], 'to'), 'what is left out reads as the screen writes it');
	pg_assert_same(array('open', 0, ''), array($out['left']['status'], $out['left']['invoice_id'], $out['left']['invoice_status']));
	pg_assert_same(array('to'), $out['signed'], 'a signed quote takes no link');
	pg_assert_true(strpos(json_encode($out['now']), '@') === false);
	pg_assert_same(array('invoice', 'accept', 'reject', 'reopen', 'email'), array_keys($out['now']));
}

// The switch stands where the press can make a link: on an open quote, or one
// a waiting step of the same chain opens first.
function test_workspace_change_quote_moves_a_link_only_for_an_open_quote()
{
	$out = workspace_change_quote_moves_test_run('
$out = array();
$linked = function ($row = array()) use ($choices) { return in_array("guest_link", array_keys(ws_change_choices_shown($choices, "email", 30, array(), $row + array("record_id" => 30))), true); };
foreach (array("open", "accepted", "rejected", "cancelled") as $status) { $quote["status"] = $status; $out[$status] = $linked(); }
$quote = array("status" => "invoiced", "invoice_status" => "issued") + $quote; $out["invoiced"] = $linked();
$quote = array("status" => "open", "invoice_status" => "", "valid_until" => "2000-01-01") + $quote; $out["ran out"] = $linked();
$chained = array("chain_id" => 4, "chain_position" => 2);
$GLOBALS["before"] = array(array("action" => "reopen")); $out["opened again first"] = $linked($chained);
$quote["valid_until"] = "2999-01-01";
$GLOBALS["before"] = array(array("action" => "accept")); $out["accepted first"] = $linked($chained);
$GLOBALS["before"] = array(array("action" => "accept"), array("action" => "invoice")); $out["invoiced first"] = $linked($chained);
$GLOBALS["before"] = array(); $out["after them"] = $linked($chained);
$out["not written yet"] = is_array(ws_quote_link_shows("email", 0, array()));
return $out;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'open' => true, 'accepted' => false, 'rejected' => false, 'cancelled' => false, 'invoiced' => false, 'ran out' => false,
		'opened again first' => true, 'accepted first' => false, 'invoiced first' => false, 'after them' => true, 'not written yet' => true,
	), $out);
}

// The press carries what was typed: the Assistant panel's decision is one
// string, so it comes encoded.
function test_workspace_change_quote_moves_the_press_carries_the_address()
{
	$source = pg_test_function_text('includes/workspace/assistant_talk_cards.php', 'ws_talk_decide');
	pg_assert_true(preg_match("~preg_match\('(/\^apply:.*?/D)'~", $source, $found) === 1);
	pg_assert_same(1, preg_match($found[1], 'apply:to=' . rawurlencode('a@example.com, b@example.com') . ',guest_link'));
	pg_assert_same(1, preg_match($found[1], 'apply:guest_link'));
	pg_assert_same(0, preg_match($found[1], 'apply:To=1'));
	pg_assert_contains("array_map('rawurldecode'", $source);

	foreach (array('pg_assistant_cards.js', 'workspace.js', 'workspace_assist.js') as $script) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $script);
		pg_assert_contains('[data-ws-choice]:checked, [data-ws-choice][type=email]', $source, $script);
		pg_assert_contains('[data-ws-choice]:invalid', $source, $script . ' asks for what is missing');
	}

	pg_assert_contains('key + "=" + set[key]', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_chain.js'), 'a chain\'s step');
}
