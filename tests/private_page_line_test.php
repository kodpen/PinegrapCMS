<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The line a widget's settings say under the page they choose: who sees what
 * that page gives when it is private (_swPrivatePageLine()), and that it says
 * what the site does.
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
require_once(__DIR__ . '/helpers/language_map.php');

function private_page_line_source()
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/style_designer.src.js');
}

function test_private_page_line_says_who_sees_the_content()
{
	@exec('node --version 2>&1', $found, $code);

	if ($code !== 0) {
		pg_skip('Node is not installed');
	}

	pg_assert_same(1, preg_match('/    function _swPrivatePageLine\(kind, cfg\) \{.*?\n    \}\n/s', private_page_line_source(), $match), 'the function is there');

	$script = 'function _sdT(s, v, plain) { return plain || s; }' . $match[0]
		. 'console.log(JSON.stringify([["comments", {}], ["form", {}], ["records", {}], ["records", null], ["records", {access_control: "public"}],'
		. ' ["records", {viewer_filter: true}], ["records", {access_control: "submitter_only"}], ["records", {access_control: "logged_in"}]]'
		. '.map(function (c) { return _swPrivatePageLine(c[0], c[1]); })));';
	$lines = json_decode((string) shell_exec('node -e ' . escapeshellarg($script) . ' 2>&1'), true);

	pg_assert_true(is_array($lines), 'the function ran');
	pg_assert_contains('only for people who may open that page', $lines[0], 'comments follow the page');
	pg_assert_contains('only people who may open that page can send it', $lines[1], 'a form is seen by all and sent by some');
	pg_assert_contains('Whoever may open this page sees these records', $lines[2], 'records are for whoever opens the page');
	pg_assert_same($lines[2], $lines[3], 'no settings yet');
	pg_assert_same($lines[2], $lines[4], 'a public record view');
	pg_assert_same(array('', '', ''), array_slice($lines, 5), 'nothing where the widget keeps records to some people');

	$map = pg_test_language_map();

	foreach (array_slice($lines, 0, 3) as $line) {
		pg_assert_true(!empty($map[$line]), 'in Turkish: ' . $line);
	}
}

function test_private_page_line_stands_where_the_page_is_chosen()
{
	$source = private_page_line_source();

	pg_assert_contains("notes += hint(_swPrivatePageLine('comments', cfg));", $source, 'the list of recent comments');
	pg_assert_contains("_swPrivatePageLine('records', _cfg)", $source, 'a form list and a record view');
	pg_assert_contains("esc(_swPrivatePageLine('form', _cfg))", $source, 'a form of another page');
}
