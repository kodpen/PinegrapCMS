<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an add's key on data_rows.php (includes/fn/data_site.php): the
 * key's check, the slot it is kept under for one table and one visitor, the
 * answer an add sent again gets, and that the repeat is asked before the
 * address is counted.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_data_rows_add_key_is_checked()
{
	pg_assert_same('', pg_data_rows_add_key(array('do' => 'add')), 'no key: an add as before');
	pg_assert_same('', pg_data_rows_add_key(array('key' => null)), 'a null key is no key');
	pg_assert_same('abcdefgh_-012345', pg_data_rows_add_key(array('key' => 'abcdefgh_-012345')), '16 characters');
	pg_assert_same(str_repeat('Z', 64), pg_data_rows_add_key(array('key' => str_repeat('Z', 64))), '64 characters');
	pg_assert_same(false, pg_data_rows_add_key(array('key' => str_repeat('a', 15))), '15 characters are too few');
	pg_assert_same(false, pg_data_rows_add_key(array('key' => str_repeat('a', 65))), '65 characters are too many');
	pg_assert_same(false, pg_data_rows_add_key(array('key' => 'abcdefgh.ijklmnop')), 'a dot is not a key character');
	pg_assert_same(false, pg_data_rows_add_key(array('key' => "abcdefghijklmnop\n")), 'no line end after the key');
	pg_assert_same(false, pg_data_rows_add_key(array('key' => 'abcdefghijklmnöp')), 'only ASCII letters');
	pg_assert_same(false, pg_data_rows_add_key(array('key' => 1234567890123456)), 'a number is not a key');
	pg_assert_same(false, pg_data_rows_add_key(array('key' => array('abcdefghijklmnop'))), 'a list is not a key');
}

function test_data_rows_add_key_is_kept_for_one_table_and_visitor()
{
	$key = 'abcdefghijklmnop';
	$member = pg_data_rows_add_visitor(5, 'member:sess1');
	$slot = pg_data_rows_add_slot(12, $member, $key);

	pg_assert_same('member:5', $member, 'a member is known by the account, not the session');
	pg_assert_same($member, pg_data_rows_add_visitor(5, 'member:sess2'), 'a new session of the member finds the same add');
	pg_assert_same('visitor:' . str_repeat('a', 64), pg_data_rows_add_visitor(0, 'visitor:' . str_repeat('a', 64)), 'a visitor by the token\'s binding');
	pg_assert_same('', pg_data_rows_add_visitor(0, ''), 'nobody without a binding');
	pg_assert_same(64, strlen($slot), 'the slot fits the store\'s key');
	pg_assert_same($slot, pg_data_rows_add_slot(12, $member, $key), 'the same add finds its slot');
	pg_assert_true($slot !== pg_data_rows_add_slot(12, 'member:6', $key), 'another visitor with the same key is a new add');
	pg_assert_true($slot !== pg_data_rows_add_slot(12, pg_data_rows_add_visitor(0, 'visitor:' . str_repeat('b', 64)), $key), 'a visitor not signed in is not the member');
	pg_assert_true($slot !== pg_data_rows_add_slot(13, $member, $key), 'the same key for another table is a new add');
}

function test_data_rows_add_repeat_answers_the_first_row()
{
	$answer = pg_data_rows_add_repeat_answer(json_encode(array('id' => 41, 'revision' => 1)));

	pg_assert_same(201, $answer['status'], 'answered as the add was');
	pg_assert_same(array('ok' => true, 'id' => 41, 'revision' => 1, 'repeat' => true), $answer['body'], 'the first row, marked as a repeat');
	pg_assert_same(array('ok' => true, 'id' => 7, 'revision' => 1, 'spent' => true, 'repeat' => true),
		pg_data_rows_add_repeat_answer(json_encode(array('id' => 7, 'revision' => 1, 'spent' => true)))['body'], 'a spent token is said again');
	pg_assert_same(null, pg_data_rows_add_repeat_answer(null), 'nothing kept: the add goes on');
	pg_assert_same(null, pg_data_rows_add_repeat_answer('not json'), 'an unreadable store: the add goes on');
	pg_assert_same(null, pg_data_rows_add_repeat_answer(json_encode(array('id' => 0))), 'no row: the add goes on');
	pg_assert_same(null, pg_data_rows_add_repeat('update', array('key' => 'abcdefghijklmnop'), time()), 'an update is never a repeat');
	pg_assert_same(null, pg_data_rows_add_repeat('add', array('key' => 'short'), time()), 'an invalid key is no repeat; the add refuses it');
}

function test_data_rows_add_repeat_is_asked_before_the_address_is_counted()
{
	$endpoint = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/data_rows.php');
	$repeat = strpos($endpoint, 'pg_data_rows_add_repeat(');
	$throttle = strpos($endpoint, 'pg_data_rows_throttled(');

	pg_assert_true(($repeat !== false) && ($throttle !== false) && ($repeat < $throttle), 'a repeat counts against no limit by address');

	$write = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/data_site.php');
	$start = strpos($write, 'function pg_data_rows_write(');
	$body = substr($write, $start, strpos($write, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, "pg_data_rows_add_key(\$request)") !== false, 'the add checks its key');
	pg_assert_true(strpos($body, 'pg_data_rows_add_keep(') > strpos($body, 'ws_wtable_row_create_store('), 'kept only once the row is written');
	pg_assert_same(PG_DATA_ROWS_TOKEN_TTL <= 86400, true, 'the store keeps a key at least as long as a token lives');
}
