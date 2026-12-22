<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the faults found by walking through a site in its second language:
 * the words of buttons that open something and the texts, links and formats
 * a visitor of a translated page meets.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 'Open' is the state of a thing ("Offen", "Açık"); a button that opens
// something takes a key whose translations are verbs. The collection card's
// link is stored in the page, so it takes the word the product card uses.
function test_translated_site_open_is_a_verb_on_buttons()
{
	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	pg_assert_contains("'designOpen'        => lang('Open it'),", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php'), 'the button that opens a design file\'s pages');

	$find = (string) file_get_contents($js . 'style_designer_findreplace.js');
	pg_assert_same(false, strpos($find, "_sdT('Open')"), 'find and replace: a page name\'s tooltip');

	$collection = (string) file_get_contents($js . 'style_designer_collection.js');
	pg_assert_same(false, strpos($collection, "_sdT('Open')"), 'the collection card\'s link');
	pg_assert_contains("contentType: 'link', text: _sdT('View')", $collection, 'the card\'s link says what the product card says');
}
