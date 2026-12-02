<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The dashboard's "Set up your site" card asks "What is this site for?" by
 * itself only while no other dialog is open: Site Settings opened from a
 * #settings address keeps it back until it closes.
 */

// Runs pg_dash_cards_launch.js in Node with a stub DOM and pgUI, renders the
// card once per case and reports whether the purpose dialog was built.
// null without Node.
function _test_launch_purpose_asked(array $cases)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_launch.js');
	$script = <<<'JS'
'use strict';
function fake() {
    var node = {
        hidden: false, id: '', style: {}, children: [],
        classList: { add: function () {}, remove: function () {}, contains: function () { return false; } },
        appendChild: function (c) { node.children.push(c); return c; },
        setAttribute: function () {}, getAttribute: function () { return null; },
        addEventListener: function () {}, querySelector: function () { return null; },
        querySelectorAll: function () { return []; }, remove: function () {}, focus: function () {}
    };
    return node;
}
var listeners = {};
var state = { hash: '', open: false, built: 0 };
global.window = global;
global.location = { get hash() { return state.hash; } };
global.document = {
    body: fake(),
    visibilityState: 'visible',
    createElement: function () { return fake(); },
    addEventListener: function (type, fn) { listeners[type] = fn; }
};
global.$ = { ajax: function () { return { done: function () { return { fail: function () {} }; } }; } };
global.pgUI = {
    anyOpen: function (kind) { return kind === 'dialog' && state.open; },
    dialog: {
        build: function () { state.built++; return { body: fake(), title: { id: 't' }, footer: fake(), root: fake() }; },
        show: function () {}, hide: function () { return { then: function () {} }; }, on: function () {}
    }
};
var reloads = 0;
global.pgDash = {
    el: function () { return fake(); },
    cardMenu: function () {}, menu: function () { return fake(); },
    reload: function (entry) { reloads++; pgDash.renderers.launch(fake(), data, entry); },
    frame: function () { return true; }
};
var data = { ask: true, labels: {}, status: { tone: 'amber', text: '' }, rows: [], purposes: [] };
JS;
	$script .= "\n" . $source . "\n"
		. 'var cases = ' . json_encode($cases) . ";\n"
		. <<<'JS'
var result = cases.map(function (c) {
    state.hash = c.hash; state.open = c.open; state.built = 0;
    pgDash.renderers.launch(fake(), data, { id: 'launch' });
    var first = state.built;
    if (c.close) {
        state.open = false; state.hash = '';
        listeners.close({ target: { id: 'pg_settings_modal' } });
    }
    return [first, state.built];
});
console.log(JSON.stringify(result));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pglaunchpurpose');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	return $code === 0 ? json_decode((string) end($out), true) : null;
}

function test_launch_purpose_waits_while_site_settings_is_open()
{
	// Each case runs in its own Node process: the card asks once per page.
	$open = _test_launch_purpose_asked(array(array('hash' => '#settings/seo', 'open' => true, 'close' => true)));
	if ($open === null) {
		return;
	}
	pg_assert_same(0, $open[0][0], 'Site Settings is open: the question is not built on top of it');
	pg_assert_same(1, $open[0][1], 'Site Settings closed: the redrawn card asks');

	$loading = _test_launch_purpose_asked(array(array('hash' => '#settings/seo', 'open' => false, 'close' => false)));
	pg_assert_same(0, $loading[0][0], 'a #settings address whose dialog is still loading keeps the question back');

	$other = _test_launch_purpose_asked(array(array('hash' => '', 'open' => true, 'close' => false)));
	pg_assert_same(0, $other[0][0], 'another open dialog keeps the question back');

	$plain = _test_launch_purpose_asked(array(array('hash' => '', 'open' => false, 'close' => false)));
	pg_assert_same(1, $plain[0][0], 'nothing open: the card asks at once');
}
