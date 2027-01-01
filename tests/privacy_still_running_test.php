<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A retention rule leaves alone what still runs, and takes it once it has
 * ended (includes/fn/privacy_still_running.php). The queries run over SQLite
 * (helpers/privacy_still_running_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');

/**
 * @param array $in tables, ask (name => array(function, arguments)) and what
 *                  the stand-ins answer
 * @return array name => answer
 */
function _privacy_still_running(array $in)
{
	$file = tempnam(sys_get_temp_dir(), 'pg_runs_');
	file_put_contents($file, json_encode($in));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_still_running_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return (array) $out;
}

/**
 * A question for each order: what of it still runs, by order id.
 *
 * @param int[] $ids
 * @param int   $now
 * @return array
 */
function _privacy_still_running_orders(array $ids, $now)
{
	$ask = array();

	foreach ($ids as $id) {
		$ask['o' . $id] = array('pg_privacy_running_orders', array(array($id), $now));
	}

	return $ask;
}

function test_privacy_running_order_of_an_event_ahead()
{
	$now = strtotime('2027-01-02 01:00:00');
	$orders = array();
	$lines = array();

	// An event ahead with a ticket, without one, with a void one, given back,
	// of a cancelled order; an event that is over; a series under way; a
	// deleted event; a line saved for later.
	foreach (array(1 => array(5), 2 => array(5), 3 => array(5), 4 => array(5, array('given_back' => 1)), 5 => array(5), 6 => array(6), 7 => array(7), 8 => array(99), 9 => array(5, array('saved_for_later' => 1))) as $id => $of) {
		$orders[] = array('id' => $id, 'status' => ($id === 5) ? 'cancelled' : 'complete', 'type' => '', 'order_date' => $now - 400 * 86400);
		$lines[] = array('id' => $id * 10, 'order_id' => $id, 'calendar_event_id' => $of[0]) + ($of[1] ?? array());
	}

	$out = _privacy_still_running(array(
		'tables' => array('orders' => $orders, 'order_items' => $lines, 'event_tickets' => array(array('id' => 1, 'order_item_id' => 10, 'state' => 'valid'), array('id' => 2, 'order_item_id' => 30, 'state' => 'void'))),
		'events' => array(5 => array('2027-03-10 22:00:00'), 6 => array('2026-03-10 22:00:00'), 7 => array('2026-03-10 22:00:00', '2026-04-10 22:00:00', '2027-02-10 22:00:00')),
		'series' => array(7 => array(0, 1, 2)),
		'ask'    => _privacy_still_running_orders(range(1, 9), $now),
	));
	$held = array_keys(array_filter(array_map(function ($one) { return $one['event']; }, $out)));
	pg_assert_same(array('o1', 'o2', 'o7'), $held, 'the orders of an event still to come, and of a series until its last date');
}

function test_privacy_running_order_of_goods_to_come()
{
	$now = strtotime('2027-01-02 01:00:00');
	$order = function ($id) use ($now) {
		return array('id' => $id, 'status' => 'complete', 'type' => '', 'order_date' => $now - 400 * 86400);
	};
	$unknown = array('ordered' => 1, 'refunded' => 0, 'sent' => 0, 'to_send' => 0, 'known' => false);
	$out = _privacy_still_running(array(
		'tables' => array(
			'orders'      => array_map($order, range(1, 8)),
			'products'    => array(array('id' => 1, 'preorder_date' => '2027-06-01'), array('id' => 2, 'preorder_date' => '2026-02-01')),
			'order_items' => array(
				array('id' => 20, 'order_id' => 2, 'ship_to_id' => 2, 'product_id' => 1, 'preorder_date' => '2026-11-01'),
				array('id' => 30, 'order_id' => 3, 'ship_to_id' => 3, 'product_id' => 1, 'preorder_date' => '2026-11-01'),
				array('id' => 40, 'order_id' => 4, 'ship_to_id' => 4, 'product_id' => 2, 'preorder_date' => '2026-02-01'),
				array('id' => 50, 'order_id' => 5, 'ship_to_id' => 0, 'product_id' => 1, 'preorder_date' => '2027-06-01'),
				array('id' => 60, 'order_id' => 6, 'ship_to_id' => 0, 'product_id' => 1, 'preorder_date' => '2027-06-01', 'access_from' => '2026-12-01'),
			),
			'order_item_proofs' => array(array('id' => 1, 'order_id' => 7, 'updated_at' => $now - 20 * 86400), array('id' => 2, 'order_id' => 8, 'updated_at' => $now - 300 * 86400)),
		),
		'waiting_orders' => array(1),
		'units'          => array(2 => array(20 => $unknown), 3 => array(30 => array('sent' => 1, 'known' => true) + $unknown), 4 => array(40 => $unknown)),
		'ask'            => _privacy_still_running_orders(range(1, 8), $now),
	));
	$held = array_keys(array_filter(array_map(function ($one) { return $one['to_send']; }, $out)));
	pg_assert_same(array('o1', 'o2', 'o5', 'o7'), $held, 'goods still to send, a pre-order older than a year whose product is not out, access that has not opened, a proof being agreed');
}

function test_privacy_running_order_in_its_return_period()
{
	$now = strtotime('2027-01-02 01:00:00');
	$orders = array();

	foreach (array(1 => 366, 2 => 365, 3 => 366, 4 => null) as $id => $days) {
		$orders[] = array('id' => $id, 'status' => 'complete', 'type' => '', 'order_date' => $now - (($id === 3) ? 900 : 370) * 86400, 'return_period_days' => $days);
	}

	$out = _privacy_still_running(array(
		'tables'     => array('orders' => $orders, 'ship_tos' => array_map(function ($id) { return array('id' => $id * 10, 'order_id' => $id); }, range(1, 4))),
		'returnable' => array(10, 30, 40),
		'ask'        => _privacy_still_running_orders(range(1, 4), $now),
	));
	pg_assert_same(array('o1' => 1, 'o2' => 0, 'o3' => 0, 'o4' => 0), array_map(function ($one) { return $one['return_period']; }, $out), 'the period the order was sold under is asked, of an order young enough for it');
}

function test_privacy_running_orders_hold_both_rules()
{
	foreach (array('event' => 'Event still to come', 'to_send' => 'Goods or access still to come', 'return_period' => 'Return period still open') as $reason => $words) {
		pg_assert_same($reason, pg_privacy_rule_skip_reason(array($reason => 1)), $reason . ' holds the rule back');
		pg_assert_same(lang($words), pg_privacy_rules_labels()['skips'][$reason] ?? null, 'under its own words');
	}

	$one = pg_test_function_source('pg_privacy_rule_one');
	$asks = strpos($one, "pg_privacy_running_orders(\$asked['order_ids'], \$now)");
	pg_assert_true(($asks !== false) && ($asks < strpos($one, 'pg_privacy_rule_skip_reason($facts);', $asks)), 'asked of all orders of a passive contact before the rule decides');
	pg_assert_contains('pg_privacy_running_orders($order_ids, $now)', pg_test_function_source('pg_privacy_order_facts'), 'and of the order alone by the orders rule');
}

function test_privacy_running_rights_of_a_person()
{
	$now = strtotime('2027-01-02 01:00:00');
	$contact = function (array $row) {
		return array('contacts' => array($row + array('member_id' => '', 'expiration_date' => '0000-00-00', 'affiliate_code' => '')));
	};
	$ask = function (array $row, $user = 0) use ($contact, $now) {
		return array('pg_privacy_running_rights', array($contact($row), array('user_ids' => $user ? array($user) : array()), $now));
	};
	$out = _privacy_still_running(array(
		'tables' => array(
			'user'        => array(array('user_id' => 1, 'user_reward_points' => 700), array('user_id' => 2), array('user_id' => 3), array('user_id' => 4, 'user_reward_points' => 700, 'user_disabled_at' => 5)),
			'aclfolder'   => array(array('aclfolder_user' => 2, 'aclfolder_rights' => 1, 'expiration_date' => '2029-01-01'), array('aclfolder_user' => 3, 'aclfolder_rights' => 1, 'expiration_date' => '2027-01-01'), array('aclfolder_user' => 4, 'aclfolder_rights' => 1, 'expiration_date' => '0000-00-00')),
			'commissions' => array(
				array('id' => 1, 'affiliate_code' => 'OWED', 'status' => 'payable', 'amount' => 100),
				array('id' => 2, 'affiliate_code' => 'PAID', 'status' => 'paid', 'amount' => 100),
				array('id' => 3, 'affiliate_code' => 'DONE', 'status' => 'paid', 'amount' => 100, 'recurring_commission_profile_id' => 2),
			),
			'recurring_commission_profiles' => array(
				array('id' => 1, 'affiliate_code' => 'EARNS', 'enabled' => 1, 'number_of_commissions' => 0),
				array('id' => 2, 'affiliate_code' => 'DONE', 'enabled' => 1, 'number_of_commissions' => 1),
				array('id' => 3, 'affiliate_code' => 'OFF', 'enabled' => 0),
			),
		),
		'ask' => array(
			'nobody'      => $ask(array()),
			'for life'    => $ask(array('member_id' => 'M1')),
			'last day'    => $ask(array('member_id' => 'M1', 'expiration_date' => '2027-01-02')),
			'ended'       => $ask(array('member_id' => 'M1', 'expiration_date' => '2027-01-01')),
			'points'      => $ask(array(), 1),
			'course'      => $ask(array(), 2),
			'course over' => $ask(array(), 3),
			'disabled'    => $ask(array(), 4),
			'owed'        => $ask(array('affiliate_code' => 'OWED')),
			'paid'        => $ask(array('affiliate_code' => 'PAID')),
			'earns'       => $ask(array('affiliate_code' => 'EARNS')),
			'all made'    => $ask(array('affiliate_code' => 'DONE')),
			'profile off' => $ask(array('affiliate_code' => 'OFF')),
		),
	));
	$held = array_map(function ($one) { return implode(',', array_keys(array_filter($one))); }, $out);
	pg_assert_same(array('nobody' => '', 'for life' => 'access', 'last day' => 'access', 'ended' => '', 'points' => 'points', 'course' => 'access', 'course over' => '', 'disabled' => '',
		'owed' => 'commission', 'paid' => '', 'earns' => 'commission', 'all made' => '', 'profile off' => ''), $held, 'what a person would lose holds the rule back, until it ends');

	foreach (array('access' => 'Membership or access still running', 'points' => 'Reward points', 'commission' => 'Commission not paid yet or still earned') as $reason => $words) {
		pg_assert_same(lang($words), pg_privacy_rules_labels()['skips'][$reason] ?? null, $reason . ' under its own words');
	}

	pg_assert_contains("pg_privacy_running_rights(\$found, \$person, \$now)
            + pg_privacy_running_consent(\$person) + pg_privacy_running_waits(\$person, \$now) + pg_privacy_running_records(\$person['form_ids'])", str_replace("\r\n", "\n", pg_test_function_source('pg_privacy_rule_one')), 'asked of a passive contact');
}

function test_privacy_running_waits_of_a_person()
{
	$now = strtotime('2027-01-02 01:00:00');
	$ask = function ($name, $contact = 0) use ($now) {
		return array('pg_privacy_running_waits', array(array('contact_ids' => $contact ? array($contact) : array(), 'user_ids' => array(), 'emails' => array($name . '@people.example')), $now));
	};
	$at = function ($name) {
		return $name . '@people.example';
	};
	$out = _privacy_still_running(array(
		'tables' => array(
			'cart_quotes'        => array(array('id' => 1, 'contact_id' => 1, 'status' => 'open', 'valid_until' => $now + 5), array('id' => 2, 'contact_id' => 2, 'status' => 'open', 'valid_until' => $now - 5), array('id' => 3, 'contact_id' => 3, 'status' => 'ordered', 'valid_until' => $now + 5), array('id' => 4, 'contact_id' => 4, 'status' => 'open', 'valid_until' => 0)),
			'ws_approvals'       => array(array('id' => 1, 'outcome' => 'open'), array('id' => 2, 'outcome' => 'approved')),
			'ws_approval_guests' => array(array('id' => 1, 'approval_id' => 1, 'email' => $at('asked'), 'decision' => 'pending', 'expires_at' => $now + 5), array('id' => 2, 'approval_id' => 1, 'email' => $at('answered'), 'decision' => 'approved', 'expires_at' => $now + 5), array('id' => 3, 'approval_id' => 2, 'email' => $at('settled'), 'decision' => 'pending', 'expires_at' => $now + 5), array('id' => 4, 'approval_id' => 1, 'email' => $at('late'), 'decision' => 'pending', 'expires_at' => $now - 5)),
			'stock_notify'       => array(array('id' => 1, 'email_address' => $at('waits'), 'calendar_event_id' => 5), array('id' => 2, 'email_address' => $at('past'), 'calendar_event_id' => 6), array('id' => 3, 'email_address' => $at('told'), 'calendar_event_id' => 5, 'sent_at' => 9), array('id' => 4, 'email_address' => $at('product'))),
			'application_programs'  => array(array('id' => 1, 'status' => 2), array('id' => 2, 'status' => 0)),
			'application_reviewers' => array(array('id' => 1, 'program_id' => 1, 'email' => $at('juror')), array('id' => 2, 'program_id' => 1, 'email' => $at('donejuror')), array('id' => 3, 'program_id' => 1, 'email' => $at('exjuror'), 'revoked_at' => 9), array('id' => 4, 'program_id' => 1, 'email' => $at('latejuror'))),
			'application_reviews'   => array(array('id' => 1, 'reviewer_id' => 1, 'status' => 1, 'assigned_at' => $now - 86400), array('id' => 4, 'reviewer_id' => 4, 'status' => 0, 'assigned_at' => $now - 800 * 86400), array('id' => 2, 'reviewer_id' => 2, 'status' => 2, 'assigned_at' => $now), array('id' => 3, 'reviewer_id' => 3, 'status' => 0)),
		),
		'events' => array(5 => array('2027-03-10 22:00:00'), 6 => array('2026-03-10 22:00:00')),
		'ask'    => array(
			'quote' => $ask('q', 1), 'quote ended' => $ask('q', 2), 'quote ordered' => $ask('q', 3), 'quote without an end' => $ask('q', 4),
			'asked' => $ask('asked'), 'answered' => $ask('answered'), 'settled' => $ask('settled'), 'late' => $ask('late'),
			'waits' => $ask('waits'), 'past' => $ask('past'), 'told' => $ask('told'), 'product' => $ask('product'),
			'juror' => $ask('juror'), 'done juror' => $ask('donejuror'), 'removed juror' => $ask('exjuror'), 'a juror who never came' => $ask('latejuror'),
		),
	));
	pg_assert_same(array('quote', 'asked', 'waits', 'juror'), array_keys(array_filter(array_map(function ($one) { return $one['waiting']; }, $out))), 'what waits for the person, until its own end');
	pg_assert_same(lang('Quote, approval, review or waiting list still open'), pg_privacy_rules_labels()['skips']['waiting'] ?? null, 'under its own words');
}

function test_privacy_passive_contact_reads_what_the_team_does_for_them()
{
	$checks = array();

	foreach (pg_privacy_rule_activity_checks(array('contact_ids' => array(7), 'user_ids' => array(9), 'emails' => array('a@example.com'))) as $check) {
		$checks[$check[0] . '.' . $check[1]] = $check[2];
	}

	foreach (array('ws_mail_conversations.last_out_at', 'ws_channels.last_message_at', 'ws_personal_plans.starts_at', 'cart_quotes.created_at') as $key) {
		pg_assert_contains('`contact_id` IN (7)', $checks[$key] ?? '', $key);
	}

	pg_assert_contains('`user_id` IN (9)', $checks['stock_notify.created_at'] ?? '', 'a wait for a product or a place');
}

function test_privacy_running_form_answered_changed_or_judged()
{
	$now = strtotime('2027-01-02 01:00:00');
	$cutoff = $now - 365 * 86400;
	$ask = function ($id, $stays = false) use ($cutoff, $now) {
		return array('pg_privacy_running_form', array($id, $cutoff, $now, $stays));
	};
	$old = $now - 900 * 86400;
	$out = _privacy_still_running(array(
		'tables' => array(
			'forms'    => array_map(function ($id) use ($old, $now) { return array('id' => $id, 'page_id' => 50, 'last_modified_timestamp' => ($id === 2) ? $now - 86400 : $old); }, range(1, 8)),
			'comments' => array(array('id' => 1, 'item_id' => 3, 'item_type' => 'submitted_form', 'created_timestamp' => $now - 86400), array('id' => 2, 'item_id' => 1, 'item_type' => 'submitted_form', 'created_timestamp' => $old), array('id' => 3, 'item_id' => 1, 'item_type' => 'product', 'created_timestamp' => $now)),
			'application_programs' => array(array('id' => 1, 'status' => 1), array('id' => 2, 'status' => 2, 'closes_at' => $old)),
			'application_entries'  => array(array('id' => 1, 'program_id' => 1, 'form_id' => 4), array('id' => 2, 'program_id' => 1, 'form_id' => 5, 'decision' => 1), array('id' => 3, 'program_id' => 2, 'form_id' => 6), array('id' => 4, 'program_id' => 2, 'form_id' => 7)),
			'application_reviews'  => array(array('id' => 1, 'entry_id' => 4, 'assigned_at' => $now - 86400)),
		),
		'ask' => array('old' => $ask(1), 'changed' => $ask(2), 'answered' => $ask(3), 'stays with its answers' => $ask(3, true), 'judged' => $ask(4), 'decided' => $ask(5), 'forgotten' => $ask(6), 'given to a juror' => $ask(7), 'gone' => $ask(99)),
	));
	$held = array_map(function ($one) { return implode(',', array_keys(array_filter($one))); }, $out);
	pg_assert_same(array('old' => '', 'changed' => 'active', 'answered' => 'active', 'stays with its answers' => '', 'judged' => 'judged', 'decided' => '', 'forgotten' => '', 'given to a juror' => 'judged', 'gone' => ''), $held, 'a submission somebody still works on');
}

function test_privacy_running_record_of_the_team_on_the_site()
{
	$now = strtotime('2027-01-02 01:00:00');
	$pages = array(51 => 'a public list', 52 => 'a private list', 53 => 'each visitor their own', 54 => 'a public record page', 55 => 'a page only the sender opens', 56 => 'no page', 57 => 'a classic list', 58 => 'a list in the bin');
	$ask = array('a member\'s, listed' => array('pg_privacy_running_form', array(900, $now, $now, false)), 'a member\'s, off the list' => array('pg_privacy_running_form', array(901, $now, $now, false)),
		'a member\'s, on no page' => array('pg_privacy_running_form', array(902, $now, $now, false)), 'the team\'s, off the list' => array('pg_privacy_running_form', array(903, $now, $now, false)));
	$forms = array(array('id' => 900, 'page_id' => 51), array('id' => 901, 'page_id' => 51), array('id' => 902, 'page_id' => 56), array('id' => 903, 'page_id' => 51));
	$ask['a sender'] = array('pg_privacy_running_records', array(array(901, 900)));
	$ask['a sender whose advert ended'] = array('pg_privacy_running_records', array(array(901, 902)));

	foreach ($pages as $page => $name) {
		$forms[] = array('id' => $page, 'page_id' => $page);
		$ask[$name] = array('pg_privacy_running_form', array($page, $now, $now, false));
	}

	$out = _privacy_still_running(array(
		'tables' => array(
			'forms' => $forms,
			'page'  => array(array('page_id' => 1, 'page_folder' => 1), array('page_id' => 2, 'page_folder' => 7), array('page_id' => 3, 'page_folder' => 9)),
			'form_list_view_pages' => array(array('page_id' => 1, 'custom_form_page_id' => 57, 'collection' => 'a'), array('page_id' => 1, 'custom_form_page_id' => 55, 'collection' => 'a', 'viewer_filter' => 1)),
		),
		'team'    => array_merge(array_keys($pages), array(903)),
		'off'     => array(901, 903),
		'widgets' => array(array('page_id' => 1, 'cfg' => array('form' => 51)), array('page_id' => 2, 'cfg' => array('form' => 52)), array('page_id' => 1, 'cfg' => array('form' => 53, 'viewer_filter' => 1)), array('page_id' => 3, 'cfg' => array('form' => 58))),
		'views'   => array(54 => array(array('page_id' => 4)), 55 => array(array('page_id' => 5))),
		'threads' => array(4 => array('public' => true, 'form_page_id' => 54), 5 => array('public' => false, 'form_page_id' => 55)),
		'ask'     => $ask,
	));
	pg_assert_same(array('a member\'s, listed', 'the team\'s, off the list', 'a sender', 'a public list', 'a public record page', 'a classic list'), array_keys(array_filter(array_map(function ($one) { return $one['shown']; }, $out))), 'a record the site lists is kept, whoever wrote it, until it is off the list');

	foreach (array('judged' => 'Application still being judged', 'shown' => 'Shown on the site, or written by the team for it') as $reason => $words) {
		pg_assert_same(lang($words), pg_privacy_rules_labels()['skips'][$reason] ?? null, $reason . ' under its own words');
	}
}

function test_privacy_running_form_is_asked_with_its_own_period()
{
	$now = mktime(1, 0, 0, 1, 2, 2027);
	pg_assert_same(pg_privacy_retention_cutoff(5, $now), pg_privacy_rule_form_cutoff(array(50 => 5, 51 => 0), 50, 123, $now), 'the form\'s own years');
	pg_assert_same(123, pg_privacy_rule_form_cutoff(array(50 => 5, 51 => 0), 51, 123, $now), 'none of its own');
	pg_assert_contains('pg_privacy_running_form($id, pg_privacy_rule_form_cutoff(', pg_test_function_source('pg_privacy_rule_one'), 'asked before the rule decides');
}

function test_privacy_running_consent_keeps_and_lets_go()
{
	$contacts = array();
	$ask = array();
	$names = array(1 => 'on a list', 2 => 'left the list', 3 => 'in a plain group, never asked', 4 => 'own yes, no group', 5 => 'own yes, then no', 6 => 'on a list, no in IYS', 7 => 'on a list, mail stopped', 8 => 'yes by SMS', 9 => 'yes by SMS, no in IYS', 10 => 'not confirmed', 11 => 'list deleted', 12 => 'own yes, a new confirmation waits');

	foreach ($names as $id => $name) {
		$contacts[] = array('id' => $id, 'email_address' => 'p' . $id . '@people.example', 'mobile_phone' => '90532000000' . $id, 'opt_in' => in_array($id, array(5, 8, 9, 10), true) ? 0 : 1, 'iys_sms_status' => ($id === 9) ? 'refused' : '');
		$ask[$name] = array('pg_privacy_running_consent', array(array('contact_ids' => array($id))));
	}

	$line = function ($contact, $status, $at, $channel = 'email') {
		return array('contact_id' => $contact, 'channel' => $channel, 'purpose' => 'marketing', 'status' => $status, 'source' => 'form', 'created_at' => $at);
	};
	$out = _privacy_still_running(array(
		'tables'  => array(
			'contacts'       => $contacts,
			'contact_groups' => array(array('id' => 1, 'email_subscription' => 1), array('id' => 2, 'email_subscription' => 0)),
			'contacts_contact_groups_xref' => array_map(function ($id) { return array('contact_id' => $id, 'contact_group_id' => ($id === 3) ? 2 : (($id === 11) ? 99 : 1)); }, array(1, 2, 3, 6, 7, 10, 11)),
			'opt_in'         => array(array('contact_id' => 1, 'contact_group_id' => 1, 'opt_in' => 1), array('contact_id' => 2, 'contact_group_id' => 1, 'opt_in' => 0)),
			'consent_log'    => array($line(4, 'granted', 5), $line(5, 'granted', 5), $line(5, 'refused', 9), $line(8, 'granted', 5, 'sms'), $line(9, 'granted', 5, 'sms'), $line(10, 'pending', 5), $line(12, 'granted', 5), $line(12, 'pending', 9)),
		),
		'iys'     => array('p6@people.example'),
		'blocked' => array('p7@people.example'),
		'ask'     => $ask,
	));
	pg_assert_same(array('on a list', 'own yes, no group', 'yes by SMS', 'own yes, a new confirmation waits'), array_keys(array_filter(array_map(function ($one) { return $one['consent']; }, $out))), 'the consent keeps the person, not a name in a list nor a box nobody asked about');
	pg_assert_same(lang('Newsletter or marketing consent in force'), pg_privacy_rules_labels()['skips']['consent'] ?? null, 'under its own words');
}

function test_privacy_leaving_the_newsletter_is_no_activity()
{
	$now = strtotime('2027-01-02 01:00:00');
	$line = function ($contact, $at, $source, $status = 'refused') {
		return array('contact_id' => $contact, 'channel' => 'email', 'purpose' => 'marketing', 'status' => $status, 'source' => $source, 'created_at' => $at);
	};
	$day = $now - 86400;
	$out = _privacy_still_running(array(
		'tables' => array(
			'contacts'    => array_map(function ($id) use ($day, $now) { return array('id' => $id, 'timestamp' => ($id === 1) ? $now - 2000 * 86400 : $day); }, range(1, 6)),
			'consent_log' => array($line(2, $day + 2, 'unsubscribe'), $line(3, $day + 2, 'signup'), $line(4, $day + 2, 'unsubscribe', 'granted'), $line(5, $day - 400, 'unsubscribe')),
		),
		'ask'    => array('left' => array('db_values', array('SELECT id FROM contacts WHERE ' . preg_replace("/'(\\d{9,})'/", '$1', pg_privacy_rule_candidate_where('contacts', array('period' => 3), $now, array('left' => pg_privacy_consent_left_sql()))) . ' ORDER BY id'))),
	));
	pg_assert_same(array(1, 2), array_map('intval', $out['left']), 'who left by the link in a mail goes at the next run; a no at a sign-up, a yes and a later change are something they did');
	pg_assert_contains('pg_privacy_consent_end_sql()', pg_test_function_source('_pg_privacy_rule_active'), 'nor does the line of the consent log keep them');
}

function test_privacy_orders_rule_looks_at_the_order_alone()
{
	$now = strtotime('2027-01-02 01:00:00');
	$orders = array();

	// One buyer, an order every two months; old ones with something open.
	foreach (range(1, 12) as $n) {
		$orders[] = array('id' => $n, 'status' => 'complete', 'contact_id' => 7, 'order_date' => $now - $n * 61 * 86400, 'erp_invoice_id' => ($n === 10) ? 0 : 5, 'refund_status' => ($n === 9) ? 'failed' : '');
	}

	$in = array(
		'tables' => array('orders' => $orders, 'order_returns' => array(array('id' => 1, 'order_id' => 8, 'status' => 'requested'), array('id' => 2, 'order_id' => 7, 'status' => 'refunded')),
			'gift_cards' => array(array('id' => 1, 'order_id' => 12, 'balance' => 500, 'expiration_date' => '0000-00-00'))),
		'subscribed' => array(11),
		'ask'    => array('held' => array('pg_privacy_orders_held', array(range(1, 12), $now)), 'seventh' => array('pg_privacy_orders_held', array(array(7), $now))),
	);
	$out = _privacy_still_running($in);
	pg_assert_same(array(8 => 'open_return', 9 => 'refund', 10 => 'invoice', 11 => 'subscription', 12 => 'balance'), $out['held'], 'each by its own state, many asked at once');
	pg_assert_same(array(), $out['seventh'], 'an old order goes beside the buyer\'s open ones');

	$in['tables']['order_returns'][0]['status'] = 'refunded';
	$in['tables']['orders'][8]['refund_status'] = 'refunded';
	pg_assert_same(array(10, 11, 12), array_keys(_privacy_still_running($in)['held']), 'and the others once what held them has ended');

	$where = pg_privacy_rule_candidate_where('orders', array('period' => 1), $now, array('pending' => '(1 = 1)'));
	$in['ask'] = array('due' => array('db_values', array('SELECT id FROM orders WHERE ' . $where . ' ORDER BY id')));
	pg_assert_same(range(6, 12), array_map('intval', _privacy_still_running($in)['due']), 'only those whose term is over');
}

function test_privacy_marketplace_order_sent_in_parts()
{
	$now = strtotime('2027-01-02 01:00:00');
	$day = 86400;
	$tables = array_fill_keys(array('orders', 'ship_tos', 'order_items', 'marketplace_order_map', 'shipping_tracking_numbers'), array());
	$units = array();
	$names = array();
	$make = function ($name, $typed, $left, array $parcels, $line = array(), $ship = '0000-00-00', $status = 'complete') use (&$tables, &$units, &$names, $now, $day) {
		$id = count($names) + 1;
		$names[$id] = $name;
		$tables['orders'][] = array('id' => $id, 'status' => $status, 'order_date' => $now - 80 * $day, 'cancelled_at' => 0);
		$tables['ship_tos'][] = array('id' => $id, 'order_id' => $id, 'ship_date' => $ship, 'delivery_date' => '0000-00-00');
		$tables['order_items'][] = array('id' => $id * 10, 'order_id' => $id, 'ship_to_id' => $id, 'show_shipped_quantity' => $typed);
		$tables['marketplace_order_map'][] = array('id' => $id, 'account_id' => 1, 'order_id' => $id, 'lines_json' => json_encode(array($line)));
		$units[$id] = array($id * 10 => array('to_send' => $left));

		foreach ($parcels as $parcel) {
			$tables['shipping_tracking_numbers'][] = array('order_id' => $id, 'shipped_at' => $now - $parcel[0] * $day, 'delivered_at' => $parcel[1] ? $now - $parcel[1] * $day : 0);
		}
	};
	$make('a rest to send', 1, 2, array(array(60, 55)));
	$make('the last parcel came ten days ago', 1, 0, array(array(60, 55), array(12, 10)));
	$make('the last parcel came forty days ago', 1, 0, array(array(60, 55), array(44, 40)));
	$make('the last parcel is on its way', 1, 0, array(array(60, 55), array(5, 0)));
	$make('the rest was cancelled there', 1, 2, array(array(60, 55)), array('order_item_id' => 50, 'warned' => 2));
	$make('a part of the rest was cancelled there', 1, 2, array(array(60, 55)), array('order_item_id' => 60, 'warned' => 1));
	$make('the rest was cancelled, its line not known', 1, 2, array(array(60, 55)), array('unmatched' => 2));
	$make('shipped there without a number', 0, 1, array(), array(), date('Y-m-d', $now - 45 * $day));
	$make('not shipped yet', 0, 1, array());
	$make('no delivery recorded', 1, 0, array(array(60, 0), array(40, 0)));
	$tables['marketplace_accounts'] = array(array('id' => 1, 'provider' => 'amazon'));

	$lines = array();

	foreach ($tables['marketplace_order_map'] as $row) {
		$lines[$row['order_id']] = json_decode($row['lines_json'], true);
	}

	$has = array('map' => true, 'parcel_dates' => true, 'cancelled_at' => true);
	// SQLite compares a number with a quoted one as texts where no column is read.
	$where = preg_replace("/'(\\d{9,})'/", '$1', pg_privacy_rule_candidate_where('amazon_orders', array('period' => 30), $now, array('pending' => '(1 = 1)', 'amazon' => $has)));
	$out = _privacy_still_running(array('tables' => $tables, 'units' => $units, 'ask' => array(
		'rest' => array('pg_privacy_marketplace_rest', array($lines, $now)),
		'due'  => array('db_values', array('SELECT id FROM orders WHERE ' . $where . ' ORDER BY id')),
	)));
	$named = function (array $ids) use ($names) {
		return array_values(array_intersect_key($names, array_flip(array_map('intval', $ids))));
	};
	pg_assert_same(array('a rest to send', 'a part of the rest was cancelled there', 'not shipped yet'), $named($out['rest']), 'waits while there are goods to send');
	pg_assert_same(array('the last parcel came forty days ago', 'the rest was cancelled there', 'the rest was cancelled, its line not known', 'shipped there without a number', 'no delivery recorded'), $named(array_diff($out['due'], $out['rest'])), 'then goes thirty days after the last parcel came');
	pg_assert_contains("\$facts['to_send'] = count(pg_privacy_marketplace_rest(pg_privacy_marketplace_orders(array(\$id)), \$now));", pg_test_function_source('pg_privacy_rule_one'), 'asked before the rule decides');
}

function test_privacy_dry_run_says_whom_a_consent_and_a_membership_keep()
{
	$labels = pg_privacy_rules_labels();
	$dry = array('total' => 900, 'counts' => array('checked' => 200, 'changed' => 190, 'skipped' => array('access' => 10)) + pg_privacy_rule_counts(), 'kept' => array('consent' => 41, 'lifetime' => 23));
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_centre.php');
	$texts = array_column(pg_privacy_centre_dry_run_effects($dry, $labels['skips'], array(), $labels['kept']), 'text');

	foreach (array('consent' => 41, 'lifetime' => 23) as $key => $count) {
		pg_assert_true(in_array(lang(array('string' => '{var:1}: {var:2}', 'vars' => array($labels['kept'][$key], (string) $count))), $texts, true), $key . ' is said for all the rule looks at');
	}

	$counts = pg_privacy_rule_counts_add(pg_privacy_rule_counts(), array('skip' => '', 'tables' => array('orders' => array('action' => 'anonymise', 'rows' => 480))), 480);
	pg_assert_same(array(480, 480, array('orders' => 480)), array($counts['checked'], $counts['changed'], $counts['anonymised']), 'orders counted together count each');
}
