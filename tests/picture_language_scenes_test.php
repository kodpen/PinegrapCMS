<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a language's document over an animation's scenes: the words put
 * back by the node ids the animation's reader writes
 * (pg_picture_tr_anim_node_id()), a repeated word given the translation of
 * its text, each scene fitted in its own layers, a text with size keys
 * fitted at its largest key, the motion kept, a correction read in a
 * closed scene. M.languageDoc() / M.languageFitted() and their PHP twins
 * run the shared fixtures (tests/fixtures/picture_language/scenes.json).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
}

// The stub layout's numbers may differ by a rounding between the twins.
const PICTURE_SCENES_TOLERANCE = 0.011;

/**
 * The scenes fixtures, decoded as arrays.
 *
 * @return array
 */
function picture_scenes_fixture()
{
	$list = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/picture_language/scenes.json'), true);

	return is_array($list) ? $list : array();
}

/**
 * The stub layout: half the size a letter of the longest line, 1.25 the
 * size a line, rounded to two places.
 *
 * @param array $l
 * @return array w, h
 */
function picture_scenes_layout($l)
{
	$lines = explode("\n", (string) $l['text']);
	$size = (float) $l['size'];

	return array('w' => round(max(array_map('strlen', $lines)) * $size / 2, 2), 'h' => round(count($lines) * $size * 1.25, 2));
}

/**
 * A fitted document's layers keyed as the fixtures key them: open/<id>
 * for doc.layers, <index>/<id> for a closed scene's.
 *
 * @param array $doc
 * @return array
 */
function picture_scenes_layers($doc)
{
	$out = array();

	foreach ($doc['layers'] as $l) {
		$out['open/' . $l['id']] = $l;
	}

	foreach ((isset($doc['scenes']) && is_array($doc['scenes'])) ? $doc['scenes'] : array() as $i => $scene) {
		foreach ((isset($scene['layers']) && is_array($scene['layers'])) ? $scene['layers'] : array() as $l) {
			$out[$i . '/' . $l['id']] = $l;
		}
	}

	return $out;
}

/**
 * Whether a fitted layer matches the fixture's numbers (within the
 * tolerance), its lines and its motion (exactly).
 *
 * @param array      $want
 * @param array|null $got
 * @return bool
 */
function picture_scenes_same($want, $got)
{
	if (!is_array($got)) {
		return false;
	}

	foreach ($want as $key => $value) {
		if (!array_key_exists($key, $got)) {
			return false;
		}

		if (is_array($value) || is_string($value)) {
			if ($got[$key] !== $value) {
				return false;
			}
		} elseif (abs((float) $got[$key] - (float) $value) > PICTURE_SCENES_TOLERANCE) {
			return false;
		}
	}

	return true;
}

/**
 * Runs $script under Node with the editor's model as M, the fixture folder
 * as F and the stub layout as layout; answers its JSON, null without Node.
 *
 * @param string $script
 * @return array|null
 */
function picture_scenes_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgpicsce');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . ');' . "\n"
		. 'var F = ' . json_encode(dirname(__FILE__) . '/fixtures/picture_language/') . ";\n"
		. 'var layout = function (l) { var lines = String(l.text).split("\n"), size = Number(l.size);'
		. ' return { w: Math.round(Math.max.apply(null, lines.map(function (s) { return s.length; })) * size / 2 * 100) / 100,'
		. ' h: Math.round(lines.length * size * 1.25 * 100) / 100 }; };' . "\n"
		. $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Each scene's words are put and fitted in its own layers, the same in
// both twins: two scenes, a repeat, a size key, typed letters, a wrap
// keeping its motion, a correction in a closed scene, the mark, a long
// node id, one scene.
function test_picture_scenes_fitted_twins()
{
	$fixtures = picture_scenes_fixture();

	pg_assert_true(count($fixtures) >= 10, 'fixtures read');

	if (!function_exists('pg_picture_tr_language_fitted')) {
		pg_assert_true(false, 'pg_picture_tr_language_fitted() is missing');

		return;
	}

	$php = array();

	foreach ($fixtures as $case) {
		$fitted = pg_picture_tr_language_fitted(pg_picture_tr_language_doc($case['doc'], $case['texts'], $case['code'], true), 'picture_scenes_layout');
		$got = picture_scenes_layers($fitted['doc']);
		$php[] = $got;

		pg_assert_same(array_keys($case['layers']), array_keys($got), 'PHP layers: ' . $case['about']);

		foreach ($case['layers'] as $key => $want) {
			pg_assert_true(picture_scenes_same($want, isset($got[$key]) ? $got[$key] : null), 'PHP text ' . $key . ': ' . $case['about'] . ' ' . json_encode(isset($got[$key]) ? $got[$key] : null));
		}

		pg_assert_same($case['fit'], $fitted['fit'], 'PHP mark: ' . $case['about']);
	}

	$r = picture_scenes_node('var list = require(F + "scenes.json");'
		. 'console.log(JSON.stringify(list.map(function (c) {'
		. ' var f = M.languageFitted(M.languageDoc(c.doc, c.texts, c.code, c.motion), layout, { w: c.doc.artboard.width, h: c.doc.artboard.height });'
		. ' var out = {};'
		. ' f.doc.layers.forEach(function (l) { out["open/" + l.id] = l; });'
		. ' (f.doc.scenes || []).forEach(function (s, i) { (s.layers || []).forEach(function (l) { out[i + "/" + l.id] = l; }); });'
		. ' return { layers: out, fit: f.fit };'
		. '})));');

	if ($r === null) {
		pg_assert_true(true, 'Node is not available');

		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'model loaded');

	foreach ($fixtures as $i => $case) {
		pg_assert_same($case['fit'], $r[$i]['fit'], 'script mark: ' . $case['about']);

		foreach ($case['layers'] as $key => $want) {
			pg_assert_true(picture_scenes_same($want, isset($r[$i]['layers'][$key]) ? $r[$i]['layers'][$key] : null), 'script text ' . $key . ': ' . $case['about']);
		}
	}
}

// The words are put back by exactly the node ids the animation's reader
// writes: every word it counts of a fixture is changed in the language's
// document, and the reader's ids are the editor's.
function test_picture_scenes_node_ids_match_reader()
{
	if (!function_exists('pg_picture_tr_anim_words')) {
		pg_assert_true(false, 'pg_picture_tr_anim_words() is missing');

		return;
	}

	$ids = array();

	foreach (picture_scenes_fixture() as $case) {
		$texts = array();

		foreach (pg_picture_tr_anim_words($case['doc']) as $word) {
			$texts[] = array('id' => $word['node_id'], 'field' => $word['field'], 'text' => 'X ' . $word['text']);
			$ids[] = $word['node_id'];
		}

		$put = pg_picture_tr_language_doc($case['doc'], $texts, null, true);
		$changed = 0;

		foreach (picture_scenes_layers($put['doc']) as $l) {
			$changed += (isset($l['text']) && (strpos((string) $l['text'], 'X ') === 0)) ? 1 : 0;
		}

		pg_assert_true($changed >= count($texts), 'every counted word put back: ' . $case['about']);
	}

	pg_assert_true(in_array(':' . sha1("s2\nl" . str_repeat('x', 63)), $ids, true), 'a long pair is read by its sha1');

	$pairs = array(array('s2', 'l3'), array('', 'l3'), array('a:b', 'l'), array('s', str_repeat('y', 63)), array('ş', 'ü'));
	$want = array();

	foreach ($pairs as $pair) {
		$want[] = pg_picture_tr_anim_node_id($pair[0], $pair[1]);
	}

	$r = picture_scenes_node('console.log(JSON.stringify(' . json_encode($pairs) . '.map(function (p) { return M.languageNodeId(p[0], p[1]); })));');

	if ($r !== null) {
		pg_assert_same($want, $r, 'the editor writes the reader\'s node ids');
	}
}

// Without the motion flag a document with scenes is a still: only its
// open scene's layers by their own ids, as before.
function test_picture_scenes_still_unchanged()
{
	$fixtures = picture_scenes_fixture();
	$doc = $fixtures[0]['doc'];
	$put = pg_picture_tr_language_doc($doc, array(array('id' => 'a', 'field' => 'text', 'text' => 'Rabatt'), array('id' => 's2:a', 'field' => 'text', 'text' => 'Nein')));

	pg_assert_same('Rabatt', $put['doc']['layers'][0]['text'], 'the open scene by layer id');
	pg_assert_same($doc['scenes'], $put['doc']['scenes'], 'a closed scene is left as it is');
	pg_assert_false(isset($put['scenes']), 'no scenes listed for a still');

	$moved = pg_picture_tr_language_doc($doc, array(array('id' => 'a', 'field' => 'text', 'text' => 'Rabatt')), null, true);

	pg_assert_same('Sale', $moved['doc']['layers'][0]['text'], 'an animation reads no bare layer id when it has scenes');
}

// The largest size key: numbers only, never under 1, at most 10.
function test_picture_scenes_key_scale()
{
	$cases = array(
		array(array('type' => 'text'), 1.0),
		array(array('anim' => array('keys' => array(array('t' => 0), array('t' => 500, 'scale' => 1.5), array('t' => 900, 'scale' => 1.2)))), 1.5),
		array(array('anim' => array('keys' => array(array('t' => 0, 'scale' => 0.5)))), 1.0),
		array(array('anim' => array('keys' => array(array('t' => 0, 'scale' => '3'), array('t' => 1, 'scale' => 40)))), 10.0),
		array(array('anim' => array('keys' => 'x')), 1.0),
	);
	$want = array();

	foreach ($cases as $case) {
		pg_assert_same($case[1], pg_picture_tr_language_key_scale($case[0]), 'PHP key scale ' . json_encode($case[0]));
		$want[] = $case[1];
	}

	$layers = array();

	foreach ($cases as $case) {
		$layers[] = $case[0];
	}

	$r = picture_scenes_node('console.log(JSON.stringify(' . json_encode($layers) . '.map(M.languageKeyScale)));');

	if ($r !== null) {
		pg_assert_same($want, array_map('floatval', $r), 'the editor\'s key scale');
	}
}
