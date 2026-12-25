<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The kiosk part of the site's page script run in Node: software.kiosk is
 * taken out of frontend.src.js and of the hand-patched frontend.min.js and
 * run as several tabs of one browser, with a common localStorage and a clock
 * the test moves. Skipped where Node cannot run.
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

// The kiosk object's literal as written in the file.
function kiosk_page_script_test_object($script)
{
	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $script));

	if ($script === 'frontend.min.js') {
		$from = strpos($source, 'kiosk:{') + 6;

		return substr($source, $from, strpos($source, ',open_dialog:function(', $from) - $from);
	}

	$from = strpos($source, "\n    kiosk: {") + 12;

	return substr($source, $from, strpos($source, "\n    },", $from) + 6 - $from);
}

// Runs $code in Node once for each script and hands its `out` to $check. In
// the code, tab(options) opens a tab, advance(seconds) moves the clock.
function kiosk_page_script_test_run($code, $check)
{
	$out = array();
	$status = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $status);
	}

	if ($status !== 0) {
		return;
	}

	$page = <<<'JS'
var vm = require('vm');
var clock = 1700000000000;
var storage = {};
var tabs = [];
var local_storage = {
    getItem: function (key) { return storage.hasOwnProperty(key) ? storage[key] : null; },
    setItem: function (key, value) { storage[key] = String(value); },
    removeItem: function (key) { delete storage[key]; }
};

function element(tab, tag) {
    var node = {
        tag: tag, id: '', className: '', style: {setProperty: function (name, value) { this[name] = value; }}, attributes: {},
        children: [], listeners: {}, parentNode: null, open: false, textContent: '',
        addEventListener: function (name, callback) { (this.listeners[name] = this.listeners[name] || []).push(callback); },
        dispatch: function (name) { (this.listeners[name] || []).forEach(function (callback) { callback({preventDefault: function () {}}); }); },
        setAttribute: function (name, value) { this.attributes[name] = value; },
        appendChild: function (child) { this.children.push(child); child.parentNode = this; },
        insertBefore: function (child) { this.appendChild(child); },
        removeChild: function (child) { this.children.splice(this.children.indexOf(child), 1); child.parentNode = null; },
        contains: function (other) { return other === this || other.parentNode === this; },
        getBoundingClientRect: function () { return {left: 0, top: 0, width: 10, height: 10}; },
        showModal: function () { this.open = true; tab.on_top = this; tab.opened++; },
        close: function () { this.open = false; },
        focus: function () {}
    };
    Object.defineProperty(node, 'innerHTML', {
        get: function () { return node.html || ''; },
        set: function (html) {
            node.html = html;
            node.children = [];
            (html.match(/<[a-z]+ [^>]*id="[^"]+"[^>]*>/g) || []).forEach(function (text) {
                var child = element(tab, text.match(/^<([a-z]+)/)[1]);
                child.id = text.match(/id="([^"]+)"/)[1];
                node.appendChild(child);
            });
        }
    });
    return node;
}

function find(node, id) {
    if (node.id === id) { return node; }
    for (var i = 0; i < node.children.length; i++) {
        var found = find(node.children[i], id);
        if (found) { return found; }
    }
    return null;
}

function tab(options) {
    var tab = {asked: 0, opened: 0, on_top: null, listeners: {}, intervals: [], waits: [], went: ''};
    var listen = function (name, callback) { (tab.listeners[name] = tab.listeners[name] || []).push(callback); };
    var location = {
        origin: 'https://example.test',
        replace: function (url) { tab.went = url; }
    };
    Object.defineProperty(location, 'href', {
        get: function () { return 'https://example.test' + (options.url || '/start'); },
        set: function (url) { tab.went = url; }
    });
    var body = element(tab, 'body');
    var root = element(tab, 'html');
    root.appendChild(body);
    var context = {
        console: console, Math: Math, JSON: JSON,
        Date: {now: function () { return clock; }},
        setInterval: function (callback) { tab.intervals.push(callback); return tab.intervals.length; },
        clearInterval: function (id) { tab.intervals[id - 1] = null; },
        setTimeout: function (callback, time) { if (options.net) { tab.waits.push({at: clock + time, callback: callback}); } },
        document: {
            hidden: !!options.hidden, title: 'Page', body: body, head: root, documentElement: root,
            hasFocus: function () { return !options.hidden; },
            addEventListener: listen,
            createElement: function (tag) { return element(tab, tag); },
            getElementById: function (id) { return find(root, id); },
            elementFromPoint: function () { return tab.on_top; }
        },
        location: location, addEventListener: listen, localStorage: local_storage,
        getComputedStyle: function () { return {}; },
        lang: function (text) { return text; },
        prepare_content_for_html: function (text) { return text; },
        software_kiosk: true, software_kiosk_activity: !!options.activity,
        software_kiosk_inactivity_time: 30, software_kiosk_dialog_time: 15,
        software_kiosk_dialog_message: 'Do you want to continue?',
        software_kiosk_continue_button_label: 'Continue', software_kiosk_logout_button_label: 'Exit',
        software_path: '/', software_directory: 'pinegrap', software_token: 't',
        software_$: {ajax: function () { tab.asked++; }}
    };
    // options.net() answers 'ok', 'error' (no connection) or 'silent'. Its
    // promise settles at once, so a test reads the outcome right away.
    if (options.net) {
        context.fetch = function (url) {
            tab.tried = url;
            return {then: function (answered, failed) {
                var state = options.net();
                if (state === 'ok') { answered({ok: true}); } else if (state === 'down') { answered({ok: false}); } else if (state === 'error') { failed(new Error('offline')); }
            }};
        };
    }
    context.window = context;
    context.top = options.top ? options.top.context : context;
    vm.createContext(context);
    vm.runInContext('var software = {dialog_style: function () {}, kiosk: ' + kiosk_source + '}; software.kiosk.init();', context);
    tab.context = context;
    tab.fire = function (name, event) { (tab.listeners[name] || []).forEach(function (callback) { callback(event || {}); }); };
    tab.find = function (id) { return find(root, id); };
    tab.press = function (id) { find(root, id).dispatch('click'); };
    tab.count = function (id) { return body.children.filter(function (child) { return child.id === id; }).length; };
    tab.gone = function () { return root.style.display === 'none'; };
    tabs.push(tab);
    return tab;
}

function advance(seconds, each) {
    for (var i = 0; i < seconds * 2; i++) {
        clock += 500;
        if (each) { each(); }
        tabs.forEach(function (tab) {
            var due = tab.waits.filter(function (wait) { return wait.at <= clock; });
            tab.waits = tab.waits.filter(function (wait) { return wait.at > clock; });
            due.forEach(function (wait) { wait.callback(); });
            if (tab.went === '' || tab.context.software.kiosk.ending === 'over') {
                tab.intervals.forEach(function (callback) { if (callback) { callback(); } });
            }
        });
    }
}
var out = null;
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$file = @tempnam(sys_get_temp_dir(), 'pgkiosk');

		if ($file === false) {
			return;
		}

		file_put_contents($file, 'var kiosk_source = ' . json_encode(kiosk_page_script_test_object($script)) . ";\n" . $page . "\n" . $code . "\nconsole.log(JSON.stringify(out));");
		$out = array();
		@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
		@unlink($file);
		pg_assert_same(0, $status, $script . ': the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
		$check(json_decode(implode("\n", $out), true), $script);
	}
}

function test_kiosk_first_visit_adds_one_exit_button_and_one_timer()
{
	$code = <<<'JS'
var page = tab({});
var before = page.count('software_kiosk_logout_button');
['touchstart', 'pointerdown', 'mousemove', 'mousedown', 'keydown', 'wheel', 'touchmove'].forEach(function (name) { page.fire(name); });
advance(5);
out = {before: before, buttons: page.count('software_kiosk_logout_button'), timers: page.intervals.length, asked: page.asked};
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array('before' => 0, 'buttons' => 1, 'timers' => 1, 'asked' => 1), $out, $script);
	});
}

function test_kiosk_counts_a_scrolling_finger_as_activity()
{
	$code = <<<'JS'
var page = tab({activity: true});
advance(40, function () { page.fire('touchmove'); });
var scrolling = page.count('software_kiosk_dialog');
advance(31);
out = {scrolling: scrolling, after: page.count('software_kiosk_dialog')};
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array('scrolling' => 0, 'after' => 1), $out, $script);
	});
}

function test_kiosk_warning_is_a_modal_dialog_with_buttons_and_a_name()
{
	$code = <<<'JS'
var page = tab({activity: true});
advance(30);
var dialog = page.find('software_kiosk_dialog');
var status = page.find('software_kiosk_dialog_status');
var told = [];
out = {
    dialog: [dialog.tag, dialog.open, page.find(dialog.attributes['aria-labelledby']) !== null, page.find(dialog.attributes['aria-describedby']) !== null],
    tags: ['software_kiosk_dialog_continue_button', 'software_kiosk_dialog_logout_button', 'software_kiosk_logout_button'].map(function (id) { return page.find(id).tag; }),
    time: page.find('software_kiosk_dialog_countdown_seconds') !== null
};
page.fire('mousemove');
advance(12, function () { if (status.textContent && told[told.length - 1] !== status.textContent) { told.push(status.textContent); } });
out.told = told;
out.shown = page.find('software_kiosk_dialog_countdown_seconds').textContent;
page.on_top = {parentNode: null};
advance(0.5);
out.raised = [page.opened, page.on_top === dialog];
page.press('software_kiosk_dialog_continue_button');
advance(20);
out.after = [page.count('software_kiosk_dialog'), page.went];
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array('dialog', true, true, true), $out['dialog'], $script . ': a modal dialog with a name and a description');
		pg_assert_same(array('button', 'button', 'button'), $out['tags'], $script . ': the keyboard reaches Continue and both Exit buttons');
		pg_assert_same(array('10 seconds', '5 seconds'), $out['told'], $script . ': the time left is not read out every second');
		pg_assert_same('3 seconds', $out['shown'], $script . ': the time left is shown every second');
		pg_assert_same(array(2, true), $out['raised'], $script . ': a pop-up opened later does not stay above the warning');
		pg_assert_same(array(0, ''), $out['after'], $script . ': Continue closes the warning and the time starts again');
	});
}

function test_kiosk_is_not_reset_while_another_tab_is_used()
{
	$code = <<<'JS'
var first = tab({activity: true, hidden: true});
var second = tab({activity: true, url: '/second'});
advance(120, function () { second.fire('mousemove'); });
out = [first.went, second.went, second.count('software_kiosk_dialog')];
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array('', '', 0), $out, $script);
	});
}

function test_kiosk_is_reset_once_and_the_other_tabs_leave_the_last_visitors_page()
{
	// The reset empties localStorage; the kiosk starts again on /start.
	$code = <<<'JS'
var first = tab({activity: true, url: '/my-account', hidden: true});
var second = tab({activity: true, url: '/second'});
advance(46);
out = {reset: second.went, waits: [first.went, first.gone(), first.context.document.title]};
storage = {};
advance(1);
var start = tab({url: '/start'});
advance(1);
out.first = first.went;
advance(100);
out.start = [start.went, start.count('software_kiosk_logout_button')];
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same('/pinegrap/kiosk.php?action=logout&token=t', $out['reset'], $script . ': the tab in use resets');
		pg_assert_same(array('', true, ''), $out['waits'], $script . ': the other hides its page and sends no second reset');
		pg_assert_same('https://example.test/start', $out['first'], $script . ': and goes to where the kiosk starts');
		pg_assert_same(array('', 0), $out['start'], $script . ': the start page waits for the next visitor');
	});
}

function test_kiosk_page_kept_by_the_browser_does_not_come_back_after_a_reset()
{
	$code = <<<'JS'
var page = tab({activity: true, url: '/my-account'});
page.press('software_kiosk_logout_button');
storage = {};
var start = tab({url: '/start'});
page.fire('pageshow', {persisted: true});
out = [page.gone(), page.went];
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array(true, 'https://example.test/start'), $out, $script);
	});
}

// A tablet at a stand whose connection comes and goes: the browser's own error
// page has no timer, so a reset that ended on it left the kiosk there.
function test_kiosk_waits_for_the_connection_before_it_leaves_the_page()
{
	$code = <<<'JS'
var state = 'error';
var page = tab({activity: true, url: '/form', net: function () { return state; }});
advance(46);
var waiting = page.find('software_kiosk_waiting');
out = {offline: [page.went, waiting !== null, page.find('software_kiosk_logout_button') === null, page.context.document.title], tried: page.tried};
state = 'down';
advance(10);
out.refused = page.went;
state = 'silent';
advance(30);
out.silent = page.went;
state = 'ok';
advance(20);
out.back = page.went;

var other = tab({activity: true, url: '/form', net: function () { return 'ok'; }});
other.press('software_kiosk_logout_button');
out.online = [other.went, other.find('software_kiosk_waiting') === null];
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array('', true, true, ''), $out['offline'], $script . ': the page stays, without what the last visitor left on it');
		pg_assert_same('/pinegrap/kiosk.php?action=keep_alive', $out['tried'], $script . ': the site is asked first');
		pg_assert_same('', $out['refused'], $script . ': an error answer is no connection either');
		pg_assert_same('', $out['silent'], $script . ': nor is no answer');
		pg_assert_same('/pinegrap/kiosk.php?action=logout&token=t', $out['back'], $script . ': the reset follows once the site answers');
		pg_assert_same(array('/pinegrap/kiosk.php?action=logout&token=t', true), $out['online'], $script . ': with a connection Exit resets at once');
	});
}

function test_kiosk_page_in_a_frame_only_passes_the_activity_on()
{
	$code = <<<'JS'
var page = tab({activity: true});
var frame = tab({activity: true, top: page});
advance(40, function () { frame.fire('keydown'); });
out = [frame.count('software_kiosk_logout_button'), frame.intervals.length, page.count('software_kiosk_dialog')];
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array(0, 0, 0), $out, $script);
	});
}

function test_kiosk_begins_afresh_when_the_browser_was_closed_meanwhile()
{
	$code = <<<'JS'
tab({activity: true}).fire('mousemove');
tabs = [];
clock += 86400000;
var page = tab({});
advance(60);
out = [page.went, page.count('software_kiosk_logout_button')];
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array('', 0), $out, $script);
	});
}

function test_kiosk_exit_button_goes_above_the_cookie_notice()
{
	$code = <<<'JS'
var page = tab({activity: true});
var button = page.find('software_kiosk_logout_button');
var card = page.context.document.createElement('div');
card.id = 'pg-cc-card';
card.getBoundingClientRect = function () { return {left: 12, right: 378, top: 640, bottom: 832, height: 192}; };
button.getBoundingClientRect = function () { return {left: 307}; };
page.context.innerHeight = 844;
page.context.document.body.appendChild(card);
advance(0.5);
out = [button.style.bottom];
card.hidden = true;
advance(0.5);
out.push(button.style.bottom);
JS;

	kiosk_page_script_test_run($code, function ($out, $script) {
		pg_assert_same(array('204px', ''), $out, $script);
	});
}
