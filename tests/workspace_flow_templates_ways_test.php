<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flow templates that take more than one way
 * (includes/workspace/flow_templates_ways.php): each graph passes the flow
 * check whatever the site has, the ladder leaves on an order, a customer is
 * written to under the right purpose and in the site's language, a date
 * further than a delay box may wait is reached in rests, the assistant's job
 * never goes above "Proposes", and what a site lacks dims its template.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_templates_usable_test.php');

function flow_ways_test_keys()
{
	return array('win_back_steps', 'product_launch', 'first_week', 'assistant_daily', 'return_two_ways', 'application_scored', 'shipment_problem', 'shift_open',
		'before_event', 'credit_ending', 'after_course', 'quote_two_ways', 'weekly_round');
}

// The marked templates by key, with some of the "ways" facts changed.
function flow_ways_test_marked($ways = array(), $fill = array())
{
	$fill = $fill + ws_flow_templates_usable_test_fill();
	$fill['ways'] = $ways + $fill['ways'];

	return array_column(ws_flow_templates($fill), null, 'key');
}

function flow_ways_test_boxes($template)
{
	return array_column($template['graph']['nodes'], null, 'id');
}

// The boxes a run passes from one box on, the outcome of each as given; a
// box with no outcome named leaves on "done".
function flow_ways_test_next($template, $box, $on)
{
	$out = array();

	foreach ($template['graph']['edges'] as $edge) {
		if (($edge['from'] === $box) && ($edge['on'] === $on)) {
			$out[] = $edge['to'];
		}
	}

	return $out;
}

function test_flow_ways_every_graph_passes_the_flow_check()
{
	$walked = 0;

	foreach (array(0, 3) as $channel) {
		foreach (array(true, false) as $sms) {
			foreach (array(true, false) as $products) {
				$templates = flow_ways_test_marked(array('sms' => $sms, 'products' => $products), array('channel' => $channel));

				foreach (flow_ways_test_keys() as $key) {
					$graph = ws_flow_templates_test_filled($templates[$key]);

					pg_assert_same($templates[$key]['graph'], ws_flow_graph_normalize($templates[$key]['graph']), $key . ' is whole');
					pg_assert_same(array(), ws_flow_graph_check($graph), $key . ' has no problem');
					pg_assert_true($templates[$key]['usable'], $key . ' is offered');
					$walked++;
				}
			}
		}
	}

	pg_assert_same(104, $walked);
}

function test_flow_ways_ladder_leaves_on_an_order()
{
	$ladder = flow_ways_test_marked()['win_back_steps'];
	$plain = flow_ways_test_marked(array('sms' => false))['win_back_steps'];

	pg_assert_same(array(array('event' => 'order.created'), array('event' => 'marketplace.order.imported')), $ladder['graph']['leave']);
	pg_assert_same(array(), ws_flow_leave_problems($ladder['graph']), 'the rule may stand on this start');
	pg_assert_same(array('sms'), flow_ways_test_next($ladder, 'week', 'done'));
	pg_assert_same(array('second'), flow_ways_test_next($ladder, 'went', 'no'), 'an SMS that did not leave is an e-mail');
	pg_assert_same(array('second'), flow_ways_test_next($plain, 'week', 'done'));
	pg_assert_false(isset(flow_ways_test_boxes($plain)['sms']));

	// A message that failed does not stop the call.
	pg_assert_same(array('week'), flow_ways_test_next($ladder, 'first', 'failed'));
	pg_assert_same(array('call', 'group'), flow_ways_test_next($ladder, 'again', 'done'));

	// The setup keeps the rule.
	$applied = ws_flow_template_apply($ladder, $ladder['graph'], array('group' => 3));
	pg_assert_same($ladder['graph']['leave'], $applied['leave']);
	pg_assert_same(3, array_column($applied['nodes'], null, 'id')['group']['config']['group_id']);
}

// What sells asks consent as it runs, what answers the customer does not.
// An approval whose time runs out, or that is taken back, ends the run as
// failed when no line leaves on it.
function test_flow_ways_unanswered_approval_has_a_way()
{
	$seen = 0;

	foreach (flow_ways_test_marked() as $key => $template) {
		if (!in_array($key, flow_ways_test_keys(), true)) {
			continue;
		}

		foreach ($template['graph']['nodes'] as $node) {
			if ($node['kind'] === 'approval') {
				pg_assert_true((bool) flow_ways_test_next($template, $node['id'], 'expired'), $key . ', ' . $node['id'] . ' unanswered');
				pg_assert_true((bool) flow_ways_test_next($template, $node['id'], 'withdrawn'), $key . ', ' . $node['id'] . ' taken back');
				$seen++;
			}
		}
	}

	pg_assert_same(6, $seen, 'every approval was read');
}

function test_flow_ways_purpose_of_each_message()
{
	$purposes = array();

	foreach (array_intersect_key(flow_ways_test_marked(), array_flip(flow_ways_test_keys())) as $key => $template) {
		foreach (flow_ways_test_boxes($template) as $id => $box) {
			if (in_array($box['kind'], array('email', 'sms'), true)) {
				// The weekly report goes to an address typed in the setup.
				pg_assert_same(($key === 'weekly_round') ? 'typed' : 'record_person', $box['config']['recipient'], $key . ' ' . $id);
				$purposes[$key . '.' . $id] = $box['config']['purpose'];
			}
		}
	}

	ksort($purposes);
	pg_assert_same(array('after_course.done' => 'info', 'after_course.next' => 'marketing', 'application_scored.thank' => 'info', 'before_event.mail' => 'info',
		'credit_ending.mail' => 'info', 'quote_two_ways.no' => 'info', 'return_two_ways.no' => 'info', 'return_two_ways.yes' => 'info', 'weekly_round.mail' => 'info', 'win_back_steps.first' => 'marketing', 'win_back_steps.second' => 'marketing',
		'win_back_steps.sms' => 'marketing'), $purposes);
}

// The site in Turkish, the person in English: the customer's e-mail and the
// post's brief in Turkish, the task in English.
function test_flow_ways_languages()
{
	$templates = flow_ways_test_marked(array(), array('site_language' => 'tr'));
	$return = flow_ways_test_boxes($templates['return_two_ways']);

	pg_assert_contains('Merhaba,', $return['yes']['config']['body']);
	pg_assert_contains('Receive the return', $return['take']['config']['title']);
	pg_assert_contains('Merhaba,', flow_ways_test_boxes($templates['win_back_steps'])['sms']['config']['text']);
	pg_assert_contains('Call {{trigger.name}}', flow_ways_test_boxes($templates['win_back_steps'])['call']['config']['title']);
	pg_assert_contains('{{node.ask.answer|', $return['no']['config']['body'], 'a refusal without a reason keeps its fallback');
}

// A date further than a delay box may wait is looked at again each month.
function test_flow_ways_far_dates()
{
	pg_assert_true(WS_FLOW_WAYS_NEAR_DAYS < WS_FLOW_DELAY_MAX / 1440, 'what is not far is within a delay box');
	pg_assert_true(WS_FLOW_WAYS_REST_DAYS * WS_FLOW_BACK_MAX > 3 * 365, 'the rests reach years ahead');
	pg_assert_true(WS_FLOW_WAYS_REST_DAYS < WS_FLOW_WAYS_NEAR_DAYS - 7, 'a rest never passes the moment waited for');

	foreach (array('before_event' => array('{{trigger.start_at}}', 1), 'credit_ending' => array('{{trigger.expires_at}}', 7)) as $key => $expected) {
		$template = flow_ways_test_marked()[$key];
		$until = flow_ways_test_boxes($template)['until']['config'];

		pg_assert_same($expected, array($until['at'], $until['amount']), $key);
		pg_assert_same('end', $until['passed'], $key . ' writes nothing late');
		pg_assert_same(array('rest'), flow_ways_test_next($template, 'far', 'yes'));
		pg_assert_same(array('rest'), flow_ways_test_next($template, 'again', 'yes'));
		pg_assert_same(array('until'), flow_ways_test_next($template, 'far', 'no'));
		pg_assert_same(array('until'), flow_ways_test_next($template, 'again', 'no'));

		$back = array_values(array_filter($template['graph']['edges'], function ($edge) { return !empty($edge['back']); }));
		pg_assert_same(array(array('again', 'rest', WS_FLOW_BACK_MAX)), array(array($back[0]['from'], $back[0]['to'], $back[0]['back'])));
		pg_assert_same(1, count($back));
	}
}

function test_flow_ways_assistant_never_above_proposes()
{
	$marked = flow_ways_test_marked();
	$job = flow_ways_test_boxes($marked['assistant_daily'])['job']['config'];
	$levels = array_unique(array_values($job['areas']));
	sort($levels);

	// What makes a picture or a design is off, as nobody has said it may.
	pg_assert_same(array('off', 'propose', 'read'), $levels);
	pg_assert_same('off', $job['areas']['makes']);
	pg_assert_false($job['tier3']);
	pg_assert_false($job['publish']);
	pg_assert_same(array('none'), flow_ways_test_next($marked['assistant_daily'], 'job', 'nothing'));

	pg_assert_false(isset(flow_ways_test_marked(array('assist' => null))['assistant_daily']), 'not for a person who may not build the box');

	foreach (array('assist', 'assist_level', 'ai', 'update') as $code) {
		$template = flow_ways_test_marked(array('assist' => array('lack' => $code, 'assistant' => 'ai')))['assistant_daily'];
		pg_assert_false($template['usable'], $code);
		pg_assert_same($code, $template['unusable_code']);
		pg_assert_true($template['unusable_reason'] !== '', $code);
	}
}

function test_flow_ways_what_a_site_lacks()
{
	pg_assert_contains('contact group filled by hand', flow_ways_test_marked(array('hand_groups' => false))['win_back_steps']['unusable_reason']);
	pg_assert_false(isset(flow_ways_test_marked(array('no_order' => false))['win_back_steps']), 'no right for the start');

	// The store is off: dimmed, though nobody may use the start then.
	$off = flow_ways_test_marked(array('no_order' => false, 'hand_groups' => false), array('modules' => array('store' => false, 'erp' => true)))['win_back_steps'];
	pg_assert_contains('online store', $off['unusable_reason']);
	pg_assert_false(isset($off['lack']), 'the code stays on the server');
}

// A refused change is written to the customer, one whose e-mail did not go
// is a task, and what they read names nothing in the staff's language.
function test_flow_ways_quote_two_ways()
{
	$quote = flow_ways_test_marked(array(), array('site_language' => 'tr'))['quote_two_ways'];
	$boxes = flow_ways_test_boxes($quote);

	pg_assert_same('erp.quote.change_requested', $boxes['start']['config']['event']);
	pg_assert_same(array('work'), flow_ways_test_next($quote, 'ask', 'approved'));
	pg_assert_same(array('no'), flow_ways_test_next($quote, 'ask', 'rejected'));
	pg_assert_same(array('call'), flow_ways_test_next($quote, 'no', 'failed'));
	pg_assert_same(array('call'), flow_ways_test_next($quote, 'went', 'no'), 'a customer without an address');
	pg_assert_same(array(), flow_ways_test_next($quote, 'went', 'yes'));

	$read = $boxes['no']['config']['subject'] . $boxes['no']['config']['body'];
	pg_assert_contains('Merhaba,', $read);
	pg_assert_contains('{{trigger.number}}', $read);
	pg_assert_false(strpos($read, '{{customer}}') !== false, 'empty in a run about a quote');
	pg_assert_false(strpos($read, '{{record') !== false, 'worded for the staff');
	pg_assert_contains('Rework the quote', $boxes['work']['config']['title'], 'the task in the language of who sets it up');

	// No ERP: dimmed with the sentence. No right for its quotes: left out.
	$fill = ws_flow_templates_usable_test_fill();
	$events = array_values(array_diff($fill['events'], array('erp.quote.change_requested')));
	$off = flow_ways_test_marked(array(), array('modules' => array('store' => true, 'erp' => false), 'events' => $events, 'site_events' => $events))['quote_two_ways'];
	pg_assert_same(array(false, 'erp'), array($off['usable'], $off['unusable_code']));
	pg_assert_true($off['unusable_reason'] !== '');
	pg_assert_false(isset(flow_ways_test_marked(array(), array('events' => $events))['quote_two_ways']));
}

function test_flow_ways_weekly_round()
{
	$round = flow_ways_test_marked()['weekly_round'];
	$boxes = flow_ways_test_boxes($round);

	pg_assert_same(array('weekly', array(1), '2026-11-02'), array($boxes['start']['config']['repeat'], $boxes['start']['config']['days'], $boxes['start']['config']['date']));
	pg_assert_same('open_amount', $boxes['due']['config']['sum']);
	pg_assert_same(array('mail'), flow_ways_test_next($round, 'post', 'failed'), 'the report still goes by e-mail');
	pg_assert_same(array('time', 'form', 'person', 'channel', 'address'), array_column($round['settings'], 'type'));
	pg_assert_true(WS_FLOW_WAYS_ROUND_MAX <= WS_FLOW_LOOP_EFFECTS_MAX, 'every message listed may open its task');

	// The e-mail starts with the address of whoever sets it up, goes to no
	// customer, and says what the post says.
	$own = flow_ways_test_boxes(flow_ways_test_marked(array(), array('email' => 'me@example.com'))['weekly_round']);
	pg_assert_same('me@example.com', $own['mail']['config']['to']);
	pg_assert_true(($own['mail']['config']['recipient'] ?? 'typed') !== 'record_person');
	pg_assert_same($own['post']['config']['body'], $own['mail']['config']['subject'] . "\n\n" . $own['mail']['config']['body']);

	// Each condition is one the box can read.
	foreach (array('due' => 2, 'low' => 1, 'old' => 3) as $id => $rules) {
		$config = $boxes[$id]['config'];
		pg_assert_same($rules, count(json_decode($config['where'], true)), $id);
		pg_assert_same('', ws_step_where_refusal(ws_step_records_find_columns($config['record']), $config, false, true), $id);
	}

	// A message is taken by one round only: seven days of ages.
	$ages = array_values(array_filter(range(0, 30), function ($age) { return ($age >= 2) && ($age < 9); }));
	pg_assert_same(7, count($ages));
	pg_assert_same(array('2', '9'), array_column(array_slice(json_decode($boxes['old']['config']['where'], true), 1), 'value'));
}

// What a site or a person lacks for the round.
function test_flow_ways_weekly_round_lacks()
{
	foreach (array('store' => array('store' => false, 'erp' => true), 'erp' => array('store' => true, 'erp' => false)) as $code => $modules) {
		$round = flow_ways_test_marked(array('round' => false), array('modules' => $modules))['weekly_round'];
		pg_assert_same(array(false, $code), array($round['usable'], $round['unusable_code']));
		pg_assert_true($round['unusable_reason'] !== '', $code);
	}

	pg_assert_false(isset(flow_ways_test_marked(array('round' => false))['weekly_round']), 'a person who may not read all of it');
}

// The invoices are read with the owner's rights as they stand at each run:
// without them the first list is refused, and nothing leads on from there to
// the post or the e-mail.
function test_flow_ways_weekly_round_without_the_invoice_right()
{
	$round = flow_ways_test_marked()['weekly_round'];
	$record = flow_ways_test_boxes($round)['due']['config']['record'];
	$viewer = array('id' => 5, 'role' => 3, 'member' => true, 'ecommerce' => true, 'forms' => true, 'erp' => false);

	pg_assert_same(array('due'), flow_ways_test_next($round, 'start', 'next'));
	pg_assert_same(array(), flow_ways_test_next($round, 'due', 'failed'));
	pg_assert_false(ws_step_record_get_kind_allowed($viewer, $record));
}

// The gathered list as a sentence reads it.
function test_flow_ways_named_list()
{
	$lists = array(
		array('["A-1","B 2","C"]', false, 'A-1, B 2, C'),
		array('["Çay, demli","24\\" screen","TV 42\\""]', true, 'Çay, demli, 24” screen, TV 42”'),
		array('[]', false, ''),
		array('[]', true, ''),
	);

	foreach ($lists as list($list, $titles, $expected)) {
		$nodes = array();

		foreach (ws_flow_ways_named('names', 'end', $titles) as $id => $box) {
			$nodes[] = array('id' => $id) + $box;
		}

		$graph = ws_flow_graph_normalize(array('nodes' => $nodes, 'edges' => array()));
		$values = ws_flow_pure_values($graph, array('end' => array('list' => $list)));
		pg_assert_same($expected, (string) $values['names']['value'], $list);
	}
}

// Every text of the file is in the Turkish shards.
function test_flow_ways_texts_are_translated()
{
	$map = pg_test_language_map('tr');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates_ways.php'), $matches);
	pg_assert_true(count($matches[1]) > 60, 'texts found');

	foreach ($matches[1] as $text) {
		pg_assert_true(isset($map[stripslashes($text)]), 'translated: ' . stripslashes($text));
	}
}

// Where a post goes is asked only while the person has several places, and
// only one of those is taken; the panel and the API answer it alike.
function test_flow_ways_the_place_for_a_post()
{
	$places = array(array('id' => -4, 'name' => 'News', 'note' => ''), array('id' => 12, 'name' => 'Blog', 'note' => 'x'));
	$columns = array(
		array('id' => 1, 'name' => 'Topic', 'type' => 'text', 'options' => array()),
		array('id' => 2, 'name' => 'Link', 'type' => 'url', 'options' => array()),
		array('id' => 3, 'name' => 'Status', 'type' => 'status', 'options' => array('choices' => array(array('key' => 'a', 'label' => 'A')))),
	);

	foreach (array('product_launch', 'content_calendar') as $key) {
		$build = function ($places) use ($key, $columns) {
			return flow_ways_test_marked(array(), array('places' => $places, 'posts_why' => '', 'recap_ai' => true,
				'tables' => array(array('id' => 6, 'name' => 'Calendar', 'edit' => true, 'columns' => $columns))))[$key];
		};

		foreach (array(array(), array($places[0])) as $few) {
			pg_assert_false(in_array('place', array_column($build($few)['settings'], 'type'), true), $key . ' asks nothing');
			pg_assert_same(array(), ws_api_flow_template_present($build($few))['places']);
		}

		$template = $build($places);
		$setting = array_column($template['settings'], null, 'type')['place'];
		$offered = array(array('id' => -4, 'name' => 'News'), array('id' => 12, 'name' => 'Blog'));
		pg_assert_same(array(array('write', 'home')), $setting['targets'], $key);
		pg_assert_same($offered, $setting['places']);
		pg_assert_same($offered, ws_api_flow_template_present($template)['places']);

		$only = array('settings' => array($setting)) + $template;

		foreach (array(null, 0, 99, array(12), '') as $wrong) {
			$check = ws_flow_template_answers_check($only, array('place' => $wrong));
			pg_assert_same(array(false, 'place'), array($check['ok'], $check['field']), json_encode($wrong));
		}

		$check = ws_flow_template_answers_check($only, array('place' => '-4'));
		$graph = ws_flow_template_apply($only, $template['graph'], $check['values']);
		pg_assert_same(-4, array_column($graph['nodes'], null, 'id')['write']['config']['home'], $key);
	}
}
