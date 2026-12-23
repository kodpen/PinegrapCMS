<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Free photos (Openverse) in the Artifact Canvas's Import: the
 * search address, the answer read into records (CC0 and public domain
 * only), the picture layer a picked photo becomes with its credit, the
 * credit read back from a layer, and the part's wiring (run under Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the model as M and answers its JSON; null without Node.
function image_editor_openverse_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgieopenverse');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The search asks only for CC0 and public domain photos, twenty a page; an
// empty search asks nothing.
function test_image_editor_openverse_list_url()
{
	$r = image_editor_openverse_node(
		'console.log(JSON.stringify([M.openverseListUrl(" red cup ", 1), M.openverseListUrl("a&b", 3), M.openverseListUrl("  ", 1), M.openverseListUrl("x", 0)]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array(
		'https://api.openverse.org/v1/images/?q=red%20cup&license=cc0,pdm&category=photograph&page_size=20&page=1',
		'https://api.openverse.org/v1/images/?q=a%26b&license=cc0,pdm&category=photograph&page_size=20&page=3',
		'',
		'https://api.openverse.org/v1/images/?q=x&license=cc0,pdm&category=photograph&page_size=20&page=1',
	), $r);
}

// The Photos mode's examples: the first topic's first page, asked as a
// search is, the topics asked in English; eight shown.
function test_image_editor_openverse_examples_url()
{
	$r = image_editor_openverse_node(
		'console.log(JSON.stringify({ url: M.openverseExamplesUrl(), topics: M.OPENVERSE_TOPICS, count: M.OPENVERSE_EXAMPLES }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same('https://api.openverse.org/v1/images/?q=Nature&license=cc0,pdm&category=photograph&page_size=20&page=1', $r['url']);
	pg_assert_same(array('Nature', 'Office', 'Food', 'City'), $r['topics']);
	pg_assert_same(8, $r['count']);
}

// An answer is kept for the session by word and page, so opening the mode
// again asks nothing: read back it gives the same records; a record changed
// in the store is rebuilt from its id or dropped, and a store that throws
// keeps nothing.
function test_image_editor_openverse_kept_answer()
{
	$r = image_editor_openverse_node(
		'var data = {}, store = { getItem: function (k) { return data.hasOwnProperty(k) ? data[k] : null; }, setItem: function (k, v) { data[k] = String(v); } };'
		. 'var broken = { getItem: function () { throw new Error("x"); }, setItem: function () { throw new Error("x"); } };'
		. 'var list = M.openverseList({ page: 1, page_count: 4, results: [{ id: "4bc43a04-ef46-4544-a0c1-63c63f56e276", title: "Fern", creator: "Ada", license: "cc0", width: 800, height: 600 }] });'
		. 'var before = M.openverseKept(store, "Nature", 1);'
		. 'M.openverseKeep(store, " Nature ", 1, list);'
		. 'var keys = Object.keys(data), same = M.openverseKept(store, "nature", 1), other = M.openverseKept(store, "nature", 2);'
		. 'var raw = JSON.parse(data[keys[0]]); raw.photos[0].thumb = "https://evil.test/t.jpg"; raw.photos.push({ id: "../x", license: "cc0" }, { id: "11111111-2222-3333-4444-555555555555", license: "by" }); data[keys[0]] = JSON.stringify(raw);'
		. 'var tampered = M.openverseKept(store, "Nature", 1);'
		. 'data[keys[0]] = "{"; var junk = M.openverseKept(store, "Nature", 1);'
		. 'M.openverseKeep(broken, "Nature", 1, list);'
		. 'console.log(JSON.stringify({ before: before, keys: keys, same: same, list: list, other: other, tampered: tampered, junk: junk, broken: M.openverseKept(broken, "Nature", 1) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(null, $r['before'], 'nothing is kept before an answer');
	pg_assert_same(array('pgie-openverse:nature:1'), $r['keys'], 'kept by word and page');
	pg_assert_same($r['list'], $r['same'], 'the kept answer reads back as asked');
	pg_assert_same(null, $r['other'], 'another page is asked');
	pg_assert_same(1, count($r['tampered']['photos']), 'a record that is no longer one is dropped');
	pg_assert_same('https://api.openverse.org/v1/images/4bc43a04-ef46-4544-a0c1-63c63f56e276/thumb/', $r['tampered']['photos'][0]['thumb'], 'the address is built from the id again');
	pg_assert_same(true, $r['tampered']['more']);
	pg_assert_same(null, $r['junk']);
	pg_assert_same(null, $r['broken']);
}

// An answer becomes records: the picture addresses are built from the id on
// Openverse's own host, links are kept only over https, and a record under
// another licence, or without a proper id, is left out.
function test_image_editor_openverse_list()
{
	$r = image_editor_openverse_node(
		'var id = "4bc43a04-ef46-4544-a0c1-63c63f56e276";'
		. 'var ok = { id: id, title: "Red cup", creator: "Ada Lens", creator_url: "https://www.flickr.com/photos/ada", license: "CC0", license_version: "1.0",'
		. ' license_url: "https://creativecommons.org/publicdomain/zero/1.0/", foreign_landing_url: "https://www.flickr.com/photos/ada/1", thumbnail: "https://evil.test/t.jpg", width: 4000, height: "3000" };'
		. 'var pdm = { id: "aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee", title: "", creator: "", creator_url: "javascript:alert(1)", license: "pdm", license_url: "http://creativecommons.org/publicdomain/mark/1.0/", foreign_landing_url: "" };'
		. 'var by = Object.assign({}, ok, { id: "11111111-2222-3333-4444-555555555555", license: "by" });'
		. 'var badId = Object.assign({}, ok, { id: "../x" });'
		. 'console.log(JSON.stringify({ list: M.openverseList({ result_count: 45, page_count: 3, page: 1, results: [ok, pdm, by, badId, null] }),'
		. ' last: M.openverseList({ page_count: 2, page: 2, results: [] }), junk: M.openverseList(null) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(true, $r['list']['more']);
	pg_assert_same(2, count($r['list']['photos']));
	pg_assert_same(array(
		'id' => '4bc43a04-ef46-4544-a0c1-63c63f56e276', 'title' => 'Red cup', 'creator' => 'Ada Lens', 'creatorUrl' => 'https://www.flickr.com/photos/ada',
		'license' => 'cc0', 'licenseUrl' => 'https://creativecommons.org/publicdomain/zero/1.0/', 'page' => 'https://www.flickr.com/photos/ada/1',
		'thumb' => 'https://api.openverse.org/v1/images/4bc43a04-ef46-4544-a0c1-63c63f56e276/thumb/',
		'full' => 'https://api.openverse.org/v1/images/4bc43a04-ef46-4544-a0c1-63c63f56e276/thumb/?full_size=true',
		'width' => 4000, 'height' => 3000,
	), $r['list']['photos'][0]);
	pg_assert_same('pdm', $r['list']['photos'][1]['license']);
	pg_assert_same('', $r['list']['photos'][1]['creatorUrl']);
	pg_assert_same('', $r['list']['photos'][1]['licenseUrl']);
	pg_assert_same(array('photos' => array(), 'more' => false), $r['last']);
	pg_assert_same(array('photos' => array(), 'more' => false), $r['junk']);
}

// A picked photo becomes a picture layer in the middle of the view, at most
// 60 % of it, with its own pixels (a data: address, so a save keeps it as a
// file) and the record's credit.
function test_image_editor_openverse_layer()
{
	$r = image_editor_openverse_node(
		'var info = { id: "4bc43a04-ef46-4544-a0c1-63c63f56e276", title: "Red cup", creator: "Ada Lens", creatorUrl: "https://www.flickr.com/photos/ada", license: "cc0",'
		. ' licenseUrl: "https://creativecommons.org/publicdomain/zero/1.0/", page: "https://www.flickr.com/photos/ada/1" };'
		. 'console.log(JSON.stringify({ big: M.openverseLayer(info, "data:image/jpeg;base64,AA", 1000, 1500, { x: 0, y: 0, w: 1000, h: 1000 }),'
		. ' remote: M.openverseLayer(info, "https://example.com/a.jpg", 10, 10, { x: 0, y: 0, w: 10, h: 10 }),'
		. ' none: M.openverseLayer(null, "data:image/png;base64,AA", 10, 10, { x: 0, y: 0, w: 10, h: 10 }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array(
		'type' => 'image', 'src' => 'data:image/jpeg;base64,AA', 'fileName' => 'Red cup', 'x' => 300, 'y' => 200, 'w' => 400, 'h' => 600, 'rot' => 0, 'opacity' => 1,
		'credit' => array('source' => 'openverse', 'title' => 'Red cup', 'creator' => 'Ada Lens', 'creatorUrl' => 'https://www.flickr.com/photos/ada', 'license' => 'cc0',
			'licenseUrl' => 'https://creativecommons.org/publicdomain/zero/1.0/', 'page' => 'https://www.flickr.com/photos/ada/1'),
		'alt' => 'Red cup',
	), $r['big']);
	pg_assert_same(null, $r['remote']);
	pg_assert_same(null, $r['none']);
}

// The credit read back from a layer: an Openverse one under CC0 or the
// public domain mark, its links kept only over https; else null.
function test_image_editor_openverse_credit()
{
	$r = image_editor_openverse_node(
		'var ok = { source: "openverse", title: "Cup", creator: "Ada", creatorUrl: "https://a.test/ada", license: "pdm", licenseUrl: "https://creativecommons.org/publicdomain/mark/1.0/", page: "https://a.test/1" };'
		. 'console.log(JSON.stringify({ ok: M.openverseCredit({ type: "image", credit: ok }),'
		. ' bad: M.openverseCredit({ type: "image", credit: Object.assign({}, ok, { creatorUrl: "javascript:alert(1)", page: "data:x" }) }),'
		. ' by: M.openverseCredit({ type: "image", credit: Object.assign({}, ok, { license: "by" }) }),'
		. ' unsplash: M.openverseCredit({ type: "image", credit: { source: "unsplash", name: "Ada" } }),'
		. ' bare: M.openverseCredit({ type: "image" }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('source' => 'openverse', 'title' => 'Cup', 'creator' => 'Ada', 'creatorUrl' => 'https://a.test/ada', 'license' => 'pdm',
		'licenseUrl' => 'https://creativecommons.org/publicdomain/mark/1.0/', 'page' => 'https://a.test/1'), $r['ok']);
	pg_assert_same('', $r['bad']['creatorUrl']);
	pg_assert_same('', $r['bad']['page']);
	pg_assert_same(null, $r['by']);
	pg_assert_same(null, $r['unsplash']);
	pg_assert_same(null, $r['bare']);
}

// A free photo of another source is credited by the names it came with, as
// ws_canvas_photo_credit_line() writes it.
function test_image_editor_openverse_named_credit()
{
	$r = image_editor_openverse_node(
		'var p = { source: "pixabay", title: "Cup", creator: "Ada", creatorUrl: "https://a.test/ada", license: "pixabay", licenseUrl: "https://a.test/l", page: "https://a.test/1", sourceName: "Pixabay", licenseName: "Pixabay Content License" };'
		. 'var read = function (over) { return M.openverseCredit({ type: "image", credit: Object.assign({}, p, over) }); };'
		. 'console.log(JSON.stringify({ named: read({}), by: read({ source: "openverse", license: "by", sourceName: "Openverse", licenseName: "CC BY 4.0" }),'
		. ' own: read({ source: "openverse", license: "cc0" }), nameless: read({ licenseName: "" }), odd: read({ sourceName: { a: 1 } }), unsplash: read({ source: "unsplash" }), bad: read({ page: "javascript:x" }) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('source' => 'pixabay', 'title' => 'Cup', 'creator' => 'Ada', 'creatorUrl' => 'https://a.test/ada', 'license' => 'pixabay', 'licenseUrl' => 'https://a.test/l',
		'page' => 'https://a.test/1', 'sourceName' => 'Pixabay', 'licenseName' => 'Pixabay Content License'), $r['named']);
	pg_assert_same(array('openverse', 'by', 'CC BY 4.0'), array($r['by']['source'], $r['by']['license'], $r['by']['licenseName']));
	pg_assert_same(false, isset($r['own']['sourceName']), 'the words the panel has stay');
	pg_assert_same(array(null, null, null, ''), array($r['nameless'], $r['odd'], $r['unsplash'], $r['bad']['page']));

	$part = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_openverse.js');
	pg_assert_contains("t('photoCredit')", $part);
	pg_assert_contains("'photoCredit'         => lang('Photo by {var:1} on {var:2}')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php'));
}

// The part is listed, labelled and bundled after Unsplash's; the panel's
// built-in content policy lets the browser ask Openverse.
function test_image_editor_openverse_part()
{
	pg_assert_true(in_array('openverse', pg_image_editor_parts(), true), 'the part is listed');

	$strings = pg_image_editor_strings_openverse();

	foreach (array('openverseImport', 'openverseFind', 'openverseNote', 'openverseNone', 'openverseError', 'openverseBusy', 'openverseMore', 'openverseCredit',
		'openverseCc0', 'openversePdm', 'openversePage', 'openverseUnknown', 'openversePlaceError') as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), $key . ' is labelled');
	}

	pg_assert_true(strpos($strings['openverseCredit'], '{var:1}') !== false, 'the credit names the creator');

	$bundles = pg_js_bundles();
	$files = $bundles['assets/js/pg_image_editor.min.js'];
	$at = array_search('assets/js/pg_image_editor_openverse.js', $files, true);

	pg_assert_true($at !== false, 'bundled');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_unsplash.js', $files, true), 'after Unsplash');

	$waf = file_get_contents(PG_FUNCTIONS_DIR . '/waf.php');

	pg_assert_true((bool) preg_match('/connect-src [^;"]*https:\/\/api\.openverse\.org/', $waf), 'connect-src names Openverse');
}

// Runs the Photos mode's changes through M.openverseStep() on a state, a
// kept store and a counted fetch that answers `answers` in turn (an object
// is a list, a number a refused status); prints the state's fields and the
// calls made. Mirrors loadOpenverse(): a first page replaces the tiles, a
// kept answer is read back without a call.
function image_editor_openverse_steps($answers, $changes)
{
	return image_editor_openverse_node(
		'var data = {}, store = { getItem: function (k) { return data.hasOwnProperty(k) ? data[k] : null; }, setItem: function (k, v) { data[k] = String(v); } };'
		. 'var answers = ' . json_encode($answers) . ', calls = 0;'
		. 'var photo = function (n) { var h = ("00000000" + n.toString(16)).slice(-8); return { id: h + "-0000-4000-8000-000000000000", license: "cc0", creator: "C" + n }; };'
		. 'var st = { search: "", topic: "", before: "", page: 1, photos: [], limit: 0, more: false, status: "", started: false };'
		. 'var load = function (page) { var q = st.topic || st.search.trim(), kept = M.openverseKept(store, q, page), a, list;'
		. ' if (page === 1) { st.photos = []; st.limit = 0; st.more = false; }'
		. ' if (!kept) { calls++; a = answers.shift();'
		. '  if (typeof a === "number") { st.status = (a === 429) ? "openverseBusy" : "openverseError"; return; }'
		. '  list = M.openverseList({ page: page, page_count: a.pages, results: Array.apply(null, Array(a.count)).map(function (x, i) { return photo(page * 100 + i); }) });'
		. '  M.openverseKeep(store, q, page, list); kept = list; }'
		. ' st.photos = st.photos.concat(kept.photos); st.more = kept.more; st.page = page; st.status = st.photos.length ? "" : "openverseNone";'
		. ' st.limit = (page === 1 && st.topic) ? Math.min(M.OPENVERSE_EXAMPLES, st.photos.length) : st.photos.length; };'
		. 'var out = ' . json_encode($changes) . '.map(function (c) { var next = M.openverseStep(st, c), page = next.load; delete next.load;'
		. ' Object.keys(next).forEach(function (k) { st[k] = next[k]; }); if (page) { load(page); }'
		. ' return { topic: st.topic, shown: st.photos.slice(0, st.limit).length, status: st.status, more: M.openverseMoreOffered(st), calls: calls }; });'
		. 'console.log(JSON.stringify(out));'
	);
}

// A topic pressed, a word typed, the field emptied: the same topic is
// pressed again and its tiles show from the kept answer, with no new call;
// spaces alone count as empty, and with no topic pressed before the typing
// the first one comes back.
function test_image_editor_openverse_cleared_search()
{
	$a = array('pages' => 3, 'count' => 20);
	$r = image_editor_openverse_steps(array($a, $a, $a, $a), array(
		array('kind' => 'open'),
		array('kind' => 'topic', 'word' => 'Food'),
		array('kind' => 'search', 'text' => 'red cup'),
		array('kind' => 'search', 'text' => '   '),
	));

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('topic' => 'Nature', 'shown' => 8, 'status' => '', 'more' => true, 'calls' => 1), $r[0], 'the first opening shows the examples');
	pg_assert_same(array('topic' => 'Food', 'shown' => 8, 'status' => '', 'more' => true, 'calls' => 2), $r[1]);
	pg_assert_same(array('topic' => '', 'shown' => 20, 'status' => '', 'more' => true, 'calls' => 3), $r[2], 'a typed word lifts the topic');
	pg_assert_same(array('topic' => 'Food', 'shown' => 8, 'status' => '', 'more' => true, 'calls' => 3), $r[3], 'the emptied field presses Food again, from the kept answer');

	$r = image_editor_openverse_steps(array($a, $a), array(
		array('kind' => 'search', 'text' => 'desk'),
		array('kind' => 'search', 'text' => ''),
	));

	pg_assert_same('Nature', $r[1]['topic'], 'no topic pressed before: the first');
	pg_assert_same(2, $r[1]['calls'], 'its answer was not kept yet: one call');
	pg_assert_same(8, $r[1]['shown']);
}

// A busy answer on the first page: showing the mode again asks again (one
// call, or none when the answer is kept by then), never the stale state.
function test_image_editor_openverse_open_after_busy()
{
	$a = array('pages' => 3, 'count' => 20);
	$r = image_editor_openverse_steps(array(429, $a), array(
		array('kind' => 'open'),
		array('kind' => 'open'),
		array('kind' => 'open'),
	));

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('topic' => 'Nature', 'shown' => 0, 'status' => 'openverseBusy', 'more' => false, 'calls' => 1), $r[0]);
	pg_assert_same(array('topic' => 'Nature', 'shown' => 8, 'status' => '', 'more' => true, 'calls' => 2), $r[1], 'shown again: asked again');
	pg_assert_same(2, $r[2]['calls'], 'an answered mode asks nothing when shown again');
}

// A busy next page keeps the photos shown, shows the busy state and offers
// More photos again, which asks the same page again.
function test_image_editor_openverse_more_after_busy()
{
	$a = array('pages' => 3, 'count' => 20);
	$r = image_editor_openverse_steps(array($a, 429, $a), array(
		array('kind' => 'open'),
		array('kind' => 'more'),
		array('kind' => 'more'),
		array('kind' => 'more'),
	));

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('topic' => 'Nature', 'shown' => 20, 'status' => '', 'more' => true, 'calls' => 1), $r[1], 'the rest of the answer first');
	pg_assert_same(array('topic' => 'Nature', 'shown' => 20, 'status' => 'openverseBusy', 'more' => true, 'calls' => 2), $r[2], 'the photos stay, More photos too');
	pg_assert_same(array('topic' => 'Nature', 'shown' => 40, 'status' => '', 'more' => true, 'calls' => 3), $r[3], 'pressed again: page two');
}
