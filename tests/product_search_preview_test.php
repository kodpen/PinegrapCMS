<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "In search results" in the side preview of Create and Edit
 * Product (updateSerp() in assets/js/product_builder.js), run under Node
 * with a small stand-in for jQuery: with the browser title and description
 * empty it shows what the product's page sends (pg_sw_page_item()), and its
 * text rule gives what pg_sw_item_text() gives.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What updateSerp() writes for each set of field values: a list of
// array(title, description), or null without Node.
function product_search_preview_test_run($cases)
{
	$node = trim((string) @shell_exec((DIRECTORY_SEPARATOR === '\\') ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/product_builder.js');
	$functions = '';

	foreach (array('richTextValue', 'pageText', 'updateSerp') as $name) {
		if (preg_match('/^    function ' . $name . '\(.*?^    }$/ms', $source, $found)) {
			$functions .= $found[0] . "\n";
		}
	}

	$script = tempnam(sys_get_temp_dir(), 'pgserp');
	file_put_contents($script, '
		var window = {}, cfg = { siteUrl: "example.test/" }, fields = {}, out = {};
		var entities = { "&amp;": "&", "&lt;": "<", "&gt;": ">", "&uuml;": "\u00fc", "&nbsp;": "\u00a0" };
		function $(what) {
			var html = "";
			return {
				selector: what,
				val: function () {
					return (what.charAt(0) === "#") ? (fields[what.slice(1)] || "")
						: html.replace(/&\w+;/g, function (e) { return entities[e] || e; });
				},
				html: function (value) { html = value; return this; },
				text: function (value) { out[what] = value; return this; }
			};
		}
		$.trim = function (value) { return String(value).trim(); };
		function previewAddress() { return ""; }
		function previewSetLine(line, value) { out[line.selector] = value; }
		' . $functions . '
		console.log(JSON.stringify(' . json_encode($cases) . '.map(function (values) {
			fields = values;
			out = {};
			updateSerp();
			return [out["#pg_pb_wf_title"], out["#pg_pb_wf_desc"]];
		})));');
	$answer = json_decode((string) shell_exec('node ' . escapeshellarg($script) . ' 2>&1'), true);
	@unlink($script);

	return $answer;
}

// The stock code is the title only of a product without a Product Name, and
// the name is never the description: that is the start of Full Description.
function test_product_search_preview_shows_what_the_page_sends()
{
	$answer = product_search_preview_test_run(array(
		array('name' => 'TR-ELBE-01', 'short_description' => 'Tourenrad Elbe'),
		array('name' => 'TR-ELBE-01'),
		array('name' => 'TR-ELBE-01', 'short_description' => 'Tourenrad Elbe', 'full_description' => '<p>Leicht &amp; schnell.</p><p>F&uuml;r jeden Tag.</p>'),
		array('name' => 'TR-ELBE-01', 'short_description' => 'Tourenrad Elbe', 'full_description' => '<p>Leicht.</p>', 'title' => ' Elbe kaufen ', 'meta_description' => 'Rad'),
		(object) array(),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('Tourenrad Elbe', ''), $answer[0] ?? null, 'the name, no description');
	pg_assert_same(array('TR-ELBE-01', ''), $answer[1] ?? null, 'the code without a name');
	pg_assert_same(array('Tourenrad Elbe', 'Leicht & schnell. Für jeden Tag.'), $answer[2] ?? null, 'the full description as text');
	pg_assert_same(array('Elbe kaufen', 'Rad'), $answer[3] ?? null, 'typed texts win');
	pg_assert_same(array('', ''), $answer[4] ?? null, 'an empty form keeps its bars');
}

// The preview's text and the page's are one text for the same field.
function test_product_search_preview_text_is_the_servers()
{
	$texts = array(
		'<p>' . str_repeat('Ein leichtes Rad, ', 20) . '</p>',
		'<p>' . str_repeat('a', 200) . '</p>',
		'<p>' . str_repeat('ü', 159) . ' ende</p>',
		'<p>' . str_repeat('b', 160) . '</p>',
		'<style>p { color: red }</style>One<br>two<ul><li>three</li><li>four</li></ul>',
		"<h2>Elbe</h2>\n<p>in<b>line</b>&nbsp; &lt;b&gt; text</p>",
		'Cable <5 m, red',
		'<p>For rooms < 20 m² and <strong>doors</strong> <90 cm.</p>',
	);
	$cases = array();

	foreach ($texts as $text) {
		$cases[] = array('name' => 'x', 'full_description' => $text);
	}

	$answer = product_search_preview_test_run($cases);

	if ($answer === null) {
		return;
	}

	foreach ($texts as $index => $text) {
		pg_assert_same(pg_sw_item_text($text, 160), $answer[$index][1] ?? null, 'text ' . $index);
	}
}

// The page's rule the preview follows.
function test_product_search_preview_page_rule()
{
	$seo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');

	pg_assert_contains("\$title = pg_sw_item_text(\$product['short_description']);", $seo);
	pg_assert_contains("\$description = pg_sw_item_text(\$product['full_description'], 160);", $seo);
}
