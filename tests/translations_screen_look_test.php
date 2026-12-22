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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/screen.php');

function translations_look_test_screen()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/translations.php');
}

function translations_look_test_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/translations.js');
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

// The head and the automation line stay one line each down to 1024 px:
// the toolbar's spacer (220 px, 160 at least, made for a search box) pushed
// "Scan for new texts" to a second line, and with "By hand" or an engine not
// ready the line's sentence pushed "Change" under it at the left. The
// sentence now takes the room left and wraps in it. On a phone the line
// keeps the engine and "Change" (and the reason an engine is not ready).
function test_translations_head_and_automation_keep_one_line()
{
	$screen = translations_look_test_screen();

	pg_assert_contains('.pg-tr-head > .pg-toolbar-grow, .pg-tr-automation > .pg-toolbar-grow { flex: 1 1 0; min-width: 0; }', $screen, 'the spacers take only the room left');
	pg_assert_contains('.pg-tr-automation > .pg-tr-automation-reason, .pg-tr-automation > .pg-tr-automation-note { flex: 1 1 14rem; min-width: 0; }', $screen, 'the sentence wraps in its room');
	pg_assert_contains('<span class="pg-text-2 small pg-tr-automation-note">\' . $engine_notes[\'manual\']', $screen, 'the by-hand sentence is marked');
	pg_assert_contains('.pg-tr-automation > .pg-tr-automation-more, .pg-tr-automation > .pg-tr-automation-note { display: none; }', $screen, 'a phone keeps the engine and Change');
	pg_assert_contains('.pg-tr-automation > .pg-button:last-child { margin-inline-start: auto; }', $screen, 'Change at the end of the phone\'s line, where the toolbar spacer is hidden');
	pg_assert_contains("\$automation_value(lang('Fallback'), (((\$fallback_key !== '') && isset(\$engines[\$fallback_key])) ? \$engines[\$fallback_key]['label'] : lang('None')), 'pg-tone-gray', true)", $screen, 'the fallback is one of the values a phone leaves out');
}

// The tables of "Activity" and "Glossary" start at the card's top edge: the
// panel's .table keeps 3rem above a table on the page and takes it back only
// inside a .card, so in the look's .pg-card an empty band stood above the
// header row.
function test_translations_tables_start_at_the_card_edge()
{
	$screen = translations_look_test_screen();

	pg_assert_contains('<table class="table table-hover align-middle mt-0 mb-0 pg-tr-jobs">', $screen, 'Activity');
	pg_assert_contains('<table class="table align-middle mt-0 mb-0 pg-tr-terms">', $screen, 'Glossary');
}

// A glossary save the server refused (an empty translation, a term already
// there) comes back with what was typed and opens the dialog again. The
// script ran before Bootstrap 6 (a deferred module) was there, so the call
// opened nothing: the notice showed and the typed term was lost from view.
// The dialog now opens once Bootstrap is ready.
function test_translations_refused_glossary_save_reopens_its_dialog()
{
	$js = translations_look_test_js();

	pg_assert_true(strpos($js, "if (reopening) {\n            pgUI.dialog.show(glossaryModal);\n        }") === false, 'not opened before Bootstrap is ready');
	pg_assert_contains("if (reopening) {\n            pgUI.ready(function () {\n                pgUI.dialog.show(glossaryModal);\n            });\n        }", $js, 'opened once it is');
}

// A save moves the count of the page or group chosen in the rail as it moves
// "All texts": the chosen row kept its old "0/9" beside a list that showed
// the text translated. A page counts its own texts only (its body, title and
// description), so only a row of those moves it; every row of a group does.
// The phone's scope button repeats the chosen row's count and moves with it.
function test_translations_save_moves_the_chosen_scope_count()
{
	$screen = translations_look_test_screen();
	$js = translations_look_test_js();

	pg_assert_contains('<span class="pg-tr-scope-done">', $screen, 'the chosen row marks its translated count');
	pg_assert_contains("owner_type IN ('page', 'page_seo')", $screen, 'a page reads which of its rows are its own texts');
	pg_assert_contains('data-scope-own="1"', $screen, 'and marks them');
	pg_assert_contains("row.getAttribute('data-scope-own') === '1'", $js, 'a save of such a row');
	pg_assert_contains("bumpAll('.pg-tr-scope-done'", $js, 'moves the chosen row and the scope button');
	pg_assert_contains("bumpAll('.pg-tr-all-done'", $js, '"All texts" in the rail and on the phone\'s button alike');
}

// The box of a right-to-left language is dir="rtl" so its translation is
// typed right to left, but its placeholder is in the panel's language: it
// read ".Henüz çevrilmedi: … gösterilir", the full stop moved to its front.
// An empty box takes the panel's direction until something is typed.
function test_translations_rtl_box_placeholder_reads_in_the_panel_direction()
{
	pg_assert_contains('.pg-tr-target[dir="rtl"]:placeholder-shown { direction: inherit; }', translations_look_test_screen(), 'the placeholder in the panel direction');
}

// The language menu lists each name in its own language: a right-to-left
// name (dir="rtl") aligned to its own start, the right, and stood apart from
// the other names beside its code. It now starts where the menu does.
function test_translations_language_menu_names_line_up()
{
	pg_assert_contains('.pg-tr-language-menu .menu-item > [dir="rtl"] { direction: inherit; unicode-bidi: isolate; }', translations_look_test_screen(), 'aligned as the menu');
}
