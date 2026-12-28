<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order view's proofs card (includes/fn/widgets_parts.php,
 * includes/fn/widgets_lists_order.php): the rows of order.proofs, how the
 * card draws each state, that a saved layout is not given it, and that the
 * editor builds the same card.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');

// pg_order_proof_buyer_rows() of an order: a version that waits, the one it
// replaced, one whose file is gone, and a line with none yet.
function _pprf_proofs()
{
	$base = array('line_id' => 5, 'proof_id' => 9, 'product' => 'Mug <XL>', 'version' => 2, 'newest' => true, 'state' => 'sent', 'label' => 'Waiting for proof approval',
		'sent' => '20 October 2026', 'file_name' => 'front & back.pdf', 'file_url' => '/front%20%26%20back.pdf', 'note' => "Bigger <now>\nLook", 'answer' => '', 'answer_note' => '', 'page_url' => '/pinegrap/proof.php?line=5');

	return array(
		$base,
		array('proof_id' => 8, 'version' => 1, 'newest' => false, 'state' => 'replaced', 'label' => 'Replaced by a newer version', 'file_name' => 'old.png', 'file_url' => '/old.png', 'note' => '',
			'answer' => 'Ada <b> asked for changes on 19 October 2026', 'answer_note' => "Too small\n<i>", 'page_url' => '') + $base,
		array('line_id' => 6, 'proof_id' => 7, 'version' => 1, 'state' => 'approved', 'label' => 'Proof approved', 'file_name' => '', 'file_url' => '', 'note' => '', 'page_url' => '') + $base,
		array('line_id' => 7, 'proof_id' => 0, 'version' => 0, 'state' => 'to_send', 'label' => 'A proof is to be sent', 'sent' => '', 'file_name' => '', 'file_url' => '', 'note' => '', 'page_url' => '') + $base,
	);
}

function _pprf_render($proofs)
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_sw_part_order_proofs());
	$rows = pg_sw_list_order_proof_rows($proofs);
	_eo_apply_visibility_bindings($tree, array('has_proofs' => !empty($rows['order.proofs'][0])));
	$scope = pg_sw_finish_open(array('sid' => 47, 'kind' => 'order_view'));

	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_sw_list_publish('order', $rows);
		$html = pg_sw_sweep_tokens(pg_sw_fill_longest($html, array('__ship_to_key' => '0')));
	} finally {
		pg_sw_finish_close();
	}

	return pg_sw_finish_widget_html($html, $scope);
}

function test_widget_parts_proofs_rows()
{
	$rows = pg_sw_list_order_proof_rows(_pprf_proofs());
	pg_assert_same(array(0), array_keys($rows['order.proofs']), 'the whole order\'s');
	$rows = $rows['order.proofs'][0];
	pg_assert_same(array_column(pg_sw_list_sources()['order.proofs']['tokens'], 0), array_keys($rows[0]), 'every row carries the source\'s tokens');
	pg_assert_same(array('2', '1', '1', ''), array_column($rows, '__proof_version'));
	pg_assert_same(array('1', '', '1', '1'), array_column($rows, '__proof_newest'));
	pg_assert_same('Mug <XL>', $rows[0]['__proof_product'], 'raw: the pass escapes it');
	pg_assert_same("Bigger &lt;now&gt;<br />\nLook", $rows[0]['__proof_note_html'], 'escaped, line breaks kept');
	pg_assert_same(array('', '', pg_order_proof_file_gone_text(), ''), array_column($rows, '__proof_file_gone'));
	pg_assert_same(array(lang('Look at the proof and answer'), '', '', ''), array_column($rows, '__proof_page_label'));

	foreach (array('__proof_note_html', '__proof_answer_note_html') as $key) {
		pg_assert_true(isset(pg_sw_raw_token_keys()[$key]), 'raw: ' . $key);
	}
}

function test_widget_parts_proofs_card()
{
	$html = _pprf_render(_pprf_proofs());

	pg_assert_same(4, substr_count($html, 'class="pg-ov-proof '), 'a box a version, and one for the line that waits for its first');
	pg_assert_same(4, substr_count($html, 'class="badge '), 'one badge each');
	pg_assert_contains('Mug &lt;XL&gt;', $html);
	pg_assert_contains('href="/front%20%26%20back.pdf"', $html);
	pg_assert_contains('>front &amp; back.pdf</a>', $html);
	pg_assert_contains('Bigger &lt;now&gt;<br />', $html);
	pg_assert_contains('Ada &lt;b&gt; asked for changes', $html);
	pg_assert_contains('Too small<br />', $html);
	pg_assert_same(1, substr_count($html, 'href="/pinegrap/proof.php?line=5"'), 'one button, to the version that waits');
	pg_assert_same(2, substr_count($html, 'target="_blank"'), 'a link only where there is a file');
	pg_assert_same(1, substr_count($html, h(pg_order_proof_file_gone_text())));
	pg_assert_same(3, preg_match_all('~' . str_replace('2', '\d', lang(array('string' => 'Version {var:1}', 'vars' => array(2)))) . ' · 20 October 2026~', $html), 'no version line for the one not sent');
	pg_assert_true((strpos($html, '^^') === false) && (strpos($html, '<!--pg-') === false) && (strpos($html, '{{') === false), 'nothing left');

	pg_assert_same(false, strpos(_pprf_render(array()), 'pg-ov-proofs'), 'an order without proofs has no card');
}

// The order view reads them for its owner alone, and only for a design that
// shows them; a saved design is not given the card, a converted one is.
function test_widget_parts_proofs_where_it_comes_from()
{
	$view = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("if (\$is_owner && empty(\$sw_ctx['email']) && (strpos(\$tree_json, 'has_proofs') !== false || strpos(\$tree_json, 'order.proofs') !== false)) {", $view);
	pg_assert_contains('pg_order_proof_buyer_rows($order_id, !$shop_off)', $view);

	$saved = json_encode(array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'h6', 'text' => 'Order'), 'children' => array()))));
	pg_assert_same(false, strpos(pg_sw_default_parts_apply($saved, 'order_view'), 'order.proofs'), 'a saved design does not change');
}

// The editor's card (style_designer.src.js) is the server's.
function test_widget_parts_proofs_editor_twin()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("if (source === 'order.proofs') return _sdPartOrderProofs()[0];", $js, 'from the palette');
	pg_assert_same(3, substr_count($js, '_sdPartOrderProofs()'), 'its own function, the palette and a new order view');

	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$cut = function ($from, $to) use ($js) {
		$at = strpos($js, $from);
		pg_assert_true($at !== false, 'found: ' . trim($from));

		return substr($js, $at, strpos($js, $to, $at) + strlen($to) - $at);
	};
	$source = $cut("\n    var SD_PROOF_BADGE_CLASSES = {", "\n    };\n");

	foreach (array('_sdPartEl', '_sdPartWhen', '_sdPartValue', '_sdPartOrderProofs') as $function) {
		$source .= $cut("\n    function " . $function . '(', "\n    }\n");
	}

	$file = tempnam(sys_get_temp_dir(), 'pgparts');
	file_put_contents($file, "function _sdT(s) { return s; }\nfunction createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n"
		. $source . "console.log(JSON.stringify(_sdPartOrderProofs()));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	pg_assert_same(array_map('_pprf_norm', pg_sw_part_order_proofs()), array_map('_pprf_norm', (array) json_decode(implode("\n", $out), true)));
}

// A node without the editor's names and the sample text under a binding.
function _pprf_norm($node)
{
	unset($node['props']['customName']);

	if (isset($node['props']['_bindings']['text'])) {
		unset($node['props']['text']);
	}

	foreach (array('_bindings', '_bindParams') as $key) {
		if (isset($node['props'][$key])) {
			ksort($node['props'][$key]);
		}
	}

	ksort($node['props']);
	$node['children'] = array_map('_pprf_norm', $node['children']);

	return $node;
}
