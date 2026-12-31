<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow started by bought access that ends soon (access.ending):
 * the start box's "Days before the last day", which events a box starts on,
 * what the event carries, and the fields its e-mail box builds as the mail
 * goes (includes/workspace/flow_mail_fields_access.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/flow_mail_access_run.php');

function test_workspace_flow_access_ending_days_are_kept_by_the_start_box()
{
	$days = function ($config) {
		return ws_flow_anchor_normalize('event', $config + array('event' => 'access.ending'))['days_before'] ?? null;
	};

	pg_assert_same(7, $days(array()), 'a new box');
	pg_assert_same(30, $days(array('days_before' => '30')));
	pg_assert_same(1, $days(array('days_before' => 0)), 'at least one day');
	pg_assert_same(90, $days(array('days_before' => 91)), 'at most ninety');
	pg_assert_same(1, $days(array('days_before' => '')), 'an emptied field');
	pg_assert_same(1, $days(array('days_before' => 'soon')), 'a word, as the days of a customer who stopped ordering');

	$kept = ws_flow_anchor_normalize('event', array('event' => 'access.ending', 'days_before' => 30));

	pg_assert_same($kept, ws_flow_anchor_normalize('event', $kept), 'saved again as it is');
	pg_assert_same(30, ws_flow_anchor_rule('event', $kept)['days_before'] ?? null, 'and by the rule the flow waits with');
	pg_assert_false(array_key_exists('days_before', ws_flow_anchor_normalize('event', array('event' => 'credit.expiring', 'days_before' => 30))), 'no other event takes it');
	pg_assert_contains("\$out['days_before'] = pg_event_days_before(\$rule['days_before'] ?? null);", pg_test_function_source('ws_scheduled_rule_input'), 'the rule as checked keeps it');
}

function test_workspace_flow_access_ending_starts_on_its_own_days_alone()
{
	$rule = array('type' => 'event', 'event' => 'access.ending', 'days_before' => 7);
	$told = function ($days) {
		return array('user_id' => 11, 'folder_id' => 5, 'last_day' => '2027-05-10', 'days_before' => $days, 'order_id' => 3);
	};

	pg_assert_true(ws_events_rule_matches($rule, 'access.ending', $told(7)));
	pg_assert_false(ws_events_rule_matches($rule, 'access.ending', $told(30)), 'another box\'s number');
	pg_assert_true(ws_events_rule_matches(array('days_before' => 30) + $rule, 'access.ending', $told(30)));
	pg_assert_true(ws_events_rule_matches(array_diff_key($rule, array('days_before' => 1)), 'access.ending', $told(7)), 'a rule without the number is one of seven');
	pg_assert_false(ws_starts_still_meant(array(array('days_before' => 14) + $rule), array('event' => 'access.ending', 'payload' => $told(7))), 'a start that waited while the number was changed');
	pg_assert_true(ws_events_rule_matches(array('type' => 'event', 'event' => 'order.created'), 'order.created', array('id' => 3)), 'another event has none');
}

function test_workspace_flow_access_ending_says_its_days()
{
	$text = function ($days) {
		return ws_scheduled_rule_text(array(), array('type' => 'event', 'event' => 'access.ending', 'status' => '', 'days_before' => $days));
	};
	$said = function ($days, $suffix) {
		return lang(array('string' => '{var:1} day{suffix:1} before the last day', 'vars' => $days, 'suffix' => $suffix));
	};

	if (isset(ws_events_catalog()['access.ending'])) {
		pg_assert_contains($said(30, 's'), $text(30));
		pg_assert_contains($said(1, ''), $text(1));
	}

	pg_assert_same('boolean', ws_api_flow_choices_schema()['events'][0]['days_before'] ?? null, 'the API names it beside the start\'s other settings');

	$settings = array_column(array_column(ws_flow_kind_catalogue(), null, 'kind')['event']['settings'], null, 'key');

	pg_assert_same('integer', $settings['days_before']['type'] ?? null);
	pg_assert_true(in_array('days_before', ws_flow_ai_setting_keys(ws_flow_kind_catalogue())['event'], true), 'a patch may set it');
	pg_assert_contains('1-90', ws_flow_ai_catalogue_text(ws_flow_ai_catalogue_hints(ws_flow_kind_catalogue(), array())), 'Pinegrap AI reads what it means');
}

function test_workspace_flow_access_ending_in_a_quick_flow()
{
	$start = array('key' => 'event:access.ending', 'kind' => 'event', 'event' => 'access.ending', 'label' => 'Start', 'name' => 'Start', 'record' => 'order', 'fields' => array());
	$built = ws_flow_quick_graph(array('starts' => array('event:access.ending' => $start), 'groups' => array(array('kinds' => array('notify')))),
		array('start' => 'event:access.ending', 'steps' => array(array('kind' => 'notify', 'config' => array('user_ids' => array(5), 'text' => 'Ends')))));

	pg_assert_same(7, $built['graph']['nodes'][0]['config']['days_before'] ?? null);
}

function test_workspace_flow_access_ending_on_the_canvas()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$body = function ($name) use ($source) {
		$start = (int) strpos($source, "\n    function " . $name . '(');

		return substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);
	};

	pg_assert_contains('delete config.days_before;', $body('eventFields'), 'another event picked');
	pg_assert_contains('config.days_before = events.list[config.event].days_before.first;', $body('eventFields'));
	pg_assert_contains("daysInput(node, 'days_before', info.days_before.first, info.days_before.max)", $body('eventFields'));
	pg_assert_contains("daysInput(node, 'days', 30, 3650)", $body('noOrderFields'), 'the field of a customer who stopped ordering');
	pg_assert_contains("days.addEventListener('change'", $body('daysInput'), 'the number kept is the number shown');
	pg_assert_contains("t('fl_days_before_meta'", $body('startNote'), 'the box says it');
}

// The field's words, against the profile form's.
function test_workspace_flow_access_ending_fields_of_the_editor()
{
	$words = ws_flow_mail_family_words()['access.ending'] ?? array();

	pg_assert_same(pg_access_ending_field_meanings(), array_column($words, 'word', 'key'), 'the profile form\'s words');
	pg_assert_same(array(), array_filter($words, function ($word) { return $word['label'] === ''; }));
	pg_assert_same(array(), array_intersect(array_column($words, 'key'), array_column(ws_flow_event_outputs()['access.ending'], 'key')), 'no start value of the same name');
}

function workspace_flow_access_ending_sent(array $over = array())
{
	$sent = pg_test_flow_mail_access_run($over);

	if (is_array($sent) && isset($sent['error'])) {
		pg_assert_same('', $sent['error'], 'the box ran');
	}

	return $sent;
}

function test_workspace_flow_access_ending_mail_fills_as_the_profile_does()
{
	$sent = workspace_flow_access_ending_sent(array('language' => 'de'));

	if ($sent === null) {
		return;
	}

	pg_assert_same('Yoga course until 2027-05-10/de buy=https://shop.example/reorder.php?p=8 for Ada L', $sent['mail']['body'] ?? null);
	pg_assert_same('Soon no link', $sent['mail']['subject'] ?? null, 'no link in the subject the run keeps');
	pg_assert_same(array('account@example.com'), $sent['mail']['to'], 'to the account\'s address');
	pg_assert_same('de', $sent['person']['language'], 'in the language of the order that sold it');
	pg_assert_same(21, $sent['person']['contact_id'], 'the account\'s contact');

	foreach (array('result', 'context') as $kept) {
		pg_assert_false(strpos(json_encode($sent[$kept], JSON_UNESCAPED_SLASHES), 'reorder.php'), $kept . ' keeps no link');
	}
}

function test_workspace_flow_access_ending_mail_link_is_the_customers_alone()
{
	foreach (array(array('recipient' => 'typed'), array('bcc' => 'copy@example.com')) as $config) {
		$sent = workspace_flow_access_ending_sent(array('config' => $config));

		if ($sent === null) {
			return;
		}

		pg_assert_same('Yoga course until 2027-05-10/ buy=none for Ada L', $sent['mail']['body'] ?? null, json_encode($config));
	}
}

function test_workspace_flow_access_ending_mail_not_due()
{
	$cases = array(
		'bought again'              => array(array('last_day' => '2027-06-09'), 'The access was bought again and now ends later, so nothing was sent.'),
		'no end any more'           => array(array('last_day' => '0000-00-00'), 'The access no longer has a last day, so nothing was sent.'),
		'the access taken back'     => array(array('last_day' => null), 'The access or the order that gave it is no longer there, so nothing was sent.'),
		'returned'                  => array(array('sold' => false), 'The access or the order that gave it is no longer there, so nothing was sent.'),
		'the account gone'          => array(array('account' => false), 'The access or the order that gave it is no longer there, so nothing was sent.'),
		'held by another right'     => array(array('held' => 1), 'The customer keeps the access by another right, so nothing was sent.'),
		'a subscription renews it'  => array(array('subscribed' => 1), 'A subscription goes on renewing the access, so nothing was sent.'),
		'an order out of the owner\'s reach' => array(array('readable' => false), 'may not read the record'),
	);

	foreach ($cases as $case => $given) {
		$sent = workspace_flow_access_ending_sent($given[0]);

		if ($sent === null) {
			return;
		}

		pg_assert_same(null, $sent['mail'], $case . ': no mail');
		pg_assert_contains($given[1], $sent['not_due'] ?: $sent['person']['error'], $case);

		$typed = workspace_flow_access_ending_sent($given[0] + array('config' => array('recipient' => 'typed')));
		pg_assert_same(' until  buy=none for ', $typed['mail']['body'] ?? null, $case . ': a typed address gets the mail, its fields empty');
		pg_assert_same(array('staff@example.com'), $typed['mail']['to'] ?? null);
	}
}

// A last day moved to an earlier one, or gone by while the run waited, does
// not stop the mail; it says the day as it is.
function test_workspace_flow_access_ending_mail_reads_the_day_as_it_is()
{
	$sent = workspace_flow_access_ending_sent(array('last_day' => '2027-05-08'));

	if ($sent !== null) {
		pg_assert_contains('until 2027-05-08/', $sent['mail']['body'] ?? '');
	}
}
