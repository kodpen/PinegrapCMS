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

if (($argv[1] ?? '') === 'guides') {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');
	array_push($waiting, 'ws_ai_changes_guide', 'ws_ai_change_tool_guide', 'ws_ai_change_kinds_allowed', 'ws_ai_change_kinds_rules', 'ws_ai_change_kinds_start');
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

// With the argument "guides": what propose_change says to a person who may
// change every kind. "plain" is the whole guide of the same kinds without
// their area and hint, "short" the tool's text with no kind told, "every" the
// same for a request that names each kind, "told" the rules of each kind,
// "allowed" the kinds of a person's request, "starts" what a line starts with.
if (($argv[1] ?? '') === 'guides') {
	$code = str_replace('function ws_change_types(', 'function ws_change_types_whole(', $code)
		. "function ws_change_types(\$plain = null) {
			static \$off = false;
			\$off = (\$plain === null) ? \$off : \$plain;
			return array_map(function (\$type) use (\$off) {
				return \$off ? array_diff_key(\$type, array('area' => 1, 'hint' => 1)) : \$type;
			}, ws_change_types_whole());
		}
		function ws_change_allowed() { return true; }
		function ws_ai_variant_attributes_guide() { return 'The shop\\'s attributes: Colour (attribute_id 1; option_id: Red 1, Blue 2, Green 3, Black 4); Size (attribute_id 2; option_id: S 5, M 6, L 7, XL 8)'; }";
	eval('namespace PgTestEveryKind; ' . $code);

	$asker = array('id' => 3);
	$out = array('kinds' => array(), 'told' => array(), 'whole' => PgTestEveryKind\ws_ai_changes_guide($asker, 5), 'short' => PgTestEveryKind\ws_ai_change_tool_guide($asker, 5, false, array()));

	$words = str_replace('_', ' ', implode(' ', array_keys(PgTestEveryKind\ws_ai_change_kinds_allowed($asker, 5))));
	$out['every'] = PgTestEveryKind\ws_ai_change_tool_guide($asker, 5, false, PgTestEveryKind\ws_ai_change_kinds_start(array('channel_id' => 5), $asker, $words, '', ''));

	$out['allowed'] = array_keys(PgTestEveryKind\ws_ai_change_kinds_allowed($asker, 5));

	// What a request starts with, in a channel and in the person's own talk.
	foreach (array('channel' => 5, 'talk' => 0) as $where => $channel_id) {
		foreach (array('Yeni ürün ekle: PG-TEST-CAY, barkodu 8690000000012, içeriği 250 g', 'Şu ürünü ekle: PG-TEST-CAY, barkodu 8690000000012, içeriği 250 g',
			'Add a new product: PG-TEST-TEA, barcode 8690000000012, content 250 g', 'Yeni kayıt ekle', 'Onu cumaya al') as $line) {
			$out['starts'][$where][$line] = PgTestEveryKind\ws_ai_change_kinds_start(array('channel_id' => $channel_id), $asker, $line, $line, '');
		}
	}

	foreach (PgTestEveryKind\ws_change_types() as $kind => $entry) {
		$out['kinds'][$kind] = array_intersect_key($entry, array('label' => 1, 'actions' => 1, 'area' => 1, 'hint' => 1, 'required' => 1, 'words' => 1));
		$out['told'][$kind] = PgTestEveryKind\ws_ai_changes_guide($asker, 5, array($kind), true);
		$out['start'][$kind] = PgTestEveryKind\ws_ai_change_kinds_rules($asker, 5, array($kind), false, true);
	}

	PgTestEveryKind\ws_change_types(true);
	$out['plain'] = PgTestEveryKind\ws_ai_changes_guide($asker, 5);

	exit(json_encode($out));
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

	// The fields only one action of the kind takes ("refund": its amount).
	$own = array();

	foreach (array_diff_key($entry, array_flip(array('fields', 'create', 'update', 'members', 'ship'))) as $group) {
		foreach (is_array($group) ? $group : array() as $name => $field) {
			if (is_string($name) && is_array($field) && is_string($field[0] ?? null) && (count($field) === 4)) {
				$own[$name] = array($field[0], '', '', (string) $field[3]);
			}
		}
	}

	$out[$kind] = array('tag' => (string) $entry['tag'], 'fields' => $fields, 'own' => $own) + array_intersect_key($entry, array('scope' => 1, 'actions' => 1));
}

echo json_encode($out);
