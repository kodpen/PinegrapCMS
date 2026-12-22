<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The chip of a tagged record in a form (chipNode() of
 * assets/js/workspace.js) carries the record's whole name as its title,
 * letter for letter: a name is never read as formatting marks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_chip_title_is_the_whole_name()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$found = preg_match('/\n    function chipNode\(ref, onRemove\) \{\n.*?\n    \}\n/s', $source, $match);

	pg_assert_same(1, $found, 'chipNode() found');

	if (!$found || !function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgchip');
	file_put_contents($file, 'function el(tag, name, text) { return { tag: tag, text: text || "", title: "", kids: [], appendChild: function (n) { this.kids.push(n); return n; }, addEventListener: function () {} }; }' . "\n"
		. 'function badgedIcon() { return el("i"); } function button() { return el("button"); } function t(k) { return k; }' . "\n"
		. $match[0] . "\n"
		. 'var name = "A *bold* <b>throw</b> & `blanket`";' . "\n"
		. 'console.log(JSON.stringify([chipNode({ type: "product", label: name }).title, chipNode({ type: "contact", label: name, url: "x" }, function () {}).title, chipNode({ type: "product" }).title]));');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$name = 'A *bold* <b>throw</b> & `blanket`';
	pg_assert_same(array($name, $name, ''), json_decode(implode("\n", $out), true), 'the name as it is stored, on a chip and on a link; none without a name: ' . implode(' ', $out));
}
