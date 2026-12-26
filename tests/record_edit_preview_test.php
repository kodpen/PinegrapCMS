<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Edit content here" in the designer's Preview: the part recordedit, the
 * core hooks that send the marks and ask before a choice drops changes,
 * and the marks the Preview's own markup carries (_sdRecEditMarkHtml(),
 * run in Node; skipped where Node cannot run).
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

function record_edit_preview_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The function `name` of the editor's source, cut out whole.
function record_edit_preview_cut($src, $name)
{
	$at = strpos($src, 'function ' . $name . '(');
	pg_assert_true($at !== false, $name . ' is in the source');
	$end = strpos($src, "\n    }\n", (int) $at);

	return substr($src, (int) $at, (int) $end - (int) $at + 6);
}

// A part loaded on first use, after the pure list of spots it reads.
function test_record_edit_preview_is_a_part()
{
	$files = pg_designer_part_files();
	pg_assert_true(isset($files['recordedit']), 'the part is registered');
	pg_assert_same(array('assets/js/pg_record_edit_spots.js', 'assets/js/style_designer_recordedit.js'), $files['recordedit']['sources']);
	pg_assert_same('always', $files['recordedit']['when'], 'the core decides when to load it');

	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');
	pg_assert_contains("StyleDesigner.definePart('recordedit',", $part);
	pg_assert_contains('return { holds: holds, html: html, reset: reset, sync: sync };', $part);
	pg_assert_contains("api('record_edit_save', { item_id: R.id, changes: changes })", $part, 'saved through the item\'s own writer');
	pg_assert_false(strpos($part, 'saveState(') !== false, 'never part of the design\'s undo');
}

// The core: the switch's marks only while it is on and only in the
// Preview's markup; a choice of the bar waits while changes are not saved;
// the bar draws the switch and hands each document over.
function test_record_edit_preview_core_hooks()
{
	$core = record_edit_preview_source('assets/js/style_designer.src.js');
	pg_assert_contains('if (_sdRecEdit.emit && !sink && h) h = _sdRecEditMarkHtml(n, h);', $core);
	pg_assert_contains('try { html = generateHTML(styleName, addBc, other || undefined); } finally { _sdPreviewWidgetMarkers = false; _sdRecEdit.emit = false; }', $core, 'switched off again');
	pg_assert_contains('if (_sdRecEdit.marks) payload.marks = true;', record_edit_preview_cut($core, '_sdPvAsApply'));
	pg_assert_contains("if (!quiet && _sdPartLoaded('recordedit') && _sdPartApis.recordedit.holds(c)) return;", record_edit_preview_cut($core, '_sdPvAsChoose'));
	pg_assert_contains('_sdRecEdit.marks = false;', record_edit_preview_cut($core, 'openPreview'), 'off each time the Preview opens');

	$bar = record_edit_preview_source('assets/js/style_designer_previewas.js');
	pg_assert_contains("if (!S.narrow) h += K._sdRecEditHtml('bar');", $bar);
	pg_assert_contains("h += K._sdRecEditHtml('row');", $bar, 'the narrow sheet\'s row');
	pg_assert_contains('K._sdRecEditSync(d, S.win, S.setups);', $bar);
}

// The first tag of an element gets its node; a reference, a tag marked
// already and markup that starts with no tag are left alone.
function test_record_edit_preview_marks_the_first_tag()
{
	if (!function_exists('exec')) {
		return;
	}
	$v = array();
	$status = 1;
	@exec('node --version 2>&1', $v, $status);
	if ($status !== 0) {
		return;
	}

	$fn = record_edit_preview_cut(record_edit_preview_source('assets/js/style_designer.src.js'), '_sdRecEditMarkHtml');
	$script = "function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/\"/g, '&quot;').replace(/</g, '&lt;'); }\n" . $fn . "\n"
		. 'console.log(JSON.stringify(['
		. '_sdRecEditMarkHtml({ _id: "a1", type: "content" }, "  <h2 class=\"x\">T</h2>"),'
		. '_sdRecEditMarkHtml({ _id: "b\"2", type: "semantic" }, "<img src=\"p.jpg\">"),'
		. '_sdRecEditMarkHtml({ _id: "c3", type: "shared_ref" }, "<div>x</div>"),'
		. '_sdRecEditMarkHtml({ _id: "d4", type: "content" }, "<p data-pg-node=\"z\">x</p>"),'
		. '_sdRecEditMarkHtml({ _id: "e5", type: "content" }, "text <b>x</b>"),'
		. '_sdRecEditMarkHtml({ type: "content" }, "<p>x</p>")'
		. ']));';

	$file = @tempnam(sys_get_temp_dir(), 'pgrem');
	if ($file === false) {
		return;
	}
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	pg_assert_same(array(
		'  <h2 data-pg-node="a1" class="x">T</h2>',
		'<img data-pg-node="b&quot;2" src="p.jpg">',
		'<div>x</div>',
		'<p data-pg-node="z">x</p>',
		'text <b>x</b>',
		'<p>x</p>',
	), json_decode(implode("\n", $out), true));
}

// The canvas row: in a bound element's menu (view mode too) and in the
// command palette; the Preview opened with the switch on and that frame
// focused, or the record's screen; one question per widget and record.
function test_record_edit_preview_canvas_row()
{
	$core = record_edit_preview_source('assets/js/style_designer.src.js');
	$menu = record_edit_preview_cut($core, 'showCanvasCtxMenu');
	pg_assert_contains("var recItem = multi ? null : _sdRecEditItem(node, 'menu');", $menu);
	pg_assert_contains('}, recItem].filter(Boolean));', $menu, 'view mode keeps the row: it changes the record, not the page');
	pg_assert_contains("_sdRecEditItem(selectedNode, 'palette')", $core, 'the command palette row');
	pg_assert_contains("id: 'act_record_edit'", record_edit_preview_cut($core, '_sdRecEditItem'));

	$go = record_edit_preview_cut($core, '_sdRecEditGo');
	pg_assert_contains("openPreview();\n            _sdRecEdit.want = { node: String(node._id) };", $go, 'the want is set after openPreview() clears it');
	pg_assert_contains("var tab = window.open('', '_blank');", $go, 'a tab opened inside the click while the answer is on its way');
	pg_assert_contains('_sdRecEdit.want = null;', record_edit_preview_cut($core, 'openPreview'), 'a plain Preview forgets a stale want');
	pg_assert_contains("_pgApiPost('preview_record_open',", record_edit_preview_cut($core, '_sdRecOpenAsk'));
	pg_assert_contains("var key = w.sid + ':' + (parseInt(_sdPvAsChoice().records[w.sid], 10) || 0);", record_edit_preview_cut($core, '_sdRecEditRow'));
	pg_assert_contains('_sdRecEditWant: _sdRecEditWant,', $core, 'handed to the part');

	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');
	pg_assert_contains('if (R.read && !R.read.waits) setOn(true);', $part, 'the switch turns on unless the change would wait');
	pg_assert_contains('focusWanted();', record_edit_preview_cut($part, 'sync'));
}

// A product or an event the Preview draws gets the link "Open the record"
// in the bar, once the server says it may be opened; the part loads for it.
function test_record_edit_preview_link_for_other_kinds()
{
	$core = record_edit_preview_source('assets/js/style_designer.src.js');
	pg_assert_contains('return !!s.source && parseInt(s.record, 10) > 0;', record_edit_preview_cut($core, '_sdRecEditSync'));

	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');
	$sync = record_edit_preview_cut($part, 'sync');
	pg_assert_contains("else if ((s.source === 'product' || s.source === 'event') && !other) other = { sid: parseInt(k, 10), id: rec };", $sync);
	pg_assert_contains('otherRecord(id ? null : other);', $sync, 'a collection item drawn keeps the switch');
	$other = record_edit_preview_cut($part, 'otherRecord');
	pg_assert_contains('K._sdRecOpenAsk(o.sid, o.id)', $other);
	pg_assert_contains("a.status !== 'ok'", $other, 'no link for whoever may not open it');
	pg_assert_contains('if (!R.id) return (R.other && R.other.screen) ? link(R.other.screen, where) : \'\';', record_edit_preview_cut($part, 'html'));
}

// A plain text area keeps its line breaks when it is typed in; a line of text is one line.
function test_record_edit_preview_keeps_line_breaks()
{
	$typed = record_edit_preview_cut(record_edit_preview_source('assets/js/style_designer_recordedit.js'), 'typed');
	pg_assert_contains('var multi = !!(field(o.fid) || {}).multiline;', $typed);
	pg_assert_contains("else if (o.s.control !== 'rich' && !multi) v = v.replace(", $typed, 'only a single line drops them');
}

// A save takes off the changes it sent; a change typed while it was on its way stays counted.
function test_record_edit_preview_save_keeps_later_changes()
{
	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');
	pg_assert_contains('R.sent[c.field_id] = c.value;', record_edit_preview_cut($part, 'save'));

	$saved = record_edit_preview_cut($part, 'saved');
	pg_assert_contains('if (R.edits[fid] === R.sent[fid]) delete R.edits[fid];', $saved);
	pg_assert_false(strpos($saved, 'R.edits = {}; R.bad = {}; R.theirs = {}; R.conflicts = []; R.mode = \'\';') !== false, 'a saved answer no longer drops every change');
}

// "Fields not on this page": every field without a frame, in the form's
// order, each change counted by the foot bar and saved with the rest; under
// 900 px a sheet the foot bar's "Fields" opens; an empty frame shows its
// placeholder.
function test_record_edit_preview_side_panel()
{
	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');

	$url = record_edit_preview_cut($part, 'pictureUrl');
	pg_assert_contains("if (/^(https?:)?\\/\\//i.test(String(name)) || String(name).charAt(0) === '/') return String(name);", $url, 'a picture kept as an address is drawn from it');

	pg_assert_contains("'#pg-re-side .pg-re-rt p{margin:0 0 .5em;color:inherit}'", $part, 'a formatted text\'s words are not drawn in the panel\'s muted hint colour');
	pg_assert_contains('color-scheme:dark', $part, 'the panel\'s date field and lists draw their own parts for its dark ground');

	$off = record_edit_preview_cut($part, 'offPage');
	pg_assert_contains('(R.spots || []).forEach(function (s) { on[s.fid] = 1; });', $off, 'a field with a frame, its alternative text included, is on the page');
	pg_assert_contains('return fields().filter(', $off, 'in the read\'s order, the form\'s');

	$control = record_edit_preview_cut($part, 'controlHtml');

	foreach (array("c === 'picture'", "c === 'check'", "c === 'reference'", "c === 'choice'", "c === 'rich'", "c === 'date'", "c === 'number'", "c === 'address'") as $kind) {
		pg_assert_contains($kind, $control, 'a control for ' . $kind);
	}

	pg_assert_contains('change(fid, v, null);', record_edit_preview_cut($part, 'sideInput'), 'a panel change is one of the changes the foot bar counts and saves');
	pg_assert_contains('sideMark(fid);', record_edit_preview_cut($part, 'change'));
	pg_assert_contains("data-re-act=\"sheet\"", record_edit_preview_cut($part, 'footHtml'), 'the foot bar\'s "Fields"');
	pg_assert_contains('narrow() && !!R.read', record_edit_preview_cut($part, 'foot'), 'the bar stays under 900 px to open the panel');
	pg_assert_contains("esc(_sdT('Discard the changes'))", record_edit_preview_cut($part, 'footHtml'), 'the bar names what it drops: the bare "Discard" reads "Delete" in Turkish, beside a record');
	pg_assert_contains('if (el._pgReH !== h) { el.innerHTML = h; el._pgReH = h; }', record_edit_preview_cut($part, 'foot'), 'the bar is written again only when it changes: a field\'s change on blur must not replace the button being clicked');
	pg_assert_contains('var NARROW = 900;', $part);
	pg_assert_contains("_sdT('Fields not on this page')", $part);
	pg_assert_contains("_sdT('Write the {var:1}', [label])", record_edit_preview_cut($part, 'placeholder'));
	pg_assert_contains("s.el.classList.toggle('pg-re-empty', none);", record_edit_preview_cut($part, 'empty'));
}

// A row of the "Content" tab or a record made by "New post" names its
// record: when the Preview draws another one (the record page's view
// filters leave it out), "Edit content here" stays off for the one drawn.
function test_record_edit_preview_want_names_the_record()
{
	$core = str_replace("\r\n", "\n", record_edit_preview_source('assets/js/style_designer.src.js'));
	pg_assert_contains("_sdRecEdit.want = { node: '', record: parseInt(id, 10) || 0 };", $core, 'openRecord() names the record it opens');

	$read = record_edit_preview_cut(record_edit_preview_source('assets/js/style_designer_recordedit.js'), 'read');
	pg_assert_contains('var want = K._sdRecEditWant(false);', $read);
	pg_assert_contains('if (want && !(want.record && want.record !== id)) {', $read, 'another record drawn: the switch stays off');
	pg_assert_contains('if (R.read && !R.read.waits) setOn(true);', $read);
}

// A draft's foot bar carries the "Draft" pill and "Publish"; Publish saves the changes waiting first, then asks record_edit_publish.
function test_record_edit_preview_publish()
{
	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');

	pg_assert_contains('R.read.record.complete === false', record_edit_preview_cut($part, 'draft'), 'a draft is a record not complete');

	$foot = record_edit_preview_cut($part, 'footHtml');
	pg_assert_contains("var pub = draft() ?", $foot, 'Publish only for a draft');
	pg_assert_contains('data-re-act="publish"', $foot);
	pg_assert_contains("var pill = draft() ?", $foot, 'the Draft pill only for a draft');
	pg_assert_contains('draft() ||', record_edit_preview_cut($part, 'foot'), 'a draft keeps the bar for its Publish');

	$publish = record_edit_preview_cut($part, 'publish');
	$first = strpos($publish, 'if (counted().length) { R.pending = publish; save(); return; }');
	$ask = strpos($publish, "api('record_edit_publish'");
	pg_assert_true($first !== false && $ask !== false && $first < $ask, 'the changes waiting are saved before the record is published');

	$done = record_edit_preview_cut($part, 'published');
	pg_assert_contains('R.read.record = res.record', $done, 'the answer\'s record, complete now, takes the pill and the button away');
	pg_assert_contains('K._sdRecEditRedraw();', $done, 'the Preview is drawn again');
	pg_assert_contains("else if (a === 'publish') publish();", $part);
}

// "Warnings for this post": checked on the Preview's body with the unsaved
// values, after a change, a discard and on each new document (a save or a
// publish draws the Preview again); a late answer is dropped; a line whose
// field fixes it marks that field.
function test_record_edit_preview_warnings()
{
	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');

	pg_assert_contains("api('record_edit_warnings', body)", record_edit_preview_cut($part, 'check'));
	pg_assert_contains('if (seq !== R.warn.seq) return;', record_edit_preview_cut($part, 'check'), 'an overtaken answer is dropped');
	pg_assert_contains('counted().map(', record_edit_preview_cut($part, 'check'), 'the unsaved values go with it');
	pg_assert_contains('[id^="pg-pv"],[id^="pg-re-"]', record_edit_preview_cut($part, 'bodyHtml'), 'the editor\'s own parts are left out');
	pg_assert_contains('check(false);', record_edit_preview_cut($part, 'change'));
	pg_assert_contains('check(false);', record_edit_preview_cut($part, 'discard'));
	pg_assert_contains('check(true);', record_edit_preview_cut($part, 'frame'), 'a new document, after a save too, is checked at once');
	pg_assert_contains("id=\"pg-re-wn\"", record_edit_preview_cut($part, 'side'));
	pg_assert_contains("_sdT('No warnings.')", record_edit_preview_cut($part, 'warnHtml'));
	pg_assert_contains("data-re-act=\"warn\"", record_edit_preview_cut($part, 'warnHtml'));
	pg_assert_contains("a === 'warn'", record_edit_preview_cut($part, 'onClick'));
	pg_assert_contains('s.el.focus();', record_edit_preview_cut($part, 'markField'));
}

// The Preview's fixed parts under each other on a phone width: a field's
// sheet (calendar, picture menu, text bar) ends where the foot bar starts,
// "Hotspots" is away while one is open and is never stretched by a right
// offset, and the side panel's own text bar stays in its row.
function test_record_edit_preview_sheets_stand_above_the_foot_bar()
{
	$part = record_edit_preview_source('assets/js/style_designer_recordedit.js');

	$at = strpos($part, "'@media (max-width:560px){'");
	pg_assert_true($at !== false, 'the phone rules');
	$phone = substr($part, (int) $at, 1400);
	pg_assert_contains("'#pg-re-layer .pg-re-pop{position:fixed!important;", $phone, 'only the menus of the layer are sheets');
	pg_assert_contains('bottom:var(--pg-re-h,0px)', $phone, 'above the foot bar');
	pg_assert_contains('html.pg-re-popped #pg-pv-hotspots{display:none!important}', $phone);

	pg_assert_contains('max-height:min(70vh,calc(100vh - var(--pg-pva-h,40px) - var(--pg-re-h,0px)))', $part, 'the "Fields" sheet ends under the "Preview as" bar');
	pg_assert_contains("classList.add('pg-re-popped')", record_edit_preview_cut($part, 'openPop'));
	pg_assert_contains("classList.remove('pg-re-popped')", record_edit_preview_cut($part, 'closePop'), 'the button comes back');
	pg_assert_false((bool) preg_match('/#pg-pv-hotspots\{[^}]*right:/', $part), 'left and right together stretch the button');
}
