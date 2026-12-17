<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guarded frame (includes/fn/guarded_frame.php): the headers
 * of each mode, the shell's markup, and the refusal of anything but a stored
 * page's id. What a browser enforces is proven by
 * tests/js/guarded_frame_proofs.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/guarded_frame.php');

/**
 * The directives of a policy, name => value.
 */
function guarded_frame_test_directives($policy)
{
	$directives = array();

	foreach (explode(';', $policy) as $part) {
		$part = trim($part);

		if ($part === '') {
			continue;
		}

		$words = explode(' ', $part, 2);
		pg_assert_false(isset($directives[$words[0]]), 'directive ' . $words[0] . ' is given once');
		$directives[$words[0]] = isset($words[1]) ? $words[1] : '';
	}

	return $directives;
}

function test_guarded_frame_page_id_takes_only_plain_digits()
{
	pg_assert_same(42, pg_guarded_frame_page_id('42'));
	pg_assert_same(2147483647, pg_guarded_frame_page_id('2147483647'));

	foreach (array(null, '', '0', '042', '-1', '+1', ' 1', '1 ', '1e3', '0x1', '1.0', '2147483648', '99999999999', 'abc', '1;2', "1\n") as $raw) {
		pg_assert_same(0, pg_guarded_frame_page_id($raw), var_export($raw, true) . ' is refused');
	}

	pg_assert_same(0, pg_guarded_frame_page_id(5), 'an integer never comes from an address');
	pg_assert_same(0, pg_guarded_frame_page_id(array('5')), 'nor an array (message[]=5)');
}

function test_guarded_frame_page_name_is_html_only()
{
	foreach (array('page.html', 'Chart.HTM', 'a.b.html') as $name) {
		pg_assert_true(pg_guarded_frame_is_page_name($name), $name);
	}

	foreach (array('page.svg', 'page.xhtml', 'page.html.txt', 'page.php', '.html', 'a/b.html', 'a\\b.html', '', null) as $name) {
		pg_assert_false(pg_guarded_frame_is_page_name($name), var_export($name, true));
	}
}

function test_guarded_frame_mode_is_script_unless_static()
{
	pg_assert_same('static', pg_guarded_frame_mode('static'));

	foreach (array(null, '', 'script', 'STATIC', 'static ', array('static')) as $raw) {
		pg_assert_same('script', pg_guarded_frame_mode($raw), var_export($raw, true));
	}
}

function test_guarded_frame_script_policy()
{
	$policy = guarded_frame_test_directives(pg_guarded_frame_policy('script', 'n0nce'));

	pg_assert_same('allow-scripts', $policy['sandbox'], 'opaque origin: never allow-same-origin');
	pg_assert_same("'none'", $policy['default-src']);
	pg_assert_same("'unsafe-inline'", $policy['script-src'], 'inline only, no host, no eval');
	pg_assert_same("'unsafe-inline'", $policy['style-src']);
	pg_assert_same('data: blob:', $policy['img-src'], 'pictures only from inside the document');
	pg_assert_same('data:', $policy['font-src']);
	pg_assert_same('data: blob:', $policy['media-src']);

	foreach (array('connect-src', 'frame-src', 'child-src', 'worker-src', 'object-src', 'manifest-src', 'form-action', 'base-uri') as $closed) {
		pg_assert_same("'none'", $policy[$closed], $closed . ' is closed');
	}

	pg_assert_same("'self'", $policy['frame-ancestors']);
	pg_assert_false(strpos(pg_guarded_frame_policy('script', 'n0nce'), 'n0nce') !== false, 'no nonce: it would switch unsafe-inline off');
}

function test_guarded_frame_static_policy()
{
	$policy = guarded_frame_test_directives(pg_guarded_frame_policy('static', 'n0nce'));

	pg_assert_same('allow-scripts allow-same-origin', $policy['sandbox'], 'the shell measures the inert document');
	pg_assert_same("'nonce-n0nce'", $policy['script-src'], 'only the shell\'s own script');
	pg_assert_same('data:', $policy['img-src']);
	pg_assert_same("'none'", $policy['media-src']);
	pg_assert_same("'none'", $policy['connect-src']);
	pg_assert_same("'none'", $policy['frame-src']);
	pg_assert_same("'none'", $policy['form-action']);
}

function test_guarded_frame_headers()
{
	foreach (array('script', 'static') as $mode) {
		$headers = pg_guarded_frame_headers($mode, 'abc');

		pg_assert_true(in_array('Content-Type: text/html; charset=utf-8', $headers, true), $mode);
		pg_assert_true(in_array('Content-Security-Policy: ' . pg_guarded_frame_policy($mode, 'abc'), $headers, true), $mode);
		pg_assert_true(in_array('X-Content-Type-Options: nosniff', $headers, true), $mode);
		pg_assert_true(in_array('X-Frame-Options: SAMEORIGIN', $headers, true), $mode);
		pg_assert_true(in_array('Referrer-Policy: no-referrer', $headers, true), $mode);
		pg_assert_true(in_array('Cache-Control: private, no-store', $headers, true), $mode);

		$permissions = '';

		foreach ($headers as $header) {
			if (strpos($header, 'Permissions-Policy: ') === 0) {
				$permissions = $header;
			}
		}

		foreach (array('camera=()', 'microphone=()', 'geolocation=()', 'payment=()') as $feature) {
			pg_assert_true(strpos($permissions, $feature) !== false, $mode . ' ' . $feature);
		}
	}
}

function test_guarded_frame_sandbox_attributes()
{
	pg_assert_same('allow-scripts', pg_guarded_frame_panel_sandbox('script'));
	pg_assert_same('allow-scripts', pg_guarded_frame_inner_sandbox('script'));
	pg_assert_same('allow-scripts allow-same-origin', pg_guarded_frame_panel_sandbox('static'));
	pg_assert_same('allow-same-origin', pg_guarded_frame_inner_sandbox('static'), 'no script runs in a mail');

	foreach (array('script', 'static') as $mode) {
		foreach (array(pg_guarded_frame_panel_sandbox($mode), pg_guarded_frame_inner_sandbox($mode)) as $sandbox) {
			foreach (array('allow-top-navigation', 'allow-popups', 'allow-forms', 'allow-downloads', 'allow-modals') as $never) {
				pg_assert_false(strpos($sandbox, $never) !== false, $mode . ' never ' . $never);
			}
		}
	}

	pg_assert_false(strpos(pg_guarded_frame_panel_sandbox('script') . pg_guarded_frame_inner_sandbox('script'), 'allow-same-origin') !== false, 'a live page has an opaque origin');
}

function test_guarded_frame_shell_script_mode()
{
	$html = '<p title="a&amp;b">x</p><script>alert("\'")</script>';
	$shell = pg_guarded_frame_shell($html, 'script', 'n0nce', 'Live "page"');

	pg_assert_same(1, substr_count($shell, '<iframe '), 'one frame');
	pg_assert_true(strpos($shell, 'sandbox="allow-scripts"') !== false);
	pg_assert_true(strpos($shell, 'title="Live &quot;page&quot;"') !== false, 'the title is escaped');
	pg_assert_false(strpos($shell, 'nonce=') !== false, 'no nonce in the script mode');

	// The page sits in srcdoc only, escaped: decoding gives it back, the
	// height reporter after it.
	pg_assert_true((bool) preg_match('/ srcdoc="([^"]*)"/', $shell, $match), 'srcdoc is one attribute');
	$inner = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
	pg_assert_same($html . pg_guarded_frame_reporter(), $inner);
	pg_assert_false(strpos($match[1], '<') !== false, 'no markup of the page is markup of the shell');
	pg_assert_same(1, substr_count($shell, '<script>'), 'one live script tag in the shell');
}

function test_guarded_frame_shell_static_mode()
{
	$shell = pg_guarded_frame_shell('<b onclick="x()">hi</b><script>x()</script>', 'static', 'n0nce', 'Mail');

	pg_assert_true(strpos($shell, 'sandbox="allow-same-origin"') !== false);
	pg_assert_true(strpos($shell, '<script nonce="n0nce">') !== false, 'the shell\'s script carries the nonce');
	pg_assert_true((bool) preg_match('/ srcdoc="([^"]*)"/', $shell, $match));
	pg_assert_same('<b onclick="x()">hi</b><script>x()</script>', html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), 'no reporter: no script in a mail');
	pg_assert_true(strpos($shell, 'mode="static"') !== false);
}

function test_guarded_frame_shell_survives_bad_bytes()
{
	$shell = pg_guarded_frame_shell("a\xff\"<b>", 'script', '', 'T');

	pg_assert_true((bool) preg_match('/ srcdoc="([^"]*)"/', $shell, $match), 'invalid UTF-8 cannot end the attribute');
	pg_assert_true(strpos($match[1], '&quot;&lt;b&gt;') !== false);
}

function test_guarded_frame_request_framed()
{
	pg_assert_true(pg_guarded_frame_request_framed(array('HTTP_SEC_FETCH_DEST' => 'iframe')));
	pg_assert_true(pg_guarded_frame_request_framed(array('HTTP_SEC_FETCH_DEST' => 'IFRAME')));
	pg_assert_false(pg_guarded_frame_request_framed(array('HTTP_SEC_FETCH_DEST' => 'document')), 'opened as a page of its own');
	pg_assert_false(pg_guarded_frame_request_framed(array()), 'a browser that does not say is refused');
}

function test_guarded_frame_limits()
{
	pg_assert_same(512000, PG_GUARDED_FRAME_MAX_BYTES, '500 KB a page');
	pg_assert_true(strpos(pg_guarded_frame_shell_script('script'), 'max=' . PG_GUARDED_FRAME_MAX_HEIGHT) !== false, 'the height is bounded');
}

function test_guarded_frame_kind_trusts_the_caller_but_the_address_never_gives_mail()
{
	pg_assert_same('mail', pg_guarded_frame_kind('mail'));
	pg_assert_same('static', pg_guarded_frame_kind('static'));

	foreach (array(null, '', 'script', 'MAIL', 'mail ', array('mail')) as $raw) {
		pg_assert_same('script', pg_guarded_frame_kind($raw), var_export($raw, true));
	}

	pg_assert_same('script', pg_guarded_frame_mode('mail'), 'live_page.php?mode=mail is a live page with its script, not a mail');
}

function test_guarded_frame_mail_policy()
{
	$policy = guarded_frame_test_directives(pg_guarded_frame_policy('mail', 'n0nce'));

	pg_assert_same('allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox', $policy['sandbox'], 'a link opens a tab of its own');
	pg_assert_same("'nonce-n0nce'", $policy['script-src'], 'no script of the mail runs');
	pg_assert_same("'self' data:", $policy['img-src'], 'the mail\'s own kept files only');
	pg_assert_same("'none'", $policy['media-src']);

	foreach (array('connect-src', 'frame-src', 'child-src', 'worker-src', 'object-src', 'form-action', 'base-uri') as $closed) {
		pg_assert_same("'none'", $policy[$closed], $closed . ' is closed');
	}

	$shown = guarded_frame_test_directives(pg_guarded_frame_policy('mail', 'n0nce', true));

	pg_assert_same("'self' data: https: http:", $shown['img-src'], 'Show pictures widens pictures only');
	unset($policy['img-src'], $shown['img-src']);
	pg_assert_same($policy, $shown, 'nothing else changes');

	pg_assert_same(pg_guarded_frame_policy('static', 'n0nce'), pg_guarded_frame_policy('static', 'n0nce', true), 'pictures mean nothing outside the mail mode');
	pg_assert_true(in_array('Content-Security-Policy: ' . pg_guarded_frame_policy('mail', 'abc', true), pg_guarded_frame_headers('mail', 'abc', true), true));
}

// A mail's own picture moved to the object store is answered by a redirect
// to the store (get_file.php), which the picture policy must allow.
function test_guarded_frame_mail_policy_names_the_file_store()
{
	$policy = guarded_frame_test_directives(pg_guarded_frame_policy('mail', 'n0nce', false, array('https://files.example.com')));

	pg_assert_same("'self' data: https://files.example.com", $policy['img-src'], 'the store\'s answer to a redirected kept file');

	$shown = guarded_frame_test_directives(pg_guarded_frame_policy('mail', 'n0nce', true, array('https://files.example.com')));

	pg_assert_same("'self' data: https: http:", $shown['img-src'], 'pictures shown already cover the store');
	pg_assert_same(pg_guarded_frame_policy('static', 'n0nce'), pg_guarded_frame_policy('static', 'n0nce', false, array('https://files.example.com')), 'only the mail mode names it');
	pg_assert_same(pg_guarded_frame_policy('script', 'n0nce'), pg_guarded_frame_policy('script', 'n0nce', false, array('https://files.example.com')), 'never a live page');

	foreach (array("https://a.example.com 'unsafe-inline'", "https://a.example.com; script-src *", '*', 'https:', 'javascript:alert(1)', 'https://a.example.com/path', '') as $bad) {
		pg_assert_same("'self' data:", guarded_frame_test_directives(pg_guarded_frame_policy('mail', 'n0nce', false, array($bad)))['img-src'], 'not an origin: ' . $bad);
	}

	pg_assert_same('https://bucket.s3.example.com:9000', pg_guarded_frame_origin('https://Bucket.S3.example.com:9000'));
	pg_assert_same('http://127.0.0.1:9000', pg_guarded_frame_origin('http://127.0.0.1:9000'));
	pg_assert_same('', pg_guarded_frame_origin('ftp://files.example.com'));
	pg_assert_true(in_array('Content-Security-Policy: ' . pg_guarded_frame_policy('mail', 'abc', false, array('https://files.example.com')), pg_guarded_frame_headers('mail', 'abc', false, array('https://files.example.com')), true), 'the header carries it');
}

function test_guarded_frame_mail_sandbox_attributes()
{
	pg_assert_same('allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox', pg_guarded_frame_panel_sandbox('mail'));
	pg_assert_same('allow-same-origin allow-popups allow-popups-to-escape-sandbox', pg_guarded_frame_inner_sandbox('mail'), 'no script runs in a mail');

	foreach (array(pg_guarded_frame_panel_sandbox('mail'), pg_guarded_frame_inner_sandbox('mail')) as $sandbox) {
		foreach (array('allow-top-navigation', 'allow-forms', 'allow-downloads', 'allow-modals') as $never) {
			pg_assert_false(strpos($sandbox, $never) !== false, 'mail never ' . $never);
		}
	}
}

function test_guarded_frame_shell_mail_mode()
{
	$mail = array('files' => array(7 => '/image-1.png', '9' => '/a</script><script>alert(1)</script>.png', 'x' => '/no.png', 0 => '/zero.png', 8 => ''), 'pictures' => false);
	$shell = pg_guarded_frame_shell('<p>Hi<script>x()</script></p>', 'mail', 'n0nce', 'E-mail', $mail);

	pg_assert_true(strpos($shell, 'sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"') !== false);
	pg_assert_true(strpos($shell, '<script nonce="n0nce">') !== false, 'the shell\'s script carries the nonce');
	pg_assert_same(1, substr_count($shell, '<script'), 'one live script tag: the mail\'s own is inside srcdoc, escaped');
	pg_assert_same(1, substr_count($shell, '</script>'), 'a file address cannot close the shell\'s script');
	pg_assert_true(strpos($shell, 'mode="mail"') !== false);
	pg_assert_true(strpos($shell, '"7":"/image-1.png"') !== false, 'a kept picture is named by its file id');
	pg_assert_false(strpos($shell, 'no.png') !== false, 'a key that is no id is left out');
	pg_assert_false(strpos($shell, 'zero.png') !== false, 'nor id 0');
	pg_assert_true(strpos($shell, '"pictures":false') !== false);
	pg_assert_true(strpos(pg_guarded_frame_shell('<p>x</p>', 'mail', 'n', 'E', array('pictures' => true)), '"files":{},"pictures":true') !== false, 'no files is an empty object');

	$script = pg_guarded_frame_shell_script('mail', $mail);

	pg_assert_true(strpos($script, 'u.hostname===location.hostname') !== false, 'an outside address on the site\'s own host is never put back');
	pg_assert_true(strpos($script, 'a.setAttribute("target","_blank")') !== false, 'links open a new tab');
	pg_assert_true(strpos($script, 'rel","noopener noreferrer"') !== false);
	pg_assert_false(strpos(pg_guarded_frame_shell_script('static'), 'dress(') !== false, 'the static mode is not dressed');
}

// An anchor link of a live page jumps within it: "#name" in a srcdoc
// document would load the shell's address, which frame-src 'none' blocks
// into an error page. Under Node, with stand-in windows.
function test_guarded_frame_reporter_keeps_anchor_links_in_the_page()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$reporter = preg_replace('#^<script>|</script>$#', '', pg_guarded_frame_reporter());
	$script = "'use strict';\nvar clicks = [];\n"
		. "var window = {parent: {postMessage: function () {}}, addEventListener: function (t, f) { if (t === 'click') { clicks.push(f); } }};\n"
		. "var document = {documentElement: {getBoundingClientRect: function () { return {height: 10}; }}};\n"
		. "var location = {href: 'about:srcdoc'};\n"
		. "function a(href, target) { var at = {href: href}; if (target) { at.target = target; } var n = {getAttribute: function (k) { return Object.prototype.hasOwnProperty.call(at, k) ? at[k] : null; }};"
		. " n.closest = function () { return n; }; return n; }\n"
		. $reporter . "\n"
		. "function click(node, prevented) { var e = {target: node, defaultPrevented: !!prevented, stopped: false, preventDefault: function () { e.stopped = true; }};"
		. " location.href = 'about:srcdoc'; clicks.forEach(function (f) { f(e); }); return [e.stopped, location.href]; }\n"
		. "console.log(JSON.stringify([clicks.length, click(a('#end')), click(a('#')), click(a('#end', '_SELF')), click(a('https://example.com/')),"
		. " click(a('#end', '_blank')), click(a('#end'), true), click({closest: function () { return null; }})]));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgguardedanchor');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($answer), 'Node printed JSON: ' . implode("\n", $out));
	pg_assert_same(1, $answer[0], 'one click listener');
	pg_assert_same(array(true, 'about:srcdoc#end'), $answer[1], 'an anchor jumps within the page');
	pg_assert_same(array(true, 'about:srcdoc#'), $answer[2], 'back to the top');
	pg_assert_same(array(true, 'about:srcdoc#end'), $answer[3], 'the frame itself named');
	pg_assert_same(array(false, 'about:srcdoc'), $answer[4], 'another address is the browser\'s');
	pg_assert_same(array(false, 'about:srcdoc'), $answer[5], 'another target is the browser\'s');
	pg_assert_same(array(false, 'about:srcdoc'), $answer[6], 'a click the page handled is left alone');
	pg_assert_same(array(false, 'about:srcdoc'), $answer[7], 'not a link');
}

// For a touch screen the reporter adds a style: the body shows a pointer
// cursor (iOS Safari sends a page's document click listener no tap on a
// plain element otherwise) and a page taller than its frame keeps its
// scroll. Under Node, with stand-in windows.
function test_guarded_frame_reporter_touch_style()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$reporter = preg_replace('#^<script>|</script>$#', '', pg_guarded_frame_reporter());
	$script = "'use strict';\nvar resize = [], style = null, tall = 2000;\n"
		. "var window = {innerHeight: 500, parent: {postMessage: function () {}}, addEventListener: function (t, f) { if (t === 'resize') { resize.push(f); } }};\n"
		. "var document = {head: {appendChild: function (n) { style = n; }}, createElement: function () { return {textContent: ''}; },"
		. " documentElement: {getBoundingClientRect: function () { return {height: tall}; }, get scrollHeight() { return tall; }}};\n"
		. $reporter . "\n"
		. "var first = style.textContent; tall = 400; resize.forEach(function (f) { f(); });\n"
		. "console.log(JSON.stringify([first, style.textContent]));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgguardedtouch');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($answer), 'Node printed JSON: ' . implode("\n", $out));
	pg_assert_same('@media (pointer:coarse){body{cursor:pointer}}html{overscroll-behavior:contain}', $answer[0], 'a page taller than its frame keeps its scroll');
	pg_assert_same('@media (pointer:coarse){body{cursor:pointer}}', $answer[1], 'a page that fits lets the channel scroll over it');
}

// A mail sized by its own window (min-height: 100vh) grew with every height
// the shell reported, since the panel's frame is that window: the reading
// pane grew without end, up to the 100000 px bound. Once the document has
// grown in step with its frame twice, the frame keeps its height and the
// document scrolls in it; a document that only grew while its frame did
// (a picture loading) is still followed. Under Node, with stand-in windows.
function test_guarded_frame_shell_stops_a_document_that_follows_its_frame()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$script = pg_guarded_frame_shell_script('mail', array('files' => array(), 'pictures' => false));
	$node = "'use strict';\n"
		. "function run(script, sized) {\n"
		. " var posts = [], load = null, observed = null, frame = 192, calls = 0;\n"
		. " var root = {style: {}, get clientHeight() { return frame; }, getBoundingClientRect: function () { return {height: sized(frame, calls)}; }};\n"
		. " var doc = {documentElement: root, querySelectorAll: function () { return []; }};\n"
		. " var inner = {get innerHeight() { return frame; }};\n"
		. " var f = {contentDocument: doc, contentWindow: inner, addEventListener: function (t, fn) { if (t === 'load') { load = fn; } }};\n"
		. " var parent = {postMessage: function (m) { posts.push(m.height); }};\n"
		. " var Observer = function (fn) { this.observe = function () { observed = fn; }; };\n"
		. " var window = {parent: parent, addEventListener: function () {}, ResizeObserver: Observer};\n"
		. " var document = {getElementById: function () { return f; }};\n"
		. " var location = {hostname: 'panel.test'};\n"
		. " new Function('window', 'document', 'location', 'ResizeObserver', script)(window, document, location, Observer);\n"
		. " load();\n"
		. " var seen = 0;\n"
		// The panel takes each reported height as the frame's; the frame's new
		// size is observed again, as the browser does.
		. " while (seen < posts.length && calls < 200) { frame = posts[seen++]; calls++; observed(); }\n"
		. " return {posts: posts, frame: frame, overflow: root.style.overflowY || ''};\n"
		. "}\n"
		. "var s = " . json_encode($script) . ";\n"
		. "console.log(JSON.stringify([\n"
		. " run(s, function () { return 700; }),\n"
		. " run(s, function (h) { return h + 73; }),\n"
		. " run(s, function (h) { return 2 * h; }),\n"
		. " run(s, function (h, calls) { return calls ? 2000 : 400; })\n"
		. "]));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgguardedgrow');
	file_put_contents($file, $node);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($answer), 'Node printed JSON: ' . implode("\n", $out));
	pg_assert_same(array(700), $answer[0]['posts'], 'a mail of its own height is reported once');
	pg_assert_same('', $answer[0]['overflow'], 'and keeps its look');
	pg_assert_true(count($answer[1]['posts']) <= 3, 'a 100vh mail stops growing: ' . json_encode($answer[1]['posts']));
	pg_assert_same('auto', $answer[1]['overflow'], 'and scrolls in its frame');
	pg_assert_true($answer[2]['frame'] < 2000, 'a 200vh mail stops too: ' . json_encode($answer[2]['posts']));
	pg_assert_same(2000, $answer[3]['frame'], 'a picture loading while the frame grows is followed');
	pg_assert_same('', $answer[3]['overflow']);
}
