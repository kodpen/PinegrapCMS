<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for finding a booking by its phone number in the panel's search box
 * and the Workspace's (pg_booking_phone_search_sql(), the booking entry of
 * ws_record_kinds()): any spelling and any country's calling code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

// Both boxes' conditions of the kind booking.
function _bps_sql($query)
{
	return array(
		'panel'     => pg_panel_search_record_sql('booking', $query, ''),
		'workspace' => ws_record_search_where('booking', $query, function ($names, $exact, $words) {
			return ws_ref_search_like_sql($words, $names, $exact, '');
		}),
	);
}

function test_booking_phone_search_any_spelling_of_any_country()
{
	$numbers = array(
		'2079460958' => array('+44 20 7946 0958', '02079460958', '020 7946 0958', '0044 20 7946 0958'),
		'5551234567' => array('+1 (555) 123-4567', '555.123.4567', '1 555 123 4567'),
		'5321112233' => array('+90 532 111 22 33', '0532 111 22 33', '5321112233'),
	);

	foreach ($numbers as $digits => $spellings) {
		foreach ($spellings as $typed) {
			foreach (_bps_sql($typed) as $box => $sql) {
				pg_assert_contains(pg_sms_number_sql('bookings.phone') . " LIKE '%" . $digits . "%'", $sql, $typed . ', ' . $box);
			}
		}
	}
}

// A name, an address or a piece of a number asks the columns as before.
function test_booking_phone_search_leaves_other_words_alone()
{
	foreach (array('Jane Smith', 'jane@example.com', '0958', '#45') as $typed) {
		pg_assert_same('(0 = 1)', pg_booking_phone_search_sql($typed), $typed);
	}

	foreach (_bps_sql('0958') as $box => $sql) {
		pg_assert_contains("bookings.phone LIKE '%0958%'", $sql, 'a piece as it is typed, ' . $box);
		pg_assert_true(strpos($sql, pg_sms_number_sql('bookings.phone')) === false, $box);
	}
}
