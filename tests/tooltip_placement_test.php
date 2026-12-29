<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the side of a tooltip or popover (assets/js/pg_bs_tips.js): the
 * editor's Placement lists say Start and End, Bootstrap 5.3 knows left and
 * right and throws at any other word, so nothing opened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Points at an element of each placement and answers the side Bootstrap is
// given; Bootstrap's own turning of left and right on a right-to-left page
// is its business. Null without Node.
function _test_tip_sides($sides)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = 'var on={},seen={};'
		. 'var document={readyState:"complete",addEventListener:function(n,f){on[n]=f;}};'
		. 'function Tip(el){seen[el.key]=el.getAttribute("data-bs-placement");}Tip.getInstance=function(){return null;};'
		. 'var window={bootstrap:{Tooltip:Tip,Popover:Tip},location:{hash:""},addEventListener:function(){}};'
		. 'function el(kind,side){var a={"data-bs-toggle":kind};if(side!=="")a["data-bs-placement"]=side;'
		. 'var e={nodeType:1,key:kind+":"+side,getAttribute:function(n){return n in a?a[n]:null;},setAttribute:function(n,v){a[n]=v;},closest:function(){return e;}};return e;}'
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_bs_tips.js')
		. ';["tooltip","popover"].forEach(function(k){' . json_encode($sides) . '.forEach(function(s){on.mouseover({target:el(k,s)});});});'
		. 'console.log(JSON.stringify(seen));';
	$file = tempnam(sys_get_temp_dir(), 'pgtip');
	file_put_contents($file, $js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	return json_decode(implode('', $out), true);
}

// Start opens before the element and End after it.
function test_tip_placement_start_and_end_open()
{
	$seen = _test_tip_sides(array('start', 'end'));
	if ($seen === null) {
		return;
	}
	foreach (array('tooltip', 'popover') as $kind) {
		pg_assert_same('left', $seen[$kind . ':start'], $kind . ' at the start');
		pg_assert_same('right', $seen[$kind . ':end'], $kind . ' at the end');
	}
}

// Every other side, and none, goes to Bootstrap as the page has it.
function test_tip_placement_others_are_kept()
{
	$seen = _test_tip_sides(array('top', 'bottom', 'left', 'right', 'auto', ''));
	if ($seen === null) {
		return;
	}
	foreach (array('top', 'bottom', 'left', 'right', 'auto') as $side) {
		pg_assert_same($side, $seen['tooltip:' . $side], $side);
	}
	pg_assert_same(null, $seen['popover:'], 'none stays none');
}
