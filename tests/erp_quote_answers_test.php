<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a customer may answer on a sales quote's guest page beside
 * signing it: declining it and asking for a change (includes/erp/
 * quote_answers.php, erp_quote.php), without a database: the note, which
 * answers still wait, the limit, the order of the writes, who is told, the
 * trail, the API object and the erasure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('money', 'audit', 'quotes', 'quote_links', 'quote_answers', 'webhook_payloads') as $erp_quote_answers_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $erp_quote_answers_file . '.php');
}
require_once(__DIR__ . '/helpers/source_reader.php');

function erp_quote_answers_test_row($id, $event, array $detail = array(), $at = 1000)
{
	return array('id' => $id, 'object_id' => 7, 'event' => $event, 'created_at' => $at, 'detail' => json_encode($detail));
}

function test_erp_quote_note_is_plain_text_with_a_limit()
{
	pg_assert_same("One\nTwo", erp_quote_note_clean("  One\r\nTwo \n"), 'line ends and blanks');
	pg_assert_same('<b>x</b>', erp_quote_note_clean('<b>x</b>'), 'kept as typed, escaped where it is drawn');
	pg_assert_same('ab', erp_quote_note_clean("a\x00\x07b"), 'no control characters');
	pg_assert_same('', erp_quote_note_clean("\xC3\x28"), 'not UTF-8');
	pg_assert_same('', erp_quote_note_clean(array('x')), 'an array');

	pg_assert_same('', erp_quote_note_refusal('decline', ''), 'a decline needs no note');
	pg_assert_true(erp_quote_note_refusal('change', '') !== '', 'a change needs one');
	pg_assert_same('', erp_quote_note_refusal('change', str_repeat('ü', ERP_QUOTE_NOTE_MAX)), 'letters are counted, not bytes');
	pg_assert_true(erp_quote_note_refusal('decline', str_repeat('a', ERP_QUOTE_NOTE_MAX + 1)) !== '', 'refused, never cut');
}

// Newest first, as the trail is read: an answer waits until staff did
// something with the quote after it.
function test_erp_quote_answers_that_still_wait()
{
	$answers = erp_quote_answers_of(array(
		erp_quote_answers_test_row(9, 'erp.quote.change_requested', array('note' => 'Third'), 900),
		erp_quote_answers_test_row(8, 'erp.quote.change_requested', array('note' => 'Second'), 800),
		erp_quote_answers_test_row(7, 'erp.quote.changed', array(), 700),
		erp_quote_answers_test_row(6, 'erp.quote.reopened', array(), 600),
		erp_quote_answers_test_row(5, 'erp.quote.rejected', array('answered_by' => 'customer', 'note' => 'Too dear'), 500),
		erp_quote_answers_test_row(4, 'erp.quote.rejected', array('answered_by' => 'staff', 'note' => ''), 400),
		erp_quote_answers_test_row(3, 'erp.quote.rejected', array(), 300),
	));

	pg_assert_same(array('Third', 'Second', 'Too dear'), array_column($answers, 'note'), 'what staff rejected is no answer of the customer');
	pg_assert_same(array('change', 'change', 'decline'), array_column($answers, 'kind'));
	pg_assert_same(array(true, true, false), array_column($answers, 'waiting'));
	pg_assert_same(array(900, 800, 500), array_column($answers, 'at'));

	$declined = erp_quote_answers_of(array(erp_quote_answers_test_row(5, 'erp.quote.rejected', array('answered_by' => 'customer', 'note' => ''))));
	pg_assert_true($declined[0]['waiting'], 'declined and left so');
	pg_assert_same(array(), erp_quote_answers_of(array()), 'none');
}

// The limit counts what waits since the link was made, so that one link
// cannot fill the maker's mailbox and a new link or a changed quote may be
// answered again.
function test_erp_quote_change_limit()
{
	$answers = array();
	for ($i = 1; $i <= ERP_QUOTE_CHANGE_LIMIT; $i++) {
		$answers[] = array('kind' => 'change', 'note' => 'n' . $i, 'at' => 1000 + $i, 'waiting' => true);
	}

	pg_assert_same(ERP_QUOTE_CHANGE_LIMIT, count(erp_quote_changes_waiting($answers, 1000)), 'all through this link');
	pg_assert_same(0, count(erp_quote_changes_waiting($answers, 2000)), 'a newer link starts again');
	$answers[0]['waiting'] = false;
	pg_assert_same(ERP_QUOTE_CHANGE_LIMIT - 1, count(erp_quote_changes_waiting($answers, 1000)), 'one staff dealt with');
	$answers[1]['kind'] = 'decline';
	pg_assert_same(ERP_QUOTE_CHANGE_LIMIT - 2, count(erp_quote_changes_waiting($answers, 1000)), 'a decline is no request');
}

// One transaction under the quote's row lock, the lock its first statement,
// as the acceptance: two tabs, or one request sent twice, wait for each other.
function test_erp_quote_answer_under_the_quote_lock()
{
	$source = pg_test_function_source('erp_quote_link_answer');
	$at = function ($text) use ($source) {
		$place = strpos($source, $text);
		pg_assert_true($place !== false, $text);

		return (int) $place;
	};

	$begin = $at('if (!erp_tx_begin())');
	$lock = $at('FOR UPDATE');
	pg_assert_true($begin < $lock, 'the lock is in the transaction');
	pg_assert_same(1, preg_match_all('/SELECT/', substr($source, $begin, $lock - $begin)), 'and its first read');
	pg_assert_true($lock < $at("erp_quote_link_state(\$link, \$quote, time()) !== 'open'"), 'the state under the lock');
	pg_assert_true($at('erp_quote_link_shown_matches($shown_hash, $quote)') < $at('SET used_at = UNIX_TIMESTAMP()'), 'only the quote shown');
	pg_assert_true($at('SET used_at = UNIX_TIMESTAMP()') < $at("erp_quote_set_status(\$quote_id, 'rejected', 0, \$note)"), 'the panel\'s writer');
	pg_assert_true($at("'erp.quote.change_requested'") < $at('erp_quote_answer_kept('), 'the note is looked for before the commit');
	pg_assert_true($at('erp_quote_answer_kept(') < $at('erp_tx_commit()'), 'and none is lost unsaid');
	pg_assert_true($at('erp_tx_commit()') < $at('erp_quote_answer_tell('), 'told after the commit');
	pg_assert_false(strpos($source, 'notes') !== false, 'never in the notes, which are printed');
}

function test_erp_quote_link_declined_state()
{
	$quote = array('status' => 'rejected', 'valid_until' => '0000-00-00', 'invoice_status' => '');
	$link = array('used_at' => 5, 'revoked_at' => 0);

	pg_assert_same('declined', erp_quote_link_state($link, $quote, 100), 'declined through it');
	pg_assert_same('closed', erp_quote_link_state(array('used_at' => 0) + $link, $quote, 100), 'rejected by staff');
	pg_assert_same('closed', erp_quote_link_state($link, $quote + array('signed' => 1), 100), 'signed through it, rejected since');
	pg_assert_same('closed', erp_quote_link_state($link, array('status' => 'open') + $quote, 100), 'opened again: the link stays used up');
}

function test_erp_quote_page_offers_the_answers()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_quote.php');

	pg_assert_contains("pg_request_single_values(array('t', 'd', 'act', 'note', 'signer_name', 'signature'))", $page);
	pg_assert_contains('erp_quote_link_answer($token, $act, $note, $shown_hash)', $page);
	pg_assert_true(strpos($page, 'validate_token_field()') < strpos($page, 'erp_quote_link_answer('), 'the form token first');
	pg_assert_true(strpos($page, 'erp_quote_link_answer(') < strpos($page, "\$_GET['t']"), 'only on a POST');

	$forms = erp_quote_answer_forms_html('/p/erp_quote.php', 'tok', array('full_number' => 'Q-1', 'line_data' => '[]'), 'change', '<i>& "x"', 0, '<input name="token">');
	pg_assert_contains('&lt;i&gt;&amp; &quot;x&quot;', $forms, 'the note given back is escaped');
	pg_assert_same(2, substr_count($forms, '<form method="post"'));
	pg_assert_same(1, substr_count($forms, '<details class="accordion-item" open>'), 'the act that was refused stays open');
	pg_assert_same(1, substr_count($forms, ' required'), 'the change needs a note');

	$full = erp_quote_answer_forms_html('/p', 'tok', array('line_data' => '[]'), '', '', ERP_QUOTE_CHANGE_LIMIT, '');
	pg_assert_same(1, substr_count($full, '<form method="post"'), 'at the limit only the decline is offered');
}

function test_erp_quote_contact_line()
{
	pg_assert_same('', erp_quote_contact_html('', 'Q-1'), 'nothing without an address');
	$line = erp_quote_contact_html('shop@example.com', 'Q 1');
	pg_assert_contains('href="mailto:shop@example.com?subject=', $line);
	pg_assert_contains('<bdi dir="ltr">shop@example.com</bdi>', $line);
}

// The maker while the account may use the ERP, else whoever made the link,
// else the shop's address.
function test_erp_quote_answer_reader()
{
	$people = array(
		1 => array('id' => 1, 'email' => 'maker@example.com', 'may' => true),
		2 => array('id' => 2, 'email' => 'link@example.com', 'may' => true),
		3 => array('id' => 3, 'email' => 'left@example.com', 'may' => false),
		4 => array('id' => 4, 'email' => 'no address', 'may' => true),
	);

	pg_assert_same('maker@example.com', erp_quote_answer_reader(array(1, 2), $people, 'shop@example.com'));
	pg_assert_same('link@example.com', erp_quote_answer_reader(array(9, 2), $people, 'shop@example.com'), 'the maker is gone');
	pg_assert_same('link@example.com', erp_quote_answer_reader(array(3, 2), $people, 'shop@example.com'), 'the maker lost the right');
	pg_assert_same('shop@example.com', erp_quote_answer_reader(array(4, 0), $people, 'shop@example.com'), 'nobody left');
}

function test_erp_quote_answer_mail_is_plain_text()
{
	$mail = erp_quote_answer_mail('decline', array('full_number' => 'Q-1', 'account_title' => 'Ada & Co'), '10.00', "Too dear\n<b>", 'https://example.com/edit');

	pg_assert_contains('Q-1', $mail['subject']);
	pg_assert_contains('Ada & Co', $mail['body']);
	pg_assert_contains("Too dear\n<b>", $mail['body']);
	pg_assert_contains('https://example.com/edit', $mail['body']);
	pg_assert_contains("'format' => 'plain_text'", pg_test_function_source('erp_quote_answer_tell'));
	pg_assert_contains("'queue' => true", pg_test_function_source('erp_quote_answer_tell'), 'the customer does not wait for the mail server');
}

function test_erp_quote_answers_in_the_trail()
{
	$row = erp_quote_answers_test_row(1, 'erp.quote.rejected', array('answered_by' => 'customer', 'note' => 'Too dear'));
	pg_assert_same('Quote declined by the customer', erp_audit_event_text($row));
	pg_assert_same('Too dear', erp_audit_event_note($row));

	$staff = erp_quote_answers_test_row(1, 'erp.quote.rejected', array('answered_by' => 'staff', 'note' => ''));
	pg_assert_same('Quote rejected', erp_audit_event_text($staff));
	pg_assert_same('', erp_audit_event_note($staff));
	pg_assert_same('Change of the quote asked for', erp_audit_event_text(erp_quote_answers_test_row(1, 'erp.quote.change_requested')));
	pg_assert_same('', erp_audit_event_note(array('event' => 'erp.invoice.note_changed', 'detail' => '{"note":"x"}')), 'of a quote only');
}

function test_erp_quote_answer_is_announced_everywhere()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

	$event = 'erp.quote.change_requested';
	$payloads = erp_webhook_event_payloads();

	pg_assert_true(isset(erp_webhook_events()[$event]), 'the catalogue');
	pg_assert_same('erp:read', erp_webhook_event_scopes()[$event] ?? '', 'its scope');
	pg_assert_true(isset($payloads[$event]['fields']['note'], $payloads['erp.quote.rejected']['fields']['note'], $payloads['erp.quote.rejected']['fields']['answered_by']), 'its fields');

	foreach (array('includes/fn/events.php', 'includes/workspace/watch.php', 'includes/workspace/flow_anchors.php', 'includes/workspace/flow_quick.php') as $file) {
		pg_assert_contains($event, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
