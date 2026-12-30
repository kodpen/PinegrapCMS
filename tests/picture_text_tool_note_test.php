<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Text tool's note that text layers are translated into the
 * site's other languages: the saves that keep a picture's words for the
 * translation (M.textsTranslated()), and a site of one language answered
 * without the note (pg_image_editor_text_languages()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Only a save into Files that keeps the words, as a picture a page can show.
function test_picture_text_note_says_it_only_where_words_are_kept()
{
	if (!function_exists('exec')) {
		pg_assert_true(true, 'no exec here');

		return;
	}

	$cases = array(
		'a new canvas in Files'            => array(true, array('languages' => true, 'mode' => 'new', 'kind' => 'png', 'artboard' => true)),
		'a canvas saved over its file'     => array(true, array('languages' => true, 'mode' => 'replace', 'kind' => 'png', 'artboard' => true)),
		'a canvas saved as a copy'         => array(true, array('languages' => true, 'mode' => 'copy', 'kind' => 'png', 'artboard' => true)),
		'a photo saved over its file'      => array(true, array('languages' => true, 'mode' => 'replace', 'kind' => 'png', 'artboard' => false)),
		'a photo saved as a flat copy'     => array(false, array('languages' => true, 'mode' => 'copy', 'kind' => 'png', 'artboard' => false)),
		'a site of one language'           => array(false, array('languages' => false, 'mode' => 'new', 'kind' => 'png', 'artboard' => true)),
		'a canvas posted to the Workspace' => array(false, array('languages' => true, 'mode' => 'url', 'kind' => 'png', 'artboard' => true)),
		'a picture handed to a caller'     => array(false, array('languages' => true, 'mode' => 'callback', 'kind' => 'png', 'artboard' => true)),
		'a presentation'                   => array(false, array('languages' => true, 'mode' => 'new', 'kind' => 'pptx', 'artboard' => true)),
		'an SVG file'                      => array(false, array('languages' => true, 'mode' => 'replace', 'kind' => 'png', 'artboard' => false, 'svg' => true)),
	);

	$script = 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');'
		. 'console.log(JSON.stringify(' . json_encode(array_column(array_values($cases), 1)) . '.map(M.textsTranslated).concat([M.textsTranslated()])));';
	$out = array();
	$code = 1;
	@exec('node -e ' . escapeshellarg($script) . ' 2>&1', $out, $code);

	if ($code === 127) {
		pg_assert_true(true, 'Node is not available');

		return;
	}

	$answers = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answers), 'the model answers: ' . implode("\n", $out));

	foreach (array_keys($cases) as $i => $name) {
		pg_assert_same($cases[$name][0], $answers[$i], $name);
	}

	pg_assert_same(false, $answers[count($cases)], 'nothing known');
}

// The runner has no translation tables: no language, so no promise.
function test_picture_text_note_needs_a_target_language()
{
	pg_picture_load();

	pg_assert_same(false, pg_image_editor_text_languages(), 'a site of one language');
	pg_assert_true(array_key_exists('textNoteLanguages', pg_image_editor_strings_text()), 'the note is one of the labels');
}
