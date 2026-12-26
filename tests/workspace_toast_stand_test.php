<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where the Workspace's notices stand (assets/js/workspace.js,
 * toastLift(), run under node): above the message box and above an open
 * drawer's or dialog's foot, and in the corner where no foot is under them.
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

// toastLift() over the cases; null when node is missing.
function workspace_toast_stand_test_lifts($cases)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(preg_match('/^    function toastLift\(box, feet, whole\) \{.*?^    \}$/ms', $source, $lift) === 1, 'toastLift() is found');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwstoast') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $lift[0] . "\n" . 'console.log(JSON.stringify(' . json_encode($cases)
		. '.map(function (c) { return toastLift(c[0], c[1], c[2]); })));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_toast_stands_above_the_foot_under_it()
{
	$phone = array('left' => 0, 'right' => 390, 'height' => 93);
	$wide = array('left' => 0, 'right' => 392, 'height' => 93);
	$foot = function ($left, $right, $top, $bottom) {
		return array('left' => $left, 'right' => $right, 'top' => $top, 'bottom' => $bottom);
	};
	$lifts = workspace_toast_stand_test_lifts(array(
		array($phone, array(), 844),
		array($phone, array($foot(0, 390, 739, 844)), 844),
		array($phone, array($foot(9, 381, 778, 835)), 844),
		array($wide, array($foot(885, 1427, 830, 887)), 900),
		array($phone, array($foot(24, 366, 480, 540)), 844),
		array($phone, array($foot(0, 390, 700, 760), $foot(0, 390, 780, 844)), 844),
		array($phone, array($foot(0, 390, 40, 844)), 844),
	));

	if ($lifts === null) {
		return;
	}

	pg_assert_same(0, $lifts[0], 'nothing at the foot');
	pg_assert_same(105, $lifts[1], 'the message box');
	pg_assert_same(66, $lifts[2], 'a drawer\'s foot on a phone');
	pg_assert_same(0, $lifts[3], 'a drawer\'s foot at the other side');
	pg_assert_same(0, $lifts[4], 'a dialog\'s foot higher than the notice');
	pg_assert_same(144, $lifts[5], 'a second foot met on the way up');
	pg_assert_same(751, $lifts[6], 'the notice stays in the window');
}

// Every notice takes the corner from toastHost(), whose watch puts it there.
function test_workspace_toast_host_watches_the_feet()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('new ResizeObserver(toastStand)', $source);
	pg_assert_contains("'.ws-composer-wrap, .drawer-footer, .dialog-footer'", $source);
}
