<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cancelled orders in every layout My Account can be drawn
 * with: the built-in one and the one a custom layout starts from list them,
 * and under a site's own layout file that never names them (the starter
 * content's too) get_my_account.php prints the same block; the layout
 * converter keeps them in a list of their own beside the complete ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_orders.php');

function _test_maco_layouts()
{
	return array('includes/templates/my_account_system.php', 'includes/templates/my_account.php');
}

// Each layout's order history alone, drawn in a fresh PHP with the given
// orders. Null when PHP cannot be started again.
function _test_maco_render($layout, $vars)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $layout));
	$start = strpos($source, '<?php if ($complete_orders or');
	$end = false;
	foreach (array('<?php if (($address_book) and ($recipients)', '<?php if ($address_book') as $next) {
		if ($end === false) $end = strpos($source, $next, (int) $start);
	}
	pg_assert_true(($start !== false) && ($end !== false), $layout . ': the order history is found');

	$file = @tempnam(sys_get_temp_dir(), 'pgmaco');
	if ($file === false) {
		return null;
	}

	$base = array('complete_orders' => array(), 'canceled_orders' => array(), 'incomplete_orders' => array());
	file_put_contents($file, "<?php\n"
		. "define('PG_INIT_LOADED', true); define('BASE_CURRENCY_SYMBOL', '$'); define('SOFTWARE_LANGUAGE', 'en');\n"
		. "define('DATE_FORMAT', 'day_month'); define('TIME_FORMAT', 'twenty_four_hours');\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. 'extract(' . var_export(array_merge($base, $vars), true) . ");\n?>" . substr($source, $start, $end - $start));

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, $layout . ': renders: ' . implode("\n", $lines));

	return implode("\n", $lines);
}

function _test_maco_order($number)
{
	return array('id' => $number, 'order_number' => (string) $number, 'order_date' => time() - 3600, 'total' => 5,
		'total_info' => '$5.00', 'view_url' => '/order-summary?id=' . $number, 'reorder_url' => '/reorder?id=' . $number);
}

function test_maco_every_layout_lists_the_cancelled_orders()
{
	foreach (_test_maco_layouts() as $layout) {
		// The buyer's only order was cancelled.
		$html = _test_maco_render($layout, array('canceled_orders' => array(_test_maco_order(1007))));
		if ($html === null) {
			pg_assert_true(true, 'PHP cannot be started again');
			return;
		}
		pg_assert_contains('Order History', $html, $layout);
		pg_assert_contains('Cancelled Orders', $html, $layout . ': its heading');
		pg_assert_contains('$5.00', $html, $layout . ': its total');
		pg_assert_contains('href="/order-summary?id=1007"', $html, $layout . ': its link');
		pg_assert_false(strpos($html, 'Reorder') !== false, $layout . ': no reorder button');
		pg_assert_false(strpos($html, 'Complete Orders') !== false, $layout . ': no empty heading for the complete ones');

		// None cancelled: no empty heading.
		$html = _test_maco_render($layout, array('complete_orders' => array(_test_maco_order(1008))));
		pg_assert_contains('Complete Orders', $html, $layout);
		pg_assert_false(strpos($html, 'Cancelled Orders') !== false, $layout . ': no empty heading');

		// No order at all: no history.
		pg_assert_false(strpos(_test_maco_render($layout, array()), 'Order History') !== false, $layout . ': no history');
	}
}

// Under a site's own layout file: the built-in block, only with a cancelled
// order, never in an e-mail, not when the file names the variable itself.
function test_maco_block_under_an_own_layout()
{
	$starter = (string) file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/english_default/layouts/971.php');
	$orders = array(_test_maco_order(1007));
	$block = pg_my_account_cancelled_block($orders);

	pg_assert_contains('href="/order-summary?id=1007"', $block);
	pg_assert_contains('overflow-x: auto', $block, 'a phone scrolls the table, not the page');
	pg_assert_same($block, pg_my_account_cancelled_under($orders, $starter, false), 'the starter layout gets the block');
	pg_assert_same('', pg_my_account_cancelled_under(array(), $starter, false), 'no cancelled order: the page as it was');
	pg_assert_same('', pg_my_account_cancelled_block(array()));
	pg_assert_same('', pg_my_account_cancelled_under($orders, $starter, true), 'an e-mail');
	pg_assert_same('', pg_my_account_cancelled_under($orders, '', false), 'a shipped layout lists them itself');
	foreach (array('<?php foreach ($canceled_orders as $o): ?><?php endforeach ?>', '<?php // no $canceled_orders here ?>') as $own) {
		pg_assert_same('', pg_my_account_cancelled_under($orders, $own, false), 'the file decides: ' . $own);
	}

	$row = _test_maco_order(1009);
	$row['view_url'] = '';
	$row['order_number'] = '<b>9';
	$html = pg_my_account_cancelled_block(array($row));
	pg_assert_false(strpos($html, '<a ') !== false, 'no order page: no link');
	pg_assert_contains('&lt;b&gt;9', $html, 'escaped');
}

// The page adds nothing, not even a question to the database, for a buyer
// without a cancelled order.
function test_maco_page_adds_the_block()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_my_account.php'));
	$from = strpos($source, "    if (\$canceled_orders) {\n        require_once(PG_FUNCTIONS_DIR . '/includes/fn/my_account_orders.php');");
	pg_assert_true($from !== false, 'only with a cancelled order');
	pg_assert_true($from > strpos($source, '$output = render_layout('), 'after the layout');
	pg_assert_contains("pg_my_account_cancelled_under(\$canceled_orders, pg_my_account_own_layout_source(\$page_id), !empty(\$render_context['email']))", $source);
	pg_assert_same(1, substr_count($source, 'pg_my_account_cancelled_'));
	pg_assert_contains('pg_my_account_cancelled_block($canceled_orders)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/my_account_system.php'), 'the built-in layout prints the same block');
}

function _test_maco_nodes($nodes)
{
	$out = array();
	foreach ((array) $nodes as $n) {
		$out[] = $n;
		if (!empty($n['children'])) $out = array_merge($out, _test_maco_nodes($n['children']));
	}
	return $out;
}

// Two lists of the member's orders, each showing its kind, each heading
// under its own flag; no table row wrapped in a box.
function test_maco_converter_keeps_two_lists()
{
	foreach (array_slice(_test_maco_layouts(), 1) as $layout) {
		$r = pg_layout_convert('my account', pg_layout_strip_template_header((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $layout)), array());
		pg_assert_true($r['ok'], $layout);
		foreach ($r['dropped'] as $d) {
			pg_assert_false(strpos($d['piece'], '$canceled_orders') !== false, $layout . ': the cancelled orders are not left out');
		}
		$ops = array();
		$flags = array();
		foreach (_test_maco_nodes($r['tree']['children']) as $n) {
			$flag = (string) ($n['props']['_bindings']['eo_visible_if'] ?? '');
			if (in_array($flag, array('has_orders', 'has_complete_orders', 'has_cancelled_orders'), true)) {
				$flags[$flag][] = $n['props']['tag'] ?? '';
			}
			if ((($n['type'] ?? '') === 'loop_area') && (($n['props']['source'] ?? '') === 'account.orders')) {
				foreach ($n['children'] as $row) {
					pg_assert_same('__order_is_cancelled', $row['props']['_bindings']['show_if'] ?? '', $layout . ': the row says its kind');
					$ops[] = $row['props']['_bindParams']['show_if']['op'] ?? '';
				}
			}
		}
		pg_assert_same(array('empty', 'not_empty'), $ops, $layout . ': the complete ones, then the cancelled ones');
		pg_assert_same(1, count($flags['has_orders'] ?? array()), $layout . ': the history heading alone under has_orders');
		foreach (array('has_complete_orders', 'has_cancelled_orders') as $flag) {
			pg_assert_same(2, count($flags[$flag] ?? array()), $layout . ': the heading and the table under ' . $flag);
		}
		foreach (_test_maco_nodes($r['tree']['children']) as $n) {
			if (($n['props']['tag'] ?? '') !== 'table') continue;
			foreach ($n['children'] as $kid) {
				pg_assert_true(($kid['type'] === 'loop_area') || in_array($kid['props']['tag'] ?? '', array('tr', 'thead', 'tbody'), true),
					$layout . ': no box between a table and its row');
			}
		}
	}
}

// A layout from before the block: one list with every order, as it was.
function test_maco_converter_older_layout_keeps_every_order()
{
	$code = '<?php if ($complete_orders or $incomplete_orders): ?><h4>Orders</h4><?php if ($complete_orders): ?><ul>'
		. '<?php foreach ($complete_orders as $order): ?><li><?=h($order[\'order_number\'])?></li><?php endforeach ?></ul><?php endif ?><?php endif ?>';
	$json = (string) json_encode(pg_layout_convert('my account', $code, array())['tree']);
	pg_assert_contains('account.orders', $json);
	pg_assert_contains('has_orders', $json);
	pg_assert_false(strpos($json, '__order_is_cancelled') !== false, 'no order is left out');
	pg_assert_false(strpos($json, 'has_complete_orders') !== false, 'the heading shows with any order');
}

// The widget sets the flags and the editor names them.
function test_maco_flags_known()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	foreach (array('has_complete_orders', 'has_cancelled_orders') as $flag) {
		pg_assert_true(strpos($php, "\$out['flags']['" . $flag . "']") !== false, $flag . ': set by the widget');
		pg_assert_true(strpos($js, "['" . $flag . "', _sdT(") !== false, $flag . ': named in the editor');
	}
}
