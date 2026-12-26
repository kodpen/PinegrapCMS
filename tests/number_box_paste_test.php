<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a figure pasted into a rate or a whole-number box of the panel
 * (assets/js/backend.src.js, pgNumberPaste): it takes the place of what is
 * selected, as in a box without a mask. The mask alone mixed the digits of
 * both: 365 pasted over a selected 30 gave 303653.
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
 * Runs a script after figure() and placed(); null without Node.
 */
function number_box_paste_node($script)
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
	$from = strpos($source, '    var figure = function (text, whole) {');
	$to = strpos($source, '    window.pgNumberPaste = ');

	if (!pg_assert_true(($from !== false) && ($to !== false) && ($from < $to), 'the number boxes read a pasted figure')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpaste');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, substr($source, $from, $to - $from) . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_number_box_paste_reads_one_figure()
{
	// text, in a rate box, in a whole-number box
	$cases = array(
		array('365', '365', '365'),
		array(" 12\n", '12', '12'),
		array('8,25', '8.25', null),
		array('8.25', '8.25', null),
		array('12.345,67', '12345.67', null),
		array('12,345.67', '12345.67', null),
		array('1 234,5', '1234.5', null),
		array("1'234.5", '1234.5', null),
		array('1.000', '1.000', '1000'),
		array('1,000', '1.000', '1000'),
		array('1.234.567', '1234567', '1234567'),
		array('12.00', '12.00', '12'),
		array('0.500', '0.500', null),
		array('$ 7.50', '7.50', null),
		array('₺7,50', '7.50', null),
		array('7,50 TL', '7.50', null),
		array('USD 30', '30', '30'),
		array('% 7,5', '7.5', null),
		array('30 gün', '30', '30'),
		array('-4', '-4', '-4'),
		array("\u{2212}4", '-4', '-4'),
		array('-$4', '-4', '-4'),
		array('abc', null, null),
		array('', null, null),
		array('12.05.2026', null, null),
		array('10-20', null, null),
		array('1 2', null, null),
		array('1e5', null, null),
		array('<b>5</b>', null, null),
	);
	$result = number_box_paste_node('console.log(JSON.stringify(' . json_encode(array_column($cases, 0)) . '.map(function (t) { return [figure(t, false), figure(t, true)]; })));');

	if ($result === null) {
		return;
	}

	foreach ($cases as $i => $case) {
		pg_assert_same(array($case[1], $case[2]), $result[$i], 'read: ' . json_encode($case[0]));
	}
}

function test_number_box_paste_takes_the_place_of_what_is_selected()
{
	// text, shown, selection, length of the box, the options that differ, value, characters behind the cursor
	$cases = array(
		array('365', '30', 0, 2, 6, array(), '365', 0),
		array('5', '30', 0, 1, 6, array(), '50', 1),
		array('5', '30', 2, 2, 6, array(), '305', 0),
		array('5', '30', 1, 1, 6, array(), '350', 1),
		array('365', '', 0, 0, 6, array(), '365', 0),
		array('365', '0', 1, 1, 6, array(), '365', 0),
		array('3,4', '12.5', 4, 4, 6, array(), null, null),
		array('-4', '30', 2, 2, 6, array(), null, null),
		array('-4', '30', 0, 2, 6, array(), '-4', 0),
		array('-4', '30', 0, 2, 6, array('allowMinus' => false), null, null),
		array('abc', '30', 0, 2, 6, array(), null, null),
		array('7.123456', '30', 0, 2, 6, array(), '7.1234', 0),
		array('1234567', '30', 0, 2, 6, array(), null, null),
		array('1234567', '30', 0, 2, -1, array(), '1234567', 0),
		array('1.000', '30', 0, 2, 6, array('digits' => 0), '1000', 0),
		array('1001', '30', 0, 2, -1, array('digits' => 0, 'min' => '0', 'max' => '1000'), null, null),
		array('1000', '30', 0, 2, -1, array('digits' => 0, 'min' => '0', 'max' => '1000'), '1000', 0),
	);
	$script = 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) {
		var opts = Object.assign({ radixPoint: ".", digits: "*", allowMinus: true, min: null, max: null }, c[5]);
		var put = placed(c[0], c[1], c[2], c[3], opts, c[4]);
		return put ? [put.value, put.after] : [null, null];
	})));';
	$result = number_box_paste_node($script);

	if ($result === null) {
		return;
	}

	foreach ($cases as $i => $case) {
		pg_assert_same(array($case[6], $case[7]), $result[$i], json_encode($case[0]) . ' into ' . json_encode($case[1]) . ' at ' . $case[2] . '-' . $case[3]);
	}
}
