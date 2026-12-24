<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pair kerning of the server's canvas drawing
 * (includes/fn/image_font_pairs.php and pg_image_draw_text_layout()): the
 * GPOS pairs of both formats, behind an extension lookup and the old kern
 * table, the letters' places against the editor's own layout (run under
 * Node), and font files that are cut or point anywhere.
 *
 * Fixtures: font_pairs/inter-700.ttf holds 26 letters of Inter Bold (SIL
 * Open Font License, as assets/fonts/inter/LICENSE.txt; class pairs behind
 * an extension lookup); outline/fixture.otf has a glyph pair and a class
 * pair, outline/fixture.ttf a kern table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_font_pairs.php');

/**
 * A font file of tests/fixtures.
 *
 * @param string $name
 * @return string
 */
function image_font_pairs_test_file($name)
{
	return dirname(__FILE__) . '/fixtures/' . $name;
}

/**
 * A text laid out as pg_image_draw_plan() lays one out.
 *
 * @param array  $l    what differs from "Ta" at 52 px
 * @param string $path its font file
 * @return array
 */
function image_font_pairs_test_layout($l, $path)
{
	$l += array('text' => 'Ta', 'size' => 52, 'lineHeight' => 1.25, 'spacing' => 0, 'pad' => 0, 'align' => 'left', 'bg' => null, 'file' => $path);
	$font = pg_image_draw_font_read(image_font_pairs_test_file('font_pairs/inter-700.ttf'));

	return pg_image_draw_text_layout($l, function ($letter) use ($font, $l) {
		return pg_image_draw_font_advance($font, $letter) * $l['size'] / $font['upem'];
	}, 50, 13);
}

/**
 * The pairs a font's bytes give, through the same steps as a file's.
 *
 * @param string $bytes
 * @param string $letters
 * @return array pair => share of the size, only those that are not 0
 */
function image_font_pairs_test_pairs($bytes, $letters)
{
	$path = tempnam(sys_get_temp_dir(), 'pgpairs');
	file_put_contents($path, $bytes);
	$found = array();

	foreach (str_split($letters) as $a) {
		foreach (str_split($letters) as $b) {
			$value = pg_image_font_pair($path, $a, $b);

			if ($value !== 0.0) {
				$found[$a . $b] = round($value, 4);
			}
		}
	}

	unlink($path);

	return $found;
}

/**
 * Where a table of a font's bytes begins.
 *
 * @param string $bytes
 * @param string $tag
 * @return int
 */
function image_font_pairs_test_table($bytes, $tag)
{
	for ($i = 0; $i < pg_image_draw_u16($bytes, 4); $i++) {
		if (substr($bytes, 12 + 16 * $i, 4) === $tag) {
			return pg_image_draw_u32($bytes, 12 + 16 * $i + 8);
		}
	}

	return 0;
}

// "Ta" in Inter Bold at 52 px: the browser draws the "a" at 30.9, the
// letters' own widths alone put it at 34.7.
function test_image_font_pairs_layout_ta()
{
	$inter = image_font_pairs_test_file('font_pairs/inter-700.ttf');
	$chars = image_font_pairs_test_layout(array(), $inter)['lines'][0]['chars'];

	pg_assert_same(30.9, round($chars[1][1], 1), 'the pair is drawn closer');
	pg_assert_same(34.7, round(image_font_pairs_test_layout(array(), '')['lines'][0]['chars'][1][1], 1), 'without a font file as wide as its letters');

	// Letter spacing: the pair's kerning stays on its second letter, and
	// the next letter has the spacing alone.
	$plain = image_font_pairs_test_layout(array('text' => 'Tar'), $inter)['lines'][0];
	$spaced = image_font_pairs_test_layout(array('text' => 'Tar', 'spacing' => 0.1), $inter)['lines'][0];

	foreach (array(0, 5.2, 10.4) as $j => $more) {
		pg_assert_true(abs($spaced['chars'][$j][1] - $plain['chars'][$j][1] - $more) < 0.02, 'letter ' . $j . ' moves by the spacing before it');
	}

	pg_assert_true(abs($spaced['width'] - $plain['width'] - 10.4) < 0.02, 'the width');
}

// Every letter stands where the editor's M.textLayout() puts it: Turkish
// letters, two lines, centred and right-aligned, spacing, a background.
function test_image_font_pairs_layout_as_the_editor()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$inter = image_font_pairs_test_file('font_pairs/inter-700.ttf');
	$cases = array();

	foreach (array('Tarih yeni,', 'Yedek parça', "Tatişa\nİğdYa Ta.", 'AVATAV Şışa') as $text) {
		foreach (array('left', 'center', 'right') as $align) {
			foreach (array(0, 0.05) as $spacing) {
				$cases[] = array('text' => $text, 'align' => $align, 'spacing' => $spacing, 'size' => 23, 'lineHeight' => 1.25, 'pad' => 0.3, 'bg' => ($align === 'right') ? '#ffffff' : '');
			}
		}
	}

	$file = tempnam(sys_get_temp_dir(), 'pgpairs');
	file_put_contents($file, 'var M = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_image_editor_model.js') . '), f = M.fontRead(require("fs").readFileSync(' . json_encode($inter) . '));' . "\n"
		. 'var em = 23 / f.upm, g = function (c) { return M.fontGlyph(f, c.codePointAt(0)); };' . "\n"
		. 'var measure = function (font, s) { return Array.from(s).reduce(function (w, c, i, all) { return w + (M.fontAdvance(f, g(c)) + ((i && (c !== " ") && (all[i - 1] !== " ")) ? M.fontKerning(f, g(all[i - 1]), g(c)) : 0)) * em; }, 0); };' . "\n"
		// Without spacing the layout leaves the places to the browser: the
		// width up to and with a letter less its own.
		. 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (l) { var lay = M.textLayout(l, measure, function () { return { ascent: 50, descent: 13 }; }); return { w: lay.w, h: lay.h, lines: lay.lines.map(function (line) {'
		. ' var at = ""; return { x: line.x, base: line.base, width: line.width, at: Array.from(line.text).map(function (c, j) { at += c; return line.chars ? line.chars[j][1] : measure("", at) - measure("", c); }) }; }) }; })));');

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$expected = (array) json_decode(implode("\n", $out), true);
	pg_assert_same(count($cases), count($expected));

	foreach ($cases as $i => $l) {
		$name = json_encode(array($l['text'], $l['align'], $l['spacing']), JSON_UNESCAPED_UNICODE);
		$layout = image_font_pairs_test_layout(array('bg' => ($l['bg'] !== '') ? array(255, 255, 255) : null) + $l, $inter);
		pg_assert_true(abs($expected[$i]['w'] - $layout['w']) < 0.02, $name . ' width of the box');

		foreach ($expected[$i]['lines'] as $n => $line) {
			pg_assert_true(abs($line['x'] - $layout['lines'][$n]['x']) < 0.02, $name . ' line ' . $n);
			pg_assert_true(abs($line['base'] - $layout['lines'][$n]['base']) < 0.02, $name . ' baseline ' . $n);

			foreach ($line['at'] as $j => $x) {
				pg_assert_true(abs($x - $layout['lines'][$n]['chars'][$j][1]) < 0.02, $name . ' line ' . $n . ' letter ' . $j . ': ' . $x . ' and ' . $layout['lines'][$n]['chars'][$j][1]);
			}
		}
	}
}

// Both formats of a pair subtable, a kern table, and what has no kerning.
function test_image_font_pairs_tables()
{
	foreach (array('otf' => array('AV' => -0.06, 'VA' => -0.04, 'OA' => -0.04), 'ttf' => array('AV' => -0.08, 'VA' => -0.07)) as $kind => $expected) {
		$bytes = file_get_contents(image_font_pairs_test_file('outline/fixture.' . $kind));
		$cmap = image_font_pairs_test_table($bytes, 'cmap');
		$map = 0;

		for ($i = 0; $i < pg_image_draw_u16($bytes, $cmap + 2); $i++) {
			$at = $cmap + pg_image_draw_u32($bytes, $cmap + 8 + 8 * $i);
			$map = (pg_image_draw_u16($bytes, $at) === 4) ? $at : $map;
		}

		$face = pg_image_font_pair_face(array('bytes' => $bytes, 'map' => $map, 'upem' => 1000));
		$found = array();

		foreach (array('A', 'V', 'O') as $a) {
			foreach (array('A', 'V', 'O') as $b) {
				$value = pg_image_font_pair_value($face, $a, $b);

				if ($value !== 0.0) {
					$found[$a . $b] = $value;
				}
			}
		}

		pg_assert_same($expected, $found, $kind);
	}

	$inter = image_font_pairs_test_file('font_pairs/inter-700.ttf');

	pg_assert_same(-150, (int) round(pg_image_font_pair($inter, 'T', 'a') * 2048), 'an extension lookup');
	pg_assert_same(0.0, pg_image_font_pair($inter, 'a', 'a'), 'a pair without kerning');
	pg_assert_same(0.0, pg_image_font_pair($inter, 'T', 'Ω'), 'a letter the font lacks');
	pg_assert_same(0.0, pg_image_font_pair(__FILE__, 'T', 'a'), 'not a font');
	pg_assert_same(0.0, pg_image_font_pair($inter . '.none', 'T', 'a'), 'no file');
}

// The run two neighbours are shaped in.
function test_image_font_pairs_script()
{
	foreach (array(array('T', 'a', 'latn'), array('Ş', ',', 'latn'), array('.', '1', 'latn'), array('Т', 'а', 'cyrl'), array('"', 'Τ', 'grek'), array('T', 'а', ''), array('T', ' ', ''), array(' ', 'T', ''), array("\xC2\xA0", 'T', '')) as $case) {
		pg_assert_same($case[2], pg_image_font_pair_script($case[0], $case[1]), $case[0] . $case[1]);
	}
}

// A cut or a damaged file: an answer without an error, in little time, and
// no kerning wider than the letters are.
function test_image_font_pairs_broken_files()
{
	$bytes = file_get_contents(image_font_pairs_test_file('font_pairs/inter-700.ttf'));
	$gpos = image_font_pairs_test_table($bytes, 'GPOS');
	$whole = image_font_pairs_test_pairs($bytes, 'TaYeAV');

	pg_assert_true(isset($whole['Ta'], $whole['Ye'], $whole['AV']), 'the whole file has pairs');
	pg_assert_same(array(), image_font_pairs_test_pairs(substr($bytes, 0, $gpos + 40), 'TaYeAV'), 'a file cut inside its pair table has none');

	$errors = array();
	set_error_handler(function ($level, $message) use (&$errors) {
		$errors[$message] = true;

		return true;
	});
	$started = microtime(true);
	$wide = 0;

	try {
		for ($length = 0; $length < strlen($bytes); $length += 61) {
			image_font_pairs_test_pairs(substr($bytes, 0, $length), 'Ta');
		}

		// Every 16 bit number of the pair table in turn far out, all of
		// them far out, and none.
		$end = strlen($bytes);

		for ($at = $gpos; $at < min($end, $gpos + 400); $at += 2) {
			foreach (array("\xFF\xFF", "\x7F\xFF", "\x00\x00") as $wild) {
				foreach (image_font_pairs_test_pairs(substr_replace($bytes, $wild, $at, 2), 'Ta') as $value) {
					$wide = max($wide, abs($value));
				}
			}
		}

		foreach (array("\xFF", "\x00", "\x01") as $fill) {
			image_font_pairs_test_pairs(substr($bytes, 0, $gpos) . str_repeat($fill, $end - $gpos), 'TaYeAV');
		}
	} finally {
		restore_error_handler();
	}

	pg_assert_same(array(), array_keys($errors), 'no error of PHP');
	pg_assert_true($wide <= 1.0, 'no more than the size of the font');
	pg_assert_true(microtime(true) - $started < 10, 'it does not run on');
}

// A table made to cost: 512 subtables of a lookup that all hold a long,
// fruitless class table. The tries of a face end it.
function test_image_font_pairs_work_is_limited()
{
	$n = function ($value) {
		return pack('n', $value);
	};
	$limits = pg_image_font_pair_limits();
	// Script DFLT -> language -> feature 0 (kern) -> lookup 0, whose 65535
	// subtables are one and the same (behind the list of their offsets).
	$head = $n(1) . $n(0) . $n(10) . $n(30) . $n(44)
		. $n(1) . 'DFLT' . $n(8) . $n(4) . $n(0) . $n(0) . $n(0xFFFF) . $n(1)
		. $n(0);
	$head = str_pad($head, 30, "\0") . $n(1) . 'kern' . $n(8) . $n(0) . $n(1) . $n(0);
	$head = str_pad($head, 44, "\0") . $n(1) . $n(4);
	$list = $n(2) . $n(0) . $n(0xFFFF) . str_repeat($n(6 + 2 * $limits['subtables']), $limits['subtables']);
	// Format 1, a coverage of glyph 1 alone, no pair set.
	$sub = $n(1) . $n(10) . $n(4) . $n(0) . $n(0) . $n(1) . $n(1) . $n(1);
	$table = $head . $list . $sub;
	$scripts = pg_image_font_pair_scripts($table);

	pg_assert_same($limits['subtables'], count($scripts['latn'][0]), 'the subtables are limited');

	// A character map of one segment: code = glyph.
	$map = $n(4) . $n(32) . $n(0) . $n(4) . $n(0) . $n(0) . $n(0) . $n(0xFFFE) . $n(0xFFFF) . $n(0) . $n(1) . $n(0xFFFF) . $n(0) . $n(1) . $n(0) . $n(0);
	$face = array('upem' => 1000, 'map' => $map, 'table' => $table, 'scripts' => $scripts, 'old' => array(), 'tries' => $limits['tries']);
	$started = microtime(true);

	for ($i = 0; $i < 2000; $i++) {
		pg_assert_same(0.0, pg_image_font_pair_value($face, chr(65 + $i % 26), chr(65 + intdiv($i, 26) % 26)));
	}

	pg_assert_true($face['tries'] < 0, 'the tries ran out');
	pg_assert_true(microtime(true) - $started < 5, 'in little time');
}
