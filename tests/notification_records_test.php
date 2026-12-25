<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bell rows deleted with their record
 * (includes/fn/notification_records.php): which rows a record column binds,
 * the condition and the orphan statements run on an in-memory SQLite copy of
 * the tables, and the delete paths that call the helper.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

// A sample: forms 1-2, orders 1-2, comments 1-2, products 1-2; notifications
// as id => array(action, form_id, order_id, comment_id, product_id); reads of
// rows 10, 11 and a read of row 99, which is gone.
function _notification_records_db()
{
	$db = new PDO('sqlite::memory:');

	foreach (array('forms', 'orders', 'comments', 'products') as $table) {
		$db->exec('CREATE TABLE ' . $table . ' (id INTEGER PRIMARY KEY)');
		$db->exec('INSERT INTO ' . $table . ' VALUES (1)');
		$db->exec('INSERT INTO ' . $table . ' VALUES (2)');
	}

	$db->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, action TEXT, form_id TEXT, order_id TEXT, comment_id TEXT, product_id TEXT)');
	$db->exec('CREATE TABLE notification_reads (notification_id INT, user_id INT)');

	$rows = array(
		10 => array('form_submited', '1', '', '', ''),
		11 => array('form_submited', '7', '', '', ''),   // form 7 is gone
		12 => array('order_return', '7', '7', '', ''),   // form_id is the return, order 7 is gone
		13 => array('new_order', '', '2', '', ''),
		14 => array('oversold', '', '9', '', ''),        // order 9 is gone
		15 => array('new_comment', '', '', '8', ''),     // comment 8 is gone
		16 => array('new_comment', '', '', '1', ''),
		17 => array('out_stock', '', '', '', '5'),       // product 5 is gone
		18 => array('goal_reached', 'week', '', '', '9'), // not a record
		19 => array('form_submited', '', '', '', ''),     // names no record
		20 => array('custom', '7', '', '', ''),
		21 => array('access_waits', '', '9', '', ''),    // order 9 is gone
		22 => array('access_waits', '', '1', '', ''),
	);

	foreach ($rows as $id => $r) {
		$db->prepare('INSERT INTO notifications VALUES (?, ?, ?, ?, ?, ?)')->execute(array($id, $r[0], $r[1], $r[2], $r[3], $r[4]));
	}

	$db->exec('INSERT INTO notification_reads VALUES (10, 3)');
	$db->exec('INSERT INTO notification_reads VALUES (11, 3)');
	$db->exec('INSERT INTO notification_reads VALUES (99, 3)');

	return $db;
}

function _notification_records_ids($db, $sql)
{
	$result = $db->query($sql);
	pg_assert_true($result !== false, 'runs: ' . $sql);

	return $result ? array_map('intval', $result->fetchAll(PDO::FETCH_COLUMN)) : array();
}

// A column binds only its own actions' rows: form_id 7 is the return of row
// 12 and a custom row's value, neither a submitted form.
function test_notification_record_where_binds_by_action()
{
	$db = _notification_records_db();

	pg_assert_same(array(11), _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_where('form_id', 7) . ' ORDER BY id'), 'form 7');
	pg_assert_same(array(12, 14, 21), _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_where('order_id', array('7', 9, 9)) . ' ORDER BY id'), 'orders 7 and 9');
	pg_assert_same(array(15, 16), _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_where('comment_id', array(1, 8)) . ' ORDER BY id'), 'comments');
	pg_assert_same(array(17), _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_where('product_id', array(5, 9)) . ' ORDER BY id'), 'product 9 is a goal target, not an out-of-stock row');
}

// No column, no id: no condition, and the delete runs nothing.
function test_notification_record_where_needs_a_column_and_ids()
{
	pg_assert_same('', pg_notification_record_where('reference_id', 5), 'unknown column');
	pg_assert_same('', pg_notification_record_where('form_id', array(0, -3, '', 'x', '1 OR 1')), 'no whole id');
	pg_assert_same(array(4, 6), pg_notification_record_ids(array('4', 4, 6, 0, '06x', 2.5)), 'ids once');
	pg_assert_same(false, pg_notification_delete_for_record('form_id', 0), 'zero');
	pg_assert_same(false, pg_notification_delete_for_record('title', 5), 'not a record column');
}

// The upgrade step removes only rows whose record is gone, then the read
// marks of rows that are gone; a second run removes nothing.
function test_notification_record_orphans()
{
	$db = _notification_records_db();
	$sql = pg_notification_record_orphan_sql(array('forms', 'orders', 'comments', 'products'), true);

	foreach ($sql as $statement) {
		pg_assert_true($db->exec($statement) !== false, 'runs: ' . $statement);
	}

	pg_assert_same(array(10, 13, 16, 18, 19, 20, 22), _notification_records_ids($db, 'SELECT id FROM notifications ORDER BY id'), 'rows left');
	pg_assert_same(array(10), _notification_records_ids($db, 'SELECT notification_id FROM notification_reads ORDER BY notification_id'), 'reads left');

	$changed = 0;

	foreach ($sql as $statement) {
		$changed += (int) $db->exec($statement);
	}

	pg_assert_same(0, $changed, 'a second run changes nothing');

	// A table the database lacks is not asked.
	$only = pg_notification_record_orphan_sql(array('forms'), false);
	pg_assert_same(1, count($only), 'one statement');
	pg_assert_true(strpos($only[0], 'FROM forms') !== false, 'the forms one');
}

// Every path that deletes a record for good calls the helper with its column.
function test_notification_record_delete_paths()
{
	$paths = array(
		'includes/fn/submitted_form_writes.php' => "pg_notification_delete_for_record('form_id'",
		'includes/import/write_record.php'      => "pg_notification_delete_for_record('form_id'",
		'delete_order.php'                      => "pg_notification_delete_for_record('order_id'",
		'includes/fn/local_order.php'           => "pg_notification_delete_for_record('order_id'",
		'product_builder.php'                   => "pg_notification_delete_for_record('product_id'",
		'edit_comment.php'                      => "pg_notification_delete_for_record('comment_id'",
		'includes/api/resources/comments.php'   => "pg_notification_delete_for_record('comment_id'",
		'includes/fn/comment_own.php'           => "pg_notification_delete_for_record('comment_id'",
		'includes/fn/product_questions.php'     => "pg_notification_delete_for_record('comment_id'",
		'includes/fn/comments.php'              => "pg_notification_delete_for_record('comment_id'",
		'includes/fn/activitypub_moderation.php' => "pg_notification_delete_for_record('comment_id'",
		'includes/import/write_comment.php'     => "pg_notification_delete_for_record('comment_id'",
		'includes/workspace/assist_upkeep.php'  => "pg_notification_delete_for_record('comment_id'",
	);

	foreach ($paths as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, $call) !== false, $file . ' deletes the bell rows of its record');
		pg_assert_true(strpos($source, 'DELETE FROM notifications WHERE comment_id') === false, $file . ' leaves no read marks behind');
	}
}

// The open version runs the orphan step.
function test_notification_record_orphan_step()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_true(strpos($source, 'upgrade_2026_11_0_bell_rows_record_gone();') !== false, 'the step is called');
	pg_assert_true(strpos($source, 'pg_notification_record_orphan_sql(') !== false, 'with the shared statements');
}

// A sample of the rows whose reference_id names a record: bookings 1-2,
// bundles 1-2, pages 1-2 (keyed by page_id), prototype comments and verdicts
// 1-2, launch summary lines 1-2; notifications as id => array(action,
// reference_id, form_id); reads of rows 30, 31 and of row 99, which is gone.
function _notification_records_reference_db()
{
	$db = new PDO('sqlite::memory:');

	foreach (array('bookings', 'page_bundle', 'prototype_comments', 'prototype_verdicts', 'launch_summary_lines') as $table) {
		$db->exec('CREATE TABLE ' . $table . ' (id INTEGER PRIMARY KEY)');
		$db->exec('INSERT INTO ' . $table . ' VALUES (1)');
		$db->exec('INSERT INTO ' . $table . ' VALUES (2)');
	}

	$db->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY)');
	$db->exec('INSERT INTO page VALUES (1)');
	$db->exec('INSERT INTO page VALUES (2)');

	$db->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, action TEXT, reference_id INT, form_id TEXT)');
	$db->exec('CREATE TABLE notification_reads (notification_id INT, user_id INT)');

	$rows = array(
		30 => array('booking_refused', 1, ''),
		31 => array('booking_refused', 7, ''),      // booking 7 is gone
		32 => array('bundle_held', 7, ''),          // bundle 7 is gone
		33 => array('content_change', 2, ''),
		34 => array('content_change', 7, ''),       // page 7 is gone
		35 => array('prototype_comment', 7, ''),    // comment 7 is gone
		36 => array('prototype_verdict', 7, ''),    // verdict 7 is gone
		37 => array('launch_answer', 7, '1'),       // line 7 is gone; form_id is a file count
		38 => array('launch_answer', 2, '7'),
		39 => array('goal_reached', 0, 'week'),     // names no record
		40 => array('workspace', 7, ''),            // an inbox line, kept
		41 => array('content_applied', 7, ''),      // an editor's change, never deleted
		42 => array('booking_refused', 0, ''),      // names no record
	);

	foreach ($rows as $id => $r) {
		$db->prepare('INSERT INTO notifications VALUES (?, ?, ?, ?)')->execute(array($id, $r[0], $r[1], $r[2]));
	}

	$db->exec('INSERT INTO notification_reads VALUES (30, 3)');
	$db->exec('INSERT INTO notification_reads VALUES (31, 3)');
	$db->exec('INSERT INTO notification_reads VALUES (99, 3)');

	return $db;
}

// A reference_id kind binds only its own action's rows: reference 7 is also
// a workspace row's inbox line and an editor's change.
function test_notification_record_reference_kinds_bind_by_action()
{
	$db = _notification_records_reference_db();
	$kinds = pg_notification_record_kinds();

	pg_assert_same('reference_id', $kinds['booking']['column'], 'a booking is named by reference_id');
	pg_assert_same('page_id', $kinds['page']['key'], 'a page is keyed by page_id');
	pg_assert_same('form_id', $kinds['form_id']['column'], 'a column kind keeps its column');
	pg_assert_true(!isset($kinds['goal']) && !isset($kinds['workspace']), 'goal_reached and workspace are no record kind');

	$expect = array('booking' => array(31), 'bundle' => array(32), 'page' => array(34), 'prototype_comment' => array(35), 'prototype_verdict' => array(36), 'launch_line' => array(37));

	foreach ($expect as $kind => $ids) {
		pg_assert_same($ids, _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_where($kind, 7) . ' ORDER BY id'), $kind . ' 7');
	}

	pg_assert_same(array(38), _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_where('launch_line', 2) . ' ORDER BY id'), 'a line by reference_id, not by form_id');
	pg_assert_same('', pg_notification_record_gone_where('workspace'), 'no gone condition for an inbox line');
}

// The gone condition and the step's statements for the reference kinds
// remove only rows whose record is gone, then the read marks of rows that
// are gone; a second run removes nothing.
function test_notification_record_reference_orphans()
{
	$db = _notification_records_reference_db();

	pg_assert_same(array(31), _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_gone_where('booking') . ' ORDER BY id'), 'the booking gone; a row of booking 0 is left');

	$kinds = array('booking', 'bundle', 'page', 'prototype_comment', 'prototype_verdict', 'launch_line');
	$sql = pg_notification_record_orphan_sql(array('bookings', 'page_bundle', 'page', 'prototype_comments', 'prototype_verdicts', 'launch_summary_lines'), true, $kinds);
	pg_assert_same(7, count($sql), 'six kinds and the reads');

	foreach ($sql as $statement) {
		pg_assert_true($db->exec($statement) !== false, 'runs: ' . $statement);
	}

	pg_assert_same(array(30, 33, 38, 39, 40, 41, 42), _notification_records_ids($db, 'SELECT id FROM notifications ORDER BY id'), 'rows left');
	pg_assert_same(array(30), _notification_records_ids($db, 'SELECT notification_id FROM notification_reads ORDER BY notification_id'), 'reads left');

	$changed = 0;

	foreach ($sql as $statement) {
		$changed += (int) $db->exec($statement);
	}

	pg_assert_same(0, $changed, 'a second run changes nothing');

	// The first step's kinds are not asked by the second one, nor the reverse.
	$first = pg_notification_record_orphan_sql(array('forms', 'bookings'), false, array('form_id'));
	pg_assert_same(1, count($first), 'only the form kind');
	pg_assert_true(strpos($first[0], 'FROM forms') !== false, 'the forms one');
}

// Every path that deletes a reference_id record for good deletes its rows.
function test_notification_record_reference_delete_paths()
{
	$paths = array(
		'includes/fn/page_bundles.php'          => "pg_notification_delete_for_record('bundle', \$id)",
		'includes/fn/launch_summary.php'        => "pg_notification_delete_for_record('launch_line'",
		'includes/fn/comments.php'              => "pg_notification_delete_for_record('page', \$pid)",
		'includes/install_starter_removal.php'  => "pg_notification_delete_for_record('page', \$page_ids)",
		'includes/fn/booking_retention.php'     => "pg_notification_delete_record_gone('booking')",
		'includes/fn/prototype_comments.php'    => "pg_notification_delete_record_gone('prototype_comment')",
		'includes/fn/prototype_verdicts.php'    => "pg_notification_delete_record_gone('prototype_verdict')",
	);

	foreach ($paths as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, $call) !== false, $file . ' deletes the bell rows of its record');
	}

	// Each prototype delete (one, a link's, a design's) forgets the rows.
	$comments = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/prototype_comments.php');
	pg_assert_same(4, substr_count($comments, 'pg_proto_comments_bell_forget()'), 'three comment deletes and the helper');
	$verdicts = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/prototype_verdicts.php');
	pg_assert_same(3, substr_count($verdicts, 'pg_proto_verdicts_bell_forget()'), 'two verdict deletes and the helper');
}

// The open version runs the reference step.
function test_notification_record_reference_step()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_true(strpos($source, 'upgrade_2026_11_0_bell_rows_reference_gone(); // 11.0.335') !== false, 'the step is called');
}

// "An order was not invoiced automatically" opens the order: it goes with it.
// The other accounting notices' columns hold no order.
function test_notification_record_order_takes_its_invoice_notice()
{
	$db = _notification_records_db();
	$db->exec("INSERT INTO notifications VALUES (30, 'erp_auto_invoice', '', '9', '', '')");
	$db->exec("INSERT INTO notifications VALUES (31, 'erp_auto_invoice', '', '2', '', '')");
	$db->exec("INSERT INTO notifications VALUES (32, 'erp_money', '9', '', '', '')");

	pg_assert_same(array(14, 21, 30), _notification_records_ids($db, 'SELECT id FROM notifications WHERE ' . pg_notification_record_where('order_id', 9) . ' ORDER BY id'));
}
