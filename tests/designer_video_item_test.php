<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visual designer's Video item: the palette gives a <video>
 * with the player's controls and no autoplay, its panel picks the file from
 * the file manager's Files tab and the poster from the image picker, and the
 * "Fill its box" switch lays the video over its box, behind the box's
 * content, the way the full-screen media hero wants it. The fill helpers and
 * propsVideoOptions() are cut out of assets/js/style_designer.src.js and run
 * under Node with stubs for the panel helpers; on a machine without Node
 * those cases are skipped.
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

function designer_video_item_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// Runs each JavaScript expression in $cases against the Video helpers and
// returns one value per case; null without Node.
function designer_video_item_test_run($cases)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = designer_video_item_test_source();
	$from = strpos($source, '// ── Video Options ──');
	$to = strpos($source, '// ── Label Options ──', (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'the designer has the Video helpers and panel');

	$script = 'var _design = { videoFrames: true }; var window = { OUTPUT_PATH: "/" };'
		. 'function _sdT(s) { return s; }'
		. 'function esc(s) { return String(s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;"); }'
		. 'function sect(icon, title, body) { return "<section " + icon + ">" + title + body + "</section>"; }'
		. 'function row(label, ctrl) { return "<row>" + label + ":" + ctrl + "</row>"; }'
		. 'function swAttr(a, on) { return "<input type=\\"checkbox\\" " + a + (on ? " checked" : "") + ">"; }'
		. 'function getNodeAttr(n, nm) { var a = n.props._attrs || []; for (var i = 0; i < a.length; i++) if (a[i].name === nm) return a[i].value || ""; return ""; }'
		. 'function setNodeAttr(n, nm, v) { n.props._attrs = (n.props._attrs || []).filter(function (a) { return a.name !== nm; }); if (v) n.props._attrs.push({ name: nm, value: String(v) }); }'
		. 'function hasNodeBoolAttr(n, nm) { return (n.props._attrs || []).some(function (a) { return a.name === nm; }); }'
		. 'function selStyleGroup(p, classes) { var have = String(p.cssClass || "").split(" "); return "<select data-stylegroup=\\"" + classes.join(",") + "\\">" + classes.filter(function (c) { return have.indexOf(c) !== -1; }).join("") + "</select>"; }'
		. 'function _sdFocusTakes(n, kind) { return kind === "video" && /poster/.test(JSON.stringify(n.props._attrs || [])); }'
		. 'function _sdFocusPlace(kind) { return "<div data-sd-focus=\\"" + kind + "\\"></div>"; }'
		. 'function createNode(type, props, kids) { return { type: type, props: props, children: kids || [] }; }'
		. 'function auto(cls, attrs, kids) { var v = video(cls, attrs); var box = { type: "semantic", props: { tag: "section", cssClass: "d-flex pg-screen" }, children: [v].concat(kids || []) }; return { v: v, box: box }; }'
		. 'function toggles(box) { return box.children.filter(function (k) { return (k.props._attrs || []).some(function (a) { return a.name === "data-pg-video-toggle"; }); }); }'
		. 'function names(n) { return (n.props._attrs || []).map(function (a) { return a.name; }).sort().join(","); }'
		. 'function video(cls, attrs, bindings) { return { type: "semantic", props: { tag: "video", cssClass: cls, _attrs: attrs || [], _bindings: bindings } }; }'
		. substr($source, $from, $to - $from)
		. 'console.log(JSON.stringify([' . implode(',', array_map(function ($c) {
			return '(' . $c . ')';
		}, $cases)) . ']));';

	$file = tempnam(sys_get_temp_dir(), 'pgvideoitem');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_designer_video_item_palette_gives_a_player_that_does_not_play_by_itself()
{
	$source = designer_video_item_test_source();

	pg_assert_true(
		(bool) preg_match("/\\{ label: _sdT\\('Video'\\), type: 'semantic', icon: 'bi-camera-video', extra: \\{ tag: 'video', cssClass: 'd-block w-100 h-auto',\\s*customName: _sdT\\('Video'\\), _attrs: \\[([^\\]]*)\\] \\} \\}/", $source, $m),
		'the Content group has a Video item'
	);
	pg_assert_true(strpos($m[1], "name: 'controls'") !== false, 'the Video item has the player controls');
	pg_assert_true(strpos($m[1], "name: 'playsinline'") !== false, 'the Video item stays in the page on a phone');
	pg_assert_true(strpos($m[1], "name: 'preload', value: 'metadata'") !== false, 'the Video item loads only the first frame and the length');
	pg_assert_true(strpos($m[1], 'autoplay') === false, 'the Video item does not play by itself');
	pg_assert_true(strpos($source, "'s:video':") !== false, 'the palette card describes the Video item');
	pg_assert_true(
		strpos($source, "(kind === 'file') ? picker.file()") !== false,
		'the file picker opens the kind it is asked for'
	);
	pg_assert_true(
		strpos($source, "node.type === 'semantic' && !_sdIsSentence(node) && !/^(video|audio)$/i.test(String(node.props.tag || ''))") !== false,
		'a double-click on a player does not start a text edit'
	);
}

function test_designer_video_item_fill_classes()
{
	$r = designer_video_item_test_run(array(
		'_sdVideoFillClass("d-block w-100 h-auto", true)',
		'_sdVideoFills(_sdVideoFillClass("d-block w-100 h-auto", true))',
		'_sdVideoFills("d-block w-100 h-auto")',
		'_sdVideoFillClass(_sdVideoFillClass("d-block w-100 h-auto", true), false)',
		'_sdVideoFillClass("rounded-3 shadow position-relative z-2 h-50 object-fit-contain", true)',
		'_sdVideoFillClass(_sdVideoFillClass("rounded-3", true), true)',
		'_sdVideoFills(_sdVideoFillClass("d-block", true).replace("object-fit-cover", "object-fit-contain"))',
		'_sdVideoFills("position-absolute top-0 start-0 w-100 h-100 z-n1")',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same('d-block position-absolute top-0 start-0 w-100 h-100 object-fit-cover z-n1', $r[0], 'h-auto gives way to the fill');
	pg_assert_same(true, $r[1], 'a filled video reads as filling');
	pg_assert_same(false, $r[2], 'the palette item does not fill');
	pg_assert_same('d-block w-100 h-auto', $r[3], 'turning the fill off gives back the palette size');
	pg_assert_same('rounded-3 shadow position-absolute top-0 start-0 w-100 h-100 object-fit-cover z-n1', $r[4], 'a class of the same family gives way, the others stay');
	pg_assert_same('rounded-3 position-absolute top-0 start-0 w-100 h-100 object-fit-cover z-n1', $r[5], 'turning the fill on twice changes nothing');
	pg_assert_same(true, $r[6], 'a filling video picked to Contain still fills');
	pg_assert_same(false, $r[7], 'a video without any fit does not fill');
}

function test_designer_video_item_fill_host_classes()
{
	$r = designer_video_item_test_run(array(
		'_sdVideoFillHostClass("d-flex overflow-hidden pg-screen pg-bleed")',
		'_sdVideoFillHostClass("position-absolute z-3")',
		'_sdVideoFillHostClass("position-static p-5")',
		'_sdVideoFillHostClass("sticky-top")',
		'_sdVideoFillHostClass(_sdVideoFillHostClass("d-flex"))',
		'_sdVideoFillHostClass("")',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same('d-flex overflow-hidden pg-screen pg-bleed position-relative z-0', $r[0], 'the hero gets a place and a layer');
	pg_assert_same('position-absolute z-3', $r[1], 'a placed box with a layer keeps its classes');
	pg_assert_same('p-5 position-relative z-0', $r[2], 'position-static gives way');
	pg_assert_same('sticky-top z-0', $r[3], 'a sticky box is placed already');
	pg_assert_same('d-flex position-relative z-0', $r[4], 'the box classes are added once');
	pg_assert_same('position-relative z-0', $r[5], 'a box without classes gets both');
}

function test_designer_video_item_panel()
{
	$r = designer_video_item_test_run(array(
		'propsVideoOptions(video("d-block w-100 h-auto", [{ name: "controls", value: "" }, { name: "preload", value: "metadata" }]))',
		'propsVideoOptions(video(_sdVideoFillClass("d-block w-100 h-auto", true), []))',
		'propsVideoOptions(video("d-block", [], { src: "film", poster: "still" }))',
		'propsVideoOptions(video("d-block object-fit-contain", [{ name: "poster", value: "/still.jpg" }]))',
	));

	if ($r === null) {
		return;
	}

	$plain = $r[0];
	pg_assert_true(strpos($plain, "window.sdOpenFilePicker('sd-prop-video-src','src','file')") !== false, 'the file comes from the Files tab');
	pg_assert_true(strpos($plain, "window.sdOpenImagePicker('sd-prop-video-poster')") !== false, 'the poster comes from the image picker');
	pg_assert_true(strpos($plain, 'data-form-bool-attr="controls" checked') !== false, 'the Controls switch shows the attribute');
	pg_assert_true(strpos($plain, '<option value="metadata" selected>') !== false, 'the preload select shows the attribute');
	pg_assert_true(strpos($plain, 'data-video-fill>') !== false, 'the fill switch is off');
	pg_assert_true(strpos($plain, 'data-form-bool-attr="autoplay"') === false, 'the panel has no bare autoplay switch');
	pg_assert_true(strpos($plain, 'data-video-autoplay>') !== false, 'the Play by itself switch is off');

	pg_assert_true(strpos($r[1], 'data-form-bool-attr="controls"') === false, 'a filling video has no Controls row');
	pg_assert_true(strpos($r[1], 'data-video-fill checked') !== false, 'the fill switch is on');

	pg_assert_true(strpos($r[2], 'sd-prop-video-src') === false, 'a bound file has no address field');
	pg_assert_true(strpos($r[2], 'sd-prop-video-poster') === false, 'a bound poster has no address field');
	pg_assert_same(2, substr_count($r[2], 'From a record field'), 'both bound rows say where the value comes from');

	pg_assert_true(strpos($plain, 'Object Fit:<select data-stylegroup="object-fit-contain,object-fit-cover,object-fit-fill,object-fit-scale-down,object-fit-none">') !== false, 'a video has Object Fit');
	pg_assert_true(strpos($r[3], 'object-fit-contain</select>') !== false, 'Object Fit shows the video\'s fit');
	pg_assert_true(strpos($plain, 'data-sd-focus') === false, 'a video without a poster has no Focus');
	pg_assert_true(strpos($r[3], '<div data-sd-focus="video"></div>') !== false, 'a video with a poster has the Focus control');
}


// A video's file bound to a record field while "Use a frame of the video"
// is on: the frame of the old file is no cover of each record's video, so
// the poster goes with the file; a picture of its own stays.
function test_designer_video_item_bound_file_drops_its_frame_poster()
{
	$r = designer_video_item_test_run(array(
		'(function () { var v = video("d-block", [{ name: "src", value: "/film.mp4" }, { name: "poster", value: "/film.mp4?w=1440&f=webp" }]); var gone = _sdVideoBindingDropsFrame(v, "src", "video_url"); return [gone, getNodeAttr(v, "poster")]; })()',
		'(function () { var v = video("d-block", [{ name: "src", value: "/film.mp4" }, { name: "poster", value: "/still.jpg" }]); var gone = _sdVideoBindingDropsFrame(v, "src", "video_url"); return [gone, getNodeAttr(v, "poster")]; })()',
		'(function () { var v = video("d-block", [{ name: "src", value: "/film.mp4" }, { name: "poster", value: "/film.mp4?w=1440&f=webp" }]); var a = _sdVideoBindingDropsFrame(v, "src", ""); var b = _sdVideoBindingDropsFrame(v, "title", "name"); return [a, b, getNodeAttr(v, "poster")]; })()',
		'(function () { var a = { type: "semantic", props: { tag: "audio", _attrs: [{ name: "src", value: "/film.mp4" }, { name: "poster", value: "/film.mp4?w=1440&f=webp" }] } }; return [_sdVideoBindingDropsFrame(a, "src", "video_url"), getNodeAttr(a, "poster")]; })()',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array(true, ''), $r[0], 'binding the file drops the old file\'s frame poster');
	pg_assert_same(array(false, '/still.jpg'), $r[1], 'a picture of its own stays');
	pg_assert_same(array(false, false, '/film.mp4?w=1440&f=webp'), $r[2], 'ending a binding or binding another prop keeps it');
	pg_assert_same(array(false, '/film.mp4?w=1440&f=webp'), $r[3], 'only a video');

	$source = designer_video_item_test_source();
	pg_assert_true(preg_match('~function _sdNodeSetBinding\(node, propName, value\) \{.*?_sdVideoBindingDropsFrame\(node, propName, value\).*?p\._attrs = p\._attrs\.filter~s', $source) === 1, 'the binding writer drops the frame before the src goes');
}

// "Use a frame of the video": offered for this site's MP4 or WebM while the
// server reads frames; on, the poster is the file's frame at 1440 px as
// WebP and the poster's picker is hidden; the frame follows a new file.
function test_designer_video_item_frame_poster()
{
	$r = designer_video_item_test_run(array(
		'[_sdVideoFrameSource("/film.mp4"), _sdVideoFrameSource("/Film.WEBM?x=1"), _sdVideoFrameSource("/film.mov"), _sdVideoFrameSource("https://cdn.example.com/film.mp4"), _sdVideoFrameSource("/sub/film.mp4"), _sdVideoFrameSource("film.mp4"), _sdVideoFrameSource("")]',
		'[_sdVideoFramePoster("/film.mp4"), _sdVideoFramePoster("/still.jpg")]',
		'(function () { window.OUTPUT_PATH = "/site/"; var r = [_sdVideoFrameSource("/site/film.mp4"), _sdVideoFrameSource("/film.mp4")]; window.OUTPUT_PATH = "/"; return r; })()',
		'propsVideoOptions(video("d-block", [{ name: "src", value: "/film.mp4" }]))',
		'propsVideoOptions(video("d-block", [{ name: "src", value: "/film.mp4" }, { name: "poster", value: "/film.mp4?w=1440&f=webp" }]))',
		'propsVideoOptions(video("d-block", [{ name: "src", value: "/film.mov" }]))',
		'(function () { _design = { videoFrames: false }; var r = propsVideoOptions(video("d-block", [{ name: "src", value: "/film.mp4" }])); _design = { videoFrames: true }; return r; })()',
		'propsVideoOptions(video("d-block", [{ name: "src", value: "/film.mp4" }], { poster: "still" }))',
		'[_sdVideoUsesFrame(video("d-block", [{ name: "src", value: "/film.mp4" }, { name: "poster", value: "/film.mp4?w=1440&f=webp" }])), _sdVideoUsesFrame(video("d-block", [{ name: "src", value: "/new.mp4" }, { name: "poster", value: "/film.mp4?w=1440&f=webp" }])), _sdVideoUsesFrame(video("d-block", [{ name: "src", value: "/film.mp4" }]))]',
	));

	if ($r === null) {
		return;
	}

	pg_assert_same(array('/film.mp4', '/Film.WEBM', '', '', '', '', ''), $r[0], 'only a site MP4 or WebM right below the site path');
	pg_assert_same(array('/film.mp4?w=1440&f=webp', ''), $r[1], 'the frame poster');
	pg_assert_same(array('/site/film.mp4', ''), $r[2], 'the site path counts');

	pg_assert_true(strpos($r[3], 'Use a frame of the video:<input type="checkbox" data-video-frame>') !== false, 'the switch is offered, off');
	pg_assert_true(strpos($r[3], 'The cover follows the video, in every language.') !== false, 'its help text');
	pg_assert_true(strpos($r[3], 'sd-prop-video-poster') !== false, 'off, the poster picker stays');

	pg_assert_true(strpos($r[4], 'data-video-frame checked') !== false, 'the switch shows the frame poster');
	pg_assert_true(strpos($r[4], 'sd-prop-video-poster') === false, 'on, the poster picker is hidden');

	pg_assert_true(strpos($r[5], 'data-video-frame') === false, 'no switch for another file type');
	pg_assert_true(strpos($r[6], 'data-video-frame') === false, 'no switch where the server reads no frames');
	pg_assert_true(strpos($r[7], 'data-video-frame') === false, 'no switch for a bound poster');
	pg_assert_same(array(true, false, false), $r[8], 'the poster is the frame of its own file only');
}

// Play by itself: on, the video gets the autoplay interaction, muted, loop
// and playsinline, loses its controls and any autoplay attribute, gets an
// id, and its box gets one pause button right after it and is placed; a
// second turn on adds no second button. Off, the interaction and the
// button go and the controls come back (not on a filling video).
function test_designer_video_item_play_by_itself()
{
	$r = designer_video_item_test_run(array(
		'(function () { var a = auto("d-block w-100 h-auto", [{ name: "controls", value: "" }, { name: "autoplay", value: "" }]); _sdVideoSetAutoplay(a.v, a.box, true); _sdVideoSetAutoplay(a.v, a.box, true);'
		. ' var t = toggles(a.box); return { fx: a.v.props._fx, attrs: names(a.v), id: /^pg-video-[a-z0-9]+$/.test(a.v.props.id), n: t.length, at: a.box.children.indexOf(t[0]),'
		. ' controls: t[0] && t[0].props._attrs.filter(function (x) { return x.name === "aria-controls"; })[0].value === a.v.props.id,'
		. ' pressed: t[0] && t[0].props._attrs.filter(function (x) { return x.name === "aria-pressed"; })[0].value, cls: t[0] && t[0].props.cssClass, kids: t[0] && t[0].children.length,'
		. ' host: a.box.props.cssClass, panel: propsVideoOptions(a.v) }; })()',
		'(function () { var a = auto("d-block w-100 h-auto", [{ name: "id", value: "film" }]); _sdVideoSetAutoplay(a.v, a.box, true); _sdVideoSetAutoplay(a.v, a.box, false);'
		. ' return { fx: a.v.props._fx === undefined, attrs: names(a.v), n: toggles(a.box).length, kids: a.box.children.length, id: a.v.props.id === undefined }; })()',
		'(function () { var a = auto(_sdVideoFillClass("d-block", true), []); _sdVideoSetAutoplay(a.v, a.box, true); _sdVideoSetAutoplay(a.v, a.box, false); return names(a.v); })()',
		'(function () { var v = video("d-block", []); _sdVideoSetAutoplay(v, null, true); return [v.props._fx.effect, names(v)]; })()',
	));
	if ($r === null) {
		return;
	}

	pg_assert_same(array('effect' => 'autoplay'), $r[0]['fx'], 'the autoplay interaction');
	pg_assert_same('loop,muted,playsinline', $r[0]['attrs'], 'muted, looping, inline, no controls and no autoplay attribute');
	pg_assert_true($r[0]['id'], 'the video gets an id');
	pg_assert_same(1, $r[0]['n'], 'one pause button, also after a second turn on');
	pg_assert_same(1, $r[0]['at'], 'right after the video');
	pg_assert_true($r[0]['controls'], 'the button names the video');
	pg_assert_same('false', $r[0]['pressed'], 'the button starts as playing');
	pg_assert_true(strpos($r[0]['cls'], 'pg-video-toggle') !== false && strpos($r[0]['cls'], 'position-absolute') !== false, 'the button sits in the corner and takes the rule');
	pg_assert_same(3, $r[0]['kids'], 'a pause icon, a play icon and the hidden name');
	pg_assert_true(strpos($r[0]['host'], 'position-relative') !== false && strpos($r[0]['host'], 'z-0') !== false, 'the box places the button');
	pg_assert_true(strpos($r[0]['panel'], 'data-video-autoplay checked') !== false, 'the switch shows it on');
	pg_assert_true(strpos($r[0]['panel'], 'data-form-bool-attr="controls"') === false, 'no Controls row while it plays by itself');

	pg_assert_same(array('fx' => true, 'attrs' => 'controls,id,loop,muted,playsinline', 'n' => 0, 'kids' => 1, 'id' => true), $r[1], 'off: the interaction and the button go, the controls come back, the id stays');
	pg_assert_same('loop,muted,playsinline', $r[2], 'a filling video gets no controls back');
	pg_assert_same(array('autoplay', 'loop,muted,playsinline'), $r[3], 'a video with no box of its own still plays by itself');

	$js = designer_video_item_test_source();
	pg_assert_true(strpos($js, "_sdEnsureBlockStyles(['pg-video-toggle'])") !== false, 'turning it on adds the button rule');
	pg_assert_true((bool) preg_match("/'pg-video-toggle':[^\\n]*\\.pg-video-toggle\\[aria-pressed=\"true\"\\] \\.pg-video-pause/", $js), 'the rule swaps the icons by aria-pressed');
	pg_assert_true(strpos($js, '@media (prefers-reduced-motion: reduce), (scripting: none) { .pg-video-toggle.pg-video-toggle { display: none; } }') !== false, 'the rule hides the button where the video cannot play by itself');
}
