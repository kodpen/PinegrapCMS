<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the staff view of a record that is not live: a record a designed
 * record view's filters keep out (a draft, a future date) is drawn on its
 * page for a signed-in person who may edit the form's records, marked as not
 * live, noindex and never cached; everyone else gets the not-found answer.
 * Covers how one record stands against the filters
 * (pg_sw_record_filter_state_of()), the decision
 * (pg_sw_record_staff_preview()), the answer the head and the widget read
 * (pg_sw_record_view_answer()), the route of a filtered-out name, the
 * headers, the strip and the panel's "View on the page" button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _staff_preview_clause($closed, $where)
{
	return array('join' => '', 'where' => $where, 'closed' => $closed, 'params' => array(), 'inexact' => false, 'exact' => '');
}

function _staff_preview_source($function_name)
{
	$function = new ReflectionFunction($function_name);
	$lines = file($function->getFileName());
	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// -- how a record stands against the filters ----------------------------------

// The record's rows fail the filters: the one state a staff view opens.
function test_staff_preview_state_rows()
{
	pg_assert_same('rows', pg_sw_record_filter_state_of(_staff_preview_clause(false, " AND (x = 'Published')"), '0'));
	pg_assert_same('rows', pg_sw_record_filter_state_of(_staff_preview_clause(false, " AND (x = 'Published')"), 0));
}

function test_staff_preview_state_pass()
{
	pg_assert_same('pass', pg_sw_record_filter_state_of(_staff_preview_clause(false, " AND (x = 'Published')"), '1'));
	// No filter that applies: no query is run, the record passes.
	pg_assert_same('pass', pg_sw_record_filter_state_of(_staff_preview_clause(false, ''), null));
}

// A filter naming a field the form lacks (missing), an unknown operator
// (invalid) or a value from the address on a record view (address) closes
// the clause: no state a staff view opens.
function test_staff_preview_state_closed()
{
	pg_assert_same('closed', pg_sw_record_filter_state_of(_staff_preview_clause(true, ' AND (0 = 1)'), null));
	pg_assert_same('closed', pg_sw_record_filter_state_of(_staff_preview_clause(true, ' AND (0 = 1)'), '1'));
}

// A failed query answers no count.
function test_staff_preview_state_failed_query()
{
	pg_assert_same('error', pg_sw_record_filter_state_of(_staff_preview_clause(false, " AND (x = 'Published')"), null));
	pg_assert_same('error', pg_sw_record_filter_state_of(_staff_preview_clause(false, " AND (x = 'Published')"), false));
}

// -- the decision -----------------------------------------------------------------

function test_staff_preview_decision_visitor()
{
	pg_assert_false(pg_sw_record_staff_preview('rows', false, false), 'signed out');
	pg_assert_false(pg_sw_record_staff_preview('rows', false, true), 'no sign-in, whatever the right says');
}

function test_staff_preview_decision_signed_in_without_right()
{
	pg_assert_false(pg_sw_record_staff_preview('rows', true, false));
}

function test_staff_preview_decision_with_right()
{
	pg_assert_true(pg_sw_record_staff_preview('rows', true, true));
}

// Only the rows open it: a page closed for another reason stays closed, and
// a record that passes needs no staff view.
function test_staff_preview_decision_other_states()
{
	foreach (array('closed', 'error', 'pass', 'none', '') as $state) {
		pg_assert_false(pg_sw_record_staff_preview($state, true, true), $state);
	}
}

// The right is asked only of a signed-in person whose record failed by its
// rows: a visitor's request reads nothing more.
function test_staff_preview_decision_asks_right_last()
{
	$asked = 0;
	$right = function () use (&$asked) {
		$asked++;
		return true;
	};
	pg_assert_false(pg_sw_record_staff_preview('rows', false, $right));
	pg_assert_false(pg_sw_record_staff_preview('pass', true, $right));
	pg_assert_false(pg_sw_record_staff_preview('closed', true, $right));
	pg_assert_same(0, $asked);
	pg_assert_true(pg_sw_record_staff_preview('rows', true, $right));
	pg_assert_same(1, $asked);
}

// -- the answer the head and the widget read --------------------------------------

function test_staff_preview_answer_visitor_live_record()
{
	pg_assert_same(array('visible' => true, 'staff_preview' => false), pg_sw_record_view_answer(true, true, false, 'pass', false, false));
}

// A draft for a visitor: neither visible nor a staff view (the not-found path).
function test_staff_preview_answer_visitor_draft()
{
	pg_assert_same(array('visible' => false, 'staff_preview' => false), pg_sw_record_view_answer(true, true, false, 'rows', false, false));
	pg_assert_same(array('visible' => false, 'staff_preview' => false), pg_sw_record_view_answer(true, true, false, 'rows', true, false));
}

// A draft for staff with the right: the body is drawn, the head stays closed
// (visible false: no canonical, OG, JSON-LD, comments or watchers).
function test_staff_preview_answer_staff_draft_keeps_head_closed()
{
	pg_assert_same(array('visible' => false, 'staff_preview' => true), pg_sw_record_view_answer(true, true, false, 'rows', true, true));
}

// No record, a record the access setting hides, an e-mail's bypass, or a page
// closed for another reason: never a staff view.
function test_staff_preview_answer_other_closures()
{
	pg_assert_same(array('visible' => false, 'staff_preview' => false), pg_sw_record_view_answer(false, false, false, 'none', true, true), 'no record');
	pg_assert_same(array('visible' => false, 'staff_preview' => false), pg_sw_record_view_answer(true, false, false, 'rows', true, true), 'access setting');
	pg_assert_same(array('visible' => true, 'staff_preview' => false), pg_sw_record_view_answer(true, true, true, 'rows', true, true), 'e-mail bypass');
	foreach (array('closed', 'error') as $state) {
		pg_assert_same(array('visible' => false, 'staff_preview' => false), pg_sw_record_view_answer(true, true, false, $state, true, true), $state);
	}
}

// The comment context carries both keys; seo.php and the comment code read
// only `visible`, so a staff view adds no head tag, form or watcher.
function test_staff_preview_context_has_both_keys()
{
	$source = _staff_preview_source('pg_sw_record_comment_context');
	pg_assert_contains("'visible'", $source);
	pg_assert_contains("'staff_preview'", $source);
	pg_assert_contains('pg_sw_record_view_answer(', $source);
}

// -- the route of a filtered-out name ---------------------------------------------

// The record view branch keeps a name whose record failed its filters only
// for staff with the right; for everyone else ?r= stays empty, as for an
// unknown name, and the old-name redirect is asked as before.
function test_staff_preview_route_keeps_name_only_for_staff()
{
	$source = _staff_preview_source('pg_sw_route_record_address');
	$branch = (string) substr($source, 0, (int) strpos($source, 'foreach ($lists as $w)'));
	pg_assert_contains('pg_sw_record_route_keeps(', $branch, 'the record view branch asks the staff view');
	// The list branch's 301 is unchanged: it never asks the staff view.
	$list_branch = (string) substr($source, (int) strpos($source, 'foreach ($lists as $w)'));
	pg_assert_false(strpos($list_branch, 'staff_preview') !== false, 'no staff view in the list redirect');
	pg_assert_false(strpos(_staff_preview_source('pg_sw_route_old_record_address'), 'staff_preview') !== false, 'no staff view on an old name');
}

function test_staff_preview_route_rule()
{
	pg_assert_true(pg_sw_record_route_keeps('pass', false, false), 'a live record');
	pg_assert_false(pg_sw_record_route_keeps('rows', false, false), 'a draft, signed out');
	pg_assert_false(pg_sw_record_route_keeps('rows', true, false), 'a draft, signed in without the right');
	pg_assert_true(pg_sw_record_route_keeps('rows', true, true), 'a draft, with the right');
	pg_assert_false(pg_sw_record_route_keeps('closed', true, true), 'a closed page');
	pg_assert_false(pg_sw_record_route_keeps('error', true, true), 'a failed query');
}

// -- headers, strip, panel ---------------------------------------------------------

function test_staff_preview_headers()
{
	pg_assert_same(
		array('X-Robots-Tag: noindex, nofollow', 'Cache-Control: private, no-store'),
		pg_sw_record_staff_preview_headers()
	);
}

function test_staff_preview_strip()
{
	$html = pg_sw_record_staff_preview_strip_html('/software/edit_submitted_form.php?id=5&send_to=%2Fblog%2Fa"b');
	pg_assert_contains('padding:.75rem 184px .75rem 1rem;', $html, 'room for the button box (175px) at any root font size');
	pg_assert_contains('This record is not live. Only staff who may edit it see this page.', $html);
	pg_assert_contains('Edit record', $html);
	pg_assert_contains('href="/software/edit_submitted_form.php?id=5&amp;send_to=%2Fblog%2Fa&quot;b"', $html, 'the address is escaped');
	pg_assert_contains('role="status"', $html);
	pg_assert_contains('data-bs-theme="dark"', $html, 'a dark variant');
	// Never fixed over the page: the editor toolbar stays on top.
	pg_assert_false(strpos($html, 'position:fixed') !== false || strpos($html, 'position: fixed') !== false, 'not fixed');
	// Without an edit address there is still the mark, without the link.
	$bare = pg_sw_record_staff_preview_strip_html('');
	pg_assert_contains('This record is not live.', $bare);
	pg_assert_false(strpos($bare, '<a ') !== false, 'no link');
}

// With the designer's address: "Edit record" opens the designer, "Open the record" the panel's screen.
function test_staff_preview_strip_designer_link()
{
	$html = pg_sw_record_staff_preview_strip_html('/software/edit_submitted_form.php?id=5', '/software/edit_system_style.php?id=3&page=7&record=5');
	pg_assert_contains('<a href="/software/edit_system_style.php?id=3&amp;page=7&amp;record=5">Edit record</a>', $html);
	pg_assert_contains('<a href="/software/edit_submitted_form.php?id=5">Open the record</a>', $html);
	// Without the panel's address the designer link stands alone.
	$alone = pg_sw_record_staff_preview_strip_html('', '/software/edit_system_style.php?id=3&page=7&record=5');
	pg_assert_contains('>Edit record</a>', $alone);
	pg_assert_false(strpos($alone, 'Open the record') !== false, 'no second link');
	// Without the designer's address "Edit record" is the panel's screen, as before.
	pg_assert_contains('<a href="/software/edit_submitted_form.php?id=5">Edit record</a>', pg_sw_record_staff_preview_strip_html('/software/edit_submitted_form.php?id=5', ''));
}

function test_staff_preview_strip_insert()
{
	pg_assert_same('<html><body class="x"><b>S</b><main></main></body></html>', pg_sw_record_staff_preview_insert('<html><body class="x"><main></main></body></html>', '<b>S</b>'));
	pg_assert_same('<b>S</b><main></main>', pg_sw_record_staff_preview_insert('<main></main>', '<b>S</b>'));
	pg_assert_same('<body></body>', pg_sw_record_staff_preview_insert('<body></body>', ''));
	// <bodyguard> is no body tag.
	pg_assert_same('<b>S</b><bodyguard></bodyguard>', pg_sw_record_staff_preview_insert('<bodyguard></bodyguard>', '<b>S</b>'));
}

function test_staff_preview_panel_button()
{
	pg_assert_same('', pg_sw_record_staff_preview_panel_button(''));
	$html = pg_sw_record_staff_preview_panel_button('/blog-post/draft-a?x=1&y=2');
	pg_assert_contains('View on the page', $html);
	pg_assert_contains('target="_blank"', $html);
	pg_assert_contains('rel="noopener"', $html);
	pg_assert_contains('href="/blog-post/draft-a?x=1&amp;y=2"', $html);
}

// The panel shows the button only for a record that is not live.
function test_staff_preview_panel_screen_uses_button()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/edit_submitted_form.php');
	pg_assert_contains('pg_sw_record_staff_preview_page_url(', $source);
	pg_assert_contains('pg_sw_record_staff_preview_panel_button(', $source);
}

// get_page.php sends the headers and the strip for a staff view.
function test_staff_preview_page_sends_mark()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_page.php');
	pg_assert_contains('pg_sw_record_staff_preview_inject(', $source);
	$inject = strpos($source, 'pg_sw_record_staff_preview_inject(');
	$cache  = strpos($source, 'pg_page_cache_apply(');
	pg_assert_true($inject !== false && $cache !== false && $inject < $cache, 'before the page cache decides');
}

// The head of a staff view: noindex, nofollow, no canonical, no Open Graph
// or Twitter card, no description or article facts; the title is the record's.
function test_staff_preview_head_closed()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_page_content.php');
	pg_assert_contains("\$pg_sw_form_item_staff = is_array(\$pg_sw_form_item_context) && !empty(\$pg_sw_form_item_context['staff_preview']);", $source);
	pg_assert_contains('$pg_head_closed = $pg_item_missing || $pg_sw_form_item_staff;', $source);
	pg_assert_contains("(\$pg_head_closed ? '' : '        <link rel=\"canonical\"", $source);
	pg_assert_contains("((!defined('OPEN_GRAPH') or OPEN_GRAPH) && !\$pg_sw_form_item_staff)", $source);
	pg_assert_contains("((!defined('TWITTER_CARD') or TWITTER_CARD) && !\$pg_sw_form_item_staff)", $source);
	pg_assert_contains('($page_nofollow == 1) || $pg_sw_form_item_staff', $source);
	pg_assert_contains("\$pg_sw_form_item_staff ? '' : \$pg_record_text['description']", $source);
	pg_assert_contains('$pg_blog_form = $pg_sw_form_item_staff ? null : db_item(', $source);
}
