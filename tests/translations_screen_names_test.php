<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Markup pins for the Site Settings Languages card and the Translations
 * screen: the Remove help matches what the save does, the hints are
 * readable without a mouse, and the translation boxes, the review toggle
 * and the suspicious mark carry their own names.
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

function translations_screen_names_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

// The save purges a removed language's translations; no visible text may
// say they are kept.
function test_translations_screen_names_remove_help_is_true()
{
	$source = translations_screen_names_source('includes/settings/languages.php');

	pg_assert_false(strpos($source, 'the translations already made are kept') !== false, 'stale "kept" sentence gone');
	pg_assert_contains('Removing a language deletes its translations', $source, 'the drawer says what removing deletes');
	pg_assert_true((bool) preg_match('/id="tr_remove_[^"]*"[^>]*data-pg-confirm-ticked=/', $source), 'the ticked Remove box asks before the save');
	// The drawer's switches, Translate on save among them, point at their help.
	pg_assert_contains('aria-describedby="\' . $id . \'_help"', $source, 'a switch points at its help');
	pg_assert_contains('<span class="pg-set-fold-line" id="\' . $id . \'_help">', $source, 'the help has the id');
	pg_assert_contains("'auto_update', 'tr_auto_'", $source, 'Translate on save is such a switch');
	// The hints were hover-only titles on the wrapping div.
	pg_assert_false((bool) preg_match('/<div class="form-field[^"]*"\s+title=/', $source), 'no title on a form-field div');
}

function test_translations_screen_names_review_toggle_follows_state()
{
	$source = translations_screen_names_source('translations.php');

	pg_assert_true((bool) preg_match('/<button[^\n]*pg-tr-review[^\n]*/', $source, $match), 'review button found');
	pg_assert_contains('no-popover', $match[0], 'no popover copies a stale title into aria-label');
	pg_assert_contains('aria-label="', $match[0], 'own aria-label');
	pg_assert_contains('aria-label="\' . h($review_label) . \'"', $match[0], 'named by the state label');
	pg_assert_contains('$review_label = ($state === \'reviewed\') ? lang(\'Mark as not reviewed\') : lang(\'Mark as reviewed\');', $source, 'reviewed rows offer the reverse');

	$script = translations_screen_names_source('assets/js/translations.js');
	pg_assert_contains("review.setAttribute('aria-label'", $script, 'rowState renames the button');
}

function test_translations_screen_names_boxes_and_marks()
{
	$source = translations_screen_names_source('translations.php');

	pg_assert_true((bool) preg_match('/<textarea class="pg-input pg-tr-target"[^>]*>/', $source, $match), 'translation box found');
	pg_assert_contains("aria-label=\"' . h(lang('Translation')) . '\"", $match[0], 'translation box named');

	// One markup for the shown pill and the hidden copy a save reveals: a
	// rose pill on a line of its own, named by its word.
	pg_assert_same(1, preg_match_all('/class="pg-pill pg-tone-rose pg-tr-suspicious/', $source), 'one suspicious pill markup');
	pg_assert_true((bool) preg_match('/pg-tr-suspicious[^\n]*>\' \. lang\(\'Suspicious\'\) \. \'<\/span>/', $source), 'the pill carries its word');
}
