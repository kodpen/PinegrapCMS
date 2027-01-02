<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Compare in the designer" on a proposal's line in a Workspace channel:
 * the link the line gets, the request the Studio's Assistant tab adds for
 * it, drawn after the talk's lines and never moving "Show earlier", the reason the
 * window's Apply is off (a page somebody else has open follows the held
 * card's rule) and the Studio opening Compare instead of applying.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// Runs `$code` in Node with designer_ai.js's pure rules loaded; its `out`
// comes back decoded. Null when Node cannot run.
function designer_ai_compare_channel_test_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {}, document = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js') . "\n"
		. "var C = window.PgDesignerAICompare, L = window.PgDesignerAIList, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$tmp = @tempnam(sys_get_temp_dir(), 'pgai');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The channel's line links to the Studio with Compare open only for an
// open page proposal the viewer may open: no component, no picture, no
// closed proposal.
function test_designer_ai_compare_channel_url()
{
	$url = 'https://x.test/pg/edit_system_style.php?id=3&page=7&ai_proposal=11';
	$open = array('status' => 'pending', 'can_open' => true, 'edit_url' => $url, 'component_id' => 0, 'picture' => null);

	pg_assert_same($url . '&ai_compare=1', pg_design_ai_ws_compare_url($open), 'an open page proposal');
	pg_assert_same('', pg_design_ai_ws_compare_url(array_merge($open, array('status' => 'applied'))), 'an applied one has no Compare');
	pg_assert_same('', pg_design_ai_ws_compare_url(array_merge($open, array('can_open' => false))), 'nothing the viewer may not open');
	pg_assert_same('', pg_design_ai_ws_compare_url(array_merge($open, array('component_id' => 5))), 'a shared component opens alone');
	pg_assert_same('', pg_design_ai_ws_compare_url(array_merge($open, array('picture' => array('url' => 'p.png')))), 'a picture has Place, not Compare');
	pg_assert_same('', pg_design_ai_ws_compare_url(array_merge($open, array('edit_url' => ''))), 'no link, no Compare');
}

// The same address from a proposal's row, as the API answers it: a page
// that is gone has none, nor has a decided proposal.
function test_designer_ai_compare_channel_path()
{
	$code = pg_test_function_source('pg_design_ai_compare_path');
	$code = str_replace(array('function pg_design_ai_compare_path(', 'pg_design_ai_proposal_target('), array('function compare_path_test(', 'compare_path_test_target('), $code);
	eval($code . ' function compare_path_test_target($row) { return $row["page_id"] > 0 ? array("page_id" => $row["page_id"]) : null; }');

	$row = array('status' => 'pending', 'page_id' => 7);
	$present = array('status' => 'pending', 'edit_url' => 'edit_system_style.php?id=3&page=7&ai_proposal=11', 'component_id' => 0, 'picture' => null);

	pg_assert_same($present['edit_url'] . '&ai_compare=1', compare_path_test($row, $present), 'a waiting page proposal, whoever left it');
	pg_assert_same('', compare_path_test(array('status' => 'applied') + $row, $present), 'a decided one');
	pg_assert_same('', compare_path_test(array('page_id' => 0) + $row, $present), 'a page that is gone');
	pg_assert_same('', compare_path_test($row, array('component_id' => 5) + $present), 'a shared component');
	pg_assert_same('', compare_path_test($row, array('picture' => array('url' => 'p.png')) + $present), 'a picture');
	pg_assert_same('', compare_path_test(null), 'no proposal');
}

// The Compare window says what was left out of the proposal, in the words
// of its card.
function test_designer_ai_compare_channel_left_out()
{
	$card = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	$window = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_compare.js');

	pg_assert_true(preg_match("/note: [^\n]*resp\.dropped[^\n]*t\('dropped'/", $card) === 1, 'the card hands the line over');
	pg_assert_true(preg_match('/sd-cmp-left-out[^;]*esc\w*\(o\.note\)/', $window) === 1, 'the window draws it escaped');
}

// The request a channel's proposal was made in joins the tab's list once,
// in its place by id (newest first), marked as the linked one.
function test_designer_ai_compare_channel_with_linked()
{
	$list = array(array('id' => 30), array('id' => 20));

	pg_assert_same(array(array('id' => 30), array('id' => 25, 'linked' => true), array('id' => 20)),
		pg_design_ai_with_linked($list, array('id' => 25)), 'placed by id');
	pg_assert_same(array(array('id' => 30), array('id' => 20), array('id' => 4, 'linked' => true)),
		pg_design_ai_with_linked($list, array('id' => 4)), 'an older one goes last');
	pg_assert_same(array(array('id' => 40, 'linked' => true), array('id' => 30), array('id' => 20)),
		pg_design_ai_with_linked($list, array('id' => 40)), 'a newer one goes first');
	pg_assert_same($list, pg_design_ai_with_linked($list, array('id' => 20)), 'one already listed is not doubled');
	pg_assert_same($list, pg_design_ai_with_linked($list, null), 'none, the list as it was');
}

// The linked card is no line of the talk: it is drawn after the talk's
// lines, and "Show earlier" asks before the oldest line, never before it.
function test_designer_ai_compare_channel_oldest()
{
	$res = designer_ai_compare_channel_test_node('var here = { id: 9, here: "studio:7", here_label: "Home" };'
		. ' var rows = L.talk([{ id: 5, here: true, place: "studio:7", label: "Home", request: 70 }], [{ id: 70, talk_id: 9, message_id: 5 }, { id: 4, linked: true, talk_id: 3, message_id: 2 }], here, false);'
		. ' out = rows.map(function (r) { return r.kind + ":" + (r.request || ""); });');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('place:', 'card:70', 'card:4'), $res, 'the linked card comes last, under the page\'s place');
}

// Why the window's Apply is off, as a key of the tab's words: view mode,
// a page somebody else has open (the held card's sentence), another page,
// the preview's refusal, a proposal that changes nothing.
function test_designer_ai_compare_channel_off()
{
	$res = designer_ai_compare_channel_test_node('out = ['
		. ' C.off({ mayEdit: true, held: false, path: "canvas", st: "apply" }),'
		. ' C.off({ mayEdit: false, held: false, path: "canvas", st: "apply" }),'
		. ' C.off({ mayEdit: false, held: true, path: "canvas", st: "apply" }),'
		. ' C.off({ mayEdit: true, held: false, path: "other", st: "apply" }),'
		. ' C.off({ mayEdit: true, held: false, path: "canvas", st: "refused" }),'
		. ' C.off({ mayEdit: true, held: false, path: "page", st: "unchanged" }),'
		. ' C.off({ mayEdit: false, held: true, path: "page", st: "refused" })];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('', 'view_only', 'held', 'other_page', 'refused', 'unchanged', 'held'), $res, 'the reason Apply is off');
}

// The channel line's button and the Studio's side: the link opens the
// Studio, which asks for the linked request, opens the tab on the card and
// opens Compare instead of applying.
function test_designer_ai_compare_channel_source()
{
	$ws = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$ai = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	pg_assert_true(strpos($ws, 'proposal.compare_url') !== false && strpos($ws, "t('design_compare')") !== false, 'the channel line draws Compare in the designer');
	pg_assert_true(strpos($php, "'design_compare'") !== false && strpos($php, "'compare_url'") !== false, 'the server sends the words and the link');
	pg_assert_true(strpos($php, "\$_GET['ai_compare']") !== false, 'the Studio reads the link');
	pg_assert_true(strpos($ai, 'cfg.compare') !== false && (bool) preg_match('/cfg\.compare[\s\S]{0,1600}compareFromLink\(proposal/', $ai), 'the Studio opens Compare for the linked proposal');
	pg_assert_true(strpos($ai, 'proposal_id: linkedId(') !== false, 'every list read asks for the linked request');
}
