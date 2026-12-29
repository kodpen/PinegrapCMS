<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Helper of tests/api_answer_declared_test.php: trims one record with
 * ?fields= as the API does and prints the JSON. In a process of its own, as
 * other tests declare stand-ins for functions of includes/api/response.php.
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

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');

api_current_route(array('id' => 'meta.read', 'returns' => 'Meta'));

foreach (array('nosuch', 'name', 'name,nosuch') as $fields) {
	$_GET['fields'] = $fields;
	echo $fields . ' ' . json_encode(api_response_fields(array('name' => 'Shop', 'version' => '1'))) . "\n";
}

$_GET['fields'] = 'nosuch';
echo 'empty ' . json_encode(api_response_fields(array())) . "\n";
