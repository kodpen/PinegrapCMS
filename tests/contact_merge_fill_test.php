<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a contact merge carries into the contact that stays: its
 * blank columns filled from the merged contacts in both branches (with and
 * without a user account), an integer column at 0 (the picture's file_id)
 * counted as blank, a missing opt_in row of a subscription group read as
 * subscribed, and an opt-out of any of the contacts kept.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php');

function test_contact_merge_fill_takes_the_picture_file_id()
{
	// Rows come through db_q(), so every value is a string.
	$keep = array('id' => '8', 'file_id' => '0', 'image' => '', 'mobile_phone' => '', 'opt_in' => '1', 'user_id' => '', 'timestamp' => '200');
	$merged = array(array('id' => '3', 'file_id' => '55', 'image' => 'a.jpg', 'mobile_phone' => '0532', 'opt_in' => '1', 'user_id' => '', 'timestamp' => '100'));

	$filled = pg_contact_merge_filled_columns($keep, $merged, array('id', 'user_id', 'opt_in'));

	pg_assert_same('55', $filled['file_id'] ?? null, 'the picture link reaches the contact that stays');
	pg_assert_same('a.jpg', $filled['image'] ?? null, 'a blank text column is filled');
	pg_assert_same('0532', $filled['mobile_phone'] ?? null, 'the phone is filled');
	pg_assert_false(isset($filled['id']) || isset($filled['opt_in']) || isset($filled['user_id']), 'left-out columns are never written');
	pg_assert_false(isset($filled['timestamp']), 'a column the staying contact holds is not written');
}

function test_contact_merge_fill_keeps_values_and_takes_the_newest_first()
{
	$keep = array('id' => '8', 'company' => 'Kodpen', 'tax_number' => '', 'expiration_date' => '0000-00-00', 'affiliate_commission_rate' => '0.00');
	$merged = array(
		array('id' => '5', 'company' => 'Other', 'tax_number' => '1234567890', 'expiration_date' => '2027-01-01', 'affiliate_commission_rate' => '5.00'),
		array('id' => '3', 'company' => 'Oldest', 'tax_number' => '9999999999', 'expiration_date' => '2026-01-01', 'affiliate_commission_rate' => '7.00'),
	);

	$filled = pg_contact_merge_filled_columns($keep, $merged, array('id'));

	pg_assert_false(isset($filled['company']), 'a column with a value keeps it');
	pg_assert_same('1234567890', $filled['tax_number'] ?? null, 'the first merged contact (the newest) wins');
	pg_assert_same('2027-01-01', $filled['expiration_date'] ?? null, 'an empty date is filled');
	pg_assert_same('5.00', $filled['affiliate_commission_rate'] ?? null, 'a zero rate is filled');
}

function test_contact_merge_fill_skips_blank_merged_values()
{
	$filled = pg_contact_merge_filled_columns(
		array('id' => '8', 'file_id' => '0', 'website' => ''),
		array(array('id' => '3', 'file_id' => '0', 'website' => ''), array('id' => '2', 'website' => null)),
		array('id')
	);

	pg_assert_same(array(), $filled, 'nothing to carry, nothing written');
}

function test_contact_merge_group_opt_out_only_for_an_explicit_zero()
{
	pg_assert_false(pg_contact_merge_group_opted_out(null), 'no opt_in row reads as subscribed');
	pg_assert_true(pg_contact_merge_group_opted_out('0'), 'an opt_in row of 0 is an opt-out');
	pg_assert_true(pg_contact_merge_group_opted_out(0), 'an integer 0 is an opt-out');
	pg_assert_false(pg_contact_merge_group_opted_out('1'), 'an opt_in row of 1 is subscribed');
}

function test_merge_contacts_writes_every_group_the_same_way()
{
	$source = pg_test_function_source('merge_contacts');

	pg_assert_same(1, substr_count($source, 'pg_contact_merge_columns('), 'with an account or without one the blank columns are filled');
	pg_assert_same(1, substr_count($source, 'pg_contact_merge_write('));
}

function test_contact_merge_group_plan_keeps_an_opt_out_without_a_membership()
{
	// 8 stays, 3 goes. 3 left list 5 and is no longer in it; 8 left list 6, which 3 is in.
	$plan = pg_contact_merge_group_plan(8, array(
		array('contact_id' => '8', 'contact_group_id' => '5', 'source' => 'hand'),
		array('contact_id' => '3', 'contact_group_id' => '6', 'source' => 'form'),
	), array(
		array('contact_id' => '3', 'contact_group_id' => '5', 'opt_in' => '0'),
		array('contact_id' => '8', 'contact_group_id' => '6', 'opt_in' => '0'),
	));

	pg_assert_same(array(6 => 'form'), $plan['join'], 'the merged contact\'s group is joined');
	pg_assert_same(array(5 => false, 6 => true), $plan['opt_out'], 'both opt-outs hold, one as a new row');
	pg_assert_same(array(), $plan['source'], 'a right source is not written again');
}

function test_contact_merge_group_plan_writes_no_opt_out_nobody_gave()
{
	$plan = pg_contact_merge_group_plan(8, array(
		array('contact_id' => '8', 'contact_group_id' => '5', 'source' => 'rule'),
		array('contact_id' => '3', 'contact_group_id' => '5', 'source' => 'form'),
		array('contact_id' => '2', 'contact_group_id' => '7'),
	), array(array('contact_id' => '3', 'contact_group_id' => '5', 'opt_in' => '1')));

	pg_assert_same(array(), $plan['opt_out'], 'no row and a row of 1 are subscribed');
	pg_assert_same(array(7 => 'hand'), $plan['join'], 'a third contact\'s group is joined, a row without a source as hand');
	pg_assert_same(array(5 => 'form'), $plan['source'], 'a rule row of the kept contact takes the lasting source');
}

function test_contact_merge_sms_refusal_reaches_the_contact_that_stays()
{
	$said = function ($status, $source = 'form') {
		return array('status' => $status, 'source' => $source, 'checkout' => ($source === 'checkout'));
	};
	$written = function (array $said) {
		$answer = pg_contact_merge_sms_answer(8, $said, array(3 => '905321112233', 8 => '905321112233'), array(), '905321112233');

		return $answer ? array($answer['status'], $answer['source']) : null;
	};

	pg_assert_same(array('refused', 'panel'), $written(array(3 => $said('refused'), 8 => $said('granted'))), 'a merged contact\'s no stops the kept contact\'s yes');
	pg_assert_same(array('refused', 'panel'), $written(array(3 => $said('refused'))), 'a no is kept when the kept contact gave no answer');
	pg_assert_same(null, $written(array(3 => $said('refused'), 8 => $said('refused'))), 'a no already there is not written twice');
	pg_assert_same(array('refused', 'checkout'), $written(array(3 => $said('refused', 'checkout'))), 'a no of the checkout stays one about the order\'s phone');
	pg_assert_same(array('refused', 'checkout'), $written(array(3 => $said('refused', 'checkout'), 8 => $said('refused'))), 'a no about the mobile number alone does not cover the order\'s phone');
	pg_assert_same(null, $written(array(3 => $said('refused', 'checkout'), 8 => $said('refused', 'checkout'))), 'nor is that one written twice');
	pg_assert_same(array('refused', 'panel'), $written(array(2 => $said('granted'), 3 => $said('refused'))), 'a no wins over another merged contact\'s yes');
}

function test_contact_merge_carries_an_sms_yes_only_for_the_numbers_it_was_about()
{
	$form = array(3 => array('status' => 'granted', 'source' => 'form', 'checkout' => false));
	$checkout = array(3 => array('status' => 'granted', 'source' => 'checkout', 'checkout' => true));
	$a = '905321112233';
	$b = '905335556677';

	pg_assert_same(array('status' => 'granted', 'source' => 'form', 'from' => 3), pg_contact_merge_sms_answer(8, $form, array(3 => $a, 8 => $a), array(), $a), 'the same number');
	pg_assert_same(3, pg_contact_merge_sms_answer(8, $form, array(3 => $a, 8 => ''), array(), $a)['from'], 'the number comes with its yes');
	pg_assert_same(null, pg_contact_merge_sms_answer(8, $form, array(3 => $a, 8 => $b), array(), $b), 'a yes about another number is not given');
	pg_assert_same(null, pg_contact_merge_sms_answer(8, $form, array(3 => '', 8 => ''), array(), ''), 'a yes about no number is not written');
	pg_assert_same('checkout', pg_contact_merge_sms_answer(8, $checkout, array(3 => '', 8 => ''), array(3 => array(5, $a)), '')['source'], 'the order\'s phone keeps its yes');
	pg_assert_same(null, pg_contact_merge_sms_answer(8, $checkout, array(3 => '', 8 => ''), array(3 => array(5, $a), 8 => array(9, $b)), ''), 'a later order of the other contact has another phone');
	pg_assert_same(3, pg_contact_merge_sms_answer(8, $checkout, array(3 => '', 8 => ''), array(3 => array(9, $a), 8 => array(5, $b)), '')['from'], 'an earlier one is not read');
	pg_assert_same(null, pg_contact_merge_sms_answer(8, $checkout, array(3 => '', 8 => $b), array(3 => array(5, $a)), $b), 'the kept contact\'s own number was not asked about');
	pg_assert_same(null, pg_contact_merge_sms_answer(8, $form + array(8 => array('status' => 'granted', 'source' => 'form', 'checkout' => false)), array(3 => $a, 8 => $a), array(), $a), 'its own yes stands');
}

function test_contact_merge_never_shortens_a_membership()
{
	$row = function ($id, $member_id, $end, $warned = '0000-00-00') {
		return array('id' => $id, 'member_id' => $member_id, 'expiration_date' => $end, 'warning_expiration_date' => $warned);
	};

	pg_assert_same(array(), pg_contact_merge_columns($row('1', 'M1', '0000-00-00'), array($row('9', 'M9', '2020-01-01', '2020-01-01')), array()), 'a lifetime member gets no end date');
	pg_assert_same(array('expiration_date' => '2027-05-01', 'warning_expiration_date' => '2027-05-01'), pg_contact_merge_columns($row('1', 'M1', '2024-01-01'), array($row('9', 'M9', '2027-05-01', '2027-05-01')), array()), 'the longer end comes with its warning date, the number stays');
	pg_assert_same(array('member_id' => 'M1'), pg_contact_merge_columns($row('9', 'M9', '2027-05-01', '2027-04-01'), array($row('1', 'M1', '2024-01-01', '2023-12-01')), array()), 'the older number comes without its dates');
	pg_assert_same(array(), pg_contact_merge_columns($row('1', 'M1', '2027-05-01'), array($row('9', 'M9', '2027-05-01')), array()), 'a tie changes no date');
	pg_assert_same(array('member_id' => 'M9', 'expiration_date' => '0000-00-00'), pg_contact_merge_columns($row('1', '', '2020-01-01'), array($row('9', 'M9', '0000-00-00')), array()), 'a date without a member id is no membership');
	pg_assert_same(array('member_id' => 'M2', 'expiration_date' => '2028-01-01'), pg_contact_merge_columns($row('1', '', '0000-00-00'), array($row('3', 'M3', '2028-01-01'), $row('2', 'M2', '2026-01-01')), array()), 'the first number and the longest end of three');
}

function test_contact_merge_never_mixes_two_addresses()
{
	$row = function ($street, $flat, $city, $country, $zip) {
		return array('home_address_1' => $street, 'home_address_2' => $flat, 'home_city' => $city, 'home_country' => $country, 'home_zip_code' => $zip);
	};
	$other = $row('Moda Cad. 9', 'Flat 9', 'Istanbul', 'Turkey', '34710');

	pg_assert_same(array(), pg_contact_merge_columns($row('Atatürk Blv. 1', '', 'Ankara', 'Turkey', ''), array($other), array()), 'another address gives no flat and no post code');
	pg_assert_same(array('home_address_2' => 'Flat 9', 'home_zip_code' => '34710'), pg_contact_merge_columns($row('moda cad. 9', '', 'Istanbul', '', ''), array(array('home_country' => '') + $other), array()), 'the same address fills its blanks');
	pg_assert_same($other, pg_contact_merge_columns($row('', '', '', 'United States', ''), array($row('', '', '', '', ''), $other), array()), 'a country alone is no address: the whole one comes');
	pg_assert_same(array('home_address_1' => 'Moda Cad. 9'), pg_contact_merge_columns($row('', '', '', '', ''), array($row('Moda Cad. 9', '', '', '', ''), $row('Other St. 2', '', 'Izmir', '', '35000')), array()), 'a third contact\'s address does not fill the second\'s');
}

function test_contact_merge_keeps_a_tax_number_with_its_office()
{
	$row = function ($number, $office) {
		return array('tax_number' => $number, 'tax_office' => $office);
	};

	pg_assert_same(array(), pg_contact_merge_columns($row('111', ''), array($row('222', 'Kadıköy')), array()), 'the office of another number is not taken');
	pg_assert_same(array('tax_office' => 'Kadıköy'), pg_contact_merge_columns($row('111', ''), array($row('111', 'Kadıköy')), array()), 'the office of the same number is');
	pg_assert_same($row('222', 'Kadıköy'), pg_contact_merge_columns($row('', 'Çankaya'), array($row('222', 'Kadıköy')), array()), 'an office without a number gives way to a number with its own');
}

function test_contact_merge_takes_an_affiliate_registration_whole()
{
	$row = function ($approved, $name, $code, $rate) {
		return array('affiliate_approved' => $approved, 'affiliate_name' => $name, 'affiliate_code' => $code, 'affiliate_commission_rate' => $rate);
	};

	pg_assert_same($row('1', 'Shop B', 'BBB', '10.00'), pg_contact_merge_columns($row('0', '', 'AAA', '5.00'), array($row('1', 'Shop B', 'BBB', '10.00')), array()), 'an approved code wins over a waiting one, which is not approved by the merge');
	pg_assert_same(array(), pg_contact_merge_columns($row('1', '', 'AAA', '0.00'), array($row('1', 'Shop B', 'BBB', '10.00')), array()), 'an approved affiliate keeps the own name and rate');
	pg_assert_same(array('affiliate_name' => 'Shop B', 'affiliate_code' => 'BBB', 'affiliate_commission_rate' => '10.00'), pg_contact_merge_columns($row('0', '', '', '0.00'), array($row('0', 'Shop B', 'BBB', '10.00')), array()), 'a registration comes to a contact without one');
}

function test_contact_merge_keeps_a_picture_with_its_file()
{
	pg_assert_same(array(), pg_contact_merge_columns(array('image' => 'a.jpg', 'file_id' => '0'), array(array('image' => 'b.jpg', 'file_id' => '7')), array()), 'the file of another picture is not taken');
	pg_assert_same(array('image' => 'b.jpg', 'file_id' => '7'), pg_contact_merge_columns(array('image' => '', 'file_id' => '0'), array(array('image' => 'b.jpg', 'file_id' => '7')), array()), 'a contact without a picture gets it whole');
}

function test_contact_merge_keeps_an_iys_refusal()
{
	$row = function ($mobile, $email, $sms) {
		return array('mobile_phone' => $mobile, 'iys_email_status' => $email, 'iys_sms_status' => $sms);
	};
	$merge = function (array $keep, array $other) {
		return pg_contact_merge_columns($keep, array($other), array());
	};

	pg_assert_same(array('iys_email_status' => 'refused', 'iys_sms_status' => 'refused'), $merge($row('0532 111 22 33', 'approved', 'approved'), $row('+905321112233', 'refused', 'refused')), 'a refusal of the same address and number wins');
	pg_assert_same(array(), $merge($row('0532 111 22 33', 'refused', 'refused'), $row('0532 111 22 33', 'approved', 'approved')), 'an approval does not lift one');
	pg_assert_same(array(), $merge($row('0532 111 22 33', 'approved', ''), $row('0555 555 55 55', 'approved', 'approved')), 'the answer about another number is not taken');
	pg_assert_same(array('mobile_phone' => '0555 555 55 55', 'iys_sms_status' => 'approved'), $merge($row('', 'approved', ''), $row('0555 555 55 55', 'approved', 'approved')), 'a number comes with its own answer');
}

function test_contact_merge_deletes_last()
{
	$source = pg_test_function_source('pg_contact_merge_write');
	$last = 0;

	foreach (array('pg_contact_merge_audit_before(', 'pg_contact_merge_keep_sms_answer(', 'pg_contact_merge_groups_write(', 'UPDATE contacts SET', 'pg_contact_holders_move(', "'contacts_contact_groups_xref' =>", "'opt_in' =>", "'contacts' =>", 'DELETE FROM', 'pg_contact_merge_audit($keep_id') as $step) {
		$at = strpos($source, $step);
		pg_assert_true(($at !== false) && ($at > $last), $step . ' comes after the step before it');
		$last = (int) $at;
	}

	pg_assert_contains('$contacts = pg_contact_merge_reread($contacts);', pg_test_function_source('merge_contacts'), 'the rows are read again under the lock');
}

// A commission names its affiliate by the code, not by a contact id, so a
// merge may drop a code only when nothing was earned with it and no link with
// it earns.
function test_contact_merge_keeps_two_earning_affiliates_apart()
{
	$row = function ($id, $approved, $code) {
		return array('id' => $id, 'affiliate_approved' => $approved, 'affiliate_code' => $code);
	};
	$none = $row(1, '0', '');
	$approved = $row(2, '1', 'AAA');
	$other = $row(3, '1', 'BBB');
	$waiting = $row(4, '0', 'CCC');

	pg_assert_true(pg_contact_merge_affiliate_code_lost(array($approved, $other), array()), 'two approved affiliates, no commission yet: a link with either code earns');
	pg_assert_true(pg_contact_merge_affiliate_code_lost(array($approved, $none, $other), array()), 'a third contact without a code changes nothing');
	pg_assert_true(pg_contact_merge_affiliate_code_lost(array($approved, $waiting), array('CCC')), 'a code no longer approved that has commissions');
	pg_assert_true(pg_contact_merge_affiliate_code_lost(array($waiting, $row(5, '0', 'DDD')), array('ccc')), 'two codes, neither approved, one with commissions');
	pg_assert_false(pg_contact_merge_affiliate_code_lost(array($approved, $waiting), array('AAA')), 'a waiting code that earned nothing gives way to the approved one');
	pg_assert_false(pg_contact_merge_affiliate_code_lost(array($waiting, $row(5, '0', 'DDD')), array()), 'two waiting codes');
	pg_assert_false(pg_contact_merge_affiliate_code_lost(array($approved, $none), array('AAA')), 'one affiliate keeps the code');
	pg_assert_false(pg_contact_merge_affiliate_code_lost(array($waiting, $none), array('CCC')), 'one code goes on to the contact that stays');
	pg_assert_false(pg_contact_merge_affiliate_code_lost(array($approved, $row(5, '1', ' aaa ')), array('AAA')), 'the same code twice is one code');
	pg_assert_false(pg_contact_merge_affiliate_code_lost(array($none, $row(5, '1', '')), array()), 'approved without a code is no affiliate');

	pg_assert_same(1, substr_count(pg_test_function_source('pg_contact_merge_plan'), 'pg_contact_merge_refused('), 'every group is asked before it is merged');
}

// Both screens that merge say with one text what was merged and why a group
// was left.
function test_contact_merge_notice_says_why_a_group_was_left()
{
	$erp = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: more than one contact of the group has a current account.', 'vars' => '1'));
	$affiliate = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: more than one contact of the group has an affiliate code of its own.', 'vars' => '2'));
	$merged = lang(array('string' => '{var:1} contact(s) have been merged successfully.', 'vars' => '3'));
	$account = lang('No contacts were merged. Contacts tied to User accounts cannot be merged.');

	pg_assert_same($merged, pg_contact_merge_notice(3, array()), 'only merged');
	pg_assert_same($merged . ' ' . $affiliate, pg_contact_merge_notice(3, array('affiliate' => 2)), 'merged, and two groups left');
	pg_assert_same($account, pg_contact_merge_notice(0, array()), 'nothing merged, no group left for a reason');
	pg_assert_same($erp . ' ' . $affiliate, pg_contact_merge_notice(0, array('erp' => 1, 'affiliate' => 2)), 'nothing merged: the reasons alone, not the user account');

	foreach (array('view_contacts.php', 'edit_contacts.php') as $screen) {
		pg_assert_contains('pg_contact_merge_notice($number_of_merged_contacts, $refused_groups)', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen), $screen . ' writes the shared notice');
	}
}

// Two notes that differ are both kept, the one of the contact that stays
// first and the others under it, newest first.
function test_contact_merge_keeps_every_note()
{
	$note = function () {
		return pg_contact_merge_note(array_map(function ($text) {
			return array('description' => $text);
		}, func_get_args()));
	};

	pg_assert_same("Ada: price given\n\nBaran: call on Tuesday", $note('Ada: price given', 'Baran: call on Tuesday'));
	pg_assert_same("a\n\nb\n\nc", $note('a', 'b', 'c'), 'three contacts at once');
	pg_assert_same("a\n\nb", $note('a', 'b', 'a', '', " b\r\n"), 'the same note once, whatever its line ends');
	pg_assert_same('b', $note('', 'b'), 'a blank note takes the other one');
	pg_assert_same("b\n\nc", $note('', 'b', 'c'), 'and every other one');
	pg_assert_same("a\r\n\r\nb", $note("a\r\n\r\nb", 'b'), 'a note that stands in the other already is not written again, and nothing is rewritten');
	pg_assert_same("a\n\nb", $note('b', "a\n\nb"), 'nor when the longer one is the other');
	pg_assert_same("ab\n\nb", $note('ab', 'b'), 'a part of a word is not the note');
	pg_assert_same(" a ", $note(' a ', 'a'), 'the own note stays as typed');

	$keep = array('description' => 'a', 'mobile_phone' => '1');
	pg_assert_same(array('description' => "a\n\nb"), pg_contact_merge_columns($keep, array(array('description' => 'b', 'mobile_phone' => '2')), array()), 'only the note, not the second phone');
	pg_assert_same(array(), pg_contact_merge_columns($keep, array(array('description' => 'a', 'mobile_phone' => '')), array()), 'the same note writes nothing');
	pg_assert_same(array(), pg_contact_merge_columns($keep, array(array('description' => 'b')), array('description')), 'an excluded column is not written');
}

// Notes that do not fit the column leave the group as it is, and the notice
// says so: the length is counted as the column counts it.
function test_contact_merge_note_too_long()
{
	$row = function ($text) {
		return array('description' => $text);
	};
	$half = str_repeat('ş', 16384); // 32,768 bytes, 16,384 letters

	pg_assert_true(pg_contact_merge_note_too_long(array($row($half), $row($half . 'x')), 'text'), 'text counts bytes');
	pg_assert_false(pg_contact_merge_note_too_long(array($row($half), $row($half)), 'text'), 'the same note once');
	pg_assert_false(pg_contact_merge_note_too_long(array($row($half), $row($half . 'x')), 'longtext'));
	pg_assert_false(pg_contact_merge_note_too_long(array($row(str_repeat('ş', 126)), $row(str_repeat('ç', 127))), 'varchar(255)'), 'varchar counts letters');
	pg_assert_true(pg_contact_merge_note_too_long(array($row(str_repeat('ş', 127)), $row(str_repeat('ç', 127))), 'varchar(255)'));
	pg_assert_false(pg_contact_merge_note_too_long(array($row('a'), $row('b')), ''), 'a type that cannot be read stops nothing');

	$said = lang(array('string' => '{var:1} group(s) of duplicate contacts were not merged: their notes (Description) together are longer than the field holds. Shorten one of them, then merge again.', 'vars' => '1'));
	pg_assert_same($said, pg_contact_merge_notice(0, array('note' => 1)));
	pg_assert_contains('pg_contact_merge_note_too_long(', pg_test_function_source('pg_contact_merge_refused'));
}
