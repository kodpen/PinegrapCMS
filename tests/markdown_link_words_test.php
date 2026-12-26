<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words of a link and of a picture in Markdown that hold
 * square brackets ([New_Image[1].mp4](address)): the site's reader
 * (includes/fn/markdown.php) and its browser twin (assets/js/pg_markdown.js)
 * run over one table, with hostile lines under a time limit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/markdown.php');

// name => array(text, the HTML of its one paragraph).
function markdown_link_words_test_table()
{
	$video = '<a href="https://a.test/v.mp4">';

	return array(
		'the file name of the issue' => array('[New_Image[1].mp4](https://a.test/v.mp4)', $video . 'New_Image[1].mp4</a>'),
		'inside a sentence' => array('See [New_Image[1].mp4](https://a.test/v.mp4) now.', 'See ' . $video . 'New_Image[1].mp4</a> now.'),
		'no brackets' => array('[clip](https://a.test/v.mp4)', $video . 'clip</a>'),
		'brackets nested' => array('[a[b[c]d]e](https://a.test/v.mp4)', $video . 'a[b[c]d]e</a>'),
		'brackets nested deep' => array('[' . str_repeat('[', 40) . 'x' . str_repeat(']', 40) . '](https://a.test/v.mp4)', $video . str_repeat('[', 40) . 'x' . str_repeat(']', 40) . '</a>'),
		'two pairs' => array('[a[1] b[2]](https://a.test/v.mp4)', $video . 'a[1] b[2]</a>'),
		'only a pair' => array('[[1]](https://a.test/v.mp4)', $video . '[1]</a>'),
		'an empty pair' => array('[a[]](https://a.test/v.mp4)', $video . 'a[]</a>'),
		'one that closes too early' => array('[a]b](https://a.test/v.mp4)', '[a]b](https://a.test/v.mp4)'),
		'one that is not closed' => array('[a[b](https://a.test/v.mp4)', $video . 'a[b</a>'),
		'escaped' => array('[a\\]b](https://a.test/v.mp4)', $video . 'a]b</a>'),
		'escaped beside a pair' => array('[a\\[b[1]](https://a.test/v.mp4)', $video . 'a[b[1]</a>'),
		'an escaped start' => array('\\[a[1]](https://a.test/v.mp4)', '[a[1]](https://a.test/v.mp4)'),
		'two on one line' => array('[a[1]](https://a.test/v.mp4) and [b[2]](/b)', $video . 'a[1]</a> and <a href="/b">b[2]</a>'),
		'a link inside the words' => array('[a [b](/b) c](https://a.test/v.mp4)', '<a href="/b">a [b</a> c](https://a.test/v.mp4)'),
		'a pair, then a link inside the words' => array('[a [x] [b](/b) c](https://a.test/v.mp4)', '[a [x] <a href="/b">b</a> c](https://a.test/v.mp4)'),
		'beside an open box' => array('[ ] [a[1]](https://a.test/v.mp4)', '[ ] ' . $video . 'a[1]</a>'),
		'a number without an address' => array('As in [1], see [a[1]](https://a.test/v.mp4) and [2].', 'As in [1], see ' . $video . 'a[1]</a> and [2].'),
		'a pair without an address' => array('[a[1]] (https://a.test/v.mp4)', null),
		'tags' => array('[a[1]](https://a.test/v.mp4) for <#order:1045>', $video . 'a[1]</a> for &lt;#order:1045&gt;'),
		'a tag in the words' => array('[a[1] <#order:1045>](https://a.test/v.mp4)', $video . 'a[1] &lt;#order:1045&gt;</a>'),
		'a mark in the words' => array('[**a[1]**](https://a.test/v.mp4)', $video . '<strong>a[1]</strong></a>'),
		'code in the words' => array('[`a[1`]](https://a.test/v.mp4)', '[<code>a[1</code>]](https://a.test/v.mp4)'),
		'a title' => array('[a[1]](https://a.test/v.mp4 "T[2]")', '<a href="https://a.test/v.mp4" title="T[2]">a[1]</a>'),
		'round brackets in the address' => array('[a[1]](https://a.test/v_(2).mp4)', '<a href="https://a.test/v_(2).mp4">a[1]</a>'),
		'a line end in the words' => array("[a[1]\nb](https://a.test/v.mp4)", null),
		'a script address' => array('[a[1]](javascript:alert(1))', 'a[1]'),
		'a script address in mixed case' => array('[a[1]](JaVaScRiPt:alert(1))', 'a[1]'),
		'markup in the words' => array('[a[<img src=x onerror=alert(1)>]](https://a.test/v.mp4)', $video . 'a[&lt;img src=x onerror=alert(1)&gt;]</a>'),
		'a quote in the words' => array('[a["x"]](https://a.test/v.mp4)', $video . 'a[&quot;x&quot;]</a>'),
		'a picture' => array('![a[1].png](/a.png)', '<img src="/a.png" alt="a[1].png" class="img-fluid" loading="lazy">'),
		'a picture without words' => array('![](/a.png)', '<img src="/a.png" alt="" class="img-fluid" loading="lazy">'),
		'a picture at a script address' => array('![a[1]](javascript:alert(1))', 'a[1]'),
		'a picture with markup in its words' => array('![a["><b>]](/a.png)', '<img src="/a.png" alt="a[&quot;&gt;&lt;b&gt;]" class="img-fluid" loading="lazy">'),
		'a linked picture' => array('[![a[1]](/a.png)](/b)', '<a href="/b"><img src="/a.png" alt="a[1]" class="img-fluid" loading="lazy"></a>'),
		'words that are empty' => array('[](https://a.test/v.mp4)', '[](https://a.test/v.mp4)'),
	);
}

// Lines made to keep a reader of brackets busy.
function markdown_link_words_test_hostile()
{
	return array(
		'open brackets' => str_repeat('[', 60000),
		'closed brackets' => str_repeat(']', 60000),
		'deep pairs' => str_repeat('[', 30000) . str_repeat(']', 30000),
		'deep pairs and an address' => str_repeat('[', 30000) . 'x' . str_repeat(']', 30000) . '(/a)',
		'pairs' => str_repeat('[]', 30000),
		'open brackets and an address' => str_repeat('[a', 30000) . '](/a)',
		'addresses not closed' => str_repeat('[a](', 20000),
		'addresses with a title not closed' => str_repeat('[a](/b "', 12000),
		'picture starts' => str_repeat('![', 30000),
		'half links' => str_repeat('[a]b](/c', 12000),
		'links in links' => str_repeat('[', 20000) . str_repeat('](/a)', 20000),
	);
}

// The browser twin's answer for each text, with the slowest one's time in
// milliseconds last; null when Node cannot be run.
function markdown_link_words_test_twin($texts)
{
	$out = array();
	$status = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $status);
	}

	if ($status !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmdwords');
	file_put_contents($file, "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_markdown.js') . "\n"
		. 'var texts = ' . json_encode(array_values($texts), JSON_UNESCAPED_UNICODE) . ", slowest = 0;\n"
		. "var drawn = texts.map(function (s) { var t = Date.now(), h = window.PGMarkdown.html(s); slowest = Math.max(slowest, Date.now() - t); return h; });\n"
		. 'console.log(JSON.stringify(drawn.concat([slowest])));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . substr(implode("\n", $out), 0, 400));

	return json_decode(implode("\n", $out), true);
}

function test_markdown_link_words_site()
{
	foreach (markdown_link_words_test_table() as $name => $case) {
		$html = pg_markdown_html($case[0]);

		if ($case[1] === null) {
			pg_assert_true(strpos($html, 'href="https://a.test/v.mp4">a[1]') === false, $name);
			continue;
		}

		pg_assert_same('<p>' . $case[1] . '</p>', trim($html), $name);
	}
}

function test_markdown_link_words_twin_is_equal()
{
	$table = markdown_link_words_test_table();
	$twin = markdown_link_words_test_twin(array_map(function ($case) {
		return $case[0];
	}, $table));

	if ($twin === null) {
		pg_assert_true(true, 'Node cannot be run: the twin is not read');
		return;
	}

	foreach (array_keys($table) as $i => $name) {
		pg_assert_same(pg_markdown_html($table[$name][0]), $twin[$i], $name);
	}
}

// A hostile line is drawn soon, and never as nothing, with PCRE's compiler
// and without it, and when its limit is low.
function test_markdown_link_words_hostile_lines()
{
	$lines = markdown_link_words_test_hostile();
	$drawn = array();
	$jit = ini_get('pcre.jit');
	$limit = ini_get('pcre.backtrack_limit');

	foreach (array(array('1', '1000000'), array('0', '1000000'), array('0', '20000')) as $set) {
		ini_set('pcre.jit', $set[0]);
		ini_set('pcre.backtrack_limit', $set[1]);

		foreach ($lines as $name => $line) {
			$at = microtime(true);
			$text = pg_markdown_bracketed(pg_markdown_bracketed($line, true, function ($words) {
				return $words;
			}), false, function ($words) {
				return $words;
			});
			$took = microtime(true) - $at;
			pg_assert_true($took < 1.5, $name . ' (jit ' . $set[0] . ', limit ' . $set[1] . ') took ' . round($took, 2) . ' s');
			pg_assert_true(is_string($text) && ($text !== ''), $name . ' is not drawn as nothing');
		}
	}

	ini_set('pcre.jit', $jit);
	ini_set('pcre.backtrack_limit', $limit);

	foreach ($lines as $name => $line) {
		$at = microtime(true);
		$drawn[$name] = pg_markdown_html($line);
		$took = microtime(true) - $at;
		pg_assert_true($took < 1.5, $name . ' drawn whole took ' . round($took, 2) . ' s');
		pg_assert_true(strlen($drawn[$name]) > 100, $name . ' has its text');
	}

	$twin = markdown_link_words_test_twin($lines);

	if ($twin !== null) {
		pg_assert_true(array_pop($twin) < 1500, 'the twin draws each line soon');
		pg_assert_true(array_values($drawn) === $twin, 'the twin draws the hostile lines the same');
	}
}

// A very long address was more than the old pattern could hold: the
// paragraph came out empty.
function test_markdown_link_words_long_address()
{
	$html = pg_markdown_html('Before [a[1]](https://a.test/' . str_repeat('x', 200000) . ') after');

	pg_assert_true(strpos($html, 'Before ') !== false, 'the words before stay');
	pg_assert_true(strpos($html, '>a[1]</a> after') !== false, 'the link is drawn');
}
