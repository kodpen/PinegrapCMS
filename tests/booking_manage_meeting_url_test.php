<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the meeting address row of a booking made through a meeting
 * link: drawn the same on the link's done card (book_with.php) and on the
 * customer's manage page (booking_manage.php), and left out with no address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_booking_meeting_url_row_draws_a_safe_link()
{
	$row = pg_booking_link_meeting_url_row('https://meet.example.com/a?x=1&y="2"');

	pg_assert_contains('<dt class="small fg-secondary">Meeting address</dt>', $row);
	pg_assert_contains('href="https://meet.example.com/a?x=1&amp;y=&quot;2&quot;"', $row, 'the address is escaped');
	pg_assert_contains('rel="noopener noreferrer"', $row, 'the meeting site gets no opener and no referrer');
	pg_assert_contains('target="_blank"', $row);
	pg_assert_contains('text-break', $row, 'a long address wraps');
}

function test_booking_meeting_url_row_is_empty_without_an_address()
{
	pg_assert_same('', pg_booking_link_meeting_url_row(''));
}

function test_booking_meeting_url_row_on_the_done_card_and_the_manage_page()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	foreach (array('book_with.php', 'booking_manage.php') as $file) {
		$source = (string) file_get_contents($root . $file);
		pg_assert_same(1, substr_count($source, 'pg_booking_link_meeting_url_row('), $file . ' draws the row');
	}
}
