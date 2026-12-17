<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Data table's site access in the external API and MCP: the
 * levels by name, the object GET /workspace/tables/{id}/site-access answers,
 * the body POST takes read into what the Site access tab's save stores, and
 * the two route rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/modules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_data_alone.php');

// Each stored level has one name, and only those names read back.
function test_data_site_api_level_names()
{
	pg_assert_same(array(0 => 'nobody', 1 => 'named', 2 => 'members', 3 => 'everyone'), pg_data_site_level_keys(), 'the four names');
	pg_assert_same(PG_DATA_SITE_EVERYONE, pg_data_site_level_of_key('everyone'), 'everyone');
	pg_assert_same(PG_DATA_SITE_NOBODY, pg_data_site_level_of_key('nobody'), 'nobody');
	pg_assert_same(-1, pg_data_site_level_of_key('Everyone'), 'a name differently written is none');
	pg_assert_same(-1, pg_data_site_level_of_key(3), 'a number is no name');
	pg_assert_same(-1, pg_data_site_level_of_key(null), 'nothing');
}

// The object: the levels as applied, the named people of a named action
// only, the rules as stored, and empty maps as objects.
function test_data_site_api_present()
{
	$table = array(
		'id' => '4', 'revision' => '12',
		'site_view' => '3', 'site_add' => '1', 'site_update' => '2', 'site_delete' => '3',
		'site_rules' => '{"columns":[1,2],"write":[1],"fixed":{"4":"now"},"checks":{"1":{"max_length":40}},"limits":{"rows":100},"captcha":true,"events":["flows"]}',
	);
	$people = array('view' => array(7 => 'ann'), 'add' => array(9 => 'bo', 8 => 'cy'), 'update' => array(), 'delete' => array());
	$out = pg_data_site_api_present($table, $people);

	pg_assert_same(4, $out['table_id'], 'table id');
	pg_assert_same(12, $out['revision'], 'revision');
	pg_assert_same('everyone', $out['view'], 'view');
	pg_assert_same('named', $out['add'], 'add');
	pg_assert_same('members', $out['update'], 'update');
	pg_assert_same('nobody', $out['delete'], 'everyone on delete applies as nobody');
	pg_assert_same(array(), $out['people']['view'], 'people of an action not at named are not given');
	pg_assert_same(array(8, 9), $out['people']['add'], 'the named ids, in order');
	pg_assert_same(array(1, 2), $out['columns'], 'columns');
	pg_assert_same(array(1), $out['write'], 'write');
	pg_assert_same('{"4":"now"}', json_encode($out['fixed']), 'fixed by column id');
	pg_assert_same('{"1":{"max_length":40}}', json_encode($out['checks']), 'checks by column id');
	pg_assert_same('{"rows":100}', json_encode($out['limits']), 'limits');
	pg_assert_true($out['captcha'], 'captcha');
	pg_assert_same(array('flows'), $out['events'], 'events');

	$closed = pg_data_site_api_present(array('id' => 5, 'revision' => 0), array());

	pg_assert_same('nobody', $closed['view'], 'a closed table');
	pg_assert_same('{}', json_encode($closed['fixed']), 'an empty map is an object');
	pg_assert_same('{}', json_encode($closed['limits']), 'no limits');
	pg_assert_same('{"view":[],"add":[],"update":[],"delete":[]}', json_encode($closed['people']), 'every action named');
	pg_assert_same(array_keys(ws_api_wtable_site_access_schema()), array_keys($out), 'the declared fields');
}

// The body read as the tab's save takes it: the same shape, a wrong value
// passed on for the same checks to refuse.
function test_data_site_api_input()
{
	$stored = pg_data_site_rules_read('{"captcha":true,"events":["webhooks"],"columns":[9]}');
	$input = pg_data_site_api_input(array(
		'view' => 'everyone', 'add' => 'named', 'update' => 'members', 'delete' => 'nobody',
		'people' => array('add' => array(3, '4', 3), 'update' => array(5)),
		'columns' => array(1, '2'),
		'write' => array(1),
		'fixed' => array('4' => 'now'),
		'checks' => array('1' => array('max_length' => 40)),
		'limits' => array('rows' => 100),
	), $stored);

	pg_assert_same(array('view' => 3, 'add' => 1, 'update' => 2, 'delete' => 0), $input['levels'], 'levels');
	pg_assert_same(array('add' => array(3, 4)), $input['people'], 'only a named action keeps people, each once');
	pg_assert_same(array(1, 2), $input['rules']['columns'], 'columns as ids');
	pg_assert_same(array(4 => 'now'), $input['rules']['fixed'], 'fixed');
	pg_assert_same(array(1 => array('max_length' => 40)), $input['rules']['checks'], 'checks');
	pg_assert_same(array('rows' => 100), $input['rules']['limits'], 'limits');
	pg_assert_same(false, $input['rules']['captcha'], 'captcha left out: off');
	pg_assert_same(array('webhooks'), $input['rules']['events'], 'events kept as stored');
	pg_assert_same(array(), pg_data_site_rules_check($input['rules'], data_site_api_test_columns()), 'the rules pass the save\'s check');

	$on = pg_data_site_api_input(array('view' => 'nobody', 'add' => 'everyone', 'update' => 'nobody', 'delete' => 'nobody', 'captcha' => true), $stored);
	pg_assert_same(true, $on['rules']['captcha'], 'captcha taken');
	pg_assert_same(array(), pg_data_site_captcha_check($on['rules']['captcha'], $on['levels'], 'turnstile'), 'stored with a provider');
	pg_assert_same(array('captcha:provider'), pg_data_site_captcha_check($on['rules']['captcha'], $on['levels'], ''), 'refused with none');

	$members = pg_data_site_api_input(array('view' => 'nobody', 'add' => 'members', 'update' => 'nobody', 'delete' => 'nobody', 'captcha' => true), $stored);
	pg_assert_same(array('captcha:add'), pg_data_site_captcha_check($members['rules']['captcha'], $members['levels'], 'turnstile'), 'refused while add is not everyone');

	$wrong = pg_data_site_api_input(array(
		'view' => 'all', 'add' => 'nobody', 'update' => 'everyone', 'delete' => 'nobody',
		'people' => array('view' => array(1)),
		'columns' => array('x'),
		'limits' => array('rows' => 999999),
	), pg_data_site_rules_read(null));

	pg_assert_same(array('view', 'update'), pg_data_site_levels_check($wrong['levels']), 'an unknown name and everyone on update are refused');
	pg_assert_same(array('columns:x', 'limits'), pg_data_site_rules_check($wrong['rules'], data_site_api_test_columns()), 'a wrong column and limit reach the check');

	$many = pg_data_site_api_input(array('view' => 'named', 'add' => 'nobody', 'update' => 'nobody', 'delete' => 'nobody',
		'people' => array('view' => range(1, PG_DATA_SITE_PEOPLE_MAX + 1))), pg_data_site_rules_read(null));

	pg_assert_same(array('view'), pg_data_site_people_check($many['people']), 'too many people are refused');

	$bad = pg_data_site_api_input(array('view' => 'named', 'add' => 'nobody', 'update' => 'nobody', 'delete' => 'nobody',
		'people' => array('view' => array('a', 0))), pg_data_site_rules_read(null));

	pg_assert_same(array('view'), pg_data_site_people_check($bad['people']), 'an id that is no account number is refused');

	$closed = pg_data_site_api_input(array('view' => 'nobody', 'add' => 'nobody', 'update' => 'nobody', 'delete' => 'nobody'), pg_data_site_rules_read(null));

	pg_assert_same(null, pg_data_site_rules_text($closed['rules']), 'nothing open stores no rules');
}

// People that are no list are refused with their own sentence, not the
// one of too many people.
function test_data_site_api_people_not_a_list()
{
	$too_many = lang(array('string' => 'Name at most {var:1} people for each action.', 'vars' => PG_DATA_SITE_PEOPLE_MAX));
	$not_list = lang('The people of this action are not a list of accounts.');

	foreach (array('7', 7, array('id' => array(7)), true) as $given) {
		$input = pg_data_site_api_input(array('view' => 'named', 'add' => 'nobody', 'update' => 'nobody', 'delete' => 'nobody',
			'people' => array('view' => $given)), pg_data_site_rules_read(null));
		$problems = array_map(function ($action) {
			return 'people:' . $action;
		}, pg_data_site_people_check($input['people']));

		pg_assert_same(array('people:view'), $problems, 'refused: ' . json_encode($given));
		pg_assert_same($not_list, pg_data_site_problem_text($problems, $input['people']), 'the sentence names a list: ' . json_encode($given));
	}

	$many = array('view' => range(1, PG_DATA_SITE_PEOPLE_MAX + 1));
	pg_assert_same($too_many, pg_data_site_problem_text(array('people:view'), $many), 'too many people keep their sentence');
	pg_assert_same($not_list, pg_data_site_problem_text(array('people:view'), array('view' => array('a', 0))), 'ids that are no account');
	pg_assert_same($too_many, pg_data_site_problem_text(array('people:view')), 'without the people, the panel\'s sentence');
	pg_assert_contains('pg_data_site_problem_text($problems, $input[\'people\']', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/data_site.php'), 'the save\'s check passes the people');
}

// People given for an action at nobody, members or everyone are dropped,
// whatever their shape: the action is neither refused nor stored.
function test_data_site_api_people_of_an_action_not_named()
{
	foreach (array('nobody', 'members') as $level) {
		$input = pg_data_site_api_input(array('view' => $level, 'add' => 'nobody', 'update' => 'nobody', 'delete' => 'nobody',
			'people' => array('view' => array(7), 'add' => 'x')), pg_data_site_rules_read(null));

		pg_assert_same(array(), $input['people'], 'no people at ' . $level);
		pg_assert_same(array(), pg_data_site_people_check($input['people']), 'nothing refused at ' . $level);
	}

	$read = pg_data_site_form_read(array('site_level' => array('view' => '0', 'add' => '0', 'update' => '0', 'delete' => '0'),
		'site_people' => array('view' => array('7'))), pg_data_site_rules_read(null));
	pg_assert_same(array(), $read['people'], 'the tab drops them too');
}

// A problem of the check, as the field a refusal names.
function test_data_site_api_problem_field()
{
	pg_assert_same('view', pg_data_site_api_problem_field('view'), 'a level');
	pg_assert_same('people.add', pg_data_site_api_problem_field('people:add'), 'people');
	pg_assert_same('fixed.4', pg_data_site_api_problem_field('fixed:4'), 'a column');
	pg_assert_same('limits', pg_data_site_api_problem_field('limits'), 'limits');
}

// The two routes: read for whoever manages the table (an MCP tool), the
// save the person's own (no tool), both in the Data module alone.
function test_data_site_api_routes()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_true(isset($routes['workspace.tables.site_access']), 'the read route');
	pg_assert_true(isset($routes['workspace.tables.site_access_set']), 'the save route');

	$get = $routes['workspace.tables.site_access'];
	$set = $routes['workspace.tables.site_access_set'];

	pg_assert_same(array('GET', '/workspace/tables/{id}/site-access', 'workspace:read', 'WorkspaceTableSiteAccess'), array($get['method'], $get['path'], $get['scope'], $get['returns']), 'the read');
	pg_assert_false(isset($get['mcp']), 'the read is a tool');
	pg_assert_same(array('POST', '/workspace/tables/{id}/site-access', 'workspace:write', 'WorkspaceTableSiteAccess'), array($set['method'], $set['path'], $set['scope'], $set['returns']), 'the save');
	pg_assert_true($set['dry_run'], 'a dry run');
	pg_assert_false($set['mcp'], 'the save is no tool');
	pg_assert_true(function_exists($get['handler']) && function_exists($set['handler']), 'handlers');

	$body = array();

	foreach ($set['params'] as $param) {
		if ($param['in'] === 'body') {
			$body[$param['name']] = $param;
		}
	}

	pg_assert_same(array('revision', 'view', 'add', 'update', 'delete', 'people', 'columns', 'write', 'fixed', 'checks', 'limits', 'captcha'), array_keys($body), 'the body');

	foreach (array('revision', 'view', 'add', 'update', 'delete') as $name) {
		pg_assert_true(!empty($body[$name]['required']), $name . ' is required');
	}

	pg_assert_same(array_values(pg_data_site_level_keys()), $body['view']['values'], 'view takes every level');
	pg_assert_same(array('nobody', 'named', 'members'), $body['update']['values'], 'update not everyone');

	$alone = array_column(ws_data_alone_api_routes(), 'id');

	pg_assert_true(in_array('workspace.tables.site_access', $alone, true) && in_array('workspace.tables.site_access_set', $alone, true), 'in the Data module alone');
	pg_assert_true(isset(ws_data_alone_pick_objects(array('WorkspaceTableSiteAccess' => 'x'))['WorkspaceTableSiteAccess']), 'its object too');
	pg_assert_true(isset(ws_openapi_objects()['WorkspaceTableSiteAccess']), 'the object is registered');
}

function data_site_api_test_columns()
{
	return array(1 => 'text', 2 => 'number', 3 => 'money', 4 => 'date', 9 => 'text');
}
