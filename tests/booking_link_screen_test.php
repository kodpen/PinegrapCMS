<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace screen "My meeting link"
 * (includes/fn/booking_link_screen.php, includes/workspace/nav.php): the
 * services the screen lists and why one is not offered, the site path a
 * short address points at, and the screen's place behind More.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function _booking_link_screen_test_member($overrides = array())
{
	return $overrides + array(
		'id'          => 7,
		'user_id'     => 42,
		'enabled'     => 1,
		'user_role'   => 2,
		'service_ids' => '[1,2]',
	);
}

function _booking_link_screen_test_services()
{
	return array(
		array('id' => 1, 'name' => 'Consultation', 'length_minutes' => 30, 'price' => 0, 'deposit' => 0, 'deposit_product_id' => 0),
		array('id' => 2, 'name' => 'Session', 'length_minutes' => 60, 'price' => 10000, 'deposit' => 2000, 'deposit_product_id' => 9),
		array('id' => 3, 'name' => 'Not mine', 'length_minutes' => 45, 'price' => 0, 'deposit' => 0, 'deposit_product_id' => 0),
	);
}

function test_booking_link_screen_services_lists_the_members_own_with_the_deposit_marked()
{
	$rows = pg_booking_link_screen_services(_booking_link_screen_test_services(), _booking_link_screen_test_member());

	pg_assert_same(array(1, 2), array_map(function ($row) {
		return (int) $row['id'];
	}, $rows), 'only the services the member takes, in the list order');
	pg_assert_same(true, $rows[0]['offered'], 'a service without a deposit is on the link');
	pg_assert_same('', $rows[0]['reason']);
	pg_assert_same(false, $rows[1]['offered'], 'a service with a deposit is not');
	pg_assert_same('deposit', $rows[1]['reason']);
}

function test_booking_link_screen_services_of_a_member_with_none()
{
	pg_assert_same(array(), pg_booking_link_screen_services(_booking_link_screen_test_services(), _booking_link_screen_test_member(array('service_ids' => '[]'))));
	pg_assert_same(array(), pg_booking_link_screen_services(array(), _booking_link_screen_test_member()));
}

function test_booking_link_screen_short_target_is_a_path_on_the_site()
{
	$key = str_repeat('k', 32);
	$member = _booking_link_screen_test_member();

	// The page sits in the software folder: /book_with.php at the site's
	// root is no file, and the router answers it with a 404.
	pg_assert_same('/site/pinegrap/book_with.php?c=' . pg_booking_link_code($member, $key), pg_booking_link_short_target($member, $key, '/site/', 'pinegrap'), 'the link as a path, so a new host name keeps it');
	pg_assert_same('/site/book_with.php?c=' . pg_booking_link_code($member, $key), pg_booking_link_short_target($member, $key, '/site/', ''), 'the shape the first version saved, to find its row');
	pg_assert_same('', pg_booking_link_short_target($member, '', '/', 'pinegrap'), 'no key, no target');
	pg_assert_same('', pg_booking_link_short_target(_booking_link_screen_test_member(array('user_id' => 0)), $key, '/', 'pinegrap'), 'no user, no target');

	// The screen asks for the link's own path and finds a row saved with the
	// first version's path, then writes the right one into it.
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_meeting_link.php');
	pg_assert_contains("pg_booking_link_short_target(\$member, pg_booking_key(), PATH, SOFTWARE_DIRECTORY)", $screen);
	pg_assert_contains("UPDATE short_links SET url = ?", $screen, 'a row with the old path is put right');
}

function test_booking_link_screen_is_behind_more_for_booking_staff_only()
{
	$flags = array(
		'base'          => '/pg/',
		'calendar_feed' => true,
		'mcp'           => true,
	);

	$keys = function ($groups) {
		return array_map(function ($item) {
			return $item['key'];
		}, $groups['more']);
	};

	$staff = ws_nav_groups(array('role' => 2, 'settings' => false), $flags + array('meeting_link' => true));

	pg_assert_same(array('mcp', 'calendar_feed', 'meeting_link', 'archived', 'audit'), $keys($staff), 'after the calendar subscription');
	pg_assert_same(array('mcp', 'calendar_feed', 'archived', 'audit'), $keys(ws_nav_groups(array('role' => 2, 'settings' => false), $flags + array('meeting_link' => false))), 'not for a user who is no booking staff');

	$entry = null;

	foreach ($staff['more'] as $item) {
		if ($item['key'] === 'meeting_link') {
			$entry = $item;
		}
	}

	pg_assert_same('My meeting link', $entry['label'] ?? '');
	pg_assert_same('/pg/workspace_meeting_link.php', $entry['url'] ?? '');
	pg_assert_same('meeting_link', ws_side_screen('/pg/workspace_meeting_link.php'), 'the list marks the screen');
}

function test_booking_link_screen_bookable_needs_a_service_the_link_offers()
{
	$services = _booking_link_screen_test_services();

	pg_assert_same(true, pg_booking_link_screen_bookable(_booking_link_screen_test_member(), $services), 'a service without a deposit: the link works');

	// book_with.php answers 404 when the link offers none of the member's
	// services, so the screen must not hand out the link as working.
	pg_assert_same(false, pg_booking_link_screen_bookable(_booking_link_screen_test_member(array('service_ids' => '[2]')), $services), 'only a service with a deposit');
	pg_assert_same(false, pg_booking_link_screen_bookable(_booking_link_screen_test_member(array('service_ids' => '[5]')), $services), 'only a service that is switched off (not in the bookable list)');
	pg_assert_same(false, pg_booking_link_screen_bookable(_booking_link_screen_test_member(array('service_ids' => '[]')), $services), 'no services');
	pg_assert_same(false, pg_booking_link_screen_bookable(_booking_link_screen_test_member(array('enabled' => 0)), $services), 'switched off');

	// The screen and the API route read it the same way.
	pg_assert_contains('pg_booking_link_screen_bookable($member, $all_services)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_meeting_link.php'));
	pg_assert_contains('pg_booking_link_screen_bookable($member, $all_services)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_meeting_link.php'));
}

function test_booking_link_screen_short_link_query_finds_a_live_named_link_only()
{
	pg_assert_same(null, pg_booking_link_short_link_query(array('', ''), true, true, 1000), 'no target, no query');

	$query = pg_booking_link_short_link_query(array('/a', '/b', '/a'), true, true, 1000);

	pg_assert_same(array('/a', '/b', '1000'), $query[1], 'each target once, then the time');
	pg_assert_contains("destination_type = 'url' AND url IN (?, ?)", $query[0]);
	// A link moved to the Recycle Bin no longer works; the API route runs
	// without the file manager's helpers, so the column is read directly.
	pg_assert_contains("recycled = '0'", $query[0]);
	// A one-time or expired link, or one opened by a token instead of a
	// name, is not the member's short address.
	pg_assert_contains("link_mode <> 'once'", $query[0]);
	pg_assert_contains("(expires_at = '0' OR expires_at > ?)", $query[0]);
	pg_assert_contains("token_hash = ''", $query[0]);

	$old = pg_booking_link_short_link_query(array('/a'), false, false, 1000);

	pg_assert_same(array('/a'), $old[1], 'before the columns exist');
	pg_assert_same(false, strpos($old[0], 'recycled') !== false);
	pg_assert_same(false, strpos($old[0], 'expires_at') !== false);

	$fn = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_screen.php');
	pg_assert_same(false, strpos($fn, "function_exists('pg_short_link_recycle_ready')") !== false, 'the bin is not skipped when the helpers are not loaded');
}

// A new room's address reaches nobody by itself: whoever booked through the
// link holds the old one in the confirmation and the calendar file.
function test_booking_link_screen_new_address_names_the_bookings_told_the_old_one()
{
	$zone = new DateTimeZone('Europe/Istanbul');
	$ahead = array('count' => 2, 'first' => gmmktime(21, 30, 0, 1, 5, 2027));
	$left = pg_booking_link_address_left('https://meet.example.com/a', 'https://meet.example.com/b', $ahead, 3, $zone);

	pg_assert_contains('already made through your link: 2.', $left['text'], 'how many');
	pg_assert_contains('date=2027-01-06', $left['url'], 'the day of the first, in the site\'s zone');
	pg_assert_contains('staff=3', $left['url']);
	pg_assert_true(pg_booking_link_address_left('', 'https://meet.example.com/b', $ahead, 3, $zone) !== null, 'the first address too: their confirmation has none');
	pg_assert_true(pg_booking_link_address_left('https://meet.example.com/a', '', $ahead, 3, $zone) !== null, 'and an address taken away');
	pg_assert_same(null, pg_booking_link_address_left('https://meet.example.com/a', 'https://meet.example.com/a', $ahead, 3, $zone), 'the same address');
	pg_assert_same(null, pg_booking_link_address_left('https://meet.example.com/a', 'https://meet.example.com/b', array('count' => 0, 'first' => 0), 3, $zone), 'nobody booked');
	pg_assert_contains('pg_booking_link_address_left(', file_get_contents(PG_FUNCTIONS_DIR . '/workspace_meeting_link.php'), 'the screen says it');
	pg_assert_contains("PATH . SOFTWARE_DIRECTORY . '/' . $" . "left['url']", file_get_contents(PG_FUNCTIONS_DIR . '/workspace_meeting_link.php'), 'from the site\'s root, or the toast drops the link');
}
