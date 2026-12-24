<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the short links whose destination the visitor may not open
 * (includes/fn/short_link_answer.php, router.php, get_page.php,
 * get_file.php): a short link answers for a destination the visitor may not
 * open as that destination's own address does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function short_link_closed_destination_test_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function test_short_link_closed_destination_only_a_public_page_is_open()
{
	$page = array('page_type' => 'standard', 'folder_archived' => '0');

	pg_assert_same(true, pg_short_link_page_is_open($page, 'public'), 'a public folder');

	foreach (array('private', 'registration', 'membership', 'guest', '') as $access) {
		pg_assert_same(false, pg_short_link_page_is_open($page, $access), 'access "' . $access . '"');
	}

	pg_assert_same(false, pg_short_link_page_is_open(array('page_type' => 'standard', 'folder_archived' => '1'), 'public'), 'an archived folder');
	pg_assert_same(false, pg_short_link_page_is_open(array('page_type' => 'my account', 'folder_archived' => ''), 'public'), 'a page that asks for a sign-in itself');
}

// A type get_page.php asks something for before it draws the page, and this
// list does not know, would be sent on to without being asked.
function test_short_link_closed_destination_knows_every_page_type_get_page_asks_for()
{
	$source = short_link_closed_destination_test_source('get_page.php');
	$start = strpos($source, "// do different things depending on page type\nswitch (\$page_type)");
	$end = strpos($source, '$access_control_type = get_access_control_type($folder_id);');

	pg_assert_true(($start !== false) && ($end > $start), 'the page type switch is there');
	preg_match_all("/^case '([^']+)':/m", substr($source, $start, $end - $start), $match);
	pg_assert_true(count($match[1]) >= 10, 'its cases are read');
	pg_assert_same(array(), array_values(array_diff($match[1], pg_short_link_asking_page_types())), 'every case is on the list');
}

function test_short_link_closed_destination_only_a_plain_public_file_is_open()
{
	$file = array('name' => 'price-list.pdf', 'folder' => '5', 'attachment' => '0');

	pg_assert_same(true, pg_short_link_file_is_open($file, 'public'), 'a public file');
	pg_assert_same(false, pg_short_link_file_is_open($file, 'private'), 'a private folder');
	pg_assert_same(false, pg_short_link_file_is_open($file, ''), 'an access that was not read');
	pg_assert_same(false, pg_short_link_file_is_open(array('attachment' => '1') + $file, 'public'), 'an attachment');
	pg_assert_same(false, pg_short_link_file_is_open(array('folder' => '0') + $file, 'public'), 'no folder');

	foreach (array('erp-1.pdf', 'ERP-1.pdf', 'ws-1-2-ab.png', 'dkim.key') as $name) {
		pg_assert_same(false, pg_short_link_file_is_open(array('name' => $name) + $file, 'public'), $name);
	}
}

function test_short_link_closed_destination_a_query_may_name_what_the_page_shows()
{
	pg_assert_same(false, pg_short_link_query_names_item('/about'), 'no query');
	pg_assert_same(false, pg_short_link_query_names_item('https://example.com/about?t=mail&utm_source=n&o=SPRING&a=ann'), 'campaign codes alone');
	pg_assert_same(true, pg_short_link_query_names_item('/post?r=ABC123'), 'a record by its code');
	pg_assert_same(true, pg_short_link_query_names_item('/post?utm_source=n&id=4'), 'beside a campaign');
}

function test_short_link_closed_destination_keeps_one_answer_until_it_is_given()
{
	pg_short_link_answer(null);
	pg_assert_same(false, pg_short_link_answer_waits(), 'no link');
	pg_assert_same(false, pg_short_link_answer_item(), 'no link, no item');

	pg_short_link_answer(array('id' => 4, 'location' => 'https://example.com/members', 'code' => 301));
	pg_assert_same(true, pg_short_link_answer_waits(), 'the visitor is sent on once let in');
	pg_assert_same(false, pg_short_link_answer_passes(), 'by a page that is not open to everyone');

	pg_short_link_answer(array('id' => 4, 'location' => 'https://example.com/shop/cup', 'item' => true, 'open' => true));
	pg_assert_same(true, pg_short_link_answer_passes(), 'by an open page');
	pg_assert_same(true, pg_short_link_answer_item(), 'whose product is known once drawn');

	// A link that shows its destination and has nothing to count.
	pg_short_link_answer(array('id' => 4));
	pg_assert_same(false, pg_short_link_answer_waits(), 'shown in place');
	pg_short_link_answer_open();
	pg_assert_same(null, pg_short_link_answer(), 'given once');
}

function test_short_link_closed_destination_a_pattern_is_asked_for_by_its_id()
{
	pg_assert_same('/old/a?pg_link=7', pg_short_link_pattern_address('/old/a', 7), 'without a query');
	pg_assert_same('/old/a?x=1&pg_link=7', pg_short_link_pattern_address('/old/a?x=1#part', 7), 'with one');
	pg_assert_same('x=1&y=2', pg_short_link_query_without_pattern('x=1&pg_link=7&y=2'), 'the destination does not get it');
	pg_assert_same('', pg_short_link_query_without_pattern('pg_link=7'), 'nothing left');
	pg_assert_same('', pg_short_link_query_without_pattern(''), 'no query');
}

// The destination's own checks come first, the visitor is sent on after them.
function test_short_link_closed_destination_is_answered_after_the_destinations_checks()
{
	$page = short_link_closed_destination_test_source('get_page.php');
	$open = strpos($page, 'pg_short_link_answer_open();');

	foreach (array("if ((\$folder_archived == '1') && (\$edit_access == false))", 'switch ($access_control_type)', 'pg_course_gate($page_id, $folder_id, $access_control_type);') as $check) {
		pg_assert_true((strpos($page, $check) !== false) && (strpos($page, $check) < $open), 'the page: ' . $check);
	}

	$drawn = strpos($page, '$content = get_page_content($page_id, \'\', \'\', $view_page_mode');
	pg_assert_true(strpos($page, 'if (pg_short_link_answer_item() && ((int) http_response_code() < 400))') > $drawn, 'a product or a record once the page is drawn');

	$file = short_link_closed_destination_test_source('get_file.php');
	$open = strpos($file, 'pg_short_link_answer_open();');

	foreach (array('if (!is_array($erp_user)', "switch (\$access_control_type) {", 'if ($attachment_access == false) {', 'if (!$chat_allowed) {', 'if (!$volunteer_allowed) {', 'if (!$pfu_allowed) {') as $check) {
		pg_assert_true((strpos($file, $check) !== false) && (strpos($file, $check) < $open), 'the file: ' . $check);
	}

	pg_assert_true($open < strpos($file, 'session_write_close();'), 'before the file is sent');
}

function test_short_link_closed_destination_the_router_writes_no_address_before_the_check()
{
	$router = short_link_closed_destination_test_source('router.php');
	$body = substr($router, (int) strpos($router, 'function router_short_link_answer('));
	$body = substr($body, 0, (int) strpos($body, "\n}\n"));
	$check = strpos($body, '$check = pg_short_link_destination_check(');

	pg_assert_true($check !== false, 'the destination is asked');
	pg_assert_true(strpos($body, "header('Location: ' . \$location") > $check, 'before the address is written');
	pg_assert_same(false, strpos($router, 'SET used_at'), 'the router spends no one-time link');

	$module = short_link_closed_destination_test_source('includes/fn/short_link_redirects.php');
	$late = substr($module, (int) strpos($module, 'function pg_short_link_not_found('));
	$late = substr($late, 0, (int) strpos($late, "\n}\n"));
	pg_assert_true(strpos($late, 'pg_short_link_destination_check(') < strpos($late, "header('Location: ' . \$location"), 'a pattern asks too');
}

function test_short_link_closed_destination_the_panel_says_so()
{
	pg_assert_same(true, pg_picker_item_asks(array('mark' => ''), 'private'), 'a private folder');
	pg_assert_same(false, pg_picker_item_asks(array('mark' => ''), 'public'), 'a public one');
	pg_assert_same(false, pg_picker_item_asks(array('mark' => 'binned'), 'private'), 'the Recycle Bin opens for nobody');

	$kind = pg_picker_kinds()['page'];
	$item = array('state' => 'ok', 'text' => 'members', 'asks' => true);
	$closed = pg_picker_field_markup('page', 'page_id', 5, pg_picker_field_view($kind, 5, $item), array('asks_note' => 'NOTE'));
	$open = pg_picker_field_markup('page', 'page_id', 5, pg_picker_field_view($kind, 5, array('asks' => false) + $item), array('asks_note' => 'NOTE'));

	pg_assert_contains('data-pg-picker-asks>NOTE<', $closed, 'the line shows');
	pg_assert_contains('data-pg-picker-asks hidden>NOTE<', $open, 'and waits for another choice');
	pg_assert_same(false, strpos(pg_picker_field_markup('page', 'page_id', 5, pg_picker_field_view($kind, 5, $item)), 'data-pg-picker-asks'), 'other screens have none');
	pg_assert_contains('asks.hidden = !(item && item.asks);', short_link_closed_destination_test_source('assets/js/pg_picker.js'), 'a pick turns it');
}
