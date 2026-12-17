<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the QR code callers: a printed queue poster carries the site's
 * configured host, a volunteer poster whose address is too long for a QR
 * code writes the address out instead of an empty image, and the short link
 * screen says why it shows no QR code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_qr_codes_hunt_queue_poster_uses_the_configured_host()
{
	$source = pg_test_function_source('pg_waiting_place_url');

	pg_assert_contains('URL_SCHEME . HOSTNAME_SETTING . PATH', $source, 'the printed address is on the configured host');
	pg_assert_false(strpos($source, 'HOSTNAME .') !== false, 'never the Host header');
}

function test_qr_codes_hunt_volunteer_poster_draws_the_code()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_hours_view.php');

	$html = pg_volunteer_poster_qr_html('https://example.com/volunteer_check_in.php?pr=5&pl=Kitchen&c=abc');

	pg_assert_contains('<img src="data:image/svg+xml;base64,', $html);
	pg_assert_false(strpos($html, 'src=""') !== false, 'never an empty image');
}

function test_qr_codes_hunt_volunteer_poster_writes_a_long_address_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_hours_view.php');

	// A place of 100 four-byte letters percent-encodes to 1,200 bytes: past
	// what pg_qr_svg() takes.
	$url = 'https://example.com/volunteer_check_in.php?pr=5&pl=' . rawurlencode(str_repeat("\xF0\x9F\x8D\xB3", 100)) . '&c=d557b3802aaea2e7b2c5';
	pg_assert_true(strlen($url) > pg_qr_max_length(), 'the address is over the limit');

	$html = pg_volunteer_poster_qr_html($url);

	pg_assert_false(strpos($html, '<img') !== false, 'no image');
	pg_assert_contains(h($url), $html, 'the address written out');
}

function test_qr_codes_hunt_short_link_screen_explains_a_missing_code()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_short_link.php');

	pg_assert_contains("if (!\$short_link_is_pattern && (\$short_link_qr === '')) {", $page);
	pg_assert_contains("lang('This address is too long for a QR code. Use a shorter name to get one.')", $page);
}
