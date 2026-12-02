<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the split of a card's single Expiration field into month and year
 * (pg_card_expiration_split() in includes/fn/ecommerce.php): a value without a
 * slash, or with an empty side, gives an empty part and raises no warning, so
 * submit_order.php still answers "The expiration is not valid." for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the split and fails on any PHP notice, warning or deprecation it raises.
function card_expiration_test_split($value)
{
	$raised = array();
	set_error_handler(function ($errno, $errstr) use (&$raised) {
		$raised[] = $errstr;
		return true;
	});
	try {
		$parts = pg_card_expiration_split($value);
	} finally {
		restore_error_handler();
	}
	pg_assert_same(array(), $raised, 'no PHP message for ' . var_export($value, true));

	return $parts;
}

function test_card_expiration_split_well_formed()
{
	pg_assert_same(array('12', '30'), card_expiration_test_split('12/30'), 'short year');
	pg_assert_same(array('12', '2030'), card_expiration_test_split('12 / 2030'), 'spaces around the slash');
	pg_assert_same(array('1', '30'), card_expiration_test_split(' 1/30 '), 'one-digit month');
}

function test_card_expiration_split_malformed_gives_an_empty_part()
{
	pg_assert_same(array('Test', ''), card_expiration_test_split('Test'), 'no slash');
	pg_assert_same(array('', ''), card_expiration_test_split(''), 'empty');
	pg_assert_same(array('12', ''), card_expiration_test_split('12/'), 'no year');
	pg_assert_same(array('', '30'), card_expiration_test_split('/30'), 'no month');
	pg_assert_same(array('', ''), card_expiration_test_split(null), 'missing field');
}

// submit_order.php refuses a split with an empty part, as before.
function test_card_expiration_split_used_by_submit_order()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_true(strpos($source, "pg_card_expiration_split(\$liveform->get('expiration'))") !== false, 'submit_order.php splits through the helper');
	pg_assert_true(strpos($source, '$expiration_parts[1]') === false, 'no direct read of the second part');
}
