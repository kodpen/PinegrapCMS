<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the blog form lookup (includes/fn/blog_form.php): the page a
 * design template's installation records, the choice between that page and
 * the form named BLOG, the dashboard's "Write a post" shortcut and the Add
 * Submitted Form heading.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');

// A design template's page key blog_new is the page recorded; a template
// without it records nothing.
function test_blog_form_template_page_id()
{
	pg_assert_same(42, pg_blog_form_template_page_id(array('home' => 7, 'blog_new' => '42')));
	pg_assert_same(0, pg_blog_form_template_page_id(array('home' => 7, 'blog' => 9)));
	pg_assert_same(0, pg_blog_form_template_page_id(null));
	pg_assert_same(0, pg_blog_form_template_page_id(array('blog_new' => -3)));
}

// The recorded template form first, then the form named BLOG, then none.
function test_blog_form_choose_order()
{
	$recorded = array('page_id' => '12', 'folder_id' => '3');
	$named = array('page_id' => '5', 'folder_id' => '1');

	pg_assert_same(array('page_id' => 12, 'folder_id' => 3), pg_blog_form_choose($recorded, $named));
	pg_assert_same(array('page_id' => 5, 'folder_id' => 1), pg_blog_form_choose(null, $named));
	pg_assert_same(array('page_id' => 0, 'folder_id' => 0), pg_blog_form_choose(null, null));
	pg_assert_same(array('page_id' => 5, 'folder_id' => 1), pg_blog_form_choose(array('page_id' => 0), $named));
}

// "Write a post" opens the Add Submitted Form screen behind the blog form's
// own gate, never Add Page; with no connection there is no blog form, so the
// gate is shut for every role.
function test_blog_form_write_post_shortcut()
{
	$shortcut = pg_dashboard_v2_shortcuts()['write_post'];

	pg_assert_same('blog_form', $shortcut['gate']);
	pg_assert_same('add_submitted_form.php?page_id=0', $shortcut['url']);
	pg_assert_true(in_array('blog_form', pg_dashboard_v2_figure_gates(), true), 'a known gate');
	pg_assert_same(false, pg_dashboard_v2_figure_gate('blog_form', array('id' => 1, 'role' => 0, 'manage_forms' => true)));
	pg_assert_same(0, pg_blog_form_page_id());
}

// The heading names the form and "New".
function test_add_submitted_form_heading()
{
	pg_assert_same('Blog: New', pg_add_submitted_form_heading('Blog'));
}

// A template's blog form page carries the mark the form save records it by,
// so a design published from the editor's Choose a Template records it too;
// other pages and a page without a form are left as they are.
function test_blog_form_template_form_settings_marks_blog_new()
{
	$marked = pg_blog_form_template_form_settings('blog_new', array('form_name' => 'Blog'));
	pg_assert_same(array('form_name' => 'Blog', 'blog_form' => 1), $marked);
	pg_assert_true(pg_blog_form_settings_marked($marked));
	pg_assert_same(array('form_name' => 'Shop'), pg_blog_form_template_form_settings('shop_new', array('form_name' => 'Shop')));
	pg_assert_same(null, pg_blog_form_template_form_settings('blog_new', null));
	pg_assert_true(!pg_blog_form_settings_marked(array('form_name' => 'Blog')));
	pg_assert_true(!pg_blog_form_settings_marked(array('blog_form' => 0)));
	pg_assert_true(!pg_blog_form_settings_marked('blog'));
}
