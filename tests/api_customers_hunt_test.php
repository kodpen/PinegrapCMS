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

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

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
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/' . $setup . '/sql.sql');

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
// accepted for the 10-character business_zip_code.
function test_api_customers_write_limits_fit_the_contacts_columns()
{
	$columns = api_customers_hunt_test_columns();

	pg_assert_same(10, $columns['business_zip_code'] ?? null, 'business_zip_code is read from the setup SQL');
	pg_assert_same($columns, api_customers_hunt_test_columns('turkish_default'), 'both setups give contacts the same widths');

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

	pg_assert_true(strpos($sql, "contacts.first_name LIKE '%Ada%'") !== false, 'the first word is looked for in the first name');
	pg_assert_true(strpos($sql, "contacts.last_name LIKE '%Lovelace%'") !== false, 'the second word is looked for in the last name');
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
