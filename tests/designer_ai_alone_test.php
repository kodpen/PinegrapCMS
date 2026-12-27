<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Studio's Assistant tab says where no saved page is open
 * (includes/fn/designer_ai_alone.php): a page never saved, and a shared
 * component opened on its own, with the page it links; the three calls that
 * say it (ai_state, ai_ask, ai_attach_folder), and the API, where no
 * proposal names a component.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_calls.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_attach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_alone.php');

define('DESIGNER_AI_ALONE_SAVE', 'Save the page once before asking an assistant to change it.');

// The functions under other names, over a small site in $GLOBALS['alone'].
function designer_ai_alone_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$copied = array('pg_design_ai_alone', 'pg_design_ai_panel', 'pg_design_ai_ask', 'pg_design_ai_attach_folder');
	$answers = array(
		'pg_design_ai_component_target' => 'return (func_get_arg(0) === 7) ? array("component_id" => 7) : null;',
		'pg_design_ai_agents'          => 'return $GLOBALS["alone"]["agents"];',
		'pg_shared_component_usage'    => '$GLOBALS["alone"]["read"] = true; return array(7 => $GLOBALS["alone"]["usage"]);',
		'pg_designer_page_opens'       => 'return !in_array(func_get_arg(0), $GLOBALS["alone"]["shut"], true);',
		'pg_design_ai_page'            => 'return (func_get_arg(0) !== 40) ? array("page_id" => func_get_arg(0)) : null;',
		'pg_design_ai_page_problem'    => 'return (func_get_arg(0) === 40) ? "not_found" : "";',
		'pg_design_ai_user_may'        => 'return true;',
		'pg_design_ai_may_use'         => 'return true;',
		'pg_design_ai_call_open'       => 'return true;',
		'pg_assistant_panel_studio_keep' => 'return null;',
		'pg_design_ai_tab_agent'       => 'return "ai";',
		'pg_design_ai_tab_state'       => 'return array("talk" => null, "lines" => array(), "requests" => array(), "more" => false);',
		'pg_design_ai_usage'           => 'return null;',
		'pg_design_ai_ready'           => 'return true;',
		'ws_talk_model_id'             => 'return 0;',
		'pg_design_ai_usage_spent'     => 'return false;',
		'db_item'                      => 'return null;',
	);
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function alone_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'alone_$1(', $code));
}

function designer_ai_alone_site($site = array())
{
	designer_ai_alone_load();

	$place = function ($page_id, $binned = false) {
		return array('page_id' => $page_id, 'page_name' => 'page-' . $page_id, 'style_id' => 3, 'style_name' => 'Site', 'binned' => $binned);
	};

	$GLOBALS['alone'] = array_merge(array(
		'agents' => array('claude' => array('ready' => true, 'problem' => ''), 'ai' => array('ready' => true, 'problem' => '')),
		// In the Recycle Bin, not a page the Assistant works on, shut to
		// the person, and then two it may offer.
		'usage'  => array($place(9, true), $place(40), $place(41), $place(42), $place(43)),
		'shut'   => array(41),
		'read'   => false,
	), $site);
}

// The three calls' sentences for a component, or 0 for a page never saved.
function designer_ai_alone_said($component_id)
{
	$user = array('id' => 3, 'role' => 1);
	$request = array('page_id' => 0, 'component_id' => $component_id, 'agent' => 'ai', 'prompt' => 'Shorter', 'scope' => 'page');

	return array(
		'ai_state'         => alone_pg_design_ai_panel('ai_state', $request, $user)['problem'],
		'ai_ask'           => alone_pg_design_ai_panel('ai_ask', $request, $user)['message'],
		'ai_attach_folder' => alone_pg_design_ai_panel('ai_attach_folder', $request, $user)['message'],
	);
}

function test_designer_ai_alone_new_page_is_to_be_saved()
{
	designer_ai_alone_site();

	foreach (designer_ai_alone_said(0) as $call => $said) {
		pg_assert_same(lang(DESIGNER_AI_ALONE_SAVE), $said, $call);
	}

	$state = alone_pg_design_ai_panel('ai_state', array('page_id' => 0), array('id' => 3, 'role' => 1));
	pg_assert_same(null, $state['problem_page'], 'no page to send to');
	pg_assert_same(false, $GLOBALS['alone']['read'], 'no page is searched');
}

function test_designer_ai_alone_component_never_says_save()
{
	designer_ai_alone_site();
	$sentence = pg_design_ai_alone_sentence(true, true, true);

	foreach (designer_ai_alone_said(7) as $call => $said) {
		pg_assert_same($sentence, $said, $call);
	}

	foreach (array(array(true, true), array(false, true), array(false, false), array(true, false)) as $case) {
		$said = pg_design_ai_alone_sentence(true, $case[0], $case[1]);
		pg_assert_true($said !== lang(DESIGNER_AI_ALONE_SAVE), 'saving is never advised');
		pg_assert_same($case[1], strpos($said, lang('Whole design')) !== false, 'the scope is named only where an assistant changes components');
	}
}

function test_designer_ai_alone_links_a_page_the_person_opens()
{
	designer_ai_alone_site();
	$state = alone_pg_design_ai_panel('ai_state', array('page_id' => 0, 'component_id' => 7), array('id' => 3, 'role' => 1));

	pg_assert_same(false, $state['page_ok']);
	pg_assert_same(array('name' => 'page-42', 'url' => 'edit_system_style.php?id=3&page=42'), $state['problem_page'], 'past the bin, a page the Assistant cannot read and one shut to the person');

	designer_ai_alone_site(array('shut' => array(41, 42, 43)));
	$state = alone_pg_design_ai_panel('ai_state', array('page_id' => 0, 'component_id' => 7), array('id' => 3, 'role' => 1));
	pg_assert_same(null, $state['problem_page']);
	pg_assert_same(pg_design_ai_alone_sentence(true, false, true), $state['problem']);
}

// Claude proposes for pages only: with no other assistant ready, a page
// would not help either.
function test_designer_ai_alone_claude_only_sends_nowhere()
{
	designer_ai_alone_site(array('agents' => array('claude' => array('ready' => true, 'problem' => ''), 'ai' => array('ready' => false, 'problem' => 'off'))));
	$said = alone_pg_design_ai_alone(array('id' => 3, 'role' => 1), 7);

	pg_assert_same(array('problem' => pg_design_ai_alone_sentence(true, false, false), 'page' => null), $said);
	pg_assert_same(false, $GLOBALS['alone']['read'], 'no page is searched');
}

function test_designer_ai_alone_system_widget_is_no_component()
{
	designer_ai_alone_site();
	pg_assert_same(lang(DESIGNER_AI_ALONE_SAVE), alone_pg_design_ai_alone(array('id' => 3, 'role' => 1), 8)['problem']);
}

// A page that was saved and deleted since is not told to be saved.
function test_designer_ai_alone_upload_names_a_gone_page()
{
	designer_ai_alone_site();
	$made = alone_pg_design_ai_panel('ai_attach_folder', array('page_id' => 40), array('id' => 3, 'role' => 1));
	pg_assert_same(pg_design_ai_page_problem_text('not_found'), $made['message']);
}

// Over the API a proposal is for a page: none takes a component's id, which
// the router then refuses as an unknown field.
function test_designer_ai_alone_api_proposals_take_no_component()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$found = 0;

	foreach (api_schema() as $row) {
		if ((($row['path'] ?? '') === '/design/pages/{id}/proposals') && (($row['method'] ?? '') === 'POST')) {
			$found++;
			pg_assert_true(!in_array('component_id', array_column($row['params'], 'name'), true), 'component_id is not offered');
		}
	}

	pg_assert_same(1, $found, 'the route is there');
}
