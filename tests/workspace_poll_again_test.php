<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for taking a poll back and asking it again (poll_again.php): who
 * the asker is, a taken-back poll refusing votes and writing no result, the
 * new poll's data, and the API's routes and answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_again.php');

function ws_poll_again_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// A person asks with their own message; an application with its own.
function test_ws_poll_is_asker()
{
	$poll = array('created_by' => 4);
	$person = array('sender_kind' => 'user', 'sender_id' => 4);
	$agent = array('sender_kind' => 'app', 'sender_id' => 21);

	pg_assert_true(ws_poll_is_asker($poll, $person, 4), 'the person who asked');
	pg_assert_false(ws_poll_is_asker($poll, $person, 5), 'somebody else');
	pg_assert_false(ws_poll_is_asker($poll, $agent, 4), 'the application\'s owner is not the asker of its poll');
	pg_assert_true(ws_poll_is_asker($poll, $agent, 4, 21), 'the application that asked');
	pg_assert_false(ws_poll_is_asker($poll, $agent, 4, 22), 'another application');
	pg_assert_false(ws_poll_is_asker($poll, $person, 4, 21), 'an application never changes a person\'s poll');
}

// The box's can_edit and can_withdraw follow the change's asker: an
// application's poll is not the owner's to change.
function test_ws_poll_person_asked()
{
	$poll = array('created_by' => 4);

	pg_assert_true(ws_poll_person_asked($poll, 4, 0), 'the person who asked with their own message');
	pg_assert_false(ws_poll_person_asked($poll, 5, 0), 'somebody else');
	pg_assert_false(ws_poll_person_asked($poll, 4, 21), 'the application\'s owner on the application\'s poll');

	$source = ws_poll_again_test_source('ws_polls_map');
	pg_assert_contains("'own_question'   => \$own_question", $source, 'can_edit and can_withdraw use the asker test');
	pg_assert_contains("'can_edit'   => \$rights['can_edit']", $source, 'can_edit comes from the rights');
	pg_assert_contains("'can_withdraw'        => \$rights['can_withdraw']", $source, 'can_withdraw comes from the same rights');
}

// A poll taken back takes no vote, before its closing time is looked at.
function test_ws_poll_vote_state_withdrawn()
{
	$poll = array('id' => 3, 'closed_at' => 0, 'closes_at' => time() - 60, 'withdrawn_at' => time() - 10);
	$state = ws_poll_vote_state($poll, false);

	pg_assert_false($state['ok']);
	pg_assert_same('withdrawn_at', $state['field']);
	pg_assert_false($state['expired'], 'a taken-back poll is not closed by a refused vote');
	pg_assert_true(ws_poll_withdrawn($poll));
	pg_assert_false(ws_poll_withdrawn(array('closed_at' => 0)), 'a poll made before the column');
}

// An agent question taken back is called a question, as its box calls it,
// wherever a taken-back poll is refused.
function test_ws_poll_withdrawn_is_called_what_it_is()
{
	$poll = array('id' => 3, 'closed_at' => 0, 'closes_at' => 0, 'withdrawn_at' => time() - 10, 'agent_question' => 0);

	pg_assert_same(lang('The poll was taken back.'), ws_poll_vote_state($poll, false)['error'], 'a poll');
	pg_assert_same(lang('The question was taken back.'), ws_poll_vote_state(array('agent_question' => '1') + $poll, false)['error'], 'an agent question');
	pg_assert_contains('ws_poll_withdrawn_text($poll)', ws_poll_again_test_source('ws_poll_withdraw_check'), 'taken back twice');
}

// What is sent replaces the old poll's; options keep their parts, not ids.
function test_ws_poll_again_data()
{
	$old = array('question' => 'Hangisi?', 'multiple' => true, 'anonymous' => false,
		'options' => array(array('id' => 7, 'label' => 'Elma', 'description' => 'Kırmızı'), array('id' => 8, 'label' => 'Armut')));

	$same = ws_poll_again_data($old, array());
	pg_assert_same('Hangisi?', $same['question']);
	pg_assert_true($same['multiple']);
	pg_assert_same(array(array('label' => 'Elma', 'description' => 'Kırmızı'), array('label' => 'Armut')), $same['options'], 'parts carried, ids dropped');
	pg_assert_same(0, $same['closes_at'], 'the closing moment is not carried');

	$changed = ws_poll_again_data($old, array('question' => 'Yeni?', 'options' => array('A', 'B'), 'multiple' => false));
	pg_assert_same('Yeni?', $changed['question']);
	pg_assert_same(array('A', 'B'), $changed['options']);
	pg_assert_false($changed['multiple']);
	pg_assert_true(ws_poll_input($changed)['ok'], 'held to the rules of a new poll');
}

// A taken-back poll writes no result, is never closed by its time, and is
// neither changed nor closed.
function test_ws_poll_withdrawn_writes_no_result()
{
	$close = ws_poll_again_test_source('ws_poll_close');
	pg_assert_true(strpos($close, "withdrawn_at") < strpos($close, 'UPDATE ws_polls SET closed_at'), 'returns before closing');
	pg_assert_contains('withdrawn_at = 0', ws_poll_again_test_source('ws_polls_autoclose'));
	pg_assert_contains('ws_poll_withdrawn_text($poll)', ws_poll_again_test_source('ws_poll_edit_check'));
	pg_assert_contains("lang('The poll was taken back.')", ws_poll_again_test_source('ws_guest_vote'));
	pg_assert_contains('ws_poll_is_asker(', ws_poll_again_test_source('ws_poll_edit_check'), 'the change knows the asking application');
}

// Asking again creates first and takes the old one back only while open.
function test_ws_poll_ask_again_order()
{
	$source = ws_poll_again_test_source('ws_poll_ask_again');
	pg_assert_true(strpos($source, 'ws_poll_create(') < strpos($source, 'ws_poll_withdraw_write('), 'nothing changes when the new poll is refused');
	pg_assert_contains("again_of = '", $source);
	pg_assert_contains('ws_poll_open_now($poll)', $source, 'an answered or closed poll stays');
}

// The API: the routes, the asker's application, the dry runs, the answer.
function test_ws_api_polls_withdraw_and_again()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('workspace.polls.withdraw' => '/workspace/polls/{id}/withdraw', 'workspace.polls.again' => '/workspace/polls/{id}/again') as $id => $path) {
		pg_assert_true(isset($routes[$id]), $id);
		pg_assert_same($path, $routes[$id]['path']);
		pg_assert_true(!empty($routes[$id]['dry_run']), $id . ' rehearses');
	}

	pg_assert_same(201, $routes['workspace.polls.again']['status']);

	foreach (array('ws_api_polls_withdraw', 'ws_api_polls_again', 'ws_api_polls_update') as $handler) {
		$source = ws_poll_again_test_source($handler);
		pg_assert_contains('ws_api_poll_asker_app(', $source, $handler . ' lets the asking application in');
		pg_assert_true(strpos($source, '_check(') < strpos($source, 'api_dry_run_stop('), $handler . ': a dry run meets the checks');
	}

	pg_assert_contains('ws_api_own_words_only(', ws_poll_again_test_source('ws_api_poll_asker_app'), 'a person\'s poll stays their own words');
}

// The poll's answer carries the take-back and ask-again fields, null for none.
function test_ws_api_poll_present_again_fields()
{
	$present = ws_api_poll_present(array('id' => 9, 'closes_at' => 0, 'voters' => 0, 'options' => array(), 'result_id' => 0,
		'withdrawn' => true, 'withdrawn_at' => 1793091600, 'again_of' => 0, 'asked_again' => 12, 'asked_again_message' => 340));

	pg_assert_same(array_keys(ws_api_poll_schema()), array_keys($present), 'declared fields in order');
	pg_assert_true($present['withdrawn']);
	pg_assert_same(api_time(1793091600), $present['withdrawn_at']);
	pg_assert_same(null, $present['again_of']);
	pg_assert_same(12, $present['asked_again']);
	pg_assert_same(340, $present['asked_again_message_id']);
	pg_assert_false($present['can_withdraw'], 'false unless the screen says so');
}

// A poll whose closing time has passed is closed, though nothing has
// written closed_at yet: taking it back would lose its result.
function test_ws_poll_open_now()
{
	$now = 1000000;

	pg_assert_true(ws_poll_open_now(array('closed_at' => 0, 'closes_at' => 0, 'withdrawn_at' => 0), $now), 'open until closed');
	pg_assert_true(ws_poll_open_now(array('closed_at' => 0, 'closes_at' => $now + 60, 'withdrawn_at' => 0), $now), 'closes later');
	pg_assert_false(ws_poll_open_now(array('closed_at' => 0, 'closes_at' => $now, 'withdrawn_at' => 0), $now), 'its time came');
	pg_assert_false(ws_poll_open_now(array('closed_at' => 0, 'closes_at' => $now - 3600, 'withdrawn_at' => 0), $now), 'its time passed, not closed yet');
	pg_assert_false(ws_poll_open_now(array('closed_at' => $now - 5, 'closes_at' => 0, 'withdrawn_at' => 0), $now), 'closed');
	pg_assert_false(ws_poll_open_now(array('closed_at' => 0, 'closes_at' => 0, 'withdrawn_at' => $now - 5), $now), 'taken back');

	pg_assert_true(ws_poll_expired(array('closed_at' => 0, 'closes_at' => $now - 1, 'withdrawn_at' => 0), $now), 'past its time, waiting for its result');
	pg_assert_false(ws_poll_expired(array('closed_at' => $now - 1, 'closes_at' => $now - 1, 'withdrawn_at' => 0), $now), 'already closed');
	pg_assert_false(ws_poll_expired(array('closed_at' => 0, 'closes_at' => $now - 1, 'withdrawn_at' => 5), $now), 'taken back writes no result');

	pg_assert_contains('ws_poll_open_now(', ws_poll_again_test_source('ws_poll_withdraw_check'), 'the take-back refuses a poll past its time');
	pg_assert_contains('closes_at = 0 OR closes_at >', ws_poll_again_test_source('ws_poll_withdraw_write'), 'the write keeps the rule too');

	$again = ws_poll_again_test_source('ws_poll_ask_again');
	pg_assert_contains('ws_poll_expired(', $again, 'asking again closes a poll past its time with its result');
	pg_assert_contains('ws_poll_close(null', $again, 'asking again closes a poll past its time with its result');
}

// Asking again carries an option's picture only while a message of the
// channel still shows it; a lost one would refuse the whole ask-again.
function test_ws_poll_parts_keep_pictures()
{
	$parts = array(
		array('label' => 'A', 'file_id' => 7),
		array('label' => 'B', 'file_id' => 9),
		array('label' => 'C', 'file_id' => 0),
	);
	$kept = ws_poll_parts_keep_pictures($parts, array(7));

	pg_assert_same(7, $kept[0]['file_id'], 'a picture still posted stays');
	pg_assert_same(0, $kept[1]['file_id'], 'a lost picture is left out');
	pg_assert_same('B', $kept[1]['label'], 'the option stays');
	pg_assert_same(0, $kept[2]['file_id']);

	pg_assert_contains('ws_poll_parts_keep_pictures(', ws_poll_again_test_source('ws_poll_again_check'), 'the ask-again carries only the pictures still posted');
}

// A poll of an earlier version of a cleared conversation is kept as it was:
// its box offers no change, take-back, ask-again or close, which would each
// be refused, as it offers no vote.
function test_ws_poll_asker_rights_in_past()
{
	$open = array('closed' => false, 'withdrawn' => false, 'in_past' => false, 'agent_question' => false,
		'own_question' => true, 'can_post' => true, 'again_ready' => true, 'closer' => true);
	$rights = ws_poll_asker_rights($open);

	pg_assert_true($rights['can_edit'], 'the asker changes an open poll');
	pg_assert_true($rights['can_close'], 'the asker closes an open poll');
	pg_assert_true($rights['can_withdraw'], 'the asker takes an open poll back');
	pg_assert_true($rights['can_ask_again'], 'the asker asks again');

	$past = ws_poll_asker_rights(array('in_past' => true) + $open);

	pg_assert_false($past['can_edit'], 'no change in an earlier version');
	pg_assert_false($past['can_close'], 'no close in an earlier version');
	pg_assert_false($past['can_withdraw'], 'no take-back in an earlier version');
	pg_assert_false($past['can_ask_again'], 'no ask-again in an earlier version');

	$closed = ws_poll_asker_rights(array('closed' => true) + $open);

	pg_assert_false($closed['can_edit'], 'a closed poll is not changed');
	pg_assert_false($closed['can_close'], 'a closed poll is not closed again');
	pg_assert_false($closed['can_withdraw'], 'a closed poll keeps its result');
	pg_assert_true($closed['can_ask_again'], 'a closed poll may be asked again');

	$question = ws_poll_asker_rights(array('agent_question' => true) + $open);

	pg_assert_false($question['can_close'], 'an agent question closes itself');

	$other = ws_poll_asker_rights(array('own_question' => false) + $open);

	pg_assert_false($other['can_edit'], 'only the asker changes it');
	pg_assert_false($other['can_withdraw'], 'only the asker takes it back');
	pg_assert_false($other['can_ask_again'], 'only the asker asks again');
	pg_assert_true($other['can_close'], 'whoever runs the channel closes it');

	$map = ws_poll_again_test_source('ws_polls_map');
	pg_assert_contains('ws_poll_asker_rights(', $map, 'the box asks the rights');
}

// The write is conditional (open, not closed, not past its time): when an
// answer or a close lands between the check and the write, nothing was taken
// back and the asker is told so, rather than an ok that greys nothing.
function test_ws_poll_withdraw_reports_a_write_that_changed_nothing()
{
	$source = ws_poll_again_test_source('ws_poll_withdraw');

	pg_assert_true((bool) preg_match('/if\s*\(\s*!\s*ws_poll_withdraw_write\(/', $source), 'the write\'s answer is read');
	pg_assert_contains("lang('The poll is closed.')", $source);
}

function test_ws_question_taken_back_is_no_poll_in_what_it_leaves()
{
	$write = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/poll_vote_write.php');
	pg_assert_contains("'error' => ws_poll_withdrawn_text(\$poll)", $write, 'an answer that came late');
	pg_assert_false(strpos($write, 'The poll was taken back.') !== false);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($js, 'agentQuestionNode: function (message)');
	$box = substr($js, (int) $start, strpos($js, "t('poll_asked_again')", (int) $start) - (int) $start);
	pg_assert_contains("t('aq_earlier')", $box, 'the link to the question asked before');
	pg_assert_false(strpos($box, "t('poll_earlier')") !== false);
}
