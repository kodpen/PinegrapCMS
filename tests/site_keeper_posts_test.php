<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's posts over more than one run
 * (includes/workspace/site_keeper_posts.php): what the next
 * run is told of the articles made before it, and the line that says a text
 * was written with an assistant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_posts.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_posts_the_mark_is_said_in_the_articles_language()
{
	pg_assert_same('en', ws_keeper_mark_language('en', 'tr', array('tr', 'en')));
	pg_assert_same('de', ws_keeper_mark_language('other', 'de', array('de', 'en')), 'the site\'s own');
	pg_assert_same('de', ws_keeper_mark_language('other', 'tr', array('tr', 'en', 'de')), 'the only other one it serves');
	pg_assert_same('tr', ws_keeper_mark_language('other', 'tr', array('tr', 'de', 'fr')), 'which of two cannot be told');
	pg_assert_same('tr', ws_keeper_mark_language('', 'tr', array('tr', 'de')), 'nothing was told');
}

function test_site_keeper_posts_the_next_run_is_told_of_the_ones_before()
{
	pg_assert_same('', ws_keeper_posts_said(array(), array()), 'nothing made, nothing said');

	$said = ws_keeper_posts_said(array(array('id' => 7, 'title' => 'Tea')), array(array('id' => 9, 'title' => 'Coffee', 'url' => 'https://example.com/coffee')));
	pg_assert_true(strpos($said, '<#form:7> Tea') !== false);
	pg_assert_true(strpos($said, '<#form:9> Coffee https://example.com/coffee') !== false);
	pg_assert_true(strpos($said, 'complete') < strpos($said, 'no older text links to'));

	pg_assert_true(strpos(ws_keeper_posts_said(array(array('id' => 7, 'title' => 'Tea')), array()), 'no older text') === false);

	$held = ws_keeper_posts_said(array(array('id' => 7, 'title' => 'Tea', 'held' => true)), array());
	pg_assert_true(strpos($held, '<#form:7> Tea') !== false);
	pg_assert_true(strpos($held, 'propose its publication') === false, 'nothing is asked that the gate refuses');
	pg_assert_true(strpos($held, 'a person publishes') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_posts_brief'), "ws_assist_gate(\$job, 'form', 'update', \$id, array('complete'))") !== false);
}

// Whose words an article holds is asked of the list the run starts with too.
function test_site_keeper_posts_of_another_hand_are_named_by_number()
{
	$read = pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";
if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo json_encode("skipped"); exit; }
define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_SITE_KEEPER_ID", 99);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_assist_jobs (id INT, actor_id INT, trial INT, node_id TEXT)"); $pdo->exec("INSERT INTO ws_assist_jobs VALUES (1, 99, 0, \'n\')");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, assist_job_id INT, record_id INT, record_type TEXT, action TEXT, status TEXT, created_at INT, fields TEXT)");
$pdo->exec("CREATE TABLE forms (id INT, page_id INT, reference_code TEXT, address_name TEXT, complete INT)"); $pdo->exec("CREATE TABLE form_data (form_id INT, data TEXT)");
foreach (array(1 => 0, 2 => 0, 3 => 1, 4 => 1) as $id => $complete) { $pdo->exec("INSERT INTO forms VALUES ($id, 5, \'R$id\', \'address-$id\', $complete)"); $pdo->exec("INSERT INTO ws_ai_changes (assist_job_id, record_id, record_type, action, status, created_at, fields) VALUES (1, $id, \'record_new\', \'create\', \'applied\', 1000, \'[]\')"); }
function e($value) { return $value; }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS["pdo"]->query(str_replace("\\\\\\\\/", "/", $sql))->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return (strpos($sql, "INSTR(") || strpos($sql, "LIKE")) ? 0 : (db_values($sql)[0] ?? ""); }
function pg_ai_data_block($name, $text) { return $text; }
function pg_site_content_folders() { return array(); }
function pg_site_content_at($folders, $end) { return array("end" => $end); }
function pg_site_content_present($found) { return array("title" => "Linked", "url" => "https://example.com" . $found["end"]); }
function ws_assist_gate() { return "apply"; }
function ws_keeper_post_languages($job, $id) { return array("de"); }
function ws_keeper_words_asked($job) { return $job["asked"]; }
function ws_keeper_texts_foreign($ids) { $GLOBALS["asked"][] = count($ids); return array(2, 4); }
$source = preg_replace("~require_once\\([^;]*\\);~", "", substr(file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_posts.php"), 5));
eval(preg_replace("~function ws_keeper_post_title\\b~", "function ws_keeper_post_title(\$id) { return \"Title\" . \$id; } function ws_keeper_post_title_kept", $source));
$duty = array("areas" => array("records" => "apply")); $job = array("node_id" => "n");
echo json_encode(array(ws_keeper_posts_brief(array("asked" => true) + $job, $duty, 1000), ws_keeper_posts_brief(array("asked" => false) + $job, $duty, 1000), $asked));
');

	if ($read !== 'skipped') {
		list($clean, $other, $asked) = $read;
		pg_assert_contains("<#form:1> Title1\n<#form:2>\n", $clean . "\n");
		pg_assert_contains("<#form:3> Linked https://example.com/address-3\n<#form:4>\n", $clean . "\n");
		pg_assert_contains("<#form:3> Title3 (de)\n<#form:4> (de)", $clean);
		pg_assert_true(preg_match('~Title2|Title4|address-4~', $clean) === 0, 'no word of theirs, the address neither');
		pg_assert_contains('Title2', $other, 'a run that waits anyway is told as before');
		pg_assert_contains('address-4', $other);
		pg_assert_same(array(4), $asked, 'asked once for all, and of a run that may write by itself alone');
	}
}

function test_site_keeper_posts_an_article_ends_with_the_mark()
{
	$mark = function () {
		return 'Written with the help of AI.';
	};
	$long = str_repeat('Tea is good. ', 30);

	$marked = ws_keeper_marked_texts(array('title' => 'Tea', 'body' => '<p>' . $long . '</p>', 'summary' => 'Short.'), $mark);
	pg_assert_same("<p>" . $long . "</p>\n<p><em>Written with the help of AI.</em></p>", $marked['body']);
	pg_assert_same('Tea', $marked['title']);
	pg_assert_same($marked, ws_keeper_marked_texts($marked, $mark), 'one that has it gets no second');

	pg_assert_same(rtrim($long) . "\n\nWritten with the help of AI.", ws_keeper_marked_texts(array('body' => $long), $mark)['body'], 'plain text');
	pg_assert_same(array('title' => 'Tea', 'body' => 'Soon.'), ws_keeper_marked_texts(array('title' => 'Tea', 'body' => 'Soon.'), $mark), 'no article');
	pg_assert_same(array(), ws_keeper_marked_texts(array(), $mark));
}

function test_site_keeper_posts_stand_where_a_change_is_stored_and_a_run_starts()
{
	pg_assert_true(strpos(pg_test_function_source('ws_change_store_row'), 'ws_keeper_marked_fields($job_id, $row)') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_wake_brief'), 'ws_keeper_posts_brief($job, $duty, time())') !== false);
	pg_assert_true(strpos(pg_test_function_source('ws_keeper_marked_fields'), 'pg_user_id_is_keeper(') !== false, 'nobody else\'s text is marked');
}
