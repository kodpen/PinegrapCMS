<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the makes of the API (includes/erp/api_makes.php): the four
 * routes, the lines read, the parameter a refusal names, the two events and
 * the make's kinds in the stock moves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once dirname(__DIR__) . '/pinegrap/includes/erp/bootstrap.php';
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/webhook_payloads.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function erp_makes_api_test_routes()
{
	return array_column(erp_api_routes(), null, 'id');
}

function test_erp_makes_api_routes()
{
	$routes = erp_makes_api_test_routes();
	$scopes = array();

	foreach (array('list', 'get', 'create', 'cancel') as $name) {
		pg_assert_true(isset($routes['erp.makes.' . $name]), 'erp.makes.' . $name . ' is a route');
		$scopes[$name] = $routes['erp.makes.' . $name]['scope'] ?? '';
	}

	pg_assert_same(array('list' => 'erp:read', 'get' => 'erp:read', 'create' => 'erp:write', 'cancel' => 'erp:write'), $scopes);
	pg_assert_true(!empty($routes['erp.makes.create']['dry_run']) && !empty($routes['erp.makes.cancel']['dry_run']), 'both writes can be tried');
}

function test_erp_makes_api_refusal_names_the_line()
{
	$input = array('out' => array(array('product_id' => 88, 'quantity' => 3), array('product_id' => 89, 'quantity' => 1)), 'in' => array(array('product_id' => 91, 'quantity' => 10)));
	$name = function ($field, $product_id) use ($input) {
		return erp_api_make_refused_field(array('field' => $field, 'product_id' => $product_id), $input);
	};

	pg_assert_same('used[1]', $name('out', 89));
	pg_assert_same('made[0]', $name('in', 91));
	pg_assert_same('made', $name('in', 0), 'a side left empty');
	pg_assert_same('make_date', $name('make_date', 0));
}

function test_erp_makes_api_reads_lines()
{
	pg_assert_same(array(array('product_id' => 88, 'quantity' => 1.5)), array_map(function ($line) {
		return array('product_id' => $line['product_id'], 'quantity' => (float) $line['quantity']);
	}, erp_api_make_lines_in(array(array('product_id' => 88, 'quantity' => 1.5)), 'used')));
}

// The body of an event is documented as it is sent.
function test_erp_makes_events_are_listed_and_documented()
{
	$listed = erp_webhook_events();
	$payloads = erp_webhook_event_payloads();
	$sent = pg_test_function_source('erp_event_make');

	foreach (array('erp.make.created' => 'done', 'erp.make.cancelled' => 'cancelled') as $event => $status) {
		pg_assert_true(isset($listed[$event]) || in_array($event, $listed, true), $event . ' can be subscribed to');

		$sample = $payloads[$event]['sample'] ?? ($payloads[$event]['example'] ?? array());
		pg_assert_same($status, $sample['status'] ?? null, $event . ' has a sample');

		foreach (array_merge(array_keys($sample), array_keys($sample['used'][0] ?? array())) as $key) {
			pg_assert_contains("'" . $key . "'", $sent, $event . ' sends ' . $key);
		}
	}
}

function test_erp_makes_kinds_are_in_the_stock_moves()
{
	$kinds = array_column(erp_makes_api_test_routes()['erp.stock.moves']['params'], 'values', 'name')['kind'] ?? array();
	pg_assert_same(array(), array_values(array_diff(array('make_out', 'make_in', 'make_undo'), $kinds)), 'the list is narrowed to each of them');

	$row = array_fill_keys(array('id', 'doc_date', 'product_id', 'product_sku', 'product_name', 'kind', 'direction', 'quantity', 'unit_cost', 'cost_total', 'stock_wanted', 'stock_applied', 'stock_after', 'invoice_id', 'reverses_id', 'created_at'), '0');
	pg_assert_same(12, erp_api_stock_move_present($row, 12)['make_id'] ?? null);
	pg_assert_same(0, erp_api_stock_move_present($row)['make_id'], 'a document\'s move');
}
