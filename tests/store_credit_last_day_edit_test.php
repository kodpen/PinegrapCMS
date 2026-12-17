<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a later expiration date given to a store credit card on the
 * Edit Gift Card screen or through POST /gift-cards/{id} moves the card's
 * expires_at with it (pg_credit_extended_expires_at(),
 * pg_credit_expires_at_sql()), so the checkout and the expiry job do not end
 * the card on its old day. No database is used.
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

if (!class_exists('db')) {
	class db
	{
		public static $con;
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/gift_cards.php');

function test_store_credit_extended_expires_at_follows_a_later_last_day()
{
	$saved = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	// Last day 2026-12-17: the card stops at the start of 2026-12-18.
	$expires = mktime(0, 0, 0, 12, 18, 2026);

	pg_assert_same(mktime(0, 0, 0, 1, 1, 2027), pg_credit_extended_expires_at($expires, '2026-12-31'), 'a later last day moves the end to the day after it');
	pg_assert_same($expires, pg_credit_extended_expires_at($expires, '2026-12-17'), 'the same last day saved again changes nothing');
	pg_assert_same($expires, pg_credit_extended_expires_at($expires, '2026-12-10'), 'an earlier day is kept by expiration_date alone');
	pg_assert_same(0, pg_credit_extended_expires_at($expires, '0000-00-00'), 'a cleared date: the card never expires');
	pg_assert_same(0, pg_credit_extended_expires_at(0, '2026-12-31'), 'a card that never expired keeps no end; the date stops it');
	pg_assert_same($expires, pg_credit_extended_expires_at($expires, '2026-02-30'), 'an impossible date changes nothing');
	pg_assert_same(4294967295, pg_credit_extended_expires_at($expires, '2200-01-01'), 'an end the column cannot hold is held at its top');

	// A card given with a time in the day (now + days) and saved unchanged.
	$midday = mktime(14, 23, 0, 12, 17, 2026);
	pg_assert_same($midday, pg_credit_extended_expires_at($midday, '2026-12-17'), 'its own last day saved again does not move it');
	pg_assert_same(mktime(0, 0, 0, 12, 19, 2026), pg_credit_extended_expires_at($midday, '2026-12-18'), 'the next day does');

	date_default_timezone_set($saved);
}

function test_store_credit_expires_at_sql_moves_only_bound_cards()
{
	$saved = date_default_timezone_get();
	date_default_timezone_set('UTC');

	$start = gmmktime(0, 0, 0, 12, 31, 2026);
	$end = gmmktime(0, 0, 0, 1, 1, 2027);

	pg_assert_same(
		'expires_at = IF((user_id > 0) AND (expires_at > 0) AND (expires_at <= ' . $start . '), ' . $end . ', expires_at), ',
		pg_credit_expires_at_sql('2026-12-31'),
		'a later day reaches only store credit that had an end before it');
	pg_assert_same('expires_at = IF(user_id > 0, 0, expires_at), ', pg_credit_expires_at_sql('0000-00-00'), 'a cleared date ends no store credit');
	pg_assert_same('', pg_credit_expires_at_sql('31.12.2026'), 'anything but an ISO date writes nothing');

	date_default_timezone_set($saved);
}

function test_store_credit_last_day_edits_reach_both_writers()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/gift_card_form.php');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/gift_cards.php');

	pg_assert_true(strpos($form, 'pg_credit_expires_at_sql(') !== false, 'the gift card screen\'s save moves expires_at');
	pg_assert_true(strpos($api, 'pg_credit_expires_at_sql(') !== false, 'the API update moves expires_at');
}

function test_api_gift_card_update_sql_moves_expires_at_after_the_upgrade()
{
	$saved = date_default_timezone_get();
	date_default_timezone_set('UTC');

	$sql = api_gift_card_update_sql(5, array('expiration_date' => '2026-12-31'), 1000, 3, true);
	pg_assert_contains('expires_at = IF((user_id > 0)', $sql, 'a new date reaches store credit');
	pg_assert_contains("expiration_date = '2026-12-31'", $sql, 'the date itself is written');

	pg_assert_true(strpos(api_gift_card_update_sql(5, array('expiration_date' => '2026-12-31'), 1000, 3), 'expires_at') === false, 'before the upgrade there is no column to write');
	pg_assert_true(strpos(api_gift_card_update_sql(5, array('notes' => 'x'), 1000, 3, true), 'expires_at') === false, 'no date sent, nothing moved');

	date_default_timezone_set($saved);
}
