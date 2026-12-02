<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The arrow keys, Home and End in a panel menu (assets/js/pg_ui.js).
 * Bootstrap 6's Menu finds a menu's items only among the menu's own
 * children; the panel's menus are lists with each item in an <li>, so the
 * keys found nothing, and Home or End on an open menu's toggle (which is in
 * no menu) threw. pgUI lets an item in an <li> count, keeps Bootstrap's own
 * answer where it finds items, and leaves a nested menu's items out. Run
 * under Node against a small fake document.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The scenarios' JSON; null without Node, array('error' => output) when the
// script fails.
function pg_ui_menu_list_items_test_run()
{
	static $result = false;

	if ($result !== false) {
		return $result;
	}

	if (!function_exists('exec')) {
		return $result = null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return $result = null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pguimenu');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var SOURCE = require("fs").readFileSync(' . json_encode(dirname(__DIR__) . '/pinegrap/assets/js/pg_ui.js') . ', "utf8");' . "\n"
		. pg_ui_menu_list_items_test_harness();
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function pg_ui_menu_list_items_test_harness()
{
	return <<<'JS'
// A fake element answering the selectors Bootstrap's and pgUI's item
// lookups use: ":scope > X" (a child), ":scope > li > X" (a child of a
// child <li>), X being .menu-item, not .disabled, not :disabled.
function El(tag, cls, id) {
    this.tagName = tag.toUpperCase(); this.cls = (cls || '').split(' '); this.id = id || ''; this.children = [];
    this.disabled = false; this.hidden = false;
}
El.prototype.add = function (c) { this.children.push(c); return c; };
El.prototype.getClientRects = function () { return this.hidden ? [] : [{}]; };
function item(el) { return el.cls.indexOf('menu-item') !== -1 && el.cls.indexOf('disabled') === -1 && !el.disabled; }
El.prototype.querySelectorAll = function (sel) {
    var self = this, found = [];
    sel.split(',').forEach(function (part) {
        part = part.trim();
        if (/^:scope > li > \.menu-item/.test(part)) {
            self.children.forEach(function (li) {
                if (li.tagName === 'LI') { li.children.forEach(function (c) { if (item(c)) { found.push(c); } }); }
            });
        } else if (/^:scope > \.menu-item/.test(part)) {
            self.children.forEach(function (c) { if (item(c)) { found.push(c); } });
        }
    });
    return found;
};

// Bootstrap 6's own lookup, as bootstrap.js has it: the menu's children
// only, and querySelectorAll called on the menu even when it is null.
function Menu(menu) { this._menu = menu; }
Menu.prototype._getItemsInMenu = function (menu) {
    return Array.prototype.slice.call(Element.prototype.querySelectorAll.call(menu, ':scope > .menu-item:not(.disabled):not(:disabled)'))
        .filter(function (e) { return e.getClientRects().length > 0; });
};
var Element = { prototype: { querySelectorAll: function (sel) {
    if (!(this instanceof El)) { throw new TypeError('Illegal invocation'); }
    return El.prototype.querySelectorAll.call(this, sel);
} } };

var doc = { addEventListener: function () {} };
var win = { document: doc, bootstrap: { Dialog: function () {}, Menu: Menu },
    getComputedStyle: function (el) { return { visibility: el.invisible ? 'hidden' : 'visible' }; } };
new Function('window', 'document', SOURCE)(win, doc);

function ids(list) { return list.map(function (e) { return e.id; }); }

setTimeout(function () {
    var out = {};

    // The account menu's shape: <ul class="menu"><li><a class="menu-item">,
    // a disabled one, an undrawn one, an invisible one, and a flyout whose
    // own menu's items stay out.
    var ul = new El('ul', 'menu');
    ul.add(new El('li')).add(new El('a', 'menu-item', 'profile'));
    ul.add(new El('li')).add(new El('a', 'menu-item disabled', 'off'));
    var gone = ul.add(new El('li')).add(new El('a', 'menu-item', 'gone')); gone.hidden = true;
    var ghost = ul.add(new El('li')).add(new El('button', 'menu-item', 'ghost')); ghost.invisible = true;
    var fly = ul.add(new El('li', 'pg-submenu'));
    fly.add(new El('a', 'menu-item', 'more'));
    fly.add(new El('ul', 'menu')).add(new El('li')).add(new El('a', 'menu-item', 'nested'));
    ul.add(new El('li')).add(new El('button', 'menu-item', 'logout'));
    var m = new Menu(ul);
    out.listItems = ids(m._getItemsInMenu(ul));

    // Home or End on the toggle: Bootstrap passes the toggle's closest
    // .menu, which is null; the menu of the instance is searched instead.
    try {
        out.nullMenu = ids(m._getItemsInMenu(null));
    } catch (e) {
        out.nullMenu = 'threw ' + e.message;
    }

    // Bootstrap's own shape keeps Bootstrap's answer.
    var div = new El('div', 'menu');
    div.add(new El('button', 'menu-item', 'reset'));
    div.add(new El('button', 'menu-item', 'fit'));
    out.ownShape = ids(new Menu(div)._getItemsInMenu(div));

    // A menu with no item (the quick note's form) gives none.
    out.empty = ids(new Menu(new El('div', 'menu'))._getItemsInMenu(null));

    console.log(JSON.stringify(out));
}, 0);
JS;
}

function test_pg_ui_menu_list_items_count()
{
	$r = pg_ui_menu_list_items_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');

		return;
	}

	pg_assert_true(!isset($r['error']), 'harness ran: ' . (isset($r['error']) ? $r['error'] : ''));
	pg_assert_same(array('profile', 'more', 'logout'), $r['listItems'], 'items in an <li>, past disabled, undrawn, invisible and nested ones');
	pg_assert_same(array('profile', 'more', 'logout'), $r['nullMenu'], 'Home or End on the toggle searches the instance menu');
	pg_assert_same(array('reset', 'fit'), $r['ownShape'], 'a menu of direct items keeps Bootstrap\'s answer');
	pg_assert_same(array(), $r['empty'], 'a menu without items gives none');
}
