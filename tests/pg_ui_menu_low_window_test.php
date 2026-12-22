<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A panel menu in a low window (assets/js/pg_ui.js): a menu placed against
 * the window cannot be scrolled into sight with the page, so where neither
 * side of its button has the room it slides back inside the window, and one
 * taller than the window scrolls. Run under Node with a made-up position,
 * as Floating UI hands it to a middleware.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_ui_menu_low_window_test_harness()
{
	return <<<'JS'
var SOURCE = require('fs').readFileSync(process.argv[2], 'utf8');
function Menu(strategy) { this._config = { strategy: strategy }; }
Menu.prototype._getFloatingMiddleware = function () { return [{ name: 'flip' }]; };
var win = { document: { addEventListener: function () {} }, innerHeight: 360, bootstrap: { Dialog: function () {}, Menu: Menu } };
new Function('window', 'document', SOURCE)(win, win.document);

// The menu `y` px and its button `at0` px below their containing block (the
// button right above the menu unless told), whose own top lies `block` px
// down the window.
function place(strategy, y, height, block, at0) {
    var style = {}, chain = new Menu(strategy)._getFloatingMiddleware(), at = y, button = at0 === undefined ? y - 32 : at0;
    chain.slice(1).forEach(function (m) {
        var got = m.fn({ x: 5, y: at, rects: { reference: { x: 0, y: button, width: 30, height: 30 }, floating: { width: 200, height: height } },
            elements: { floating: { style: style }, reference: { getBoundingClientRect: function () { return { top: button + block }; } } } });
        if (got && got.y !== undefined) { at = got.y; }
    });
    return { y: at, max: style.maxHeight || '', scroll: style.overflowY || '' };
}

setTimeout(function () {
    console.log(JSON.stringify({
        fits: place('fixed', 100, 200, 0),
        low: place('fixed', 239, 216, 0),
        moved: place('fixed', 139, 216, 100),
        tall: place('fixed', 239, 500, 0),
        above: place('fixed', -60, 200, 0, 142),
        gone: place('fixed', -300, 200, 0, -332),
        page: place('absolute', 239, 216, 0)
    }));
}, 0);
JS;
}

function test_pg_ui_menu_stays_inside_a_low_window()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'node is not installed');

		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pguilow');
	file_put_contents($file, pg_ui_menu_low_window_test_harness());
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(dirname(__DIR__) . '/pinegrap/assets/js/pg_ui.js') . ' 2>&1', $out, $code);
	unlink($file);
	$r = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($r), 'harness ran: ' . implode("\n", $out));

	if (!is_array($r)) {
		return;
	}

	$as_it_was = array('max' => '', 'scroll' => '');
	pg_assert_same(array('y' => 100) + $as_it_was, $r['fits'], 'a menu with room stays under its button');
	pg_assert_same(array('y' => 136) + $as_it_was, $r['low'], 'a menu past the bottom edge slides up to 8 px from it');
	pg_assert_same(array('y' => 36) + $as_it_was, $r['moved'], 'the window is measured, not the containing block');
	pg_assert_same(array('y' => 8, 'max' => 'calc(100vh - 16px)', 'scroll' => 'auto'), $r['tall'], 'a menu taller than the window scrolls');
	pg_assert_same(array('y' => 8) + $as_it_was, $r['above'], 'a menu flipped past the top edge comes down');
	pg_assert_same(array('y' => -300) + $as_it_was, $r['gone'], 'a menu leaves with a button scrolled out of sight');
	pg_assert_same(array('y' => 239) + $as_it_was, $r['page'], 'a menu that scrolls with the page is left alone');
}
