<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 3D drawings over the API (includes/api/resources/
 * file_drawings_3d.php) and for a draft laid under the words of a picture
 * made for Files (includes/fn/picture_drawing_3d.php): the routes, a draft's
 * id that is one application's alone, a draft ordered, changed, asked for
 * again and refused, what a rehearsal leaves alone, the ground of a picture
 * and its full size, the Studio's two tools, the guide's topic. The address
 * is the stand-in for sandboxes; the requests were made on a sandbox.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/canvas_ai_drawing3d_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/file_drawings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/file_drawings_3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing_3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_drawing3d.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_drawing3d_answers.php');

const API_DRAWING_3D_SCENE = '{"size":[1600,900],"stage":"#e6dcff","items":[{"id":"cup","object":"sneaker","at":[0.7,0],"colors":{}}]}';

function api_drawing_3d_test_app($id = 4, $owner = 1)
{
	return array('id' => $id, 'name' => 'Shop robot ' . $id, 'api_key' => 'key' . $id, 'owner' => array('id' => $owner, 'username' => 'ayse'));
}

// A context that counts what is asked of the address and keeps the lines of
// the Site Log.
function api_drawing_3d_test_context(&$asked, array $options = array(), array $more = array(), &$lines = array())
{
	$context = canvas_ai_drawing3d_test_context($options);
	$asked = 0;
	$lines = array();
	$context['site_log'] = function ($line, $user) use (&$lines) {
		$lines[] = array($line, $user);
	};
	$transport = $context['transport'];
	$context['transport'] = function ($method, $url, $call) use ($transport, &$asked) {
		$asked++;

		return $transport($method, $url, $call);
	};

	return $more + array('secret' => 'k') + $context;
}

// A draft drawn for $app: api_file_drawing_3d_draw()'s answer.
function api_drawing_3d_test_draw(array $params, $app, array $context)
{
	$order = api_file_drawing_3d_order_of($params, $app, $context);

	return isset($order['error']) ? $order : api_file_drawing_3d_draw($order, $app, $context);
}

// ── The routes ───────────────────────────────────────────────────────────────

function test_api_drawing_3d_routes()
{
	$routes = array_column(api_schema(), null, 'id');

	foreach (array(
		'files.drawings.3d_guide'          => array('GET', '/files/drawings/3d-guide', 'files:read'),
		'files.drawings.3d_drafts.create'  => array('POST', '/files/drawings/3d-drafts', 'files:write'),
		'files.drawings.3d_drafts.get'     => array('GET', '/files/drawings/3d-drafts/{id}', 'files:read'),
		'files.drawings.3d_drafts.picture' => array('GET', '/files/drawings/3d-drafts/{id}/picture', 'files:read'),
	) as $id => $is) {
		$route = $routes[$id] ?? array();
		pg_assert_same($is, array($route['method'] ?? '', $route['path'] ?? '', $route['scope'] ?? ''), $id);
		pg_assert_contains('drawing_off', $route['description'] . ($route['details'] ?? ''), $id . ' says what a site without 3D answers');
		pg_assert_contains('api_file_drawing_3d_open(', pg_test_function_source($route['handler']), $id . ' is closed while 3D is not offered');
		pg_assert_true(pg_mcp_route_is_offered($route) && ($route['needs'] === 'drawing_3d'), $id . ' is a tool where 3D is offered');
	}

	foreach (array('create', 'get') as $name) {
		pg_assert_same('integer?', $routes['files.drawings.3d_drafts.' . $name]['returns']['left_today'] ?? '', $name);
	}

	pg_assert_contains('resets_at', $routes['files.drawings.3d_drafts.create']['details']);
	pg_assert_true(!empty($routes['files.drawings.3d_drafts.create']['dry_run']));
	pg_assert_true(!empty($routes['files.drawings.3d_drafts.picture']['binary']));

	pg_assert_same('drawing_3d', array_column($routes['files.drawings.create']['params'], null, 'name')['drawing']['needs']);
}

// ── A draft and whose it is ──────────────────────────────────────────────────

function test_api_drawing_3d_id_is_one_applications()
{
	$drawing = str_repeat('ab', 16);
	$app = api_drawing_3d_test_app();
	$id = api_file_drawing_3d_id($drawing, $app, 'k');

	pg_assert_same(1, preg_match('/\A[0-9a-f]{64}\z/', $id));
	pg_assert_same($drawing, api_file_drawing_3d_named($id, $app, 'k'));

	foreach (array('another application' => api_drawing_3d_test_app(5), 'another owner' => api_drawing_3d_test_app(4, 2), 'both numbers moved' => api_drawing_3d_test_app(41, '')) as $who => $other) {
		pg_assert_same('', api_file_drawing_3d_named($id, $other, 'k'), $who);
		pg_assert_true($id !== api_file_drawing_3d_id($drawing, $other, 'k'), $who . ' is given another id for the same drawing');
	}

	pg_assert_same('', api_file_drawing_3d_named($id, $app, 'other'), 'another site');

	foreach (array('', $drawing, $id . "\n", strtoupper($id), $drawing . str_repeat('0', 32), array($id), null) as $bad) {
		pg_assert_same('', api_file_drawing_3d_named($bad, $app, 'k'), json_encode($bad));
	}

	// A site without a secret names none: its ids could be made by anybody.
	pg_assert_same('', api_file_drawing_3d_named(api_file_drawing_3d_id($drawing, $app, ''), $app, ''));
}

function test_api_drawing_3d_draft()
{
	$context = api_drawing_3d_test_context($asked);
	$app = api_drawing_3d_test_app();
	$told = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), $app, $context);

	pg_assert_same(array('done', array(1600, 900)), array($told['state'], $told['board']));
	pg_assert_true(isset($told['items']->cup), 'the places of its things');
	pg_assert_same('/files/drawings/3d-drafts/' . $told['id'] . '/picture', $told['picture']);
	pg_assert_true(is_file(ws_canvas_ai_drawing_look_kept(api_file_drawing_3d_named($told['id'], $app, 'k'), $context)));

	// The same recipe is the same drawing; asked once more, nobody is asked.
	pg_assert_same($told['id'], api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), $app, $context)['id']);
	$before = $asked;
	$read = api_file_drawing_3d_state($told['id'], $app, $context);
	pg_assert_same($before, $asked, 'a finished draft is read from what the site keeps');
	pg_assert_contains('"colors":{}', $read['scene'], 'its recipe, {} still {}');
	pg_assert_same(array('done', $told['id'], ''), array($read['state'], $read['id'], $read['reason']));

	// Another application's draft and an unknown one read alike.
	foreach (array(api_file_drawing_3d_state($told['id'], api_drawing_3d_test_app(5), $context), api_file_drawing_3d_state(str_repeat('0', 64), $app, $context)) as $none) {
		pg_assert_same(null, $none);
	}

	// Changed: the picture is another one, the recipe goes on from the first.
	$green = api_drawing_3d_test_draw(array('from' => $told['id'], 'change' => '{"items":{"cup":{"colors":{"body":"#00aa00"}}}}'), $app, $context);
	pg_assert_same('done', $green['state']);
	pg_assert_true($green['id'] !== $told['id']);
	pg_assert_contains('#00aa00', api_file_drawing_3d_state($green['id'], $app, $context)['scene']);

	$other = api_drawing_3d_test_draw(array('from' => $told['id'], 'change' => '{}'), api_drawing_3d_test_app(5), $context);
	pg_assert_same(array('missing', 'from'), array($other['code'], $other['field']), 'another application\'s draft is no beginning');
}

function test_api_drawing_3d_refusals()
{
	$context = api_drawing_3d_test_context($asked);
	$app = api_drawing_3d_test_app();
	$scene = array('scene' => API_DRAWING_3D_SCENE);

	foreach (array(
		'neither'      => array(array(), 'invalid', 'scene'),
		'both'         => array($scene + array('from' => str_repeat('0', 64)), 'invalid', 'from'),
		'change alone' => array($scene + array('change' => '{}'), 'invalid', 'change'),
		'no object'    => array(array('scene' => '[1]'), 'invalid', 'scene'),
		'no JSON'      => array(array('scene' => '{'), 'invalid', 'scene'),
		'unknown'      => array(array('from' => str_repeat('0', 64)), 'missing', 'from'),
	) as $what => $is) {
		$told = api_drawing_3d_test_draw($is[0], $app, $context);
		pg_assert_same(array($is[1], $is[2]), array($told['code'], $told['field'] ?? null), $what);
	}

	pg_assert_same(0, $asked, 'none of them asks the address');

	$refused = api_drawing_3d_test_draw($scene, $app, api_drawing_3d_test_context($asked, array('refuse' => true)));
	pg_assert_same(array('refused', 'scene', 422), array($refused['code'], $refused['field'], ws_api_claude_drawing_refusal($refused)['status']));

	$who = array();
	$busy = api_drawing_3d_test_draw($scene, $app, api_drawing_3d_test_context($asked, array(), array('rate' => function ($key) use (&$who) {
		$who[] = $key;

		return true;
	})));
	pg_assert_same(array('busy', 429, 60, 0), array($busy['code'], ws_api_claude_drawing_refusal($busy)['status'], $busy['wait'], $asked));
	pg_assert_same(array('drawing_3d|app4-1'), $who, 'an application\'s orders are its own number, never a person\'s');

	$used = api_drawing_3d_test_draw($scene, $app, api_drawing_3d_test_context($asked, array('used' => true)));
	$told = ws_api_claude_drawing_refusal($used);
	pg_assert_same(array(429, 'quota_exceeded'), array($told['status'], $told['code']));
	pg_assert_true($told['wait'] > 0, 'when they start again');

	$away = api_drawing_3d_test_draw($scene, $app, api_drawing_3d_test_context($asked, array('away' => true)));
	pg_assert_same(503, ws_api_claude_drawing_refusal($away)['status']);

	// Nothing told to an application speaks of tools or of a person beside it.
	foreach (array($refused, $busy, $used, $away) as $one) {
		pg_assert_same(0, preg_match('/draw_3d|change_canvas|tell the person/i', $one['error']), $one['error']);
	}
}

// ── The day's number ─────────────────────────────────────────────────────────

function test_api_drawing_3d_left_today()
{
	$context = api_drawing_3d_test_context($asked, array(), array('share' => 100));
	$tell = function (array $draft, $resets = DRAWING_3D_TEST_NOW + 3600) use ($context) {
		pg_assert_true(pg_drawing_3d_state_set(array('daily' => array('draft' => $draft), 'resets_at' => $resets, 'asked' => DRAWING_3D_TEST_NOW), $context));
	};

	pg_drawing_3d_state_set(array('daily' => array()), $context);
	pg_assert_same(null, api_file_drawing_3d_left($context), 'the service never told a number');

	foreach (array(
		'the licence\'s alone'     => array(array('used' => 12, 'most' => 100), 88),
		'the site\'s rest smaller' => array(array('used' => 12, 'most' => 100, 'site_used' => 8, 'site_most' => 50), 42),
		'the licence\'s smaller'   => array(array('used' => 97, 'most' => 100, 'site_used' => 8, 'site_most' => 50), 3),
		'past the number'          => array(array('used' => 101, 'most' => 100), 0),
		'nothing that ends'        => array(array('used' => 0, 'most' => 0), null),
	) as $what => $is) {
		$tell($is[0]);
		pg_assert_same($is[1], api_file_drawing_3d_left($context), $what);
	}

	foreach (array(DRAWING_3D_TEST_NOW, 0) as $ended) {
		$tell(array('used' => 12, 'most' => 100), $ended);
		pg_assert_same(null, api_file_drawing_3d_left($context), 'the numbers of a day that ended tell nothing of today');
	}

	$tell(array('used' => 12, 'most' => 100));
	pg_drawing_3d_state_set(array('used_until' => array('draft' => DRAWING_3D_TEST_NOW + 60)), $context);
	pg_assert_same(0, api_file_drawing_3d_left($context), 'the service refused one since');
}

// The number moves with the drafts drawn since the service told it.
function test_api_drawing_3d_left_after_drafts()
{
	// The kept files carry the time they were written: any is later than 1000.
	$context = api_drawing_3d_test_context($asked, array(), array('share' => 100));
	$app = api_drawing_3d_test_app();
	pg_drawing_3d_state_set(array('daily' => array('draft' => array('used' => 12, 'most' => 100)), 'resets_at' => DRAWING_3D_TEST_NOW + 3600, 'asked' => 1000), $context);

	$told = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), $app, $context);
	pg_assert_same(87, $told['left_today']);
	$before = $asked;
	pg_assert_same(87, api_file_drawing_3d_state($told['id'], $app, $context)['left_today']);
	pg_assert_same($before, $asked, 'nobody is asked for it');

	pg_assert_same(87, api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), $app, $context)['left_today'], 'the same recipe counts once');
	pg_assert_same(86, api_drawing_3d_test_draw(array('from' => $told['id'], 'change' => '{"light":"warm"}'), $app, $context)['left_today']);

	// A full size and one refused are no drafts of the day; neither is one
	// from before the service told its number.
	$kept = function ($id, $kind, $answer, $time) use ($context) {
		pg_drawing_3d_keep($id . '.json', (string) json_encode(array('kind' => $kind, 'again' => false, 'sent' => '{}') + ($answer ? array('answer' => $answer) : array())), $context);
		touch(pg_drawing_3d_folder($context) . '/' . $id . '.json', $time);
	};
	$done = array('state' => 'done', 'result' => new stdClass());
	$kept(str_repeat('1', 32), 'final', $done, 1005);
	$kept(str_repeat('2', 32), 'draft', array('state' => 'refused'), 1005);
	$kept(str_repeat('3', 32), 'draft', $done, 995);
	$kept(str_repeat('4', 32), 'draft', array(), 1005);
	pg_assert_same(86, api_file_drawing_3d_left($context));
	$kept(str_repeat('5', 32), 'draft', $done, 1005);
	pg_assert_same(85, api_file_drawing_3d_left($context), 'an assistant\'s draft counts too');
}

function test_api_drawing_3d_limit_told()
{
	$context = api_drawing_3d_test_context($asked);
	$until = DRAWING_3D_TEST_NOW + 3600;
	pg_drawing_3d_state_set(array('daily' => array('draft' => array('used' => 100, 'most' => 100, 'site_used' => 8, 'site_most' => 50)), 'resets_at' => $until), $context);
	$zone = date_default_timezone_get();

	// The moment is the same wherever the site stands.
	foreach (array('UTC', 'Asia/Tokyo', 'America/Los_Angeles') as $place) {
		date_default_timezone_set($place);
		$told = api_file_drawing_3d_used_told(api_file_drawing_3d_shut(true, $context), $context);
		date_default_timezone_set($zone);
		$at = gmdate('Y-m-d\TH:i:s\Z', $until);
		pg_assert_same(array('limit' => 100, 'resets_at' => $at), $told['more'], $place);
		pg_assert_same(pg_drawing_3d_used_text('licence', $at) . ' ' . lang(array('string' => 'The day\'s limit for drafts: {var:1}.', 'vars' => array(100))), $told['error']);
		pg_assert_same(array('used', 3600), array($told['code'], $told['wait']));
	}

	pg_drawing_3d_state_set(array('daily' => array('draft' => array('used' => 60, 'most' => 100, 'site_used' => 50, 'site_most' => 50))), $context);
	$told = api_file_drawing_3d_used_told(api_file_drawing_3d_shut(true, $context), $context);
	pg_assert_same(50, $told['more']['limit'], 'the site\'s share');
	pg_assert_contains(pg_drawing_3d_used_text('site'), $told['error']);

	// Refused by the service itself, which never told its numbers here.
	$context = api_drawing_3d_test_context($asked, array('used' => true));
	pg_drawing_3d_state_set(array('daily' => array(), 'resets_at' => 0), $context);
	$used = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), api_drawing_3d_test_app(), $context);
	$told = api_file_drawing_3d_used_told($used, $context);
	pg_assert_same(array('resets_at' => gmdate('Y-m-d\TH:i:s\Z', pg_drawing_3d_state($context)['used_until']['draft'])), $told['more'], 'no number is made up');

	$busy = array('error' => 'x', 'code' => 'busy', 'wait' => 60);
	pg_assert_same($busy, api_file_drawing_3d_used_told($busy, $context), 'another refusal stays as it is');

	pg_assert_contains('api_file_drawing_3d_used_told(', pg_test_function_source('api_file_drawing_3d_fail'));
	pg_assert_contains('$error += $more', pg_test_function_source('api_fail'));
	pg_assert_same(429, api_error_catalogue()['quota_exceeded'][0] ?? 0);
}

function test_api_drawing_3d_log_names_the_application()
{
	$context = api_drawing_3d_test_context($asked, array(), array(), $lines);
	$app = api_drawing_3d_test_app();
	$scene = array('scene' => API_DRAWING_3D_SCENE);
	$line = function ($app) {
		return array(lang(array('string' => 'A 3D draft was drawn through the API by the application {var:1} (key {var:2}).', 'vars' => array($app['name'], $app['api_key']))), 'ayse');
	};

	api_file_drawing_3d_order_of($scene, $app, $context);
	pg_assert_same(array(), $lines, 'a rehearsal writes none');

	$told = api_drawing_3d_test_draw($scene, $app, $context);
	pg_assert_same(array($line($app)), $lines);

	// Read again, asked for again, or drawn for another application before.
	api_file_drawing_3d_state($told['id'], $app, $context);
	api_drawing_3d_test_draw(array('from' => $told['id']), $app, $context);
	api_drawing_3d_test_draw($scene, $app, $context);
	api_drawing_3d_test_draw($scene, api_drawing_3d_test_app(5), $context);
	pg_assert_same(1, count($lines));

	api_drawing_3d_test_draw(array('from' => $told['id'], 'change' => '{"light":"warm"}'), $app, $context);
	pg_assert_same(2, count($lines), 'a change is a new draft');

	// The service keeps a drawing for a day: after it the recipe is drawn anew.
	$drawing = api_file_drawing_3d_named($told['id'], $app, 'k');
	pg_assert_false(api_file_drawing_3d_is_new($drawing, $context));
	pg_drawing_3d_keep($drawing . '.logged', (string) json_encode(array('at' => DRAWING_3D_TEST_NOW - 86400)), $context);
	touch(pg_drawing_3d_folder($context) . '/' . $drawing . '.json', DRAWING_3D_TEST_NOW - 86400);
	pg_assert_true(api_file_drawing_3d_is_new($drawing, $context));

	foreach (array('refuse', 'used', 'away') as $option) {
		$context = api_drawing_3d_test_context($asked, array($option => true), array(), $lines);
		pg_assert_true(isset(api_drawing_3d_test_draw($scene, $app, $context)['error']));
		pg_assert_same(array(), $lines, $option . ': nothing was drawn');
	}

	// One that was not drawn for want of a drawer is new when it is.
	$open = api_drawing_3d_test_context($asked, array(), array('path' => $context['path']), $lines);
	pg_drawing_3d_state_set(array('away_until' => 0, 'draw_until' => 0), $open);
	pg_assert_same('done', api_drawing_3d_test_draw($scene, $app, $open)['state']);
	pg_assert_same(1, count($lines));

	// Still being drawn: told once, however often it is ordered meanwhile.
	$slow = api_drawing_3d_test_context($asked, array('slow' => 5), array(), $lines);
	pg_assert_same('running', api_drawing_3d_test_draw($scene, $app, $slow)['state']);
	api_drawing_3d_test_draw($scene, $app, $slow);
	pg_assert_same(1, count($lines));
}

// Every check stands before the rehearsal's stop, the order after it.
function test_api_drawing_3d_rehearsal()
{
	$body = pg_test_function_source('api_file_drawing_3d_draft');
	$at = array();

	foreach (array('api_file_drawing_3d_open(', 'api_file_drawing_3d_order_of(', 'api_dry_run_stop(', 'api_file_drawing_3d_draw(') as $step) {
		$at[] = strpos($body, $step);
	}

	$sorted = $at;
	sort($sorted);
	pg_assert_same($sorted, $at);
	pg_assert_false(in_array(false, $at, true));

	$context = api_drawing_3d_test_context($asked, array(), array('rate' => function () {
		throw new RuntimeException('a rehearsal is no order');
	}));
	$order = api_file_drawing_3d_order_of(array('scene' => API_DRAWING_3D_SCENE), api_drawing_3d_test_app(), $context);
	pg_assert_true(!isset($order['error']) && ($asked === 0));

	$create = pg_test_function_source('api_file_drawings_create');
	pg_assert_true(strpos($create, 'api_dry_run_stop(') < strpos($create, 'pg_picture_drawing_3d_ground('), 'the full size is ordered after the stop');
}

function test_api_drawing_3d_closed()
{
	$scene = array('scene' => API_DRAWING_3D_SCENE);

	foreach (array(array('key' => ''), array('on' => false), array('demo' => true)) as $more) {
		$context = $more + api_drawing_3d_test_context($asked);
		$shut = api_file_drawing_3d_shut(true, $context);
		pg_assert_same(array(403, 'drawing_off'), array(ws_api_claude_drawing_refusal($shut)['status'], ws_api_claude_drawing_refusal($shut)['code']), json_encode($more));
		pg_assert_same('off', api_file_drawing_3d_shut(false, $context)['code']);
	}

	// The day used up: no new draft, but the guide and what is there.
	$context = api_drawing_3d_test_context($asked);
	pg_drawing_3d_state_set(array('used_until' => array('draft' => DRAWING_3D_TEST_NOW + 3600)), $context);
	pg_assert_same('used', api_file_drawing_3d_shut(true, $context)['code']);
	pg_assert_same(null, api_file_drawing_3d_shut(false, $context));
}

function test_api_drawing_3d_running()
{
	$context = api_drawing_3d_test_context($asked, array('slow' => 5));
	$app = api_drawing_3d_test_app();
	$told = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), $app, $context);
	pg_assert_same(array('running', ''), array($told['state'], $told['picture']));
	pg_assert_contains('GET /files/drawings/3d-drafts/' . $told['id'], $told['note']);

	$base = api_drawing_3d_test_draw(array('from' => $told['id'], 'change' => '{"light":"warm"}'), $app, $context);
	pg_assert_same(array('missing', 'from'), array($base['code'], $base['field']), 'not finished, no beginning');
	pg_assert_true(is_string(api_file_drawing_3d_ground($told['id'], $app, $context)), 'nor a ground');

	for ($try = 0; $try < 8 && ($told['state'] === 'running'); $try++) {
		$told = api_file_drawing_3d_state($told['id'], $app, $context);
	}

	pg_assert_same('done', $told['state']);
}

// ── Under the words of a picture ─────────────────────────────────────────────

function api_drawing_3d_test_doc($w, $h)
{
	return json_decode('{"v":1,"artboard":{"width":' . $w . ',"height":' . $h . ',"background":"#ffffff"},"layers":[{"id":"l1","type":"text","text":"Kahve","x":10,"y":10,"w":90,"h":20}]}');
}

function test_picture_drawing_3d_ground()
{
	$context = api_drawing_3d_test_context($asked);
	$app = api_drawing_3d_test_app();
	$told = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), $app, $context);
	$ground = api_file_drawing_3d_ground($told['id'], $app, $context);
	pg_assert_same(array(1600, 900), $ground['board']);

	$kept = array();
	$keep = function ($bytes, $type, $name) use (&$kept) {
		$kept[] = array($type, strlen($bytes) > 0);

		return array('id' => 70 + count($kept), 'url' => '/drawing-' . count($kept) . '.png');
	};
	$laid = pg_picture_drawing_3d_ground(api_drawing_3d_test_doc(1600, 900), $ground, 1, 1, array('keep' => $keep) + $context);

	pg_assert_same(array(array('image/png', true)), $kept, 'one file, the full size');
	pg_assert_true($laid['full']);
	pg_assert_same(array('/drawing-1.png' => 71), $laid['files']);
	list($layer, $text) = $laid['doc']->layers;
	pg_assert_same(array('image', '/drawing-1.png', 71), array($layer->type, $layer->src, $layer->fileId));
	pg_assert_same(array(0, 0, 1600, 900), array((int) $layer->x, (int) $layer->y, (int) $layer->w, (int) $layer->h), 'as large as the board');
	pg_assert_same('final', $layer->drawing3d->kind);
	pg_assert_contains('"colors":{}', $layer->drawing3d->scene, 'it can be changed later');
	pg_assert_same('Kahve', $text->text, 'the words stay a layer over it');

	// This server's own renderer knows every field of the layer: one it does
	// not know leaves the picture to a browser.
	pg_assert_true(!empty($layer->alt) && pg_image_draw_known(json_decode(json_encode($layer), true), pg_image_draw_picture_fields()), 'drawn by the server');
	pg_assert_contains('pg_image_draw_picture_fields()', pg_test_function_source('pg_image_draw_plan'));

	// Another shape: it covers the board, never stretched.
	$laid = pg_picture_drawing_3d_ground(api_drawing_3d_test_doc(900, 900), $ground, 1, 1, array('keep' => $keep) + $context);
	$layer = $laid['doc']->layers[0];
	pg_assert_same(array(1600, 900, -350), array((int) $layer->w, (int) $layer->h, (int) $layer->x));

	// The day's full sizes used up: the draft stands there and waits.
	pg_drawing_3d_state_set(array('used_until' => array('final' => DRAWING_3D_TEST_NOW + 36000)), $context);
	$more = api_drawing_3d_test_draw(array('from' => $told['id'], 'change' => '{"light":"warm"}'), $app, $context);
	$laid = pg_picture_drawing_3d_ground(api_drawing_3d_test_doc(1600, 900), api_file_drawing_3d_ground($more['id'], $app, $context), 1, 1, array('keep' => $keep) + $context);
	pg_assert_same(array(false, 'draft', true), array($laid['full'], $laid['doc']->layers[0]->drawing3d->kind, isset($laid['doc']->layers[0]->drawing3d->want)));

	pg_assert_same(null, pg_picture_drawing_3d_ground(api_drawing_3d_test_doc(1600, 900), $ground, 1, 1, array('keep' => function () {
		return null;
	}) + $context), 'not kept');
}

// ── On a thing of the drawing ────────────────────────────────────────────────

const API_DRAWING_3D_TAG = '{"size":[1600,800],"stage":"lilac","items":[{"id":"cup","object":"sneaker"},{"id":"tag","object":"price-tag","blank":true,"colors":{}}]}';

// The price on the tag, as an operation of POST /files/drawings.
function api_drawing_3d_test_price($id, array $on = array(), array $more = array())
{
	return $more + array('op' => 'add', 'type' => 'text', 'text' => '-20 %', 'on' => $on + array('drawing' => $id, 'item' => 'tag'));
}

// Lays operations over a picture with one text, on a draft of this
// application: api_file_drawing_3d_laid()'s answer.
function api_drawing_3d_test_laid($id, array $operations, array $context)
{
	return api_file_drawing_3d_laid(api_drawing_3d_test_doc(1600, 800), $id, $operations, api_drawing_3d_test_app(), function ($op) {
		return (($op['file_id'] ?? 0) === 9) ? array('id' => 9, 'url' => '/logo.png', 'width' => 200, 'height' => 100, 'name' => 'logo.png') : null;
	}, array('layout' => 'drawing_3d_words_test_layout') + $context);
}

function test_api_drawing_3d_price_on_a_thing()
{
	$context = api_drawing_3d_test_context($asked);
	$told = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_TAG), api_drawing_3d_test_app(), $context);
	$asked = 0;
	$made = api_drawing_3d_test_laid($told['id'], array(api_drawing_3d_test_price($told['id']), array('op' => 'add', 'type' => 'picture', 'file_id' => 9, 'on' => array('drawing' => $told['id'], 'item' => 'tag'))), $context);

	pg_assert_same('', $made['error'] ?? '');
	pg_assert_same(0, $asked, 'a rehearsal asks the drawing service nothing');

	list($ground, $words, $price, $logo) = $made['doc']->layers;
	pg_assert_same(array('image', 'Kahve', 'text', 'image'), array($ground->type, $words->text, $price->type, $logo->type), 'the drawing beneath, its things written on above');
	pg_assert_same(array($ground->id, $ground->id, 'tag', true), array($price->att, $price->on->layer, $price->on->item, $price->on->fit), 'it goes with the thing when the drawing is changed');

	$place = pg_drawing_3d_place(json_decode(json_encode($ground), true), 'tag');
	list($first, $second) = $made['laid'];
	pg_assert_same(array('tag', 0, 'text', '-20 %', ''), array($first['item'], $first['n'], $first['type'], $first['text'], $first['file']));
	pg_assert_same(array('picture', '', '9'), array($second['type'], $second['text'], $second['file']));

	foreach ($made['laid'] as $one) {
		pg_assert_true((abs($one['x'] + $one['w'] / 2 - $place['x'] - $place['w'] / 2) < 0.1) && ($one['w'] <= $place['w'] + 0.01) && ($one['h'] <= $place['h'] + 0.01), $one['type'] . ' is told inside its place');
	}

	pg_assert_same(array(true, true), array_column($made['laid'], 'inside'));

	// A board of another shape cuts the drawing, and what stands on it.
	$cut = api_file_drawing_3d_laid(api_drawing_3d_test_doc(300, 800), $told['id'], array(api_drawing_3d_test_price($told['id'])), api_drawing_3d_test_app(), null, array('layout' => 'drawing_3d_words_test_layout') + $context);
	$box = $cut['laid'][0];
	pg_assert_same(($box['x'] >= 0) && ($box['x'] + $box['w'] <= 300), $box['inside'], 'told whether it is seen whole');

	// Its full size comes in as for a drawing without operations.
	$laid = pg_picture_drawing_3d_ground($made['doc'], array('op' => null), 1, 1, array('keep' => function () {
		return array('id' => 71, 'url' => '/cover.png');
	}) + $context);
	pg_assert_same(array(4, '/cover.png', 'final'), array(count($laid['doc']->layers), $laid['doc']->layers[0]->src, $laid['doc']->layers[0]->drawing3d->kind), 'laid once');
	pg_assert_same('tag', $laid['doc']->layers[2]->on->item);
}

// Each refusal is the sentence a channel's canvas gives for the same call.
function test_api_drawing_3d_on_refused_as_on_a_canvas()
{
	$context = api_drawing_3d_test_context($asked);
	$app = api_drawing_3d_test_app();
	$told = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_TAG), $app, $context);
	$id = $told['id'];
	$other = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), $app, $context)['id'];
	$canvas = function (array $operations) use ($id, $app, $context) {
		$drafts = ws_api_canvas_drawing_drafts(ws_api_canvas_drawing_names($id, $operations), $id, $app, $context);

		return $drafts['error'] ?? ws_api_canvas_drawing_said(ws_canvas_design3d_made(array('drawing' => $id, 'operations' => $operations), $drafts + array('placed' => 0, 'layout' => 'drawing_3d_words_test_layout'))['error'], 0);
	};

	foreach (array(
		'an unknown thing'           => array(api_drawing_3d_test_price($id, array('item' => 'box')), array('Operation 0: ', '"box"', 'they have on tag.')),
		'a place it does not have'   => array(api_drawing_3d_test_price($id, array('n' => 4)), array('no place 4 on "tag"')),
		'a place beside on'          => array(api_drawing_3d_test_price($id, array(), array('x' => 5)), array('x, y, w and h')),
		'on of another shape'        => array(api_drawing_3d_test_price($id, array('thing' => 'tag')), array('on is {')),
		'a kind that takes no on'    => array(api_drawing_3d_test_price($id, array(), array('type' => 'shape', 'shape' => 'ellipse')), array('on is for a text or a picture')),
		'a draft not in the picture' => array(api_drawing_3d_test_price($other), array('is not on the canvas')),
		'a draft nobody drew'        => array(api_drawing_3d_test_price(str_repeat('0', 64)), array(api_file_drawing_3d_unknown())),
		'a field no text takes'      => array(api_drawing_3d_test_price($id, array(), array('colour' => 'red')), array('colour')),
	) as $what => $case) {
		$made = api_drawing_3d_test_laid($id, array($case[0]), $context);
		pg_assert_same($canvas(array($case[0])), $made['error'] ?? null, $what);
		pg_assert_same('operations', $made['field'], $what);

		foreach ($case[1] as $part) {
			pg_assert_contains($part, $made['error'], $what);
		}
	}

	pg_assert_contains('Operation 1: ', api_drawing_3d_test_laid($id, array(api_drawing_3d_test_price($id), api_drawing_3d_test_price($id, array('item' => 'box'))), $context)['error'], 'the caller\'s own numbers');

	// A thing without a place is no thing to write on, whatever is in it.
	pg_assert_contains('none of its things has one', api_drawing_3d_test_laid($other, array(api_drawing_3d_test_price($other, array('item' => 'cup'))), $context)['error']);

	// Only what stands on a thing: the rest of a canvas's operations is not
	// for a file, whose free texts are layers.
	foreach (array(array('op' => 'add', 'type' => 'text', 'text' => 'Free'), array('op' => 'remove', 'layer' => 'l1'), array('op' => 'redraw', 'layer' => 'l1', 'drawing' => $id), 'text') as $op) {
		$made = api_drawing_3d_test_laid($id, array(api_drawing_3d_test_price($id), $op), $context);
		pg_assert_contains('1', $made['error'], json_encode($op));
		pg_assert_same('operations', $made['field'], json_encode($op));
	}
}

function test_api_drawing_3d_on_in_the_route()
{
	$route = array_column(api_schema(), null, 'id')['files.drawings.create'];
	$params = array_column($route['params'], null, 'name');

	pg_assert_same('drawing_3d', $params['operations']['needs'] ?? '');
	pg_assert_contains('"on":{', $params['operations']['description']);
	pg_assert_contains('operations', $route['details']);
	pg_assert_true(isset($route['returns']['laid']));

	// Checked and told before the rehearsal ends.
	$create = pg_test_function_source('api_file_drawings_create');
	$stop = strpos($create, 'api_dry_run_stop(');
	pg_assert_true(strpos($create, 'api_file_drawing_read(') < $stop);
	pg_assert_contains("'laid' => \$read['laid']", substr($create, $stop, 300));

	$text = pg_agent_guide_topic_text(pg_agent_guide_registry(), '3d', array('drawing_3d'));
	pg_assert_contains('"on":{"drawing"', $text, 'a site without the Workspace is told it too');

	foreach (array('ws_canvas_design3d_made', 'api_file_drawing_3d_laid') as $one) {
		pg_assert_contains('ws_canvas_design3d_over(', pg_test_function_source($one), $one . ' has no reading of its own');
	}
}

function test_api_drawing_3d_ground_is_the_applications()
{
	$context = api_drawing_3d_test_context($asked);
	$told = api_drawing_3d_test_draw(array('scene' => API_DRAWING_3D_SCENE), api_drawing_3d_test_app(), $context);

	pg_assert_same(
		api_file_drawing_3d_ground(str_repeat('0', 64), api_drawing_3d_test_app(), $context),
		api_file_drawing_3d_ground($told['id'], api_drawing_3d_test_app(5), $context),
		'told apart from an unknown one by nothing'
	);
}

// The writer draws from the drawing's own file, whatever folder it lies in.
function test_picture_drawing_paths()
{
	$paths = pg_picture_drawing_paths(array('own' => array('/a.png' => '/data/a.png'), 'paths' => function ($src) {
		return 'public:' . $src;
	}));

	pg_assert_same(array('/data/a.png', 'public:/b.png'), array($paths('/a.png'), $paths('/b.png')));
	pg_assert_same(null, pg_picture_drawing_paths(array()));
	pg_assert_contains('pg_picture_drawing_paths($options)', pg_test_function_source('pg_picture_drawing_write'));
}

// ── The Studio ───────────────────────────────────────────────────────────────

function test_studio_drawing_3d_tools()
{
	$tool = function ($name, $description, $properties) {
		return array('type' => 'function', 'function' => array('name' => $name, 'description' => $description, 'parameters' => array('type' => 'object', 'properties' => (object) $properties)));
	};
	$tools = array($tool('page_set', '', array()), $tool('draw_picture', 'Draw.', array('file' => array())));

	pg_assert_same($tools, pg_picture_drawing_3d_tools($tools, $tool, ''), 'as they were where nothing can be drawn');

	$given = pg_picture_drawing_3d_tools($tools, $tool, array('read_3d_guide', 'draw_3d'));
	pg_assert_same(array('page_set', 'draw_picture', 'read_3d_guide', 'draw_3d'), array_column(array_column($given, 'function'), 'name'));
	pg_assert_true(isset($given[1]['function']['parameters']['properties']->drawing));
	pg_assert_same(0, preg_match('/change_canvas|edit_canvas|"op"/', (string) json_encode($given)), 'no tool the Studio lacks');
	pg_assert_contains('read_3d_guide first', $given[3]['function']['description']);

	pg_assert_same('Place the best of them with draw_picture', pg_picture_drawing_3d_said('Place the best of them with change_canvas'));
	pg_assert_true(!isset(ws_assistant_window_kinds()['studio']['drawing3d']));
	pg_assert_contains('pg_picture_drawing_3d_run(', pg_test_function_source('ws_canvas_ai_drawing_run'));
}

function test_studio_drawing_3d_placed()
{
	canvas_ai_drawing3d_test_request(function ($row) {
		$context = canvas_ai_drawing3d_test_context();
		pg_assert_contains('nothing has been drawn', pg_picture_drawing_3d_asked($row, 'd1', $context));

		$told = canvas_ai_drawing3d_test_studio_draw($row, $context);
		$asked = pg_picture_drawing_3d_asked($row, $told['drawing'], $context);
		pg_assert_same(array(1600, 900), $asked['board']);
		pg_assert_contains('d9', pg_picture_drawing_3d_asked($row, 'd9', $context) . ' d9');
		pg_assert_true(is_string(pg_picture_drawing_3d_asked($row, 'd9', $context)));
	});
}

function canvas_ai_drawing3d_test_studio_draw($row, $context)
{
	ws_talk_work_file_change($row['id'], function ($file) {
		unset($file['canvas_asked']);

		return $file;
	});
	$state = array();
	$told = ws_canvas_ai_drawing_answer($row, $state, 'draw_3d', array('as' => 'ground', 'scene' => API_DRAWING_3D_SCENE), array('design' => function () {
		return array();
	}) + $context);
	pg_assert_same(array(1600, 900), $told['board'] ?? $told);

	return $told;
}

// ── The guide ────────────────────────────────────────────────────────────────

function test_agent_guide_3d_topic()
{
	$registry = pg_agent_guide_registry();
	$ids = array('files.drawings.3d_drafts.create', 'files.list');

	pg_assert_true(pg_agent_guide_id_valid('3d'));
	pg_assert_true(in_array('3d', pg_agent_guide_listed($registry, $ids, array('drawing_3d')), true));
	pg_assert_false(in_array('3d', pg_agent_guide_listed($registry, $ids, array()), true), 'not a word while 3D is not offered');
	pg_assert_false(in_array('3d', pg_agent_guide_listed($registry, array('files.list'), array('drawing_3d')), true));

	$text = pg_agent_guide_topic_text($registry, '3d', array('drawing_3d'));

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'files.drawings.3d_') === 0) {
			pg_assert_contains(pg_mcp_tool_name($route['id']), $text);
		}
	}

	pg_assert_same(false, strpos($text, 'channel'), 'a site without the Workspace');
	pg_assert_contains('redraw', pg_agent_guide_topic_text($registry, '3d', array('drawing_3d', 'workspace')));

	// Listed over MCP too, where the routes are tools.
	pg_assert_true(in_array('files.drawings.3d_guide', api_guide_route_ids_for(api_schema(), array('files:read'), true, true), true));
}
