<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An Assistant proposal card's Compare: the pure rules in
 * assets/js/designer_ai.js (window.PgDesignerAICompare) that choose which
 * cards offer it, which preview a card asks for, the window's state from
 * the preview's answer and the details rows. Runs in Node; skipped where
 * Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs `$code` in Node with window.PgDesignerAICompare loaded as C; its
// `out` comes back decoded. Null when Node cannot run.
function designer_ai_compare_test_node($code)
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

	$file = PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js';

	// No editor: the file stops at its guard, after the pure rules.
	$script = "var window = {}, document = {};\n"
		. file_get_contents($file) . "\n"
		. "var C = window.PgDesignerAICompare, out = null;\n"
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

// Compare is on every card that has Apply or Apply again; a picture's card
// (Place) and a closed proposal have none.
function test_designer_ai_compare_offered()
{
	$res = designer_ai_compare_test_node('out = ['
		. ' C.offered({ status: "pending" }, false), C.offered({ status: "pending" }, true),'
		. ' C.offered({ status: "applied", applied_to: "editor" }, false), C.offered({ status: "applied", applied_to: "editor" }, true),'
		. ' C.offered({ status: "applied", applied_to: "page" }, false), C.offered({ status: "stale" }, false),'
		. ' C.offered({ status: "dismissed" }, false), C.offered({ status: "pending", picture: { url: "x" } }, false), C.offered(null, false)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(true, true, true, false, false, false, false, false, false), $res, 'pending cards and Apply again on the canvas');
}

// The preview follows the card's own Apply: the tab's page on the canvas,
// a set's other page as saved, any other page refused with the card's
// reason.
function test_designer_ai_compare_path()
{
	$res = designer_ai_compare_test_node('out = ['
		. ' C.path({ page_id: 4 }, 4, false), C.path({ page_id: 4 }, 4, true),'
		. ' C.path({ page_id: 9 }, 4, true), C.path({ page_id: 9, component_id: 3 }, 4, true),'
		. ' C.path({ page_id: 9 }, 4, false)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('canvas', 'canvas', 'page', 'page', 'other'), $res, 'the preview a card asks for');
}

// The window's state from the preview's answer.
function test_designer_ai_compare_state()
{
	$res = designer_ai_compare_test_node('out = ['
		. ' C.state({ outcome: "would_apply", unchanged: false }), C.state({ outcome: "would_apply", unchanged: true }),'
		. ' C.state({ outcome: "held", message: "Somebody has it open." }), C.state({ outcome: "stale" }), C.state(null)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array('apply', 'unchanged', 'refused', 'refused', 'refused'), $res, 'apply, changes nothing, cannot be applied');
}

// The details rows: each field that changes, in the settings' order, page
// before design, with its name, before and after in words.
function test_designer_ai_compare_fields()
{
	$res = designer_ai_compare_test_node('var labels = { page_title: "Title", page_sitemap: "Site map", page_meta_tags: "Meta tags", page_search_keywords: "Search keywords",'
		. ' name: "Design name", on: "On", off: "Off", empty: "Empty" };'
		. ' out = ['
		. '  C.fields({ page: { page_sitemap: 0, page_title: "New", page_meta_tags: "[{\"name\":\"robots\",\"content\":\"noindex\"}]" }, design: { name: "Two" } },'
		. '   { page: { page_title: "Old", page_sitemap: "1", page_meta_tags: "" }, design: { name: "One" } }, labels),'
		. '  C.fields({ page: { page_search_keywords: "a, b" } }, null, labels),'
		. '  C.fields({ page: {}, design: {} }, {}, labels), C.fields(null, null, labels)];');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(
		array('name' => 'Title', 'before' => 'Old', 'after' => 'New'),
		array('name' => 'Site map', 'before' => 'On', 'after' => 'Off'),
		array('name' => 'Meta tags', 'before' => 'Empty', 'after' => 'robots = noindex'),
		array('name' => 'Design name', 'before' => 'One', 'after' => 'Two'),
	), $res[0], 'page fields in order, then the design\'s; flags and tags in words');
	pg_assert_same(array(array('name' => 'Search keywords', 'before' => 'Empty', 'after' => 'a, b')), $res[1], 'nothing known before reads as empty');
	pg_assert_same(array(), $res[2], 'no details, no rows');
	pg_assert_same(array(), $res[3], 'no answer, no rows');
}

// The card's button and the window's Apply: Compare stands beside Apply on
// the page card and the set's card, and the window's Apply is the card's.
function test_designer_ai_compare_card_source()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');

	pg_assert_true(strpos($src, 'data-act="compare"') !== false && substr_count($src, 'compareButton(p)') >= 3, 'the page card, its Apply again and the set card draw Compare');
	pg_assert_true(strpos($src, "act === 'compare'") !== false, 'a click on Compare opens the window');
	pg_assert_true((bool) preg_match('/run:\s*function\s*\(\)\s*\{\s*applyCard\(proposal\)/', $src), 'the window\'s Apply runs the card\'s own Apply');
	pg_assert_true(strpos($src, "post('ai_preview'") !== false && strpos($src, "post('ai_preview_page'") !== false, 'both previews are asked');
}
