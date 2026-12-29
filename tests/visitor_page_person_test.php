<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor's page sends its work only as the member it was opened by: the
 * favourite hearts, a course's lesson and a Data table on a site page. The
 * page keeps a keyed digest of the account, given with a script's first
 * answer as the page loads, never in the page's HTML.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function visitor_page_person_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// Runs a script with a stub page and a stub server that has `now` signed in
// and whose token is `now`'s; answers what the server wrote, and what was said.
function visitor_page_person_node($code)
{
	if (trim((string) @shell_exec('command -v node 2>/dev/null')) === '') {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgvp');
	file_put_contents($file, 'var now = "a", wrote = [], heads = []; function later(n) { return new Promise(function (r) { setTimeout(r, n || 20); }); }'
		. 'function reply(status, body) { return Promise.resolve({ ok: status < 300, status: status, headers: { get: function () { return null; } }, json: function () { return Promise.resolve(body); }, text: function () { return Promise.resolve(JSON.stringify(body)); } }); }'
		. 'function other(name) { return !!name && !!now && name !== "digest-" + now; }'
		. 'var OTHER = { ok: false, error: "person", message: "another account" }; function digest() { return now ? "digest-" + now : ""; }' . "\n"
		. str_replace('DIR', PG_FUNCTIONS_DIR . '/assets/js', $code));
	$out = (string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$answer = json_decode($out, true);

	pg_assert_true(is_array($answer), 'the Node script runs: ' . substr($out, 0, 400));

	return $answer;
}

function test_visitor_page_person_digest()
{
	$name = pg_page_person(7, 'a-key');

	pg_assert_true((bool) preg_match('/^[0-9a-f]{64}$/', $name), 'a digest, not the number');
	pg_assert_same($name, pg_page_person(7, 'a-key'), 'the same after signing in again');
	pg_assert_true($name !== pg_page_person(7, 'b-key'), 'keyed by the site');
	pg_assert_same('', pg_page_person(0, 'a-key'), 'signed out has none');
	pg_assert_same('', pg_page_person(7, ''), 'nor a site without a key');

	pg_assert_true(pg_page_person_other($name, 8, 'a-key'), 'somebody else');
	pg_assert_false(pg_page_person_other($name, 7, 'a-key'), 'the member of the page');
	pg_assert_false(pg_page_person_other('', 8, 'a-key'), 'a page opened signed out');
	pg_assert_false(pg_page_person_other(array($name), 8, 'a-key'), 'not a name');
	pg_assert_false(pg_page_person_other($name, 0, 'a-key'), 'signed out is told as before');
}

// Printed nowhere, so no kept page carries it; kept in the script alone.
function test_visitor_page_person_is_not_in_the_page()
{
	$callers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/fn', FilesystemIterator::SKIP_DOTS)) as $path) {
		if ((substr((string) $path, -4) === '.php') && preg_match('/pg_page_person\(/', (string) file_get_contents((string) $path))) {
			$callers[] = basename((string) $path);
		}
	}

	sort($callers);
	pg_assert_same(array('data_site.php', 'request_scheme.php'), $callers, 'given by the endpoints alone');

	foreach (array('wishlist.php', 'course_action.php', 'includes/fn/data_site.php') as $door) {
		pg_assert_contains('pg_page_person_other(', visitor_page_person_source($door), $door . ' compares it');
	}

	foreach (array('pg_wishlist.js', 'pg_course.js', 'pg_data.js') as $script) {
		pg_assert_same(0, preg_match('/(localStorage|sessionStorage|cookie|history|location\.(?!reload))[^\n]*\bperson\b|\bperson\b[^\n]*(localStorage|sessionStorage|cookie|history|location\.(?!reload))/', visitor_page_person_source('assets/js/' . $script)), $script . ' stores it nowhere');
	}
}

function test_visitor_page_person_hearts()
{
	$page = 'function el(id) { var a = { "data-pg-wishlist": id }; return { getAttribute: function (n) { return a[n] || null; }, setAttribute: function (n, v) { a[n] = v; }, removeAttribute: function (n) { delete a[n]; }, classList: { add: function () {}, remove: function () {}, contains: function () { return false; } }, querySelectorAll: function () { return []; }, on: function () { return a["aria-pressed"]; } }; }'
		. 'var heart = el("31"), box = null, said = [], hear = {};'
		. 'var doc = { cookie: "", body: { appendChild: function (b) { box = b; } }, getElementById: function () { return box; }, addEventListener: function () {}, querySelectorAll: function () { return [heart]; }, createElement: function () { var b = { style: {}, classList: { add: function () {}, remove: function () {} }, setAttribute: function () {} }; Object.defineProperty(b, "textContent", { set: function (t) { if (t) said.push(t); } }); return b; } };'
		. 'function fetch(url, o) { if (o.method === "GET") { if (other(o.headers["X-Page-Person"])) return reply(403, OTHER); return reply(200, { ids: [], token: now, person: digest() }); }'
		. ' if (o.body.indexOf("token=" + now) < 0) return reply(403, { error: "session", message: "expired" }); wrote.push(now); return reply(200, { product_id: 31, on: o.body.indexOf("action=add") === 0 }); }'
		. 'var H = require("DIR/pg_wishlist.js").create({ document: doc, window: { location: { reload: function () { wrote.push("reload"); } }, addEventListener: function (n, f) { hear[n] = f; } }, fetch: fetch, config: { url: "/w.php", labels: {} } });'
		. '(async function () { now = START; await H.start(); now = "b"; if (BACK) { hear.pageshow({ persisted: true }); await later(); } await H.toggle(heart); console.log(JSON.stringify({ wrote: wrote, said: said, on: heart.on() })); })();';
	$run = function ($start, $back) use ($page) {
		return visitor_page_person_node(str_replace(array('START', 'BACK'), array(json_encode($start), $back ? 'true' : 'false'), $page));
	};

	if (($got = $run('a', false)) === null) {
		return;
	}

	pg_assert_same(array('wrote' => array(), 'said' => array('another account'), 'on' => 'false'), $got, 'nothing goes into the other member\'s list, and the page says why');
	pg_assert_same(array('b'), $run('', false)['wrote'], 'a page opened signed out goes on as before');
	pg_assert_same(array('reload'), $run('a', true)['wrote'], 'brought back from the history it is loaded again');
	pg_assert_same(array('b'), $run('b', true)['wrote'], 'and stays where the same member is there');
}

function test_visitor_page_person_lesson()
{
	$page = 'var button = { disabled: false, textContent: "", classList: { add: function () {}, remove: function () {} }, removeAttribute: function () {}, setAttribute: function (n, v) { this[n] = v; }, getAttribute: function (n) { return this[n] || null; } }, press = null, said = [];'
		. 'var status = { set textContent(t) { said.push(t); }, removeAttribute: function () {}, setAttribute: function () {} };'
		. 'var block = { removeAttribute: function () {}, setAttribute: function () {}, querySelector: function (s) { return /press/.test(s) ? button : status; }, querySelectorAll: function () { return []; } }; button.closest = function (s) { return /press/.test(s) ? button : block; };'
		. 'var document = { readyState: "complete", activeElement: null, documentElement: { getAttribute: function () { return "en"; } }, querySelectorAll: function (s) { return /"done"/.test(s) ? [block] : []; }, addEventListener: function (n, f) { press = f; } };'
		. 'function view() { return { member: 1, done: 0, total: 1, lessons: [], lesson: { id: 1, done: 0 } }; }'
		. 'var window = { document: document, pgCourseConfig: { door: "/c.php", page: 9, labels: { Failed: "failed" } }, fetch: function (url, o) { if (o.method !== "POST") { if (other((o.headers || {})["X-Page-Person"])) return reply(403, OTHER); return reply(200, now ? { course: view(), mine: [], token: now, person: digest() } : { course: view() }); }'
		. ' if (o.body.get("token") !== now) return reply(403, { error: "token" }); wrote.push(now); return reply(200, { done: 1, view: view() }); } };'
		. 'new Function("window", "module", require("fs").readFileSync("DIR/pg_course.js", "utf8"))(window, undefined);'
		. '(async function () { await later(); now = "b"; press({ target: button, preventDefault: function () {} }); await later(40); console.log(JSON.stringify({ wrote: wrote, said: said })); })();';

	if (($got = visitor_page_person_node('now = "a";' . $page)) === null) {
		return;
	}

	pg_assert_same(array(), $got['wrote'], 'the lesson is not marked for the other member');
	pg_assert_same('another account', end($got['said']), 'and the page says why');
	pg_assert_same(array('b'), visitor_page_person_node('now = "";' . $page)['wrote'], 'a page opened signed out goes on as before');
}

function test_visitor_page_person_data_table()
{
	$page = 'var ready = null, asked = []; var window = { document: { readyState: "loading", currentScript: { src: "https://a.test/assets/js/pg_data.js" }, addEventListener: function (n, f) { ready = f; } }, fetch: function (url, o) { var b = JSON.parse(o.body); asked.push(b.do);'
		. ' if (b.do === "who") return reply(200, { ok: true, person: digest() }); if (b.do === "start") return other(b.person) ? reply(403, OTHER) : reply(200, { ok: true, token: "1.1.1000." + now, person: digest(), expires_at: 8200 });'
		. ' if (b.token !== "1.1.1000." + now) return reply(403, { ok: false, error: "token", message: "old" }); wrote.push(now); return reply(201, { ok: true, id: 1, revision: 1 }); } };'
		. 'new Function("window", require("fs").readFileSync("DIR/pg_data.js", "utf8"))(window);'
		. '(async function () { now = START; var T = window.PGData.table(1), said = ""; if (EARLY) T.start(); ready(); await later(); now = "b"; await T.add({ 1: "x" }).catch(function (e) { said = e.code + ": " + e.message; }); console.log(JSON.stringify({ wrote: wrote, said: said, asked: asked })); })();';
	$run = function ($start, $early) use ($page) {
		return visitor_page_person_node(str_replace(array('START', 'EARLY'), array(json_encode($start), $early ? 'true' : 'false'), $page));
	};

	if (($got = $run('a', true)) === null) {
		return;
	}

	pg_assert_same(array('wrote' => array(), 'said' => 'person: another account', 'asked' => array('start', 'add', 'start')), $got, 'a table started as the page loads: no second question');
	pg_assert_same(array('wrote' => array(), 'said' => 'person: another account', 'asked' => array('who', 'start')), $run('a', false), 'a page that starts none asks as it loads');
	pg_assert_same(array('b'), $run('', false)['wrote'], 'a page opened signed out goes on as before');
}

function test_visitor_page_person_back_loads_the_page_again()
{
	foreach (array('pg_wishlist.js', 'pg_course.js', 'pg_data.js') as $script) {
		pg_assert_same(1, preg_match("/'pageshow'.{0,420}persisted.{0,260}location\.reload\(\)/s", visitor_page_person_source('assets/js/' . $script)), $script);
	}
}
