<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what a member whose membership has ended is told: after the
 * activation on a designed page, on My Account and by an album for members.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_membership_one_year_album_names_the_end()
{
	$message = pg_membership_album_refusal_message('expired', '2026-12-11');
	$date = prepare_form_data_for_output('2026-12-11', 'date', false);

	pg_assert_true(strpos($message, $date) !== false, 'an ended membership is refused with its date');
	pg_assert_same('', pg_membership_album_refusal_message('', '2026-12-11'), 'no refusal, no message');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');
	pg_assert_same(2, substr_count($source, 'output_error(pg_membership_album_refusal_message($membership_refusal, $membership_end), 403)'), 'both layouts refuse with it, as a refusal');
}
