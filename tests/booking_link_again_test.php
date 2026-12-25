<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Send the link again" on a booking's page: which bookings have
 * it, the language the confirmation goes out in, and what staff are told.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');

function test_booking_link_again_is_open_while_the_booking_is_ahead()
{
	$row = array('id' => 7, 'status' => 'confirmed', 'start_at' => 2000, 'end_at' => 3000, 'email' => 'guest@example.com');
	$key = str_repeat('k', 32);

	pg_assert_true(pg_booking_link_again_open($row, $key, 1999));
	pg_assert_false(pg_booking_link_again_open($row, $key, 2000), 'it has begun');
	pg_assert_false(pg_booking_link_again_open(array('email' => ' ') + $row, $key, 1000), 'nobody to mail');
	pg_assert_false(pg_booking_link_again_open($row, '', 1000), 'a site without a key makes no link');
	pg_assert_false(pg_booking_link_again_open(array(), $key, 1000), 'a new booking');

	// A request is not confirmed: its confirmation carries the link.
	foreach (array('held', 'requested', 'cancelled', 'done', 'no_show') as $status) {
		pg_assert_false(pg_booking_link_again_open(array('status' => $status) + $row, $key, 1000), $status);
	}
}

function test_booking_link_again_language_is_the_guests()
{
	$nothing = function () {
		return '';
	};
	$never = function () {
		throw new RuntimeException('not asked');
	};

	pg_assert_same('fr', pg_booking_guest_language_of(5, function ($order_id) {
		return ($order_id === 5) ? 'fr' : '';
	}, $never), 'the deposit order names it');
	pg_assert_same('en', pg_booking_guest_language_of(5, $nothing, function () {
		return 'en';
	}), 'else the last mail about the booking');
	pg_assert_same('en', pg_booking_guest_language_of(0, $never, function () {
		return 'en';
	}), 'no deposit');
	pg_assert_same('', pg_booking_guest_language_of(0, $never, $nothing), 'the source language of the site');
}

function test_booking_link_again_says_what_happened()
{
	pg_assert_contains('guest@example.com', pg_booking_link_again_text('sent', 'guest@example.com'));

	$texts = array_map('pg_booking_link_again_text', array('sent', 'closed', 'no_mail', 'failed'));

	pg_assert_same(4, count(array_unique($texts)));
	pg_assert_same('Booking link sent', array_search(lang('Booking link sent'), array('Booking link sent' => pg_audit_view_labels('action')['booking_link'] ?? '')), 'the trail names it');
}
