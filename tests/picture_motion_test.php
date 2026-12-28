<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the motion's PHP twin (includes/fn/picture_motion.php): the
 * eases, M.motionAt()'s presets and spans, M.keyAt(), a group's keys and
 * Attach to (M.groupMotionAt()), and a frame over scenes and their
 * transitions, each on the fixtures of tests/fixtures/picture_motion that
 * the editor's model runs under Node too; what the twin does not hold and
 * the server's verdict that leaves it to a browser.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
}

/**
 * A fixture of tests/fixtures/picture_motion, decoded as arrays.
 *
 * @param string $name
 * @return array
 */
function picture_motion_fixture($name)
{
	$list = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/picture_motion/' . $name . '.json'), true);

	return is_array($list) ? $list : array();
}

/**
 * Where $got differs from $want, '' where it does not: numbers within a
 * millionth of a unit (the two languages' sine and cosine may part in the
 * last digit), everything else equal.
 *
 * @param mixed  $want
 * @param mixed  $got
 * @param string $at
 * @return string
 */
function picture_motion_diff($want, $got, $at = '')
{
	if ((is_int($want) || is_float($want)) && (is_int($got) || is_float($got))) {
		return (abs($want - $got) <= 1e-6 * max(1, abs($want))) ? '' : $at . ': ' . json_encode($want) . ' != ' . json_encode($got);
	}

	if (is_array($want) && is_array($got)) {
		if (count($want) !== count($got)) {
			return $at . ': ' . count($want) . ' entries != ' . count($got);
		}

		foreach ($want as $k => $v) {
			if (!array_key_exists($k, $got)) {
				return $at . '.' . $k . ' missing';
			}

			$d = picture_motion_diff($v, $got[$k], $at . '.' . $k);

			if ($d !== '') {
				return $d;
			}
		}

		return '';
	}

	return ($want === $got) ? '' : $at . ': ' . json_encode($want) . ' != ' . json_encode($got);
}

/**
 * Runs $script under Node with the editor's model as M, the fixture folder
 * as F and the same comparison as picture_motion_diff() as D; answers its
 * JSON, null without Node. The script goes through a file: on Windows the
 * shell's quoting spoils an inline one.
 *
 * @param string $script
 * @return array|null
 */
function picture_motion_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgmotion');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var F = ' . json_encode(dirname(__FILE__) . '/fixtures/picture_motion/') . ";\n"
		. "var fx = function (n) { return JSON.parse(require('fs').readFileSync(F + n + '.json', 'utf8')); };\n"
		. "var D = function d(w, g, at) {\n"
		. "  if (typeof w === 'number' && typeof g === 'number') { return (Math.abs(w - g) <= 1e-6 * Math.max(1, Math.abs(w))) ? '' : at + ': ' + w + ' != ' + g; }\n"
		. "  if (w && g && typeof w === 'object' && typeof g === 'object') { var k = Object.keys(w); if (k.length !== Object.keys(g).length) { return at + ': entries'; }\n"
		. "    for (var i = 0; i < k.length; i++) { if (!(k[i] in g)) { return at + '.' + k[i] + ' missing'; } var r = d(w[k[i]], g[k[i]], at + '.' + k[i]); if (r) { return r; } } return ''; }\n"
		. "  return (w === g) ? '' : at + ': ' + JSON.stringify(w) + ' != ' + JSON.stringify(g); };\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// The module carries the Pinegrap header and the gate constant; it is
// loaded with the server's drawing, not by functions.php.
function test_picture_motion_module()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_motion.php');

	pg_assert_contains('Pinegrap - Enterprise Website Platform', $source, 'header');
	pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR'))", $source, 'gate');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'picture_motion.php') !== false, 'not loaded by functions.php');
	pg_assert_contains("includes/fn/picture_motion.php", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php'), 'the server draw loads it');
}

// The PHP twin answers every fixture as the editor's model does.
function test_picture_motion_php_fixtures()
{
	$ease = picture_motion_fixture('ease');
	pg_assert_true(count($ease) > 50, 'ease fixtures read');

	foreach ($ease as $c) {
		pg_assert_same('', picture_motion_diff($c['want'], pg_picture_motion_ease($c['name'], $c['p']), 'ease ' . $c['name'] . ' ' . $c['p']), 'ease ' . $c['name'] . ' at ' . $c['p']);
	}

	foreach (picture_motion_fixture('motion') as $c) {
		foreach ($c['times'] as $i => $t) {
			pg_assert_same('', picture_motion_diff($c['want'][$i], pg_picture_motion_at($c['layer'], $t, $c['end']), $t), 'motionAt: ' . $c['about'] . ' at ' . $t);
		}
	}

	foreach (picture_motion_fixture('keys') as $c) {
		foreach ($c['times'] as $i => $t) {
			pg_assert_same('', picture_motion_diff($c['want'][$i], pg_picture_motion_key_at($c['keys'], $t), $t), 'keyAt: ' . $c['about'] . ' at ' . $t);
		}
	}

	foreach (picture_motion_fixture('groups') as $c) {
		foreach ($c['layers'] as $n => $l) {
			foreach ($c['times'] as $i => $t) {
				pg_assert_same('', picture_motion_diff($c['want'][$n][$i], pg_picture_motion_layer_at($c['layers'], $l, $t, $c['end']), $l['id'] . '@' . $t), 'groupMotionAt: ' . $c['about']);
			}
		}
	}

	foreach (picture_motion_fixture('frames') as $c) {
		foreach ($c['times'] as $i => $t) {
			pg_assert_same('', picture_motion_diff($c['want'][$i], pg_picture_motion_frame($c['doc'], $t, $c['w'], $c['h']), '@' . $t), 'frame: ' . $c['about']);
		}
	}
}

// The editor's model answers the same fixtures under Node: a change to the
// browser's motion that the fixtures do not follow fails here.
function test_picture_motion_node_fixtures()
{
	$got = picture_motion_node(<<<'JS'
var bad = [];
function frame(doc, t, w, h) {
    function states(view, time) {
        var m = M.docMotion(view), out = {};
        (view.layers || []).forEach(function (l) {
            if (l.hidden) { return; }
            out[String(l.id)] = (l.type === 'redact') ? M.motionAt(l, null, m.duration) : M.groupMotionAt(view.layers, l, time, m.duration);
        });
        return { layers: out, base: M.baseAt(m.base, time, m.duration) };
    }
    var at = M.sceneAt(doc, t), now = states(M.sceneView(doc, at.index), at.local);
    var f = { scene: at.index, time: at.local, layers: now.layers, base: now.base, from: null, kind: at.kind, p: at.p, fx: null };
    if (at.from !== null) {
        var end = M.sceneList(doc)[at.from].duration, then = states(M.sceneView(doc, at.from), end);
        f.from = { scene: at.from, time: end, layers: then.layers, base: then.base };
        f.fx = M.sceneTransitionAt(at.kind, at.p, w, h);
    }
    return f;
}
function check(r, about) { if (r) { bad.push(about + ' ' + r); } }
fx('ease').forEach(function (c) { check(D(c.want, M.easeAt(c.name, c.p), ''), 'ease ' + c.name + ' ' + c.p); });
fx('motion').forEach(function (c) { c.times.forEach(function (t, i) { check(D(c.want[i], M.motionAt(c.layer, t, c.end), '@' + t), c.about); }); });
fx('keys').forEach(function (c) { c.times.forEach(function (t, i) { check(D(c.want[i], M.keyAt({ anim: { keys: c.keys } }, t), '@' + t), c.about); }); });
fx('groups').forEach(function (c) { c.layers.forEach(function (l, n) { c.times.forEach(function (t, i) { check(D(c.want[n][i], M.groupMotionAt(c.layers, l, t, c.end), l.id + '@' + t), c.about); }); }); });
fx('frames').forEach(function (c) { c.times.forEach(function (t, i) { check(D(c.want[i], frame(c.doc, t, c.w, c.h), '@' + t), c.about); }); });
console.log(JSON.stringify({ bad: bad }));
JS
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), isset($got['bad']) ? $got['bad'] : $got, 'the model answers the shared fixtures');
}

// What the twin does not hold: a video clip, an unknown kind or field, in
// any scene. Keys, Attach to, a group's keys and scenes are held.
function test_picture_motion_held()
{
	$doc = function ($layers, $more = array()) {
		return $more + array('v' => 1, 'artboard' => array('width' => 100, 'height' => 100), 'layers' => $layers);
	};
	$rect = array('id' => 'a', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10);

	pg_assert_same('', pg_picture_motion_held($doc(array($rect))), 'a still');
	$moving = $rect + array('anim' => array('in' => array('kind' => 'type'), 'loop' => array('kind' => 'wiggle'), 'out' => array('kind' => 'draw', 'at' => 900),
		'keys' => array(array('t' => 0), array('t' => 500, 'x' => 4))));
	$follower = $rect + array('id' => 'b', 'att' => 'a', 'grp' => array('g'), 'gfx' => array('g' => array('keys' => array(array('t' => 9)))));
	$none = $rect + array('id' => 'c', 'anim' => array('in' => null, 'loop' => array('kind' => '')));
	pg_assert_same('', pg_picture_motion_held($doc(array($moving, $follower, $none), array('motion' => array('base' => 'zoomin')))), 'presets, keys, Attach to, a group and a base move');
	pg_assert_same('video', pg_picture_motion_held($doc(array($rect, array('id' => 'v', 'type' => 'video', 'fileId' => 3)))), 'a video clip');
	pg_assert_same('kind', pg_picture_motion_held($doc(array($rect + array('anim' => array('in' => array('kind' => 'bounce')))))), 'an in kind it does not know');
	pg_assert_same('kind', pg_picture_motion_held($doc(array($rect + array('anim' => array('loop' => array('kind' => 'fade')))))), 'an in kind as a loop');
	// A kind JavaScript reads as set (a '0', a list) is a phase there.
	pg_assert_same('kind', pg_picture_motion_held($doc(array($rect + array('anim' => array('out' => array('kind' => '0', 'at' => 900)))))), 'a kind of "0"');
	pg_assert_same('kind', pg_picture_motion_held($doc(array($rect + array('anim' => array('in' => array('kind' => array())))))), 'a kind of an empty list');
	pg_assert_same('field', pg_picture_motion_held($doc(array($rect + array('anim' => array('path' => array()))))), 'a field it does not know');
	pg_assert_same('video', pg_picture_motion_held($doc(array($rect), array('scene' => 's1', 'scenes' => array(array('id' => 's1'), array('id' => 's2', 'layers' => array(array('id' => 'v', 'type' => 'video'))))))), 'a closed scene is read');
	pg_assert_same('kind', pg_picture_motion_held(json_decode(json_encode($doc(array($rect + array('anim' => array('out' => array('kind' => 'x')))))))), 'objects are read');
	$text = array('id' => 't', 'type' => 'text', 'text' => 'ab cd', 'x' => 0, 'y' => 0, 'w' => 50, 'h' => 10);
	pg_assert_same('unit', pg_picture_motion_held($doc(array($text + array('anim' => array('in' => array('kind' => 'rise', 'unit' => 'word', 'gap' => 0.12)))))), 'a text rising by word');
	pg_assert_same('unit', pg_picture_motion_held($doc(array($text + array('anim' => array('out' => array('kind' => 'fade', 'unit' => 'letter')))))), 'a text leaving by letter');
	pg_assert_same('', pg_picture_motion_held($doc(array($text + array('anim' => array('in' => array('kind' => 'rise', 'unit' => 'whole')))))), 'a text rising whole');
}

// The server's verdict on an animation's frames leaves a motion the twin
// does not hold to a browser; a still is drawn at rest and is not asked.
function test_picture_motion_server_verdict()
{
	if (!function_exists('pg_picture_tr_server_plan')) {
		return;
	}

	$doc = array('v' => 1, 'artboard' => array('width' => 100, 'height' => 50, 'background' => '#ffffff'), 'layers' => array(
		array('id' => 'v', 'type' => 'video', 'fileId' => 3, 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10),
	));
	$can = array('shapes' => true, 'text' => true, 'icons' => true, 'svg' => true, 'pictures' => array(), 'paused' => 0, 'engine' => 'test');
	$texts = array(array('id' => 'x', 'field' => 'text', 'text' => 'Hola', 'source' => 'Hello'));

	$frames = pg_picture_tr_server_plan($doc, $texts, $can, 0.0, null, true);
	pg_assert_same('motion', $frames['error'], 'an animation with a video clip waits for a browser');
	pg_assert_same(null, $frames['plan'], 'nothing planned');
	pg_assert_false(pg_picture_tr_server_plan($doc, $texts, $can)['error'] === 'motion', 'a still is not asked about motion');
}

// Whether a canvas moves at all, asked of whole documents: the same answer
// as the editor's model gives, a base move on a canvas and a layer's empty
// motion being none. A video clip is the twin's own question.
function test_picture_motion_moves()
{
	$text = array('id' => 'a', 'type' => 'text', 'text' => 'Sale', 'x' => 10, 'y' => 10, 'w' => 200, 'h' => 60);
	$doc = function ($layers, $more = array()) {
		return array('artboard' => array('width' => 600, 'height' => 400, 'background' => '#ffffff'), 'layers' => $layers) + $more;
	};
	$scenes = function ($n) use ($text) {
		return array('scene' => 's1', 'scenes' => array_slice(array(array('id' => 's1'), array('id' => 's2', 'layers' => array($text))), 0, $n));
	};
	$cases = array(
		'one still layer'   => array(false, $doc(array($text))),
		'no layer'          => array(false, $doc(array())),
		'a length alone'    => array(false, $doc(array($text), array('motion' => array('duration' => 8000, 'loop' => 0, 'base' => 'zoomin')))),
		'one scene'         => array(false, $doc(array($text), $scenes(1))),
		'an empty motion'   => array(false, $doc(array(array('anim' => array('in' => array('kind' => ''), 'keys' => array())) + $text))),
		'two scenes'        => array(true, $doc(array($text), $scenes(2))),
		'an entrance'       => array(true, $doc(array(array('anim' => array('in' => array('kind' => 'fade'))) + $text))),
		'an exit'           => array(true, $doc(array(array('anim' => array('out' => array('kind' => 'slide'))) + $text))),
		'a loop'            => array(true, $doc(array($text, array('id' => 'b', 'anim' => array('loop' => array('kind' => 'pulse'))) + $text))),
		'own keys'          => array(true, $doc(array(array('anim' => array('keys' => array(array('t' => 0, 'x' => 0), array('t' => 900, 'x' => 80)))) + $text))),
		'a group\'s keys'   => array(true, $doc(array(array('grp' => array('g1'), 'gfx' => array('g1' => array('keys' => array(array('t' => 0, 'rot' => 9))))) + $text))),
		'a left group'      => array(false, $doc(array(array('grp' => array(), 'gfx' => array('g1' => array('keys' => array(array('t' => 0, 'rot' => 9))))) + $text))),
	);

	foreach ($cases as $about => $case) {
		pg_assert_same($case[0], pg_picture_motion_moves($case[1]), $about);
	}

	pg_assert_same(true, pg_picture_motion_moves($doc(array(array('id' => 'v', 'type' => 'video', 'src' => '/a.mp4', 'w' => 100, 'h' => 100)))), 'a video clip');
	pg_assert_same(false, pg_picture_motion_moves(null), 'no document');

	$got = picture_motion_node('var cases = ' . json_encode(array_column(array_values($cases), 1)) . ';
process.stdout.write(JSON.stringify(cases.map(function (doc) { return M.hasMotion(doc) || (M.sceneCount(doc) > 1); })));');

	if ($got !== null) {
		pg_assert_same(array_column(array_values($cases), 0), $got, 'as the editor\'s model');
	}
}
