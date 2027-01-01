<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * GET /guide (guide.read): the guide an AI agent reads before it works on the
 * site (includes/fn/agent_guide.php) - the topic list, one topic, or one
 * section of a topic. Any valid credentials read it: it holds no record of
 * the site, only how the software is used, so it has no scope of its own.
 * Like every GET, the answer carries an ETag and an unchanged one sent in
 * If-None-Match is answered 304 with no body.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');

require_once(PG_FUNCTIONS_DIR . '/includes/api/missing_permission.php');

// The ids of the routes the caller's scopes cover, which decide the topics
// listed beside start and which tools a topic's text names as callable. Over
// MCP a caller the money tools are closed to (pg_mcp_caller_money_open(),
// an OAuth connection) is told of none of them, as its tools/list holds none.
function api_guide_route_ids() {

	$money = !function_exists('pg_mcp_caller_money_open') || pg_mcp_caller_money_open();

	$agents = !function_exists('pg_mcp_caller_agents_open') || pg_mcp_caller_agents_open();

	return api_guide_route_ids_for(api_schema(), api_current_scopes(), $money, function_exists('pg_mcp_caller_money_open'), $agents);

}

// The ids of the routes of $schema that $scopes cover; $money false leaves
// out every route marked 'moves_money' or 'makes_media', and $mcp true every
// route that is no tool ('mcp' => false), $agents false every route marked
// 'agents_only' (as $money when left out). Pure.
function api_guide_route_ids_for($schema, $scopes, $money, $mcp = false, $agents = null) {

	$ids = array();

	foreach ($schema as $route) {

		if (!isset($route['id'], $route['scope']) || !api_has_scope($scopes, api_route_scope($route, $scopes))) {

			continue;

		}

		if (!$money && (!empty($route['moves_money']) || !empty($route['makes_media']))) {

			continue;

		}

		if (!(($agents === null) ? $money : $agents) && !empty($route['agents_only'])) {

			continue;

		}

		if ($mcp && isset($route['mcp']) && ($route['mcp'] === false)) {

			continue;

		}

		$ids[] = (string)$route['id'];

	}

	return $ids;

}

function api_guide_read($params) {

	$registry = pg_agent_guide_registry();

	$modules = pg_agent_guide_modules_on();

	$topic = isset($params['topic']) ? (string)$params['topic'] : '';

	$section = isset($params['section']) ? (string)$params['section'] : '';

	if (($section !== '') && ($topic === '')) {

		api_fail_validation(lang('A section is read within a topic: send topic as well.'), 'topic');

	}

	$route_ids = api_guide_route_ids();

	$answer = pg_agent_guide_answer($registry, pg_agent_guide_listed($registry, $route_ids, $modules), $modules, $topic, $section, $route_ids, api_missing_caller());

	if ($answer['status'] === 404) {

		api_fail_not_found(($answer['what'] === 'section') ? lang('Guide section') : lang('Guide topic'));

	}

	api_ok($answer['body']);

}
