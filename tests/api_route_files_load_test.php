<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Site API call loads the file of the route it names (api_route_files()),
 * not every file of includes/api/resources/. So each route has to have its
 * file listed, and whoever else names a function of such a file loads it
 * before that line: a missing line would be an undefined function, or, behind
 * function_exists(), a check that is not made.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/file_loads.php';

function api_route_files_load_test_run($route = '')
{
	static $results = array();

	if (!isset($results[$route])) {
		$output = function_exists('shell_exec') ? (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 '
			. escapeshellarg(__DIR__ . '/helpers/api_route_files_run.php') . (($route !== '') ? ' ' . escapeshellarg($route) : '') . ' 2>&1') : '';
		$marker = strrpos($output, '@@RESULT@@');
		$decoded = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
		$results[$route] = is_array($decoded) ? $decoded : array('error' => substr($output, 0, 2000));
	}

	return $results[$route];
}

// What the files of resources/ load and the general loads do not.
function api_route_files_load_test_apart()
{
	$apart = array();

	foreach (glob(dirname(__DIR__) . '/pinegrap/includes/api/resources/*.php') as $path) {
		$apart += file_loads_reach('includes/api/resources/' . basename($path));
	}

	return array_diff_key($apart, file_loads_reach('includes/api/bootstrap.php'), file_loads_reach('functions.php'));
}

function test_every_routes_file_is_listed()
{
	$result = api_route_files_load_test_run();

	pg_assert_same('', $result['error'] ?? '', 'the helper answered');
	pg_assert_true(($result['routes'] ?? 0) > 900, 'every route table is read: ' . ($result['routes'] ?? 0));
	pg_assert_same(array(), $result['missing'] ?? null, 'the listed file reaches every function a route names');
	pg_assert_same(array(), $result['unused'] ?? null, 'every line of the list has a route');
}

function test_a_call_loads_the_files_of_its_route_alone()
{
	$orders = api_route_files_load_test_run('orders.list');
	$loaded = $orders['loaded'] ?? array();

	pg_assert_true($orders['callable'] ?? false);
	pg_assert_true(in_array('resources/orders.php', $loaded, true), implode(' ', $loaded));

	foreach (array('design', 'design_bundles', 'store', 'pages', 'files', 'bookings', 'offers_create') as $name) {
		pg_assert_false(in_array('resources/' . $name . '.php', $loaded, true), $name . '.php is not loaded for orders.list');
	}
}

// Each file of the list in a process of its own, as a call has it: nothing
// another route loaded is there.
function test_each_file_alone_has_its_routes_functions()
{
	$files = array_values(array_unique(array_values(api_route_files_load_test_run()['files'] ?? array())));
	$files = array_values(array_diff($files, array('')));
	$total = 0;
	$wrong = array();

	foreach (array_chunk($files, 8) as $chunk) {
		$running = array();

		foreach ($chunk as $file) {
			$running[$file] = popen(escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 '
				. escapeshellarg(__DIR__ . '/helpers/api_route_file_alone_run.php') . ' ' . escapeshellarg($file) . ' 2>&1', 'r');
		}

		foreach ($running as $file => $pipe) {
			$output = (string) stream_get_contents($pipe);
			pclose($pipe);
			$marker = strrpos($output, '@@RESULT@@');
			$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

			if (!is_array($result) || $result['missing'] || ($result['routes'] === 0) || ($result['all'] > 40)) {
				$wrong[] = $file . ': ' . (is_array($result) ? json_encode($result) : substr($output, 0, 500));
			}

			$total += $result['routes'] ?? 0;
		}
	}

	pg_assert_same(array(), $wrong, 'every route finds its functions in a fresh process');
	pg_assert_true($total > 400, 'routes tried: ' . $total);
}

function test_what_names_a_resources_function_loads_it_first()
{
	$apart = api_route_files_load_test_apart();

	pg_assert_true(count($apart) > 140, 'the files apart are found: ' . count($apart));

	foreach (array('design', 'orders', 'products', 'store', 'files', 'pages', 'users', 'webhooks', 'order_payment_refund') as $name) {
		pg_assert_true(isset($apart['includes/api/resources/' . $name . '.php']), $name . '.php is not in the general load');
	}

	// Where the file is there by a way a reading of the lines does not follow.
	$known = array(
		// A row's functions are loaded by its route (the test above), the
		// document's by api_openapi_load_declarations().
		'includes/api/schema.php api_schema()',
		'includes/api/storefront.php api_storefront_routes()',
		'includes/api/openapi.php api_openapi_objects()',
		'includes/workspace/api_agent_requests.php ws_agent_request_api_routes()',
		// Loaded under the same condition, further up.
		'get_page_content.php get_page_content()',
		'includes/workspace/ai_design_part_kinds.php ws_ai_dp_prepare()',
		// Loaded by the only caller.
		'includes/api/console_view.php api_console_event_example()',
		'includes/translate/engine_google.php pg_tr_google_request()',
		'includes/workspace/ai_agenda_kinds.php ws_ai_agenda_services()',
		'includes/workspace/ai_agenda_kinds.php ws_ai_agenda_booking_create_refusal()',
		'includes/fn/system_status.php pg_system_status_webhook_row()',
		'includes/fn/accounting_sync.php pg_accounting_sync_after_attempt()',
		'includes/fn/ad_conversions.php pg_ad_conversion_after_attempt()',
		'includes/fn/notify_channels.php pg_notify_deliver()',
		'includes/fn/supplier_feed_drafts.php pg_supplier_feed_picture_fetch()',
		'includes/fn/update.php pg_curl_run()',
		'import_products_f.php pg_products_import_picture_row()',
		'import_products_f.php pg_products_import_picture_after()',
		'includes/fn/privacy_imports.php pg_import_item_erased()',
		'includes/fn/privacy_imports.php pg_privacy_import_paths()',
		// Loads them through a list of names, or behind a check of its own.
		'includes/fn/supplier_feed_drafts.php pg_supplier_feed_draft_writers()',
		'includes/fn/supplier_feed_sync.php pg_supplier_feed_writers()',
		'includes/fn/supplier_feed_sync.php pg_supplier_feed_item_write()',
		'includes/fn/supplier_feed_choice.php pg_supplier_feed_reprice_feed()',
		'includes/fn/system_status.php get_system_status_checks()',
		// An API call loads files.php (api_forms_files_load()); the panel's
		// reader of a form does without.
		'includes/api/resources/forms.php api_form_field_upload()',
		'includes/api/resources/forms.php api_form_upload_file_refusal()',
		// Names in a list; whoever calls one loads the file before.
		'includes/fn/privacy.php pg_privacy_erase_tables()',
		'includes/fn/privacy_inventory.php pg_privacy_inventory()',
		// Names in a list; the file stands beside each.
		'includes/fn/list_table.php pg_list_table_definitions()',
		'includes/workspace/assistant_windows.php ws_assistant_window_starters()',
		// A step of the assistant's job, which has the Studio's files when the
		// request is a design's (ws_design_ai()).
		'includes/workspace/ai.php ws_ai_save()',
		'includes/workspace/ai_files.php ws_ai_file_parts_flush()',
		// The room of the context window is said where the Studio's files are.
		'includes/workspace/assistant_talk_told.php ws_talk_context()',
	);
	// A route loads its file by the name in the list, with nothing beside it.
	$alone = array();

	foreach (glob(dirname(__DIR__) . '/pinegrap/includes/api/resources/*.php') as $path) {
		$alone['includes/api/resources/' . basename($path)] = true;
	}

	list($seen, $missing) = file_loads_missing($apart, array(), array(), $alone);
	$left = array_values(array_filter($missing, function ($line) use ($known) {
		// The import's files are loaded by importers.php, the connectors by base.php.
		return !in_array(substr($line, 0, (int) strpos($line, ' names ')), $known, true)
			&& !preg_match('~^includes/(?:import|api/outbound/connectors)/~', $line);
	}));

	pg_assert_true($seen > 1500, 'the callers are found: ' . $seen);
	pg_assert_same(array(), $left, 'every caller loads the file before it names it');
}

// The list of a route table names functions as strings alone.
function test_the_route_table_calls_no_resources_function()
{
	$named = api_route_files_load_test_run()['named'] ?? array();
	list(, $missing) = file_loads_missing(api_route_files_load_test_apart());
	$left = array();

	foreach ($missing as $line) {
		if (preg_match('~^includes/api/(?:schema\.php api_schema|storefront\.php api_storefront_routes)\(\) names (\S+)~', $line, $match) && !isset($named[$match[1]])) {
			$left[] = $match[1];
		}
	}

	pg_assert_same(array(), $left, 'names in the table that are no row\'s own');
}

function test_a_route_id_finds_its_file()
{
	if (!function_exists('api_route_file')) {
		defined('PG_API_PANEL') || define('PG_API_PANEL', true);
		require_once dirname(__DIR__) . '/pinegrap/includes/api/route_files.php';
	}

	pg_assert_same('orders', api_route_file('orders.list'));
	pg_assert_same('orders_create', api_route_file('orders.create'));
	pg_assert_same('order_proofs', api_route_file('orders.proofs.add'));
	pg_assert_same('customer_credit', api_route_file('customers.credit'));
	pg_assert_same('batch', api_route_file('batch'));
	pg_assert_same('', api_route_file('tasks.list'), 'a module loads its own files');
	pg_assert_same('', api_route_file(''));
}
