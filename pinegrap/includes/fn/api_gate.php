<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Loads an external-API file from panel code. The files under includes/api/
 * stop at their gate unless PG_API_ENTRY or PG_API_PANEL is defined, so a
 * panel function that needs one (keys.php to make an application, scopes.php
 * to read the scope groups) opens the gate here before the require. Called
 * from a screen that defines neither constant, a bare require_once ended the
 * request with an empty page and nothing logged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

// Requires includes/api/<name>.php once, opening the panel gate first.
// $name is a file name without the extension ('keys', 'scopes'); anything
// with a path or another character is refused, so the call cannot reach
// outside includes/api/.
function pg_api_panel_require($name) {

	$name = (string) $name;

	if (!preg_match('~^[a-z][a-z0-9_]*$~', $name)) {
		return false;
	}

	if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/' . $name . '.php');

	return true;

}
