<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mark of a job that reads the translation store
 * (includes/workspace/outside_words.php): a form record's text is words from
 * outside whichever tool gives it, the team's own texts are not.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

// The job's own tool code; its record, its gate and what a tool answers are played.
function workspace_outside_words_translations_load()
{
	if (function_exists('PgTestOutsideTr\\ws_assist_tool_run')) {
		return;
	}

	$own = '
		class S { public static $marks = array(), $answer = array(), $keeper = false, $own = false, $asked = false; }

		function ws_assist_job($id) { return array("id" => 1, "actor_id" => 1, "node_id" => "d_a", "config" => "{}", "trial" => 0); }
		function ws_keeper_job_is($job) { return S::$keeper; }
		function pg_user_id_is_keeper($id) { return S::$keeper; }
		function ws_keeper_call_refused() { return ""; }
		function ws_keeper_after_web_articles() { return null; }
		function ws_keeper_after_web_reads() { return false; }
		function ws_keeper_own_opened($job, $name, $args) { return S::$own && ($name === "read_record"); }
		function ws_keeper_site_read($job, $name, &$args) { return false; }
		function ws_keeper_posts_judged() { return false; }
		function ws_keeper_words_asked($job) { return S::$asked; }
		function ws_outside_words_missing() { return false; }
		function ws_outside_words_mark($job) { S::$marks[] = "mark"; }
		function ws_assist_told_reads() { return array(); }
		function ws_assist_told_keep() {}
		function ws_assist_log() {}
		function ws_assist_tr_languages() { return array("de" => "German"); }
		function ws_assist_tr_tool_args($args) { return array("error" => "stop"); }
		function ws_assist_reading_run() { S::$marks[] = "read"; return S::$answer; }
	';
	$code = implode("\n", pg_test_functions_followed(array('ws_assist_tool_run'), $own));

	eval('namespace PgTestOutsideTr;' . $own . $code);
}

/**
 * What happened, in order, when a job called a tool: read, mark.
 *
 * @param string $name
 * @param array  $args
 * @param array  $answer the reader's
 * @param array  $keeper keeper, own, asked: a job of the Site keeper's
 * @return array
 */
function workspace_outside_words_translations_call($name, $args, $answer = array(), $keeper = array())
{
	workspace_outside_words_translations_load();
	\PgTestOutsideTr\S::$marks = array();
	\PgTestOutsideTr\S::$answer = $answer;

	foreach (array('keeper', 'own', 'asked') as $what) {
		\PgTestOutsideTr\S::$$what = !empty($keeper[$what]);
	}

	$state = array();
	$told = \PgTestOutsideTr\ws_assist_tool_run(array('id' => 1, 'assist_job_id' => 1), $state, $name, $args);
	pg_assert_same(($name === 'write_translation') ? array('error' => 'stop') : $answer, $told, 'the answer is given as it came');

	return \PgTestOutsideTr\S::$marks;
}

function workspace_outside_words_translations_answer($types)
{
	return array('kind' => 'translation_strings', 'read' => array('has_more' => false, 'data' => array_map(function ($type) {
		return array('id' => 1, 'source_text' => 'Hello', 'text' => null, 'where' => array('owner' => 'x', 'owner_type' => $type, 'from_record' => ($type === 'form_records'), 'field' => 'text', 'before' => '', 'after' => ''), 'previous' => array('text' => '', 'translation' => ''));
	}, $types)));
}

function test_workspace_outside_words_translations_of_a_record_mark_the_job()
{
	$args = array('kind' => 'translation_strings', 'language' => 'de');

	pg_assert_same(array('read', 'mark'), workspace_outside_words_translations_call('read_module', $args, workspace_outside_words_translations_answer(array('page', 'form_records'))), 'marked before the answer is given');
	pg_assert_same(array('read'), workspace_outside_words_translations_call('read_module', $args, workspace_outside_words_translations_answer(array('page', 'page_seo', 'shared', 'menu', 'product'))), 'the team\'s own texts');
	pg_assert_same(array('read'), workspace_outside_words_translations_call('read_module', $args, workspace_outside_words_translations_answer(array())), 'no text');
	pg_assert_same(array('read'), workspace_outside_words_translations_call('read_module', $args, array('error' => 'A language is needed.')));
	pg_assert_same(array('mark', 'read'), workspace_outside_words_translations_call('read_module', array('kind' => 'translation_updates'), array('kind' => 'translation_updates', 'read' => array('data' => array()))));
}

function test_workspace_outside_words_translations_a_record_written_is_a_record_read()
{
	$call = array('id' => 5, 'language' => 'de', 'texts' => array(1 => 'Hallo'));

	pg_assert_same(array('mark'), workspace_outside_words_translations_call('write_translation', array('type' => 'form') + $call));
	pg_assert_same(array(), workspace_outside_words_translations_call('write_translation', array('type' => 'page') + $call));
	pg_assert_same(array(), workspace_outside_words_translations_call('write_translation', array('type' => 'form') + $call, array(), array('keeper' => true, 'own' => true)), 'the keeper\'s own draft, as when it is read');
	pg_assert_same(array('mark'), workspace_outside_words_translations_call('write_translation', array('type' => 'form') + $call, array(), array('keeper' => true)));
}

// A run of the Site keeper whose words are asked is marked with its line in the log (ws_keeper_whose_words_given()).
function test_workspace_outside_words_translations_of_the_keeper()
{
	$answer = workspace_outside_words_translations_answer(array('form_records'));
	$args = array('kind' => 'translation_strings');

	pg_assert_same(array('read'), workspace_outside_words_translations_call('read_module', $args, $answer, array('keeper' => true, 'asked' => true)));
	pg_assert_same(array('read', 'mark'), workspace_outside_words_translations_call('read_module', $args, $answer, array('keeper' => true)));
	pg_assert_same('translation_strings:0', ws_keeper_words_unsigned_read('read_module', $args, $answer));
}

function test_workspace_outside_words_translations_what_an_answer_holds()
{
	$given = function ($types, $kind = 'translation_strings') {
		return ws_outside_words_given('read_module', array('kind' => $kind), is_array($types) ? workspace_outside_words_translations_answer($types) : $types);
	};

	pg_assert_true($given(array('form_records')));
	pg_assert_true($given(array('page', ''), ' Translation_Strings '), 'a text nobody is known to use');
	pg_assert_true($given(array('a_new_type')));
	pg_assert_true($given(null), 'an answer that cannot be told');
	pg_assert_true(ws_outside_words_given('read_module', array('kind' => 'translation_strings'), array('read' => array('data' => array(array('source_text' => 'x'))))));
	pg_assert_true(ws_outside_words_given('read_module', array('kind' => 'translation_strings'), array('read' => array('source_text' => 'x'))));
	pg_assert_false($given(ws_outside_words_team_texts()));

	// A picture's text is the team's only where the row says no record holds it.
	foreach (array(true, null) as $held) {
		$picture = workspace_outside_words_translations_answer(array('page', 'file'));
		$picture['read']['data'][1]['where']['from_record'] = $held;
		pg_assert_true(ws_outside_words_given('read_module', array('kind' => 'translation_strings'), $picture));
	}

	// By the call alone, whatever it answered.
	pg_assert_true($given(array(), 'translation_updates'));
	pg_assert_true(ws_outside_words_given('read_record', array('type' => 'record_translation'), array()));
	pg_assert_true(ws_outside_words_given('propose_bulk_change', array('type' => 'record_translation'), array()));
	pg_assert_false(ws_outside_words_given('read_record', array('type' => 'translation'), array('name' => 'x')));
	pg_assert_false(ws_outside_words_given('read_module', array('kind' => 'glossary'), array('read' => array('data' => array(array('term' => 'x'))))));
}

// A type of owner the store gains is outside until it is placed; form_records never is.
function test_workspace_outside_words_translations_every_owner_is_placed()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$types = array();

	foreach (pg_tr_owner_groups() as $group) {
		$types = array_merge($types, $group['types']);
	}

	pg_assert_same(array('form_records'), array_values(array_diff(array_unique($types), ws_outside_words_team_texts())));
	pg_assert_false(in_array('form_records', ws_outside_words_team_texts(), true));
}

// Whoever has the answer in hand asks it of the answer.
function test_workspace_outside_words_translations_every_caller_asks_the_answer()
{
	$answer = workspace_outside_words_translations_answer(array('form_records'));
	$answer['read']['data'][0]['title'] = 'Five words of a title';
	$args = array('kind' => 'translation_strings');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_names.php');
	pg_assert_same(array(), ws_keeper_names_in('read_module', $args, $answer));
	$answer['read']['data'][0]['where'] = array('owner_type' => 'page', 'from_record' => false);
	pg_assert_same(array('Five words of a title'), ws_keeper_names_in('read_module', $args, $answer));

	foreach (array('ws_keeper_names_in', 'ws_keeper_told_by', 'ws_keeper_answer_of', 'ws_memory_outside_seen') as $caller) {
		pg_assert_contains('ws_outside_words_given($name, ', pg_test_function_source($caller), $caller);
	}
}
