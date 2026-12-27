<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds the whole OpenAPI description and prints, as JSON, what PHP said
 * while it was built and every reference to a schema the description does not
 * hold. Run by tests/api_openapi_whole_test.php as a process of its own,
 * since a module is switched on by a constant:
 *
 *   modules   the ERP, the Workspace and the translations are there
 *   alone     they are off, and flows, mail and data tables bring their own
 *             routes (api_modules())
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

$alone = (isset($argv[1]) && ($argv[1] === 'alone'));

foreach (array_merge(
	array('PG_INIT_LOADED', 'PG_API_PANEL', 'ECOMMERCE', 'CALENDARS'),
	$alone ? array() : array('ERP_ENABLED', 'WORKSPACE_ENABLED')
) as $name) {
	define($name, true);
}

class db
{
	public static $con = null;
}

// A site with no OAuth application: the document asks for it in the database.
function pg_oauth_app()
{
	return null;
}

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/modules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

$said = array();

set_error_handler(function ($severity, $message, $file, $line) use (&$said) {
	$said[] = $message . ' (' . basename($file) . ':' . $line . ')';

	return true;
});

$document = api_openapi_build();
$schemas = $document['components']['schemas'];
$places = array();

foreach ($document['paths'] as $path => $operations) {
	foreach ($operations as $method => $operation) {
		$places[$method . ' ' . $path] = $operation;
	}
}

// Switching these on asks the database, and there is none here: their routes
// and objects are described beside the others.
$beside = $alone
	? array('ws_flows_alone_' => 'workspace/api_flows_alone.php', 'ws_mail_alone_' => 'workspace/api_mail_alone.php', 'ws_data_alone_' => 'workspace/api_data_alone.php')
	: array('translate_' => 'translate/api.php');

foreach ($beside as $prefix => $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/' . $file);

	foreach (call_user_func($prefix . 'openapi_objects') as $name => $declare) {
		if (function_exists($declare)) {
			$schemas[$name] = api_openapi_type_spec(call_user_func($declare));
		}
	}

	foreach (call_user_func($prefix . 'api_routes') as $route) {
		$places[$route['id']] = api_openapi_responses($route);
	}
}

foreach ($schemas as $name => $schema) {
	$places['schema ' . $name] = $schema;
}

$missing = array();
$references = 0;

foreach ($places as $place => $described) {
	array_walk_recursive($described, function ($value, $key) use ($place, $schemas, &$missing, &$references) {
		if ($key !== '$ref') {
			return;
		}

		$references++;

		if ((strpos($value, '#/components/schemas/') !== 0) || !isset($schemas[substr($value, 21)])) {
			$missing[] = $place . ': ' . $value;
		}
	});
}

$screens = isset($document['paths']['/workspace/screens']['get']) ? $document['paths']['/workspace/screens']['get'] : null;

echo '@@RESULT@@' . json_encode(array(
	'places'     => count($places),
	'references' => $references,
	'said'       => $said,
	'missing'    => $missing,
	'screens'    => ($screens === null) ? null : $screens['responses']['200']['content']['application/json']['schema'],
));
