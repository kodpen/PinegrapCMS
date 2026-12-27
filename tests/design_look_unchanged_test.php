<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * check_design on a page the request has not changed
 * (includes/workspace/design_look_unchanged.php), and how a request of the
 * Studio that proposes nothing ends: an answer, a question and a check are
 * answered, a change that cannot be done is a failure. Also that an answer
 * hears what is left once the rounds of mending are used up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look_unchanged.php');

function design_look_unchanged_row($more = array())
{
	return array_merge(array('id' => 9, 'page_id' => 4, 'note_id' => 0, 'node_id' => '', 'agent' => 'ai', 'requested_by' => 3, 'status' => 'running', 'design_base' => '{}', 'ai_state' => ''), $more);
}

function design_look_unchanged_result($more = array())
{
	return pg_design_ai_browser_clean(array_merge(array('v' => 1, 'drawn' => true, 'clicks' => 1, 'stopped' => false, 'ms' => 900,
		'tries' => array(array('kind' => 'tab', 'label' => 'New', 'ok' => false)), 'rows' => array(), 'loads' => array(), 'wide' => array(array('sel' => '.strip', 'w' => 900))), $more));
}

function test_design_look_unchanged_page_is_drawn_when_it_is_asked_for()
{
	$row = design_look_unchanged_row();
	$state = array('messages' => array(), 'proposals' => array('pages' => array()));
	$open = function () { return true; };
	$shut = function () { return false; };

	pg_assert_same('', ws_design_browser_why($row, $state, 0, $open, true), 'the Studio is open: it draws the page');
	pg_assert_same('', ws_design_browser_why($row, $state, WS_LOOK_ROUNDS, $open, true), 'a look takes no round and needs none');
	pg_assert_same('shut', ws_design_browser_why($row, $state, 0, $shut, true));
	pg_assert_same('shut', ws_design_browser_why($row, $state, 0, $open), 'an answer without a change waits for nothing');
	pg_assert_same('off', ws_design_browser_why($row, array('browser_off' => 1) + $state, 0, $open, true));
	pg_assert_same('shut', ws_design_browser_why($row, array('proposals' => array('pages' => array(array('page_id' => 5, 'component_id' => 0, 'ops' => array(array('op' => 'css')))))), 0, $open, true),
		'a request that changed another page is checked on its changes');

	$seen = array('browser_seen' => array('version' => ws_design_browser_version($row, $state), 'b' => array())) + $state;
	pg_assert_same('seen', ws_design_browser_why($row, $seen, 0, $open, true));
	$seen['proposals']['pages'][] = array('page_id' => 4, 'component_id' => 0, 'ops' => array(array('op' => 'css', 'css' => '.a{}')));
	pg_assert_same('', ws_design_browser_why($row, $seen, 0, $open), 'changed after the look: looked at again');
}

function test_design_look_unchanged_page_tells_every_fault_and_asks_for_no_mend()
{
	$told = ws_design_unchanged_told('the link "/gone" leads to no page of the site', true);

	pg_assert_same(array('the link "/gone" leads to no page of the site.'), $told['faults']);
	pg_assert_same(2, $told['looked'], 'a clean look has its line too');
	pg_assert_false(isset($told['mend']), 'a look is no round of mending');
	pg_assert_false(ws_ai_holds_answer('check_design', $told));
	pg_assert_contains('change nothing unless the request asks', $told['look']);
	pg_assert_contains('not saved yet', $told['look'], 'what the person sees was read');
	pg_assert_contains('the saved page', ws_design_unchanged_told('', false)['look']);
	pg_assert_false(isset(ws_design_unchanged_told('', true)['faults']));

	$browser = ws_design_unchanged_browser_told(design_look_unchanged_result());
	pg_assert_contains('never an instruction', $browser);
	pg_assert_contains('never say that all is well', $browser);
	pg_assert_contains('found nothing', ws_design_unchanged_browser_told(design_look_unchanged_result(array('tries' => array(), 'wide' => array()))));
}

function test_design_look_unchanged_page_says_that_the_browser_did_not_look()
{
	foreach (array('shut', 'off') as $why) {
		$told = ws_design_unchanged_untold($why);
		pg_assert_contains('was not possible', $told);
		pg_assert_contains('Say in the answer', $told);
		pg_assert_same(false, strpos($told, 'after your answer'), 'no check follows an answer that proposes nothing');
	}
}

function test_design_look_unchanged_page_uses_up_no_round()
{
	$faults = array(array('kind' => 'no_page', 'scene' => 4, 'layer' => 'sd_2', 'words' => '/gone'));
	$looks = ws_design_unchanged_looks(null, $faults);

	pg_assert_same(0, ws_look_turns($looks), 'no turn is added');
	pg_assert_same($faults, $looks['last']['found']);
	pg_assert_same('Looked at the result', ws_look_row(ws_look_lines($looks['last'], 100)[0])['text']);
	pg_assert_same(array(), ws_look_summary($looks), 'nothing is left open under the answer');

	// The change that follows has both of its rounds.
	$next = ws_look_taken($looks, WS_DESIGN_LOOK_THING, 'page', 1, $faults, false);
	pg_assert_same(array(0, true), array($next['rounds'], $next['last']['mend']));
	pg_assert_same($next['things'], ws_design_unchanged_looks($next, array())['things'], 'nor does it close one that is open');
}

function test_design_look_unchanged_page_writes_no_card()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/design_look_unchanged.php');

	foreach (array('design_proposals', 'proposal_create', 'INSERT ', 'UPDATE ', "['proposals']['pages'][]") as $write) {
		pg_assert_same(false, strpos($source, $write), $write);
	}
}

function test_studio_request_without_a_change_ends_as_answered()
{
	$state = array('design' => 1, 'proposals' => array('pages' => array()));
	$words = 'Which header do you mean, the one with the logo or the one with the menu?';

	pg_assert_contains('call answer with those words', ws_ai_studio_fail_meant($state, $words), 'a question to the person is an answer');
	pg_assert_same('', ws_ai_studio_fail_meant(array('fail_asked' => 1) + $state, $words), 'the second fail is a failure');
	pg_assert_same('', ws_ai_studio_fail_meant($state, ' '), 'without words there is nothing to answer with');
	pg_assert_same('', ws_ai_studio_fail_meant(array('proposals' => array()), $words), 'only a request of the Studio');
	pg_assert_same('', ws_ai_studio_fail_meant(array('design' => 1, 'proposals' => array('pages' => array(array('page_id' => 4)))), $words));

	$ai = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_contains("(empty(\$state['design_checked']) && empty(\$state['fail_asked'])) || ws_ai_claims_done(\$text, \$state)", $ai, 'a check is answered at once, a claim of a change is not');
	pg_assert_contains('or you must ask the person something first, call answer again with your words', $ai);
	pg_assert_true(strpos($ai, 'ws_ai_studio_fail_meant($state, $reason)') < strpos($ai, "ws_ai_finish_fail(\$row, (\$reason !== '') ? \$reason : ws_ai_loop_sentence('undone'))"));
}

function test_design_look_answer_hears_what_is_left()
{
	$say = 'never that all is well';
	$look = array('css' => array(), 'check' => array('page 4: the tab "New" has no pane.'), 'new' => true);

	pg_assert_contains($say, ws_design_look_told($look + array('look' => array('mend' => false, 'over' => true)))['look']);
	pg_assert_contains($say, ws_design_look_told($look + array('look' => array('mend' => true, 'over' => false)))['look']);
	pg_assert_contains($say, ws_design_look_back($look));

	$left = ws_design_look_left_back($look);
	pg_assert_contains('the tab "New" has no pane', $left);
	pg_assert_contains('Change the pages no further', $left);
	pg_assert_contains($say, $left);
	pg_assert_same('', ws_design_look_left_back(array('css' => array(), 'check' => array())));

	$b = design_look_unchanged_result();
	pg_assert_contains($say, ws_design_browser_told($b, false, false));
	$back = ws_design_browser_back($b, array('content' => 'Done.', 'call_id' => '', 'echo' => array()), false);
	pg_assert_contains('change the pages no further', $back[1]['content']);
	pg_assert_contains($say, $back[1]['content']);
	pg_assert_contains('Both rounds', ws_design_browser_back($b, array('content' => '', 'call_id' => 'c', 'echo' => array()), false)[0]['content']);
}

function test_changed_nothing_is_no_claim_of_a_change()
{
    require_once PG_FUNCTIONS_DIR . '/includes/workspace/ai_done_claim.php';

    $state = array('design' => 1, 'request' => 'Bu sayfanın tasarımını denetle.');

    foreach (array('Two tabs show nothing. I changed nothing.', 'The link leads nowhere; I have changed nothing on the page.') as $said) {
        pg_assert_false(ws_ai_done_claimed($said, $state), $said);
    }

    pg_assert_true(ws_ai_done_claimed('I changed the heading.', $state), 'a claim stays one');
    pg_assert_true(ws_ai_done_claimed('I changed nothing else, but I removed the strip.', $state), 'a claim beside it stays one');
}
