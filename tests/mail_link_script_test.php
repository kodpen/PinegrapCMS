<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the browser's half of a protected mail link
 * (software.output_email_link(), frontend.src.js and
 * frontend.min.js): the link is written once
 * and the page's own script taken away, also when jQuery runs a copy of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_mail_link_script_writes_once_and_takes_itself_away()
{
	@exec('node --version 2>/dev/null', $version, $code);

	if ($code !== 0) {
		return;
	}

	$patterns = array(
		'frontend.src.js' => '/\n    output_email_link: (function\(email_link\) \{.*?\n    \})\n/s',
		'frontend.min.js' => '/,output_email_link:(function\(e\)\{.*?\}),find:function/s',
	);
	$runs = array();

	foreach ($patterns as $file => $pattern) {
		pg_assert_same(1, preg_match($pattern, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $found), $file . ': the function');
		$runs[] = $found[1] ?? 'null';
	}

	$js = 'var runs=[' . implode(',', $runs) . '],run;' . <<<'JS'
function page(state, texts, current) {
    var log = [], scripts = texts.map(function (text, i) {
        return { text: text, insertAdjacentHTML: function (where, html) { log.push(where + ' ' + i + ' ' + html); } };
    });
    var body = { contains: function (script) { return scripts.indexOf(script) !== -1; } };
    scripts.forEach(function (script, i) {
        script.parentNode = { removeChild: function () { scripts.splice(scripts.indexOf(script), 1); log.push('removed ' + i); } };
    });
    global.document = { readyState: state, body: body, scripts: scripts, write: function (html) { log.push('write ' + html); },
        currentScript: typeof current === 'number' ? scripts[current] : current };
    run.call({ get_rot13: function (x) { return x; }, Base64: { decode: function (x) { return 'L' + x; } } }, 'A');
    return log;
}
var own = "software.output_email_link('A')", other = "software.output_email_link('B')", outer = "$('#tabs').html(" + own + ')';
var copy = { text: own, parentNode: null };
console.log(JSON.stringify(runs.map(function (one) { run = one; return [
    page('loading', [other, own, own], 1),
    page('complete', [other, own], copy),
    page('complete', [other, own], null),
    page('loading', [outer, own], 0),
    page('loading', [other, own], copy),
    page('complete', [other, outer], copy)
]; })));
JS;
	@exec('node -e ' . escapeshellarg($js) . ' 2>&1', $out);

	$expected = array(
		array('write LA', 'removed 1'),
		array('beforebegin 1 LA', 'removed 1'),
		array('beforebegin 1 LA', 'removed 1'),
		array('beforebegin 1 LA', 'removed 1'),
		array('beforebegin 1 LA', 'removed 1'),
		array(),
	);
	pg_assert_same(array($expected, $expected), json_decode(implode('', $out), true), implode("\n", $out));
}
