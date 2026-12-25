<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer to marketing SMS in a shop's customers file
 * (includes/import/shopify.php, wix.php, write_contact.php): what each cell
 * writes, for which number, what a no given here or a file uploaded again
 * does to it, and what the report says of an answer without a number. Whether
 * a message may go is asked as an SMS campaign asks it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The helper's answers for a site in $country, run once each; null when PHP
// cannot be started again.
function pg_test_import_sms($country = 'GB')
{
	static $answers = array();

	if (!array_key_exists($country, $answers)) {
		$answers[$country] = null;

		if (function_exists('exec') && extension_loaded('pdo_sqlite')) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_sms_consent_run.php') . ' ' . $country . ' 2>&1', $lines);
			$answers[$country] = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answers[$country]), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));
		}
	}

	return is_array($answers[$country]) ? $answers[$country] : null;
}

const PG_TEST_SMS_REFUSED = 'The recipient refused marketing messages by SMS.';
const PG_TEST_SMS_UNASKED = 'The recipient has not consented to marketing messages by SMS.';

function test_import_sms_answer_of_each_cell()
{
	if (($a = pg_test_import_sms()) === null) {
		return;
	}

	foreach (array(
		'yes'   => array('sms granted import', ''),
		'no'    => array('sms refused import', PG_TEST_SMS_REFUSED),
		'empty' => array(null, PG_TEST_SMS_UNASKED),
		'other' => array(null, PG_TEST_SMS_UNASKED),
		'none'  => array(null, PG_TEST_SMS_UNASKED),
	) as $cell => $expected) {
		pg_assert_same(array_values(array_filter(array('email granted import', $expected[0]))), $a['cell'][$cell]['log'], $cell . ': the rows written');
		pg_assert_same($expected[1], $a['cell'][$cell]['refusal'], $cell . ': what the campaign is told');
		pg_assert_same('', $a['cell'][$cell]['counted'], $cell . ': nothing lost');
	}
}

// The number is read by the customer's country, whichever the site is in; one
// written without a code by a customer without a country is the site's.
function test_import_sms_number_is_the_campaigns()
{
	foreach (array('GB', 'TR', 'US') as $site) {
		if (($a = pg_test_import_sms($site)) === null) {
			return;
		}

		foreach (array('british', 'guarded', 'american', 'turkish') as $spelling) {
			pg_assert_same(array('refusal' => '', 'counted' => ''), $a['number'][$spelling], $spelling . ' number, site in ' . $site);
		}

		pg_assert_same(($site === 'GB') ? '' : 'sms_yes_lost', $a['number']['no_country']['counted'], 'no country, site in ' . $site);
		pg_assert_same(($site === 'GB') ? '' : PG_TEST_SMS_UNASKED, $a['number']['no_country']['refusal'], 'no country, site in ' . $site);
	}
}

function test_import_sms_answer_without_a_number_is_counted()
{
	if (($a = pg_test_import_sms()) === null) {
		return;
	}

	pg_assert_same('sms_yes_lost', $a['lost_yes']['counted'], 'a yes');
	pg_assert_same('sms_no_lost', $a['lost_no']['counted'], 'a no');
	pg_assert_same('sms_yes_lost', $a['lost_word']['counted'], 'a yes for a number no message can go to');
	pg_assert_same(array_fill(0, 3, 'email granted import'), $a['lost_log'], 'no SMS row for any of them');
	pg_assert_same('sms refused import', $a['kept_no'][1], 'a no for any number is kept');
	pg_assert_same(array(), $a['report_none'], 'nothing lost, nothing said');
	pg_assert_same(1, count($a['report']), 'one sentence for all of them');
	pg_assert_contains(': 3 (yes: 1, no: 2)', $a['report'][0], 'with how many');
}

function test_import_sms_file_uploaded_again()
{
	if (($a = pg_test_import_sms()) === null) {
		return;
	}

	pg_assert_same(array('email granted import', 'sms granted import'), $a['again_yes'], 'the same yes adds nothing');
	pg_assert_contains('The file says no to marketing SMS', $a['again_no'], 'a no since is told');
	pg_assert_same(PG_TEST_SMS_REFUSED, $a['again_no_refusal'], 'and holds');
	pg_assert_same('', $a['again_no_after_a_new_yes'], 'the same no again undoes no later yes');
}

function test_import_sms_no_given_here_is_stronger()
{
	if (($a = pg_test_import_sms()) === null) {
		return;
	}

	pg_assert_same(PG_TEST_SMS_REFUSED, $a['here_no'], 'a contact on file keeps their no');
	pg_assert_contains('refused marketing SMS on this site', $a['here_no_new_contact']['reason'], 'so does the person written again, and the report says so');
	pg_assert_same(PG_TEST_SMS_UNASKED, $a['here_no_new_contact_refusal'], 'no yes is recorded');
	pg_assert_same(PG_TEST_SMS_REFUSED, $a['other_no'], 'a no of another contact with the number');
}

function test_import_sms_no_of_a_skipped_row()
{
	if (($a = pg_test_import_sms()) === null) {
		return;
	}

	pg_assert_same('', $a['bare_yes'], 'a contact without an address');
	pg_assert_same('', $a['bare_other_number'], 'a no for another number is not theirs');
	pg_assert_same(PG_TEST_SMS_REFUSED, $a['bare_no'], 'a no for their number is');
	pg_assert_same('', $a['own_no_number'], 'a no without a number answers nothing');
	pg_assert_same(PG_TEST_SMS_REFUSED, $a['own_no'], 'a contact the import did not make');
}

function test_import_sms_wix_status()
{
	if (($a = pg_test_import_sms()) === null) {
		return;
	}

	pg_assert_same(array('email granted import', 'sms granted import'), $a['wix']['Subscribed']);
	pg_assert_same(array('email granted import', 'sms refused import'), $a['wix']['Unsubscribed']);
	pg_assert_same(array('email granted import'), $a['wix']['Never subscribed'], 'no answer');

	require_once(PG_FUNCTIONS_DIR . '/includes/import/wix.php');

	$guess = pg_import_wix_contact_guess(array('First Name', 'Phone 1', 'Email subscriber status', 'SMS subscription status'));
	pg_assert_same(array('col_1', 'col_2', 'col_3'), array($guess['mobile_phone'], $guess['opt_in'], $guess['sms_opt_in']), 'each status on its own part');
}

function test_import_shopify_reads_the_sms_answer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/shopify.php');

	$answer = function ($row) {
		return pg_import_shopify_customer($row, 2)['data']['sms_opt_in'];
	};

	pg_assert_same(true, $answer(array('accepts sms marketing' => 'yes')));
	pg_assert_same(false, $answer(array('accepts sms marketing' => 'no')));
	pg_assert_same(null, $answer(array('accepts sms marketing' => '')));
	pg_assert_same(null, $answer(array('accepts sms marketing' => 'maybe')));
	pg_assert_same(null, $answer(array('accepts email marketing' => 'yes')), 'a file without the column');
}
