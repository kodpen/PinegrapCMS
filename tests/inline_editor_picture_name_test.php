<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The name a picture of a site page hands to the Artifact Canvas in edit
 * mode: software.inline_editing.picture_name() of frontend.src.js and of its
 * hand-edited twin frontend.min.js on the same addresses. Every local
 * picture of a page carries its version (?v=, pg_version_assets()), which
 * without_versions() takes out again when a region is saved. Runs in Node;
 * skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a function's source in Node over a list of addresses on a page of
// https://www.example.com; null when Node cannot run.
function inline_editor_picture_name_test_run($function, array $addresses)
{
	$status = 1;
	$out = array();

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $status);
	}

	if ($status !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgpicture');
	file_put_contents($file, 'var window = { location: new URL("https://www.example.com/tr/about?edit=1") };'
		. "\nvar name = " . $function . ";\n"
		. 'console.log(JSON.stringify(' . json_encode($addresses) . '.map(function (a) { return name(a); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return ($status === 0) ? json_decode(implode("\n", $out), true) : null;
}

// array(address, name; '' for no button, what it is).
function inline_editor_picture_name_test_cases()
{
	return array(
		array('/ebook.jpg', 'ebook.jpg', 'a plain address'),
		array('/ebook.jpg?v=1766390400', 'ebook.jpg', 'a version'),
		array('/ebook.jpg#cover', 'ebook.jpg', 'a fragment'),
		array('/ebook.jpg?v=1#cover', 'ebook.jpg', 'a version and a fragment'),
		array('/ebook.jpg?back=/a/b.pdf', 'ebook.jpg', 'a slash and a dot in the query'),
		array('/ebook.jpg#/x.pdf', 'ebook.jpg', 'a slash and a dot in the fragment'),
		array('ebook.PNG?v=1', 'ebook.PNG', 'no slash, upper case'),
		array('  /ebook.gif?v=1  ', 'ebook.gif', 'spaces around'),
		array('/site/photo.v2.final.jpeg?v=1', 'photo.v2.final.jpeg', 'dots in the name'),
		array('/my%20photo.jpg?v=1', 'my photo.jpg', 'an encoded space'),
		array('/my photo.jpg?v=1', 'my photo.jpg', 'a space as written'),
		array('/%C3%A7i%C3%A7ek%20%C4%B1%C5%9F%C4%B1k.jpg?v=1', 'çiçek ışık.jpg', 'Turkish letters, encoded'),
		array('/çiçek.jpg?v=1', 'çiçek.jpg', 'Turkish letters as written'),
		array('/a%3Fb%23c.jpg?v=1', 'a?b#c.jpg', 'an encoded ? and # belong to the name'),
		array('/100%.jpg?v=1', '100%.jpg', 'a percent sign that encodes nothing'),
		array('https://www.example.com/ebook.jpg?v=1', 'ebook.jpg', 'the whole address of this site'),
		array('http://www.example.com/ebook.jpg', 'ebook.jpg', 'this site without https'),
		array('//www.example.com/ebook.jpg', 'ebook.jpg', 'this site with no scheme'),
		array('https://images.example.org/ebook.jpg', '', 'another host'),
		array('//images.example.org/ebook.jpg?v=1', '', 'another host with no scheme'),
		array('data:image/png;base64,aa/b.png', '', 'a picture inside the page'),
		array('/drawing.svg?v=1', '', 'a kind the button is not offered for'),
		array('/picture?file=a.jpg', '', 'an extension only in the query'),
		array('/jpg', '', 'no extension'),
		array('', '', 'no address'),
	);
}

function inline_editor_picture_name_test_check($function, $which)
{
	$cases = inline_editor_picture_name_test_cases();
	$names = inline_editor_picture_name_test_run($function, array_column($cases, 0));

	if ($names === null) {
		return;
	}

	foreach ($cases as $index => $case) {
		pg_assert_same($case[1], $names[$index], $which . ': ' . $case[2] . ' (' . $case[0] . ')');
	}
}

function test_inline_editor_picture_name()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js'));
	pg_assert_same(1, preg_match('/\n        picture_name: (function\(address\) \{.*?\n        \}),\n/s', $source, $match), 'the rule is in frontend.src.js');
	inline_editor_picture_name_test_check(isset($match[1]) ? $match[1] : 'null', 'source');
	pg_assert_true(strpos($source, "software.inline_editing.picture_name(image.attr('src'))") !== false, 'the button asks it');
}

function test_inline_editor_picture_name_in_the_served_script()
{
	$min = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.min.js');
	pg_assert_same(1, preg_match('/,picture_name:(function\(e\)\{.*?\}),regions:\[\],/s', $min, $match), 'the rule is in frontend.min.js');
	inline_editor_picture_name_test_check(isset($match[1]) ? $match[1] : 'null', 'served');
	pg_assert_true(strpos($min, 'software.inline_editing.picture_name(e.attr("src"))') !== false, 'the served button asks it');
}

// array(posted content, stored content, what it is).
function inline_editor_picture_name_test_contents()
{
	return array(
		array('<img alt="x" src="/a%20b.jpg?v=1766390400" width="3" />', '<img alt="x" src="/a%20b.jpg" width="3" />', 'a picture of the site'),
		array('<a href="/a.jpg?v=1766390400"><img src="/b.png?v=1766390401" /></a>', '<a href="/a.jpg"><img src="/b.png" /></a>', 'a link and its picture'),
		array('<img src="https://www.example.com/a.jpg?v=1766390400#x" />', '<img src="https://www.example.com/a.jpg#x" />', 'the whole address of this site, the fragment kept'),
		array('<img src="https://images.example.org/a.jpg?v=1766390400" />', '<img src="https://images.example.org/a.jpg?v=1766390400" />', 'another host'),
		array('<img src="/a.jpg?v=2" />', '<img src="/a.jpg?v=2" />', 'a version written by hand'),
		array('<img src="/a.jpg?w=300&amp;v=1766390400" />', '<img src="/a.jpg?w=300&amp;v=1766390400" />', 'an address with its own parameters'),
		array('<p>src="/a.jpg?v=1766390400</p>', '<p>src="/a.jpg?v=1766390400</p>', 'text, not an attribute'),
		array('', '', 'an empty region'),
	);
}

function test_inline_editor_save_leaves_the_versions_out()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js'));
	$min = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.min.js');
	pg_assert_same(1, preg_match('/\n        without_versions: (function\(content\) \{.*?\n        \}),\n/s', $source, $written), 'the rule is in frontend.src.js');
	pg_assert_same(1, preg_match('/,without_versions:(function\(e\)\{.*?\}),save:function\(\)/s', $min, $served), 'the rule is in frontend.min.js');
	pg_assert_true(strpos($source, 'software.inline_editing.without_versions(CKEDITOR.instances[container_id].getData())') !== false, 'the save asks it');
	pg_assert_true(strpos($min, 'software.inline_editing.without_versions(CKEDITOR.instances[o].getData())') !== false, 'the served save asks it');

	$cases = inline_editor_picture_name_test_contents();

	foreach (array('source' => $written, 'served' => $served) as $which => $match) {
		$stored = inline_editor_picture_name_test_run(isset($match[1]) ? $match[1] : 'null', array_column($cases, 0));

		if ($stored === null) {
			return;
		}

		foreach ($cases as $index => $case) {
			pg_assert_same($case[1], $stored[$index], $which . ': ' . $case[2]);
		}
	}
}
