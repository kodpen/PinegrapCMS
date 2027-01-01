<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the switches of a form turned in the visual editor and not saved
 * yet ("Include in translation", "Use as a collection"): the page they were
 * turned on is a changed page, in the Publish window and for the save. The
 * functions are cut out of the scripts and run under Node (skipped without
 * Node).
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
require_once(__DIR__ . '/designer_blocks_test.php');

// Runs $code after the switches, the changed checks, the hold and the rows
// of the Publish window, on a design of three pages: two on the site, `p11`
// in front, `p12` with a form of its own, and the draft `p13`. Form 40 is a
// form of another design. $code fills `out`.
function _test_form_switch_node($code)
{
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$js = '';

	foreach (array(
		'the switches' => array('    var _swFormColl = {};', '    // Under "Include the contents in translation" of a Form List View'),
		'the flag' => array('    function _cfFlagOn(v) {', '    // The stored form_fields row'),
		'the page of a key' => array('    function _pgPageByKey(key) {', '    // Settings snapshot of a page'),
		'the changed check' => array('    function _pgPageDirty(p) {', '    // ── end of lazy dirty checks'),
		'the design check' => array('    function isDirty(hold) {', '    // ── Leaving'),
		'the posted switches' => array('    function _sdFillFormSwitches(form) {', '    // The flush the last prepareFormData() started'),
		'the unchanged check' => array('    function _pgPageUnchanged(p, t, vr) {', '    // ── Serialise for save'),
		'the hold' => array('    // ── Save writes the open page ──', '    // ── end of Save writes the open page'),
		'the rows' => array('    function _pgPublishRows() {', '    // A name typed in the Publish sheet'),
	) as $name => $marks) {
		$part = _test_blocks_slice($marks[0], $marks[1]);
		pg_assert_true($part !== '', $name . ' found in style_designer.src.js');
		$js .= $part;
	}

	$start = 'var document = { addEventListener: function () {} }, _customFormsCache = [], _formFieldsCache = {};'
		. 'var _sdEditEpoch = 1, _activeKey = "p11", tree = null, _styleBaseline = null, _sharedDirty = {}, _sharedCache = {}, _pgSaveHold = {};'
		. 'var _pages = [], out = null;'
		. 'function _sdT(s) { return s; }'
		. 'function _sdComponentOnly() { return false; } function _sdSharedCatchEdits() {} function _pgTabsRender() {} function _pgTabsPersistActive() {}'
		. 'function _pgReadFieldsIntoPage() {} function _pgStyleJSON() { return ""; } function _pgVariantRunning() { return false; }'
		. 'function _pgVersionDraft() { return false; } function _pgExperimentHeld() { return false; } function _pgScheduleAhead() { return false; } function _pgScheduleDue() { return false; }'
		. 'function createDefaultTree() { return {}; } function collectSharedIds() {}'
		. 'function _cfPageHasOwnForm(t) { return !!(t && t.form); }'
		. 'function _cfPageSettings(p) { return p.formSettings; }'
		. 'function _cfTranslateAnswer(v) { return v !== 0; }'
		. 'function _pgTreeOf(p) { return p.key === _activeKey ? tree : p.tree; }'
		. 'function _pgSettingsJSON(p) { return JSON.stringify({ name: p.page_name, page_draft: p.page_draft }); }'
		. 'function _pgBaselineOf(p) { return JSON.stringify(_pgTreeOf(p)) + "|" + _pgSettingsJSON(p) + "|" + JSON.stringify(p.formSettings || {}); }';
	$setup = '_pages = [{ key: "p11", page_id: 11, page_name: "one", page_draft: 0, access: "edit", tree: { t: 1 } },'
		. '{ key: "p12", page_id: 12, page_name: "two", page_draft: 0, access: "edit", tree: { t: "a|{}", form: 1 }, formSettings: { collection: 0, note: "x|{\"collection\":1}" } },'
		. '{ key: "p13", page_id: 13, page_name: "three", page_draft: 1, access: "edit", tree: { t: 3 } }];'
		. 'function go(key) { _activeKey = key; tree = _pgPageByKey(key).tree; }'
		. 'go("p11"); _pages.forEach(function (p) { p.baseline = _pgBaselineOf(p); });'
		// What the window shows: the changed rows, the names and the ticks.
		. 'function rows() { var r = _pgPublishRows(); return {'
		. ' changed: r.filter(function (x) { return x.changed; }).map(function (x) { return x.key; }),'
		. ' names: r.filter(function (x) { return (x.switches || []).length; }).map(function (x) { return x.key + ":" + x.switches.join("+"); }),'
		. ' ticked: PgDesignerPublish.defaults(r) }; }'
		. 'function posted() { var f = {}; _sdFillFormSwitches({ querySelector: function (s) { var n = s.match(/"(.+?)"/)[1]; return f[n] || (f[n] = {}); } });'
		. ' return [f.form_collections.value, f.form_translate_fields.value]; }';

	$file = @tempnam(sys_get_temp_dir(), 'pgformsw');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js') . "\n"
		. $start . "\n" . $js . "\n" . $setup . "\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// One switch and nothing else: the page it was turned on is a changed row,
// ticked, and the row says which switch.
function test_designer_form_switch_alone_is_a_changed_page()
{
	$out = _test_form_switch_node('
		out = { none: rows() };
		_swTrFieldSet(40, 7, false); out.translate = rows(); _swTrField = {};
		_swFormCollSet(40, true); out.collection = rows();
		go("p12"); out.elsewhere = rows(); _swFormColl = {};
		go("p12"); _swTrFieldSet(12, 8, false); out.own = rows();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(), $out['none']['changed'], 'nothing turned, nothing changed');
	pg_assert_same(array('p11'), $out['translate']['changed'], 'only "Include in translation" was turned');
	pg_assert_same(array('p11', 'p13'), $out['translate']['ticked'], 'and the page comes ticked, beside the draft');
	pg_assert_same(array('p11:translate'), $out['translate']['names'], 'the window names the switch');
	pg_assert_same(array('p11'), $out['collection']['changed'], 'only "Use as a collection" was turned');
	pg_assert_same(array('p11', 'p13'), $out['collection']['ticked']);
	pg_assert_same(array('p11:collection'), $out['collection']['names']);
	pg_assert_same($out['collection'], $out['elsewhere'], 'another tab in front changes nothing');
	pg_assert_same(array('p12:translate'), $out['own']['names'], 'a field of the page\'s own form');
}

// The collection switch of a page's own form is kept in that page's form
// settings: its row says it too, against what was stored.
function test_designer_form_switch_of_the_pages_own_form()
{
	$out = _test_form_switch_node('
		_swFormCollSet(12, true); out = { on: rows() };
		_swFormCollSet(12, false); out.back = rows();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p12:collection'), $out['on']['names']);
	pg_assert_same(array('p12'), $out['on']['changed']);
	pg_assert_same(array(), $out['back']['changed'], 'turned back it is no change');
	pg_assert_same(array(), $out['back']['names']);
}

// The save asks the same place: a page held for Publish keeps its switches
// with it, and only the others are posted.
function test_designer_form_switch_waits_with_its_page()
{
	$out = _test_form_switch_node('
		_swTrFieldSet(40, 7, false); go("p12"); _swTrFieldSet(40, 8, false); _swFormCollSet(41, true);
		go("p13"); out = { hold: _pgSaveHoldNow(), beside: isDirty(["p11", "p12"]), one: isDirty(["p11"]) };
		_pgSaveHold = { p11: true }; out.posted = posted(); out.sent = _swTrFieldSent;
		_swTrFieldsSaved({ 40: { 8: 0 } }); _swFormColl = {}; out.after = rows().names;
		_pgSaveHold = {}; out.rest = posted();
		_pages.shift(); out.closed = isDirty(["p12"]); out.closedPosted = posted();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('p11', 'p12'), $out['hold'], 'both pages wait while the draft in front is saved');
	pg_assert_same(false, $out['beside'], 'a save holding both has nothing of them to write');
	pg_assert_same(true, $out['one']);
	pg_assert_same(array('{"41":1}', '{"40":{"8":0}}'), $out['posted'], 'the held page\'s switch is not posted');
	pg_assert_same(array(40 => array(8 => 0)), $out['sent'], 'nor taken for sent');
	pg_assert_same(array('p11:translate'), $out['after'], 'it is still there after the save');
	pg_assert_same(array('', '{"40":{"7":0}}'), $out['rest'], 'and goes with its own page');
	pg_assert_same(true, $out['closed'], 'a switch whose page is no longer open is the design\'s');
	pg_assert_same(array('', '{"40":{"7":0}}'), $out['closedPosted']);
}

// The words of the row, in the sheet's markup.
function test_designer_form_switch_words()
{
	$sheet = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js');

	foreach (array('translate', 'collection') as $name) {
		pg_assert_contains("'switch-" . $name . "'", $sheet);
	}

	pg_assert_contains("text('switch-' + name)", $js);
}
