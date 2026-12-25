<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a contact's tax exemption certificates
 * (includes/fn/tax_exemption.php): the place and the last day a certificate
 * holds for, a contact without one, a site whose update has not run yet, and
 * the table in the upgrade step, the install baseline and the installer.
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

// Asks pg_contact_tax_exempt() in a process of its own over the given rows.
function tax_exemption_test_ask(array $rows, array $ask, $table = true, $needs = false)
{
	$lines = array();

	exec(
		escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_exemption_run.php') . ' '
			. escapeshellarg(json_encode(array('table' => $table, 'needs' => $needs, 'rows' => $rows, 'ask' => $ask))) . ' 2>&1',
		$lines
	);

	$answer = json_decode(implode("\n", $lines), true);

	return is_array($answer) ? $answer : array('answers' => implode("\n", $lines), 'asked' => array());
}

function tax_exemption_test_row($country, $state, $valid_until, $contact_id = 7)
{
	return array('contact_id' => $contact_id, 'country' => $country, 'state' => $state, 'valid_until' => $valid_until);
}

function test_tax_exemption_place()
{
	$day = '2026-12-24';
	$state = tax_exemption_test_row('US', 'TX', null);
	$country = tax_exemption_test_row('DE', '', null);
	$everywhere = tax_exemption_test_row('', '', null);

	pg_assert_true(pg_tax_exemption_holds($state, 'US', 'TX', $day), 'its state');
	pg_assert_true(pg_tax_exemption_holds($state, 'us', ' tx ', $day), 'the case and spaces of a code say nothing');
	pg_assert_false(pg_tax_exemption_holds($state, 'US', 'CA', $day), 'another state');
	pg_assert_false(pg_tax_exemption_holds($state, 'US', '', $day), 'a state nobody knows is not its state');
	pg_assert_false(pg_tax_exemption_holds($state, 'BR', 'TX', $day), 'the same code in another country');
	pg_assert_true(pg_tax_exemption_holds($country, 'DE', '', $day), 'its country');
	pg_assert_true(pg_tax_exemption_holds($country, 'DE', 'BY', $day), 'every state of its country');
	pg_assert_false(pg_tax_exemption_holds($country, 'FR', '', $day), 'another country');
	pg_assert_false(pg_tax_exemption_holds($country, '', '', $day), 'a country nobody knows');
	pg_assert_true(pg_tax_exemption_holds($everywhere, 'FR', '', $day), 'no country: everywhere');
	pg_assert_true(pg_tax_exemption_holds($everywhere, '', '', $day), 'an unknown place too');
}

function test_tax_exemption_last_day()
{
	$row = tax_exemption_test_row('US', 'TX', '2026-12-31');

	pg_assert_true(pg_tax_exemption_holds($row, 'US', 'TX', '2026-12-30'), 'the day before');
	pg_assert_true(pg_tax_exemption_holds($row, 'US', 'TX', '2026-12-31'), 'the last day itself');
	pg_assert_false(pg_tax_exemption_holds($row, 'US', 'TX', '2027-01-01'), 'the day after');
	pg_assert_true(pg_tax_exemption_holds(tax_exemption_test_row('US', 'TX', null), 'US', 'TX', '2099-01-01'), 'no last day: no end');
	pg_assert_false(pg_tax_exemption_holds(tax_exemption_test_row('US', 'TX', '0000-00-00'), 'US', 'TX', '2026-12-30'), 'a zero date is no "no end"');
	pg_assert_false(pg_tax_exemption_holds($row, 'US', 'TX', ''), 'no day, no answer');
	pg_assert_false(pg_tax_exemption_holds($row, 'US', 'TX', '31.12.2026'), 'a day in another form');
}

// The day is the site's: PHP runs in the site's time zone (init.php), so the
// same moment is still the last day in one site and the day after in another.
function test_tax_exemption_day_is_the_sites()
{
	$row = tax_exemption_test_row('', '', '2026-12-31');
	$moment = gmmktime(3, 0, 0, 1, 1, 2027);
	$zone = date_default_timezone_get();

	try {
		date_default_timezone_set('America/Chicago');
		pg_assert_true(pg_tax_exemption_holds($row, 'US', 'TX', date('Y-m-d', $moment)), 'still 31 December in Chicago');
		date_default_timezone_set('Europe/Istanbul');
		pg_assert_false(pg_tax_exemption_holds($row, 'US', 'TX', date('Y-m-d', $moment)), '1 January in Istanbul');
	} finally {
		date_default_timezone_set($zone);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption.php');

	pg_assert_same(0, preg_match('/CURDATE|CURRENT_DATE|NOW\(/i', $source), 'the database server\'s own day is never asked');
}

function test_tax_exemption_read_from_the_contact()
{
	$rows = array(
		tax_exemption_test_row('US', 'CA', '2020-01-01'),
		tax_exemption_test_row('US', 'TX', '2026-12-31'),
		tax_exemption_test_row('', '', null, 9),
	);

	$ran = tax_exemption_test_ask($rows, array(
		array(7, 'US', 'TX', '2026-12-31', null, true),
		array(7, 'US', 'TX', '2027-01-01', null, true),
		array(7, 'US', 'CA', '2026-12-31', null, true),
		array(8, 'US', 'TX', '2026-12-31', null, true),
		array(9, 'FR', '', '2026-12-31', null, true),
	));

	pg_assert_same(array(true, false, false, false, true), $ran['answers'], 'one of several, ended, ended elsewhere, a contact without rows, everywhere');
}

// "Only for customers with a certificate": a yes counts with one behind it.
function test_tax_exemption_needs_a_certificate()
{
	$ran = tax_exemption_test_ask(array(tax_exemption_test_row('US', 'TX', '2026-12-31')), array(
		array(7, 'US', 'TX', '2026-12-31', true, true),
		array(7, 'US', 'TX', '2027-01-01', true, true),
		array(7, 'US', 'CA', '2026-12-31', true, true),
		array(0, 'US', 'TX', '2026-12-31', true, true),
		array(7, 'US', 'TX', '2026-12-31', false, true),
		array(7, 'US', 'TX', '2026-12-31', null, true),
	), true, true);

	pg_assert_same(array(true, false, false, false, false, true), $ran['answers'], 'its last day, the day after, another state, a walk-in, switched off, nobody asked');
}

function test_tax_exemption_box_and_setting_come_first()
{
	$rows = array(tax_exemption_test_row('', '', null));

	$ran = tax_exemption_test_ask($rows, array(
		array(7, 'US', 'TX', '2026-12-24', false, true),
		array(8, 'US', 'TX', '2026-12-24', true, true),
		array(0, 'US', 'TX', '2026-12-24', true, true),
		array(7, 'US', 'TX', '2026-12-24', null, false),
		array(7, 'US', 'TX', '2026-12-24', true, false),
		array(7, 'US', 'TX', '2026-12-24'),
		array(0, 'US', 'TX', '2026-12-24', null, true),
	));

	pg_assert_same(array(false, true, true, false, false, false, false), $ran['answers'], 'switched off, switched on twice, not offered three times, nobody');
	pg_assert_same(array(), $ran['asked'], 'none of them reads the table');
}

// The files land before the upgrade runs.
function test_tax_exemption_without_the_table()
{
	$ran = tax_exemption_test_ask(array(), array(
		array(7, 'US', 'TX', '2026-12-24', null, true),
		array(7, 'US', 'TX', '2026-12-24', true, true),
		array(7, 'US', 'TX', '2026-12-24', false, true),
	), false);

	pg_assert_same(array(false, true, false), $ran['answers'], 'as before the table');
	pg_assert_same(array(), $ran['asked'], 'the table is not asked');
}

function test_tax_exemption_table_is_known_everywhere()
{
	$columns = array('id', 'contact_id', 'country', 'state', 'certificate_number', 'valid_until', 'note', 'created_at', 'created_user_id');
	$step = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_same(1, preg_match('/CREATE TABLE contact_tax_exemptions \((.*?)\n\t\) ENGINE/s', $step, $created), 'one step creates it');
	pg_assert_same(1, preg_match('/CREATE TABLE `contact_tax_exemptions` \((.*?)\n\) ENGINE/s', $baseline, $based), 'a new site has it');

	preg_match_all('/^\t\t([a-z_]+) /m', $created[1] ?? '', $in_step);
	preg_match_all('/^  `([a-z_]+)` /m', $based[1] ?? '', $in_baseline);

	pg_assert_same($columns, $in_step[1], 'the columns of the step');
	pg_assert_same($columns, $in_baseline[1], 'the columns of the baseline');
	pg_assert_contains("\t\t'contact_tax_exemptions',\n", str_replace("\r\n", "\n", $installer), 'a reinstall drops it');

	pg_assert_same(array('column' => 'contact_id', 'merge' => 'move', 'erase' => 'find'), pg_contact_holders()['contact_tax_exemptions'] ?? null, 'a merge moves the rows');
	pg_assert_same('delete', pg_privacy_erase_tables()['contact_tax_exemptions']['action'] ?? null, 'an erasure removes them');
	pg_assert_true(isset(pg_privacy_erase_labels()['contact_tax_exemptions']), 'the erasure names them');
	pg_assert_true(isset(pg_privacy_export_sections()['tax_exemptions']), 'the export names them');
	pg_assert_true(isset(pg_privacy_inventory()['contact_tax_exemptions']), 'the inventory names them');
}
