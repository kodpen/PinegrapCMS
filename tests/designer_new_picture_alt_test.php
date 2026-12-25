<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the alternative text of a picture newly placed in the Page Design
 * Studio (assets/js/style_designer.src.js): it starts with none, so the
 * editor's audit names it, and never with a word made up in the editor's
 * language ("Image", "Gallery image 3").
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

function _new_picture_alt_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

function test_new_picture_alt_palette_image_starts_with_none()
{
	pg_assert_same(1, preg_match("/\n        image: \\{\n.*?\n            defaultProps: \\{([^}]*)\\}/s", _new_picture_alt_source(), $match), 'the Image element is found');
	pg_assert_contains("src: ''", $match[1]);
	pg_assert_same(0, preg_match('/\balt\s*:/', $match[1]), 'no alt at all: an empty one would say the picture is decorative');
}

function test_new_picture_alt_builders_make_up_no_word()
{
	$source = _new_picture_alt_source();

	foreach (array('Image', 'Hero image', 'Gallery image {var}', 'Masonry image {var}', 'Figure image', 'Featured', 'Newsletter') as $word) {
		pg_assert_same(0, preg_match("/\\balt: (?:_sdT\\()?'" . preg_quote($word, '/') . "'/", $source), 'no picture starts with "' . $word . '"');
	}
}

function test_new_picture_alt_card_image_is_undecided()
{
	pg_assert_same(1, preg_match('/var imgNode = createNode\(\'content\', \{([^}]*)customName: _sdT\(\'Card Image\'\)/', _new_picture_alt_source(), $match), 'the card\'s "Image position" is found');
	pg_assert_same(0, preg_match('/\balt\s*:/', $match[1]), 'the picture added to a card is named by the audit too');
}
