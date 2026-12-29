<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's customers writes and list search
 * (includes/api/resources/customers.php): every text limit fits the contacts
 * column it is written to, the search finds a full name and Turkish letters
 * as the contact list does, and an opt-in sent through the API reaches every
 * contact of the address, as the contact screens write it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/starter_dump.php');

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');

// escape() asks the connection class; without a database it falls back to
// addslashes() once the class exists.
function api_customers_hunt_test_db_stub()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

// The varchar widths of the contacts table in a setup SQL file, by column.
function api_customers_hunt_test_columns($setup = 'english_default')
{
	$sql = (string) file_get_contents(pg_test_starter_path($setup) . '/sql.sql');

	if (!preg_match('/CREATE TABLE `contacts` \((.*?)\) ENGINE/s', $sql, $match)) {
		return array();
	}

	preg_match_all('/^\s*`([a-z0-9_]+)` varchar\((\d+)\)/m', $match[1], $columns, PREG_SET_ORDER);

	$out = array();

	foreach ($columns as $column) {
		$out[$column[1]] = (int) $column[2];
	}

	return $out;
}

// The session cuts a longer value to the column in silence, so a limit wider
// than its column answers 200 for a shortened record: a 50-character zip was
// accepted while business_zip_code held 10.
function test_api_customers_write_limits_fit_the_contacts_columns()
{
	$columns = api_customers_hunt_test_columns();

	pg_assert_same(10, $columns['business_zip_code'] ?? null, 'business_zip_code is read from the setup SQL');
	pg_assert_same($columns, api_customers_hunt_test_columns('turkish_default'), 'both setups give contacts the same widths');

	// The widths the setup SQL is older than come from the upgrade steps.
	$columns = array('company' => 255, 'business_zip_code' => 50) + $columns;

	$writable = api_customer_writable();
	$writable['lead_source'] = 'lead_source';

	foreach (array('customers.create', 'customers.update') as $route_id) {

		$seen = 0;

		foreach (api_schema() as $route) {

			if ($route['id'] !== $route_id) {
				continue;
			}

			foreach ($route['params'] as $param) {

				if (($param['in'] !== 'body') || !isset($writable[$param['name']]) || !isset($columns[$writable[$param['name']]])) {
					continue;
				}

				$seen++;
				$width = $columns[$writable[$param['name']]];

				pg_assert_true(
					isset($param['max_length']) && ($param['max_length'] <= $width),
					$route_id . '.' . $param['name'] . ' takes at most ' . $width . ' characters (column width)'
				);

			}

		}

		pg_assert_true($seen > 10, $route_id . ' is found with its text fields');

	}
}

// ?search= took the whole text as one LIKE on each column, so "Ada Lovelace"
// matched neither the first nor the last name, and "YILDIZ" missed "Yıldız"
// (utf8mb4_unicode_ci does not fold I with ı). It now matches as the contact
// list's search does: every word in one of the columns, Turkish I/ı folded.
function test_api_customers_search_matches_each_word_as_the_contact_list()
{
	api_customers_hunt_test_db_stub();

	pg_assert_same('', api_customer_search_sql('   ', ''), 'no word, no condition');

	$sql = api_customer_search_sql('Ada Lovelace', '');

	pg_assert_true(strpos($sql, "CONVERT(contacts.first_name USING utf8mb4) COLLATE utf8mb4_unicode_520_ci LIKE '%ada%'") !== false, 'the first word is looked for in the first name');
	pg_assert_true(strpos($sql, "CONVERT(contacts.last_name USING utf8mb4) COLLATE utf8mb4_unicode_520_ci LIKE '%lovelace%'") !== false, 'the second word is looked for in the last name');
	pg_assert_true(strpos($sql, ') AND (') !== false, 'both words must be found');
	pg_assert_true(strpos($sql, 'contacts.member_id') !== false && strpos($sql, 'contacts.email_address') !== false, 'the e-mail address and the member number are searched');
	pg_assert_true(strpos($sql, 'turkish_ci') === false, 'no Turkish folding on a site in another language');

	$turkish = api_customer_search_sql('YILDIZ', 'utf8mb4');

	pg_assert_true(strpos($turkish, 'turkish_ci') !== false, 'I is matched under Turkish case rules');
	pg_assert_true(strpos($turkish, "LIKE '%yildiz%'") !== false, 'the word is folded for the folded column');
}

// A quote or a wildcard in the text is a literal, not SQL or a pattern.
function test_api_customers_search_escapes_the_text()
{
	api_customers_hunt_test_db_stub();

	$sql = api_customer_search_sql("O'Brien 50%", '');

	pg_assert_true(strpos($sql, "LIKE '%O\\'Brien%'") !== false, 'the quote is escaped');
	pg_assert_true(strpos($sql, "LIKE '%50\\\\%%'") !== false, 'the percent sign stands for itself');
}

// The lines of a function, to read which calls it makes.
function api_customers_hunt_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// The opt-in a write sends, as the stored flag: null when it was not sent.
function test_api_customers_opt_in_sent()
{
	pg_assert_same(null, api_customer_opt_in_sent(array()), 'not sent, not written');
	pg_assert_same('1', api_customer_opt_in_sent(array('opt_in' => true)), 'true opts in');
	pg_assert_same('0', api_customer_opt_in_sent(array('opt_in' => false)), 'false opts out');
}

// Every other writer (Create and Edit Contact, the e-mail preferences, the
// sign-up, İYS) gives all contacts of an address one opt-in status, and the
// campaigns read contacts.opt_in per record. An opt-out sent through the API
// changed one record only, so the person kept getting campaigns through
// another record of the same address. Both writes now pass the status sent on
// to the address's other contacts, after the rehearsal's stop.
function test_api_customers_opt_in_reaches_every_contact_of_the_address()
{
	$sync = api_customers_hunt_test_source('api_customer_sync_opt_in');

	pg_assert_true(strpos($sync, "pg_audit_fetch_by('contacts', 'email_address'") !== false, 'the other records are read for the Audit Trail');
	pg_assert_true(strpos($sync, 'UPDATE contacts SET opt_in') !== false, 'their opt-in is written');
	pg_assert_true(strpos($sync, "pg_audit_record_many('update', 'contacts'") !== false, 'and recorded');

	foreach (array('api_customers_create', 'api_customers_update') as $handler) {

		$source = api_customers_hunt_test_source($handler);
		$stop = strpos($source, 'api_dry_run_stop(');
		$call = strpos($source, 'api_customer_sync_opt_in(');

		pg_assert_true(($call !== false) && ($stop !== false) && ($call > $stop), $handler . ' passes the opt-in on after the rehearsal stop');
		pg_assert_true(strpos($source, 'api_customer_opt_in_sent($params)') !== false, $handler . ' passes on only an opt-in that was sent');

	}
}

// ?phone= finds a number in every spelling the phone search knows, in the
// three phone columns, and only beside the owner's row rule.
function test_api_customers_list_finds_a_phone()
{
	pg_assert_same('+44 20 7946 0958', api_phone_from_query(' 44 20 7946 0958'), 'a + that was not encoded');
	pg_assert_same('020 7946 0958', api_phone_from_query('020 7946 0958'), 'as typed');
	pg_assert_same('+44 20 7946 0958', api_phone_from_query('+44 20 7946 0958 '), 'as typed, encoded');

	foreach (array(' 44 20 7946 0958', '+442079460958', '0044 20 7946 0958', '(020) 7946-0958') as $typed) {
		pg_assert_same('2079460958', pg_phone_search_national(api_phone_from_query($typed)), $typed);
	}

	pg_assert_contains("api_phone_from_query(\$raw)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/router.php'), 'read before the blanks at the ends are cut');

	$list = api_customers_hunt_test_source('api_customers_list');
	pg_assert_contains('$where[] = pg_contact_phone_search_sql($phone);', $list, 'the shared search');
	pg_assert_true(strpos($list, '$where[] = $owner;') !== false, 'beside the owner\'s rule');
	pg_assert_contains("if (pg_phone_search_national(\$phone) === '') {", $list, 'a text that is no number is refused');

	foreach (api_schema() as $route) {
		if ($route['id'] === 'customers.list') {
			pg_assert_true(in_array('phone', array_column($route['params'], 'name'), true), 'the route takes it, and with it the document and the MCP tool');
		}
	}
}
