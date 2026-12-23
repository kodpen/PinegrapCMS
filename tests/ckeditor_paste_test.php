<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the rich text editor makes of a paste from another program
 * (assets/js/pg_ckeditor_source.js): the answer of a pasted picture's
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
