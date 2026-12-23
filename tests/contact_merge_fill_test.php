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

function test_merge_contacts_uses_the_shared_rules_in_both_branches()
{
	$source = pg_test_function_source('merge_contacts');

	pg_assert_same(2, substr_count($source, 'pg_contact_merge_columns('), 'both branches fill the blank columns');
	pg_assert_same(2, substr_count($source, 'pg_contact_merge_groups_read('), 'both branches read the groups and opt-outs the same way');
	pg_assert_same(2, substr_count($source, 'pg_contact_merge_groups_write('), 'and write them the same way');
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
	pg_assert_true(pg_contact_merge_sms_refused(8, array(3 => 'refused', 8 => 'granted')), 'a merged contact\'s no stops the kept contact\'s yes');
	pg_assert_true(pg_contact_merge_sms_refused(8, array(3 => 'refused')), 'a no is kept when the kept contact gave no answer');
	pg_assert_false(pg_contact_merge_sms_refused(8, array(3 => 'refused', 8 => 'refused')), 'a no already there is not written twice');
	pg_assert_false(pg_contact_merge_sms_refused(8, array(3 => 'granted')), 'a merged yes is not given for somebody else');
	pg_assert_same(2, substr_count(pg_test_function_source('merge_contacts'), 'pg_contact_merge_keep_sms_refusal('), 'both branches keep it');
}

function test_contact_merge_never_shortens_a_membership()
{
	$row = function ($member_id, $end, $warned = '0000-00-00') {
		return array('member_id' => $member_id, 'expiration_date' => $end, 'warning_expiration_date' => $warned);
	};

	pg_assert_same(array(), pg_contact_merge_columns($row('M1', '0000-00-00'), array($row('M9', '2020-01-01', '2020-01-01')), array()), 'a lifetime member gets no end date');
	pg_assert_same($row('M9', '2027-05-01', '2027-05-01'), pg_contact_merge_columns($row('M1', '2024-01-01'), array($row('M9', '2027-05-01', '2027-05-01')), array()), 'the longer membership comes whole');
	pg_assert_same(array(), pg_contact_merge_columns($row('M1', '2027-05-01'), array($row('M9', '2027-05-01')), array()), 'a tie keeps the own member id');
	pg_assert_same(array('member_id' => 'M9', 'expiration_date' => '0000-00-00'), pg_contact_merge_columns($row('', '2020-01-01'), array($row('M9', '0000-00-00')), array()), 'a date without a member id is no membership');
	pg_assert_same(array('member_id' => 'M3', 'expiration_date' => '2028-01-01'), pg_contact_merge_columns($row('', '0000-00-00'), array($row('M2', '2026-01-01'), $row('M3', '2028-01-01')), array()), 'the longest of three');
}
