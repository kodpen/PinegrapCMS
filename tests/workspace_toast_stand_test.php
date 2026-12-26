<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where the Workspace's notices stand (assets/js/workspace.js,
 * toastLift() and toastHidden(), run under node): above the message box and
 * above an open drawer's or dialog's foot, above a phone's keyboard, and in
 * the corner where none of them is under them.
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
	return workspace_toast_stand_test_run('toastLift(c[0], c[1], c[2])', $cases);
}

// One JavaScript expression over the cases (c), with both functions at hand;
// null when node is missing.
function workspace_toast_stand_test_run($expression, $cases)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(preg_match('/^    function toastLift\(box, feet, whole\) \{.*?^    \}$/ms', $source, $lift) === 1, 'toastLift() is found');
	pg_assert_true(preg_match('/^    function toastHidden\(view, whole\) \{.*?^    \}$/ms', $source, $hidden) === 1, 'toastHidden() is found');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgwstoast') : false;

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $lift[0] . "\n" . $hidden[0] . "\n" . 'console.log(JSON.stringify(' . json_encode($cases)
		. '.map(function (c) { return ' . $expression . '; })));');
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

// The part an on-screen keyboard hides is added under the lift, and the feet
// are met from the keyboard's top.
function test_workspace_toast_stands_above_the_keyboard()
{
	$view = function ($top, $height, $scale) {
		return array('offsetTop' => $top, 'height' => $height, 'scale' => $scale);
	};
	$phone = array('left' => 0, 'right' => 390, 'height' => 93);
	$box = array(array('left' => 0, 'right' => 390, 'top' => 453, 'bottom' => 508));
	$moved = array(array('left' => 0, 'right' => 390, 'top' => 553, 'bottom' => 608));
	$foot = array(array('left' => 0, 'right' => 390, 'top' => 789, 'bottom' => 844));
	$stands = workspace_toast_stand_test_run('[toastHidden(c[0], 844), toastHidden(c[0], 844) + toastLift(c[1], c[2], 844 - toastHidden(c[0], 844))]', array(
		array($view(0, 508, 1), $phone, $box),
		array($view(100, 508, 1), $phone, $moved),
		array($view(0, 508, 1), $phone, $foot),
		array($view(0, 844, 1), $phone, $foot),
		array($view(100, 422, 2), $phone, $foot),
		array($view(0, 900, 1), $phone, $foot),
		array(null, $phone, $foot),
	));

	if ($stands === null) {
		return;
	}

	pg_assert_same(array(336, 391), $stands[0], 'the message box on the keyboard');
	pg_assert_same(array(236, 291), $stands[1], 'the page moved up under the keyboard');
	pg_assert_same(array(336, 336), $stands[2], 'a foot under the keyboard lifts nothing more');
	pg_assert_same(array(0, 55), $stands[3], 'no keyboard');
	pg_assert_same(array(0, 55), $stands[4], 'zoomed in, as without a keyboard');
	pg_assert_same(array(0, 55), $stands[5], 'a visual viewport taller than the page');
	pg_assert_same(array(0, 55), $stands[6], 'a browser without visualViewport');
}

// The people picker of a task stands on the keyboard as New task does.
function test_workspace_task_picker_stands_on_the_keyboard()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	$style = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(3, substr_count($script, 'keyboardFit(node)'), 'its function, the task page and New task');
	pg_assert_true(preg_match('/\.ws-tr-anchor > \.ws-tr-pick \{\s*position: fixed;[^}]*bottom: var\(--ws-tr-kb, 0px\);/', $style) === 1, 'the sheet\'s bottom follows it');
}

// Every notice takes the corner from toastHost(), whose watch puts it there.
function test_workspace_toast_host_watches_the_feet()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('new ResizeObserver(toastStand)', $source);
	pg_assert_contains("window.visualViewport.addEventListener('resize', toastStand)", $source);
	pg_assert_contains("window.visualViewport.addEventListener('scroll', toastStand)", $source);
	pg_assert_contains('if (!toastIdle) {', $source, 'with no notice left the watch rests');
	pg_assert_contains("'.ws-composer-wrap, .drawer-footer, .dialog-footer'", $source);
}
