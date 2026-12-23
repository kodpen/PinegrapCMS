<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_contact_of_address() (includes/fn/contacts.php), the one
 * answer to "which contact has this e-mail address": the oldest of those
 * sharing it, 0 for none, and the callers that ask it instead of a query of
 * their own. The query is caught by a db_value() of a namespace of its own,
 * so no database is needed.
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

// The function's own code with a db_value() that keeps the query and answers
// $GLOBALS['pg_contact_of_address_answer'].
function contact_of_address_test_call($address, $answer)
{
	$name = 'PgContactOfAddressTest\\pg_contact_of_address';

	if (!function_exists($name)) {
		eval('namespace PgContactOfAddressTest;
			function e($value) { return addslashes((string) $value); }
			function db_value($query) { $GLOBALS["pg_contact_of_address_queries"][] = preg_replace("/\s+/", " ", $query); return $GLOBALS["pg_contact_of_address_answer"]; }
			' . pg_test_function_source('pg_contact_of_address'));
	}

	$GLOBALS['pg_contact_of_address_queries'] = array();
	$GLOBALS['pg_contact_of_address_answer'] = $answer;

	return call_user_func($name, $address);
}

function test_contact_of_address_takes_the_oldest()
{
	pg_assert_true(function_exists('pg_contact_of_address'), 'the function is loaded');

	if (!function_exists('pg_contact_of_address')) {
		return;
	}

	pg_assert_same(12, contact_of_address_test_call(" o'neil@example.com ", '12'));
	pg_assert_same(array("SELECT id FROM contacts WHERE email_address = 'o\\'neil@example.com' ORDER BY id LIMIT 1"), $GLOBALS['pg_contact_of_address_queries']);
	pg_assert_same(0, contact_of_address_test_call('nobody@example.com', null), 'no contact');
	pg_assert_same(0, contact_of_address_test_call('nobody@example.com', false), 'a failed query');
}

function test_contact_of_address_asks_nothing_without_an_address()
{
	if (!function_exists('pg_contact_of_address')) {
		pg_assert_true(false, 'the function is loaded');

		return;
	}

	foreach (array('', '  ', null) as $address) {
		pg_assert_same(0, contact_of_address_test_call($address, '12'), 'a contact without an address is never the answer');
		pg_assert_same(array(), $GLOBALS['pg_contact_of_address_queries']);
	}
}

function test_contact_of_address_is_what_the_callers_ask()
{
	$callers = array(
		'includes/fn/events.php',
		'includes/fn/booking_agenda.php',
		'includes/fn/booking_messages.php',
		'includes/fn/feedback_sends.php',
		'includes/fn/email_address_moved.php',
		'includes/import/write_contact.php',
		'includes/api/outbound/orders.php',
		'includes/workspace/customer.php',
		'includes/workspace/flow_mail_campaign.php',
		'includes/workspace/mail.php',
	);

	foreach ($callers as $file) {
		$source = (string) preg_replace('/\s+/', ' ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));

		pg_assert_true(strpos($source, 'pg_contact_of_address') !== false, $file . ' asks pg_contact_of_address()');
		pg_assert_same(0, preg_match('/FROM contacts WHERE email_address = \'" \. e\([^;]*?\) \. "\'( ORDER BY id( ASC| DESC)?)? LIMIT 1"/', $source), $file . ' has no pick of its own');
	}
}
