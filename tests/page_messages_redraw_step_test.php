<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the step of 2026.11.0 that draws the pages with a Messages
 * element on the page itself again: which pages it takes, the pause, a cut
 * run, the second run, a page that cannot be drawn, and that the session's
 * own messages stay out of a body.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/migration_step_run.php');

function page_messages_redraw_step_test_tree(array $children)
{
	return json_encode(array('type' => 'root', 'props' => array(), 'children' => $children));
}

// The pages: id => array(tree, body). Null without SQLite.
function page_messages_redraw_step_test_run(array $pages, $body)
{
	return pg_test_migration_step_run('$pages = ' . var_export($pages, true) . ';' . <<<'PHP'

ini_set('error_log', '/dev/null');

// The renderer: the element prints what the session has waiting.
function generate_style_code_from_tree($tree, $name, $classes) {
	$GLOBALS['drawn'][] = $name;
	$GLOBALS['install_runner']['pass_started'] -= $GLOBALS['seconds'];
	if ($name === 'page-broken') { throw new RuntimeException('no such node'); }
	return '[' . $classes . ':' . $name . ':' . (isset($_SESSION['software']['liveforms']) ? 'baked' : 'placeholder') . ']';
}
function pg_page_cache_bump() { $GLOBALS['bumps']++; }

$drawn = array();
$seconds = 0;
$bumps = 0;
$_SESSION['software']['liveforms'] = array('contact' => array(0 => array('notices' => array('Saved.'))));
$code = file_get_contents($pg_dir . '/includes/fn/designer.php');
$from = strpos($code, 'function pg_designer_redraw_page(');
eval(substr($code, $from, strpos($code, "\n}\n", $from) + 3 - $from));

$pdo->exec('CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)');
$pdo->exec('CREATE TABLE style (style_id INT, additional_body_classes TEXT)');
$pdo->exec("INSERT INTO style VALUES (7, 'dark')");
$pdo->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_style INT, page_tree_json TEXT, page_tree_code TEXT)');
$insert = $pdo->prepare('INSERT INTO page VALUES (?, ?, 7, ?, ?)');
foreach ($pages as $id => $page) { $insert->execute(array($id, isset($page[2]) ? $page[2] : 'page-' . $id, $page[0], $page[1])); }
$step = 'upgrade_2026_11_0_page_messages_redraw';
$bodies = function () { return array_column(db_items('SELECT page_id, page_tree_code FROM page ORDER BY page_id'), 'page_tree_code', 'page_id'); };

PHP
		. $body);
}

function page_messages_redraw_step_test_pages()
{
	$messages = array('type' => 'content', 'props' => array('contentType' => 'messages'));

	return array(
		1 => array(page_messages_redraw_step_test_tree(array($messages)), 'old'),
		2 => array(page_messages_redraw_step_test_tree(array(array('type' => 'row', 'children' => array(array('type' => 'col', 'children' => array($messages)))))), 'old'),
		// The word in a text, and an element a shared component holds.
		3 => array(page_messages_redraw_step_test_tree(array(array('type' => 'content', 'props' => array('contentType' => 'text', 'cssClass' => 'messages')))), 'old'),
		4 => array(page_messages_redraw_step_test_tree(array(array('type' => 'shared_ref', 'props' => array('sharedId' => 5), 'children' => array($messages)))), 'old'),
		5 => array('{"contentType":"messages"', 'old'),
		6 => array(null, 'old'),
		7 => array(page_messages_redraw_step_test_tree(array($messages)), '[dark:page-7:placeholder]'),
		8 => array(page_messages_redraw_step_test_tree(array($messages)), 'old'),
	);
}

function page_messages_redraw_step_test_after()
{
	return array(1 => '[dark:page-1:placeholder]', 2 => '[dark:page-2:placeholder]', 3 => 'old', 4 => 'old', 5 => 'old', 6 => 'old',
		7 => '[dark:page-7:placeholder]', 8 => '[dark:page-8:placeholder]');
}

function test_page_messages_redraw_step_takes_the_pages_that_hold_the_element()
{
	$out = page_messages_redraw_step_test_run(page_messages_redraw_step_test_pages(), <<<'PHP'
$first = run($step);
$after = $bodies();
$updates = count(preg_grep('/^UPDATE page /', $writes));
$drawn_first = $drawn;
$drawn = array();
$second = run($step);
$out = array($first, $after, $updates, $bumps, $drawn_first, $second, $drawn, $_SESSION['software']['liveforms']['contact'][0]['notices']);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Page Design Studio: a Messages element on a page now shows each visitor their own messages. Pages drawn again for it: 3.'), $out[0], 'the note');
	pg_assert_same(page_messages_redraw_step_test_after(), $out[1], 'the bodies');
	pg_assert_same(3, $out[2], 'an equal body is not written');
	pg_assert_same(1, $out[3], 'the stored pages are let go once');
	pg_assert_same(array('page-1', 'page-2', 'page-7', 'page-8'), $out[4], 'only these are drawn');
	pg_assert_same(array('Page Design Studio: no page holds the messages of its editor'), $out[5], 'the second run');
	pg_assert_same(array(), $out[6], 'the second run draws nothing');
	pg_assert_same(array('Saved.'), $out[7], 'the session keeps its own messages');
}

function test_page_messages_redraw_step_pauses_and_goes_on()
{
	$out = page_messages_redraw_step_test_run(page_messages_redraw_step_test_pages(), <<<'PHP'
$passes = array();
// Each page takes more than a pass has.
$seconds = 40;
$place = array();
for ($i = 0; $i < 20; $i++) { $passes[] = run($step); $place[] = db_value("SELECT value FROM config_text WHERE name = 'page_messages_redraw'"); if (end($passes[$i]) !== 'paused') { break; } }
$out = array($passes, $bodies(), $place, $drawn);
PHP
	);

	if ($out === null) {
		return;
	}

	$last = end($out[0]);
	pg_assert_same(5, count($out[0]), 'one page a pass, and one that finds none left');
	pg_assert_same('Page Design Studio: a Messages element on a page now shows each visitor their own messages. Pages drawn again for it: 3.', end($last), 'the count goes over the passes');
	pg_assert_same(page_messages_redraw_step_test_after(), $out[1], 'the bodies');
	pg_assert_same('done', end($out[2]), 'the end is kept');
	pg_assert_same(array('page-1', 'page-2', 'page-7', 'page-8'), $out[3], 'no page is drawn twice');
}

function test_page_messages_redraw_step_cut_at_each_write_ends_the_same()
{
	$out = page_messages_redraw_step_test_run(page_messages_redraw_step_test_pages(), <<<'PHP'
$out = array();
for ($cut = 0; $cut < 4; $cut++) {
	$pdo->exec("DELETE FROM config_text");
	$pdo->exec("UPDATE page SET page_tree_code = 'old' WHERE page_id IN (1, 2, 8)");
	$writes = array();
	$stop_after = $cut;
	run($step);
	$stop_after = null;
	run($step);
	$out[] = $bodies();
}
PHP
	);

	if ($out === null) {
		return;
	}

	foreach ($out as $cut => $bodies) {
		pg_assert_same(page_messages_redraw_step_test_after(), $bodies, 'cut after write ' . $cut);
	}
}

function test_page_messages_redraw_step_names_a_page_it_cannot_draw()
{
	$pages = page_messages_redraw_step_test_pages();
	$pages[2][2] = 'page-broken';

	$out = page_messages_redraw_step_test_run($pages, '$notes = run($step); $out = array($notes, $bodies(), $_SESSION["software"]["liveforms"] !== array());');

	if ($out === null) {
		return;
	}

	pg_assert_same('Page Design Studio: these pages with a Messages element could not be drawn again: page-broken. Open each one in Page Design Studio and save it.', end($out[0]), 'the to-do');
	pg_assert_same('old', $out[1][2], 'the page stays as it was');
	pg_assert_same('[dark:page-8:placeholder]', $out[1][8], 'the pages after it are drawn');
	pg_assert_same(true, $out[2], 'the session keeps its messages');
}

function test_page_messages_redraw_step_without_designer_pages()
{
	$out = page_messages_redraw_step_test_run(array(), '$first = run($step); $pdo->exec("DROP TABLE page"); $pdo->exec("DELETE FROM config_text"); $out = array($first, run($step), $bumps);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Page Design Studio: no page holds the messages of its editor'), $out[0], 'no page');
	pg_assert_same($out[0], $out[1], 'no table');
	pg_assert_same(0, $out[2], 'nothing is let go');
}
