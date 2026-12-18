<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The id a page reads from ?preview_auto_dialog (get_page_content.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/auto_dialogs.php');

function test_the_preview_id_is_a_positive_whole_number_or_none()
{
	pg_assert_same(7, pg_auto_dialog_preview_id('7'), 'an id as typed');
	pg_assert_same(7, pg_auto_dialog_preview_id(' 7 '), 'spaces around it');
	pg_assert_same(0, pg_auto_dialog_preview_id(null), 'none sent');
	pg_assert_same(0, pg_auto_dialog_preview_id(''), 'blank');
	pg_assert_same(0, pg_auto_dialog_preview_id('0'), 'zero');
	pg_assert_same(0, pg_auto_dialog_preview_id('-3'), 'a sign');
	pg_assert_same(0, pg_auto_dialog_preview_id('7abc'), 'letters after it');
	pg_assert_same(0, pg_auto_dialog_preview_id('99999999999'), 'past the column');
	// ?preview_auto_dialog[]=7 arrives as a list: escape() threw a
	// TypeError on it under PHP 8 and the page failed.
	pg_assert_same(0, pg_auto_dialog_preview_id(array('7')), 'a list');
}

function test_the_page_reads_the_preview_id_through_the_helper()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_true(strpos($source, "pg_auto_dialog_preview_id(\$_GET['preview_auto_dialog'] ?? null)") !== false, 'the page asks the helper');
	pg_assert_true(strpos($source, "e(\$_GET['preview_auto_dialog'])") === false, 'and no longer escapes the raw value');
}
