<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Putting a product on sale or taking it off and switching an offer are
 * asked of a person when an assistant does it: the products', product
 * groups' and offers' writers refuse the value from an assistant's key, and
 * name the way that asks. Any other application's key writes it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// Whether the request sends the value that is asked: a change by naming it
// at all, a new record by being on (a new offer is on unless told otherwise).
// Pure.
function api_sale_flag_sent($params, $new) {

	return $new ? !empty($params['enabled']) : array_key_exists('enabled', (array)$params);

}

// Whether an assistant of the Workspace is calling (ws_api_is_assistant()):
// with the module off there is none.
function api_sale_flag_assistant() {

	if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !api_current_app()) {

		return false;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	return ws_api_is_assistant();

}

// Ends the request with 403 when an assistant sends the value itself. Called
// before a dry run answers, so both meet it.
function api_sale_flag_stop($params, $new = false) {

	if (api_sale_flag_sent($params, $new) && api_sale_flag_assistant()) {

		api_fail(403, 'forbidden', lang('A person decides whether a product is on sale and whether an offer is on. Leave enabled out (send false for a new offer) and propose that change in the Workspace.'), 'enabled');

	}

}
