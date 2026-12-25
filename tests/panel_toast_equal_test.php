<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * pgToast() (backend.src.js) asked for the same notice twice: one that is
 * still shown is renewed (its time starts again, a screen reader hears it
 * again), one that is fading out is not, and a notice with something to press
 * is always its own. Runs the function in Node on a small stand-in document
 * and a stand-in for Bootstrap's Toast that keeps its timer the same way.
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

// Runs $script after pgToastMake(); null where Node is missing.
function panel_toast_equal_node($script)
{
	$js = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/backend.src.js');
	$start = strpos($js, 'function pgToastMake(');
	pg_assert_true($start !== false, 'pgToastMake() is in the source');
	$end = strpos($js, 'window.pgToast = function', (int) $start);
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$stage = <<<'JS'
// Time that is moved by hand.
var now = 0, timers = [], seq = 0;
function setTimeout(fn, ms) { timers.push({ id: ++seq, at: now + ms, fn: fn }); return seq; }
function clearTimeout(id) { timers = timers.filter(function (t) { return t.id !== id; }); }
function pass(ms) {
    var end = now + ms;
    for (;;) {
        var due = timers.filter(function (t) { return t.at <= end; }).sort(function (a, b) { return a.at - b.at || a.id - b.id; })[0];
        if (!due) { break; }
        clearTimeout(due.id);
        now = due.at;
        due.fn();
    }
    now = end;
}
function Node(tag) {
    this.tag = tag; this.attrs = {}; this.children = []; this.className = ''; this.style = {}; this.on = {}; this.parentNode = null; this.html = '';
    var self = this;
    this.classList = {
        list: function () { return self.className.split(' ').filter(Boolean); },
        contains: function (c) { return this.list().indexOf(c) > -1; },
        add: function (c) { if (!this.contains(c)) { self.className += ' ' + c; } },
        remove: function (c) { self.className = this.list().filter(function (x) { return x !== c; }).join(' '); }
    };
}
Node.prototype = {
    set innerHTML(v) { this.html = v; }, get innerHTML() { return this.html; },
    setAttribute: function (k, v) { this.attrs[k] = String(v); },
    getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
    removeAttribute: function (k) { delete this.attrs[k]; },
    appendChild: function (n) { n.parentNode = this; this.children.push(n); return n; },
    remove: function () { var p = this.parentNode; if (p) { p.children.splice(p.children.indexOf(this), 1); this.parentNode = null; } },
    addEventListener: function (k, fn) { (this.on[k] = this.on[k] || []).push(fn); },
    fire: function (k) { (this.on[k] || []).forEach(function (fn) { fn({ stopPropagation: function () {} }); }); },
    querySelector: function () {
        return /<(a|button)[ >]/.test(this.html) || this.children.some(function (c) { return c.tag === 'a' || c.tag === 'button'; }) ? {} : null;
    }
};
var document = { createElement: function (t) { return new Node(t); }, createTextNode: function () { return new Node('#text'); } };
var lang = function (s) { return s; };

// Bootstrap 6's Toast as far as time goes: 200 ms to open and to fade, the
// timer from 'shown', none while the pointer is on it.
function Toast(el, config) { this.el = el; this._config = config; this.t = null; this.over = false; el.toast = this; }
Toast.prototype = {
    show: function () {
        var self = this, first = !this.el.classList.contains('show');
        clearTimeout(this.t); this.t = null;
        this.el.classList.add('show');
        var opens = first ? now + 200 : (this.opens || 0);
        this.opens = opens;
        setTimeout(function () { self.el.fire('shown'); self.plan(); }, Math.max(0, opens - now));
    },
    plan: function () { var self = this; if (this._config.autohide && !this.over) { this.t = setTimeout(function () { self.hide(); }, this._config.delay); } },
    hide: function () { var self = this; if (this.el.classList.contains('show')) { this.el.classList.remove('show'); setTimeout(function () { self.el.fire('hidden'); }, 200); } },
    enter: function () { this.over = true; clearTimeout(this.t); this.t = null; },
    leave: function () { this.over = false; this.plan(); }
};
var ready = true, queue = [];
var pgUI = {
    toast: {
        get: function (el, config) { return ready ? (el.toast || new Toast(el, config)) : null; },
        find: function (el) { return el.toast || null; },
        on: function (el, name, fn) { el.addEventListener(name, fn); }
    },
    ready: function (fn) { queue.push(fn); }
};
var window = { pgUI: pgUI };
var stack = new Node('div');
function say(more) {
    var o = { message: 'Name is taken', variant: 'danger', sticky: false, delay: 5000, container: stack };
    for (var k in more || {}) { o[k] = more[k]; }
    return pgToastMake(o);
}
function count() { return stack.children.length; }
var out = {};

JS;
	$file = tempnam(sys_get_temp_dir(), 'pgtoast');
	file_put_contents($file, $stage . substr($js, (int) $start, $end - $start) . "\n" . $script . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	return json_decode((string) end($out), true);
}

function test_panel_toast_equal_is_renewed()
{
	$res = panel_toast_equal_node(<<<'JS'
var first = say(); pass(3000);
var again = say();
out.same = again.element === first.element; out.one = count();
pass(3000); out.renewed = count();
pass(2500); out.gone = count();

// Pressed again while it still opens: one timer, which the pointer stops.
var quick = say(); pass(100); say(); say(); pass(1000);
quick.element.toast.enter(); pass(20000); out.held = count();
say(); pass(20000); out.heldAgain = count();
quick.element.toast.leave(); pass(4900); out.left = count();
pass(400); out.leftGone = count();

say({ delay: 1000 }); pass(500); say({ delay: 8000 }); pass(7000); out.newerDelay = count();
say({ sticky: true }); pass(60000); out.nowStays = count();
say(); pass(60000); out.stillStays = count();
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_same(true, $res['same'], 'the shown one is handed back');
	pg_assert_same(1, $res['one'], 'no second one under it');
	pg_assert_same(1, $res['renewed'], 'its time started again');
	pg_assert_same(0, $res['gone'], 'and it still leaves');
	pg_assert_same(1, $res['held'], 'no stray timer takes it from under the pointer');
	pg_assert_same(1, $res['heldAgain'], 'renewed under the pointer it stays paused');
	pg_assert_same(1, $res['left'], 'the whole time from leaving');
	pg_assert_same(0, $res['leftGone']);
	pg_assert_same(1, $res['newerDelay'], 'the newer call\'s delay counts');
	pg_assert_same(1, $res['nowStays'], 'one that is to stay stays');
	pg_assert_same(1, $res['stillStays'], 'and gets no timer from a timed one');
}

function test_panel_toast_equal_leaves_others_alone()
{
	$res = panel_toast_equal_node(<<<'JS'
var a = say(); pass(1000); a.hide();
var b = say(); out.fading = a.element !== b.element; pass(300); out.fadingLeft = count(); b.hide(); pass(300);

say(); say({ variant: 'warning' }); say({ message: 'Other' }); out.others = count();
stack.children.slice().forEach(function (n) { n.remove(); });

var pressed = [];
[false, true].forEach(function (sticky) {
    [1, 2].forEach(function (n) { say({ sticky: sticky, action: { label: 'Undo', onClick: function () { pressed.push(n); } } }); });
});
out.undo = count();
stack.children.slice(0, 4).forEach(function (n) { n.children[2].fire('click'); });
out.pressed = pressed; pass(300);
say(); out.plainBesideAction = count();
stack.children.slice().forEach(function (n) { n.remove(); });

[false, true].forEach(function (sticky) {
    say({ sticky: sticky, link: { url: '/a', label: 'Open' } }); say({ sticky: sticky, link: { url: '/b', label: 'Open' } });
    say({ sticky: sticky, html: 'x <button type="button">Go</button>' }); say({ sticky: sticky, html: 'x <button type="button">Go</button>' });
    say({ sticky: sticky, apart: true }); say({ sticky: sticky, apart: true });
});
out.own = count();
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_same(true, $res['fading'], 'one on its way out is not still shown');
	pg_assert_same(1, $res['fadingLeft'], 'the new one stands');
	pg_assert_same(3, $res['others'], 'another kind or other words are a notice of their own');
	pg_assert_same(4, $res['undo'], 'each Undo keeps its own notice, sticky or not');
	pg_assert_same(array(1, 2, 1, 2), $res['pressed'], 'and undoes its own change');
	pg_assert_same(1, $res['plainBesideAction']);
	pg_assert_same(12, $res['own'], 'a link, a button in the text and apart are never folded');
}

function test_panel_toast_equal_is_heard_again()
{
	$res = panel_toast_equal_node(<<<'JS'
var el = say().element, text = el.children[1];
pass(1000); out.before = text.getAttribute('aria-hidden');
say(); out.during = text.getAttribute('aria-hidden');
pass(60); say(); pass(60); out.stillDuring = text.getAttribute('aria-hidden');
pass(60); out.after = text.getAttribute('aria-hidden');
out.live = el.getAttribute('aria-live');
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_same(null, $res['before']);
	pg_assert_same('true', $res['during'], 'the words leave the accessibility tree');
	pg_assert_same('true', $res['stillDuring'], 'a third press starts the moment again');
	pg_assert_same(null, $res['after'], 'and come back into the live region');
	pg_assert_same('assertive', $res['live']);
}

// Before Bootstrap's deferred module has run the timer is pgToast()'s own.
function test_panel_toast_equal_before_bootstrap()
{
	$res = panel_toast_equal_node(<<<'JS'
ready = false;
say(); pass(3000); say(); pass(3000); out.renewed = count();
pass(2100); out.gone = count();
say(); pass(1000); say({ sticky: true });
ready = true; queue.forEach(function (fn) { fn(); });
pass(60000); out.stays = count();
JS
	);
	if ($res === null) {
		return;
	}
	pg_assert_same(1, $res['renewed']);
	pg_assert_same(0, $res['gone']);
	pg_assert_same(1, $res['stays'], 'Bootstrap takes over what the last call asked for');
}
