<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a marketing refusal outlives the contact it was given for
 * (includes/fn/marketing_refusal.php): what Import Contacts, Import Users and
 * the shop import make of an address that answered before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The helper's answers, run once; null when PHP cannot be started again.
function import_refusal_run()
{
	static $answers = false;

	if ($answers === false) {
		$answers = null;

		if (function_exists('exec') && extension_loaded('pdo_sqlite')) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/import_refusal_run.php') . ' 2>&1', $lines);
			$answers = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answers), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
		}
	}

	return is_array($answers) ? $answers : null;
}

// Case => the file says yes for the row, the switch of a file without the column.
function import_refusal_expected()
{
	return array(
		'nothing'           => array('in', 'in'),
		'unsubscribed'      => array('out', 'out'),
		'complaint'         => array('out', 'out'),
		'came_back'         => array('in', 'in'),
		'file_no'           => array('in', 'out'),
		'file_no_on_file'   => array('out', 'out'),
		'own_then_file_no'  => array('out', 'out'),
		'own_then_file_yes' => array('out', 'out'),
		'yes_then_file_no'  => array('in', 'out'),
		'pending'           => array('out', 'out'),
		'staff_no'          => array('out', 'out'),
		'staff_no_unasked'  => array('out', 'out'),
		'staff_mark_back'   => array('in', 'in'),
		'staff_no_api'      => array('out', 'out'),
		'staff_yes_after'   => array('in', 'in'),
		'staff_then_person' => array('in', 'in'),
		'staff_name_only'   => array('in', 'in'),
		'erased'            => array('out', 'out'),
		'erased_second'     => array('out', 'out'),
		'erased_shared'     => array('in', 'in'),
		'erased_file_yes'   => array('out', 'out'),
		'erased_signed_up'  => array('in', 'in'),
		'other_channel'     => array('in', 'in'),
		'sms_file_no'       => array('in', 'in'),
		'sms_own_then_file_no' => array('in', 'in'),
	);
}

function test_import_refusal_outlives_its_contact_on_both_screens()
{
	if (($a = import_refusal_run()) === null) {
		return;
	}

	foreach (import_refusal_expected() as $case => $expected) {
		pg_assert_same(array('column' => $expected[0], 'switch' => $expected[1]), $a['rows'][$case], $case);
	}
}

// Kept out, no row is written: nobody answered again.
function test_import_refusal_outlives_its_contact_in_a_shop_import()
{
	if (($a = import_refusal_run()) === null) {
		return;
	}

	$sms_out = array('erased', 'erased_second', 'erased_file_yes', 'erased_signed_up', 'other_channel', 'sms_own_then_file_no');

	foreach (import_refusal_expected() as $case => $expected) {
		$in = ($expected[0] === 'in');
		$written = array_merge($in ? array('email granted') : array(), in_array($case, $sms_out, true) ? array() : array('sms granted'));
		pg_assert_same(array('contact' => $in ? '1 0' : '0 0', 'written' => $written, 'reason' => ''), $a['shop'][$case], $case);
	}
}

function test_import_refusal_is_counted_in_one_sentence()
{
	if (($a = import_refusal_run()) === null) {
		return;
	}

	$out = count(array_filter(import_refusal_expected(), function ($expected) { return $expected[0] === 'out'; }));
	pg_assert_same(2, count($a['report']), 'one for e-mail, one for SMS');
	pg_assert_contains('their e-mail address opted out earlier: ' . $out, $a['report'][0]);
	pg_assert_contains('they refused marketing SMS earlier: 6', $a['report'][1]);
	pg_assert_false(strpos(implode(' ', $a['report']), '@') !== false, 'no address');
}

function test_import_refusal_touches_only_a_yes()
{
	if (($a = import_refusal_run()) === null) {
		return;
	}

	pg_assert_same(array(false, true, false, '1', '1'), $a['left'], 'a no stays a no, an empty cell asked nobody, no address has no answer');
}

// The question is asked before the contact is written, and counts once.
function test_import_screens_ask_before_the_contact_is_written()
{
	foreach (array('import_contacts.php', 'import_users.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$asked = strpos($source, 'pg_contact_import_hold_refusal(');
		pg_assert_true(($asked !== false) && ($asked < strpos($source, ($file === 'import_contacts.php') ? '$add_contact($row, $line, $row_opt_in);' : 'INSERT INTO contacts (')), $file);
		pg_assert_contains("['held']", $source, $file . ' counts it');
	}
}
