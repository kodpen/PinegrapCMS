<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the question an assistant asks to see the person's screen
 * (includes/workspace/assistant_screen_question.php and its yes in
 * assets/js/pg_assistant_panel.js): only the person's own press turns
 * "Watch my screen" on, once in a conversation, and a browser that does not
 * share the tab leaves the text.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What a case of the helper leaves.
function assistant_screen_question_test_run($case, $switch = 'on')
{
	static $kept = array();

	if (!isset($kept[$case . $switch])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/assistant_job_questions_run.php') . ' ' . escapeshellarg($case) . ' ' . escapeshellarg($switch) . ' 2>&1');
		$marker = strrpos($output, '@@RESULT@@');
		$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
		pg_assert_true(is_array($result), $case . ' answers: ' . substr($output, 0, 800));
		$kept[$case . $switch] = (array) $result;
	}

	return $kept[$case . $switch];
}

function test_screen_question_yes_turns_the_switch_on_and_brings_the_text()
{
	$run = assistant_screen_question_test_run('screen');

	foreach (array('watch' => 'ai', 'claude' => 'claude', 'model' => 'model:5') as $name => $agent) {
		$did = $run[$name];
		pg_assert_same(array('', '', 2), $did['asked'], $name);
		pg_assert_same(array(true, true, array(true, true), $agent), array($did['ok'], $did['watch'], $did['on'], $did['agent']), $name);
		pg_assert_same("Create Product\nEnable Product Form", $did['view'], $name . ': the screen goes with the answer');
		pg_assert_contains('read it before your first words', $did['told'], $name);
		pg_assert_same(array(null, false), array($did['picture'], $did['frame']), $name . ': no picture');
	}

	pg_assert_same(array(11, 15), array($run['claude']['app'], $run['model']['app']), 'written by its own application');
	pg_assert_same(array(null, false), array($run['unasked_picture']['picture'], $run['unasked_picture']['frame']), 'a picture not chosen is not kept');
}

function test_screen_question_picture_and_a_browser_that_refuses_it()
{
	$run = assistant_screen_question_test_run('screen');

	pg_assert_same(array(array('w' => 40, 'h' => 20), true), array($run['picture']['picture'], $run['picture']['frame']));
	pg_assert_contains('A picture of it came as well', $run['picture']['told']);

	pg_assert_same(array(true, array(true, true), null), array($run['unshared']['watch'], $run['unshared']['on'], $run['unshared']['picture']));
	pg_assert_contains('Enable Product Form', $run['unshared']['view'], 'the text goes on');
	pg_assert_contains('none came: work from the text', $run['unshared']['told']);

	pg_assert_same(array(null, false, null), array($run['secret']['picture'], $run['secret']['frame'], $run['secret']['form']), 'a secret screen gives no picture and no field');
	pg_assert_true(!empty($run['watch']['form']), 'any other gives its fields');
	pg_assert_same(ws_talk_screen_picture_secret_words()[0], $run['secret']['view'], 'and no text of its own');
}

// The switch goes on by a yes of the person's own browser and by nothing else.
function test_screen_question_nothing_but_the_yes_turns_the_switch_on()
{
	$run = assistant_screen_question_test_run('screen');

	foreach (array('no', 'skipped', 'not_the_browser') as $name) {
		$did = $run[$name];
		pg_assert_same(array(true, false, array(false, false), '', null, false), array($did['ok'], $did['watch'], $did['on'], $did['view'], $did['picture'], $did['frame']), $name);
		pg_assert_contains('did not allow it. Help as well as you can', $did['told'], $name . ': it still helps');
	}

	pg_assert_same(array(false, array(false, false)), array($run['other_person']['ok'], $run['other_person']['on']), 'an answer of somebody else');
	pg_assert_same(array(array(true, true), ''), array($run['elsewhere']['on'], $run['elsewhere']['view']), 'said where no screen is read: on, nothing read');
	pg_assert_contains('Nothing could be read', $run['elsewhere']['told']);

	// The one place that turns it on, and the one door that leads there.
	$root = PG_FUNCTIONS_DIR . '/includes/';
	$callers = array();

	foreach (array_merge(glob($root . 'workspace/*.php'), glob($root . 'fn/*.php'), glob($root . 'panel/*.php')) as $file) {
		$source = (string) file_get_contents($file);

		if (preg_match('/(?<!function )ws_talk_screen_view_keep_switch\(/', preg_replace('/^\s*(\*|\/\/).*$/m', '', $source))) {
			$callers[] = basename($file);
		}
	}

	sort($callers);
	pg_assert_same(array('assistant_panel.php', 'assistant_screen_question.php'), $callers);
	pg_assert_contains("empty(\$request['watch']) ? null : \$request", (string) pg_test_read_source($root . 'fn/assistant_panel.php'));
}

function test_screen_question_goes_once_a_conversation()
{
	$run = assistant_screen_question_test_run('screen_once');

	pg_assert_same('screen_asked', $run['same_job']);
	pg_assert_same(array('screen_asked', 0), array($run['later'], $run['later_polls']), 'a second question after a no');
	pg_assert_contains('do not ask for it', $run['later_told']);
	pg_assert_same('screen_asked', $run['continued'], 'a conversation taken up again');
	pg_assert_same(array('', ''), array($run['new_conversation'], $run['cleared']), 'a new conversation');
	pg_assert_same(array(true, ''), $run['unwritten'], 'one that could not be written was not asked');
}

// It does not use up the job's round, and never comes after it.
function test_screen_question_and_the_jobs_own_questions()
{
	$run = assistant_screen_question_test_run('screen_once');

	pg_assert_same(array('', true), array($run['own_after'], $run['own_sent']), 'its own questions may follow');
	pg_assert_same(array('asked', 'asked', 'asked'), array($run['own_after_code'], $run['after_own'], $run['after_round']));
}

function test_screen_question_is_asked_on_a_panel_screen_in_the_own_talk_alone()
{
	$run = assistant_screen_question_test_run('screen_where');
	$codes = array('watching' => 'not_offered', 'read_already' => 'not_offered', 'begun' => 'begun');

	foreach ($run as $where => $did) {
		if (isset($codes[$where])) {
			pg_assert_same($codes[$where], $did, $where);
			continue;
		}

		$may = in_array($where, array('talk', 'claude', 'model', 'workspace'), true);
		pg_assert_same(array($may ? array('ask_to_watch_screen') : array(), $may ? '' : 'not_offered', $may ? 1 : 0, $may ? 2 : 0), array($did['offered'], $did['code'], $did['polls'], $did['claude']), $where);
	}

	$off = assistant_screen_question_test_run('screen_where', 'off');
	pg_assert_same(array(array(), 'not_offered', 0), array($off['talk']['offered'], $off['talk']['code'], $off['talk']['polls']), 'questions switched off');
}

function test_screen_question_own_talk_begun_as_claudes()
{
	foreach (assistant_screen_question_test_run('ai_begun') as $made => $did) {
		pg_assert_same(($made === 'lines') ? 2 : 0, $did['polls'], $made);
	}
}

// watchAsked() of the column with its browser played: what goes with the
// answer, the note the person reads and the switch after it.
function assistant_screen_question_test_watch($kind, $picture, $on, $stop = false)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch_switch.js');
	$code = 'var opts = {kept: function () {}, sees: function () { return true; }}, watching = false, note = "", told = [], FRAME = 3000, tabs = {postMessage: function (m) { told.push(m.on); }},'
		. ' watchWords = {picture_no: "refused", picture_tab: "tab", picture_none: "none"}, going = false;'
		. ' var window = {setTimeout: function (go) { setTimeout(go, 1); }}, pictureNote = "";'
		. ' var picture = {on: function () { return going; }, frame: function () { return going ? "frame" : ""; }, start: function () { ' . ($stop ? 'watching = false; ' : '') . $picture . ' }};'
		. ' function drawWatch() {} function lookLater() {} function screenText() { return watching ? "text" : ""; } function screenForm() { return "form"; }'
		. ' function screenPicture() { return watching ? picture.frame() : ""; } function pictureSay(said) { note = said; }';

	foreach (array('pictureStart', 'firstFrame', 'watchAsked') as $name) {
		pg_assert_same(1, preg_match('/^        function ' . $name . '\([^)]*\) \{.*?^        \}$/ms', $source, $found), $name);
		$code .= "\n" . $found[0];
	}

	$code .= "\nvar asked = watchAsked(" . json_encode($kind) . '); var at_once = watching; asked.then(function (read) { if (read) { read.done(' . ($on ? 'true' : 'false') . '); }'
		. ' console.log(JSON.stringify({fields: read ? read.fields : null, note: note, on: watching, told: told})); });';
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return false;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgasq');
	file_put_contents($file, $code);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	return json_decode(implode("\n", $out), true) ?: implode("\n", $out);
}

function test_screen_question_in_the_browser()
{
	$text = array('screen_view' => 'text', 'screen_form' => 'form');
	$shared = 'going = true; return Promise.resolve();';
	$refuse = function ($error) {
		return 'return Promise.reject({name: "' . $error . '"});';
	};
	$cases = array(
		'the text' => array('watch', $shared, true, false, array('fields' => $text, 'note' => '', 'on' => true, 'told' => array(true))),
		'a picture' => array('picture', $shared, true, false, array('fields' => $text + array('screen_picture' => 'frame'), 'note' => '', 'on' => true, 'told' => array(true))),
		'refused by the person' => array('picture', $refuse('NotAllowedError'), true, false, array('fields' => $text, 'note' => 'refused', 'on' => true, 'told' => array(true))),
		'another tab chosen' => array('picture', $refuse('not_tab'), true, false, array('fields' => $text, 'note' => 'tab', 'on' => true, 'told' => array(true))),
		'a browser without sharing' => array('picture', $refuse('unsupported'), true, false, array('fields' => $text, 'note' => 'none', 'on' => true, 'told' => array(true))),
		'a Send the server refused' => array('watch', $shared, false, false, array('fields' => $text, 'note' => '', 'on' => false, 'told' => array())),
		'stopped meanwhile' => array('picture', $shared, true, true, array('fields' => null, 'note' => '', 'on' => false, 'told' => array())),
	);

	foreach ($cases as $name => $case) {
		$did = assistant_screen_question_test_watch($case[0], $case[1], $case[2], $case[3]);

		if ($did !== false) {
			pg_assert_same($case[4], $did, $name);
		}
	}
}
