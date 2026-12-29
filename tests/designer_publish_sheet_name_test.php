<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page without a name in the visual designer's Publish sheet
 * (assets/js/pg_designer_publish.js): which pages ask for their name before
 * the save, and the editor's part of it. The script runs under Node; on a
 * machine without Node those runs are skipped.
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

// The decoded JSON `$expr` prints after the sheet script is loaded; null
// without Node.
function designer_publish_sheet_name_test_eval($expr)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgsdnam');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js')
		. "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// Every page the save would write counts, ticked or not; a saved page held
// out of the save does not, a page never saved does even then.
function test_designer_publish_sheet_nameless_pages()
{
	$got = designer_publish_sheet_name_test_eval('(function () {'
		. 'var rows = ['
		. '{ key: "a", name: "home", state: "live", changed: false },'
		. '{ key: "b", name: "about", state: "live", changed: true },'
		. '{ key: "c", name: "New Page", unnamed: true, state: "draft", changed: true, fresh: true },'
		. '{ key: "d", name: "New Page", unnamed: true, state: "live", changed: true },'
		. '{ key: "e", name: "New Page", unnamed: true, state: "live", changed: true, fresh: true },'
		. '{ key: "f", name: "New Page", unnamed: true, state: "live", changed: true, locked: true }];'
		. 'return ['
		. 'PgDesignerPublish.nameless(rows, []),'
		. 'PgDesignerPublish.nameless(rows, ["b", "d", "e"]),'
		. 'PgDesignerPublish.nameless(rows.slice(0, 2), []),'
		. 'PgDesignerPublish.nameless(null)'
		. '];})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('c', 'd', 'e'), $got[0], 'the pages without a name the save writes');
	pg_assert_same(array('c', 'e'), $got[1], 'a saved page held out of the save is not written');
	pg_assert_same(array(), $got[2], 'named pages ask for nothing');
	pg_assert_same(array(), $got[3], 'no pages');
}

// The editor says which page has no name ("New Page" is only the words shown
// for it), takes the name typed in the sheet and hands the field's words.
function test_designer_publish_sheet_name_editor_side()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("unnamed: !String(p.page_name || '').trim(),", $js, 'the row says the name is missing');
	pg_assert_contains('set: _pgPublishNameSet,', $js, 'the sheet can give the name');
	pg_assert_contains("need: _sdT('This page needs a name')", $js, 'the words on the card');

	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');
	$publish = substr($sheet, (int) strpos($sheet, "act === 'publish'"));
	$ask = strpos($publish, 'nameless(current, p.hold)');
	$save = strpos($publish, 'bridge.publish(');
	pg_assert_true($ask !== false && $save !== false && $ask < $save, 'the name is asked before the save');
}

// A draft whose folder is gone asks for another before the save, only when it
// is one of those going on the site.
function test_designer_publish_sheet_asks_a_folder()
{
	$got = designer_publish_sheet_name_test_eval('(function () { var rows = ['
		. '{ key: "a", unplaced: "gone", state: "draft" }, { key: "b", unplaced: "", state: "draft" },'
		. '{ key: "c", unplaced: "gone", state: "draft" }, { key: "d", unplaced: "gone", state: "draft", locked: true }];'
		. 'return [PgDesignerPublish.placeless(rows, ["a", "b", "d"]), PgDesignerPublish.placeless(rows, []), PgDesignerPublish.placeless(null)]; })()');

	if ($got !== null) {
		pg_assert_same(array(array('a'), array(), array()), $got);
	}
}
