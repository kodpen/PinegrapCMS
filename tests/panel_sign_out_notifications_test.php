<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Signing out takes down the notifications the panel showed on this device,
 * and so does the first panel page of another person. sw.js runs in Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_panel_sign_out_notifications_worker_closes_them()
{
	if (trim((string) @shell_exec('command -v node 2>/dev/null')) === '') {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgsw');
	file_put_contents($file, 'var on = {}, closed = 0, wait = [];'
		. 'global.self = { location: { href: "https://shop.test/pinegrap/sw.js?v=1" }, addEventListener: function (n, f) { on[n] = f; },'
		. ' registration: { getNotifications: function () { return Promise.resolve([1, 2].map(function () { return { close: function () { closed++; } }; })); } } };'
		. 'require("vm").runInThisContext(require("fs").readFileSync(' . json_encode(PG_FUNCTIONS_DIR . '/sw.js') . ', "utf8"));'
		. 'function say(d) { on.message({ data: d, waitUntil: function (p) { wait.push(p); } }); }'
		. 'say(null); say({ pg: "call-ring" });'
		. 'Promise.all(wait).then(function () { var before = closed; say({ pg: "person-left" });'
		. ' Promise.all(wait).then(function () { console.log(JSON.stringify([before, closed])); }); });');
	$out = (string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	pg_assert_same('[0,2]', trim($out), 'only that word closes what is shown');
}

function test_panel_sign_out_notifications_page_says_so()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(3, substr_count($js, 'pg_notifications_put_away('), 'defined, at "Logout" and at the page of another person');
}
