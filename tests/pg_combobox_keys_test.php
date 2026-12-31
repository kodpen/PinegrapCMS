<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The keys of an open combobox list (assets/js/pg_fields.js, comboboxKey()).
 * Bootstrap's document handler listens in the capture phase, so they are
 * taken on the window before it: Escape closes the list and leaves the
 * dialog around it, the arrows, Home and End go to the combobox itself.
 * Runs the function under Node against stand-ins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_combobox_keys_test_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/pg_fields.js');
}

// What a key does, by the place it is pressed in; null without Node.
function pg_combobox_keys_test_run()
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

	$source = str_replace("\r\n", "\n", pg_combobox_keys_test_source());
	$start = strpos($source, '    var LIST_KEYS = ');
	$end = strpos($source, "\n    }\n", (int) strpos($source, 'function comboboxKey('));

	if (($start === false) || ($end === false)) {
		return array('error' => 'comboboxKey() was not found');
	}

	$file = tempnam(sys_get_temp_dir(), 'pgcbk');

	file_put_contents($file, substr($source, $start, $end + 6 - $start) . <<<'JS'

var open, calls;
var combobox = {
    hide: function () { calls.push('hide'); open = false; },
    _handleMenuKeydown: function (event) { calls.push('list ' + event.key); }
};
var toggle = { tagName: 'BUTTON', focus: function () { calls.push('focus'); } };
var menu = { previousElementSibling: toggle };
var window = { pgUI: {
    find: function (kind, el) { return (kind === 'combobox' && el === toggle) ? combobox : null; },
    isOpen: function () { return open; }
} };

toggle.closest = function (selector) { return (selector === '.pg-combobox') ? toggle : null; };

function inMenu(tag) {
    return { tagName: tag, closest: function (selector) { return (selector === '.pg-combobox-menu') ? menu : null; } };
}

function press(key, target, shown, composing) {
    open = shown;
    calls = [];
    comboboxKey({ key: key, target: target, isComposing: !!composing,
        preventDefault: function () { calls.push('prevent'); }, stopPropagation: function () { calls.push('stop'); } });
    return calls.join(',');
}

var item = inMenu('BUTTON'), search = inMenu('INPUT'), other = { tagName: 'INPUT', closest: function () { return null; } };
console.log(JSON.stringify({
    escape_item: press('Escape', item, true),
    escape_search: press('Escape', search, true),
    escape_toggle: press('Escape', toggle, true),
    escape_closed: press('Escape', toggle, false),
    escape_other: press('Escape', other, true),
    escape_composing: press('Escape', search, true, true),
    down_item: press('ArrowDown', item, true),
    end_item: press('End', item, true),
    left_item: press('ArrowLeft', item, true),
    down_search: press('ArrowDown', search, true),
    home_search: press('Home', search, true),
    down_toggle: press('ArrowDown', toggle, false),
    tab_item: press('Tab', item, true),
    letter: press('a', item, true)
}));
JS
	);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$json = json_decode(implode("\n", $out), true);

	return ($code === 0 && is_array($json)) ? $json : array('error' => implode("\n", $out));
}

function test_pg_combobox_keys_of_an_open_list()
{
	$r = pg_combobox_keys_test_run();

	if ($r === null) {
		return;
	}

	$closes = 'prevent,stop,hide,focus';

	pg_assert_same(array(
		'escape_item'      => $closes,
		'escape_search'    => $closes,
		'escape_toggle'    => $closes,
		// The second Escape is the dialog's.
		'escape_closed'    => '',
		'escape_other'     => '',
		'escape_composing' => '',
		'down_item'        => 'stop,list ArrowDown',
		'end_item'         => 'stop,list End',
		'left_item'        => 'stop,list ArrowLeft',
		// The search box and the closed field keep their keys.
		'down_search'      => '',
		'home_search'      => '',
		'down_toggle'      => '',
		'tab_item'         => '',
		'letter'           => '',
	), $r);
}

// Before Bootstrap's document handler, which listens in the capture phase.
function test_pg_combobox_keys_are_taken_on_the_window()
{
	pg_assert_contains("window.addEventListener('keydown', comboboxKey, true);", pg_combobox_keys_test_source());
}

// The search box takes the focus before its menu is placed: a scroll to it
// moved a whole dialog out of sight when its drawer was long.
function test_pg_combobox_search_focus_scrolls_nothing()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_fields.js');

	pg_assert_true(strpos($source, 'query.focus({ preventScroll: true });') !== false);
	pg_assert_true(strpos($source, 'query.focus();') === false);
}
