<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI's store and content reads (includes/workspace/
 * ai_reads.php): read_site is named, grouped, offered and handled; each
 * kind is a GET route of the Site API under its own scope, the one Claude
 * reads; the application's scope is checked before the person's, and its
 * refusal names the permission to grant; each query carries only what the
 * route declares; a gift card's code is cut; nothing is written.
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

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

function workspace_ai_reads_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

function workspace_ai_reads_routes()
{
	$routes = array();

	foreach (api_all_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	return $routes;
}

// The tool is Pinegrap AI's: named, offered behind its gate, handled, in a
// tool group, in the register's store and content families.
function test_workspace_ai_reads_named_offered_handled()
{
	pg_assert_true(in_array('read_site', ws_ai_tool_names(), true), 'read_site is named');
	pg_assert_contains("case 'read_site':", workspace_ai_reads_source('includes/workspace/ai.php', 'ws_ai_tool_run'), 'handled');
	pg_assert_contains('ws_ai_reads_tools($tool, ws_ai_reads_offered($row, $asker))', workspace_ai_reads_source('includes/workspace/ai.php', 'ws_ai_tools'), 'offered behind its gate');

	$groups = ws_ai_tool_groups();

	pg_assert_same(array('read_site'), $groups['site']['tools'], 'loaded with its group');
	pg_assert_true(in_array('site', ws_ai_tool_groups_called('Bekleyen iadeleri listele', false, array()), true), 'called by its words');

	$families = ws_ai_parity();

	foreach (array('catalogue', 'orders', 'customers', 'offers', 'store_settings', 'pages') as $key) {
		pg_assert_true(in_array('read_site', $families[$key]['tools'], true), $key . ' is read with read_site');
		pg_assert_contains('propose_change', $families[$key]['tools'], $key . ' is proposed as well');
	}
}

// Each kind is a GET route Claude reads, under the scope the catalogue
// says; each query parameter it fills is one the route declares.
function test_workspace_ai_reads_catalogue_matches_routes()
{
	$routes = workspace_ai_reads_routes();
	$families = ws_ai_parity();

	foreach (ws_ai_reads_catalogue() as $key => $kind) {
		pg_assert_true(in_array($kind['area'], array('store', 'content'), true), $key . ': store or content');

		foreach (array('list', 'get') as $which) {
			if ($kind[$which] === '') {
				continue;
			}

			pg_assert_true(isset($routes[$kind[$which]]), $key . ': ' . $kind[$which] . ' is a route');
			$route = $routes[$kind[$which]];

			pg_assert_same('GET', $route['method'], $kind[$which] . ' reads');
			pg_assert_same($kind['scope'], $route['scope'], $kind[$which] . ' is under ' . $kind['scope']);
			pg_assert_true(in_array(ws_ai_parity_family_of($kind[$which], $families), array('catalogue', 'orders', 'customers', 'offers', 'store_settings', 'pages'), true), $kind[$which] . ' is in a store or content family');
		}

		$params = array();
		$paged = false;

		foreach ($routes[$kind['list']]['params'] as $param) {
			$params[] = $param['name'];
			$paged = $paged || ($param['name'] === 'cursor');
		}

		foreach (array('search', 'status', 'of') as $field) {
			if ($kind[$field] !== '') {
				pg_assert_true(in_array($kind[$field], $params, true), $key . ': ' . $kind[$field] . ' is a parameter of ' . $kind['list']);
			}

			// Words typed to search are refused by a parameter of true or false.
			if (($field === 'search') && ($kind[$field] !== '')) {
				$types = array_column($routes[$kind['list']]['params'], 'type', 'name');
				pg_assert_true($types[$kind[$field]] !== 'bool', $key . ': ' . $kind[$field] . ' takes words');
			}
		}

		pg_assert_same(!$paged, in_array($kind['list'], ws_ai_reads_unpaged(), true), $kind['list'] . ' is unpaged only when it takes no cursor');

		if ($kind['get'] !== '') {
			pg_assert_contains('{id}', $routes[$kind['get']]['path'], $kind['get'] . ' takes the id in its path');
		}
	}
}

// The application's scope is checked first; then the person's.
function test_workspace_ai_reads_scope_order()
{
	pg_assert_same('app', ws_ai_reads_refused_by('gift_cards:read', array('orders:read'), array('orders:read')), 'the application lacks it');
	pg_assert_same('app', ws_ai_reads_refused_by('gift_cards:read', array('orders:read'), array('gift_cards:read')), 'the application first, whatever the person holds');
	pg_assert_same('person', ws_ai_reads_refused_by('gift_cards:read', array('gift_cards:read'), array('orders:read')), 'the person may not delegate it');
	pg_assert_same('', ws_ai_reads_refused_by('gift_cards:read', array('gift_cards:read'), array('gift_cards:read')), 'both hold it');
	pg_assert_same('', ws_ai_reads_refused_by('products:read', api_scopes_expand(array('products:write')), array('products:read')), 'a write includes its read');

	$source = workspace_ai_reads_source('includes/workspace/ai_reads.php', 'ws_ai_reads_read');

	pg_assert_true(strpos($source, 'ws_ai_reads_refused_by(') < strpos($source, 'ws_report_ai_route_run('), 'no route runs before the scopes are checked');
	pg_assert_true(strpos($source, 'ws_report_ai_channel_passes(') < strpos($source, 'ws_report_ai_route_run('), 'nor in a channel closed to the assistant');
}

// The refusal names the permission and where it is granted, with the hint
// Claude gets on insufficient_scope.
function test_workspace_ai_reads_scope_refusal()
{
	$text = ws_ai_reads_scope_refusal('gift_cards:read');
	$hint = pg_agent_guide_hint('insufficient_scope');

	pg_assert_contains('gift_cards:read', $text, 'names the permission');
	pg_assert_contains('Site Settings > Assistants and agents > Pinegrap AI', $text, 'and where it is granted');
	pg_assert_contains($hint['hint'], $text, 'with Claude\'s hint');
	pg_assert_contains('Do not guess', $text);
}

// The kinds offered: none to an MCP alias, a flow's job or a Studio
// request; the store's only to a person who runs the store.
function test_workspace_ai_reads_offered()
{
	$store = array('id' => 5, 'ecommerce' => true);
	$content = array('id' => 6, 'ecommerce' => false);
	$all = array_keys(ws_ai_reads_catalogue());

	pg_assert_same($all, ws_ai_reads_offered_for(array('channel_id' => 3), $store, false), 'every kind');
	pg_assert_same(array(), ws_ai_reads_offered_for(array('channel_id' => 3), null, false), 'no asker');
	pg_assert_same(array(), ws_ai_reads_offered_for(array('mcp_server_id' => 2), $store, false), 'an MCP server\'s alias');
	pg_assert_same(array(), ws_ai_reads_offered_for(array('assist_job_id' => 2), $store, false), 'a flow\'s job');
	pg_assert_same(array(), ws_ai_reads_offered_for(array('page_id' => 2), $store, true), 'a Studio request');

	$offered = ws_ai_reads_offered_for(array('channel_id' => 3), $content, false);

	pg_assert_true(in_array('menus', $offered, true) && in_array('short_links', $offered, true), 'content without the store right');
	pg_assert_false(in_array('orders', $offered, true) || in_array('gift_cards', $offered, true), 'no store kind without it');

	pg_assert_same(array(), ws_ai_reads_tools(function () {
		return array();
	}, array()), 'no kind, no tool');
}

// The tool's arguments, flat; the enum is the kinds offered; nothing is
// changed.
function test_workspace_ai_reads_tool_shape()
{
	$tool = function ($name, $description, $properties, $required) {
		return array('name' => $name, 'description' => $description, 'properties' => $properties, 'required' => $required);
	};

	$made = ws_ai_reads_tools($tool, array('menus', 'gift_cards'));

	pg_assert_same(1, count($made));
	pg_assert_same('read_site', $made[0]['name']);
	pg_assert_same(array('menus', 'gift_cards'), $made[0]['properties']['kind']['enum']);
	pg_assert_same(array('kind'), $made[0]['required']);
	pg_assert_contains('Nothing is changed', $made[0]['description']);

	foreach ($made[0]['properties'] as $key => $property) {
		pg_assert_true(in_array($property['type'], array('string', 'integer'), true), $key . ' is flat');
	}
}

// The query: only the parameters the kind declares, the limit bounded, no
// limit on a route that lists everything at once.
function test_workspace_ai_reads_query()
{
	$catalogue = ws_ai_reads_catalogue();

	pg_assert_same(array('status' => 'pending', 'order_id' => '1045', 'limit' => '20'), ws_ai_reads_query($catalogue['returns'], array('search' => 'mug', 'status' => 'pending', 'of_id' => 1045)), 'search is dropped where the kind has none');
	pg_assert_same(array('q' => 'kampanya', 'limit' => '50', 'cursor' => 'abc'), ws_ai_reads_query($catalogue['short_links'], array('search' => ' kampanya ', 'limit' => 900, 'cursor' => 'abc')), 'the limit is bounded');
	pg_assert_same(array('sort' => 'newest', 'limit' => '5'), ws_ai_reads_query($catalogue['menus'], array('limit' => 5, 'of_id' => 'x', 'status' => array('a'))), 'values that are not one are dropped');
	pg_assert_same(array(), ws_ai_reads_query($catalogue['zones'], array('limit' => 5, 'cursor' => 'abc')), 'no limit where the route takes none');
}

// Orders are read as the panel's Orders list opens: Complete or Exported,
// newest placed first. A status the model names still narrows it, and the
// list stays newest first.
function test_workspace_ai_reads_orders_as_the_orders_list()
{
	$catalogue = ws_ai_reads_catalogue();

	pg_assert_same(array('status' => 'complete,exported', 'sort' => 'placed_desc', 'limit' => '5'), ws_ai_reads_query($catalogue['orders'], array('limit' => 5)), 'the Orders list\'s default');
	pg_assert_same('exclude', ws_ai_reads_query($catalogue['orders'], array('status' => 'incomplete'))['empty_carts'], 'a cart without a line is not listed');
	pg_assert_same('exclude', ws_ai_reads_query($catalogue['orders'], array('status' => 'cancelled,incomplete'))['empty_carts']);
	pg_assert_false(isset(ws_ai_reads_query($catalogue['orders'], array('status' => 'cancelled'))['empty_carts']), 'placed orders alone need no such filter');
	pg_assert_same(array('status' => 'incomplete', 'sort' => 'placed_desc', 'empty_carts' => 'exclude', 'limit' => '20'), ws_ai_reads_query($catalogue['orders'], array('status' => 'incomplete')), 'a status named narrows it');
	pg_assert_same(array('limit' => '20'), ws_ai_reads_query($catalogue['returns'], array()), 'a list that is newest first by itself as the route lists it');

	$route = workspace_ai_reads_routes()['orders.list'];
	$names = array();

	foreach ($route['params'] as $param) {
		$names[] = $param['name'];
	}

	foreach (array_keys(ws_ai_reads_list_view('orders.list')) as $name) {
		pg_assert_true(in_array($name, $names, true), $name . ' is a parameter of orders.list');
	}
}

// "The last two products" is one read: no list comes oldest first, and each
// says its order. A list whose route can be sorted is sent the newest first.
function test_workspace_ai_reads_the_newest_first()
{
	$routes = workspace_ai_reads_routes();
	$catalogue = ws_ai_reads_catalogue();

	foreach ($catalogue as $key => $kind) {
		$params = array_column($routes[$kind['list']]['params'], null, 'name');
		$query = ws_ai_reads_query($kind, array());

		if (isset($params['sort'])) {
			pg_assert_true(in_array($query['sort'] ?? '', array('newest', 'placed_desc'), true), $key . ' is read the newest first');
			pg_assert_true(in_array($query['sort'], $params['sort']['values'], true), $key . ' takes that sort');
		} else {
			pg_assert_false(isset($query['sort']), $key . ' takes no sort');
			// Its own words say which order it has, unless it is a setting's.
			$said = (string) ($routes[$kind['list']]['description'] ?? '');
			pg_assert_true((ws_ai_reads_order($key) !== 'newest first') || (stripos($said, 'newest first') !== false) || ($key === 'site_content'), $key . ' is newest first by itself');
		}

		pg_assert_true(ws_ai_reads_order($key) !== '', $key);
	}

	pg_assert_contains('last changed first', ws_ai_reads_order('products'));
	pg_assert_same('the nearest to the text first', ws_ai_reads_order('site_content', array('search' => 'clay')));
	pg_assert_same(array('order', 'has_more', 'data'), array_keys(ws_ai_reads_answer('pages', array('data' => array(), 'page' => array('has_more' => false)), '', 'last changed first')), 'told before the rows');
	pg_assert_same(array('data'), array_keys(ws_ai_reads_answer('pages', array('data' => array()))));

	// "The product I just added" stays the first through a bulk change of prices.
	foreach ($catalogue as $key => $kind) {
		$takes = in_array('added', array_column($routes[$kind['list']]['params'], null, 'name')['sort']['values'] ?? array(), true);
		pg_assert_same($takes, (ws_ai_reads_query($kind, array('sort' => 'added'))['sort'] ?? '') === 'added', $key);
		pg_assert_same(ws_ai_reads_query($kind, array()), ws_ai_reads_query($kind, array('sort' => 'changed')), $key . ': changed is the order without it');
		pg_assert_same($takes, strpos(ws_ai_reads_order($key), 'not last added') !== false, $key . ' says which of the two it is');
	}

	pg_assert_same('last added first', ws_ai_reads_order('pages', array('sort' => 'added')));
	pg_assert_same('last placed first', ws_ai_reads_order('orders', array('sort' => 'added')));

	// A page of the Recycle Bin comes only when it is asked for.
	pg_assert_same('false', ws_ai_reads_query($catalogue['pages'], array())['recycled']);
	pg_assert_same('true', ws_ai_reads_query($catalogue['pages'], array('status' => 'recycled'))['recycled']);
	pg_assert_same('bool', array_column($routes['pages.list']['params'], null, 'name')['recycled']['type'] ?? '');

	$tool = function ($name, $description) {
		return array('description' => $description);
	};
	pg_assert_contains('with sort added. Nothing is changed.', ws_ai_reads_tools($tool, array('products'))[0]['description']);
}

// What was made in the Artifact Canvas is a kind of its own over the files
// list, newest first, its status one of the list's artifact kinds.
function test_workspace_ai_reads_artifacts()
{
	$kind = ws_ai_reads_catalogue()['artifacts'];
	$params = array_column(workspace_ai_reads_routes()['files.list']['params'], null, 'name');

	pg_assert_same(array('q' => 'poster', 'artifact_kind' => 'picture', 'artifact' => 'true', 'sort' => 'newest', 'limit' => '20'), ws_ai_reads_query($kind, array('search' => 'poster', 'status' => 'picture')), 'a word and a kind');
	pg_assert_same(array('sort' => 'newest', 'limit' => '20'), ws_ai_reads_query(ws_ai_reads_catalogue()['files'], array()), 'the files, newest first too');
	pg_assert_same('bool', $params['artifact']['type'] ?? '');
	pg_assert_same(array('picture', 'animation', 'video', 'presentation'), $params['artifact_kind']['values'] ?? array());
	pg_assert_contains('canvas_url', $kind['about'], 'the answer gives the link that opens it');
	pg_assert_contains('Artifact Canvas', ws_ai_reads_group()['about'], 'found by load_tools');
}

// The newest row is an order not completed: the read leaves it out as the
// Orders list does, and the answer says so in a line, naming it.
function test_workspace_ai_reads_orders_left_out_said()
{
	$catalogue = ws_ai_reads_catalogue();
	$listed = array(
		'data' => array(
			array('id' => 40, 'order_number' => '1040', 'status' => 'complete', 'placed_at' => '2026-12-20T10:00:00+03:00'),
			array('id' => 39, 'order_number' => '1039', 'status' => 'exported', 'placed_at' => '2026-12-19T10:00:00+03:00'),
			array('id' => 38, 'order_number' => '1038', 'status' => 'complete', 'placed_at' => '2026-12-18T10:00:00+03:00'),
			array('id' => 37, 'order_number' => '1037', 'status' => 'complete', 'placed_at' => '2026-12-17T10:00:00+03:00'),
			array('id' => 36, 'order_number' => '1036', 'status' => 'complete', 'placed_at' => '2026-12-16T10:00:00+03:00'),
		),
		'page' => array('has_more' => true, 'next_cursor' => 'd.x'),
	);

	$cancelled = array('status' => 'cancelled', 'sort' => 'placed_desc', 'limit' => '1', 'include_count' => '1');
	$carts = array('status' => 'incomplete', 'empty_carts' => 'exclude', 'sort' => 'placed_desc', 'limit' => '1', 'include_count' => '1');
	$since = array('updated_since' => '2026-12-16T10:00:00+03:00');

	pg_assert_same(
		array('cancelled' => $cancelled + $since, 'carts' => $carts + $since),
		ws_ai_reads_left_out_queries($catalogue['orders'], array('limit' => 5), $listed),
		'the orders left out since the oldest row listed, those placed apart from the carts'
	);

	$all = $listed;
	$all['page'] = array('has_more' => false);
	pg_assert_same(
		array('cancelled' => $cancelled, 'carts' => $carts),
		ws_ai_reads_left_out_queries($catalogue['orders'], array(), $all),
		'every one when the list is whole'
	);

	$email = array('email' => 'a@example.com');
	pg_assert_same(
		array('cancelled' => $cancelled + $email, 'carts' => $carts + $email),
		ws_ai_reads_left_out_queries($catalogue['orders'], array('search' => ' a@example.com '), $all),
		'one customer\'s only'
	);
	pg_assert_same(array(), ws_ai_reads_left_out_queries($catalogue['orders'], array('status' => 'complete'), $listed), 'a status named leaves nothing out unasked');
	pg_assert_same(array(), ws_ai_reads_left_out_queries($catalogue['orders'], array('cursor' => 'd.x'), $listed), 'told once, on the first page');
	pg_assert_same(array(), ws_ai_reads_left_out_queries($catalogue['returns'], array(), $listed), 'only orders');

	// The newest order placed was cancelled, and a cart is newer still.
	$left = array(
		'cancelled' => array(
			'data' => array(array('id' => 41, 'order_number' => '1041', 'status' => 'cancelled', 'placed_at' => '2026-12-21T09:00:00+03:00')),
			'page' => array('has_more' => true, 'total' => 2),
		),
		'carts' => array(
			'data' => array(array('id' => 1016, 'order_number' => null, 'status' => 'incomplete', 'placed_at' => '2026-12-21T10:00:00+03:00')),
			'page' => array('has_more' => false, 'total' => 1),
		),
	);
	$note = ws_ai_reads_left_out_note($left, $listed);

	pg_assert_contains('2 cancelled orders are', $note, 'counted');
	pg_assert_contains('the newest is order 1041 (cancelled, placed 2026-12-21T09:00:00+03:00)', $note, 'the newest one named with its state');
	pg_assert_contains('the newest order placed', $note, 'placed after every order listed');
	pg_assert_contains('1 open cart is', $note, 'the cart told as a cart');
	pg_assert_same(false, strpos($note, '1016'), 'never by its id');
	pg_assert_contains('Complete or Exported', $note, 'the Orders list\'s rule');
	pg_assert_contains('Tell the person', $note, 'said in the answer');

	// One cancelled before the newest order listed is not the newest.
	$older = $left;
	$older['cancelled']['data'][0]['placed_at'] = '2026-12-19T23:00:00+00:00';
	pg_assert_contains('order 1041', ws_ai_reads_left_out_note($older, $listed));
	pg_assert_same(false, strpos(ws_ai_reads_left_out_note($older, $listed), 'the newest order placed'), 'an older one is not called the newest placed');
	pg_assert_contains('the newest order placed', ws_ai_reads_left_out_note($left, array('data' => array())), 'nothing listed: the cancelled one is the newest');

	// Carts alone name no order.
	$note_carts = ws_ai_reads_left_out_note(array('carts' => array('data' => $left['carts']['data'], 'page' => array('total' => 3))), $listed);
	pg_assert_contains('3 open carts are', $note_carts);
	pg_assert_same(false, strpos($note_carts, 'newest is order'), 'a cart is not the newest order');

	pg_assert_same('', ws_ai_reads_left_out_note(array('cancelled' => array('data' => array(), 'page' => array('total' => 0)), 'carts' => array('data' => array(), 'page' => array('total' => 0))), $listed), 'nothing left out, no line');
	pg_assert_same('', ws_ai_reads_left_out_note(array(), $listed), 'nothing read, no line');

	$answer = ws_ai_reads_answer('orders', $listed, $note);

	pg_assert_same($note, $answer['left_out'], 'the answer carries the line');
	pg_assert_same('1040', $answer['data'][0]['order_number'], 'the rows as listed');
	pg_assert_false(isset(ws_ai_reads_answer('orders', $listed)['left_out']), 'no line when nothing is left out');
}

// An order nobody placed has no number: it is told as an open cart, so its
// id is not taken for one.
function test_workspace_ai_reads_open_carts_told()
{
	$told = ws_ai_reads_carts_told(array('data' => array(
		array('id' => 1016, 'order_number' => null, 'status' => 'incomplete'),
		array('id' => 1015, 'order_number' => '', 'status' => 'incomplete'),
		array('id' => 1014, 'order_number' => '1729', 'status' => 'cancelled'),
	), 'page' => array('has_more' => false)));

	pg_assert_same(true, $told['data'][0]['open_cart']);
	pg_assert_same(true, $told['data'][1]['open_cart']);
	pg_assert_false(isset($told['data'][2]['open_cart']), 'an order placed is none');
	pg_assert_contains('no order number', $told['carts'], 'what open_cart means, once');
	pg_assert_contains('<#order:id>', $told['carts'], 'named by its tag, which reads as View Order titles it');
	pg_assert_same('carts', array_keys($told)[0], 'before the rows, where a cut does not reach it');

	$one = ws_ai_reads_carts_told(array('id' => 1016, 'order_number' => null, 'status' => 'incomplete', 'items' => array()));
	pg_assert_same(true, $one['open_cart'], 'one record read by its id');
	pg_assert_contains('no order number', $one['carts']);

	$placed = array('data' => array(array('id' => 1014, 'order_number' => '1729', 'status' => 'complete')));
	pg_assert_same($placed, ws_ai_reads_carts_told($placed), 'placed orders are left as they are');
	pg_assert_same(array('error' => array('message' => 'x')), ws_ai_reads_carts_told(array('error' => array('message' => 'x'))));
}

// A gift card's code shows its last four digits only; the cursor is told
// as has_more and next_cursor.
function test_workspace_ai_reads_answer()
{
	$list = ws_ai_reads_answer('gift_cards', array(
		'data' => array(array('id' => 1, 'code' => '1234567890123456', 'code_display' => '1234-5678-9012-3456', 'balance' => 500)),
		'page' => array('has_more' => true, 'next_cursor' => 'n1'),
	));

	pg_assert_same('…3456', $list['data'][0]['code']);
	pg_assert_false(isset($list['data'][0]['code_display']), 'the printed code is taken out');
	pg_assert_same(500, $list['data'][0]['balance']);
	pg_assert_true($list['has_more']);
	pg_assert_same('n1', $list['next_cursor']);
	pg_assert_false(isset($list['page']));

	$one = ws_ai_reads_answer('gift_cards', array('id' => 1, 'code' => '1234567890123456', 'code_display' => '1234-5678-9012-3456'));

	pg_assert_same('…3456', $one['code'], 'one card too');
	pg_assert_same(array('id' => 2, 'name' => 'Main'), ws_ai_reads_answer('menus', array('id' => 2, 'name' => 'Main')), 'other kinds as the route answers');
}

// A page longer than one tool answer holds is read again with the rows that
// fit, so its cursor goes on after the last row told; a list without pages
// says how many rows it leaves out. Before, the answer was cut in the middle
// of a row and the cursor behind it was lost.
function test_workspace_ai_reads_long_list_goes_on()
{
	$rows = array();

	for ($id = 1; $id <= 50; $id++) {
		$rows[] = array('id' => $id, 'name' => str_repeat('n', 600));
	}

	$asked = array();
	$run = function ($query) use ($rows, &$asked) {
		$asked[] = $query;
		$limit = (int) ($query['limit'] ?? 50);

		return array('status' => 200, 'body' => array('data' => array_slice($rows, 0, $limit), 'page' => array('has_more' => ($limit < 50), 'next_cursor' => ($limit < 50) ? 'after-' . $limit : null)));
	};

	$done = ws_ai_reads_run_fit($run, array('limit' => '50', 'cursor' => 'c0'));
	$answer = array('kind' => 'products', 'read' => ws_ai_reads_answer('products', $done['body']));
	$told = ws_ai_tool_message('c1', $answer)['content'];
	$count = count($answer['read']['data']);

	pg_assert_true(($count > 10) && ($count < 25), 'the rows that fit');
	pg_assert_same(2, count($asked), 'read once more');
	pg_assert_same(array('limit' => (string) $count, 'cursor' => 'c0'), $asked[1], 'from the same place');
	pg_assert_same('after-' . $count, $answer['read']['next_cursor'], 'the cursor of the last row told');
	pg_assert_true($answer['read']['has_more']);
	pg_assert_false(strpos($told, '…[cut]') !== false, 'told whole');

	$asked = array();
	$done = ws_ai_reads_run_fit($run, array());

	pg_assert_same(1, count($asked), 'a list without pages is read once');
	pg_assert_same(50 - count($done['body']['data']) . ' more rows are not shown, as one answer does not hold them: say so, and narrow the read where the kind can be narrowed.', $done['body']['not_shown'], 'and says what it leaves out');

	$asked = array();
	$done = ws_ai_reads_run_fit($run, array('limit' => '5'));

	pg_assert_same(1, count($asked), 'a short page is read once');
	pg_assert_same(5, count($done['body']['data']));
	pg_assert_false(isset($done['body']['not_shown']));

	$failed = array('status' => 403, 'body' => array('error' => array('message' => 'no')));
	pg_assert_same($failed, ws_ai_reads_run_fit(function () use ($failed) {
		return $failed;
	}, array('limit' => '20')), 'a refusal as it is');

	pg_assert_same('has_more', array_keys(ws_ai_reads_answer('products', $run(array('limit' => 1))['body']))[0], 'the cursor stands before the rows');
	pg_assert_same('has_more', array_keys(ws_ai_module_reads_answer($run(array('limit' => 1))['body']))[0], 'in read_module too');

	foreach (array('ai_reads.php' => 'ws_ai_reads_read', 'ai_module_reads.php' => 'ws_ai_module_reads_read') as $file => $function) {
		pg_assert_contains('ws_ai_reads_run_fit(', workspace_ai_reads_source('includes/workspace/' . $file, $function), $function . ' reads what fits');
	}

	foreach (array('ws_ai_module_reads_plan', 'ws_ai_module_reads_memory') as $function) {
		pg_assert_contains('ws_ai_reads_rows_fit(', workspace_ai_reads_source('includes/workspace/ai_module_reads.php', $function), $function . ' says what it leaves out');
	}
}

// Nothing is written: no SQL and no write function in the file.
function test_workspace_ai_reads_writes_nothing()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');

	pg_assert_false((bool) preg_match('/\bdb\(|INSERT |UPDATE |DELETE |ws_change_write/i', $source), 'no write');
}

// A panel request has no calling application (api_current_app()): a handler
// that asks for one has a function that takes the person who asked, and
// read_site binds that person before it reads.
function test_workspace_ai_reads_no_application_needed()
{
	$routes = workspace_ai_reads_routes();
	$given = array();

	foreach (ws_ai_reads_catalogue() as $key => $kind) {
		foreach (array('list', 'get') as $which) {
			if ($kind[$which] === '') {
				continue;
			}

			$handler = (string) $routes[$kind[$which]]['handler'];
			$source = '';
			$for = '';

			foreach (glob(PG_FUNCTIONS_DIR . '/includes/api/resources/*.php') as $file) {
				$source .= workspace_ai_reads_source(substr($file, strlen(PG_FUNCTIONS_DIR) + 1), $handler);
				$for .= workspace_ai_reads_source(substr($file, strlen(PG_FUNCTIONS_DIR) + 1), $handler . '_for');
			}

			pg_assert_true($source !== '', $handler . ' is found');

			if ($for !== '') {
				$given[] = $kind[$which];
				// A folder read's owner comes with the place its answer is read in.
				$owner = (strpos($handler, 'api_folders_') === 0) ? 'api_folders_caller()' : "api_current_app()['owner']";
				pg_assert_contains($handler . '_for(' . $owner, $source, $kind[$which] . ' passes the owner on');
				$source = $for;
			}

			pg_assert_false(strpos($source, 'api_current_app()') !== false, $kind[$which] . ' needs no application');
		}
	}

	pg_assert_same(array('orders.get', 'folders.list', 'folders.get'), $given, 'the kinds that take the person who asked');

	$read = workspace_ai_reads_source('includes/workspace/ai_reads.php', 'ws_ai_reads_read');
	$bound = strpos($read, 'ws_report_ai_route_for($route, $owner, $asker)');

	pg_assert_true(($bound !== false) && ($bound < strpos($read, 'ws_report_ai_route_run(')), 'the person is bound before the first read');
}

// What a read asks of the owner further down is asked of the person it was
// given, whatever file the helper is in.
function test_workspace_ai_reads_order_passes_the_person_on()
{
	$order = workspace_ai_reads_source('includes/api/resources/orders.php', 'api_orders_get_for');
	$full = workspace_ai_reads_source('includes/api/resources/orders.php', 'api_order_full');

	pg_assert_contains('api_order_full((int)$params[\'id\'], $owner)', $order, 'the order is read with the person');
	pg_assert_contains('pg_order_made_forms_api($id, api_reads_for($owner)', $full, 'and so are its forms');
	pg_assert_false(strpos($full, 'api_current_app()') !== false, 'no application is asked');
}
