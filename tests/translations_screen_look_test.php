<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Translations screen (translations.php, assets/js/translations.js) as
 * its redraw draws it: what a row's source shows, the head and the
 * automation line at narrow widths, the counts that follow a save, the
 * tables of "Activity" and "Glossary", the glossary dialog after a refused
 * save. Checked by its source where the path needs a browser.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');

function translations_look_test_screen()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/translations.php');
}

function translations_look_test_js()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/translations.js');
}

// A heading or a paragraph of a design is stored as inline markup, tags or
// not. Only a text that holds a tag or an entity is shown as code with the
// "HTML" mark; the rest reads as plain text, as the sheet draws it.
function test_translations_row_shows_markup_only_with_tags()
{
	pg_assert_same(false, pg_tr_screen_shows_markup('inline', 'Ücretsiz kargo'), 'a plain heading');
	pg_assert_same(true, pg_tr_screen_shows_markup('inline', '<strong>%20 indirim</strong> yalnızca bu hafta'), 'a text with a tag');
	pg_assert_same(true, pg_tr_screen_shows_markup('inline', 'Balık &amp; patates'), 'a text with an entity');
	pg_assert_same(true, pg_tr_screen_shows_markup('inline', 'Satır<br>sonu'), 'a line break');
	pg_assert_same(false, pg_tr_screen_shows_markup('inline', '3 < 5 ve 7 > 2'), 'a lone angle bracket is no tag');
	pg_assert_same(false, pg_tr_screen_shows_markup('text', '<strong>x</strong>'), 'a plain-text string never');

	$screen = translations_look_test_screen();
	pg_assert_contains('$row_markup = pg_tr_screen_shows_markup(', $screen, 'the row asks once');
	pg_assert_true(strpos($screen, "((\$row['format'] === 'inline') ? ' pg-tr-inline' : '')") === false, 'the code look no longer follows the format alone');
	pg_assert_true(strpos($screen, "((\$row['format'] === 'inline') ? '<span class=\"pg-pill pg-tone-gray\">HTML</span>' : '')") === false, 'nor the HTML mark');
}
