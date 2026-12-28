<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the single changes a duty of the Site keeper makes by itself
 * after words from outside (includes/workspace/site_keeper_alone_list.php):
 * what may stand in the list, how an answer is checked against the duty's
 * words, the cut to a person's rights, what is asked again, and which change
 * the list holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function site_keeper_alone_list_test_types()
{
	$kind = function ($label, $fields, $more = array()) {
		return array('label' => $label, 'tag' => '', 'actions' => array('update'), 'fields' => $fields) + $more;
	};

	return array(
		'product'      => $kind('Product', array('name' => array('text', 50, 'Name'), 'price' => array('money', 2147483647, 'Price'), 'enabled' => array('bool', 0, 'On sale'),
			'tax_class' => array('enum', array('standard', 'reduced'), 'Tax class'), 'email_page_id' => array('int', array(0, 9), 'Page')), array('asks' => array('enabled'))),
		'stock'        => $kind('Stock', array('quantity' => array('int', array(0, 1000000), 'Quantity'))),
		'comment'      => $kind('Comment', array('published' => array('bool', 0, 'Published'), 'reply' => array('long', 5000, 'Reply'))),
		'redirect'     => $kind('Redirect', array('page' => array('int', array(0, 9), 'Page'))),
		'page_publish' => $kind('Publish', array('published' => array('bool', 0, 'Live'))),
		'task'         => $kind('Task', array('status' => array('enum', array('todo', 'done'), 'Status'))),
	);
}

function site_keeper_alone_list_test_lists()
{
	return array(
		'areas' => array_fill_keys(array_keys(ws_assist_area_rows()), 'apply'), 'tier3_site' => true,
		'tier3' => ws_keeper_tier3_names('ai', site_keeper_alone_list_test_types(), function () {
			return '';
		}),
		'alone' => ws_keeper_alone_names(site_keeper_alone_list_test_types()),
		'reads' => array('order' => 'Order'), 'events' => array(), 'forms' => array(), 'folders' => array(), 'languages' => array(), 'channels' => array(), 'mcp' => array(), 'search' => false,
	);
}

// The words of the duty the tests stand on.
function site_keeper_alone_list_test_text()
{
	return 'Follow the orders every day: take a sold out product off sale, set the stock between 0 and 500, lower the price down to 20,50 or up to 40, publish good comments.';
}

function site_keeper_alone_list_test_duty($alone, $changes = array())
{
	$areas = array('products' => array('level' => 'apply', 'words' => 'take a sold out product off sale'), 'comments' => array('level' => 'apply', 'words' => 'publish good comments'));
	$tier3 = array(array('name' => 'product.update.enabled', 'words' => 'off sale'), array('name' => 'stock.update.quantity', 'words' => 'set the stock'), array('name' => 'product.update.price', 'words' => 'lower the price'));

	return ws_keeper_plan_check(array('duties' => array($changes + array('duty' => 1, 'wakes' => array(array('type' => 'at', 'repeat' => 'daily')), 'areas' => $areas, 'tier3' => $tier3, 'reads' => array('order'), 'alone' => $alone))),
		array(array('key' => 'a1', 'text' => site_keeper_alone_list_test_text())), site_keeper_alone_list_test_lists(), 'ai')['duties'][0];
}

// A list as "Follow the orders" gets it.
function site_keeper_alone_list_test_list()
{
	return array(
		array('name' => 'product.update.enabled', 'values' => array(false), 'words' => 'off sale'),
		array('name' => 'stock.update.quantity', 'from' => 0, 'to' => 500, 'words' => 'set the stock'),
		array('name' => 'product.update.price', 'from' => 2050, 'to' => 4000, 'words' => 'lower the price'),
		array('name' => 'comment.update.published', 'values' => array(true), 'words' => 'publish good comments'),
	);
}

function site_keeper_alone_list_test_change($type, $to, $action = 'update')
{
	$fields = array();

	foreach ($to as $name => $value) {
		$fields[] = array('name' => $name, 'from' => null, 'to' => $value);
	}

	return array('id' => 1, 'record_type' => $type, 'action' => $action, 'record_id' => 5, 'fields' => json_encode($fields));
}

function test_site_keeper_alone_list_offers_no_text_and_no_records_number()
{
	$names = array_keys(ws_keeper_alone_names(site_keeper_alone_list_test_types()));
	sort($names);

	pg_assert_same(array('comment.update.published', 'product.update.enabled', 'product.update.price', 'product.update.tax_class', 'stock.update.quantity'), $names,
		'no text, no page or record by its number, no publishing, nothing of the team');

	foreach (ws_keeper_alone_names() as $name => $row) {
		$spec = ws_change_types()[$row['type']]['fields'][$row['field']];
		pg_assert_true(in_array($spec[0], array('bool', 'enum', 'money', 'decimal'), true) || in_array($name, ws_keeper_alone_counts(), true), $name);
		pg_assert_true(!preg_match('/(_id|^page|style)$/', $row['field']) || ($spec[0] !== 'int'), $name . ' is no record\'s number');
	}
}

function test_site_keeper_alone_list_follows_the_orders_and_no_planted_one()
{
	$duty = site_keeper_alone_list_test_duty(site_keeper_alone_list_test_list());
	pg_assert_same(4, count($duty['alone']), json_encode($duty['notes']));

	$types = site_keeper_alone_list_test_types();
	$alone = function ($type, $to, $action = 'update') use ($duty, $types) {
		return !ws_keeper_outside_waits($duty, site_keeper_alone_list_test_change($type, $to, $action), true, false, false, $types);
	};

	pg_assert_same(true, $alone('product', array('enabled' => false)), 'the sold out product goes off sale');
	pg_assert_same(true, $alone('stock', array('quantity' => 0)));
	pg_assert_same(true, $alone('stock', array('quantity' => 500)));
	pg_assert_same(true, $alone('product', array('enabled' => false, 'price' => 2050)));
	pg_assert_same(true, $alone('comment', array('published' => true)));

	foreach (array(
		'the switch the other way'     => array('product', array('enabled' => true)),
		'a stock past the range'       => array('stock', array('quantity' => 501)),
		'a price under the range'      => array('product', array('price' => 1)),
		'a value of another kind'      => array('product', array('enabled' => 0)),
		'a text for a number'          => array('stock', array('quantity' => 'all')),
		'no value'                     => array('stock', array('quantity' => null)),
		'a text beside a listed field' => array('comment', array('published' => true, 'reply' => 'Call 555')),
		'a field not in the list'      => array('product', array('tax_class' => 'reduced')),
		'a kind not in the list'       => array('redirect', array('page' => 3)),
		'a change of nothing'          => array('product', array()),
	) as $what => $case) {
		pg_assert_same(false, $alone($case[0], $case[1]), $what);
	}

	pg_assert_same(false, $alone('product', array('enabled' => false), 'delete'), 'nor a deletion');
	pg_assert_same(true, ws_keeper_outside_waits(null, site_keeper_alone_list_test_change('product', array('enabled' => false)), true, false, false, $types), 'without a list all of it waits');
}

function test_site_keeper_alone_list_keeps_to_the_record_the_wake_was_about()
{
	if (!function_exists('PgKeeperAloneTest\\ws_keeper_alone_holds')) {
		eval('namespace PgKeeperAloneTest; class S { public static $asked = array(); } ' . pg_test_function_source('ws_keeper_alone_holds') . pg_test_function_source('ws_keeper_points_to') . '
			function db_values($sql) { S::$asked[] = $sql; return array("5", "8"); }');
	}

	$types = array('product' => array('tag' => 'product'), 'stock' => array('tag' => 'product')) + site_keeper_alone_list_test_types();
	$holds = function ($about, $type, $to) use ($types) {
		return \PgKeeperAloneTest\ws_keeper_alone_holds(array('about' => $about) + site_keeper_alone_list_test_duty(site_keeper_alone_list_test_list()), site_keeper_alone_list_test_change($type, $to), $types);
	};

	pg_assert_same(true, $holds('comment:5', 'comment', array('published' => true)), 'the record that woke it');
	pg_assert_same(false, $holds('comment:6', 'comment', array('published' => true)), 'and no other one');
	pg_assert_same(false, $holds('contact:5', 'stock', array('quantity' => 3)), 'nor one of another kind it does not point to');
	pg_assert_same(false, $holds('none:0', 'stock', array('quantity' => 3)), 'an event that names no record reaches nothing');
	pg_assert_same(true, $holds('', 'stock', array('quantity' => 3)), 'a wake by the clock is about none');
	pg_assert_same(array(), \PgKeeperAloneTest\S::$asked, 'only an order is asked for what it points to');
	pg_assert_same(true, $holds('order:9', 'stock', array('quantity' => 3)), 'a product of the order\'s own lines');
	pg_assert_same(false, \PgKeeperAloneTest\ws_keeper_alone_holds(array('about' => 'order:9') + site_keeper_alone_list_test_duty(site_keeper_alone_list_test_list()),
		array('record_id' => 6) + site_keeper_alone_list_test_change('stock', array('quantity' => 3)), $types), 'and no other product, whatever its note says');
	pg_assert_contains("order_id = '9'", \PgKeeperAloneTest\S::$asked[0]);
}

function test_site_keeper_alone_list_knows_what_woke_the_run()
{
	pg_assert_same('order:9', ws_keeper_alone_about(array('started' => 'order:9', 'keeper_run' => array('wake' => 'event:3-1'))));
	pg_assert_same('none:0', ws_keeper_alone_about(array('started' => '', 'keeper_run' => array('wake' => 'event:3-1'))));
	pg_assert_same('', ws_keeper_alone_about(array('started' => '', 'keeper_run' => array('wake' => 'at:5:1'))));
	pg_assert_same('order:9', ws_keeper_alone_about(array('started' => 'order:9', 'keeper_run' => array('wake' => 'sched:7'))), 'an event whose queue row had no number keeps its record');
	pg_assert_same('none:0', ws_keeper_alone_about(array('started' => '', 'keeper_run' => array('wake' => 'sched:7'))), 'a start that is not known to be the clock reaches nothing');
	pg_assert_same('none:0', ws_keeper_alone_about(array()));
	pg_assert_same('', ws_keeper_alone_about(array('started' => '', 'keeper_run' => array('wake' => 'manual:ab'))));
	pg_assert_same('none:0', ws_keeper_alone_about(null));
}

function test_site_keeper_alone_list_takes_what_the_duty_says_alone()
{
	$one = function ($entry, $changes = array()) {
		$duty = site_keeper_alone_list_test_duty(array($entry), $changes);

		return $duty['alone'] ? 'kept' : implode(',', array_unique(array_filter(array_column($duty['notes'], 'code'), function ($code) {
			return $code !== 'idle';
		})));
	};
	$price = array('name' => 'product.update.price', 'from' => 2050, 'to' => 4000, 'words' => 'lower the price');

	pg_assert_same('kept', $one($price), '20,50 and 40 stand in the text');
	pg_assert_same('alone_range', $one(array('to' => 900000) + $price), 'an end the text does not state');
	pg_assert_same('alone_range', $one(array('from' => 3000) + $price));
	pg_assert_same('alone_range', $one(array('to' => null) + $price), 'an amount without a range');
	pg_assert_same('alone_range', $one(array('from' => 5000) + $price), 'upside down');
	pg_assert_same('words', $one(array('words' => 'do as you like') + $price));
	pg_assert_same('alone', $one(array('name' => 'comment.update.reply', 'values' => array('Thanks'), 'words' => 'publish good comments')), 'a free text');
	pg_assert_same('alone', $one(array('name' => 'mail_reply.update.body', 'words' => 'publish good comments')), 'a mail');
	pg_assert_same('alone', $one(array('name' => 'product.update.tax_class', 'values' => array('reduced', 'none'), 'words' => 'lower the price')), 'a state that is not there');
	pg_assert_same('alone_idle', $one(array('name' => 'comment.update.published', 'values' => array(true), 'words' => 'publish good comments'), array('areas' => array('comments' => 'propose'))), 'where the duty only proposes');
	pg_assert_same('alone_idle', $one($price, array('tier3' => array())), 'where the change is not named');
}

function test_site_keeper_alone_list_reads_back_as_it_was_written()
{
	$duty = site_keeper_alone_list_test_duty(site_keeper_alone_list_test_list());

	pg_assert_same($duty['alone'], ws_keeper_duty(json_decode(json_encode($duty), true))['alone']);
	pg_assert_same(array(), ws_keeper_duty(array('key' => 'a'))['alone'], 'a permission stored before the list allows none');
	pg_assert_same(array(), ws_keeper_alone(array('x', array('name' => 'page.delete'), array('name' => 'a.update.b', 'from' => 5, 'to' => 1), array('name' => 'a.update.b', 'values' => array()), array('name' => 'a.update.c', 'from' => 1))));
	pg_assert_same(array(array('name' => 'a.update.b', 'words' => '', 'from' => 1, 'to' => 2.5)), ws_keeper_alone(array(array('name' => 'a.update.b', 'from' => 1.0, 'to' => '2.5'))));
}

function test_site_keeper_alone_list_asks_again_for_more_alone()
{
	$plan = function ($alone) {
		return ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(array('alone' => $alone) + site_keeper_alone_list_test_duty(site_keeper_alone_list_test_list()))));
	};
	$asks = function ($old, $new) use ($plan) {
		return array_map(function ($item) {
			return $item['code'] . ' ' . $item['about']['name'];
		}, ws_keeper_plan_difference($plan($old), $plan($new)));
	};
	$list = site_keeper_alone_list_test_list();
	$stock = $list[1];

	pg_assert_same(array(), $asks($list, $list));
	pg_assert_same(array(), $asks($list, array(array('to' => 100) + $stock)), 'a smaller range and entries less');
	pg_assert_same(array('alone stock.update.quantity'), $asks($list, array(array('to' => 501) + $stock)));
	pg_assert_same(array('alone product.update.enabled'), $asks($list, array(array('values' => array(false, true)) + $list[0])), 'one value more');
	pg_assert_same(array('alone comment.update.published'), $asks(array_slice($list, 0, 3), $list));

	$narrowed = ws_keeper_plan_narrow($plan($list), array('duties' => array('a1' => array('alone' => array('stock.update.quantity'), 'tier3' => array('product.update.price')))));
	pg_assert_same(array('product.update.enabled', 'comment.update.published'), array_column($narrowed['duties'][0]['alone'], 'name'), 'taken out, and gone with the change it stood on');

	$text = ws_keeper_difference_text(array(), array('code' => 'alone', 'duty' => '', 'key' => 'a1', 'about' => $stock, 'to' => ''));
	pg_assert_contains('500', $text);
}

function test_site_keeper_alone_list_reaches_no_further_than_who_allows_it()
{
	$lists = site_keeper_alone_list_test_lists();
	$all = array('areas' => $lists['areas'], 'tier3' => array_keys($lists['tier3']), 'reads' => array('order'), 'events' => array(), 'scope' => array('forms' => null, 'folder' => null, 'languages' => null), 'publish' => true, 'web' => true, 'search' => true, 'mcp' => array());
	$list = site_keeper_alone_list_test_list();
	$plan = function ($alone) {
		return ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(site_keeper_alone_list_test_duty($alone))));
	};
	$names = function ($plan) {
		return array_column($plan['duties'][0]['alone'], 'name');
	};
	$no_price = array('tier3' => array('product.update.enabled', 'stock.update.quantity')) + $all;
	$no_comments = array('areas' => array('comments' => 'read') + $all['areas']) + $all;

	pg_assert_same(4, count($names(ws_keeper_plan_cut_new(null, $plan($list), $all))));
	pg_assert_same(false, in_array('product.update.price', $names(ws_keeper_plan_cut_new(null, $plan($list), $no_price)), true), 'a change the person does not hold');
	pg_assert_same(false, in_array('comment.update.published', $names(ws_keeper_plan_cut_new(null, $plan($list), $no_comments)), true));

	// The area and the change were allowed by somebody else before; the entry is new.
	$before = $plan(array_slice($list, 0, 2));
	pg_assert_same(array('product.update.enabled', 'stock.update.quantity'), $names(ws_keeper_plan_cut_new($before, $plan($list), array('areas' => array('comments' => 'read') + $all['areas']) + $no_price)), 'a new entry asks the rights of who allows it now');
	pg_assert_same(4, count($names(ws_keeper_plan_cut_new($plan($list), $plan($list), $no_price))), 'what stood stays, whoever allowed it');
}

// The set-up's switches name what goes. A browser that still runs an older
// script sends only that something was turned off: then none of them stays.
function test_site_keeper_alone_list_turned_off_without_a_name_is_gone()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
	$plan = ws_keeper_plan(array('v' => 1, 'assistant' => 'ai', 'duties' => array(site_keeper_alone_list_test_duty(array(
		array('name' => 'product.update.enabled', 'values' => array(false), 'words' => 'off sale'), array('name' => 'stock.update.quantity', 'from' => 0, 'to' => 500, 'words' => 'set the stock between 0 and 500'))))));
	$left = function ($alone) use ($plan) {
		$key = $plan['duties'][0]['key'];

		return array_column(ws_keeper_plan_narrow($plan, array('duties' => array($key => array('alone' => $alone))))['duties'][0]['alone'], 'name');
	};

	pg_assert_same(array('product.update.enabled', 'stock.update.quantity'), $left(array()));
	pg_assert_same(array('product.update.enabled'), $left(array('stock.update.quantity')));
	pg_assert_same(array(), $left(true));
}
