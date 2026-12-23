<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the rich text editor makes of a paste from another program
 * (assets/js/pg_ckeditor_source.js): the answer of a pasted picture's
 * upload, and window.pgCkeditorPasteRules(), the rules the pasted HTML goes
 * through.
 * The JavaScript runs in Node against a stand-in CKEDITOR; skipped where
 * Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body after pg_ckeditor_source.js. handlers holds what the file
// listens to on an editor, by event. el(name, attributes, children) builds an
// element, clean(element, left) runs the paste rules over it as CKEditor's
// filter does and writes the result as text. Null when Node cannot run.
function ckeditor_paste_test_run($body)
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

	$script = <<<'JS'
var window = {}, document = {}, handlers = {};
var editor = { on: function (name, fn) { handlers[name] = fn; } };
var CKEDITOR = {
	plugins: { get: function () { return null; }, add: function () {} },
	on: function (name, fn) { if (name === 'instanceCreated') fn({ editor: editor }); }
};
function el(name, attributes, children) {
	var element = { name: name, attributes: attributes || {}, children: children || [] };
	element.children.forEach(function (child) { if (child.name) child.parent = element; });
	return element;
}
function clean(element, left) {
	var rule = window.pgCkeditorPasteRules(left || {}).elements.$;
	function write(node) {
		if (typeof node === 'string') return node;
		if (rule(node) === false) return '';
		var inner = node.children.map(write).join('');
		if (!node.name) return inner;
		return '<' + node.name + Object.keys(node.attributes).map(function (key) { return ' ' + key + '="' + node.attributes[key] + '"'; }).join('') + '>' + inner + '</' + node.name + '>';
	}
	return write(element);
}
function answer(text) {
	var event = { data: { fileLoader: { xhr: { responseText: text } } }, stopped: false, cancelled: false,
		stop: function () { event.stopped = true; }, cancel: function () { event.cancelled = true; } };
	handlers.fileUploadResponse(event);
	return [event.data.url || '', event.data.message || '', event.stopped, event.cancelled];
}
JS;
	$script .= "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_ckeditor_source.js') . "\n"
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));';

	$file = tempnam(sys_get_temp_dir(), 'pgckpaste') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The upload address answers with the script of the dialogs' hidden frame.
function test_ckeditor_paste_upload_answer()
{
	$script = function ($url, $message) {
		return '<script>window.parent.CKEDITOR.tools.callFunction("", "' . escape_javascript($url) . '", "' . escape_javascript($message) . '")</script>';
	};

	$out = ckeditor_paste_test_run('return ' . json_encode(array(
		$script('/image-1.png', ''),
		$script('', "Dosya \"a.png\" çok büyük.\nTekrar deneyin: it's"),
		'<html>Login</html>',
	)) . '.map(answer);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('/image-1.png', '', true, false), $out[0], 'the stored picture address is read');
	pg_assert_same(array('', "Dosya \"a.png\" çok büyük.\nTekrar deneyin: it's", true, true), $out[1], 'a refusal is said in its own words');
	pg_assert_same(array('', '', false, false), $out[2], 'another answer is left to CKEditor');
}

// A picture only the writer can open is left out and reported; one with a
// public address stays. A link to a file on the computer keeps its text.
function test_ckeditor_paste_private_pictures_and_links()
{
	$out = ckeditor_paste_test_run('
		var left = {}, none = {}, docs = {};
		return [
			["file:///C:/Users/ali/clip_image002.png", "cid:ii_1", "blob:https://example.com/1", "https://mail.google.com/mail/u/0?attid=0.1"].map(function (src) { return clean(el("img", { src: src }), left); }).join(""),
			left,
			clean(el("p", {}, [el("a", { href: "file:///C:/fiyat.docx" }, ["fiyat"]), " ", el("a", { href: "https://example.com/" }, ["site"])]), none),
			clean(el("img", { src: "https://example.com/a.png" }), docs) + clean(el("img", { src: "/a.png" }), docs) + clean(el("img", { src: "data:image/png;base64,AA" }), docs),
			Object.keys(docs).length,
			clean(el("img", { src: "https://lh7-rt.googleusercontent.com/docsz/AB?key=1" }), docs) !== "" && docs.docsPictures,
			none
		];
	');

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out[0], 'no picture nobody else can open');
	pg_assert_same(array('pictures' => true), $out[1], 'the writer is told');
	pg_assert_same('<p>fiyat <a href="https://example.com/">site</a></p>', $out[2], 'a file link keeps its text only');
	pg_assert_same('<img src="https://example.com/a.png"></img><img src="/a.png"></img><img src="data:image/png;base64,AA"></img>', $out[3], 'other pictures stay');
	pg_assert_same(0, $out[4], 'and nothing is said about them');
	pg_assert_same(true, $out[5], 'a Google Docs picture stays with a word of warning');
	pg_assert_same(array('links' => true), $out[6], 'the file link is reported');
}

// Every text the rules can ask for is in the editor's config, on every screen
// and site page with an editor.
function test_ckeditor_paste_config()
{
	$config = pg_ckeditor_paste_config(true);

	pg_assert_same(1, preg_match('/^pgPaste: (\{.*\}),$/s', $config, $found), 'one config line');
	pg_assert_same(array('pictures', 'docsPictures', 'links', 'comments'), array_keys(json_decode($found[1], true)), 'the texts');
	pg_assert_true($config !== pg_ckeditor_paste_config(false), 'an editor without upload does not name the Image button');
	pg_assert_true(strpos($config, '</') === false, 'safe inside a script');

	$code = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');
	pg_assert_contains("pg_ckeditor_paste_config(\$output_filebrowser_properties !== '')", $code, 'get_wysiwyg_editor_code() prints it');
}

// Word's comments, their marks and tracked deletions never reach the page.
function test_ckeditor_paste_word_comments()
{
	$out = ckeditor_paste_test_run('
		var left = {}, none = {};
		return [
			clean(el("div", {}, [
				el("p", {}, ["Metin ", el("a", {}, ["yorumlu"]), el("a", { "class": "msocomanchor", href: "#_msocom_1" }, ["[A1]"]),
					el("del", { cite: "mailto:Ali" }, ["eski"]), el("ins", { cite: "mailto:Ali" }, ["yeni"])]),
				el("hr", { "class": "msocomoff" }),
				el("div", { "class": "msocomtxt", id: "_com_1" }, [el("p", { "class": "MsoCommentText" }, ["gizli"])])
			]), left),
			left,
			clean(el("p", {}, [el("del", {}, ["100 TL"]), " 80 TL"]), none),
			Object.keys(none).length
		];
	');

	if ($out === null) {
		return;
	}

	pg_assert_same('<div><p>Metin yorumluyeni</p></div>', $out[0], 'only the text itself');
	pg_assert_same(array('comments' => true), $out[1], 'the writer is told');
	pg_assert_same('<p><del>100 TL</del> 80 TL</p>', $out[2], 'a struck-out price on a web page stays');
	pg_assert_same(0, $out[3], 'with nothing said');
}

// What runs on the page the text was copied from does not come along.
function test_ckeditor_paste_foreign_code()
{
	$out = ckeditor_paste_test_run('
		return clean(el("div", { onclick: "track()", "class": "x" }, [
			el("script", {}, ["a()"]), el("style", {}, ["p{}"]),
			el("img", { src: "https://example.com/a.png", onerror: "a()", alt: "on" }),
			el("a", { href: " java" + "script:a()" }, ["aç"]),
			el("iframe", { src: "https://example.com/video", srcdoc: "x" })
		]));
	');

	if ($out === null) {
		return;
	}

	pg_assert_same('<div class="x"><img src="https://example.com/a.png" alt="on"></img>aç<iframe src="https://example.com/video"></iframe></div>', $out, 'content without code');
}

// Plain black on white takes the page's colours; a chosen colour stays and is
// readable on the background it was chosen for.
function test_ckeditor_paste_plain_colors()
{
	$out = ckeditor_paste_test_run('
		function span(style, children) { return el("span", { style: style }, children || ["a"]); }
		return [
			span("color:black"), span("font-size:11pt; color:#000000; background-color:transparent"),
			span("background:white; color:rgb(33, 37, 41)"), span("color:windowtext"), span("color:#ffffff"),
			span("color:#c00000"), span("border-color:#c00000"), span("color:#2f5496"),
			span("background:yellow"), span("background-color:#fff2cc", [span("color:black")]),
			span("background-color:#1f3864", [span("color:white"), span("background:white;color:black")]),
			el("font", { color: "#000000" }, ["a"]), el("td", { bgcolor: "#FFFFFF" }, ["a"]),
			span("background-color:rgba(0, 0, 0, 0)")
		].map(function (element) { return clean(element); });
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'<span>a</span>',
		'<span style="font-size:11pt; background-color:transparent">a</span>',
		'<span>a</span>',
		'<span>a</span>',
		'<span>a</span>',
		'<span style="color:#c00000">a</span>',
		'<span style="border-color:#c00000">a</span>',
		'<span style="color:#2f5496">a</span>',
		'<span style="background:yellow;color:#000000">a</span>',
		'<span style="background-color:#fff2cc;color:#000000"><span style="color:black">a</span></span>',
		'<span style="background-color:#1f3864"><span style="color:white">a</span><span style="background:white;color:black">a</span></span>',
		'<font>a</font>',
		'<td>a</td>',
		'<span style="background-color:rgba(0, 0, 0, 0)">a</span>',
	), $out, 'colours');
}

// A plain black border keeps its line and loses its colour, so it draws in the
// text's colour; any other colour and a border on a kept background stay.
function test_ckeditor_paste_plain_borders()
{
	$out = ckeditor_paste_test_run('
		function td(style, attributes) { var all = attributes || {}; if (style) all.style = style; return el("td", all, ["a"]); }
		return [
			td("border:1px solid black"), td("border:solid windowtext 1.0pt;padding:0cm 5.4pt"),
			td("border-left:solid #000000 1pt;border-right:solid rgb(0, 0, 0) 1pt"), td("border:none;border-bottom:1px solid #000"),
			td("border-width:1px;border-style:solid;border-color:#000000 #000000 black"), td("border-top-color:windowtext"),
			td("border:1px solid #4472c4"), td("border:1px solid white"), td("border-color:black #c00000"),
			td("border:1px solid black;background-color:#fff2cc"), td("border:1px solid black;background:white"),
			td("border:1px solid black !important"), td("border-collapse:collapse;border-spacing:0"),
			el("table", { border: "1", bordercolor: "#000000" }, ["a"]), el("table", { bordercolor: "#4472c4" }, ["a"]),
			el("tr", { style: "background:#1f3864" }, [td("border:1px solid black")])
		].map(function (element) { return clean(element); });
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'<td style="border:1px solid">a</td>',
		'<td style="border:solid 1.0pt;padding:0cm 5.4pt">a</td>',
		'<td style="border-left:solid 1pt;border-right:solid 1pt">a</td>',
		'<td style="border:none;border-bottom:1px solid">a</td>',
		'<td style="border-width:1px;border-style:solid">a</td>',
		'<td>a</td>',
		'<td style="border:1px solid #4472c4">a</td>',
		'<td style="border:1px solid white">a</td>',
		'<td style="border-color:black #c00000">a</td>',
		'<td style="border:1px solid black;background-color:#fff2cc;color:#000000">a</td>',
		'<td style="border:1px solid">a</td>',
		'<td style="border:1px solid !important">a</td>',
		'<td style="border-collapse:collapse;border-spacing:0">a</td>',
		'<table border="1">a</table>',
		'<table bordercolor="#4472c4">a</table>',
		'<tr style="background:#1f3864"><td style="border:1px solid black">a</td></tr>',
	), $out, 'borders');
	pg_assert_same(false, strpos(implode('', $out), 'currentcolor'));
}

// The colour Word and Google Docs give a heading by default is dropped inside
// a heading only: in a paragraph the writer picked it.
function test_ckeditor_paste_heading_colors()
{
	$out = ckeditor_paste_test_run('
		function span(style) { return el("span", { style: style }, ["a"]); }
		return [
			el("h1", { style: "color:#2f5496" }, ["a"]), el("h2", {}, [span("font-size:13pt; color:#2F5496")]),
			el("h3", {}, [span("color:rgb(31, 55, 99)")]), el("h4", {}, [span("color:#666666")]),
			el("h1", {}, [el("strong", {}, [span("color:#0f4761")])]),
			el("h2", {}, [span("color:#c00000")]), el("p", {}, [span("color:#2f5496")]), el("p", {}, [span("color:#666666")]),
			el("h2", { style: "background:#fff2cc" }, [span("color:#2f5496")]), el("h2", {}, [el("font", { color: "#2f5496" }, ["a"])])
		].map(function (element) { return clean(element); });
	');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'<h1>a</h1>',
		'<h2><span style="font-size:13pt">a</span></h2>',
		'<h3><span>a</span></h3>',
		'<h4><span>a</span></h4>',
		'<h1><strong><span>a</span></strong></h1>',
		'<h2><span style="color:#c00000">a</span></h2>',
		'<p><span style="color:#2f5496">a</span></p>',
		'<p><span style="color:#666666">a</span></p>',
		'<h2 style="background:#fff2cc;color:#000000"><span style="color:#2f5496">a</span></h2>',
		'<h2><font>a</font></h2>',
	), $out, 'heading colours');
}

// A table or a picture wider than a phone takes the width of its place; a
// small one keeps its own.
function test_ckeditor_paste_wide_table_and_picture()
{
	$out = ckeditor_paste_test_run('
		function table(attributes, widths) {
			return el("table", attributes, [el("tbody", {}, [el("tr", {}, widths.map(function (width) { return el("td", { style: "width:" + width + ";white-space:nowrap" }, ["a"]); }))])]);
		}
		return [
			table({ width: "1200", style: "width:1200px; border:none" }, ["900px", "300px"]),
			table({ style: "table-layout:fixed;width:468pt" }, ["234pt", "234pt"]),
			table({}, ["400px", "400px"]),
			table({ style: "width:200px" }, ["100px", "100px"]),
			table({ style: "width:100%" }, ["50%", "50%"]),
			el("img", { src: "/a.png", style: "width:1200px; height:800px", height: "800" }),
			el("img", { src: "/a.png", width: "120", height: "80" })
		].map(function (element) { return clean(element); });
	');

	if ($out === null) {
		return;
	}

	$row = function ($first, $second) {
		return '<tbody><tr><td' . $first . '>a</td><td' . $second . '>a</td></tr></tbody></table>';
	};

	pg_assert_same(array(
		'<table style="border:none;width:100%">' . $row(' style="width:75%"', ' style="width:25%"'),
		'<table style="width:100%">' . $row(' style="width:50%"', ' style="width:50%"'),
		'<table style="width:100%">' . $row(' style="width:50%"', ' style="width:50%"'),
		'<table style="width:200px">' . $row(' style="width:100px;white-space:nowrap"', ' style="width:100px;white-space:nowrap"'),
		'<table style="width:100%">' . $row(' style="width:50%;white-space:nowrap"', ' style="width:50%;white-space:nowrap"'),
		'<img src="/a.png" style="max-width:100%;height:auto" width="1200"></img>',
		'<img src="/a.png" width="120" height="80"></img>',
	), $out, 'widths');
}
