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
 * The functions that still use a pattern of their own, by file: how often,
 * and why no check calls a text clean by it. Every file of the Site keeper is
 * looked at (_site_keeper_reading_all()): one that is not named here, a new
 * one too, reads through ws_keeper_reading() alone. "box" is a duty's key
 * taken off its box, for a list or a summary; "refused" a value that is
 * refused, or not offered, when the pattern does not find it whole.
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
		// refused
		'site_keeper.php'             => array('ws_site_keeper_assistant_refusal' => 1),
		// The number of a list in a link; the addresses typed, refused.
		'site_keeper_allow.php'       => array('ws_keeper_allow_duty_html' => 1, 'ws_keeper_allow_action' => 1),
		// refused
		'site_keeper_allowance.php'   => array('ws_keeper_allowance_save' => 1),
		// refused
		'site_keeper_article_wake.php' => array('ws_keeper_article_refused' => 1),
		// The first lines of the voice, for the screen.
		'site_keeper_articles.php'    => array('ws_keeper_voice_shown' => 1),
		// An article that was not read is not shown to be public, so it is not given.
		'site_keeper_articles_read.php' => array('ws_keeper_articles_plain' => 1),
		// Whether a request names the keeper: no word of the site's own is added else.
		'site_keeper_asked.php'       => array('ws_keeper_asked' => 1),
		// box
		'site_keeper_changed_told.php' => array('ws_keeper_changes_into' => 1),
		// The records a line names, in place of its words; how many a list has.
		'site_keeper_context.php'     => array('ws_keeper_pointers' => 1, 'ws_keeper_list_total' => 1),
		// refused
		'site_keeper_digest.php'      => array('ws_keeper_ready_duty' => 1),
		// A duty's name in a link.
		'site_keeper_digest_job.php'  => array('ws_keeper_digest_part_lines' => 1),
		// A time that was not read is none, and an entry without one counts as new.
		'site_keeper_feed.php'        => array('ws_keeper_feed_time' => 1),
		// Marks a row as opened before; without the mark the run looks again.
		'site_keeper_goes_on.php'     => array('ws_keeper_row_record' => 1),
		// Whom a duty names; without a name the administrators get the task.
		'site_keeper_hand_over.php'   => array('ws_keeper_hand_to' => 1),
		// refused
		'site_keeper_lacking.php'     => array('ws_keeper_lacking_apps' => 1, 'ws_keeper_lacking_give' => 1),
		// An address as it is told and written; a tool that is refused.
		'site_keeper_look_after.php'  => array('ws_keeper_look_word' => 1, 'ws_keeper_look_own' => 1, 'ws_keeper_look_mend_refused' => 1),
		// refused: a host or a picture's address that was not read is none.
		'site_keeper_news.php'        => array('ws_keeper_news_host_root' => 1, 'ws_keeper_news_pictures_may' => 1),
		// Which of two sentences refuses a record.
		'site_keeper_notebook.php'    => array('ws_keeper_note_run' => 1),
		// box
		'site_keeper_pages_changed.php' => array('ws_keeper_pages_into' => 1),
		// refused; a duty's key that is made anew.
		'site_keeper_plan_ask.php'    => array('ws_keeper_lists' => 2, 'ws_keeper_duties_input' => 1),
		// A list's name in a sentence.
		'site_keeper_plan_difference.php' => array('ws_keeper_note_text' => 1),
		// A title for a list; how the sentence of an article's end is set.
		'site_keeper_posts.php'       => array('ws_keeper_post_title' => 1, 'ws_keeper_marked_texts' => 1),
		// box
		'site_keeper_publish.php'     => array('ws_keeper_own_told' => 1),
		// box
		'site_keeper_report_made.php' => array('ws_keeper_made_into' => 1),
		// refused: a source shown on the card is a web address.
		'site_keeper_research_record.php' => array('ws_keeper_research_sources' => 1),
		// When a run's card is posted.
		'site_keeper_run_card.php'    => array('ws_keeper_card_late' => 1),
		// What a screen says is missing; box
		'site_keeper_running.php'     => array('ws_keeper_running_lack' => 1, 'ws_keeper_last_runs' => 1),
		// box; a run's closing words with the records' titles.
		'site_keeper_runs.php'        => array('ws_keeper_runs_rows_html' => 1, 'ws_keeper_run_words' => 1),
		// refused
		'site_keeper_seen.php'        => array('ws_keeper_seen_mark' => 1, 'ws_keeper_seen_save' => 1),
		// An error that was not read counts as silence, which is tried again and told.
		'site_keeper_silent.php'      => array('ws_keeper_service_answered' => 1),
		// refused: a wake without a matter or a time.
		'site_keeper_single_wakes.php' => array('ws_site_keeper_wake_matter' => 1, 'ws_site_keeper_wake_time' => 1),
		// The kind of a change in a line of a mail.
		'site_keeper_tell.php'        => array('ws_keeper_tell_changes' => 1),
		// A title in a brief.
		'site_keeper_twins.php'       => array('ws_keeper_title_cut' => 1),
		// box
		'site_keeper_worth.php'       => array('ws_keeper_worth_key' => 1),
	);
}

/**
 * The files whose readings a change of its own brings over. One of them that
 * stands in the list above is looked at.
 */
function _site_keeper_reading_not_yet()
{
	return array('assist_second.php', 'site_keeper_news_read.php', 'site_keeper_plan.php', 'site_keeper_research.php', 'site_keeper_research_check.php',
		'site_keeper_second_control.php', 'site_keeper_second_facts.php', 'site_keeper_second_try_guard.php');
}

/** Every file looked at, with the functions above. */
function _site_keeper_reading_all()
{
	$named = _site_keeper_reading_files();
	$there = array_map('basename', array_merge(glob(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper*.php'), glob(PG_FUNCTIONS_DIR . '/includes/workspace/assist_second*.php')));
	// The shared function itself.
	$there = array_diff($there, array('site_keeper_reading.php'), array_diff(_site_keeper_reading_not_yet(), array_keys($named)));

	return $named + array_fill_keys($there, array());
}

function test_site_keeper_reading_every_check_reads_that_way()
{
	pg_assert_true(count(_site_keeper_reading_all()) > 100, 'the files were found');

	foreach (_site_keeper_reading_all() as $file => $free) {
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
