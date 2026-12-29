<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's own requests (the bell, the left menu's lists) refused for a
 * stale form token renew it once and are sent again. The page's one holder
 * of the token (keeper() of assets/js/pg_token_retry.js) and
 * pg_token_ajax() of assets/js/backend.src.js run in Node; which callers go
 * through them, and that the server refuses before it works, is pinned in
 * source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function panel_token_retry_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// One top level function of a script, from its line to the closing brace.
function panel_token_retry_function($source, $name)
{
	$start = strpos($source, "\nfunction " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}", $start);

	return substr($source, $start, $end - $start + 2);
}

// Runs $script with the module as R and answers its JSON; null without Node.
function panel_token_retry_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgptoken');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var R = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_token_retry.js') . ');' . "\n"
		// A fake api.php that answers a refusal as a body, as the real one
		// does: the session's token, the tokens sent, the work done.
		. 'function server(o) {' . "\n"
		. '  var s = { session: "new", page: o.page || "old", signedIn: o.signedIn !== false, sent: [], renewals: 0, worked: 0 };' . "\n"
		. '  s.ask = function () { s.sent.push(s.page);'
		. ' if (s.page !== s.session) { return Promise.resolve({ status: "error", code: "token", message: "stale" }); }'
		. ' s.worked++; return Promise.resolve({ status: "success", data: "list" }); };' . "\n"
		. '  s.keeper = R.keeper(function () { s.renewals++;'
		. ' if (o.offline) { return Promise.reject(new Error("network")); }'
		. ' if (!s.signedIn) { return Promise.resolve({ status: "error", code: "session", message: "ended" }); }'
		. ' return Promise.resolve({ status: "success", data: { token: (o.answer !== undefined) ? o.answer : s.session } }); });' . "\n"
		. '  s.keeper.hold(function (t) { s.page = t; });' . "\n"
		. '  return s; }' . "\n"
		. 'function run(s) { return s.keeper.ask(s.ask).then(function (a) {'
		. ' return { status: a.status, message: a.message || "", sent: s.sent, renewals: s.renewals, worked: s.worked }; }); }' . "\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_panel_token_retry_rule()
{
	$r = panel_token_retry_node(
		'Promise.all(['
		. ' run(server({ page: "new" })),'
		. ' run(server({})),'
		. ' run(server({ signedIn: false })),'
		. ' run(server({ answer: "still-wrong" })),'
		. ' run(server({ answer: "" })),'
		. ' run(server({ offline: true }))'
		. ']).then(function (all) { console.log(JSON.stringify(all)); });'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	list($fresh, $stale, $signedOut, $stillStale, $noToken, $offline) = $r;

	pg_assert_same(array('status' => 'success', 'message' => '', 'sent' => array('new'), 'renewals' => 0, 'worked' => 1), $fresh, 'a good token: one request, no renewal');
	pg_assert_same(array('status' => 'success', 'message' => '', 'sent' => array('old', 'new'), 'renewals' => 1, 'worked' => 1), $stale, 'a stale token: renewed, sent again, the work done once');
	pg_assert_same(array('status' => 'error', 'message' => 'ended', 'sent' => array('old'), 'renewals' => 1, 'worked' => 0), $signedOut, 'the sign-in ended: its own sentence');
	pg_assert_same(array('status' => 'error', 'message' => 'stale', 'sent' => array('old', 'still-wrong'), 'renewals' => 1, 'worked' => 0), $stillStale, 'sent again only once, the refusal shown');
	pg_assert_same(array('status' => 'error', 'message' => 'stale', 'sent' => array('old'), 'renewals' => 1, 'worked' => 0), $noToken, 'a renewal without a token: the first refusal');
	pg_assert_same(array('status' => 'error', 'message' => 'stale', 'sent' => array('old'), 'renewals' => 1, 'worked' => 0), $offline, 'a renewal that did not reach the server: the first refusal');
}

// Any other refusal is the caller's to read, and is not sent again.
function test_panel_token_retry_other_refusals_pass()
{
	$r = panel_token_retry_node(
		'var s = server({}); var n = 0;' . "\n"
		. 's.keeper.ask(function () { n++; return Promise.resolve({ status: "error", code: "session", message: "ended" }); }).then(function (a) {' . "\n"
		. '  return s.keeper.ask(function () { n++; return Promise.reject(new Error("down")); }).catch(function (e) {' . "\n"
		. '    console.log(JSON.stringify({ first: a.message, second: e.message, n: n, renewals: s.renewals })); }); });'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('first' => 'ended', 'second' => 'down', 'n' => 2, 'renewals' => 0), $r, 'an ended sign-in and a lost connection');
}

// One renewal serves requests refused together, a request that answers with
// a body and one that rejects alike, and every holder of the token.
function test_panel_token_retry_one_renewal_one_token()
{
	$r = panel_token_retry_node(
		'var s = server({}); var workspace = "old"; var late = "old";' . "\n"
		. 's.keeper.hold(function (t) { workspace = t; });' . "\n"
		. 'function rejecting() { if (workspace !== "new") { var e = new Error("stale"); e.code = "token"; return Promise.reject(e); } return Promise.resolve("data"); }' . "\n"
		. 'Promise.all([s.keeper.ask(s.ask), s.keeper.ask(s.ask), s.keeper.send(rejecting)]).then(function (all) {' . "\n"
		. '  s.keeper.hold(function (t) { late = t; });' . "\n"
		. '  console.log(JSON.stringify({ all: [all[0].status, all[1].status, all[2]], renewals: s.renewals, page: s.page, workspace: workspace, late: late })); });'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('all' => array('success', 'success', 'data'), 'renewals' => 1, 'page' => 'new', 'workspace' => 'new', 'late' => 'new'), $r, 'one renewal, one token everywhere, a later holder included');
}

// pg_token_ajax() reads the page's token as each request leaves, and tells
// its caller once.
function test_panel_token_retry_ajax()
{
	$fn = panel_token_retry_function(panel_token_retry_source('assets/js/backend.src.js'), 'pg_token_ajax');
	pg_assert_true($fn !== '', 'pg_token_ajax() found');

	$r = panel_token_retry_node(
		'var software_token = "old", bodies = [], told = [];' . "\n"
		. 'function pg_api_url() { return "api.php"; }' . "\n"
		. 'function deferred() { var d = [], f = [], o = { done: function (c) { d.push(c); return o; }, fail: function (c) { f.push(c); return o; }, promise: function () { return o; },'
		. ' resolve: function (v) { d.forEach(function (c) { c(v); }); }, reject: function (v) { f.forEach(function (c) { c(v); }); } }; return o; }' . "\n"
		. 'var $ = { extend: Object.assign, Deferred: deferred, ajax: function (o) { var d = deferred(), b = JSON.parse(o.data); bodies.push(b);'
		. ' setTimeout(function () { if (b.action === "down") { d.reject({ status: 500 }); } else { d.resolve((b.token === "new") ? { status: "success" } : { status: "error", code: "token" }); } }, 0); return d; } };' . "\n"
		. 'var window = { software_user: 5, pgPanelToken: R.keeper(function () { return Promise.resolve({ status: "success", data: { token: "new" } }); }) };' . "\n"
		. 'window.pgPanelToken.hold(function (t) { software_token = t; });' . "\n"
		. $fn . "\n"
		. 'pg_token_ajax({ action: "list", id: 7 }).done(function (a) { told.push(a.status); });' . "\n"
		. 'pg_token_ajax({ action: "down" }).fail(function (x) { told.push(x.status); });' . "\n"
		. 'setTimeout(function () { console.log(JSON.stringify({ bodies: bodies, told: told })); }, 100);'
	);

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(
		array('action' => 'list', 'id' => 7, 'token' => 'old', 'page_person' => 5),
		array('action' => 'down', 'token' => 'old', 'page_person' => 5),
		array('action' => 'list', 'id' => 7, 'token' => 'new', 'page_person' => 5),
	), $r['bodies'] ?? null, 'the same request with the renewed token; a failed one is not repeated');
	pg_assert_same(array(500, 'success'), $r['told'] ?? null, 'each caller told once');
}

function test_panel_token_retry_callers()
{
	$js = panel_token_retry_source('assets/js/backend.src.js');

	foreach (array('get_notifications', 'edit_notification', 'remove_all_notifications', 'pg_push_send') as $name) {
		$fn = panel_token_retry_function($js, $name);
		pg_assert_contains('pg_token_ajax(', $fn, $name . '() renews');
		pg_assert_false(strpos($fn, '$.ajax(') !== false, $name . '() sends no request past the renewal');
	}

	pg_assert_contains("window.pgPanelToken.ask(", panel_token_retry_source('assets/js/workspace_side.js'), 'the Workspace list of the menu');
	pg_assert_contains("window.pgPanelToken.ask(", panel_token_retry_source('assets/js/explorer_side.js'), 'the explorer tree of the menu');
}

// The rule comes before every script that uses it, once on a page.
function test_panel_token_retry_bundle()
{
	$bundles = pg_js_bundles();
	$rule = 'assets/js/pg_token_retry.js';

	pg_assert_same($rule, $bundles['assets/js/backend.min.js'][0], 'first in the panel\'s bundle');
	pg_assert_false(in_array($rule, $bundles['assets/js/workspace.min.js'], true), 'not a second time in the Workspace\'s');
}

// The token is refused before the bell's actions do any work, so a request
// sent again never ran before.
function test_panel_token_retry_server_refuses_first()
{
	$source = panel_token_retry_source('includes/panel/notifications.php');

	foreach (array('edit_notifications', 'get_notifications', 'remove_notifications') as $action) {
		$fn = panel_token_retry_function($source, 'pg_panel_' . $action);
		$token = strpos($fn, 'validate_token();');
		pg_assert_true($token !== false, $action . ' checks the token');
		pg_assert_false(strpos(substr($fn, 0, (int) $token), 'db(') !== false, $action . ': no database work before it');
	}
}

// The page around the quick windows: window.pgTokenFetch over a server whose
// token is "new" while the page holds "old", a form of fields, and what was
// sent and done. o.signedIn false: the renewal answers an ended sign-in.
function panel_token_retry_page($o)
{
	$js = panel_token_retry_source('assets/js/backend.src.js');
	$start = strpos($js, "\nwindow.pgTokenFetch = function (body) {");
	$fetch = ($start === false) ? '' : substr($js, $start, strpos($js, "\n};", $start) - $start + 3);

	return 'var o = ' . json_encode($o) . ', sent = [], done = [], reloads = 0;' . "\n"
		. 'function pg_api_url() { return "api.php"; }' . "\n"
		. 'var window = global.window = { location: { reload: function () { reloads++; } }, software_token: "old" };' . "\n"
		. 'window.self = window.top = window;' . "\n"
		. 'window.fetch = function (url, request) { var b = JSON.parse(request.body); sent.push(b.token);' . "\n"
		. '  if (b.token !== "new") { return Promise.resolve({ json: function () { return Promise.resolve({ status: "error", code: "token", message: "stale" }); } }); }' . "\n"
		. '  done.push(b); return Promise.resolve({ json: function () { return Promise.resolve({ status: "success", data: { note: { id: 7 } } }); } }); };' . "\n"
		. 'window.pgPanelToken = R.keeper(function () { return Promise.resolve(o.signedIn ? { status: "success", data: { token: "new" } } : { status: "error", code: "session", message: "ended" }); });' . "\n"
		. 'window.pgPanelToken.hold(function (t) { window.software_token = t; });' . "\n"
		. $fetch . "\n"
		. 'function node(value) { var on = {}; return { value: value || "", textContent: "", disabled: false, elements: {}, style: {},'
		. ' addEventListener: function (n, f) { on[n] = f; }, fire: function (n) { on[n]({ preventDefault: function () {} }); },'
		. ' appendChild: function (c) { this.textContent += c.textContent || ""; }, focus: function () {}, setAttribute: function () {},'
		. ' getAttribute: function (n) { return "attr:" + n; }, querySelector: function (s) { return this.parts ? (this.parts[s] || node()) : node(); } }; }' . "\n"
		. 'function later(f) { setTimeout(function () { console.log(JSON.stringify(f())); }, 50); }' . "\n";
}

// The quick note: a stale token is renewed and the note saved once; an ended
// sign-in says so and the words stay in the box.
function test_panel_token_retry_quick_note()
{
	$fn = panel_token_retry_function(panel_token_retry_source('assets/js/backend.src.js'), 'pg_quick_note_init');
	$run = 'var form = node(), text = form.elements.body = node("Call the florist"), status = node();' . "\n"
		. 'form.parts = { "button[type=submit]": node(), "[data-pg-quick-note-status]": status };' . "\n"
		. 'var document = { querySelector: function () { return form; }, getElementById: function () { return null; },'
		. ' createTextNode: function (t) { return { textContent: t }; }, createElement: function () { return node(); } };' . "\n"
		. $fn . "\n" . 'pg_quick_note_init(); form.fire("submit");' . "\n"
		. 'later(function () { return { sent: sent, done: done.map(function (b) { return [b.action, b.body]; }), text: text.value, said: status.textContent }; });';

	$stale = panel_token_retry_node(panel_token_retry_page(array('signedIn' => true)) . $run);

	if ($stale === null) {
		return;
	}

	pg_assert_same(array('sent' => array('old', 'new'), 'done' => array(array('ws_note_save', 'Call the florist')), 'text' => '', 'said' => 'attr:data-savedattr:data-open'), $stale, 'renewed, saved once');
	pg_assert_same(array('sent' => array('old'), 'done' => array(), 'text' => 'Call the florist', 'said' => 'ended'),
		panel_token_retry_node(panel_token_retry_page(array('signedIn' => false)) . $run), 'signed out: said, the words stay');
}

function test_panel_token_retry_quick_contact()
{
	$fn = panel_token_retry_function(panel_token_retry_source('assets/js/backend.src.js'), 'pg_contact_quick_init');
	pg_assert_contains("window.pgTokenFetch(body).then(function (json) {", $fn, 'the quick contact renews');
	pg_assert_contains("error.textContent = (json && json.message) ? json.message", $fn, 'a refusal is said, the fields are left alone');
	pg_assert_false(strpos($fn, '.reset()') !== false, 'no field is emptied');
}

// Every barcode window sends without a token of its own, so none can put the
// one the page was drawn with over the renewed one.
function test_panel_token_retry_barcode_windows()
{
	$js = panel_token_retry_source('assets/js/backend.src.js');

	foreach (array('pgLabelTemplateForm' => 'save_barcode_template', 'pgPrintProductBarcode' => 'get_product_barcodes') as $name => $action) {
		$fn = panel_token_retry_function($js, $name);
		pg_assert_contains("window.pgTokenFetch({ action: '" . $action . "'", $fn, $name . '() renews');
		pg_assert_false(strpos($fn, 'fetch(opts') !== false || strpos($fn, 'token:') !== false, $name . '() sends no token of its own');
	}

	pg_assert_contains('return window.pgTokenFetch(Object.assign({ action }, data));', $js, 'the product\'s barcode windows');
	pg_assert_false(strpos($js, 'PG_TOKEN') !== false || strpos($js, 'opts.apiToken') !== false, 'no copy of the token is kept');

	foreach (array('increase', 'decrease') as $way) {
		$page = panel_token_retry_source('barcode_' . $way . '_inventory.php');
		pg_assert_contains('}, "barcode_' . $way . '_inventory.php?request=action")', $page, 'the ' . $way . ' scan goes through pg_token_ajax()');
		pg_assert_same(1, preg_match("/function validate_token\\(\\) \\{.*?'code' => 'token',.*?\n    \\}\n/s", $page), 'its refusal names the token');
		pg_assert_true(strrpos($page, "\n    validate_token();") < strpos($page, "switch (\$action) {"), 'refused before any stock moves');
	}
}

// A script that reads software_token into a fetch() of its own to api.php
// would be refused at every try once the token has changed.
function test_panel_token_retry_no_fetch_past_the_renewal()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$files = array_merge((array) glob($root . 'assets/js/*.js'), (array) glob($root . '*.php'), (array) glob($root . 'includes/*.php'), (array) glob($root . 'includes/*/*.php'));
	$found = array();

	foreach ($files as $file) {
		if (substr($file, -7) === '.min.js') {
			continue;
		}

		$source = (string) file_get_contents($file);

		if (strpos($source, 'fetch(') === false) {
			continue;
		}

		$parts = preg_split('/\bfetch\(/', $source);

		foreach (array_slice($parts, 1) as $index => $call) {
			$call = substr($call, 0, 500);

			// Sent from inside the renewal, reading the token as it leaves.
			if (preg_match('/pgPanelToken\.ask\(function \(\) \{\s*return (?:window\.)?$/', $parts[$index])) {
				continue;
			}

			if (preg_match('/^\\\\?[\'"]api\.php|^pg_api_url\(\)|^apiUrl/', $call) && preg_match('/\btoken: *[\\\\(\'"a-zA-Z]/', $call) && (strpos($call, 'window.software_token }') === false)) {
				$found[] = basename($file);
			}
		}
	}

	pg_assert_same(array(), array_values(array_unique($found)), 'each goes through window.pgTokenFetch() or window.pgPanelToken');
}

// The screens' own doors that a renewal serves say which refusal it is.
function test_panel_token_retry_own_doors()
{
	$output = panel_token_retry_source('includes/fn/output.php');
	pg_assert_contains("pg_list_edit_reply(array('ok' => false, 'code' => 'token',", $output, 'a list\'s cell');
	pg_assert_contains("403, 'token');", panel_token_retry_source('get_erp_edoc_test.php'), 'the e-document test');
	pg_assert_contains("403, 'token');", panel_token_retry_source('parasut_connect.php'), 'the Paraşüt connection');
	pg_assert_contains('window.pgPanelToken.ask(function () {', panel_token_retry_source('assets/js/pg_list_table_edit.js'), 'the shared list\'s cell');
}
