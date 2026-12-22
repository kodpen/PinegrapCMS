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
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	preg_match_all('/\bemail\((array(\((?:[^()]++|(?2))*\)))\)/', $source, $calls);

	return array_values(array_filter(array_map(function ($call) {
		return preg_replace('/\s+/', ' ', $call);
	}, $calls[0]), function ($call) use ($mark) {
		return strpos($call, $mark) !== false;
	}));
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
