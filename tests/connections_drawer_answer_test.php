<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the drawer of a provider on Connections that opens with the
 * screen: what a refused save or a failed connect said is told inside it,
 * under the field at fault or at the top of the body, as the page's notice
 * lies behind the drawer. The function is run under node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_connections_drawer_tells_the_answer_inside()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/connections.php');

	pg_assert_same(1, preg_match('/^\tvar tellInside = function \(drawer\) \{.*?^\t\};$/ms', $source, $found), 'tellInside() is found');
	pg_assert_contains('pgUI.ready(function () { if (openDrawer(drawer.id) && first) { tellInside(drawer); } });', $source, 'the drawer that opens with the screen is told');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0 && !empty($found[0])) ? @tempnam(sys_get_temp_dir(), 'pgconnanswer') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, str_replace("\\'", "'", $found[0]) . '
function box(kind, text) {
	return { kind: kind, closest: function () { return null; }, querySelector: function () { return { textContent: " " + text + " " }; }, cloneNode: function () { return { kind: kind, text: text, classList: { add: function () {} } }; } };
}
function run(boxes, invalid) {
	var told = [], put = [];
	var field = { focus: function () { told.push("focus"); }, scrollIntoView: function () { told.push("seen"); } };
	global.document = { querySelectorAll: function () { return boxes; } };
	global.window = { pgFieldInvalid: function (el, on, text) { told.push(text); } };
	tellInside({ querySelector: function (what) {
		return (what === ".drawer-body") ? { prepend: function () { put = [].slice.call(arguments).map(function (one) { return one.text; }); } } : (invalid ? field : null);
	} });
	return [told, put];
}
console.log(JSON.stringify([
	run([box("software_error", "The client ID is too long.")], true),
	run([box("software_error", "Amazon refused the token.")], false),
	run([box("software_notice", "Dropbox is connected.")], false),
	run([], true)
]));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$ran = json_decode(implode("\n", $out), true);

	pg_assert_same(array(array('The client ID is too long.', 'focus', 'seen'), array()), $ran[0], 'under the field at fault, which is brought into sight; no second copy');
	pg_assert_same(array(array(), array('Amazon refused the token.')), $ran[1], 'a refusal that names no field stands at the top');
	pg_assert_same(array(array(), array('Dropbox is connected.')), $ran[2], 'and so does what went well');
	pg_assert_same(array(array(), array()), $ran[3], 'nothing said, nothing drawn');
}
