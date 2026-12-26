<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The commercial "custom form submitted" mail of a form with double opt-in,
 * made at the press on the confirmation link
 * (includes/fn/form_submitted_mail.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_subscription.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_submitted_mail.php');

// Form 4 asks for group 6 with double opt-in and was sent an hour ago.
function test_form_submitted_mail_is_due_for_the_links_own_forms()
{
	$now = 1800000000;
	$sent = array('page_id' => 4, 'sent_at' => $now - 3600, 'complete' => true, 'double_opt_in' => true, 'group_id' => 6,
		'group_left' => false, 'quiz_passed' => true, 'held' => false, 'by_staff' => false, 'answer' => '');
	$form = array(4 => $now - 3600);
	$failed = array('quiz_passed' => false, 'answer' => 'yes');

	foreach (array(
		'the form did not ask' => array(array(array()), 6, $form),
		'a yes' => array(array(array('answer' => 'yes')), 6, $form),
		'a no' => array(array(array('answer' => 'no')), 6, array()),
		'another group' => array(array(array()), 8, array()),
		'single opt-in' => array(array(array('double_opt_in' => false)), 6, array()),
		'saved for later' => array(array(array('complete' => false)), 6, array()),
		'held back at the send' => array(array(array('held' => true)), 6, array()),
		'staff typed it in or asked later' => array(array(array('by_staff' => true)), 6, array()),
		'its fee is not paid: the payment starts it' => array(array(array('unpaid' => true)), 6, array()),
		'the link\'s last second' => array(array(array('sent_at' => $now - pg_fs_ttl())), 6, array(4 => $now - pg_fs_ttl())),
		'older than the link lives' => array(array(array('sent_at' => $now - pg_fs_ttl() - 1)), 6, array()),
		'quiz not passed, the link of the group' => array(array(array('quiz_passed' => false)), 6, $form),
		'quiz not passed, a yes, a link without a group' => array(array($failed), 0, $form),
		'the same, the group opted out of' => array(array(array('group_left' => true) + $failed), 0, array()),
		'quiz not passed, not asked, a link without a group' => array(array(array('quiz_passed' => false)), 0, array()),
		'quiz passed, a link without a group' => array(array(array('answer' => 'yes')), 0, array()),
		'the newest that counts' => array(array(
			array('sent_at' => $now - 60, 'answer' => 'no'), array('sent_at' => $now - 600), array('sent_at' => $now - 900)), 6, array(4 => $now - 600)),
		'two forms of one group' => array(array(array('page_id' => 5), array()), 6, array(5 => $now - 3600, 4 => $now - 3600)),
		'nothing sent' => array(array(), 6, array()),
	) as $name => $case) {
		$submissions = array();

		foreach ($case[0] as $change) {
			$submissions[] = $change + $sent;
		}

		pg_assert_same($case[2], pg_form_submitted_mail_due($submissions, $case[1], $now), $name);
	}
}

// Made after the yes is written, at the end of the request; once for a
// profile and an address; on the profile's own schedule.
function test_form_submitted_mail_is_wired_to_the_press()
{
	$confirm = pg_test_function_source('pg_fs_confirm');
	$make_up = pg_test_function_source('pg_form_submitted_mail_make_up');

	pg_assert_true(strpos($confirm, 'pg_form_submitted_mail_later(') > strpos($confirm, "if (!\$opted_in) {\n        return false;"), 'after a failed write returned');
	pg_assert_contains('register_shutdown_function(', pg_test_function_source('pg_form_submitted_mail_later'));
	pg_assert_true(strpos($make_up, 'pg_form_submitted_mail_made(') > strpos($make_up, 'GET_LOCK('), 'looked up under the lock');
	pg_assert_contains("'profile_id'     => (int) \$profile['id']", $make_up);
	pg_assert_true(strpos($make_up, 'due_profile_id') === false, 'not made due at once');
	pg_assert_contains("(email_campaign_profiles.id = '\" . (int) \$properties['profile_id'] . \"')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php'));
}
