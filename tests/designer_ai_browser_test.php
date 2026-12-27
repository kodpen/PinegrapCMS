<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the browser check of an Assistant proposal: the runner's pure
 * functions (assets/js/designer_ai_check.js, run in Node) and the server's
 * side (includes/fn/designer_ai_browser.php): a result cleaned, its lines,
 * the card's line and the tool result an assistant reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// Runs a Node script after the runner's file, with a window that holds
// what it exports; null without Node.
function _designer_ai_browser_node($script)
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

	$src = "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai_check.js') . "\nvar C = window.PgAiCheck;\n" . $script . "\n";
	$tmp = tempnam(sys_get_temp_dir(), 'pgaibrowser');
	file_put_contents($tmp, $src);
	$out = array();
	exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
	unlink($tmp);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$res = json_decode(implode("\n", $out), true);

	return is_array($res) ? $res : null;
}

// A result as the runner sends it.
function _designer_ai_browser_result()
{
	return array(
		'v' => 1, 'drawn' => true, 'given' => false, 'clicks' => 14, 'stopped' => false, 'ms' => 9000, 'links' => 1,
		'tries' => array(
			array('kind' => 'menu', 'label' => 'Menu', 'ok' => true),
			array('kind' => 'slider', 'label' => 'Next', 'ok' => false),
			array('kind' => 'form', 'label' => 'E-mail', 'ok' => true, 'refused' => true),
			array('kind' => 'script', 'label' => 'x', 'ok' => false),
		),
		'steps' => array(),
		'rows' => array(
			array('level' => 'log', 'text' => 'ready', 'where' => 'page:3'),
			array('level' => 'error', 'text' => 'TypeError: track is null', 'where' => 'slider.js:14'),
			array('level' => 'shout', 'text' => 'x'),
		),
		'loads' => array(array('url' => 'https://example.test/files/hero.jpg', 'status' => 404)),
		'wide' => array(),
	);
}

// The steps the runner takes: known kinds, a selector where one is needed,
// a time between 100 ms and 10 s, at most 40.
function test_designer_ai_browser_steps_cleaned()
{
	$res = _designer_ai_browser_node('var many = []; for (var i = 0; i < 50; i++) many.push({ do: "press", selector: "#b" + i });'
		. 'console.log(JSON.stringify({'
		. ' list: C.cleanSteps([{ do: "press", selector: ".menu" }, { do: "eval", selector: "x" }, { do: "type", selector: "#q", text: "hi", ms: 99999 },'
		. '  { do: "wait", ms: 5 }, { do: "read", selector: "" }, { do: "console" }, "x", null]),'
		. ' many: C.cleanSteps(many).length,'
		. ' none: C.cleanSteps("press")'
		. '}));');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('press', 'type', 'wait', 'console'), array_column($res['list'], 'do'), 'only known kinds, a selector where one is needed');
	pg_assert_same(10000, $res['list'][1]['ms'], 'a time past 10 s is cut to 10 s');
	pg_assert_same('hi', $res['list'][1]['text'], 'type keeps its text');
	pg_assert_same(100, $res['list'][2]['ms'], 'a time under 100 ms is raised to it');
	pg_assert_same(3000, $res['list'][0]['ms'], 'a step without a time gets 3 s');
	pg_assert_same(40, $res['many'], 'at most 40 steps');
	pg_assert_same(array(), $res['none'], 'what is no list gives no steps');
}

// The hook is the page's first script, inside its head.
function test_designer_ai_browser_hook_first()
{
	$res = _designer_ai_browser_node('console.log(JSON.stringify({'
		. ' head: C.withHook("<html><head lang=\\"x\\"><script src=\\"a.js\\"></script></head><body></body></html>"),'
		. ' bare: C.withHook("<p>x</p>")'
		. '}));');

	if ($res === null) {
		return;
	}

	pg_assert_same(0, strpos($res['head'], '<html><head lang="x"><script>(function(){var K=window.__pgAiCheck'), 'the hook comes right after the head tag');
	pg_assert_true(strpos($res['head'], '<script>') < strpos($res['head'], 'a.js'), 'before the page\'s own scripts');
	pg_assert_same(0, strpos($res['bare'], '<script>'), 'a page without a head gets it first');
	pg_assert_true(strpos($res['head'], 'e.preventDefault();e.stopImmediatePropagation()') !== false, 'a submit is stopped');
	pg_assert_same(2, substr_count($res['head'], '</script>'), 'the hook holds no closing script tag of its own');
}

// An element with an empty address asks for no file and is no failed load;
// one whose file does not come is.
function test_designer_ai_browser_empty_address_is_no_failed_load()
{
	$res = _designer_ai_browser_node('var on = {}; var w = { addEventListener: function (t, f) { (on[t] = on[t] || []).push(f); } };'
		. ' var hook = /<script>([\s\S]*?)<\/script>/.exec(C.withHook("<p>x</p>"))[1];'
		. ' new Function("window", "document", "console", "PerformanceObserver", hook)(w, w, {}, undefined);'
		. ' function fail(name, given, url) { var t = { tagName: "X", getAttribute: function (n) { return n === name ? given : null; } }; t[name] = url; on.error[0]({ target: t }); }'
		. ' fail("src", "", "https://example.test/"); fail("href", " ", "https://example.test/"); fail("src", "/a.png", "https://example.test/a.png");'
		. ' console.log(JSON.stringify(w.__pgAiCheck.loads));');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('url' => 'https://example.test/a.png', 'status' => 0)), $res);
}

// The summary counts each failed try and each kind of finding once.
function test_designer_ai_browser_summary()
{
	$res = _designer_ai_browser_node('console.log(JSON.stringify(C.summarize(' . json_encode(_designer_ai_browser_result()) . ')));');

	if ($res === null) {
		return;
	}

	pg_assert_same(14, $res['clicks'], 'the clicks');
	pg_assert_same(1, $res['errors'], 'one error row');
	pg_assert_same(4, $res['things'], 'two failed tries, the Console and the loads');
}

// What is kept: known kinds and levels, bounded texts, a version.
function test_designer_ai_browser_clean()
{
	$b = pg_design_ai_browser_clean(_designer_ai_browser_result());

	pg_assert_same(array('menu', 'slider', 'form'), array_column($b['tries'], 'kind'), 'an unknown kind is dropped');
	pg_assert_same(array('log', 'error'), array_column($b['rows'], 'level'), 'an unknown level is dropped');
	pg_assert_same(14, $b['clicks'], 'the clicks');
	pg_assert_true($b['at'] > 0, 'the time it was kept');
	pg_assert_same(null, pg_design_ai_browser_clean(array('drawn' => true)), 'no version, no result');
	pg_assert_same(null, pg_design_ai_browser_clean('x'), 'no array, no result');

	$long = _designer_ai_browser_result();
	$long['rows'][0]['text'] = str_repeat('a', 900);
	$long['tries'] = array_fill(0, 60, array('kind' => 'tab', 'label' => 'T', 'ok' => true));
	$b = pg_design_ai_browser_clean($long);
	pg_assert_same(300, mb_strlen($b['rows'][0]['text']), 'a row is cut to 300 characters');
	pg_assert_same(40, count($b['tries']), 'at most 40 tries');
}

// The card's line: not tried, passed, things to look at; nothing on a
// closed or a component's proposal never checked.
function test_designer_ai_browser_present()
{
	$none = pg_design_ai_browser_present(null, 'pending', true);
	pg_assert_same('warn', $none['tone'], 'not tried is amber');
	pg_assert_same(false, $none['tried'], 'and not tried');
	pg_assert_same('Not tried in a browser', $none['line'], 'its words');
	pg_assert_same(null, pg_design_ai_browser_present(null, 'applied', true), 'a closed proposal never checked says nothing');
	pg_assert_same(null, pg_design_ai_browser_present(null, 'pending', false), 'a component\'s proposal says nothing');

	$bad = pg_design_ai_browser_present(pg_design_ai_browser_clean(_designer_ai_browser_result()), 'pending', true);
	pg_assert_same('warn', $bad['tone'], 'findings are amber');
	pg_assert_same('Checked in the browser · 3 things to look at', $bad['line'], 'counted');
	pg_assert_same('The slider’s “Next” does nothing', $bad['problems'][0], 'the failed try first');
	pg_assert_same('An error in the Console: TypeError: track is null (slider.js:14)', $bad['problems'][1], 'then the Console with its place');
	pg_assert_same('A file did not load: hero.jpg', $bad['problems'][2], 'then the file by its name');

	$good = _designer_ai_browser_result();
	$good['tries'] = array(array('kind' => 'menu', 'label' => 'Menu', 'ok' => true));
	$good['rows'] = array();
	$good['loads'] = array();
	$ok = pg_design_ai_browser_present(pg_design_ai_browser_clean($good), 'applied', true);
	pg_assert_same('ok', $ok['tone'], 'nothing found is green');
	pg_assert_same('Checked in the browser · 14 clicks, no errors', $ok['line'], 'with the clicks');

	$good['drawn'] = false;
	$no = pg_design_ai_browser_present(pg_design_ai_browser_clean($good), 'pending', true);
	pg_assert_same(array('The page could not be drawn in the browser.'), $no['problems'], 'a page not drawn says so');

	$good['drawn'] = true;
	$good['stopped'] = true;
	$good['wide'] = array(array('sel' => 'table.prices', 'w' => 620));
	$late = pg_design_ai_browser_present(pg_design_ai_browser_clean($good), 'pending', true);
	pg_assert_same(array('Wider than the phone screen: table.prices', 'The check stopped at its time limit of 60 seconds.'), $late['problems'], 'wide and stopped');
}

// The assistant's own steps in words.
function test_designer_ai_browser_step_lines()
{
	pg_assert_same('Pressed “.next”', pg_design_ai_browser_line(array('do' => 'press', 'selector' => '.next', 'ok' => true))['text'], 'press');
	pg_assert_same('Read “h1”: Prices', pg_design_ai_browser_line(array('do' => 'read', 'selector' => 'h1', 'ok' => true, 'said' => 'Prices'))['text'], 'read');
	pg_assert_same('No element “#x” within 3 s', pg_design_ai_browser_line(array('do' => 'seen', 'selector' => '#x', 'ok' => false, 'said' => 'not found', 'ms' => 3000))['text'], 'not found');
	pg_assert_same('“#x” is not seen within 2 s', pg_design_ai_browser_line(array('do' => 'wait', 'selector' => '#x', 'ok' => false, 'said' => 'not seen', 'ms' => 2100))['text'], 'not seen');
	pg_assert_same('The form refuses an empty “E-mail”', pg_design_ai_browser_line(array('kind' => 'form', 'label' => 'E-mail', 'ok' => true, 'refused' => true))['text'], 'a form');
}

// The one tool result: every try in words, the rows as written, null
// when never checked.
function test_designer_ai_browser_tool()
{
	pg_assert_same(null, pg_design_ai_browser_tool(null), 'never checked');

	$tool = pg_design_ai_browser_tool(pg_design_ai_browser_clean(_designer_ai_browser_result()));
	pg_assert_same('ok: The menu “Menu” opens and closes', $tool['tried'][0], 'a try that passed');
	pg_assert_same('FAILED: The slider’s “Next” does nothing', $tool['tried'][1], 'a try that failed');
	pg_assert_same('slider.js:14', $tool['console'][1]['where'], 'the rows as the page wrote them');
	pg_assert_same(404, $tool['failed_loads'][0]['status'], 'the failed loads');
	pg_assert_same(3, count($tool['problems']), 'the problems');
}

// The panel's two calls are open to designers through the panel's list.
function test_designer_ai_browser_panel_calls()
{
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, "'ai_check_tree', 'ai_check_save'") !== false, 'the calls are listed');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_parts/ai.php'), "'assets/js/designer_ai_check.js'") !== false, 'the runner is part ai');
}

// A file that did not load is one row, with the status where one came.
function test_designer_ai_browser_loads_once()
{
	$res = _designer_ai_browser_node('console.log(JSON.stringify(C.uniqueLoads([{ url: "a.jpg", status: 0 }, { url: "a.jpg", status: 404 }, { url: "b.js", status: 0 }, { url: "a.jpg", status: 0 }])));');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(array('url' => 'a.jpg', 'status' => 404), array('url' => 'b.js', 'status' => 0)), $res, 'one row a file, the status kept');
}
