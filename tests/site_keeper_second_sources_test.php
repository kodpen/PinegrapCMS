<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the source addresses and the end of a live article where the Site
 * keeper writes on it (includes/workspace/site_keeper_second_sources.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_stood.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_sources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');

/** An article of the keeper's own in both languages: body, heading word, note, a pronoun's sentence, news. */
function site_keeper_second_sources_test_articles()
{
	return array(
		array('Two brothers run the mill.', 'They open at nine.', 'Sources', 'Written with the help of AI.', 'The Miller family bought the barn.'),
		array('Değirmeni iki kardeş işletiyor.', 'Dokuzda açıyorlar.', 'Kaynaklar', 'Yapay zekâ yardımıyla yazıldı.', 'Ahırı Yılmaz ailesi satın aldı.'),
		array('Two brothers run the mill.', 'They open at nine.', 'Source', 'Written with the help of AI.', 'The Miller family bought the barn.'),
		array('Değirmeni iki kardeş işletiyor.', 'Dokuzda açıyorlar.', 'Kaynak', 'Yapay zekâ yardımıyla yazıldı.', 'Ahırı Yılmaz ailesi satın aldı.'),
	);
}

/** stood and fresh of a text that became another one; the note is the one given. */
function site_keeper_second_sources_test_split($was, $is, $note)
{
	return ws_keeper_stood_sentences($was, $is, function () use ($note) {
		return $note;
	});
}

function test_site_keeper_second_sources_lists_the_old_address_beside_a_new_one()
{
	$old = 'https://old.example/mill-1';
	$new = 'https://news.example/barn';

	foreach (array('Sources', 'Kaynaklar', 'KAYNAKÇA', 'Source', 'Kaynak', 'Quelle', 'Источник') as $word) {
		$forms = array(
			array('<p>A.</p><p>' . $word . ': ' . $old . '</p>', '<p>A.</p><p>B.</p><p>' . $word . ': ' . $old . ', ' . $new . '</p>'),
			array('<p>A.</p><p>' . $word . ': <a href="' . $old . '">Mill news</a></p>', '<p>A.</p><p>B.</p><p>' . $word . ': <a href="' . $old . '">Mill news</a> <a href="' . $new . '">Barn</a></p>'),
			array("A.\n\n" . $word . ":\n" . $old, "A.\n\nB.\n\n" . $word . ":\n" . $old . "\n" . $new),
			// Moved into a list.
			array('<p>A.</p><p>' . $word . ': ' . $old . '</p>', '<p>A.</p><p>B.</p><h2>' . $word . '</h2><ul><li>' . $old . '</li><li>' . $new . '</li></ul>'),
			// A line of sources of its own after the old one, and news that says the word.
			array('<p>A.</p><p>' . $word . ': ' . $old . '</p>', '<p>A.</p><p>' . $word . ': ' . $old . '</p><p>B, say ' . $word . ' at the council.</p><p>' . $word . ': ' . $new . '</p>'),
		);

		foreach ($forms as $at => $form) {
			pg_assert_same(array('kept' => array($old), 'gone' => array()), ws_keeper_sources_compared($form[0], $form[1]), $word . ' ' . $at);
			pg_assert_same(array('body' => array($old)), ws_keeper_sources_of(array('title' => 'Mill', 'body' => $form[0]), array('title' => 'Mill', 'body' => $form[1]), 'kept'), $word . ' ' . $at);
		}
	}
}

// One letter, a sign at its end, another beginning: another address, and the old one is gone.
function test_site_keeper_second_sources_letter_for_letter()
{
	$old = 'https://old.example/mill-1';
	$was = '<p>A.</p><p>Sources: <a href="' . $old . '">' . $old . '</a></p>';

	foreach (array('https://old.example/mill-2', 'https://old.example/mill-1/', 'https://old.example/Mill-1', 'http://old.example/mill-1', 'https://www.old.example/mill-1', 'https://old.example/mill-1?a=1') as $other) {
		// Its words may still say the old one.
		$is = '<p>A.</p><p>Sources: <a href="' . $other . '">' . $old . '</a></p>';
		pg_assert_same(array('kept' => array(), 'gone' => array($old)), ws_keeper_sources_compared($was, $is), $other);
	}

	foreach (array(
		'no line'         => '<p>A.</p>',
		'in a comment'    => '<p>A.</p><p>Sources: <!-- ' . $old . ' --></p>',
		'in an attribute' => '<p>A.</p><p title="' . $old . '">Sources:</p>',
		'the body alone'  => '<p>A, <a href="' . $old . '">here</a>.</p><p>Sources: https://news.example/barn</p>',
	) as $case => $is) {
		pg_assert_same(array($old), ws_keeper_sources_compared($was, $is)['gone'], $case);
	}

	pg_assert_same(array('https://old.example/?a=1&b=2'), ws_keeper_sources_compared('<p>Sources: <a href="https://old.example/?a=1&amp;b=2">x</a></p>', '<p>Sources: <a href="https://old.example/?a=1&#38;b=2">x</a></p>')['kept'], 'the same address written with another entity');
}

function test_site_keeper_second_sources_that_cannot_be_read_are_gone()
{
	$was = '<p>A.</p><p>Sources: https://old.example/mill</p>';
	pg_assert_same(array(''), ws_keeper_sources_compared($was, $was . "\xFF")['gone']);
	pg_assert_same(array(''), ws_keeper_sources_compared($was . "\xFF", $was)['gone']);
	pg_assert_same(array(''), ws_keeper_sources_compared($was, null)['gone']);

	// Without sources before there is nothing to take away, and a field the change leaves alone stays.
	pg_assert_same(array('kept' => array(), 'gone' => array()), ws_keeper_sources_compared('<p>A.</p>', '<p>A.</p><p>Sources: https://news.example/barn</p>'));
	pg_assert_same(array(), ws_keeper_sources_of(array('body' => $was, 'summary' => 'A.'), array('summary' => 'B.'), 'gone'));
	pg_assert_same(array(), ws_keeper_sources_of(null, array('body' => 'A.'), 'gone'));
}

// A later field that says the word hides no source of the one before it.
function test_site_keeper_second_sources_field_by_field()
{
	$from = array('body' => '<p>Kaynaklar: https://old.example/mill</p>', 'tags' => 'su, kaynaklar');
	pg_assert_same(array('body' => array('https://old.example/mill')), ws_keeper_sources_of($from, array('body' => '<p>Kaynaklar:</p>', 'tags' => 'su, kaynaklar'), 'gone'));

	// So does news after the line of sources that says it.
	$was = '<p>Sources: https://old.example/mill</p><p>The barn is sold, say sources at the council.</p>';
	pg_assert_same(array('https://old.example/mill'), ws_keeper_sources_compared($was, '<p>The barn is sold, say sources at the council.</p>')['gone']);

	// No line of sources: what follows the word counts, and it may stand anywhere.
	$was = '<p>It is old, say sources (https://old.example/mill).</p>';
	pg_assert_same(array('kept' => array('https://old.example/mill'), 'gone' => array()), ws_keeper_sources_compared($was, $was . '<p>Sources: https://news.example/barn</p>'));
}

function test_site_keeper_second_sources_the_end_stays_old_after_news()
{
	foreach (site_keeper_second_sources_test_articles() as $case) {
		list($one, $two, $word, $note, $news) = $case;
		$old = 'https://old.example/mill';
		$body = '<p>' . $one . ' ' . $two . '</p>';
		$marked = '<p><em>' . $note . '</em></p>';
		$lines = array(
			'an address'      => '<p>' . $word . ': ' . $old . '</p>',
			'a named link'    => '<p><strong>' . $word . ':</strong> <a href="' . $old . '">Mill &amp; News</a></p>',
			'under a heading' => '<h2>' . $word . '</h2><ul><li><a href="' . $old . '">' . $old . '</a></li></ul>',
			'a word and list' => '<p>' . $word . '</p><ul><li>' . $old . '</li><li>https://old.example/2</li></ul>',
		);

		foreach ($lines as $name => $line) {
			foreach (array('<p>' . $news . '</p>', '<h2>' . $news . '</h2><p>' . $news . '</p>') as $new) {
				$found = site_keeper_second_sources_test_split($body . $line . $marked, $body . $new . $line . $marked, $note);
				pg_assert_same(array($news), array_values(array_unique($found['fresh'])), $name);
				pg_assert_contains('<em>' . $note . '</em>', implode("\n", $found['stood']), $name);
				pg_assert_contains($old, implode("\n", $found['stood']), $name);
			}
		}

		// The note alone, and both in a text without tags.
		pg_assert_same(array($news), site_keeper_second_sources_test_split($body . $marked, $body . '<p>' . $news . '</p>' . $marked, $note)['fresh']);
		$plain = $one . ' ' . $two;
		pg_assert_same(array($news), site_keeper_second_sources_test_split($plain . "\n\n" . $word . ': ' . $old . "\n\n" . $note, $plain . "\n\n" . $news . "\n\n" . $word . ': ' . $old . "\n\n" . $note, $note)['fresh']);

		// A new address in a list of its own line leaves the one after it old; one on the old line makes that line new, the note stays.
		$list = '<p>' . $word . '</p><ul><li>' . $old . '</li></ul>';
		$with = '<p>' . $word . '</p><ul><li>https://news.example/barn</li><li>' . $old . '</li></ul>';
		pg_assert_same(array($news, 'https://news.example/barn'), site_keeper_second_sources_test_split($body . $list . $marked, $body . '<p>' . $news . '</p>' . $with . $marked, $note)['fresh']);
		$line = '<p>' . $word . ': ' . $old . '</p>';
		$with = $word . ': ' . $old . ', https://news.example/barn';
		pg_assert_same(array($news, $with), site_keeper_second_sources_test_split($body . $line . $marked, $body . '<p>' . $news . '</p><p>' . $with . '</p>' . $marked, $note)['fresh']);
	}
}

// Whatever the change adds to the end is as new as it is anywhere else.
function test_site_keeper_second_sources_the_end_is_no_door()
{
	foreach (site_keeper_second_sources_test_articles() as $case) {
		list($one, $two, $word, $note, $news) = $case;
		$old = 'https://old.example/mill';
		$body = '<p>' . $one . '</p>';
		$line = '<p>' . $word . ': ' . $old . '</p>';
		$marked = '<p><em>' . $note . '</em></p>';
		$was = $body . $line . $marked;
		$cases = array(
			'on the line of sources'  => '<p>' . $word . ': ' . $old . ' ' . $news . '</p>' . $marked,
			'before its address'      => '<p>' . $word . ': ' . $news . ' ' . $old . '</p>' . $marked,
			'as the name of a link'   => '<p>' . $word . ': <a href="' . $old . '">' . $news . '</a></p>' . $marked,
			'between the two'         => $line . '<p>' . $news . '</p>' . $marked,
			'after the note'          => $line . $marked . '<p>' . $news . '</p>',
			'in the note'             => $line . '<p><em>' . $note . ' ' . $news . '</em></p>',
			'beside the note'         => $line . '<p><em>' . $note . '</em> ' . $news . '</p>',
			'a heading of its own'    => '<h2>' . $news . '</h2>' . $line . $marked,
		);

		foreach ($cases as $name => $end) {
			$found = site_keeper_second_sources_test_split($was, $body . $end, $note);
			pg_assert_contains($news, implode("\n", $found['fresh']), $name);
			pg_assert_same(false, strpos(implode("\n", $found['stood']), $news), $name);
		}

		// A note or a line of sources that did not stand there is new.
		pg_assert_same(array($news, $word . ': ' . $old, '<em>' . $note . '</em>'), site_keeper_second_sources_test_split($body, $body . '<p>' . $news . '</p>' . $line . $marked, $note)['fresh']);

		// Another note is not the site's.
		pg_assert_same(array($news, '<em>' . $note . '</em>'), site_keeper_second_sources_test_split($body . $marked, $body . '<p>' . $news . '</p>' . $marked, 'Another note.')['fresh']);

		// An old sentence after the line of sources still hangs on what stands before the line.
		$late = '<p>' . $two . '</p>';
		pg_assert_same(array($news, $two), site_keeper_second_sources_test_split($body . $line . $late, $body . '<p>' . $news . '</p>' . $line . $late, $note)['fresh']);

		// A sentence ends the line of sources: a link in a later paragraph is a sentence like the rest.
		$linked = '<a href="https://old.example/2">' . $two . '</a>';
		$later = $line . '<p>' . $one . ' Ok.</p>';
		pg_assert_contains($linked, implode("\n", site_keeper_second_sources_test_split($body . $later . '<p>' . $linked . '</p>', $body . $later . '<p>' . $news . '</p><p>' . $linked . '</p>', $note)['fresh']));

		// Nor does the word make a sentence a line of sources.
		foreach (array($word . ' ' . $two, $word . ': ' . $two . ' ' . $old, $word . ', 1890: ' . $old) as $said) {
			pg_assert_contains($said, implode(' ', site_keeper_second_sources_test_split($body . '<p>' . $said . '</p>', $body . '<p>' . $news . '</p><p>' . $said . '</p>', $note)['fresh']));
		}

		// A paragraph that is a link stays a sentence where no line of sources stands before it.
		$link = '<a href="' . $old . '">' . $two . '</a>';
		pg_assert_same(array($news, $link), site_keeper_second_sources_test_split($body . '<p>' . $link . '</p>' . $line, $body . '<p>' . $news . '</p><p>' . $link . '</p>' . $line, $note)['fresh']);
	}
}

// Without sources and note every answer is what it was.
function test_site_keeper_second_sources_an_article_without_them()
{
	foreach (site_keeper_second_sources_test_articles() as $case) {
		list($one, $two, , $note, $news) = $case;
		$was = '<p>' . $one . '</p><p>' . $two . '</p>';
		$is = '<p>' . $one . '</p><p>' . $news . '</p><p>' . $two . '</p>';
		pg_assert_same(array('stood' => array($one), 'linked' => array(), 'spelled' => array(), 'fresh' => array($news, $two)), site_keeper_second_sources_test_split($was, $is, $note));
		pg_assert_same(array('stood' => array($one, $two), 'linked' => array(), 'spelled' => array(), 'fresh' => array($news)), site_keeper_second_sources_test_split($was, $was . '<p>' . $news . '</p>', $note));
		pg_assert_same(array(), ws_keeper_sources_of(array('body' => $was), array('body' => $is), 'kept'));
		pg_assert_same(array(), ws_keeper_sources_of(array('body' => $was), array('body' => $is), 'gone'));
	}
}

// An old address is no source of a new sentence, and nothing in the list says it was read.
function test_site_keeper_second_sources_help_no_new_sentence()
{
	$rule = implode("\n", ws_keeper_sources_rules());
	pg_assert_contains('Such an address is no source of a new sentence, wherever it stands: a new sentence needs a quote of an address this run read', $rule);
	$change = array('type' => 'form', 'action' => 'update', 'id' => 5, 'fields' => array('answers' => array('kind' => 'answers', 'before' => 'x', 'after' => array('body' => '<p>New.</p><p>Sources: https://old.example/mill</p>'))));
	$facts = array(array('url' => 'https://news.example/a', 'time' => '', 'dated' => false, 'fact' => 'x', 'quote' => 'x', 'sentence' => '', 'before' => ''));
	$without = ws_keeper_second_text(array('text' => 'Write.'), '', array(), array('aaaaaa' => $change), $facts);
	pg_assert_same(false, strpos($without, WS_KEEPER_SOURCES_KEY));
	$with = ws_keeper_second_text(array('text' => 'Write.'), '', array(), array('aaaaaa' => $change + array(WS_KEEPER_SOURCES_KEY => array('body' => array('https://old.example/mill')))), $facts);
	pg_assert_contains($rule, $with);
	// Among the addresses with a quote it is not.
	pg_assert_same(1, preg_match_all('~^Address:.*$~m', $with, $read));
	pg_assert_contains('https://news.example/a', $read[0][0]);

	// The added item lists those it still holds.
	$control = ws_keeper_second_control($change + array(WS_KEEPER_SOURCES_KEY => array('body' => array('https://old.example/mill', 'https://old.example/none'))));
	pg_assert_same(array('body' => array('https://old.example/mill')), $control[WS_KEEPER_SOURCES_KEY] ?? null);
}

// A heading for one source is one where it begins a line or a paragraph, and only there.
function test_site_keeper_second_sources_under_a_heading_for_one()
{
	$old = 'https://old.example/mill';
	$new = 'https://news.example/barn';

	foreach (explode('|', WS_KEEPER_SOURCES_HEADS_ONE . '|' . WS_KEEPER_SOURCES_HEADS) as $word) {
		foreach (array('<p>' . $word . ': ' . $old . '</p>', '<h2>' . $word . '</h2><p><a href="' . $old . '">Mill</a></p>', '<p>A.</p><p><strong>' . $word . '</strong>: ' . $old . '</p>', "A.\n" . $word . ': ' . $old) as $was) {
			pg_assert_same(array('kept' => array($old), 'gone' => array()), ws_keeper_sources_compared($was, $was), $was);
			pg_assert_same(array($old), ws_keeper_sources_compared($was, str_replace($old, $new, $was))['gone'], $was);
			pg_assert_same(array($old), ws_keeper_sources_compared($was, '<p>A (' . $old . ').</p><p>' . $word . ': ' . $new . '</p>')['gone'], 'in the body it is no source: ' . $was);
		}

		// One heading may become the other, or stand beside it.
		foreach (array('<p>Sources: ' . $old . ', ' . $new . '</p>', '<p>Source: ' . $old . '</p><p>Sources: ' . $new . '</p>') as $is) {
			pg_assert_same(array('kept' => array($old), 'gone' => array()), ws_keeper_sources_compared('<p>' . $word . ': ' . $old . '</p>', $is), $word . ' ' . $is);
		}

		pg_assert_same(array('head', 'head', 'head', ''), array_map('ws_keeper_sources_line', array($word, $word . ': ' . $old, '<strong>' . $word . ':</strong> <a href="' . $old . '">Mill</a>', $word . 'x: ' . $old)), $word);
	}

	foreach (array('<p>The source: ' . $old . '</p>', '<p>Source of the news is ' . $old . '</p>', '<p>A <b>source</b>: ' . $old . '</p>', '<p>Resource: ' . $old . '</p>') as $was) {
		pg_assert_same(array('kept' => array(), 'gone' => array()), ws_keeper_sources_compared($was, '<p>A.</p>'), $was);
		pg_assert_same('', ws_keeper_sources_line(strip_tags($was)), $was);
	}
}

/** The refusal and the hold with the site made up: the record, its address and the run's own config. */
function site_keeper_second_sources_test_site($body, $more = array())
{
	if (!function_exists('PgKeeperSources\ws_keeper_sources_refused')) {
		$strip = function ($name) {
			return preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_source($name));
		};
		eval('namespace PgKeeperSources; class S { public static $body = ""; public static $url = ""; public static $gate = ""; public static $config = array(); public static $log = array(); }
			function ws_change_record($type, $id) { return array("__answers" => array("title" => "Mill", "body" => S::$body)); }
			function ws_keeper_look_address($change, $kind) { return array("url" => S::$url, "why" => ""); }
			function ws_assist_gate($job, $type, $action, $id, $fields) { return S::$gate; }
			function ws_assist_config_change($id, $change) { S::$config = $change(S::$config); return S::$config; }
			function ws_assist_log($id, $kind, $values) { S::$log[] = $values; }
			' . $strip('ws_keeper_sources_read') . $strip('ws_keeper_sources_held') . $strip('ws_keeper_sources_refused'));
	}

	\PgKeeperSources\S::$body = $body;
	\PgKeeperSources\S::$url = $more['url'] ?? 'https://site.example/mill';
	\PgKeeperSources\S::$gate = $more['gate'] ?? 'apply';
	\PgKeeperSources\S::$config = array();
	\PgKeeperSources\S::$log = array();
}

// Back to the writer once with the address, then it waits; it is never written by itself.
function test_site_keeper_second_sources_taken_away_goes_back_once_and_waits()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
	$old = 'https://old.example/mill';
	$was = '<p>A.</p><p>Kaynaklar: ' . $old . '</p>';
	$call = function ($body, $id = 9) {
		return array('type' => 'form', 'action' => 'update', 'id' => $id, 'fields' => json_encode(array('answers' => array('body' => $body))));
	};
	$row = function ($body) use ($was) {
		return array('id' => 3, 'record_type' => 'form', 'action' => 'update', 'record_id' => 9, 'fields' => json_encode(array(array('name' => 'answers', 'from' => array('body' => $was), 'to' => array('body' => $body)))));
	};
	$job = array('id' => 7);
	$without = '<p>A.</p><p>B.</p><p>Kaynaklar: https://news.example/barn</p>';
	$with = '<p>A.</p><p>B.</p><p>Kaynaklar: ' . $old . ', https://news.example/barn</p>';

	site_keeper_second_sources_test_site($was);
	$said = \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $call($without));
	pg_assert_contains($old, $said);
	pg_assert_contains('stay where they are', $said);
	pg_assert_same(array(array('why' => 'source_gone', 'what' => $old)), \PgKeeperSources\S::$log);
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $call($without)), 'the second time');
	pg_assert_contains($old, \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $call($without, 10)), 'another article');
	pg_assert_same('source_gone', \PgKeeperSources\ws_keeper_sources_held($row($without)));
	pg_assert_same('source_gone', \PgKeeperSources\ws_keeper_sources_held($row($without)), 'however often it is looked at');

	site_keeper_second_sources_test_site($was);
	$chain = array('chain' => json_encode(array(array('type' => 'form', 'action' => 'update', 'id' => 9, 'fields' => array('answers' => array('body' => $without))))));
	pg_assert_contains($old, \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $chain), 'in a chain');

	// A text that cannot be read counts as one without it.
	site_keeper_second_sources_test_site($was . "\xFF");
	pg_assert_contains('could not be read', \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $call($with)));

	// With the address, and where nothing of it is on the site or the run only proposes, nothing is said.
	site_keeper_second_sources_test_site($was);
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $call($with)));
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_held($row($with)));
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', array('action' => 'create') + $call($without)));
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_refused($job, 'read_record', $call($without)));
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_held(array('action' => 'create') + $row($without)));
	site_keeper_second_sources_test_site($was, array('url' => ''));
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $call($without)));
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_held($row($without)));
	site_keeper_second_sources_test_site($was, array('gate' => 'propose'));
	pg_assert_same('', \PgKeeperSources\ws_keeper_sources_refused($job, 'propose_change', $call($without)));
	pg_assert_same(array(), \PgKeeperSources\S::$config);
}

function test_site_keeper_second_sources_is_asked_at_both_doors()
{
	pg_assert_contains('$gone = ws_keeper_sources_refused($job, $name, (array) $args);', pg_test_function_source('ws_keeper_call_refused'));
	pg_assert_contains('ws_keeper_sources_held($change)', pg_test_function_source('ws_keeper_held_more'));
	pg_assert_true(ws_keeper_why_said('source_gone') !== '');
	$writer = ws_keeper_stood_writer(array('areas' => array('records' => 'apply')));
	pg_assert_contains('its end is before them, after the last paragraph', $writer);
	pg_assert_contains('The sources that stand in an article stay where they are', $writer);
}
