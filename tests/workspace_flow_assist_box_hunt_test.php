<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the "Complete with an assistant" flow box
 * (includes/workspace/flow_assist_box.php): an instruction of invisible
 * spaces only, and chosen deciders who cannot write in the report channel.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// An instruction of no-break or zero-width spaces says nothing: the box
// lacks it, as with an empty one.
function test_workspace_flow_assist_box_hunt_blank_instruction()
{
	pg_assert_true(ws_step_assist_blank(''));
	pg_assert_true(ws_step_assist_blank(" \n\t "));
	pg_assert_true(ws_step_assist_blank("\u{00A0}\u{00A0}"), 'no-break spaces');
	pg_assert_true(ws_step_assist_blank("\u{200B}\u{200C}\u{200D}\u{2060}\u{FEFF}\u{00AD}"), 'zero-width characters');
	pg_assert_true(ws_step_assist_blank("\u{3000}\u{2003}"), 'wide spaces');
	pg_assert_false(ws_step_assist_blank('Read the post'));
	pg_assert_false(ws_step_assist_blank("\u{200B}x"));

	$config = ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => "\u{00A0}\u{200B}\u{FEFF}", 'channel_id' => 3));
	$problems = ws_step_assist_problem_list($config, 'Job');
	pg_assert_true(isset($problems['instruction']), 'an instruction of invisible spaces is still missing');

	$config = ws_step_assist_normalize(array('assistant' => 'ai', 'instruction' => 'Tidy the titles', 'channel_id' => 3));
	pg_assert_false(isset(ws_step_assist_problem_list($config, 'Job')['instruction']));
}

// Chosen people who cannot write in the report channel could never decide:
// "Everyone approves" needs each of them, "One of them" needs one.
function test_workspace_flow_assist_box_hunt_deciders_refusal()
{
	$names = array(4 => 'Ayşe', 5 => 'Mert', 6 => '');

	pg_assert_same('', ws_step_assist_deciders_refusal(array('kind' => 'owner'), array(), $names, 'sales'), 'the flow\'s owner is checked as the publisher');
	pg_assert_same('', ws_step_assist_deciders_refusal(array('kind' => 'channel'), array(), $names, 'sales'));

	$one = array('kind' => 'chosen', 'ids' => array(4, 5), 'need' => 'one');
	pg_assert_same('', ws_step_assist_deciders_refusal($one, array(4 => false, 5 => true), $names, 'sales'), 'one of them is enough');
	pg_assert_same('None of the people who decide on its proposals can write in #sales: choose who decides again on “Limits and approval”.',
		ws_step_assist_deciders_refusal($one, array(4 => false, 5 => false), $names, 'sales'));
	pg_assert_true(ws_step_assist_deciders_refusal($one, array(), $names, 'sales') !== '', 'a person missing from the map does not write');

	$all = array('kind' => 'chosen', 'ids' => array(4, 5), 'need' => 'all');
	pg_assert_same('', ws_step_assist_deciders_refusal($all, array(4 => true, 5 => true), $names, 'sales'));
	pg_assert_same('Who decides on its proposals: Mert cannot write in #sales; choose who decides again on “Limits and approval”.',
		ws_step_assist_deciders_refusal($all, array(4 => true, 5 => false), $names, 'sales'));

	$gone = array('kind' => 'chosen', 'ids' => array(4, 6), 'need' => 'all');
	pg_assert_same('Who decides on its proposals: #6 cannot write in #sales; choose who decides again on “Limits and approval”.',
		ws_step_assist_deciders_refusal($gone, array(4 => true, 6 => false), $names, 'sales'), 'an account that is gone by its number');
}

// The check made at publishing and as it runs asks it after the report
// channel, with each person's own rights.
function test_workspace_flow_assist_box_hunt_check_reads_deciders()
{
	$source = (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source('ws_step_assist_check'));

	pg_assert_true(strpos($source, 'ws_step_assist_deciders_refusal(') !== false);
	pg_assert_contains('ws_step_assist_deciders_people(', $source);
	pg_assert_contains('ws_can_post_channel($person, $channel)', pg_test_function_source('ws_step_assist_deciders_people'));
	pg_assert_contains('ws_user_in_team_now(', pg_test_function_source('ws_step_assist_deciders_people'), 'a person gone from the team does not decide');
	pg_assert_true(strpos($source, 'ws_step_assist_deciders_refusal(') > strpos($source, 'ws_can_post_channel($viewer, $channel)'), 'after the report channel is known');
}
