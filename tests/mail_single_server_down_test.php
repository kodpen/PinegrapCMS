<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for single e-mails while the site's mail server refuses or does not
 * answer: a public form does not wait on the server and its e-mails are
 * tried again, and a job counts only the e-mails that went.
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

/**
 * The email() calls of a file whose text holds $mark, whitespace folded.
 *
 * @param string $file under pinegrap/
 * @param string $mark
 * @return string[]
 */
function mail_single_calls($file, $mark)
{
	$calls = array();
	$tokens = token_get_all((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($tokens as $start => $token) {
		if (!is_array($token) || ($token[0] !== T_STRING) || ($token[1] !== 'email') || ($tokens[$start + 1] !== '(')) {
			continue;
		}

		$call = '';
		$depth = 0;

		for ($i = $start + 1; $i < count($tokens); $i++) {
			$call .= is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
			$depth += ($tokens[$i] === '(') ? 1 : (($tokens[$i] === ')') ? -1 : 0);

			if ($depth === 0) {
				break;
			}
		}

		if (strpos($call, $mark) !== false) {
			$calls[] = preg_replace('/\s+/', ' ', $call);
		}
	}

	return $calls;
}

// Signing up and activating a membership: the account is made before the
// notice to the staff, which went at once, so the new member waited on the
// mail server and a refusal lost the notice.
function test_mail_single_member_notices_queued()
{
	foreach (array('REGISTRATION_EMAIL_ADDRESS', 'MEMBERSHIP_EMAIL_ADDRESS') as $address) {
		$calls = mail_single_calls('includes/fn/auth.php', "=> " . $address);

		pg_assert_same(1, count($calls), $address);
		pg_assert_true((bool) preg_match("/'queue'\s*=> true/", $calls[0]), $address . ' is queued');
	}
}

// The affiliate sign-up sends up to two e-mails, one of them the approval
// request the application waits on.
function test_mail_single_affiliate_sign_up_queued()
{
	$calls = mail_single_calls('affiliate_sign_up_form.php', "'to'");

	pg_assert_same(3, count($calls));

	foreach ($calls as $call) {
		pg_assert_contains("'queue' => true", $call);
	}
}

// The profile is switched off before the e-mail that tells the customer, so
// no later run sends it again: a refused one has to be tried by the queue,
// and the activity log counts only those handed on.
function test_mail_single_ended_profile_mail_queued_and_counted()
{
	$calls = mail_single_calls('recurring_payment_job.php', "'recurring_profile_disabled_email_subject'");
	pg_assert_same(1, count($calls));
	pg_assert_contains("'queue' => true", $calls[0]);

	$source = preg_replace('/\s+/', ' ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/recurring_payment_job.php'));
	pg_assert_contains('if ($sent) { $number_of_emails_sent++; }', $source);
}
