<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's own booking texts in the site translation: the words
 * after a booking and for a time just taken are listed with the bookable
 * services, drawn in the visitor's language, and sent to the engine by the
 * save that changed them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');

// The widget and the pages beside it get the texts from two functions, in
// JSON answers and an attribute the pass over the page does not read: each
// asks for the translation itself.
function test_booking_texts_are_drawn_translated()
{
	$code = '<?php define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function lang($text) { return "lang:" . $text; }'
		. 'function pg_booking_texts() { return $GLOBALS["texts"]; }'
		. 'function pg_tr_data_text($text) { return "fr:" . $text; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/widgets_booking.php";'
		. '$texts = array("done" => "See you soon.", "taken" => "Too late.");'
		. '$out = array(pg_booking_widget_done_text("confirmed", $texts), pg_booking_widget_done_text("requested", $texts), pg_booking_widget_taken_text(), pg_booking_widget_words()["taken"]);'
		. '$texts = array();'
		. '$out[] = pg_booking_widget_done_text("requested", $texts); $out[] = pg_booking_widget_taken_text();'
		. 'echo json_encode($out);';
	$file = tempnam(sys_get_temp_dir(), 'pgbt');
	file_put_contents($file, $code);
	$answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	pg_assert_same(array('fr:See you soon.', 'fr:See you soon.', 'fr:Too late.', 'fr:Too late.',
		'lang:Thank you. We have your request and will confirm it by e-mail.',
		'lang:This time was just taken. Please pick another one.'), $answer, 'the software\'s own words are lang()\'s');
}

// Both texts are uses of a service, after its name and description, under
// the hash the drawing looks for.
function test_booking_texts_segments()
{
	pg_tr_load();

	$segments = pg_tr_booking_text_segments('{"title":"Book","done":"See you soon & take care.","taken":"Too  late, 5 < 6."}', 2);

	pg_assert_same(array('done', 'taken'), array_column($segments, 'field'));
	pg_assert_same(array('See you soon & take care.', 'Too late, 5 < 6.'), array_column($segments, 'text'), 'plain text, not read as markup');
	pg_assert_same(array(2, 3), array_column($segments, 'position'));
	pg_assert_same(array('field', 'field'), array_column($segments, 'node_id'));

	foreach ($segments as $segment) {
		pg_assert_same('text', $segment['format']);
		pg_assert_same(pg_tr_hash(pg_tr_normalize($segment['text'], 'text'), 'text'), $segment['hash']);
	}

	pg_assert_same(array('taken'), array_column(pg_tr_booking_text_segments('{"done":" ","taken":"Too late."}', 1), 'field'), 'an empty box is the software\'s wording');

	foreach (array('', 'no json', '[]', '{"done":["a"]}', '{"done":"2026"}') as $stored) {
		pg_assert_same(array(), pg_tr_booking_text_segments($stored, 0), $stored);
	}
}

// Only the bookable services carry them, read from the table: the save that
// changed them has read the old ones already (pg_config_text() keeps them).
function test_booking_texts_belong_to_the_services()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$start = (int) strpos($content, 'function pg_tr_extract_named_rows(');
	$body = substr($content, $start, (int) strpos($content, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("(\$owner_type === 'booking_service') && pg_schema_has('config_text')", $body);
	pg_assert_contains("FROM config_text WHERE name = 'booking_texts'", $body);
	pg_assert_contains('pg_tr_booking_text_segments($booking_texts, count($segments))', $body);
	pg_assert_true(strpos($body, "= pg_config_text('") === false);
}

// A save opens a job only when one of the two a visitor reads changed.
function test_booking_texts_changed()
{
	$before = array('title' => 'Book', 'done' => 'See you soon.');

	pg_assert_false(pg_booking_widget_texts_changed($before, $before));
	pg_assert_false(pg_booking_widget_texts_changed($before, array('title' => 'Reserve', 'done' => 'See you soon.')), 'not drawn by the widget');
	pg_assert_true(pg_booking_widget_texts_changed($before, array('done' => 'Good bye.')));
	pg_assert_true(pg_booking_widget_texts_changed($before, $before + array('taken' => 'Too late.')));
	pg_assert_true(pg_booking_widget_texts_changed($before, array('title' => 'Book')), 'an emptied one leaves the list');

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');
	$written = (int) strpos($save, "pg_config_text_save('booking_texts'");
	$job = (int) strpos($save, "pg_tr_auto_update(\$booking_auto, 'group:services', (int) \$user['id'])");

	pg_assert_true(($written > 0) && ($job > $written), 'read again once they are written');
}
