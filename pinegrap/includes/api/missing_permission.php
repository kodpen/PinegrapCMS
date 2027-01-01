<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which permission a caller lacks for a route, and where a person ticks it.
 * The MCP server (tools_find, tools_describe, a call of a tool the caller
 * does not hold) and the agent guide answer with it, so an assistant can say
 * what is missing rather than that a thing cannot be done.
 *
 * Only routes and permissions are named here, never a record or what one
 * holds, and nothing here grants anything.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_MCP_ENTRY')) {
	exit;
}

require_once(dirname(__FILE__) . '/scopes.php');

// The permissions a caller of $kind (oauth, device or server) can never be
// given, so no answer sends a person to tick them: a subscription's
// permission is not handed out by sign-in (pg_oauth_ceiling()), and a
// person's own plans, the screen they have open and a reply in a person's name
// are no application key's.
function api_missing_never($kind) {

	return ($kind === 'server')
		? array('workspace:personal_plans', 'workspace:screen', 'forms:reply', 'records:delete_permanently')
		: array('webhooks:manage');

}

// A permission as the consent screen and Application Access write it:
// array('group' => its name, 'half' => read or write, 'label' => both, in
// the site's language), or null for a scope of none of $groups
// (api_scope_groups()).
function api_missing_label($groups, $scope) {

	foreach ((array)$groups as $group) {

		foreach (array('read', 'write') as $half) {

			if (!isset($group[$half]) || ((string)$group[$half] === '') || ($group[$half] !== $scope)) {

				continue;

			}

			$name = lang($group['label']);

			$words = ($half === 'read')
				? lang('Read only')
				: (empty($group['read']) ? lang('Manage') : lang('Read and write'));

			return array('group' => $name, 'half' => $half, 'label' => $name . ' · ' . $words);

		}

	}

	return null;

}

// Where a person gives $scope to a caller, one English sentence for the
// assistant. $facts is api_missing_facts(): what the application may hold at
// most (ceiling) and what the person's own account may (owner).
function api_missing_where($scope, $facts) {

	$screen = $facts['screen'];

	if (!in_array($scope, $facts['owner'], true)) {

		return 'The account this connection acts for has no such right on the site, so it cannot be ticked until an administrator gives the account that right.';

	}

	if ($facts['kind'] !== 'oauth') {

		return 'An administrator ticks it for this application on the panel\'s "' . $screen . '" screen.';

	}

	if (!in_array($scope, $facts['ceiling'], true)) {

		return 'An administrator first ticks it for the sign-in application on the panel\'s "' . $screen . '" screen; then the person connects this application again and ticks it on the consent screen.';

	}

	return 'The person connects this application again and ticks it on the consent screen.';

}

// The routes of $schema a caller holding $scopes lacks a permission for:
// route id => array('permission' => scope, 'group', 'half', 'label',
// 'where'). Left out: a route that is no tool for anybody of this kind, one
// closed to an app connected by sign-in ($money false), and one whose
// permission cannot be given (api_missing_never(), a module switched off).
function api_missing_map($schema, $scopes, $facts, $money = true) {

	$map = array();

	$entries = array();

	foreach ((array)$schema as $route) {

		$scope = api_route_scope($route, $scopes);

		if (!isset($route['id']) || !empty($route['public']) || ($scope === '') || api_has_scope($scopes, $scope)) {

			continue;

		}

		if (isset($route['mcp']) && (($route['mcp'] === false) || in_array($route['mcp'], array('agent', 'claude'), true))) {

			continue;

		}

		if (!$money && (!empty($route['moves_money']) || !empty($route['makes_media']) || !empty($route['agents_only']))) {

			continue;

		}

		if (!array_key_exists($scope, $entries)) {

			$label = (in_array($scope, api_missing_never($facts['kind']), true) || in_array($scope, $facts['off'], true))
				? null
				: api_missing_label($facts['groups'], $scope);

			$entries[$scope] = ($label === null)
				? null
				: array('permission' => $scope) + $label + array('where' => api_missing_where($scope, $facts));

		}

		if ($entries[$scope] !== null) {

			$map[(string)$route['id']] = $entries[$scope];

		}

	}

	return $map;

}

// What api_missing_where() and api_missing_map() read, for this request's
// caller.
function api_missing_facts() {

	$app = api_current_app();

	$app = is_array($app) ? $app : array();

	$kind = isset($app['kind']) ? (string)$app['kind'] : 'server';

	$owner = (isset($app['owner']) && is_array($app['owner'])) ? $app['owner'] : null;

	if (($owner === null) && !empty($app['owner_user_id'])) {

		$owner = api_load_owner((int)$app['owner_user_id']);

	}

	$oauth_app = ($kind === 'oauth') ? pg_oauth_app() : null;

	$groups = api_scope_groups();

	$off = array();

	foreach (api_scopes_all() as $scope) {

		if (api_scope_module_off($scope, api_scope_shop_open($scope), !defined('CALENDARS') || (CALENDARS === true)) !== '') {

			$off[] = $scope;

		}

	}

	return array(
		'kind'    => in_array($kind, array('oauth', 'device'), true) ? $kind : 'server',
		'groups'  => $groups,
		'off'     => $off,
		'ceiling' => is_array($oauth_app) ? pg_oauth_ceiling($oauth_app) : array(),
		'owner'   => is_array($owner) ? api_owner_scopes($owner) : array(),
		'screen'  => lang('Application Access')
	);

}

// api_missing_map() for this request's caller, worked out once a request.
function api_missing_caller() {

	static $map = null;

	if ($map === null) {

		$money = !function_exists('pg_mcp_caller_money_open') || pg_mcp_caller_money_open();

		$map = api_missing_map(api_schema(), api_current_scopes(), api_missing_facts(), $money);

	}

	return $map;

}
