<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the thread the Allow / Disallow New Comments button changes
 * (pg_comments_allow_switch_thread() in includes/fn/comments.php) and for
 * the handler allow_or_disallow_new_comments.php asking it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_comments_allow_switch_page_thread()
{
	$page = array('item_type' => '', 'item_id' => 0);

	pg_assert_same($page, pg_comments_allow_switch_thread('', '0'), 'a page with no item');
	pg_assert_same($page, pg_comments_allow_switch_thread(null, null), 'fields not posted');
	// A catalog or form item view page whose item was not found posts an
	// empty id: the comment form there follows the page's switch, so the
	// button changes the page's. PHP 8 compared '' == 0 as false and wrote
	// an item row with id 0 that nothing reads.
	pg_assert_same($page, pg_comments_allow_switch_thread('product_group', ''), 'an empty id is the page');
	pg_assert_same($page, pg_comments_allow_switch_thread('submitted_form', ' 0 '), 'zero with spaces is the page');
}

function test_comments_allow_switch_item_thread()
{
	pg_assert_same(array('item_type' => 'product', 'item_id' => 12), pg_comments_allow_switch_thread('product', '12'), 'a product');
	pg_assert_same(array('item_type' => 'product_group', 'item_id' => 3), pg_comments_allow_switch_thread('product_group', 3), 'a product group as an integer');
	pg_assert_same(array('item_type' => 'calendar_event', 'item_id' => 7), pg_comments_allow_switch_thread('calendar_event', '7'), 'a calendar event');
	pg_assert_same(array('item_type' => 'submitted_form', 'item_id' => 40), pg_comments_allow_switch_thread('submitted_form', '40'), 'a form record');
}

function test_comments_allow_switch_refusals()
{
	// PHP 7 compared 'abc' == 0 as true and changed the whole page's switch.
	pg_assert_same(null, pg_comments_allow_switch_thread('product', 'abc'), 'an id that is no number');
	pg_assert_same(null, pg_comments_allow_switch_thread('calendar_event', '5abc'), 'a number with text after it');
	pg_assert_same(null, pg_comments_allow_switch_thread('product', '-4'), 'a negative id');
	pg_assert_same(null, pg_comments_allow_switch_thread('product', '1.5'), 'a decimal id');
	pg_assert_same(null, pg_comments_allow_switch_thread('product', '4294967296'), 'past the column');
	// The table's item_type enum stored an unknown type as '' with the id,
	// a row no thread reads.
	pg_assert_same(null, pg_comments_allow_switch_thread('', '9'), 'an item with no type');
	pg_assert_same(null, pg_comments_allow_switch_thread('order', '9'), 'a type no thread has');
	pg_assert_same(null, pg_comments_allow_switch_thread(array('product'), '9'), 'a type that is a list');
	pg_assert_same(null, pg_comments_allow_switch_thread('product', array('9')), 'an id that is a list');
	pg_assert_same(null, pg_comments_allow_switch_thread('product', true), 'an id that is a boolean');
}

function test_comments_allow_switch_handler()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/allow_or_disallow_new_comments.php');

	pg_assert_contains('pg_comments_allow_switch_thread($item_type, $item_id)', $code, 'the handler asks the helper');
	pg_assert_true(strpos($code, 'if ($item_id == 0)') === false, 'no loose comparison picks the thread');
	// The Site Log line is in the software language, not the language of
	// the page the button was pressed on.
	pg_assert_true(strpos($code, 'log_activity(lang(') === false, 'no log line through lang()');
	pg_assert_contains('log_activity(pg_log_lang(', $code, 'log lines through pg_log_lang()');
	pg_assert_contains("lang('Access denied. <a href=\"javascript:history.go(-1)\">Go back</a>.'), 403)", $code, 'access denied answers 403');
}
