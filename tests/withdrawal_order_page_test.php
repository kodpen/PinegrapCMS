<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the customer's order page says of a withdrawal they stated
 * online (includes/fn/withdrawal_told.php): the statements as they are told,
 * the Order View widget's card and its editor twin, a saved layout, and the
 * classic page. The statements are read over SQLite in
 * tests/helpers/withdrawal_told_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_told.php');

function _wtold_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/withdrawal_told_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function _wtold_render($told)
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => pg_sw_part_order_withdrawals());
	$rows = pg_sw_list_order_withdrawal_rows($told);
	_eo_apply_visibility_bindings($tree, array('has_withdrawals' => !empty($rows['order.withdrawals'][0])));
	$scope = pg_sw_finish_open(array('sid' => 48, 'kind' => 'order_view'));

	try {
		$html = trim(_render_tree_node($tree, 0, 0));
		pg_sw_list_publish('order', $rows);
		$html = pg_sw_sweep_tokens(pg_sw_fill_longest($html, array('__ship_to_key' => '0')));
	} finally {
		pg_sw_finish_close();
	}

	return pg_sw_finish_widget_html($html, $scope);
}

function test_withdrawal_order_page_tells_each_statement()
{
	$result = _wtold_run();
	$told = $result['told'];

	pg_assert_same(array(), $result['none'], 'an order without a statement');
	pg_assert_same(2, $result['queries'], 'two queries, whatever the number of statements');
	pg_assert_same(array(3, 2, 1), array_column($told, 'id'), 'the newest first, none of another order');
	pg_assert_same(array(lang('Waits for an answer'), lang('Answered'), lang('Not accepted')), array_column($told, 'status_label'));
	pg_assert_same(array(lang('Only some items'), lang('Only some items'), lang('The whole order')), array_column($told, 'title'));
	pg_assert_same(lang(array('string' => 'Stated on {var:1}', 'vars' => array('24 October 2026'))), $told[0]['stated']);
	pg_assert_same(array('', lang(array('string' => 'Answered on {var:1}', 'vars' => array('23 October 2026'))), lang(array('string' => 'Answered on {var:1}', 'vars' => array('21 October 2026')))), array_column($told, 'answered'));
	pg_assert_same(array(array('name' => 'Mug <XL>', 'quantity' => 1), array('name' => '#99', 'quantity' => 1)), $told[0]['lines'], 'a line that is gone keeps its number');
	pg_assert_same(array('', '', "Made for you <b>\nSorry"), array_column($told, 'reason'), 'the note of a handled one is the shop\'s own');
}

function test_withdrawal_order_page_rows()
{
	$rows = pg_sw_list_order_withdrawal_rows(_wtold_run()['told']);

	foreach (array('order.withdrawals' => 0, 'order.withdrawal_lines' => 3) as $source => $key) {
		pg_assert_same(array_column(pg_sw_list_sources()[$source]['tokens'], 0), array_keys($rows[$source][$key][0]), $source . ' carries its tokens');
	}

	pg_assert_same(array(3, 2, 1), array_keys($rows['order.withdrawal_lines']), 'the lines under their statement');
	pg_assert_true(isset(pg_sw_raw_token_keys()['__withdrawal_reason_html']), 'raw, escaped once');
	pg_assert_same(array('order.withdrawals' => array(), 'order.withdrawal_lines' => array()), pg_sw_list_order_withdrawal_rows(array()));
}

function test_withdrawal_order_page_card()
{
	$html = _wtold_render(_wtold_run()['told']);

	pg_assert_same(3, substr_count($html, 'class="pg-ov-withdrawn '), 'a box a statement');
	pg_assert_same(3, substr_count($html, 'class="badge '), 'one badge each');
	pg_assert_same(5, substr_count($html, '<li'), 'each names its own products');
	pg_assert_contains('Mug &lt;XL&gt; × 2', $html);
	pg_assert_contains('Made for you &lt;b&gt;<br />', $html);
	pg_assert_same(1, substr_count($html, h(lang('Reason')) . ':'), 'a reason only where it was not accepted');
	pg_assert_same(false, strpos($html, 'called the depot'));
	pg_assert_same(false, strpos($html, '20.10.2026'), 'no sample is left');
	pg_assert_true((strpos($html, '^^') === false) && (strpos($html, '<!--pg-') === false), 'nothing left');
	pg_assert_same(false, strpos(_wtold_render(array()), 'pg-ov-withdrawals'), 'an order without a statement has no card');
}

// A layout saved before the card existed gets it once, also one that places
// the withdrawal link itself; one that lists the withdrawals keeps its own.
function test_withdrawal_order_page_saved_layout()
{
	$node = function ($props, $children = array(), $type = 'semantic') { return array('type' => $type, 'props' => $props, 'children' => $children); };
	$tree = function ($children) use ($node) { return json_encode($node(array(), $children, 'root')); };
	$link = $node(array('tag' => 'a', '_bindings' => array('href' => '__withdrawal_online_url')));
	$list = $node(array('source' => 'order.withdrawals'), array(), 'loop_area');

	foreach (array('plain' => $node(array('tag' => 'h6', 'text' => 'Order')), 'with the link' => $link) as $name => $child) {
		$saved = (string) pg_sw_default_parts_apply($tree(array($child)), 'order_view');
		pg_assert_same(1, substr_count($saved, 'order.withdrawals'), $name);
		pg_assert_same(1, substr_count((string) pg_sw_default_parts_apply($saved, 'order_view'), 'order.withdrawals'), $name . ', once');
	}

	pg_assert_same(1, substr_count((string) pg_sw_default_parts_apply($tree(array($list)), 'order_view'), 'order.withdrawals'), 'its own list');
}

function test_withdrawal_order_page_classic_block()
{
	pg_assert_same('', pg_withdrawals_told_classic_block(array()));
	$html = pg_withdrawals_told_classic_block(_wtold_run()['told']);

	pg_assert_same(3, substr_count($html, 'class="pg-ov-withdrawn"'));
	pg_assert_same(5, substr_count($html, '<li>'));
	pg_assert_contains(h(lang('Waits for an answer')), $html);
	pg_assert_contains('<li>Mug &lt;XL&gt; × 2</li>', $html);
	pg_assert_contains('Made for you &lt;b&gt;<br />', $html);
	pg_assert_same(false, strpos($html, 'called the depot'));
}

// Both pages read the statements for the order's owner signed in alone, and
// no receipt shows them.
function test_withdrawal_order_page_is_the_owners()
{
	$view = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("if (\$is_owner && empty(\$sw_ctx['email']) && (strpos(\$tree_json, 'has_withdrawals') !== false || strpos(\$tree_json, 'order.withdrawals') !== false)) {", $view);
	pg_assert_same(1, substr_count($view, 'pg_withdrawals_told('));

	$classic = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	pg_assert_true((bool) preg_match('~if \(pg_return_classic_visible\([^\n]*\)\) \{\s+require_once\(PG_FUNCTIONS_DIR \. \'/includes/fn/withdrawal_told\.php\'\);~', $classic), 'the classic page asks who is there');
	pg_assert_same(1, substr_count($classic, 'pg_withdrawals_told('));
}

function test_withdrawal_order_page_editor_starters()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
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
	$source = $cut("\n    var SD_WITHDRAWAL_BADGE_CLASSES = {", "\n    };\n");

	foreach (array('_sdPartEl', '_sdPartWhen', '_sdPartValue', '_sdPartOrderCard', '_sdPartOrderWithdrawals', '_sdListStarter') as $function) {
		$source .= $cut("\n    function " . $function . '(', "\n    }\n");
	}

	$file = tempnam(sys_get_temp_dir(), 'pgparts');
	file_put_contents($file, "function _sdT(s) { return s; }\nfunction _sdDateSample() { return '20.10.2026'; }\nfunction _sdUsesBootstrap() { return true; }\nfunction createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n"
		. $source . "console.log(JSON.stringify([_sdPartOrderWithdrawals(), _sdListStarter('order.withdrawals'), _sdListStarter('order.withdrawal_lines')]));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	list($card, $list, $lines) = json_decode(implode("\n", $out), true);

	$texts = function ($node) use (&$texts) {
		$props = $node['props'];
		unset($props['customName']);
		ksort($props);
		return array($node['type'], $props, array_map($texts, $node['children'] ?? array()));
	};
	pg_assert_same(array_map($texts, pg_sw_part_order_withdrawals()), array_map($texts, $card), 'the editor builds the server\'s card');
	pg_assert_same('order.withdrawals', $list['props']['source'] ?? '', 'the list from the palette');
	pg_assert_same('ul', $lines['props']['tag'] ?? '');
	pg_assert_same('order.withdrawal_lines', $lines['children'][0]['props']['source'] ?? '', 'its products');
}
