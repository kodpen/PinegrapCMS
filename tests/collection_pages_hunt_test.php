<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the faults found in "New collection with pages"
 * (includes/fn/collection_pages.php and the designer part 'collection'):
 * a list or detail page made for a collection that is gone, a made page
 * deleted before "Try again", a list made again after its detail page and
 * an address moved on past the 100 characters a page name may have.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');
require_once(__DIR__ . '/collection_pages_test.php');

// A list or detail page is made only for a collection whose page is there
// and outside the recycle bin: a collection deleted from the Pages window
// stays a collection row, and "Try again" bound the new page to it.
function test_collection_pages_hunt_collection_alive()
{
	pg_assert_true(pg_coll_pages_collection_alive(array('page_id' => 7, 'page_folder' => 3, 'collection' => 1), array(9)), 'a collection outside the bin');
	pg_assert_same(false, pg_coll_pages_collection_alive(array('page_id' => 7, 'page_folder' => 9, 'collection' => 1), array(9)), 'a collection in the recycle bin');
	pg_assert_same(false, pg_coll_pages_collection_alive(array('page_id' => 7, 'page_folder' => 3, 'collection' => 0), array()), 'a form that is not a collection');
	pg_assert_same(false, pg_coll_pages_collection_alive(null, array()), 'no page');
	pg_assert_same(false, pg_coll_pages_collection_alive(false, array()), 'no row');
}

// The collection's address moved on past a taken one stays a page name:
// at most 100 characters with its number.
function test_collection_pages_hunt_numbered_address()
{
	pg_assert_same('teachers-collection-2', pg_coll_pages_numbered('teachers-collection', 2));
	$long = str_repeat('a', 100);
	pg_assert_same(str_repeat('a', 98) . '-2', pg_coll_pages_numbered($long, 2), 'cut to fit 100 characters');
	pg_assert_same(str_repeat('a', 97) . '-12', pg_coll_pages_numbered($long, 12));
	pg_assert_same(str_repeat('ğ', 98) . '-2', pg_coll_pages_numbered(str_repeat('ğ', 100), 2), 'counted in characters, not bytes');
}

function test_collection_pages_hunt_part_free_address_fits()
{
	$res = collection_pages_node(array('_ncFree'),
		'var b = new Array(101).join("a");'
		. 'console.log(JSON.stringify({ n: _ncFree(b, [b]), m: _ncFree("x", ["x"]) }));');

	if ($res === null) {
		return;
	}

	pg_assert_same(str_repeat('a', 98) . '-2', $res['n'], 'a numbered address stays within 100 characters');
	pg_assert_same('x-2', $res['m']);
}

// "Try again" after a made page was deleted from the design: the page is
// made again; with the collection gone, the two pages bound to it are made
// again too. A page the editor never added as a tab is kept as made.
function test_collection_pages_hunt_part_gone()
{
	$res = collection_pages_node(array('_ncGone'),
		'var has = function (id) { return id !== 4 && id !== 3; };'
		. 'var made = { collection: { page_id: 3, tab: true }, list: { page_id: 4, tab: true }, detail: { page_id: 5, tab: true } };'
		. 'console.log(JSON.stringify({'
		. ' coll: _ncGone(made, has, true),'
		. ' list: _ncGone({ collection: { page_id: 2, tab: true }, list: made.list, detail: made.detail }, has, true),'
		. ' there: _ncGone({ list: made.list, detail: made.detail }, has, false),'
		. ' notab: _ncGone({ list: { page_id: 4 } }, has, false),'
		. ' none: _ncGone({}, has, true) }));');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('collection', 'list', 'detail'), $res['coll'], 'the collection gone: its two pages are made again');
	pg_assert_same(array('list'), $res['list'], 'the list page gone: only it');
	pg_assert_same(array('list'), $res['there'], 'one that is there');
	pg_assert_same(array(), $res['notab'], 'a page not added as a tab is not taken for gone');
	pg_assert_same(array(), $res['none']);
}

function test_collection_pages_hunt_part_wiring()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_collection.js');
	pg_assert_contains('if (S.made.detail) cfg.detail_page_id = S.made.detail.page_id;', $js, 'a list made again links the detail page made before');
	pg_assert_contains('_ncGone(S.made, S.host.has, S.choice === \'new\')', $js, '"Try again" forgets the pages deleted since');
	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("has: function (pageId) { return !!_pgPageByKey('p' + pageId); },", $core, 'the host answers whether a page is in the design');
}
