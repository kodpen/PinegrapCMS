<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper's second check reads of an article the site
 * put its own last line on ("Written with the help of AI.",
 * includes/workspace/site_keeper_posts.php): the article without that line,
 * and every other sentence about AI as it stands.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** Articles in three languages, each long enough to carry the line. */
function site_keeper_second_own_line_test_articles()
{
	return array(
		'en' => str_repeat('The mill on the river is open to all of you from the first day of the month. ', 5),
		'tr' => str_repeat('Nehirdeki değirmen bu ayın ilk gününden sonra her gün ve herkes için açık olacak. ', 5),
		'de' => str_repeat('Die Mühle am Fluss steht ab dem ersten Tag des Monats allen Besuchern offen. ', 5),
	);
}

/** ws_keeper_mark_said() on a site in German that serves Turkish and English too. */
function site_keeper_second_own_line_test_said()
{
	if (!function_exists('PgKeeperOwnLine\ws_keeper_mark_said')) {
		eval('namespace PgKeeperOwnLine; class S { public static $held = ""; }
			function pg_tr_source_language() { return "de"; }
			function pg_tr_served_languages() { return array("tr", "en", "de"); }
			function pg_tr_hold_language($code, $build) { S::$held = $code; return $build(); }
			function lang($text) { return array("tr" => "Yapay zekâ yardımıyla yazıldı.", "en" => $text, "de" => "Mit Hilfe von KI geschrieben.")[S::$held]; }
			' . pg_test_function_source('ws_keeper_mark_said'));
	}

	return 'PgKeeperOwnLine\ws_keeper_mark_said';
}

/** A change as the check is given it. */
function site_keeper_second_own_line_test_shown($type, $action, $fields, $article = null)
{
	$row = array('id' => 3, 'record_type' => $type, 'action' => $action, 'record_id' => 9, 'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE));
	$shown = array();

	foreach (ws_keeper_second_fields($row) as $name => $field) {
		$shown[$name] = array('kind' => 'x') + (($action === 'create') ? array() : array('before' => ($type === 'form') ? 'left out' : $field['from'])) + array('after' => $field['to']);
	}

	$changes = array(3 => array('type' => $type, 'action' => $action, 'id' => 9, 'fields' => $shown) + (($article === null) ? array() : array('article' => $article)), 4 => array('type' => 'page', 'fields' => array()));
	$out = ws_keeper_unmarked_changes($changes, array($row), site_keeper_second_own_line_test_said());
	pg_assert_same($changes[4], $out[4], 'another change of the call stays as it is');

	return $out[3];
}

// Whatever the line was put on, it is taken off again, and only it.
function test_site_keeper_second_own_line_goes_as_it_was_put_on()
{
	$said = site_keeper_second_own_line_test_said();

	foreach (site_keeper_second_own_line_test_articles() as $language => $words) {
		foreach (array('plain' => rtrim($words), 'html' => '<h2>Mill</h2><p>' . $words . '</p>') as $form => $body) {
			$texts = array('title' => 'Mill', 'body' => $body, 'summary' => 'Short.');
			$marked = ws_keeper_marked_texts($texts, $said);
			pg_assert_true($marked !== $texts, $language . ' ' . $form);
			pg_assert_contains(array('tr' => 'Yapay zekâ', 'en' => 'Written with', 'de' => 'Mit Hilfe')[$language], $marked['body']);
			pg_assert_same($texts, ws_keeper_unmarked_texts($marked, $said), $language . ' ' . $form);
			pg_assert_same($texts, ws_keeper_unmarked_texts($texts, $said), 'without the line nothing goes: ' . $language . ' ' . $form);
		}
	}

	pg_assert_same(array(), ws_keeper_unmarked_texts(array(), $said));
	pg_assert_same(array('n' => 5, 'l' => array('x')), ws_keeper_unmarked_texts(array('n' => 5, 'l' => array('x')), $said));
}

function test_site_keeper_second_own_line_every_other_sentence_is_weighed()
{
	$said = site_keeper_second_own_line_test_said();
	$words = rtrim(site_keeper_second_own_line_test_articles()['en']);
	$html = '<p>' . $words . '</p>';
	$line = 'Written with the help of AI.';

	foreach (array(
		'in the middle'            => $html . "\n<p><em>" . $line . '</em></p>' . "\n<p>More of the mill.</p>",
		'in the middle and behind' => '<p>' . $line . '</p>' . $html . "\n<p><em>" . $line . '</em></p>',
		'twice at the end'         => $html . "\n<p><em>" . $line . "</em></p>\n<p><em>" . $line . '</em></p>',
		'a word behind it'         => $html . "\n<p><em>" . $line . ' Checked.</em></p>',
		'a word before it'         => $html . "\n<p><em>Checked. " . $line . '</em></p>',
		'a word inside it'         => $html . "\n<p><em>Written and checked with the help of AI.</em></p>",
		'behind its paragraph'     => $html . "\n<p><em>" . $line . '</em></p> ok',
		'a remark behind it'       => $html . "\n<p><em>" . $line . '</em></p><!-- ok -->',
		'another tag'              => $html . "\n<p><strong>" . $line . '</strong></p>',
		'an attribute'             => $html . "\n<p><em title=\"ok\">" . $line . '</em></p>',
		'in the last paragraph'    => '<p>' . $words . ' ' . $line . '</p>',
		'its own sentence'         => $html . "\n<p><em>This article was written by an AI.</em></p>",
		'another language'         => $html . "\n<p><em>Yapay zekâ yardımıyla yazıldı.</em></p>",
		'plain in a text with tags' => $html . "\n\n" . $line,
		'plain, a word behind'     => $words . "\n\n" . $line . ' Checked.',
		'plain, in the same line'  => $words . ' ' . $line,
		'plain, one line break'    => $words . "\n" . $line,
		'plain, tags in it'        => $words . "\n\n<em>" . $line . '</em>',
		'a text too short for it'  => "<p>Soon.</p>\n<p><em>" . $line . '</em></p>',
	) as $case => $body) {
		$texts = array('title' => 'Mill', 'body' => $body);
		pg_assert_same($texts, ws_keeper_unmarked_texts($texts, $said), $case);
	}

	// The site puts it on the longest text alone.
	$marked = ws_keeper_marked_texts(array('a' => $words), $said)['a'];
	$texts = array('a' => $marked, 'b' => $words . ' And it stays so.');
	pg_assert_same($texts, ws_keeper_unmarked_texts($texts, $said), 'longest with the line alone');
	$texts = array('a' => $marked, 'b' => $words . $words);
	pg_assert_same($texts, ws_keeper_unmarked_texts($texts, $said), 'a shorter text');
}

// A new record, a new page and a publication: what is stored carries the line, what the check reads does not.
function test_site_keeper_second_own_line_of_new_articles_and_publications()
{
	$said = site_keeper_second_own_line_test_said();

	foreach (site_keeper_second_own_line_test_articles() as $language => $words) {
		$texts = array('title' => 'Mill', 'body' => '<p>' . $words . '</p>');
		$marked = ws_keeper_marked_texts($texts, $said);

		foreach (array('record_new' => 'answers', 'page_new' => 'words') as $type => $name) {
			$shown = site_keeper_second_own_line_test_shown($type, 'create', array(array('name' => 'title', 'to' => 'Mill'), array('name' => $name, 'to' => $marked), array('name' => 'publish', 'to' => true)));
			pg_assert_same($texts, $shown['fields'][$name]['after'], $type . ' ' . $language);
			pg_assert_same('Mill', $shown['fields']['title']['after']);
			pg_assert_same(true, $shown['fields']['publish']['after']);
		}

		$shown = site_keeper_second_own_line_test_shown('form', 'update', array(array('name' => 'complete', 'from' => false, 'to' => true)), $marked + array('status' => 'Live'));
		pg_assert_same($texts + array('status' => 'Live'), $shown['article'], 'its publication ' . $language);
	}

	// A kind of its own, and a field that is not shown.
	$fields = array(array('name' => 'answers', 'to' => $marked));
	pg_assert_same($marked, site_keeper_second_own_line_test_shown('product_new', 'create', $fields)['fields']['answers']['after']);
	$hidden = array(3 => array('type' => 'record_new', 'fields' => array('answers' => array('kind' => 'answers', 'changed' => true))));
	pg_assert_same($hidden, ws_keeper_unmarked_changes($hidden, array(array('id' => 3, 'record_type' => 'record_new', 'action' => 'create', 'fields' => json_encode($fields))), $said));
}

// An article on the site carries the line already: a change that keeps it says nothing new by it.
function test_site_keeper_second_own_line_of_a_change_to_an_article()
{
	$said = site_keeper_second_own_line_test_said();
	$words = site_keeper_second_own_line_test_articles()['en'];
	$was = array('title' => 'Mill', 'body' => '<p>' . $words . '</p>');
	$is = array('title' => 'Mill', 'body' => '<p>' . $words . '</p><p>It has a new wheel.</p>');
	$marked = array(ws_keeper_marked_texts($was, $said), ws_keeper_marked_texts($is, $said));

	foreach (array('form' => 'answers', 'page_text' => 'words') as $type => $name) {
		$shown = function ($from, $to) use ($type, $name) {
			return site_keeper_second_own_line_test_shown($type, 'update', array(array('name' => $name, 'from' => $from, 'to' => $to)))['fields'][$name];
		};
		$before = function ($body) use ($type) {
			return ($type === 'form') ? 'left out' : array('body' => $body);
		};
		$kept = $shown($marked[0], $marked[1]);
		pg_assert_same(array($before($was['body']), array('body' => $is['body'])), array($kept['before'], $kept['after']), $type);

		$put = $shown($was, $marked[1]);
		pg_assert_same(array('body' => $marked[1]['body']), $put['after'], 'the site did not put it there: ' . $type);

		$gone = $shown($marked[0], $is);
		pg_assert_same(array($before($marked[0]['body']), array('body' => $is['body'])), array($gone['before'], $gone['after']), 'one that takes it away is shown so: ' . $type);

		$more = array('body' => $marked[1]['body'] . ' ok') + $marked[1];
		pg_assert_same(array('body' => $more['body']), $shown($marked[0], $more)['after'], 'something behind it: ' . $type);

		// Another text than the one that carried it.
		$other = $shown($marked[0], array('title' => $marked[1]['body']) + $marked[0]);
		pg_assert_same(array('title' => $marked[1]['body']), $other['after'], $type);
	}
}

// The line stands in the text whatever the switch says by then.
function test_site_keeper_second_own_line_does_not_ask_the_switch()
{
	foreach (array('ws_keeper_unmarked_texts', 'ws_keeper_unmarked_changes', 'ws_keeper_mark_said') as $function) {
		pg_assert_same(false, strpos(pg_test_function_source($function), 'ws_keeper_mark_on('), $function);
	}
}

// Every question of the check is put together here, and its text alone is another one:
// the marks a yes is kept with are made from the stored rows.
function test_site_keeper_second_own_line_is_taken_out_of_the_question_alone()
{
	$source = pg_test_function_source('ws_keeper_second_start');
	$at = strpos($source, '$changes = ws_keeper_unmarked_changes($changes, $rows);');
	pg_assert_true($at !== false);
	pg_assert_true(strpos($source, 'ws_keeper_own_fields_listed(') < $at, 'the site\'s own values are compared with the stored text');
	pg_assert_true($at < strpos($source, 'ws_keeper_second_items('), 'the added item is made from what the check reads');
	pg_assert_true(strpos($source, 'ws_keeper_facts_given_keep($job, $rows, ') !== false, 'the mark is of the rows');
	pg_assert_contains("ws_keeper_marked_texts(\$field['to'], 'ws_keeper_mark_said')", pg_test_function_source('ws_keeper_marked_fields'), 'one sentence for both ways');
}

// An article written from the site itself and one written from the news go through the one check:
// what either question of it is handed holds the article and not the line.
function test_site_keeper_second_own_line_is_not_handed_over_on_either_path()
{
	eval('namespace PgKeeperOwnPath; class S { public static $rows = array(); public static $article = null; public static $facts = array(); public static $mark = ""; public static $kept = array(); }
		function ws_keeper_job_duty($job) { return array("text" => "Write about the mill."); }
		function ws_assist_second_ids($note) { return array(3); }
		function db_items($sql) { return (strpos($sql, "FROM ws_ai_changes") !== false) ? S::$rows : array(); }
		function ws_keeper_second_article($change) { return S::$article; }
		function ws_assist_pl_record($id) { return array(); }
		function ws_keeper_pictures_all($job, $change, $stored) { return array(); }
		function ws_keeper_design_changes($job, $ids) { return array(); }
		function ws_content_rules() { return ""; }
		function ws_keeper_facts_given($job, $rows) { return array("facts" => S::$facts, "why" => ""); }
		function ws_keeper_own_fields_listed($job, $changes) { return $changes; }
		function ws_keeper_unmarked_changes($changes, $rows) { return \ws_keeper_unmarked_changes($changes, $rows, S::$mark); }
		function ws_keeper_stood_listed($job, $changes) { return $changes; }
		function ws_keeper_own_quotes_given() { return array(); }
		function ws_keeper_own_quotes_text() { return ""; }
		function ws_keeper_names_text() { return ""; }
		function ws_keeper_facts_jobs() { return array(); }
		function ws_keeper_facts_given_keep($job, $rows) { S::$kept = $rows; return true; }
		function ws_keeper_second_items_keep() { return true; }
		function ws_assist_second_state($system, $text) { return array("text" => $text); }
		' . preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source('ws_keeper_second_start')));
	$said = site_keeper_second_own_line_test_said();
	$words = site_keeper_second_own_line_test_articles()['en'];
	$news = array(array('url' => 'https://news.example/mill', 'time' => '2026-11-03 09:00', 'dated' => true, 'fact' => 'The mill is open.', 'quote' => 'The mill is open to all.', 'sentence' => '', 'before' => ''));
	\PgKeeperOwnPath\S::$mark = $said;

	foreach (array('from the site' => array(), 'from the news' => $news) as $path => $facts) {
		foreach (array('new', 'published') as $kind) {
			foreach (array('' => false, '<p>This text was made by an AI.</p>' => true) as $own => $stays) {
				$stored = ws_keeper_marked_texts(array('title' => 'Mill', 'body' => '<p>' . $words . '</p>' . $own), $said);
				pg_assert_contains('Written with the help of AI.', $stored['body']);
				$row = ($kind === 'new')
					? array('id' => 3, 'record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'fields' => json_encode(array(array('name' => 'answers', 'to' => $stored))))
					: array('id' => 3, 'record_type' => 'form', 'action' => 'update', 'record_id' => 9, 'fields' => json_encode(array(array('name' => 'complete', 'from' => false, 'to' => true))));
				\PgKeeperOwnPath\S::$rows = array($row);
				\PgKeeperOwnPath\S::$article = ($kind === 'new') ? null : $stored;
				\PgKeeperOwnPath\S::$facts = $facts;

				foreach (array(1, 2) as $question) {
					$case = $path . ', ' . $kind . ', question ' . $question;
					$start = \PgKeeperOwnPath\ws_keeper_second_start(array('id' => $question, 'note_text' => ''), array('id' => 7, 'config' => '{}'));
					pg_assert_same('', $start['error'], $case);
					$text = (string) $start['state']['text'];
					pg_assert_contains(trim($words), $text, $case);
					pg_assert_same(false, strpos($text, 'Written with the help of AI'), $case);
					pg_assert_same($stays, strpos($text, 'made by an AI') !== false, $case);
					pg_assert_same((bool) $facts, strpos($text, 'https://news.example/mill') !== false, $case);
					pg_assert_same(array($row), \PgKeeperOwnPath\S::$kept, 'the stored row is what the mark is made from: ' . $case);
				}
			}
		}
	}
}
