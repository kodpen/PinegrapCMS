<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two warnings while a visitor's page is drawn: the form item view
 * page a form list view's feed reads from its layout
 * (pg_sw_feed_layout_item_page_name(), get_page.php) and the comment form of
 * a session whose user row was not read (pg_comment_form_signed_in(),
 * get_page_content.php).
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

function test_feed_layout_item_page_name()
{
	pg_assert_same('blog-post', pg_sw_feed_layout_item_page_name('<a href="{path}blog-post?r=^^reference_code^^">x</a>'), 'link in the layout');
	pg_assert_same('news-item', pg_sw_feed_layout_item_page_name('<a href="{path}pages/news-item?r=^^reference_code^^">'), 'old pages/ prefix');
	pg_assert_same('', pg_sw_feed_layout_item_page_name('<div>^^title^^</div>'), 'no link: no form item view page');
	pg_assert_same('', pg_sw_feed_layout_item_page_name(''), 'empty layout');
	pg_assert_same('', pg_sw_feed_layout_item_page_name(null), 'no layout');
}

function test_comment_form_signed_in()
{
	$user = array('id' => '7', 'role' => '3', 'username' => 'ayse');
	pg_assert_same(true, pg_comment_form_signed_in(true, $user), 'session and its user row');
	pg_assert_same(false, pg_comment_form_signed_in(false, $user), 'no session user name');
	pg_assert_same(false, pg_comment_form_signed_in(true, null), 'session without its user row is a visitor');
	pg_assert_same(false, pg_comment_form_signed_in(true, array()), 'empty row');
	pg_assert_same(false, pg_comment_form_signed_in(true, array('id' => '')), 'row without an id');
}

// get_page.php reads the name through the helper and the row with isset(),
// so a layout without the link or a page that is gone leaves no warning.
function test_feed_item_page_lookup_guarded()
{
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_contains('$form_item_view_page_name = pg_sw_feed_layout_item_page_name($layout);', $src, 'helper used');
	pg_assert_contains("isset(\$row['page_id']) ? \$row['page_id'] : ''", $src, 'missing row is no page');
	pg_assert_same(false, strpos($src, '$form_item_view_page_name = $matches[2];') !== false, 'bare match read gone');
}

function test_comment_form_uses_signed_in_check()
{
	$src = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('$comment_form_signed_in = pg_comment_form_signed_in(isset($_SESSION[\'sessionusername\']), $user);', $src, 'flag set');
	pg_assert_same(false, strpos($src, "(isset(\$_SESSION['sessionusername']) == FALSE)\n                            || ((\$user['role'] != '')") !== false, 'old session-only test gone');
}
