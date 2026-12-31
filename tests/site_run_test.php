<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the run of the "Describe it" start (the designer part
 * 'siterun', assets/js/style_designer_siterun.js): the words a page is
 * drawn from, the header's and the footer's pages, the plan paired with the
 * sketch pages, where a page starts again, the progress, and in Node a run
 * against stand-in parts (the order of the steps, the header and footer made
 * once, Stop, a refusal and "Go on"); then the wiring of the part, the
 * start and the hooks of the sketch parts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Runs $code in Node after the part is defined (as `part`) with a stand-in
 * kit, a document holding only `body` and a localStorage; `out` comes back
 * decoded, null when Node cannot run (the test is skipped).
 *
 * @param string $code
 * @return mixed
 */
function site_run_test_node($code, $reader = false)
{
	$out = array();
	$status = 0;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		echo "  (skipped: node not available)\n";
		return null;
	}

	$src = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_siterun.js');
	$prelude = <<<'JS'
function El(tag, cls) { this.tagName = tag; this.className = cls || ''; this.children = []; this.parentNode = null; this.attrs = {}; this.style = {}; this.textContent = ''; this.handlers = {}; }
Object.defineProperty(El.prototype, 'innerHTML', { get: function () { return this._html || ''; }, set: function (v) { this._html = v; this.children = []; } });
El.prototype.appendChild = function (c) { c.parentNode = this; this.children.push(c); return c; };
El.prototype.removeChild = function (c) { this.children = this.children.filter(function (x) { return x !== c; }); c.parentNode = null; };
El.prototype.setAttribute = function (k, v) { this.attrs[k] = v; };
El.prototype.addEventListener = function (k, f) { this.handlers[k] = f; };
El.prototype.querySelector = function () { return { style: {} }; };
var document = { body: new El('body') };
var store = {};
var window = { localStorage: { getItem: function (k) { return Object.prototype.hasOwnProperty.call(store, k) ? store[k] : null; }, setItem: function (k, v) { store[k] = String(v); }, removeItem: function (k) { delete store[k]; } } };
var part; var K; var StyleDesigner = { definePart: function (n, f) { part = f(K = { _sdT: function (s, v) { v = [].concat(v === undefined ? [] : v); return String(s).replace(/\{var:(\d+)\}/g, function (m, i) { return v[i - 1]; }); }, esc: function (s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); } }); } };
JS;
	// The sketch reader, as the part 'sketchbuild' loads it in the editor.
	if ($reader) {
		$prelude .= "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_sketch_reader.js');
	}
	$script = $prelude . "\n" . $src . "\nvar out;\n" . $code . "\nif (out !== undefined) console.log(JSON.stringify(out));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgsr') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	$json = json_decode(implode("\n", $out), true);
	pg_assert_true($status === 0 && $json !== null, 'Node ran the part: ' . implode("\n", $out));
	return $json;
}

/**
 * The pure parts: the words (the business cut first, at most 2,000), the
 * menus, the pairing by address, the step to start again and the percent.
 */
function test_site_run_pure()
{
	$out = site_run_test_node(<<<'JS'
var t = { page: 'Page', sections: 'Sections', header: 'Header', footer: 'Footer' };
var P = part.pure;
var page = { name: 'About us', purpose: 'Who we are.', sections: ['Our story', '  The team ', ''] };
var long = P.words(page, { name: 'Fish', what: new Array(800).join('word ') }, t);
out = {
	words: P.words(page, { name: 'Fish Co', what: 'We sell  fresh fish.' }, t),
	noBrief: P.words({ name: 'Home', sections: [] }, null, t),
	longLen: long.length <= 2000,
	longTail: long.slice(-60).indexOf('1. Our story; 2. The team; Footer') !== -1,
	longCut: long.indexOf('…') !== -1,
	menus: P.menus([{ name: 'Home', address: 'home', menu: 'main' }, { name: 'Privacy', address: 'privacy', menu: 'footer' }, { name: 'Thanks', address: 'thanks', menu: 'none' }]),
	pair: P.pair([{ address: 'home' }, { address: 'about' }, { address: 'gone' }], [{ id: 7, details: { address: 'about' } }, { id: 3, details: { address: 'home' } }, { id: 9, details: { address: 'other' } }]).map(function (x) { return [x.id, x.plan.address]; }),
	pairIndex: P.pair([{ address: 'a' }], [{ id: 1 }]).map(function (x) { return x.id; }),
	steps: [P.stepOf({ boxes: [] }, false), P.stepOf({ boxes: [1] }, false), P.stepOf({ boxes: [1] }, true)],
	pct: [P.percent(0, 4, 'draw'), P.percent(1, 4, 'build'), P.percent(3, 4, 'write'), P.percent(0, 0, 'draw')]
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same("Fish Co: We sell fresh fish.\nPage: About us. Who we are.\nSections: Header; 1. Our story; 2. The team; Footer", $out['words'], 'the words: the business, the page, its sections between header and footer');
	pg_assert_same("Page: Home\nSections: Header; Footer", $out['noBrief'], 'no brief, no purpose, no section');
	pg_assert_true($out['longLen'] && $out['longTail'] && $out['longCut'], 'a long business text is cut; the page\'s words stay whole');
	pg_assert_same(array('header' => array(array('name' => 'Home', 'address' => 'home')), 'footer' => array(array('name' => 'Home', 'address' => 'home'), array('name' => 'Privacy', 'address' => 'privacy'))), $out['menus'], 'the header: the main menu; the footer: main and footer');
	pg_assert_same(array(array(7, 'about'), array(3, 'home')), $out['pair'], 'paired by address in the sketch\'s order; an unknown address is left out');
	pg_assert_same(array(1), $out['pairIndex'], 'a sketch page without an address pairs by place');
	pg_assert_same(array('draw', 'build', 'write'), $out['steps'], 'no box: draw; drawn: build; built: write');
	pg_assert_same(array(0, 31, 94, 0), $out['pct'], 'the percent');
}

/**
 * The catalog, the blog and booking go only to the plan page that is for
 * them: named by its noun alone first, else by a name or address holding
 * it. Another page's box given such a kind, or headed by the noun alone,
 * becomes cards; a sentence and a hand-drawn box stay as they are.
 */
function test_site_run_widgets_on_their_page()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure, R = window.PGSketchReader;
var pages = [
	{ name: 'Ana sayfa', address: 'ana-sayfa' },
	{ name: 'Zeytinyağlarımız', address: 'urunler' },
	{ name: 'Sıkça sorulan sorular', address: 'sss' },
	{ name: 'Blogumuzdan', address: 'yazilar' }
];
var home = [
	{ kind: 'catalog', text: 'Öne çıkanlar', from: 'words' },
	{ kind: '', text: 'Ürünler', from: 'words' },
	{ kind: '', text: 'Ürünlerimizi inceleyin', from: 'words' },
	{ kind: 'intro', text: 'Ürünler', from: 'words' },
	{ kind: '', text: 'Ürünler' }
];
var shop = [{ kind: 'catalog', text: 'Ürünler', from: 'words' }, { kind: '', text: 'Katalog', from: 'words' }];
var homeChanged = P.keepWidgets(home, 0, P.owners(pages, R), R);
var shopChanged = P.keepWidgets(shop, 1, P.owners(pages, R), R);
out = {
	owners: P.owners(pages, R),
	exact: P.owners([{ name: 'Mağazamızdan seçmeler', address: 'secmeler' }, { name: 'Ürünler', address: 'katalog' }], R).catalog,
	none: P.owners([{ name: 'Hakkımızda', address: 'hakkimizda' }], R).catalog,
	home: home.map(function (b) { return b.kind; }),
	homeChanged: homeChanged,
	shop: shop.map(function (b) { return b.kind; }),
	shopChanged: shopChanged
};
JS
	, true);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('catalog' => 1, 'blog' => 3, 'booking' => -1), $out['owners'], 'each widget\'s page: by address, by a name holding it, none');
	pg_assert_same(1, $out['exact'], 'a page named by the noun alone comes before one whose name only holds it');
	pg_assert_same(-1, $out['none'], 'no products page: no page gets the catalog');
	pg_assert_same(array('cards', 'cards', '', 'intro', ''), $out['home'], 'on another page the catalog becomes cards; a sentence, another kind and a hand-drawn box stay');
	pg_assert_same(2, $out['homeChanged'], 'two boxes changed');
	pg_assert_same(array('catalog', ''), $out['shop'], 'the products page keeps its catalog');
	pg_assert_same(0, $out['shopChanged'], 'nothing changed on the products page');
}

/**
 * A stand-in run of two pages: draw, build, write each; the plan taken
 * from the browser; the header and footer made once and placed again; the
 * plan's title and purpose in "Page details"; the end line.
 */
function test_site_run_whole()
{
	$out = site_run_test_node(<<<'JS'
var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [], details: { address: 'home' } }, { id: 2, name: 'About', boxes: [], details: { address: 'about', title: 'Kept' } }];
var built = {};
var made = 0;
var sitesSeen = [];
var briefs = [];
var ai = {
	draw: function (h, f, words) { log.push('draw ' + f + ' ' + words.split('\n')[1]); h.page(f).boxes = [{ id: 1 }]; return Promise.resolve({ ok: true, boxes: 1 }); },
	write: function (h, f, brief) { log.push('write ' + f); briefs.push(brief); return Promise.resolve({ ok: true, written: 3 }); },
	stop: function () {}
};
var build = {
	auto: function (b, f) {
		log.push('build ' + f);
		sitesSeen.push(b.site());
		return b.shared('header', {}).then(function (hd) { return b.shared('footer', {}).then(function (ft) { log.push('refs ' + hd.props.sharedId + ' ' + ft.props.sharedId); var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' + p.id }; built['u' + p.id] = true; return { ok: true }; }); });
	}
};
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? {} : null; } }; },
	build: function () { return { site: function () { return { name: 'Site', path: '/', pages: [] }; }, shared: function (kind) { made++; log.push('make ' + kind); return Promise.resolve({ props: { sharedId: kind === 'header' ? 11 : 12, sharedName: kind } }); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function (id, name) { return { props: { sharedId: id, sharedName: name } }; },
	zoom: function (f) { log.push('zoom ' + f); },
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function (t) { log.push('say ' + t); }
};
store.pg_site_plan = JSON.stringify({ brief: { name: 'Fish', what: 'Fresh fish daily.', customers: 'Cooks', tone: 'plain', pages: ['home'], color: '#123456' }, pages: [{ name: 'Home', address: 'home', purpose: 'Welcome.', sections: ['Hero'], menu: 'main' }, { name: 'About', address: 'about', purpose: 'Our story.', sections: ['Story'], menu: 'footer' }] });
part.start(host);
setTimeout(function () {
	var card = document.body.children[0];
	out = { log: log, made: made, kept: store.pg_site_plan === undefined, details: pages.map(function (p) { return [p.details.title, p.details.description]; }), site: sitesSeen[0], briefs: briefs, card: card ? card.innerHTML.indexOf('Your site is made: 2 pages, as drafts.') !== -1 : false, running: part.running() };
	console.log(JSON.stringify(out));
}, 20);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'zoom k:1', 'draw k:1 Page: Home. Welcome.', 'build k:1', 'make header', 'make footer', 'refs 11 12', 'write k:1',
		'zoom k:2', 'draw k:2 Page: About. Our story.', 'build k:2', 'refs 11 12', 'write k:2',
		'say Your site is made: 2 pages, as drafts.',
	), $out['log'], 'each page drawn, built and written in order; the header and footer made once');
	pg_assert_same(2, $out['made'], 'two shared rows made in all');
	pg_assert_true($out['kept'], 'the plan is taken from the browser');
	pg_assert_same(array(array('Home', 'Welcome.'), array('Kept', 'Our story.')), $out['details'], 'the plan\'s name and purpose fill empty page details');
	pg_assert_same(array('name' => 'Fish', 'path' => '/', 'pages' => array(array('name' => 'Home', 'address' => 'home')), 'footer' => array(array('name' => 'Home', 'address' => 'home'), array('name' => 'About', 'address' => 'about'))), $out['site'], 'the builder gets the brief\'s name and the plan\'s menus');
	$brief = array('name' => 'Fish', 'what' => 'Fresh fish daily.', 'customers' => 'Cooks', 'tone' => 'plain');
	pg_assert_same(array($brief, $brief), $out['briefs'], 'each page\'s texts get the brief\'s name, description, customers and tone');
	pg_assert_true($out['card'] && !$out['running'], 'the end line');
}

/**
 * A page whose form could not be made a Custom Form is named on the run's
 * last line, once; a run whose forms work says nothing of them.
 */
function test_site_run_names_a_loose_form()
{
	$out = site_run_test_node(<<<'JS'
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }, { id: 2, name: 'Contact', boxes: [{ id: 1 }], details: { address: 'contact' } }];
var built = {};
var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function () { return Promise.resolve({ ok: true }); }, stop: function () {} };
var build = { auto: function (b, f) { var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' + p.id }; built['u' + p.id] = true; return Promise.resolve({ ok: true, loose: p.name === 'Contact' }); } };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? {} : null; } }; },
	build: function () { return { site: function () { return { name: 'Site', path: '/', pages: [] }; }, shared: function () { return Promise.resolve({ props: { sharedId: 1, sharedName: 'x' } }); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function (id, name) { return { props: { sharedId: id, sharedName: name } }; },
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function () {}
};
part.start(host, { brief: { name: 'Fish' }, pages: [{ name: 'Home', address: 'home', sections: ['Hero'], menu: 'main' }, { name: 'Contact', address: 'contact', sections: ['Form'], menu: 'main' }] });
setTimeout(function () {
	var html = document.body.children[0].innerHTML;
	out = {
		line: html.indexOf('Save keeps them; Publish puts them on the site. The form on Contact saves and sends nothing yet: put a Custom Form widget in its place.') !== -1,
		once: html.split('The form on').length === 2
	};
	console.log(JSON.stringify(out));
}, 20);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_true($out['line'], 'the last line names the page whose form saves and sends nothing');
	pg_assert_true($out['once'], 'the sentence comes once');
	pg_assert_contains('Save keeps them; Publish puts them on the site.\') + forms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_siterun.js')), 'a run whose forms work keeps its line');
}

/**
 * The Assistant tab's run: the plan is handed over (one waiting in the
 * browser stays), the line stands in the tab's place while the host gives
 * one and moves on place(), a second start while
 * one runs is refused, and a start after the end takes the old line away.
 */
function test_site_run_from_the_tab()
{
	$out = site_run_test_node(<<<'JS'
var pages = [{ id: 5, name: 'Home', boxes: [], details: { address: 'home' } }];
var built = {};
var gate = null;
var ai = {
	draw: function (h, f) { h.page(f).boxes = [{ id: 1 }]; return new Promise(function (r) { gate = r; }); },
	write: function () { return Promise.resolve({ ok: true }); },
	stop: function () {}
};
var build = { auto: function (b, f) { var p = pages[0]; p.built = { uid: 'u5' }; built.u5 = true; return Promise.resolve({ ok: true }); } };
var slot = new El('div', 'sd-ai-site');
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? {} : null; } }; },
	build: function () { return { site: function () { return { name: 'Site', path: '/', pages: [] }; }, shared: function () { return Promise.resolve({ props: { sharedId: 1, sharedName: 'x' } }); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function (id, name) { return { props: { sharedId: id, sharedName: name } }; },
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function () {},
	where: function () { return inTab ? slot : null; }
};
var inTab = true;
store.pg_site_plan = '{"pages":[{"name":"Other"}]}';
var plan = { brief: { name: 'Fish' }, pages: [{ name: 'Home', address: 'home', purpose: 'Welcome.', sections: ['Hero'], menu: 'main' }] };
var first = part.start(host, plan);
var second = part.start(host, plan);
setTimeout(function () {
	var running = { inSlot: slot.children.length === 1 && slot.children[0].className === 'sd-sr sd-sr-in', body: document.body.children.length };
	var line = slot.children[0];
	inTab = false;
	part.place();
	running.moved = line.parentNode === document.body && line.className === 'sd-sr';
	inTab = true;
	part.place();
	running.back = line.parentNode === slot && line.className === 'sd-sr sd-sr-in';
	gate({ ok: true, boxes: 1 });
	setTimeout(function () {
		var ended = slot.children[0];
		var endedIn = ended && ended.className === 'sd-sr sd-sr-in sd-sr-end';
		pages = [{ id: 6, name: 'About', boxes: [{ id: 1 }], details: { address: 'about' } }];
		var third = part.start(host, { brief: {}, pages: [{ name: 'About', address: 'about', sections: ['A'], menu: 'main' }] });
		out = { first: first, second: second, running: running, endedIn: endedIn, third: third, oldGone: ended.parentNode === null, kept: store.pg_site_plan, none: part.start(host, { pages: [] }) };
		console.log(JSON.stringify(out));
	}, 20);
}, 20);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_true($out['first'] && !$out['second'], 'started once; a second start while it runs is refused');
	pg_assert_same(array('inSlot' => true, 'body' => 0, 'moved' => true, 'back' => true), $out['running'], 'the line stands in the tab while it is in sight, else at the foot of the screen');
	pg_assert_true($out['endedIn'], 'the end line stays in the tab');
	pg_assert_true($out['third'] && $out['oldGone'], 'a new start after the end takes the old line away');
	pg_assert_same('{"pages":[{"name":"Other"}]}', $out['kept'], 'a plan waiting in the browser is not taken');
	pg_assert_same(false, $out['none'], 'no second start while the new run goes');
}

/**
 * A refused request ends the run with its reason and keeps what is made;
 * "Try again" goes on from the page; Stop ends a run as stopped; no plan
 * or Pinegrap AI off makes nothing.
 */
function test_site_run_refused_stopped()
{
	$out = site_run_test_node(<<<'JS'
var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [], details: { address: 'home' } }, { id: 2, name: 'About', boxes: [], details: { address: 'about' } }];
var refuse = true;
var stopWrite = null;
var ai = {
	draw: function (h, f) {
		log.push('draw ' + f);
		if (f === 'k:2' && refuse) return Promise.resolve({ ok: false, message: 'This site has used its drafts for today.' });
		h.page(f).boxes = [{ id: 1 }];
		return Promise.resolve({ ok: true });
	},
	write: function (h, f) { log.push('write ' + f); if (stopWrite) return new Promise(function (r) { stopWrite = r; }); return Promise.resolve({ ok: true }); },
	stop: function () { log.push('stop'); if (typeof stopWrite === 'function') stopWrite({ stopped: true, written: 1 }); }
};
var build = { auto: function (b, f) { log.push('build ' + f); var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' }; return Promise.resolve({ ok: true }); } };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function () { return null; } }; },
	build: function () { return { site: function () { return {}; }, shared: function () { return Promise.resolve(null); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function (t) { log.push('say ' + t); }
};
function acts(card) { var a = card.children.filter(function (c) { return c.className === 'sd-sr-acts'; })[0]; return a ? a.children : []; }
store.pg_site_plan = JSON.stringify({ brief: {}, pages: [{ name: 'Home', address: 'home', sections: ['A'], menu: 'main' }, { name: 'About', address: 'about', sections: ['B'], menu: 'main' }] });
part.start(host);
var res = {};
setTimeout(function () {
	var card = document.body.children[0];
	res.refused = { title: card.innerHTML.indexOf('This site has used its drafts for today.') !== -1, kept: card.innerHTML.indexOf('1 page is made; the others wait as sketches.') !== -1, acts: acts(card).map(function (b) { return b.textContent; }) };
	refuse = false;
	stopWrite = true;
	acts(card)[0].handlers.click({ stopPropagation: function () {} });
	setTimeout(function () {
		res.waiting = part.running();
		part.stop();
		setTimeout(function () {
			var c2 = document.body.children[0];
			res.stopped = { title: c2.innerHTML.indexOf('Stopped.') !== -1, acts: acts(c2).map(function (b) { return b.textContent; }) };
			res.log = log;
			// Nothing in the browser: nothing runs.
			var before = log.length;
			part.start(host);
			res.again = log.length === before;
			console.log(JSON.stringify(res));
		}, 10);
	}, 10);
}, 10);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('title' => true, 'kept' => true, 'acts' => array('Try again', 'Close')), $out['refused'], 'a refusal: its reason, the pages made, Try again and Close');
	pg_assert_true($out['waiting'], 'Try again runs on from the refused page');
	pg_assert_same(array('title' => true, 'acts' => array('Go on', 'Close')), $out['stopped'], 'Stop: stopped, Go on and Close');
	pg_assert_same(array('draw k:1', 'build k:1', 'write k:1', 'draw k:2', 'say This site has used its drafts for today.', 'draw k:2', 'build k:2', 'write k:2', 'stop', 'say Stopped.'), $out['log'], 'the steps: refused at the second page, again from there, stopped while writing');
	pg_assert_true($out['again'], 'the run does not start twice');
}

/**
 * Stop while a page is being built: the build cannot be called back, so it
 * still counts once it lands, and "Go on" waits for it instead of asking
 * for a second build (which the busy builder refuses as a failure).
 */
function test_site_run_stop_while_building()
{
	$out = site_run_test_node(<<<'JS'
var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }];
var built = {};
var busy = false;
var land = null;
var ai = {
	draw: function (h, f) { log.push('draw ' + f); return Promise.resolve({ ok: true }); },
	write: function (h, f) { log.push('write ' + f); return Promise.resolve({ ok: true, written: 1 }); },
	stop: function () { log.push('stop ai'); }
};
var build = {
	auto: function (b, f) {
		if (busy) { log.push('busy ' + f); return Promise.resolve({ ok: false }); }
		log.push('build ' + f);
		busy = true;
		return new Promise(function (r) { land = function () { busy = false; pages[0].built = { uid: 'u1' }; built.u1 = true; r({ ok: true, uid: 'u1' }); }; });
	}
};
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? {} : null; } }; },
	build: function () { return { site: function () { return {}; }, shared: function () { return Promise.resolve(null); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function (t) { log.push('say ' + t); }
};
function acts(card) { var a = card.children.filter(function (c) { return c.className === 'sd-sr-acts'; })[0]; return a ? a.children : []; }
store.pg_site_plan = JSON.stringify({ brief: {}, pages: [{ name: 'Home', address: 'home', sections: ['A'], menu: 'main' }] });
part.start(host);
var res = {};
setTimeout(function () {
	part.stop();
	var card = document.body.children[0];
	res.stopped = card.innerHTML.indexOf('Stopped.') !== -1;
	land();
	setTimeout(function () {
		res.counted = document.body.children[0].innerHTML.indexOf('1 page is made') !== -1;
		console.log(JSON.stringify(res));
	}, 10);
}, 10);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_true($out['stopped'], 'Stop while building: stopped at once');
	pg_assert_true($out['counted'], 'the build that lands after Stop counts as a page made');
}

/**
 * "Go on" right after Stop, with the build still under way, waits for it:
 * no second build, no failure, and the run goes on to the texts.
 */
function test_site_run_go_on_waits_for_the_build()
{
	$out = site_run_test_node(<<<'JS'
var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }];
var built = {};
var busy = false;
var land = null;
var ai = {
	draw: function (h, f) { log.push('draw ' + f); return Promise.resolve({ ok: true }); },
	write: function (h, f) { log.push('write ' + f); return Promise.resolve({ ok: true, written: 1 }); },
	stop: function () {}
};
var build = {
	auto: function (b, f) {
		if (busy) { log.push('busy ' + f); return Promise.resolve({ ok: false }); }
		log.push('build ' + f);
		busy = true;
		return new Promise(function (r) { land = function () { busy = false; pages[0].built = { uid: 'u1' }; built.u1 = true; r({ ok: true, uid: 'u1' }); }; });
	}
};
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? {} : null; } }; },
	build: function () { return { site: function () { return {}; }, shared: function () { return Promise.resolve(null); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function (t) { log.push('say ' + t); }
};
function acts(card) { var a = card.children.filter(function (c) { return c.className === 'sd-sr-acts'; })[0]; return a ? a.children : []; }
store.pg_site_plan = JSON.stringify({ brief: {}, pages: [{ name: 'Home', address: 'home', sections: ['A'], menu: 'main' }] });
part.start(host);
setTimeout(function () {
	part.stop();
	acts(document.body.children[0])[0].handlers.click({ stopPropagation: function () {} });
	setTimeout(function () {
		var running = part.running();
		land();
		setTimeout(function () {
			var card = document.body.children[0];
			console.log(JSON.stringify({ running: running, log: log, made: card.innerHTML.indexOf('Your site is made: 1 page, as a draft.') !== -1 }));
		}, 10);
	}, 10);
}, 10);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_true($out['running'], 'Go on: the run waits for the build under way');
	pg_assert_same(array('build k:1', 'say Stopped.', 'write k:1', 'say Your site is made: 1 page, as a draft.'), $out['log'], 'one build, then the texts');
	pg_assert_true($out['made'], 'the page counts as made');
}

/**
 * The wiring: the part's file, the start's flag, the core's hook and host,
 * the hooks of "Describe the page" / "Write the texts" and "Build the page".
 */
function test_site_run_wiring()
{
	$part = include PG_FUNCTIONS_DIR . '/includes/designer_parts/siterun.php';
	pg_assert_same(array('sources' => array('assets/js/style_designer_siterun.js'), 'when' => 'designer'), $part, 'the part: one file, designers only');

	$add = file_get_contents(PG_FUNCTIONS_DIR . '/add_system_style.php');
	pg_assert_true(strpos($add, "'site_run'       => (\$start === 'describe')") !== false, '?start=describe asks for the run');
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_true(strpos($screen, "'siteRun'       => !empty(\$ctx['site_run'])") !== false, 'the editor is told');

	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($core, "_sdPartCall('siterun', 'start', [_sdSiteRunHost()])") !== false, 'the core starts the part');
	pg_assert_true((bool) preg_match('/if \(item\) _sdProtoZoomTo\(item\.id\);\s*_sdSiteRun\(\);/', $core), 'once the sketch is shown');

	$ai = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_sketchai.js');
	pg_assert_true(strpos($ai, 'draw: function (h, frameId, text)') !== false && strpos($ai, 'write: function (h, frameId, brief)') !== false, 'the AI part answers the run, the brief with the texts');
	$build = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_sketchbuild.js');
	pg_assert_true(strpos($build, 'auto: auto,') !== false, 'the build part builds without the list to check');
	pg_assert_true(strpos($build, 'host = pinned || h; fill(') !== false, 'a redraw keeps the run\'s host while a page is built (else a header and footer a page)');
}

/**
 * Free photos (SC6 of plan site-complete): the built page's marked bands
 * and their sample pictures, the request, the photos placed (in turn when
 * fewer came) and the marks taken away; in a run the photos come between
 * the build and the texts, the ids used are skipped on the next page, and
 * a page that found none is named on the last line.
 */
function test_site_run_free_photos()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure;
function img(src) { return { type: 'content', props: { contentType: 'image', src: src, alt: 'Picture' }, children: [] }; }
function tree() {
	return { children: [
		{ type: 'semantic', props: { _sketchPhoto: 'olive grove' }, children: [img('https://picsum.photos/seed/sk1-1/800/600'), img('https://example.com/own.jpg'), img('https://picsum.photos/seed/sk1-2/800/600')] },
		{ type: 'semantic', props: { _sketchPhoto: 'farm', _attrs: [{ name: 'style', value: 'min-height: 420px; background-image: url(https://picsum.photos/seed/sk2-1/1600/900); background-size: cover' }] }, children: [] },
		{ type: 'semantic', props: { _sketchPhoto: 'nothing here' }, children: [] },
		{ type: 'semantic', props: {}, children: [img('https://picsum.photos/seed/sk4-1/800/600')] }
	] };
}
var t = tree();
var spots = P.photoSpots(t);
var ask = P.photoAsk(spots, ['a', 'b']);
var got = P.photoFill(spots, [[{ id: 'x1', url: '/olive.jpg', alt: 'Olive grove' }], [{ id: 'x2', url: '/farm (1).jpg', alt: '' }], []]);
var ft = { props: { _sketch: { secs: { 7: { fp: 'old' }, 8: { fp: 'keep' } } } }, children: [{ type: 'semantic', props: { _sketchId: 7, _sketchPhoto: 'x' }, children: [img('https://picsum.photos/1/1')] }, { type: 'semantic', props: { _sketchId: 8 }, children: [] }] };
var fs = P.photoSpots(ft);
P.photoFill(fs, [[{ id: 'f', url: '/f.jpg' }]]);
P.photoFp(ft, fs, function (n) { return 'fp:' + n.children[0].props.src + ':' + (n.props._sketchPhoto === undefined); });
var t2 = tree();
var s2 = P.photoSpots(t2);
var none = P.photoFill(s2, null);

var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }, { id: 2, name: 'About', boxes: [{ id: 1 }], details: { address: 'about' } }];
var trees = { u1: tree(), u2: tree() };
var built = {};
var asked = [];
var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function (h, f) { log.push('write ' + f); return Promise.resolve({ ok: true }); }, stop: function () {} };
var build = { auto: function (b, f) { log.push('build ' + f); var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' + p.id }; built['u' + p.id] = true; return Promise.resolve({ ok: true }); } };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? { uid: uid } : null; }, treeOf: function (p) { return trees[p.uid]; }, drawPage: function (p) { log.push('draw ' + p.uid); } }; },
	build: function () { return { site: function () { return { name: 'S', path: '/', pages: [] }; }, shared: function () { return Promise.resolve(null); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	zoom: function () {},
	photos: function (a) { log.push('photos'); asked.push(a); return Promise.resolve(asked.length === 1 ? { status: 'success', photos: [[{ id: 'p1', url: '/a.jpg' }, { id: 'p2', url: '/b.jpg' }], [{ id: 'p3', url: '/c.jpg' }], []] } : { status: 'error', message: 'down' }); },
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function () {}
};
part.start(host, { pages: [{ name: 'Home', address: 'home', menu: 'main' }, { name: 'About', address: 'about', menu: 'main' }] });
setTimeout(function () {
	var card = document.body.children[0];
	var line = card ? card.innerHTML : '';
	console.log(JSON.stringify({
		spots: spots.map(function (s) { return [s.q, s.slots.length]; }),
		ask: ask,
		srcs: t.children[0].children.map(function (c) { return [c.props.src, c.props.alt]; }),
		bg: t.children[1].props._attrs[0].value,
		marks: t.children.map(function (c) { return c.props._sketchPhoto === undefined; }),
		got: got,
		none: [none.missed, t2.children[0].children[0].props.src],
		fps: [ft.props._sketch.secs[7].fp, ft.props._sketch.secs[8].fp],
		log: log,
		skip: asked[1] ? asked[1].skip : null,
		u1: trees.u1.children[0].children.map(function (c) { return c.props.src; }),
		line: line.indexOf('Sample pictures stay on About: free photos cannot be searched right now. Try again later.') !== -1 && line.indexOf('no free photo was found') === -1 && line.indexOf('Home') === -1
	}));
}, 30);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('olive grove', 2), array('farm', 1), array('nothing here', 0)), $out['spots'], 'marked bands with their sample pictures, an image of its own left alone');
	pg_assert_same(array('asks' => array(array('q' => 'olive grove', 'n' => 2), array('q' => 'farm', 'n' => 1), array('q' => 'nothing here', 'n' => 0)), 'skip' => array('a', 'b')), $out['ask'], 'one ask a band, the ids used skipped');
	pg_assert_same(array(array('/olive.jpg', 'Olive grove'), array('https://example.com/own.jpg', 'Picture'), array('/olive.jpg', 'Olive grove')), $out['srcs'], 'a band with fewer photos takes them in turn');
	pg_assert_same('min-height: 420px; background-image: url(/farm%20%281%29.jpg); background-size: cover', $out['bg'], 'a background picture replaced, its address made safe for url()');
	pg_assert_same(array(true, true, true, true), $out['marks'], 'every mark taken away');
	pg_assert_same(array('used' => array('x1', 'x2'), 'missed' => 0, 'past' => 0), $out['got'], 'the ids used; a band with no picture is not missed');
	pg_assert_same(array(2, 'https://picsum.photos/seed/sk1-1/800/600'), $out['none'], 'no answer: the samples stay, the bands that asked are counted');
	pg_assert_same(array('fp:/f.jpg:true', 'keep'), $out['fps'], 'a band the photos changed keeps counting as sample: its fingerprint taken again after the mark went');
	pg_assert_same(array('build k:1', 'photos', 'draw u1', 'write k:1', 'build k:2', 'photos', 'draw u2', 'write k:2'), $out['log'], 'the photos between the build and the texts, the page drawn again');
	pg_assert_same(array('p1', 'p2', 'p3'), $out['skip'], 'the next page skips the photos used');
	pg_assert_same(array('/a.jpg', 'https://example.com/own.jpg', '/b.jpg'), $out['u1'], 'the run places the photos');
	pg_assert_true($out['line'], 'a request that failed is not told as a search that found nothing');
}

/**
 * A gallery of six pictures and a page of five marked bands (#17735): every
 * picture of a band takes the photos found in turn, the request asks no
 * more than three a band and none past the fourth, and the page of a band
 * past it is named on the last line, without the word that none was found.
 */
function test_site_run_photos_past_the_limits()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure;
function img(src) { return { type: 'content', props: { contentType: 'image', src: src, alt: 'Gallery image' }, children: [] }; }
function band(q, n) {
	var kids = [];
	for (var i = 0; i < n; i++) kids.push(img('https://picsum.photos/seed/' + q + '-' + i + '/800/600'));
	return { type: 'semantic', props: { _sketchPhoto: q }, children: kids };
}
function srcs(b) { return b.children.map(function (c) { return c.props.src; }); }
function answer(a) { return a.asks.map(function (x) { var l = []; for (var j = 0; j < x.n; j++) l.push({ id: x.q + j, url: '/' + x.q + j + '.jpg', alt: x.q + ' ' + j }); return l; }); }
function ns(a) { return a.asks.map(function (x) { return x.n; }); }

var gallery = { children: [band('g', 6)] };
var gs = P.photoSpots(gallery);
var ga = P.photoAsk(gs, []);
var gg = P.photoFill(gs, answer(ga));

var drawn = { children: [band('g', 6)] };
var ds = P.photoSpots(drawn);
var da = P.bannerTrim(P.photoAsk(ds, []));
P.photoFill(ds, P.bannerMerge(answer(da), { url: '/banner.png' }, ds.length));

var asked = [];
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }, { id: 2, name: 'Rooms', boxes: [{ id: 1 }], details: { address: 'rooms' } }];
var trees = { u1: { children: [band('g', 6)] }, u2: { children: ['a', 'b', 'c', 'd', 'e'].map(function (q) { return band(q, 1); }) } };
var built = {};
var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function () { return Promise.resolve({ ok: true }); }, stop: function () {} };
var build = { auto: function (b, f) { var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' + p.id }; built['u' + p.id] = true; return Promise.resolve({ ok: true }); } };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? { uid: uid } : null; }, treeOf: function (p) { return trees[p.uid]; }, drawPage: function () {} }; },
	build: function () { return { site: function () { return { name: 'S', path: '/', pages: [] }; }, shared: function () { return Promise.resolve(null); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	zoom: function () {},
	photos: function (a) { asked.push(ns(a)); return Promise.resolve({ status: 'success', photos: answer(a).slice(0, 4) }); },
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function () {}
};
part.start(host, { pages: [{ name: 'Home', address: 'home', menu: 'main' }, { name: 'Rooms', address: 'rooms', menu: 'main' }] });
setTimeout(function () {
	var card = document.body.children[0];
	var line = card ? card.innerHTML : '';
	console.log(JSON.stringify({
		ask: ns(ga),
		gallery: srcs(gallery.children[0]),
		got: gg,
		trimmed: ns(da),
		banner: srcs(drawn.children[0]),
		asked: asked,
		home: srcs(trees.u1.children[0]),
		rooms: trees.u2.children.map(function (b) { return srcs(b)[0]; }),
		marks: trees.u2.children.every(function (b) { return b.props._sketchPhoto === undefined; }),
		line: line.indexOf('Some sample pictures stay on Rooms: free photos are searched for the first 4 picture sections of a page.') !== -1 && line.indexOf('no free photo was found') === -1 && line.indexOf('Home') === -1
	}));
}, 30);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	$turn = array('/g0.jpg', '/g1.jpg', '/g2.jpg', '/g0.jpg', '/g1.jpg', '/g2.jpg');

	pg_assert_same(array(3), $out['ask'], 'a gallery of six asks three photos');
	pg_assert_same($turn, $out['gallery'], 'all six pictures take the photos found in turn');
	pg_assert_same(array('used' => array('g0', 'g1', 'g2'), 'missed' => 0, 'past' => 0), $out['got'], 'each id once, the band not missed');
	pg_assert_same(array(2), $out['trimmed'], 'with a banner the band asks two');
	pg_assert_same(array('/banner.png', '/g0.jpg', '/g1.jpg', '/banner.png', '/g0.jpg', '/g1.jpg'), $out['banner'], 'the banner takes its turn with the photos');
	pg_assert_same(array(array(3), array(1, 1, 1, 1, 0)), $out['asked'], 'the run asks none past the fourth band');
	pg_assert_same($turn, $out['home'], 'the run leaves no sample in the gallery');
	pg_assert_same(array('/a0.jpg', '/b0.jpg', '/c0.jpg', '/d0.jpg', 'https://picsum.photos/seed/e-0/800/600'), $out['rooms'], 'the fifth band keeps its sample');
	pg_assert_true($out['marks'], 'its mark is taken away all the same');
	pg_assert_true($out['line'], 'the last line names the page of the fifth band only');
}

/**
 * A photo search that stopped (#17736): the run asks for no more photos,
 * keeps those found before, and says so once on its last line;
 * a search that found nothing keeps its own sentence.
 */
function test_site_run_photo_search_stopped()
{
	$out = site_run_test_node(<<<'JS'
function band(q) { return { type: 'semantic', props: { _sketchPhoto: q }, children: [{ type: 'content', props: { contentType: 'image', src: 'https://picsum.photos/seed/' + q + '/800/600' }, children: [] }] }; }
function site(answers) {
	var pages = ['Home', 'Services', 'About'].map(function (n, i) { return { id: i + 1, name: n, boxes: [{ id: 1 }], details: { address: n.toLowerCase() } }; });
	var trees = {};
	var built = {};
	var got = { asked: 0, trees: trees };
	pages.forEach(function (p) { trees['u' + p.id] = { children: [band('a' + p.id), band('b' + p.id)] }; });
	var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function () { return Promise.resolve({ ok: true }); }, stop: function () {} };
	var build = { auto: function (b, f) { var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' + p.id }; built['u' + p.id] = true; return Promise.resolve({ ok: true }); } };
	got.host = {
		pages: function () { return pages; },
		page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
		name: function (p) { return p.name; },
		ai: function () { return { page: got.host.page, pageOf: function (uid) { return built[uid] ? { uid: uid } : null; }, treeOf: function (p) { return trees[p.uid]; }, drawPage: function () {} }; },
		build: function () { return { site: function () { return { name: 'S', path: '/', pages: [] }; }, shared: function () { return Promise.resolve(null); } }; },
		aiOn: function () { return true; },
		part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
		ref: function () { return null; },
		zoom: function () {},
		photos: function () { return Promise.resolve(answers[got.asked++] || answers[answers.length - 1]); },
		el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
		announce: function () {}
	};
	return got;
}
var plan = { pages: ['Home', 'Services', 'About'].map(function (n) { return { name: n, address: n.toLowerCase(), menu: 'main' }; }) };
var none = { status: 'success', photos: [[], []], stopped: '' };
var found = { status: 'success', photos: [[{ id: 'x', url: '/x.jpg' }], [{ id: 'y', url: '/y.jpg' }]], stopped: '' };
var cases = {
	busy: [{ status: 'success', photos: [[{ id: 'x', url: '/x.jpg' }], []], stopped: 'busy' }],
	down: [found, { status: 'success', photos: [[], []], stopped: 'down' }],
	other: [found, { status: 'success', photos: [[], []], stopped: 'a reason of a later version' }],
	late: [none, { status: 'success', photos: found.photos, stopped: 'busy' }],
	none: [none],
	found: [found]
};
var result = {};
(function run(names) {
	if (!names.length) { console.log(JSON.stringify(result)); return; }
	var s = site(cases[names[0]]);
	part.start(s.host, plan);
	setTimeout(function () {
		var card = document.body.children[0];
		var m = /sd-sr-line">([^<]*)</.exec(card.innerHTML);
		result[names[0]] = { asked: s.asked, line: m ? m[1].replace('Save keeps them; Publish puts them on the site. ', '').replace('Save keeps them; Publish puts them on the site.', '') : null, home: s.trees.u1.children.map(function (b) { return b.children[0].props.src; }) };
		card.children[card.children.length - 1].children.slice(-1)[0].handlers.click({ stopPropagation: function () {} });
		run(names.slice(1));
	}, 40);
})(Object.keys(cases));
JS
	. "\n");

	if ($out === null) {
		return;
	}

	$stopped = function ($pages) {
		return 'Sample pictures stay on ' . $pages . ': free photos cannot be searched right now. Try again later.';
	};

	pg_assert_same(array('asked' => 1, 'line' => $stopped('Home, Services, About'), 'home' => array('/x.jpg', 'https://picsum.photos/seed/b1/800/600')), $out['busy'], 'busy: one request in the run, one sentence, the photo found before it kept');
	pg_assert_same(array(2, $stopped('Services, About')), array($out['down']['asked'], $out['down']['line']), 'down on the second page: the first is not named, the third not asked');
	pg_assert_same(array(2, $stopped('Services, About')), array($out['other']['asked'], $out['other']['line']), 'an unknown reason reads the same');
	pg_assert_same(array(2, 'Home keeps sample pictures: no free photo was found for them. ' . $stopped('About')), array($out['late']['asked'], $out['late']['line']), 'a page searched in vain keeps its own sentence; a page filled before the refusal is not named');
	pg_assert_same(array(3, 'Home, Services, About keeps sample pictures: no free photo was found for them.'), array($out['none']['asked'], $out['none']['line']), 'nothing found: every page asks, as before');
	pg_assert_same(array(3, ''), array($out['found']['asked'], $out['found']['line']), 'photos found: no sentence');
}

/**
 * The reasons a page keeps sample pictures: a page searched in vain that
 * also has a band past the limit is named for both, one whose search stopped once.
 */
function test_site_run_photo_reasons()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure;
var ok = { status: 'success', photos: [] };
out = [
	P.photoWhy({ missed: 0, past: 0 }, ok, false),
	P.photoWhy({ missed: 1, past: 1 }, ok, false),
	P.photoWhy({ missed: 1, past: 1 }, ok, true),
	P.photoWhy({ missed: 0, past: 1 }, ok, true),
	P.photoWhy({ missed: 1, past: 0 }, null, false),
	P.photoWhy({ missed: 2, past: 0 }, { status: 'error' }, false),
	[P.photoStopped({ status: 'success', stopped: 'busy' }), P.photoStopped({ status: 'success', stopped: 'limit' }), P.photoStopped({ status: 'success', stopped: '' }), P.photoStopped(ok), P.photoStopped(null)]
];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(), array('none', 'past'), array('stopped'), array('past'), array('stopped'), array('stopped'), array(true, true, false, false, false)), $out);
}

/**
 * The check before "Site is ready" (SC7 of plan site-complete), its pure
 * parts: a renamed page's old address, the links moved to the new one, the
 * page a sample button leads to, the buttons given it, what the findings
 * leave and the last line's words; a photo's size on its picture.
 */
function test_site_run_check_pure()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure;
function link(href) { return { type: 'content', props: { contentType: 'link', text: 'x', href: href }, children: [] }; }
function btn(href) { return { type: 'component', props: { componentType: 'btn', text: 'Go', href: href }, children: [] }; }
var map = P.renames([{ from: 'contact', to: 'contact-2' }, { from: 'home', to: 'home' }, { from: '', to: 'x' }], '/site/');
var t = { children: [{ type: 'semantic', props: {}, children: [link('/site/contact'), link('/site/home'), btn('#'), btn(''), btn('/site/about'), { type: 'shared_ref', props: {}, children: [btn('#')] }] }] };
var moved = P.relink(t, map);
var given = P.buttonLinks(t, '/site/contact-2');
var plan = { pages: [{ address: 'home' }, { address: 'about' }, { address: 'contact' }], kit: { stands: { contact: 2 } } };
var img = { type: 'content', props: { contentType: 'image', src: 'https://picsum.photos/1/1' }, children: [] };
var own = { type: 'content', props: { contentType: 'image', src: 'https://picsum.photos/2/2', width: '50%' }, children: [] };
var spots = P.photoSpots({ children: [{ type: 'semantic', props: { _sketchPhoto: 'sea' }, children: [img, own] }] });
P.photoFill(spots, [[{ id: 'a', url: '/a.jpg', width: 1200, height: 800 }]]);
out = {
	map: map,
	moved: moved,
	given: given,
	hrefs: t.children[0].children.slice(0, 5).map(function (n) { return n.props.href; }),
	inShared: t.children[0].children[5].children[0].props.href,
	none: P.buttonLinks(t, ''),
	targets: [P.buttonTarget(plan, 0), P.buttonTarget(plan, 2), P.buttonTarget({ pages: [{}, {}] }, 0), P.buttonTarget({ pages: [{}] }, 0)],
	left: [P.left([{ code: 'link_broken' }, { code: 'link_empty' }, { code: 'form_no_action' }, { code: 'h1_missing' }, { code: 'sample_text' }], false), P.left([{ code: 'h1_missing' }], true)],
	line: P.reviewLine([{ name: 'About', links: 2, forms: 1, h1: 1 }, { name: 'Contact', links: 1, forms: 1, h1: 0 }, { name: 'Home', links: 0, forms: 0, h1: 0 }], ['Contact']),
	empty: P.reviewLine([{ name: 'Home', links: 0, forms: 0, h1: 0 }], []),
	sizes: [[img.props.width, img.props.height], [own.props.width, own.props.height || '']]
};
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('/site/contact' => '/site/contact-2'), $out['map'], 'only a page whose tab took another name');
	pg_assert_same(array(1, 2), array($out['moved'], $out['given']), 'one link moved, two sample buttons given an address');
	pg_assert_same(array('/site/contact-2', '/site/home', '/site/contact-2', '/site/contact-2', '/site/about'), $out['hrefs'], 'a button with its own address stays');
	pg_assert_same('#', $out['inShared'], 'never inside a shared component');
	pg_assert_same(0, $out['none'], 'no page to lead to: the buttons stay');
	pg_assert_same(array(2, 0, 1, -1), $out['targets'], 'the contact page, else the first page, else the second; never the page itself');
	pg_assert_same(array(array('links' => 2, 'forms' => 1, 'h1' => 1), array('links' => 0, 'forms' => 0, 'h1' => 0)), $out['left'], 'what is left; a fixed H1 is not');
	pg_assert_same('Check before you publish: About: 2 links lead nowhere, a form sends nothing, no H1; Contact: 1 link leads nowhere.', $out['line'], 'a page already named for its form is not named for it again');
	pg_assert_same('', $out['empty']);
	pg_assert_same(array(array(null, null), array('50%', '')), $out['sizes'], 'no size is written on a photo\'s picture, the block shapes it; a size given stays');
}

/**
 * In a run: after the kit, every made page (the plan's and the kit's)
 * goes through the Publish check; the plan pages' sample buttons lead to
 * the contact page first; what is left and the legal pages left for later
 * are on the last line; a fixed H1 is not named.
 */
function test_site_run_check_in_a_run()
{
	$out = site_run_test_node(<<<'JS'
var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }, { id: 2, name: 'Contact', boxes: [{ id: 1 }], details: { address: 'contact' } }];
var trees = {
	u1: { children: [{ type: 'semantic', props: {}, children: [{ type: 'component', props: { componentType: 'btn', text: 'Go', href: '#' }, children: [] }] }] },
	u2: { children: [{ type: 'semantic', props: {}, children: [{ type: 'component', props: { componentType: 'btn', text: 'Go', href: '#' }, children: [] }] }] }
};
var tabs = { u1: { key: 't1', page_name: 'home' }, u2: { key: 't2', page_name: 'contact' } };
var built = {};
var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function () { log.push('write'); return Promise.resolve({ ok: true }); }, stop: function () {} };
var build = { auto: function (b, f) { var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' + p.id }; built['u' + p.id] = true; return Promise.resolve({ ok: true }); } };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { pageOf: function (uid) { return built[uid] ? tabs[uid] : null; }, treeOf: function (p) { return trees[p.key === 't1' ? 'u1' : 'u2']; }, drawPage: function (p) { log.push('draw ' + p.key); } }; },
	build: function () { return { site: function () { return { name: 'S', path: '/' }; }, shared: function () { return Promise.resolve(null); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	kit: function () { log.push('kit'); return Promise.resolve({ ok: true, count: 3, keys: ['k1', 'k2', 'k3'], later: ['Cookie Policy'] }); },
	tab: function (p) { return { key: p.key, name: p.page_name, title: p.page_name }; },
	review: function (keys) {
		log.push('review ' + keys.join(','));
		return Promise.resolve([
			{ key: 't1', name: 'home', fixed: 1, found: [{ id: 'a', code: 'h1_missing' }] },
			{ key: 't2', name: 'contact', fixed: 0, found: [{ id: 'b', code: 'link_empty' }, { id: 'c', code: 'h1_missing' }] },
			{ key: 'k1', name: 'Sign in', fixed: 0, found: [] }
		]);
	},
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function (t) { log.push('say ' + t); }
};
part.start(host, { brief: { name: 'S' }, pages: [{ name: 'Home', address: 'home', menu: 'main' }, { name: 'Contact', address: 'contact', menu: 'main' }], kit: { parts: ['inbox'], pages: [], stands: { contact: 1 } } });
setTimeout(function () {
	var line = document.body.children[0].innerHTML;
	out = {
		log: log,
		hrefs: [trees.u1.children[0].children[0].props.href, trees.u2.children[0].children[0].props.href],
		line: line.indexOf('Check before you publish: Contact: 1 link leads nowhere, no H1.') !== -1 && line.indexOf('Home:') === -1,
		later: line.indexOf('Legal pages left for later: Cookie Policy.') !== -1
	};
	console.log(JSON.stringify(out));
}, 30);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('write', 'write', 'kit', 'draw t1', 'draw t2', 'review t1,t2,k1,k2,k3', 'say Your site is made: 2 pages, as drafts.'), $out['log'], 'the check after the kit, on every made page');
	pg_assert_same(array('/contact', '/home'), $out['hrefs'], 'the sample buttons lead to the contact page; on it, to the first page');
	pg_assert_true($out['line'], 'what is left is named by the page\'s name; a fixed H1 is not');
	pg_assert_true($out['later'], 'the legal pages left for later are named');
}

// The free photos reach a run: the action, its page-cache list, the host.
function test_site_run_photos_wiring()
{
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true((bool) preg_match("/case 'site_photos':\\s*require_once\\(PG_FUNCTIONS_DIR \\. '\\/includes\\/fn\\/site_photos\\.php'\\);\\s*respond\\(pg_site_photos_request\\(\\\$request, \\\$user\\)\\);/", $panel), 'the action answers the photos');
	require_once PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php';
	pg_assert_true(in_array('site_photos', pg_page_cache_panel_sub_actions()['designer']['clean'], true), 'it changes no stored page');
	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($core, "photos: function (ask) { return _pgApiPost('site_photos', ask); },") !== false, 'the run\'s host asks for them');
	pg_assert_true(strpos($core, 'review: _sdSiteRunReview,') !== false && strpos($core, "_sdPartLoad('publishcheck')") !== false, 'the run\'s check is the Publish check');
}

/**
 * The home page's banner (SC6b of plan site-complete): drawn on the
 * Artifact Canvas, it is the intro band's first picture and that band asks
 * one free photo less; refused (Pinegrap AI may not draw) or failed, the
 * band asks its free photos as before; only the first page asks, and the
 * last line says what happened.
 */
function test_site_run_banner()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure;
function img(src) { return { type: 'content', props: { contentType: 'image', src: src, alt: 'Picture' }, children: [] }; }
function tree() {
	return { children: [
		{ type: 'semantic', props: { _sketchPhoto: 'olive grove' }, children: [img('https://picsum.photos/seed/a-1/1600/900'), img('https://picsum.photos/seed/a-2/1600/900')] },
		{ type: 'semantic', props: { _sketchPhoto: 'farm' }, children: [img('https://picsum.photos/seed/b-1/800/600')] }
	] };
}
function runWith(answer) {
	var log = [];
	var asked = [];
	var drawn = [];
	var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }, { id: 2, name: 'About', boxes: [{ id: 1 }], details: { address: 'about' } }];
	var trees = { u1: tree(), u2: tree() };
	var built = {};
	var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function (h, f) { log.push('write ' + f); return Promise.resolve({ ok: true }); }, stop: function () {} };
	var build = { auto: function (b, f) { log.push('build ' + f); var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0]; p.built = { uid: 'u' + p.id }; built['u' + p.id] = true; return Promise.resolve({ ok: true }); } };
	var host = {
		pages: function () { return pages; },
		page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
		name: function (p) { return p.name; },
		ai: function () { return { page: host.page, pageOf: function (uid) { return built[uid] ? { uid: uid } : null; }, treeOf: function (p) { return trees[p.uid]; }, drawPage: function () {} }; },
		build: function () { return { site: function () { return { name: 'S', path: '/', pages: [] }; }, shared: function () { return Promise.resolve(null); } }; },
		aiOn: function () { return true; },
		part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
		ref: function () { return null; },
		zoom: function () {},
		banner: function (a) { log.push('banner'); drawn.push(a); return answer; },
		photos: function (a) { log.push('photos'); asked.push(a); return Promise.resolve({ status: 'success', photos: a.asks.map(function (x, i) { var l = []; for (var j = 0; j < x.n; j++) l.push({ id: 'p' + asked.length + i + j, url: '/p' + asked.length + i + j + '.jpg' }); return l; }) }); },
		el: function (tag, cls) { return new El(tag, cls); },
		announce: function () {}
	};
	document.body = new El('body');
	part.start(host, { brief: { name: 'Olive Farm', what: 'Olive oil from our grove.' }, pages: [{ name: 'Home', address: 'home', menu: 'main' }, { name: 'About', address: 'about', menu: 'main' }] });
	return { log: log, asked: asked, drawn: drawn, trees: trees, line: function () { var c = document.body.children[0]; return c ? c.innerHTML : ''; } };
}
var a = runWith(Promise.resolve({ status: 'success', banner: { url: '/banner-olive-grove.png', alt: 'olive grove', width: 1600, height: 900 } }));
setTimeout(function () {
	var lineA = a.line();
	var b = runWith(Promise.resolve({ status: 'error', message: 'Pinegrap AI is off.', off: true }));
	setTimeout(function () {
		var lineB = b.line();
		var c = runWith(Promise.reject(new Error('down')));
		setTimeout(function () {
			console.log(JSON.stringify({
				log: a.log,
				drawn: a.drawn,
				askedA: a.asked.map(function (x) { return x.asks.map(function (y) { return y.n; }); }),
				skipA: a.asked[1].skip,
				homeA: a.trees.u1.children[0].children.map(function (n) { return [n.props.src, n.props.alt, n.props.width || '']; }),
				lineA: lineA.indexOf('Pinegrap AI drew the banner of the home page on the Artifact Canvas; it is in the Photos folder.') !== -1,
				askedB: b.asked.map(function (x) { return x.asks.map(function (y) { return y.n; }); }),
				homeB: b.trees.u1.children[0].children.map(function (n) { return n.props.src; }),
				lineB: lineB.indexOf('The banner of the home page was not drawn on the Artifact Canvas: Pinegrap AI is off.') !== -1,
				lineC: c.line().indexOf('The banner of the home page was not drawn on the Artifact Canvas.') !== -1,
				homeC: c.trees.u1.children[0].children.map(function (n) { return n.props.src; }),
				pure: [P.bannerAsk({ q: 'sea' }, { name: 'N', what: 'W' }), P.bannerOf({ status: 'success', banner: { url: '' } }), P.bannerTrim({ asks: [{ q: 'x', n: 1 }, { q: 'y', n: 2 }] }), P.bannerMerge(null, { url: '/b.png' }, 2), P.bannerMerge([[{ url: '/x' }]], null, 1)]
			}));
		}, 40);
	}, 40);
}, 40);
JS
	. "\n");

	if ($out === null) {
		return;
	}

	pg_assert_same(array('build k:1', 'banner', 'photos', 'write k:1', 'build k:2', 'photos', 'write k:2'), $out['log'], 'the banner drawn before the photos of the first page only');
	pg_assert_same(array(array('q' => 'olive grove', 'name' => 'Olive Farm', 'about' => 'Olive oil from our grove.')), $out['drawn'], 'the banner asked from the intro band\'s words and the brief');
	pg_assert_same(array(array(1, 1), array(2, 1)), $out['askedA'], 'with a banner the intro band asks one free photo less');
	pg_assert_same(array('p100', 'p110'), $out['skipA'], 'the banner has no id to skip');
	pg_assert_same(array(array('/banner-olive-grove.png', 'olive grove', ''), array('/p100.jpg', 'Picture', '')), $out['homeA'], 'the banner is the intro band\'s first picture, a free photo the next; neither gets a size');
	pg_assert_true($out['lineA'], 'the last line says the banner was drawn');
	pg_assert_same(array(array(2, 1), array(2, 1)), $out['askedB'], 'refused: the intro band asks all its free photos');
	pg_assert_same(array('/p100.jpg', '/p101.jpg'), $out['homeB'], 'refused: the run keeps the free photos');
	pg_assert_true($out['lineB'], 'refused: the last line gives the reason');
	pg_assert_true($out['lineC'], 'failed: the last line says it was not drawn');
	pg_assert_same(array('/p100.jpg', '/p101.jpg'), $out['homeC'], 'failed: the run keeps the free photos');
	pg_assert_same(array(
		array('q' => 'sea', 'name' => 'N', 'about' => 'W'),
		null,
		array('asks' => array(array('q' => 'x', 'n' => 0), array('q' => 'y', 'n' => 2))),
		array(array(array('url' => '/b.png')), array()),
		array(array(array('url' => '/x'))),
	), $out['pure'], 'the pure parts');
}

/**
 * The capabilities of a plan in the run: the menus, the place kept for the
 * list of a page that stands for one, what came and what did not.
 */
function test_site_run_capabilities_pure()
{
	$out = site_run_test_node(<<<'JS'
var P = part.pure;
var R = window.PGSketchReader;
var plan = {
	pages: [{ name: 'Home', address: 'home' }, { name: 'Forum', address: 'forum' }],
	kit: { parts: ['account'], pages: [], stands: {} },
	capabilities: { keys: ['forum', 'booking', 'jobs'], names: { forum: 'Member posting', booking: 'Online booking', jobs: 'Jobs' }, stands: { forum: 1 }, cannot: ['Live chat'], pages: [
		{ key: 'board', cap: 'forum', name: 'Board', address: 'board' }, { key: 'new_topic', cap: 'forum', name: 'Start', address: 'start' }, { key: 'email_topic_new', cap: 'forum', name: 'Mail', address: 'mail' },
		{ key: 'book_online', cap: 'booking', name: 'Book online', address: 'book-online' }, { key: 'jobs', cap: 'jobs', name: 'Jobs', address: 'jobs' }
	] }
};
var tabs = ['tpl0a1b2c_login', 'tpl0a1b2d_board', 'tpl0a1b2d_new_topic', 'tpl0a1b2e_book_online'];
var made = P.capsMade(plan, tabs);
var kinds = function (boxes, kind) { var ok = P.spotBox(boxes, kind, R); return [ok].concat(boxes.map(function (b) { return b.kind; })); };
var spot = { props: { _siteSpot: 'forum' }, children: [] };
var tree = { children: [{ props: {}, children: [] }, spot, { props: {}, children: [] }] };
var form = { props: { form: 1 } };
var placed = { children: [{ props: {}, children: [form] }, spot] };
K.sharedCache = { 9: { tree: { type: 'root', children: [{ type: 'container', props: {}, children: [] }] } } };
P.formPlace(placed, { type: 'shared_ref', props: { sharedId: 9 } }, function (n) { return n === form; }, function (k) { return { children: k }; }, 0);
out = {
	at: [P.capAt(plan, 0), P.capAt(plan, 1), P.capAt({ pages: plan.pages, capabilities: plan.capabilities }, 1)],
	lists: [P.listAt(plan, 0), P.listAt(plan, 1), P.listAt({ pages: plan.pages, kit: { parts: ['shop'], pages: [], stands: { shop: 1, blog: 0 } } }, 1), P.listAt({ pages: plan.pages, kit: { parts: ['blog'], pages: [], stands: { blog: 0 } } }, 0)],
	menu: P.capsMenu(plan), noKit: P.capsMenu({ capabilities: plan.capabilities }),
	made: made, counted: [P.capsCounted(made), P.capsCounted(null)],
	missed: [P.capsMissed(plan, made), P.capsMissed({}, null)],
	cards: kinds([{ kind: 'intro' }, { kind: 'cards' }, { kind: 'text' }], 'blog'),
	drawn: kinds([{ kind: 'intro' }, { kind: 'cards' }, { kind: 'booking' }, { kind: 'blog' }], 'booking'),
	none: kinds([{ kind: 'intro' }, { kind: 'cta' }], 'blog'),
	entry: [P.entryAddress(plan, 1, tabs), P.entryAddress(plan, 1, []), P.entryAddress(plan, 0, tabs)],
	dropped: [P.dropSpots(tree), tree.children.length],
	placed: [placed.children[1].props.sharedId, placed.children[0].children[0] === form]
};
JS
	, true);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('', 'forum', ''), $out['at'], 'the plan page standing for the forum; none without the kit');
	pg_assert_same(array('', 'blog', 'catalog', 'blog'), $out['lists'], 'the page whose list comes with the kit, and its kind');
	pg_assert_same(array(array('name' => 'Book online', 'address' => 'book-online'), array('name' => 'Jobs', 'address' => 'jobs')), $out['menu'], 'a capability no plan page stands for is in the menu');
	pg_assert_same(array(), $out['noKit']);
	pg_assert_same(array('pages' => 4, 'made' => array('Member posting', 'Online booking'), 'missed' => array('Jobs')), $out['made'], 'the e-mail page counts with its capability');
	pg_assert_same(array('And 4 pages for what your brief asks for: Member posting, Online booking.', ''), $out['counted']);
	pg_assert_same(array('Not made: Live chat, Jobs. You can add it later in the editor.', ''), $out['missed']);
	pg_assert_same(array(true, 'intro', 'blog', 'text'), $out['cards'], 'the drawn cards give way to the list');
	pg_assert_same(array(true, 'intro', 'cards', 'booking', 'cards'), $out['drawn'], 'a list drawn is the place, and only one');
	pg_assert_same(array(false, 'intro', 'cta'), $out['none']);
	pg_assert_same(array('start', '', ''), $out['entry'], 'sample buttons lead to the form its visitors fill in');
	pg_assert_same(array(1, 2), $out['dropped'], 'a place no list came for goes');
	pg_assert_same(array(9, true), $out['placed'], 'the list goes in its place, before a form');
}

/**
 * A run with a forum: the capabilities go with the kit in one request, the
 * page keeps a place for the list, the last line counts and names.
 */
function test_site_run_capabilities_in_a_run()
{
	$out = site_run_test_node(<<<'JS'
var log = [];
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1, kind: 'intro' }], details: { address: 'home' } }, { id: 2, name: 'Forum', boxes: [{ id: 1, kind: 'cards' }], details: { address: 'forum' } }];
var tabs = {};
var placed = {};
var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function () { return Promise.resolve({ ok: true }); }, stop: function () {} };
var build = { auto: function (b, f) {
	var p = pages.filter(function (x) { return 'k:' + x.id === f; })[0];
	if (p.id === 1) placed.header = b.site().pages.map(function (x) { return x.address; });
	return b.widget(p.boxes[0].kind).then(function (node) {
		b.addPage(p, p.name, [{ type: 'component', props: { componentType: 'btn', href: '#' }, children: [] }, node, { props: { foot: 1 } }]);
		p.built = { uid: 'u' + p.id };
		return { ok: true };
	});
} };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { pageOf: function (uid) { return tabs[uid] || null; }, treeOf: function (p) { return p.tree; }, drawPage: function () {} }; },
	build: function () { return {
		site: function () { return { name: 'S', path: '/' }; }, shared: function () { return Promise.resolve(null); },
		node: function (type, props, kids) { return { type: type, props: props, children: kids }; },
		widget: function (kind) { log.push('widget ' + kind); return Promise.resolve({ type: 'shared_ref', props: { sharedId: 5 } }); },
		addPage: function (p, name, kids) { tabs['u' + p.id] = { key: 't' + p.id, page_name: p.details.address, tree: { children: kids } }; }
	}; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	kit: function (plan) {
		log.push('kit ' + plan.kit.parts.join(',') + ' + ' + plan.kit.capabilities.keys.join(','));
		log.push('say ' + document.body.children[0].innerHTML.replace(/<[^>]+>/g, '|'));
		K.sharedCache = { 77: { tree: { type: 'root', children: [{ type: 'container', props: {}, children: [] }] } } };
		part.pure.formPlace(tabs.u2.tree, { type: 'shared_ref', props: { sharedId: 77 } }, function () { return false; }, function (k) { return { wrapped: k }; }, 0);
		return Promise.resolve({ ok: true, count: 5, keys: ['tplaaaaaa_login', 'tplaaaaaa_error', 'tplbbbbbb_topic', 'tplbbbbbb_new_topic'], later: [] });
	},
	tab: function (p) { return { key: p.key, name: p.page_name, title: p.page_name }; },
	review: function (keys) { log.push('review ' + keys.join(',')); return Promise.resolve([]); },
	zoom: function () {},
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function () {}
};
part.start(host, { brief: { name: 'S' }, pages: [{ name: 'Home', address: 'home', menu: 'main' }, { name: 'Forum', address: 'forum', menu: 'main' }],
	kit: { parts: ['account'], pages: [], stands: {} },
	capabilities: { keys: ['forum', 'jobs'], names: { forum: 'Member posting', jobs: 'Jobs' }, stands: { forum: 1 }, cannot: [], pages: [
		{ key: 'topic', cap: 'forum', name: 'Topic', address: 'topic' }, { key: 'new_topic', cap: 'forum', name: 'Start', address: 'start' }, { key: 'email_topic_new', cap: 'forum', name: 'Mail', address: 'mail' }, { key: 'jobs', cap: 'jobs', name: 'Jobs', address: 'jobs' }] } });
setTimeout(function () {
	out = { log: log, header: placed.header, forum: tabs.u2.tree.children.map(function (n) { return n.props.sharedId || n.props.href || (n.props._siteSpot ? 'spot' : 'foot'); }), line: document.body.children[0].innerHTML.replace(/<[^>]+>/g, '|') };
	console.log(JSON.stringify(out));
}, 30);
JS
	, true);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('home', 'forum', 'jobs'), $out['header'], 'the menu leads to a capability no page stands for');
	pg_assert_same('widget intro', $out['log'][0], 'another page\'s widgets are the builder\'s');
	pg_assert_same('kit account + forum,jobs', $out['log'][1], 'one request, and no widget of the Forum page before it');
	pg_assert_true(strpos($out['log'][2], 'and what your brief asks for: Member posting, Jobs.') !== false, 'the work line names them');
	pg_assert_same('review t1,t2,tplaaaaaa_login,tplaaaaaa_error,tplbbbbbb_topic,tplbbbbbb_new_topic', $out['log'][3], 'the check covers their pages');
	pg_assert_same(array('/start', 77, 'foot'), $out['forum'], 'the list in its place, the sample button to the topic form');
	pg_assert_true(strpos($out['line'], 'Also 2 pages the site needs to work: sign-in, account and the like. And 3 pages for what your brief asks for: Member posting.') !== false, 'counted apart: ' . $out['line']);
	pg_assert_true(strpos($out['line'], 'Not made: Jobs. You can add it later in the editor.') !== false, 'what did not come is named');
}

/**
 * A stand-in host for the runs below: one plan page drawn already, its
 * build at once, and the requests a test holds open in `hold`.
 */
function site_run_test_held($body)
{
	return site_run_test_node(<<<'JS'
var log = [];
var hold = {};
var pages = [{ id: 1, name: 'Home', boxes: [{ id: 1 }], details: { address: 'home' } }];
var built = {};
function img(src) { return { type: 'content', props: { contentType: 'image', src: src, alt: '' }, children: [] }; }
var tree = { children: [{ type: 'semantic', props: { _sketchPhoto: 'olive grove' }, children: [img('https://picsum.photos/seed/a/800/600'), img('https://picsum.photos/seed/b/800/600')] }] };
function held(name) { return function () { log.push(name); return new Promise(function (r) { hold[name] = r; }); }; }
var ai = { draw: function () { return Promise.resolve({ ok: true }); }, write: function () { log.push('write'); return Promise.resolve({ ok: true }); }, stop: function () {} };
var build = { auto: function () { log.push('build'); pages[0].built = { uid: 'u1' }; built.u1 = true; return Promise.resolve({ ok: true }); } };
var host = {
	pages: function () { return pages; },
	page: function (f) { return pages.filter(function (p) { return 'k:' + p.id === f; })[0] || null; },
	name: function (p) { return p.name; },
	ai: function () { return { pageOf: function (uid) { return built[uid] ? { key: 't1' } : null; }, treeOf: function () { return tree; }, drawPage: function () {} }; },
	build: function () { return { site: function () { return { name: 'S', path: '/' }; }, shared: function () { return Promise.resolve(null); } }; },
	aiOn: function () { return true; },
	part: function (n) { return Promise.resolve(n === 'sketchai' ? ai : build); },
	ref: function () { return null; },
	zoom: function () {},
	tab: function (p) { return { key: p.key, name: 'home', title: 'Home' }; },
	el: function (tag, cls, text) { var e = new El(tag, cls); if (text) e.textContent = text; return e; },
	announce: function () {}
};
function line() { var c = document.body.children[0]; return c ? c.innerHTML : ''; }
function acts() { var a = document.body.children[0].children.filter(function (c) { return c.className === 'sd-sr-acts'; })[0]; return a ? a.children : []; }
function goOn() { acts()[0].handlers.click({ stopPropagation: function () {} }); }
function later(steps) { if (steps.length) setTimeout(function () { steps[0](); later(steps.slice(1)); }, 10); }
function plan(more) { return Object.assign({ brief: { name: 'S' }, pages: [{ name: 'Home', address: 'home', menu: 'main' }] }, more || {}); }
JS
	. "\n" . $body . "\n");
}

/**
 * Stop while the site's own pages are being added: their tabs still land,
 * so "Go on" takes that answer and does not ask for them a second time.
 */
function test_site_run_kit_asked_once_over_a_stop()
{
	$out = site_run_test_held(<<<'JS'
host.kit = held('kit');
var kit = { parts: ['search'], pages: [], stands: {} };
part.start(host, plan({ kit: kit }));
later([
	function () { part.stop(); goOn(); },
	function () { hold.kit({ ok: true, count: 2, keys: ['k1', 'k2'], later: ['Cookie Policy'] }); },
	function () {
		console.log(JSON.stringify({ log: log, line: line().indexOf('Also 2 pages the site needs to work') !== -1 && line().indexOf('Legal pages left for later: Cookie Policy.') !== -1 }));
	}
]);
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('build', 'write', 'kit'), $out['log'], 'one request for the site\'s own pages');
	pg_assert_true($out['line'], 'the pages that landed are counted and the later rows named');
}

// The answer that lands before "Go on" counts too, and a refused one is
// asked again by "Try again".
function test_site_run_kit_landed_while_stopped()
{
	$out = site_run_test_held(<<<'JS'
host.kit = held('kit');
part.start(host, plan({ kit: { parts: ['search'], pages: [], stands: {} } }));
later([
	function () { part.stop(); hold.kit({ ok: false, message: 'down' }); },
	function () { goOn(); },
	function () { log.push(line().indexOf('down') !== -1); goOn(); },
	function () { hold.kit({ ok: true, count: 1, keys: ['k1'] }); },
	function () { console.log(JSON.stringify({ log: log, line: line().indexOf('Also 1 page the site needs to work.') !== -1 })); }
]);
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('build', 'write', 'kit', true, 'kit'), $out['log'], 'the refusal is said, then asked again');
	pg_assert_true($out['line'], 'the second answer counts');
}

/**
 * Stop while the banner is drawn or the free photos are searched: "Go on"
 * takes the picture still on its way and fills the page's sample pictures
 * before it writes the texts, asking for neither a second time.
 */
function test_site_run_photos_go_on_after_a_stop()
{
	$out = site_run_test_held(<<<'JS'
host.banner = held('banner');
host.photos = held('photos');
part.start(host, plan());
later([
	function () { part.stop(); hold.banner({ status: 'success', banner: { url: '/banner.png', alt: 'grove', width: 1600, height: 900 } }); },
	function () { goOn(); },
	function () { part.stop(); hold.photos({ status: 'success', photos: [[{ id: 'p1', url: '/p1.jpg' }]] }); },
	function () { goOn(); },
	function () {
		console.log(JSON.stringify({ log: log, srcs: tree.children[0].children.map(function (n) { return n.props.src; }), mark: tree.children[0].props._sketchPhoto === undefined, line: line().indexOf('Pinegrap AI drew the banner') !== -1 }));
	}
]);
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('build', 'banner', 'photos', 'write'), $out['log'], 'one banner, one search, then the texts');
	pg_assert_same(array('/banner.png', '/p1.jpg'), $out['srcs'], 'the page has the banner and the photo, no sample');
	pg_assert_true($out['mark'], 'the band\'s photo words are taken away');
	pg_assert_true($out['line'], 'the last line says the banner was drawn');
}

/**
 * The last line tells what was not done: a check stopped or failed leaves
 * the pages unchecked, and no page "waits as a sketch" once all are made.
 */
function test_site_run_says_when_unchecked()
{
	$out = site_run_test_held(<<<'JS'
var SAY = 'The pages were not checked: run the Publish check before you publish.';
var res = {};
host.kit = held('kit');
host.review = held('review');
part.start(host, plan({ kit: { parts: ['search'], pages: [], stands: {} } }));
later([
	function () { part.stop(); res.stopped = [line().indexOf('1 page is made.') !== -1, line().indexOf('wait as sketches') !== -1]; goOn(); },
	function () { hold.kit({ ok: true, count: 1, keys: [] }); },
	function () { part.stop(); res.check = line().indexOf(SAY) !== -1; part.start(host, plan()); },
	function () { hold.review([{ key: 't1', name: 'home', fixed: 0, found: [] }]); },
	function () { res.clean = line().indexOf(SAY) === -1; host.review = function () { return Promise.reject(new Error('down')); }; part.start(host, plan()); },
	function () { res.failed = line().indexOf(SAY) !== -1; host.review = function () { return Promise.resolve([]); }; part.start(host, plan()); },
	function () { res.empty = line().indexOf(SAY) !== -1; console.log(JSON.stringify(res)); }
]);
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false), $out['stopped'], 'every plan page is made: none waits as a sketch');
	pg_assert_true($out['check'], 'a check stopped is said');
	pg_assert_true($out['clean'], 'a check done says nothing');
	pg_assert_true($out['failed'], 'a check that failed is said');
	pg_assert_true($out['empty'], 'a check that could not be loaded answers no page: said');
}

/**
 * A page the check got no answer for is not one without findings: the last
 * line counts it, beside what the other pages have left.
 */
function test_site_run_counts_pages_without_an_answer()
{
	$out = site_run_test_held(<<<'JS'
var res = { words: [
	part.pure.unreadLine([]),
	part.pure.unreadLine([{ name: 'Home', unread: false }, { name: 'About' }]),
	part.pure.unreadLine([{ name: 'Home', unread: true }, { name: 'About', unread: false }]),
	part.pure.unreadLine([{ name: 'Home', unread: true }, { name: 'About', unread: true }])
] };
host.review = held('review');
part.start(host, plan());
later([
	function () { hold.review([{ key: 't1', name: 'home', fixed: 0, found: [{ id: 'a', code: 'link_empty' }], unread: false }, { key: 'k1', name: 'Sign in', fixed: 0, found: [], unread: true }]); },
	function () { res.line = line(); console.log(JSON.stringify(res)); }
]);
JS
	);

	if ($out === null) {
		return;
	}

	$one = '1 page could not be checked: run the Publish check before you publish.';
	pg_assert_same(array('', '', $one, '2 pages could not be checked: run the Publish check before you publish.'), $out['words'], 'the pages without an answer are counted');
	pg_assert_true(strpos($out['line'], 'Check before you publish: Home: 1 link leads nowhere. ' . $one) !== false, 'after what the other pages have left');
	pg_assert_true(strpos($out['line'], 'The pages were not checked') === false, 'the others were checked');
}

/**
 * The run's review over the Publish check's own state and summary(): a
 * check that got no answer, or a page whose check gave up, is `unread`; an
 * answered page and one closed meanwhile are not.
 */
function test_site_run_review_marks_pages_without_an_answer()
{
	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($core, '    function _sdSiteRunReview(keys) {');
	$to = $from === false ? false : strpos($core, "\n    }\n", $from);
	pg_assert_true($to !== false, 'the review is in the core');

	$code = substr($core, $from, $to - $from + 6);
	$findings = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_publish_findings.js');
	$out = site_run_test_node($findings . "\n" . $code . "\n" . <<<'JS'
var F = PgPublishFindings;
var found = {
	clean: [],
	links: [{ id: 'l', level: 'failed', group: 'links', code: 'link_failed' }],
	both: [{ id: 'e', level: 'look', group: 'links', code: 'link_empty' }, { id: 'a', level: 'failed', group: 'a11y', code: 'audit_failed' }]
};
var _sdPartApis = { publishcheck: {
	forget: function () {},
	check: function (keys, done) { Promise.resolve().then(function () { done(keys[0]); }); },
	state: function (key) { return found[key] ? { shown: found[key], sum: F.summary(found[key]) } : { shown: [], sum: { state: 'failed' } }; },
	fix: function () { return false; }
} };
function _sdPartLoad() { return Promise.resolve(); }
function _pgPageByKey(key) { return key === 'closed' ? null : { page_name: key }; }
_sdSiteRunReview(['clean', 'links', 'both', 'gaveup', 'closed']).then(function (rows) {
	console.log(JSON.stringify(rows.map(function (r) { return [r.key, r.unread, r.found.length]; })));
});
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('clean', false, 0), array('links', true, 1), array('both', true, 2), array('gaveup', true, 0), array('closed', false, 0)), $out, 'no answer is not a clean page');
}
