<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The proofs of a shopper's own order over the storefront API: whose they are
 * comes from the token, the answers have the documented keys and hold nothing
 * of the staff, the answer goes the way of the website's page, and refusals
 * name the fields as the caller sent them.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_proofs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

/** What the stories of the storefront API left (tests/helpers/order_proofs_buyer_run.php). */
function _storefront_proofs_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_proofs_buyer_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true)['api'] : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_storefront_proof_routes_take_the_shopper_from_the_token()
{
	$routes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'storefront.customer.proofs.') === 0) {
			$routes[substr($route['id'], 27)] = $route;
			pg_assert_same(array(true, false, 'storefront:customer'), array($route['customer_token'], $route['mcp'], $route['scope']), $route['id']);
			pg_assert_true(is_callable($route['handler']), $route['handler']);
			pg_assert_same(array('number', 'id'), array_slice(array_column($route['params'], 'name'), 0, 2), $route['id'] . ' names the order and the version, and no person');
		}
	}

	pg_assert_same(array('file', 'answer'), array_keys($routes), 'no route changes or removes a version');
	pg_assert_same(array('GET', true), array($routes['file']['method'], $routes['file']['binary']));
	pg_assert_same(array('POST', true), array($routes['answer']['method'], $routes['answer']['dry_run']));

	$params = array_column($routes['answer']['params'], null, 'name');
	pg_assert_same(array('approved', 'changes'), $params['answer']['values']);
	pg_assert_same(array(true, PG_ORDER_PROOF_NAME_MAX), array($params['name']['required'], $params['name']['max_length']));
	pg_assert_same(array(false, PG_ORDER_PROOF_TEXT_MAX), array(!empty($params['note']['required']), $params['note']['max_length']));
}

function test_storefront_proofs_need_a_shop_that_is_on()
{
	$body = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	preg_match('/if \(\$store_is_on && \$manages_commerce\) \{(.*?)\n\t\}\n/s', $body, $on);
	preg_match('/if \(!\$store_is_on && \$manages_commerce\) \{(.*?)\n\t\}\n/s', $body, $off);

	pg_assert_contains("'storefront:customer'", $on[1]);
	pg_assert_false(strpos($off[1], 'storefront') !== false, 'a shop switched off keeps none of them');
}

function test_storefront_proofs_of_the_order_have_the_documented_keys()
{
	$run = _storefront_proofs_run();
	$objects = api_openapi_objects();
	pg_assert_same(array('api_storefront_order_proof_schema', 'api_storefront_proof_schema'), array($objects['StorefrontOrderProof'], $objects['StorefrontProof']));
	pg_assert_same('StorefrontOrderProof?', api_storefront_order_schema()['items'][0]['proof']);

	pg_assert_same(array(201, 202), array_keys($run['waiting']), 'a line no proof is asked for is not there');
	$line = $run['waiting'][201];
	pg_assert_same(array_keys(api_storefront_order_proof_schema()), array_keys($line));
	pg_assert_same(array_keys(api_storefront_proof_schema()), array_keys($line['versions'][0]));
	pg_assert_same(array_keys(api_storefront_proof_file_schema()), array_keys($line['versions'][0]['file']));

	pg_assert_same(array('sent', 'Waiting for proof approval', true), array($line['state'], $line['state_label'], $line['waits']));
	pg_assert_same(array(
		'id' => $run['ids'][0], 'version' => 1, 'newest' => true, 'status' => 'sent', 'status_label' => 'Waiting for proof approval',
		'file' => array('name' => 'ring one.png', 'url' => 'https://shop.example.test/pinegrap/integration.php/storefront/customer/orders/2020/proofs/' . $run['ids'][0] . '/file'),
		'note' => 'Look', 'sent_at' => '2026-06-15T12:00:00Z', 'sent_at_unix' => 1781524800, 'answered_by' => null, 'answer_name' => '', 'answer_note' => '',
		'answered_at' => null, 'answered_at_unix' => 0, 'can_answer' => true,
	), $line['versions'][0]);
	pg_assert_same(array('to_send', true, array()), array($run['waiting'][202]['state'], $run['waiting'][202]['waits'], $run['waiting'][202]['versions']));
	pg_assert_same(false, $run['cancelled'], 'a cancelled order takes no answer');
}

function test_storefront_proofs_name_nobody_of_the_staff()
{
	$line = _storefront_proofs_run()['staff'];

	pg_assert_same(array('approved', 'staff', '', 'By phone', '2026-06-15T12:00:05Z'),
		array($line['state'], $line['versions'][0]['answered_by'], $line['versions'][0]['answer_name'], $line['versions'][0]['answer_note'], $line['versions'][0]['answered_at']), 'the words the page shows, without the name');
	pg_assert_false(strpos(json_encode($line), 'Staff Name') !== false);
	pg_assert_same(0, preg_match('/token|sent_by|file_id|line_id/', json_encode($line)));
}

function test_storefront_proof_file_is_the_accounts_download()
{
	$run = _storefront_proofs_run();

	pg_assert_same(array(200, '/files/ring one.png', 'ring one.png', false), $run['file'][0], 'never shown in place');
	pg_assert_same(array(array(1, array('id' => 9))), $run['file'][1], 'the question every file door asks, for the shopper');
	pg_assert_same(array_fill(0, 2, array(404, 'not_found', null, 'Proof')), $run['closed file'], 'who may not open the file does not answer it either');
	pg_assert_same(array(404, 'not_found'), array_slice($run['gone'][0], 0, 2));
}

function test_storefront_proofs_of_somebody_else_read_as_none()
{
	$calls = _storefront_proofs_run()['not theirs'];
	$order = array(404, 'not_found', null, 'Order');
	$proof = array(404, 'not_found', null, 'Proof');

	pg_assert_same(array($order, $proof, $order, $order, $proof, $order, $order, $proof, $order), $calls,
		'another account, another order\'s version under the own number, a foreign order, one that is not there, a version that is not there, nobody; then the answers');
}

function test_storefront_proof_answer_refusals()
{
	$run = _storefront_proofs_run();
	$codes = function (array $call) { return array_slice($call, 0, 3); };

	pg_assert_same(array(array(422, 'validation_failed', 'name'), array(422, 'validation_failed', 'note'), array(422, 'validation_failed', 'note')), array_map($codes, $run['fields']));
	pg_assert_same(array(409, 'proof_file_gone', null), $codes($run['gone'][1]), 'nobody approves what they cannot see');
	pg_assert_same(array(409, 'proof_answered', null), $codes($run['answered']));
	pg_assert_same(array(409, 'proof_changed', null), $codes($run['newer'][0]));
	pg_assert_same(array('sent', array('sent', 'replaced'), array(true, false)), array_slice($run['newer'], 1));
	pg_assert_same(array(409, 'proof_answered_often', null), $codes($run['often']));
	pg_assert_same(array(409, 'order_cancelled', null), $codes($run['order cancelled']));
}

function test_storefront_proof_answer_is_the_pages()
{
	$run = _storefront_proofs_run();

	pg_assert_same(array('dry', 'updated', array('id' => $run['ids'][0], 'version' => 1, 'status' => 'changes')), $run['dry'][0]);
	pg_assert_same('name', $run['dry'][1], 'a rehearsal is refused as the call would be');
	pg_assert_same(array('sent', array()), $run['untouched'], 'and writes and mails nothing');

	list($first, $again, $rehearsed, $mailed, $told) = $run['changes'];
	pg_assert_same(array(200, 'changes', 'buyer', 'Ada', 'Bigger', false), array($first[0], $first[1]['status'], $first[1]['answered_by'], $first[1]['answer_name'], $first[1]['answer_note'], $first[1]['can_answer']));
	pg_assert_same(array(200, 200), array($again, $rehearsed), 'the same answer again is no fault');
	pg_assert_same(array('orders@example.test', 'engraver@example.test'), $mailed, 'each address of the shop is mailed once');
	pg_assert_same(array('order.proof.changes_requested'), $told, 'and the event announced once');

	pg_assert_same(array(200, 'approved', 2, array('order.proof.approved'), false),
		array($run['approved'][0][0], $run['approved'][0][1]['status'], $run['approved'][1], $run['approved'][2], $run['approved'][3]));
}

function test_storefront_proofs_read_as_often_for_fifty_lines()
{
	list($few, $lines, $many) = _storefront_proofs_run()['queries'];

	pg_assert_same(52, $lines);
	pg_assert_same($few, $many, 'the queries do not grow with the lines');
}
