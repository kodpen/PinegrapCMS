<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "From a document" form and its rows as they are drawn and pressed
 * (assets/js/pg_document_rows.js, mount()): counts of one, late answers,
 * dropped files, corrected words. Runs in Node over a small document of its
 * own; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/document_start.php');

// Runs `$code` (the body of an async function returning the answer) with the
// form mounted by `start(options)`: `box` and `foot` hold what is drawn,
// `press(el)` clicks, `rest()` lets waiting promises run. The texts are the
// form's English ones. Null without Node.
function document_rows_dom_run($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$script = <<<'JS'
var window = globalThis.window = {};
function El(tag) { this.tagName = String(tag).toUpperCase(); this.attrs = {}; this.children = []; this.parentNode = null; this.on = {}; this.dataset = {}; this.style = {}; this.value = ''; }
function Txt(text) { this.text = text; this.parentNode = null; }
var VOID = {INPUT: 1, BR: 1, IMG: 1, LINK: 1};
function decode(s) { return s.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&amp;/g, '&'); }
function parse(html) {
	var root = new El('root'), at = root, m, re = /<\/([\w-]+)>|<([\w-]+)((?:\s+[\w-]+(?:="[^"]*")?)*)\s*>|([^<]+)/g;
	while ((m = re.exec(html))) {
		if (m[1]) { at = at.parentNode; } else if (m[4]) { var x = new Txt(decode(m[4])); x.parentNode = at; at.children.push(x); } else {
			var e = new El(m[2]);
			(m[3].match(/[\w-]+(="[^"]*")?/g) || []).forEach(function (a) { var i = a.indexOf('='); e.setAttribute(i < 0 ? a : a.slice(0, i), i < 0 ? '' : decode(a.slice(i + 2, -1))); });
			at.appendChild(e);
			if (!VOID[e.tagName]) at = e;
		}
	}
	return root.children;
}
function matches(e, sel) {
	return sel.split(',').some(function (s) {
		var m = s.trim().match(/^([\w-]+)?((?:\.[\w-]+)*)(?:\[([\w-]+)(?:="([^"]*)")?\])?$/);
		return m && (!m[1] || e.tagName === m[1].toUpperCase()) && m[2].split('.').filter(Boolean).every(function (c) { return e.classList.contains(c); })
			&& (!m[3] || (e.getAttribute(m[3]) !== null && (m[4] == null || e.getAttribute(m[3]) === m[4])));
	});
}
El.prototype = {
	setAttribute: function (n, v) { this.attrs[n] = String(v); },
	getAttribute: function (n) { return n in this.attrs ? this.attrs[n] : null; },
	appendChild: function (k) { k.remove && k.parentNode && k.remove(); k.parentNode = this; this.children.push(k); return k; },
	remove: function () { var p = this.parentNode, me = this; if (p) { p.children = p.children.filter(function (x) { return x !== me; }); this.parentNode = null; } },
	insertAdjacentHTML: function (where, html) {
		var kids = parse(html), to = /^(before|after)(begin|end)$/.exec(where), inside = where === 'afterbegin' || where === 'beforeend', p = inside ? this : this.parentNode;
		var i = where === 'afterbegin' ? 0 : (where === 'beforeend' ? p.children.length : p.children.indexOf(this) + (where === 'afterend' ? 1 : 0));
		kids.forEach(function (k) { k.parentNode = p; });
		p.children.splice.apply(p.children, [i, 0].concat(kids));
	},
	querySelectorAll: function (sel) { var out = []; (function go(e) { e.children.forEach(function (k) { if (k.children) { if (matches(k, sel)) out.push(k); go(k); } }); })(this); return out; },
	querySelector: function (sel) { return this.querySelectorAll(sel)[0] || null; },
	contains: function (k) { for (; k; k = k.parentNode) { if (k === this) return true; } return false; },
	addEventListener: function (n, f) { (this.on[n] = this.on[n] || []).push(f); },
	removeEventListener: function (n, f) { this.on[n] = (this.on[n] || []).filter(function (x) { return x !== f; }); },
	focus: function () { document.activeElement = this; },
	setSelectionRange: function () {},
	fire: function (n, more) {
		var e = Object.assign({type: n, target: this, prevented: false, stopped: false, preventDefault: function () { e.prevented = true; }, stopPropagation: function () { e.stopped = true; }}, more || {});
		for (var at = this; at && !e.stopped; at = at.parentNode) { e.currentTarget = at; (at.on[n] || []).slice().forEach(function (f) { f(e); }); }
		return e;
	}
};
Object.defineProperties(El.prototype, {
	id: {get: function () { return this.getAttribute('id') || ''; }, set: function (v) { this.setAttribute('id', v); }},
	className: {get: function () { return this.getAttribute('class') || ''; }, set: function (v) { this.setAttribute('class', v); }},
	classList: {get: function () { var e = this, all = function () { return e.className.split(/\s+/).filter(Boolean); }; return {
		contains: function (c) { return all().indexOf(c) !== -1; }, add: function (c) { if (all().indexOf(c) < 0) e.className = all().concat(c).join(' '); }, remove: function (c) { e.className = all().filter(function (x) { return x !== c; }).join(' '); }}; }},
	disabled: {get: function () { return 'disabled' in this.attrs; }, set: function (v) { if (v) this.attrs.disabled = ''; else delete this.attrs.disabled; }},
	textContent: {get: function () { return this.children.map(function (k) { return k.children ? k.textContent : k.text; }).join(''); }, set: function (v) { var x = new Txt(String(v)); x.parentNode = this; this.children = [x]; }},
	innerHTML: {get: function () { return ''; }, set: function (v) { this.children.forEach(function (k) { k.parentNode = null; }); this.children = []; this.insertAdjacentHTML('beforeend', v); }}
});
var root = new El('body');
var document = globalThis.document = {activeElement: null, head: new El('head'), createElement: function (t) { return new El(t); }, querySelector: function (s) { return root.querySelector(s); },
	getElementById: function (id) { return root.querySelectorAll('[id="' + id + '"]')[0] || null; }, addEventListener: function () {}, removeEventListener: function () {}};
JS;
	foreach (array('pg_document_reader', 'pg_document_rows') as $file) {
		$script .= "\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file . '.js');
	}
	$script .= "\nvar TEXTS = " . json_encode(pg_document_start_texts()) . ";\n" . <<<'JS'
var area = root.appendChild(new El('div')), box = area.appendChild(new El('div')), foot = area.appendChild(new El('div'));
function start(o) { return window.PGDocumentRows.mount(Object.assign({box: box, foot: foot, texts: TEXTS, reader: window.PGDocumentReader, dropArea: area}, o || {})); }
function press(e) { if (!e.disabled) e.fire('click'); }
function rest() { return new Promise(function (r) { setTimeout(r, 2); }); }
function type(e, v) { e.value = v; e.fire('input'); }
function readText(text) { type(box.querySelector('textarea'), text); press(foot.querySelector('.pg-doc-read')); }
function said(sel) { return box.querySelectorAll(sel).map(function (e) { return e.textContent; }); }
function file(name) { return {name: name, size: 10}; }
function button(label, where) { return (where || box).querySelectorAll('button').filter(function (b) { return b.textContent === label || b.getAttribute('aria-label') === label; })[0]; }
JS;
	$script .= "\n(async function () {\n" . $code . "\n})().then(function (out) { console.log(JSON.stringify(out)); }, function (e) { console.log(e.stack); });";

	$file = tempnam(sys_get_temp_dir(), 'pgdocdom');
	file_put_contents($file, $script);
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	if ($status === 127) {
		return null;
	}

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), 'the rows ran in Node: ' . implode("\n", array_slice($out, 0, 6)));

	return $answer;
}

// One of a thing is told in the singular: in the rows, the head and the notes.
function test_document_rows_counts_of_one()
{
	$out = document_rows_dom_run(<<<'JS'
start({readFile: function () { return Promise.resolve({status: 'success', name: 'a.docx', text: '', cut: 'x', read: {paragraphs: 1, percent: 5}, pictures: [{n: 0}], pictures_lost: 0, paragraphs: [{style: 'h1', text: 'Spa'}]}); }});
var out = [];
readText('Hello');
out.push(said('.pg-doc-head')[0], said('.pg-doc-count')[0]);
press(foot.querySelectorAll('button')[0]);
readText('# Spa\n\nWe open daily.\n\n## Rooms\n\nTwo words');
out.push(said('.pg-doc-head')[0], said('.pg-doc-count').join());
press(foot.querySelectorAll('button')[0]);
area.fire('drop', {dataTransfer: {files: [file('a.docx')]}});
press(foot.querySelector('.pg-doc-read'));
await rest();
return out.concat(said('.alert'), said('.pg-doc-head'));
JS
	);

	if ($out === null) {
		return;
	}
	pg_assert_same(array(
		'1 sectionread from the pasted text · 1 word', '1 word',
		'2 sectionsread from the pasted text · 5 words', '1 paragraph,2 words',
		'The first paragraph, about 5%, was read', '1 picture goes to the file manager', '1 sectionread from a.docx · 0 words',
	), $out, 'counts');
}

// Every count has its singular, in Turkish and in German too.
function test_document_rows_counts_of_one_translated()
{
	$texts = pg_document_start_texts();
	$tr = pg_lang_map('tr');
	$de = pg_lang_map('de');

	pg_assert_same(array_keys($texts['counts']), array_keys($texts['one']['counts'] ?? array()), 'a singular for each count');
	foreach (array_merge($texts['one']['counts'] ?? array(), array($texts['one']['sections'] ?? '', $texts['one']['pictures'] ?? '')) as $key) {
		pg_assert_true(isset($tr[$key], $de[$key]), $key . ': translated');
	}
	pg_assert_same('{var:1} Absatz', $de[$texts['one']['counts']['paragraphs'] ?? ''] ?? '', 'one paragraph in German');
}

// "Sort it for me" asks for the text now shown: an answer that never came
// for the text read before leaves the button of the next one free.
function test_document_rows_sort_after_reading_again()
{
	$out = document_rows_dom_run(<<<'JS'
var asked = 0, answer;
start({sort: function () { asked++; return new Promise(function (r) { answer = r; }); }});
readText('One\n\nTwo');
press(box.querySelector('.pg-doc-sort'));
press(button('Back', foot));
readText('Three\n\nFour');
var b = box.querySelector('.pg-doc-sort'), out = [b.disabled, b.textContent];
var first = answer;
press(b);
first({status: 'success', proposals: []});
await rest();
return out.concat(asked, box.querySelector('.pg-doc-sort').disabled, said('.alert').join().indexOf('Nothing to propose'));
JS
	);

	if ($out !== null) {
		pg_assert_same(array(false, 'Sort it for me', 2, true, -1), $out, 'the button is free, asks again, and the old answer is not taken for the new one');
	}
}

// A file taken away or changed for another while it is read: its late answer
// is not shown, and the form is free at once.
function test_document_rows_late_file_answer()
{
	$out = document_rows_dom_run(<<<'JS'
var answers = [], doc = function (name) { return {status: 'success', name: name, text: 'Words of ' + name, pictures: [], pictures_lost: 0}; };
start({readFile: function () { return new Promise(function (r, no) { answers.push([r, no]); }); }});
var drop = function (name) { area.fire('drop', {dataTransfer: {files: [file(name)]}}); }, out = [];
drop('a.txt');
press(foot.querySelector('.pg-doc-read'));
press(button('Remove'));
answers[0][0](doc('a.txt'));
await rest();
out.push(!!box.querySelector('textarea'));
drop('b.txt');
press(foot.querySelector('.pg-doc-read'));
drop('c.txt');
out.push(foot.querySelector('.pg-doc-read').disabled);
press(foot.querySelector('.pg-doc-read'));
answers[1][1]();
await rest();
out.push(said('.alert').length);
answers[2] && answers[2][0](doc('c.txt'));
await rest();
return out.concat(said('.pg-doc-words'));
JS
	);

	if ($out !== null) {
		pg_assert_same(array(true, false, 0, 'Words of c.txt'), $out, 'only the file asked for last is shown');
	}
}

// Over the rows only a row's handle moves a row; a file dropped there does
// not open in the browser in the place of the page.
function test_document_rows_drop_of_something_else()
{
	$out = document_rows_dom_run(<<<'JS'
start();
readText('# One\n\nFirst\n\n# Two\n\nSecond\n\n# Three\n\nThird');
var names = function () { return said('strong').filter(function (x) { return /^(One|Two|Three)$/.test(x); }).join(); };
var data = function (text, files) { return {types: files ? ['Files'] : ['text/plain'], files: files || [], getData: function () { return text; }, setData: function (k, v) { text = v; }}; };
var row = function (n) { return box.querySelectorAll('li')[n]; }, out = [];
row(2).fire('drop', {dataTransfer: data('', [file('a.docx')])});
out.push(names());
row(2).fire('drop', {dataTransfer: data('1 room')});
out.push(names());
out.push(foot.fire('dragover', {dataTransfer: data('', [file('a.docx')])}).prevented, foot.fire('drop', {dataTransfer: data('', [file('a.docx')])}).prevented, names());
var d = data('');
row(0).querySelector('.pg-doc-grip').fire('dragstart', {dataTransfer: d});
row(2).fire('drop', {dataTransfer: d});
return out.concat(names());
JS
	);

	if ($out !== null) {
		pg_assert_same(array('One,Two,Three', 'One,Two,Three', true, true, 'One,Two,Three', 'Two,Three,One'), $out, 'the rows stay, the file is held, the handle moves');
	}
}

// The words corrected in one kind are there again on coming back to it.
function test_document_rows_kind_keeps_corrections()
{
	$out = document_rows_dom_run(<<<'JS'
var p = [{style: 'h1', text: 'Spa'}, {text: 'Rest.'}, {style: 'h2', text: 'Treatments'}, {style: 'item', text: 'Massage: 900 TL', lead: 'Massage'}, {style: 'item', text: 'Sauna: 300 TL', lead: 'Sauna'}];
var W = window.PGDocumentRows, R = window.PGDocumentReader, row = W.rowsOf(R.read(p), p, R)[1], first = row.kind;
var other = row.fits.map(function (f) { return f.kind; }).filter(function (k) { return k !== first; })[0];
var f = W.fields(row)[1];
W.set(row, f[0], 'Corrected');
W.choose(row, other);
var there = JSON.stringify(row.items).indexOf('Corrected');
W.choose(row, first);
return [there, W.fields(row)[1][2]];
JS
	);

	if ($out !== null) {
		pg_assert_same(array(-1, 'Corrected'), $out, 'the corrected word');
	}
}

// The shorter text is for a text or an intro: it goes when the section
// becomes another kind, and taking it leaves the section's pictures.
function test_document_rows_shorter_text_keeps_the_section()
{
	$out = document_rows_dom_run(<<<'JS'
var W = window.PGDocumentRows, picture = {type: 'picture', src: 'picture:0', alt: 'The house'};
var row = {kind: 'text', items: [{type: 'paragraph', text: 'Long words.'}, picture, {type: 'paragraph', text: 'More words.'}]};
W.shorten(row, 'Short.\n\nEnd.');
start({sort: function (s) { return Promise.resolve({status: 'success', proposals: [{id: s[1].id, kind: 'text', short: 'Short.', words: 1}]}); }});
readText('# Spa\n\nRest.\n\n## Rooms\n\n**Single:** One bed.\n\n**Double:** Two beds.');
var kinds = said('.pg-doc-kind'), menu = function (label) { press(box.querySelectorAll('.pg-doc-kind')[1]); press(box.querySelectorAll('.pg-doc-menu-item').filter(function (b) { return b.textContent === label; })[0]); };
menu('Text');
press(box.querySelector('.pg-doc-sort'));
await rest();
var before = !!button('Use the shorter text');
menu('Cards');
return [row.items.map(function (i) { return i.text || i.src; }), kinds[1], before, !!button('Use the shorter text'), said('.pg-doc-count')[1]];
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('Short.', 'End.', 'picture:0'), 'Cards', true, false, '2 cards'), $out, 'the picture stays, the cards keep their words');
	}
}

// The paragraphs of one card or answer stay apart in its field.
function test_document_rows_field_of_several_paragraphs()
{
	$out = document_rows_dom_run(<<<'JS'
start();
readText('# Spa\n\nRest.\n\n## Rooms\n\n### Single\n\nOne bed.\n\nOne window.\n\n### Double\n\nTwo beds.\n\nTwo windows.');
press(box.querySelectorAll('li')[1].querySelectorAll('button').filter(function (b) { return b.getAttribute('aria-label') === 'Show the words'; })[0]);
return box.querySelectorAll('.pg-doc-field').map(function (f) { var e = f.querySelector('input, textarea'); return [e.tagName, e.value]; });
JS
	);

	if ($out !== null) {
		pg_assert_same(array(array('INPUT', 'Rooms'), array('INPUT', 'Single'), array('TEXTAREA', "One bed.\nOne window."), array('INPUT', 'Double'), array('TEXTAREA', "Two beds.\nTwo windows.")), $out, 'a one-line field drops the line break');
	}
}

// Escape in a row's kind list closes the list alone: the key's own action
// is held too, or the browser closes the window (a native dialog) with it.
function test_document_rows_escape_in_the_kind_list()
{
	$out = document_rows_dom_run(<<<'JS'
start();
readText('# One\n\nFirst\n\n# Two\n\nSecond');
var opener = box.querySelector('.pg-doc-kind');
press(opener);
var out = [said('.pg-doc-menu').length], e = document.activeElement.fire('keydown', {key: 'Escape'});
return out.concat(e.prevented, e.stopped, said('.pg-doc-menu').length, document.activeElement === opener, opener.getAttribute('aria-expanded'));
JS
	);

	if ($out !== null) {
		pg_assert_same(array(1, true, true, 0, true, 'false'), $out, 'the list closes, its button has the focus, the window hears nothing');
	}
}
