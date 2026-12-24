<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Shipment Tracking" block of the order view's default layout
 * (assets/js/style_designer.src.js): every parcel's number is shown as soon
 * as one is recorded, the carrier's button only with a known carrier.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The block as the editor builds it, in a root of its own; null without Node.
function _order_view_tracking_tree()
{
	if (!function_exists('exec')) return null;
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return null;

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($js, "createNode('semantic', { tag: 'div', customName: _sdT('Shipment Tracking')");
	pg_assert_true($start !== false, 'the block is in the default layout');
	$depth = 0;
	for ($i = $start + strlen('createNode'); $i < strlen($js); $i++) {
		if ($js[$i] === '(') $depth++;
		if ($js[$i] === ')' && --$depth === 0) break;
	}
	$file = @tempnam(sys_get_temp_dir(), 'pgtrk');
	if ($file === false) return null;
	file_put_contents($file, "function _sdT(s) { return s; }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n"
		. "console.log(JSON.stringify(createNode('container', {}, [" . substr($js, $start, $i + 1 - $start) . "])));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	return json_decode(implode("\n", $out), true);
}

// What is left of the block with these flags: the bound tokens, in order.
function _order_view_tracking_tokens($tree, $flags)
{
	_eo_apply_visibility_bindings($tree, $flags);
	preg_match_all('/"(?:text|href)":"(__tracking_[a-z_]+)"/', json_encode($tree), $m);
	return $m[1];
}

function test_order_view_tracking_number_without_a_carrier()
{
	$tree = _order_view_tracking_tree();
	if ($tree === null) return;

	pg_assert_same(array('__tracking_codes'), _order_view_tracking_tokens($tree, array('has_tracking_code' => true, 'has_tracking_link' => false)), 'an unknown carrier: the numbers, no button');
	pg_assert_same(array('__tracking_codes', '__tracking_link', '__tracking_company_name'), _order_view_tracking_tokens($tree, array('has_tracking_code' => true, 'has_tracking_link' => true)), 'a known carrier: the numbers and its button');
	pg_assert_same(array(), _order_view_tracking_tokens($tree, array('has_tracking_code' => false, 'has_tracking_link' => false)), 'no parcel: no block');
}
