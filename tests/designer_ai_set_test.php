<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the set of a request to the designer's Assistant
 * (includes/designer_ai.php): the page changes of one answer grouped into a
 * proposal a page, the limit of pages one request changes, the answer per
 * page when a set is applied or taken back, and the guard that keeps a
 * proposal of a set from being applied by the application that made it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');

function _designer_ai_set_op($text)
{
	return array('op' => 'update', 'node' => 'sd_2', 'text' => $text);
}

function test_designer_ai_set_limit_is_the_plans()
{
	pg_assert_same(20, PG_DESIGN_AI_SITE_PAGES, 'pages changed a request');
}

function test_designer_ai_set_groups_the_calls_by_page()
{
	$grouped = pg_design_ai_group_pages(array(
		array('page_id' => 4, 'ops' => array(_designer_ai_set_op('a'))),
		array('page_id' => 9, 'ops' => array(_designer_ai_set_op('b')), 'summary' => 'About page'),
		array('page_id' => 4, 'ops' => array(_designer_ai_set_op('c')), 'summary' => 'Home card'),
		array('page_id' => 0, 'ops' => array(_designer_ai_set_op('lost'))),
	));

	pg_assert_same(2, count($grouped), 'one proposal a page; no page_id is left out');
	pg_assert_same(4, $grouped[0]['page_id'], 'in the order each page was first changed');
	pg_assert_same(array(_designer_ai_set_op('a'), _designer_ai_set_op('c')), $grouped[0]['ops'], 'the calls of one page add up in order');
	pg_assert_same('Home card', $grouped[0]['summary'], 'the first summary given');
	pg_assert_same(9, $grouped[1]['page_id']);
	pg_assert_same('About page', $grouped[1]['summary']);
}

function test_designer_ai_set_groups_at_most_the_limit_of_pages()
{
	$pages = array();

	for ($i = 1; $i <= 25; $i++) {
		$pages[] = array('page_id' => $i, 'ops' => array(_designer_ai_set_op('x')));
	}

	$pages[] = array('page_id' => 3, 'ops' => array(_designer_ai_set_op('y')));
	$grouped = pg_design_ai_group_pages($pages);

	pg_assert_same(PG_DESIGN_AI_SITE_PAGES, count($grouped), 'past the limit the rest are left out');
	pg_assert_same(20, $grouped[19]['page_id'], 'the first twenty pages');
	pg_assert_same(2, count($grouped[2]['ops']), 'a page within the limit still takes its later calls');
}

function test_designer_ai_set_change_limit()
{
	$pages = array();

	for ($i = 1; $i <= 3; $i++) {
		$pages[] = array('page_id' => $i, 'ops' => array());
	}

	pg_assert_same('', pg_design_ai_site_change_limit($pages, 4, 4), 'under the limit');
	pg_assert_same('', pg_design_ai_site_change_limit($pages, 2, 3), 'a page already changed always may');

	$said = pg_design_ai_site_change_limit($pages, 4, 3);

	pg_assert_contains('Page 4 was not changed', $said, 'names the page');
	pg_assert_contains('3 pages, the most one request may change', $said, 'names the limit');
	pg_assert_contains('Say in your answer', $said, 'so the answer names what was left out');
}

function test_designer_ai_set_prompt_says_every_page_and_the_limit()
{
	$row = array('page_id' => 9, 'message_id' => 0, 'note_id' => 0, 'node_id' => PG_DESIGN_AI_SITE);
	$prompt = pg_design_ai_system_prompt($row, array('id' => 0), array('page_name' => 'about', 'page_id' => 9, 'framework' => 'bootstrap5'));

	pg_assert_contains('The page tools change any page after you read it: give its page_id.', $prompt);
	pg_assert_contains('at most 20 pages', $prompt, 'the pages limit');
	pg_assert_contains('open in the editor is changed all the same', $prompt, 'an open page is proposed too');
}

function _designer_ai_set_rows()
{
	return array(
		array('id' => 11, 'page_id' => 4, 'status' => 'pending', 'applied_to' => ''),
		array('id' => 12, 'page_id' => 9, 'status' => 'pending', 'applied_to' => ''),
		array('id' => 13, 'page_id' => 15, 'status' => 'pending', 'applied_to' => ''),
		array('id' => 14, 'page_id' => 21, 'status' => 'dismissed', 'applied_to' => ''),
		array('id' => 15, 'page_id' => 22, 'status' => 'pending', 'applied_to' => ''),
	);
}

function test_designer_ai_set_run_answers_each_page()
{
	$asked = array();
	$answers = array(
		11 => array('ok' => true, 'error' => '', 'code' => 'applied'),
		12 => array('ok' => false, 'error' => 'Somebody has this page open.', 'code' => 'held'),
		13 => array('ok' => false, 'error' => 'No longer fits.', 'code' => 'stale'),
		15 => array('ok' => false, 'error' => 'Could not save.'),
	);

	$ran = pg_design_ai_set_run(_designer_ai_set_rows(), array('pending'), function ($row) use (&$asked, $answers) {
		$asked[] = (int) $row['id'];

		return $answers[(int) $row['id']];
	});

	pg_assert_same(array(11, 12, 13, 15), $asked, 'each pending page is tried, one after another');
	pg_assert_same('applied', $ran['pages'][0]['outcome']);
	pg_assert_same('', $ran['pages'][0]['error'], 'an applied page has no error');
	pg_assert_same('held', $ran['pages'][1]['outcome'], 'open in the editor: waits');
	pg_assert_same('Somebody has this page open.', $ran['pages'][1]['error']);
	pg_assert_same('stale', $ran['pages'][2]['outcome'], 'no longer fits');
	pg_assert_same('unchanged', $ran['pages'][3]['outcome'], 'a dismissed page is left as it is');
	pg_assert_same('failed', $ran['pages'][4]['outcome'], 'a refusal without a code');
	pg_assert_same(9, $ran['pages'][1]['page_id'], 'each answer names its page');
	pg_assert_same(array('applied' => 1, 'held' => 1, 'stale' => 1, 'unchanged' => 1, 'failed' => 1), $ran['counts'], 'never all or nothing');
}

function test_designer_ai_set_run_takes_back_only_applied_pages()
{
	$rows = _designer_ai_set_rows();
	$rows[0]['status'] = 'applied';
	$asked = array();

	$ran = pg_design_ai_set_run($rows, array('applied'), function ($row) use (&$asked) {
		$asked[] = (int) $row['id'];

		return array('ok' => true, 'error' => '', 'code' => 'reverted');
	});

	pg_assert_same(array(11), $asked, 'only the applied page');
	pg_assert_same(array('reverted' => 1, 'unchanged' => 4), $ran['counts']);
}

// Two proposals of one set on the same page (the API takes more than one a
// page): the second was applied on top of the first, so Take all back has to
// take the newest back first, or the older one finds the page "saved again".
function test_designer_ai_set_takes_back_the_newest_first()
{
	$rows = array(
		array('id' => 11, 'page_id' => 4, 'node_id' => '', 'status' => 'applied', 'applied_to' => 'page'),
		array('id' => 12, 'page_id' => 9, 'node_id' => '', 'status' => 'applied', 'applied_to' => 'page'),
		array('id' => 16, 'page_id' => 4, 'node_id' => '', 'status' => 'applied', 'applied_to' => 'page'),
	);
	// The page as it is now: the change last applied on it.
	$top = array(4 => 16, 9 => 12);
	$under = array(16 => 11, 11 => 0, 12 => 0);

	$ran = pg_design_ai_set_run(pg_design_ai_set_order($rows, 'revert'), array('applied'), function ($row) use (&$top, $under) {
		$id = (int) $row['id'];

		if ($top[(int) $row['page_id']] !== $id) {
			return array('ok' => false, 'error' => 'The page was saved again after this change.', 'code' => 'changed');
		}

		$top[(int) $row['page_id']] = $under[$id];

		return array('ok' => true, 'error' => '', 'code' => 'reverted');
	});

	pg_assert_same(array('reverted' => 3), $ran['counts'], 'every change of the set is taken back in one press');
	pg_assert_same(array(11, 12, 16), array_column(pg_design_ai_set_order($rows, 'apply'), 'id'), 'Apply all keeps the order they were made in');
}

// Nothing applies a held proposal by itself once the page is free: the
// card and the model's list_pages say it waits for the person to apply it.
function test_designer_ai_set_held_words_do_not_promise_an_apply()
{
	$note = pg_design_ai_site_list_present(array(), array(), array(), array(), '/')['note'];
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	pg_assert_false(strpos($note, 'it is applied when') !== false, 'list_pages does not say the change applies itself');
	pg_assert_contains('can be applied once the page is free', $note);
	pg_assert_false(strpos($src, "lang('Open in another editor: applies when it is free')") !== false, 'the card does not say it applies itself');
	pg_assert_contains("'held'           => lang('Open in another editor: apply it once it is free')", $src, 'the card says it waits for Apply');
}

function test_designer_ai_set_item_says_held_and_changes()
{
	$item = pg_design_ai_set_item(array('id' => 11, 'page_id' => 4, 'page_name' => 'about', 'status' => 'pending', 'ops_count' => 3), array(4 => true));

	pg_assert_same(3, $item['changes'], 'the count of changes');
	pg_assert_true($item['held'], 'a pending change on an open page waits');
	pg_assert_same('about', $item['page_name']);

	$applied = pg_design_ai_set_item(array('id' => 12, 'page_id' => 4, 'status' => 'applied', 'ops_count' => 1), array(4 => true));

	pg_assert_false($applied['held'], 'an applied change no longer waits');
	pg_assert_false(pg_design_ai_set_item(array('id' => 13, 'page_id' => 5, 'status' => 'pending', 'ops_count' => 1), array(4 => true))['held'], 'a free page');
}

function test_designer_ai_set_proposal_is_never_applied_by_its_application()
{
	$row = array(
		'app_id'       => 7,
		'agent'        => 'app',
		'request_id'   => 0,
		'requested_by' => 3,
		'status'       => 'pending',
		'ops'          => json_encode(array(array('op' => 'replace_text', 'find' => 'Hello', 'replace' => 'Hi'))),
	);

	pg_assert_false(pg_design_ai_proposal_in_set($row), 'made on its own');
	pg_assert_same('', pg_design_ai_app_apply_refusal($row, 7, 3), 'its own words-only proposal');

	$row['request_id'] = 31;

	pg_assert_true(pg_design_ai_proposal_in_set($row), 'made for a request');
	pg_assert_same('proposal_not_yours', pg_design_ai_app_apply_refusal($row, 7, 3), 'a proposal of a set: the person who asked applies it');
}

// Pinegrap AI's loop (includes/workspace/ai.php) offers a request from the
// editor the tools of its own kind, the site tools included, and hands
// list_pages and find_text to the designer's tool runner.
function test_designer_ai_set_pinegrap_ai_loop_reaches_the_site_tools()
{
	$ai = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains('return ws_ai_studio_tools_with(array_merge($tools, pg_design_ai_tools($row)), ', $ai, 'the editor request\'s tools are chosen by its row');
	pg_assert_contains("|| (ws_design_ai() && in_array(\$name, array_merge(pg_design_ai_tool_names(), pg_design_ai_site_tool_names(), pg_design_ai_console_tool_names(), array('draw_picture')), true))) {\n        if (!ws_design_ai()) {", $ai, 'the site tools run through the designer');
	pg_assert_contains('$result = pg_design_ai_tool_run($row, $state, $name, $args, $asker);', $ai, 'the designer runs them');

	$site = array('page_id' => 4, 'message_id' => 0, 'note_id' => 0, 'node_id' => PG_DESIGN_AI_SITE);
	$names = array();

	foreach (pg_design_ai_tools($site) as $tool) {
		$names[] = $tool['function']['name'];
	}

	foreach (pg_design_ai_site_tool_names() as $name) {
		pg_assert_true(in_array($name, $names, true), $name . ' is offered');
	}
}
