<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the signature the site gives its own look (includes/fn/
 * own_look.php): signed for a fresh value of its own alone, silent for
 * everybody else, and given before anything of a page can fail or be cached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/own_look.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_own_look_signs_a_fresh_value_of_its_own()
{
	$ask = pg_own_look_ask(1000, 'secret');
	$sign = pg_own_look_sign($ask, 1010, 'secret');

	pg_assert_same(1, preg_match('/^[0-9a-f]{64}$/', $sign));
	pg_assert_same(false, strpos($ask, $sign), 'the answer does not stand in the question');
	pg_assert_same(true, $ask !== pg_own_look_ask(1000, 'secret'), 'another value each time');
	pg_assert_same(true, pg_own_look_signed("HTTP/2 404\r\nx-pinegrap-look: " . $sign . "\r\n\r\n", $ask, 'secret'));
	pg_assert_same(false, pg_own_look_signed("HTTP/2 200\r\nX-Pinegrap-Look: " . $sign . "\r\n", pg_own_look_ask(1000, 'secret'), 'secret'), 'an answer kept from another look');

	foreach (array('', "HTTP/1.1 200 OK\r\nX-Pinegrap-Look:\r\n", "HTTP/1.1 200 OK\r\nX-Pinegrap-Look: " . $ask . "\r\n") as $headers) {
		pg_assert_same(false, pg_own_look_signed($headers, $ask, 'secret'), $headers);
	}
}

// "1000.3e12..." reads as a number with an exponent.
function test_own_look_reads_the_time_whatever_the_random_part_begins_with()
{
	foreach (array('3e12', '0e10', 'e123', '9999', '12e9') as $begin) {
		$value = '1000.' . str_pad($begin, 32, 'a');
		$ask = $value . '.' . hash_hmac('sha256', 'own-look-ask:' . $value, 'secret');
		pg_assert_same(true, pg_own_look_signed('X-Pinegrap-Look: ' . pg_own_look_sign($ask, 1000, 'secret'), $ask, 'secret'), $begin);
	}
}

function test_own_look_is_silent_for_a_stranger()
{
	$ask = pg_own_look_ask(1000, 'secret');

	foreach (array(
		array($ask, 1000 + PG_OWN_LOOK_SECONDS + 1, 'secret'), array($ask, 900, 'secret'), array($ask, 1000, 'other'), array($ask, 1000, ''),
		array('', 1000, 'secret'), array('1000', 1000, 'secret'), array(array($ask), 1000, 'secret'), array('1001' . substr($ask, 4), 1001, 'secret'), array($ask . 'a', 1000, 'secret'), array($ask . "\n", 1000, 'secret'),
	) as $case) {
		pg_assert_same('', pg_own_look_sign($case[0], $case[1], $case[2]), json_encode($case));
	}

	pg_assert_same('', pg_own_look_ask(1000, ''), 'a site without a secret asks unsigned');
	pg_assert_same(false, pg_own_look_signed('X-Pinegrap-Look: ' . pg_own_look_sign('', 1000, ''), '', ''));
}

// The database guard, the page cache and every fatal error come after it.
function test_own_look_is_signed_before_the_page_begins()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/router.php');
	$at = strpos($router, "if (isset(\$_SERVER['HTTP_X_PINEGRAP_LOOK']))");

	pg_assert_same(true, is_int($at));

	foreach (array('pg_db_guard_check();', 'pg_page_cache_lookup(') as $later) {
		pg_assert_same(true, $at < strpos($router, $later), $later);
	}

	pg_assert_same(true, $at > strpos($router, '/data/config.php\');'));
	pg_assert_same(true, strpos($router, 'own_look.php') > $at, 'nothing is read where nobody asks');
}

// The key every site was once shipped with signs for all of them, and a copy
// of the site keeps the key: the first is no key, the second another site.
function test_own_look_signs_with_a_key_of_this_site_alone()
{
	pg_assert_same('', pg_own_look_key_of('', 'one'));
	pg_assert_same('', pg_own_look_key_of('shipped', 'one', hash('sha256', 'shipped')));
	pg_assert_same(true, pg_own_look_key_of('own', 'one') !== '');
	pg_assert_same(false, pg_own_look_key_of('own', 'one') === pg_own_look_key_of('own', 'copy'));
	pg_assert_contains('pg_own_look_key_of(', pg_test_function_source('pg_own_look_key'));
}
