<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stands in for pinegrap/init.php while tests/helpers/address_pages_run.php
 * runs a page. It loads the function files of the address pages functions.php
 * loads as well and declares in place of the rest (the database, the sign-in,
 * the provider's answer) only names functions.php or init.php give a page:
 * tests/address_service_session_test.php checks that, so a page that forgets
 * to load a file of its own fails here as it does on a site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!isset($GLOBALS['run_case'])) {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(dirname(__DIR__))) . '/pinegrap');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_autocomplete.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_map.php');

function lang($text = false)
{
	if (!is_array($text)) {
		return (string) $text;
	}

	foreach ($text['vars'] as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']);
	}

	return $text['string'];
}

function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_error_throws($set = null) { return (bool) $set; }
function pg_post_body_discarded() { return false; }
function pg_request_single_values($names) {}
function pg_request_cross_site(array $server) { return false; }
function pg_defuse_page_message($message) { return $message; }
function pg_address_line_length() { return 100; }
function log_activity($description, $user = '') { $GLOBALS['run_log'][] = $description; }
function validate_user() { return array('id' => 7, 'role' => 2, 'manage_forms' => true); }
function check_edit_access($folder_id) { return true; }
function pg_page_edit_access($page_id, $page_folder) { return true; }

// The site's Photon server, so the public instance's bound is not asked.
function pg_connect_app($provider)
{
	return ($provider !== 'addr_photon') ? null : array('client_secret' => '', 'secret_stored' => false, 'enabled' => true, 'options' => array('host' => 'https://photon.example.com'));
}

// Page 5 lists the records of a form and holds the "Map of places" block.
function get_access_control_type($folder_id) { return 'public'; }
function pg_folder_binned($folder_id) { return false; }
function pg_sw_page_widget($page_id, $type) { return array('cfg' => array()); }
function pg_sw_form_widget_public($cfg) { return true; }
function pg_page_tree_json($page_id) { return $GLOBALS['run_tree']; }

// Page 5 as a custom form: an address and the two coordinates; records 31
// and 32 lack them.
function pg_coll_ready() { return true; }
function pg_coll_field_kind($kind, $type) { return (string) $kind; }

function db_items($sql)
{
	if (strpos($sql, 'FROM form_fields') !== false) {
		return array(
			array('id' => '1', 'name' => 'address', 'type' => 'text box', 'collection_kind' => '', 'office_use_only' => '0'),
			array('id' => '2', 'name' => 'latitude', 'type' => 'text box', 'collection_kind' => 'number', 'office_use_only' => '0'),
			array('id' => '3', 'name' => 'longitude', 'type' => 'text box', 'collection_kind' => 'number', 'office_use_only' => '0'),
		);
	}

	if (preg_match("/FROM form_data WHERE form_id = '(\d+)'/", $sql, $match)) {
		return array(array('form_field_id' => '1', 'data' => ($match[1] === '31') ? 'Known Street 1' : 'Nowhere 2'));
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function db_item($sql)
{
	if (strpos($sql, 'FROM page') !== false) {
		return array('page_id' => '5', 'page_folder' => '1');
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function db_values($sql)
{
	if (strpos($sql, 'SELECT forms.id FROM forms') === 0) {
		return array('31', '32');
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function db_value($sql)
{
	foreach (array('SELECT page_folder FROM page' => '1', 'SELECT COUNT(*) FROM form_data' => '0', 'SELECT name FROM form_fields' => 'field', 'SELECT reference_code FROM forms' => 'REF32') as $start => $value) {
		if (strpos($sql, $start) === 0) {
			return $value;
		}
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function db_q($sql, array $params = array())
{
	if (strpos($sql, 'INSERT INTO form_data') === 0) {
		$GLOBALS['run_written'][] = array_slice($params, 0, 3);
	}

	return true;
}

// The provider. While it is asked another request of the same visitor must
// get the session: it takes the lock without waiting and leaves a mark.
function pg_curl_run($method, $url, $options = array())
{
	$handle = fopen($GLOBALS['run_session_file'], 'r+');
	$free = $handle && flock($handle, LOCK_EX | LOCK_NB);
	$GLOBALS['run_lock_free'][] = $free;

	if ($free) {
		$stored = stream_get_contents($handle);

		if (strpos($stored, 'other_request|') === false) {
			fseek($handle, 0, SEEK_END);
			fwrite($handle, 'other_request|s:4:"kept";');
			fflush($handle);
		}

		flock($handle, LOCK_UN);
	}

	if ($handle) {
		fclose($handle);
	}

	$answer = array('ok' => false, 'status' => 0, 'body' => '', 'errno' => 28, 'error' => 'Timed out.');

	if ($GLOBALS['run_provider'] === 'silent') {
		return $answer;
	}

	$features = (strpos($url, 'Nowhere') !== false) ? array() : array(array(
		'type'       => 'Feature',
		'geometry'   => array('type' => 'Point', 'coordinates' => array(28.98, 41.03)),
		'properties' => array('osm_key' => 'highway', 'type' => 'street', 'name' => 'Known Street', 'city' => 'Lyon', 'postcode' => '69001', 'countrycode' => 'FR'),
	));

	return array('ok' => true, 'status' => 200, 'errno' => 0, 'error' => '', 'body' => json_encode(array('type' => 'FeatureCollection', 'features' => $features))) + $answer;
}

// As init.php does it: the session is open, and locked, when the page goes on.
pg_session_install_open();
