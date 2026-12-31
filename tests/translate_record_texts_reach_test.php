<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests who reads a form record's text in the translation store
 * (includes/translate/reach.php): whoever may read the record. The
 * translation API's handlers answer about a small made-up site
 * (tests/helpers/translate_record_texts_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The answers to every question of this file, asked once; null without SQLite.
function translate_record_texts_reach_answers()
{
	static $answers = false;

	if ($answers !== false) {
		return $answers;
	}

	$both = array('translations:read', 'translations:write', 'forms:read');
	$de = array('language' => 'de');
	$items = array();
	$unused = array();

	foreach (array(1, 2, 3, 9) as $digit) {
		$items[] = array('hash' => str_repeat((string) $digit, 40), 'text' => 'Wort');
	}

	foreach (array(6, 7, 8) as $digit) {
		$unused[] = array('hash' => str_repeat((string) $digit, 40), 'text' => 'Wort');
	}

	$hashes = array_column($items, 'hash');
	$asked = array(
		'languages'   => array('call' => 'translate_api_languages_list'),
		'strings'     => array('call' => 'translate_api_strings_list', 'params' => $de),
		'forms'       => array('call' => 'translate_api_strings_list', 'params' => $de + array('group' => 'forms')),
		'search'      => array('call' => 'translate_api_strings_list', 'params' => $de + array('search' => 'Answer')),
		'updates'     => array('call' => 'translate_api_updates_list', 'params' => $de),
		'page_one'    => array('call' => 'translate_api_updates_list', 'params' => $de + array('limit' => 1)),
		'failed'      => array('call' => 'translate_api_updates_list', 'params' => $de + array('status' => 'failed')),
		'update'      => array('call' => 'translate_api_updates_get', 'params' => array('id' => 1)),
		'record_only' => array('call' => 'translate_api_updates_get', 'params' => array('id' => 2)),
		'of_records'  => array('call' => 'translate_api_updates_get', 'params' => array('id' => 3)),
		'unused'      => array('call' => 'translate_api_updates_get', 'params' => array('id' => 5)),
		'write_unused' => array('call' => 'translate_api_write', 'params' => $de + array('items' => $unused), 'dry' => true),
		'waiting'     => array('call' => '@waiting'),
		'write'       => array('call' => 'translate_api_write', 'params' => $de + array('items' => $items), 'dry' => true),
		'status'      => array('call' => 'translate_api_status', 'params' => $de + array('status' => 'reviewed', 'hashes' => $hashes), 'dry' => true),
		'all'         => array('call' => 'translate_api_status', 'params' => $de + array('status' => 'reviewed', 'all' => true), 'dry' => true),
		'start'       => array('call' => 'translate_api_updates_start', 'params' => $de + array('group' => 'forms'), 'dry' => true),
	);
	$all = array();

	foreach ($asked as $name => $one) {
		$all[$name] = $one;
		$all[$name . '+'] = $one + array('scopes' => $both);
		$all[$name . '+3'] = $one + array('scopes' => $both, 'role' => 3);
	}

	$all['withheld'] = array('call' => '@', 'params' => array(1, 2, 3, 6));
	$all['withheld+'] = array('call' => '@', 'params' => array(1, 2, 3, 6), 'scopes' => $both);

	return $answers = translate_record_texts_reach_run($all);
}

// Runs the questions on the site, with its pictures when they are asked for.
function translate_record_texts_reach_run($all, $site = '')
{
	$run = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/translate_record_texts_run.php') . (($site !== '') ? ' ' . escapeshellarg($site) : ''), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes);
	fwrite($pipes[0], json_encode($all));
	fclose($pipes[0]);
	$out = stream_get_contents($pipes[1]);
	$errors = stream_get_contents($pipes[2]);
	proc_close($run);
	$answers = json_decode($out, true);

	if (!is_array($answers)) {
		throw new Exception($out . $errors);
	}

	foreach ($answers as $name => $answer) {
		if (isset($answer['threw'])) {
			throw new Exception($name . ': ' . $answer['threw']);
		}
	}

	return isset($answers['skipped']) ? null : $answers;
}

function translate_record_texts_reach_sources($answer)
{
	return array_column($answer['data'], 'source_text');
}

function test_record_texts_are_listed_to_whoever_may_read_the_records()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	pg_assert_same(array('Welcome', 'Shared words'), translate_record_texts_reach_sources($told['strings']));
	pg_assert_same(array('Welcome', 'Shared words', 'Answer one', 'Answer two', 'Answer three'), translate_record_texts_reach_sources($told['strings+']));
	pg_assert_same(array(), translate_record_texts_reach_sources($told['forms']), 'nor by their group');
	pg_assert_same(array(), translate_record_texts_reach_sources($told['search']), 'nor by a search');
	pg_assert_same(3, count(translate_record_texts_reach_sources($told['search+'])));
}

// The rule of the submissions themselves: below the manager role, the forms
// in the account's folders.
function test_record_texts_follow_the_rule_of_each_form()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	pg_assert_same(array('Welcome', 'Shared words', 'Answer one', 'Answer two'), translate_record_texts_reach_sources($told['strings+3']));
	pg_assert_same(4, $told['languages+3']['data'][1]['counts']['total']);
}

// A text a page draws too is told as the page's.
function test_a_shared_text_is_told_for_the_use_in_reach()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	pg_assert_same(array('page', 'Welcome', ''), array($told['strings']['data'][1]['where']['owner_type'], $told['strings']['data'][1]['where']['before'], $told['strings']['data'][1]['where']['after']));
	pg_assert_same(false, strpos(json_encode($told['strings']), 'form_records'));
}

function test_counts_leave_out_record_texts_out_of_reach()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	$counts = function ($answer) {
		$row = $answer['data'][1]['counts'];

		return array($row['total'], $row['translated'], $row['pending']);
	};
	pg_assert_same(array(2, 1, 1), $counts($told['languages']));
	pg_assert_same(array(5, 3, 2), $counts($told['languages+']));
	pg_assert_same(0, $told['start']['pending']);
	pg_assert_same(2, $told['start+']['pending']);
}

// A hash out of reach answers as one the site never had.
function test_record_texts_out_of_reach_are_not_written()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	$three = str_repeat('3', 40);
	$nine = str_repeat('9', 40);
	pg_assert_same(array(2, array($three, $nine)), array($told['write']['written'], $told['write']['stale']));
	pg_assert_same(array(3, array($nine)), array($told['write+']['written'], $told['write+']['stale']));
	pg_assert_same(array($three, $nine), $told['status']['stale']);
	pg_assert_same(array($nine), $told['status+']['stale']);
	pg_assert_same(1, $told['all']['changed']);
	pg_assert_same(3, $told['all+']['changed']);
	pg_assert_same(2, $told['all+3']['changed']);
}

function test_updates_are_told_by_their_texts_in_reach()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	pg_assert_same(array(4, 1), array_column($told['updates']['data'], 'id'));
	pg_assert_same(array(4, 3, 2, 1), array_column($told['updates+']['data'], 'id'));
	pg_assert_same(array(1), array_column($told['failed']['data'], 'id'), 'failed by a text in reach');
	pg_assert_same(array(4, 1), array_column($told['failed+']['data'], 'id'));
	pg_assert_same(array(array(4), '4'), array(array_column($told['page_one']['data'], 'id'), $told['page_one']['next']));
	pg_assert_same(array(2, 1, 0), array($told['update']['total'], $told['update']['failed'], $told['update']['skipped']));
	pg_assert_same(array('Shared words'), array_column($told['update']['failed_texts'], 'source'));
	pg_assert_same(array(4, 2, 1), array($told['update+']['total'], $told['update+']['failed'], $told['update+']['skipped']));
	pg_assert_same(404, $told['record_only']['status']);
	pg_assert_same(404, $told['of_records']['status']);
	pg_assert_same(2, $told['record_only+']['id']);
}

// The visual editor asks this of a text it draws: known by records out of
// reach alone. A text nothing uses is not one.
function test_a_text_only_records_out_of_reach_use_is_withheld()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	pg_assert_same(array(false, false, true, false), $told['withheld']);
	pg_assert_same(array(false, false, false, false), $told['withheld+']);
}

// Claude's queue reads through the same condition, and a rehearsal closes
// nothing.
function test_claudes_jobs_ask_for_the_same_reach()
{
	$api = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/api.php');
	$body = function ($name) use ($api) {
		return preg_match('/^function ' . $name . '\(.*?^\}/ms', $api, $found) ? $found[0] : '';
	};

	pg_assert_contains("pg_tr_reach_skip_waiting('claude', translate_api_reach());", $body('translate_api_claude_guard'));
	pg_assert_true(strpos($body('translate_api_claude_guard'), 'api_dry_run_requested()') < strpos($body('translate_api_claude_guard'), 'pg_tr_reach_skip_waiting('));
	pg_assert_contains('translate_api_job_in_reach(', $body('translate_api_job_or_404'));
	pg_assert_contains('pg_tr_reach_job_where($reach)', $body('translate_api_jobs_list'));
	pg_assert_contains('pg_tr_job_waiting($job[\'id\'], $limit, $reach)', $body('translate_api_jobs_items'));
	pg_assert_contains('pg_tr_package_items($strings, $target, $reach)', $body('translate_api_jobs_items'));
	pg_assert_contains('pg_tr_reach_strings(', $body('translate_api_jobs_results'));
}

// A text no page or record of the site holds has no owner to ask, so it is
// given to nobody: not one without a use, nor one whose page or record is gone.
function test_a_text_whose_owner_cannot_be_told_is_not_given_out()
{
	if (($told = translate_record_texts_reach_answers()) === null) {
		return;
	}

	foreach (array('' => array('Welcome'), '+' => array('Welcome', 'Answer one'), '+3' => array('Welcome', 'Answer one')) as $who => $left) {
		pg_assert_same($left, array_column($told['unused' . $who]['failed_texts'], 'source'), 'an update ' . $who);
		pg_assert_same($left, $told['waiting' . $who], 'the queue ' . $who);
		pg_assert_same(0, $told['write_unused' . $who]['written'], 'a write ' . $who);
		pg_assert_same(array(), array_values(array_intersect(array('Old words', 'Page words', 'Record words'), translate_record_texts_reach_sources($told['strings' . $who]))), 'the list ' . $who);
	}

	pg_assert_same(false, strpos(json_encode($told['strings+']), 'Record words'), 'nor as the neighbour of another');

	// The update keeps its own numbers for a reader of every record.
	pg_assert_same(5, $told['unused+']['total']);
}

// The answers about the pictures of the site: 20 stands on it, 21, 22 and 27
// were sent with a form, 23 was chosen in an answer, 25 came with a comment of
// a page and 28 with one of a record, 26 was replaced in its record and 24 is
// deleted.
function translate_record_texts_reach_pictures()
{
	static $answers = false;

	if ($answers === false) {
		$both = array('scopes' => array('translations:read', 'translations:write', 'forms:read'));
		$all = array('nobody' => array('call' => '@nobody'));

		foreach (array(
			'strings'   => array('call' => 'translate_api_strings_list', 'params' => array('language' => 'de')),
			'languages' => array('call' => 'translate_api_languages_list'),
			'updates'   => array('call' => 'translate_api_updates_list', 'params' => array('language' => 'de')),
			'update'    => array('call' => 'translate_api_updates_get', 'params' => array('id' => 6)),
			'withheld'  => array('call' => '@', 'params' => array(1, 9, 11, 12)),
			'asks'      => array('call' => '@asks'),
		) as $name => $one) {
			$all[$name] = $one;
			$all[$name . '+'] = $one + $both;
			$all[$name . '+3'] = $one + $both + array('role' => 3);
		}

		$answers = translate_record_texts_reach_run($all, 'files');
	}

	return $answers;
}

// A file that came with a submission is opened by its own rule, and its texts
// by the same; a picture of the site is told as before.
function test_a_submissions_file_gives_its_texts_to_whoever_may_read_it()
{
	if (($told = translate_record_texts_reach_pictures()) === null) {
		return;
	}

	$pictures = function ($sources) {
		return array_values(array_filter($sources, function ($text) {
			return preg_match('/picture|upload/i', $text);
		}));
	};

	pg_assert_same(array('Site picture', 'Chosen picture', 'Comment picture'), $pictures(translate_record_texts_reach_sources($told['strings'])), 'without the submissions');
	pg_assert_same(array('Site picture', 'Upload words', 'Closed upload', 'Chosen picture', 'Comment picture', 'Order upload', 'Reply upload'), $pictures(translate_record_texts_reach_sources($told['strings+'])));
	pg_assert_same(array('Site picture', 'Upload words', 'Comment picture', 'Order upload', 'Reply upload'), $pictures(translate_record_texts_reach_sources($told['strings+3'])), 'the files closed to the account');
	pg_assert_same(array('Site picture'), $pictures($told['nobody']), 'with no account to ask for');
}

function test_counts_and_updates_leave_out_the_texts_of_a_closed_file()
{
	if (($told = translate_record_texts_reach_pictures()) === null) {
		return;
	}

	pg_assert_same(array(5, 12, 9), array($told['languages']['data'][1]['counts']['total'], $told['languages+']['data'][1]['counts']['total'], $told['languages+3']['data'][1]['counts']['total']));
	pg_assert_same(array(7, 4, 1), array_column($told['updates']['data'], 'id'));
	pg_assert_true(in_array(6, array_column($told['updates+']['data'], 'id'), true));
	pg_assert_false(in_array(6, array_column($told['updates+3']['data'], 'id'), true), 'opened for a closed file');
	pg_assert_same(array(404, 6, 404), array($told['update']['status'], $told['update+']['id'], $told['update+3']['status']));
	pg_assert_same(array(false, false, true, false), $told['withheld'], 'a text a page draws too is not withheld');
	pg_assert_same(array(false, false, true, true), $told['withheld+3']);
}

// The files are asked about once for a reach, however many uses they have.
function test_the_files_are_asked_about_once()
{
	if (($told = translate_record_texts_reach_pictures()) === null) {
		return;
	}

	pg_assert_same(array(1, 1, 1), array($told['asks'], $told['asks+'], $told['asks+3']));
	pg_assert_same(false, strpos(json_encode($told['strings+3']), 'Closed upload'), 'nor as the neighbour of another');
}

// The visual editor asks before it reads a text's translations.
function test_the_editors_translate_section_asks_for_the_same_reach()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/translations_action.php');
	$from = (int) strpos($source, "case 'node':");
	$node = substr($source, $from, (int) strpos($source, "case 'status':", $from) - $from);
	$asked = strpos($node, 'pg_tr_reach_withheld($string_id, $translations_reach)');

	pg_assert_true(strpos($node, "pg_tr_reach_where(((int) \$user['role'] < 3) || !empty(\$user['manage_forms']), \$user)") !== false);
	pg_assert_true(($asked !== false) && ($asked < strpos($node, 'FROM translations WHERE')));
}
