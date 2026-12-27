<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Opening a record's own screen reads its bell rows for the person who
 * opened it (pg_notification_record_opened(), includes/fn/notification_records.php),
 * and the bell says what became of the e-mail campaign profiles.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/speculation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

// Rows as id => array(action, form_id, order_id, comment_id, product_id,
// target_user_id, reference_id); person 3 has read row 2.
function _bell_opened_db()
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, action TEXT, form_id TEXT, order_id TEXT, comment_id TEXT, product_id TEXT, target_user_id INT, reference_id INT, order_total TEXT, readed INT)');
	$db->exec('CREATE TABLE notification_reads (notification_id INT, user_id INT)');

	$rows = array(
		1  => array('new_order', '', '7', '', '', 0, 0),
		2  => array('oversold', '', '7', '', '', 0, 0),
		3  => array('order_return', '4', '7', '', '', 0, 0),
		4  => array('order_return', '', '7', '', '', 0, 0),
		5  => array('new_order', '', '8', '', '', 0, 0),
		6  => array('form_submited', '4', '', '', '', 0, 0),
		7  => array('booking_customer', '', '', '', '', 3, 7),
		8  => array('booking_customer', '', '', '', '', 9, 7),
		9  => array('order_return', null, '7', '', '', 0, 0),
		10 => array('order_return', '5', '7', '', '', 0, 0),
	);

	foreach ($rows as $id => $r) {
		$db->prepare("INSERT INTO notifications VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', ?)")
			->execute(array($id, $r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6], ($id === 1) ? 1 : 0));
	}

	$db->exec('INSERT INTO notification_reads VALUES (2, 3)');

	return $db;
}

function _bell_opened_ids($kind, $ids, $user_id, $reads = true, $targets = true)
{
	$sql = pg_notification_record_unread_sql(pg_notification_record_opened_where($kind, $ids), $user_id, $reads, $targets);
	$result = _bell_opened_db()->query($sql);
	pg_assert_true($result !== false, 'runs: ' . $sql);
	$found = $result ? array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN)) : array();
	sort($found);

	return $found;
}

// The order's screen reads the order's rows, never the rows of its returns;
// the return's screen reads that return's rows alone, not form 4's.
function test_bell_opened_order_and_return()
{
	pg_assert_same(array(1, 4, 9), _bell_opened_ids('order_id', 7, 3), 'order 7 for person 3, who read row 2');
	pg_assert_same(array(1, 2, 4, 9), _bell_opened_ids('order_id', 7, 5), 'person 5 has read none');
	pg_assert_same(array(3), _bell_opened_ids('return', 4, 3), 'return 4');
	pg_assert_same(array(6), _bell_opened_ids('form_id', '4', 3), 'submission 4');
	pg_assert_same(array(3, 10), _bell_opened_ids('return', array(4, 5), 3), 'two returns');
}

// A row addressed to a colleague is not read by the person who opened it.
function test_bell_opened_leaves_a_colleagues_row()
{
	pg_assert_same(array(7), _bell_opened_ids('booking', 7, 3), 'person 3');
	pg_assert_same(array(8), _bell_opened_ids('booking', 7, 9), 'person 9');
	pg_assert_same(array(), _bell_opened_ids('booking', 7, 5), 'person 5');
}

// Before the schema has read marks the shared flag answers.
function test_bell_opened_on_the_schema_before()
{
	pg_assert_same(array(2, 4, 9), _bell_opened_ids('order_id', 7, 3, false, false), 'row 1 carries the flag');
}

function test_bell_opened_unknown_kind_or_no_id()
{
	pg_assert_same('', pg_notification_record_opened_where('invoice', 4), 'unknown kind');
	pg_assert_same('', pg_notification_record_opened_where('return', 0), 'no return');
	pg_assert_same('', pg_notification_record_opened_where('order_id', array()), 'no order');
}

// Only a person who opens the screen: no save, no fetch ahead of a click, no
// operator signed in as somebody else.
function test_bell_opened_what_counts_as_opening()
{
	pg_assert_true(pg_notification_record_opening(array('REQUEST_METHOD' => 'GET'), false), 'a screen opened');
	pg_assert_false(pg_notification_record_opening(array('REQUEST_METHOD' => 'POST'), false), 'a save');
	pg_assert_false(pg_notification_record_opening(array('REQUEST_METHOD' => 'HEAD'), false), 'a HEAD request');
	pg_assert_false(pg_notification_record_opening(array(), false), 'the command line');
	pg_assert_false(pg_notification_record_opening(array('REQUEST_METHOD' => 'GET', 'HTTP_SEC_PURPOSE' => 'prefetch;prerender'), false), 'prerendered');
	pg_assert_false(pg_notification_record_opening(array('REQUEST_METHOD' => 'GET'), true), 'log in as');
	pg_assert_true(pg_notification_record_opening(array('REQUEST_METHOD' => 'POST'), false, true), 'a drawer the panel opens');
	pg_assert_false(pg_notification_record_opening(array('REQUEST_METHOD' => 'POST'), true, true), 'a drawer in log in as');
}

// Every record kind has the screen that reads it, after the access is proven.
function test_bell_opened_every_screen_calls_it()
{
	$screens = array(
		'form_id'         => array('edit_submitted_form.php', 'if ($submitted_forms_manager) {'),
		'order_id'        => array('view_order.php', 'validate_ecommerce_access($user);'),
		'return'          => array('view_return.php', 'validate_ecommerce_access($user);'),
		'comment_id'      => array('edit_comment.php', 'if (pg_page_edit_access($row[\'page_id\'], $folder_id) == false) {'),
		'product_id'      => array('edit_product.php', 'validate_ecommerce_access($user);'),
		'booking'         => array('edit_booking.php', 'pg_booking_agenda_scope_sql($booking_scope));'),
		'bundle'          => array('page_bundles.php', 'validate_area_access($user, \'designer\');'),
		'page'            => array('content_changes.php', 'pg_content_proposals_order('),
		'connection'      => array('connections.php', 'validate_area_access($user, \'manager\');'),
		'membership'      => array('edit_contact.php', 'if (validate_contact_access($user, $id) == false) {'),
		'calendar_event'  => array('edit_calendar_event.php', 'if ($row[\'published\'] == \'1\') {'),
		'launch_line'     => array('includes/panel/dashboard.php', 'Only an administrator can change the set-up.'),
	);

	foreach ($screens as $kind => $screen) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen[0]);
		$call = strpos($source, "pg_notification_record_opened('" . $kind . "', ");
		$gate = strpos($source, $screen[1]);
		pg_assert_true($call !== false, $screen[0] . ' reads its rows');
		pg_assert_true(($gate !== false) && ($gate < $call), $screen[0] . ' after its access check');
	}

	$kinds = array_diff(array_keys($screens), array('return'));
	$missing = array_diff(array_keys(pg_notification_record_kinds()), $kinds, array('prototype_comment', 'prototype_verdict'));
	pg_assert_same(array(), array_values($missing), 'every kind has its screen');
	pg_assert_same(array(), array_values(array_diff($kinds, array_keys(pg_notification_record_kinds()))), 'kinds the list knows');
	pg_assert_contains("case 'proto_comments_seen':", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php'), 'the Comments tab');
	pg_assert_contains("_pgApiPost('proto_comments_seen'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_comments.js'), 'the tab in sight says so');
}

// The line says what happened: none, one or several profiles, for rows
// already stored as well (their title is the count).
function test_bell_profile_flows_says_how_many()
{
	$line = function ($count) {
		return pg_notification_display(array('id' => 1, 'action' => 'profile_flows', 'title' => $count), 0);
	};

	$none = $line('0');
	pg_assert_same('No e-mail campaign profile was turned into a flow', $none['title'], 'none');
	pg_assert_same('The report on the Automatic sends tab says why.', $none['description'], 'none: the report names why');
	pg_assert_same('No profile became a flow', $none['short'], 'none, in the drawer');
	pg_assert_same('messages_automatic.php#profile-flows', $none['url'], 'none: the link stays');
	pg_assert_same('A profile became a flow', $line('1')['short'], 'one, in the drawer');
	pg_assert_same('Profiles became flows', $line('3')['short'], 'several, in the drawer');
	pg_assert_same('An e-mail campaign profile was turned into a flow', $line('1')['title'], 'one');
	pg_assert_same('1 flow was made. The report is on the Automatic sends tab.', $line('1')['description'], 'one flow');
	pg_assert_same('E-mail campaign profiles were turned into flows', $line('3')['title'], 'several');
	pg_assert_same('Flows made: 3. The report is on the Automatic sends tab.', $line('3')['description'], 'three flows');
}
