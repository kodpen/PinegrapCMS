<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the trial of the 3D drawings (tools/drawing_3d_trial.php): its
 * twelve requests, how many drafts each may draw, when the day does not hold
 * what is left, which drawing is a request's picture, its page and its
 * folder; the list a person pastes from; and what the stand-in of the model (tools/pinegrap_ai_stand_in.php)
 * does next.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/pinegrap_ai_stand_in.php');

// Whatever each request draws, the trial never passes its most and each
// request has a draft of its own.
function test_drawing_3d_trial_drafts_stay_within_the_most()
{
	pg_assert_same(range(1, 12), array_keys(drawing_3d_trial_requests()));

	foreach (array(6, 3, 1) as $wants) {
		$drawn = 0;

		for ($after = 11; $after >= 0; $after--) {
			$share = drawing_3d_trial_share($drawn, $after);
			pg_assert_true(($share >= 1) && ($share <= 6), $wants . ' wanted, ' . $after . ' after it: ' . $share);
			$drawn += min($wants, $share);
		}

		pg_assert_true($drawn <= 36, (string) $drawn);
	}

	pg_assert_same(0, drawing_3d_trial_share(36, 0));
	pg_assert_same(1, drawing_3d_trial_share(35, 4));
}

// The list to paste from is made of the requests' own file.
function test_drawing_3d_trial_list_is_the_requests()
{
	$list = drawing_3d_trial_list();
	pg_assert_same($list, (string) file_get_contents(dirname(__DIR__) . '/tools/drawing_3d_trial_list.md'), 'php tools/drawing_3d_trial.php --list > tools/drawing_3d_trial_list.md');

	foreach (drawing_3d_trial_requests() as $number => $request) {
		pg_assert_same(array('title', 'size', 'tr', 'en', 'shows'), array_keys($request), (string) $number);
		pg_assert_contains("```text\n" . $request['tr'] . "\n```", $list);
		pg_assert_contains("```text\n" . $request['en'] . "\n```", $list);
	}
}

// Drafts of a run that was cut off count; a request whose full size alone
// waits is not asked again.
function test_drawing_3d_trial_counts_what_is_left()
{
	$state = drawing_3d_trial_new();
	$state['requests'][1] = array('result' => 'drawn', 'drafts' => 3, 'spent' => 2, 'finals' => 1, 'full' => 'done');
	$state['requests'][2] = array('result' => 'drawn', 'drafts' => 1, 'spent' => 0, 'finals' => 0, 'full' => 'waits');
	$state['requests'][3] = array('result' => 'refused', 'drafts' => 0, 'spent' => 0, 'finals' => 0, 'full' => '');
	$count = drawing_3d_trial_count($state);

	pg_assert_same(array(6, 1, 9), array($count['drafts'], $count['finals'], $count['asks']));
	pg_assert_same(array(2, 4, 5, 6, 7, 8, 9, 10, 11, 12), $count['todo']);
}

function test_drawing_3d_trial_starts_only_when_the_day_holds_it()
{
	$day = function ($draft, $final) {
		return array('daily' => array(
			'draft' => array('used' => 100 - $draft, 'most' => 100, 'site_used' => 0, 'site_most' => 50),
			'final' => array('used' => 0, 'most' => 30, 'site_used' => 15 - $final, 'site_most' => 15),
		));
	};
	$new = drawing_3d_trial_count(drawing_3d_trial_new());

	pg_assert_same('', drawing_3d_trial_room($day(36, 12), $new));
	pg_assert_contains('35 drafts left', drawing_3d_trial_room($day(35, 12), $new));
	pg_assert_contains('11 full sizes left', drawing_3d_trial_room($day(50, 11), $new));
	pg_assert_contains('did not say', drawing_3d_trial_room(array('daily' => array()), $new));
	pg_assert_same(50, drawing_3d_trial_day($day(100, 15), 'draft'), 'the site\'s share is the smaller one');

	// One full size waits and nothing is asked: no draft is needed.
	$last = array('drafts' => 30, 'finals' => 11, 'todo' => array(12), 'asks' => 0);
	pg_assert_same('', drawing_3d_trial_room($day(0, 1), $last));
}

function test_drawing_3d_trial_takes_the_covering_drawing()
{
	$cutout = array('op' => 'add', 'type' => 'drawing3d', 'drawing3d' => array('id' => 'a', 'scene' => '{}'));
	$cover = array('cover' => true, 'drawing3d' => array('id' => 'b', 'scene' => '{}')) + $cutout;
	$words = array('op' => 'add', 'type' => 'text', 'text' => ' %50 ', 'on' => array('drawing' => 'd1', 'item' => 'tag'));

	pg_assert_same('b', drawing_3d_trial_placed(array($words, $cutout, $cover))['drawing3d']['id']);
	pg_assert_same('a', drawing_3d_trial_placed(array($cutout))['drawing3d']['id']);
	pg_assert_same(null, drawing_3d_trial_placed(array($words)));
	pg_assert_same(array('%50 (on tag)'), drawing_3d_trial_words(array($cover, $words)));
}

function test_drawing_3d_trial_page_tells_each_request()
{
	$state = drawing_3d_trial_new();
	$numbers = array('drafts' => 2, 'spent' => 0, 'calls' => 5, 'refusals' => 1, 'tokens_in' => 12000, 'tokens_out' => 340, 'seconds' => 61);
	$state['requests'][1] = array('result' => 'drawn', 'finals' => 1, 'full' => 'done', 'picture' => '01.png', 'words' => array('<b>')) + $numbers;
	$state['requests'][2] = array('result' => 'refused', 'finals' => 0, 'full' => '', 'reason' => 'There is no <sneaker>.') + $numbers;
	$state['stopped'] = 'The day\'s drafts are used up.';
	$page = drawing_3d_trial_page($state);

	pg_assert_contains('1 of 12 drawn within eight model calls. 4 drafts and 1 full sizes', $page);
	pg_assert_contains('<img src="01.png"', $page);
	pg_assert_contains('&lt;b&gt;', $page);
	pg_assert_contains('There is no &lt;sneaker&gt;.', $page);
	pg_assert_contains('<td class="n">12,000</td><td class="n">340</td><td class="n">61</td>', $page);
	pg_assert_contains('The day&#039;s drafts are used up.', $page);
	pg_assert_same(12, substr_count($page, '<figure>'));
}

function test_drawing_3d_trial_folder_and_state()
{
	$root = sys_get_temp_dir() . '/pg_trial_' . bin2hex(random_bytes(4));
	mkdir($root . '/site', 0700, true);

	pg_assert_same('', drawing_3d_trial_folder($root . '/site/out', $root . '/site'), 'never where it is served');
	pg_assert_same('', drawing_3d_trial_folder($root . '/none/out', $root . '/site'));
	pg_assert_same('', drawing_3d_trial_folder('', $root . '/site'));
	$folder = drawing_3d_trial_folder($root . '/site-trial', $root . '/site');
	pg_assert_same(realpath($root) . '/site-trial', $folder);

	pg_assert_same(drawing_3d_trial_new(), drawing_3d_trial_read($folder));
	$state = drawing_3d_trial_new();
	$state['requests'][4]['reason'] = 'Çizim yapılamadı';
	drawing_3d_trial_write($folder, $state);
	pg_assert_same($state, drawing_3d_trial_read($folder));
	file_put_contents($folder . '/state.json', '{"requests":');
	pg_assert_same(null, drawing_3d_trial_read($folder), 'a broken state is not begun anew');

	unlink($folder . '/state.json');
	array_map('rmdir', array($folder, $root . '/site', $root));
}

// The model's part is read from the conversation alone.
function test_drawing_3d_trial_model_stand_in()
{
	$said = array(array('role' => 'user', 'content' => 'Asked: ' . drawing_3d_trial_requests()[2]['tr']));
	$options = array('wrong' => array(2), 'fails' => array(3));
	$steps = array();

	foreach (array('"guide"', '{"error":"refused"}', '{"drawing":"d1"}', '{"placed":1}', '{}') as $n => $result) {
		list($tool, $arguments) = pinegrap_ai_stand_in_next($said, $options);
		$steps[] = $tool . ((strpos((string) json_encode($arguments), 'no-such-thing') !== false) ? ' wrong' : '');
		$said[] = array('role' => 'assistant', 'tool_calls' => array(array('id' => 'c' . $n, 'function' => array('name' => $tool))));
		$said[] = array('role' => 'tool', 'tool_call_id' => 'c' . $n, 'content' => "<<<tool answer>>>\n" . $result . "\n<<<end tool answer>>>");
	}

	pg_assert_same(array('read_3d_guide', 'draw_3d wrong', 'draw_3d', 'change_canvas', 'answer'), $steps);

	// A person's talk keeps the earlier request: the last one counts.
	$talk = array(array('content' => drawing_3d_trial_requests()[2]['tr']), array('content' => drawing_3d_trial_requests()[1]['en']));
	pg_assert_same(1, pinegrap_ai_stand_in_request($talk));
	pg_assert_same(0, pinegrap_ai_stand_in_request(array(array('content' => 'Hello'))));

	$calls = 0;
	$spent = pinegrap_ai_stand_in_answer('/chat/completions', array(), array('used-after' => 0), $calls);
	pg_assert_same(array(429, 'daily_tokens_used', 0), array($spent[0], $spent[2]['error']['reason'], $calls));
}

// A test server names its own model address; without one the gateway's stands.
function test_drawing_3d_trial_model_address_can_be_named()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_true(preg_match("/if \(!defined\('WS_AI_ENDPOINT'\)\) \{\s+define\('WS_AI_ENDPOINT', 'https:/", $code) === 1);
}
