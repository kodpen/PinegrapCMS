<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a price typed with the decimal key of a phone's own region into a
 * panel money box (assets/js/backend.src.js, pgMoneySeparator): "24,90" on an
 * English panel is 24.90, as pg_parse_amount() reads it, not 2,490.00.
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

/**
 * Types each text into a stand-in of the mask, which drops separators and
 * keeps digits, and answers what the box holds once it is left; "<" deletes
 * the last digit. null without Node.
 */
function money_mask_typed($texts, $radix, $group, $digits)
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

	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'));
	$from = strpos($source, '    var bare = function (digits) {');
	$to = strpos($source, '    window.pgMoneySeparator = ');

	if (!pg_assert_true(($from !== false) && ($to !== false) && ($from < $to), 'the money box reads a typed separator')) {
		return null;
	}

	$script = '(function () {' . substr($source, $from, $to - $from) . '
		var opts = {radixPoint: ' . json_encode($radix) . ', groupSeparator: ' . json_encode($group) . ', digits: ' . json_encode((string) $digits) . '};
		console.log(JSON.stringify(' . json_encode($texts) . '.map(function (text) {
			var note = null, minus = "", front = "", back = null;
			var box = function () { return minus + (front || "0") + opts.radixPoint + (back || "") + "0".repeat(opts.digits).slice((back || "").length); };
			text.split("").forEach(function (c) {
				if (c === "<") { front = front.slice(0, -1); return; }
				note = follow(note, c, box(), opts);
				if (c === "-") { minus = "-"; } else if (c === opts.radixPoint) { back = ""; } else if (c !== opts.groupSeparator) {
					if (back !== null) { back += c; } else { front = (front + c).replace(/^0+/, ""); }
				}
			});
			return meant(note, box(), opts) || box();
		})));
	})();';
	$file = tempnam(sys_get_temp_dir(), 'pgmoney');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_money_box_takes_the_other_decimal_key()
{
	$english = array(
		'24,90' => '24.90', '24,9' => '24.9', '24.90' => '24.90', '0,05' => '0.05', ',50' => '0.50', '1234,56' => '1234.56',
		'-3,20' => '-3.20', '24,95<0' => '24.90', '250' => '250.00',
		// Three digits, or a second separator, group thousands.
		'12,500' => '12500.00', '1,234.56' => '1234.56', '1,234,56' => '123456.00', '1,234,567' => '1234567.00',
		// Deleted past the separator: a new figure.
		'24,<<90' => '90.00',
	);
	$answer = money_mask_typed(array_map('strval', array_keys($english)), '.', ',', 2);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array_values($english), $answer, 'an English panel');
	pg_assert_same(array('24,90', '12500,00', '1234,56'), money_mask_typed(array('24.90', '12.500', '1.234,56'), ',', '.', 2), 'a Turkish panel');
	pg_assert_same(array('0.02853', '1234.00000000'), money_mask_typed(array('0,02853', '1,234'), '.', ',', 8), 'an exchange rate box');
}

// Each figure a person types is the one the server would read.
function test_money_box_agrees_with_the_server()
{
	$s = pg_number_separators();
	$typed = array('24,90', '24.90', '1234,5', '0,05', '7.5', '12' . $s['thousands'] . '500');
	$answer = money_mask_typed($typed, $s['decimal'], $s['thousands'], 2);

	if ($answer === null) {
		return;
	}

	foreach ($typed as $index => $text) {
		pg_assert_same(pg_parse_amount($text), pg_parse_amount($answer[$index]), $text);
	}
}

// An iPhone keeps the focus in the box while Save is tapped, so the figure is
// settled before a press and before the form goes, not only on leaving.
function test_money_box_settles_before_a_save()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains("window.addEventListener('focusout'", $source, 'on leaving the box');
	pg_assert_contains("['pointerdown', 'submit'].forEach(", $source, 'before a press and a sent form');
	pg_assert_contains("event.key === 'Enter'", $source, 'before Return');
}

// A box that holds only its zero stands at the right edge, so a click in the
// empty part of it put the cursor before the zero: 25 became 250.
function test_money_box_gives_its_lone_zero_up_at_a_click()
{
	$out = array();
	$code = 1;

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'));
	$from = strpos($source, '    var loneZero = function (text) {');
	$to = ($from === false) ? false : strpos($source, "\n    };\n", $from);

	if (!pg_assert_true($to !== false, 'the money box knows a lone zero')) {
		return;
	}

	$texts = array('0', '0,00', '0.00', '-0', '0,000', '', '0,50', '10', '12,50', '0,05', '-');
	$file = tempnam(sys_get_temp_dir(), 'pgzero');
	file_put_contents($file, substr($source, $from, $to - $from) . "\n};\nconsole.log(JSON.stringify(" . json_encode($texts) . '.map(loneZero)));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array(true, true, true, true, true, false, false, false, false, false, false), json_decode(implode("\n", $out), true), implode("\n", $out));
	pg_assert_contains("window.addEventListener('click', function (event) {\n        var box = event.target;\n        var mask = box && box.inputmask;", $source, 'a click is listened to');
}
