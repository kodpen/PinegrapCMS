<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who may delete for good over the API. A route whose field 'permanent'
 * deletes a record past the Recycle Bin does so for an application connected
 * by sign-in only with the permission PG_API_PERMANENT_SCOPE. Without it the
 * record goes to the Recycle Bin and the answer says that it still stands
 * there. An application key and a team devices session are not asked for it.
 *
 * The rule looks at the caller and at the field, never at a list of routes or
 * at the address the call came to: api_validate_input() (router.php), which
 * every road runs before a handler, applies it to the value the route's own
 * validation read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_MCP_ENTRY')) {
	exit;
}

define('PG_API_PERMANENT_SCOPE', 'records:delete_permanently');

// Whether $app (api_current_app()) with $scopes may delete for good: anybody
// but an application connected by sign-in, whose api_devices row names its
// OAuth client (the measure of pg_mcp_money_open()); that one with the
// permission. Pure.
function api_permanent_allowed($app, $scopes) {

	$device = (is_array($app) && isset($app['device']) && is_array($app['device'])) ? $app['device'] : array();

	$signed_in = isset($device['oauth_client_id']) && ((int)$device['oauth_client_id'] > 0);

	return !$signed_in || in_array(PG_API_PERMANENT_SCOPE, (array)$scopes, true);

}

// The same for this request's caller.
function api_caller_permanent_allowed() {

	return !function_exists('api_current_app') || api_permanent_allowed(api_current_app(), api_current_scopes());

}

// The validated $values of $route as its handler is given them: permanent
// true becomes false for a caller who may not delete for good, and the
// answer says so. Every route that declares the field falls under it.
function api_permanent_gate($route, $values) {

	if (!in_array('permanent', array_column($route['params'], 'name'), true)) {

		return $values;

	}

	$withheld = !empty($values['permanent']) && !api_caller_permanent_allowed();

	api_permanent_withheld($withheld);

	if ($withheld) {

		$values['permanent'] = false;

		api_answer_warnings(array(lang('This connection may not delete for good, so permanent was not followed: the record goes to the Recycle Bin and is not deleted. It still stands there, so what it holds (its address, a code) may not be free.') . ' ' . api_permanent_how()));

	}

	return $values;

}

// Whether the running call asked to delete for good and may not.
function api_permanent_withheld($set = null) {

	static $withheld = false;

	if ($set !== null) {

		$withheld = (bool)$set;

	}

	return $withheld;

}

// How a record of such a caller is deleted for good after all.
function api_permanent_how() {

	return lang('To delete it for good, delete it from the Recycle Bin in the panel, or connect the application again and give it the permission to delete for good; an administrator first opens that permission in Application Access.');

}

// What a refusal says to a caller who may not delete for good: a record
// already in the bin stays there, and a site without a bin is not answered
// with "send permanent=true", which would change nothing for this caller.
function api_permanent_fail_message($code, $message) {

	if (($code === 'recycle_bin_unavailable') && !api_caller_permanent_allowed()) {

		return lang('This site has no Recycle Bin for this record and this connection may not delete for good: nothing was deleted.') . ' ' . lang('Delete it in the panel, or connect the application again and give it the permission to delete for good.');

	}

	if (($code === 'already_recycled') && api_permanent_withheld()) {

		return $message . ' ' . lang('It stays there: this connection may not delete for good.') . ' ' . api_permanent_how();

	}

	return $message;

}
