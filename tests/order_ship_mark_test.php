<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/order_ship_mark.php: whether the shipping e-mail is
 * sent (the profile rule of create_auto_email_campaigns(), a profile turned
 * into a flow), the line under "Mark as shipped", when an address is offered
 * the mark and the request it sends. The write goes
 * through update_order() and is pinned in the screens' source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
require_once(__DIR__ . '/helpers/php_run.php');

// A profile counts when enabled, for every order, and plain text or an HTML
// page that is still there.
function test_order_shipped_mail_profile_sends()
{
	$plain = array('enabled' => '1', 'action_item_id' => '0', 'format' => 'plain_text', 'page_name' => null);
	$html = array('enabled' => '1', 'action_item_id' => '0', 'format' => 'html', 'page_name' => 'shipped-mail');

	pg_assert_true(pg_order_shipped_mail_profile_sends($plain));
	pg_assert_true(pg_order_shipped_mail_profile_sends($html));
	pg_assert_false(pg_order_shipped_mail_profile_sends(array('page_name' => null) + $html));
	pg_assert_false(pg_order_shipped_mail_profile_sends(array('enabled' => '0') + $plain));
	pg_assert_false(pg_order_shipped_mail_profile_sends(array('action_item_id' => '7') + $plain));
	pg_assert_false(pg_order_shipped_mail_profile_sends(array()));
}

// Ready wins; without a profile that sends, a live flow that mails says
// "flow"; else none.
function test_order_shipped_mail_status_of()
{
	$off = array('id' => 4, 'enabled' => '0', 'action_item_id' => '0', 'format' => 'plain_text', 'page_name' => null);
	$on = array('id' => 5, 'enabled' => '1', 'action_item_id' => '0', 'format' => 'plain_text', 'page_name' => null);

	pg_assert_same('none', pg_order_shipped_mail_status_of(array(), false));
	pg_assert_same('none', pg_order_shipped_mail_status_of(array($off), false), 'its flow paused or deleted: nobody mails');
	pg_assert_same('flow', pg_order_shipped_mail_status_of(array($off), true));
	pg_assert_same('flow', pg_order_shipped_mail_status_of(array(), true), 'a flow drawn by hand, no profile left');
	pg_assert_same('ready', pg_order_shipped_mail_status_of(array($off, $on), true));
}

// A flow mails the customer of an event when it starts on that event and has
// a Send an e-mail box to the record's person, or to an address read from
// the run; one that only tells the shop's own people does not.
function test_order_shipped_flow_mails()
{
	$graph = function ($event, $mail, $kind = 'email') {
		return array('v' => 1, 'edges' => array(), 'nodes' => array(
			array('id' => 'start', 'kind' => 'event', 'config' => array('event' => $event)),
			array('id' => 'mail_9', 'kind' => $kind, 'config' => $mail)));
	};
	$person = array('recipient' => 'record_person', 'to' => '');

	pg_assert_true(pg_event_flow_mails_of($graph('order.shipped', $person), 'order.shipped'));
	pg_assert_true(pg_event_flow_mails_of($graph('order.shipped', array('to' => '{{trigger.email}}')), 'order.shipped'), 'an address of the run');
	pg_assert_false(pg_event_flow_mails_of($graph('order.shipped', array('recipient' => 'typed', 'to' => 'depot@example.com')), 'order.shipped'), 'the shop\'s own address');
	pg_assert_false(pg_event_flow_mails_of($graph('order.delivered', $person), 'order.shipped'), 'another event');
	pg_assert_false(pg_event_flow_mails_of($graph('order.shipped', $person, 'sms'), 'order.shipped'), 'no e-mail box');
	pg_assert_false(pg_event_flow_mails_of(null, 'order.shipped'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
	pg_assert_contains("f.status = 'live'", $source, 'a paused or deleted flow is not asked');
}

// A box counts only while it can send: a text of its own, or a page that is
// there. One such box is enough, and the shop's own mail is none.
function test_event_flow_mails_by_what_its_boxes_send()
{
	$graph = function ($boxes, $event = 'order.shipped') {
		$nodes = array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => $event)));

		foreach ($boxes as $at => $config) {
			$nodes[] = array('id' => 'mail_' . $at, 'kind' => 'email', 'config' => $config + array('recipient' => 'record_person', 'to' => '', 'page_id' => 0));
		}

		return array('v' => 1, 'edges' => array(), 'nodes' => $nodes);
	};
	$text = array('subject' => 'On its way', 'body' => 'Your order was shipped.');
	$shop = array('recipient' => 'typed', 'to' => 'depot@example.com');

	pg_assert_false(pg_event_flow_mails_of($graph(array(array('page_id' => 71))), 'order.shipped', array(12)), 'its page was deleted');
	pg_assert_false(pg_event_flow_mails_of($graph(array(array('page_id' => 71))), 'order.shipped', array()), 'no page is there');
	pg_assert_true(pg_event_flow_mails_of($graph(array(array('page_id' => 71))), 'order.shipped', array(12, 71)), 'its page is there');
	pg_assert_true(pg_event_flow_mails_of($graph(array(array('page_id' => '71'))), 'order.shipped', array('71')), 'ids as the database gives them');
	pg_assert_true(pg_event_flow_mails_of($graph(array($text)), 'order.shipped', array()), 'a text body');
	pg_assert_true(pg_event_flow_mails_of($graph(array(array('page_id' => 71), $text)), 'order.shipped', array()), 'one of two can send');
	pg_assert_false(pg_event_flow_mails_of($graph(array(array('page_id' => 71), array('page_id' => 72))), 'order.shipped', array()), 'neither can');
	pg_assert_false(pg_event_flow_mails_of($graph(array(array('page_id' => 71), $shop + $text)), 'order.shipped', array()), 'only the shop is told');
	pg_assert_false(pg_event_flow_mails_of($graph(array(array('recipient' => 'typed', 'to' => '{{trigger.email}}', 'page_id' => 71))), 'order.shipped', array()), 'an address of the run, the page deleted');

	pg_assert_same(array(71, 0, 72), pg_event_flow_mail_pages($graph(array(array('page_id' => '71'), $text, $shop + array('page_id' => 5), array('page_id' => 72))), 'order.shipped'), 'the boxes to the person, 0 for a text');
	pg_assert_same(array(), pg_event_flow_mail_pages($graph(array(array('page_id' => 71)), 'order.delivered'), 'order.shipped'), 'another event');
	pg_assert_same(array(), pg_event_flow_mail_pages(null, 'order.shipped'));
}

// Where nothing else tells the customer, a flow counts only when its mail to
// them goes at every run: straight from the start, with nothing in between
// that chooses, waits or can end the run.
function test_event_flow_mails_surely()
{
	$event = 'subscription.updated';
	$text = array('recipient' => 'record_person', 'to' => '', 'subject' => 'Changed', 'body' => 'Your subscription was changed.', 'page_id' => 0, 'purpose' => 'info');
	$graph = function ($edges, $mail = array(), $start = array(), $more = array()) use ($event, $text) {
		$nodes = array(
			array('id' => 'start', 'kind' => 'event', 'config' => $start + array('event' => $event, 'page_id' => 0, 'status' => '', 'channel_id' => 0)),
			array('id' => 'mail', 'kind' => 'email', 'config' => $mail + $text));

		foreach (array('condition', 'split', 'approval', 'delay', 'post') as $kind) {
			$nodes[] = array('id' => $kind, 'kind' => $kind, 'config' => array());
		}

		$arrows = array();

		foreach ($edges as $edge) {
			$arrows[] = array('from' => $edge[0], 'to' => $edge[1], 'on' => $edge[2]) + (isset($edge[3]) ? array('back' => $edge[3]) : array());
		}

		return $more + array('v' => 1, 'nodes' => $nodes, 'edges' => $arrows, 'leave' => array());
	};
	$sure = function ($graph, $there = array()) use ($event) {
		return pg_event_flow_mails_of($graph, $event, $there, true);
	};
	$straight = array(array('start', 'mail', 'next'));

	pg_assert_true($sure($graph($straight)), 'straight from the start');
	pg_assert_true($sure($graph(array(array('start', 'mail', 'always')))));
	pg_assert_true($sure($graph(array(array('start', 'mail', 'next'), array('start', 'condition', 'next'), array('mail', 'post', 'done')))), 'other boxes beside and behind it');
	pg_assert_true($sure($graph(array(array('start', 'mail', 'next'), array('mail', 'post', 'done'), array('post', 'mail', 'done', 2)))), 'a return arrow is walked after the first mail');

	foreach (array('condition' => 'yes', 'split' => 'arm_1', 'approval' => 'approved', 'delay' => 'done', 'post' => 'done', 'mail' => 'failed') as $box => $on) {
		$between = $graph(array(array('start', $box, 'next'), array($box, 'mail', $on)));
		pg_assert_false($sure($between), 'behind the box ' . $box);
		pg_assert_true(pg_event_flow_mails_of($between, $event), 'it may still mail: ' . $box);
	}

	pg_assert_false($sure($graph(array(array('start', 'mail', 'next'), array('start', 'post', 'next'), array('post', 'mail', 'done')))), 'it waits for a second box that can fail');
	pg_assert_false($sure($graph(array())), 'no arrow leads to it');

	foreach (array('page_id' => 4, 'status' => 'active', 'channel_id' => 9) as $filter => $value) {
		pg_assert_false($sure($graph($straight, array(), array($filter => $value))), 'a start with a filter: ' . $filter);
	}

	pg_assert_false($sure($graph($straight, array(), array(), array('leave' => array(array('event' => 'subscription.cancelled'))))), 'an event ends its runs early');
	pg_assert_false($sure($graph($straight, array('purpose' => 'marketing'))), 'not to a customer without consent');
	pg_assert_false($sure($graph($straight, array('recipient' => 'typed', 'to' => '{{trigger.email}}'))), 'a value may be empty or somebody else\'s');
	pg_assert_false($sure($graph($straight, array('hours' => array('on' => true, 'outside' => 'skip')))), 'nothing outside its hours');
	pg_assert_false($sure($graph($straight, array('hours' => array('on' => true, 'outside' => 'wait')))), 'the hours are waited for, as a Wait');
	pg_assert_true($sure($graph($straight, array('hours' => array('on' => false, 'outside' => 'skip')))), 'hours that are off');
	pg_assert_false($sure($graph($straight, array('page_id' => 71)), array(12)), 'its page was deleted');
	pg_assert_true($sure($graph($straight, array('page_id' => 71)), array(71)));
	pg_assert_false(pg_event_flow_mails_of($graph($straight), 'subscription.price_changed', array(), true), 'another event');
	pg_assert_false($sure(null));
}

// The pages of every flow of the event are asked for in one query, and a
// site whose flows send texts asks for none.
function test_event_flow_mails_reads_the_pages_once()
{
	$run = function ($configs, $there) {
		$rows = array();

		foreach ($configs as $config) {
			$rows[] = array('graph' => json_encode(array('nodes' => array(
				array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'booking.rescheduled')),
				array('id' => 'mail_1', 'kind' => 'email', 'config' => $config + array('recipient' => 'record_person'))))));
		}

		return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
			$rows = ' . var_export($rows, true) . ';
			$there = ' . var_export($there, true) . ';
			$asked = array();
			function pg_flows_enabled() { return true; }
			function pg_schema_has($table, $column = "") { return true; }
			function pg_user_enabled_sql($alias) { return ""; }
			function e($text) { return addslashes($text); }
			function db_items($sql) { return $GLOBALS["rows"]; }
			function db_values($sql) {
				$GLOBALS["asked"][] = $sql;
				preg_match("/IN \\(([\\d, ]+)\\)/", $sql, $match);
				return array_values(array_intersect(array_map("trim", explode(",", $match[1])), $GLOBALS["there"]));
			}
			require $pg_dir . "/includes/fn/order_ship_mark.php";
			echo json_encode(array(pg_event_flow_mails("booking.rescheduled"), count($asked)));');
	};

	pg_assert_same(array(false, 1), $run(array(array('page_id' => 71), array('page_id' => 72), array('page_id' => 71)), array()), 'three flows, no page left');
	pg_assert_same(array(true, 1), $run(array(array('page_id' => 71), array('page_id' => 72), array('page_id' => 73)), array('73')), 'the last one can send');
	pg_assert_same(array(true, 0), $run(array(array('page_id' => 71), array('body' => 'Moved.')), array()), 'a text needs no page');
	pg_assert_same(array(false, 0), $run(array(), array()), 'no flow');
}

// A flow whose owner is disabled, left the team or is no member of the staff
// any more mails nobody: its boxes do not run.
function test_event_flow_mails_asks_who_owns_the_flow()
{
	$sql = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
		function pg_flows_enabled() { return true; }
		function pg_schema_has($table, $column = "") { return true; }
		function pg_user_enabled_sql($alias) { return " AND " . $alias . ".user_disabled_at = 0"; }
		function e($text) { return addslashes($text); }
		function db_items($sql) { $GLOBALS["asked"] = $sql; return array(); }
		require $pg_dir . "/includes/fn/order_ship_mark.php";
		pg_event_flow_mails("subscription.price_changed", true);
		echo json_encode($asked);');

	if ($sql === null) {
		return;
	}

	pg_assert_contains('INNER JOIN user u ON u.user_id = f.owner_id', $sql);
	pg_assert_contains('u.user_role < 3', $sql, 'a flow with an e-mail box is a staff member\'s');
	pg_assert_contains('u.user_disabled_at = 0', $sql);
	pg_assert_contains('COALESCE(p.excluded, 0) = 0', $sql, 'an owner taken out of the team');
}

// A caller that asks about one record of the event leaves out the flows that
// are not its own; with flows switched off none counts.
function test_event_flow_mails_asks_of_one_record()
{
	$got = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
		$on = true;
		function pg_flows_enabled() { return $GLOBALS["on"]; }
		function pg_schema_has($table, $column = "") { return true; }
		function pg_user_enabled_sql($alias) { return ""; }
		function e($text) { return addslashes($text); }
		function db_items($sql) { return $GLOBALS["rows"]; }
		function db_values($sql) { return array(); }
		require $pg_dir . "/includes/fn/order_ship_mark.php";
		$flow = function ($page_id) {
			return array("graph" => json_encode(array("nodes" => array(
				array("id" => "start", "kind" => "event", "config" => array("event" => "form.submitted", "page_id" => $page_id)),
				array("id" => "mail", "kind" => "email", "config" => array("recipient" => "record_person"))),
				"edges" => array(array("from" => "start", "to" => "mail")))));
		};
		$of = function ($graph) {
			if ($graph["nodes"][0]["config"]["page_id"] !== 6) { return null; }
			$graph["nodes"][0]["config"]["page_id"] = 0;
			return $graph;
		};
		$out = array();
		foreach (array(array($flow(7)), array($flow(7), $flow(6))) as $rows) {
			$out[] = array(pg_event_flow_mails("form.submitted"), pg_event_flow_mails("form.submitted", false, $of), pg_event_flow_mails("form.submitted", true, $of));
		}
		$on = false;
		$out[] = pg_event_flow_mails("form.submitted", false, $of);
		echo json_encode($out);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array(true, false, false), array(true, true, true), false), $got);
}

// The line promises the e-mail only when it is sent, warns with "Set it up"
// when none is set up, and says nothing for a flow or a marketplace order.
function test_order_ship_mark_mail_line()
{
	$ready = pg_order_ship_mark_mail_line('ready', true, 'a@example.com');
	pg_assert_contains('a@example.com', $ready);
	pg_assert_false(strpos($ready, 'view_email_campaign_profiles.php') !== false);

	$none = pg_order_ship_mark_mail_line('none', true, 'a@example.com');
	pg_assert_contains('view_email_campaign_profiles.php', $none);
	pg_assert_false(strpos($none, 'a@example.com') !== false);

	pg_assert_same('', pg_order_ship_mark_mail_line('flow', true, 'a@example.com'));
	pg_assert_same('', pg_order_ship_mark_mail_line('ready', false, 'a@example.com'));
	pg_assert_same('', pg_order_ship_mark_mail_line('none', false, 'a@example.com'));
	pg_assert_same('', pg_order_ship_mark_mail_line('ready', true, ' '));
	pg_assert_contains('&lt;b&gt;', pg_order_ship_mark_mail_line('ready', true, '<b>'));
}

// Offered only where the bulk action would not skip the order, and while the
// address has a line left to ship.
function test_order_ship_mark_offered()
{
	$left = array(array('quantity' => 2, 'shipped_quantity' => 1));
	$done = array(array('quantity' => 2, 'shipped_quantity' => 2));

	pg_assert_true(pg_order_ship_mark_offered('complete', 1, false, $left));
	pg_assert_true(pg_order_ship_mark_offered('exported', 2, false, $left));
	pg_assert_false(pg_order_ship_mark_offered('cancelled', 1, false, $left));
	pg_assert_false(pg_order_ship_mark_offered('incomplete', 1, false, $left));
	pg_assert_false(pg_order_ship_mark_offered('complete', 0, false, $left));
	pg_assert_false(pg_order_ship_mark_offered('complete', 1, true, $left));
	pg_assert_false(pg_order_ship_mark_offered('complete', 1, false, $done));
	pg_assert_false(pg_order_ship_mark_offered('complete', 1, false, array()));
}

// A parcel whose customer was told: a number that is not only a carrier
// label's (a label is bought silently, so its address may still be marked and
// its customer told). Rows without a source (before the column) count.
function test_order_ship_mark_told()
{
	pg_assert_false(pg_order_ship_mark_told(array()));
	pg_assert_false(pg_order_ship_mark_told(array(array('number' => '  ', 'source' => 'panel'))));
	pg_assert_false(pg_order_ship_mark_told(array(array('number' => '1Z999', 'source' => 'carrier'))));
	pg_assert_true(pg_order_ship_mark_told(array(array('number' => '1Z999', 'source' => 'carrier'), array('number' => 'AB1', 'source' => 'panel'))));
	pg_assert_true(pg_order_ship_mark_told(array(array('number' => 'AB1', 'source' => 'csv'))));
	pg_assert_true(pg_order_ship_mark_told(array(array('number' => 'AB1'))));
}

// What the bulk action sends, plus the typed numbers; no list without any,
// so update_order() keeps the address's numbers as they are.
function test_order_ship_mark_request()
{
	$recipient = array('id' => '9', 'delivery_date' => '0000-00-00');
	$items = array(array('id' => '31', 'quantity' => '3'));

	$plain = pg_order_ship_mark_request($recipient, $items, '2026-11-28', array());
	pg_assert_same(pg_shipping_bulk_mark_recipient($recipient, $items, '2026-11-28'), $plain);
	pg_assert_false(isset($plain['tracking_numbers']));

	$typed = pg_order_ship_mark_request($recipient, $items, '2026-11-28', array('AB123'));
	pg_assert_same(array('AB123'), $typed['tracking_numbers']);
	pg_assert_same('2026-11-28', $typed['ship_date']);
	pg_assert_same(3, $typed['items'][0]['shipped_quantity']);
	pg_assert_true($typed['shipped']);
}

// 36 of 60 boxes typed beside a line, the rest not in the shop yet: the mark
// sends what was typed. It wrote 60, and the delivery note followed.
function test_order_ship_mark_keeps_a_typed_quantity()
{
	$recipient = array('id' => '2', 'delivery_date' => '0000-00-00');
	$items = array(
		array('id' => '9', 'quantity' => '60', 'shipped_quantity' => '0', 'show_shipped_quantity' => '0'),
		array('id' => '10', 'quantity' => '19', 'shipped_quantity' => '0', 'show_shipped_quantity' => '0'),
	);
	$sent = function ($items, $post) use ($recipient) {
		$typed = pg_order_opened_shipped_request($post, $items);
		pg_assert_same('', $typed['error']);

		return array_column(pg_order_ship_mark_request($recipient, $items, '2026-12-25', array(), $typed['items'])['items'], 'shipped_quantity', 'id');
	};
	$post = function ($first, $was) {
		return array(
			'order_item_id_9_shipped_quantity' => $first, 'order_item_id_9_shipped_quantity_was' => $was,
			'order_item_id_10_shipped_quantity' => '', 'order_item_id_10_shipped_quantity_was' => '');
	};

	pg_assert_same(array(9 => 36, 10 => 19), $sent($items, $post('36', '')), 'a line nobody touched is sent in full');
	pg_assert_same(array(9 => 60, 10 => 19), $sent($items, $post('', '')));
	pg_assert_same(array(9 => 0, 10 => 19), $sent($items, $post('0', '')), 'a line that stays here');

	// The rest goes later: the 36 of the first part stand in the box untouched.
	$items[0] = array('shipped_quantity' => '36', 'show_shipped_quantity' => '1') + $items[0];

	pg_assert_same(array(9 => 60, 10 => 19), $sent($items, $post('36', '36')));
	pg_assert_same(array(9 => 60, 10 => 19), $sent($items, $post('', '36')), 'an emptied box says nothing');
}

// A part marked by one person leaves the address offered: the press of a
// second one, or a double click, from a screen that shows less than what is
// stored would write over it and send the e-mail again.
function test_order_ship_mark_knows_an_older_screen()
{
	$items = array(array('id' => '9', 'quantity' => '60', 'shipped_quantity' => '36', 'show_shipped_quantity' => '1'));
	$post = function ($was) {
		return array('order_item_id_9_shipped_quantity' => '36', 'order_item_id_9_shipped_quantity_was' => $was);
	};

	pg_assert_true(pg_order_opened_shipped_older($post(''), $items));
	pg_assert_true(pg_order_opened_shipped_older($post('20'), $items));
	pg_assert_false(pg_order_opened_shipped_older($post('36'), $items), 'the rest, pressed from a fresh screen');
	pg_assert_false(pg_order_opened_shipped_older(array(), $items), 'a card without the boxes says nothing');

	$order = file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_true(strpos($order, "pg_order_opened_shipped_older(\$_POST, \$ship_mark['items'])") > strpos($order, 'pg_order_ship_mark_read($order_id, $ship_to_id)'), 'asked of what is read under the lock');
}

// A quantity Save refuses is refused by the mark too, on its own box.
function test_order_ship_mark_refuses_a_quantity_out_of_range()
{
	$items = array(array('id' => '9', 'quantity' => '60', 'shipped_quantity' => '0', 'show_shipped_quantity' => '0'));

	foreach (array('61', '2,5', 'x') as $quantity) {
		$typed = pg_order_opened_shipped_request(array(
			'order_item_id_9_shipped_quantity' => $quantity, 'order_item_id_9_shipped_quantity_was' => ''), $items);

		pg_assert_same('order_item_id_9_shipped_quantity', $typed['field'], $quantity);
		pg_assert_true($typed['error'] !== '');
	}
}

// The screens: the card's button and its post branch through update_order(),
// the hidden default button, and the bulk question read from the one status.
// Two people marking one shipment in the same second each found it unmarked,
// and the customer got the shipping e-mail once for each of them.
function test_order_ship_mark_is_checked_and_written_under_one_lock()
{
	pg_assert_same(pg_order_ship_mark_lock_name('shop', 12), pg_order_ship_mark_lock_name('shop', 12));
	pg_assert_true(pg_order_ship_mark_lock_name('shop', 12) !== pg_order_ship_mark_lock_name('shop', 13), 'one lock for each order');
	pg_assert_true(pg_order_ship_mark_lock_name('shop', 12) !== pg_order_ship_mark_lock_name('other', 12), 'names belong to the whole server');
	pg_assert_true(strlen(pg_order_ship_mark_lock_name(str_repeat('d', 64), PHP_INT_MAX)) <= 64);

	foreach (array(
		'/view_order.php' => array("get_field_value('submit_mark_shipped') !== ''", 'pg_order_ship_mark_read(', 'update_order(array('),
		'/edit_orders.php' => array("case 'mark_shipped':", 'SELECT id, order_number, status, last_modified_timestamp FROM orders', 'update_order(array('),
		'/includes/workspace/change_order_ship.php' => array('function ws_order_ship_write(', 'ws_order_ship_check(', 'update_order(array('),
	) as $file => $marks) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . $file);
		$source = substr($source, (int) strpos($source, $marks[0]));
		$lock = strpos($source, 'pg_order_ship_mark_lock(');

		pg_assert_true($lock !== false, $file . ' takes the lock');
		pg_assert_true($lock < strpos($source, $marks[1]), $file . ' reads after the lock');
		pg_assert_true(strpos($source, $marks[2]) < strrpos($source, 'pg_order_ship_mark_unlock('), $file . ' lets it go after the write');
	}
}

function test_order_ship_mark_screens()
{
	$order = file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_contains('name="submit_mark_shipped"', $order);
	pg_assert_contains("get_field_value('submit_mark_shipped')", $order);
	pg_assert_contains('pg_order_ship_mark_read($order_id, $ship_to_id)', $order);
	pg_assert_contains("update_order(array('order' => array('id' => \$order_id, 'recipients' => array(\$ship_mark_request))))", $order);
	pg_assert_contains('<button type="submit" class="d-none" tabindex="-1" aria-hidden="true"></button>', $order);
	pg_assert_contains('pg_order_opened_tracking_request($_POST, $ship_to_id,', $order);
	pg_assert_contains("pg_order_opened_shipped_request(\$_POST, \$ship_mark['items'])", $order);

	// The mark is offered by the address's own told parcels, so marking one
	// address (or a label bought for it) leaves the others offered.
	$fn = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

	pg_assert_contains('pg_order_ship_mark_rows_told($read[\'parcels\'][$ship_to_id] ?? array())', $fn);

	// The bulk action skips only an order whose customer was told.
	$bulk = file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php');

	pg_assert_contains('pg_order_ship_mark_has_told($order_id)', $bulk);
	pg_assert_false(strpos($bulk, '_order_has_shipped($order_id), $left)') !== false);

	$orders = file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');

	pg_assert_contains('$mark_shipped_mail = pg_order_shipped_mail_status();', $orders);
	pg_assert_contains('data-confirm-link-href="\' . h(pg_mail_setup_door(\'order_shipped\', $user)) . \'"', $orders);

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains("el.attr('data-confirm-link-href')", $js);
}

// An address that already sent something says so on Pack: by the numbers the
// customer was told of, or by its lines when it was marked without a number.
// A label bought before the box is packed is no parcel that left.
function test_order_sent_already()
{
	$open = array(array('quantity' => 2, 'shipped_quantity' => 0));
	$full = array(array('quantity' => 2, 'shipped_quantity' => 2));

	pg_assert_same(null, pg_order_sent_already(array(), $open));
	pg_assert_same(null, pg_order_sent_already(array(), array()), 'no lines is not all lines');
	pg_assert_same(null, pg_order_sent_already(array(array('number' => 'LBL1', 'source' => 'carrier')), $open), 'label first, box after');
	pg_assert_same(array('numbers' => array('TRK1'), 'full' => false), pg_order_sent_already(array(array('number' => 'TRK1', 'source' => '')), $open));
	pg_assert_same(array('numbers' => array(), 'full' => true), pg_order_sent_already(array(), $full));
}

function test_order_sent_already_html()
{
	pg_assert_same('', pg_order_sent_already_html(null));

	$html = pg_order_sent_already_html(array('numbers' => array('TRK<1>', 'TRK2'), 'full' => false));

	pg_assert_contains('TRK&lt;1&gt;, TRK2', $html);
	pg_assert_contains(h(lang('A parcel of this order was already sent')), $html);
	pg_assert_contains(h(lang('This order was already sent')), pg_order_sent_already_html(array('numbers' => array(), 'full' => true)));
	pg_assert_contains('pg_order_sent_already_html(', file_get_contents(PG_FUNCTIONS_DIR . '/pack.php'));
}

// An import reads an address's numbers and writes the list back whole: it and
// the API's shipment take the order's lock, or a number recorded meanwhile is
// dropped.
function test_order_ship_mark_lock_holds_import_and_api()
{
	foreach (array(
		'/includes/fn/shipping_import.php' => array('function pg_shipping_import_order(', 'pg_shipping_import_order_write($order', 'pg_shipment_rows($recipient['),
		'/includes/api/resources/orders.php' => array('function api_orders_ship($params)', 'update_order(array(', 'update_order(array('),
	) as $file => $marks) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . $file);
		$source = substr($source, (int) strpos($source, $marks[0]));
		$lock = strpos($source, 'pg_order_ship_mark_lock(');
		$unlock = strpos($source, 'pg_order_ship_mark_unlock(');

		pg_assert_true($lock !== false && $unlock !== false, $file . ' takes the lock and lets it go');
		pg_assert_true($lock < strpos($source, $marks[1]) && strpos($source, $marks[1]) < $unlock, $file . ' writes under the lock');
		pg_assert_true($lock < strpos($source, $marks[2]), $file . ' reads the numbers after the lock');
	}
}

// Whether a reported shipment tells the store something it did not have: only
// then is the customer mailed (POST /orders/{id}/shipment with notify).
function test_order_ship_report_new()
{
	$stored = array(array('number' => 'A1', 'source' => 'api', 'carrier' => 'aras'));

	pg_assert_false(pg_order_ship_report_new(array('A1'), $stored, false, false), 'the same call again');
	pg_assert_false(pg_order_ship_report_new(array('a 1'), $stored, false, false), 'the same number spelled another way');
	pg_assert_false(pg_order_ship_report_new(array(array('number' => 'A1', 'carrier' => 'Aras')), $stored, false, false));
	pg_assert_false(pg_order_ship_report_new(array('A1'), $stored, true, true),
		'lines counted late, or another date, are no news of a parcel the customer knows');
	pg_assert_false(pg_order_ship_report_new(array(), $stored, false, true));

	pg_assert_true(pg_order_ship_report_new(array('A1', 'B2'), $stored, false, false));
	pg_assert_true(pg_order_ship_report_new(array(array('number' => 'A1', 'carrier' => 'ptt')), $stored, false, false));
	pg_assert_true(pg_order_ship_report_new(array('A1'), array(), false, false));
}

// A bought label was never told: the call that says its box left is the news,
// the one after it is not.
function test_order_ship_report_new_label()
{
	$label = array(array('number' => 'L1', 'source' => 'carrier', 'carrier' => 'ptt'));

	pg_assert_true(pg_order_ship_report_new(array('L1'), $label, true, false));
	pg_assert_false(pg_order_ship_report_new(array('L1'), $label, false, false));
}

// No number at all: the address's own data is what can be new.
function test_order_ship_report_new_without_numbers()
{
	pg_assert_true(pg_order_ship_report_new(array(), array(), false, true));
	pg_assert_false(pg_order_ship_report_new(array(), array(), false, false));
}

// Before the parcel columns no carrier is kept, so none can differ.
function test_order_ship_report_new_before_the_parcel_columns()
{
	$stored = array(array('number' => 'A1', 'source' => '', 'carrier' => null));

	pg_assert_false(pg_order_ship_report_new(array(array('number' => 'A1', 'carrier' => 'ptt')), $stored, false, false));
}

// update_order() takes the lock its callers may hold already: only the last
// unlock may let another request in.
function test_order_ship_mark_lock_taken_twice()
{
	$held = array();

	pg_assert_true(pg_order_ship_mark_lock_step($held, 'a', 1), 'the first asks the server');
	pg_assert_false(pg_order_ship_mark_lock_step($held, 'a', 1), 'the second is inside');
	pg_assert_true(pg_order_ship_mark_lock_step($held, 'b', 1), 'another order');
	pg_assert_false(pg_order_ship_mark_lock_step($held, 'a', -1), 'the inner one gives nothing back');
	pg_assert_true(pg_order_ship_mark_lock_step($held, 'a', -1), 'the outer one does');
	pg_assert_same(array('b' => 1), $held);
	pg_assert_true(pg_order_ship_mark_lock_step($held, 'a', -1), 'one that was never taken is the server\'s to answer');
}

function test_order_ship_report_with_hyphens_is_no_news()
{
	$stored = array(array('number' => 'AB123456785GB', 'source' => 'csv', 'carrier' => 'royalmail'));

	pg_assert_false(pg_order_ship_report_new(array('AB-123 456-785 GB'), $stored, true, false));
	pg_assert_true(pg_order_ship_report_new(array('AB-123 456-786 GB'), $stored, true, false));
}

// An address marked shipped with no new number is told to the flows alone,
// while the save lets the customer be told, as the shipping e-mail is. A
// number is announced to everybody instead: a save with both, and a number
// entered later on an address already marked, are that one announcement.
function test_order_ship_flows_only()
{
	pg_assert_true(pg_order_ship_flows_only(array('id' => 11, 'shipped' => true), true), 'the mark alone');
	pg_assert_false(pg_order_ship_flows_only(array('id' => 11, 'shipped' => true), false), 'the customer is not to be told');
	pg_assert_false(pg_order_ship_flows_only(array('id' => 11, 'shipped' => true, 'new_tracking_number' => true), true), 'a number and the mark, or a later number: once, to everybody');
	pg_assert_false(pg_order_ship_flows_only(array('id' => 11), true), 'an address this save did not ship');
	pg_assert_false(pg_order_ship_flows_only(array('id' => 11, 'shipped' => false), true), 'a caller that says it is not shipped');
}

// The webhooks, the texts and the WhatsApp messages stay behind the number.
function test_order_ship_flows_only_is_not_announced()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php'));
	$start = strpos($source, 'if ($flows_only) {');
	$record = strpos($source, "pg_event_record('order.shipped'", (int) $start);
	$next = strpos($source, 'continue;', (int) $start);
	$announce = strpos($source, "pg_announce('order.shipped'");

	pg_assert_true(($start !== false) && ($start < $record) && ($record < $next) && ($next < $announce), 'recorded for the flows, then the next address');
}

// View Order reads the order once for all of its addresses: every address is
// answered as when it is read alone, as the mark that is written reads it.
function test_order_ship_marks_read_once_answer_as_read_alone()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$out = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_ship_marks_run.php')), true);
	pg_assert_true(is_array($out), 'the run answers');

	pg_assert_same(array(), $out['differ'], 'orders whose answers differ');

	foreach ($out['seen'] as $state => $times) {
		pg_assert_true($times > 10, $state . ' came up');
	}

	pg_assert_true(min($out['told']) > 10 && (count($out['told']) === 4), 'nothing, on_road, returned and unsent came up');
	pg_assert_same(array('own' => array(false), 'none' => array(true)), $out['other'], 'an address of another order has no mark');
	pg_assert_same(null, $out['no order'], 'no such order');
	pg_assert_true($out['statements']['once'] * 2 < $out['statements']['each'], 'less than half the statements');

	$order = file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_contains('pg_order_ship_mark_read($id, $ship_to_id, $ship_marks_read)', $order);
	pg_assert_contains('pg_delivery_told_card($id, $ship_to_id, $status, $delivery_read)', $order);
}
