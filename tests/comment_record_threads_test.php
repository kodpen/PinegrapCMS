<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the comments of a record that moved to another page
 * (includes/fn/comment_record_threads.php, #19424): moved there and back with
 * comments written in each place, as a visitor without access to the closed
 * page, a reader with it and staff; two pages that show the record at once
 * keep their threads apart; replies, watchers and the views' SQL.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/sqlite.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');

// What the stand-ins answer from: page 5 shows the free articles, page 9 the
// ones for subscribers in a closed folder, page 12 (a desk) every one.
class PgTestThreads
{
	public static $section = 'free';
	public static $person = 'guest';   // guest, reader (may open 9), staff
	public static $views = array();
	public static $off = array();      // pages with their comments off
	public static $personal = 0;
	public static $form = array('id' => '70', 'page_id' => '7', 'user_id' => '3');
}

function comment_threads_test_reset()
{
	PgTestThreads::$section = 'free';
	PgTestThreads::$person = 'guest';
	PgTestThreads::$views = array(5 => array('section' => 'free'), 9 => array('section' => 'paid'), 12 => array('section' => ''));
	PgTestThreads::$off = array();
	PgTestThreads::$personal = 0;
}

// The module over the stand-ins, its answers kept for no second call.
function comment_threads_test_call($function, ...$arguments)
{
	if (!function_exists('PgTestThreadsRun\pg_comment_record_left_pages')) {
		$source = str_replace(array('static $known = array();'), '$known = array();', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php'));
		eval('namespace PgTestThreadsRun; use \PgTestThreads as S;'
			. 'function pg_sw_page_widgets($id) { return isset(S::$views[$id]) ? array(array("id" => $id, "cfg" => S::$views[$id] + array("regionType" => "form_item_view", "form" => 7))) : array(); }'
			. 'function pg_sw_page_widget($id, $type) { $all = pg_sw_page_widgets($id); return $all ? $all[0] : null; }'
			. 'function pg_sw_record_view_form_page_id($cfg) { return $cfg["form"]; }'
			. 'function pg_sw_record_view_filters($cfg) { $f = array(); if ($cfg["section"] !== "") $f[] = array("field" => "section", "value" => $cfg["section"]); if (!empty($cfg["viewer"])) $f[] = array("field" => "submitter", "value" => "", "dynamic_value" => "viewer"); return $f; }'
			. 'function pg_sw_record_view_complete_only($cfg) { return true; }'
			. 'function pg_sw_record_filter_state($form, $filters, $id, $page, $complete = false) { foreach ($filters as $f) { if (($f["dynamic_value"] ?? "") === "viewer") { if (S::$person !== "author") return "rows"; continue; } if ($f["value"] === "broken") return "closed"; if ($f["value"] !== S::$section) return "rows"; } return "pass"; }'
			. 'function pg_ap_record_view_ids($form) { return array(1); }'
			. 'function pg_record_moved_live_pages($ids) { $out = array(); foreach (array_keys(S::$views) as $id) $out[] = array("page_id" => $id); return $out; }'
			. 'function pg_page_schedule_ready() { return false; }'
			. 'function pg_designer_not_binned_sql($c) { return ""; }'
			. 'function pg_page_is_draft($f) { return false; }'
			. 'function db_items($sql) { $out = array(); if (preg_match("/page_id IN \(([0-9,]+)\)/", $sql, $m)) foreach (explode(",", $m[1]) as $id) if (!in_array((int) $id, S::$off, true)) $out[] = array("page_id" => $id, "page_folder" => $id); return $out; }'
			. 'function get_access_control_type($f) { return $f === 5 ? "public" : "private"; }'
			. 'function pg_comment_record_view_access($id) { return S::$views[$id]["access"] ?? "public"; }'
			. 'function check_view_access($f) { return $f === 5 || S::$person === "staff" || (S::$person === "reader" && $f === 9); }'
			. 'function check_edit_access($f) { return S::$person === "staff"; }'
			. 'function pg_sw_submitted_form_visible($form, $access, $page) { return $access !== "logged_in" || S::$person !== "guest"; }'
			. 'function pg_page_cache_personal($reason) { S::$personal++; }'
			. 'function pg_page_cache_ends_by($moment) { }'
			. substr($source, strpos($source, '/**', 200)));
	}

	return call_user_func_array('PgTestThreadsRun\\' . $function, $arguments);
}

// The record's thread as a page draws it: the words, in order.
function comment_threads_test_read($page_id, $person, $session = true, $options = array())
{
	static $pdo = null;

	if ($pdo === null) {
		$pdo = pg_test_sqlite();
		$pdo->exec("CREATE TABLE comments (id INTEGER, page_id INTEGER, item_type TEXT, item_id INTEGER, name TEXT, message TEXT, published TEXT, publish_date_and_time TEXT, publish_cancel TEXT, featured TEXT, rating INTEGER, file_id INTEGER, created_user_id INTEGER, created_timestamp INTEGER)");
		$pdo->exec('CREATE TABLE files (id INTEGER, name TEXT, size INTEGER)');
		$pdo->exec('CREATE TABLE user (user_id INTEGER, user_username TEXT, user_role INTEGER, user_badge TEXT, user_badge_label TEXT)');
		foreach (array(
			array(1, 5, 70, 'free one', 1), array(2, 9, 70, 'closed one', 1), array(3, 5, 70, 'free two', 1), array(4, 12, 70, 'desk', 1),
			array(5, 5, 70, 'free waiting', 0), array(6, 9, 70, 'closed waiting', 0), array(7, 5, 71, 'another record', 1),
		) as $c) {
			$pdo->exec("INSERT INTO comments VALUES ($c[0], $c[1], 'submitted_form', $c[2], 'N', '$c[3]', '$c[4]', '', '0', '0', 0, 0, 0, " . (1000 + $c[0]) . ')');
		}
	}

	PgTestThreads::$person = $person;
	$viewer = array('staff' => ($person === 'staff'), 'form_editor' => false, 'own_ids' => array(), 'search_index' => !$session);
	$left = comment_threads_test_call('pg_comment_record_left_pages', $page_id, PgTestThreads::$form, array(5, 9, 12), $session);

	if ($left) {
		$viewer['left_pages'] = $left;
	}

	$asked = 0;
	$read = pg_comments_rows($page_id, array('item_type' => 'submitted_form', 'item_id' => 70), $viewer, $options + array('review' => false), function ($sql) use ($pdo, &$asked) {
		$asked++;
		return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	});
	$words = array_column($read['rows'], 'message');
	pg_assert_same(count($words), (int) $read['count'], 'the count is of what is read');
	pg_assert_same($left ? 1 : 3, $asked, 'the statements of the thread');

	return implode(', ', $words);
}

// -- the thread --------------------------------------------------------------------

function test_comment_threads_moved_there_and_back()
{
	comment_threads_test_reset();
	pg_assert_same('free one, free two', comment_threads_test_read(5, 'guest'), 'free: a visitor without access');
	pg_assert_same(0, PgTestThreads::$personal, 'the page cache may keep it');
	pg_assert_same('free one, closed one, free two', comment_threads_test_read(5, 'reader'), 'free: a reader of the closed page');
	pg_assert_true(PgTestThreads::$personal > 0, 'drawn for this reader');
	pg_assert_same('free one, closed one, free two, free waiting, closed waiting', comment_threads_test_read(5, 'staff'), 'free: staff');

	PgTestThreads::$section = 'paid';
	pg_assert_same('free one, closed one, free two', comment_threads_test_read(9, 'reader'), 'moved: what was written before is there');
	pg_assert_same('free one, closed one, free two, free waiting, closed waiting', comment_threads_test_read(9, 'staff'));
}

function test_comment_threads_two_pages_at_once_stay_apart()
{
	comment_threads_test_reset();
	pg_assert_false(strpos(comment_threads_test_read(5, 'staff'), 'desk') !== false, 'the desk still shows the record');
	PgTestThreads::$views = array(5 => array('section' => ''), 12 => array('section' => ''));
	pg_assert_same('desk', comment_threads_test_read(12, 'staff'), 'both show it: each its own');
}

function test_comment_threads_a_render_for_nobody_reads_what_everybody_reads()
{
	comment_threads_test_reset();
	PgTestThreads::$section = 'free';
	pg_assert_same('free one, free two', comment_threads_test_read(5, 'staff', false), 'the search index run by staff');
}

// The story moves from A (5) to B (9) while the desk (12) shows every record.
function test_comment_threads_a_desk_takes_no_left_comment()
{
	comment_threads_test_reset();
	PgTestThreads::$section = 'paid';
	pg_assert_same('desk', comment_threads_test_read(12, 'staff'), 'the desk is as it was before the move');
	pg_assert_contains('free one', comment_threads_test_read(9, 'staff'), 'the page it moved to takes them');
	pg_assert_same(array(12), comment_threads_test_call('pg_comment_record_watch_pages', 12, PgTestThreads::$form, array('5', '9', '12')), 'and its watchers are its own');
}

// The two filtered pages were given up for one that shows every record.
function test_comment_threads_the_one_page_left_takes_them()
{
	comment_threads_test_reset();
	PgTestThreads::$section = 'other';
	pg_assert_same('free one, closed one, free two, desk, free waiting, closed waiting', comment_threads_test_read(12, 'staff'), 'the only page that shows the record');

	PgTestThreads::$views[13] = array('section' => '');
	pg_assert_same('desk', comment_threads_test_read(12, 'staff'), 'two of them: each its own');

	// A filter of the reader alone is none about the record.
	unset(PgTestThreads::$views[13]);
	PgTestThreads::$section = 'paid';
	PgTestThreads::$views[12] = array('section' => '', 'viewer' => 1);
	pg_assert_false(comment_threads_test_call('pg_comment_record_takes', 12, 7, 70));
}

// The page's rule about the record, not who asks.
function test_comment_threads_what_no_longer_shows_means()
{
	comment_threads_test_reset();
	$refuses = function ($view) {
		PgTestThreads::$views[9] = $view;
		return comment_threads_test_call('pg_comment_record_refuses', 9, 7, 70);
	};
	pg_assert_true($refuses(array('section' => 'paid')));
	pg_assert_false($refuses(array('section' => '')), 'no filter: it shows every record');
	pg_assert_false($refuses(array('section' => 'broken')), 'a filter that cannot be read says nothing');
	pg_assert_false($refuses(array('section' => '', 'viewer' => 1)), 'own records only: somebody still sees it there');
	pg_assert_true($refuses(array('section' => 'paid', 'viewer' => 1)), 'kept out for its author too');
	pg_assert_false($refuses(array('section' => 'paid', 'form' => 8)), 'a page of another form');

	// And who may read a thread written among a reader's own records.
	PgTestThreads::$views = array(5 => array('section' => 'paid', 'viewer' => 1), 9 => array('section' => 'free'));
	foreach (array('guest' => array(), 'author' => array(5)) as $person => $want) {
		PgTestThreads::$person = $person;
		pg_assert_same($want, array_keys(comment_threads_test_call('pg_comment_record_left_pages', 9, PgTestThreads::$form, array(5), true)), $person);
	}
}

function test_comment_threads_a_page_with_comments_off_or_for_members()
{
	comment_threads_test_reset();
	PgTestThreads::$section = 'paid';
	PgTestThreads::$off = array(5);
	pg_assert_same('closed one', comment_threads_test_read(9, 'reader'), 'switched off there, hidden here');
	PgTestThreads::$off = array();
	PgTestThreads::$views[5]['access'] = 'logged_in';
	pg_assert_same('closed one', comment_threads_test_read(9, 'guest'), 'a view for signed-in visitors');
	pg_assert_same('free one, closed one, free two', comment_threads_test_read(9, 'reader'));
}

// -- copies, replies ----------------------------------------------------------------

function test_comment_threads_a_copied_comment_is_shown_once()
{
	$row = function ($id, $page, $message, $parent = 0, $time = 5) {
		return array('id' => (string) $id, 'page_id' => (string) $page, 'user_id' => null, 'name' => 'N', 'message' => $message, 'created_timestamp' => (string) $time, 'parent_id' => (string) $parent);
	};
	$rows = pg_comment_record_rows_once(array($row(1, 5, 'a'), $row(8, 9, 'a'), $row(3, 5, 'b', 1), $row(4, 5, 'c'), $row(6, 5, 'c')), 9);
	pg_assert_same(array(8, 3, 4, 6), array_map('intval', array_column($rows, 'id')), 'the drawn page\'s own stays; two alike of one page are two');
	pg_assert_same(8, (int) $rows[1]['parent_id'], 'a reply to the one left out answers the other');
}

function test_comment_threads_a_reply_to_a_left_page()
{
	$parent = array('id' => 2, 'page_id' => 9, 'item_type' => 'submitted_form', 'item_id' => 70, 'published' => 1);
	$ask = function ($viewer, $more = array()) use ($parent) {
		$check = pg_comment_parent_ok(2, $more + $parent, 5, 'submitted_form', 70, $viewer);
		return $check['accept'] ? 'ok' : $check['refusal'];
	};
	$left = array('left_pages' => array(9 => array('staff' => false)));
	pg_assert_same('thread', $ask(array('staff' => true)), 'not of a page the visitor does not read');
	pg_assert_same('ok', $ask($left));
	pg_assert_same('hidden', $ask($left + array('staff' => true), array('published' => 0)), 'staff here, not there');
	pg_assert_same('ok', $ask(array('left_pages' => array(9 => array('staff' => true))), array('published' => 0)));
	pg_assert_same('thread', $ask($left, array('item_id' => 71)), 'another record');

	// Told to others only while everybody reads its page.
	pg_assert_same($parent, pg_comment_parent_told($parent, 9));
	pg_assert_same(null, pg_comment_parent_told(null, 9));
	pg_assert_true(pg_comment_record_open_to_all(array('access' => 'public', 'record_access' => 'public', 'viewer' => array())));
	foreach (array(array('access' => 'private'), array('access' => 'registration'), array('record_access' => 'logged_in'), array('viewer' => array(1))) as $closed) {
		pg_assert_false(pg_comment_record_open_to_all($closed + array('access' => 'public', 'record_access' => 'public', 'viewer' => array())), json_encode($closed));
	}
	foreach (array('add_comment.php', 'includes/fn/mail.php', 'includes/fn/widgets_comments.php', 'includes/fn/activitypub_comments.php') as $file) {
		pg_assert_contains('pg_comment_parent_told(', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// -- watchers and views --------------------------------------------------------------

function test_comment_threads_watchers_follow_the_record()
{
	comment_threads_test_reset();
	pg_assert_same(array(5, 9), comment_threads_test_call('pg_comment_record_watch_pages', 5, PgTestThreads::$form, array('5', '9', '12')), 'not the desk\'s');

	$rows = array(
		array('id' => 1, 'user_id' => '4', 'email_address' => ''), array('id' => 2, 'user_id' => '4', 'email_address' => ''),
		array('id' => 3, 'user_id' => '0', 'email_address' => 'A' . '@example.test'), array('id' => 4, 'user_id' => '0', 'email_address' => 'a' . '@example.test'),
		array('id' => 5, 'user_id' => '3', 'email_address' => ''), array('id' => 6, 'user_id' => '0', 'email_address' => ''),
	);
	pg_assert_same(array(1, 3, 5), array_column(pg_comment_record_watchers_once($rows), 'id'), 'each person once');
	pg_assert_same(array(1, 3), array_column(pg_comment_record_watchers_once($rows, 3), 'id'), 'an author who stopped is not brought back');

	pg_assert_true(pg_comment_record_mail_opens(array()), 'the comment\'s own page shows the record');
	pg_assert_true(pg_comment_record_mail_opens(array(array('access' => 'public', 'record_access' => 'public', 'folder' => 1))));
	pg_assert_false(pg_comment_record_mail_opens(array(array('access' => 'private', 'record_access' => 'public', 'folder' => 1))), 'a bare address');
}

function test_comment_threads_views_are_added_up_over_the_pages()
{
	$pdo = pg_test_sqlite();
	$pdo->exec('CREATE TABLE forms (id INTEGER)');
	$pdo->exec('CREATE TABLE submitted_form_info (submitted_form_id INTEGER, page_id INTEGER, number_of_views REAL)');
	$pdo->exec('INSERT INTO forms VALUES (1), (2)');
	$pdo->exec('INSERT INTO submitted_form_info VALUES (1, 5, 40), (1, 9, 3), (1, 9, 3)');
	$views = $pdo->query('SELECT ' . pg_record_views_sql() . ' FROM forms ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
	pg_assert_same(43, (int) $views[0], 'a doubled row counts once');
	pg_assert_same(null, $views[1], 'nobody opened it');
}

// An ordinary record: nothing beside the statements the page always sent.
function test_comment_threads_one_page_asks_nothing_more()
{
	$viewer = array('staff' => false, 'own_ids' => array());
	pg_assert_same($viewer, pg_comments_viewer_left($viewer, 5, array('form' => array('id' => 1, 'elsewhere' => null))));
	pg_assert_same($viewer, pg_comments_viewer_left($viewer, 5, null));
	$rows = array(array('id' => 1, 'number_of_comments' => '4', 'pg_elsewhere' => null));
	pg_assert_same($rows, pg_sw_record_comment_counts($rows, 5, 7));
	pg_assert_contains('AS elsewhere', pg_test_function_source('pg_sw_record_comment_context'), 'read with the record');
}
