<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The starter design's header menu (data/backups/english_default/files):
 * scripts.js opens and closes the sub-items by touch, mouse and keyboard, and
 * the theme-*.css files show what it holds open. The menu part of the script
 * runs in Node on a small stand-in for the document and jQuery.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/starter_dump.php');

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Runs $steps after the script's menu part and answers its `out`; null
// without Node. The menu: Home, About (/about) > Team (/team) > Lead (/lead),
// Company (no page) > Press (/press). $effect is a class of the whole menu.
function starter_menu_test_run($steps, $narrow, $effect = '', $lang = 'en')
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

	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(pg_test_starter_path('english_default', 'files/scripts.js')));
	$from = strpos($source, '    // Mobile Menu');
	$to = strpos($source, "    $('.module.widget-handle').click(", (int) $from);
	pg_assert_true($from !== false && $to !== false, 'the menu part of scripts.js is found');

	$script = strtr(<<<'JS'
"use strict";
var NARROW = %narrow%, timers = [], onDocument = {};
function El(tag, cls, attrs, kids) {
    this.tag = tag; this.cls = cls ? cls.split(' ') : []; this.attrs = attrs || {}; this.kids = kids || []; this.on = {}; this.hover = false;
    this.kids.forEach(function (k) { k.up = this; }, this);
}
El.prototype = {
    contains: function (n) { while (n) { if (n === this) { return true; } n = n.up; } return false; },
    all: function () { return this.kids.reduce(function (a, k) { return a.concat(k, k.all()); }, []); },
    matches: function (s) { return s === ':hover' ? this.hover : matches(this, s); },
    getClientRects: function () { return this.shown() ? [1] : []; },
    getBoundingClientRect: function () { return { top: 0 }; },
    // As the theme draws it: toggle-sub at any width, the mouse on a wide window.
    shown: function () { var li = this.up; return this.tag !== 'ul' || li.tag !== 'li' || li.cls.indexOf('toggle-sub') !== -1 || (!NARROW && li.hover && li.cls.indexOf('sub-closed') === -1); }
};
function one(el, s) {
    var m = /^([a-z]+|\*)?((?:\.[\w-]+)*)(?:\[([\w-]+)="([^"]*)"\])?$/.exec(s);
    if (!m) { throw new Error('selector ' + s); }
    return (!m[1] || m[1] === '*' || m[1] === el.tag) && m[2].split('.').slice(1).every(function (c) { return el.cls.indexOf(c) !== -1; }) && (!m[3] || el.attrs[m[3]] === m[4]);
}
function matches(el, s) {
    return s.split(',').some(function (part) {
        var steps = part.trim().split(/\s+/), at = el;
        if (!one(at, steps.pop())) { return false; }
        while (steps.length) { var step = steps.pop(); do { at = at.up; } while (at && !one(at, step)); if (!at) { return false; } }
        return true;
    });
}
function Q(list) { this.length = 0; list.forEach(function (e) { if (e && Array.prototype.indexOf.call(this, e) === -1) { this[this.length++] = e; } }, this); }
function $(x) { return x instanceof Q ? x : new Q(typeof x === 'string' ? [page].concat(page.all()).filter(function (e) { return matches(e, x); }) : Array.isArray(x) ? x : [x]); }
function up(e, s) { var a = []; while ((e = e.up)) { if (!s || matches(e, s)) { a.push(e); } } return a; }
Q.prototype = {
    get: function () { return Array.prototype.slice.call(this); },
    from: function (f) { return new Q(this.get().reduce(function (a, e) { return a.concat(f(e)); }, [])); },
    each: function (f) { this.get().forEach(function (e, i) { f.call(e, i, e); }); return this; },
    map: function (f) { return this.from(function (e) { return f.call(e) || []; }); },
    filter: function (f) { return new Q(this.get().filter(function (e) { return typeof f === 'string' ? matches(e, f) : f.call(e); })); },
    not: function (s) { return new Q(this.get().filter(function (e) { return !matches(e, s); })); },
    is: function (s) { return this.filter(s).length > 0; },
    add: function (o) { return new Q(this.get().concat($(o).get())); },
    first: function () { return new Q(this.get().slice(0, 1)); },
    parent: function (s) { return this.from(function (e) { return e.up && (!s || matches(e.up, s)) ? e.up : []; }); },
    parents: function (s) { return this.from(function (e) { return up(e, s); }); },
    closest: function (s) { return this.from(function (e) { return (matches(e, s) ? [e] : []).concat(up(e, s)).slice(0, 1); }); },
    children: function (s) { return this.from(function (e) { return e.kids.filter(function (k) { return matches(k, s); }); }); },
    siblings: function (s) { return this.from(function (e) { return e.up.kids.filter(function (k) { return k !== e && matches(k, s); }); }); },
    find: function (s) { return this.from(function (e) { return e.all().filter(function (k) { return matches(k, s); }); }); },
    hasClass: function (c) { return this.get().some(function (e) { return e.cls.indexOf(c) !== -1; }); },
    toggleClass: function (c, on) { return this.each(function () { var had = this.cls.indexOf(c) !== -1; this.cls = this.cls.filter(function (x) { return x !== c; }); if (on === undefined ? !had : on) { this.cls.push(c); } }); },
    addClass: function (c) { return this.toggleClass(c, true); },
    removeClass: function (c) { return this.toggleClass(c, false); },
    attr: function (n, v) { if (v === undefined) { return this.length ? this[0].attrs[n] : undefined; } return this.each(function () { this.attrs[n] = v; }); },
    on: function (n, f) { return this.each(function () { (this.on[n] = this.on[n] || []).push(f); }); },
    click: function (f) { return this.on('click', f); },
    focus: function () { focus(this[0]); return this; }
};
function item(name, href, kids) {
    var a = new El('a', '', { href: href, name: name });
    return new El('li', '', {}, [a].concat(kids ? [new El('ul', '', {}, kids)] : []));
}
var root = new El('ul', 'software_menu menu %effect%', {}, [item('Home', '/'),
    item('About', '/about', [item('Team', '/team', [item('Lead', '/lead')])]),
    item('Company', 'javascript:void(0)', [item('Press', '/press')])]);
var button = new El('button', 'mobile-toggle', { 'aria-label': 'Menu', 'aria-expanded': 'false', name: 'button' });
var content = new El('p', '', { name: 'content' });
var page = new El('html', '', { lang: '%lang%' }, [new El('body', '', {}, [new El('div', 'nav-bar', {}, [button, root]), content])]);
var document = { activeElement: page.kids[0], addEventListener: function (n, f) { (onDocument[n] = onDocument[n] || []).push(f); } };
var window = { matchMedia: function () { return { matches: NARROW }; }, getComputedStyle: function (e) { return { visibility: e.shown() ? 'visible' : 'hidden' }; } };
function setTimeout(f) { timers.push(f); }
function tell(n, e) { (onDocument[n] || []).forEach(function (f) { f(e); }); }
function focus(e) { document.activeElement = e; tell('focusin', { target: e }); }
function named(n) { return page.all().filter(function (e) { return e.attrs.name === n; })[0]; }
// true: the browser follows the link.
function click(n, detail) {
    var e = { originalEvent: { detail: detail }, target: named(n), go: true, still: true, preventDefault: function () { this.go = false; }, stopPropagation: function () { this.still = false; } };
    for (var at = e.target; at && e.still; at = at.up) { (at.on.click || []).forEach(function (f) { f.call(at, e); }); }
    return e.go;
}
function point(n) { page.all().forEach(function (e) { if (e.hover && !e.contains(named(n))) { (e.on.mouseleave || []).forEach(function (f) { f.call(e); }); } e.hover = e.contains(named(n)); }); }
function tap(n) { tell('pointerdown', { target: named(n) }); tell('pointerup', { target: named(n) }); point(n); var go = click(n, 1); timers.splice(0).forEach(function (f) { f(); }); return go; }
function mouse(n) { point(n); return tap(n); }
function key(k) { tell('keydown', { key: k }); }
function tab(n) { key('Tab'); focus(named(n)); }
function open() { return page.all().filter(function (e) { return e.tag === 'ul' && e !== root && e.shown() && up(e, 'ul').every(function (u) { return u.shown(); }); }).map(function (e) { return e.up.kids[0].attrs.name; }).join(); }
function said(n) { return named(n).attrs['aria-expanded']; }
function at() { return document.activeElement.attrs.name; }
function bar() { return page.all().some(function (e) { return e.cls.indexOf('nav-open') !== -1; }); }
var out = [];
%menu%
%steps%
process.stdout.write(JSON.stringify(out));
JS
		, array('%narrow%' => $narrow ? 'true' : 'false', '%effect%' => $effect, '%lang%' => $lang, '%menu%' => substr($source, (int) $from, (int) $to - (int) $from), '%steps%' => $steps));

	$file = @tempnam(sys_get_temp_dir(), 'pgstartermenu');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the script runs: ' . substr(implode(' ', $out), 0, 300));

	return $result;
}

// A phone and a tablet: the tap that shows the sub-items does not leave.
function test_starter_menu_first_tap_opens_the_second_follows()
{
	foreach (array('narrow' => true, 'wide' => false) as $name => $narrow) {
		$out = starter_menu_test_run(<<<'JS'
out.push(said('About'), tap('About'), open(), said('About'));
out.push(tap('Team'), open(), tap('Lead'));
tap('About');
out.push(tap('About'), tap('Home'));
tap('About'); tap('Company');
out.push(open(), said('About'));
tap('content');
out.push(open(), said('Company'));
JS
			, $narrow);

		if ($out === null) {
			return;
		}

		pg_assert_same(array('false', false, 'About', 'true', false, 'About,Team', true, true, true, 'Company', 'false', '', 'false'), $out, $name);
	}
}

// An item without a page of its own closes at the second tap.
function test_starter_menu_item_without_a_page()
{
	$out = starter_menu_test_run("out.push(tap('Company'), open(), tap('Company'), open());", true);

	if ($out !== null) {
		pg_assert_same(array(false, 'Company', true, ''), $out);
	}
}

// With a mouse on a wide window a click follows the link at once, and nothing
// stays open when the mouse has left; Escape hides what the mouse shows.
function test_starter_menu_mouse_on_a_wide_window()
{
	$out = starter_menu_test_run(<<<'JS'
point('About');
out.push(open(), mouse('About'));
mouse('Company');
out.push(open());
key('Escape');
out.push(open());
point('content');
out.push(open());
point('Company');
out.push(open());
JS
		, false);

	if ($out !== null) {
		pg_assert_same(array('About', true, 'Company', '', '', 'Company'), $out);
	}
}

function test_starter_menu_keyboard()
{
	foreach (array('narrow' => true, 'wide' => false) as $name => $narrow) {
		$out = starter_menu_test_run(<<<'JS'
if (NARROW) { click('button', 0); }
tab('About');
out.push(open(), click('About', 0));
tab('Team'); tab('Lead');
out.push(open(), said('Team'));
key('Escape');
out.push(at(), open());
key('Escape');
out.push(at(), open());
tab('Lead');
out.push(open());
tab('Company');
out.push(open());
tab('content');
out.push(open(), bar());
JS
			, $narrow);

		if ($out === null) {
			return;
		}

		pg_assert_same(array('About', true, 'About,Team', 'true', 'Team', 'About', 'About', '', 'About,Team', 'Company', '', false), $out, $name);
	}
}

function test_starter_menu_button()
{
	$steps = <<<'JS'
out.push(button.attrs['aria-label']);
click('button', 0);
out.push(bar(), said('button'));
key('Escape');
out.push(bar(), said('button'), at());
tap('button'); tap('content');
out.push(bar(), said('button'));
JS;

	foreach (array('en' => 'Menu', 'tr' => "Men\u{fc}", 'de' => "Men\u{fc}", 'es' => "Men\u{fa}", 'fr' => 'Menu') as $lang => $word) {
		$out = starter_menu_test_run($steps, true, '', $lang);

		if ($out === null) {
			return;
		}

		pg_assert_same(array($word, true, 'true', false, 'false', 'button', false, 'false'), $out, $lang);
	}
}

// frontend.min.js opens these: a class of the theme's would keep the
// sub-items shown after it has closed them.
function test_starter_menu_leaves_a_menu_with_an_effect_alone()
{
	foreach (array('software_menu_popup', 'software_menu_accordion') as $effect) {
		$out = starter_menu_test_run("out.push(said('About') === undefined, tap('About'), page.all().filter(function (e) { return e.cls.indexOf('toggle-sub') !== -1; }).length);", true, $effect);

		if ($out !== null) {
			pg_assert_same(array(true, true, 0), $out, $effect);
		}
	}
}

function test_starter_menu_every_theme_shows_what_the_script_opens()
{
	$themes = (array) glob(pg_test_starter_path('english_default', 'files/theme-*.css'));
	pg_assert_true(count($themes) >= 4, 'the theme stylesheets are found');

	foreach ($themes as $path) {
		$css = str_replace("\r\n", "\n", (string) pg_test_read_source($path));

		foreach (array(
			".menu > li:hover:not(.sub-closed) > ul,\n.menu > li.toggle-sub > ul,\n.menu > li.on > ul {\n  opacity: 1;",
			".menu > li > ul > li:hover:not(.sub-closed) > ul,\n.menu > li > ul > li.toggle-sub > ul,\n.menu > li > ul > li.on > ul,\n.has-dropdown:hover:not(.sub-closed) .mega-menu ul,\n.has-dropdown.toggle-sub .mega-menu ul {\n  opacity: 1;",
			".menu > li > ul > li > ul.make-left {\n    left: auto;\n    right: 100%;",
			"  .software_menu_popup ul {\n    position: relative !important;",
			".mobile-toggle {\n  margin: 0;\n  background: none;\n  border: 0;\n  font: inherit;",
			"button.mobile-toggle:focus-visible {\n  outline-offset: -4px !important;",
		) as $rule) {
			pg_assert_contains($rule, $css, basename($path));
		}
	}
}
