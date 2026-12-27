<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic comments block's pages (includes/fn/comments.php):
 * up to PG_COMMENTS_BLOCK_PAGE comments the reader sends the statements it
 * always sent and gives the same rows; a longer thread is read a page at a
 * time, newest page first, each comment on one page only; the page links;
 * and the share link of frontend.src.js and its hand-kept frontend.min.js.
 * The rows are read from an in-memory SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A database with $published comments of page 5 (two of every three share
// their second with a neighbour) and one that waits for approval, id 9001,
// written last. The first $featured are featured.
function comments_block_pages_test_db($published, $featured = 0, $pending = true)
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE files (id INTEGER, name TEXT, size INTEGER)');
	$pdo->exec('CREATE TABLE user (user_id INTEGER, user_username TEXT, user_role INTEGER, user_badge INTEGER, user_badge_label TEXT)');
	$pdo->exec("CREATE TABLE comments (id INTEGER PRIMARY KEY, page_id INTEGER, item_type TEXT, item_id INTEGER, name TEXT, message TEXT,
		file_id INTEGER DEFAULT 0, created_user_id INTEGER DEFAULT 0, published INTEGER, publish_date_and_time TEXT DEFAULT '', publish_cancel INTEGER DEFAULT 0,
		featured INTEGER, rating INTEGER DEFAULT 0, verified_order_id INTEGER DEFAULT 1, seller_reply TEXT DEFAULT '', seller_reply_at INTEGER DEFAULT 0,
		kind TEXT DEFAULT 'comment', created_timestamp INTEGER)");
	$add = $pdo->prepare('INSERT INTO comments (id, page_id, item_type, item_id, name, message, published, featured, created_timestamp) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');

	for ($n = 1; $n <= $published; $n++) {
		// Ids run against the time in blocks of ten, as after an import.
		$id = 10 * intdiv($n - 1, 10) + 10 - (($n - 1) % 10);
		$add->execute(array($id, 5, ($n % 2) ? 'product' : '', ($n % 2) ? 7 : 0, 'V', 'M', 1, ($n <= $featured) ? 1 : 0, 1000 + 60 * intdiv($n, 3)));
	}

	$add->execute(array(8000, 6, '', 0, 'V', 'Another page', 1, 1, 1000));

	if ($pending) {
		$add->execute(array(9001, 5, '', 0, 'V', 'Waits', 0, 0, 900000));
	}

	return $pdo;
}

function comments_block_pages_test_read($pdo, $viewer, $options, &$queries = array(), $thread = null)
{
	$queries = array();

	return pg_comments_rows('5', $thread, $viewer, $options, function ($sql) use ($pdo, &$queries) {
		$queries[] = $sql;
		// Whether a review's purchase stands is asked of the orders, which this
		// database has none of.
		$sql = str_replace('(' . pg_review_verified_filter_sql('yes') . ')', '(comments.verified_order_id > 0)', $sql);

		return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	});
}

function comments_block_pages_test_ids($rows)
{
	return array_map('intval', array_column($rows, 'id'));
}

function comments_block_pages_test_viewers()
{
	return array(
		'signed out' => pg_comments_viewer_decision(false, null, false, 0, null),
		'member with a pending comment' => pg_comments_viewer_decision(false, null, false, 3, array('9001')),
		'staff' => pg_comments_viewer_decision(true, null, false, 1, null),
	);
}

// Up to 200 comments nothing changes, whatever the address asks: the same
// statements, the same rows, no part.
function test_comments_block_pages_short_thread_unchanged()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(200, PG_COMMENTS_BLOCK_PAGE);

	foreach (array(0, 1, 199, 200) as $total) {
		foreach (comments_block_pages_test_viewers() as $name => $viewer) {
			// The total is what this viewer reads, the pending one included.
			$pending = ($total > 0) && ($name !== 'signed out');
			$pdo = comments_block_pages_test_db($pending ? $total - 1 : $total, min(3, $total), $pending || ($name === 'signed out'));

			foreach (array(null, 'all', 'featured') as $view) {
				$before = comments_block_pages_test_read($pdo, $viewer, array('featured' => 'filter', 'view' => $view), $old);
				$now = comments_block_pages_test_read($pdo, $viewer, array('featured' => 'filter', 'view' => $view, 'part' => array('size' => PG_COMMENTS_BLOCK_PAGE, 'page' => 2, 'comment' => 4)), $new);
				$label = $total . ', ' . $name . ', ' . var_export($view, true);

				pg_assert_same($total, $before['count'], $label . ': the count');
				pg_assert_same($old, $new, $label . ': the statements');
				pg_assert_same($before + array('part' => null, 'in_parts' => false), $now, $label . ': the answer');
			}
		}
	}

	pg_assert_same('', pg_comments_part_links_html(null, true, '/p'), 'no links, Bootstrap');
	pg_assert_same('', pg_comments_part_links_html(null, false, '/p'), 'no links, classic');
}

// Every page of a longer thread together: each comment once, in the thread's
// order, comments of one second by id, each with its number in the thread.
function test_comments_block_pages_every_comment_once()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = comments_block_pages_test_db(650, 430);

	foreach (comments_block_pages_test_viewers() as $name => $viewer) {
		foreach (array('all' => '', 'featured' => ' AND featured = 1') as $view => $filter) {
			foreach (array(false, true) as $review) {
				if ($review && ($view === 'featured')) {
					continue; // a review thread has no featured view
				}

				$seen = ($name === 'signed out') ? ' AND published = 1' : '';
				$way = $review ? 'DESC' : 'ASC';
				$whole = array_map('intval', $pdo->query('SELECT id FROM comments WHERE page_id = 5' . $seen . $filter . ' ORDER BY created_timestamp ' . $way . ', id ' . $way)->fetchAll(PDO::FETCH_COLUMN));
				$label = $name . ', ' . $view . ($review ? ', reviews' : '');
				$drawn = array();
				$page = 1;

				do {
					$read = comments_block_pages_test_read($pdo, $viewer, array('view' => $view, 'review' => $review, 'part' => array('size' => 200, 'page' => $page, 'comment' => 0)));
					$ids = comments_block_pages_test_ids($read['rows']);
					pg_assert_same(array_slice($whole, $read['part']['before'], count($ids)), $ids, $label . ', page ' . $page . ': its place in the thread');
					pg_assert_same(($name === 'signed out') ? 650 : 651, $read['count'], $label . ': the count is of all');
					pg_assert_same(count($whole), $read['part']['total'], $label . ': the total of the view');
					$drawn = $review ? array_merge($drawn, $ids) : array_merge($ids, $drawn);
				} while ($page++ < $read['part']['pages']);

				pg_assert_same($whole, $drawn, $label . ': all pages are the whole thread');
			}
		}
	}
}

// Which page opens: the number, else the named comment's, else the newest.
function test_comments_block_pages_which_page()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = comments_block_pages_test_db(650, 3);
	$viewers = comments_block_pages_test_viewers();
	$part = function ($page, $comment) {
		return array('part' => array('size' => 200, 'page' => $page, 'comment' => $comment), 'view' => 'all');
	};
	$member = $viewers['member with a pending comment'];

	// Every comment's own link opens the page that draws it.
	foreach (array(1, 10, 41, 250, 251, 449, 450, 451, 452, 650, 9001) as $id) {
		$read = comments_block_pages_test_read($pdo, $member, $part(0, $id));
		pg_assert_true(in_array($id, comments_block_pages_test_ids($read['rows']), true), 'comment ' . $id . ' is on the page its link opens');
	}

	$read = comments_block_pages_test_read($pdo, $member, $part(0, 9001));
	pg_assert_same(1, $read['part']['page'], 'the one just written, waiting for approval, is on the newest page');
	pg_assert_same(9001, comments_block_pages_test_ids($read['rows'])[199], 'and is the last there');

	$read = comments_block_pages_test_read($pdo, $viewers['signed out'], $part(0, 9001), $queries);
	pg_assert_same(1, $read['part']['page'], 'a comment the visitor may not see opens the newest page');
	pg_assert_false(in_array(9001, comments_block_pages_test_ids($read['rows']), true), 'and is not drawn');

	pg_assert_same(2, comments_block_pages_test_read($pdo, $member, $part(2, 9001))['part']['page'], 'the number wins');
	pg_assert_same(4, comments_block_pages_test_read($pdo, $member, $part(99, 0))['part']['page'], 'past the end is the last page');

	// The featured view: three comments, drawn whole; a named comment leaves it.
	$options = $part(0, 0);
	unset($options['view']);
	$read = comments_block_pages_test_read($pdo, $member, $options);
	pg_assert_true($read['featured_view']);
	pg_assert_same(array(3, null, true), array(count($read['rows']), $read['part'], $read['in_parts']), 'three featured comments need no pages');

	$options = $part(0, 10);
	unset($options['view']);
	$read = comments_block_pages_test_read($pdo, $member, $options);
	pg_assert_false($read['featured_view'], 'a named comment is looked for among all');
	pg_assert_same(4, $read['part']['page']);

	// An item's thread pages on its own; the page without an item reads all.
	$read = comments_block_pages_test_read($pdo, $viewers['signed out'], $part(2, 0), $queries, array('item_type' => 'product', 'item_id' => 7));
	pg_assert_same(array(325, 2, 125), array($read['count'], $read['part']['pages'], count($read['rows'])), 'an item\'s own thread');
}

function test_comments_block_pages_part()
{
	pg_assert_same(array('page' => 1, 'pages' => 2, 'total' => 201, 'skip' => 0, 'before' => 1), pg_comments_part(201, 200, 0, 0, false));
	pg_assert_same(array('page' => 2, 'pages' => 2, 'total' => 201, 'skip' => 200, 'before' => 0), pg_comments_part(201, 200, 0, 200, false));
	pg_assert_same(array('page' => 2, 'pages' => 2, 'total' => 201, 'skip' => 200, 'before' => 200), pg_comments_part(201, 200, 9, 0, true));
	pg_assert_same(2, pg_comments_part(400, 200, 0, 0, false)['pages'], 'no empty page');
}

// The links are plain addresses in the view shown, on a classic theme with
// the classes of the site's other page links.
function test_comments_block_pages_links()
{
	$part = pg_comments_part(1000, 200, 2, 0, false);
	$address = pg_comment_view_switch_url('/blog?r=AB&comments=all&comment=7&comments_page=2', 'all', true);
	pg_assert_same('/blog?r=AB&comments=all', $address, 'the number and the named comment are left');
	pg_assert_same('/blog?r=AB', pg_comment_view_switch_url('/blog?r=AB&comments=all&comment=7&comments_page=2', '', true));

	$html = pg_comments_part_links_html($part, false, $address);
	pg_assert_contains('class="software_pagination"', $html);
	pg_assert_contains('href="/blog?r=AB&amp;comments=all#software_comments" class="previous"', $html, 'the first page has no number');
	pg_assert_contains('href="/blog?r=AB&amp;comments=all&amp;comments_page=3#software_comments" class="next"', $html);
	pg_assert_contains('<span class="current" aria-current="page">2</span>', $html);

	$html = pg_comments_part_links_html($part, true, $address);
	pg_assert_contains('comments_page=3#software_comments', $html);
	pg_assert_contains('class="pagination ', $html, 'Bootstrap\'s own classes');
}

// The search index reads the thread whole; the page asks for one part and
// says so to the share links only when the thread is long.
function test_comments_block_pages_wiring()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains("(defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true)) ? array() : array(\n                    'size' => PG_COMMENTS_BLOCK_PAGE", str_replace("\r", '', $page));
	pg_assert_same(1, substr_count($page, 'pg_comments_part_links_html('));
	pg_assert_contains("(\$comments_in_parts ? ', in_parts: true' : '')", $page);
	pg_assert_contains("\$count = \$comments_part ? \$comments_part['before'] : 0;", $page, 'a comment keeps its number');
}

// The share link's address, run in Node from both scripts.
function test_comments_block_pages_share_address()
{
	$status = 1;
	$version = array();

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $version, $status);
	}

	foreach (array('frontend.src.js' => 'init_share_comment: function', 'frontend.min.js' => 'init_share_comment:function') as $script => $next) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $script);
		$start = strpos($source, 'comment_part_url:');
		$end = strpos($source, $next);
		pg_assert_true(($start !== false) && ($end !== false) && ($start < $end), $script . ': the function');
		pg_assert_contains('in_parts', substr($source, $end, 2500), $script . ': asked for a long thread only');

		if (($start === false) || ($end === false) || ($status !== 0)) {
			continue;
		}

		$file = tempnam(sys_get_temp_dir(), 'pgjs');
		file_put_contents($file, 'var software_$ = {each: function (list, run) { list.forEach(function (value, at) { run(at, value); }); }};'
			. 'var s = {' . substr($source, $start, $end - $start) . '};'
			. 'console.log(JSON.stringify([s.comment_part_url("http://x.test/p", 5), s.comment_part_url("http://x.test/p?r=A&comments_page=3&comment=9&comments=all#c-9", 5)]));');
		$out = array();
		exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
		unlink($file);
		pg_assert_same('["http://x.test/p?comment=5#c-5","http://x.test/p?r=A&comments=all&comment=5#c-5"]', implode("\n", $out), $script);
	}
}

// The page cache keeps no address that names a page of comments or a comment,
// and never answers one from the page's first copy.
function test_comments_block_pages_stay_apart_in_the_page_cache()
{
	$request = array('ttl' => 120, 'method' => 'GET', 'status' => 200, 'rendered_html_page' => true, 'access_control_type' => 'public', 'session_name' => 'PHPSESSID');
	$asked = array('ttl' => 120, 'file' => true, 'generation_known' => true, 'method' => 'GET', 'host' => 'example.com', 'hostname' => 'example.com', 'cookies' => array());

	foreach (array('comments_page' => '2', 'comment' => '7') as $name => $value) {
		$query = $name . '=' . $value;
		pg_assert_same(array('cacheable' => false, 'reason' => 'query'), pg_page_cache_decide($request + array('query_string' => $query, 'get' => array('page' => 'blog', $name => $value))), $query);
		pg_assert_same('query', pg_page_cache_serve_check($asked + array('uri' => '/blog?' . $query)), $query . ' is not answered from the first page');
	}

	pg_assert_same(array('cacheable' => true, 'reason' => ''), pg_page_cache_decide($request + array('query_string' => '', 'get' => array('page' => 'blog'))), 'the newest page');
}

// A record that moved here from page 9 is one thread over both pages: its
// pages are cut from the comments of both, a copied comment counted once, and
// what this page's staff may not see of the other page is in none.
function test_comments_block_pages_moved_record()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = comments_block_pages_test_db(0, 0, false);
	$add = $pdo->prepare("INSERT INTO comments (id, page_id, item_type, item_id, name, message, published, featured, created_timestamp) VALUES (?, ?, 'submitted_form', 12, ?, 'M', ?, ?, ?)");
	$whole = array();

	// 250 comments, by turns on the old page and the new one, pairs in one second.
	for ($n = 1; $n <= 250; $n++) {
		$add->execute(array($n, ($n % 2) ? 9 : 5, 'V' . $n, 1, ($n <= 2) ? 1 : 0, 1000 + 60 * intdiv($n, 2)));
		$whole[] = $n;
	}

	$add->execute(array(900, 9, 'V250', 1, 0, 1000 + 60 * 125)); // page 9's copy of comment 250
	$add->execute(array(901, 9, 'Waits', 0, 0, 90000)); // waits on page 9

	$viewer = pg_comments_viewer_decision(true, null, false, 1, null);
	$viewer['left_pages'] = array(9 => array('staff' => false));
	$thread = array('item_type' => 'submitted_form', 'item_id' => 12);
	$read = function ($page, $comment, $view) use ($pdo, $viewer, $thread) {
		$queries = array();

		return comments_block_pages_test_read($pdo, $viewer, array('view' => $view, 'part' => array('size' => 200, 'page' => $page, 'comment' => $comment)), $queries, $thread);
	};

	$first = $read(0, 0, 'all');
	$second = $read(2, 0, 'all');
	pg_assert_same(array(250, 2, 1, true), array($first['count'], $first['part']['pages'], $first['part']['page'], $first['in_parts']), 'one thread, the copy counted once');
	pg_assert_same(array_slice($whole, 50), comments_block_pages_test_ids($first['rows']), 'the newest 200 of both pages');
	pg_assert_same(array_slice($whole, 0, 50), comments_block_pages_test_ids($second['rows']), 'the rest');

	foreach (array(1 => 2, 50 => 2, 51 => 1, 250 => 1) as $id => $page) {
		$named = $read(0, $id, null);
		pg_assert_same($page, $named['part']['page'], 'comment ' . $id . ' opens its page');
		pg_assert_false($named['featured_view'], 'and leaves the featured filter');
	}

	$featured = $read(0, 0, null);
	pg_assert_same(array(array(1, 2), null, true), array(comments_block_pages_test_ids($featured['rows']), $featured['part'], $featured['in_parts']), 'two featured comments need no pages');
}
