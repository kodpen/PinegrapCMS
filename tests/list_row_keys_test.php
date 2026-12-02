<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Keys in a list table driver row (assets/js/pg_list_table.js,
 * Driver.prototype.key) run in Node: a row's own link or button keeps Enter
 * and Space, a field keeps every key.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the script after the driver in Node and answers what it printed as
// JSON; null when Node cannot run.
function list_row_keys_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pglrk');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_list_table.js')
		. "\nvar T = window.PGListTable;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Keys in a row: Enter opens the row and Space selects it only when the row
// itself has the focus. A control of the row (the name link, Preview, an
// e-mail address, the SEO score, a row button) takes Enter and Space as its
// own; a field keeps every key, Ctrl+A among them.
function test_list_row_keys_leave_controls_alone()
{
	$result = list_row_keys_test_node(<<<'JS'
function node(tag, parent) {
    return { tagName: tag, parentNode: parent || null,
        closest: function (sel) {
            for (var n = this; n; n = n.parentNode) {
                var ok = sel.split(',').some(function (s) {
                    s = s.trim();
                    if (s === 'tr[data-pg-id]') { return n.tagName === 'TR'; }
                    return s.split(/[\[:]/)[0].toUpperCase() === n.tagName;
                });
                if (ok) { return n; }
            }
            return null;
        } };
}
var row = node('TR'); row.getAttribute = function () { return '7'; };
var td = node('TD', row);
var link = node('A', td), button = node('BUTTON', td), input = node('INPUT', td);
function press(target, key, ctrl) {
    var log = [], prevented = false;
    var self = { total: 3,
        selection: { count: function () { return 0; }, toggle: function (id) { log.push('toggle ' + id); } },
        open: function () { log.push('open'); }, paint: function () {}, selectAll: function () { log.push('all'); },
        replace: function () {} };
    T.Driver.prototype.key.call(self, { key: key, ctrlKey: !!ctrl, metaKey: false, shiftKey: false, target: target,
        preventDefault: function () { prevented = true; } });
    return log.join(',') + (prevented ? ' prevented' : '');
}
console.log(JSON.stringify({
    rowEnter: press(row, 'Enter'), rowSpace: press(row, ' '), cellEnter: press(td, 'Enter'),
    linkEnter: press(link, 'Enter'), buttonEnter: press(button, 'Enter'), buttonSpace: press(button, ' '),
    inputSpace: press(input, ' '), inputSelectAll: press(input, 'a', true), linkSelectAll: press(link, 'a', true)
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('open prevented', $result['rowEnter'], 'Enter on the row opens it');
	pg_assert_same('toggle 7 prevented', $result['rowSpace'], 'Space on the row selects it');
	pg_assert_same('open prevented', $result['cellEnter'], 'Enter on a plain cell opens the row');
	pg_assert_same('', $result['linkEnter'], 'Enter on a link of the row follows that link');
	pg_assert_same('', $result['buttonEnter'], 'Enter on a row button presses it');
	pg_assert_same('', $result['buttonSpace'], 'Space on a row button presses it');
	pg_assert_same('', $result['inputSpace'], 'Space in a field types a space');
	pg_assert_same('', $result['inputSelectAll'], 'Ctrl+A in a field selects its text');
	pg_assert_same('all prevented', $result['linkSelectAll'], 'Ctrl+A elsewhere in the table selects every row');
}
