<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a check of the Site keeper reads a text by a pattern
 * (includes/workspace/site_keeper_reading.php): what a pattern could not read
 * is never clean, and every reading that decides goes that way.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

/**
 * The check files whose deciding readings all go through ws_keeper_reading(),
 * each with the functions that still use a pattern of their own: how often,
 * and why it decides nothing. A file joins the list with the change that
 * brings its readings over.
 */
function _site_keeper_reading_files()
{
	return array(
		'site_keeper_research.php'    => array(),
		'site_keeper_research_run.php' => array(),
		'site_keeper_research_check.php' => array(),
		'site_keeper_second_facts.php' => array(),
		'site_keeper_news_read.php'   => array(),
		'site_keeper_sentences.php'   => array(),
		'site_keeper_plan.php'        => array(),
		'site_keeper_second_try.php'  => array(),
		'site_keeper_second_try_guard.php' => array(),
		// Folds the spaces of a reason; without it a person reads "No reason given."
		'site_keeper_second_control.php' => array('ws_keeper_second_verdicts' => 1),
		'assist_second.php'           => array(),
		'site_keeper_before.php'      => array(),
		// Takes the number off a refusal's line, for the sentence a run gets.
		'site_keeper_after_web.php'   => array('ws_keeper_after_web_stays_said' => 1),
		'site_keeper_customers.php'   => array(),
		// Asks whether a text's letters are whole; on any other answer they are mended.
		'site_keeper_proof.php'       => array('ws_keeper_letters_whole' => 1),
		'site_keeper_shown.php'       => array(),
		'memory_secrets.php'          => array(),
		'site_keeper_brief_apart.php' => array(),
		'site_keeper_page.php'        => array(),
		'site_keeper_pictures.php'    => array(),
		'site_keeper_second_names.php'=> array(),
		'site_keeper_whose_words.php' => array(),
		'site_keeper_article_fields.php'=> array(),
		'site_keeper_alone_list.php'  => array(),
		'site_keeper_guards.php'      => array(),
		// Checks the name of a setting; one it cannot read is refused.
		'site_keeper_second.php'      => array('ws_keeper_second_save' => 1),
		'site_keeper_words.php'       => array(),
		// Whether a value holds words: one it cannot read does, and waits.
		'site_keeper_last_hand.php'   => array('ws_keeper_words_in' => 2),
		'site_keeper_photo.php'       => array(),
	);
}

function test_site_keeper_reading_every_check_reads_that_way()
{
	foreach (_site_keeper_reading_files() as $file => $free) {
		$own = array();
		$in = '';
		$waits = false;

		foreach (pg_test_source_tokens(substr((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), 5)) as $token) {
			if (is_array($token) && ($token[0] === T_FUNCTION)) {
				$waits = true;
			} elseif ($token === '(') {
				$waits = false;
			} elseif (is_array($token) && ($token[0] !== T_WHITESPACE)) {
				if ($waits && ($token[0] === T_STRING)) {
					$in = $token[1];
				}

				// In a name with a "\" before it and in a callable's string too.
				if (in_array($token[0], array(T_STRING, T_CONSTANT_ENCAPSED_STRING), true) || (strpos($token[1], '\\') === 0)) {
					$name = strtolower(trim($token[1], '\'"\\'));

					if (preg_match('/^(?:preg_(?!quote|last_error)|mb_ereg)/', $name) && function_exists($name)) {
						$own[$in] = ($own[$in] ?? 0) + 1;
					}
				}
			}
		}

		pg_assert_same($free, $own, $file . ': a reading that decides goes through ws_keeper_reading()');
	}
}

function test_site_keeper_reading_a_text_read_to_its_end()
{
	$read = null;
	pg_assert_same(array('b2', '2'), ws_keeper_reading('match', '/b(\d)/', 'a1 b2 b3', $read));
	pg_assert_same(array(array('b3', 6)), ws_keeper_reading('match', '/b\d/', 'a1 b2 b3', $read, PREG_OFFSET_CAPTURE, 5));
	pg_assert_same(array(), ws_keeper_reading('match', '/c/', 'a1 b2', $read));
	pg_assert_same(array(array('a1', '1'), array('b2', '2')), ws_keeper_reading('all', '/[ab](\d)/', 'a1 b2', $read));
	pg_assert_same(array(array(array('b2', 3))), ws_keeper_reading('all', '/b\d/', 'a1 b2', $read, PREG_OFFSET_CAPTURE));
	pg_assert_same(array(), ws_keeper_reading('all', '/c/', 'a1 b2', $read), 'nothing found is empty');
	pg_assert_same(array('a', 'b'), ws_keeper_reading('split', '/,/', 'a,,b', $read, PREG_SPLIT_NO_EMPTY));
	pg_assert_same('a- b-', ws_keeper_reading('replace', '/\d/', 'a1 b2', $read, '-'));
	pg_assert_same('a2 b3', ws_keeper_reading('replace', '/\d/', 'a1 b2', $read, function ($match) {
		return (string) ($match[0] + 1);
	}));
	pg_assert_same(true, $read);
}

function test_site_keeper_reading_a_text_not_read_is_not_clean()
{
	$ways = array('match' => 0, 'all' => 0, 'split' => 0, 'replace' => '-');
	$none = array('match' => array(), 'all' => array(), 'split' => array(), 'replace' => '');

	foreach ($ways as $how => $more) {
		$read = null;
		$out = pg_test_patterns_stopped(function () use ($how, $more, &$read) {
			return ws_keeper_reading($how, '/(?:a|b)+c/', 'c abababab c', $read, $more);
		});
		pg_assert_same(array($none[$how], false), array($out, $read), $how . ' stopped half way');

		ws_keeper_reading($how, '/a/', 'a', $read, $more);
		pg_assert_same(false, $read, $how . ': a later reading does not make up for it');

		$read = true;
		pg_assert_same($none[$how], ws_keeper_reading($how, '/a/u', "a \xC3", $read, $more), $how . ' of a broken text');
		pg_assert_same(false, $read, $how . ' of a broken text');
	}

	$read = true;
	pg_assert_same(array(), ws_keeper_reading('other', '/a/', 'a', $read));
	pg_assert_same(false, $read, 'an unknown way reads nothing');
}

/** The checks of the after the web right that read by a pattern, on rows of the test's own. */
function _site_keeper_reading_after_web($name, $value)
{
	if (!function_exists('PgKeeperReadingTest\ws_keeper_page_rows')) {
		eval('namespace PgKeeperReadingTest; class S { public static $page; } function db_item($sql) { return S::$page; }
			function pg_link_resolve_env() { return array("host" => "shop.example"); } function pg_link_parse($link, $site) { return array("result" => ($link[0] === "/") ? null : array("class" => "external")); } '
			. pg_test_function_text('includes/workspace/site_keeper_after_web.php', 'ws_keeper_page_rows') . pg_test_function_text('includes/workspace/site_keeper_after_web.php', 'ws_keeper_after_web_files')
			. preg_replace('/^\s*require_once\(.*$/m', '', pg_test_function_text('includes/workspace/site_keeper_after_web.php', 'ws_keeper_after_web_links')));
	}

	if ($name === 'files') {
		return \PgKeeperReadingTest\ws_keeper_after_web_files($value);
	}

	if ($name === 'links') {
		return \PgKeeperReadingTest\ws_keeper_after_web_links($value, array('https://news.example/a'));
	}

	\PgKeeperReadingTest\S::$page = $value;

	return \PgKeeperReadingTest\ws_keeper_page_rows(5);
}

function test_site_keeper_reading_the_right_waits_for_an_unread_text()
{
	pg_assert_same(true, _site_keeper_reading_after_web('files', array('m1', 'p12')), 'read, they are the job\'s own');
	pg_assert_same(false, _site_keeper_reading_after_web('files', array('m0')));
	pg_assert_same(false, pg_test_patterns_stopped(function () {
		return _site_keeper_reading_after_web('files', array('m1', 'p12'));
	}), 'not read, they are not');

	pg_assert_same(false, _site_keeper_reading_after_web('links', '[x](https://other.example/)'));

	foreach (array('<p>Tea</p>', '<a href="/tea">Tea</a> [x](https://news.example/a)') as $text) {
		pg_assert_same(true, _site_keeper_reading_after_web('links', $text), 'read: ' . $text);
		pg_assert_same(false, pg_test_patterns_stopped(function () use ($text) {
			return _site_keeper_reading_after_web('links', $text);
		}), 'not read: ' . $text);
	}
}

function test_site_keeper_reading_a_page_keeps_its_mark_however_much_is_read()
{
	$page = array('page_id' => 5, 'page_title' => 'Tea', 'page_folder' => 3, 'page_timestamp' => 1, 'page_user' => 2, 'page_notes_at' => 0, 'seo_score' => 9);
	$counted = array('page_folder' => 4, 'page_timestamp' => 7, 'page_user' => 8, 'page_notes_at' => 9, 'seo_score' => 1) + $page;
	$mark = _site_keeper_reading_after_web('rows', $page);
	pg_assert_same($mark, _site_keeper_reading_after_web('rows', $counted), 'what the site counts does not change it');
	pg_assert_true($mark !== _site_keeper_reading_after_web('rows', array('page_title' => 'Tea 2') + $page), 'a person\'s change does');
	pg_assert_true($mark !== _site_keeper_reading_after_web('rows', array('page_users' => 1) + $page), 'nor is a like name left out');
	pg_assert_same($mark, pg_test_patterns_stopped(function () use ($counted) {
		return _site_keeper_reading_after_web('rows', $counted);
	}));
}
