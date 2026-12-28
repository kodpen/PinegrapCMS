<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a request to the designer's Assistant for the whole site
 * answered through the API (includes/api/resources/design.php): the search
 * route and its answer, the set a proposal names, the routes' rows, and
 * Claude's design block for such a request.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');

function designer_ai_api_site_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function test_designer_ai_api_site_search_route()
{
	$route = designer_ai_api_site_test_route('design.search');

	pg_assert_true(is_array($route), 'the route is declared');
	pg_assert_same('GET', $route['method']);
	pg_assert_same('/design/search', $route['path']);
	pg_assert_same('design:read', $route['scope']);
	pg_assert_same('DesignSearch', $route['returns']);

	$names = array();

	foreach ($route['params'] as $param) {
		$names[$param['name']] = $param;
	}

	pg_assert_true(!empty($names['q']['required']), 'q is required');
	pg_assert_same(100, $names['q']['max_length'], 'the words find_text takes');
	pg_assert_true(isset($names['request']), 'a request for the whole site');
}

function test_designer_ai_api_site_proposal_takes_set()
{
	$route = designer_ai_api_site_test_route('design.proposals.create');
	$set = null;

	foreach ($route['params'] as $param) {
		if ($param['name'] === 'set') {
			$set = $param;
		}
	}

	pg_assert_true(is_array($set), 'set is a field');
	pg_assert_same('int', $set['type']);
	pg_assert_same('body', $set['in']);
}

function test_designer_ai_api_site_set_names_one_request()
{
	pg_assert_same(array('id' => 0, 'error' => ''), api_design_set_request_id(0, 0), 'neither');
	pg_assert_same(array('id' => 7, 'error' => ''), api_design_set_request_id(7, 0), 'request_id alone');
	pg_assert_same(array('id' => 9, 'error' => ''), api_design_set_request_id(0, 9), 'set alone');
	pg_assert_same(array('id' => 9, 'error' => ''), api_design_set_request_id(9, 9), 'both alike');

	$two = api_design_set_request_id(7, 9);

	pg_assert_same(0, $two['id'], 'two requests');
	pg_assert_true($two['error'] !== '', 'refused in words');
}

function test_designer_ai_api_site_search_answer()
{
	$found = pg_design_ai_find_answer(array('places' => array(
		array('page_id' => 4, 'page' => 'about', 'node' => 'sd_2', 'text' => 'About Kodpen'),
		array('component_id' => 7, 'component' => 'Footer', 'node' => 'sd_9', 'text' => 'Kodpen footer'),
	), 'more' => false), 'kodpen');

	$out = api_design_search_out($found);

	pg_assert_same('kodpen', $out['q']);
	pg_assert_same(2, $out['count']);
	pg_assert_false($out['more'], 'under the limit');
	pg_assert_same(array('page_id' => 4, 'page_name' => 'about', 'component_id' => null, 'component_name' => null, 'node_id' => 'sd_2', 'text' => 'About Kodpen', 'designs' => array(), 'open_design' => null), $out['places'][0], 'a page');
	pg_assert_same(array('page_id' => null, 'page_name' => null, 'component_id' => 7, 'component_name' => 'Footer', 'node_id' => 'sd_9', 'text' => 'Kodpen footer', 'designs' => array(), 'open_design' => null), $out['places'][1], 'a shared component');

	$cut = api_design_search_out(pg_design_ai_find_answer(array('places' => array(
		array('page_id' => 4, 'page' => 'about', 'node' => 'sd_2', 'text' => 'x'),
	), 'more' => true), 'kodpen'));

	pg_assert_true($cut['more'], 'past the limit');

	$none = api_design_search_out(pg_design_ai_find_answer(array('places' => array(), 'more' => false), 'kodpen'));

	pg_assert_same(0, $none['count']);
	pg_assert_same(array(), $none['places']);
}

function test_designer_ai_api_site_search_schema_matches_the_answer()
{
	$out = api_design_search_out(pg_design_ai_find_answer(array('places' => array(
		array('page_id' => 4, 'page' => 'about', 'node' => 'sd_2', 'text' => 'x'),
	), 'more' => false), 'kodpen'));

	pg_assert_same(array_keys(api_design_search_schema()), array_keys($out), 'the answer\'s fields');
	pg_assert_same(array_keys(api_design_search_place_schema()), array_keys($out['places'][0]), 'a place\'s fields');
}

function test_designer_ai_api_site_claude_is_asked_too()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	pg_assert_false(strpos($source, 'Claude works on one page at a time') !== false, 'Claude takes a request for the whole site');

	$claude = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');

	pg_assert_true(strpos($claude, 'GET /design/search?q=...&request={id}') !== false, 'the routine is told the search');
	pg_assert_true(strpos($claude, '{"set": {id}}') !== false, 'and the set');
}

function test_designer_ai_api_site_set_holds_twenty_pages()
{
	$rows = array();

	for ($i = 1; $i <= 19; $i++) {
		$rows[] = array('page_id' => $i, 'node_id' => '');
	}

	pg_assert_true(api_design_set_has_room($rows, 50), 'a 20th page');

	$rows[] = array('page_id' => 0, 'node_id' => PG_DESIGN_AI_COMPONENT . '3');

	pg_assert_false(api_design_set_has_room($rows, 50), 'a shared component counts as a place: no 21st');
	pg_assert_true(api_design_set_has_room($rows, 4), 'a page already in the set takes another proposal');
	pg_assert_true(api_design_set_has_room(array(), 4), 'an empty set');
	pg_assert_same(20, PG_DESIGN_AI_SITE_PAGES, 'the limit is the site request\'s');
}
