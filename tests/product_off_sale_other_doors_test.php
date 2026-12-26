<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a product goes on being sold after a product group, the
 * price shield, a supplier feed, a scheduled change, an Undo or a delete took
 * it off sale (includes/fn/product_off_sale.php and its callers).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_screen.php');

function off_sale_doors_test_facts($which, $products, $bundles = array(9 => 'Tea set'), $subscriptions = array(4 => 3))
{
	$rows = function ($names) {
		$out = array();

		foreach ($names as $id => $name) {
			$out[] = array('id' => $id, 'name' => 'SKU-' . $id, 'short_description' => $name);
		}

		return $out;
	};

	return array('products' => $products, 'bundles' => $rows($bundles), 'subscriptions' => $subscriptions, 'which' => $rows($which));
}

// The body of a function in a file under pinegrap/, its spaces folded.
function off_sale_doors_test_body($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return preg_replace('/\s+/', ' ', ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start));
}

function off_sale_doors_test_in_order($source, $parts, $why)
{
	$at = -1;

	foreach ($parts as $part) {
		$found = strpos($source, $part, $at + 1);
		pg_assert_true($found !== false, $why . ': ' . $part);
		$at = (int) $found;
	}
}

/* ------------------------------------------------- one answer for many */

function test_off_sale_of_many_counts_and_names_those_that_go_on()
{
	pg_assert_same('2 products go on being sold: Tea, Cup. Still sold in the bundle Tea set. 3 subscriptions go on renewing them.',
		pg_product_off_sale_sentence(off_sale_doors_test_facts(array(4 => 'Tea', 5 => 'Cup'), 2), false));
	pg_assert_same('1 product goes on being sold: SKU-4. 3 subscriptions go on renewing it.',
		pg_product_off_sale_sentence(off_sale_doors_test_facts(array(4 => ''), 1, array()), false));
	pg_assert_same('12 products go on being sold: Tea, Cup, Pot and 9 more. Still sold in the bundle Tea set.',
		pg_product_off_sale_sentence(off_sale_doors_test_facts(array(4 => 'Tea', 5 => 'Cup', 6 => 'Pot'), 12, array(9 => 'Tea set'), array()), false));
	pg_assert_same('', pg_product_off_sale_sentence(off_sale_doors_test_facts(array(4 => 'Tea'), 1, array(), array()), false));
}

function test_off_sale_of_many_links_each_name_and_writes_it_as_text()
{
	$facts = off_sale_doors_test_facts(array(4 => '<i>Tea</i>', 5 => 'Cup'), 2);
	$html = pg_product_off_sale_sentence($facts);

	pg_assert_contains('edit_product.php?id=4">&lt;i&gt;Tea&lt;/i&gt;</a>, <a href="', $html);
	pg_assert_contains('edit_product.php?id=5">Cup</a>.', $html);
	pg_assert_same('2 products go on being sold: <#product:4>, <#product:5>. Still sold in the bundle <#product:9>. 3 subscriptions go on renewing them.', ws_off_sale_said($facts));
}

function test_off_sale_facts_kept_say_the_same()
{
	pg_assert_same(array(), pg_product_off_sale_facts_kept(off_sale_doors_test_facts(array(), 1, array(), array(4 => 0))));

	$few = off_sale_doors_test_facts(array(4 => 'Tea', 5 => 'Cup'), 2);
	pg_assert_same(pg_product_off_sale_sentence($few), pg_product_off_sale_sentence(json_decode(json_encode(pg_product_off_sale_facts_kept($few)), true)));

	$many = off_sale_doors_test_facts(array(4 => 'Tea'), 900, array_fill(1, 400, 'Set'), array_fill(1, 700, 2));
	$kept = json_encode(pg_product_off_sale_facts_kept($many));
	pg_assert_same(pg_product_off_sale_sentence($many), pg_product_off_sale_sentence(json_decode($kept, true)));
	pg_assert_true(strlen($kept) < 4000, 'small enough for a report');
}

/* ------------------------------------------------------- product groups */

function test_off_sale_group_reads_what_its_switch_will_take_off()
{
	$sql = preg_replace('/\s+/', ' ', pg_product_groups_going_off_sql(array(3, '7x')));

	pg_assert_contains('inside.product_group IN (3,7)', $sql);
	pg_assert_contains("products.enabled = '1'", $sql);
	pg_assert_contains("(product_groups.enabled = '1') AND (outside.product_group NOT IN (3,7))", $sql, 'a product another group on sale lists stays');
}

function test_off_sale_group_doors_read_before_and_tell_after()
{
	foreach (array('/edit_product_group.php', '/variant_set_action.php') as $file) {
		off_sale_doors_test_in_order((string) pg_test_read_source(PG_FUNCTIONS_DIR . $file),
			array('pg_product_groups_going_off(', 'update_product_group_status(array(', 'pg_products_switched_off_facts_named($going_off)', 'add_warning($off_sale_warning)'), $file);
	}

	off_sale_doors_test_in_order(off_sale_doors_test_body('/includes/panel/commerce.php', 'pg_panel_update_product_group_status'),
		array('pg_product_groups_going_off(', 'update_product_group_status(array(', "'message_html' =>"), 'the status action');
	off_sale_doors_test_in_order(off_sale_doors_test_body('/includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_enable'),
		array('pg_product_groups_going_off($top_groups)', 'update_product_group_status(array(', 'pg_products_switched_off_facts_named($on_sale_before)'), 'the Catalog Manager');
	off_sale_doors_test_in_order(off_sale_doors_test_body('/includes/api/resources/product_groups.php', 'api_product_groups_update'),
		array('pg_product_groups_going_off(array($id))', 'api_answer_warnings(', 'api_dry_run_stop('), 'the API, in a rehearsal too');
	off_sale_doors_test_in_order(off_sale_doors_test_body('/includes/workspace/changes.php', 'ws_change_write_product_group'),
		array('pg_product_groups_going_off(array($id))', 'update_product_group_status(array(', "'going_off' => \$going_off"), 'the Workspace');
}

/* ---------------------------------------------------------- the Workspace */

function test_off_sale_workspace_knows_a_group_and_a_delete()
{
	pg_assert_true(ws_off_sale_switches('product_group', 'update', array('enabled' => false)));
	pg_assert_true(ws_off_sale_switches('product', 'delete', array()));
	pg_assert_same(false, ws_off_sale_switches('product_group', 'delete', array()), 'its products stay on sale');
	pg_assert_same(false, ws_off_sale_switches('page', 'delete', array()));

	$delete = array('type' => 'product', 'action' => 'delete');
	pg_assert_same(array(4, 5), ws_off_sale_bulk_ids($delete, array(4, 5)));
	pg_assert_same(array(), ws_off_sale_bulk_ids(array('type' => 'product_group') + $delete, array(4)));
	pg_assert_same(array(3), ws_off_sale_bulk_ids(array('type' => 'product_group', 'action' => 'update', 'field' => 'enabled', 'operation' => 'set', 'value' => false), array(3)));
}

function test_off_sale_workspace_doors_hand_on_the_writers_answer()
{
	foreach (array(
		'/includes/workspace/changes.php' => 'ws_change_apply',
		'/includes/workspace/quick_edit.php' => 'ws_quick_edit_save',
		'/includes/workspace/scheduled.php' => 'ws_scheduled_change',
		'/includes/workspace/agent_tiers.php' => 'ws_agent_change_undo') as $file => $name) {
		off_sale_doors_test_in_order(off_sale_doors_test_body($file, $name), array('$done = ws_change_write(', 'ws_off_sale_facts_after(', '$values, $done)'), $name);
	}
}

function test_off_sale_scheduled_change_says_it_in_its_line_and_the_log()
{
	$body = off_sale_doors_test_body('/includes/workspace/scheduled.php', 'ws_scheduled_change');

	off_sale_doors_test_in_order($body, array('$log .=', '$text .=', "\$said['body'] . ((\$goes_on", 'log_activity('), 'the run, the decision and the log');
}

/* ------------------------------------------------------- the price shield */

function off_sale_doors_test_alert($ids, $goes_on)
{
	$flagged = array();

	foreach ($ids as $id) {
		$flagged[$id] = array('name' => 'Hand painted porcelain cup ' . $id, 'price' => 1000, 'usual' => 9000, 'units' => 40, 'reason' => 'half');
	}

	return pg_sales_watch_price_detail($flagged, array('told' => $ids, 'close' => $ids, 'campaign' => false), $goes_on);
}

function test_off_sale_price_shield_alert_keeps_the_sentence_whole()
{
	$goes_on = 'Still sold in the bundle Tea set. 3 subscriptions go on renewing them.';
	$text = off_sale_doors_test_alert(array(1, 2, 3), array($goes_on));

	pg_assert_true(mb_strlen($text, 'UTF-8') <= PG_OPS_ALERT_DETAIL_MAX, 'the alert is not cut');
	pg_assert_same($goes_on, mb_substr($text, -mb_strlen($goes_on, 'UTF-8'), null, 'UTF-8'));
	pg_assert_contains('cup 1', $text, 'a product is named');
	pg_assert_contains('Taken off sale: 3.', $text);

	$plain = off_sale_doors_test_alert(array(1, 2, 3), array());
	pg_assert_contains('cup 3', $plain, 'nothing to add: told as before');
	pg_assert_contains('Enabling a product again puts it back.', $plain);
	pg_assert_same($plain, off_sale_doors_test_alert(array(1, 2, 3), array('', '')));

	// Bundles with long names are counted before the product's name goes.
	$text = off_sale_doors_test_alert(array(1), array('Still sold in the bundle ' . str_repeat('x', 150) . '.', 'Still sold in 1 bundle.'));
	pg_assert_contains('cup 1', $text);
	pg_assert_contains('Still sold in 1 bundle.', $text);

	pg_assert_contains('6 hours. Taken off sale: 1. xxx', off_sale_doors_test_alert(array(1), array(str_repeat('x', 150) . '.')), 'no product named, no empty list');
}

function test_off_sale_price_shield_asks_of_what_it_closed()
{
	off_sale_doors_test_in_order(off_sale_doors_test_body('/includes/fn/sales_watch.php', 'pg_sales_watch_price_check'),
		array('api_products_set_enabled($id, false', "\$plan['close'] = array_keys(\$closed)", "pg_product_off_sale_facts(\$plan['close'])", 'pg_ops_alert('), 'the shield');
}

/* --------------------------------------------------------- supplier feeds */

function test_off_sale_supplier_feed_report()
{
	$facts = pg_product_off_sale_facts_kept(off_sale_doors_test_facts(array(4 => 'Tea', 5 => 'Cup'), 2));
	$detail = pg_supplier_feed_detail_add('', array(array('line' => 'A', 'reason' => 'No buy price')), 500, null, $facts);

	pg_assert_same('2 products go on being sold: Tea, Cup. Still sold in the bundle Tea set. 3 subscriptions go on renewing them.', pg_supplier_feed_detail_still_sold($detail, false));

	// A line added later does not lose it, nor does it lose the lines.
	$later = json_decode(pg_supplier_feed_detail_add($detail, array(array('line' => 'B', 'reason' => 'x')), 500), true);
	pg_assert_same(2, count($later['failed']));
	pg_assert_same(2, $later['still_sold']['products']);

	pg_assert_same('{"reason":"","failed":[]}', pg_supplier_feed_detail_add('', array(), 500), 'nothing to say, nothing kept');
	pg_assert_same('', pg_supplier_feed_detail_still_sold('an old reason'));
	pg_assert_same('', pg_supplier_feed_detail_still_sold(null));

	$run = array('kind' => 0, 'status' => 1, 'started_at' => 1700000000, 'records' => 5, 'changed' => 0, 'closed' => 2, 'reopened' => 0, 'held' => 0, 'failed' => 0, 'detail' => $detail);
	pg_assert_contains('edit_product.php?id=9">Tea set</a>.', pg_supplier_feed_runs_drawer_html(array($run)));
}

function test_off_sale_supplier_feed_keeps_what_it_switched_off()
{
	$file = '/includes/fn/supplier_feed_sync.php';

	pg_assert_contains("&& !\$plan['enable']) { \$state['taken_off'][] = \$product_id;", off_sale_doors_test_body($file, 'pg_supplier_feed_item_write'));
	pg_assert_contains('pg_supplier_feed_still_sold_keep($state)', off_sale_doors_test_body($file, 'pg_supplier_feed_apply_chunk'));
	pg_assert_contains('pg_supplier_feed_still_sold_keep($state)', off_sale_doors_test_body($file, 'pg_supplier_feed_close_chunk'));
	pg_assert_contains('($status > 0) ? pg_supplier_feed_still_sold($state)', off_sale_doors_test_body($file, 'pg_supplier_feed_run_write'), 'a run a brake stopped tells it too');
}

/* -------------------------------------------------------- the Recycle Bin */

function test_off_sale_every_delete_names_the_subscriptions()
{
	pg_assert_contains('pg_product_off_sale_facts(array($product_id))', pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product.php'));

	foreach (array('/edit_products.php', '/variant_set_action.php') as $file) {
		pg_assert_contains('pg_product_off_sale_facts_named($deleted_ids)', pg_test_read_source(PG_FUNCTIONS_DIR . $file), $file);
	}

	pg_assert_contains('pg_product_off_sale_facts_named($binned_products)', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php'));
	pg_assert_contains('catalog && response.message_html', pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php'));
	off_sale_doors_test_in_order(off_sale_doors_test_body('/includes/api/resources/products.php', 'api_products_delete'),
		array('pg_bundle_is_component($id)', 'api_answer_warnings(', 'api_dry_run_stop(', 'api_dry_run_stop('), 'the API');
}

// A part of a bundle is refused by every door that deletes a product.
function test_off_sale_every_delete_refuses_a_part_of_a_bundle()
{
	foreach (array('/edit_product.php', '/edit_products.php', '/product_builder.php', '/includes/explorer/handle_catalog.php', '/includes/api/resources/products.php', '/includes/workspace/changes.php', '/includes/fn/ecommerce.php') as $file) {
		pg_assert_contains('pg_bundle_is_component(', pg_test_read_source(PG_FUNCTIONS_DIR . $file), $file);
	}
}
