<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the content translation engines' pure parts: the language codes
 * and the protection Google Cloud Translation is sent
 * (includes/translate/engine_google.php), and how a Pinegrap AI answer is
 * read (includes/translate/engine_ai.php, includes/translate/context.php).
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

// Google's "pt" is Brazilian Portuguese: the site's Portuguese (Portugal)
// asks for pt-PT, and a Brazilian source into Portuguese is no same-language
// pair Google refuses.
function test_translate_engines_google_portuguese_codes()
{
	pg_assert_same('pt-PT', pg_tr_google_code('pt'), 'Portuguese (Portugal) as the target');
	pg_assert_same('pt', pg_tr_google_code('pt-BR'), 'Portuguese (Brazil) as the target');
	pg_assert_same('pt', pg_tr_google_code('pt', 'source'), 'Portuguese as the source');
	pg_assert_same('pt', pg_tr_google_code('pt-BR', 'source'), 'Brazilian Portuguese as the source');
	pg_assert_same('zh-TW', pg_tr_google_code('zh-TW'), 'Traditional Chinese');
	pg_assert_same('de', pg_tr_google_code('de', 'source'), 'any other code as it is');
}

// A token or a kept term inside a tag's attribute is left alone: a span put
// there would end the attribute at its first quote and break the tag.
function test_translate_engines_google_protect_skips_tags()
{
	$keep = array(array('Pinegrap', false));

	pg_assert_same('<a href="https://pinegrap.com/">Visit <span class="notranslate">Pinegrap</span></a>',
		pg_tr_google_protect('<a href="https://pinegrap.com/">Visit Pinegrap</a>', $keep), 'a kept term in an address');
	pg_assert_same('<a href="/cart?n={var:1}">Cart <span class="notranslate">^^cart_count^^</span></a>',
		pg_tr_google_protect('<a href="/cart?n={var:1}">Cart ^^cart_count^^</a>'), 'a token in an address');
	pg_assert_same('Hello <span class="notranslate">{var:1}</span>', pg_tr_google_protect('Hello {var:1}'), 'a plain text');
}

// What the protection wraps comes back as it was.
function test_translate_engines_google_unprotect_round_trip()
{
	$text = '<b>Merhaba</b> ^^first_name^^, <a href="https://pinegrap.com/">Pinegrap</a>';
	$keep = array(array('Pinegrap', false));

	pg_assert_same($text, pg_tr_google_unprotect(pg_tr_google_protect($text, $keep)), 'protect then unprotect');
}
