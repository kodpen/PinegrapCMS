<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_ckeditor_output_config() (includes/fn/editor.php): the rich
 * text editor writes letters as they were typed (Ç, ö, ü, an apostrophe),
 * not as named HTML entities, so a stored description is found by a search
 * for the word as a person types it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// CKEditor's default (config.entities) writes ç as &ccedil;, ö as &ouml;
// and ' as &#39; but leaves ş, ğ and ı as they are: "Çiçek" was stored as
// "&Ccedil;i&ccedil;ek" and a catalog search for "çiçek" missed it.
function test_ckeditor_output_config_entities_off()
{
	pg_assert_true(strpos(pg_ckeditor_output_config(), 'entities: false,') !== false, 'named entities are off');
}

// The editor's config object carries the setting, so the panel's fields and
// a region's inline editor on a site page (both read software_ckeditor_config)
// write the same.
function test_ckeditor_output_config_in_editor_code()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');
	pg_assert_true(strpos($code, "' . pg_ckeditor_output_config() . '") !== false, 'get_wysiwyg_editor_code() prints it');
}
