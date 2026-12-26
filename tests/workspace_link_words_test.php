<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words of a [words](address) link in the Workspace that hold
 * square brackets ([New_Image[1].mp4](address)): one table through the
 * server (ws_format_text()) and the writing box (inlineNodes()), the other
 * places that read the form, the way back from the box, and hostile lines
 * under a time limit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/blocks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_media.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screens.php');
require_once(__DIR__ . '/workspace_editor_links_test.php');
require_once(__DIR__ . '/workspace_editor_written_test.php');
require_once(__DIR__ . '/note_docx_test.php');
require_once(__DIR__ . '/document_reader_test.php');

// Each line and how it reads, a link written <address|words>.
function workspace_link_words_test_table()
{
	return array(
		'[New_Image[1].mp4](https://a.test/v.mp4)' => '<https://a.test/v.mp4|New_Image[1].mp4>',
		'See [clip](https://a.test/v.mp4).' => 'See <https://a.test/v.mp4|clip>.',
		'[a[b[c]d]e](https://a.test/v)' => '<https://a.test/v|a[b[c]d]e>',
		'[a[1] b[2]](https://a.test/v)' => '<https://a.test/v|a[1] b[2]>',
		'[[1]](https://a.test/v)' => '<https://a.test/v|[1]>',
		'[a[1]](https://a.test/v) and [b[2]](https://a.test/w)' => '<https://a.test/v|a[1]> and <https://a.test/w|b[2]>',
		'[a]b](https://a.test/v)' => '[a]b](https://a.test/v)',
		'[a[b](https://a.test/v)' => '<https://a.test/v|a[b>',
		'[a [b](https://a.test/w) c](https://a.test/v)' => '<https://a.test/w|a [b> c](https://a.test/v)',
		'[a [x] [b](https://a.test/w) c](https://a.test/v)' => '[a [x] <https://a.test/w|b> c](https://a.test/v)',
		'[ ] [a[1]](https://a.test/v)' => '[ ] <https://a.test/v|a[1]>',
		'As in [1], [a[1]](https://a.test/v) and [2].' => 'As in [1], <https://a.test/v|a[1]> and [2].',
		'[**a[1]**](https://a.test/v)' => '<https://a.test/v|a[1]>',
	);
}

// The server's HTML with each link written <address|words>, a bare address
// as itself.
function workspace_link_words_test_shown($html)
{
	$html = preg_replace_callback('#<a href="([^"]*)"[^>]*>(.*?)</a>#', function ($match) {
		$words = strip_tags($match[2]);

		return ($words === $match[1]) ? $words : "\x02" . $match[1] . '|' . $words . "\x03";
	}, $html);

	return html_entity_decode(strtr(strip_tags($html), array("\x02" => '<', "\x03" => '>')), ENT_QUOTES, 'UTF-8');
}

function test_workspace_link_words_server_and_box()
{
	$table = workspace_link_words_test_table();
	$steps = array();

	foreach ($table as $line => $expected) {
		$steps[] = array('links', $line);
		pg_assert_same($expected, workspace_link_words_test_shown(ws_format_text($line)), 'server: ' . $line);
	}

	$box = workspace_editor_links_test_run($steps);

	if ($box === null) {
		return;
	}

	foreach (array_values($table) as $i => $expected) {
		pg_assert_same($expected, $box[$i], 'box: ' . $steps[$i][1]);
	}
}

// An address that was no link stays none, and markup stays text.
function test_workspace_link_words_safety()
{
	foreach (array('javascript:alert(1)', 'JaVaScRiPt:alert', 'data:text/html,x', '//other.test/x', '/\\other.test') as $address) {
		$html = ws_format_text('[a[1]](' . $address . ')');
		pg_assert_true(strpos($html, '<a ') === false, $address . ' is no link: ' . $html);
	}

	$html = ws_format_text('[a[<img src=x onerror=alert(1)>]](https://a.test/v)');
	pg_assert_true(strpos($html, '<img') === false, 'markup in the words is text');
	pg_assert_true(strpos($html, 'a[&lt;img src=x onerror=alert(1)&gt;]</a>') !== false, 'and the link is drawn: ' . $html);
	pg_assert_true(strpos(ws_format_text('[a[1]](/pg/x.php)'), '<a href="/pg/x.php"') === 0, 'an address on this site');
}

function test_workspace_link_words_other_readers()
{
	$line = '[New_Image[1].mp4](https://a.test/pg/v.mp4)';

	pg_assert_same('See New_Image[1].mp4 now', ws_plain_text(array('id' => 0), 'See ' . $line . ' now', array()), 'the push line and the plain text');

	$media = ws_note_media_line($line, 'a.test/pg/');
	pg_assert_true(is_array($media), 'a line that is only the link is the file');
	pg_assert_same('New_Image[1].mp4', $media['label'] ?? null, 'called by its words');
	pg_assert_true(ws_note_media_line('[a](https://a.test/pg/v.mp4) [b](https://a.test/pg/w.mp4)', 'a.test/pg/') === null, 'two links are no file line');

	$docx = note_docx_test_read('T', 'See ' . $line . ' now');
	pg_assert_true(strpos($docx['html'], '](') === false, 'Word: no raw form: ' . $docx['html']);
	pg_assert_true(strpos($docx['html'], 'New_Image[1].mp4') !== false, 'Word: the words');

	pg_assert_same('New_Image[1].mp4', ws_wtable_import_note_cell($line), 'a cell of an imported table');

	$sum = ws_calc_inline('[a[1]](https://a.test/2) 3 + 4 =');
	pg_assert_same(7.0, isset($sum['value']) ? (float) $sum['value'] : null, 'the figures of a link are not added');

	pg_assert_same('Take plan[1] now', ws_note_import_relink('Take [plan[1]](missing.pdf) now', function ($link) {
		return $link['label'];
	}), 'a file of an import');
	pg_assert_same('[a[1].png](a.png)', ws_note_import_inline('![a[1].png](a.png)'), 'a picture of an import');
	pg_assert_same('[a[1]](https://a.test/v)', ws_note_import_inline('[a[1]](https://a.test/v "T")'), 'a titled link of an import');
}

// A link to a screen the reader may not open stays its words, with
// brackets in them as without.
function test_workspace_link_words_screen_check()
{
	$check = ws_talk_screen_links_check('See [Users [1]](https://example.com/pg/view_users.php).', array(), array('view_users.php' => 'Users'), 'https://example.com/pg/', function () {
		return true;
	});

	pg_assert_same('See Users [1].', $check['text']);
}

// What the box draws as a link is written back as it was.
function test_workspace_link_words_written_back()
{
	$written = workspace_editor_written_test_run(array(
		array(array('a', 'https://a.test/v.mp4', 'New_Image[1].mp4')),
		array(array('a', 'https://a.test/v', 'a[b[c]]')),
		array(array('a', 'https://a.test/v', 'a]b')),
		array(array('a', 'https://a.test/v', 'a [b](c) d')),
	));

	if ($written === null) {
		return;
	}

	pg_assert_same('[New_Image[1].mp4](https://a.test/v.mp4)', $written[0]);
	pg_assert_same('[a[b[c]]](https://a.test/v)', $written[1]);
	pg_assert_same('[ab](https://a.test/v)', $written[2], 'one bracket alone goes');
	pg_assert_same('[a b(c) d](https://a.test/v)', $written[3], 'a link written in the words goes');
}

// The Studio's answers and the document reader read the form too.
function test_workspace_link_words_other_scripts()
{
	$read = document_reader_test_read("# Shop\n\nWords.\n\n## Inside\n\n![The oven[1]](oven.jpg)\n\n![The shop](shop.jpg)\n");

	if ($read === null) {
		return;
	}

	$json = json_encode($read);
	pg_assert_true(strpos($json, '![') === false, 'the picture line is read: ' . $json);

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	$from = strpos($source, 'function words(text)');
	$part = substr($source, $from, strpos($source, "\n    }\n", $from) - $from + 7);
	$file = tempnam(sys_get_temp_dir(), 'pgaiwords');
	file_put_contents($file, "var window = { location: { href: 'https://a.test/pg/', origin: 'https://a.test' } };\n"
		. "function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\"/g, '&quot;'); }\n"
		. $part . "\nconsole.log(words('[Orders [1]](/pg/o.php) [x[1]](https://b.test/) [y[<b>]](/pg/y.php)'));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	pg_assert_same('<a class="sd-ai-link" href="https://a.test/pg/o.php" target="_blank" rel="noopener">Orders [1]</a> [x[1]](https://b.test/) '
		. '<a class="sd-ai-link" href="https://a.test/pg/y.php" target="_blank" rel="noopener">y[&lt;b&gt;]</a>', implode("\n", $out));
}

function workspace_link_words_test_plain($text)
{
	return ws_plain_text(array('id' => 0), $text, array());
}

// A line made to keep the patterns busy is read soon and never lost.
function test_workspace_link_words_hostile_lines()
{
	$lines = array(
		'open brackets' => str_repeat('[', 20000),
		'pairs' => str_repeat('[]', 10000),
		'pairs in open brackets' => str_repeat('[[a][b]', 4000),
		'deep pairs' => str_repeat('[', 10000) . str_repeat(']', 10000),
		'long runs' => str_repeat('[' . str_repeat('a', 290) . '[' . str_repeat('b', 290) . ']', 60),
		'addresses not closed' => str_repeat('[a[1]](https://a.test/', 1500),
	);
	$jit = ini_get('pcre.jit');
	$steps = array();

	foreach (array('1', '0') as $set) {
		ini_set('pcre.jit', $set);

		foreach ($lines as $name => $line) {
			foreach (array('ws_format_text', 'workspace_link_words_test_plain', 'ws_note_import_inline') as $reader) {
				$at = microtime(true);
				$text = $reader($line);
				$took = microtime(true) - $at;
				pg_assert_true($took < 1.5, $reader . ', ' . $name . ' (jit ' . $set . ') took ' . round($took, 2) . ' s');
				pg_assert_true(is_string($text) && ($text !== ''), $reader . ', ' . $name . ' (jit ' . $set . ') is not lost');
			}
		}
	}

	ini_set('pcre.jit', $jit);

	foreach ($lines as $line) {
		$steps[] = array('links', $line);
	}

	$at = microtime(true);

	if (workspace_editor_links_test_run($steps) !== null) {
		pg_assert_true(microtime(true) - $at < 5, 'the box reads them soon');
	}
}
