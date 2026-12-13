<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's accordion menu (software.init_menu() in frontend.src.js and the
 * hand-patched frontend.min.js): in edit mode an item's pencil sits beside
 * its link inside the <li>, and the accordion's click must leave it alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_the_accordion_click_leaves_the_edit_pencil_out()
{
	// The pencil is a.software_pinegrap_inline_edit_button; taken by the
	// accordion's selector, its click only opened the sub-items.
	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script);

		pg_assert_same(0, substr_count($source, "li:has(ul) > a'") + substr_count($source, 'li:has(ul) > a"'), $script . ': no accordion selector takes every link of an item');
		pg_assert_same(1, substr_count($source, 'li:has(ul) > a:not(.software_pinegrap_inline_edit_button)'), $script . ': the accordion selector leaves the pencil out');
	}
}
