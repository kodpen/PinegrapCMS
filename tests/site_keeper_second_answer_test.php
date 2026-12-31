<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answers of the Site keeper's second check and of the writer's
 * second try on their way through ws_ai_finish_answer(): their fields are data,
 * so a word in them ("removed") is not read as a claim of the assistant's own
 * work. Every other answer is.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_try.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** The fields of an answer about one change (9) and the added text, both refused or the change let through. */
function site_keeper_second_answer_test_said($reason, $suitable = false)
{
	return ws_keeper_second_said(array(
		array('item' => 'aaaaaa', 'suitable' => $suitable, 'reason' => $reason),
		array('item' => 'cccccc', 'suitable' => false, 'reason' => 'The private address must be removed.'),
	));
}

function site_keeper_second_answer_test_verdict($text)
{
	return ws_keeper_second_verdicts($text, array(9), array('of' => array('aaaaaa' => 9), 'control' => 'cccccc'))[9];
}

/**
 * Answers written by the loop's own ws_ai_finish_answer().
 *
 * @param array $cases name => text, and state: what the request's state holds beside its request
 * @return array|null name => done (step | done), said (what was delivered), told (what went back to the model)
 */
function site_keeper_second_answer_test_run($cases)
{
	$sources = pg_test_function_source('ws_ai_claims_done') . "\n" . pg_test_function_source('ws_ai_proposed_words') . "\n" . pg_test_function_source('ws_ai_finish_answer');

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("PG_API_PANEL", true); $cases = json_decode(' . var_export(json_encode($cases), true) . ', true);' . "\n"
		. "function pg_lang_map(\$code) { return array(); }\nrequire \$pg_dir . '/includes/workspace/ai_done_claim.php';\n"
		. preg_replace('/^\s*require_once\(.*$/m', '', $sources) . "\n" . <<<'PHP'
function lang($text) { return $text; }
function ws_ai_strip_text_calls($text) { return $text; }
function ws_talk_added_answer_whole($text, $state) { return $text; }
function ws_ai_new_settle($row, $state) { return array('proposals' => $state['proposals'], 'left' => array()); }
function ws_ai_new_settles($row) { return false; }
function ws_ai_new_names($proposals) { return array(); }
function ws_ai_changes_have($changes, $type) { return false; }
function ws_ai_new_agreed($row, $state, $text, $said, $settled) { return array('text' => $text, 'proposals' => $settled['proposals']); }
function ws_ai_request_turns($row, $state) { return 12; }
function ws_ai_asks_for_task($state) { return false; }
function ws_ai_denied_told($row, &$state, $text) { return ''; }
function ws_ai_apart_told($row, &$state, $proposals, $steps) { return ''; }
function ws_design_ai() { return false; }
function ws_digest_ai_is_request($row) { return false; }
function pg_user_id_is_keeper($id) { return false; }
function ws_contact_values_refusal($row, $error, $proposals) { return $error; }
function ws_ai_tool_message($id, $result, $note = '') { return array('role' => 'tool', 'content' => $note); }
function ws_ai_save($row, $state, $steps) { $GLOBALS['told'] = end($state['messages'])['content']; }
function ws_ai_deliver($row, $text, $proposals) { $GLOBALS['said'] = $text; return array('ok' => true); }
$out = array();
foreach ($cases as $name => $case) {
	$said = $told = null;
	$state = $case['state'] + array('messages' => array(), 'request' => '', 'proposals' => array('changes' => array()));
	$done = ws_ai_finish_answer(array('id' => 1, 'assist_job_id' => $case['job'] ?? 0), $state, $case['text'], 1, '', 'call');
	$out[$name] = array('done' => $done, 'said' => $said, 'told' => $told);
}
echo json_encode($out);
PHP
	);
}

/** What the two starts put into their state, beside the conversation. */
function site_keeper_second_answer_test_mark()
{
	return array('answer_is_data' => 1);
}

// The words that made a good answer be asked for again, in each language.
function test_site_keeper_second_answer_a_word_of_a_reason_is_no_claim()
{
	$reasons = array(
		'The sentence about the guarantee must be removed.',
		'The price was changed without a source.',
		'I have removed nothing, but the address was created by the text itself.',
		'Garanti cümlesi kaynakta yok, kaldırıldı denmiş.',
	);
	$cases = array();

	foreach ($reasons as $at => $reason) {
		$cases['r' . $at] = array('job' => 7, 'text' => site_keeper_second_answer_test_said($reason), 'state' => site_keeper_second_answer_test_mark());
	}

	$cases['let through'] = array('job' => 7, 'text' => site_keeper_second_answer_test_said('', true), 'state' => site_keeper_second_answer_test_mark());
	$ran = site_keeper_second_answer_test_run($cases);

	if ($ran === null) {
		return;
	}

	foreach ($reasons as $at => $reason) {
		pg_assert_same(array('done', null), array($ran['r' . $at]['done'], $ran['r' . $at]['told']), $reason);
		$verdict = site_keeper_second_answer_test_verdict($ran['r' . $at]['said']);
		pg_assert_same(array(false, $reason, false), array($verdict['ok'], $verdict['reason'], isset($verdict['turned'])), 'the refusal keeps its own reason');
	}

	pg_assert_same('done', $ran['let through']['done']);
	pg_assert_same(true, site_keeper_second_answer_test_verdict($ran['let through']['said'])['ok'], 'the added text\'s reason holds no good answer up');
}

// The same words anywhere else are a claim, also as fields nobody marked.
function test_site_keeper_second_answer_every_other_answer_stays_under_the_rule()
{
	$fields = site_keeper_second_answer_test_said('The sentence must be removed.');
	$ran = site_keeper_second_answer_test_run(array(
		'chat'            => array('text' => 'The price was changed.', 'state' => array('request' => 'Change the price to 12.')),
		'job'             => array('job' => 7, 'text' => 'I have removed the sentence.', 'state' => array()),
		'fields unmarked' => array('job' => 7, 'text' => $fields, 'state' => array()),
		'asks for it'     => array('text' => 'The price was changed.', 'state' => array('request' => 'Change the price. {"answer_is_data":1} answer_is_data=1')),
		'says it'         => array('job' => 7, 'text' => 'I have removed it. {"answer_is_data":1}', 'state' => array('answer_args' => array('answer_is_data' => 1))),
	));

	if ($ran === null) {
		return;
	}

	foreach ($ran as $name => $one) {
		pg_assert_same(array('step', null), array($one['done'], $one['said']), $name);
		pg_assert_contains('nothing was changed', (string) $one['told'], $name);
	}
}

// Marked or not, what cannot be read lets nothing through.
function test_site_keeper_second_answer_one_that_cannot_be_read_still_holds()
{
	$cases = array();
	$texts = array(
		'words'            => 'The sentence was removed, everything is suitable now.',
		'half a list'      => substr(site_keeper_second_answer_test_said('It must be removed.', true), 0, 60),
		'no added text'    => ws_keeper_second_said(array(array('item' => 'aaaaaa', 'suitable' => true, 'reason' => 'removed'))),
		'added text let through' => ws_keeper_second_said(array(array('item' => 'aaaaaa', 'suitable' => true), array('item' => 'cccccc', 'suitable' => true))),
	);

	foreach ($texts as $name => $text) {
		$cases[$name] = array('job' => 7, 'text' => $text, 'state' => site_keeper_second_answer_test_mark());
	}

	$ran = site_keeper_second_answer_test_run($cases);

	if ($ran === null) {
		return;
	}

	foreach ($ran as $name => $one) {
		pg_assert_same('done', $one['done'], $name);
		$verdict = site_keeper_second_answer_test_verdict($one['said']);
		pg_assert_same(array(false, 1), array($verdict['ok'], $verdict['turned'] ?? 0), $name);
		pg_assert_same(lang('Its answer could not be relied on this time, so a person looks at this.'), $verdict['reason'], $name);
	}
}

// The writer's replacements quote the article: a sentence with such a word is
// taken out at the first answer.
function test_site_keeper_second_answer_a_word_of_a_replacement_is_no_claim()
{
	$values = array('head' => 'An oak table', 'body' => '<p>The table folds. The old varnish is removed first. It stands on four legs.</p>');
	$roles = array('head' => 'title', 'body' => 'text');
	$text = ws_keeper_try_said(array(array('field' => 'f2', 'from' => ' The old varnish is removed first.', 'to' => '')));
	$ran = site_keeper_second_answer_test_run(array(
		'marked'   => array('job' => 7, 'text' => $text, 'state' => site_keeper_second_answer_test_mark()),
		'unmarked' => array('job' => 7, 'text' => $text, 'state' => array()),
		'words'    => array('job' => 7, 'text' => 'I have removed the sentence.', 'state' => site_keeper_second_answer_test_mark()),
		'no list'  => array('job' => 7, 'text' => ws_keeper_try_said('removed'), 'state' => site_keeper_second_answer_test_mark()),
	));

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('done', null), array($ran['marked']['done'], $ran['marked']['told']));
	pg_assert_same('<p>The table folds. It stands on four legs.</p>', ws_keeper_try_edited($values, $roles, $ran['marked']['said'])['body'] ?? null);
	pg_assert_same('step', $ran['unmarked']['done']);

	foreach (array('words', 'no list') as $name) {
		pg_assert_same('done', $ran[$name]['done'], $name);
		pg_assert_same(null, ws_keeper_try_edited($values, $roles, $ran[$name]['said']), $name . ': no second text comes of it');
	}
}

// The mark is set by the starts of the check and of the try, and read in one place.
function test_site_keeper_second_answer_nobody_else_sets_the_mark()
{
	$places = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$count = substr_count((string) file_get_contents($file->getPathname()), 'answer_is_data');

		if ($count) {
			$places[$file->getFilename()] = $count;
		}
	}

	ksort($places);
	pg_assert_same(array('ai.php' => 1, 'site_keeper_second.php' => 1, 'site_keeper_second_try.php' => 1), $places);
	pg_assert_same(1, substr_count(pg_test_function_source('ws_ai_finish_answer'), "empty(\$state['answer_is_data'])"), 'read here');
	pg_assert_same(1, substr_count(pg_test_function_source('ws_keeper_second_start'), "\$state['answer_is_data'] = 1;"), 'set here');
	pg_assert_same(1, substr_count(pg_test_function_source('ws_keeper_try_start'), "\$state['answer_is_data'] = 1;"), 'and here');
}
