<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The MCP server's tools: the external API's endpoints, offered to an AI
 * application.
 *
 * Every route in includes/api/schema.php (and what the modules add) is one
 * tool. Its name comes from the route id, its description from the route's
 * summary and description, its input schema from the declared parameters, so
 * a new endpoint is a new tool without a line here. A tool runs the route in
 * this request, through the same checks integration.php applies - the
 * permission, the parameters, the handler - and the handler's answer becomes
 * the tool's result.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_MCP_ENTRY')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');

require_once(PG_FUNCTIONS_DIR . '/includes/api/missing_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/permanent_delete.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/route_files.php');

// The most bytes of a picture in a tool's answer.
if (!defined('PG_MCP_PICTURE_BYTES')) {
	define('PG_MCP_PICTURE_BYTES', 262144);
}

// Whether a route is offered as a tool at all, whoever asks.
//
// Signing in, push registration and the API's own description are about the
// connection rather than the site's data, and a connection made through MCP
// has its own sign-in. The *_post routes are second addresses of a DELETE or
// PATCH for servers that drop those verbs; a tool call never travels as that
// verb, so the original route is the only one needed. A route with no scope
// is public and is no tool either, nor one that says 'mcp' => false: an
// address an app polls to stay in step with the screen, not an action. A
// route that needs credentials but no scope is a tool only when it says
// 'mcp' => true: the guide (guide.read), which every caller may read.
//
// A route that says 'mcp' => 'agent' is an application agent's own (its
// instructions, its request queue, its report and its wakes): a tool only
// when $agent says the caller is an active application agent's own key
// (pg_mcp_agent_routes_open()). A person's OAuth connection or devices
// session must never answer, claim or report as the agent. 'mcp' => 'claude'
// is the same for the key of the application chosen for Claude: $agent is
// then 'claude', or 'both' where that application has an agent of its own
// (pg_mcp_caller_kind()).
function pg_mcp_route_is_offered($route, $agent = false) {

	$id = isset($route['id']) ? (string)$route['id'] : '';

	if (($id === '') || !empty($route['public']) || !isset($route['scope'])) {

		return false;

	}

	if (($route['scope'] === '') && (!isset($route['mcp']) || ($route['mcp'] !== true))) {

		return false;

	}

	if (isset($route['mcp']) && ($route['mcp'] === false)) {

		return false;

	}

	if (isset($route['mcp']) && ($route['mcp'] === 'agent') && !in_array($agent, array(true, 'both'), true)) {

		return false;

	}

	if (isset($route['mcp']) && ($route['mcp'] === 'claude') && !in_array($agent, array('claude', 'both'), true)) {

		return false;

	}

	foreach (array('auth.', 'push.', 'docs.') as $prefix) {

		if (strpos($id, $prefix) === 0) {

			return false;

		}

	}

	return (substr($id, -5) !== '_post');

}

// What a model is told on top of the route's own description, for the
// tools where it goes wrong without it: the form writes are addressed by
// field names it cannot guess, and a rich-text answer keeps only the HTML
// the field's html_allowed lists. A tool of an area the guide has a topic
// for ends with "Guide: <topic>." (pg_mcp_tool_guide_line()). Empty for every
// other route. The REST document keeps the route's description alone.
function pg_mcp_tool_guidance($route_id) {

	$guidance = pg_mcp_tool_guidance_own($route_id);

	$guide = pg_mcp_tool_guide_line($route_id);

	return trim($guidance . (($guidance !== '' && $guide !== '') ? ' ' : '') . $guide);

}

// "Guide: <topic>." for a route whose area has a listed topic, or ''. The
// caller holds the tool it is described for, so the topic is listed for them
// whenever its file is there and its module is on.
function pg_mcp_tool_guide_line($route_id) {

	static $registry = null;

	static $modules = null;

	if ($registry === null) {

		$registry = pg_agent_guide_registry();

		$modules = pg_agent_guide_modules_on();

	}

	$topic = pg_agent_guide_topic_of_route($registry, pg_agent_guide_listed($registry, array((string)$route_id), $modules), (string)$route_id);

	return ($topic !== '') ? 'Guide: ' . $topic . '.' : '';

}

// The lines a few tools carry for themselves, beside the guide's.
function pg_mcp_tool_guidance_own($route_id) {

	$fields = 'Answers go by field name, as forms_fields (or pinegrap://forms/{id}/fields) lists the form\'s fields: a choice by option value, rich_text as HTML within html_allowed (no class) and max_length.';

	switch ($route_id) {

		case 'forms.submission_create':
		case 'forms.submission_update':

			return $fields . ' Upload: files_create (form_id, field), then {name, file_id}. A dry_run answer\'s removed lists what would be cut.';

		case 'forms.submission_reply':

			return 'It e-mails a person outside the site at once, in the user\'s name, and cannot be taken back: send only what the user asked for, with dry_run true first; then show to and subject to the user.';

		case 'forms.get':

			return 'To write a record on this form, read forms_fields for what each field takes.';

	}

	return '';

}

// The tool's name: the route id with its dots turned into underscores.
// MCP itself allows a dot, but the model APIs most clients pass tools on to
// accept only letters, digits, underscores and hyphens.
function pg_mcp_tool_name($route_id) {

	return substr((string)preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)$route_id), 0, 64);

}

// One parameter as JSON Schema: the OpenAPI document's translation of the
// declared type, its description, and null allowed where the parameter
// clears a field. Its unit is left out: the tool names the units of all its
// figures in one sentence (pg_mcp_tool_units()).
function pg_mcp_param_schema($param) {

	unset($param['unit']);

	$schema = api_openapi_type($param);

	$said = api_param_said($param);

	if ($said !== '') {

		$schema['description'] = isset($schema['description'])
			? $said . ' ' . $schema['description']
			: $said;

	}

	if (!empty($param['nullable']) && isset($schema['type']) && is_string($schema['type'])) {

		$schema['type'] = array($schema['type'], 'null');

		// An enum lists every value it takes, so a nullable one lists null
		// as well, or the client's validator refuses the clear.
		if (isset($schema['enum'])) {

			$schema['enum'][] = null;

		}

	}

	// The empty text the read answers is a value of the enum too.
	if (!empty($param['blank']) && isset($schema['enum'])) {

		$schema['enum'][] = '';

	}

	return $schema;

}

// A parameter of a route with very many of them, cut to fit the tool's size
// budget: its bounds are left to the router's refusal, and the route's
// mcp_brief gives its words where the document's are long ('' for none). The
// OpenAPI document keeps the bounds and the full description. Pure.
function pg_mcp_param_brief($schema, $name, $brief) {

	$schema = array_diff_key($schema, array('minimum' => 0, 'maximum' => 0, 'maxLength' => 0, 'maxItems' => 0));

	if (isset($brief[$name])) {

		unset($schema['description']);

		if ($brief[$name] !== '') {

			$schema['description'] = $brief[$name];

		}

	}

	return $schema;

}

// The tool for a route.
//
// The hints tell the application how careful to be (MCP ToolAnnotations): a
// GET only reads; a creation only adds, and so does a proposal (a change
// card the person applies or sets aside); anything else that writes may
// change or remove what is there. Writes that can be rehearsed take dry_run,
// the API's X-Dry-Run: the call is checked all the way to the write and the
// answer says what would have been done.
function pg_mcp_tool_from_route($route) {

	$properties = array();

	$required = array();

	foreach ((isset($route['params']) ? $route['params'] : array()) as $param) {

		// A field only the API takes: what it names is had by routes that are
		// no tools.
		if (isset($param['mcp']) && ($param['mcp'] === false)) {

			continue;

		}

		// Not offered to a caller who may not delete for good; sent anyway,
		// the record goes to the Recycle Bin (api_permanent_gate()).
		if (($param['name'] === 'permanent') && !api_caller_permanent_allowed()) {

			continue;

		}

		$properties[$param['name']] = pg_mcp_param_schema($param);

		if (isset($route['mcp_brief'])) {

			$properties[$param['name']] = pg_mcp_param_brief($properties[$param['name']], $param['name'], $route['mcp_brief']);

		}

		if (!empty($param['required'])) {

			$required[] = $param['name'];

		}

	}

	$read_only = ($route['method'] === 'GET');

	if (!$read_only && !empty($route['dry_run']) && !isset($properties['dry_run'])) {

		$properties['dry_run'] = array(
			'type'        => 'boolean',
			'description' => 'Check the call, write nothing.'
		);

	}

	$input_schema = array(
		'type'       => 'object',
		'properties' => (object)$properties
	);

	if (!empty($required)) {

		$input_schema['required'] = $required;

	}

	$segments = explode('.', (string)$route['id']);

	$last = end($segments);

	$description = isset($route['summary']) ? (string)$route['summary'] : '';

	if (isset($route['description']) && ($route['description'] !== '')) {

		$description .= (($description !== '') ? '. ' : '') . $route['description'];

	}

	$units = pg_mcp_tool_units($route);

	if ($units !== '') {

		$description .= (($description !== '') ? ' ' : '') . $units;

	}

	$guidance = pg_mcp_tool_guidance((string)$route['id']);

	if ($guidance !== '') {

		$description .= (($description !== '') ? ' ' : '') . $guidance;

	}

	return array(
		'name'        => pg_mcp_tool_name($route['id']),
		'title'       => isset($route['summary']) ? (string)$route['summary'] : (string)$route['id'],
		'description' => $description,
		'inputSchema' => $input_schema,
		'annotations' => array(
			'title'           => isset($route['summary']) ? (string)$route['summary'] : (string)$route['id'],
			'readOnlyHint'    => $read_only,
			'destructiveHint' => !$read_only && !pg_mcp_route_only_adds($last),
			'idempotentHint'  => $read_only,
			'openWorldHint'   => false
		)
	);

}

// Whether a route id's last part names a write that only adds: create or
// propose, alone (products.create) or after what it adds
// (forms.submission_create, calendars.event_create).
function pg_mcp_route_only_adds($last) {

	return (preg_match('#(?:^|_)(?:create|propose)\z#', (string)$last) === 1);

}

// The units a route's figures are taken in, as one sentence of the tool's
// description: "Weight in pounds; length, width, height in inches.", or ''.
// Said once, because a word on each parameter takes the product tools over
// their size budget. Where the caller may name another unit it also hears
// which ones the site's own screens show, as a person reads the figures there.
function pg_mcp_tool_units($route) {

	$units = array();

	$named = false;

	foreach ((isset($route['params']) ? $route['params'] : array()) as $param) {

		$named = $named || !empty($param['unit_by']);

		if (!empty($param['unit'])) {

			$units[$param['unit']][] = $param['name'];

		}

	}

	$said = array();

	foreach ($units as $unit => $names) {

		$said[] = implode(', ', $names) . ' in ' . $unit;

	}

	if (empty($said)) {

		return '';

	}

	return ucfirst(implode('; ', $said)) . ($named
		? ' unless you send a unit; this site\'s screens show ' . (pg_site_metric_units() ? 'kg and cm' : 'lb and in')
		: '') . '.';

}

// The size budget of one tool on tools/list: its description in characters
// and the whole tool as JSON in bytes. A route's 'details' key is never read
// here: reference detail goes there and only the OpenAPI document shows it.
function pg_mcp_tool_budgets() {

	return array('description' => 600, 'tool' => 4096);

}

// Which budgets of pg_mcp_tool_budgets() a tool from pg_mcp_tool_from_route()
// passes: an empty list, or 'description' and/or 'tool'.
function pg_mcp_tool_over_budget($tool) {

	$budgets = pg_mcp_tool_budgets();

	$over = array();

	if (mb_strlen(isset($tool['description']) ? (string)$tool['description'] : '') > $budgets['description']) {

		$over[] = 'description';

	}

	if (strlen((string)pg_mcp_json_encode($tool)) > $budgets['tool']) {

		$over[] = 'tool';

	}

	return $over;

}

// The arguments of a call, sorted into what the route reads from its path and
// what it reads from the query and the body. Answers array('path' => name =>
// value, 'input' => name => value, 'body_keys' => list, 'dry_run' => true,
// false, or null for a value that is neither, 'job' => an assistant job's
// token, '' for none).
//
// Values go on as they came: the route's own validation types and checks them,
// exactly as it would a request. A path value is turned into text, which is
// what a path is made of. An argument the route does not declare is passed on
// as a body key, so the route refuses it by name rather than the call
// succeeding without it.
//
// dry_run is read by the same rule as X-Dry-Run (api_dry_run_value()): the
// schema says boolean, but a client that sends "yes" or "True" means a
// rehearsal, and reading that as false would make the write it asked not to.
function pg_mcp_arguments($route, $arguments) {

	$split = array('path' => array(), 'input' => array(), 'body_keys' => array(), 'dry_run' => false, 'job' => '');

	if (!is_array($arguments)) {

		return $split;

	}

	$where = array();

	foreach ((isset($route['params']) ? $route['params'] : array()) as $param) {

		$where[$param['name']] = isset($param['in']) ? $param['in'] : 'query';

	}

	foreach ($arguments as $name => $value) {

		$name = (string)$name;

		if (($name === 'dry_run') && !isset($where['dry_run'])) {

			$split['dry_run'] = (is_scalar($value) || ($value === null)) ? api_dry_run_value($value) : null;

			continue;

		}

		// An assistant job's token travels as the API's header does.
		if (($name === 'job') && !isset($where['job'])) {

			$split['job'] = is_string($value) ? $value : '';

			continue;

		}

		// Claude's own key and an agent's that works only on what it is asked name the request it reads the site's records for
		// (ws_api_claude_asker_reads()); no tool lists it.
		if (($name === 'request') && !isset($where['request']) && function_exists('ws_api_asked_key') && (ws_api_asked_key() !== '')) {

			$split['input']['request'] = $value;

			continue;

		}

		$in = isset($where[$name]) ? $where[$name] : 'body';

		if ($in === 'path') {

			$split['path'][$name] = is_scalar($value) ? (string)$value : '';

			continue;

		}

		// The API reads query values as text, the way a URL carries them.
		if (($in === 'query') && is_bool($value)) {

			$value = $value ? 'true' : 'false';

		}

		$split['input'][$name] = $value;

		if ($in === 'body') {

			$split['body_keys'][] = $name;

		}

	}

	return $split;

}

// The route's path with its placeholders filled in, for the request log.
function pg_mcp_route_path($route, $path_values) {

	return (string)preg_replace_callback('#\{([a-z_]+)\}#i', function ($found) use ($path_values) {

		return isset($path_values[$found[1]]) ? rawurlencode((string)$path_values[$found[1]]) : $found[0];

	}, (string)$route['path']);

}

// A route as the tool of a site that runs $modules (pg_agent_guide_modules_on()):
// null for one that 'needs' a module that is off, else without the parameters
// that need one, and with the words 'mcp_with' has for a module that is on
// (module => 'description' or a parameter => text) at the end of those. The
// OpenAPI document says of 'needs' and 'mcp_with' nothing. Pure.
function pg_mcp_route_on_site($route, $modules) {

	if (isset($route['needs']) && !in_array($route['needs'], $modules, true)) {

		return null;

	}

	$more = array();

	foreach (isset($route['mcp_with']) ? $route['mcp_with'] : array() as $module => $words) {

		$more += in_array($module, $modules, true) ? $words : array();

	}

	if (isset($more['description'])) {

		$route['description'] .= ' ' . $more['description'];

	}

	$params = array();

	foreach (isset($route['params']) ? $route['params'] : array() as $param) {

		if (isset($param['needs']) && !in_array($param['needs'], $modules, true)) {

			continue;

		}

		if (isset($more[$param['name']])) {

			$param['description'] = (isset($param['description']) ? $param['description'] . ' ' : '') . $more[$param['name']];

		}

		$params[] = $param;

	}

	return array('params' => $params) + $route;

}

// The routes of $schema a caller holding $scopes may use, by tool name. The
// resources and prompts (resources.php, prompts.php) are offered from the
// same list, so a route that is no tool for the caller is no resource either.
// $agent is true only for an active application agent's own key
// (pg_mcp_agent_routes_open()), 'claude' for Claude's and 'both' for a key that
// is both: its own routes join the list then. $money
// false leaves out every route closed to an app connected by sign-in, marked
// 'moves_money' or 'makes_media' (pg_mcp_money_open()). $modules: the modules
// the site runs, read here when left out; a route is given as
// pg_mcp_route_on_site() has it. $agents: whether the routes marked
// 'agents_only' are open (pg_mcp_caller_agents_open()), as $money when left out.
function pg_mcp_routes_for($schema, $scopes, $agent = false, $money = true, $modules = null, $agents = null) {

	$routes = array();

	$agents = ($agents === null) ? $money : $agents;

	$modules = ($modules === null) ? pg_agent_guide_modules_on() : $modules;

	foreach ($schema as $route) {

		if (!pg_mcp_route_is_offered($route, $agent) || !api_has_scope($scopes, api_route_scope($route, $scopes))) {

			continue;

		}

		if ((!$money && pg_mcp_route_closed_to_sign_in($route)) || (!$agents && !empty($route['agents_only'])) || api_route_shop_shut($route)) {

			continue;

		}

		$route = pg_mcp_route_on_site($route, $modules);

		if ($route === null) {

			continue;

		}

		$name = pg_mcp_tool_name($route['id']);

		// The first route of a name keeps it, as the router lets the first
		// matching route answer.
		if (!isset($routes[$name])) {

			$routes[$name] = $route;

		}

	}

	return $routes;

}

// tools/list: a tool for each of the caller's routes (pg_mcp_routes_for()).
function pg_mcp_tools_list($routes) {

	$tools = array();

	foreach ($routes as $route) {

		$tools[] = pg_mcp_tool_from_route($route);

	}

	return $tools;

}

/* ---------------------------------------------------------------------------
   Within a request: the caller's tools, and running one
   --------------------------------------------------------------------------- */

// The routes this caller may use, by tool name.
function pg_mcp_routes() {

	static $routes = null;

	if ($routes === null) {

		$routes = pg_mcp_routes_for(api_schema(), api_current_scopes(), pg_mcp_caller_kind(), pg_mcp_caller_money_open(), null, pg_mcp_caller_agents_open());

	}

	return $routes;

}

// Whether the routes marked 'moves_money' or 'makes_media' are tools for a
// caller: never for an OAuth connection ($device with oauth_client_id above
// 0), whichever app holds the token, on mcp.php and the compact address
// alike. A refund, a label or a gift card is done by the person in the panel
// then, a voice message in the Workspace. An
// application key ($device null) and a team devices session keep them. The
// REST API does not read this. Pure.
function pg_mcp_money_open($device) {

	return !(is_array($device) && isset($device['oauth_client_id']) && ((int)$device['oauth_client_id'] > 0));

}

// pg_mcp_money_open() for this request's caller, read once a request.
function pg_mcp_caller_money_open() {

	static $open = null;

	if ($open === null) {

		$open = pg_mcp_money_open(function_exists('api_current_device') ? api_current_device() : null);

	}

	return $open;

}

// Whether the routes marked 'agents_only' are tools for this request's
// caller: for an app connected by sign-in only when its application is an
// agent of the Workspace.
function pg_mcp_caller_agents_open() {

	static $open = null;

	if ($open === null) {

		$open = pg_mcp_caller_money_open() || (function_exists('ws_api_connection_is_agent') && ws_api_connection_is_agent());

	}

	return $open;

}

// Whether a caller is one the money tools are closed to: the opposite of
// pg_mcp_money_open(), without a route's mark. A route marked
// 'moves_money_path' asks it where its one money path would touch the till
// (erp_api_till_path_gate()). Pure.
function pg_mcp_money_closed($device) {

	return !pg_mcp_money_open($device);

}

// pg_mcp_money_closed() for this request's caller.
function pg_mcp_caller_money_closed() {

	return !pg_mcp_caller_money_open();

}

// Whether $name is the tool name of a route marked 'moves_money' that a
// caller holding $scopes would be offered were money open to it: what a
// call by that name is refused with, rather than as an unknown tool. Pure.
function pg_mcp_money_tool_closed($schema, $scopes, $agent, $name) {

	$all = pg_mcp_routes_for($schema, $scopes, $agent, true);

	return isset($all[$name]) && pg_mcp_route_moves_money($all[$name]);

}

// The refusal of a money tool to a caller it is closed to, as
// array(status, code, message, field).
function pg_mcp_money_closed_refusal($field = null) {

	return array(403, 'moves_money_closed', 'This tool moves money and is not open to an app connected by sign-in: the person does it in the site\'s panel.', $field);

}

// The refusal of a media tool ('makes_media') to a caller it is closed to,
// as array(status, code, message, field).
function pg_mcp_media_closed_refusal($field = null) {

	return array(403, 'makes_media_closed', 'This tool makes a sound, a picture or a video with an AI model and is not open to an app connected by sign-in: a person does it in the Workspace.', $field);

}

// The refusal of a tool only an agent can use ('agents_only') to an app
// connected by sign-in, as array(status, code, message, field).
function pg_mcp_agents_only_refusal($field = null) {

	return array(403, 'agents_only', 'This tool works only for an agent of the Workspace: no permission opens it to an app connected by sign-in. An administrator can add the application as an agent.', $field);

}

// What a call of $name is refused with when a caller holding $scopes would be
// offered it were the tools closed to a sign-in connection open to it: the
// money refusal for a route marked 'moves_money', the media refusal for one
// marked 'makes_media', the agents' for one marked 'agents_only', null for any
// other name (an open or unknown tool).
function pg_mcp_closed_tool_refusal($schema, $scopes, $agent, $name, $field = null) {

	$all = pg_mcp_routes_for($schema, $scopes, $agent, true);

	if (!isset($all[$name])) {

		return null;

	}

	if (pg_mcp_route_moves_money($all[$name])) {

		return pg_mcp_money_closed_refusal($field);

	}

	if (pg_mcp_route_makes_media($all[$name])) {

		return pg_mcp_media_closed_refusal($field);

	}

	if (!empty($all[$name]['agents_only'])) {

		return pg_mcp_agents_only_refusal($field);

	}

	return null;

}

// The tools a caller lacks a permission for, by tool name: the route with
// 'missing', its entry of $map (api_missing_map()). Only routes that are
// tools are here, so no answer names one that does not exist.
function pg_mcp_missing_tools($schema, $map) {

	$tools = array();

	$modules = pg_agent_guide_modules_on();

	foreach ((array)$schema as $route) {

		if (!isset($route['id'], $map[(string)$route['id']]) || !pg_mcp_route_is_offered($route) || (pg_mcp_route_on_site($route, $modules) === null)) {

			continue;

		}

		$name = pg_mcp_tool_name($route['id']);

		if (!isset($tools[$name])) {

			$tools[$name] = array('missing' => $map[(string)$route['id']]) + $route;

		}

	}

	return $tools;

}

// pg_mcp_missing_tools() for this request's caller.
function pg_mcp_caller_missing_tools() {

	return pg_mcp_missing_tools(api_schema(), api_missing_caller());

}

// Tools of pg_mcp_missing_tools() as an answer lists them: a row for each
// permission, with where a person ticks it and the tools that need it.
function pg_mcp_missing_rows($tools) {

	$rows = array();

	foreach ($tools as $name => $route) {

		$entry = $route['missing'];

		if (!isset($rows[$entry['permission']])) {

			$rows[$entry['permission']] = array(
				'permission' => $entry['permission'],
				'label'      => $entry['label'],
				'where'      => $entry['where'],
				'tools'      => array()
			);

		}

		$rows[$entry['permission']]['tools'][] = (string)$name;

	}

	return array_values($rows);

}

// The refusal of $name to a caller that lacks its permission, as
// array(status, code, message, field), or null for any other name.
function pg_mcp_missing_tool_refusal($tools, $name, $field = null) {

	if (!isset($tools[$name])) {

		return null;

	}

	$entry = $tools[$name]['missing'];

	return array(403, 'insufficient_scope', 'This tool needs the permission ' . $entry['label'] . ' (' . $entry['permission'] . '), which this connection lacks. ' . $entry['where'], $field);

}

// Why $name is no tool of this request's caller: closed to an app connected
// by sign-in, or behind a permission the caller lacks. Null for a name that
// is no tool at all.
function pg_mcp_caller_tool_refusal($name, $field = null) {

	$closed = pg_mcp_caller_closed_tool_refusal($name, $field);

	if ($closed !== null) {

		return $closed;

	}

	$tools = pg_mcp_caller_missing_tools();

	$refusal = pg_mcp_missing_tool_refusal($tools, $name, $field);

	// Claude at work on a person's request: its answer carries the card that
	// asks for the permission, as after a route's refusal (api_fail_scope()).
	if (($refusal !== null) && api_fail_scope_card($tools[$name]['missing']['permission'])) {

		$refusal[2] .= ' ' . ws_ai_permission_note();

	}

	return $refusal;

}

// The refusal of $name to this request's caller as a tool closed to a sign-in
// connection (pg_mcp_closed_tool_refusal()), or null.
function pg_mcp_caller_closed_tool_refusal($name, $field = null) {

	if (pg_mcp_caller_money_open()) {

		return null;

	}

	return pg_mcp_closed_tool_refusal(api_schema(), api_current_scopes(), pg_mcp_caller_kind(), $name, $field);

}

// Whether the routes marked 'mcp' => 'agent' are open to a caller: only to an
// application's key used as itself ($device null) whose application has an
// active application agent. An OAuth connection and a team devices session
// are device rows and act as their person; a key with no active agent, a
// paused one or a model agent has no queue to work. Pure.
function pg_mcp_agent_routes_open($device, $agent) {

	if (($device !== null) || !is_array($agent)) {

		return false;

	}

	return (isset($agent['kind']) && ($agent['kind'] === 'app') && isset($agent['status']) && ($agent['status'] === 'active'));

}

// Whether this request's caller is an active application agent's own key,
// read once a request. False on a site without the Workspace module.
function pg_mcp_caller_is_agent() {

	static $is = null;

	if ($is === null) {

		$is = function_exists('ws_api_agent_caller_row')
			&& pg_mcp_agent_routes_open(function_exists('api_current_device') ? api_current_device() : null, ws_api_agent_caller_row());

	}

	return $is;

}

// What pg_mcp_route_is_offered() is told of a caller: true for an active
// application agent's own key, 'claude' for the key of the application chosen
// for Claude, 'both' for a key that is both, false for any other. Pure.
function pg_mcp_caller_kind_of($agent, $claude) {

	if ($claude) {

		return $agent ? 'both' : 'claude';

	}

	return (bool)$agent;

}

// pg_mcp_caller_kind_of() for this request's caller. ws_api_is_claude() is
// false for an OAuth connection and a devices session of that application.
function pg_mcp_caller_kind() {

	static $kind = null;

	if ($kind === null) {

		$kind = pg_mcp_caller_kind_of(pg_mcp_caller_is_agent(), function_exists('ws_api_is_claude') && ws_api_is_claude());

	}

	return $kind;

}

// tools/call. On the compact address the four tools that stand for the rest
// are answered by pg_mcp_compact_call(); any other name is a route's tool, on
// both addresses. A refusal is a result with isError set, as MCP asks for errors
// the model should see and could act on - a missing field, a record that is
// not there - rather than a protocol error.
function pg_mcp_tool_call($id, $params, $modern) {

	$name = (isset($params['name']) && is_string($params['name'])) ? $params['name'] : '';

	$arguments = (isset($params['arguments']) && is_array($params['arguments'])) ? $params['arguments'] : array();

	if (pg_mcp_is_compact() && in_array($name, pg_mcp_compact_tool_names(), true)) {

		pg_mcp_compact_call($id, $name, $arguments, $modern);

	}

	$routes = pg_mcp_routes();

	$closed = isset($routes[$name]) ? null : pg_mcp_caller_tool_refusal($name);

	if ($closed !== null) {

		api_send_hook(function ($status_code, $body) use ($id, $modern) {

			pg_mcp_tool_result($id, $status_code, $body, $modern);

		});

		list($status, $code, $message, $field) = $closed;

		api_fail($status, $code, $message, $field);

	}

	if (!isset($routes[$name])) {

		pg_mcp_error($id, -32602, 'Unknown tool: ' . mb_substr($name, 0, 100), null, 200);

	}

	pg_mcp_route_run($routes[$name], $arguments, function ($status_code, $body, $picture = null) use ($id, $modern) {

		pg_mcp_tool_result($id, $status_code, $body, $modern, $picture);

	});

}

// Runs one of the caller's routes (pg_mcp_routes()) as api_run() would run
// it, for a tool call, a resource read or a prompt that embeds a resource.
// Whatever the route answers with, success or refusal, comes back through
// api_send() into the hook and is handed to $answer($status_code, $body),
// which writes the JSON-RPC answer and leaves; this function never returns.
// A route with 'mcp_look' has a function that names the picture of its answer
// (a file's path, '' for none): $answer gets it as a third value.
function pg_mcp_route_run($route, $arguments, $answer) {

	$split = pg_mcp_arguments($route, $arguments);

	$route['path_values'] = $split['path'];

	api_request_method($route['method']);

	api_request_path('/mcp' . pg_mcp_route_path($route, $split['path']));

	api_request_input($split['input']);

	api_request_body_keys($split['body_keys']);

	api_header('X-Dry-Run', $split['dry_run'] ? 'true' : '');

	// The argument job is the job's token (includes/workspace/api_assist_jobs.php);
	// without it a header the client sent still holds.
	if ($split['job'] !== '') {

		api_header('X-Pinegrap-Job', $split['job']);

	}

	api_send_hook(function ($status_code, $body) use ($answer, $route, $split) {

		// A write that went through makes every page the page cache keeps
		// old once the request ends. Every tool call is a POST, so init.php
		// cannot tell, and most routes announce nothing (pg_announce()).
		if (function_exists('pg_page_cache_mcp_dirties') && pg_page_cache_mcp_dirties($route['method'], $split['dry_run'], $status_code)) {

			pg_page_cache_mark_dirty();

		}

		$look = (isset($route['mcp_look']) && ($status_code >= 200) && ($status_code < 300)) ? (string)call_user_func($route['mcp_look'], $body) : '';

		call_user_func($answer, $status_code, $body, ($look !== '') ? pg_mcp_picture_block($look) : null);

	});

	api_current_route($route);

	// pg_mcp_routes() holds only the routes the caller's scopes cover; the
	// check is the router's own and stays, so no caller of this function
	// can run a route past it.
	api_require_route($route);

	if ($split['dry_run'] === null) {

		api_fail(400, 'invalid_dry_run', 'dry_run must be true or false.', 'dry_run');

	}

	if ($split['dry_run'] && empty($route['dry_run'])) {

		api_fail(400, 'dry_run_unsupported', 'This endpoint cannot rehearse a call. Send it without X-Dry-Run.');

	}

	$values = api_validate_input($route, $split['input']);

	api_job_scope($route, $values);

	api_route_load($route);

	// As the router: a write of Claude's needs the asker's right as well.
	if (function_exists('ws_api_claude_asker_stop')) {

		ws_api_claude_asker_stop($route, $values);

	}

	// As the router: two updates of one record wait for each other.
	require_once(PG_FUNCTIONS_DIR . '/includes/api/preconditions.php');
	api_update_lock($route, $values);

	call_user_func($route['handler'], $values);

	api_fail_server();

}

// The handler's answer as a CallToolResult: array('result' => ...) for
// pg_mcp_answer(). The JSON goes as text (pg_mcp_json_encode(), a broken byte
// written as U+FFFD), which every client shows to its model, and as
// structuredContent for the clients that read it. A body that cannot be JSON
// at all is an internal error, as the REST answer turns it into a 500, never
// a result whose text is empty. $picture, a pg_mcp_picture_block(), stands
// after the text, for the model to look at.
function pg_mcp_tool_answer($status_code, $body, $picture = null) {

	$text = pg_mcp_json_encode($body);

	if ($text === null) {

		return array('error' => array('code' => -32603, 'message' => 'Internal error'));

	}

	$result = array(
		'content' => array(
			array('type' => 'text', 'text' => $text)
		),
		'isError' => ($status_code < 200) || ($status_code >= 300)
	);

	if (is_array($body) && !empty($body) && (array_keys($body) !== range(0, count($body) - 1))) {

		$result['structuredContent'] = $body;

	}

	if ($picture !== null) {

		$result['content'][] = $picture;

	}

	return array('result' => $result);

}

// A picture as a tool's answer carries it, or null for a file that is no
// JPEG, PNG or WebP or is past PG_MCP_PICTURE_BYTES: an answer stays small
// enough for a client to read it whole.
function pg_mcp_picture_block($path) {

	// The file may have been written again in this request; PHP keeps the size
	// it read first.
	clearstatcache(true, $path);

	$size = is_file($path) ? (int)filesize($path) : 0;

	$type = (($size > 0) && ($size <= PG_MCP_PICTURE_BYTES)) ? (string)(@getimagesize($path)['mime'] ?? '') : '';

	if (!in_array($type, array('image/jpeg', 'image/png', 'image/webp'), true)) {

		return null;

	}

	return array('type' => 'image', 'data' => base64_encode((string)file_get_contents($path)), 'mimeType' => $type);

}

function pg_mcp_tool_result($id, $status_code, $body, $modern, $picture = null) {

	pg_mcp_answer($id, pg_mcp_tool_answer($status_code, $body, $picture), $modern);

}

/* ---------------------------------------------------------------------------
   The compact list (mcp_compact.php)
   --------------------------------------------------------------------------- */

// Whether this request came to the compact list's address. Its tools/list
// names guide_read, the four tools below and the caller's tools that move
// money (none for an OAuth connection, pg_mcp_money_open()); every
// other tool of the caller is found with tools_find, read with
// tools_describe and run through tools_read or tools_write. A tool called by
// its own name runs as on the full address.
function pg_mcp_is_compact() {

	return defined('PG_MCP_COMPACT') && PG_MCP_COMPACT;

}

// How many names tools_find answers and tools_describe takes at most, and
// how many of the tools the caller lacks tools_find names.
function pg_mcp_compact_limits() {

	return array('find' => 20, 'describe' => 5, 'missing' => 10);

}

// The four tools of the compact list that stand for the rest.
function pg_mcp_compact_tool_names() {

	return array('tools_find', 'tools_describe', 'tools_read', 'tools_write');

}

// Whether a route is run only by its own name: a route that moves money or
// makes a cost. The client's question before such a call then names the
// action itself rather than tools_write.
function pg_mcp_route_moves_money($route) {

	return !empty($route['moves_money']);

}

// Whether a route makes a picture, a video or a sound with an AI model (the
// voice message): closed to an app connected by sign-in, as Claude's
// directory accepts no connector that does, and otherwise a tool as any.
function pg_mcp_route_makes_media($route) {

	return !empty($route['makes_media']);

}

// Whether a route is closed to an app connected by sign-in over MCP
// (pg_mcp_money_open()): marked 'moves_money' or 'makes_media'.
function pg_mcp_route_closed_to_sign_in($route) {

	return pg_mcp_route_moves_money($route) || pg_mcp_route_makes_media($route);

}

// A tool's area: the first part of its route id (products, design,
// workspace, erp...).
function pg_mcp_tool_area($route_id) {

	$segments = explode('.', (string)$route_id);

	return $segments[0];

}

// The areas of the caller's tools, sorted.
function pg_mcp_compact_areas($routes) {

	$areas = array();

	foreach ($routes as $route) {

		$areas[pg_mcp_tool_area($route['id'])] = true;

	}

	$areas = array_keys($areas);

	sort($areas);

	return $areas;

}

// The first sentence of a tool's description, at most 200 characters: what
// tools_find answers for each name.
function pg_mcp_tool_first_sentence($description) {

	$description = trim((string)$description);

	$end = strpos($description, '. ');

	if ($end !== false) {

		$description = substr($description, 0, $end + 1);

	}

	return (mb_strlen($description) > 200) ? rtrim(mb_substr($description, 0, 199)) . '…' : $description;

}

// tools/list on the compact address for a caller whose tools are $routes.
function pg_mcp_compact_tools_list($routes) {

	$tools = array();

	if (isset($routes['guide_read'])) {

		$tools[] = pg_mcp_tool_from_route($routes['guide_read']);

	}

	$tools = array_merge($tools, pg_mcp_compact_meta_tools(pg_mcp_compact_areas($routes)));

	foreach ($routes as $route) {

		if (pg_mcp_route_moves_money($route)) {

			$tools[] = pg_mcp_tool_from_route($route);

		}

	}

	return $tools;

}

// The four tools that stand for the rest, with the caller's areas as the
// values tools_find's area takes.
function pg_mcp_compact_meta_tools($areas) {

	$limits = pg_mcp_compact_limits();

	$name_property = array('type' => 'string', 'description' => 'The tool\'s name, as tools_find answers it.');

	$arguments_property = array('type' => 'object', 'description' => 'The tool\'s own arguments, as tools_describe gives its input schema.');

	$read = array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false);

	$tools = array(
		array(
			'name'        => 'tools_find',
			'title'       => 'Find tools',
			'description' => 'Find the site\'s tools by words, an area or both: answers at most ' . $limits['find'] . ' tool names, best match first, with the first sentence of each, total for how many match, and more true with next_cursor when there are others: call again with the same words and area and that cursor; missing names tools this connection has no permission for, and where the person ticks it. Then read the ones you need with tools_describe.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'words' => array('type' => 'string', 'maxLength' => 200, 'description' => 'Words looked for in a tool\'s name and description, such as "product price" or "page content".'),
					'area'  => array('type' => 'string', 'enum' => array_values($areas), 'description' => 'Only the tools of this area.'),
					'cursor' => array('type' => 'string', 'maxLength' => 200, 'description' => 'next_cursor of the previous answer, for the tools after it.')
				)
			),
			'annotations' => array('title' => 'Find tools') + $read
		),
		array(
			'name'        => 'tools_describe',
			'title'       => 'Describe tools',
			'description' => 'Answers the description and input schema of at most ' . $limits['describe'] . ' tools, and run_with: tools_read for a tool that only reads, tools_write for one that writes, or own_name for one that moves money and is called by its own name.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'names' => array('type' => 'array', 'items' => array('type' => 'string'), 'minItems' => 1, 'maxItems' => $limits['describe'], 'description' => 'Tool names, as tools_find answers them.')
				),
				'required'   => array('names')
			),
			'annotations' => array('title' => 'Describe tools') + $read
		),
		array(
			'name'        => 'tools_read',
			'title'       => 'Run a reading tool',
			'description' => 'Runs a tool that only reads, with its arguments, under that tool\'s own permission and checks; the answer is the tool\'s. A tool that writes is refused here: run it with tools_write.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array('name' => $name_property, 'arguments' => $arguments_property),
				'required'   => array('name')
			),
			'annotations' => array('title' => 'Run a reading tool') + $read
		),
		array(
			'name'        => 'tools_write',
			'title'       => 'Run a writing tool',
			'description' => 'Runs a tool that creates, changes, sends or deletes something, with its arguments, under that tool\'s own permission and checks. Tell the person what it will do and wait for their yes first. A tool that only reads is refused here (use tools_read), and so is one that moves money: call that one by its own name.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'name'      => $name_property,
					'arguments' => $arguments_property,
					'dry_run'   => array('type' => 'boolean', 'description' => 'Check the call without writing anything, where the tool accepts dry_run: the answer says what would have been done.')
				),
				'required'   => array('name')
			),
			'annotations' => array(
				'title'           => 'Run a writing tool',
				'readOnlyHint'    => false,
				'destructiveHint' => true,
				'idempotentHint'  => false,
				'openWorldHint'   => false
			)
		)
	);

	return $tools;

}

// The words of a tools_find query, lowercased, each at least two characters;
// a plural's s is dropped so that "products" finds "product".
function pg_mcp_find_words($words) {

	$found = array();

	foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$words), -1, PREG_SPLIT_NO_EMPTY) as $word) {

		if (mb_strlen($word) > 3 && substr($word, -1) === 's' && substr($word, -2) !== 'ss') {

			$word = substr($word, 0, -1);

		}

		if (mb_strlen($word) >= 2) {

			$found[$word] = true;

		}

	}

	return array_keys($found);

}

// tools_find for a caller whose tools are $routes: the tools of $area (all
// areas when it is ''), ranked by how many of the words their name, summary
// or description holds (the name counting most), then by name. With no words
// every tool of the area is a match, by name. Answers array('tools' =>
// list of name and description, 'total' => how many match, 'more' => bool,
// 'next_cursor' => the cursor of the tools after these, null on the last
// page), from the $offset-th match on, and on the first page 'missing' when a tool of
// $missing, one the caller lacks a permission for, matches at least as many of
// the words as the best tool it holds.
function pg_mcp_compact_find($routes, $words, $area, $missing = array(), $offset = 0) {

	$search = pg_mcp_find_mark($words, $area);

	$words = pg_mcp_find_words($words);

	$ranked = pg_mcp_compact_rank($routes, $words, $area);

	$limits = pg_mcp_compact_limits();

	$tools = array();

	foreach (array_slice($ranked, $offset, $limits['find']) as $row) {

		$tool = pg_mcp_tool_from_route($row[3]);

		$tools[] = array('name' => $tool['name'], 'description' => pg_mcp_tool_first_sentence($tool['description']));

	}

	$end = $offset + $limits['find'];

	$more = (count($ranked) > $end);

	$answer = array(
		'tools'       => $tools,
		'total'       => count($ranked),
		'more'        => $more,
		'next_cursor' => $more ? api_cursor_encode($end, $search) : null
	);

	if ($offset > 0) {

		return $answer;

	}

	$best = empty($ranked) ? 0 : $ranked[0][0];

	$lacking = array();

	foreach (pg_mcp_compact_rank($missing, $words, $area) as $row) {

		if (($row[0] >= $best) && (count($lacking) < $limits['missing'])) {

			$lacking[$row[2]] = $row[3];

		}

	}

	if (!empty($lacking)) {

		$answer['missing'] = pg_mcp_missing_rows($lacking);

	}

	return $answer;

}

// What a tools_find cursor belongs to: a number made of the words looked for
// and the area.
function pg_mcp_find_mark($words, $area) {

	return crc32(implode(' ', pg_mcp_find_words($words)) . '|' . $area) & 0x7fffffff;

}

// The routes of $routes that match, best first: a list of array(words
// matched, score, tool name, route).
function pg_mcp_compact_rank($routes, $words, $area) {

	$ranked = array();

	foreach ($routes as $name => $route) {

		if (($area !== '') && (pg_mcp_tool_area($route['id']) !== $area)) {

			continue;

		}

		$tool_name = mb_strtolower(str_replace('_', ' ', (string)$name));

		$summary = mb_strtolower(isset($route['summary']) ? (string)$route['summary'] : '');

		$description = mb_strtolower(isset($route['description']) ? (string)$route['description'] : '');

		$matched = 0;

		$score = 0;

		foreach ($words as $word) {

			$weight = (strpos($tool_name, $word) !== false) ? 3 : ((strpos($summary, $word) !== false) ? 2 : ((strpos($description, $word) !== false) ? 1 : 0));

			if ($weight > 0) {

				$matched++;

				$score += $weight;

			}

		}

		if (!empty($words) && ($matched === 0)) {

			continue;

		}

		$ranked[] = array($matched, $score, (string)$name, $route);

	}

	usort($ranked, function ($a, $b) {

		if ($a[0] !== $b[0]) {

			return $b[0] - $a[0];

		}

		if ($a[1] !== $b[1]) {

			return $b[1] - $a[1];

		}

		return strcmp($a[2], $b[2]);

	});

	return $ranked;

}

// How a tool is run on the compact address: tools_read, tools_write or by its
// own name.
function pg_mcp_compact_run_with($route) {

	if (pg_mcp_route_moves_money($route)) {

		return 'own_name';

	}

	return ($route['method'] === 'GET') ? 'tools_read' : 'tools_write';

}

// tools_describe: each named tool's description and input schema, and the
// names that are none of the caller's tools: missing for those behind a
// permission the caller lacks, unknown for the rest.
function pg_mcp_compact_describe($routes, $names, $missing = array()) {

	$tools = array();

	$unknown = array();

	$lacking = array();

	foreach ($names as $name) {

		if (!isset($routes[$name]) && isset($missing[$name])) {

			$lacking[$name] = $missing[$name];

			continue;

		}

		if (!isset($routes[$name])) {

			$unknown[] = $name;

			continue;

		}

		$tool = pg_mcp_tool_from_route($routes[$name]);

		$tools[] = array(
			'name'        => $tool['name'],
			'description' => $tool['description'],
			'inputSchema' => $tool['inputSchema'],
			'run_with'    => pg_mcp_compact_run_with($routes[$name])
		);

	}

	$answer = array('tools' => $tools, 'unknown' => $unknown);

	if (!empty($lacking)) {

		$answer['missing'] = pg_mcp_missing_rows($lacking);

	}

	return $answer;

}

// What a call of one of the four tools comes to, without running anything:
// array('answer' => body) for tools_find and tools_describe, array('route' =>
// route, 'arguments' => arguments) for tools_read and tools_write - the route
// then runs through pg_mcp_route_run() with its own scope, validation, rate
// limit and log - or array('refuse' => array(status, code, message, field)).
// $closed, when given, is a callable answering, for a name the caller is
// refused as a tool closed to it, that refusal as array(status, code,
// message, field) (pg_mcp_caller_tool_refusal()) or true for the money
// refusal; null or false for any other name. $missing is the tools the caller
// lacks a permission for (pg_mcp_missing_tools()), which tools_find and
// tools_describe name with that permission.
function pg_mcp_compact_target($routes, $tool, $arguments, $closed = null, $missing = array()) {

	$refuse = function ($status, $code, $message, $field = null) {

		return array('refuse' => array($status, $code, $message, $field));

	};

	$limits = pg_mcp_compact_limits();

	if ($tool === 'tools_find') {

		$words = isset($arguments['words']) ? $arguments['words'] : '';

		$area = isset($arguments['area']) ? $arguments['area'] : '';

		if (!is_string($words) || (mb_strlen($words) > 200)) {

			return $refuse(422, 'validation_failed', 'words must be text of at most 200 characters.', 'words');

		}

		if (!is_string($area) || (($area !== '') && !in_array($area, pg_mcp_compact_areas($routes + $missing), true))) {

			return $refuse(422, 'validation_failed', 'area must be one of the areas tools_find lists.', 'area');

		}

		if ((trim($words) === '') && ($area === '')) {

			return $refuse(422, 'validation_failed', 'Give words, an area or both.', 'words');

		}

		$offset = 0;

		if (isset($arguments['cursor']) && ($arguments['cursor'] !== '')) {

			$cursor = is_string($arguments['cursor']) ? api_cursor_decode($arguments['cursor']) : null;

			if (($cursor === null) || ($cursor['v'] < 0) || ($cursor['i'] !== pg_mcp_find_mark($words, $area))) {

				return $refuse(400, 'invalid_cursor', 'The cursor is not one of this search. Send the same words and area, or start again without it.', 'cursor');

			}

			$offset = $cursor['v'];

		}

		return array('answer' => pg_mcp_compact_find($routes, $words, $area, $missing, $offset));

	}

	if ($tool === 'tools_describe') {

		$names = isset($arguments['names']) ? $arguments['names'] : null;

		if (is_string($names)) {

			$names = array($names);

		}

		$valid = is_array($names) && !empty($names) && (count($names) <= $limits['describe']);

		foreach ((is_array($names) ? $names : array()) as $name) {

			$valid = $valid && is_string($name);

		}

		if (!$valid) {

			return $refuse(422, 'validation_failed', sprintf('names must list one to %d tool names.', $limits['describe']), 'names');

		}

		return array('answer' => pg_mcp_compact_describe($routes, array_values(array_unique($names)), $missing));

	}

	$name = (isset($arguments['name']) && is_string($arguments['name'])) ? $arguments['name'] : '';

	if ($name === '') {

		return $refuse(422, 'validation_failed', 'name is required: the tool\'s name, as tools_find answers it.', 'name');

	}

	$refusal = (!isset($routes[$name]) && is_callable($closed)) ? $closed($name) : null;

	if (is_array($refusal)) {

		return array('refuse' => $refusal);

	}

	if ($refusal === true) {

		return array('refuse' => pg_mcp_money_closed_refusal('name'));

	}

	if (!isset($routes[$name])) {

		return $refuse(404, 'not_found', 'There is no tool of that name. Find one with tools_find.', 'name');

	}

	$route = $routes[$name];

	$call = isset($arguments['arguments']) ? $arguments['arguments'] : array();

	if (!is_array($call)) {

		return $refuse(422, 'validation_failed', 'arguments must be an object of the tool\'s own arguments.', 'arguments');

	}

	// An assistant job's token (the argument job, pg_mcp_arguments()) sent
	// beside name and arguments is the run tool's: dropped here, the call
	// would run as the application's own, past the job's gate, and the
	// job's change route would refuse it for want of its token.
	if (isset($arguments['job']) && is_string($arguments['job']) && !array_key_exists('job', $call) && !in_array('job', array_column(isset($route['params']) ? (array)$route['params'] : array(), 'name'), true)) {

		$call['job'] = $arguments['job'];

	}

	if ($tool === 'tools_read') {

		if ($route['method'] !== 'GET') {

			return $refuse(400, 'tool_writes', 'This tool writes: run it with tools_write.', 'name');

		}

		return array('route' => $route, 'arguments' => $call);

	}

	if ($route['method'] === 'GET') {

		return $refuse(400, 'tool_reads', 'This tool only reads: run it with tools_read.', 'name');

	}

	if (pg_mcp_route_moves_money($route)) {

		return $refuse(400, 'tool_moves_money', 'This tool moves money: call it by its own name, after the person\'s yes.', 'name');

	}

	// tools_write's own dry_run goes into the tool's arguments, but never
	// cancels a rehearsal they ask for: a client that fills the optional field
	// with null or false beside the model's dry_run true inside arguments
	// would otherwise turn the rehearsal into the write. A rehearsal, or a
	// value that is neither, from either place wins.
	if (array_key_exists('dry_run', $arguments) && ($arguments['dry_run'] !== null)) {

		$top = is_scalar($arguments['dry_run']) ? api_dry_run_value($arguments['dry_run']) : null;

		if (($top !== false) || !array_key_exists('dry_run', $call)) {

			$call['dry_run'] = $arguments['dry_run'];

		}

	}

	return array('route' => $route, 'arguments' => $call);

}

// tools/call of one of the four tools on the compact address. A refusal is
// the API's error object in a result with isError, written as api_fail()
// writes any refusal of a route, and logged as one.
function pg_mcp_compact_call($id, $tool, $arguments, $modern) {

	$writer = function ($status_code, $body, $picture = null) use ($id, $modern) {

		pg_mcp_tool_result($id, $status_code, $body, $modern, $picture);

	};

	$target = pg_mcp_compact_target(pg_mcp_routes(), $tool, $arguments, function ($name) {

		return pg_mcp_caller_tool_refusal($name, 'name');

	}, in_array($tool, array('tools_find', 'tools_describe'), true) ? pg_mcp_caller_missing_tools() : array());

	if (isset($target['refuse'])) {

		api_send_hook($writer);

		list($status, $code, $message, $field) = $target['refuse'];

		api_fail($status, $code, $message, $field);

	}

	if (isset($target['answer'])) {

		call_user_func($writer, 200, $target['answer']);

	}

	pg_mcp_route_run($target['route'], $target['arguments'], $writer);

}
