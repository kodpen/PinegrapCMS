<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * includes/fn/email_answers_unproven.php: a refusal on the address is not
 * overwritten by a yes nobody has proven, such an answer changes its own
 * contact only, and what was kept back is applied at the proof.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');

// The tables after the calls, null without pdo_sqlite.
function _email_unproven_run(array $contacts, array $calls, $proven = false, $signed_in = true)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_answers_unproven_run.php') . ' '
		. escapeshellarg((string) json_encode(array('contacts' => (object) $contacts, 'calls' => $calls, 'proven' => $proven, 'signed_in' => $signed_in))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	if (!is_array($seen)) {
		pg_assert_same('JSON', $output, 'the helper answers');
	}

	return !empty($seen['skipped']) ? null : $seen;
}

function _email_unproven_source($relative)
{
	return (string) preg_replace('/\s+/', ' ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative));
}

function test_email_unproven_sign_up_yes_waits_behind_a_refusal()
{
	$seen = _email_unproven_run(array(1 => 0), array(array('sign_up', '1')));

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => '0', 3 => '0 unasked'), $seen['contacts'], 'the refusal stands, the new contact is asked by nobody');
	pg_assert_same(array('marketing pending account_unproven'), $seen['log'], 'the yes is kept');

	$seen = _email_unproven_run(array(1 => 0), array(array('sign_up', '1'), array('prove')));
	pg_assert_same(array(1 => '1', 3 => '1'), $seen['contacts'], 'and applied to the address at the proof');
	pg_assert_same(array('marketing pending account_unproven', 'marketing granted account'), $seen['log'], 'as the owner\'s own word');
	pg_assert_same(array('ada@example.com'), $seen['lifted'], 'which lifts a block');
	pg_assert_same(array(1, 3), $seen['audit'], 'with a line for each contact');

	$seen = _email_unproven_run(array(1 => 1), array(array('sign_up', '1')));
	pg_assert_same(array(1 => '1', 3 => '1'), $seen['contacts'], 'no refusal: the new contact takes the yes');
	pg_assert_same(array(), $seen['log'], 'and nothing is kept');

	$seen = _email_unproven_run(array(1 => 1), array(array('sign_up', '0'), array('prove')));
	pg_assert_same(array(1 => '1', 3 => '0'), $seen['contacts'], 'a box left empty is its own contact\'s');

	$seen = _email_unproven_run(array(), array(array('logged', 'refused', 'unsubscribe'), array('sign_up', '1')));
	pg_assert_same(array(3 => '0 unasked'), $seen['contacts'], 'a refusal whose contact is gone holds too');
}

// An answer given before a reset of the encryption key stands under the mark
// of the old key.
function test_email_unproven_an_answer_outlives_a_key_reset()
{
	$seen = _email_unproven_run(array(), array(array('logged_before_reset', 'refused', 'unsubscribe'), array('refused_since', 3, 500), array('refused_since', 3, 5000)));

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(true, true), $seen['answers'][1] ?? $seen, 'a refusal given for the address elsewhere');
	pg_assert_same(array(false, false), $seen['answers'][2], 'one from before the moment asked about');

	$seen = _email_unproven_run(array(), array(array('logged_before_reset', 'refused', 'signup', 9), array('refused_since', 3, 500)));
	pg_assert_same(array(false, false), $seen['answers'][1], 'one nobody has proven counts for no other contact');

	$seen = _email_unproven_run(array(1 => 0, 3 => 0), array(array('logged_before_reset', 'pending', 'account_unproven', 5, 3), array('prove')));
	pg_assert_same(array(1 => '1', 3 => '1'), $seen['contacts'], 'a yes that waits is applied at the proof');
}

// Proven and not, yes and no, through the save that writes an address.
function test_email_unproven_refusal_of_a_visitor()
{
	$keep = array('pg_email_keep_opt_out', 3, 'ada@example.com', true);

	$seen = _email_unproven_run(array(1 => 1, 3 => 0), array($keep));

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => '1', 3 => '0'), $seen['contacts'], 'not proven, a no: the others keep their own');
	pg_assert_same(array('marketing refused account_unproven'), $seen['log'], 'it is kept');

	$seen = _email_unproven_run(array(1 => 1, 3 => 0), array($keep, $keep, array('prove'), array('prove')));
	pg_assert_same(array(1 => '0', 3 => '0'), $seen['contacts'], 'and reaches them at the proof');
	pg_assert_same(array('marketing refused account_unproven', 'marketing refused account'), $seen['log'], 'once');
	pg_assert_same(array(), $seen['lifted'], 'a no lifts nothing');

	$seen = _email_unproven_run(array(1 => 0, 3 => 1), array($keep));
	pg_assert_same(array(1 => '0', 3 => '0'), $seen['contacts'], 'not proven, a yes: the address\'s refusal holds');

	$seen = _email_unproven_run(array(1 => 1, 3 => 0), array($keep), true);
	pg_assert_same(array(1 => '0', 3 => '0'), $seen['contacts'], 'proven, a no: every contact at once');
	pg_assert_same(array(), $seen['log'], 'nothing to keep');

	$seen = _email_unproven_run(array(1 => 1, 3 => 1), array($keep), true);
	pg_assert_same(array(1 => '1', 3 => '1'), $seen['contacts'], 'proven, a yes');

	$seen = _email_unproven_run(array(1 => 1, 3 => 0), array($keep), true, false);
	pg_assert_same(array(1 => '1', 3 => '0'), $seen['contacts'], 'a guest speaks for nobody else');
	pg_assert_same(array(), $seen['log'], 'and has no proof to wait for');
}

function test_email_unproven_newest_word_wins()
{
	$yes = array('pg_email_answer_keep', 5, 3, 'ada@example.com', 'marketing', true);
	$no = array('pg_email_answer_keep', 5, 3, 'ada@example.com', 'marketing', false);

	$seen = _email_unproven_run(array(1 => 0, 3 => 0), array($yes, array('logged', 'refused', 'unsubscribe'), array('prove')));

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => '0', 3 => '0'), $seen['contacts'], 'an unsubscribe after it stands');
	pg_assert_same(array(1 => '0', 3 => '0'), _email_unproven_run(array(1 => 1, 3 => 0), array($yes, $no, array('prove')))['contacts'], 'the later no');
	pg_assert_same(array(1 => '1', 3 => '1'), _email_unproven_run(array(1 => 1, 3 => 0), array($no, $yes, array('prove')))['contacts'], 'the later yes');
	pg_assert_same(array(), _email_unproven_run(array(3 => 0), array(array('staff'), $yes))['log'], 'staff signed in as the member answer nothing');
}

// The waiting yes is written at 1001. The contact holds a no already, so the
// change IYS reports alters nothing in it and is kept by its row alone.
function test_email_unproven_refusal_at_iys_after_the_yes()
{
	$yes = array('pg_email_answer_keep', 5, 3, 'ada@example.com', 'marketing', true);
	$no = array(1 => 0, 3 => 0);
	$seen = _email_unproven_run($no, array($yes, array('iys_refusal', 1500), array('prove')));

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => '0', 3 => '0'), $seen['contacts'], 'a later refusal at IYS stands');
	pg_assert_same(array('marketing pending account_unproven', 'marketing refused iys'), $seen['log'], 'one row for the address');
	pg_assert_same(array(1 => '1', 3 => '1'), _email_unproven_run($no, array($yes, array('iys_refusal', 900), array('prove')))['contacts'], 'an earlier one does not');
	pg_assert_same($seen['log'], _email_unproven_run($no, array($yes, array('iys_refusal', 1500), array('iys_refusal', 1500)))['log'], 'read again, it adds nothing');
	pg_assert_same(array(), _email_unproven_run($no, array(array('iys_refusal', 1500)))['log'], 'nothing waits, nothing is recorded');
}

function test_email_unproven_lists_wait_for_the_first_box()
{
	$list = array('pg_email_answer_keep', 5, 3, 'ada@example.com', 'group:8', true);
	$closed = array('pg_email_answer_keep', 5, 3, 'ada@example.com', 'group:9', true);
	$seen = _email_unproven_run(array(3 => 1), array($list, $closed, array('prove')));

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('3 8 1'), $seen['lists'], 'the open list is joined, the closed one not');
	pg_assert_same('group:8 granted account', end($seen['log']), 'and recorded');
	pg_assert_same(array(), _email_unproven_run(array(3 => 0), array($list, array('prove')))['lists'], 'not while the contact is opted out');
}

function test_email_unproven_answer_of_the_preferences_page()
{
	$answer = array('opt_in' => '1', 'lists' => array(8 => true, 9 => false, 13 => true), 'ticked_now' => array(8));

	$written = pg_email_unproven_answer($answer, true, false, false, array(9 => true, 13 => true));
	pg_assert_same(null, $written['answer']['opt_in'], 'a yes is not written');
	pg_assert_same(array(9 => false), $written['answer']['lists'], 'a list left is');
	pg_assert_same(array('marketing', 'group:8'), $written['kept'], 'the new ones wait');

	$written = pg_email_unproven_answer($answer, true, true, true, array(13 => true));
	pg_assert_same(array('group:8'), $written['kept'], 'a contact that is on asks for nothing');
	pg_assert_same(array(), $written['answer']['lists'], 'a locked list that came back empty is no answer');

	$off = array('opt_in' => '0', 'lists' => array(8 => false), 'ticked_now' => array());
	pg_assert_same(null, pg_email_unproven_answer($off, true, false, false, array())['answer']['opt_in'], 'a locked box is no refusal');
	pg_assert_same('0', pg_email_unproven_answer($off, true, true, true, array())['answer']['opt_in'], 'a box switched off is');
	pg_assert_same('0', pg_email_unproven_answer($off, false, false, false, array())['answer']['opt_in'], 'so is one that could be ticked');
}

function test_email_unproven_boxes_are_drawn_locked()
{
	pg_assert_same(array('opt_in', 'contact_group_9'), pg_email_boxes_locked(false, false, array(9 => false)), 'what is off');
	pg_assert_same(array('contact_group_9'), pg_email_boxes_locked(false, true, array(8 => true, 9 => false)), 'what is on can be switched off');
	pg_assert_same(array('opt_in_sms', 'opt_in', 'contact_group_8'), pg_email_boxes_locked(true, true, array(8 => true)), 'a contact not known to be theirs: all');

	$html = '<input type="checkbox" name="opt_in" value="1"><input type="hidden" name="opt_in"><input name="contact_group_81" type="checkbox"/><input id="x" name=\'contact_group_8\' type=\'checkbox\'/>';
	pg_assert_same(
		'<input disabled data-pg-locked type="checkbox" name="opt_in" value="1"><input type="hidden" name="opt_in"><input name="contact_group_81" type="checkbox"/><input disabled data-pg-locked id="x" name=\'contact_group_8\' type=\'checkbox\'/>',
		pg_email_boxes_lock($html, array('opt_in', 'contact_group_8')));
	pg_assert_contains('b.disabled=off||lock(b)', _email_unproven_source('includes/fn/email_preference_lists.php'), 'the script leaves them locked');
}

// Every door that takes an answer for an address nobody has proven asks the
// rule before it writes, and the proof applies what waits.
function test_email_unproven_every_door_asks_the_rule()
{
	$auth = _email_unproven_source('includes/fn/auth.php');

	pg_assert_contains("\$opt_in_written = pg_email_unproven_opt_in(!empty(\$opts['opt_in_asked']), true, \$opt_in, \$email, \$proven ? false : null);", $auth, 'the registration, the Site API with it');
	pg_assert_contains("\$proven = !empty(\$opts['email_proven']);", $auth, 'only the link of the e-mail proves it there');
	pg_assert_same(array('includes/fn/email_confirmation.php', 'includes/fn/membership_activation.php'), array_values(array_filter(
		array('registration_entrance.php', 'membership_entrance.php', 'includes/api/resources/storefront_customer.php', 'includes/fn/email_confirmation.php', 'includes/fn/membership_activation.php'),
		function ($file) {
			return strpos(_email_unproven_source($file), "'email_proven'") !== false;
		})), 'and only the pages behind the links say so');
	pg_assert_contains("&& pg_email_unproven_opt_in(!empty(\$opts['opt_in_asked']), false, \$opt_in, \$email)['kept'];", $auth, 'the membership activation');
	pg_assert_contains('pg_member_register(', _email_unproven_source('includes/api/resources/storefront_customer.php'), 'the Site API has no writer of its own');
	pg_assert_contains('pg_email_answers_kept_apply((int) $user_id);', $auth, 'the proof');
	pg_assert_contains('pg_email_unproven_answer($answer, !$address_proven,', _email_unproven_source('email_preferences.php'), 'E-mail Preferences');
	pg_assert_contains('return pg_marketing_address_refused($email_address);', _email_unproven_source('includes/forms/contact_form.php'), 'one question for the refusal');

	foreach (array('get_email_preferences.php', 'includes/fn/widgets_account.php') as $face) {
		pg_assert_contains('pg_email_boxes_lock(', _email_unproven_source($face), $face);
		pg_assert_contains('pg_email_boxes_locked_note(', _email_unproven_source($face), $face);
	}
}

// A kept answer is neither a consent nor sent to IYS, and it does not make
// the answer before it an old one.
function test_email_unproven_rows_stay_out_of_the_other_readers()
{
	pg_assert_contains("array('panel', 'api', 'erasure', 'upgrade', 'account_unproven')", _email_unproven_source('includes/iys/client.php'), 'IYS');
	pg_assert_contains("(source <> 'account_unproven')", _email_unproven_source('includes/fn/form_subscription.php'), 'the double opt-in form');
	pg_assert_contains("((n.status <> 'pending') OR (c.status = 'pending'))", _email_unproven_source('includes/fn/privacy_retention.php'), 'the clean-up');
	pg_assert_contains("(\$row['status'] ?? '') === 'pending'", _email_unproven_source('includes/workspace/contact_opt_in_undo.php'), 'the undo');
	pg_assert_false(in_array('account_unproven', pg_consent_log_proving_sources(), true), 'the bounce block');
}

function test_email_unproven_note_stands_inside_the_widgets_form()
{
	$note = pg_email_note_apart('<div class="x"><div>Line</div><form method="post" action="/a"><input type="hidden" name="t" value="1"><button type="submit" class="b">Go</button></form></div>');
	pg_assert_same('<div class="x"><div>Line</div><button form="pg-confirm-address-form" type="submit" class="b">Go</button></div>', $note['inside']);
	pg_assert_same('<form id="pg-confirm-address-form" method="post" action="/a"><input type="hidden" name="t" value="1"></form>', $note['form']);
	pg_assert_same(array('inside' => '<p>Line</p>', 'form' => ''), pg_email_note_apart('<p>Line</p>'));

	$semantic = function ($tag, $children, $class = '', $name = '') {
		return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class, '_attrs' => ($name === '') ? array() : array(array('name' => 'name', 'value' => $name))), 'children' => $children);
	};
	$line = $semantic('div', array($semantic('input', array(), '', 'opt_in'), $semantic('label', array())), 'form-check');

	// Above the line of the box, in the card.
	$tree = array('type' => 'root', 'children' => array($semantic('div', array($semantic('h4', array()), $line), 'card')));
	pg_email_note_place($tree, 'NOTE');
	pg_assert_same('NOTE', $tree['children'][0]['children'][1]['props']['html']);
	pg_assert_same('form-check', $tree['children'][0]['children'][2]['props']['cssClass']);

	// Never as a column of a row: above the row.
	$tree = array('type' => 'root', 'children' => array($semantic('div', array($line), 'row')));
	pg_email_note_place($tree, 'NOTE');
	pg_assert_same('NOTE', $tree['children'][0]['props']['html']);
	pg_assert_same('row', $tree['children'][1]['props']['cssClass']);
}

function test_email_unproven_yes_of_somebody_else_ends_no_waiting_answer()
{
	$row = function ($id, $user_id, $status, $source) {
		return array('id' => $id, 'created_at' => 100 + $id, 'user_id' => $user_id, 'channel' => 'email', 'purpose' => 'marketing', 'status' => $status, 'source' => $source);
	};
	$no = $row(1, 5, 'refused', 'account_unproven');

	pg_assert_same(array('marketing' => false), pg_email_answers_kept(array($no, $row(2, 6, 'granted', 'signup')), 5), 'another account signed up');
	pg_assert_same(array('marketing' => false), pg_email_answers_kept(array($no, $row(2, 0, 'granted', 'checkout')), 5), 'a guest bought');
	pg_assert_same(array(), pg_email_answers_kept(array($no, $row(2, 5, 'granted', 'checkout')), 5), 'the account bought itself');
	pg_assert_same(array(), pg_email_answers_kept(array($no, $row(2, 6, 'granted', 'account')), 5), 'a proven account of the address');
	pg_assert_same(array(), pg_email_answers_kept(array($row(1, 5, 'pending', 'account_unproven'), $row(2, 0, 'refused', 'checkout')), 5), 'a refusal always counts');
}

// Contact 3 is the buyer's own, 1 another of the address.
function test_checkout_box_left_alone_over_a_refusal_writes_nothing()
{
	foreach (array(true, false) as $proven) {
		foreach (array(array(1 => 1, 3 => 0), array(1 => 0, 3 => 0)) as $contacts) {
			$seen = _email_unproven_run($contacts, array(array('checkout', 'leave')), $proven);

			if ($seen === null) {
				pg_assert_true(true, 'no pdo_sqlite on this runner');
				return;
			}

			pg_assert_same(array(''), $seen['answers'], 'the box starts empty');
			pg_assert_same(array_map('strval', $contacts), $seen['contacts'], 'nobody is written');
			pg_assert_same(array(), $seen['log'], 'no answer');
		}
	}
}

function test_checkout_box_ticked_over_a_refusal()
{
	$proven = _email_unproven_run(array(1 => 0, 3 => 0), array(array('checkout', '1')), true);

	if ($proven === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => '1', 3 => '1'), $proven['contacts'], 'the address\'s owner says yes');
	pg_assert_same(array('marketing granted checkout'), $proven['log'], 'one row');

	$unproven = _email_unproven_run(array(1 => 0, 3 => 0), array(array('checkout', '1')));
	pg_assert_same(array(1 => '0', 3 => '0'), $unproven['contacts'], 'kept back');
	pg_assert_same(array('marketing pending account_unproven'), $unproven['log'], 'waits');
	pg_assert_same(array(1 => '1', 3 => '1'), _email_unproven_run(array(1 => 0, 3 => 0), array(array('checkout', '1'), array('prove')))['contacts'], 'the proof applies it');

	$staff = _email_unproven_run(array(1 => 0, 3 => 0), array(array('staff'), array('checkout', '1')), true);
	pg_assert_same(array(1 => '0', 3 => '0'), $staff['contacts'], 'staff signed in as the buyer lift nothing');

	// No contact to read a refusal from: the box was drawn ticked.
	$new = _email_unproven_run(array(1 => 0), array(array('checkout', 'leave', true, true)), true);
	pg_assert_same(array('1'), $new['answers'], 'drawn ticked');
	pg_assert_same(array(1 => '0', 3 => '0 unasked'), $new['contacts'], 'left alone it lifts nothing');
	pg_assert_same(array(), $new['log'], 'and nothing waits');
}

function test_checkout_without_a_refusal_is_as_before()
{
	$seen = _email_unproven_run(array(1 => 1), array(array('checkout', 'leave', false, true)));

	if ($seen === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('1'), $seen['answers'], 'a guest\'s box starts ticked');
	pg_assert_same(array(1 => '1', 3 => '1'), $seen['contacts'], 'a guest');
	pg_assert_same(array(1 => '0', 3 => '0 unasked'), _email_unproven_run(array(1 => 0), array(array('checkout', 'leave', false, true)))['contacts'], 'a guest at an address that refused');
	pg_assert_same(array(1 => '1', 3 => '0'), _email_unproven_run(array(1 => 1), array(array('checkout', '0', false, true)))['contacts'], 'a guest\'s no is the order\'s contact\'s');
	pg_assert_same(array(1 => '1', 3 => '1'), _email_unproven_run(array(1 => 1), array(array('checkout', '0', false, true), array('checkout', '1', false)))['contacts'], 'a guest who comes back to the box');
}

function test_checkout_box_emptied_by_the_buyer()
{
	$run = function ($proven, $prove) {
		return _email_unproven_run(array(1 => 1), array_merge(array(array('db', "INSERT INTO contacts (id, email_address, opt_in, opt_in_unasked) VALUES (3, 'ada@example.com', 0, 1)"), array('checkout', '0')), $prove ? array(array('prove')) : array()), $proven);
	};

	if ($run(true, false) === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => '0', 3 => '0'), $run(true, false)['contacts'], 'a proven address: every contact of it');
	pg_assert_same(array(1 => '1', 3 => '0'), $run(false, false)['contacts'], 'an unproven one: the own contact');
	pg_assert_same(array(1 => '0', 3 => '0'), $run(false, true)['contacts'], 'the others at the proof');
}

function test_sign_up_box_left_empty_waits_for_the_proof()
{
	$no = array('sign_up', '0');
	$log = array('logged', 'refused', 'signup', 5);
	$run = function (array $calls) {
		return _email_unproven_run(array(1 => 1), $calls);
	};

	if ($run(array($no)) === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1 => '1', 3 => '0'), $run(array($no, $log))['contacts'], 'the new contact alone');
	pg_assert_same(array(1 => '0', 3 => '0'), $run(array($no, $log, array('prove')))['contacts'], 'the others at the proof');
	pg_assert_same(array(1 => '1', 3 => '0'), $run(array($no, array('prove')))['contacts'], 'not asked: no row, nothing carried');
	pg_assert_same(array(1 => '1', 3 => '0'), $run(array($no, $log, array('logged', 'granted', 'account', 6), array('prove')))['contacts'], 'a newer proven yes stays');
	pg_assert_same(array(1 => '1', 3 => '0'), $run(array($no, array('logged', 'refused', 'signup', 6), array('prove')))['contacts'], 'another account\'s no is not this one\'s');
}
