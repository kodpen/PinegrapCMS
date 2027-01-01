<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the postal address of a person's ERP account beside its contact's
 * (includes/fn/erp_account_postal.php): when the two differ, what is offered,
 * and that Edit Account and the accounts list answer the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_postal.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_postal.php');
}

// An account and its contact in one row, both at one address in Berlin.
function erp_account_postal_test_row(array $values = array())
{
	return $values + array(
		'is_person' => 1, 'address' => 'Lange Straße 5 2. OG', 'district' => '', 'city' => 'Berlin', 'state' => '', 'postcode' => '10115', 'country_code' => 'DE',
		'business_address_1' => 'Lange Straße 5', 'business_address_2' => '2. OG', 'business_city' => 'Berlin', 'business_state' => '', 'business_zip_code' => '10115', 'business_country' => 'DE',
	);
}

function erp_account_postal_test_states()
{
	return array(
		array('country' => 'US', 'code' => 'CA', 'name' => 'California'),
		array('country' => 'US', 'code' => 'NY', 'name' => 'New York'),
		array('country' => 'JP', 'code' => '13', 'name' => '東京都 (Tokyo)'),
		array('country' => 'TR', 'code' => 'İzmir', 'name' => 'İzmir'),
	);
}

function erp_account_postal_test_run(array $contacts, array $accounts)
{
	$file = tempnam(sys_get_temp_dir(), 'pg_postal_');
	file_put_contents($file, json_encode(array(
		'countries' => array(array('id' => 1, 'code' => 'DE', 'name' => 'Germany', 'default_selected' => 1), array('id' => 2, 'code' => 'US', 'name' => 'United States', 'default_selected' => 0)),
		'states' => array(array('id' => 1, 'country_id' => 2, 'code' => 'CA', 'name' => 'California'), array('id' => 2, 'country_id' => 2, 'code' => 'NY', 'name' => 'New York')),
		'contacts' => $contacts,
		'erp_accounts' => $accounts,
	)));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_account_postal_run.php') . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$seen = json_decode($output, true);

	pg_assert_true(is_array($seen), $output);

	return $seen;
}

function test_erp_account_postal_offered()
{
	$offered = function ($values, $home = 'DE') {
		return pg_erp_postal_offered(erp_account_postal_test_row($values), $home, pg_erp_postal_state_index(erp_account_postal_test_states()));
	};

	pg_assert_same(null, $offered(array()), 'the two lines are one address');

	$moved = $offered(array('business_address_1' => 'Neue Gasse 1', 'business_address_2' => null, 'business_city' => 'Hamburg', 'business_zip_code' => '20095'));
	pg_assert_same(array('Neue Gasse 1', 'Hamburg', '20095', 'DE', false), array($moved['address'], $moved['city'], $moved['postcode'], $moved['country_code'], $moved['none']), 'the whole address');

	pg_assert_same(null, $offered(array('is_person' => 0, 'business_address_1' => 'Neue Gasse 1')), 'a firm keeps its own');
	pg_assert_same(null, $offered(array('business_address_1' => ' ', 'business_address_2' => null)), 'a contact without a street');
	pg_assert_same(true, $offered(array('address' => '', 'city' => '', 'postcode' => ''))['none'], 'an account without an address');
	$home = array('business_address_1' => '', 'business_address_2' => '', 'business_city' => '', 'business_zip_code' => '', 'home_address_1' => 'Neue Gasse 1', 'home_city' => 'Hamburg', 'home_zip_code' => '20095', 'home_country' => 'DE');
	pg_assert_same(array('Neue Gasse 1', 'Hamburg'), array_values(array_intersect_key((array) $offered($home), array('address' => 1, 'city' => 1))), 'a household that moved');
	pg_assert_same(null, $offered(array('business_address_1' => 'Lange Straße 5', 'business_address_2' => '2. OG', 'business_city' => 'Berlin', 'business_zip_code' => '10115') + $home), 'the business address goes first');
	pg_assert_same(null, $offered(array('district' => 'Mitte')), 'the district is not compared');
	pg_assert_true($offered(array('business_zip_code' => '10117')) !== null, 'the postcode alone');
	pg_assert_true($offered(array('business_country' => 'AT')) !== null, 'the country alone');
}

function test_erp_account_postal_other_writings()
{
	$same = function ($address, $line, $values = array()) {
		return pg_erp_postal_offered(erp_account_postal_test_row(array('address' => $address, 'business_address_1' => $line, 'business_address_2' => '') + $values), 'DE',
			pg_erp_postal_state_index(erp_account_postal_test_states())) === null;
	};

	pg_assert_true($same('LANGE STRASSE 5, 2.OG', 'Lange Straße 5 - 2. og'), 'case, spaces, punctuation, a sharp s');
	pg_assert_true($same('IŞIK SOKAK NO:3', 'Işık Sokak No 3'), 'the dotless i');
	pg_assert_true($same('İNCİ SK 3', 'inci sk. 3'), 'the dotted i');
	pg_assert_true($same('ΟΔΟΣ ΑΘΗΝΑΣ 4', 'Οδός Αθηνάς 4'), 'Greek capitals without the accent');
	pg_assert_true($same('شارع النيل ١٢', 'شارع النيل، 12'), 'Arabic digits and comma');
	pg_assert_true($same('10/5 Main St', '10-5 Main St.'), 'a mark between two numbers is any mark');
	pg_assert_false($same('10/5 Main St', '105 Main St'), 'two numbers are not one');
	pg_assert_false($same('Müller Weg 1', 'Muller Weg 1'), 'another letter');
	pg_assert_false($same('दिल्ली 1', 'दल्ली 1'), 'a vowel sign is a letter');
	pg_assert_false($same('شارع النيل', 'شارع الهرم'), 'two Arabic streets');
	pg_assert_true($same('A 1', 'A 1', array('postcode' => 'SW1A1AA', 'business_zip_code' => 'sw1a 1aa')), 'a postcode without its space');
	pg_assert_true($same('A 1', 'A 1', array('postcode' => '111 22', 'business_zip_code' => '11122')), 'a postcode of digits');

	if (class_exists('Normalizer', false)) {
		pg_assert_true($same("Mu\u{0308}ller 1", 'Müller 1'), 'an accent in two characters');
	}
}

function test_erp_account_postal_codes_and_names()
{
	$same = function ($values, $home = 'US') {
		return pg_erp_postal_offered(erp_account_postal_test_row($values + array('address' => 'A 1', 'business_address_1' => 'A 1', 'business_address_2' => '')), $home,
			pg_erp_postal_state_index(erp_account_postal_test_states())) === null;
	};

	pg_assert_true($same(array('business_country' => 'Germany')), 'a country by its name');
	pg_assert_true($same(array('business_country' => '', 'country_code' => ''), 'US'), 'neither names one');
	pg_assert_true($same(array('business_country' => '', 'country_code' => 'US'), 'US'), 'the store\'s country');
	pg_assert_false($same(array('business_country' => '', 'country_code' => 'DE'), 'US'), 'not the store\'s country');

	$us = array('country_code' => 'US', 'business_country' => 'US');
	pg_assert_true($same($us + array('state' => 'california', 'business_state' => 'CA')), 'a state by its name');
	pg_assert_false($same($us + array('state' => 'NY', 'business_state' => 'CA')), 'another state');
	pg_assert_false($same($us + array('state' => 'New York', 'business_state' => '')), 'a state one side lacks');
	$jp = array('country_code' => 'JP', 'business_country' => 'JP', 'business_state' => '13');
	pg_assert_true($same($jp + array('state' => 'Tokyo')), 'a state in Latin letters');
	pg_assert_true($same($jp + array('state' => '東京都')), 'and in its own');
}

// A checkout's city is the district there and its state the city of the card.
function test_erp_account_postal_turkish_card()
{
	$row = erp_account_postal_test_row(array('address' => 'A 1', 'city' => 'IZMIR', 'district' => 'Bornova', 'country_code' => 'TR',
		'business_address_1' => 'A 1', 'business_address_2' => '', 'business_city' => 'Bornova', 'business_state' => 'İzmir', 'business_country' => 'TR'));

	pg_assert_same(null, pg_erp_postal_offered($row, 'TR'), 'read as when the account was opened');
	pg_assert_same(null, pg_erp_postal_offered(array('city' => '', 'state' => 'İzmir') + $row, 'TR'), 'a province in the state box of an older card');

	$moved = pg_erp_postal_offered(array('business_address_1' => 'B 2', 'business_city' => 'Çankaya', 'business_state' => 'Ankara') + $row, 'TR');
	pg_assert_same(array('Ankara', 'Çankaya', ''), array($moved['city'], $moved['district'], $moved['state']));
}

function test_erp_account_postal_district_stays_beside_its_city()
{
	$kept = function ($values) {
		return pg_erp_postal_offered(erp_account_postal_test_row($values + array('district' => 'Mitte', 'business_address_1' => 'Neue Gasse 1')), 'DE')['kept'];
	};

	pg_assert_same(array('city' => array('Berlin', 'BERLIN'), 'postcode' => array('10115', '10115')), $kept(array('city' => 'BERLIN')), 'moved within the city');
	pg_assert_same(array('Hamburg'), $kept(array('business_city' => 'Hamburg'))['city'], 'another city');
	pg_assert_same(array('10117'), $kept(array('business_zip_code' => '10117'))['postcode'], 'another postcode');
	pg_assert_same(array(), $kept(array('business_country' => 'AT'))['city'], 'another country');
}

function test_erp_account_postal_screen_and_list_agree()
{
	$contacts = $accounts = array();
	$add = function (array $values = array()) use (&$contacts, &$accounts) {
		$id = count($accounts) + 1;
		$row = erp_account_postal_test_row($values);
		$accounts[] = array('id' => $id, 'contact_id' => $id) + array_filter($row, function ($name) { return preg_match('/^(business|home)_/', $name) !== 1; }, ARRAY_FILTER_USE_KEY);
		$contacts[] = array('id' => $id) + array_filter($row, function ($name) { return preg_match('/^(business|home)_/', $name) === 1; }, ARRAY_FILTER_USE_KEY);
	};

	$add();
	$add(array('business_address_1' => 'Neue Gasse 1'));
	$add(array('is_person' => 0, 'business_address_1' => 'Neue Gasse 1'));
	$add(array('address' => 'LANGE STRASSE 5, 2.OG', 'business_country' => 'Germany'));
	$add(array('business_address_1' => null, 'business_address_2' => ' '));
	$add(array('address' => '', 'city' => '', 'postcode' => ''));
	$add(array('address' => 'ΟΔΟΣ 1', 'business_address_1' => 'Οδός 1', 'business_address_2' => null));
	$add(array('address' => 'A 1', 'business_address_1' => 'A 1', 'business_address_2' => null, 'country_code' => 'US', 'business_country' => 'US', 'state' => 'California', 'business_state' => 'CA'));
	$add(array('address' => 'A 1', 'business_address_1' => 'A 1', 'business_address_2' => null, 'country_code' => 'US', 'business_country' => 'US', 'state' => 'New York', 'business_state' => 'CA'));
	// The last contact of the list keeps its address under Home.
	$contacts[] = array('id' => 2011, 'home_address_1' => 'Neue Gasse 1', 'home_city' => 'Hamburg', 'home_zip_code' => '20095', 'home_country' => 'DE');
	$accounts[] = array('id' => 10, 'contact_id' => 0, 'address' => 'X');
	$accounts[] = array('id' => 11, 'contact_id' => 99999, 'address' => 'X');

	// Past one batch of the list's walk.
	for ($id = 12; $id <= 2010; $id++) {
		$contacts[] = array('id' => $id) + $contacts[0];
		$accounts[] = array('id' => $id, 'contact_id' => $id, 'address' => 'Lange Str. ' . $id, 'city' => 'Berlin', 'postcode' => '10115', 'country_code' => 'DE');
	}

	$accounts[] = array('id' => 2011, 'contact_id' => 2011);
	// A card that does not name the account: nothing is offered.
	$contacts[] = array('id' => 2012, 'erp_account_id' => 0) + $contacts[0];
	$accounts[] = array('id' => 2012, 'contact_id' => 2012);
	$seen = erp_account_postal_test_run($contacts, $accounts);

	pg_assert_same(array_merge(array(2, 6, 9), range(12, 2011)), $seen['list'], 'the list');
	pg_assert_same($seen['list'], $seen['screen'], 'Edit Account says the same of each');
	pg_assert_same(4, $seen['queries'], 'two batches, the home country and the states');
}

function test_erp_account_postal_notice()
{
	pg_assert_same('', pg_erp_account_postal_html(null, true, 'f'), 'nothing to say');

	$contact = array('id' => 1, 'business_address_1' => '"></script><b>1', 'business_city' => 'Berlin', 'business_zip_code' => '10115', 'business_country' => 'DE');
	$seen = erp_account_postal_test_run(array($contact), array(array('id' => 1, 'contact_id' => 1, 'address' => 'A 1', 'city' => 'Berlin', 'postcode' => '10115', 'country_code' => 'DE')));

	pg_assert_contains('&lt;b&gt;1', $seen['read']);
	pg_assert_false(strpos($seen['read'] . $seen['notice'], '<b>'), 'escaped');
	pg_assert_false(strpos($seen['read'], '<button'), 'who may not save reads it alone');
	pg_assert_contains('<button type="button"', $seen['notice'], 'the button sends nothing');

	$contact['business_country'] = 'Atlantis';
	$seen = erp_account_postal_test_run(array($contact), array(array('id' => 1, 'contact_id' => 1, 'address' => 'A 1')));
	pg_assert_false(strpos($seen['notice'], '<button'), 'a country the form does not have');
}

function test_erp_account_postal_on_both_screens()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');

	pg_assert_same('postal', pg_erp_account_list_filter('postal'));
	pg_assert_contains("'postal'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_accounts.php'));
	pg_assert_contains('pg_erp_account_postal(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_account.php'));
}
