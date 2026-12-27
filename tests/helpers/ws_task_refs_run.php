<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads a task write whose second linked record has an id given as JSON
 * (ws_api_task_input()), once for each argument, and prints READ or the
 * refusal.
 *
 * Not a test file: tests/workspace_api_ids_whole_test.php runs it as a process
 * of its own, because it
 * stands in for api_fail_validation(), which ends the request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_TEST_RUNNER', true);
define('PG_API_ENTRY', true);
define('PG_API_PANEL', true);

$repository = dirname(dirname(__DIR__));

require_once($repository . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

function api_fail_validation($message, $field = null)
{
	throw new Exception('REFUSED ' . $field . ': ' . $message);
}

foreach (array_slice($argv, 1) as $id) {
	try {
		ws_api_task_input(array('refs' => array(
			array('type' => 'order', 'id' => 1),
			array('type' => 'product', 'id' => json_decode($id, true)),
		)));
		echo $id . ' READ' . "\n";
	} catch (Exception $e) {
		echo $id . ' ' . $e->getMessage() . "\n";
	}
}
