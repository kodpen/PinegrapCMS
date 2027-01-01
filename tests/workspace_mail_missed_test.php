<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who of a sent Workspace mail's recipients did not get it
 * (includes/workspace/mail_missed.php), and for what the mail queue tells a
 * sender that follows its recipients.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mail/recipients.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_mail.php');

// A mail person 5 wrote.
function _mail_missed_item($values = array())
{
	return $values + array('id' => 10, 'direction' => 'out', 'message_id' => 90, 'conversation_id' => 4, 'from_email' => 'shop@example.com', 'from_name' => 'Shop',
		'to_list' => 'a@example.com, b@example.com', 'cc_list' => 'c@example.com', 'bcc_list' => 'hidden@example.com', 'subject' => 'Late', 'body_text' => 'Hello', 'auth' => 'none',
		'user_id' => 5, 'refused_files' => '', 'sent_at' => 999, 'created_at' => 1000, 'send_state' => 'sent', 'send_error' => '');
}

// The mail after the queue said who missed it.
function _mail_missed_after($item, $missed, $got = array())
{
	$change = ws_mail_missed_change($item, $missed, $got);

	return ($change === null) ? $item : array('send_error' => $change['text']) + $item;
}

// Runs $script with the database of the mail in memory: $item is its row,
// $told the notices, $touched the messages drawn again, $rows what was put
// into the queue, $log the Site Log, $out what comes back.
function _mail_missed_run($script)
{
	$source = '';

	foreach (array('pg_mail_handler_run', 'ws_mail_send_addresses', 'ws_mail_send_ref_parse') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	$source .= str_replace(array('<?php', 'mysqli_affected_rows(db::$con)'), array('', '$GLOBALS[\'changed\']'), (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_missed.php'));

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . <<<'PHP'

class db { public static $con = null; }
$told = $touched = $rows = $log = array();
$alive = true;
$changed = 0;
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function e($text) { return addslashes((string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function log_activity($line) { $GLOBALS['log'][] = $line; }
function pg_email_one_spelling($address) { return $address; }
function pg_mail_subject_line($subject) { return $subject; }
function pg_mail_error_printable($reason) { return $reason; }
function pg_mail_failure_unnamed($line) { return $line; }
function pg_mail_job_alive() { return $GLOBALS['alive']; }
function pg_mail_now_failed_state() { return array(); }
function pg_mail_enqueue($properties) { $GLOBALS['rows'][] = $properties; return count($GLOBALS['rows']); }
function ws_mail_box() { return null; }
function ws_mail_send_ready() { return true; }
function ws_message_touch($id) { $GLOBALS['touched'][] = $id; }
function ws_notify($user, $kind, $place) { $GLOBALS['told'][] = $user . ' ' . $kind . ' ' . $place['message_id']; }
function ws_notify_reader($user, $kind, $place) { ws_notify($user, $kind, $place); }
function db_item() { return $GLOBALS['item']; }
function db_value() { return 3; }
function db($sql) {
	global $item, $changed;
	preg_match("/^UPDATE ws_mail_items SET send_error = '(.*)'\s+WHERE id = '10' AND send_state = 'sent' AND send_error = '(.*)'$/s", $sql, $m);
	$changed = ($m && (stripslashes($m[2]) === $item['send_error'])) ? 1 : 0;
	if ($changed) { $item['send_error'] = stripslashes($m[1]); }
	return true;
}
class fake_mail {
	private $refused, $taken;
	public function __construct($taken, $refused) { $this->taken = $taken; $this->refused = $refused; }
	public function refusedRecipients() { return $this->refused; }
	public function takenRecipients() { return $this->taken; }
}
$item = array('id' => 10, 'direction' => 'out', 'message_id' => 90, 'user_id' => 5, 'to_list' => 'a@example.com, b@example.com', 'cc_list' => 'c@example.com', 'bcc_list' => 'hidden@example.com', 'send_state' => 'sent', 'send_error' => '');
$sent = array('to' => array('a@example.com', 'b@example.com'), 'cc' => 'c@example.com', 'bcc' => 'hidden@example.com', 'subject' => 'S', 'on_outcome' => 'workspace_mail', 'outcome_ref' => '10:0', 'on_missed' => 'workspace_mail_missed', 'missed_ref' => '10:0');
require PG_FUNCTIONS_DIR . '/includes/mail/recipients.php';
// The handler's own file is the text run below: the registry names one that is loaded.
function pg_mail_outcome_handlers() { return array('workspace_mail_missed' => array('function' => 'ws_mail_send_missed', 'file' => 'includes/mail/recipients.php')); }
PHP
	. "\neval(" . var_export($source, true) . ");\n" . $script . "\necho json_encode(\$out);");
}

// One refused for good (550) is named with the server's reason, and the
// writer is told once.
function test_mail_missed_refused_for_good()
{
	$run = _mail_missed_run(<<<'PHP'
pg_mail_after_partly_sent($sent, new fake_mail(array('a@example.com', 'c@example.com', 'hidden@example.com'), array('b@example.com' => array('code' => 550, 'reason' => '550 5.1.1 <b@example.com>: No such user'))), array());
$last = pg_mail_last_missed();
pg_mail_missed_call($sent, 7, $last['missed'], $last['got']);
$out = array('last' => $last, 'kept' => $item['send_error'], 'told' => $told, 'touched' => $touched, 'rows' => $rows, 'log' => $log);
PHP
	);

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array('b@example.com' => '550 5.1.1 <b@example.com>: No such user'), $run['last']['missed'] ?? null);
	pg_assert_same(array('a@example.com', 'c@example.com', 'hidden@example.com'), $run['last']['got']);
	pg_assert_same('{"missed":[["t1","550 5.1.1 No such user"]]}', $run['kept'], 'the place and the reason, no address');
	pg_assert_same(array('5 mail_unsent 90'), $run['told']);
	pg_assert_same(array(90), $run['touched'], 'the card is drawn again');
	pg_assert_same(array(), $run['rows'], 'no later try');
	pg_assert_contains('No such user', $run['log'][0], 'the whole reason in the Site Log');
}

// One refused for now (451) is told of nobody while it is tried again; when
// the last try fails too, the same line and the same notice.
function test_mail_missed_refused_for_now()
{
	$run = _mail_missed_run(<<<'PHP'
$out = array();
pg_mail_after_partly_sent($sent, new fake_mail(array('a@example.com', 'c@example.com', 'hidden@example.com'), array('b@example.com' => array('code' => 451, 'reason' => '451 Try later'))), array());
$last = pg_mail_last_missed();
pg_mail_missed_call($sent, 7, $last['missed'], $last['got']);
$out['waiting'] = array($last['missed'], $item['send_error'], $told);
$rest = $rows[0];
$out['rest'] = array($rest['on_missed'], $rest['missed_ref'], isset($rest['on_outcome']));
$out['called'] = pg_mail_missed_given_up($rest, $rest, 8, 'SMTP Error: failed', array('b@example.com' => '451 Try later'));
$out['given_up'] = array($item['send_error'], $told);
PHP
	);

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array(array(), '', array()), $run['waiting'] ?? null, 'silent while it waits');
	pg_assert_same(array('workspace_mail_missed', '10:0', false), $run['rest'], 'the later try knows whom to tell');
	pg_assert_true($run['called']);
	pg_assert_same(array('{"missed":[["t1","451 Try later"]]}', array('5 mail_unsent 90')), $run['given_up']);
}

// A 550 beside a 451: one notice for the mail, and the second name joins the
// line. A later try that gets through says nothing.
function test_mail_missed_one_notice_a_mail()
{
	$run = _mail_missed_run(<<<'PHP'
$refused = array('b@example.com' => array('code' => 550, 'reason' => '550 No'), 'c@example.com' => array('code' => 451, 'reason' => '451 Later'));
pg_mail_after_partly_sent($sent, new fake_mail(array('a@example.com', 'hidden@example.com'), $refused), array());
$last = pg_mail_last_missed();
pg_mail_missed_call($sent, 7, $last['missed'], $last['got']);
$out = array('first' => array($item['send_error'], count($told)));
$before = $item;
pg_mail_missed_given_up($rows[0], $rows[0], 8, 'Lost');
$out['second'] = array($item['send_error'], count($told));
$item = $before;
pg_mail_missed_call($rows[0], 8, array(), array('c@example.com'));
$out['through'] = array($item['send_error'], count($told));
PHP
	);

	pg_assert_same('', (string) ($run['error'] ?? ''), 'runs');
	pg_assert_same(array('{"missed":[["t1","550 No"]]}', 1), $run['first'] ?? null);
	pg_assert_same(array('{"missed":[["t1","550 No"],["c0","Lost"]]}', 1), $run['second'], 'the line grows, no second notice');
	pg_assert_same(array('{"missed":[["t1","550 No"]]}', 1), $run['through']);
}

// Everybody refused: the mail is not sent, and its own outcome says so.
function test_mail_missed_everybody_refused_is_not_sent()
{
	$change = ws_mail_send_outcome_change(_mail_missed_item(array('send_state' => 'queued', 'outbox_id' => 7)), 7, 0, 'failed', '550 No such user', 1000);

	pg_assert_same('failed', $change['set']['send_state']);
	pg_assert_true($change['notify']);
	pg_assert_contains('Not sent', ws_mail_send_badge_html(_mail_missed_item($change['set'])));
	pg_assert_same(null, ws_mail_missed_change(_mail_missed_item(array('send_state' => 'failed')), array('a@example.com' => '550'), array()), 'no line beside it');

	$row = array('to' => 'a@example.com', 'on_outcome' => 'workspace_mail', 'on_missed' => 'x');
	pg_assert_false(pg_mail_missed_given_up($row, $row, 7, 'No', array(), array()), 'the outcome tells it, nothing more');
}

// An address in Bcc is named to the writer alone, on the card and by the API.
function test_mail_missed_bcc_is_for_the_writer()
{
	$item = _mail_missed_after(_mail_missed_item(), array('hidden@example.com' => '550 No', 'b@example.com' => ''));
	$only = _mail_missed_after(_mail_missed_item(), array('hidden@example.com' => '550 No'));

	pg_assert_contains('Not delivered to b@example.com, hidden@example.com (550 No).', ws_mail_missed_line_html($item + array('reader_id' => 5)), 'the writer');
	pg_assert_contains('Not delivered to b@example.com.', ws_mail_missed_line_html($item + array('reader_id' => 6)), 'somebody else');

	foreach (array(array('reader_id' => 6), array()) as $reader) {
		pg_assert_same('', ws_mail_missed_line_html($only + $reader), 'nothing said of a Bcc');
	}

	$marked = _mail_missed_after(_mail_missed_item(), array('hidden@example.com' => '550 <b>No</b>'));
	pg_assert_same('Not delivered to hidden@example.com (550 <b>No</b>).', ws_mail_missed_line_text($marked, 5), 'the text is not escaped');
	pg_assert_same('', ws_mail_missed_line_text($marked, 6));
	pg_assert_same('', ws_mail_missed_line_text($marked), 'nobody in particular');

	$seen = function ($item, $viewer) {
		return ws_api_mail_present(ws_api_mail_read_by($item, $viewer))['not_delivered'];
	};
	pg_assert_same(array(array('address' => 'b@example.com', 'reason' => ''), array('address' => 'hidden@example.com', 'reason' => '550 No')), $seen($item, array('id' => 5)));
	pg_assert_same(array(array('address' => 'b@example.com', 'reason' => '')), $seen($item, array('id' => 6)));
	pg_assert_same(array(), $seen($only, array('id' => 5, 'answers_in' => array('alone' => false))), 'an answer others read');
	pg_assert_same(array(), $seen(_mail_missed_item(), array('id' => 5)), 'everybody has it');
	pg_assert_same(null, $seen(_mail_missed_item(array('direction' => 'in')), array('id' => 5)));
	pg_assert_same(null, ws_api_mail_present($item)['send_error'], 'the field of a mail that failed stays as it was');

	$failed = _mail_missed_item(array('send_state' => 'failed', 'send_error' => 'Failed: hidden@example.com: 550'));
	pg_assert_contains('hidden@example.com', ws_mail_send_badge_html($failed + array('reader_id' => 5)));
	pg_assert_false(strpos(ws_mail_send_badge_html($failed + array('reader_id' => 6)), 'hidden@') !== false, 'nor in a reason');
}

// The API gives a reader no more of a blind copy than the card does.
function test_mail_missed_api_bcc_and_reason_by_reader()
{
	$read = function ($item, $viewer) {
		$mail = ws_api_mail_present(ws_api_mail_read_by($item, $viewer));

		return array($mail['bcc'], $mail['send_error']);
	};
	$reason = 'Failed: a@example.com, hidden@example.com: 550';
	$failed = _mail_missed_item(array('send_state' => 'failed', 'send_error' => $reason));

	pg_assert_same(array(null, 'Failed: a@example.com, …: 550'), $read($failed, array('id' => 6)), 'another member of the channel');
	pg_assert_same(array('hidden@example.com', $reason), $read($failed, array('id' => 5)), 'the writer');
	pg_assert_same(array('hidden@example.com', $reason), $read(array('sent_app_id' => 3) + $failed, array('id' => 5)), 'the owner of the job that wrote it');
	pg_assert_same(array(null, 'Failed: a@example.com, …: 550'), $read($failed, array('id' => 5, 'answers_in' => array('alone' => false))), 'an answer others read');
	pg_assert_same(array(null, 'Failed: a@example.com, …: 550'), $read($failed, array('id' => 5, 'both' => array('viewer' => array('id' => 6), 'channel' => 0))), 'a second person reads it as well');
	pg_assert_same(array('hidden@example.com', $reason), $read($failed, array('id' => 5, 'both' => array('viewer' => array('id' => 5), 'channel' => 0))));

	pg_assert_same(null, $read(array('bcc_list' => '') + _mail_missed_item(), array('id' => 6))[0], 'the same with nobody in Bcc');
	pg_assert_same('', $read(array('bcc_list' => '') + _mail_missed_item(), array('id' => 5))[0]);
	pg_assert_same(null, $read(_mail_missed_item(array('direction' => 'in')), array('id' => 5))[0]);

	// The same text as the card's, for each reader.
	foreach (array(5, 6) as $reader) {
		pg_assert_contains(h($read($failed, array('id' => $reader))[1]), ws_mail_send_badge_html($failed + array('reader_id' => $reader)));
	}
}

// No part of a blind copied address is left in a reason.
function test_mail_missed_reason_keeps_no_part_of_a_bcc()
{
	$shown = function ($bcc, $reason) {
		return ws_mail_missed_reason_shown(array('bcc_list' => $bcc, 'send_error' => $reason, 'reader_id' => 6) + _mail_missed_item());
	};

	pg_assert_same('No: …, …', $shown('n@example.com, very-n@example.com', 'No: very-n@example.com, n@example.com'), 'one address inside another');

	$cut = str_repeat('x', 490) . ' hidden@ex';
	pg_assert_same(str_repeat('x', 490) . ' …', $shown('hidden@example.com', $cut), 'a reason cut inside the address');
	pg_assert_same('No such hidden', $shown('hidden@example.com', 'No such hidden'), 'a whole reason is not touched');
}

// Somebody else who presses Send again is not told a blind copied address.
function test_mail_missed_send_again_refusal()
{
	pg_assert_contains("\$refuse(\$limits['error'], ws_mail_missed_reason_shown(", pg_test_function_source('ws_mail_resend'));
}

// The line is on the message's card and on the E-mails screen, escaped.
function test_mail_missed_line_is_drawn()
{
	$item = _mail_missed_after(_mail_missed_item(), array('b@example.com' => '550 <b>No</b>'))
		+ array('reader_id' => 5, 'conversation' => null, 'files' => array(), 'bounces' => array(), 'invitation' => '', 'has_html' => 0);

	foreach (array(ws_mail_card_html(array('id' => 90, 'file_id' => 0, 'body' => 'Hello', 'sender_id' => 10), $item), ws_mail_forward_line_html($item), ws_mail_pane_item_html($item)) as $html) {
		pg_assert_contains('Not delivered to b@example.com (550 &lt;b&gt;No&lt;/b&gt;).', $html);
	}

	pg_assert_contains('bcc_list', ws_mail_pane_columns(false));
	pg_assert_contains("['reader_id'] = (int) (\$viewer['id'] ?? 0)", pg_test_function_source('ws_message_payload'));
}

// Whatever is kept fits the column and reads back.
function test_mail_missed_text_fits()
{
	$many = array();

	for ($i = 0; $i < WS_MAIL_SEND_ADDRESSES; $i++) {
		$many['t' . $i] = '550 "quoted" ' . str_repeat('ğ', 300);
	}

	$text = ws_mail_missed_text($many);
	pg_assert_true(mb_strlen($text) <= WS_MAIL_MISSED_MAX, 'inside the column');
	pg_assert_same(array_keys($many), array_keys(ws_mail_missed_kept(array('send_state' => 'sent', 'send_error' => $text))), 'everybody is there');
	pg_assert_same('{"missed":[["t0",""]]}', ws_mail_missed_text(array('t0' => "\xff bad")));

	pg_assert_same(null, ws_mail_missed_kept(array('send_state' => 'sent', 'send_error' => '')));
	pg_assert_same(null, ws_mail_missed_kept(array('send_state' => 'failed', 'send_error' => $text)));
	pg_assert_same(array(), ws_mail_missed_kept(array('send_state' => 'sent', 'send_error' => '{"missed":[]}')), 'told once, cleared since');
	pg_assert_false(ws_mail_missed_change(_mail_missed_item(array('send_error' => '{"missed":[]}')), array('b@example.com' => ''), array())['notify']);
}

// A sender that does not follow its recipients (an order, a campaign, a form)
// is told nothing and its message for the rest is what it was.
function test_mail_missed_other_senders_are_unchanged()
{
	$row = array('to' => 'a@example.com', 'bcc' => 'b@example.com', 'subject' => 'S');

	pg_assert_false(pg_mail_missed_call($row, 1, array('b@example.com' => '550'), array()));
	pg_assert_false(pg_mail_missed_given_up($row, $row, 1, 'No'));
	pg_assert_same(array('to' => 'a@example.com', 'bcc' => 'b@example.com', 'subject' => 'S', 'delivered' => array('a@example.com')),
		pg_mail_for_the_rest($row, array('a@example.com'), array('b@example.com' => array('code' => 451, 'reason' => ''))));
}

// The queue tells it after a message went out and wherever one is given up.
function test_mail_missed_call_sites()
{
	$run = pg_test_function_source('pg_mail_queue_run');

	pg_assert_same(1, substr_count($run, 'pg_mail_missed_call('));
	pg_assert_same(3, substr_count($run, 'pg_mail_missed_given_up('), 'stale, suppressed, the last try');
	pg_assert_contains('pg_mail_missed_given_up(', pg_test_function_source('pg_mail_queue_delete'));
	pg_assert_contains("ws_mail_send_missed(0, \$ref, \$told['missed'], \$told['got'])", pg_test_function_source('ws_mail_send_dispatch'));
}
