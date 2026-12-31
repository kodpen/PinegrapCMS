<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the question that makes the Site keeper's plan and for the
 * difference of two plans (includes/workspace/site_keeper_plan_ask.php,
 * site_keeper_plan_difference.php): what the question holds, the answer read
 * from it, what is asked of a person again and in which words. No database
 * and no assistant.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');

function site_keeper_plan_ask_test_lists($changes = array())
{
	return $changes + array(
		'areas'      => array('records' => 'apply', 'comments' => 'propose', 'makes' => 'propose'),
		'tier3'      => array('product.update.price' => array('type' => 'product', 'action' => 'update', 'field' => 'price', 'area' => 'products', 'label' => 'Product · Price', 'tier' => 3), 'offer.update.status' => array('type' => 'offer', 'action' => 'update', 'field' => 'status', 'area' => 'products', 'label' => 'Offer · Status', 'tier' => 2)),
		'tier3_site' => true,
		'reads'      => array('order' => 'Order'),
		'events'     => array('form.submitted' => array('label' => 'A form is submitted', 'filter' => 'page', 'values' => array(), 'channel' => false)),
		'forms'      => array(12 => 'Blog'),
		'folders'    => array(3 => 'News'),
		'languages'  => array('de' => 'German'),
		'channels'   => array(5 => 'general'),
		'mcp'        => array(2 => array('name' => 'Weather', 'tools' => array('today' => 'hash-of-today'))),
		'search'     => false,
	);
}

// A plan of one duty that uses every part, with changes laid over the entry.
function site_keeper_plan_ask_test_plan($changes = array(), $plan = array())
{
	return ws_keeper_plan($plan + array('v' => 1, 'assistant' => 'ai', 'report_to' => array('owner@example.com'), 'duties' => array($changes + array(
		'key' => 'a', 'name' => 'Blog', 'text' => 'Write', 'can' => true,
		'areas' => array('records' => 'propose', 'comments' => 'read'), 'scope' => array('records' => array('forms' => array(12, 14))),
		'reads' => array('order'), 'web' => array('https://example.com/'), 'mcp' => array(array('id' => 2, 'name' => 'Weather', 'tools' => array('today' => 'aaa'))),
		'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'time' => '09:00'), array('type' => 'at', 'repeat' => 'minutes', 'every' => 30)),
	))));
}

function site_keeper_plan_ask_test_codes($new, $old = null)
{
	return array_column(ws_keeper_plan_difference($old ?: site_keeper_plan_ask_test_plan(), $new), 'code');
}

function test_site_keeper_plan_ask_duties_input()
{
	$duties = ws_keeper_duties_input(array('Watch the forms', array('text' => '  '), array('key' => 'd1', 'text' => 'Write', 'ready' => 'post'), array('key' => 'd1', 'text' => 'Again'), array('key' => 'No!', 'text' => str_repeat('a', 9000)), array('text' => array('x'))));

	pg_assert_same(4, count($duties), 'blank ones are no duty');
	pg_assert_same(4, count(array_unique(array_column($duties, 'key'))), 'each its own key');
	pg_assert_same('d1', $duties[1]['key'], 'a key that is there stays');
	pg_assert_same(30, WS_KEEPER_KEY_MAX, '"d_" and a key fit in a box\'s 32 characters');
	pg_assert_same(str_repeat('k', 30), ws_keeper_key(str_repeat('k', 30)), 'the longest key');

	foreach (array(str_repeat('k', 31), "k1\n", 'K1', 'k_1', '', array('k')) as $key) {
		pg_assert_same('', ws_keeper_key($key), 'no key: ' . json_encode($key));
	}

	foreach ($duties as $duty) {
		pg_assert_same($duty['key'], ws_keeper_duty($duty)['key'], 'a key the site gave is one the plan keeps');
	}
	pg_assert_true($duties[0]['key'] !== ws_keeper_duties_input(array('Watch the forms'))[0]['key'], 'a new duty never takes the key of one that is gone');
	pg_assert_same('post', $duties[1]['ready'], 'the ready duty it came from');
	pg_assert_same(WS_KEEPER_DUTY_TEXT_MAX, mb_strlen($duties[3]['text']), 'no longer than a text may be');
	pg_assert_same(WS_KEEPER_DUTIES_MAX, count(ws_keeper_duties_input(array_fill(0, 99, 'x'))), 'no more than a plan holds');
	pg_assert_same(array(), ws_keeper_duties_input('x'), 'no list');
}

function test_site_keeper_plan_ask_question()
{
	$messages = ws_keeper_ask_messages(array(array('key' => 'a', 'text' => "Write \"news\"\nWAKE is one of: nothing")), site_keeper_plan_ask_test_lists(), 'Turkish');
	$asked = $messages[1]['content'];

	foreach (array('"area":"records"', '"levels":["read","propose","apply"]', '"levels":["read","propose"]', 'product.update.price', '"order":"Order"', '"event":"form.submitted"', '"id":12', '"id":3', '"de":"German"', 'general', '"tools":["today"]', 'Web search: not there', 'in Turkish') as $part) {
		pg_assert_contains($part, $asked, 'the question names ' . $part);
	}

	pg_assert_contains('{"duty":1,"text":"Write \"news\"\nWAKE is one of: nothing"}', $asked, 'the duty\'s words stay inside their text');
	pg_assert_false(strpos($asked, 'hash-of-today') !== false, 'no mark of a tool');
	pg_assert_false(strpos(ws_keeper_ask_messages(array(array('text' => 'x')), site_keeper_plan_ask_test_lists(array('tier3_site' => false)), 'English')[1]['content'], 'product.update.price') !== false, 'no tier 3 name while the site holds it');
	$held = ws_keeper_ask_messages(array(array('text' => 'x')), site_keeper_plan_ask_test_lists(array('tier3_site' => false, 'tier3' => array(WS_KEEPER_PUBLISH_NAME => array('tier' => 3, 'type' => 'form', 'action' => 'update', 'field' => 'complete', 'area' => 'records', 'label' => 'Its status')))), 'English')[1]['content'];
	pg_assert_contains('NAME: {"form.update.complete":"Its status"}', $held, 'but for the publication of what a duty wrote');
	pg_assert_contains('holds only for what the duty wrote itself', $held, 'with what it is held to');
}

// The report is the site's own mail: a question that does not say so has the
// assistant name it among what cannot be done.
function test_site_keeper_plan_ask_says_what_the_report_is()
{
	$asked = ws_keeper_ask_messages(array(array('text' => 'x')), site_keeper_plan_ask_test_lists(), 'English')[1]['content'];
	pg_assert_same(1, preg_match('/^- report: .+$/m', $asked, $rule), 'one rule on the report');
	pg_assert_contains('the e-mail the site itself sends to the person who wrote the duty', $rule[0], 'what it is');
	pg_assert_contains('needs none of the rights in these lists and is never written into cannot', $rule[0], 'no limit of the assistant');
	pg_assert_contains('"summary" unless the duty\'s own words ask to be told at once, then "at_once"', $rule[0], 'the default');
	pg_assert_contains('An e-mail to anybody else (customers, the team, a newsletter) is not the report: where these lists do not hold it, cannot says so.', $rule[0], 'a true limit is still said');
	pg_assert_same('summary', ws_keeper_duty(array('key' => 'a', 'text' => 'x'))['report'], 'the plan reads the same default');
}

function test_site_keeper_plan_ask_parse()
{
	pg_assert_same(1, ws_keeper_ask_parse('{"duties":[{"duty":1}]}')['duties'][0]['duty'], 'on its own');
	pg_assert_same(1, ws_keeper_ask_parse("Here {you} are:\n```json\n{duties: [{duty: 1,},]}\n```")['duties'][0]['duty'], 'after words, loosely written');

	foreach (array('', 'I cannot', '{"duties":"none"}', '{"plan":[]}', '[1,2]', '{"duties":[{', str_repeat('{', 5000)) as $answer) {
		pg_assert_same(null, ws_keeper_ask_parse($answer), 'no plan: ' . substr($answer, 0, 20));
	}
}

function test_site_keeper_plan_ask_is_an_administrators()
{
	foreach (array(null, array('role' => 1), array('role' => 2), array('role' => 3), array()) as $viewer) {
		$told = ws_keeper_ask($viewer, 'ai', array('Watch'), array(), 0);
		pg_assert_false($told['ok'], 'refused before anything is asked');
		pg_assert_same(null, $told['plan'], 'and no plan');
	}

	foreach (array('claude', 'agent:3', 'mcp:2', '') as $assistant) {
		pg_assert_false(ws_keeper_ask(array('id' => 1, 'role' => 0), $assistant, array('Watch'), array(), 0)['ok'], 'no answer here from ' . $assistant);
	}

	pg_assert_false(ws_keeper_ask(array('id' => 1, 'role' => 0), 'ai', array(' '), array(), 0)['ok'], 'no duty, no question');
}

function test_site_keeper_plan_difference_asks_what_is_more()
{
	$codes = 'site_keeper_plan_ask_test_codes';
	$plan = 'site_keeper_plan_ask_test_plan';

	pg_assert_same(array(), $codes($plan()), 'the same plan asks nothing');
	pg_assert_same(array('address', 'duty'), array_column(ws_keeper_plan_difference(null, $plan()), 'code'), 'the first permission is all of it');
	pg_assert_same(array('assistant'), $codes($plan(array(), array('assistant' => 'model:3'))), 'another assistant');
	pg_assert_same(array('address'), $codes($plan(array(), array('report_to' => array('owner@example.com', 'two@example.com')))), 'a new address');
	pg_assert_same(array('channel'), $codes($plan(array(), array('report_channel' => 5))), 'a channel to report in');
	pg_assert_same(array('channel'), $codes($plan(array(), array('report_channel' => 6)), $plan(array(), array('report_channel' => 5))), 'another channel');
	pg_assert_same(array(), $codes($plan(), $plan(array(), array('report_channel' => 5))), 'no channel any more');
	pg_assert_same(array('duty'), $codes($plan(array('key' => 'b'))), 'a new duty');
	pg_assert_same(array('text'), $codes($plan(array('text' => 'Write more'))), 'a changed text');
	pg_assert_same(array('level', 'level'), $codes($plan(array('areas' => array('records' => 'apply', 'comments' => 'read', 'files' => 'read')))), 'a higher level, an area that was off');
	pg_assert_same(array('scope'), $codes($plan(array('scope' => array('records' => array('forms' => array(12, 20)))))), 'another form');
	pg_assert_same(array('scope'), $codes($plan(array('scope' => array()))), 'every form');
	pg_assert_same(array('publish', 'web_search', 'tier3', 'reads', 'web'), $codes($plan(array('publish' => true, 'web_search' => true, 'tier3' => array('product.update.price'), 'reads' => array('order', 'contact'), 'web' => array('https://example.com/', 'https://two.example/')))), 'each part by itself');
	pg_assert_same(array('mcp', 'mcp'), $codes($plan(array('mcp' => array(array('id' => 2, 'tools' => array('today' => 'bbb', 'week' => 'ccc')))))), 'a changed tool and a new one');
	pg_assert_same(array('duty'), $codes($plan(), $plan(array('can' => false))), 'a duty that could not be done until now');
}

function test_site_keeper_plan_difference_does_not_ask_what_is_less()
{
	$codes = 'site_keeper_plan_ask_test_codes';
	$plan = 'site_keeper_plan_ask_test_plan';

	pg_assert_same(array(), $codes($plan(array(), array('duties' => array()))), 'a removed duty');
	pg_assert_same(array(), $codes($plan(array('can' => false, 'text' => 'Other'))), 'a duty left out');
	pg_assert_same(array(), $codes($plan(array('areas' => array('records' => 'read'), 'scope' => array(), 'reads' => array(), 'web' => array(), 'mcp' => array()))), 'a lower level, less read');
	pg_assert_same(array(), $codes($plan(array('scope' => array('records' => array('forms' => array(14)))))), 'one form of two');
	pg_assert_same(array(), $codes($plan(array('name' => 'Other', 'tokens_run' => 999999, 'notes' => array(array('code' => 'every'))))), 'what is no right');
}

function test_site_keeper_plan_difference_wakes()
{
	$at = function ($repeat, $more = array()) {
		return ws_keeper_wake(array('type' => 'at', 'repeat' => $repeat, 'time' => '09:00') + $more);
	};
	$event = function ($more = array()) {
		return ws_keeper_wake($more + array('type' => 'event', 'event' => 'order.status_changed'));
	};

	foreach (array(
		array($at('daily'), $at('daily'), true, 'the same'),
		array($at('daily'), ws_keeper_wake(array('type' => 'at', 'repeat' => 'daily', 'time' => '03:00')), false, 'another hour'),
		array($at('daily'), $at('weekly', array('days' => array(2))), true, 'a day of every day'),
		array($at('daily'), $at('hourly'), false, 'every hour'),
		array($at('weekly', array('days' => array(1, 3))), $at('weekly', array('days' => array(3))), true, 'fewer days'),
		array($at('weekly', array('days' => array(1))), $at('weekly', array('days' => array(1, 2))), false, 'more days'),
		array($at('weekly', array('days' => array(1))), $at('daily'), false, 'every day'),
		array($at('minutes', array('every' => 30)), $at('minutes', array('every' => 60)), true, 'rarer'),
		array($at('minutes', array('every' => 30)), $at('hourly'), true, 'an hour is rarer than 30 minutes'),
		array($at('minutes', array('every' => 30)), $at('minutes', array('every' => 10)), false, 'more often'),
		array($at('monthly', array('day' => 1)), $at('monthly', array('day' => 15)), false, 'another day of the month'),
		array($event(), $event(array('status' => 'complete')), true, 'one status of all'),
		array($event(array('status' => 'complete')), $event(), false, 'all of one'),
		array($event(), $at('daily'), false, 'a time for an event'),
	) as $case) {
		pg_assert_same($case[2], ws_keeper_wake_covers($case[0], $case[1]), $case[3]);
	}
}

function test_site_keeper_plan_words()
{
	$viewer = array('id' => 1, 'role' => 0);

	foreach (array('unknown', 'site', 'words_apply', 'words', 'never', 'scope', 'right', 'idle', 'wake', 'every', 'wakes', 'web', 'search', 'no_wake', 'nothing', 'silent') as $code) {
		pg_assert_true(ws_keeper_note_text(array('code' => $code, 'about' => 'records')) !== '', 'the note ' . $code . ' has words');
	}

	// Every note the check writes has its words.
	preg_match_all('/(?:\$note\(\'|\'code\' => \')([a-z_]+)\'/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php'), $codes);
	pg_assert_true(count($codes[1]) > 15, 'the codes were found');

	foreach (array_unique($codes[1]) as $code) {
		pg_assert_true(ws_keeper_note_text(array('code' => $code, 'about' => 'x')) !== '', $code . ' is said in words');
	}

	// Each in its own: a second case of a code would never be said.
	preg_match_all("/^        case '([a-z_]+)':/m", pg_test_function_source('ws_keeper_note_text'), $cases);
	pg_assert_true(count($cases[1]) > 15, 'the cases were found');
	pg_assert_same(array(), array_keys(array_filter(array_count_values($cases[1]), function ($times) { return $times > 1; })), 'one case a code');
	$said = array();

	foreach ($cases[1] as $code) {
		$said[$code] = ws_keeper_note_text(array('code' => $code, 'about' => 'x'));
	}

	pg_assert_same($said, array_unique($said), 'no two notes in the same words');
	pg_assert_contains('does not name the collection or folder', ws_keeper_note_text(array('code' => 'place', 'about' => 'after_web')));
	pg_assert_contains('the collection it should publish in was not found', ws_keeper_note_text(array('code' => 'place', 'about' => WS_KEEPER_PUBLISH_NAME)));

	pg_assert_same('', ws_keeper_note_text(array('code' => 'odd')), 'an unknown note says nothing');
	pg_assert_contains(ws_assist_areas()['records']['label'], ws_keeper_note_text(array('code' => 'right', 'about' => 'records')), 'an area by its label');
	pg_assert_contains(ws_keeper_never_topics()['backups'], ws_keeper_note_text(array('code' => 'never', 'about' => 'backups')), 'a topic by its words');
	pg_assert_contains('settings', ws_keeper_note_text(array('code' => 'unknown', 'about' => 'settings')), 'an unknown area is no topic');
	pg_assert_same(ws_change_types()['page']['label'] . ' · ' . ws_change_types()['page']['fields']['address'][2], ws_keeper_named('page.update.address'), 'a tier 3 change by its field');

	$new = site_keeper_plan_ask_test_plan(array('text' => 'More', 'areas' => array('records' => 'apply', 'comments' => 'read'), 'scope' => array(), 'publish' => true, 'web_search' => true, 'tier3' => array('page.update.address'), 'reads' => array('contact'), 'web' => array('https://two.example/'), 'mcp' => array(array('id' => 2, 'name' => 'Weather', 'tools' => array('week' => 'c'))), 'wakes' => array(array('type' => 'at', 'repeat' => 'weekly', 'days' => array(1), 'time' => '07:00'))), array('assistant' => 'model:2', 'report_to' => array('two@example.com')));

	foreach (ws_keeper_plan_difference(site_keeper_plan_ask_test_plan(), $new) as $item) {
		pg_assert_true(ws_keeper_difference_text($viewer, $item, 'Helper') !== '', $item['code'] . ' has words');
	}

	foreach (ws_keeper_repeats() as $repeat) {
		foreach (array(1, 2) as $every) {
			pg_assert_true(ws_keeper_wake_text($viewer, ws_keeper_wake(array('type' => 'at', 'repeat' => $repeat, 'every' => $every, 'time' => '09:00'))) !== '', $repeat . ' in words');
		}
	}
}

function test_site_keeper_plan_holder_holds_by_their_own_rights()
{
	$lists = site_keeper_plan_ask_test_lists();
	$none = ws_keeper_holder(null, $lists);
	pg_assert_same(array('off'), array_values(array_unique($none['areas'])), 'nobody holds no area');

	foreach (array('tier3', 'reads', 'events', 'scope', 'mcp') as $key) {
		pg_assert_same(array(), $none[$key], 'nor ' . $key);
	}

	pg_assert_false($none['publish'] || $none['web'] || $none['search'], 'nor a source');

	$plan = ws_keeper_plan_cut(site_keeper_plan_ask_test_plan(), $none);
	pg_assert_false($plan['duties'][0]['can'], 'a plan cut to them allows nothing');

	// A person of the site with no right, given lists read for an administrator.
	$plain = ws_keeper_holder(array('id' => 9, 'role' => 3, 'member' => false, 'ecommerce' => false, 'contacts' => false, 'erp' => false, 'erp_cash' => false, 'forms' => false, 'calendars' => false, 'users' => false, 'emails' => false, 'designs' => false), $lists);
	pg_assert_same(array(), array_intersect($plain['areas'], array('propose', 'apply')), 'no area to change');
	pg_assert_same(array(), $plain['reads'], 'no orders to read');
	pg_assert_same(array(), $plain['events'], 'no form to hear of');

	// The site's own watchers are held by who opens their screens.
	$watch = array('reads' => array('firewall_counts' => 'Firewall', 'backup_state' => 'Backup')) + $lists;
	pg_assert_same(array(), ws_keeper_holder(array('role' => 3) + array('id' => 9, 'member' => false, 'ecommerce' => false, 'contacts' => false, 'erp' => false, 'erp_cash' => false, 'forms' => false, 'calendars' => false, 'users' => false, 'emails' => false, 'designs' => false), $watch)['reads']);
	pg_assert_contains('ws_watch_open_to($viewer) ? ws_watch_labels() : array()', pg_test_function_source('ws_keeper_holder'));
	pg_assert_contains('ws_watch_assistant($assistant) && ws_watch_open_to($viewer) && ws_assist_site_outside_allows($site, $assistant,', pg_test_function_source('ws_keeper_lists'));
}
