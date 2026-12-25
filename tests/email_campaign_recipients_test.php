<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Create Campaign recipient rule
 * (includes/fn/email_campaign_recipients.php): a commercial campaign takes
 * only contacts opted in globally and to a subscription group, a
 * transactional one takes every contact of the group with an address; the
 * group list shows both counts. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_recipients.php');

function email_campaign_recipients_test_squash($sql)
{
	return trim(preg_replace('/\s+/', ' ', $sql));
}

function test_email_campaign_recipients_opt_in_required()
{
	pg_assert_true(pg_email_campaign_opt_in_required('commercial'), 'commercial needs opt-in');
	pg_assert_false(pg_email_campaign_opt_in_required('transactional'), 'transactional does not');
	pg_assert_true(pg_email_campaign_opt_in_required(''), 'unknown purpose needs opt-in');
	pg_assert_true(pg_email_campaign_opt_in_required(null), 'missing purpose needs opt-in');
}

function test_email_campaign_recipients_commercial_query()
{
	$sql = email_campaign_recipients_test_squash(pg_email_campaign_recipient_query('commercial', true));
	pg_assert_contains('(contacts_contact_groups_xref.contact_group_id = ?)', $sql, 'group placeholder');
	pg_assert_contains('(contacts.opt_in = 1)', $sql, 'global opt-in');
	pg_assert_contains('LEFT JOIN opt_in ON', $sql, 'group opt-in joined');
	pg_assert_contains('((opt_in.opt_in = 1) OR (opt_in.opt_in IS NULL))', $sql, 'group opt-in');
	pg_assert_contains("(contacts.email_address != '')", $sql, 'address required');

	$sql = email_campaign_recipients_test_squash(pg_email_campaign_recipient_query('commercial', false));
	pg_assert_contains('(contacts.opt_in = 1)', $sql, 'global opt-in without subscription');
	pg_assert_false(strpos($sql, 'opt_in.opt_in') !== false, 'no group opt-in without subscription');
}

function test_email_campaign_recipients_transactional_query()
{
	foreach (array(true, false) as $subscription) {
		$sql = email_campaign_recipients_test_squash(pg_email_campaign_recipient_query('transactional', $subscription));
		pg_assert_contains('(contacts_contact_groups_xref.contact_group_id = ?)', $sql, 'group placeholder');
		pg_assert_contains("(contacts.email_address != '')", $sql, 'address still required');
		pg_assert_false(strpos($sql, 'opt_in = 1') !== false, 'no opt-in filter');
		pg_assert_contains('SELECT contacts.id, contacts.email_address FROM', $sql, 'id and address');
	}
}

function test_email_campaign_recipients_count_query()
{
	$sql = email_campaign_recipients_test_squash(pg_email_campaign_group_count_query(true));
	// A campaign has one recipient row per address (lower case), so an address
	// held by two contacts of the group counts once, and one with an accent apart.
	pg_assert_contains('COUNT(DISTINCT CAST(LOWER(RTRIM(contacts.email_address)) AS BINARY)) AS total', $sql, 'total counts addresses');
	pg_assert_contains('COUNT(DISTINCT CASE WHEN (contacts.opt_in = 1) AND ((opt_in.opt_in = 1) OR (opt_in.opt_in IS NULL)) THEN CAST(LOWER(RTRIM(contacts.email_address)) AS BINARY) END) AS opted_in', $sql, 'opted-in count follows the commercial rule, once per address');
	pg_assert_contains("WHERE (contacts_contact_groups_xref.contact_group_id = ?) AND (contacts.email_address != '')", $sql, 'group and address');

	$sql = email_campaign_recipients_test_squash(pg_email_campaign_group_count_query(false));
	pg_assert_contains('COUNT(DISTINCT CASE WHEN (contacts.opt_in = 1) THEN CAST(LOWER(RTRIM(contacts.email_address)) AS BINARY) END) AS opted_in', $sql, 'global opt-in only');
	pg_assert_false(strpos($sql, 'LEFT JOIN opt_in') !== false, 'no group join');
}

function test_email_campaign_recipients_group_label()
{
	pg_assert_same('Orders &amp; Co (' . lang(array('string' => '{var:1}, opted in {var:2}', 'vars' => array(pg_format_number(23, 0), pg_format_number(3, 0)))) . ')', pg_email_campaign_group_label('Orders & Co', 23, 3), 'both counts');
	pg_assert_same('News (' . pg_format_number(5, 0) . ')', pg_email_campaign_group_label('News', 5, '5'), 'one count when all opted in');
}

function test_email_campaign_recipients_used_by_create()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	$pick = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');
	pg_assert_contains("pg_email_campaign_pick_recipients(\$user, \$_POST['purpose']", $src, 'the screen picks with the purpose');
	pg_assert_contains("pg_email_campaign_recipient_query(\$purpose, \$email_subscription == 1)", $pick, 'recipients follow the purpose');
	pg_assert_false(strpos($pick, 'AND (contacts.opt_in = 1)') !== false, 'no fixed opt-in filter in the pick');
	pg_assert_contains('pg_email_campaign_group_count_query(', $src, 'group list counts both');
	pg_assert_contains('pg_email_campaign_group_label(', $src, 'group label');
	pg_assert_false(strpos($src, 'AND (contacts.opt_in = 1)') !== false, 'no fixed opt-in filter left');
}

function test_email_campaign_recipients_purpose_card_warns()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_form.php');
	$html = pg_email_campaign_purpose_card('commercial');
	pg_assert_contains(lang('Use transactional only for real transaction and relationship notices (service outage, terms change, delivery schedule); promotional text is sent as commercial.'), $html, 'warning on the transactional choice');
}

function test_email_campaign_recipients_one_placeholder()
{
	foreach (array('commercial', 'transactional') as $purpose) {
		foreach (array(true, false) as $subscription) {
			pg_assert_same(1, substr_count(pg_email_campaign_recipient_query($purpose, $subscription), '?'), 'recipient query ' . $purpose);
			pg_assert_same(1, substr_count(pg_email_campaign_group_count_query($subscription), '?'), 'count query');
		}
	}
}

function test_email_campaign_recipients_note_cases()
{
	pg_assert_same(null, pg_email_campaign_recipients_note(3, 2, 1, true, true), 'a listed group: no note');

	pg_assert_same(array('case' => 'no_group', 'doors' => array('add_contact_group')), pg_email_campaign_recipients_note(0, 0, 0, true, true), 'no group, may add one');
	pg_assert_same(array('case' => 'no_group', 'doors' => array()), pg_email_campaign_recipients_note(0, 0, 0, true, false), 'no group, may not add one');

	pg_assert_same(array('case' => 'no_access', 'doors' => array()), pg_email_campaign_recipients_note(4, 0, 0, false, false), 'groups the person does not reach');

	pg_assert_same(array('case' => 'no_address', 'doors' => array('add_contact', 'import_contacts')), pg_email_campaign_recipients_note(4, 2, 0, true, false), 'reached groups with no address, may open Contacts');
	pg_assert_same(array('case' => 'no_address', 'doors' => array()), pg_email_campaign_recipients_note(4, 2, 0, false, false), 'reached groups with no address, no Contacts right');
}

function test_email_campaign_recipients_note_html()
{
	$html = pg_email_campaign_recipients_note_html(array('case' => 'no_address', 'doors' => array('add_contact', 'import_contacts')));
	pg_assert_contains('No contact group has a contact with an e-mail address yet.', $html, 'what is missing');
	pg_assert_contains('href="add_contact.php"', $html, 'Create Contact');
	pg_assert_contains('href="import_contacts.php"', $html, 'Import');
	pg_assert_contains('You can still send the message to the address below.', $html, 'the address still takes it');
	pg_assert_false(strpos($html, 'theme-danger') !== false, 'not a red box');

	$html = pg_email_campaign_recipients_note_html(array('case' => 'no_access', 'doors' => array()));
	pg_assert_contains('Ask an administrator.', $html, 'no access');
	pg_assert_false(strpos($html, '<a ') !== false, 'no door');

	$html = pg_email_campaign_recipients_note_html(array('case' => 'no_group', 'doors' => array('add_contact_group')));
	pg_assert_contains('There is no contact group yet.', $html, 'no group');
	pg_assert_contains('href="add_contact_group.php"', $html, 'Create Contact Group');
}
