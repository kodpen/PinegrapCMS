<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * With double opt-in on, a form writes the person's yes to marketing e-mail
 * only when they press the button on confirm_subscription.php: every door that
 * sends a form (pg_form_contact_part(), includes/fn/form_gives.php) and the
 * press itself (pg_fs_confirm(), includes/fn/form_subscription.php). With
 * single opt-in the yes is written before the join is announced.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');

/** The steps of one door (helpers/double_opt_in_doors_run.php); null without pdo_sqlite. */
function _double_opt_in_door(array $case)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/double_opt_in_doors_run.php') . ' ' . escapeshellarg((string) json_encode($case)) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	return is_array($seen) ? (empty($seen['skipped']) ? $seen : null) : array('output' => $output);
}

// Group 6 is a mailing list and the site's membership group, 5 is no list.
// A contact is "opt_in[ unasked] in groups"; "joined 6 at 1" is the join with
// the opt-in a commercial welcome mail reads.
function test_double_opt_in_yes_is_written_at_the_press_at_every_door()
{
	$press = array('granted marketing', 'joined 6 at 1', 'granted group:6');

	foreach (array(
		'a form sent in one go' => array(array(),
			array('sent' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'an address that refused before' => array(array('refused' => true),
			array('sent' => '0 in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press, 'other' => '0 in ')),
		'a form with a fee' => array(array('door' => 'fee'),
			array('sent' => '0 unasked in ', 'paid' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'a form with a fee, refused before' => array(array('door' => 'fee', 'refused' => true),
			array('sent' => '0 in ', 'paid' => '0 in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press, 'other' => '0 in ')),
		'a form that opens an account' => array(array('groups' => array(5)),
			array('sent' => '0 unasked in 5', 'send_trace' => array('created', 'joined 5 at 0', 'link'), 'press' => array(true), 'pressed' => '1 in 5,6', 'press_trace' => $press)),
		'the account\'s group is the list' => array(array('groups' => array(6)),
			array('sent' => '0 unasked in 6', 'send_trace' => array('created', 'joined 6 at 0', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => array('granted marketing', 'granted group:6'))),
		'the membership group is the list' => array(array('membership' => 1),
			array('sent' => '0 unasked in 6', 'send_trace' => array('created', 'joined 6 at 0', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => array('granted marketing', 'granted group:6'))),
		'a member who turned all e-mail off' => array(array('contact' => 71),
			array('sent' => '0 in ', 'send_trace' => array('link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'a member whose e-mail is on' => array(array('contact' => 71, 'holds' => 1),
			array('sent' => '1 in ', 'send_trace' => array('link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => array('joined 6 at 1', 'granted group:6'), 'made_up' => null)),
		'filled in for somebody else' => array(array('other' => true),
			array('sent' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'no group and no double opt-in is no yes' => array(array('group' => 0, 'double' => 0),
			array('sent' => '0 unasked in ', 'send_trace' => array('created'))),
		'the question ticked' => array(array('field' => array(true, 1, false)),
			array('sent' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'the question ticked, refused before' => array(array('field' => array(true, 1, false), 'refused' => true),
			array('sent' => '0 in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press, 'other' => '0 in ')),
		'the question ticked, with a fee' => array(array('field' => array(true, 1, false), 'door' => 'fee'),
			array('sent' => '0 unasked in ', 'paid' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'the question ticked by a member whose e-mail is off' => array(array('field' => array(true, 1, false), 'contact' => 71),
			array('sent' => '0 in ', 'send_trace' => array('link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'the question ticked, the account\'s group, no list, is the form\'s' => array(array('field' => array(true, 1, false), 'group' => 5, 'groups' => array(5)),
			array('sent' => '0 unasked in 5', 'send_trace' => array('created', 'joined 5 at 0', 'link'), 'press' => array(true), 'pressed' => '1 in 5', 'press_trace' => array('granted marketing', 'granted group:5'))),
		'the question answered no' => array(array('field' => array(true, 0, false)),
			array('sent' => '0 in ', 'send_trace' => array('refused marketing', 'created'))),
		'a field the visitor does not see' => array(array('field' => array(false, 1, false)),
			array('sent' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press)),
		'a field the visitor does not see, refused before' => array(array('field' => array(false, 1, false), 'refused' => true),
			array('sent' => '0 in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => $press, 'other' => '0 in ')),
		'a field staff fill in on the form' => array(array('field' => array(false, 1, true)),
			array('sent' => '1 in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 6', 'press_trace' => array('joined 6 at 1', 'granted group:6'))),
		'the question ticked, single opt-in' => array(array('field' => array(true, 1, false), 'double' => 0),
			array('sent' => '1 in 6', 'send_trace' => array('granted marketing', 'created', 'joined 6 at 1'))),
		'a field the visitor does not see, single opt-in' => array(array('field' => array(false, 1, false), 'double' => 0),
			array('sent' => '1 in 6', 'send_trace' => array('created', 'joined 6 at 1'))),
		'staff, an application or an assistant for a customer' => array(array('door' => 'staff', 'groups' => array(6)),
			array('sent' => '0 unasked in 6', 'send_trace' => array('created', 'joined 6 at 0'))),
		'a press whose opt-in could not be saved' => array(array('fail' => 1),
			array('sent' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(false, true), 'pressed' => '1 in 6', 'press_trace' => array('joined 6 at 0', 'granted marketing', 'granted group:6'))),
		'a quiz not passed, the question ticked' => array(array('quiz_failed' => true, 'field' => array(true, 1, false)),
			array('sent' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'made_up' => array(array(0, false)), 'pressed' => '1 in ', 'press_trace' => array('granted marketing'))),
		'a quiz not passed, the question ticked, refused before' => array(array('quiz_failed' => true, 'field' => array(true, 1, false), 'refused' => true),
			array('sent' => '0 in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in ', 'press_trace' => array('granted marketing'), 'other' => '0 in ')),
		'a quiz not passed, the question ticked, with a fee' => array(array('quiz_failed' => true, 'field' => array(true, 1, false), 'door' => 'fee'),
			array('sent' => '0 unasked in ', 'paid' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in ', 'press_trace' => array('granted marketing'))),
		'a quiz not passed that opens an account, the question ticked' => array(array('quiz_failed' => true, 'field' => array(true, 1, false), 'groups' => array(5)),
			array('sent' => '0 unasked in 5', 'send_trace' => array('created', 'joined 5 at 0', 'link'), 'press' => array(true), 'pressed' => '1 in 5', 'press_trace' => array('granted marketing'))),
		'a quiz not passed, the question answered no' => array(array('quiz_failed' => true, 'field' => array(true, 0, false)),
			array('sent' => '0 in ', 'send_trace' => array('refused marketing', 'created'))),
		'a quiz not passed, no question' => array(array('quiz_failed' => true),
			array('sent' => '0 unasked in ', 'send_trace' => array('created'))),
		'a quiz not passed, a field the visitor does not see' => array(array('quiz_failed' => true, 'field' => array(false, 1, false)),
			array('sent' => '0 unasked in ', 'send_trace' => array('created'))),
		'a quiz not passed by a member whose e-mail is on' => array(array('quiz_failed' => true, 'field' => array(true, 1, false), 'contact' => 71, 'holds' => 1),
			array('sent' => '1 in ', 'send_trace' => array())),
		'an address past its day, the question ticked' => array(array('hold' => true, 'field' => array(true, 1, false)),
			array('sent' => '0 unasked in ', 'send_trace' => array('created'))),
		'an address past its day, the question ticked, with a fee' => array(array('hold' => true, 'field' => array(true, 1, false), 'door' => 'fee', 'groups' => array(5)),
			array('paid' => '0 unasked in 5', 'send_trace' => array('created', 'joined 5 at 0'))),
		'a group that is no list' => array(array('group' => 5),
			array('sent' => '0 unasked in ', 'send_trace' => array('created', 'link'), 'press' => array(true), 'pressed' => '1 in 5', 'press_trace' => array('granted marketing', 'joined 5 at 1', 'granted group:5'))),
		'the account\'s group, no list, is the form\'s' => array(array('group' => 5, 'groups' => array(5)),
			array('sent' => '0 unasked in 5', 'send_trace' => array('created', 'joined 5 at 0'))),
		'the button pressed twice' => array(array('twice' => true, 'groups' => array(5)),
			array('press' => array(true), 'made_up' => array(array(6, true)), 'pressed' => '1 in 5,6', 'press_trace' => array_merge($press, array('again', 'granted group:6')))),
		'the button of a yes without a group pressed twice' => array(array('twice' => true, 'quiz_failed' => true, 'field' => array(true, 1, false)),
			array('press' => array(true), 'made_up' => array(array(0, false)), 'pressed' => '1 in ', 'press_trace' => array('granted marketing', 'again'))),
		'single opt-in' => array(array('double' => 0),
			array('sent' => '1 in 6', 'send_trace' => array('created', 'joined 6 at 1'), 'made_up' => null)),
		'single opt-in, a form that opens an account' => array(array('double' => 0, 'groups' => array(5)),
			array('sent' => '1 in 5,6', 'send_trace' => array('created', 'joined 5 at 1', 'joined 6 at 1'), 'made_up' => null)),
		'single opt-in, refused before' => array(array('double' => 0, 'refused' => true),
			array('sent' => '1 in 6', 'send_trace' => array('created', 'joined 6 at 1'), 'other' => '0 in ')),
		'single opt-in with a fee' => array(array('double' => 0, 'door' => 'fee'),
			array('sent' => '0 unasked in ', 'paid' => '1 in 6', 'send_trace' => array('created', 'granted marketing', 'joined 6 at 1'))),
		'single opt-in with a fee, the payment recorded twice' => array(array('double' => 0, 'door' => 'fee', 'twice' => 1),
			array('paid' => '1 in 6', 'send_trace' => array('created', 'granted marketing', 'joined 6 at 1'))),
		'single opt-in with a fee, a member whose e-mail is off' => array(array('double' => 0, 'door' => 'fee', 'contact' => 71),
			array('sent' => '0 in ', 'paid' => '1 in 6', 'send_trace' => array('granted marketing', 'joined 6 at 1'))),
		'single opt-in with a fee, the question answered no' => array(array('double' => 0, 'door' => 'fee', 'contact' => 71, 'field' => array(true, 0, false)),
			array('paid' => '0 in 6', 'send_trace' => array('refused marketing', 'joined 6 at 0'))),
		'single opt-in with a fee, refused before, the question answered no' => array(array('double' => 0, 'door' => 'fee', 'refused' => true, 'field' => array(true, 0, false)),
			array('paid' => '0 in 6', 'send_trace' => array('refused marketing', 'created', 'joined 6 at 0'), 'other' => '0 in ')),
		'single opt-in with a fee, refused before the payment by its link' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'unsubscribe', 0)),
			array('paid' => '0 unasked in 6', 'send_trace' => array('created', 'joined 6 at 0'))),
		'single opt-in with a fee, refused before the payment by staff' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'panel', 0)),
			array('paid' => '0 unasked in 6', 'send_trace' => array('created', 'joined 6 at 0'))),
		'single opt-in with a fee, refused before the payment at a sign-up by an account that proved the address' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'signup', 8)),
			array('paid' => '0 unasked in 6', 'send_trace' => array('created', 'joined 6 at 0'))),
		'single opt-in with a fee, refused before the payment on the form\'s own contact by a guest' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('own', 'checkout', 0)),
			array('paid' => '0 unasked in 6', 'send_trace' => array('created', 'joined 6 at 0'))),
		'single opt-in with a fee, refused before the payment by an account that has not proven the address' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'account_unproven', 9)),
			array('paid' => '1 in 6')),
		'single opt-in with a fee, refused before the payment at a sign-up by such an account' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'signup', 9)),
			array('paid' => '1 in 6')),
		'single opt-in with a fee, refused before the payment at a checkout by a guest' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'checkout', 0)),
			array('paid' => '1 in 6')),
		'single opt-in with a fee, refused before the payment at a checkout by an account of another address' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'checkout', 10)),
			array('paid' => '1 in 6')),
		'single opt-in with a fee, refused before the payment on a form by nobody known' => array(array('double' => 0, 'door' => 'fee', 'refused_unpaid' => array('other', 'form', 0)),
			array('paid' => '1 in 6')),
		'single opt-in, a member whose e-mail is off, sent twice' => array(array('double' => 0, 'contact' => 71, 'again' => 1),
			array('sent' => '1 in 6', 'send_trace' => array('granted marketing', 'joined 6 at 1'))),
		'single opt-in, a member who left the list' => array(array('double' => 0, 'contact' => 71, 'left' => true),
			array('sent' => '1 in 6', 'send_trace' => array('granted group:6', 'granted marketing', 'joined 6 at 1'))),
		'single opt-in, a member who left the list, the question ticked' => array(array('double' => 0, 'contact' => 71, 'left' => true, 'field' => array(true, 1, false)),
			array('sent' => '1 in 6', 'send_trace' => array('granted marketing', 'granted group:6', 'joined 6 at 1'))),
		'single opt-in, a member who left the list, the question answered no' => array(array('double' => 0, 'contact' => 71, 'left' => true, 'field' => array(true, 0, false)),
			array('sent' => '0 in 6', 'send_trace' => array('refused marketing', 'joined 6 at 0, left'))),
	) as $door => $case) {
		$seen = _double_opt_in_door($case[0]);

		if ($seen === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		pg_assert_same($case[1], isset($seen['output']) ? $seen : array_intersect_key($seen + array('made_up' => null), $case[1]), $door);
		pg_assert_same(isset($case[1]['press']), isset($seen['press']), $door . ': a link is mailed');
	}
}

// A refusal given after the link was mailed ends it; one from before does not.
function test_double_opt_in_a_later_refusal_wins_over_the_link()
{
	foreach (array(60 => true, -60 => false) as $after => $expected) {
		$seen = _double_opt_in_door(array('refuse' => $after));

		if ($seen === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		pg_assert_same($expected, $seen['refused_since'] ?? $seen, $after . ' seconds after the link');
	}

	foreach (array(
		'a guest, on the contact itself' => array(array('own', 'checkout', 0), true),
		'staff' => array(array('other', 'panel', 0), true),
		'a mailed link' => array(array('other', 'unsubscribe', 0), true),
		'the provider' => array(array('other', 'complaint', 0), true),
		'an account that proved the address' => array(array('other', 'checkout', 8), true),
		'an account that has not' => array(array('other', 'account_unproven', 9), false),
		'a sign-up of such an account' => array(array('other', 'signup', 9), false),
		'a guest' => array(array('other', 'checkout', 0), false),
		'an account of another address' => array(array('other', 'form', 10), false),
	) as $who => $case) {
		$seen = _double_opt_in_door(array('refuse' => 60, 'refuse_by' => $case[0]));
		pg_assert_same($case[1], $seen['refused_since'] ?? $seen, 'refused by ' . $who);
	}

	$link = array('s' => str_repeat('a', 64), 't' => 1000);
	pg_assert_same('expired', pg_fs_link_state($link, $link['s'], 1060, false, true));
	pg_assert_same('confirm', pg_fs_link_state($link, $link['s'], 1060, false, false));
	pg_assert_contains('pg_fs_refused_since($pg_fs_contact_id,', pg_test_read_source(PG_FUNCTIONS_DIR . '/confirm_subscription.php'));
}

// The doors of the table are the form's own setting handed on: the site's
// form, and one saved for later and finished.
function test_double_opt_in_setting_reaches_the_contact_part()
{
	pg_assert_contains("'double_opt_in'            => \$double_opt_in,", pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php'));
	pg_assert_contains("(pg_fs_ready() ? 'double_opt_in' : '0 AS double_opt_in')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php'));
	pg_assert_contains('&& pg_fs_opt_in_waits($double_opt_in, $contact_group_id, $field_asked, ', pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php'));
	pg_assert_contains('pg_fs_opt_in_waits(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php'));
	pg_assert_contains(') + $settings, array(', pg_test_function_source('pg_form_finish_give'));
}
