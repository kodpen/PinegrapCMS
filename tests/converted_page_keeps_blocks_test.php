<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a classic page keeps once its page type is a widget: the
 * account profile's sign-in and devices part, and the page's comments in the
 * place the classic region printed them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_comments.php');

function test_cpkb_profile_seed_carries_the_security_part()
{
	pg_assert_same(array('security_section' => true), pg_layout_widget_seed('my account profile', array()));
	pg_assert_same(array(), pg_layout_widget_seed('my account', array()), 'no other account page prints it');
}

function test_cpkb_profile_security_part_only_where_asked()
{
	$me = array('id' => 7, 'sample' => false);
	pg_assert_same(true, pg_sw_profile_security_shown(array('security_section' => true), $me, 7));
	pg_assert_same(false, pg_sw_profile_security_shown(array(), $me, 7), 'a page built in the designer is unchanged');
	pg_assert_same(false, pg_sw_profile_security_shown(array('security_section' => false), $me, 7));
	pg_assert_same(false, pg_sw_profile_security_shown(array('security_section' => true), array('id' => 0, 'sample' => true), 7), 'a Preview never lists the devices of the designer who looks');
	pg_assert_same(false, pg_sw_profile_security_shown(array('security_section' => true), array('id' => 0, 'sample' => false), 0));
}

function test_cpkb_profile_layout_that_prints_the_part_after_its_form()
{
	$code = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/my_account_profile.php');
	pg_assert_same(true, strpos($code, '$account_security') !== false, 'the generated layout prints it');
	// Its guard against a direct request is no part of the page.
	$r = pg_layout_convert('my account profile', substr($code, strpos($code, '?>') + 2));
	pg_assert_same(array(true, array()), array($r['ok'], $r['dropped']), 'at the end it is the widget\'s own, nothing is lost');
	pg_assert_same("</form>\n", pg_layout_profile_security_cut("</form>\n<?=\$account_security?>\n"));
	$first = '<?=$account_security?><form></form>';
	pg_assert_same($first, pg_layout_profile_security_cut($first), 'in another place it stays, so the page is not converted');
}

function test_cpkb_comments_follow_the_widget()
{
	$own = array('_id' => 'n7', 'type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => ''), 'children' => array());
	$text = array('type' => 'content', 'props' => array('contentType' => 'text'), 'children' => array());
	$ref = array('type' => 'shared_ref', 'props' => array('sharedId' => 12), 'children' => array());
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'container', 'props' => array(), 'children' => array($own, $text))));
	$count = 0;
	$done = false;
	$kids = pg_ltd_type_splice(pg_ltd_type_comments($tree, $done), $ref, $count);
	$kids = $kids['children'][0]['children'];
	pg_assert_same(1, $count);
	pg_assert_same(array('shared_ref', 'region', 'content'), array_column($kids, 'type'), 'right after the widget, before what followed the region');
	pg_assert_same('comments_block', $kids[1]['props']['regionType']);
	$done = false;
	$named = array('type' => 'root', 'children' => array(array('type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => 'blog-widget'))));
	pg_assert_same($named, pg_ltd_type_comments($named, $done), 'not after another page\'s region');
	pg_assert_same(false, $done);
}

function test_cpkb_comments_block_only_where_nothing_shows_them()
{
	pg_assert_same(true, pg_ltd_type_needs_comments(true, array('widgets' => 0, 'blocks' => 0)));
	pg_assert_same(false, pg_ltd_type_needs_comments(false, array('widgets' => 0, 'blocks' => 0)), 'comments are off');
	pg_assert_same(false, pg_ltd_type_needs_comments(true, array('widgets' => 1, 'blocks' => 0)), 'the theme placed them elsewhere');
	pg_assert_same(false, pg_ltd_type_needs_comments(true, array('widgets' => 0, 'blocks' => 1)), 'a product widget holds its own block');
}

function test_cpkb_comments_block_beside_another_pages_region()
{
	$block = '<!--pg-comments-block-->';
	$side = $block . '<system>blog-widget</system>';
	pg_assert_same(true, pg_comments_block_needs_region($block, 'standard'), 'no System region at all, as before');
	pg_assert_same(true, pg_comments_block_needs_region($side, 'form item view'), 'the list in the side column is not the page\'s own region');
	pg_assert_same(false, pg_comments_block_needs_region('<system></system>' . $side, 'form item view'), 'the page still has its own region');
	pg_assert_same(false, pg_comments_block_needs_region($side, 'standard'), 'a page built in the designer is unchanged');
	pg_assert_same(true, pg_comments_block_needs_region($side, 'catalog', 'shop'), 'a footer\'s region does not stand for a shop page\'s own');
	pg_assert_same(false, pg_comments_block_needs_region($block . '<system>shop</system>', 'catalog', 'shop'), 'a region naming the page is its own');
}

function test_cpkb_the_run_leaves_the_comment_emails_as_they_are()
{
	$page = array('page_id' => 409, 'pg_comments' => 1, 'pg_comments_label' => 'Reply', 'pg_comments_allow_new' => 1, 'pg_comments_rating' => 0,
		'pg_comments_email_page' => 433, 'pg_comments_email_subject' => 'New', 'pg_comments_login' => 1, 'page_title' => 'Thread');
	$sent = pg_ltd_page_keep_comments($page);
	pg_assert_same(array('page_id', 'pg_comments', 'pg_comments_label', 'pg_comments_allow_new', 'pg_comments_rating', 'page_title'), array_keys($sent),
		'the save keeps the two e-mail pages apart only when they are not sent');
}
