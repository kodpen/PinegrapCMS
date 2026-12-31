<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contacts that share a phone number
 * (includes/fn/contact_duplicates.php): when two spellings are one number,
 * in and across countries, what is no number, the groups an address and a
 * number make together, and which of them a merge takes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** A contact as the view and a merge read it. */
function pg_test_duplicate($id, array $values = array())
{
	return $values + array('id' => (string) $id, 'email_address' => '', 'first_name' => '', 'last_name' => '', 'company' => '',
		'mobile_phone' => '', 'business_phone' => '', 'home_phone' => '', 'business_country' => '', 'home_country' => '', 'user_id' => '');
}

function test_contact_duplicates_spellings_of_one_number()
{
	$same = array(
		'US' => array('12125550147', array('(212) 555-0147', '212.555.0147', '1 212 555 0147', '+1 (212) 555-0147', '001 212 555 0147', 'Tel: 212 555 0147', '212 555 0147 (home)')),
		'DE' => array('493012345678', array('030 12345678', '(030) 123 456-78', '030/12345678', '+49 30 12345678', '+49 (0)30 12345678', '0049 30 12345678', '+49 030 12345678', '+ 49 30 12345678', 'Tel. (Büro): 030 12345678')),
		'JP' => array('81312345678', array('03-1234-5678', '+81 3 1234 5678', '+81-(0)3-1234-5678', '０３－１２３４－５６７８', '0081 3 1234 5678')),
		'TR' => array('905321234567', array('0532 123 45 67', '532 123 45 67', '(0532) 123 45 67', '+90 532 123 45 67', '0090 532 123 45 67', '905321234567')),
		'GB' => array('442079460958', array('020 7946 0958', '+44 20 7946 0958')),
		'IT' => array('390612345678', array('06 1234 5678', '+39 06 1234 5678')),
		'HU' => array('36201234567', array('06 20 123 4567', '+36 20 123 4567', '+36 06 20 123 4567')),
	);

	foreach ($same as $country => $case) {
		foreach ($case[1] as $spelling) {
			pg_assert_same($case[0], pg_contact_phone_key($spelling, array($country)), $country . ': ' . $spelling);
		}
	}

	pg_assert_same('493012345678', pg_contact_phone_key('011 49 30 12345678', array('US')), 'dialled abroad from North America');
	pg_assert_same('493012345678', pg_contact_phone_key('0011 49 30 12345678', array('AU')), 'and from Australia');
	pg_assert_same('493012345678', pg_contact_phone_key('010 49 30 12345678', array('JP')), 'and from Japan');
	pg_assert_same('468123456', pg_contact_phone_key('08-123 456', array('SE')), 'a short but whole number, by its leading 0');
	pg_assert_same('468123456', pg_contact_phone_key('+46 8 123 456', array('US')));
	pg_assert_same('966501234567', pg_contact_phone_key('٠٥٠ ١٢٣ ٤٥٦٧', array('SA')), 'Arabic digits');
}

function test_contact_duplicates_country_reads_a_number_without_a_code()
{
	pg_assert_same('493012345678', pg_contact_phone_key('030 12345678', array('', 'DE'), 'US'), 'the contact\'s second country before the shop\'s');
	pg_assert_same('12125550147', pg_contact_phone_key('212 555 0147', array('', ''), 'US'), 'then the shop\'s');
	pg_assert_same('493012345678', pg_contact_phone_key('+49 30 12345678', array('US'), 'TR'), 'a written code before all');
	pg_assert_same('?3012345678', pg_contact_phone_key('030 12345678', array(), ''), 'no country known: only equal to another one without a code');

	$contact = pg_test_duplicate(1, array('mobile_phone' => '0171 1234567', 'business_phone' => '212 555 0147', 'business_country' => 'US', 'home_country' => 'DE'));
	pg_assert_same(array('491711234567', '12125550147'), pg_contact_phone_keys($contact, 'JP'), 'the business phone by the business address, the mobile by the home address');
}

function test_contact_duplicates_what_is_no_number()
{
	foreach (array('', '0', '-', '112', '1234', '444 1 234', 'ext. 12', 'none', '0000000000', '555 555 5555', '1234567890', '0123456789', '12345678', '555-0147', '+999 123 456 789', '030 12345678, 030 87654321', array('x'), null) as $text) {
		pg_assert_same('', pg_contact_phone_key($text, array('US')), 'US: ' . json_encode($text));
	}

	foreach (array('030 12345678, 030 87654321', '110', '12-34', '00000000000') as $text) {
		pg_assert_same('', pg_contact_phone_key($text, array('DE')), 'DE: ' . $text);
	}

	pg_assert_same('', pg_contact_phone_key('444 1 234', array('TR')), 'a short nationwide number');

	pg_assert_same('905555555556', pg_contact_phone_key('0555 555 55 56', array('TR')), 'a number with a pattern is one');
}

function test_contact_duplicates_extension_is_part_of_the_number()
{
	$key = pg_contact_phone_key('212 555 0147 ext. 12', array('US'));

	pg_assert_same('12125550147x12', $key);

	foreach (array('+1 212 555 0147 x12', '2125550147 #12', '212-555-0147 dahili 12', '212 555 0147,12') as $spelling) {
		pg_assert_same($key, pg_contact_phone_key($spelling, array('US')), $spelling);
	}

	pg_assert_false($key === pg_contact_phone_key('212 555 0147', array('US')), 'the switchboard is not the desk');
	pg_assert_same('+12125550147 #12', pg_contact_phone_key_shown($key));
}

function test_contact_duplicates_groups_by_address_and_number()
{
	$contacts = array(
		pg_test_duplicate(1, array('email_address' => 'Ann@example.com', 'mobile_phone' => '(212) 555-0147', 'home_country' => 'US')),
		pg_test_duplicate(2, array('email_address' => 'ann@example.com')),
		pg_test_duplicate(3, array('home_phone' => '+1 212 555 0147', 'mobile_phone' => '212 555 0147', 'home_country' => 'United States')),
		pg_test_duplicate(4, array('email_address' => 'max@example.de', 'business_phone' => '030 12345678', 'business_country' => 'DE')),
		pg_test_duplicate(5, array('email_address' => 'erika@example.de', 'home_phone' => '+49 (0)30 12345678', 'home_country' => 'DE')),
		pg_test_duplicate(6, array('mobile_phone' => '030 12345678', 'home_country' => 'TR')),
		pg_test_duplicate(7, array('mobile_phone' => '090-1234-5678', 'home_phone' => '+81 90 1234 5678', 'home_country' => 'JP')),
		pg_test_duplicate(8, array('email_address' => 'lone@example.com', 'mobile_phone' => '0')),
		pg_test_duplicate(9, array('mobile_phone' => '0')),
	);
	$groups = pg_contact_duplicate_groups($contacts, 'US');

	pg_assert_same(array(1, 2, 3, 4, 5), pg_test_sorted(array_keys($groups)), 'one number in another country, a contact\'s own two boxes and "0" make no duplicate');
	pg_assert_same(array(1, 1, 1), array($groups[1]['group'], $groups[2]['group'], $groups[3]['group']), 'an address and a number join three contacts');
	pg_assert_same(array('group' => 1, 'email' => true, 'phones' => array('12125550147'), 'first' => 'ann@example.com'), $groups[1]);
	pg_assert_same(array('group' => 1, 'email' => true, 'phones' => array(), 'first' => 'ann@example.com'), $groups[2]);
	pg_assert_same(array('group' => 1, 'email' => false, 'phones' => array('12125550147'), 'first' => 'ann@example.com'), $groups[3]);
	pg_assert_same($groups[4]['group'], $groups[5]['group'], 'the business phone of one is the home phone of the other');
	pg_assert_same(array('493012345678'), $groups[5]['phones']);
	pg_assert_same(array(), pg_contact_duplicate_groups(array(), 'US'));
}

/** @return array the values in order */
function pg_test_sorted(array $values)
{
	sort($values);

	return $values;
}

function test_contact_duplicates_order_keeps_a_group_together()
{
	$contacts = array(
		pg_test_duplicate(3),
		pg_test_duplicate(9),
		pg_test_duplicate(8),
		pg_test_duplicate(1, array('email_address' => 'ann@example.com')),
		pg_test_duplicate(5, array('email_address' => 'bob@example.com')),
		pg_test_duplicate(2, array('email_address' => 'zoe@example.com', 'user_id' => '7')),
		pg_test_duplicate(4, array('email_address' => 'zoe@example.com')),
	);
	$one = function ($group, $first = '') {
		return array('group' => $group, 'email' => false, 'phones' => array('12125550147'), 'first' => $first);
	};
	$groups = array(1 => $one(1, 'ann@example.com'), 2 => $one(1, 'ann@example.com'), 3 => $one(1, 'ann@example.com'), 4 => $one(1, 'ann@example.com'), 5 => $one(5, 'bob@example.com'), 8 => $one(8), 9 => $one(8));
	$ordered = pg_contact_list_duplicates_order($contacts, $groups);

	pg_assert_same(array('1', '2', '4', '3', '5', '9', '8'), array_column($ordered, 'id'), 'the group stands at its first address, its contact without one last; groups without any address end the list');
	pg_assert_same($groups[1], $ordered[0]['duplicate']);
}

function test_contact_duplicates_cell_says_what_is_shared()
{
	$cell = pg_contact_duplicate_reason_cell(array('group' => 1, 'email' => true, 'phones' => array('493012345678')));

	pg_assert_contains(h(lang('Email address')) . '<br />', $cell);
	pg_assert_contains('+493012345678', $cell);
	pg_assert_same(h(lang('Email address')), pg_contact_duplicate_reason_cell(array('email' => true, 'phones' => array())));
	pg_assert_same('', pg_contact_duplicate_reason_cell(array()));
}

function test_contact_duplicates_whole_view_merge_takes_addresses_only()
{
	$contacts = array(
		pg_test_duplicate(1, array('email_address' => 'ann@example.com', 'mobile_phone' => '212 555 0147')),
		pg_test_duplicate(2, array('email_address' => 'ANN@example.com')),
		pg_test_duplicate(3, array('email_address' => 'other@example.com', 'mobile_phone' => '212 555 0147')),
		pg_test_duplicate(4, array('mobile_phone' => '212 555 0147')),
	);

	pg_assert_same(array('1', '2'), array_column(pg_contact_duplicates_by_address($contacts), 'id'));
	pg_assert_same(array('1', '2'), array_column(pg_contact_merge_keyed($contacts), 'id'), 'the merge itself pairs no number a person did not tick');

	pg_assert_contains('$contacts_to_merge = pg_contact_duplicates_to_merge($list_filter);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_contacts.php'));
	pg_assert_contains('return pg_contact_duplicates_by_address($contacts);', pg_test_function_source('pg_contact_duplicates_to_merge'));
	pg_assert_contains('$by_hand ? pg_contact_merge_phone_groups($contacts, pg_sms_site_country())', pg_test_function_source('pg_contact_merge_plan'), 'only Merge Selected reads the numbers');
}

function test_contact_duplicates_ticked_contacts_of_one_number()
{
	$us = array('home_country' => 'US', 'mobile_phone' => '212 555 0147');
	$contacts = array(
		pg_test_duplicate(1, $us + array('email_address' => 'ann@example.com', 'first_name' => 'Ann', 'last_name' => 'Lee', 'user_id' => '7')),
		pg_test_duplicate(2, $us + array('email_address' => 'bob@example.com', 'first_name' => 'Bob')),
		pg_test_duplicate(3, $us),
		pg_test_duplicate(4, array('email_address' => 'zoe@example.com')),
		pg_test_duplicate(5, array('email_address' => 'zoe@example.com')),
		pg_test_duplicate(6, array('email_address' => 'alone@example.com')),
	);
	$found = pg_contact_merge_phone_groups($contacts, 'DE');

	pg_assert_same(array(1 => 1, 2 => 1, 3 => 1), $found['pairs'], 'an address alone is not a phone group');
	pg_assert_same(0, $found['left']);

	$keyed = pg_contact_merge_keyed($contacts, $found['pairs']);
	pg_assert_same(array('1', '2', '3', '4', '5'), array_column($keyed, 'id'));
	pg_assert_same($keyed[0]['merge_key'], $keyed[2]['merge_key']);
	pg_assert_false($keyed[0]['merge_key'] === $keyed[3]['merge_key']);

	$question = pg_contact_merge_question($contacts);
	pg_assert_contains('+12125550147: Ann Lee (ann@example.com, ' . lang('User account') . '); Bob (bob@example.com); ' . lang('No name'), $question, 'each contact with its address and account');
	pg_assert_same(1, substr_count($question, 'Bob'), 'named once');
}

function test_contact_duplicates_ticked_groups_that_are_left()
{
	$us = array('home_country' => 'US', 'mobile_phone' => '212 555 0147');
	$accounts = array(
		pg_test_duplicate(1, $us + array('email_address' => 'ann@example.com', 'user_id' => '7')),
		pg_test_duplicate(2, $us + array('email_address' => 'bob@example.com', 'user_id' => '8')),
		pg_test_duplicate(3, $us + array('email_address' => 'BOB@example.com')),
	);
	$found = pg_contact_merge_phone_groups($accounts, 'US');

	pg_assert_same(array(), $found['pairs'], 'two user accounts: whose copy the third is, only the address tells');
	pg_assert_same(1, $found['left']);
	pg_assert_same(array('2', '3'), array_column(pg_contact_merge_keyed($accounts, $found['pairs']), 'id'), 'the shared address is still merged');
	pg_assert_contains(pg_contact_merge_phone_left_text(1), pg_contact_merge_question($accounts), 'the question says so');
	pg_assert_contains(pg_contact_merge_phone_left_text(1), pg_contact_merge_notice(1, array('phone' => 1)), 'and the notice');

	$switchboard = array();

	for ($id = 1; $id <= 11; $id++) {
		$switchboard[] = pg_test_duplicate($id, $us);
	}

	pg_assert_same(1, pg_contact_merge_phone_groups($switchboard, 'US')['left'], 'more contacts than a person reads in a question');

	$pairs = array();

	for ($id = 0; $id < 24; $id++) {
		$pairs[] = pg_test_duplicate($id + 1, array('home_country' => 'US', 'mobile_phone' => '212 555 ' . (2000 + intdiv($id, 2))));
	}

	$found = pg_contact_merge_phone_groups($pairs, 'US');
	pg_assert_same(10, count($found['groups']), 'no more than the question names');
	pg_assert_same(20, count($found['pairs']));
	pg_assert_same(2, $found['left']);
}

function test_contact_duplicates_view_is_paged_by_whole_groups()
{
	$duplicates = array();

	// Five pairs by address, z first in the database; one pair by phone alone.
	foreach (array('z', 'a', 'c', 'b', 'd') as $at => $letter) {
		foreach (array(1, 2) as $copy) {
			$duplicates[$at * 10 + $copy] = array('group' => $at * 10 + 1, 'first' => $letter . '@example.com', 'email' => true, 'phones' => array());
		}
	}

	$duplicates += array_fill(91, 2, array('group' => 91, 'first' => '', 'email' => false, 'phones' => array('+1')));

	$page = pg_contact_duplicates_page($duplicates, 1, 5);
	pg_assert_same(array(11, 12, 31, 32), $page['ids'], 'a and b: the third group would be cut in two');
	pg_assert_same(array(1, 3, 1, 4, 12), array($page['page'], $page['pages'], $page['first'], $page['last'], $page['total']));

	$page = pg_contact_duplicates_page($duplicates, 3, 5);
	pg_assert_same(array(1, 2, 91, 92), $page['ids'], 'without an address last');
	pg_assert_same(array(9, 12), array($page['first'], $page['last']));
	pg_assert_same(3, pg_contact_duplicates_page($duplicates, 40, 5)['page'], 'a page past the end is the last one');
	pg_assert_same(1, pg_contact_duplicates_page($duplicates, 1)['pages'], 'a small view is one page');

	// One number of a switchboard may be more than a page.
	$page = pg_contact_duplicates_page(array_fill(1, 12, array('group' => 1, 'first' => '', 'email' => false, 'phones' => array('+1'))), 2, 5);
	pg_assert_same(array(6, 7, 8, 9, 10), $page['ids']);
	pg_assert_same(3, $page['pages']);

	$none = pg_contact_duplicates_page(array(), 1);
	pg_assert_same(array(array(), 1, 0, 0), array($none['ids'], $none['pages'], $none['first'], $none['total']));
}

function test_contact_duplicates_pager_names_what_is_shown()
{
	$page = array('ids' => array(1), 'page' => 1, 'pages' => 2, 'first' => 1, 'last' => 2000, 'total' => 2500);
	$html = pg_contact_duplicates_pager_html($page, 'abc');

	pg_assert_contains('1–' . pg_format_number(2000, 0) . ' ', $html);
	pg_assert_contains(pg_format_number(2500, 0), $html, 'the total of the whole view');
	pg_assert_contains('page=2&amp;list_tab=abc', $html, 'the next page');
	pg_assert_same(1, substr_count($html, '<a '), 'no page before the first');
	pg_assert_same('', pg_contact_duplicates_pager_html(array('pages' => 1) + $page, 'abc'), 'one page needs none');
}

function test_contact_duplicates_screen_prints_a_page_and_exports_it()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_contacts.php');

	pg_assert_contains("'duplicates_page' => max(1,", $screen, 'the screen asks one page: the whole view of a large shop is more than the memory');
	pg_assert_contains("\$list_page['total'] = \$list_source['duplicates_page']['total'];", $screen, 'the count beside the title is the whole view\'s');

	$export = strpos($screen, 'pg_list_view_export_printed($list_source, $list_page[\'rows\'])');
	pg_assert_true($export !== false, 'the export\'s second GET is answered with the file');
	pg_assert_true($export < strpos($screen, 'pg_page_shell('), 'before anything is printed');
}
