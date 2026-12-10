<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the index verdict of an item address below a page (a record or a
 * product on its own address): the address to page and segment mapping
 * (pg_tr_item_of_path()) in includes/translate/seo.php, the statements that
 * drop the kept answers (pg_tr_item_invalidate_sql()) in
 * includes/translate/store.php, and the 2026.11.0 step that creates
 * page_item_translations.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/seo.php');

// An address one segment below a known page is an item of that page; the
// segment is decoded and lower-cased, a closing slash aside.
function test_translate_item_of_path_maps_an_item()
{
	$index = array('names' => array('blog-detay' => 4, 'ürünler' => 11), 'home' => 7);

	pg_assert_same(array('page_id' => 4, 'item' => 'ilk-yazi'), pg_tr_item_of_path('https://www.example.com/blog-detay/ilk-yazi', '/', $index), 'an item');
	pg_assert_same(array('page_id' => 4, 'item' => 'ilk-yazi'), pg_tr_item_of_path('https://www.example.com/Blog-Detay/Ilk-Yazi/', '/', $index), 'letter case, closing slash');
	pg_assert_same(array('page_id' => 11, 'item' => 'çay'), pg_tr_item_of_path('https://www.example.com/%C3%BCr%C3%BCnler/%C3%87ay', '/', $index), 'percent-encoded');
	pg_assert_same(array('page_id' => 4, 'item' => 'ilk-yazi'), pg_tr_item_of_path('https://example.com/site/blog-detay/ilk-yazi', '/site/', $index), 'subfolder install');
}

// The page itself, the root, deeper addresses, an unknown page, an address
// outside the root and a segment too long to keep are no item.
function test_translate_item_of_path_rejects_the_rest()
{
	$index = array('names' => array('blog-detay' => 4), 'home' => 7);

	pg_assert_same(null, pg_tr_item_of_path('https://www.example.com/blog-detay', '/', $index), 'the page');
	pg_assert_same(null, pg_tr_item_of_path('https://www.example.com/blog-detay/', '/', $index), 'the page with a slash');
	pg_assert_same(null, pg_tr_item_of_path('https://www.example.com/', '/', $index), 'the root');
	pg_assert_same(null, pg_tr_item_of_path('https://www.example.com/blog-detay/a/b', '/', $index), 'two levels below');
	pg_assert_same(null, pg_tr_item_of_path('https://www.example.com/yok/ilk-yazi', '/', $index), 'no such page');
	pg_assert_same(null, pg_tr_item_of_path('https://example.com/blog-detay/ilk-yazi', '/site/', $index), 'outside the root');
	pg_assert_same(null, pg_tr_item_of_path('https://www.example.com/blog-detay/' . str_repeat('a', 256), '/', $index), 'longer than the column');
	pg_assert_same(array('page_id' => 4, 'item' => str_repeat('ş', 255)), pg_tr_item_of_path('https://www.example.com/blog-detay/' . str_repeat('ş', 255), '/', $index), '255 letters fit');
}

// The item answers go the way the page answers do: deleted with them, or,
// when a reviewed write keeps them, only the "index" answers stay.
function test_translate_item_invalidate_sql()
{
	pg_assert_same(array('DELETE FROM page_item_translations'), pg_tr_item_invalidate_sql(array(), true), 'everything');
	pg_assert_same(array("DELETE FROM page_item_translations WHERE language = 'en' AND page_id = '5'"), pg_tr_item_invalidate_sql(array("language = 'en'", "page_id = '5'"), true), 'one page in one language');
	pg_assert_same(array("DELETE FROM page_item_translations WHERE language = 'en' AND indexable = 0"), pg_tr_item_invalidate_sql(array("language = 'en'"), false), 'a reviewed write keeps the index answers');
	pg_assert_same(array("DELETE FROM page_item_translations WHERE indexable = 0"), pg_tr_item_invalidate_sql(array(), false), 'every language, kept');
}

// The step creates the table with install_create_table(), is called from the
// version's function, and a reinstall drops the table (get_tables()).
function test_translate_item_verdict_schema_step()
{
	$migration = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_true(strpos($migration, 'upgrade_2026_11_0_page_item_translations();') !== false, 'called from upgrade_to_2026_11_0()');
	pg_assert_true(strpos($migration, "install_create_table('page_item_translations'") !== false, 'created with the idempotent helper');
	pg_assert_true(strpos($migration, 'PRIMARY KEY (page_id, language, item)') !== false, 'one row per page, language and item');

	$install = file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_true(strpos($install, "'page_item_translations'") !== false, 'listed in get_tables()');
}
