<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shared component as a place of its own in a request for the
 * whole site to the designer's Assistant (includes/designer_ai.php): how a
 * proposal names the component without a page, the place keys the
 * conversation keeps, grouping and the limits with a component among the
 * pages, and the tools and instructions that offer component_id.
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

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');

function _designer_ai_component_op($text)
{
	return array('op' => 'update', 'node' => 'sd_2', 'text' => $text);
}

function _designer_ai_component_site_row()
{
	return array('page_id' => 9, 'message_id' => 0, 'note_id' => 0, 'node_id' => PG_DESIGN_AI_SITE);
}

function test_designer_ai_component_proposal_names_the_component()
{
	$node = pg_design_ai_component_node_id(7);

	pg_assert_same('*component:7', $node, 'the prefix and the id');
	pg_assert_same(7, pg_design_ai_proposal_component_id(array('page_id' => 0, 'node_id' => $node)), 'read back');
	pg_assert_same(0, pg_design_ai_proposal_component_id(array('page_id' => 4, 'node_id' => $node)), 'a page proposal is never a component');
	pg_assert_same(0, pg_design_ai_proposal_component_id(array('page_id' => 4, 'node_id' => 'sd_12')), 'an element id');
	pg_assert_same(0, pg_design_ai_proposal_component_id(array('page_id' => 0, 'node_id' => '')), 'the whole page');
	pg_assert_same(0, pg_design_ai_proposal_component_id(array('page_id' => 0, 'node_id' => '*component:')), 'no id');
	pg_assert_same(0, pg_design_ai_proposal_component_id(array('page_id' => 0, 'node_id' => '*component:7x')), 'not a number');
	pg_assert_true(strlen(pg_design_ai_component_node_id(4294967295)) <= 64, 'fits design_proposals.node_id');
}

function test_designer_ai_component_place_keys()
{
	pg_assert_same(4, pg_design_ai_place_key(4), 'a page by its id');
	pg_assert_same('c7', pg_design_ai_place_key(0, 7), 'a component apart from the pages');
	pg_assert_same('c7', pg_design_ai_place_key(4, 7), 'the component wins');
	pg_assert_same('Page 4', pg_design_ai_place_label(4));
	pg_assert_same('Shared component 7', pg_design_ai_place_label('c7'));
}

function test_designer_ai_component_grouped_as_a_place_of_its_own()
{
	$grouped = pg_design_ai_group_pages(array(
		array('page_id' => 4, 'ops' => array(_designer_ai_component_op('a'))),
		array('page_id' => 0, 'component_id' => 7, 'ops' => array(_designer_ai_component_op('b'))),
		array('page_id' => 0, 'component_id' => 7, 'ops' => array(_designer_ai_component_op('c')), 'summary' => 'Footer phone'),
		array('page_id' => 7, 'ops' => array(_designer_ai_component_op('d'))),
	));

	pg_assert_same(3, count($grouped), 'page 7 and component 7 are two places');
	pg_assert_same(7, $grouped[1]['component_id'], 'the component in its order');
	pg_assert_same(0, $grouped[1]['page_id'], 'with no page');
	pg_assert_same(array(_designer_ai_component_op('b'), _designer_ai_component_op('c')), $grouped[1]['ops'], 'its calls add up');
	pg_assert_same('Footer phone', $grouped[1]['summary']);
	pg_assert_same(0, $grouped[0]['component_id'], 'a page has none');
	pg_assert_same(7, $grouped[2]['page_id']);
}

function test_designer_ai_component_counts_in_the_limits()
{
	$pages = array(
		array('page_id' => 1, 'ops' => array()),
		array('page_id' => 0, 'component_id' => 7, 'ops' => array()),
	);

	pg_assert_same('', pg_design_ai_site_change_limit($pages, 'c7', 2), 'a component already changed always may');
	pg_assert_contains('Page 3 was not changed', pg_design_ai_site_change_limit($pages, 3, 2), 'the component counts as a page');
	pg_assert_contains('Shared component 8 was not changed', pg_design_ai_site_change_limit($pages, 'c8', 2), 'named in words');
	pg_assert_same('', pg_design_ai_site_change_limit($pages, 7, 3), 'page 7 is not component 7');

	$read = array(1 => 1, 'c7' => 1);

	pg_assert_same('', pg_design_ai_site_read_limit($read, 'c7', 2), 'a component already read is read again');
	pg_assert_contains('Shared component 8 was not read', pg_design_ai_site_read_limit($read, 'c8', 2), 'past the limit');
	pg_assert_contains('Page 5 was not read', pg_design_ai_site_read_limit($read, 5, 2), 'a page past it');
}

function test_designer_ai_component_id_offered_to_a_site_request_only()
{
	$by_name = function ($tools) {
		$out = array();

		foreach ($tools as $tool) {
			$out[$tool['function']['name']] = $tool['function']['parameters'];
		}

		return $out;
	};

	$site = $by_name(pg_design_ai_tools(_designer_ai_component_site_row()));
	$page = $by_name(pg_design_ai_tools(array('page_id' => 9, 'message_id' => 0, 'note_id' => 0, 'node_id' => '')));

	foreach (array('read_page', 'page_set', 'page_replace', 'page_insert', 'page_remove') as $name) {
		pg_assert_true(isset(((array) $site[$name]['properties'])['component_id']), $name . ' takes component_id');
		pg_assert_false(in_array('page_id', $site[$name]['required'], true), $name . ': page_id or component_id');
		pg_assert_false(isset(((array) $page[$name]['properties'])['component_id']), $name . ': a page request has none');
		pg_assert_true(in_array('page_id', $page[$name]['required'], true), $name . ': a page request keeps page_id');
	}

	foreach (array('page_css', 'page_rewrite') as $name) {
		pg_assert_false(isset(((array) $site[$name]['properties'])['component_id']), $name . ' changes a whole page only');
	}
}

function test_designer_ai_component_in_the_site_prompt()
{
	$prompt = pg_design_ai_system_prompt(_designer_ai_component_site_row(), array('id' => 0), array('page_name' => 'about', 'page_id' => 9, 'framework' => 'bootstrap5'));

	pg_assert_contains('A shared component is a place of its own', $prompt);
	pg_assert_contains('read_page and its component_id', $prompt, 'how it is read');
	pg_assert_contains('Inside a page it stays a <pg-keep> part', $prompt, 'and what it is inside a page');
}

// A Workspace channel's card: a component is looked up as a component, not
// as page 0, or its card says the page is gone and offers no Apply.
function test_designer_ai_component_in_a_channel()
{
	$told = pg_design_ai_ws_component_told(array('component_id' => 7, 'component_pages' => 3));
	pg_assert_contains('3', $told['pages_told'], 'on how many pages it shows');
	pg_assert_same(false, strpos($told['pages_told'], '{n}'));
	pg_assert_true($told['gone_told'] !== '', 'a deleted component is not told as a page');
	pg_assert_same(array('pages_told' => '', 'gone_told' => ''), pg_design_ai_ws_component_told(array('component_id' => 0, 'component_pages' => 3)), 'a page has neither');

	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
	$map = substr($code, strpos($code, 'function pg_design_ai_proposals_map('));
	$map = substr($map, 0, strpos($map, "\n}\n"));
	pg_assert_contains('!pg_design_ai_proposal_target($row)', $map, 'gone is asked of what the proposal changes');
	pg_assert_same(false, strpos($map, '!pg_design_ai_page('));
}
