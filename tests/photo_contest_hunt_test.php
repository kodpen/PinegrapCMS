<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A photo contest from the entry to the jury: a HEIC photo at a form's
 * image field, the files of an entry a reviewer may open, the scoring
 * screen's figures in the site's number format, and a feed item of a record
 * with no description.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_my_reviews.php');

/** What an image field answers for a file of these bytes under this name. */
function photo_contest_refusal($name, $bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_photo_');
	file_put_contents($path, $bytes);
	$refusal = pg_coll_image_refusal(array('name' => $name, 'tmp_name' => $path, 'error' => 0), 'Photo');
	unlink($path);

	return $refusal;
}

function test_photo_contest_image_field_refuses_heic_with_what_to_do()
{
	$heic = pack('N', 24) . 'ftypheic' . "\0\0\0\0" . 'mif1heic' . str_repeat("\0", 32);
	$jpeg = "\xFF\xD8\xFF\xE0" . str_repeat('x', 40);

	pg_assert_same(pg_image_heic_refusal('image.jpg'), photo_contest_refusal('image.jpg', $heic), 'a phone names it .jpg');
	pg_assert_same(pg_image_heic_refusal('IMG_1.HEIC'), photo_contest_refusal('IMG_1.HEIC', $heic), 'by its own name');
	pg_assert_same('', photo_contest_refusal('garden.JPG', $jpeg), 'a JPEG passes');
	pg_assert_contains('Photo', photo_contest_refusal('entry.pdf', $jpeg), 'another type keeps the field\'s own words');
	pg_assert_same('', pg_coll_image_refusal(array('name' => '', 'tmp_name' => '', 'error' => 4), 'Photo'), 'no file chosen');
	pg_assert_same('', pg_coll_image_refusal(null, 'Photo'), 'no upload at all');

	$check = pg_test_function_source('pg_coll_check_field');
	pg_assert_contains('h($refusal)', $check, 'the file\'s name is escaped');
}

function test_photo_contest_reviewer_opens_the_files_the_screen_shows()
{
	$fields = array(
		array('hidden' => false, 'files' => array(array('id' => 7, 'name' => 'garden.jpg'))),
		array('hidden' => true, 'files' => array(array('id' => 8, 'name' => 'consent.pdf'))),
		array('hidden' => false, 'files' => array()),
	);

	pg_assert_same('garden.jpg', pg_application_entry_file_name($fields, 7));
	pg_assert_same('', pg_application_entry_file_name($fields, 8), 'a field blind review hides');
	pg_assert_same('', pg_application_entry_file_name($fields, 9), 'a file of another entry');
	pg_assert_same('', pg_application_entry_file_name($fields, 0));
}

function test_photo_contest_reviewer_file_is_shown_only_when_harmless()
{
	pg_assert_same(array('image/jpeg', true), pg_application_review_file_type('Garden.JPG'));
	pg_assert_same(array('application/pdf', true), pg_application_review_file_type('letter.pdf'));

	foreach (array('page.html', 'drawing.svg', 'notes.xml', 'archive.zip', 'noname') as $name) {
		pg_assert_same(array('application/octet-stream', false), pg_application_review_file_type($name), $name . ' is downloaded');
	}
}

function test_photo_contest_review_pages_send_the_file_after_their_own_check()
{
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/my_reviews.php');
	pg_assert_true(strpos($panel, 'pg_application_my_review(') < strpos($panel, 'pg_application_review_file_send($mr,'), 'the signed-in user\'s own review first');

	$juror = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/application_juror.php');
	pg_assert_true(strpos($juror, "if (\$aj_state !== 'open') {\n    \$aj_words") < strpos($juror, 'pg_application_review_file_send($aj_review,'), 'a closed link sends nothing');
	pg_assert_true(strpos($juror, 'pg_application_juror_review(') < strpos($juror, 'pg_application_review_file_send($aj_review,'), 'the juror\'s own review first');

	$screen = pg_test_function_source('pg_application_review_screen_html');
	pg_assert_contains("&file=", $screen, 'the link goes to the review\'s page');
}

function test_photo_contest_scores_in_the_sites_number_format()
{
	$screen = pg_test_function_source('pg_application_review_screen_html');
	pg_assert_contains('pg_format_number($total, 2)', $screen);
	pg_assert_contains('data-decimal=', $screen, 'the script writes the same mark');
	pg_assert_contains("getAttribute('data-decimal')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/my_reviews.js'));

	$desk = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_same(0, substr_count($desk, 'h(number_format('), 'the desk\'s tables too');
}

function test_photo_contest_feed_item_without_a_description_has_none()
{
	$item = array('title' => 'Garden', 'link' => 'https://example.test/p?r=A', 'guid' => '', 'description' => '',
		'pubDate' => 'Thu, 24 Dec 2026 00:00:00 +0000', 'categories' => '', 'enclosure' => '');

	pg_assert_false(strpos(pg_sw_feed_item_xml($item, false), '<description>') !== false, 'left out');
	pg_assert_contains('<description>In the garden</description>', pg_sw_feed_item_xml(array('description' => 'In the garden') + $item, false));

	foreach (array('/get_page.php', '/includes/fn/widgets.php') as $file) {
		pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . $file), 'There is not an RSS description specified in the form.') !== false, $file . ' prints no note for the site\'s owner');
	}
}
