<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the counts beside the contact groups of Contacts
 * (pg_contact_group_counts()) and Create Campaign
 * (pg_email_campaign_group_counts()): one read for any number of groups, and
 * the numbers the function for one group and a campaign's own recipient
 * query give. The site is read by helpers/contact_group_counts_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The answers for a site; null where the run is not possible.
function contact_group_counts_test_run($site)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/contact_group_counts_run.php') . ' ' . escapeshellarg(json_encode($site)) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($answer) ? $answer : null;
}

// One group of each kind.
function contact_group_counts_test_site($user = array('role' => 0))
{
	return array(
		'user' => $user,
		'contacts' => array(
			array(1, 'ada@example.test', 1),
			array(2, 'ADA@example.test ', 1),
			array(3, 'can@example.test', 0),
			array(4, '', 1),
			array(5, 'ece@example.test', 1),
			array(6, 'efe@example.test', 1),
			array(7, 'nobody@example.test', 1),
		),
		'contact_groups' => array(
			array(1, 'By hand', 0, 'static'),
			array(2, 'By rules', 0, 'dynamic'),
			array(3, 'Newsletter', 1, 'static'),
			array(4, 'Empty', 0, 'static'),
			array(5, 'No address', 0, 'static'),
			array(6, 'Opted out', 0, 'static'),
			array(7, 'Newsletter by rules', 1, 'dynamic'),
			array(8, 'Its contact is gone', 0, 'static'),
		),
		'contacts_contact_groups_xref' => array(
			// Contact 5 is in the first group twice, 99 is no contact any more.
			array(1, 1, 'hand'), array(2, 1, 'hand'), array(3, 1, 'form'), array(4, 1, 'hand'), array(5, 1, 'hand'), array(5, 1, 'product'), array(99, 1, 'hand'),
			array(1, 2, 'rule'), array(3, 2, 'rule'), array(5, 2, 'hand'),
			array(1, 3, 'hand'), array(3, 3, 'hand'), array(4, 3, 'hand'), array(5, 3, 'hand'), array(6, 3, 'hand'),
			array(4, 5, 'hand'),
			array(3, 6, 'hand'),
			array(1, 7, 'rule'), array(6, 7, 'rule'),
			array(99, 8, 'hand'),
			// A row of a group that is gone.
			array(1, 77, 'hand'),
		),
		'opt_in' => array(
			array(1, 3, 1), array(5, 3, 0), array(6, 7, 0),
			// Left from when group 1 was a subscription group: not asked now.
			array(5, 1, 0),
		),
	);
}

function test_contact_group_counts_equal_the_count_of_one_group()
{
	$answer = contact_group_counts_test_run(contact_group_counts_test_site());

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(1 => 6, 2 => 3, 3 => 5, 4 => 0, 5 => 1, 6 => 1, 7 => 2, 8 => 0), $answer['contacts'], 'a contact listed twice counts twice, one that is gone does not');
	pg_assert_same($answer['contacts_single'], $answer['contacts'], 'as get_number_of_contacts()');
	pg_assert_same(array(1 => 6, 3 => 5, 4 => 0, 5 => 1, 6 => 1, 8 => 0), $answer['dialog'], 'the dialog offers the groups filled by hand, with the same numbers');
}

function test_contact_group_counts_campaign_equal_its_recipients()
{
	$answer = contact_group_counts_test_run(contact_group_counts_test_site());

	if ($answer === null) {
		return;
	}

	pg_assert_same($answer['campaign_single'], $answer['campaign'], 'as the recipients of one group');
	pg_assert_same(array('total' => 3, 'opted_in' => 2), $answer['campaign'][1], 'an address once in any letter case; the group\'s old opt-out is not asked');
	pg_assert_same(array('total' => 4, 'opted_in' => 2), $answer['campaign'][3], 'a subscription group asks its own opt-in too');
	pg_assert_same(array('total' => 1, 'opted_in' => 0), $answer['campaign'][6]);
	pg_assert_same(array('total' => 2, 'opted_in' => 1), $answer['campaign'][7]);
	pg_assert_same(array('total' => 0, 'opted_in' => 0), $answer['campaign'][5], 'no address');
}

function test_contact_group_counts_only_the_groups_asked()
{
	$answer = contact_group_counts_test_run(contact_group_counts_test_site(array('role' => 3, 'groups' => array(2, 3))));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(2 => 3, 3 => 5), $answer['contacts']);
	pg_assert_same(array(2 => 3, 3 => 5), $answer['whole_site'], 'other groups are left out');
	pg_assert_same(array(3 => 5), $answer['dialog']);
	pg_assert_same(2, count($answer['campaign']));
	pg_assert_same(array(array(), array()), $answer['nothing'], 'no group, no count');
	pg_assert_same(0, $answer['nothing_queries'], 'and no read');
}

function test_contact_group_counts_one_read_for_any_number_of_groups()
{
	$site = contact_group_counts_test_site();

	for ($id = 101; $id <= 160; $id++) {
		$site['contact_groups'][] = array($id, 'Group ' . $id, $id % 2, 'static');
		$site['contacts_contact_groups_xref'][] = array(($id % 7) + 1, $id, 'hand');
	}

	$answer = contact_group_counts_test_run($site);

	if ($answer === null) {
		return;
	}

	pg_assert_same(68, count($answer['contacts']));
	pg_assert_same(2, $answer['contacts_queries'], 'the counts, and the groups of the dialog');
	pg_assert_same(1, $answer['campaign_queries']);
	ksort($answer['whole_site']);
	pg_assert_same($answer['contacts'], $answer['whole_site'], 'the count of the whole site gives the same numbers');
	pg_assert_same(2, $answer['whole_site_queries'], 'the memberships, and those whose contact is gone');
}

function test_contact_group_counts_screens_use_them()
{
	$contacts = file_get_contents(PG_FUNCTIONS_DIR . '/view_contacts.php');
	pg_assert_same(2, substr_count($contacts, 'get_number_of_contacts('), 'the [None] line of the picker and of the advanced filters alone');
	pg_assert_same(2, substr_count($contacts, "get_number_of_contacts('[' . lang('None') . ']'"));
	pg_assert_contains('pg_contact_list_organize_groups($user, $contact_group_counts)', $contacts, 'the dialog takes the picker\'s counts');

	$campaign = file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_same(1, substr_count($campaign, 'pg_email_campaign_group_counts('));
}

// Contact Groups, Edit Contact Group and Refresh now count the contacts, not
// the membership rows: a row whose contact is gone showed as a member and kept
// the group's Delete button off.
function test_contact_group_screens_count_the_contacts()
{
	foreach (array('view_contact_groups.php', 'edit_contact_group.php', 'includes/panel/audiences.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_contact_group_counts(', $source, $file . ' reads the shared count');
		pg_assert_same(0, preg_match('/COUNT\((\*|contact_id)\)[^"]*FROM contacts_contact_groups_xref/', $source), $file . ' counts no bare rows');
	}
}
