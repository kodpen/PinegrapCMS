<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site page's script for data_rows.php (assets/js/pg_data.js,
 * window.PGData): the endpoint beside the script, when its token is asked
 * again, how a refusal reaches the page, the bodies it sends, and that a
 * refused token starts again once. Runs in Node with a stub fetch; skipped
 * where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.PGData loaded as D and its pure parts as
// P; `done(value)` prints the value, which comes back decoded. Null when Node
// cannot run.
function data_rows_script_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {document: {currentScript: {src: 'https://example.test/pinegrap/assets/js/pg_data.js?v=1'}}};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_data.js') . "\n"
		. "var D = window.PGData, P = D.parts;\n"
		. "function done(v) { console.log(JSON.stringify(v)); }\n"
		. $code . "\n";

	$file = @tempnam(sys_get_temp_dir(), 'pgdata');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A stub fetch answering from `answers` (one {status, body, retry} a call, in
// order) and keeping what was sent in `sent`.
function data_rows_script_test_fetch()
{
	return "var sent = [], answers = [];\n"
		. "window.fetch = function (url, init) {\n"
		. "  sent.push({url: url, body: JSON.parse(init.body), credentials: init.credentials, method: init.method});\n"
		. "  var a = answers.shift() || {status: 500, body: null};\n"
		. "  if (a.network) { return Promise.reject(new TypeError('Failed to fetch')); }\n"
		. "  return Promise.resolve({ok: a.status >= 200 && a.status < 300, status: a.status,\n"
		. "    headers: {get: function () { return a.retry || null; }},\n"
		. "    text: function () { return Promise.resolve(a.body === null ? '<html>' : JSON.stringify(a.body)); }});\n"
		. "};\n"
		. "var START = {status: 200, body: {ok: true, token: '7.0.1000.sig', expires_at: 8200, may: {view: true, add: true, update: true, delete: true}, columns: [{id: 3, name: 'Name', type: 'text'}]}};\n";
}

function test_data_rows_script_endpoint_beside_the_script()
{
	$out = data_rows_script_test_node('done([P.endpointFrom("https://a.test/cms/assets/js/pg_data.js?v=9"), P.endpointFrom("/assets/js/pg_data.js"),'
		. ' P.endpointFrom("https://a.test/js/other.js"), P.endpointFrom(""), D.table(1).endpoint]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('https://a.test/cms/data_rows.php', '/data_rows.php', '', '', 'https://example.test/pinegrap/data_rows.php'), $out, 'data_rows.php beside the assets folder, nothing for another address');
}

function test_data_rows_script_token_asked_again_before_it_runs_out()
{
	$out = data_rows_script_test_node('done([P.renewAt("7.0.1000.sig", 8200, 5000), P.renewAt("7.0.1000.sig", 1030, 5000), P.renewAt("bad", 8200, 5000), P.renewAt("7.0.9000.sig", 8200, 5000)]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(5000 + 7200000 - 60000, 5000, 5000, 5000), $out, 'its life from the answer less a minute; at once for a short, broken or backward token');
}

function test_data_rows_script_refusal_as_the_endpoint_answered()
{
	$out = data_rows_script_test_node('done([P.refusal(422, {ok: false, error: "invalid", message: "Too long.", column: "4"}, null),'
		. ' P.refusal(409, {ok: false, error: "changed_meanwhile", message: "Changed.", revision: 6}, null),'
		. ' P.refusal(429, {ok: false, error: "rate", message: "Wait."}, "300"),'
		. ' P.refusal(502, null, null), P.refusal(0, null, null),'
		// The site firewall's own answer: its code beside the sentence.
		. ' P.refusal(403, {status: "error", code: "firewall_refused", error: "Blocked.", message: "Blocked."}, null)]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('code' => 'invalid', 'message' => 'Too long.', 'status' => 422, 'column' => 4), $out[0], 'the code, the message and the column');
	pg_assert_same(6, $out[1]['revision'], 'the row\'s revision on a change made meanwhile');
	pg_assert_same(300, $out[2]['retryAfter'], 'Retry-After on a rate refusal');
	pg_assert_same(array('code' => 'failed', 'message' => '', 'status' => 502), $out[3], 'an answer that is not JSON fails with no message of the script\'s own');
	pg_assert_same('network', $out[4]['code'], 'no answer at all is a network failure');
	pg_assert_same(array('code' => 'firewall_refused', 'message' => 'Blocked.', 'status' => 403), $out[5], 'a refusal of the site firewall');
}

function test_data_rows_script_bodies_carry_only_what_the_endpoint_reads()
{
	$out = data_rows_script_test_node('done([P.queryBody({where: [{column: "3", op: "is", value: "a", extra: 1}], join: "any", sort: "3", dir: "up", from: 100, token: "x"}),'
		. ' P.queryBody(null), P.cellsBody({"3": "a", "x": "b", "0": "c", "12": 4, "__proto__": 1})]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('where' => array(array('column' => 3, 'op' => 'is', 'value' => 'a')), 'join' => 'any', 'sort' => 3, 'from' => 100), $out[0], 'conditions, join, sort and offset; an unknown direction and other keys left out');
	pg_assert_same(array(), $out[1], 'nothing asked, nothing sent');
	pg_assert_same(array('3' => 'a', '12' => 4), $out[2], 'cells by column id only');
}

function test_data_rows_script_starts_once_then_writes_with_its_token()
{
	$out = data_rows_script_test_node(data_rows_script_test_fetch()
		. "answers = [START, {status: 201, body: {ok: true, id: 41, revision: 1}}, {status: 200, body: {ok: true, id: 41, revision: 2}}, {status: 200, body: {ok: true, id: 41}}];\n"
		. "var t = D.table(7);\n"
		. "var got = [];\n"
		. "t.add({3: 'Ada'}).then(function (r) { got.push(r); return t.update(r.id, r.revision, {3: 'Ada L.'}); })\n"
		. ".then(function (r) { got.push(r); return t.remove(r.id, r.revision); })\n"
		. ".then(function (r) { got.push(r); done({got: got, sent: sent, same: D.table(7) === t}); });");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('id' => 41, 'revision' => 1), array('id' => 41, 'revision' => 2), array('id' => 41)), $out['got'], 'each write answers its row');
	pg_assert_same(array('start', 'add', 'update', 'delete'), array_column(array_column($out['sent'], 'body'), 'do'), 'start once, then the three writes');
	pg_assert_same(array('do' => 'start', 'table' => 7), $out['sent'][0]['body'], 'start sends the table only');
	pg_assert_same(array('table' => 7, 'token' => '7.0.1000.sig', 'do' => 'update', 'id' => 41, 'revision' => 1, 'cells' => array('3' => 'Ada L.')), $out['sent'][2]['body'], 'an update carries the token, the row and its revision');
	pg_assert_same('https://example.test/pinegrap/data_rows.php', $out['sent'][1]['url'], 'to the endpoint beside the script');
	pg_assert_same('same-origin', $out['sent'][1]['credentials'], 'the visitor\'s cookies go with it');
	pg_assert_true($out['same'], 'one object a table, so the page\'s parts share its token');
}

// An add that set an elapsed value spent its token (answered spent): the
// next game's start asks a new one, so its seconds count from that start and
// not from the spent token's issue, nor from a restart after the game.
function test_data_rows_script_spent_token_is_not_kept()
{
	$out = data_rows_script_test_node(data_rows_script_test_fetch()
		. "answers = [START, {status: 201, body: {ok: true, id: 41, revision: 1, spent: true}}, START, {status: 201, body: {ok: true, id: 42, revision: 1}}, {status: 200, body: {ok: true, rows: [], next: null}}];\n"
		. "var t = D.table(8);\n"
		. "t.add({3: 'Game 1'}).then(function () { return t.start(); })\n"
		. ".then(function () { return t.add({3: 'Game 2'}); })\n"
		. ".then(function () { return t.list(); })\n"
		. ".then(function () { done(sent.map(function (s) { return s.body.do; })); });");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('start', 'add', 'start', 'add', 'list'), $out, 'a new token after a spent one, none after an add that spent nothing');
}

function test_data_rows_script_refused_token_starts_again_once()
{
	$out = data_rows_script_test_node(data_rows_script_test_fetch()
		. "var TOKEN = {status: 403, body: {ok: false, error: 'token', message: 'Reload.'}};\n"
		. "answers = [START, TOKEN, START, {status: 200, body: {ok: true, rows: [{3: 'a'}], next: null}}, TOKEN, START, TOKEN];\n"
		. "var t = D.table(8), got = [];\n"
		. "t.list({sort: 3}).then(function (r) { got.push(r); return t.mine(); })\n"
		. ".then(null, function (e) { got.push(e); done({got: got, sent: sent.map(function (s) { return s.body.do; })}); });");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('rows' => array(array('3' => 'a')), 'next' => null), $out['got'][0], 'the list is sent again with a new token');
	pg_assert_same(array('code' => 'token', 'message' => 'Reload.', 'status' => 403), $out['got'][1], 'a second token refusal reaches the page');
	pg_assert_same(array('start', 'list', 'start', 'list', 'mine', 'start', 'mine'), $out['sent'], 'one start again a request, never a loop');
}

function test_data_rows_script_other_refusals_are_not_sent_again()
{
	$out = data_rows_script_test_node(data_rows_script_test_fetch()
		. "answers = [START, {status: 422, body: {ok: false, error: 'invalid', message: 'Too long.', column: 3}}, {status: 403, body: {ok: false, error: 'closed', message: 'Not open.'}}];\n"
		. "var t = D.table(9), got = [];\n"
		. "t.add({3: 'x'}).then(null, function (e) { got.push(e); return D.table(10).start(); })\n"
		. ".then(null, function (e) { got.push(e); done({got: got, sent: sent.length}); });");

	if ($out === null) {
		return;
	}

	pg_assert_same('invalid', $out['got'][0]['code'], 'a refused value reaches the page');
	pg_assert_same(3, $out['got'][0]['column'], 'with its column');
	pg_assert_same(array('code' => 'closed', 'message' => 'Not open.', 'status' => 403), $out['got'][1], 'a closed table refuses start');
	pg_assert_same(3, $out['sent'], 'nothing sent twice');
}

function test_data_rows_script_an_add_carries_a_key()
{
	$out = data_rows_script_test_node(data_rows_script_test_fetch()
		. "answers = [START, {status: 201, body: {ok: true, id: 41, revision: 1}}, {status: 201, body: {ok: true, id: 41, revision: 1, repeat: true}}];\n"
		. "var t = D.table(11), got = [];\n"
		. "t.add({3: 'a'}).then(function (r) { got.push(r); return t.add({3: 'a'}, {key: 'page_key_0123456789'}); })\n"
		. ".then(function (r) { got.push(r); done({got: got, keys: [sent[1].body.key, sent[2].body.key],"
		. " valid: [P.keyValid(P.addKey()), P.keyValid('short'), P.keyValid('a.b.c.d.e.f.g.h.i'), P.addKey() !== P.addKey()]}); });");

	if ($out === null) {
		return;
	}

	pg_assert_true((bool) preg_match('/^[A-Za-z0-9_-]{32}$/', (string) $out['keys'][0]), 'the script makes a key for an add');
	pg_assert_same('page_key_0123456789', $out['keys'][1], 'the page\'s key is sent as given');
	pg_assert_same(array('id' => 41, 'revision' => 1), $out['got'][0], 'a first add');
	pg_assert_same(array('id' => 41, 'revision' => 1, 'repeat' => true), $out['got'][1], 'a repeat says so');
	pg_assert_same(array(true, false, false, true), $out['valid'], 'a made key passes the endpoint\'s check; each add a new one');
}

function test_data_rows_script_a_lost_add_is_sent_again_once_under_its_key()
{
	$out = data_rows_script_test_node(data_rows_script_test_fetch()
		. "answers = [START, {network: true}, {status: 201, body: {ok: true, id: 41, revision: 1, repeat: true}}, {network: true}, {network: true},"
		. " {status: 201, body: {ok: true, id: 42, revision: 1, repeat: true}}, {network: true}];\n"
		. "var t = D.table(12), got = [];\n"
		. "t.retryMs = 0;\n"
		. "t.add({3: 'a'}).then(function (r) { got.push(r); return t.add({3: 'b'}); })\n"
		. ".then(null, function (e) { got.push(e); return t.add({3: 'b'}, {key: e.key}); })\n"
		. ".then(function (r) { got.push(r); return t.update(42, 1, {3: 'c'}); })\n"
		. ".then(null, function (e) { got.push(e); done({got: got, sent: sent.map(function (s) { return s.body.do + ':' + (s.body.key || ''); })}); });");

	if ($out === null) {
		return;
	}

	$sent = $out['sent'];
	$first = substr($sent[1], 4);
	$second = substr($sent[3], 4);

	pg_assert_same(array('id' => 41, 'revision' => 1, 'repeat' => true), $out['got'][0], 'a lost answer: sent once more, the first row comes back');
	pg_assert_same('add:' . $first, $sent[2], 'sent again under the same key');
	pg_assert_same('network', $out['got'][1]['code'], 'lost twice: network reaches the page');
	pg_assert_same($second, $out['got'][1]['key'], 'with the key to send it again');
	pg_assert_same('add:' . $second, $sent[4], 'one resend by itself, never a loop');
	pg_assert_same('add:' . $second, $sent[5], 'the page sends it again under the key');
	pg_assert_true($first !== $second, 'another add, another key');
	pg_assert_same(array('id' => 42, 'revision' => 1, 'repeat' => true), $out['got'][2], 'the page\'s resend is the same add');
	pg_assert_same(array('update:'), array_slice($sent, 6), 'an update carries no key and is not sent again by itself');
	pg_assert_same('network', $out['got'][3]['code'], 'an update\'s network reaches the page as before');
	pg_assert_true(!isset($out['got'][3]['key']), 'with no key');
}

// A table whose add asks a visitor for the captcha: start says so, the
// provider's script is loaded once and its widget drawn, every add carries
// its answer and resets it; a table that asks none draws nothing.
function test_data_rows_script_captcha_drawn_and_sent()
{
	$out = data_rows_script_test_node(data_rows_script_test_fetch()
		. "var loaded = [], drawn = [], resets = 0, answer = 'tok-1';\n"
		. "window.document.head = {appendChild: function (s) { loaded.push(s.src); window.turnstile = {\n"
		. "  render: function (el, o) { drawn.push([el, o.sitekey]); return 'w1'; },\n"
		. "  getResponse: function () { return answer; }, reset: function () { resets++; answer = 'tok-2'; }};\n"
		. "  window[/onload=([A-Za-z_]+)/.exec(s.src)[1]](); }};\n"
		. "window.document.createElement = function () { return {}; };\n"
		. "var CAP = JSON.parse(JSON.stringify(START)); CAP.body.captcha = {provider: 'turnstile', site_key: '0x4AAA', script: 'https://challenges.cloudflare.com/turnstile/v0/api.js'};\n"
		. "answers = [CAP, {status: 201, body: {ok: true, id: 5, revision: 1}}, {status: 422, body: {ok: false, error: 'captcha', message: 'Again.'}}, START];\n"
		. "var t = D.table(8), info, codes = [];\n"
		. "t.captcha('box').then(function (on) { info = on; return t.add({3: 'a'}); })\n"
		. ".then(function () { return t.add({3: 'b'}); })\n"
		. ".then(null, function (e) { codes.push(e.code); return D.table(9).captcha('other'); })\n"
		. ".then(function (none) { done({on: info, none: none, loaded: loaded, drawn: drawn, resets: resets, codes: codes,\n"
		. "  sent: sent.map(function (s) { return s.body.captcha === undefined ? null : s.body.captcha; }), parts: [P.captchaInfo({provider: 'x', site_key: 'k', script: 'https://a'}), P.captchaInfo({provider: 'hcaptcha', site_key: 'k', script: 'http://a'})]}); });");

	if ($out === null) {
		return;
	}

	pg_assert_true($out['on'], 'drawn for a visitor the table asks');
	pg_assert_same(array('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=pgDataCaptcha_turnstile'), $out['loaded'], 'the provider\'s script once, drawn on request');
	pg_assert_same(array(array('box', '0x4AAA')), $out['drawn'], 'in the page\'s element with the site key');
	pg_assert_same(array(null, 'tok-1', 'tok-2', null), $out['sent'], 'each add carries the widget\'s answer of the moment');
	pg_assert_same(2, $out['resets'], 'reset after each add, refused or not');
	pg_assert_same(array('captcha'), $out['codes'], 'a refused answer reaches the page');
	pg_assert_false($out['none'], 'a table that asks none draws nothing');
	pg_assert_same(array(null, null), $out['parts'], 'only a known provider over https');
}
