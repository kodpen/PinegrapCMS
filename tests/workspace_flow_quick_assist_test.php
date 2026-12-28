<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The box "Complete with an assistant" as a step of a ready setup of Flows
 * quick setup (includes/workspace/flow_quick_assist.php): its preset never
 * goes above "Proposes" nor above the site's highest level, whatever the
 * dialog sends; who may not add the box is offered no setup with it; it is
 * in no list of single steps; a site that lacks something says what; and the
 * setups with an assistant and content, a post always a draft.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_quick_test.php');
require_once(__DIR__ . '/workspace_flow_quick_js_test.php');

// The setups with an assistant's job.
function workspace_flow_quick_assist_test_keys()
{
	return array('assist_page_titles', 'assist_product_texts', 'assist_daily');
}

// The catalogue with parts of what is known of the assistants changed; null
// for a person who may not add the box.
function workspace_flow_quick_assist_test_catalogue($changes = array(), $overrides = array())
{
	$assist = is_array($changes) ? $changes + ws_flow_quick_test_fill()['assist'] : null;

	return ws_flow_quick_test_catalogue(array('assist' => $assist) + $overrides);
}

function workspace_flow_quick_assist_test_recipe($catalogue, $key)
{
	return array_column($catalogue['recipes'], null, 'key')[$key] ?? null;
}

// The choices the dialog sends for a setup, its assistant's box answered.
function workspace_flow_quick_assist_test_choices($catalogue, $key, $config = array())
{
	$recipe = workspace_flow_quick_assist_test_recipe($catalogue, $key);
	$steps = $recipe['steps'];

	foreach ($steps as $at => $step) {
		if ($step['kind'] === 'assist') {
			$steps[$at]['config'] = $config + array('instruction' => 'Do it', 'channel_id' => 7) + $step['config'];
		}
	}

	return array('start' => $recipe['start'], 'config' => $recipe['config'], 'steps' => $steps);
}

function test_workspace_flow_quick_assist_never_above_proposes()
{
	$catalogue = workspace_flow_quick_assist_test_catalogue();

	foreach (workspace_flow_quick_assist_test_keys() as $key) {
		// Everything a request could try to raise.
		$built = ws_flow_quick_graph($catalogue, workspace_flow_quick_assist_test_choices($catalogue, $key, array(
			'areas' => array_fill_keys(array_keys(ws_assist_area_rows()), 'apply'), 'tier3' => true, 'publish' => true, 'on_close' => 'apply',
			'assistant' => 'model:9', 'mode' => 'single', 'source' => 'page', 'web_search' => true, 'changes_max' => 200,
			'deciders' => array('kind' => 'channel'),
		)));

		pg_assert_true($built['ok'], $key . ': ' . $built['error']);

		$config = ws_flow_quick_test_node($built['graph'], 'step1')['config'];

		pg_assert_same(array(), array_diff($config['areas'], array('off', 'read', 'propose')), $key . ' applies nothing');
		pg_assert_true(in_array('propose', $config['areas'], true), $key . ' proposes');
		pg_assert_same(array(false, false, 'dismiss', 'ai', false, WS_ASSIST_CHANGES_DEFAULT, 'owner'),
			array($config['tier3'], $config['publish'], $config['on_close'], $config['assistant'], $config['web_search'], $config['changes_max'], $config['deciders']['kind']), $key . ' keeps its preset');
		pg_assert_same(array('Do it', 7), array($config['instruction'], $config['channel_id']), $key . ' takes the two answers');
		pg_assert_same(($key === 'assist_page_titles') ? array('list', 'seo') : array('single', ''), array($config['mode'], $config['source']), $key);
	}

	// Each proposes only where its job is.
	$areas = function ($key) use ($catalogue) {
		return array_keys(workspace_flow_quick_assist_test_recipe($catalogue, $key)['steps'][0]['config']['areas'], 'propose', true);
	};

	pg_assert_same(array('page_info'), $areas('assist_page_titles'));
	pg_assert_same(array('products'), $areas('assist_product_texts'));
	pg_assert_same(array_keys(ws_assist_area_rows()), $areas('assist_daily'), 'the person types the job');
}

function test_workspace_flow_quick_assist_site_level_wins()
{
	$catalogue = workspace_flow_quick_assist_test_catalogue(array('ceiling' => 'read'));
	$built = ws_flow_quick_graph($catalogue, workspace_flow_quick_assist_test_choices($catalogue, 'assist_daily', array('areas' => array('products' => 'propose'))));

	$areas = ws_flow_quick_test_node($built['graph'], 'step1')['config']['areas'];
	pg_assert_same('off', $areas['makes'], 'it makes nothing');
	unset($areas['makes']);
	pg_assert_same(array('read'), array_values(array_unique($areas)), 'it reads and reports');

	// A job made to propose has nothing to do there, and cannot be sent.
	foreach (array('assist_page_titles', 'assist_product_texts') as $key) {
		$recipe = workspace_flow_quick_assist_test_recipe($catalogue, $key);

		pg_assert_same(array(false, 'assist_level'), array($recipe['usable'], $recipe['unusable_code']), $key);
		pg_assert_contains('Highest level', $recipe['unusable_reason']);

		$refused = ws_flow_quick_graph($catalogue, array('start' => 'schedule', 'config' => $recipe['config'], 'steps' => $recipe['steps']));
		pg_assert_same(array(false, 'steps'), array($refused['ok'], $refused['field']), $key . ' is refused');
	}

	pg_assert_same(array('propose'), array_values(array_unique(ws_flow_quick_assist_levels(null, 'propose'))));
	pg_assert_same(array('propose'), array_values(array_unique(ws_flow_quick_assist_levels(null, 'apply'))));
}

function test_workspace_flow_quick_assist_offered_to_who_may_add_it()
{
	$has = function ($catalogue) {
		return array_values(array_intersect(workspace_flow_quick_assist_test_keys(), array_column($catalogue['recipes'], 'key')));
	};

	pg_assert_same(workspace_flow_quick_assist_test_keys(), $has(workspace_flow_quick_assist_test_catalogue()));
	pg_assert_same(array(), $has(workspace_flow_quick_assist_test_catalogue(null)), 'the site leaves the box to designers');
	pg_assert_same(array(), $has(workspace_flow_quick_assist_test_catalogue(array(), array('kinds' => ws_flow_member_kinds()))), 'a member\'s own flows hold no such box');

	// What they may not have cannot be sent either.
	$full = workspace_flow_quick_assist_test_catalogue();
	$choices = workspace_flow_quick_assist_test_choices($full, 'assist_daily');

	pg_assert_true(ws_flow_quick_graph($full, $choices)['ok']);
	pg_assert_same('steps', ws_flow_quick_graph(workspace_flow_quick_assist_test_catalogue(null), $choices)['field']);

	// Nor who does not read the records the job is about.
	pg_assert_same(array('assist_daily'), $has(workspace_flow_quick_assist_test_catalogue(array('records' => array('form')))));
}

function test_workspace_flow_quick_assist_is_no_single_step()
{
	$catalogue = workspace_flow_quick_assist_test_catalogue();

	foreach ($catalogue['groups'] as $group) {
		pg_assert_false(in_array('assist', $group['kinds'], true), $group['key']);
	}

	pg_assert_true(in_array('assist', ws_flow_quick_kinds_left_out(), true));

	$box = array('kind' => 'assist', 'config' => array('assistant' => 'ai', 'instruction' => 'Do it', 'channel_id' => 7));

	foreach (array(array(), array('preset' => 'no_such'), array('preset' => 'thank_order'), array('preset' => array('assist_daily'))) as $named) {
		pg_assert_false(ws_flow_quick_graph($catalogue, array('start' => 'manual', 'steps' => array($box + $named)))['ok']);
		pg_assert_false(ws_flow_quick_graph($catalogue, array('start' => 'manual', 'steps' => array(array('kind' => 'condition', 'steps' => array($box + $named)))))['ok'], 'held in a condition');
	}

	// Moved into a condition in the Summary, it keeps its preset.
	$built = ws_flow_quick_graph($catalogue, array('start' => 'manual', 'steps' => array(array('id' => 'c', 'kind' => 'condition', 'steps' => array($box + array('id' => 'job', 'preset' => 'assist_product_texts'))))));

	pg_assert_same('propose', ws_flow_quick_test_node($built['graph'], 'job')['config']['areas']['products']);
	pg_assert_same('read', ws_flow_quick_test_node($built['graph'], 'job')['config']['areas']['page_info']);
}

function test_workspace_flow_quick_assist_says_what_the_site_lacks()
{
	$cases = array(
		array(array('on' => false), array('assist', 'assist', 'assist')),
		array(array('assistant' => ''), array('ai', 'ai', 'ai')),
		array(array('ready' => false, 'assistant' => ''), array('update', 'update', 'update')),
		array(array('seo' => false), array('update', '', '')),
		array(array('store' => false), array('', 'store', '')),
	);

	foreach ($cases as $case) {
		$catalogue = workspace_flow_quick_assist_test_catalogue($case[0]);

		foreach (workspace_flow_quick_assist_test_keys() as $at => $key) {
			$recipe = workspace_flow_quick_assist_test_recipe($catalogue, $key);

			pg_assert_same(array($case[1][$at], $case[1][$at] === '', $case[1][$at] === ''),
				array($recipe['unusable_code'], $recipe['usable'], $recipe['unusable_reason'] === ''), $key . ' ' . json_encode($case[0]));
		}
	}

	// A post needs a place to stand in.
	$site = array('events' => ws_flow_quick_test_events(), 'join' => true, 'recap_ai' => true, 'mail' => true, 'sms' => true, 'whatsapp' => true, 'posts' => false);

	pg_assert_same('posts', workspace_flow_quick_assist_test_recipe(ws_flow_quick_test_catalogue(array('site' => $site)), 'weekly_post')['unusable_code']);
	pg_assert_true(workspace_flow_quick_assist_test_recipe(ws_flow_quick_test_catalogue(), 'weekly_post')['usable']);
}

// The step after the job comes however it ended, and reads its values.
function test_workspace_flow_quick_assist_is_told_whatever_the_end()
{
	$catalogue = workspace_flow_quick_assist_test_catalogue();

	foreach (workspace_flow_quick_assist_test_keys() as $key) {
		$built = ws_flow_quick_graph($catalogue, workspace_flow_quick_assist_test_choices($catalogue, $key));

		pg_assert_same(array('start>step1:next', 'step1>step2:always'), ws_flow_quick_test_edges($built['graph']), $key);
		pg_assert_contains('{{node.step1.summary}}', ws_flow_quick_test_node($built['graph'], 'step2')['config']['text']);
		pg_assert_same(array(), ws_flow_problems($built['graph']), $key . ' lacks nothing once answered');
	}

	// The daily job is the person's to type, and the channel theirs to pick.
	$recipe = workspace_flow_quick_assist_test_recipe($catalogue, 'assist_daily');
	$asked = ws_flow_quick_graph($catalogue, array('start' => 'schedule', 'config' => $recipe['config'], 'steps' => $recipe['steps']));

	pg_assert_same(array('step1'), array_values(array_unique(array_column(ws_flow_problems($asked['graph']), 'node'))));
}

function test_workspace_flow_quick_assist_post_and_answer_stay_inside()
{
	$catalogue = workspace_flow_quick_assist_test_catalogue();
	$recipe = workspace_flow_quick_assist_test_recipe($catalogue, 'weekly_post');
	$built = ws_flow_quick_graph($catalogue, array('start' => 'schedule', 'config' => $recipe['config'], 'steps' => $recipe['steps']));

	pg_assert_same(false, ws_flow_quick_test_node($built['graph'], 'step1')['config']['publish'], 'a draft');
	pg_assert_contains('{{node.step1.link}}', ws_flow_quick_test_node($built['graph'], 'step2')['config']['text']);
	pg_assert_same(array(), ws_flow_problems($built['graph']));

	// The answer goes into a task: no box of the setup writes to anybody.
	$recipe = workspace_flow_quick_assist_test_recipe($catalogue, 'draft_answer');
	$built = ws_flow_quick_graph($catalogue, array('start' => $recipe['start'], 'steps' => $recipe['steps']));

	pg_assert_same(array('ai', 'task_open'), array_column($recipe['steps'], 'kind'));
	pg_assert_same('record_get', ws_flow_quick_test_node($built['graph'], 'read')['kind'], 'the message is read');
	pg_assert_contains('{{node.step1.answer}}', ws_flow_quick_test_node($built['graph'], 'step2')['config']['description']);
	pg_assert_same(array(), ws_flow_problems($built['graph']));
}

// An assistant's job keeps the key of the ready setup that brought it, so
// the server takes its settings from there; no other step has one.
function test_workspace_flow_quick_js_assistant_preset_is_sent()
{
	$out = workspace_flow_quick_js_test_run('var steps = Q.fromRecipe({ steps: [{ kind: "assist", preset: "assist_daily", config: { instruction: "" } }, { kind: "notify", config: {} }] }, []);
		return [steps, Q.sentSteps(steps)];');

	if ($out === null) {
		return;
	}

	foreach ($out as $steps) {
		pg_assert_same('assist_daily', $steps[0]['preset'] ?? null);
		pg_assert_false(isset($steps[1]['preset']));
	}
}

// A flow of a ready setup is named after it; one chosen step by step takes
// its start's sentence.
function test_workspace_flow_quick_js_named_after_the_setup()
{
	$out = workspace_flow_quick_js_test_run('return [Q.fresh("manual", { title: "Give the assistant a daily job", steps: [] }).name, Q.fresh("manual").name];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Give the assistant a daily job', ''), $out);
}
