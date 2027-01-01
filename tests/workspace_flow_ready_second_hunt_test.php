<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: the ready setups and flow templates run to their last box and left
 * alone for a month: a customer who orders elsewhere, a job that ends with
 * nothing to post, a mail nobody got, a product looked for by its title.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_ready_hunt_test.php');
require_once(__DIR__ . '/workspace_flow_quick_review_test.php');

// A marketplace writes its orders without order.created: a customer who had
// just bought there still got the second e-mail and the call.
function test_flow_ready_second_a_marketplace_order_ends_the_win_back()
{
	$ladder = flow_ways_test_marked()['win_back_steps'];

	pg_assert_same(array('order.created', 'marketplace.order.imported'), array_column($ladder['graph']['leave'], 'event'));
	pg_assert_same(array(), ws_flow_leave_problems($ladder['graph']), 'both may stand on this start');
}

// A job that was refused, cut or left a question can end with no record
// looked at: its report is empty, so the approved post was refused and the
// run failed. What was approved is what is posted.
function test_flow_ready_second_the_daily_job_posts_what_was_approved()
{
	$daily = flow_ways_test_marked()['assistant_daily'];
	$boxes = flow_ways_test_boxes($daily);
	$filled = ws_step_fill_action('post', array('type' => 'post', 'body' => $boxes['tell']['config']['body']),
		array('job' => array('summary' => 'I could not finish.', 'report' => '')));

	pg_assert_contains('{{node.job.summary}}', $boxes['ask']['config']['text']);
	pg_assert_same('I could not finish.', trim($filled['body']));
	pg_assert_contains('{{node.job.report}}', $boxes['tell']['config']['body']);
}

// A question of the assistant's nobody answered in time ended the run with
// nothing said to anybody.
function test_flow_ready_second_an_unanswered_question_is_told()
{
	$daily = flow_ways_test_marked()['assistant_daily'];

	pg_assert_same(array('ask'), flow_ways_test_next($daily, 'job', 'question'));
	pg_assert_contains('{{node.job.questions}}', flow_ways_test_boxes($daily)['ask']['config']['text']);
}

// A customer who never agreed to marketing gets no e-mail, and the person
// who set the flow up read that they had been asked back.
function test_flow_ready_second_only_a_sent_win_back_is_told()
{
	$steps = flow_ready_hunt_test_recipe('win_back')['steps'];

	pg_assert_same(array('email', 'condition'), array_column($steps, 'kind'));
	pg_assert_same(array('type' => 'value', 'ref' => '{{node.step1.sent}}', 'op' => 'eq', 'value' => '1'), $steps[1]['config']['rule']);
	pg_assert_same(array('notify'), array_column($steps[1]['steps'], 'kind'));

	$graph = flow_quick_review_test_graph('win_back');
	$ids = array_column($graph['nodes'], 'id', 'kind');
	$next = array();

	foreach ($graph['edges'] as $edge) {
		$next[$edge['from'] . ' ' . $edge['on']] = $edge['to'];
	}

	pg_assert_same('step1', $ids['email'], 'the condition reads the e-mail before it');
	pg_assert_same($ids['notify'], $next[$ids['condition'] . ' yes'] ?? '');
	pg_assert_false(isset($next[$ids['condition'] . ' no']), 'nobody is told of an e-mail that did not go out');
}

// Set up twice, or beside the win-back template, the customer got two such
// e-mails on one day and the setup had said nothing.
function test_flow_ready_second_a_second_win_back_is_noted()
{
	$recipes = ws_flow_quick_test_catalogue()['recipes'];
	$notes = function ($status, $graph) use ($recipes) {
		return array_filter(array_column(ws_flow_quick_overlaps($recipes, array(array('id' => 4, 'name' => 'Old one', 'status' => $status)), array(4 => $graph)), 'note', 'key'));
	};
	$setup = flow_quick_review_test_graph('win_back');
	$template = flow_ways_test_marked()['win_back_steps']['graph'];

	pg_assert_same(array('win_back'), array_keys($notes('live', $setup)));
	pg_assert_contains('“Old one” already writes to customers who stopped ordering', $notes('live', $setup)['win_back']);
	pg_assert_same(array('win_back'), array_keys($notes('live', $template)));
	pg_assert_same(array(), $notes('paused', $setup), 'a paused flow writes to nobody');
}

// The recipes of the shop's automatic e-mails were offered without a word
// beside a live flow that sends the same one, as a campaign profile turned
// into a flow does, and the customer got both.
function test_flow_ready_second_a_second_automatic_mail_is_noted()
{
	$recipes = ws_flow_quick_test_catalogue()['recipes'];
	$notes = function ($status, $key) use ($recipes) {
		return array_filter(array_column(ws_flow_quick_overlaps($recipes, array(array('id' => 4, 'name' => 'Old one', 'status' => $status)), array(4 => flow_quick_review_test_graph($key))), 'note', 'key'));
	};

	foreach (array('cart_left', 'credit_ending_mail', 'access_ending', 'subscription_price', 'subscription_changed', 'order_shipped_mail') as $key) {
		pg_assert_same(array($key), array_keys($notes('live', $key)), $key);
		pg_assert_contains('“Old one” already sends the customer', $notes('live', $key)[$key]);
		pg_assert_same(array(), $notes('paused', $key), $key . ', paused');
	}

	pg_assert_same(array('ask_review', 'review_due'), (function ($found) { sort($found); return $found; })(array_keys($notes('live', 'review_due'))), 'both ask for a review');
	pg_assert_same(array('ask_review', 'review_due'), (function ($found) { sort($found); return $found; })(array_keys($notes('live', 'ask_review'))));
	pg_assert_same(array(), $notes('live', 'product_ordered'), 'a flow for each product is how that recipe is meant');
}

// The product's title is its short description; its name is the code, which
// nobody writes when asked for the name.
function test_flow_ready_second_a_product_is_found_by_its_title()
{
	$find = flow_ways_test_boxes(flow_ways_test_marked()['product_launch'])['find']['config'];

	pg_assert_same('any', $find['match']);
	pg_assert_same(array('name', 'short_description'), array_column(json_decode($find['where'], true), 'column'));
	pg_assert_same('', ws_step_where_refusal(ws_step_records_find_columns('product'), $find, false, true));
}

// "It was not approved" was said of a launch nobody had decided on.
function test_flow_ready_second_a_launch_nobody_decided_on()
{
	$launch = flow_ways_test_marked()['product_launch'];
	$late = flow_ways_test_next($launch, 'ask', 'expired');

	pg_assert_same(array('late'), $late);
	pg_assert_contains('Nobody decided', flow_ways_test_boxes($launch)['late']['config']['description']);
	pg_assert_same(array('redo'), flow_ways_test_next($launch, 'ask', 'rejected'));
}

// A day a flow starts with was written 2026-12-28 to people.
function test_flow_ready_second_a_day_is_written_as_the_site_writes_it()
{
	$values = array(WS_STEP_TRIGGER => array('last_order_date' => '2026-12-05', 'note' => '2026-12-05', 'start_at' => '2026-12-05T09:00:00Z'));
	$day = pg_short_time_text(strtotime('2026-12-05'), 'date');
	$task = ws_flow_task_texts(array('title' => 'x', 'description' => '{{trigger.last_order_date}} / {{trigger.note}} / {{trigger.start_at}}'), $values);
	$notify = ws_step_fill_action('notify', array('type' => 'notify', 'text' => '{{trigger.last_order_date}}'), $values);
	$hook = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'generic', 'text' => '{{trigger.last_order_date}}'), $values);

	pg_assert_same($day, $notify['text']);
	pg_assert_same('2026-12-05', $hook['text'], 'a machine keeps the ISO day');
	pg_assert_same($day . ' / 2026-12-05 / ' . pg_short_time_text(strtotime('2026-12-05T09:00:00Z')), $task['description'], 'the task that waits too');
}
