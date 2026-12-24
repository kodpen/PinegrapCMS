<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the marks of a record's rich text (the editor's Anchor button):
 * the name the site prints them under and the links that follow them
 * (includes/fn/editor.php, pg_sanitize_rich_text()), the profile that keeps
 * them as typed, and assets/js/pg_text_marks.js, which leads an address
 * naming #name to the mark.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What the Anchor button writes, and a link to it.
function test_rich_text_marks_anchor_and_link()
{
	$text = '<p><a href="#a1">go</a></p><h2><a id="a1" name="a1"></a>Part</h2>';

	pg_assert_same('<p><a href="#t-a1">go</a></p><h2><a id="t-a1"></a>Part</h2>', pg_sanitize_rich_text($text, 'staff'));
	pg_assert_same('<p><a href="#t-a1" rel="nofollow ugc noopener">go</a></p><h2><a rel="nofollow ugc noopener" id="t-a1"></a>Part</h2>', pg_sanitize_rich_text($text));

	pg_assert_same('<a id="t-old"></a>', pg_sanitize_rich_text('<a name="old"></a>', 'staff'), 'an old text with a name only');
	pg_assert_same('<h2 id="t-intro">x</h2>', pg_sanitize_rich_text('<h2 id="intro">x</h2>'), 'an id typed on a heading');
	pg_assert_same('<h2>x</h2>', pg_sanitize_rich_text('<h2 name="intro">x</h2>'), 'a name counts on a link alone');
}

// A text printed twice through the filter (stored filtered, printed filtered)
// reads the same.
function test_rich_text_marks_twice_is_once()
{
	foreach (array('visitor', 'staff') as $profile) {
		$once = pg_sanitize_rich_text('<a href="#çapa b">x</a><a id="çapa b"></a><i id="t-c">c</i>', $profile);
		pg_assert_same($once, pg_sanitize_rich_text($once, $profile), $profile);
		pg_assert_contains('id="t-c"', $once, 'a name typed with the prefix keeps one');
	}
}

// One clean form, the same for the mark and the link.
function test_rich_text_marks_name()
{
	$names = array(
		'a1' => 'a1',
		'Section_2-b' => 'Section_2-b',
		' Section 2.1 ' => 'Section-2-1',
		'çapa-İĞ' => 'çapa-İĞ',
		'%C3%A7apa' => 'çapa',
		'قسم ١' => 'قسم-١',
		'第一章' => '第一章',
		'हिन्दी' => 'हिन्दी',
		't-a1' => 'a1',
		't-' => 't-',
		'"><script>' => '-script-',
		'' => '',
		'...' => '',
		'-_-' => '',
		"\xff" => '',
	);

	foreach ($names as $typed => $clean) {
		pg_assert_same($clean, pg_rich_text_mark_name((string) $typed), (string) $typed);
	}

	pg_assert_same(str_repeat('ç', 100), pg_rich_text_mark_name(str_repeat('ç', 150)), 'length in characters');

	foreach (array('قسم ١', '第一章', 'çapa', 'Section 2.1') as $name) {
		$out = pg_sanitize_rich_text('<a href="#' . $name . '">x</a><a id="' . $name . '" name="' . $name . '"></a>', 'staff');
		$id = 't-' . pg_rich_text_mark_name($name);
		pg_assert_contains('id="' . $id . '"', $out, $name);
		pg_assert_true(preg_match('/href="#([^"]*)"/', $out, $m) === 1 && rawurldecode($m[1]) === $id, 'the link names the mark: ' . $name);
	}
}

// The first of two marks of one name keeps it; a link to something the text
// does not hold stays as typed.
function test_rich_text_marks_same_name_and_foreign_links()
{
	pg_assert_same('<b id="t-a">1</b><b>2</b>', pg_sanitize_rich_text('<b id="a">1</b><b id="a">2</b>'));

	$out = pg_sanitize_rich_text('<a href="#contact">c</a><a href="#">d</a><a href="{path}page#a">e</a><b id="a">1</b>', 'staff');
	pg_assert_same('<a href="#contact">c</a><a href="#">d</a><a href="{path}page#a">e</a><b id="t-a">1</b>', $out);

	pg_assert_same('<a href="#t-new">c</a><a id="t-new"></a>', pg_sanitize_rich_text('<a href="#old">c</a><a id="new" name="old"></a>', 'staff'), 'a mark with two names');
}

// No text puts a bare id or name on a page, whatever is typed.
function test_rich_text_marks_no_bare_name()
{
	$text = '<p id="location" name="body">x</p><a id="forms" name="cookie">y</a><img src="/a.png" name="getElementById" id="config"><b id="...">z</b><b id="x&quot; onclick=&quot;y()">q</b>';

	foreach (array('visitor', 'staff') as $profile) {
		$out = pg_sanitize_rich_text($text, $profile);
		pg_assert_same(0, preg_match('/\sname=/', $out), $profile . ': no name');
		pg_assert_same(0, preg_match('/\sid="(?!t-)/', $out), $profile . ': no bare id');
		pg_assert_same(0, preg_match('/\sonclick/', $out), $profile . ': no handler');
	}
}

// The profile of the staff's own editor keeps marks and links as typed, and
// nothing else the staff profile takes away.
function test_rich_text_marks_editor_profile()
{
	$text = '<p><a href="#çapa 1">go</a></p><h2><a id="çapa 1" name="çapa 1"></a>Part</h2>';
	pg_assert_same($text, pg_sanitize_rich_text($text, 'editor'));

	$other = '<p class="lead" onclick="a()" data-x="1">x</p><script>b()</script><a href="javascript:c()">l</a>';
	pg_assert_same(pg_sanitize_rich_text($other, 'staff'), pg_sanitize_rich_text($other, 'editor'));
	pg_assert_same('<b>z</b>', pg_sanitize_rich_text('<b id="...">z</b>', 'editor'), 'a name without a letter');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_contains("prepare_rich_text_editor_content_for_output(pg_sanitize_rich_text(\$data, 'editor'))", $source, 'Edit Submitted Form');
}

// A text changed in place on the site's Preview is stored under the names it
// was typed with.
function test_rich_text_marks_typed_again()
{
	$typed = '<p><a href="#ç">go</a> <a href="#t-other">o</a></p><a id="ç"></a>';
	pg_assert_same('<p><a href="#ç">go</a> <a href="#t-other">o</a></p><a id="ç"></a>', pg_rich_text_marks_typed(pg_sanitize_rich_text($typed, 'staff')));
	pg_assert_same('<p>t-a</p>', pg_rich_text_marks_typed('<p>t-a</p>'));
}

// The script goes to a page that prints a mark, once.
function test_rich_text_marks_script_on_the_page()
{
	$page = '<html><body><p><a id="t-a" rel="x"></a></p></body></html>';
	pg_assert_same(str_replace('</body>', '<script src="/s/assets/js/pg_text_marks.js" defer></script>' . "\n" . '</body>', $page), pg_rich_text_marks_inject($page, '/s/assets/js/pg_text_marks.js'));

	$with = pg_rich_text_marks_inject($page, '/s/assets/js/pg_text_marks.js');
	pg_assert_same($with, pg_rich_text_marks_inject($with, '/s/assets/js/pg_text_marks.js'), 'once');

	foreach (array('<body><p id="top">x</p></body>', '<body><p title="id">id="t-a"</p></body>', '<body><textarea>&lt;a id="t-a"&gt;</textarea></body>') as $plain) {
		pg_assert_same($plain, pg_rich_text_marks_inject($plain, '/x.js'), 'no mark, no script');
	}

	$last = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
	pg_assert_contains('pg_rich_text_marks_inject($content)', $last, "the page's last pass");
}

// assets/js/pg_text_marks.js run under Node on a stand-in page: the element
// the address leads to, and the name written as the server writes it.
function test_rich_text_marks_script_follows_the_address()
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
	if ($node === '') {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}

	$names = array('a1', ' Section 2.1 ', 'çapa-İĞ', 'قسم ١', '第一章', 'हिन्दी', 't-a1', '...', '-_-', str_repeat('ç', 150));
	$cases = array(
		'mark' => array('#a1', array('t-a1'), '#t-a1'),
		'element' => array('#a1', array('a1', 't-a1'), ''),
		'no mark' => array('#b', array('t-a1'), ''),
		'its own form' => array('#t-a1', array('t-a1'), ''),
		'encoded' => array('#%C3%A7apa', array('t-çapa'), '#t-%C3%A7apa'),
		'cleaned' => array('#Section%202.1', array('t-Section-2-1'), '#t-Section-2-1'),
		'decomposed' => array('#c%CC%A7apa', array('t-çapa'), '#t-%C3%A7apa'),
		'broken' => array('#%E0%A4', array('t-a1'), ''),
		'empty' => array('', array('t-a1'), ''),
	);
	$file = tempnam(sys_get_temp_dir(), 'pgtm') . '.js';
	file_put_contents($file, "var names = " . json_encode($names) . ", cases = " . json_encode($cases) . ", out = { names: [], cases: {} };\n"
		. "var src = require('fs').readFileSync(" . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_text_marks.js') . ", 'utf8');\n"
		. "function run(hash, ids) {\n"
		. "  var gone = '', on = {};\n"
		. "  var els = ids.map(function (id) { return { id: id, style: {}, contains: function () { return false; }, getClientRects: function () { return []; } }; });\n"
		. "  var w = { innerWidth: 1000, innerHeight: 800, location: { hash: hash, href: 'https://shop.example/en/a' + hash, replace: function (u) { gone = u; } },\n"
		. "    setTimeout: function () {}, addEventListener: function (t, f) { on[t] = f; }, getComputedStyle: function () { return { position: 'static', scrollPaddingTop: 'auto', scrollMarginTop: '0px' }; } };\n"
		. "  var d = { readyState: 'interactive', documentElement: { style: {} }, body: { getElementsByTagName: function () { return []; } }, addEventListener: function () {},\n"
		. "    getElementById: function (id) { return els.filter(function (e) { return e.id === id; })[0] || null; },\n"
		. "    getElementsByName: function () { return []; }, querySelectorAll: function () { return els.filter(function (e) { return e.id.indexOf('t-') === 0; }); } };\n"
		. "  new Function('window', 'document', src)(w, d);\n"
		. "  return { gone: gone.replace('https://shop.example/en/a', ''), clean: w.pgTextMarkName };\n"
		. "}\n"
		. "Object.keys(cases).forEach(function (k) { out.cases[k] = run(cases[k][0], cases[k][1]).gone; });\n"
		. "var clean = run('', []).clean; out.names = names.map(clean);\n"
		. "process.stdout.write(JSON.stringify(out));\n");
	$out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	@unlink($file);
	$r = json_decode($out, true);
	pg_assert_true(is_array($r), 'the script runs: ' . substr($out, 0, 300));
	if (!is_array($r)) {
		return;
	}
	pg_assert_same(array_map('pg_rich_text_mark_name', $names), $r['names'], 'the server and the script write one name');
	foreach ($cases as $label => $case) {
		pg_assert_same($case[2], $r['cases'][$label], $label);
	}
}

// The page that stopped short of the mark goes there again, with room for the
// header; the visitor's own wheel ends it, and a reload is left where it is.
function test_rich_text_marks_script_looks_again_where_the_page_stopped()
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));
	if ($node === '') {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgtm') . '.js';
	file_put_contents($file, "var src = require('fs').readFileSync(" . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_text_marks.js') . ", 'utf8');\n"
		. "function run(hash, type, wheel) {\n"
		. "  var on = {}, queue = [], jumps = 0;\n"
		. "  var bar = { offsetHeight: 50, offsetWidth: 1000, contains: function () { return false; }, bar: true };\n"
		. "  var mark = { id: 't-a', style: {}, getClientRects: function () { return [1]; }, getBoundingClientRect: function () { return { top: 3000 - w.pageYOffset }; },\n"
		. "    scrollIntoView: function () { jumps++; w.pageYOffset = 3000 - parseFloat(mark.style.scrollMarginTop); } };\n"
		. "  var w = { innerWidth: 1000, innerHeight: 800, pageYOffset: 2000, location: { hash: hash, href: 'https://shop.example/a' + hash, replace: function () {} },\n"
		. "    performance: true, setTimeout: function (f) { queue.push(f); }, addEventListener: function (t, f) { on[t] = f; },\n"
		. "    getComputedStyle: function (e) { return { position: e.bar ? 'sticky' : 'static', top: e.bar ? '0px' : 'auto', visibility: 'hidden', scrollPaddingTop: 'auto', scrollMarginTop: (e.style && e.style.scrollMarginTop) || '0px' }; } };\n"
		. "  var d = { readyState: 'interactive', documentElement: { style: {}, scrollHeight: 9000 }, body: { getElementsByTagName: function () { return [bar]; } }, addEventListener: function () {},\n"
		. "    getElementById: function (id) { return id === 't-a' ? mark : null; }, getElementsByName: function () { return []; }, querySelectorAll: function () { return [mark]; } };\n"
		. "  new Function('window', 'document', 'performance', src)(w, d, { getEntriesByType: function () { return [{ type: type }]; } });\n"
		. "  if (wheel) on.wheel();\n"
		. "  for (var i = 0; i < 200 && queue.length; i++) queue.shift()();\n"
		. "  return [jumps, w.pageYOffset, queue.length];\n"
		. "}\n"
		. "process.stdout.write(JSON.stringify([run('#a', 'navigate'), run('#t-a', 'navigate'), run('#t-a', 'navigate', true), run('#t-a', 'reload')]));\n");
	$out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1');
	@unlink($file);
	pg_assert_same('[[1,2942,0],[1,2942,0],[0,2000,0],[0,2000,0]]', $out);
}

// The elements of a text with their attributes as a browser reads them; the
// name of a mark and of a link to one is left out.
function rich_text_marks_tree($html)
{
	$document = new DOMDocument();
	$before = libxml_use_internal_errors(true);
	$document->loadHTML('<?xml encoding="utf-8"?><body><div>' . $html . '</div></body>');
	libxml_clear_errors();
	libxml_use_internal_errors($before);
	$tree = array();

	foreach ($document->getElementsByTagName('*') as $element) {
		$line = array($element->nodeName);

		foreach ($element->attributes as $attribute) {
			$value = $attribute->value;

			if (in_array($attribute->name, array('id', 'name'), true)) {
				continue;
			}

			$line[$attribute->name] = (($attribute->name === 'href') && (substr($value, 0, 1) === '#')) ? '#' : $value;
		}

		$tree[] = $line;
	}

	return array($tree, $document->textContent);
}

// Whoever wrote the text, a visitor's answer included: the form for the
// staff's editor holds the elements and attributes of the printed one, and
// only the name of a mark is written another way.
function test_rich_text_marks_editor_lets_nothing_more_through()
{
	$texts = array(
		'<p onclick="x()">a</p><script>x()</script><iframe src="https://shop.example/"></iframe><form><input name="a"></form>',
		'<a href="javascript:x()" id="a" onfocus="x()">a</a><a href="#a" onclick="x()">b</a><a name="b" href="JaVaScRiPt:x()">c</a>',
		'<img src="x" onerror="x()" id="a" name="b"><svg onload="x()"><a id="c">d</a></svg><style>a{}</style>',
		'<b style="position:fixed;color:red" class="modal" data-pg="1" id="config">a</b>',
	);

	foreach (array('name="', 'href="#', 'id="', 'id="t-', 'href="#t-') as $start) {
		foreach (array("'", '%27', '&#39;', '%22', '&quot;', '%26%2339;', '%3E%3Cimg src=x onerror=x()%3E') as $end) {
			$inner = $start . $end . ' onmouseover=x() y="" onfocus=x() z="';
			$texts[] = '<a id="a" title="' . str_replace('"', '&quot;', ' ' . $inner) . '" href="#a">a</a>';
			$texts[] = '<a id="a" title="' . str_replace('"', '&quot;', '<a ' . $inner) . '" lang="b">a</a>';
			$texts[] = '<a ' . $start . $end . ' onmouseover=x() y=">a</a><a href="#a">b</a>';
			$texts[] = '<p>' . str_replace('"', '&quot;', '&lt;a ' . $inner) . '</p>';
		}
	}

	// A name that takes in the quote and the attribute after it.
	$texts[] = '<a id="a" title=" id=&quot;t-" lang="b">a</a><a title=" href=&quot;#t-%27%20lang=&quot;&quot; onmouseover=x() &quot;">b</a>';

	foreach ($texts as $text) {
		$staff = pg_sanitize_rich_text($text, 'staff');
		pg_assert_same(rich_text_marks_tree($staff), rich_text_marks_tree(pg_sanitize_rich_text($text, 'editor')), 'editor: ' . $text);
		pg_assert_same(rich_text_marks_tree($staff), rich_text_marks_tree(pg_rich_text_marks_typed($staff)), 'typed: ' . $text);

		// An answer is stored through the visitor's filter first.
		$answer = pg_sanitize_rich_text($text);
		pg_assert_same(rich_text_marks_tree(pg_sanitize_rich_text($answer, 'staff')), rich_text_marks_tree(pg_sanitize_rich_text($answer, 'editor')), 'answer: ' . $text);
	}
}
