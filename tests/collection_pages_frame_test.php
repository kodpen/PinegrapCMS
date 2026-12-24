<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The design's header and footer round the pages of "New collection with
 * pages" (includes/fn/collection_pages.php): what the list page and the
 * detail page hold in a design with a frame and in one without.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');

// A design whose pages share nothing: the page stays as it was made.
function test_collection_pages_frame_without_one()
{
	$none = pg_design_frame_of(array(), 3, array());

	foreach (array('list', 'detail') as $what) {
		$tree = pg_coll_pages_page_tree($what, 41, 'widget', 'Teachers');
		pg_assert_same($tree, pg_design_frame_around($none, $tree), $what . ': the page as it was made');
	}
}
