<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a proposed change's card takes from the screen of the same
 * action (includes/workspace/change_screen_warning.php). The card's own
 * function runs over a database in memory through
 * tests/helpers/change_form_reply_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The warning a waiting card shows for each change.
 *
 * @param string[] $tables  CREATE TABLE and INSERT statements
 * @param array[]  $changes name => type, action, id, values, status,
 *                          whether its values are seen, reader
 * @param string   $before  PHP run first
 * @return array|null name => warning, null without SQLite
 */
function _test_screen_warnings($tables, $changes, $before = '')
{
	$script = '
		define("WORKSPACE_ENABLED", true);
		db::$con = true;
		' . $before . '
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/ai_kind_files.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/change_card_warning.php");
		foreach (' . var_export($tables, true) . ' as $sql) { t_db($sql); }
		$GLOBALS["sql_errors"] = array();
		$out = array();
		foreach (' . var_export($changes, true) . ' as $name => $change) {
			$fields = array();
			foreach ($change[3] as $field => $to) { $fields[] = array("name" => $field, "from" => null, "to" => $to); }
			$row = array("id" => 1, "request_id" => 1, "requested_by" => 1, "assist_job_id" => 0, "record_type" => $change[0], "action" => $change[1], "record_id" => $change[2],
				"fields" => json_encode($fields), "status" => $change[4] ?? "pending");
			$types = ws_change_types() + array($change[0] => array("right" => "", "fields" => array()));
			$out[$name] = ws_change_card_warning($change[6] ?? array("id" => 1, "role" => 0, "member" => true), $row, $types, $fields, $change[5] ?? true, array("warning" => ""));
		}
		return array("out" => $out, "sql" => $GLOBALS["sql_errors"]);';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$got = json_decode($output, true);
	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 900));

	return (!is_array($got) || !empty($got['skipped'])) ? null : $got['out'];
}

// A campaign released from its card goes to everybody it holds.
function test_screen_warning_campaign_says_how_many_it_reaches()
{
	$ready = array('status' => 'ready');
	$got = _test_screen_warnings(array(
		'CREATE TABLE email_campaigns (id INTEGER PRIMARY KEY, type TEXT, status TEXT, start_time TEXT)',
		"INSERT INTO email_campaigns VALUES (1, 'manual', 'paused', '1000-01-01 00:00:00'), (2, 'manual', 'paused', '2001-01-01 10:00:00'), (3, 'manual', 'ready', '2090-01-01 10:00:00'), (4, 'manual', 'paused', '1000-01-01 00:00:00')",
		'CREATE TABLE email_recipients (id INTEGER PRIMARY KEY, email_campaign_id INT, complete TEXT)',
		"INSERT INTO email_recipients (email_campaign_id, complete) VALUES (1, '0'), (1, '0'), (1, '1'), (2, '0'), (3, '0')",
	), array(
		'now'    => array('campaign', 'update', 1, $ready),
		'late'   => array('campaign', 'update', 2, $ready),
		'later'  => array('campaign', 'update', 1, $ready + array('send_at' => '2090-02-01 10:00')),
		'moved'  => array('campaign', 'update', 3, array('send_at' => '')),
		'nobody' => array('campaign', 'update', 4, $ready),
		'paused' => array('campaign', 'update', 3, array('status' => 'paused')),
		'named'  => array('campaign', 'update', 1, array('subject' => 'Spring')),
		'done'   => array('campaign', 'update', 1, $ready, 'applied'),
		'unseen' => array('campaign', 'update', 1, $ready, 'pending', false),
	), 'defined("EMAIL_CAMPAIGN_JOB") || define("EMAIL_CAMPAIGN_JOB", true);');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	$kept = ' An e-mail that was sent is not taken back.';
	pg_assert_same(array(), $got['sql']);
	pg_assert_same('The campaign is e-mailed to 2 recipients right away.' . $kept, $out['now'], 'those it was sent to are not counted');
	pg_assert_same('The campaign is e-mailed to 1 recipient right away.' . $kept, $out['late'], 'a time long past becomes now');
	pg_assert_contains('The campaign is e-mailed to 2 recipients from ', $out['later']);
	pg_assert_same('The campaign is e-mailed to 1 recipient right away.' . $kept, $out['moved'], 'a released campaign whose time is taken away goes now');
	pg_assert_same('No recipient of this campaign waits for it, so nobody is e-mailed.', $out['nobody']);
	pg_assert_same(array('', '', '', ''), array($out['paused'], $out['named'], $out['done'], $out['unseen']));
}

function test_screen_warning_campaign_where_the_site_sends_none_itself()
{
	$file = PG_FUNCTIONS_DIR . '/includes/workspace/change_screen_warning.php';
	pg_assert_true(is_file($file));

	if (!is_file($file)) {
		return;
	}

	require_once($file);
	$campaign = array('type' => 'manual', 'status' => 'paused', 'start_time' => '');
	pg_assert_contains('until Send Campaign is pressed', ws_change_campaign_goes($campaign, array('status' => 'ready'), 5, false, time()));
	pg_assert_same('', ws_change_campaign_goes(array('status' => 'complete') + $campaign, array('status' => 'ready'), 5, true, time()));
}

// A run, an answer and a link that ends have no way back.
function test_screen_warning_what_starts_or_ends_at_once()
{
	$got = _test_screen_warnings(array(
		'CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, name TEXT, status TEXT, version_id INT)',
		"INSERT INTO ws_flows VALUES (1, 'Morning run', 'live', 9)",
		'CREATE TABLE ws_flow_versions (id INTEGER PRIMARY KEY, flow_id INT, n INT, graph TEXT)',
		"INSERT INTO ws_flow_versions VALUES (9, 1, 3, '{}')",
	), array(
		'run'   => array('flow_state', 'update', 1, array('run' => true)),
		'pause' => array('flow_state', 'update', 1, array('live' => false)),
		'sent'  => array('mail_reply', 'create', 0, array('conversation_id' => 5, 'text' => 'Yes.', 'send' => true)),
		'draft' => array('mail_reply', 'create', 0, array('conversation_id' => 5, 'text' => 'Yes.')),
		'quote' => array('cart_quote', 'update', 2, array('status' => 'cancelled')),
	), 'array_push($GLOBALS["has"], "ws_flow_run_steps", "ws_scheduled_actions.flow_id");');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	pg_assert_same('Run “Morning run” now? Version 3 starts at once in the name of the owner of the flow.', $out['run']);
	pg_assert_same('E-mails the customer. An e-mail that was sent is not taken back.', $out['sent']);
	pg_assert_same('The link of this cart quote stops working. This cannot be undone.', $out['quote']);
	pg_assert_same(array('', ''), array($out['pause'], $out['draft']));
}

// A deletion takes more than the record: the screens count it first.
function test_screen_warning_deletion_names_what_goes_with_it()
{
	$got = _test_screen_warnings(array(
		'CREATE TABLE products_zones_xref (product_id INT, zone_id INT)',
		'INSERT INTO products_zones_xref VALUES (1, 1), (2, 1), (2, 2)',
		'CREATE TABLE shipping_methods_zones_xref (shipping_method_id INT, zone_id INT)',
		'INSERT INTO shipping_methods_zones_xref VALUES (5, 1)',
		'CREATE TABLE products (id INTEGER PRIMARY KEY, shippable INT)',
		'INSERT INTO products VALUES (1, 1), (2, 1)',
		'CREATE TABLE products_attributes_xref (product_id INT, attribute_id INT, option_id INT)',
		'INSERT INTO products_attributes_xref VALUES (1, 7, 70), (2, 7, 70), (2, 7, 71)',
		'CREATE TABLE product_groups_attributes_xref (product_group_id INT, attribute_id INT)',
	), array(
		'zone'      => array('shipping_zone', 'delete', 1, array()),
		'unused'    => array('shipping_zone', 'delete', 3, array()),
		'attribute' => array('product_attribute', 'delete', 7, array()),
	));

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	$gone = 'This deletes the record for good.';
	pg_assert_contains('removed from 2 products and 1 shipping method. 1 product will have no other zone and cannot be shipped, and 1 shipping method will have no other zone', $out['zone']);
	pg_assert_contains($gone, $out['zone']);
	pg_assert_same(0, strpos($out['unused'], $gone), 'nothing beside it: ' . $out['unused']);
	pg_assert_contains('removed from 2 products.', $out['attribute']);
}

// Offers are the shop's: their names stay with who may read them.
function test_screen_warning_contact_group_names_offers_by_right()
{
	$delete = function ($reader) {
		return array('contact_group', 'delete', 50, array(), 'pending', true, $reader + array('id' => 2, 'role' => 3, 'contacts' => true));
	};
	$got = _test_screen_warnings(array(
		'CREATE TABLE offers (id INTEGER PRIMARY KEY, code TEXT)',
		"INSERT INTO offers VALUES (4, 'SPRING10')",
		'CREATE TABLE offer_conditions (offer_id INT, type TEXT, int_value INT)',
		"INSERT INTO offer_conditions VALUES (4, 'contact group', 50)",
	), array('shop' => $delete(array('ecommerce' => true)), 'other' => $delete(array('ecommerce' => false)), 'shared' => $delete(array('ecommerce' => true, 'read_by_others' => true))),
		'$GLOBALS["has"][] = "offer_conditions";');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	$nameless = 'Offers apply to this contact group, and will apply to nobody once it is deleted.';
	pg_assert_contains('once this contact group is deleted: SPRING10.', $out['shop']);
	pg_assert_contains($nameless, $out['other']);
	pg_assert_contains($nameless, $out['shared']);
	pg_assert_false(strpos($out['other'] . $out['shared'], 'SPRING10'));
}

// A flow that sends the page as an e-mail loses it with the page.
function test_screen_warning_page_names_the_flows_that_send_it()
{
	$graph = json_encode(array('nodes' => array(array('id' => 'a', 'kind' => 'email', 'config' => array('page_id' => 403)))));
	$got = _test_screen_warnings(array(
		'CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, owner_id INT, channel_id INT, name TEXT, status TEXT, version_id INT)',
		"INSERT INTO ws_flows VALUES (1, 1, 0, 'Ticket news', 'live', 9)",
		'CREATE TABLE ws_flow_versions (id INTEGER PRIMARY KEY, flow_id INT, n INT, graph TEXT)',
		"INSERT INTO ws_flow_versions VALUES (9, 1, 1, '" . $graph . "')",
	), array(
		'sent'   => array('page', 'delete', 403, array()),
		'other'  => array('page', 'delete', 404, array()),
		'shared' => array('page', 'delete', 403, array(), 'pending', true, array('id' => 1, 'role' => 0, 'member' => true, 'read_by_others' => true)),
	), 'array_push($GLOBALS["has"], "ws_flow_run_steps", "ws_scheduled_actions", "ws_scheduled_actions.flow_id", "ws_scheduled_runs", "ws_events_in");');

	if ($got === null) {
		return;
	}

	$out = $got['out'];
	pg_assert_contains('Live flows send this page as an e-mail: Ticket news.', $out['sent']);
	pg_assert_false(strpos($out['other'], 'flow'));
	pg_assert_contains('A live flow sends this page as an e-mail.', $out['shared']);
	pg_assert_false(strpos($out['shared'], 'Ticket news'), 'not where others read the answer');
}

// An option taken off an attribute leaves the products that come in it.
function test_screen_warning_options_removed_from_products()
{
	$remove = function ($lines) {
		return array('product_attribute', 'update', 7, array('remove_options' => $lines));
	};
	$got = _test_screen_warnings(array(
		'CREATE TABLE product_attributes (id INTEGER PRIMARY KEY, name TEXT, role TEXT)',
		"INSERT INTO product_attributes VALUES (7, 'size', 'choice')",
		'CREATE TABLE product_attribute_options (id INTEGER PRIMARY KEY, product_attribute_id INT, label TEXT)',
		"INSERT INTO product_attribute_options VALUES (70, 7, 'S'), (71, 7, 'M'), (72, 7, 'L')",
		'CREATE TABLE products_attributes_xref (product_id INT, attribute_id INT, option_id INT)',
		'INSERT INTO products_attributes_xref VALUES (1, 7, 70), (2, 7, 70), (2, 7, 71)',
	), array('two' => $remove(array('S', '71: M')), 'none' => $remove(array('L')), 'renamed' => array('product_attribute', 'update', 7, array('label' => 'Size'))));

	if ($got === null) {
		return;
	}

	pg_assert_contains('The options you removed are on 2 product(s).', $got['out']['two'], 'a product with both is counted once');
	pg_assert_same(array('', ''), array($got['out']['none'], $got['out']['renamed']));
}

// Taken off the site the page closes to visitors; the Studio asks first.
function test_screen_warning_page_taken_off_the_site()
{
	$got = _test_screen_warnings(array(
		"INSERT INTO page (page_id, page_name, page_folder) VALUES (903, 'spring', 20)",
	), array('off' => array('page_publish', 'update', 903, array('published' => false)), 'on' => array('page_publish', 'update', 903, array('published' => true))));

	if ($got === null) {
		return;
	}

	pg_assert_contains('"spring" will be taken off the site and kept in the private Drafts folder.', $got['out']['off']);
	pg_assert_same('', $got['out']['on'], 'its folder stands');
}

// Where a page went instead of its folder is told to who put it there.
function test_screen_warning_page_published_elsewhere_is_told()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');
	$write = substr($source, (int) strpos($source, 'function ws_change_write_page_publish('));
	$write = substr($write, 0, (int) strpos($write, "\n}"));

	pg_assert_contains("'notice' => \$said['note']", $write);
	pg_assert_contains('pg_page_draft_folder_said(', (string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_screen_warning.php'), 'and before the press');
}

// Work given to somebody who is away: the task's window asks, so does the card.
function test_screen_warning_task_given_to_somebody_away()
{
	$file = PG_FUNCTIONS_DIR . '/includes/workspace/change_screen_warning.php';
	$source = (string) file_get_contents($file);
	pg_assert_contains('ws_change_task_away(', $source);

	if (!preg_match('/^function ws_change_task_away\(.*?^\}/ms', $source, $found)) {
		return;
	}

	$code = '
		$asked = array();
		function ws_task($id) { return array("id" => $id, "title" => "Pack", "status" => "todo", "start_date" => "2027-02-01", "due_date" => "2027-02-02", "estimate_minutes" => 60, "department_id" => 4); }
		function ws_date_or_null($date) { return $date; }
		function ws_task_assignee_ids($id) { return array(9); }
		function ws_task_handover($viewer, $task, $people) { $GLOBALS["asked"][] = array($task["id"], $task["status"], $task["start_date"], $task["due_date"], (int) $task["department_id"], $people); return array("items" => array()); }
		function ws_task_handover_away($check) { return "away"; }
		' . $found[0] . '
		echo json_encode(array(ws_change_task_away(array(), 5, array("title" => "x", "status" => "doing")), ws_change_task_away(array(), 5, array("due_date" => "2027-02-09")),
			ws_change_task_away(array(), 0, array("assignees" => array(7), "due_date" => "2027-02-05")), $asked));';
	$got = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1'), true);

	pg_assert_same(array('', 'away', 'away', array(
		array(5, 'todo', '2027-02-01', '2027-02-09', 4, array(9)),
		array(0, 'todo', null, '2027-02-05', 0, array(7)),
	)), $got, 'the task as it would be');
}

// The answer to a product question is mailed to who asked, once: as it is
// first written, or as a question that has one is published.
function test_screen_warning_answer_mails_who_asked()
{
	$comment = function ($id, $values, $viewer = 1, $sees = true) {
		return array('comment', 'update', $id, $values, 'pending', $sees, array('id' => $viewer, 'role' => 0, 'member' => true));
	};
	$answer = array('reply' => 'Yes.');
	$got = _test_screen_warnings(array(
		'DROP TABLE IF EXISTS user',
		'DROP TABLE IF EXISTS comments',
		'CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_email TEXT)',
		"INSERT INTO user VALUES (1, 'staff@example.com'), (7, 'ask@example.com'), (8, '')",
		'CREATE TABLE comments (id INTEGER PRIMARY KEY, kind TEXT, published TEXT, created_user_id INT, answer_of INT)',
		"INSERT INTO comments VALUES (11, 'question', '1', 7, 0), (12, 'question', '0', 7, 0), (13, 'question', '0', 7, 0), (14, 'answer', '1', 1, 13), (15, 'question', '1', 7, 0), (16, 'answer', '1', 1, 15),
			(17, 'question', '1', 0, 0), (18, 'question', '1', 8, 0), (19, 'comment', '0', 7, 0), (20, 'question', '0', 7, 0), (21, 'answer', '0', 1, 20)",
	), array(
		'answered'         => $comment(11, $answer),
		'kept back'        => $comment(12, $answer),
		'both'             => $comment(12, $answer + array('published' => true)),
		'published'        => $comment(13, array('published' => true)),
		'no answer yet'    => $comment(12, array('published' => true)),
		'answer held'      => $comment(20, array('published' => true)),
		'other words'      => $comment(15, $answer),
		'published before' => $comment(15, array('published' => true)),
		'hidden'           => $comment(15, array('published' => false)),
		'taken away'       => $comment(11, array('reply' => '')),
		'guest'            => $comment(17, $answer),
		'no address'       => $comment(18, $answer),
		'asked it'         => $comment(11, $answer, 7),
		'no question'      => $comment(19, $answer + array('published' => true)),
		'unseen'           => $comment(11, $answer, 1, false),
	), 'array_push($GLOBALS["has"], "comments.kind", "comments.answer_of");');

	if ($got === null) {
		return;
	}

	$said = 'Who asked is e-mailed the answer. An e-mail that was sent is not taken back.';
	pg_assert_same(array(), $got['sql']);
	pg_assert_same(array('answered' => $said, 'both' => $said, 'published' => $said), array_filter($got['out']));
}

// The same where the answer is a step of a chain, and on the screen itself.
function test_screen_warning_answer_mail_is_marked_and_on_edit_comment()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');
	$marks = pg_test_function_source('ws_change_chain_marks');

	pg_assert_contains("(\$type === 'comment') && (\$action === 'update')", $marks);
	pg_assert_contains('ws_change_comment_mails(', $marks);

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_comment.php');
	pg_assert_contains("lang('Who asked is e-mailed the answer.')", $screen);
}

// One card puts a page on the site and another takes it off: the heading is
// true of both.
function test_screen_warning_page_card_heading_fits_both_ways()
{
	pg_assert_contains("'label'   => lang('Page publishing'),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php'));
}
