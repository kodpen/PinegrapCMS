<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The commercial "joined a contact group" mail of an account or a membership
 * that a form with double opt-in gave, made at the press on the confirmation
 * link (includes/fn/form_join_mail.php).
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

/** The mails after the press (helpers/form_join_mail_run.php); null without pdo_sqlite. */
function _form_join_mail(array $case)
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_join_mail_run.php') . ' ' . escapeshellarg((string) json_encode($case)) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	return is_array($seen) ? ($seen['mails'] ?? null) : (string) $output;
}

// Group 6 is the form's list, 5 the registration group, 7 the membership
// group; one press brings one welcome mail.
function test_form_join_mail_is_made_once_at_the_press()
{
	$old = time() - 604800 - 7200;

	foreach (array(
		'the registration group has the mail' => array(array('profiles' => array('5 commercial')), array('5 commercial')),
		'the membership group has the mail' => array(array('profiles' => array('7 commercial')), array('7 commercial')),
		'both have one: a single mail' => array(array('profiles' => array('5 commercial', '7 commercial')), array('5 commercial')),
		'the list\'s own mail is the one' => array(array('profiles' => array('5 commercial', '6 commercial'), 'made' => array('6 commercial')), array('6 commercial')),
		'a transactional one went at the send' => array(array('profiles' => array('5 transactional', '5 commercial'), 'made' => array('5 transactional')), array('5 transactional', '5 commercial')),
		'only a transactional one: none again' => array(array('profiles' => array('5 transactional'), 'made' => array('5 transactional')), array('5 transactional')),
		'made before' => array(array('joined' => false, 'profiles' => array('5 commercial'), 'made' => array('5 commercial')), array('5 commercial')),
		'the registration group is the list' => array(array('group' => 5, 'joined' => false, 'profiles' => array('5 commercial'), 'sql' => 'UPDATE custom_form_pages SET contact_group_id = 5'), array('5 commercial')),
		'a link without a group' => array(array('group' => 0, 'joined' => false, 'profiles' => array('5 commercial')), array('5 commercial')),
		'no profile' => array(array(), array()),
		'another form\'s link' => array(array('group' => 8, 'profiles' => array('5 commercial')), array()),
		'an account from before the form' => array(array('profiles' => array('5 commercial'), 'sql' => 'UPDATE user SET user_created = ' . $old), array()),
		'a form that opens no account' => array(array('profiles' => array('5 commercial'), 'sql' => 'UPDATE custom_form_pages SET auto_registration = 0'), array()),
		'single opt-in' => array(array('profiles' => array('5 commercial'), 'sql' => 'UPDATE custom_form_pages SET double_opt_in = 0'), array()),
		'a membership another form made' => array(array('profiles' => array('7 commercial'), 'sql' => "UPDATE contacts SET member_id = 'ZZ99'"), array()),
		'a form older than the link lives' => array(array('profiles' => array('5 commercial'), 'sql' => 'UPDATE forms SET submitted_timestamp = ' . $old), array()),
		'sent long ago, paid now' => array(array('profiles' => array('5 commercial'), 'sql' => 'UPDATE forms SET submitted_timestamp = ' . $old . ', paid_at = ' . time()), array('5 commercial')),
		'the contact left the group' => array(array('profiles' => array('5 commercial'), 'sql' => 'DELETE FROM contacts_contact_groups_xref WHERE contact_group_id = 5'), array()),
		'the address was a member already' => array(array('profiles' => array('5 commercial'), 'sql' => "INSERT INTO contacts VALUES (8, 'ada@example.com', 1, ''); INSERT INTO contacts_contact_groups_xref VALUES (8, 5)"), array()),
	) as $name => $case) {
		$seen = _form_join_mail($case[0]);

		if ($seen === null) {
			pg_assert_true(true, 'no pdo_sqlite on this runner');
			return;
		}

		pg_assert_same($case[1], $seen, $name);
	}
}

// The press makes it only when it switched the e-mail on, and the campaigns
// take the asked purpose alone.
function test_form_join_mail_is_wired_to_the_press()
{
	$confirm = pg_test_function_source('pg_fs_confirm');

	pg_assert_contains('$email_was_off = pg_fs_global_opt_out($contact_id);', $confirm);
	pg_assert_true(strpos($confirm, 'pg_form_join_mail_make_up(') > strpos($confirm, 'pg_fs_opt_in_write('), 'after the opt-in is written');
	pg_assert_contains("(email_campaign_profiles.purpose = '\" . e(\$properties['purpose']) . \"')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php'));
}
