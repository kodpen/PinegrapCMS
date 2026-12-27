<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page an imported post's comments and old address, and an
 * imported product's old address, lead to (includes/import/item_page.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/item_page.php');

// One page of a form as pg_import_item_pages() describes it.
function import_item_page_test_page($id, $changes = array())
{
    return $changes + array('page_id' => $id, 'page_name' => 'p' . $id, 'designed' => true, 'open' => true, 'comments' => true, 'thread' => true, 'shows' => true);
}

function import_item_page_test_pick($pages, $for_comments = false)
{
    return pg_import_item_page_pick($pages, $for_comments)['page_id'] ?? 0;
}

function test_import_item_page_order()
{
    $page = 'import_item_page_test_page';

    pg_assert_same(0, import_item_page_test_pick(array()), 'no page');
    pg_assert_same(4, import_item_page_test_pick(array($page(9), $page(4))), 'the lowest id');
    pg_assert_same(9, import_item_page_test_pick(array($page(4, array('designed' => false)), $page(9))), 'a designed page before a classic one');
    pg_assert_same(9, import_item_page_test_pick(array($page(4, array('open' => false)), $page(9, array('designed' => false)))), 'a page open to everybody before a closed designed one');
    pg_assert_same(9, import_item_page_test_pick(array($page(4, array('shows' => false)), $page(9, array('open' => false)))), 'a page that shows the record before one that keeps it out');
    pg_assert_same(4, import_item_page_test_pick(array($page(4, array('shows' => false, 'open' => false)))), 'the only page is taken as it is');
}

function test_import_item_page_order_for_comments()
{
    $page = 'import_item_page_test_page';
    $pages = array($page(4, array('comments' => false)), $page(9, array('open' => false)));

    pg_assert_same(9, import_item_page_test_pick($pages, true), 'one that takes comments first');
    pg_assert_same(4, import_item_page_test_pick($pages), 'a redirect does not ask for comments');
    pg_assert_same(4, import_item_page_test_pick(array($page(4, array('comments' => false))), true), 'comments switched off everywhere: the page all the same');
    pg_assert_same(0, import_item_page_test_pick(array($page(4, array('thread' => false))), true), 'a page that draws the comments of another form takes none');
    pg_assert_same(4, import_item_page_test_pick(array($page(4, array('thread' => false)))), 'and still opens the record');
}

function test_import_product_page_order()
{
    $access = array(1 => 'draft', 2 => 'private', 3 => 'public', 4 => 'registration', 5 => 'archived');
    $pick = function ($folders) use ($access) {
        $pages = array();

        foreach ($folders as $id => $folder) {
            $pages[] = array('page_id' => (string) $id, 'page_folder' => (string) $folder);
        }

        return pg_import_product_page_pick($pages, function ($folder) use ($access) {
            return in_array($access[$folder], array('draft', 'archived'), true) ? '' : $access[$folder];
        });
    };

    pg_assert_same(0, $pick(array()), 'no page');
    pg_assert_same(0, $pick(array(10 => 1, 11 => 5)), 'a draft or an archived page does not count');
    pg_assert_same(12, $pick(array(10 => 1, 11 => 2, 12 => 3)), 'a page visitors open first');
    pg_assert_same(11, $pick(array(11 => 4, 12 => 3)), 'a visitor passes a registration folder: the first stays');
    pg_assert_same(11, $pick(array(10 => 1, 11 => 2)), 'else the first page on the site');
}

// The writers and the check ask this one file.
function test_import_item_page_wired()
{
    $comment = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_comment.php');
    $redirect = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php');

    $check = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

    pg_assert_true(strpos($check, 'pg_import_item_page_any()') !== false, 'the check');
    pg_assert_true(strpos($comment, 'pg_import_item_page(') !== false, 'the comments');
    pg_assert_true(strpos($redirect, 'pg_import_item_page(') !== false, 'the redirect of a record');
    pg_assert_true(strpos($redirect, 'pg_import_product_page()') !== false, 'the redirect of a product');
    pg_assert_false(strpos($comment . $redirect, 'FROM form_item_view_pages') !== false, 'no query of the classic type alone');
}
