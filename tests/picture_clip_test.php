<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a video clip's PHP twin (includes/fn/picture_clip.php): its
 * timing, the source time of each moment, a transition into the next clip
 * on its row in both layer orders, the frames an export asks for, its
 * effects' numbers, its frame for picture in picture and the sounds an
 * export mixes in, each on the fixture of tests/fixtures/picture_clip that
 * the editor's model answers under Node too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
require_once(dirname(__FILE__) . '/picture_motion_test.php');

/**
 * The fixture, decoded as arrays.
 *
 * @return array
 */
function picture_clip_fixture()
{
	$list = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/picture_clip/clip.json'), true);

	return is_array($list) ? $list : array();
}

/**
 * The PHP twin's answers to the fixture, in its shape.
 *
 * @param array $fx
 * @return array single, rows, sounds
 */
function picture_clip_answers($fx)
{
	$out = array('single' => array(), 'rows' => array(), 'sounds' => array());

	foreach ($fx['single'] as $c) {
		$l = $c['layer'];
		$out['single'][] = array(
			'clip' => pg_picture_clip_layer($l), 'span' => pg_picture_clip_span($l), 'at' => array_map(function ($t) use ($l) {
				return pg_picture_clip_at($l, $t);
			}, $c['times']),
			'fx' => pg_picture_clip_fx($l), 'color' => pg_picture_clip_fx_color($l), 'blur' => pg_picture_clip_fx_blur($l),
			'vignette' => pg_picture_clip_fx_vignette($l), 'frame' => pg_picture_clip_frame($l),
		);
	}

	foreach ($fx['rows'] as $c) {
		$ls = $c['layers'];
		$out['rows'][] = array(
			'show' => array_map(function ($i) use ($ls, $c) {
				return array_map(function ($t) use ($ls, $i) {
					return pg_picture_clip_show_at($ls, $i, $t);
				}, $c['times']);
			}, array_keys($ls)),
			'ms' => array_map(function ($i) use ($ls) {
				return pg_picture_clip_transition_ms($ls, $i);
			}, array_keys($ls)),
			'frames' => array_map(function ($t) use ($ls) {
				return pg_picture_clip_frames_at($ls, $t);
			}, $c['times']),
		);
	}

	foreach ($fx['sounds'] as $c) {
		$plan = pg_picture_tr_mix_plan($c['doc'], pg_picture_motion_total($c['doc']));
		$out['sounds'][] = array('want' => pg_picture_clip_sounds($c['doc']), 'plan' => array_map(function ($p) {
			unset($p['file']);

			return $p;
		}, (array) $plan));
	}

	return $out;
}

// The module carries the Pinegrap header and the gate constant; it is
// loaded with the server's frames, not by functions.php.
function test_picture_clip_module()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/picture_clip.php');

	pg_assert_contains('Pinegrap - Enterprise Website Platform', $source, 'header');
	pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR'))", $source, 'gate');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), 'picture_clip.php') !== false, 'not loaded by functions.php');
}

// The PHP twin answers the fixture as the editor's model does.
function test_picture_clip_php_fixture()
{
	$fx = picture_clip_fixture();
	$got = picture_clip_answers($fx);

	pg_assert_true(count($fx['rows']) >= 9, 'the fixture is read');

	foreach ($fx['single'] as $n => $c) {
		pg_assert_same('', picture_motion_diff($c['want'], $got['single'][$n], 'single ' . $n), 'a clip: ' . $c['layer']['id']);
	}

	foreach ($fx['rows'] as $n => $c) {
		pg_assert_same('', picture_motion_diff($c['want'], $got['rows'][$n], 'row'), 'a row: ' . $c['about']);
	}

	foreach ($fx['sounds'] as $n => $c) {
		pg_assert_same('', picture_motion_diff($c['want'], $got['sounds'][$n]['want'], 'sounds'), 'the clips\' sounds: ' . $c['about']);
		pg_assert_same('', picture_motion_diff($c['plan'], $got['sounds'][$n]['plan'], 'plan'), 'the mix: ' . $c['about']);
	}
}

// The editor's model answers the same fixture under Node: a change to the
// browser's clips that the fixture does not follow fails here.
function test_picture_clip_node_fixture()
{
	$file = json_encode(dirname(__FILE__) . '/fixtures/picture_clip/clip.json');
	$got = picture_motion_node('var c = JSON.parse(require("fs").readFileSync(' . $file . ', "utf8")), bad = [];' . "\n" . <<<'JS'
function check(r, about) { if (r) { bad.push(about + ' ' + r); } }
c.single.forEach(function (s) {
    var l = s.layer;
    check(D(s.want, { clip: M.clipLayer(l), span: M.clipSpan(l), at: s.times.map(function (t) { return M.clipAt(l, t); }), fx: M.clipFx(l), color: M.clipFxColor(l),
        blur: M.clipFxBlur(l), vignette: M.clipFxVignette(l), frame: M.clipFrame(l) }, ''), 'clip ' + l.id);
});
c.rows.forEach(function (r) {
    var ls = r.layers;
    check(D(r.want, { show: ls.map(function (l) { return r.times.map(function (t) { return M.clipShowAt(ls, l, t); }); }),
        ms: ls.map(function (l) { return M.clipTransitionMs(ls, l); }), frames: r.times.map(function (t) { return M.clipFramesAt({ layers: ls }, t); }) }, ''), r.about);
});
c.sounds.forEach(function (s) {
    var doc = s.doc, parts = (M.sceneCount(doc) < 2) ? [{ layers: doc.layers, offset: 0 }] : M.sceneList(doc).map(function (sc, i) { return { layers: sc.layers, offset: M.sceneStartAt(doc, i) }; });
    var list = parts.reduce(function (out, p) { return out.concat(p.layers.filter(function (l) { return (l.type === 'video') && M.soundSrcOk(l.src, ''); }).map(function (l) { return M.clipSound(l, p.offset); })); }, []).filter(function (x) { return !x.muted; });
    check(D(s.want, list, ''), 'sounds ' + s.about);
    check(D(s.plan, M.mixPlan(list, M.sceneTotal(doc)), ''), 'plan ' + s.about);
});
console.log(JSON.stringify({ bad: bad }));
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'Node is not installed here');

		return;
	}

	pg_assert_same(array(), isset($got['bad']) ? $got['bad'] : $got, 'the model answers the shared fixture');
}

// A clip's own sound follows the document's in the mix; a heard clip at an
// address the server cannot tell is its own leaves the row to a panel, a
// muted one does not.
function test_picture_clip_sounds_in_the_mix()
{
	$clip = array('id' => 'v', 'type' => 'video', 'fileId' => 4, 'src' => '/v.mp4', 'length' => 3000, 'to' => 3000, 'sound' => true, 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10);
	$doc = array('v' => 1, 'artboard' => array('width' => 10, 'height' => 10), 'motion' => array('duration' => 2000),
		'sounds' => array(array('id' => 's', 'fileId' => 7, 'src' => '/a.mp3', 'length' => 1000, 'to' => 1000)), 'layers' => array($clip));
	$plan = pg_picture_tr_mix_plan($doc, 2000);

	pg_assert_same(array(7, 4), array_column($plan, 'file'), 'the document\'s sound, then the clip\'s');
	pg_assert_same(2000.0, (float) $plan[1]['dur'], 'the clip\'s sound cut at the end');

	$doc['layers'][0]['src'] = 'https://example.com/v.mp4';
	pg_assert_same(null, pg_picture_tr_mix_plan($doc, 2000), 'a heard clip at an address');
	$doc['layers'][0]['muted'] = true;
	pg_assert_same(array(7), array_column(pg_picture_tr_mix_plan($doc, 2000), 'file'), 'a muted one is not heard');
	pg_assert_same(null, pg_picture_tr_clip_sources(array('layers' => array(array('type' => 'video', 'src' => 'https://example.com/v.mp4'))), 1), 'a clip read only from a root path');
	pg_assert_true(pg_picture_clip_any(array('layers' => array($clip))), 'a clip found');
	pg_assert_false(pg_picture_clip_any(array('layers' => array(array('hidden' => true) + $clip))), 'a hidden one is not');
}
