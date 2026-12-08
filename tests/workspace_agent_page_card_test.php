<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card of a live page (includes/workspace/page_card.php,
 * assets/js/workspace_page_card.js): the card's state from the versions,
 * the frame's sandbox, and what the script keeps to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_card.php');

function ws_test_page_card_version_row($no, $handle, $source = 'agent')
{
	return array(
		'version_id' => $no * 10, 'version_no' => $no, 'source' => $source, 'size' => 10, 'user_id' => 0, 'created_at' => 0,
		'doc_json' => ws_page_version_doc(array('id' => $no, 'kind' => 'app', 'handle' => $handle)),
	);
}

function test_workspace_agent_page_card_state()
{
	pg_assert_same(null, ws_page_card_state(array(), true), 'no versions, no page');

	$one = ws_page_card_state(array(ws_test_page_card_version_row(1, 'reports')), true);
	pg_assert_same('reports', $one['by'], 'the maker is the first version\'s agent');
	pg_assert_same('', $one['edited_by'], 'the first version is no edit');
	pg_assert_same(false, $one['can_undo'], 'nothing to undo');
	pg_assert_same(1, $one['version']);

	$edited = ws_page_card_state(array(
		ws_test_page_card_version_row(1, 'reports'),
		ws_test_page_card_version_row(2, 'charts'),
	), true);
	pg_assert_same('reports', $edited['by']);
	pg_assert_same('charts', $edited['edited_by'], 'the newest agent version after the first is an edit');
	pg_assert_same(true, $edited['can_undo']);
	pg_assert_same(2, $edited['version']);

	$reader = ws_page_card_state(array(
		ws_test_page_card_version_row(1, 'reports'),
		ws_test_page_card_version_row(2, 'charts'),
	), false);
	pg_assert_same(false, $reader['can_undo'], 'a reader who may not write cannot undo');
	pg_assert_same('charts', $reader['edited_by'], 'but sees who edited');

	$undone = ws_page_card_state(array(
		ws_test_page_card_version_row(1, 'reports'),
		ws_test_page_card_version_row(2, 'charts'),
		ws_test_page_card_version_row(3, 'reports', 'restore'),
	), true);
	pg_assert_same('', $undone['edited_by'], 'an Undo ends the mark');
	pg_assert_same(false, $undone['can_undo']);
	pg_assert_same(3, $undone['version']);
}

function test_workspace_agent_page_card_frame_and_script()
{
	pg_assert_same('allow-scripts', pg_guarded_frame_panel_sandbox('script'), 'the card frames the shell without allow-same-origin');

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_page_card.js');
	pg_assert_true(strpos($js, 'allow-same-origin') === false, 'the script never widens the sandbox');
	pg_assert_true(strpos($js, "setAttribute('sandbox', page.sandbox)") !== false, 'the sandbox comes from the server');
	pg_assert_true(strpos($js, 'innerHTML') === false, 'the source is shown as text, never as markup');
	pg_assert_true(strpos($js, 'frameOf(event.source)') !== false, 'a height is taken only from a frame the card made');

	$bundle = pg_js_bundles();
	pg_assert_true(in_array('assets/js/workspace_page_card.js', $bundle['assets/js/workspace.min.js'], true), 'served in the workspace bundle');

	$strings = ws_page_card_js_strings();
	pg_assert_true(strpos($strings['page_by'], '{1}') !== false, 'the maker\'s line names the agent');

	// The frame's address is in the software's folder: without it a site
	// whose panel sits under /pinegrap/ framed its own 404 page.
	$card = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/page_card.php');
	pg_assert_true(strpos($card, "PATH . SOFTWARE_DIRECTORY . '/live_page.php?message='") !== false, 'the frame is live_page.php beside the panel');
}

// The frame's height in the card: the page's, within 120-640 px and at most
// 60% of the window, so on a phone the whole frame fits in the conversation.
// Under Node, with the script loaded against stand-in window and document.
function test_workspace_agent_page_card_frame_height()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$script = "'use strict';\nvar noop = function () {};\n"
		. "var window = {addEventListener: noop};\nvar document = {addEventListener: noop};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_page_card.js') . "\n"
		. "var f = window.PGWsPageCard.cardHeight;\n"
		. "console.log(JSON.stringify([f(2056, 0), f(2056, 1200), f(2056, 844), f(2056, 664), f(300, 844), f(40, 844), f(2056, 150), f(NaN, 844), f(450.6, 0)]));\n";
	$file = tempnam(sys_get_temp_dir(), 'pgpagecard');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($answer), 'Node printed JSON: ' . implode("\n", $out));
	pg_assert_same(array(640, 640, 506, 398, 300, 120, 120, 120, 451), $answer,
		'a tall page: 640 px on a tall window, 60% of a phone\'s; a short page its own height; never under 120 px');

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_page_card.js');
	pg_assert_true(strpos($js, 'box.requestFullscreen') === false, 'full screen is the layer and the root, never the box');
	pg_assert_true(strpos($js, 'root.requestFullscreen()') !== false, 'the document goes full screen behind the layer where it can');
	pg_assert_true(strpos($js, "style.position = 'fixed'") !== false, 'the layer covers the window where there is no full screen');
	pg_assert_true(strpos($js, "entry.box.setAttribute('popover', 'manual')") !== false && strpos($js, 'entry.box.showPopover()') !== false,
		'the layer rises into the top layer: .ws-app is a fixed stacking context under the panel\'s top bar');
}

// Faults of the card's script (bug hunt, 2026-12-08): the Open button's
// icon, Copy on a site without HTTPS, a second drawing of the same message,
// and an older View source answer arriving last.
function test_workspace_agent_page_card_script_faults()
{
	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_page_card.js');

	pg_assert_true(strpos($js, "'bi me-1 '") === false, 'the Open button\'s icon takes no margin beside the look button\'s gap');
	pg_assert_true(strpos($js, 'navigator.clipboard && window.isSecureContext') !== false && strpos($js, "document.execCommand('copy')") !== false,
		'Copy works on a site without HTTPS: the clipboard API only in a secure context, else a field in the drawer');
	pg_assert_true(strpos($js, 'if (navigator.clipboard) {') === false, 'Copy never does nothing without the clipboard API');
	pg_assert_true(strpos($js, '!document.contains(running.box) && document.contains(root)') !== false,
		'a second drawing of the message (the Files list) never takes the running page from the conversation');
	pg_assert_true(strpos($js, 'entry.onClose()') !== false, 'the card that opened a page reads Open again when it is closed from elsewhere');
	pg_assert_true(strpos($js, 'asked !== sourceAsked') !== false, 'an older View source answer never replaces the version picked last');
}
