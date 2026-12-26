<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a store in the country of the first argument is asked for a tax or
 * company number, printed as JSON: the shipping method API's answer to each
 * carrier number of the second argument (a JSON list), the visual editor's
 * tax number box, and the Marketing Messages fields without and with a kept
 * MERSİS number. A process of its own, because the store's country is read
 * once from the database and the test runner has loaded the real functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$country = (string) $argv[1];
$marketing = array('trade_name' => '', 'mersis' => '', 'label' => '');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('PG_API_ENTRY', true);
define('PG_API_PANEL', true);

function h($value) { return htmlspecialchars((string) $value); }
function pg_schema_has($table, $column = '') { return true; }
function pg_sms_marketing_settings() { global $marketing; return $marketing; }
function pg_sms_marketing_label_default() { return 'label'; }
function pg_built_in_text_note($text, $english) { return ''; }
function pg_tr_hold_language($language, $run) { return $run(); }

function lang($text)
{
	$out = is_array($text) ? $text['string'] : $text;

	foreach (is_array($text) ? (array) ($text['vars'] ?? array()) : array() as $index => $value) {
		$out = str_replace('{var:' . ($index + 1) . '}', (string) $value, $out);
	}

	return $out;
}

function db_value($sql)
{
	global $country;

	if (strpos($sql, 'default_selected = 1') !== false) {
		return $country;
	}

	return (strpos($sql, 'CHARACTER_MAXIMUM_LENGTH') !== false) ? '32' : '';
}

// Loads named functions of a source file, so that the rest of it, with its
// own needs, stays out.
function store_country_tax_boxes_load($file, $names)
{
	$tokens = token_get_all((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$code = '';
	$depth = 0;
	$taking = false;

	foreach ($tokens as $index => $token) {
		$text = is_array($token) ? $token[1] : $token;

		if (!$taking && is_array($token) && ($token[0] === T_FUNCTION) && is_array($tokens[$index + 2] ?? null) && in_array($tokens[$index + 2][1], $names, true)) {
			$taking = true;
			$depth = 0;
		}

		if (!$taking) {
			continue;
		}

		$code .= $text;

		if (($text === '{') || ($text === '${')) {
			$depth++;
		} elseif (($text === '}') && (--$depth === 0)) {
			$taking = false;
			$code .= "\n";
		}
	}

	eval($code);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/vat_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vat_checkout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_words.php');
store_country_tax_boxes_load('includes/fn/shipping.php', array('pg_address_default_country'));
store_country_tax_boxes_load('includes/fn/ecommerce.php', array('pg_erp_store_country', 'pg_carrier_number_width', 'pg_carrier_number_max', 'pg_carrier_number_clean', 'pg_carrier_number_refusal', 'pg_carrier_number_field'));
store_country_tax_boxes_load('includes/fn/sms_messages.php', array('pg_sms_marketing_settings_fields'));
store_country_tax_boxes_load('includes/fn/sms.php', array('pg_sms_marketing_identity_missing'));
store_country_tax_boxes_load('includes/fn/shipping_methods.php', array('pg_shipping_method_services', 'pg_shipping_method_has_realtime_rate'));
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/store.php');

$out = array('carrier' => array(), 'box' => pg_country_words_editor_config()['tax_number'], 'field' => pg_carrier_number_field(''), 'missing' => pg_sms_marketing_identity_missing());

foreach ((array) json_decode((string) $argv[2], true) as $number) {
	list($columns, $error) = api_store_shipping_method_columns(api_store_shipping_method_new_row(), array('name' => 'Courier', 'carrier_tax_number' => $number));
	$out['carrier'][] = ($error === null) ? $columns['carrier_vkn'] : $error;
}

$out['sms_empty'] = pg_sms_marketing_settings_fields();
$marketing['mersis'] = '0123456789012345';
$out['sms_kept'] = pg_sms_marketing_settings_fields();

echo '@@RESULT@@' . json_encode($out);
