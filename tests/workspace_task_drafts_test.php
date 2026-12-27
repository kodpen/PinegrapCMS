<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the task drawer keeps of a text typed and not saved
 * (assets/js/workspace_task_drafts.js): the key of a person and a task, the
 * newest twenty tasks, what takes a text away, and that "Logout" removes the
 * same keys. The Node parts are skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_task_drafts_test_source($name)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $name);
}

// Runs a script after the store's file and a stand-in for sessionStorage,
// and answers what it printed as JSON; null without Node.
function workspace_task_drafts_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdrafts');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var held = new Map();
globalThis.window = { sessionStorage: {
	get length() { return held.size; },
	key: function (i) { return Array.from(held.keys())[i]; },
	getItem: function (key) { return held.has(key) ? held.get(key) : null; },
	setItem: function (key, value) { held.set(key, String(value)); },
	removeItem: function (key) { held.delete(key); }
} };
' . workspace_task_drafts_test_source('workspace_task_drafts.js') . '
var drafts = window.PGWsTaskDrafts;
function note(text) { return { raw: text, labels: {}, base: "" }; }
' . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_task_drafts_are_kept_for_one_person_and_one_task()
{
	$result = workspace_task_drafts_test_node('
drafts.write(7, 12, "note", note("call them"));
console.log(JSON.stringify({
	keys: Array.from(held.keys()),
	same: drafts.read(7, 12, "note").raw,
	person: drafts.read(8, 12, "note"),
	task: drafts.read(7, 1, "note"),
	part: drafts.read(7, 12, "description")
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('pgws.draft.7.12'), $result['keys'], 'the key holds the person and the task');
	pg_assert_same('call them', $result['same']);
	pg_assert_same(null, $result['person'], 'another person reads nothing');
	pg_assert_same(null, $result['task'], 'another task has nothing');
	pg_assert_same(null, $result['part'], 'the description has a text of its own');
}

function test_workspace_task_drafts_keep_the_newest_twenty_tasks()
{
	$result = workspace_task_drafts_test_node('
for (var i = 1; i <= 20; i++) { drafts.write(7, i, "note", note("n" + i)); }
drafts.write(7, 1, "note", note("again"));
var full = held.size;
drafts.write(7, 21, "note", note("n21"));
console.log(JSON.stringify({ limit: drafts.LIMIT, full: full, after: held.size, first: drafts.read(7, 1, "note"), second: drafts.read(7, 2, "note"), third: drafts.read(7, 3, "note").raw, last: drafts.read(7, 21, "note").raw }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(20, $result['limit']);
	pg_assert_same(20, $result['full']);
	pg_assert_same(20, $result['after'], 'never more than twenty');
	pg_assert_same('again', $result['first']['raw'], 'a task written on again is a new one');
	pg_assert_same(null, $result['second'], 'the oldest goes first');
	pg_assert_same('n3', $result['third']);
	pg_assert_same('n21', $result['last']);
}

function test_workspace_task_drafts_go_when_sent_and_with_the_person()
{
	$result = workspace_task_drafts_test_node('
held.set("pg_other", "stays");
held.set("pgws.draft.7.5", "not a record");
var broken = drafts.read(7, 5, "note");
drafts.write(7, 5, "note", note("a"));
drafts.write(7, 5, "description", note("b"));
drafts.write(7, 5, "note", null);
var half = [drafts.read(7, 5, "note"), drafts.read(7, 5, "description").raw];
drafts.write(7, 5, "description", null);
var gone = held.has("pgws.draft.7.5");
drafts.write(7, 5, "note", note("mine"));
drafts.write(77, 5, "note", note("theirs"));
drafts.others(7);
var keys = Array.from(held.keys());
window.sessionStorage.setItem = function () { throw new Error("full"); };
drafts.write(7, 6, "note", note("lost"));
console.log(JSON.stringify({ broken: broken, half: half, gone: gone, keys: keys }));');

	if ($result === null) {
		return;
	}

	pg_assert_same(null, $result['broken'], 'a record that cannot be read holds nothing');
	pg_assert_same(array(null, 'b'), $result['half'], 'a sent note leaves the description');
	pg_assert_false($result['gone'], 'the record goes with its last part');
	pg_assert_same(array('pg_other', 'pgws.draft.7.5'), $result['keys'], 'another person\'s go, every other key stays');
}

function test_workspace_task_drafts_are_wired_in_the_drawer_and_the_sign_out()
{
	$workspace = workspace_task_drafts_test_source('workspace.js');
	$read = workspace_task_drafts_test_source('workspace_task_read.js');
	$backend = workspace_task_drafts_test_source('backend.src.js');

	pg_assert_true(preg_match("/PREFIX = '([^']+)'/", workspace_task_drafts_test_source('workspace_task_drafts.js'), $prefix) === 1);
	pg_assert_contains("key.indexOf('" . $prefix[1] . "') === 0", $backend, '"Logout" removes the keys of the same prefix');
	pg_assert_contains('a[href*="/logout.php"]', $backend);
	pg_assert_contains('PGWsTaskDrafts.others(BOOT.me.id)', $workspace, 'the Workspace starts with the person\'s own');
	pg_assert_contains("draft.drop();\n                    self.drawWork(data.task);", $workspace, 'a sent note is dropped before the page is drawn again');
	pg_assert_contains("drawer.draftOf('note')", $read, 'the foot opens the box of a note left unsent');
	pg_assert_contains('takeUp(ctx, told)', $read, 'a description left half written stands in its box again');
}
