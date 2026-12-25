<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Artifact Canvas's free photos: the site's answers to a
 * search and a pick, the answer read into records, the picture layer a
 * picked photo becomes with its credit, the credit read back from a layer,
 * the Photos mode's states and the part's wiring (run under Node).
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

// A photo of the site's answer, for the scripts below.
function image_editor_openverse_row($over = array())
{
	return $over + array(
		'id' => 'pixabay:12', 'source' => 'pixabay', 'sourceName' => 'Pixabay', 'title' => 'Red cup', 'creator' => 'Ada Lens', 'creatorUrl' => 'https://a.test/ada',
		'license' => 'pixabay', 'licenseUrl' => 'https://a.test/l', 'licenseName' => 'Pixabay Content License', 'page' => 'https://a.test/1', 'thumb' => 'https://a.test/t.jpg',
		'full' => '', 'width' => 4000, 'height' => 3000, 'keep' => 'copy', 'creditRequired' => false,
	);
}

// The Photos mode's topics are asked in English; eight photos are shown.
function test_image_editor_openverse_topics()
{
	$r = image_editor_openverse_node('console.log(JSON.stringify({ topics: M.OPENVERSE_TOPICS, count: M.OPENVERSE_EXAMPLES }));');

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('Nature', 'Office', 'Food', 'City'), $r['topics']);
	pg_assert_same(8, $r['count']);
}

// The site's answer to a search: the photos in the order they came, more
// than twenty too, the picture's address only with a photo shown from
// there; Unsplash's left out for a site with its own key; a failed search
// says so.
function test_image_editor_openverse_search_answer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');

	$copy = image_editor_openverse_row(array('full' => 'https://cdn.pixabay.com/a.jpg'));
	$link = image_editor_openverse_row(array('id' => 'unsplash:ab', 'source' => 'unsplash', 'keep' => 'link', 'full' => 'https://images.unsplash.com/a', 'creditRequired' => true));
	$keyless = array('id' => '4bc43a04-ef46-4544-a0c1-63c63f56e276', 'title' => 'Fern', 'creator' => 'Ada', 'creatorUrl' => '', 'license' => 'cc0', 'licenseUrl' => '', 'page' => '',
		'thumb' => 'https://api.openverse.org/t', 'full' => 'https://api.openverse.org/f', 'width' => 8, 'height' => 6);
	$found = array('error' => '', 'photos' => array_merge(array($link, $copy, $keyless), array_fill(0, 27, $copy)), 'more' => true);

	list($answer, $status) = pg_image_editor_free_photos_answer($found, false);
	pg_assert_same(array('success', 200, true, 30), array($answer['status'], $status, $answer['more'], count($answer['photos'])));
	pg_assert_same(array('unsplash:ab', 'pixabay:12', '4bc43a04-ef46-4544-a0c1-63c63f56e276'), array_column(array_slice($answer['photos'], 0, 3), 'id'), 'in the order they came');
	pg_assert_same(array('https://images.unsplash.com/a', 'link', true), array($answer['photos'][0]['full'], $answer['photos'][0]['keep'], $answer['photos'][0]['creditRequired']));
	pg_assert_same(false, isset($answer['photos'][1]['full']), 'a copied photo comes through the site');
	pg_assert_same(array('openverse', 'Openverse', 'copy', false), array($answer['photos'][2]['source'], $answer['photos'][2]['sourceName'], $answer['photos'][2]['keep'], isset($answer['photos'][2]['full'])));

	$keyed = pg_image_editor_free_photos_answer($found, true);
	pg_assert_same(29, count($keyed[0]['photos']), 'the site\'s own key shows Unsplash');

	foreach (array('busy', 'down') as $error) {
		$refused = pg_image_editor_free_photos_answer(array('error' => $error, 'photos' => array(), 'more' => false), false);
		pg_assert_same('error', $refused[0]['status']);
		pg_assert_contains('cannot be searched for now', $refused[0]['message']);
	}

	// A person picks, and the browser names an id, never an address.
	pg_assert_contains("'person')", pg_test_function_source('pg_image_editor_action_free_photos'));
	$pick = pg_test_function_source('pg_image_editor_action_free_photo');
	pg_assert_contains("pg_photo_route_id(\$request['id']", $pick);
	pg_assert_same(1, preg_match_all('/\$request\[/', $pick), 'nothing else is read from the request');
}

// An answer is kept for the session by word and page, so opening the mode
// again asks nothing: read back it gives the same records; a record changed
// in the store so that it is none is dropped, and a store that throws keeps
// nothing.
function test_image_editor_openverse_kept_answer()
{
	$r = image_editor_openverse_node(
		'var data = {}, store = { getItem: function (k) { return data.hasOwnProperty(k) ? data[k] : null; }, setItem: function (k, v) { data[k] = String(v); } };'
		. 'var broken = { getItem: function () { throw new Error("x"); }, setItem: function () { throw new Error("x"); } };'
		. 'var row = ' . json_encode(image_editor_openverse_row()) . ', list = M.openverseList({ more: true, photos: [row] });'
		. 'var before = M.openverseKept(store, "Nature", 1);'
		. 'M.openverseKeep(store, " Nature ", 1, list);'
		. 'var keys = Object.keys(data), same = M.openverseKept(store, "nature", 1), other = M.openverseKept(store, "nature", 2);'
		. 'var raw = JSON.parse(data[keys[0]]); raw.photos[0].full = "https://evil.test/f.jpg"; raw.photos.push(Object.assign({}, row, { id: "a b" }), Object.assign({}, row, { thumb: "javascript:x" })); data[keys[0]] = JSON.stringify(raw);'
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
	pg_assert_same(array('pgie-photos:nature:1'), $r['keys'], 'kept by word and page');
	pg_assert_same($r['list'], $r['same'], 'the kept answer reads back as asked');
	pg_assert_same(null, $r['other'], 'another page is asked');
	pg_assert_same(1, count($r['tampered']['photos']), 'a record that is no longer one is dropped');
	pg_assert_same('', $r['tampered']['photos'][0]['full'], 'an address put in is not read');
	pg_assert_same(true, $r['tampered']['more']);
	pg_assert_same(null, $r['junk']);
	pg_assert_same(null, $r['broken']);
}

// The site's answer becomes records in the order it came: links are kept
// only over https, the picture's address only for a photo shown from
// Unsplash's own host, and a photo without an id, a preview or a known way
// of keeping it is left out.
function test_image_editor_openverse_list()
{
	$r = image_editor_openverse_node(
		'var ok = ' . json_encode(image_editor_openverse_row()) . ', more = function (over) { return Object.assign({}, ok, over); };'
		. 'var link = more({ id: "unsplash:ab", source: "unsplash", keep: "link", full: "https://images.unsplash.com/a", creditRequired: true });'
		. 'console.log(JSON.stringify({ list: M.openverseList({ more: true, photos: [link, ok, more({ id: "" }), more({ thumb: "http://a.test/t" }), more({ keep: "rent" }), null,'
		. ' more({ creatorUrl: "javascript:alert(1)", full: "https://a.test/f.jpg" }), more({ keep: "link", full: "https://a.test/f.jpg" })] }),'
		. ' last: M.openverseList({ more: false, photos: [] }), junk: M.openverseList(null) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	$photos = $r['list']['photos'];
	pg_assert_same(true, $r['list']['more']);
	pg_assert_same(4, count($photos));
	pg_assert_same(array('unsplash:ab', 'https://images.unsplash.com/a', true), array($photos[0]['id'], $photos[0]['full'], $photos[0]['creditRequired']));
	$row = image_editor_openverse_row();
	ksort($row);
	ksort($photos[1]);
	pg_assert_same($row, $photos[1]);
	pg_assert_same(array('', ''), array($photos[2]['creatorUrl'], $photos[2]['full']));
	pg_assert_same('', $photos[3]['full'], 'another host is no address of a shown photo');
	pg_assert_same(array('photos' => array(), 'more' => false), $r['last']);
	pg_assert_same(array('photos' => array(), 'more' => false), $r['junk']);
}

// A photo shown from its own address becomes a layer that keeps it, with
// the credit of a photo From Unsplash and nothing to save as a file.
function test_image_editor_openverse_link_layer()
{
	$r = image_editor_openverse_node(
		'var info = ' . json_encode(image_editor_openverse_row(array('id' => 'unsplash:ab', 'source' => 'unsplash', 'keep' => 'link', 'creatorUrl' => 'https://unsplash.com/@ada', 'page' => 'https://unsplash.com/photos/ab'))) . ';'
		. 'var src = "https://images.unsplash.com/a", vr = { x: 0, y: 0, w: 1000, h: 1000 };'
		. 'var l = M.openverseLayer(info, src, 1000, 1500, vr), odd = M.openverseLayer(Object.assign({}, info, { page: "https://a.test/x" }), src, 10, 10, vr);'
		. 'console.log(JSON.stringify({ l: l, shown: M.pictureCredit(l), odd: M.pictureCredit(odd), nameless: M.openverseLayer(Object.assign({}, info, { creator: "" }), src, 10, 10, vr),'
		. ' other: M.openverseLayer(info, "https://a.test/a.jpg", 10, 10, vr) }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('image', 'https://images.unsplash.com/a', false), array($r['l']['type'], $r['l']['src'], isset($r['l']['fileName'])));
	pg_assert_same(array(300, 200, 400, 600), array($r['l']['x'], $r['l']['y'], $r['l']['w'], $r['l']['h']));
	pg_assert_same(array('Ada Lens', 'https://unsplash.com/@ada', 'https://unsplash.com/photos/ab'), array($r['shown']['name'], $r['shown']['profile'], $r['shown']['page']));
	pg_assert_same('https://unsplash.com', $r['odd']['page'], 'a link elsewhere leads to Unsplash');
	pg_assert_same(array(null, null), array($r['nameless'], $r['other']));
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

// The part is listed, labelled and bundled after Unsplash's, and asks no
// photo source itself: its pixels come from the site, for the assistant's
// photo as for a pick.
function test_image_editor_openverse_part()
{
	pg_assert_true(in_array('openverse', pg_image_editor_parts(), true), 'the part is listed');

	$strings = pg_image_editor_strings_openverse();

	foreach (array('openverseImport', 'openverseFind', 'openverseNote', 'openverseNone', 'openverseError', 'openverseMade', 'openverseMore', 'openverseCredit',
		'openverseCc0', 'openversePdm', 'openversePage', 'openverseUnknown', 'openversePlaceError') as $key) {
		pg_assert_true(isset($strings[$key]) && ($strings[$key] !== ''), $key . ' is labelled');
	}

	pg_assert_true(strpos($strings['openverseCredit'], '{var:1}') !== false, 'the credit names the creator');

	$bundles = pg_js_bundles();
	$files = $bundles['assets/js/pg_image_editor.min.js'];
	$at = array_search('assets/js/pg_image_editor_openverse.js', $files, true);

	pg_assert_true($at !== false, 'bundled');
	pg_assert_true($at > array_search('assets/js/pg_image_editor_unsplash.js', $files, true), 'after Unsplash');

	$js = '';

	foreach (array('model', 'openverse', 'assistant') as $part) {
		$js .= file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_' . $part . '.js');
	}

	pg_assert_same(false, strpos($js, 'api.openverse.org'), 'no source is asked from the browser');
	pg_assert_contains("action: 'free_photos'", $js);
	pg_assert_contains("action: 'free_photo',", $js);
	pg_assert_contains('self.freePhoto(op.photo.id)', $js);
}

// Runs the Photos mode's changes through the model on a state, a kept store
// and a counted search that answers `answers` in turn (an object is a list,
// a string a refusal's message); prints the state's fields and the calls
// made, the word the first photo answers included.
function image_editor_openverse_steps($answers, $changes)
{
	return image_editor_openverse_node(
		'var data = {}, store = { getItem: function (k) { return data.hasOwnProperty(k) ? data[k] : null; }, setItem: function (k, v) { data[k] = String(v); } };'
		. 'var answers = ' . json_encode($answers) . ', calls = 0, row = ' . json_encode(image_editor_openverse_row()) . ';'
		. 'var st = { search: "", topic: "", before: "", page: 1, wanted: 1, photos: [], limit: 0, more: false, status: "", message: "", started: false };'
		. 'var set = function (f) { Object.keys(f).forEach(function (k) { st[k] = f[k]; }); };'
		. 'var load = function (page) { var q = st.topic || st.search.trim(), kept = M.openverseKept(store, q, page), a, list;'
		. ' if (kept) { set(M.openverseAnswered(st, page, kept)); return; }'
		. ' set(M.openverseAsked(page)); calls++; a = answers.shift();'
		. ' if (typeof a === "string") { set(M.openverseRefused(a)); return; }'
		. ' list = M.openverseList({ more: a.pages > page, photos: Array.apply(null, Array(a.count)).map(function (x, i) { return Object.assign({}, row, { id: "pixabay:" + (page * 100 + i), title: q }); }) });'
		. ' M.openverseKeep(store, q, page, list); set(M.openverseAnswered(st, page, list)); };'
		. 'var out = ' . json_encode($changes) . '.map(function (c) { var next = M.openverseStep(st, c), page = next.load; delete next.load; set(next); if (page) { load(page); }'
		. ' return { topic: st.topic, of: st.photos.length ? st.photos[0].title : "", shown: st.photos.slice(0, st.limit).length, status: st.status, more: M.openverseMoreOffered(st), calls: calls }; });'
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
	pg_assert_same(array('topic' => 'Nature', 'of' => 'Nature', 'shown' => 8, 'status' => '', 'more' => true, 'calls' => 1), $r[0], 'the first opening shows the examples');
	pg_assert_same(array('topic' => 'Food', 'of' => 'Food', 'shown' => 8, 'status' => '', 'more' => true, 'calls' => 2), $r[1]);
	pg_assert_same(array('topic' => '', 'of' => 'red cup', 'shown' => 20, 'status' => '', 'more' => true, 'calls' => 3), $r[2], 'a typed word lifts the topic');
	pg_assert_same(array('topic' => 'Food', 'of' => 'Food', 'shown' => 8, 'status' => '', 'more' => true, 'calls' => 3), $r[3], 'the emptied field presses Food again, from the kept answer');

	$r = image_editor_openverse_steps(array($a, $a), array(
		array('kind' => 'search', 'text' => 'desk'),
		array('kind' => 'search', 'text' => ''),
	));

	pg_assert_same('Nature', $r[1]['topic'], 'no topic pressed before: the first');
	pg_assert_same(2, $r[1]['calls'], 'its answer was not kept yet: one call');
	pg_assert_same(8, $r[1]['shown']);
}

// A refused search: the photos already shown stay, with no next page of
// theirs under another word; showing the mode again asks the word again,
// never the stale state.
function test_image_editor_openverse_open_after_busy()
{
	$a = array('pages' => 3, 'count' => 20);
	$r = image_editor_openverse_steps(array('held', $a, 'held', $a), array(
		array('kind' => 'open'),
		array('kind' => 'open'),
		array('kind' => 'open'),
		array('kind' => 'topic', 'word' => 'Food'),
		array('kind' => 'more'),
		array('kind' => 'more'),
		array('kind' => 'open'),
	));

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	$row = function ($topic, $of, $shown, $status, $more, $calls) {
		return array('topic' => $topic, 'of' => $of, 'shown' => $shown, 'status' => $status, 'more' => $more, 'calls' => $calls);
	};
	pg_assert_same($row('Nature', '', 0, 'openverseError', false, 1), $r[0]);
	pg_assert_same($row('Nature', 'Nature', 8, '', true, 2), $r[1], 'shown again: asked again');
	pg_assert_same(2, $r[2]['calls'], 'an answered mode asks nothing when shown again');
	pg_assert_same($row('Food', 'Nature', 8, 'openverseError', true, 3), $r[3], 'the photos shown stay');
	pg_assert_same($row('Food', 'Nature', 20, 'openverseError', false, 3), $r[4], 'the rest of them, and no next page');
	pg_assert_same(3, $r[5]['calls']);
	pg_assert_same($row('Food', 'Food', 8, '', true, 4), $r[6]);
}

// The site's words of a refusal are kept to be shown, and Openverse is
// named while one of the photos shown is its own.
function test_image_editor_openverse_words()
{
	$r = image_editor_openverse_node(
		'var own = { source: "openverse" }, other = { source: "pixabay" };'
		. 'console.log(JSON.stringify([M.openverseRefused("Sign in."), M.openverseRefused(undefined), M.openverseNamed({ photos: [other, own], limit: 2 }), M.openverseNamed({ photos: [other, own], limit: 1 }), M.openverseNamed({ photos: [], limit: 0 })]));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array(array('status' => 'openverseError', 'message' => 'Sign in.'), array('status' => 'openverseError', 'message' => ''), true, false, false), $r);
}

// A busy next page keeps the photos shown, says it was refused and offers
// More photos again, which asks the same page again.
function test_image_editor_openverse_more_after_busy()
{
	$a = array('pages' => 3, 'count' => 20);
	$r = image_editor_openverse_steps(array($a, 'held', $a), array(
		array('kind' => 'open'),
		array('kind' => 'more'),
		array('kind' => 'more'),
		array('kind' => 'more'),
	));

	if ($r === null) {
		return;
	}

	pg_assert_true(!isset($r['error']), (string) ($r['error'] ?? ''));
	pg_assert_same(array('topic' => 'Nature', 'of' => 'Nature', 'shown' => 20, 'status' => '', 'more' => true, 'calls' => 1), $r[1], 'the rest of the answer first');
	pg_assert_same(array('topic' => 'Nature', 'of' => 'Nature', 'shown' => 20, 'status' => 'openverseError', 'more' => true, 'calls' => 2), $r[2], 'the photos stay, More photos too');
	pg_assert_same(array('topic' => 'Nature', 'of' => 'Nature', 'shown' => 40, 'status' => '', 'more' => true, 'calls' => 3), $r[3], 'pressed again: page two');
}
