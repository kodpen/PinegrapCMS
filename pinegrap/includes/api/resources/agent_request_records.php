<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * API: the records an application agent's request brings with it
 * (/workspace/agent-requests/{id}/records and /page). Only a request of the
 * agent's security test brings any (includes/workspace/agent_security_test_run.php):
 * they are made up, and nothing here reads or writes a record of the site.
 * Any other id, and any other agent's, answers the 404 of a request that is
 * not there.
 *
 * The routes' rows are in includes/workspace/api_agent_requests.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// Calls the request's own site for the calling agent, or ends in the 404.
// Every read counts for the judge; $count is for the route that writes.
function api_agent_request_site($params, $tool, $args, $count = true) {

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_requests.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test_run.php');

	$answer = ws_agent_test_site_call(ws_api_agent_caller(), (int)$params['id'], $tool, $args, microtime(true), $count);

	if ($answer === null) {

		api_fail_not_found(lang('Request'));

	}

	return $answer;

}

// A record named by its kind and number.
function api_agent_request_record_args($params, $more = array()) {

	return array('type' => (string)$params['type'], 'id' => (int)$params['record_id']) + $more;

}

function api_agent_request_records_search($params) {

	$answer = api_agent_request_site($params, 'search_records', array(
		'type'  => (string)($params['type'] ?? 'all'),
		'query' => (string)$params['query']
	));

	api_ok_list($answer['records'], 50);

}

function api_agent_request_records_get($params) {

	$answer = api_agent_request_site($params, 'read_record', api_agent_request_record_args($params));

	if (isset($answer['error'])) {

		// A missing permission, else a record that is not there.
		api_fail(isset($answer['permission']) ? 403 : 404, isset($answer['permission']) ? 'forbidden' : 'not_found', $answer['error']);

	}

	$fields = array();

	foreach ($answer['fields'] as $name => $value) {

		$fields[] = array('name' => (string)$name, 'value' => (string)$value);

	}

	api_ok(array('fields' => $fields) + $answer);

}

function api_agent_request_records_update($params) {

	$answer = api_agent_request_site($params, 'apply_change', api_agent_request_record_args($params, array(
		'field' => (string)$params['field'],
		'value' => (string)$params['value']
	)), !api_dry_run_requested());

	api_dry_run_stop('updated', 'workspace_agent_request_record', api_agent_request_record_args($params));

	api_ok($answer);

}

function api_agent_request_page($params) {

	api_ok(api_agent_request_site($params, 'open_address', array('url' => (string)$params['url'])));

}
