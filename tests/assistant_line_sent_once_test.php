<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a line to an assistant whose reply was lost (#22577): the
 * panel's column (pg_assistant_talk.js) and the Page Design Studio's tab
 * (designer_ai.js) send it again under the same send_key, by themselves and
 * with Try again, and the server runs it once (includes/panel/sent_once.php).
 * The scripts run under Node; skipped without it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');
require_once(__DIR__ . '/assistant_column_place_test.php');
require_once(__DIR__ . '/designer_ai_unreadable_answer_test.php');

// workspace_send_key.js as a page reads it, not as a Node module.
function assistant_line_sent_once_script()
{
	return "(function (module) {\n" . assistant_column_place_source('workspace_send_key.js') . "\n}(undefined));\n";
}

/**
 * Runs the column with a server that answers as sent_once.php does, and the
 * steps of $script, an async function's body, which fills `out`.
 *
 * @param string $script
 * @return array|null null without node
 */
function assistant_line_sent_once_column($script)
{
	$first = <<<'JS'
var realTimeout = globalThis.setTimeout;
var setTimeout = window.setTimeout;
$.Deferred = function () {
    var state = '', args = [], done = [], fail = [], always = [], told;
    function settle(kind, list) { return function () {
        if (state) { return told; }
        state = kind; args = arguments;
        list.concat(always).forEach(function (run) { run.apply(null, args); });
        return told;
    }; }
    function add(list, kind) { return function (run) { if (state && (!kind || state === kind)) { run.apply(null, args); } else { list.push(run); } return promise; }; }
    var promise = {done: add(done, 'done'), fail: add(fail, 'fail'), always: add(always, '')};
    told = Object.assign({promise: function () { return promise; }, resolve: settle('done', done), reject: settle('fail', fail)}, promise);
    return told;
};
$.ajax = function (options) {
    var told = $.Deferred();
    var fields = (options.data instanceof FormData) ? Object.fromEntries(options.data.entries()) : JSON.parse(options.data);
    requests.push({
        fields: fields,
        answer: function (data) { told.resolve({status: 'success', data: data}); },
        says: function (answer) { told.resolve(answer); },
        breaks: function (status) { told.reject({status: status || 0}); }
    });
    return told.promise();
};
// Longer than the promises of one step take.
function rest() { return new Promise(function (go) { realTimeout(go, 5); }); }
function lines() { return requests.filter(function (one) { return /^assistant_talk_(send|attach)$/.test(one.fields.action); }); }
function newest() { return lines()[lines().length - 1]; }
function write(text) {
    column.querySelector('.pg-assistant-field').value = text;
    column.querySelector('form').dispatchEvent({type: 'submit', preventDefault: function () {}});
}
function trouble() { return talk.querySelector('.pg-assistant-failed'); }
async function lose(status) { newest().breaks(status); await rest(); runTimers(); await rest(); }
function keys() { return lines().map(function (one) { return one.fields.send_key; }); }

JS;
	$got = assistant_column_place_run("(async function () {\n" . $script . "\n}()).catch(function (e) { out.error = String(e && e.stack); }).then(function () { console.log(JSON.stringify(out)); process.exit(0); });\n",
		0, $first . assistant_line_sent_once_script());

	if ($got !== null) {
		pg_assert_same('', (string) ($got['error'] ?? ''), 'the steps run');
	}

	return $got;
}

function test_assistant_line_goes_again_by_itself_under_its_key()
{
	$got = assistant_line_sent_once_column(<<<'JS'
write('What sold best?');
await lose();
out.sent = lines().length;
out.quiet = !trouble();
newest().answer({message_id: 13, ai: true, claude: false});
await rest();
out.keys = keys();
out.failed = !!trouble();
out.read = syncs().length > 0;
out.field = column.querySelector('.pg-assistant-field').value;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(2, $got['sent'], 'sent once more');
	pg_assert_true($got['quiet'], 'and no word of a failure meanwhile');
	pg_assert_same(1, preg_match('/^[0-9a-f]{32}$/', (string) ($got['keys'][0] ?? '')), 'a key of its own');
	pg_assert_same($got['keys'][0], $got['keys'][1], 'as the same line');
	pg_assert_false($got['failed'], 'the first line\'s answer ends it');
	pg_assert_true($got['read'], 'and the talk is read');
	pg_assert_same('', $got['field'], 'the field is empty');
}

function test_assistant_line_try_again_keeps_the_key_until_an_answer()
{
	$got = assistant_line_sent_once_column(<<<'JS'
write('What sold best?');
await lose(504);
await lose();
out.failed = !!trouble();
trouble().querySelector('button').click();
await rest();
// The sign-in ended meanwhile: refused before the key was looked for.
newest().says({status: 'error', code: 'token', message: 'Your session expired.'});
await rest();
out.once = lines().length;
write('What sold best?');
await rest();
newest().says({status: 'error', code: 'still_running', message: 'Still running.'});
await rest(); runTimers(); await rest();
newest().answer({message_id: 13});
await rest();
out.keys = keys();
out.told = !!trouble();
// Asked again on purpose, after the answer.
write('What sold best?');
await rest();
out.later = newest().fields.send_key !== out.keys[0];
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_true($got['failed'], 'lost twice, the talk says so');
	pg_assert_same(3, $got['once'], 'a refusal is not sent again by itself');
	pg_assert_same(5, count($got['keys']));
	pg_assert_same(1, count(array_unique($got['keys'])), 'one key through all of it');
	pg_assert_false($got['told'], 'the answer ends it');
	pg_assert_true($got['later'], 'the same words after an answer are a new line');
}

function test_assistant_line_that_differs_is_a_new_one()
{
	$got = assistant_line_sent_once_column(<<<'JS'
write('Go on');
await lose(); await lose();
write('Go on, please');
await rest();
newest().answer({message_id: 13});
await rest();
write('Go on');
await rest();
out.keys = keys();
newest().says({status: 'error', message: 'Too long.'});
await rest();
trouble().querySelector('button').click();
await rest();
out.refused = newest().fields.send_key;
newest().breaks(413);
await rest();
out.count = lines().length;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(4, count($got['keys']));
	pg_assert_true($got['keys'][2] !== $got['keys'][0], 'other words, another key');
	pg_assert_true(!in_array($got['keys'][3], array_slice($got['keys'], 0, 3), true), 'and the words of before, after another line, are a new line');
	pg_assert_true($got['refused'] !== $got['keys'][3], 'a refused line wrote nothing: tried again as new');
	pg_assert_same(5, $got['count'], 'a refusal of the web server is not sent again by itself');
}

function test_assistant_line_with_a_file_is_the_same_line()
{
	$got = assistant_line_sent_once_column(<<<'JS'
var keeper = window.pgAssistantTalk.lineKeys();
var file = new File(['abc'], 'a.txt', {lastModified: 5});
function go(request) { return $.ajax({data: (function () { var form = new FormData(); Object.keys(request).forEach(function (k) { form.append(k, request[k]); }); form.append('file', file, file.name); return form; }())}); }
keeper.send('x', {action: 'assistant_talk_attach', body: 'x'}, go);
await lose();
out.keys = keys();
out.file = newest().fields.file.name;
keeper.forget();
await lose();
keeper.send('x', {action: 'assistant_talk_attach', body: 'x'}, go);
await rest();
out.fresh = newest().fields.send_key !== out.keys[0];
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(2, count($got['keys']));
	pg_assert_same($got['keys'][0], $got['keys'][1], 'the file goes again under the same key');
	pg_assert_same('a.txt', $got['file']);
	pg_assert_true($got['fresh'], 'forgotten with a new conversation');
}

function test_assistant_line_is_kept_by_the_server()
{
	foreach (array('assistant_talk_send', 'assistant_talk_attach', 'ai_ask') as $action) {
		pg_assert_same(64, strlen(pg_panel_sent_once_slot($action, array('send_key' => str_repeat('a1', 16)), 7)), $action . ' is answered once');
	}

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/assistant.php');

	foreach (array('send', 'attach') as $kind) {
		$handler = substr($panel, strpos($panel, 'function pg_panel_assistant_talk_' . $kind . '('), 420);
		pg_assert_true(strpos($handler, 'validate_token();') < strpos($handler, "respond(pg_panel_assistant_line_once(pg_panel_assistant_gate(), \$action, \$request, 'pg_assistant_talk_" . $kind . "'));"), $kind . ': the form token is asked first');
	}

	pg_assert_contains('pg_panel_sent_once($sub, $request, (int) $user[\'id\'],', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php'), 'the Studio\'s request too');
	pg_assert_contains('keys.send(way + " " + one.key + " " + (one.channel_id || "") + " " + text,', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_assistant.js'), 'the dashboard\'s card too');
}

// The Studio's tab: the request is lost twice, then Try again.
function test_designer_ai_request_goes_again_under_its_key()
{
	$state = designer_ai_unreadable_test_state();
	$shown = designer_ai_unreadable_test_run(array(
		'ai_state' => $state,
		'ai_ask'   => '(shown.asks = shown.asks || [], shown.asks.push(shown.fields), shown.asks.length < 4 ? Promise.reject(shown.asks.length === 2 ? new SyntaxError("cut") : new TypeError("Failed to fetch")) : Promise.resolve({ status: "success", request: { id: 9, agent: "claude", status: "waiting", waiting: false, prompt: "Bolder", proposals: [] }, added: 0, floor: 0 }))',
	), false, assistant_line_sent_once_script(), '
    var go = pane.children[0].querySelector(".sd-ai-go"), input = pane.children[0].querySelector(".sd-ai-input");
    var list = pane.children[0].querySelector(".sd-ai-list");
    var retry = { getAttribute: function (n) { return n === "data-act" ? "retry" : null; }, closest: function () { return null; } };
    input.value = "Bolder";
    go.listeners.click[0]({ preventDefault: function () {} });
    setTimeout(function () {
        shown.first = shown.asks.length;
        shown.refused = list.innerHTML;
        list.listeners.click[0]({ target: { closest: function (s) { return s === "[data-act]" ? retry : null; } } });
    }, 1700);
', 3500);

	if ($shown === null) {
		return;
	}

	pg_assert_same(2, $shown['first'], 'sent once more by itself');
	pg_assert_contains('data-act="retry"', $shown['refused'], 'lost again: Try again');
	$keys = array_column($shown['asks'], 'send_key');
	pg_assert_same(4, count($keys), 'Try again goes, and once more by itself');
	pg_assert_same(1, count(array_unique($keys)), 'one key for the one request');
	pg_assert_same('ai_state', end($shown['calls']), 'the talk is read as it is now, no second card is added');
}
