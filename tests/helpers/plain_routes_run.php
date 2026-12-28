<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One process of tests/report_ai_plain_routes_test.php: for each read an
 * assistant makes in the panel's request (read_site, read_module,
 * read_report), the way from the function it is run with to a function that
 * asks for the calling application, '' where there is none. Read from the
 * source: every function a function names in a call, whatever the condition.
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

define('PG_TEST_RUNNER', true);
define('ECOMMERCE', true);
define('ERP_ENABLED', true);
define('WORKSPACE_ENABLED', true);

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');

define('PG_API_ENTRY', true);
define('PG_INIT_LOADED', true);

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

ws_report_ai_api_load();

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/api.php');

// Functions the way does not go through: they answer or end the request, or
// write a line or a notice for others, and hand nothing back to the read. The
// last is given its person, with the place, by whoever calls it.
$apart = array('api_send', 'api_fail', 'output_error', 'log_activity', 'create_notification', 'pg_folder_rooms_told');

// function name => the functions it calls, in lower case.
function plain_routes_run_calls()
{
	$calls = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $path) {
		$at = str_replace('\\', '/', substr((string) $path, strlen(PG_FUNCTIONS_DIR)));

		if ((substr($at, -4) !== '.php') || preg_match('#^/(data|assets)/|/(local|lib)/#', $at)) {
			continue;
		}

		// White space and comments left out, so the next piece is the next word.
		$pieces = array_values(array_filter(token_get_all((string) file_get_contents((string) $path)), function ($piece) {
			return !is_array($piece) || !in_array($piece[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
		}));
		$depth = 0;
		$in = null;
		$from = 0;

		foreach ($pieces as $index => $piece) {
			$word = is_array($piece) ? $piece[1] : $piece;

			if (($word === '{') || (is_array($piece) && in_array($piece[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
				$depth++;
			} elseif ($piece === '}') {
				$in = (--$depth === $from) ? null : $in;
			} elseif (($in === null) && is_array($piece) && ($piece[0] === T_FUNCTION)) {
				$name = $pieces[$index + 1];
				$name = ((is_array($name) ? $name[1] : $name) === '&') ? $pieces[$index + 2] : $name;

				if (is_array($name) && ($name[0] === T_STRING)) {
					$in = strtolower($name[1]);
					$from = $depth;
					$calls += array($in => array());
				}
			} elseif (($in !== null) && is_array($piece) && ($piece[0] === T_STRING) && (($pieces[$index + 1] ?? '') === '(')
				&& !in_array(is_array($pieces[$index - 1]) ? $pieces[$index - 1][0] : 0, array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, T_FUNCTION), true)) {
				$calls[$in][strtolower($word)] = true;
			}
		}
	}

	return $calls;
}

// The shortest way from a function to one that asks for the application.
function plain_routes_run_way($calls, $start, $apart)
{
	$before = array($start => '');
	$next = array($start);

	while ($next) {
		$name = array_shift($next);

		if (in_array($name, array('api_current_app', 'api_current_device'), true)) {
			for ($way = array(); $name !== ''; $name = $before[$name]) {
				array_unshift($way, $name);
			}

			return implode(' > ', $way);
		}

		foreach (in_array($name, $apart, true) ? array() : array_keys($calls[$name] ?? array()) as $called) {
			if (!isset($before[$called])) {
				$before[$called] = $name;
				$next[] = $called;
			}
		}
	}

	return '';
}

$calls = plain_routes_run_calls();
$routes = array_column(array_merge(api_all_routes(), erp_api_routes(), translate_api_routes()), 'handler', 'id');
$result = array('functions' => count($calls), 'plain' => array(), 'folders' => array(),
	'control' => plain_routes_run_way($calls, 'api_folders_list', $apart));

foreach (ws_report_ai_plain_routes() as $id) {
	$result['plain'][$id] = isset($routes[$id], $calls[strtolower($routes[$id])]) ? plain_routes_run_way($calls, strtolower($routes[$id]), $apart) : 'no handler';
}

foreach (array('api_folders_list_for', 'api_folders_get_for') as $name) {
	$result['folders'][$name] = isset($calls[$name]) ? plain_routes_run_way($calls, $name, $apart) : 'no function';
}

echo '@@RESULT@@' . json_encode($result);
