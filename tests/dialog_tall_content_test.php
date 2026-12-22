<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A dialog taller than the screen keeps its buttons in reach: every open
 * panel dialog that is not full screen scrolls its body inside its height
 * limit (assets/css/backend.src.css), also with a <form> between the dialog
 * and its body; Bootstrap's dialog-scrollable then says nothing and no panel
 * markup carries it; pgUI marks an open dialog whose body scrolls with
 * pg-dialog-scrolls, and its foot draws a line (assets/js/pg_ui.js, run under
 * Node against a small fake document).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function dialog_tall_content_test_css()
{
	return (string) pg_test_css_bundle_text('assets/css/backend.min.css');
}

// The body scrolls in every open dialog but a full-screen one or one that
// opts out, with the weight of one class so a screen's own body rule wins.
function test_dialog_tall_content_body_rule()
{
	$css = dialog_tall_content_test_css();
	$open = preg_quote(':where(.dialog[open]:not(.dialog-fullscreen, .pg-dialog-overflow))', '/');

	pg_assert_true((bool) preg_match('/' . $open . ' \.dialog-body \{[^}]*min-height:\s*0;[^}]*overflow-y:\s*auto;/', $css), 'the body scrolls inside the height limit');
	pg_assert_true((bool) preg_match('/' . $open . ' > form \{[^}]*display:\s*flex;[^}]*flex-direction:\s*column;[^}]*min-height:\s*0;/', $css), 'a form between the dialog and its body passes the limit on');
	pg_assert_true((bool) preg_match('/\.dialog\.pg-dialog-scrolls > \.dialog-footer,\s*\.dialog\.pg-dialog-scrolls > form > \.dialog-footer \{[^}]*border-top:/', $css), 'a foot under a body that scrolls draws its line');
	pg_assert_false(strpos($css, 'pg-confirm-scrolls') !== false, 'the confirmation keeps no line of its own');
}

// Bootstrap's dialog-scrollable says nothing beside the rule: no panel
// dialog carries it, so no next one is written with or without it by chance.
function test_dialog_tall_content_no_scrollable_class()
{
	$root = PG_FUNCTIONS_DIR;
	$found = array();
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($it as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if (!preg_match('/\.(php|js)$/', $path) || preg_match('/\.min\.js$/', $path) || strpos($path, '/assets/lib/') !== false || strpos($path, '/vendor/') !== false) {
			continue;
		}

		$text = (string) file_get_contents($path);

		if (!preg_match_all('/(?<![\w-])dialog-scrollable(?![\w-])/', $text, $m, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		$lines = explode("\n", $text);

		foreach ($m[0] as $hit) {
			$line = substr_count(substr($text, 0, $hit[1]), "\n") + 1;

			// A comment naming Bootstrap's class is allowed; markup is not.
			if (preg_match('#^\s*(//|\*|/\*)#', $lines[$line - 1])) {
				continue;
			}

			$found[] = substr($path, strlen($root) + 1) . ':' . $line;
		}
	}

	pg_assert_same(array(), $found, 'no panel dialog carries dialog-scrollable');
}

// The confirmation is a plain centred dialog: the rule scrolls its body.
function test_dialog_tall_content_confirm_plain()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($js, 'window.pgConfirm = function');
	pg_assert_true($start !== false, 'pgConfirm is found');
	$fn = substr($js, $start, 4000);

	pg_assert_false(strpos($fn, 'pg-confirm-scrolls') !== false, 'no script of its own marks the line');
}

// "Save to my library" hangs its group offers out of a short body: it opts out.
function test_dialog_tall_content_library_save_opts_out()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_mylibrary.js');

	pg_assert_contains("'dialog pg-dialog-centered pg-dialog-overflow sd-lib-save'", $js, 'the save dialog keeps its body unclipped');
}

// The one list of dialogs that keep no .dialog-body on purpose: each has a
// scroll chain of its own (ui/dialog-tall-content.md). Matched against a
// class of the dialog.
function dialog_tall_content_test_own_scroll()
{
	return array(
		'pg-settings-modal', // Site Settings: .pg-sm-body scrolls the pane
		'sd-sg-dialog',      // Style guide: the guide's frame fills .sd-sg-body
		'ws-palette',        // Workspace palette: its list scrolls
	);
}

// The panel's and the Workspace's sources: PHP, and scripts but bundles and
// libraries.
function dialog_tall_content_test_sources()
{
	$root = PG_FUNCTIONS_DIR;
	$files = array();
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($it as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if (!preg_match('/\.(php|js)$/', $path) || preg_match('/\.min\.js$/', $path) || strpos($path, '/assets/lib/') !== false || strpos($path, '/vendor/') !== false) {
			continue;
		}

		$files[substr($path, strlen($root) + 1)] = (string) file_get_contents($path);
	}

	return $files;
}

// Whether a dialog's classes put it under the body rule: a panel .dialog,
// not full screen at every width and not on the own-scroll list.
function dialog_tall_content_test_needs_body($classes)
{
	$list = preg_split('/\s+/', trim($classes));

	if (!in_array('dialog', $list, true) || in_array('dialog-fullscreen', $list, true)) {
		return false;
	}

	return !array_intersect($list, dialog_tall_content_test_own_scroll());
}

// A dialog drawn by hand without a .dialog-body never gets the rule: a tall
// one runs off the screen with its buttons. Markup is read up to its
// </dialog>; one built in script (createElement('dialog'), el('dialog', …))
// in the lines that fill it.
function test_dialog_tall_content_every_dialog_has_a_body()
{
	$missing = array();

	foreach (dialog_tall_content_test_sources() as $name => $text) {
		if (preg_match_all('/<dialog\b[^>]*\bclass="([^"]*)"[^>]*>/', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
			foreach ($m as $hit) {
				if (!dialog_tall_content_test_needs_body($hit[1][0])) {
					continue;
				}

				$end = strpos($text, '</dialog>', $hit[0][1]);
				$inside = substr($text, $hit[0][1], ($end === false) ? 3000 : $end - $hit[0][1]);

				if (strpos($inside, 'dialog-body') === false) {
					$missing[] = $name . ':' . (substr_count(substr($text, 0, $hit[0][1]), "\n") + 1);
				}
			}
		}

		if (substr($name, -3) !== '.js' || !preg_match_all('/(?:createElement\(\s*[\'"]dialog[\'"]\s*\)|\bel\(\s*[\'"]dialog[\'"])/', $text, $m, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($m[0] as $hit) {
			$line = substr_count(substr($text, 0, $hit[1]), "\n") + 1;
			$build = implode("\n", array_slice(explode("\n", $text), $line - 1, 40));

			// Its classes: given to el(), or set as className next.
			if (!preg_match('/^[^\n]*\bel\(\s*[\'"]dialog[\'"]\s*,\s*([\'"])(.*?)\1/', $build, $c) && !preg_match('/\.className\s*=\s*([\'"])(.*?)\1/', $build, $c)) {
				continue;
			}

			// A window that draws its parts by kind ('dialog' or 'drawer')
			// names the body as kind + '-body'.
			if (dialog_tall_content_test_needs_body($c[2]) && !preg_match('/dialog-body|\+\s*[\'"]-body/', $build)) {
				$missing[] = $name . ':' . $line;
			}
		}
	}

	pg_assert_same(array(), $missing, 'every dialog under the rule has a .dialog-body (or is on the own-scroll list)');
}

// The census's hand-drawn dialogs carry their three parts.
function test_dialog_tall_content_hand_drawn_have_parts()
{
	$folders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$confirm = pg_maintenance_scan_fix_confirm_html();

	foreach (array('id="new_file_modal"', 'id="file_close_modal"') as $id) {
		$at = strpos($folders, $id);
		pg_assert_true($at !== false, $id . ' is found');
		$dialog = substr($folders, (int) $at, (int) strpos($folders, '</dialog>', (int) $at) - (int) $at);

		foreach (array('dialog-header', 'dialog-body', 'dialog-footer') as $part) {
			pg_assert_contains('class="' . $part, $dialog, $id . ' has its ' . $part);
		}
	}

	foreach (array('dialog-header', 'dialog-body', 'dialog-footer') as $part) {
		pg_assert_contains('class="' . $part, $confirm, 'the Fix confirm has its ' . $part);
	}
}

function dialog_tall_content_test_run()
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

	$file = @tempnam(sys_get_temp_dir(), 'pgtall');

	if ($file === false) {
		return $result = null;
	}

	$script = 'var SOURCE = require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_ui.js') . ', "utf8");' . "\n"
		. dialog_tall_content_test_harness();
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$text = implode("\n", $out);
	$json = json_decode($text, true);

	return $result = ($code === 0 && is_array($json)) ? $json : array('error' => $text);
}

function dialog_tall_content_test_harness()
{
	return <<<'JS'
function page(bootstrap, withObserver) {
    var doc = { activeElement: null, listeners: {} }, observers = [];
    function El(tag, cls) {
        var self = this;
        this.tagName = tag.toUpperCase(); this.children = []; this.parentNode = null; this.attributes = {};
        this.open = false; this.modal = true; this.classes = (cls || '').split(' ').filter(Boolean);
        this.scrollHeight = 0; this.clientHeight = 0;
        this.classList = {
            contains: function (c) { return self.classes.indexOf(c) !== -1; },
            toggle: function (c, on) { var i = self.classes.indexOf(c); if (on && i === -1) { self.classes.push(c); } else if (!on && i !== -1) { self.classes.splice(i, 1); } },
            remove: function (c) { this.toggle(c, false); }
        };
    }
    El.prototype.setAttribute = function (k, v) { this.attributes[k] = String(v); };
    El.prototype.getAttribute = function (k) { return k in this.attributes ? this.attributes[k] : null; };
    El.prototype.hasAttribute = function (k) { return k in this.attributes; };
    El.prototype.add = function (c) { c.parentNode = this; this.children.push(c); return c; };
    El.prototype.contains = function (n) { for (; n; n = n.parentNode) { if (n === this) { return true; } } return false; };
    El.prototype.closest = function () { return null; };
    El.prototype.matches = function (sel) { return sel === ':modal' && this.open && this.modal; };
    El.prototype.getClientRects = function () { return [{}]; };
    El.prototype.querySelectorAll = function () { return []; };
    El.prototype.focus = function () { doc.activeElement = this; };
    // Only the body selector pgUI asks for: a direct .dialog-body, or one
    // inside a direct <form>.
    El.prototype.querySelector = function (sel) {
        if (sel.indexOf(':scope') === -1) { return null; }
        for (var i = 0; i < this.children.length; i++) {
            var c = this.children[i];
            if (c.classList.contains('dialog-body')) { return c; }
            if (c.tagName === 'FORM') {
                for (var j = 0; j < c.children.length; j++) { if (c.children[j].classList.contains('dialog-body')) { return c.children[j]; } }
            }
        }
        return null;
    };
    doc.createElement = function (tag) { return new El(tag); };
    doc.body = new El('body');
    doc.activeElement = doc.body;
    doc.addEventListener = function (t, f) { (doc.listeners[t] = doc.listeners[t] || []).push(f); };
    doc.fire = function (t, target) { (doc.listeners[t] || []).slice().forEach(function (f) { f({ type: t, target: target }); }); };
    var win = { document: doc, bootstrap: bootstrap,
        getComputedStyle: function () { return { visibility: 'visible' }; },
        matchMedia: function () { return { matches: false }; } };
    if (withObserver) {
        win.ResizeObserver = function (cb) { this.cb = cb; this.watched = []; this.off = false; observers.push(this); };
        win.ResizeObserver.prototype.observe = function (n) { this.watched.push(n); };
        win.ResizeObserver.prototype.disconnect = function () { this.off = true; this.watched = []; };
    }
    new Function('window', 'document', SOURCE)(win, doc);
    return { doc: doc, el: function (tag, cls) { return new El(tag, cls); }, observers: observers,
        resize: function () { observers.forEach(function (o) { if (!o.off) { o.cb([]); } }); } };
}

var six = { Dialog: function () {} }, five = { Modal: function () {} };
function dialog(p, cls, viaForm) {
    var d = p.doc.body.add(p.el('dialog', cls || 'dialog'));
    var body = p.el('div', 'dialog-body');
    d.open = true;
    d.add(p.el('div', 'dialog-header'));
    if (viaForm) { d.add(p.el('form')).add(body); } else { d.add(body); }
    d.add(p.el('div', 'dialog-footer'));
    return { d: d, body: body };
}
function marked(x) { return x.d.classList.contains('pg-dialog-scrolls'); }
var out = {};

// A body that fits: no line. One that has more than it shows: the line.
var p = page(six, true), x = dialog(p);
x.body.scrollHeight = 200; x.body.clientHeight = 200;
p.doc.fire('shown.bs.dialog', x.d);
out.fits = marked(x);
x = dialog(p);
x.body.scrollHeight = 5000; x.body.clientHeight = 600;
p.doc.fire('shown.bs.dialog', x.d);
out.tall = marked(x);

// Its body behind a <form>.
x = dialog(p, 'dialog', true);
x.body.scrollHeight = 5000; x.body.clientHeight = 600;
p.doc.fire('shown.bs.dialog', x.d);
out.form = marked(x);

// An Ajax fill after it is shown: the body's box grows, the observer sees it;
// closed, the mark goes and the observer stops.
p = page(six, true); x = dialog(p);
x.body.scrollHeight = 40; x.body.clientHeight = 40;
p.doc.fire('shown.bs.dialog', x.d);
var before = marked(x);
x.body.scrollHeight = 3000; x.body.clientHeight = 600;
p.resize();
out.ajax = [before, marked(x), p.observers.length];
p.doc.fire('hidden.bs.dialog', x.d);
out.closed = [marked(x), p.observers[0].off];
// Shown again: one observer again, not two.
p.doc.fire('shown.bs.dialog', x.d);
out.reopened = [marked(x), p.observers.length];

// No ResizeObserver: marked once when shown, no error.
p = page(six, false); x = dialog(p);
x.body.scrollHeight = 900; x.body.clientHeight = 300;
p.doc.fire('shown.bs.dialog', x.d);
out.noObserver = marked(x);

// Not a panel .dialog (a drawer's <dialog>), and Bootstrap 5: left alone.
p = page(six, true); x = dialog(p, 'drawer');
x.body.scrollHeight = 900; x.body.clientHeight = 300;
p.doc.fire('shown.bs.dialog', x.d);
out.drawer = marked(x);
p = page(five, true); x = dialog(p);
x.body.scrollHeight = 900; x.body.clientHeight = 300;
p.doc.fire('shown.bs.dialog', x.d);
out.five = marked(x);

console.log(JSON.stringify(out));
JS;
}

function test_dialog_tall_content_marks_scrolling_body()
{
	$r = dialog_tall_content_test_run();

	if ($r === null) {
		pg_assert_true(true, 'node is not installed');
		return;
	}

	pg_assert_false(isset($r['error']), 'the script runs: ' . (isset($r['error']) ? $r['error'] : ''));

	if (isset($r['error'])) {
		return;
	}

	pg_assert_false($r['fits'], 'a body that fits draws no line');
	pg_assert_true($r['tall'], 'a body with more than it shows gets the line');
	pg_assert_true($r['form'], 'also behind a form');
	pg_assert_same(array(false, true, 1), $r['ajax'], 'content filled after showing is seen');
	pg_assert_same(array(false, true), $r['closed'], 'closing takes the mark and the observer away');
	pg_assert_same(array(true, 2), $r['reopened'], 'shown again it is watched by one new observer');
	pg_assert_true($r['noObserver'], 'without ResizeObserver it is marked once');
	pg_assert_false($r['drawer'], 'a drawer is left alone');
	pg_assert_false($r['five'], 'Bootstrap 5 is left alone');
}
