<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for words and pictures laid on a thing of a 3D drawing
 * (includes/fn/drawing_3d_layer.php and its twins in
 * assets/js/pg_image_editor_drawing3d.js, run on the same cases): where a
 * place stands over a turned, mirrored, cropped and stretched drawing, how a
 * text is fitted into it, what a change of the drawing, of its recipe or of
 * the text itself does, a copy, the room of a translation; then the editor's
 * undo steps, a redraw, the full size and the canvas without 3D.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/drawing_3d_layer_test.php');
require_once(__DIR__ . '/picture_text_fit_test.php');

const DRAWING_3D_WORDS_LAYOUT = 'var layout = function (l) { var lines = String(l.text).split("\n"), size = Number(l.size);'
	. ' return { w: Math.round(Math.max.apply(null, lines.map(function (s) { return Array.from(s).length; })) * size / 2 * 100) / 100, h: Math.round(lines.length * size * 1.25 * 100) / 100 }; };' . "\n";

// The stub layout of both sides: half the size a letter, 1.25 a line.
function drawing_3d_words_test_layout($l)
{
	$lines = explode("\n", (string) $l['text']);

	return array('w' => round(max(array_map('mb_strlen', $lines)) * $l['size'] / 2, 2), 'h' => round(count($lines) * $l['size'] * 1.25, 2));
}

// A drawing 800 x 420 shown at half its size, its tag's place in the middle:
// 100 x 42 round 300, 155 on the canvas.
function drawing_3d_words_test_drawing(array $more = array(), array $write = array())
{
	$write += array('middle' => array(50, 50), 'width' => 25, 'height' => 20, 'angle' => 0, 'ground' => '#f67b50', 'ink' => '#1d1836');

	return $more + array('id' => 'd', 'type' => 'image', 'src' => '/d.png', 'x' => 100, 'y' => 50, 'w' => 400, 'h' => 210, 'rot' => 0, 'opacity' => 1,
		'drawing3d' => array('scene' => '{}', 'kind' => 'draft', 'id' => 'a1', 'size' => array(800, 420), 'items' => array('tag' => array('box' => array(30, 30, 70, 70), 'write' => array($write)))));
}

// A text laid on it, fitted unless said otherwise.
function drawing_3d_words_test_text(array $more = array(), $drawing = null, array $on = array())
{
	$text = $more + array('id' => 't', 'type' => 'text', 'text' => '1299', 'size' => 10, 'x' => 0, 'y' => 0, 'w' => 20, 'h' => 12.5, 'rot' => 0, 'align' => 'center', 'color' => '#1D1836', 'att' => 'd',
		'on' => $on + array('layer' => 'd', 'item' => 'tag', 'n' => 0, 'fit' => true));
	pg_drawing_3d_lay($text, pg_drawing_3d_place($drawing ? $drawing : drawing_3d_words_test_drawing(), 'tag'), 'drawing_3d_words_test_layout');

	return $text;
}

function drawing_3d_words_test_near($expected, $got, $about)
{
	foreach ($expected as $key => $value) {
		$near = is_numeric($value) && !is_string($value) ? (is_numeric($got[$key] ?? null) && (abs($value - $got[$key]) <= 0.011)) : (($got[$key] ?? null) === $value);
		pg_assert_true($near, $about . ', ' . $key . ': ' . json_encode($value) . ' expected, got ' . json_encode($got[$key] ?? null));
	}
}

// What the editor's twin answers for a list of cases; null without Node.
function drawing_3d_words_test_script($cases, $body)
{
	$r = drawing_3d_layer_test_node(DRAWING_3D_WORDS_LAYOUT . 'var cases = ' . json_encode($cases) . '; tell(cases.map(function (c) { ' . $body . ' }));');

	if ($r !== null) {
		drawing_3d_layer_test_ran($r);
	}

	return $r;
}

// Where a place stands, on both sides.
function test_drawing_3d_words_place()
{
	$frame = array('type' => 'frame', 'shape' => 'rect', 'd' => 'M0 0 H100 V100 H0 Z', 'vw' => 100, 'vh' => 100, 'pw' => 800, 'ph' => 420, 'zoom' => 1, 'fx' => 0, 'fy' => 0);
	// The left half of the drawing: x 100 to 300, the place's left half in it.
	$half = array('w' => 200, 'fx' => 1) + $frame;
	$cases = array(
		'as it stands'             => array(drawing_3d_words_test_drawing(), array('x' => 250, 'y' => 134, 'w' => 100, 'h' => 42, 'rot' => 0)),
		'turned a quarter'         => array(drawing_3d_words_test_drawing(array('rot' => 90), array('middle' => array(75, 50))), array('x' => 250, 'y' => 234, 'w' => 100, 'h' => 42, 'rot' => 90)),
		'an angle of its own'      => array(drawing_3d_words_test_drawing(array(), array('angle' => -5.5)), array('x' => 250, 'y' => 134, 'w' => 100, 'h' => 42, 'rot' => -5.5)),
		'both turns, past half'    => array(drawing_3d_words_test_drawing(array('rot' => 170), array('angle' => 20)), array('x' => 250, 'y' => 134, 'rot' => -170)),
		'mirrored'                 => array(drawing_3d_words_test_drawing(array('mirror' => true), array('middle' => array(20, 50), 'angle' => 10)), array('x' => 370, 'y' => 134, 'w' => 100, 'h' => 42, 'rot' => -10)),
		'stretched'                => array(drawing_3d_words_test_drawing(array('w' => 800)), array('x' => 400, 'y' => 134, 'w' => 200, 'h' => 42, 'rot' => 0)),
		'stretched and slanted'    => array(drawing_3d_words_test_drawing(array('w' => 800), array('angle' => 30)), null),
		'a crop past the place'    => array(drawing_3d_words_test_drawing(array('x' => 200, 'w' => 200, 'fx' => 0) + $frame), array('x' => 250, 'y' => 134, 'w' => 100, 'h' => 42)),
		'a crop through the place' => array(drawing_3d_words_test_drawing($half), array('x' => 250, 'y' => 134, 'w' => 50, 'h' => 42)),
		'cropped away'             => array(drawing_3d_words_test_drawing(array('w' => 140) + $half), false),
		'no size kept'             => array(array('drawing3d' => array('size' => null) + drawing_3d_words_test_drawing()['drawing3d']) + drawing_3d_words_test_drawing(), array('w' => 100, 'h' => 42)),
		'a device holds none'      => array(drawing_3d_words_test_drawing(array('shape' => 'phone') + $frame), false),
	);
	$places = drawing_3d_words_test_script(array_column($cases, 0), 'return M.drawing3dPlace(c, "tag", 0) || false;');
	$at = 0;

	foreach ($cases as $about => $case) {
		$place = pg_drawing_3d_place($case[0], 'tag');
		$place = ($place === null) ? false : $place;

		if ($case[1] === false) {
			pg_assert_same(false, $place, $about);
		} elseif ($case[1]) {
			drawing_3d_words_test_near($case[1], $place, $about);
		}

		if ($places !== null) {
			($place === false) ? pg_assert_same(false, $places[$at], $about) : drawing_3d_words_test_near($place, $places[$at], $about . ', the editor');
		}

		$at++;
	}

	// The slanted one lies whole on its face: its corners, taken back to the
	// unstretched picture, are inside the place's own rectangle.
	$place = pg_drawing_3d_place($cases['stretched and slanted'][0], 'tag');

	foreach (pg_picture_tr_room_corners($place) as $corner) {
		$dx = ($corner[0] - 500) / 2;
		$dy = $corner[1] - 155;
		pg_assert_true((abs($dx * cos(M_PI / 6) + $dy * sin(M_PI / 6)) <= 50.01) && (abs($dy * cos(M_PI / 6) - $dx * sin(M_PI / 6)) <= 21.01), 'on the face');
	}

	pg_assert_same(null, pg_drawing_3d_place(drawing_3d_words_test_drawing(), 'gone'));
	pg_assert_same(null, pg_drawing_3d_place(drawing_3d_words_test_drawing(), 'tag', 1));
	pg_assert_same(null, pg_drawing_3d_place(array('drawing3d' => null) + drawing_3d_words_test_drawing(), 'tag'), 'a picture without a recipe');
}

// The lines with the largest letters, in the middle, never past the place
// and never larger than the size asked for.
function test_drawing_3d_words_lay()
{
	$text = function ($words, $more = array(), $on = array()) {
		return $more + array('id' => 't', 'type' => 'text', 'text' => $words, 'size' => 10, 'x' => 0, 'y' => 0, 'w' => 20, 'h' => 12.5, 'on' => $on + array('layer' => 'd', 'item' => 'tag', 'n' => 0, 'fit' => false));
	};
	$cases = array(
		'one short word'      => $text('1299'),
		'two words, two lines' => $text('limited edition'),
		'a word too long'     => $text('Donaudampfschifffahrt'),
		'the size asked for'  => $text('limited edition', array(), array('size' => 9)),
		'its own line break'  => $text("NEW\n1299 only today"),
		'words of before'     => $text("limited\nedition", array(), array('words' => 'limited edition')),
		'other words since'   => $text("new\nedition", array(), array('words' => 'limited edition')),
		'right to left'       => $text('عرض خاص اليوم'),
		'without spaces'      => $text('限定版のスニーカー新発売'),
		'a picture'           => array('type' => 'image', 'w' => 300, 'h' => 100) + $text(''),
		'a tall picture'      => array('type' => 'image', 'w' => 10, 'h' => 84) + $text(''),
	);
	$place = pg_drawing_3d_place(drawing_3d_words_test_drawing(array('rot' => 12)), 'tag');
	$laid = array();

	foreach ($cases as $about => $layer) {
		pg_assert_same(true, pg_drawing_3d_lay($layer, $place, 'drawing_3d_words_test_layout'), $about);
		pg_assert_true(($layer['w'] <= $place['w'] + 0.01) && ($layer['h'] <= $place['h'] + 0.01), $about . ' is inside');
		drawing_3d_words_test_near(array('x' => $place['x'] + ($place['w'] - $layer['w']) / 2, 'y' => $place['y'] + ($place['h'] - $layer['h']) / 2, 'rot' => 12), $layer, $about);
		$laid[$about] = $layer;
	}

	pg_assert_same(array('1299', false), array($laid['one short word']['text'], isset($laid['one short word']['on']['words'])));
	pg_assert_same(array("limited\nedition", 'limited edition'), array($laid['two words, two lines']['text'], $laid['two words, two lines']['on']['words']));
	pg_assert_true(abs($laid['a word too long']['size'] - 100 / 10.5) < 0.05, 'a long word is only smaller');
	pg_assert_same(array('limited edition', 9), array($laid['the size asked for']['text'], $laid['the size asked for']['size']), 'no line broken for nothing');
	pg_assert_contains("NEW\n", $laid['its own line break']['text']);
	pg_assert_same('limited edition', $laid['words of before']['on']['words'], 'broken anew from the words');
	pg_assert_same(false, isset($laid['other words since']['on']['words']));
	pg_assert_true(count(explode("\n", $laid['without spaces']['text'])) > 1);
	drawing_3d_words_test_near(array('w' => 100, 'h' => 33.33), $laid['a picture'], 'the whole picture');
	drawing_3d_words_test_near(array('w' => 5, 'h' => 42), $laid['a tall picture'], 'the whole picture');

	$empty = $text('  ');
	pg_assert_same(array(false, $text('  ')), array(pg_drawing_3d_lay($empty, $place, 'drawing_3d_words_test_layout'), $empty), 'an empty text stays');
	$other = $text('x');
	pg_assert_same(false, pg_drawing_3d_lay($other, $place, function () {
		return null;
	}), 'a face the server lacks');

	$r = drawing_3d_words_test_script(array_values($cases), 'M.drawing3dLay(c, ' . json_encode($place) . ', layout); return c;');

	foreach ($r === null ? array() : array_keys($cases) as $i => $about) {
		drawing_3d_words_test_near($laid[$about], $r[$i], $about . ', the editor');
	}
}

// A change of a scene's layers, on both sides.
function test_drawing_3d_words_keep()
{
	$drawing = drawing_3d_words_test_drawing();
	$text = drawing_3d_words_test_text();
	$two = drawing_3d_words_test_text(array('text' => 'limited edition', 'corrections' => array('de' => array('x' => 260, 'y' => 140, 'w' => 80, 'size' => 8))));
	$hand = array('size' => 12, 'w' => 24, 'h' => 15, 'x' => 260, 'y' => 140, 'on' => array('layer' => 'd', 'item' => 'tag', 'n' => 0, 'fit' => false)) + $text;
	$logo = drawing_3d_words_test_text(array('type' => 'image', 'id' => 'p', 'src' => '/logo.png', 'w' => 60, 'h' => 60));
	$redraw = function ($write, $items = null) use ($drawing) {
		$new = drawing_3d_words_test_drawing(array(), $write);
		$new['drawing3d']['id'] = 'a2';
		$new['drawing3d']['items'] = ($items === null) ? $new['drawing3d']['items'] : $items;

		return $new;
	};
	$copy = array('id' => 'd2', 'x' => 110, 'y' => 60) + $drawing;
	$turned = array('middle' => array(30, 40), 'width' => 50, 'height' => 40, 'angle' => 15, 'ink' => '#FFFFFF');
	// about => the layers before, after, what is expected of each text.
	$cases = array(
		'nothing changed'             => array(array($drawing, $text), array($drawing, $text), array('t' => $text)),
		'the drawing moved'           => array(array($drawing, $text), array(array('x' => 137) + $drawing, $text), array('t' => array('x' => $text['x'] + 37) + $text)),
		'the drawing turned'          => array(array($drawing, $two), array(array('rot' => 90) + $drawing, $two), array('t' => array('rot' => 90, 'size' => $two['size'], 'text' => $two['text']))),
		'the drawing larger'          => array(array($drawing, $text, $logo), array(array('w' => 800, 'h' => 420) + $drawing, $text, $logo), array('t' => array('size' => 2 * $text['size']), 'p' => array('w' => 84, 'h' => 84))),
		'the recipe changed'          => array(array($drawing, $text, $logo), array($redraw($turned), $text, $logo), array('t' => array('rot' => 15, 'color' => '#FFFFFF'), 'p' => array('rot' => 15, 'h' => 84))),
		'a correction goes along'     => array(array($drawing, $two), array(array('x' => 110, 'y' => 70) + $drawing, $two), array('t' => array('corrections' => array('de' => array('x' => 270.0, 'y' => 160.0, 'w' => 80.0, 'size' => 8.0))))),
		'a colour of its own'         => array(array($drawing, array('color' => '#ff0000') + $text), array($redraw($turned), array('color' => '#ff0000') + $text), array('t' => array('color' => '#ff0000'))),
		'the thing is gone'           => array(array($drawing, $text), array($redraw(array(), array()), $text), array('t' => array('on' => null, 'att' => 'd', 'x' => $text['x'], 'size' => $text['size']))),
		'its place is gone'           => array(array($drawing, $text), array($redraw(array(), array('tag' => array('box' => array(1, 2, 3, 4)))), $text), array('t' => array('on' => null, 'x' => $text['x']))),
		'an ordinary picture'         => array(array($drawing, $text), array(array('drawing3d' => null) + $drawing, $text), array('t' => array('on' => null, 'x' => $text['x']))),
		'the drawing deleted'         => array(array($drawing, $text), array($text), array('t' => array('on' => null, 'x' => $text['x']))),
		'detached'                    => array(array($drawing, $text), array($drawing, array('att' => null) + $text), array('t' => array('on' => null, 'x' => $text['x']))),
		'moved by hand'               => array(array($drawing, $two), array($drawing, array('x' => $two['x'] + 0.3) + $two), array('t' => array('x' => $two['x'] + 0.3, 'text' => $two['text'], 'on' => array('layer' => 'd', 'item' => 'tag', 'n' => 0, 'fit' => false)))),
		'sized by hand'               => array(array($drawing, $text), array($drawing, array('size' => 12) + $text), array('t' => array('size' => 12))),
		'by hand, then moved'         => array(array($drawing, $hand), array(array('x' => 120) + $drawing, $hand), array('t' => array('x' => 280, 'y' => 140, 'size' => 12, 'on' => $hand['on']))),
		'by hand, then redrawn'       => array(array($drawing, $hand), array($redraw($turned), $hand), array('t' => array('size' => 24, 'rot' => 15, 'on' => $hand['on']))),
		'both dragged together'       => array(array($drawing, $text), array(array('x' => 120) + $drawing, array('x' => $text['x'] + 20) + $text), array('t' => array('x' => $text['x'] + 20, 'on' => $text['on']))),
		'other words'                 => array(array($drawing, $text), array($drawing, array('text' => 'limited edition') + $text), array('t' => array('text' => $two['text'], 'size' => $two['size']))),
		'another face'                => array(array($drawing, $text), array($drawing, array('font' => 'serif', 'text' => $text['text']) + $text), array('t' => array('size' => $text['size'], 'font' => 'serif'))),
		'copied with its drawing'     => array(array($drawing, $text), array($drawing, $text, $copy, array('id' => 't2', 'att' => 'd2', 'x' => $text['x'] + 10, 'y' => $text['y'] + 10) + $text), array('t' => $text, 't2' => array('on' => array('layer' => 'd2') + $text['on'], 'x' => $text['x'] + 10))),
		'copied alone'                => array(array($drawing, $text), array($drawing, $text, array('id' => 't2', 'x' => $text['x'] + 10, 'y' => $text['y'] + 10) + $text), array('t2' => array('x' => $text['x'] + 10, 'on' => array('layer' => 'd', 'item' => 'tag', 'n' => 0, 'fit' => false)))),
		'pasted where it was cut'     => array(array($drawing), array($drawing, $text), array('t' => $text)),
		'pasted on another canvas'    => array(array(), array($text), array('t' => array('on' => null, 'x' => $text['x']))),
		'tied just now'               => array(array($drawing, array('on' => null, 'size' => 5) + $text), array($drawing, array('size' => 5) + $text), array('t' => $text)),
		'locked and hidden all the same' => array(array($drawing, array('locked' => true, 'hidden' => true) + $text), array(array('x' => 137, 'locked' => true) + $drawing, array('locked' => true, 'hidden' => true) + $text), array('t' => array('x' => $text['x'] + 37))),
		'a broken tie'                => array(array($drawing, $text), array($drawing, array('on' => 'tag') + $text), array('t' => array('on' => null))),
	);
	$frame = array('type' => 'frame', 'shape' => 'rect', 'pw' => 800, 'ph' => 420, 'zoom' => 1, 'fx' => 1, 'fy' => 0);
	$cases['cropped through the place'] = array(array($drawing, $text), array(array('w' => 200) + $frame + $drawing, $text), array('t' => array('x' => 250, 'size' => 25)));
	$cases['cropped away, and back'] = array(array(array('w' => 140) + $frame + $drawing, $text), array($drawing, $text), array('t' => $text));
	$cases['cropped away'] = array(array($drawing, $text), array(array('w' => 140) + $frame + $drawing, $text), array('t' => $text));
	$clean = function ($layers) {
		return array_map(function ($l) {
			return array_filter($l, function ($v) {
				return $v !== null;
			});
		}, $layers);
	};
	$made = array();

	foreach ($cases as $about => $case) {
		$made[$about] = pg_drawing_3d_keep_words($clean($case[0]), $clean($case[1]), 'drawing_3d_words_test_layout');
		$by = array_column($made[$about], null, 'id');

		foreach ($case[2] as $id => $expected) {
			drawing_3d_words_test_near($expected, $by[$id], $about);
		}
	}

	$r = drawing_3d_words_test_script(array_map(function ($case) use ($clean) {
		return array($clean($case[0]), $clean($case[1]));
	}, array_values($cases)), 'M.drawing3dKeepWords(c[0], c[1], { layout: layout }); return c[1];');

	foreach (($r === null) ? array() : array_keys($cases) as $i => $about) {
		foreach ($made[$about] as $n => $layer) {
			$on = $layer['on'] ?? null;
			$got = $r[$i][$n]['on'] ?? null;
			unset($layer['on'], $layer['drawing3d'], $layer['corrections']);
			drawing_3d_words_test_near($layer, $r[$i][$n], $about . ', the editor');
			pg_assert_true($on == $got, $about . ', the tie: ' . json_encode(array($on, $got)));
		}
	}
}

// A translation keeps to the place: wrapped, then smaller, under its floor
// too, and marked there; both sides alike.
function test_drawing_3d_words_language()
{
	$drawing = drawing_3d_words_test_drawing(array('rot' => 10));
	$text = drawing_3d_words_test_text(array(), $drawing);
	$hand = array('size' => 8, 'w' => 16, 'h' => 10, 'x' => 292, 'y' => 150, 'on' => array('fit' => false) + $text['on']) + $text;
	$cases = array(
		'two words'            => array($text, 'neunhundert Euro'),
		'under its floor'      => array($text, 'zweitausendneunhundertneunundneunzig Euro und mehr dazu'),
		'one long word'        => array($text, 'zweitausendneunhundertneunundneunzig'),
		'by hand inside'       => array($hand, 'zweitausend Euro und mehr'),
		'by hand, turned else' => array(array('rot' => 40) + $hand, 'zweitausend Euro und mehr'),
		'by hand, outside'     => array(array('x' => 20, 'y' => 20) + $hand, 'zweitausend Euro'),
	);
	$docs = array();
	$place = pg_drawing_3d_place($drawing, 'tag');

	foreach ($cases as $about => $case) {
		$docs[] = array('doc' => array('artboard' => array('width' => 600, 'height' => 400), 'layers' => array($drawing, $case[0])), 'texts' => array(array('id' => 't', 'field' => 'text', 'text' => $case[1])));
	}

	$r = drawing_3d_words_test_script($docs, 'var f = M.languageFitted(M.languageDoc(c.doc, c.texts), layout, { w: 600, h: 400 }); return { l: f.doc.layers[1], fit: f.fit };');

	foreach (array_keys($cases) as $i => $about) {
		$fitted = pg_picture_tr_language_fitted(pg_picture_tr_language_doc($docs[$i]['doc'], $docs[$i]['texts']), 'drawing_3d_words_test_layout');
		$layer = $fitted['doc']['layers'][1];

		if ($i < 4) {
			$away = array($layer['x'] + $layer['w'] / 2 - $place['x'] - $place['w'] / 2, $layer['y'] + $layer['h'] / 2 - $place['y'] - $place['h'] / 2);
			$a = M_PI / 18;
			pg_assert_true((abs($away[0] * cos($a) + $away[1] * sin($a)) + $layer['w'] / 2 <= $place['w'] / 2 + 0.05)
				&& (abs($away[1] * cos($a) - $away[0] * sin($a)) + $layer['h'] / 2 <= $place['h'] / 2 + 0.05), $about . ' stays on the thing: ' . json_encode($layer));
		}

		if ($about === 'by hand, outside') {
			pg_assert_true($layer['x'] < 60, 'where it was put');
		}

		pg_assert_same(in_array($about, array('under its floor', 'one long word', 'by hand, turned else'), true) ? 1 : 0, $fitted['fit'], $about . ', the mark');

		if ($r !== null) {
			drawing_3d_words_test_near(array('x' => $layer['x'], 'y' => $layer['y'], 'size' => $layer['size'], 'text' => $layer['text']), $r[$i]['l'], $about . ', the editor');
			pg_assert_same($fitted['fit'], $r[$i]['fit'], $about);
		}
	}
}

// The field: the picture's size, and the things' names where several can be
// written on. The renderer and the canvas's words know the tie.
function test_drawing_3d_words_field()
{
	$catalogue = json_decode('{"things":{"cup":{"en":"Cup","tr":"Bardak"},"box":{"en":"Box","tr":"Kutu"}}}');
	$result = json_decode('{"width":960,"height":504,"scene":{"items":[{"id":"a","object":"cup"},{"id":"b","object":"box"},{"id":"c","object":"box"},{"id":"d","shapes":[]}]},'
		. '"items":{"a":{"write":[{"middle":[1,2]}]},"b":{"box":[1,2,3,4]},"c":{"write":[{"middle":[1,2]}]},"d":{"write":[]}}}');
	$field = pg_drawing_3d_field('ab', 'draft', $result, $catalogue);

	pg_assert_same(array(960, 504), $field['size']);
	pg_assert_same('{"a":{"en":"Cup","tr":"Bardak"},"c":{"en":"Box","tr":"Kutu"}}', json_encode($field['names']));
	unset($result->items->c, $result->width);
	$field = pg_drawing_3d_field('ab', 'draft', $result, $catalogue);
	pg_assert_same(array(false, false), array(isset($field['size']), isset($field['names'])), 'one place needs no name');
	pg_assert_true(pg_image_draw_known(drawing_3d_words_test_text(array('type' => 'image')), array('text', 'size', 'align', 'color')));

	$r = drawing_3d_words_test_script(array(array('items' => array('a' => 1, 'b' => 1, 'c' => 2))), 'var l = ' . json_encode(drawing_3d_words_test_drawing()) . ', w = l.drawing3d.items.tag.write[0];'
		. ' l.drawing3d.items = { a: { write: [w] }, b: { write: [w, w] }, c: { box: [1] }, x: { write: [w] } }; l.drawing3d.names = { a: { en: "Cup", tr: "Bardak" }, b: { en: "Box" } };'
		. ' return M.drawing3dPlaces(l, "tr").map(function (p) { return [p.item, p.n, p.name]; });');

	if ($r !== null) {
		pg_assert_same(array(array('a', 0, 'Bardak'), array('b', 0, 'Box 1'), array('b', 1, 'Box 2'), array('x', 0, 'x')), $r[0]);
	}
}

// ── The editor, under Node ───────────────────────────────────────────────────

// An editor whose first layer is the drawing (l1) with words on it (l5), the
// photo beside them. place(id, middle, more) gives a drawing's items.
function drawing_3d_words_test_editor($script)
{
	return drawing_3d_layer_test_node(DRAWING_3D_WORDS_LAYOUT . <<<'JS'
Editor.prototype.textLayout = function (l) { return layout(l); };
function place(middle, more) { return { tag: { write: [Object.assign({ middle: middle, width: 50, height: 50, angle: 0, ground: '#fff', ink: '#112233' }, more || {})] } }; }
e.doc.layers[0].rot = 0;
Object.assign(e.doc.layers[0].drawing3d, { size: [160, 84], items: place([50, 50]) });
var words = { id: 'l5', type: 'text', text: 'big sale', size: 5, x: 0, y: 0, w: 20, h: 6.25, rot: 0, align: 'center', color: '#112233', att: 'l1', on: { layer: 'l1', item: 'tag', n: 0, fit: true } };
M.drawing3dLay(words, M.drawing3dPlace(e.doc.layers[0], 'tag', 0), layout);
e.doc.layers.push(words);
e.opening = M.clone(e.doc);
function get(id) { return e.doc.layers.filter(function (l) { return l.id === id; })[0]; }
function at(id) { var l = get(id || 'l5'); return [l.x + l.w / 2, l.y + l.h / 2, l.size].map(function (n) { return Math.round(n * 10) / 10; }).concat([l.on ? !!l.on.fit : null]); }
function drawn(id, items) { var d = done(id, 'draft'); d.field.items = items; d.field.size = [160, 84]; return d; }
JS
		. "\n" . $script);
}

// The drawing dragged, cropped, deleted, detached; undo and redo; copies.
function test_drawing_3d_words_changes()
{
	$r = drawing_3d_words_test_editor(<<<'JS'
var out = { first: at() };
e.doc.scene = 's1';
e.opening = M.clone(e.doc);
for (var i = 1; i < 4; i++) { e.change(function (doc) { X.find(doc, 'l1').x += 10; }, 'drag', true); }
out.dragged = [at(), e.history.past.length];
e.undo();
out.undone = at();
e.redo();
out.redone = at();
e.change(function (doc) { X.find(doc, 'l1').x -= 30; });
out.back = [at(), e.dirty];
e.change(function (doc) { doc.layers = M.attachSet(doc.layers, 'l5', ''); });
out.detached = [at(), get('l5').att === undefined];
e.undo();
e.change(function (doc) { doc.layers.shift(); });
out.deleted = [at(), get('l5').att === undefined];
e.undo();
e.change(function (doc) { X.find(doc, 'l1').src = '/other.png'; });
out.replaced = [at(), get('l5').att];
e.undo();
e.select = function (ids) { this.sel = ids; };
e.addLayers([get('l1'), get('l5')], 10);
out.both = e.sel.map(at).concat([get(e.sel[1]).on.layer === e.sel[0], get(e.sel[1]).att === e.sel[0]]);
var two = e.sel.slice();
e.change(function (doc) { X.find(doc, two[0]).y += 7; });
out.own = [at(two[1]), at()];
e.addLayers([get('l5')], 10);
out.alone = [at(e.sel[0]), get(e.sel[0]).on.layer];
// Only the words' own follower goes with them.
e.change(function (doc) { doc.layers.push({ id: 'l7', type: 'rect', x: 0, y: 0, w: 4, h: 4, rot: 0, att: 'l5' }); });
e.change(function (doc) { X.find(doc, 'l1').x += 5; });
out.follower = get('l7').x;
// The same layers at another board size: the words are on the thing.
var big = M.resizeDoc(e.doc, 400, 400).doc.layers, l = big[2], p = M.drawing3dPlace(big[0], 'tag', 0);
out.resized = [Math.abs(l.x + l.w / 2 - p.x - p.w / 2) < 0.1, Math.abs(l.y + l.h / 2 - p.y - p.h / 2) < 0.1, l.w <= p.w + 0.1];
// Another scene opened: nothing is carried nor let go.
e.change(function (doc) { M.sceneOpen(doc, 's2'); });
e.change(function (doc) { M.sceneOpen(doc, 's1'); });
out.scene = at();
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	list($x, $y, $size) = $r['first'];
	pg_assert_same(array(array($x + 30, $y, $size, true), 1), $r['dragged'], 'one undo step');
	pg_assert_same(array($r['first'], array($x + 30, $y, $size, true)), array($r['undone'], $r['redone']));
	pg_assert_same(array($r['first'], false), $r['back'], 'put back, nothing is left to save');
	pg_assert_same(array(array($x, $y, $size, null), true), $r['detached']);
	pg_assert_same(array(array($x, $y, $size, null), true), $r['deleted']);
	pg_assert_same(array(array($x, $y, $size, null), 'l1'), $r['replaced'], 'still attached to the picture');
	pg_assert_same(array(true, true), array_slice($r['both'], 2));
	pg_assert_same(array($x + 10, $y + 10, $size, true), $r['both'][1]);
	pg_assert_same(array(array($x + 10, $y + 17, $size, true), $r['first']), $r['own'], 'each copy with its own drawing');
	pg_assert_same(array(array($x + 10, $y + 10, $size, false), 'l1'), $r['alone']);
	pg_assert_same(5, $r['follower']);
	pg_assert_same(array(true, true, true), $r['resized']);
	pg_assert_same(array($x + 5, $y, $size, true), $r['scene']);
}

// A redraw lays the words anew in its own undo step, the later of two
// counts, and the full size moves nothing.
function test_drawing_3d_words_redraw()
{
	$r = drawing_3d_words_test_editor(<<<'JS'
var out = { first: at() }, first = null;
answers = function (body) {
	if (body.kind === 'final') { var d = done('f1', 'final'); d.field.items = place([25.1, 50]); d.field.size = [2400, 1260]; return d; }
	if (body.change === 'one') { return new Promise(function (r) { first = r; }); }
	return drawn('d2', (body.change === 'none') ? {} : place([25, 50], { width: 25, ink: '#ffffff' }));
};
var one = e.drawing3dDraw('l1', { change: 'one' });
e.drawing3dDraw('l1', { change: 'two' }).then(function (ok) {
	out.drawn = [ok, at(), get('l5').color, get('l5').text, e.history.past.length];
	first(drawn('d1b', place([90, 90])));
	return one;
}).then(function (ok) {
	out.late = [ok, at()];
	return wait(20);
}).then(function () {
	out.full = [look()[0][3], at(), e.history.past.length];
	e.change(function (doc) { X.find(doc, 'l2').x += 1; });
	out.after = at();
	e.undo();
	e.undo();
	out.undone = [at(), get('l5').color, get('l5').on.fit];
	e.redo();
	out.redone = at();
	return e.drawing3dDraw('l1', { change: 'none' });
}).then(function () {
	out.gone = [at(), get('l5').att, get('l5').text];
	tell(out);
});
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same(array(50, 41, true), array($r['first'][0], $r['first'][1], $r['first'][3]));
	pg_assert_same(array(true, '#ffffff', "big\nsale", 1), array($r['drawn'][0], $r['drawn'][2], $r['drawn'][3], $r['drawn'][4]));
	pg_assert_same(array(30, 41), array_slice($r['drawn'][1], 0, 2), 'the new place');
	pg_assert_same(array(false, $r['drawn'][1]), $r['late'], 'the earlier answer comes later');
	pg_assert_same(array('final', $r['drawn'][1], 1), $r['full'], 'the full size moves nothing and is no step');
	pg_assert_same($r['drawn'][1], $r['after']);
	pg_assert_same(array($r['first'], '#112233', true), $r['undone']);
	pg_assert_same($r['drawn'][1], $r['redone']);
	pg_assert_same(array(array($r['drawn'][1][0], 41, $r['drawn'][1][2], null), 'l1', "big\nsale"), $r['gone'], 'the thing gone, the words stay');
}

// Typing: fitted with every letter, the lines never in what is typed; the
// words fitted there are typed into again. Without 3D no button shows and a
// text stays as it stands, its tie kept.
function test_drawing_3d_words_typing()
{
	$r = drawing_3d_words_test_editor(<<<'JS'
var out = {}, type = function (value) { e.change(function (doc) { var l = X.find(doc, 'l5'); l.marks = M.marksAfterEdit(l.text, value, l.marks); l.text = value; }, 'type', true); };
e.textEdit = { id: 'l5' };
out.lines = get('l5').text;
get('l5').marks = [{ from: 4, to: 8, kind: 'block', color: '#ffff00' }];
type('big sale today');
out.typed = [get('l5').text, get('l5').on.words, at()];
e.change(function (doc) { X.find(doc, 'l5').color = '#ff0000'; });
out.colour = [get('l5').text, at()];
get('l5').marks.push({ from: 9, to: 14, kind: 'block', color: '#ffff00' });
type('big sale just today');
type('big sale just today tomorrow');
out.more = [get('l5').text, get('l5').marks.map(function (m) { return [m.from, m.to]; })];
type('big\nsale');
out.broken = [get('l5').text, get('l5').on.words === undefined];
e.textEdit = null;
e.change(function (doc) { X.find(doc, 'l5').size = 3; });
out.hand = at();
e.newText = function (x, y) { return { type: 'text', text: '', size: 9, x: x, y: y, w: 5, h: 5, rot: 0, opacity: 1, bg: '#000000', align: 'left', color: '#abcdef' }; };
e.toSelect = none;
e.select = function (ids) { this.sel = ids; };
e.startTextEdit = function (l) { out.start = out.start || []; out.start.push([l.id || '', l.align, l.color, l.bg === undefined, l.on, l.att]); };
e.drawing3dWriteOn('l1', 'tag', 0);
get('l5').on.fit = true;
e.drawing3dWriteOn('l1', 'tag', 0);
e.drawing3dWriteOn('l1', 'gone', 0);
// Its first letter joins the document fitted.
e.change(function (doc) { doc.layers.push({ id: 'l8', type: 'text', text: 'a', size: 1, x: 0, y: 0, w: 5, h: 5, rot: 0, att: 'l1', on: { layer: 'l1', item: 'tag', n: 0, fit: true } }); e.textEdit = { id: 'l8' }; });
out.letter = at('l8');
e.textEdit = null;
window.pgImageEditorConfig.drawing3d = null;
var was = at();
e.change(function (doc) { X.find(doc, 'l5').text = 'much much longer words'; });
out.off = [was, at(), get('l5').text];
e.change(function (doc) { X.find(doc, 'l1').x += 10; });
out.offMoved = at();
tell(out);
JS
	);

	if ($r === null) {
		return;
	}

	drawing_3d_layer_test_ran($r);
	pg_assert_same('big sale', $r['lines']);
	pg_assert_same(array("big sale\ntoday", 'big sale today'), array_slice($r['typed'], 0, 2));
	pg_assert_same(array("big sale just\ntoday tomorrow", array(array(4, 8), array(14, 19))), $r['more'], 'a highlight stays on its letters');
	pg_assert_same($r['typed'][0], $r['colour'][0], 'a colour chosen meanwhile keeps the lines');
	pg_assert_same($r['typed'][2], $r['colour'][1]);
	pg_assert_same(array("big\nsale", true), $r['broken'], 'a line break of the person\'s own');
	pg_assert_same(false, $r['hand'][3]);
	$on = array('layer' => 'l1', 'item' => 'tag', 'n' => 0, 'fit' => true);
	pg_assert_same(2, count($r['start']));
	pg_assert_same(array('', 'center', '#112233', true, $on, 'l1'), $r['start'][0], 'a new text in the place\'s ink');
	pg_assert_same('l5', $r['start'][1][0], 'the text that stands there');
	pg_assert_same(array(50, 41, true), array($r['letter'][0], $r['letter'][1], $r['letter'][3]));
	pg_assert_same(array($r['off'][0], 'much much longer words'), array($r['off'][1], $r['off'][2]));
	pg_assert_same(array($r['off'][0][0] + 10, true), array($r['offMoved'][0], $r['offMoved'][3]));
}
