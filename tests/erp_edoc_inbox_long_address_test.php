<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the details of a supplier's account opened from an incoming
 * e-invoice (includes/erp/edoc/inbox.php): an address, or another detail,
 * longer than an account holds is cut, and the screen says which text was
 * left out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_erp_edoc_inbox_long_address_is_split_where_the_account_ends()
{
	pg_assert_same(array('Gül Sk 1', ''), erp_edoc_inbox_text_parts('  Gül Sk 1 ', 255), 'an address that fits');
	pg_assert_same(array(str_repeat('ş', 255), ''), erp_edoc_inbox_text_parts(str_repeat('ş', 255), 255), 'characters are counted, not bytes');

	$parts = erp_edoc_inbox_text_parts(' ' . str_repeat('ş', 250) . ' Kat:4 Daire:17', 255);
	pg_assert_same(str_repeat('ş', 250), $parts[0], 'cut between two words');
	pg_assert_same('Kat:4 Daire:17', $parts[1], 'the door number is what was left out');

	$parts = erp_edoc_inbox_text_parts(str_repeat('a', 300), 255);
	pg_assert_same(array(str_repeat('a', 255), str_repeat('a', 45)), $parts, 'one word is cut where the account ends');
}

function test_erp_edoc_inbox_long_address_never_ends_inside_a_character()
{
	foreach (array('ş', 'İ', 'ğ', 'ü') as $letter) {
		$address = str_repeat('a', 254) . str_repeat($letter, 46);
		$parts = erp_edoc_inbox_text_parts($address, 255);

		pg_assert_same(300, mb_strlen($address, 'UTF-8'));
		pg_assert_same(str_repeat('a', 254) . $letter, $parts[0], 'the last character is whole');
		pg_assert_same($address, $parts[0] . $parts[1], 'nothing is lost between the two');
	}
}

// A supplier of an incoming document, each detail one word longer than the
// account holds.
function erp_edoc_inbox_long_party()
{
	$party = array('is_person' => false, 'tax_number' => '1234567890', 'country_code' => 'TR');

	foreach (array('title' => 255, 'tax_office' => 100, 'email' => 255, 'phone' => 50, 'address' => 255, 'district' => 100, 'city' => 100, 'postcode' => 20) as $field => $max) {
		$party[$field] = str_repeat('ş', $max) . ' left-' . $field;
	}

	return $party;
}

// Nothing of the supplier is cut without a word.
function test_erp_edoc_inbox_long_details_are_said()
{
	$short = array_map(function ($value) { return is_string($value) ? mb_substr($value, 0, 2, 'UTF-8') : $value; }, erp_edoc_inbox_long_party());
	pg_assert_same(array(), erp_edoc_inbox_account_warnings($short));
	pg_assert_same(array(), erp_edoc_inbox_account_warnings(array()), 'a party with no details');

	$said = erp_edoc_inbox_account_warnings(erp_edoc_inbox_long_party());
	pg_assert_same(8, count($said));

	foreach (array('title', 'tax_office', 'email', 'phone', 'address', 'district', 'city', 'postcode') as $field) {
		pg_assert_contains('left-' . $field, implode("\n", $said));
	}
}

// What the account is opened with fits, and is what the warning measures.
function test_erp_edoc_inbox_long_details_fit_the_account()
{
	$held = erp_edoc_inbox_account_texts(erp_edoc_inbox_long_party());

	foreach (erp_edoc_inbox_account_limits() as $field => $limit) {
		pg_assert_same(str_repeat('ş', $limit[0]), $held[$field]);
	}
}

// Said before the document is taken in, when an account is to be opened, and
// on the draft after it.
function test_erp_edoc_inbox_long_address_reaches_both_screens()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/edoc/inbox.php');
	$body = function ($name) use ($source) {
		$from = (int) strpos($source, 'function ' . $name . '(');

		return substr($source, $from, strpos($source, "\n}\n", $from) - $from);
	};

	pg_assert_contains('erp_edoc_inbox_account_texts(', $body('erp_edoc_inbox_account_data'));
	pg_assert_contains('erp_edoc_inbox_account_warnings(', $body('erp_edoc_inbox_proposal'));
	pg_assert_contains("'account_warnings' => ", $body('erp_edoc_inbox_import'));
	pg_assert_contains('add_warning(h($account_warning))', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_inbox_document.php'));
}
