<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source-reading test for the command palette's style results: the server
 * sends the edit screen of the style's type, or the style list when the type
 * is missing (ws_panel_record_kinds(), pinned by
 * tests/panel_own_record_kinds_test.php), and the search box
 * (assets/js/pg_panel_search.js) opens it. It once linked page_designer.php?style_id=, a screen
 * that read no such parameter and is now gone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_panel_palette_style_link_opens_the_edit_screen()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_panel_search.js');
	pg_assert_false(strpos($js, 'page_designer.php?style_id=') !== false, 'no page_designer.php?style_id= link');
}
