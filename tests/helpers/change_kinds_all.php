<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Prints every kind of ws_change_types() with its fields, as a site has them
 * that runs every module and took every upgrade. The functions that make the
 * catalogue are read from their source and run in a namespace of their own,
 * where each probe of a table or a column says it is there, so the catalogue
 * is the product's and not a copy of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', '1');

foreach (array('PG_TEST_RUNNER', 'PG_INIT_LOADED', 'PG_API_ENTRY', 'PG_API_PANEL', 'WORKSPACE_ENABLED', 'ECOMMERCE', 'CALENDARS', 'ERP_ENABLED') as $name) {
	define($name, true);
}

class db
{
	public static $con = null;
}

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
require_once(__DIR__ . '/source_reader.php');

// Loaded with the firewall on a site; asked for by name.
if (!function_exists('waf_table_has_column')) {
	function waf_table_has_column()
	{
		return true;
	}
}

$waiting = array('ws_change_types');

if (($argv[1] ?? '') === 'enums') {
	$waiting[] = 'ws_change_show';
}

$code = '';
$done = array();

while ($waiting) {
	$function = array_pop($waiting);

	if (isset($done[$function])) {
		continue;
	}

	$done[$function] = true;

	// A probe says yes; the few that answer with a list say what a site with
	// everything answers.
	if ($function === 'ws_assist_tr_languages') {
		$code .= "function ws_assist_tr_languages() { return array('de' => 'Deutsch'); }\n";
		continue;
	}

	if (preg_match('/_not_ready$/', $function)) {
		$code .= 'function ' . $function . "() { return array(); }\n";
		continue;
	}

	if (preg_match('/_ready$|^waf_table_has_column$|^pg_schema_has$/', $function)) {
		$code .= 'function ' . $function . "() { return true; }\n";
		continue;
	}

	$source = pg_test_function_source($function);
	$code .= $source . "\n";

	foreach (token_get_all('<?php ' . $source) as $token) {
		// What the catalogue is made of: the kinds, their fields and the
		// probes. Every other function is called as it is.
		if (is_array($token) && ($token[0] === T_STRING) && function_exists($token[1])
			&& preg_match('/_ready$|^waf_table_has_column$|^pg_schema_has$|_(kinds|types|types_offered|fields|offered|languages|marked)$/', $token[1])) {
			$waiting[] = $token[1];
		}
	}
}

eval('namespace PgTestEveryKind; ' . $code);

$out = array();

// With the argument "enums": each word an enum field may hold and the word it
// is shown by.
if (($argv[1] ?? '') === 'enums') {
	foreach (PgTestEveryKind\ws_change_types() as $kind => $entry) {
		foreach (array('fields', 'create', 'update', 'members', 'ship') as $group) {
			foreach ((array) ($entry[$group] ?? array()) as $name => $field) {
				foreach (((string) $field[0] === 'enum') ? (array) $field[1] : array() as $value) {
					$out[$kind . '.' . $name][(string) $value] = PgTestEveryKind\ws_change_show($kind, $name, $value);
				}
			}
		}
	}

	exit(json_encode($out));
}

foreach (PgTestEveryKind\ws_change_types() as $kind => $entry) {
	$fields = array();

	foreach (array('fields', 'create', 'update', 'members', 'ship') as $group) {
		foreach ((array) ($entry[$group] ?? array()) as $name => $field) {
			$fields[$name] = array((string) $field[0], is_scalar($field[1]) ? $field[1] : '', '', (string) ($field[3] ?? ''));
		}
	}

	$out[$kind] = array('tag' => (string) $entry['tag'], 'fields' => $fields) + array_intersect_key($entry, array('scope' => 1, 'actions' => 1));
}

echo json_encode($out);
