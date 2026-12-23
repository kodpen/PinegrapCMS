<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a language added to a site that has been open for a while: what
 * keeps its pages out of the search engines, what a language switched off or
 * a changed source language leaves behind, what the new language's screens
 * say about the records that were there before.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/render.php');

// The software's own words in a widget ("Search products" on a search box
// the layout left unnamed, the payment table's rows) are told from the
// site's texts, so they do not keep the shop out of the search engines.
function test_language_added_later_software_wording()
{
	$index = pg_tr_software_wording_index(array('Search products', 'Up to {var:1} installments by card', '{var:1} {var:2}', '{var:1}%'));

	pg_assert_true(pg_tr_software_wording('Search products', $index), 'a plain wording');
	pg_assert_true(pg_tr_software_wording('Up to 6 installments by card', $index), 'a wording with a value');
	pg_assert_false(pg_tr_software_wording('Our story', $index), 'a text of the site');
	pg_assert_false(pg_tr_software_wording('Up to installments', $index), 'half a wording');
	pg_assert_false(pg_tr_software_wording('20%', $index), 'a wording of values alone fits nothing');
	pg_assert_false(pg_tr_software_wording('', $index), 'no text');
}

// A missing text that is the software's is taken back out of the count and
// leaves the node without the source language's lang mark.
function test_language_added_later_software_wording_is_not_counted()
{
	pg_tr_render_counter('reset');
	pg_tr_render_counter('total');
	pg_tr_render_counter('total');
	pg_tr_render_counter('total', -1);
	$counts = pg_tr_render_counter('get');
	pg_tr_render_counter('reset');

	pg_assert_same(1, $counts['total'], 'one step back');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/render.php');
	pg_assert_true(strpos($source, 'if (pg_tr_render_software_text($normalized, $format)) {') !== false, 'asked when no translation is found');
}
