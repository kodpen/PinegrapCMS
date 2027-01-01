<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/json_whole_letters.php: a JSON body with half an
 * emoji in it is read without the half letter, where the whole body was
 * refused before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/json_whole_letters.php');

function test_json_whole_letters_drops_only_the_half_letter()
{
	foreach (array(
		'{"a":"Masa \ud83c","b":1}'            => array('a' => 'Masa ', 'b' => 1),
		'{"a":"\udf77 Masa"}'                  => array('a' => ' Masa'),
		'{"a":"\ud83c\ud83c\udf77"}'           => array('a' => "\u{1F377}"),
		'{"a":"C:\\\\ud83c","b":"\ud83c\n"}'   => array('a' => 'C:\\ud83c', 'b' => "\n"),
		'{"a":"\u015f\ud83c\udf77"}'           => array('a' => "ş\u{1F377}"),
	) as $json => $expected) {
		pg_assert_same($expected, json_decode(pg_json_whole_letters($json), true), $json);
	}
}

// The panel, the booking form and the image editor read such a body.
function test_json_whole_letters_bodies_are_read()
{
	foreach (array('api.php', 'booking_slots.php', 'image_editor_api.php', 'includes/workspace/assistant_talk_canvas.php') as $file) {
		pg_assert_same(1, preg_match('/=== null\) && \(json_last_error\(\) === JSON_ERROR_UTF16\)\) \{\s+require_once\(PG_FUNCTIONS_DIR \. \'\/includes\/fn\/json_whole_letters\.php\'\);/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}
}
