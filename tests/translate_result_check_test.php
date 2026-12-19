<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_tr_result_check() in includes/translate/engines.php: an answer
 * that is the source word for word is marked for a look, unless nothing in
 * the source was there to translate - a brand name the glossary keeps as it
 * is ("keep" terms, pg_tr_keep_terms()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');

// A text that is only a kept term comes back as it is and is not suspicious.
function test_translate_result_check_kept_term_alone_is_not_suspicious()
{
	$keep = array(array('Pinegrap', false));

	pg_assert_same(array('ok' => true, 'suspicious' => false, 'error' => ''),
		pg_tr_result_check('Pinegrap', 'Pinegrap', 'text', $keep), 'a kept brand name');
	pg_assert_same(array('ok' => true, 'suspicious' => false, 'error' => ''),
		pg_tr_result_check('<b>Pinegrap</b>', '<b>Pinegrap</b>', 'inline', $keep), 'inside an inline tag');
	pg_assert_same(array('ok' => true, 'suspicious' => false, 'error' => ''),
		pg_tr_result_check('Pinegrap CMS', 'Pinegrap CMS', 'text', array(array('Pinegrap CMS', true))), 'a case-sensitive term');
}

// Words around the kept term are still there to translate: an unchanged
// answer stays suspicious, and so does any answer without the glossary.
function test_translate_result_check_unchanged_words_stay_suspicious()
{
	$keep = array(array('Pinegrap', false));

	pg_assert_true(pg_tr_result_check('Pinegrap ile yapıldı', 'Pinegrap ile yapıldı', 'text', $keep)['suspicious'], 'words beside the term');
	pg_assert_true(pg_tr_result_check('Pinegrap', 'Pinegrap', 'text')['suspicious'], 'no glossary given');
	pg_assert_false(pg_tr_result_check('Pinegrap ile yapıldı', 'Made with Pinegrap', 'text', $keep)['suspicious'], 'translated');
}

// A translation that shows nothing (spaces trim() does not know, invisible
// characters, an entity of a space) where the source shows words is refused
// as empty: it hid the text on the live page in that language.
function test_translate_result_check_blank_translation_is_empty()
{
	$blanks = array("\u{3000}", "\u{00a0}", '&nbsp;', "\u{200b}", "\u{feff}", "\u{2060}", "\u{200e}", "\u{200f}", " \u{3000}\u{200b} ", '<b>&nbsp;</b>');

	foreach ($blanks as $blank) {
		$clean = pg_tr_sanitize_incoming($blank, 'text');
		pg_assert_same('empty', pg_tr_result_check('Hello world', $clean, 'text')['error'], 'a blank text: ' . json_encode($blank));
		pg_assert_false(pg_tr_result_check('Hello world', $clean, 'text')['ok'], 'refused: ' . json_encode($blank));
	}

	pg_assert_same('empty', pg_tr_result_check('Hi <b>you</b>', "<b>\u{3000}</b>", 'inline')['error'], 'only blank inside the markup');
	pg_assert_same('empty', pg_tr_result_check('Hello {var:1}', "\u{3000}", 'text')['error'], 'blank comes before the token check');
}

// What may still be written: words with a wide space between them,
// punctuation only, an emoji, and a blank or invisible source kept blank.
function test_translate_result_check_blank_rule_keeps_visible_text()
{
	pg_assert_true(pg_tr_result_check('Hello world', "Merhaba\u{3000}dünya", 'text')['ok'], 'a blank inside words');
	pg_assert_true(pg_tr_result_check('Hello world', '…', 'text')['ok'], 'punctuation only');
	pg_assert_true(pg_tr_result_check('Hello world', '?!', 'text')['ok'], 'question and exclamation marks');
	pg_assert_true(pg_tr_result_check('Hello world', "\u{1F44B}", 'text')['ok'], 'an emoji');
	pg_assert_true(pg_tr_result_check("\u{00a0}", "\u{00a0}", 'text')['ok'], 'a blank source may stay blank');
	pg_assert_true(pg_tr_result_check("\u{200b}", "\u{3000}", 'text')['ok'], 'an invisible source with an invisible translation');
	pg_assert_same('empty', pg_tr_result_check("\u{00a0}", '   ', 'text')['error'], 'an ASCII-empty answer is still empty');
}

function test_translate_result_check_text_blank()
{
	pg_assert_true(pg_tr_text_blank("\u{3000}&nbsp;<br>\u{200f}"), 'spaces, an entity, a tag and a mark');
	foreach (array("\u{3164}", "\u{115f}", "\u{1160}", "\u{ffa0}", "\u{2800}") as $filler) {
		pg_assert_true(pg_tr_text_blank($filler), 'draws nothing: ' . json_encode($filler));
		pg_assert_same('empty', pg_tr_result_check('Hello world', $filler, 'text')['error'], 'refused: ' . json_encode($filler));
	}

	pg_assert_false(pg_tr_text_blank("\u{0301}"), 'a lone combining mark draws a mark');
	pg_assert_false(pg_tr_text_blank("\u{3164}a"), 'a filler beside a letter');
	pg_assert_false(pg_tr_text_blank('.'), 'a dot shows');
	pg_assert_false(pg_tr_text_blank("\x80\xff"), 'not UTF-8 but not blank');
	pg_assert_true(pg_tr_text_blank("  \t\n"), 'ASCII spaces');
}
