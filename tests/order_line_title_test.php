<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of an order line (includes/fn/order_line_title.php):
 * the product's name as the buyer saw it, kept when the order is placed. Also
 * who writes a line and where its name is kept, and a guard that no new
 * place prints a line with the product's name of today.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

function order_line_title_test_run()
{
	static $out = null;

	if ($out === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_line_title_run.php') . ' 2>&1', $lines);
		$text = implode("\n", $lines);
		$at = strpos($text, '@@RESULT@@');

		if ($at === false) {
			throw new Exception('The helper failed: ' . $text);
		}

		$out = json_decode(substr($text, $at + 10), true);
	}

	return $out;
}

function order_line_title_test_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

function order_line_title_test_function($path, $name)
{
	pg_assert_true(preg_match('/^function ' . $name . '\(.*?^\}/ms', order_line_title_test_source($path), $found) === 1, $name);

	return $found[0] ?? '';
}

// The product's PHP files, path => source, without the migrations.
function order_line_title_test_files()
{
	$out = array();
	$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return !$file->isDir() || !in_array($file->getFilename(), array('migrations', 'assets', 'data', 'local', 'vendor', 'install', 'layouts'), true);
		}));

	foreach ($walk as $file) {
		if ($file->getExtension() === 'php') {
			$source = str_replace("\r\n", "\n", (string) file_get_contents($file->getPathname()));

			if (strpos($source, 'order_items') !== false) {
				$out[str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1))] = $source;
			}
		}
	}

	ksort($out);

	return $out;
}

function test_order_line_title_rule()
{
	$out = order_line_title_test_run();

	pg_assert_same(array('Red wine 2024', 'Red wine 2025', 'W2', 'W9', 'White wine'), $out['names'],
		'the title kept, else the name of today, else the code');
	pg_assert_same(array('Red wine 2025', 'Red wine 2025', 'W2', 'W9', 'W9'), $out['before_the_upgrade'], 'without the column as before it');
}

function test_order_line_title_a_renamed_product_changes_no_placed_order()
{
	$out = order_line_title_test_run();

	pg_assert_same(array('Red wine 2025', 'W2'), $out['placed'], 'the name when it was placed; a product without one shows its code');
	pg_assert_same(array('Rotwein 2025'), $out['german'], 'in the language of the order');
	pg_assert_same(array('Wine, red, 0.75 l'), $out['named'], 'a title already there stays');
	pg_assert_same(array('Red wine 2026'), $out['cart'], 'a cart follows the catalogue');
	pg_assert_same(array(str_repeat('ş', 255)), $out['long'], 'cut at a character');
}

function test_order_line_title_cut()
{
	pg_assert_same('Red wine', pg_order_line_title_cut("  Red wine\n"));
	pg_assert_same('Cable <5 m', pg_order_line_title_cut('Cable <5 m'));
	pg_assert_same(str_repeat('€', 255), pg_order_line_title_cut(str_repeat('€', 256)));
	pg_assert_same('', pg_order_line_title_cut("\xC3\x28"), 'not UTF-8');
	pg_assert_same('', pg_order_line_title_cut(null));
	pg_assert_same('', pg_order_line_title_cut(array('x')));
}

// Every statement that writes a new line, and how its name is kept. The
// cart's writers leave the title empty; the order's completion fills it.
function test_order_line_title_every_writer_is_known()
{
	$found = array();

	foreach (order_line_title_test_files() as $path => $source) {
		if ($count = preg_match_all('/INSERT\s+(?:IGNORE\s+)?INTO\s+`?order_items\b/i', $source)) {
			$found[$path] = $count;
		}
	}

	pg_assert_same(array(
		'includes/api/outbound/orders.php' => 1,
		'includes/fn/ecommerce.php' => 4,
		'includes/fn/form_payments.php' => 1,
		'includes/fn/local_order.php' => 1,
		'includes/fn/subscription_renewal.php' => 1,
	), $found, 'a new writer keeps the name (pg_order_line_titles_keep()) or goes through a completion that does');
}

// The site's checkout, a payment service's message, a form's fee, a booking's
// deposit and a subscription's renewal end here: pg_order_complete().
function test_order_line_title_kept_by_the_completion()
{
	$code = order_line_title_test_function('includes/fn/order_completion.php', 'pg_order_complete');
	$keep = strpos($code, 'pg_order_line_titles_keep($order_id)');

	pg_assert_true($keep !== false);
	pg_assert_contains('pg_tr_in_language(pg_order_complete_customer_language($context), function () use ($order_id) {', $code, 'in the language of the order');
	pg_assert_true($keep > strpos($code, 'mysqli_affected_rows(db::$con) < 1'), 'only by the request that placed the order');
	pg_assert_true($keep > strpos($code, 'pg_order_drop_saved_lines($order_id)'));
	pg_assert_true($keep < strpos($code, 'pg_legal_documents_store('), 'before the documents name the lines');
	pg_assert_true($keep < strpos($code, "pg_announce('order.created'"), 'before the order is announced');

	foreach (array('submit_order.php', 'includes/fn/subscription_renewal.php', 'includes/fn/typed_submission_fee.php') as $path) {
		pg_assert_contains('pg_order_complete(', order_line_title_test_source($path), $path);
	}

	pg_assert_contains("'legal_acceptance' => array('language' => \$language),", order_line_title_test_source('includes/fn/subscription_renewal.php'), 'a renewal names its language');
}

// Add Local Order, the counter, POST /orders and the MCP tool.
function test_order_line_title_kept_by_a_local_order()
{
	$code = order_line_title_test_function('includes/fn/local_order.php', 'pg_local_order_complete');

	pg_assert_true(strpos($code, 'pg_order_line_titles_keep($order_id);') > strpos($code, 'local_sale_next_order_number()'), 'once the order has its number');
	pg_assert_contains(', product_title = \'"', order_line_title_test_function('includes/fn/local_order.php', 'pg_local_order_open'));
}

function test_order_line_title_kept_by_a_marketplace_order()
{
	$code = order_line_title_test_function('includes/api/outbound/orders.php', 'mp_order_write');

	pg_assert_contains("pg_order_line_title_cut(isset(\$line['name'])", $code, 'the name of the listing');
	pg_assert_true(strpos($code, 'pg_order_line_titles_keep($order_id);') > strpos($code, 'INSERT INTO order_items'), 'else the product\'s own');
}

function test_order_line_title_api_takes_and_answers_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');

	$read = pg_local_order_items_input(array(
		array('product_id' => 7, 'quantity' => 1),
		array('product_id' => 8, 'quantity' => 1, 'product_title' => ' ' . str_repeat('ü', 300)),
		array('product_id' => 7, 'quantity' => 2, 'product_title' => 'First'),
		array('product_id' => 7, 'quantity' => 2, 'product_title' => 'Second'),
		array('product_id' => 9, 'quantity' => 1, 'product_title' => '  '),
	));

	pg_assert_same('', $read['error']);
	pg_assert_same(array(7 => 5, 8 => 1, 9 => 1), $read['items']);
	pg_assert_same(array(8 => str_repeat('ü', 255), 7 => 'First'), $read['titles']);
	pg_assert_same('shape', pg_local_order_items_input(array(array('product_id' => 7, 'quantity' => 1, 'product_title' => array('x'))))['error']);

	pg_assert_contains("'product_title'  => pg_product_title_text(\$item['line_name'])", order_line_title_test_source('includes/api/resources/orders.php'));
	pg_assert_contains("'quantity' => 'integer', 'product_title' => 'string')", order_line_title_test_source('includes/api/schema.php'));
}

function test_order_line_title_access_bought_twice_shows_one_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

	$new = array('id' => '4', 'name' => 'Course 2026', 'line_id' => '12');
	$other = array('id' => '5', 'name' => 'Club', 'line_id' => '3');

	pg_assert_same(array($new, $other), pg_order_access_newest_names(array(array('id' => '4', 'name' => 'Course 2025', 'line_id' => '7'), $new, $other)));
}

// functions.php does not load the file, and get_file.php names what a reader
// bought without functions.php (includes/file_access_ended.php): each file
// that calls one of its functions loads it.
function test_order_line_title_is_loaded_where_it_is_called()
{
	$missing = array();

	foreach (order_line_title_test_files() as $path => $source) {
		if (($path !== 'includes/fn/order_line_title.php') && preg_match('/\b(?:pg_order_line_(?:title|titles|name)_\w+|pg_order_part_(?:name|title_\w+|answer_title_sql))\(/', $source)
			&& !preg_match('/^\s*require_once\b.*\/order_line_title\.php\'/m', $source)) {
			$missing[] = $path;
		}
	}

	pg_assert_same(array(), $missing);
	pg_assert_false(strpos(order_line_title_test_source('functions.php'), 'order_line_title.php') !== false, 'not on every request');
}

function test_order_line_title_schema()
{
	$baseline = order_line_title_test_source('includes/install/baseline.sql');
	$at = (int) strpos($baseline, 'CREATE TABLE `order_items`');

	pg_assert_contains("`product_title` varchar(255) NOT NULL DEFAULT ''", substr($baseline, $at, (int) strpos($baseline, ";\n", $at) - $at));

	$step = order_line_title_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_order_line_title');

	pg_assert_contains("install_add_column('order_items', 'product_title', \$definition)", $step);
	pg_assert_contains("VARCHAR(255) NOT NULL DEFAULT ''", $step);
	pg_assert_false((bool) preg_match('/\bdb(_q)?\(|\bUPDATE\b/', $step), 'no older line is filled');
}

// The name of a product inside a bundle: the kept one, else today's, else
// words that say it is gone; with its code for the staff.
function test_order_part_title_one_function_names_a_part()
{
	pg_assert_same('Mug <5 cl', pg_order_part_name('<b>Mug</b> <5 cl', 'MUG'));
	pg_assert_same('Mug (MUG)', pg_order_part_name('Mug', 'MUG', 'both'));
	pg_assert_same('Mug', pg_order_part_name('Mug', '', 'both'), 'a deleted product has no code');
	pg_assert_same('MUG', pg_order_part_name('', 'MUG', 'both'));
	pg_assert_same('MUG', pg_order_part_name(null, 'MUG'));
	pg_assert_same('MUG', pg_order_part_name('Mug', 'MUG', 'code'));
	pg_assert_same('Mug', pg_order_part_name('Mug', null, 'code'));

	foreach (array('title', 'both', 'code') as $with) {
		pg_assert_same(lang('A removed product'), pg_order_part_name(null, null, $with), $with);
	}

	pg_assert_same("COALESCE(NULLIF(c.product_title, ''), p.short_description)", pg_order_part_title_sql('c', 'p', true));
	pg_assert_same('p.short_description', pg_order_part_title_sql('c', 'p', false), 'before the upgrade');
	pg_assert_same('part.short_description', pg_order_part_answer_title_sql('part', false), 'before the upgrade');
	pg_assert_contains('order_item_components.product_title', pg_order_part_answer_title_sql('part', true));
}

// Order 6 holds a bundle of a product renamed since, one deleted since, one
// sold before names were kept and one deleted that never had a name.
function test_order_part_title_a_renamed_or_deleted_part_keeps_its_name()
{
	$run = order_line_title_test_run();

	pg_assert_same(array('Mug 2025', 'Tea 2025', 'Tray 2026', 'A removed product'), $run['parts']);
	pg_assert_same($run['parts'], $run['part_answers'], 'an answer is headed with the same name');
	pg_assert_same(array('Mug 2026', 'A removed product', 'Tray 2026', 'A removed product'), $run['parts_before_the_upgrade']);
}

// The return and its invoice name the parts the buyer kept as they were sold.
function test_order_part_title_names_the_kept_parts_of_a_return()
{
	$run = order_line_title_test_run();

	pg_assert_same(array(21 => 'Mug 2025', 22 => 'Tea 2025', 23 => 'Tray 2026', 24 => 'A removed product', 25 => 'Box'), $run['kept']);
	pg_assert_same(array(21 => 'Mug 2026', 22 => 'A removed product'), $run['kept_before_the_upgrade']);
}

// Written once, by the sale, from the product's own name in the order's
// language: nothing a buyer writes reaches it and nothing rewrites it.
function test_order_part_title_is_kept_by_the_sale_alone()
{
	$body = order_line_title_test_function('includes/fn/bundles.php', 'pg_bundle_take_stock');

	pg_assert_contains("pg_order_line_title_seen(\$component['short_description'])", $body);
	pg_assert_contains('pg_auto_campaign_order_language($order_id)', $body);
	pg_assert_contains('pg_order_part_title_ready()', $body, 'a sale before the upgrade');

	foreach (order_line_title_test_files() as $path => $source) {
		pg_assert_false((bool) preg_match('/UPDATE\s+order_item_components\b(?:(?!WHERE).)*\bproduct_title\b/s', $source), $path);
	}
}

function test_order_part_title_schema()
{
	$baseline = order_line_title_test_source('includes/install/baseline.sql');
	$at = (int) strpos($baseline, 'CREATE TABLE `order_item_components`');
	pg_assert_contains("`product_title` varchar(255) NOT NULL DEFAULT ''", substr($baseline, $at, (int) strpos($baseline, ";\n", $at) - $at));

	$migration = order_line_title_test_source('includes/migrations/2026.11.0.php');
	pg_assert_same(1, preg_match('/CREATE TABLE order_item_components \(.*?\bproduct_title\s+VARCHAR\(255\) NOT NULL DEFAULT \'\'.*?ENGINE/s', $migration), 'the table is made in its final shape');

	$step = order_line_title_test_function('includes/migrations/2026.11.0.php', 'upgrade_2026_11_0_form_data_part');
	pg_assert_contains("install_add_column('order_item_components', 'product_title', \"VARCHAR(255) NOT NULL DEFAULT ''\")", $step);
	pg_assert_false((bool) preg_match('/\bdb(_q)?\(|\bUPDATE\b/', $step), 'no older bundle is filled');
}

// A query on the parts of a sold bundle takes the name through
// pg_order_part_title_sql(); today's product name stands beside it only where
// the API says what the catalog holds, in the search of the orders and in the
// out of stock notice, which is about the product and not the order.
function test_order_part_title_no_reader_names_a_part_by_todays_product()
{
	$known = array('includes/fn/order_list.php pg_order_list_bundle_name_sql', 'includes/fn/order_restore_stock.php pg_order_stock_again_rows',
		'includes/fn/pick_waves.php pg_pick_pack_bundle_components');
	$found = array();

	foreach (order_line_title_test_files() as $path => $source) {
		preg_match_all('/^function (\w+)\(.*?^\}/ms', $source, $functions, PREG_SET_ORDER);

		foreach ($functions as $function) {
			if (preg_match('/(?:FROM|JOIN) order_item_components\b/', $function[0]) && preg_match('/products\.short_description/', $function[0])) {
				$found[] = $path . ' ' . $function[1];
			}
		}
	}

	sort($found);
	pg_assert_same($known, $found);
}

// The queries that read order_items and still name the product itself, each
// with why. None of them prints a line of a placed order.
function order_line_title_test_product_readers()
{
	$cart = 'a cart follows the catalogue';

	return array(
		'cart_action.php: ' => $cart,
		'express_order.php: ' => $cart,
		'get_express_order.php: get_express_order_content' => $cart,
		'get_order_preview.php: get_order_preview_content' => $cart,
		'get_shipping_method.php: get_shipping_method_content' => $cart,
		'get_shopping_cart.php: get_shopping_cart_content' => $cart,
		'includes/fn/bundle_part_forms.php: pg_bundle_order_part_forms' => $cart,
		'includes/fn/bundles.php: pg_bundle_check_inventory' => $cart,
		'includes/fn/cart_ended_notices.php: pg_cart_list_prices_look' => $cart,
		'includes/fn/cart_held.php: pg_cart_held_lines' => $cart,
		'includes/fn/cart_product_changes.php: pg_cart_take_gone_lines' => $cart,
		'includes/fn/cart_product_changes.php: pg_cart_take_unshipped_lines' => $cart,
		'includes/fn/cart_restored_shipping.php: pg_cart_shipping_change' => $cart,
		'includes/fn/counter_sale_required.php: pg_counter_required_cart' => $cart,
		'includes/fn/customer_quantity_limit.php: pg_customer_quantity_lines' => $cart,
		'includes/fn/ecommerce.php: check_inventory' => $cart,
		'includes/fn/ecommerce.php: pg_cart_free_lines_alone' => $cart,
		'includes/fn/ecommerce.php: check_quantity' => $cart,
		'includes/fn/ecommerce.php: check_reservations' => $cart,
		'includes/fn/ecommerce.php: pg_cart_restore_unavailable' => $cart,
		'includes/fn/ecommerce.php: update_order_item_prices' => $cart,
		'includes/fn/event_ticket_only.php: pg_event_ticket_only_cart_check' => $cart,
		'includes/fn/order_completion.php: pg_order_item_quantity_refusal' => $cart,
		'includes/fn/preorder.php: pg_preorder_order_lines' => $cart,
		'includes/fn/widgets_attrs.php: pg_sw_order_line_names' => $cart,
		'includes/fn/widgets_cart.php: _render_system_widget_express_order' => $cart,
		'includes/fn/widgets_cart.php: _render_system_widget_shopping_cart' => $cart,
		'includes/fn/widgets_lists_cart.php: pg_sw_list_cart_read' => $cart,
		'includes/fn/widgets_shipping_method.php: _pg_sm_items' => $cart,
		'includes/local_sale.php: local_sale_set_qty' => $cart,
		'shipping.php: get_shipping_methods' => $cart,
		'shopping_cart.php: ' => $cart,
		'get_page_content.php: get_page_content' => 'Google Analytics counts a product\'s sales',
		'includes/dashboard/widgets/widget_3.php: pg_dashboard_best_sellers_sql' => 'best sellers, a row a product',
		'includes/fn/order_line_title.php: pg_order_line_titles_keep' => 'writes the title',
		'includes/fn/order_restore_stock.php: pg_order_stock_again_rows' => 'the product whose stock is short',
		'includes/fn/subscriptions_account.php: pg_subscription_running_names' => 'the product a subscription renews now; the lines only find it',
		'mailchimp.php: mailchimp_sync_orders' => 'sends the shop\'s product records',
		'view_orders.php: ' => 'best sellers, a row a product',
	);
}

// Each query over order_items that reads products.short_description itself,
// as "file: function".
function order_line_title_test_scan(array $files)
{
	$found = array();

	foreach ($files as $path => $source) {
		preg_match_all('/\b(?!product_groups\b)\w+\.short_description\b/', $source, $matches, PREG_OFFSET_CAPTURE);

		foreach ($matches[0] as $match) {
			$at = $match[1];
			$start = strrpos(substr($source, 0, $at), 'SELECT');

			if (($start === false) || (strpos(substr($source, $start, $at - $start), ';') !== false)) {
				continue;
			}

			// The statement: up to the end of the PHP line that closes it.
			$end = strpos($source, ";\n", $at);
			$query = substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);

			if (!preg_match('/\b(?:FROM|JOIN)\s+`?order_items\b/', $query)) {
				continue;
			}

			$function = preg_match_all('/^\s*(?:(?:public|private|protected|static)\s+)*function\s+(\w+)/m', substr($source, 0, $at), $names) ? end($names[1]) : '';
			$found[$path . ': ' . $function] = true;
		}
	}

	$found = array_keys($found);
	sort($found);

	return $found;
}

function test_order_line_title_no_new_place_reads_the_products_name()
{
	$known = array_keys(order_line_title_test_product_readers());
	$found = order_line_title_test_scan(order_line_title_test_files());

	pg_assert_same(array(), array_values(array_diff($found, $known)),
		'a line of an order is named by pg_order_line_title_sql() or pg_order_line_name_sql()');
	pg_assert_same(array(), array_values(array_diff($known, $found)), 'a place that is gone leaves the list');
}

function test_order_line_title_the_guard_sees_a_new_place()
{
	pg_assert_same(array('new.php: shows_a_line'), order_line_title_test_scan(array('new.php' => "function shows_a_line()\n{\n\tdb_items(\"SELECT products.short_description FROM order_items\n\t\tLEFT JOIN products ON products.id = order_items.product_id\");\n}\n")));
}
