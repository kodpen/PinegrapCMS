<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Text somebody typed is put into a string as written: String.replace()
 * reads "$&", "$'", "$`" and "$$" in a replacement text, so a design whose
 * CSS holds content:'$' got the rest of the page written into its styles in
 * the Studio's Preview. A function's answer is not read. The Preview is run
 * in Node (skipped where Node cannot run); the panel's scripts are searched.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/designer_preview_root_and_path_test.php');

// The replacement of every .replace(a, b) in $js, as written.
function _js_replace_replacements($js)
{
	$out = array();
	$at = 0;
	while (($at = strpos($js, '.replace(', $at)) !== false) {
		$at += 9;
		$depth = 0;
		$comma = 0;
		$end = min(strlen($js), $at + 4000);
		for ($i = $at; $i < $end; $i++) {
			$c = $js[$i];
			// A string, or the pattern when it is a regular expression.
			if ($c === "'" || $c === '"' || ($c === '/' && $i === $at)) {
				$class = false;
				for ($i++; $i < $end && ($js[$i] !== $c || $class); $i++) {
					if ($js[$i] === '\\') $i++;
					elseif ($c === '/' && $js[$i] === '[') $class = true;
					elseif ($c === '/' && $js[$i] === ']') $class = false;
				}
			} elseif (strpos('([{', $c) !== false) {
				$depth++;
			} elseif (strpos(')]}', $c) !== false) {
				if ($depth-- === 0) break;
			} elseif ($c === ',' && $depth === 0 && !$comma) {
				$comma = $i + 1;
			}
		}
		if ($comma) {
			$out[] = trim(substr($js, $comma, $i - $comma));
		}
	}
	return $out;
}

// Markup with a value in it: esc() of anything but a fixed sentence.
function _js_replace_is_risky($text)
{
	$text = preg_replace("/esc\\(_sdT\\('(?:[^'\\\\]|\\\\.)*'\\)\\)/", '', $text);
	return strpos($text, 'function') !== 0 && strpos($text, 'esc(') !== false;
}

function test_js_replace_search_reads_the_calls()
{
	$found = _js_replace_replacements("a.replace(/[,(/]/g, function () { return 1; }).replace('x', '<b>' + esc(n) + '</b>'); b.replace(\"(\", esc(_sdT('It\\'s')));");
	pg_assert_same(array('function () { return 1; }', "'<b>' + esc(n) + '</b>'", "esc(_sdT('It\\'s'))"), $found);
	pg_assert_same(array(false, true, false), array_map('_js_replace_is_risky', $found));
}

function test_js_replace_puts_values_in_with_a_function()
{
	$bad = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/*.js') as $file) {
		if (substr($file, -7) === '.min.js') {
			continue;
		}
		foreach (_js_replace_replacements((string) pg_test_read_source($file)) as $text) {
			// A group of the pattern is wanted there ($1), its value is
			// escaped for the address.
			if (_js_replace_is_risky($text) && strpos($text, '<a class="$1"') === false) {
				$bad[] = basename($file) . ': ' . substr($text, 0, 90);
			}
		}
	}
	pg_assert_same(array(), $bad, 'a value goes into .replace() as function () { return …; }');
}

function test_js_replace_preview_keeps_a_dollar_sign()
{
	$css = array(
		_preview_path_row('css', ".price::before { content:'\$' } .a::after { content:\"\$&\" }"),
		_preview_path_row('css', ".b::after { content:'\$\$' }", array('meta' => 'user-styles')),
	);
	$js = array(_preview_path_row('js', "var s = '\$&' + '\$\$' + '\$';"));
	$doc = _preview_path_doc('<html><head><meta charset="utf-8"><stylesheet></stylesheet></head><body><p>$&amp; $\' 5$$</p></body></html>', $css, $js, '/a$&b/');
	if ($doc === null) {
		return;
	}
	pg_assert_contains(".price::before { content:'\$' } .a::after { content:\"\$&\" }", $doc);
	pg_assert_contains(".b::after { content:'\$\$' }", $doc);
	pg_assert_contains("var s = '\$&' + '\$\$' + '\$';", $doc);
	pg_assert_contains("<p>\$&amp; \$' 5\$\$</p>", $doc);
	pg_assert_contains('<base href="https://example.test/a$&amp;b/">', $doc);
	pg_assert_same(1, substr_count($doc, '</head>'));
}
