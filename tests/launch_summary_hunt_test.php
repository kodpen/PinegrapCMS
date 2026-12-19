<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the agency summary: the customer's page
 * (launch_summary.php), the "Agency summary" drawer
 * (assets/js/pg_dash_cards_launch.js) and the lines' state
 * (includes/fn/launch_summary.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_summary.php');

function launch_summary_hunt_test_page()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/launch_summary.php');
}

function launch_summary_hunt_test_js()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_launch.js');
}

// The customer's page drew each line and step in the one-line list head, so
// a line longer than the column ("Please send the full legal name of the
// company as it should appear ...") ended in an ellipsis: the customer could
// not read what was asked. On a phone even "Which domain should the site
// use?" was cut. Every head on the page wraps.
function test_launch_summary_hunt_page_heads_wrap()
{
	$page = launch_summary_hunt_test_page();

	pg_assert_same(0, preg_match_all('/class="pg-list-row-head"/', $page), 'no head keeps its title on one line');
	pg_assert_same(3, preg_match_all('/class="pg-list-row-head pg-list-row-head-wrap"/', $page), 'the step, the text line and the file line heads wrap');
}

// The bell line of a customer's answer leads to welcome.php#launch-summary.
// Clicked on the dashboard itself, only the address's hash changed: the
// drawer was opened only when the card was drawn, so nothing opened. The
// drawer now also opens on the hash change, and a closed drawer takes the
// hash off the address, so the next bell line changes it again.
function test_launch_summary_hunt_bell_opens_drawer_on_dashboard()
{
	$js = launch_summary_hunt_test_js();

	pg_assert_true((bool) preg_match('/window\.addEventListener\("hashchange", function \(\) \{\s*if \(current && window\.pgUI && window\.location\.hash === "#launch-summary"\) \{\s*summaryOpened = true;\s*summaryDrawer\(current\.data\);/', $js), 'a hash change opens the drawer');
	pg_assert_true((bool) preg_match('/pgUI\.drawer\.on\(root, "hidden", function \(\) \{\s*root\.remove\(\);[^}]*?if \(window\.location\.hash === "#launch-summary" && window\.history && window\.history\.replaceState\) \{\s*window\.history\.replaceState\(null, "", window\.location\.pathname \+ window\.location\.search\);/', $js), 'a closed drawer takes the hash off');
}

// The drawer's remove deleted a line with the customer's answer in one
// click and no way back, while a change of the line's kind, which clears
// the same answer, asked first. A line answered or holding files now asks
// before it goes; an unanswered line goes at once.
function test_launch_summary_hunt_remove_answered_line_asks()
{
	$js = launch_summary_hunt_test_js();

	pg_assert_true((bool) preg_match('/remove\.addEventListener\("click", function \(\) \{\s*(\/\/[^\n]*\s*)?var ask = !\(line\.answer \|\| files\.length\) \? Promise\.resolve\(true\)/', $js), 'an unanswered line goes at once');
	pg_assert_contains('message: labels.remove_ask,', $js, 'an answered line asks');
	pg_assert_true((bool) preg_match('/call\(\{op: "remove", id: line\.id\}, remove\);/', $js), 'the remove is sent once confirmed');

	$labels = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/launch.php');
	pg_assert_contains("'remove_ask'   => lang(", $labels, 'the question is the card\'s label');
}

// A change of a line's "Answer" select that the server refused showed the
// error note but left the select on the kind that was not saved, so the
// drawer said the line asked for files while it still asked for text. The
// select goes back to the stored kind.
function test_launch_summary_hunt_failed_kind_change_reverts()
{
	$js = launch_summary_hunt_test_js();

	pg_assert_true((bool) preg_match('/function call\(request, button, undo\) \{[\s\S]*?if \(undo\) \{\s*undo\(\);\s*\}\s*failed\(text\);/', $js), 'a failed call can undo what the field shows');
	pg_assert_contains('call({op: "kind", id: line.id, kind: chosen}, kind, function () {', $js, 'the kind change passes its undo');
}

// A file line whose files were all deleted in the file manager still read
// "Answered {date}" in the drawer, drawn as an unanswered row with no file
// under it, while the customer's page showed it unanswered. Whether a line
// is answered follows its kind: a text line its answered time, a file line
// the files it still holds.
function test_launch_summary_hunt_file_line_answered_follows_files()
{
	pg_assert_same(1764000000, pg_launch_summary_answered_at(PG_LAUNCH_SUMMARY_KIND_TEXT, 1764000000, 0), 'a text line answered');
	pg_assert_same(0, pg_launch_summary_answered_at(PG_LAUNCH_SUMMARY_KIND_TEXT, 0, 0), 'a text line not answered');
	pg_assert_same(1764000000, pg_launch_summary_answered_at(PG_LAUNCH_SUMMARY_KIND_ONE, 1764000000, 1), 'a file line holding its file');
	pg_assert_same(0, pg_launch_summary_answered_at(PG_LAUNCH_SUMMARY_KIND_SEVERAL, 1764000000, 0), 'a file line whose files were deleted');
	pg_assert_same(0, pg_launch_summary_answered_at('x', -5, 0), 'nothing for a bad time');

	$fn = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/launch_summary.php');
	pg_assert_contains('$answered_at = pg_launch_summary_answered_at($kind, $row[\'answered_at\'], count($files));', $fn, 'the drawer reads it');
}

// Two uploads to one line at the same time (Send pressed twice, two tabs, or
// a remove in one tab while the other sends) each read the line's files,
// each passed the count check and each wrote its own list: the later write
// dropped the other's file from the line, which stayed in the "From the
// customer" folder unseen, and a one-file line could take two files. The
// line's read, check and write now run under one lock a line.
function test_launch_summary_hunt_file_changes_hold_the_line()
{
	$name = pg_launch_summary_lock_name(12, 'pinegrap@localhost');
	pg_assert_same('pg_launch_line_' . md5('pinegrap@localhost') . '_12', $name);
	pg_assert_true(strlen($name) <= 64, 'within the lock name limit');
	pg_assert_false($name === pg_launch_summary_lock_name(12, 'other@localhost'), 'the database is part of the name');

	$fn = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/launch_summary.php');
	pg_assert_true((bool) preg_match('/function pg_launch_summary_files_add\(\$state, \$id, \$uploads\)\s*\{[\s\S]*?pg_launch_summary_line_lock\(\$id\)[\s\S]*?pg_launch_summary_files_add_held\(\$state, \$id, \$uploads\);[\s\S]*?pg_launch_summary_line_unlock\(\$id\);/', $fn), 'an upload holds the line');
	pg_assert_true((bool) preg_match('/function pg_launch_summary_file_remove\(\$state, \$id, \$file_id\)\s*\{[\s\S]*?pg_launch_summary_line_lock\(\$id\)[\s\S]*?pg_launch_summary_file_remove_held\(\$state, \$id, \$file_id\);[\s\S]*?pg_launch_summary_line_unlock\(\$id\);/', $fn), 'a remove holds the line');
}
