<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Make a task of it" on a channel message (assets/js/workspace.js): the New
 * task window's description holds the message's words with its tags named. A
 * message of the person's own gives its stored text and the names of its
 * tags; anybody else's is read back from the message as it is drawn for the
 * reader (PGWsEditor.fromDrawn() in workspace_editor.js). Run under Node.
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
require_once(__DIR__ . '/workspace_editor_lists_test.php');
require_once(__DIR__ . '/workspace_editor_paste_test.php');

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_task_from_message_test_method($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	return preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match) ? $match[1] : '';
}

// Runs a script under Node and answers the JSON it printed; null without Node.
function workspace_task_from_message_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0 || !class_exists('DOMDocument')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwstask');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// What drawnMarkup() reads from each piece of drawn HTML: markup and labels.
function workspace_task_from_message_test_drawn($pieces)
{
	$script = "'use strict';\n";

	foreach (array('CHECK', 'TITLE', 'LISTS', 'PASTE_DROP', 'PASTE_BLOCKS', 'PASTE_LINK', 'PASTE_MARKS', 'PASTE_GROUNDS', 'PASTE_NO_COLOUR', 'DRAWN_ONLY') as $name) {
		$part = workspace_editor_lists_test_var($name);
		pg_assert_true($part !== '', $name . ' is found');
		$script .= $part;
	}

	foreach (array('fenceParts', 'fenceOpen', 'fenceClose', 'listLine', 'escapedLength', 'wrapLines', 'urlParens',
		'pasteStyle', 'pasteMarks', 'pasteWords', 'pasteRunsMarkup', 'pasteRunMarkup', 'pasteLink', 'pasteFlush', 'pasteOut', 'pasteLine', 'pasteHeading', 'pasteWalk', 'pasteItems',
		'pasteItem', 'pasteCheck', 'pasteRows', 'pasteTableRows', 'pasteShared', 'pasteMarkup', 'drawnTag', 'drawnNode', 'drawnMarkup') as $name) {
		$part = workspace_editor_lists_test_function($name);
		pg_assert_true($part !== '', $name . ' is found');
		$script .= $part;
	}

	$script .= "\nfunction shim(o) {\n"
		. "  return { nodeType: o.t, nodeName: o.n || '', nodeValue: (o.v === undefined) ? null : o.v,\n"
		. "    childNodes: (o.c || []).map(shim),\n"
		. "    getAttribute: function (k) { return (o.a && Object.prototype.hasOwnProperty.call(o.a, k)) ? o.a[k] : null; } };\n"
		. "}\n"
		. 'console.log(JSON.stringify(' . json_encode(array_map('workspace_editor_paste_test_body', $pieces)) . ".map(function (tree) { return drawnMarkup(shim(tree)); })));\n";

	return workspace_task_from_message_test_node($script);
}

// The tags the texts below hold, as ws_refs_resolve() gives them to a reader.
function workspace_task_from_message_test_refs()
{
	$refs = array();

	foreach (array(
		array('order', 576, 'Order #1544', 'view_order.php?id=576', true),
		array('user', 7, '@Ayşe Yılmaz', '', true),
		array('channel', 9, 'Private channel', '', false),
	) as $row) {
		$refs[$row[0] . ':' . $row[1]] = array('type' => $row[0], 'id' => $row[1], 'label' => $row[2], 'url' => $row[3],
			'meta' => 'Ada Lovelace', 'status' => 'New', 'known' => $row[4], 'icon' => 'bi-receipt', 'plain' => $row[2]);
	}

	return $refs;
}

// The window opens with the names of the tags beside the text that holds them.
function test_workspace_task_from_message_names_its_tags()
{
	pg_assert_contains('self.taskWords(message)', workspace_task_from_message_test_method('messageActions'));

	$body = workspace_task_from_message_test_method('taskWords');
	pg_assert_true($body !== '', 'taskWords() is found');

	$answer = workspace_task_from_message_test_node("var window = { PGWsEditor: { fromDrawn: function (html) { return { markup: 'read ' + html, labels: { a: 'b' } }; } } };\n"
		. "var app = { written: function (html) { return { innerHTML: '[' + html + ']' }; }, taskWords: function (message) {\n" . $body . "\n} };\n"
		. "var own = { raw: '<#order:576> just came in', labels: { '<#order:576>': 'Order #1544' }, html: 'x' };\n"
		. "var out = [app.taskWords(own), app.taskWords({ raw: '', labels: [], html: 'y' })];\n"
		. "window = {};\nout.push(app.taskWords({ raw: '', html: 'y' }));\nconsole.log(JSON.stringify(out));\n");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('description' => '<#order:576> just came in', 'description_labels' => array('<#order:576>' => 'Order #1544')),
		array('description' => 'read [y]', 'description_labels' => array('a' => 'b')),
		array('description' => '', 'description_labels' => array()),
	), $answer);
}

// A message drawn by the server reads back as the text it was written as,
// its chips as tags with the names this reader sees.
function test_workspace_task_from_message_reads_a_drawn_message()
{
	$refs = workspace_task_from_message_test_refs();
	$texts = array(
		'<#order:576> just came in',
		"Ask <@user:7> about <#order:576> **today**\nthen _write_ it\n\nin <#channel:9>",
		"Shopping:\n- milk\n- <#order:576>\n\nand 1 < 2",
		"- [ ] call <@user:7>\n- [x] pack",
		"See https://example.com/a?b=1 and [the page](https://example.com/c)",
		"| Order | Who |\n| --- | --- |\n| <#order:576> | <@user:7> |",
		"::: Steps\n```\nnpm run x\n```",
		'<#order:576>',
	);
	$drawn = array_map(function ($text) use ($refs) {
		return ws_tag_card_html($text, $refs) ?: ws_render_body($text, $refs, array(), true, null, array('tasks' => array(), 'make' => true));
	}, $texts);
	$read = workspace_task_from_message_test_drawn($drawn);

	if ($read === null) {
		return;
	}

	foreach ($texts as $index => $text) {
		pg_assert_same($text, $read[$index]['markup'], $drawn[$index]);
	}

	pg_assert_same(array('<#order:576>' => 'Order #1544'), $read[0]['labels']);
	pg_assert_same(array('<@user:7>' => '@Ayşe Yılmaz', '<#order:576>' => 'Order #1544', '<#channel:9>' => 'Private channel'), $read[1]['labels'], 'a record the reader may not see keeps the words they see');
}

// Only a chip is a tag: words that spell one, as a mail or a guest may
// write them, stay words, and what the screen adds to a list is left out.
function test_workspace_task_from_message_words_are_no_tag()
{
	$read = workspace_task_from_message_test_drawn(array(
		'Hello &lt;@user:7&gt; and &lt;#order:576&gt;',
		'<ul class="ws-checklist"><li class="ws-check ws-checked"><label><input type="checkbox" checked><span class="ws-check-text">pack</span></label>'
			. '<span class="ws-check-who">Ada · 10:00</span><span class="ws-check-task"><a class="ws-chip" data-ws-ref="task:3"><span>T-3</span></a></span></li></ul>',
		'',
	));

	if ($read === null) {
		return;
	}

	pg_assert_same(array('markup' => 'Hello @user:7 and #order:576', 'labels' => array()), $read[0]);
	pg_assert_same(array('markup' => '- [x] pack', 'labels' => array()), $read[1]);
	pg_assert_same('', $read[2]['markup']);
}

// A checklist or a table is a card that keeps its text as markup: its
// summary names the tags from the names the box was given.
function test_workspace_task_from_message_card_summary_names_tags()
{
	$words = workspace_editor_lists_test_function('tagWords');
	pg_assert_true($words !== '', 'tagWords() is found');
	pg_assert_contains('summary.preview.replace(TOKEN', workspace_editor_lists_test_function('blockNode'));
	pg_assert_contains('tagWords(token, labels[token])', workspace_editor_lists_test_function('markupNodes'));
	pg_assert_contains('tagWords(token, shown)', workspace_editor_lists_test_function('chipNode'));

	$answer = workspace_task_from_message_test_node("var tagNames = {};\n" . $words . "\nconsole.log(JSON.stringify([\n"
		. "  tagWords('<#order:5>', '<#order:5>'), tagWords('<#order:5>', 'Order #15'), tagWords('<#order:5>', '<#order:5>'),\n"
		. "  tagWords('<@user:7>', '@Ada'), tagWords('<@user:7>', ''), tagWords('<#message:3>', 'Message #3')]));\n");

	if ($answer !== null) {
		pg_assert_same(array('#<#order:5>', '#Order #15', '#Order #15', '@Ada', '@Ada', 'Message #3'), $answer);
	}
}

// A message that is one record's card is titled by the record alone.
function test_workspace_task_from_message_title_leaves_card_details_out()
{
	pg_assert_contains('.ws-tag-card-status, .ws-tag-card-meta', workspace_task_from_message_test_method('written'));
}
