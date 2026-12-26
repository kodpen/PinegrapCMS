<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/support_request_address.php: when an account's new
 * address is proven, its support requests follow it from an address that had
 * been proven too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _support_request_address_run(array $steps)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/support_request_address_run.php') . ' '
		. escapeshellarg((string) json_encode($steps)) . ' 2>&1');
	$seen = json_decode((string) $output, true);
	pg_assert_true(is_array($seen), 'the helper answered: ' . (is_array($seen) ? '' : (string) $output));

	return $seen;
}

function _support_request_address_source($file)
{
	return (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function test_support_request_address_not_proven_stays_and_staff_are_told()
{
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org')));

	pg_assert_same('Ana@Example.com', $seen['kept'][1], 'the open one stays');
	pg_assert_same('Ana@Example.com', $seen['answered'][1], 'and is answered there');
	pg_assert_contains('another e-mail address', $seen['notice'][1]);
	pg_assert_contains('another e-mail address', $seen['notice'][2], 'a closed one too');
	pg_assert_same('', $seen['notice'][4], 'another mailbox: no line at the reply box');
	pg_assert_same('', $seen['notice'][5], 'a contact alone');
	pg_assert_same('', $seen['notice'][6], 'another account');
}

function test_support_request_address_proven_open_ones_follow()
{
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('prove', 1)));

	pg_assert_same('bea@example.org', $seen['kept'][1], 'open');
	pg_assert_same('bea@example.org', $seen['kept'][3], 'waiting');
	pg_assert_same('ana@example.com', $seen['kept'][2], 'the closed one waits');
	pg_assert_same('bea@example.org', $seen['answered'][2], 'but an answer to it goes to the new address');
	pg_assert_same('ana@work.example', $seen['kept'][4], 'another mailbox stays');
	pg_assert_same('ana@home.example', $seen['kept'][12]);
	pg_assert_same('ana@example.com', $seen['kept'][5], 'a contact alone stays');
	pg_assert_same('cem@example.com', $seen['kept'][6], 'another account stays');
	pg_assert_same('', implode('', $seen['notice']), 'nothing left to say at the reply box');
}

function test_support_request_address_closed_one_follows_when_it_opens()
{
	$steps = array(array('change', 1, 'bea@example.org'), array('prove', 1), array('status', 2, 'open'));
	pg_assert_same('bea@example.org', _support_request_address_run($steps)['kept'][2]);

	// Opened before the proof, it follows at the proof.
	$steps = array(array('change', 1, 'bea@example.org'), array('status', 2, 'open'));
	pg_assert_same('ana@example.com', _support_request_address_run($steps)['kept'][2]);
	pg_assert_same('bea@example.org', _support_request_address_run(array_merge($steps, array(array('prove', 1))))['kept'][2]);
}

function test_support_request_address_two_changes_in_a_row()
{
	$proven = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('prove', 1), array('change', 1, 'eda@example.org'), array('prove', 1)));

	pg_assert_same('eda@example.org', $proven['kept'][1]);
	pg_assert_same(array('Ana@Example.com', 'bea@example.org'), $proven['lines'][1]);
	pg_assert_same(array(1, 2, 5, 6, 7), $proven['shown'], 'mails of all three addresses');

	// The first was never proven: no mail went there, and none is named.
	$skipped = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('change', 1, 'eda@example.org'), array('prove', 1)));

	pg_assert_same('eda@example.org', $skipped['kept'][1]);
	pg_assert_same(array('Ana@Example.com'), $skipped['lines'][1]);
	pg_assert_same(array(1, 2, 7), $skipped['shown']);

	// Back to the first address before any proof: nothing moves.
	$back = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('change', 1, 'ana@example.com'), array('prove', 1)));

	pg_assert_same('Ana@Example.com', $back['kept'][1]);
	pg_assert_same('', $back['notice'][1]);
}

function test_support_request_address_never_proven_old_one_stays()
{
	$steps = array(array('unproven', 1), array('change', 1, 'bea@example.org'), array('prove', 1), array('status', 2, 'open'));
	$seen = _support_request_address_run($steps);

	pg_assert_same('Ana@Example.com', $seen['kept'][1], 'the open one stays');
	pg_assert_same('Ana@Example.com', $seen['answered'][1], 'and is answered there');
	pg_assert_same('ana@example.com', $seen['kept'][2], 'the one opened again too');
	pg_assert_same(array('Ana@Example.com'), $seen['lines'][1], 'its line is written all the same');
	pg_assert_contains('Answers to this request still go to the address above.', $seen['notice'][1]);
	pg_assert_same(array(1, 2), $seen['shown'], 'nothing more on its page');
	pg_assert_same(array(1, 2), $seen['visible']);

	// Before the proof the reply box says so as for any other.
	pg_assert_contains('Until that address is confirmed', _support_request_address_run(array_slice($steps, 0, 2))['notice'][1]);
}

function test_support_request_address_two_changes_one_of_them_proven()
{
	// The first never proven, the second proven: a later proof moves neither
	// the request of the first nor opens its address to another.
	$seen = _support_request_address_run(array(array('unproven', 1), array('change', 1, 'bea@example.org'), array('prove', 1),
		array('begin', 4, 'bea@example.org'), array('change', 1, 'eda@example.org'), array('prove', 1)));

	pg_assert_same('Ana@Example.com', $seen['kept'][1]);
	pg_assert_same(array(1, 2), $seen['shown']);
	pg_assert_same('eda@example.org', $seen['kept'][4], 'the one begun at the proven address follows');

	// The first proven, the second not: what began at the second stays there.
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('begin', 4, 'bea@example.org'),
		array('change', 1, 'eda@example.org'), array('prove', 1)));

	pg_assert_same('eda@example.org', $seen['kept'][1]);
	pg_assert_same(array(1, 2, 7), $seen['shown']);
	pg_assert_same('bea@example.org', $seen['kept'][4]);
	pg_assert_contains('Answers to this request still go', $seen['notice'][4]);
}

function test_support_request_address_unmarked_line_counts_as_not_proven()
{
	pg_assert_same('T1 a@example.com', pg_support_request_address_mark(1, ' a@example.com '));
	pg_assert_same('T1 proven a@example.com', pg_support_request_address_mark(1, 'a@example.com', true));
}

function test_support_request_address_hides_somebody_elses_mail_before_and_after()
{
	$steps = array();

	foreach (array(array(1, 2), array(1, 2), array(1, 2, 5, 6)) as $index => $expected) {
		$seen = _support_request_address_run($steps);
		pg_assert_same($expected, $seen['shown'], 'the query, step ' . $index);
		pg_assert_same($expected, $seen['visible'], 'the check, step ' . $index);
		$steps[] = ($index === 0) ? array('change', 1, 'bea@example.org') : array('prove', 1);
	}
}

function test_support_request_address_line_names_the_old_address()
{
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org')));

	pg_assert_same(array(101, 102, 103), $seen['parents'], 'one line each, under its card');
	pg_assert_contains('#T1 ', $seen['words'][0]);
	pg_assert_contains('`Ana@Example.com`', $seen['words'][0]);
	pg_assert_false(strpos(implode('', $seen['words']), 'bea@') !== false, 'the unproven address is not named');
	pg_assert_same(array(), $seen['lines'][12], 'request 12 has none of request 1\'s');
	pg_assert_same($seen['newest'], $seen['channel_last'], 'the channel knows its newest message');
}

function test_support_request_address_line_counts_for_its_account_alone()
{
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('prove', 1), array('user', 1, 2)));

	pg_assert_same(array(), $seen['lines'][1], 'the request passed to another account');
	pg_assert_same(array(5, 6), $seen['shown']);
	pg_assert_same('bea@example.org', $seen['answered'][1]);
}

function test_support_request_address_is_wired()
{
	$changed = _support_request_address_source('includes/fn/account_address_changed.php');
	$lines = strpos($changed, 'pg_support_request_address_lines($user_id, $old_address, (bool) $was_proven);');
	$follow = strpos($changed, 'pg_support_requests_follow_account($user_id);');
	pg_assert_true(($lines !== false) && ($follow !== false) && ($lines < $follow), 'a change that is proven already moves at once');
	pg_assert_contains('pg_support_requests_follow_account((int) $user_id);', _support_request_address_source('includes/fn/auth.php'));

	// Every write that opens a conversation of a mailbox takes it along.
	foreach (array('includes/workspace/mail.php', 'includes/workspace/mail_status.php', 'includes/workspace/mail_reply.php',
		'includes/workspace/mail_send.php', 'includes/workspace/mail_sent_folder.php', 'includes/fn/form_reply.php') as $file) {
		pg_assert_contains('pg_support_request_address_follow(', _support_request_address_source($file), $file);
	}

	pg_assert_contains('$addresses = pg_support_request_addresses($conversation);', _support_request_address_source('includes/fn/support_requests.php'));
	pg_assert_contains("'notice' => \$form['notice']", _support_request_address_source('includes/workspace/actions.php'));
	pg_assert_contains('data.notice', _support_request_address_source('assets/js/workspace_mail.js'));
}

// My Account, the reply box and a record that passes to another account.
function test_support_request_address_an_earlier_proven_one_keeps_its_link()
{
	$seen = _support_request_address_run(array());
	pg_assert_same(array(1 => true, 2 => true, 3 => true, 12 => false), $seen['opens'][1], 'the address of the account; 4 came by mail from another mailbox');
	pg_assert_same(array(6 => true), $seen['opens'][2]);
	pg_assert_same(array(12), array_keys(array_filter($seen['unproven'])));

	// The new address is not proven yet; then it is, and the closed one waits.
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org')));
	pg_assert_same(array(1 => true, 2 => true, 3 => true, 12 => false), $seen['opens'][1], 'kept under the earlier one');

	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('prove', 1)));
	pg_assert_same('ana@example.com', $seen['kept'][2]);
	pg_assert_same(array(1 => true, 2 => true, 3 => true, 12 => false), $seen['opens'][1]);

	// Sent from the site: staff read no line either.
	$seen = _support_request_address_run(array(array('form', 2), array('change', 1, 'bea@example.org'), array('prove', 1)));
	pg_assert_false($seen['unproven'][2]);
	pg_assert_true($seen['unproven'][12]);
}

function test_support_request_address_an_earlier_one_never_proven_gives_no_link()
{
	$seen = _support_request_address_run(array(array('form', 1), array('unproven', 1), array('change', 1, 'bea@example.org'), array('prove', 1)));

	pg_assert_same(array(1 => false, 12 => false), $seen['opens'][1], 'those sent from the site are listed');
	pg_assert_true($seen['unproven'][1]);

	// One that begins later with the address the account has left.
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('prove', 1), array('begin', 12, 'ana@example.com')));
	pg_assert_same(false, $seen['opens'][1][12], 'was never kept under it');

	// The lines of the account before say nothing of the one after.
	$seen = _support_request_address_run(array(array('change', 1, 'bea@example.org'), array('form', 2), array('user', 2, 2)));
	pg_assert_same(array(2 => false, 6 => true), $seen['opens'][2]);
}

function test_support_request_address_the_record_passes_to_another_account()
{
	$seen = _support_request_address_run(array(array('form', 2), array('form', 5), array('change', 1, 'bea@example.org'), array('prove', 1)));
	pg_assert_same(array(2 => null, 5 => 0, 12 => 0), $seen['goes'], 'kept under an earlier proven address: it stays; the others are tied to nobody');

	// The second account has proven that address since: the two cannot be told apart.
	$seen = _support_request_address_run(array(array('form', 2), array('change', 1, 'bea@example.org'), array('prove', 1),
		array('change', 2, 'ana@example.com'), array('prove', 2)));
	pg_assert_same(array(2 => 0, 12 => 0), $seen['goes']);

	$seen = _support_request_address_run(array(array('change', 2, 'ana@home.example'), array('prove', 2)));
	pg_assert_same(array(12 => 2), $seen['goes'], 'made with the new account\'s address: it goes along');
}

function test_support_request_address_mark_names_a_proven_one()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');

	pg_assert_same(array('conversation_id' => 12, 'address' => 'ana@example.com'), pg_support_request_address_mark_proven(pg_support_request_address_mark(12, 'ana@example.com', true)));

	foreach (array(pg_support_request_address_mark(12, 'ana@example.com'), 'report.pdf', 'T12 proven ', 'XT12 proven a@example.com', '') as $mark) {
		pg_assert_same(null, pg_support_request_address_mark_proven($mark), $mark);
	}
}
