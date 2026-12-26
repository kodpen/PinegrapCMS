<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The order of one request, start to finish.
//
// Every gate is here rather than spread through the handlers, so reading this
// one function tells you exactly what has been established by the time a handler
// runs: the surface is switched on, the connection is encrypted, the caller is
// not banned, the credentials are an application's own or a signed-in device's,
// the caller is inside its rate ceiling, its scopes cover this endpoint, and
// every parameter has been checked against its declared type. The only routes
// that skip the credential steps are the ones that hand a device its tokens.

if (!defined('PG_API_ENTRY')) {
	exit;
}

$pg_api_directory = dirname(__FILE__);

require_once($pg_api_directory . '/db.php');
require_once($pg_api_directory . '/response.php');
require_once($pg_api_directory . '/fault.php');
require_once($pg_api_directory . '/manners.php');
require_once($pg_api_directory . '/cors.php');
require_once($pg_api_directory . '/preconditions.php');
require_once($pg_api_directory . '/time.php');
require_once($pg_api_directory . '/log.php');
require_once($pg_api_directory . '/keys.php');
require_once($pg_api_directory . '/scopes.php');
require_once($pg_api_directory . '/auth.php');
require_once($pg_api_directory . '/devices.php');
require_once(dirname($pg_api_directory) . '/oauth/server.php');
require_once($pg_api_directory . '/ratelimit.php');
require_once($pg_api_directory . '/idempotency.php');
require_once($pg_api_directory . '/idempotency_key.php');
require_once($pg_api_directory . '/dry_run.php');
require_once($pg_api_directory . '/schema.php');
require_once($pg_api_directory . '/router.php');
require_once($pg_api_directory . '/openapi.php');
require_once($pg_api_directory . '/console.php');
require_once($pg_api_directory . '/seo.php');

require_once($pg_api_directory . '/resources/meta.php');
require_once($pg_api_directory . '/resources/guide.php');
require_once($pg_api_directory . '/resources/discovery.php');
require_once($pg_api_directory . '/resources/forms.php');
require_once($pg_api_directory . '/resources/application_programs.php');
require_once($pg_api_directory . '/resources/seo.php');
require_once($pg_api_directory . '/resources/content_review.php');
require_once($pg_api_directory . '/resources/privacy.php');
require_once($pg_api_directory . '/resources/system.php');
require_once($pg_api_directory . '/resources/launch.php');
require_once($pg_api_directory . '/resources/security_scan.php');
require_once($pg_api_directory . '/resources/reports.php');
require_once($pg_api_directory . '/resources/page_clicks.php');
require_once($pg_api_directory . '/resources/products.php');
require_once($pg_api_directory . '/resources/product_sale_settings.php');
require_once($pg_api_directory . '/resources/marketplace_repricing.php');
require_once($pg_api_directory . '/resources/supplier_feeds.php');
require_once($pg_api_directory . '/resources/inventory.php');
require_once($pg_api_directory . '/resources/product_groups.php');
require_once($pg_api_directory . '/resources/variant_set_changes.php');
require_once($pg_api_directory . '/resources/orders.php');
require_once($pg_api_directory . '/resources/order_payment_refund.php');
require_once($pg_api_directory . '/resources/orders_create.php');
require_once($pg_api_directory . '/resources/returns.php');
require_once($pg_api_directory . '/resources/shipments.php');
require_once($pg_api_directory . '/resources/order_proofs.php');
require_once($pg_api_directory . '/resources/pick_waves.php');
require_once($pg_api_directory . '/resources/feedback.php');
require_once($pg_api_directory . '/resources/volunteers.php');
require_once($pg_api_directory . '/resources/cart_quotes.php');
require_once($pg_api_directory . '/resources/customers.php');
require_once($pg_api_directory . '/resources/customer_credit.php');
require_once($pg_api_directory . '/resources/subscriptions.php');
require_once($pg_api_directory . '/resources/users.php');
require_once($pg_api_directory . '/resources/pages.php');
require_once($pg_api_directory . '/resources/folders.php');
require_once($pg_api_directory . '/resources/menus.php');
require_once($pg_api_directory . '/resources/comments.php');
require_once($pg_api_directory . '/resources/short_links.php');
require_once($pg_api_directory . '/resources/experiments.php');
require_once($pg_api_directory . '/resources/bookings.php');
require_once($pg_api_directory . '/resources/queue.php');
require_once($pg_api_directory . '/resources/store.php');
require_once($pg_api_directory . '/resources/store_regions.php');
require_once($pg_api_directory . '/resources/store_currencies.php');
require_once($pg_api_directory . '/resources/store_markets.php');
require_once($pg_api_directory . '/resources/store_lookups.php');
require_once($pg_api_directory . '/resources/gift_cards.php');
require_once($pg_api_directory . '/resources/commissions.php');
require_once($pg_api_directory . '/resources/visitors.php');
require_once($pg_api_directory . '/resources/leads.php');
require_once($pg_api_directory . '/resources/site_log.php');
require_once($pg_api_directory . '/resources/fediverse.php');
require_once($pg_api_directory . '/resources/audit_log.php');
require_once($pg_api_directory . '/resources/changes.php');
require_once($pg_api_directory . '/resources/campaigns.php');
require_once($pg_api_directory . '/resources/campaign_profiles.php');
require_once($pg_api_directory . '/resources/contact_groups.php');
require_once($pg_api_directory . '/resources/key_codes.php');
require_once($pg_api_directory . '/resources/product_attributes.php');
require_once($pg_api_directory . '/resources/files.php');
require_once($pg_api_directory . '/resources/file_drawings.php');
require_once($pg_api_directory . '/resources/file_drawings_3d.php');
require_once($pg_api_directory . '/resources/offers.php');
require_once($pg_api_directory . '/resources/offers_create.php');
require_once($pg_api_directory . '/resources/calendars.php');
require_once($pg_api_directory . '/resources/event_tickets.php');
require_once($pg_api_directory . '/resources/webhooks.php');
require_once($pg_api_directory . '/resources/design.php');
require_once($pg_api_directory . '/resources/design_ads.php');
require_once($pg_api_directory . '/resources/design_dialogs_regions.php');
require_once($pg_api_directory . '/resources/design_bundles.php');
require_once($pg_api_directory . '/resources/account.php');
require_once($pg_api_directory . '/resources/batch.php');

// API settings, read straight from the config row.
//
// init.php promotes config columns to constants one by one, and an installation
// running new code against a database that has not been upgraded yet would not
// have these columns at all. Reading them here, tolerantly, means the endpoint
// can answer "not installed yet" properly instead of dying inside a SELECT.
function api_settings() {

	static $settings = null;

	if ($settings !== null) {

		return $settings;

	}

	$settings = array(
		'enabled'        => true,
		'require_https'  => true,
		'openapi_public' => false,
		'retention_days' => 30
	);

	if (!defined('DB_CONNECTED')) {

		return $settings;

	}

	$result = @mysqli_query(db::$con, "SELECT api_enabled, api_require_https, api_openapi_public, api_log_retention_days FROM config LIMIT 1");

	if ($result === false) {

		return $settings;

	}

	$row = mysqli_fetch_assoc($result);

	mysqli_free_result($result);

	if (is_array($row)) {

		$settings['enabled']        = ((int)$row['api_enabled'] === 1);
		$settings['require_https']  = ((int)$row['api_require_https'] === 1);
		$settings['openapi_public'] = ((int)$row['api_openapi_public'] === 1);
		$settings['retention_days'] = (int)$row['api_log_retention_days'];

	}

	return $settings;

}

// The answer to a lost database connection, for integration.php and mcp.php
// alike (api_database_unavailable_answer()).
function api_fail_database_unavailable() {

	$answer = api_database_unavailable_answer();

	foreach ($answer['headers'] as $name => $value) {

		api_extra_headers($name, $value);

	}

	api_fail($answer['status'], $answer['code'], lang('No database connection.'));

}

// The same answer when the connection was lost half way through the request;
// returns when the failed query had another reason.
function api_fail_if_database_lost() {

	if (function_exists('pg_db_guard_errno') && (pg_db_guard_lost_status(pg_db_guard_errno(), 0) !== 0)) {

		api_fail_database_unavailable();

	}

}

// Narrows a call that carries an assistant job's token (X-Pinegrap-Job) to
// that job, before the handler runs: the Workspace module checks the token
// and passes the call through the job's gate. Without the module no job
// exists, so a token is refused rather than ignored.
function api_job_scope($route, $params) {

	if (function_exists('ws_assist_api_scope')) {

		ws_assist_api_scope($route, $params);

		return;

	}

	if (trim((string)api_header('X-Pinegrap-Job')) !== '') {

		api_fail(403, 'forbidden', lang('This job token is not valid for this application.'));

	}

}

function api_run() {

	$settings = api_settings();

	// The schema has to be current before anything else is attempted: on a site
	// whose files were updated but whose database has not caught up, api_apps
	// does not exist yet and every route would fail inside a query.
	// A lost connection has a code of its own: service_unavailable is what a
	// feature answers while the database waits for its update, and a client
	// hides that feature, while an outage only calls for a retry.
	if (!defined('DB_CONNECTED')) {

		api_fail_database_unavailable();

	}

	$installed = @mysqli_query(db::$con, "SELECT 1 FROM api_apps LIMIT 1");

	if ($installed === false) {

		// Lost half way: an outage, not a missing upgrade.
		api_fail_if_database_lost();

		api_fail(503, 'not_installed', lang('The API is not installed on this site yet. Run the software upgrade to finish it.'));

	}

	// A browser origin on Application Access's list reads every answer from
	// here on, errors included (includes/api/cors.php); with the list empty
	// nothing is added and the API answers as it always did.
	$cors_origin = (string)api_header('Origin');

	$cors_list = api_cors_origins();

	foreach (api_cors_headers($cors_origin, $cors_list, false) as $cors_name => $cors_value) {

		api_extra_headers($cors_name, $cors_value);

	}

	if (!$settings['enabled']) {

		api_fail(503, 'api_disabled', lang('The API is switched off for this site.'));

	}

	// Credentials travel on every single call, so plain HTTP is not a warning
	// here, it is a refusal. The setting exists because the software is also
	// installed on internal networks with no certificate at all.
	if ($settings['require_https'] && function_exists('pg_request_is_https') && !pg_request_is_https()) {

		api_fail(403, 'https_required', lang('This API requires a secure (https) connection.'));

	}

	// The firewall's address ban, applied before anything reads a credential -
	// a banned caller should not get as far as being told whether its key
	// exists.
	if (function_exists('waf_ip_is_blocked')
		&& function_exists('waf_ip_is_allowed')
		&& !waf_ip_is_allowed(api_client_ip())
		&& waf_ip_is_blocked(api_client_ip())) {

		api_fail(403, 'address_blocked', lang('We are currently unable to fulfill your request.'));

	}

	$method = api_request_method();

	$path   = api_request_path();

	if ($method === 'OPTIONS') {

		// Answered so that a browser-based client's preflight does not look like
		// a broken endpoint. Only a listed origin is granted anything; for any
		// other no cross-origin header is sent, because an API key does not
		// belong in a web page in the first place.
		foreach (api_cors_headers($cors_origin, $cors_list, true) as $cors_name => $cors_value) {

			api_extra_headers($cors_name, $cors_value);

		}

		api_send(204, array());

	}

	if ($path === '/' || $path === '') {

		api_fail(404, 'no_path', lang(array(
			'string' => 'Address a resource, for example {var:1}.',
			'vars'   => '/products'
		)));

	}

	// There is no version segment in the path. Nothing was ever built against
	// the endpoint this replaces, so there is no older shape to tell apart from
	// this one, and a /v1/ that only ever has one member is a segment every
	// caller types for nothing. The version is reported in the meta endpoint and
	// in the generated description instead; should a breaking change ever be
	// needed, a prefixed path can be added beside these without touching them.
	$route = api_route_match($method, $path);

	if ($route === null) {

		api_fail(404, 'unknown_endpoint', lang('No such endpoint.'));

	}

	// The token routes sign a person in: a page on another origin must not
	// drive them through a visitor's browser unless the site listed it; a
	// page on the site's own address is no other origin. The address is the
	// configured one, not the Host header, which a rebinding page names.
	if (api_cors_token_route_refused($route, $cors_origin, $cors_list, api_cors_own_origin(defined('URL_SCHEME') && (URL_SCHEME === 'https://'), defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : ''))) {

		api_fail(403, 'forbidden', lang('This browser origin may not call this endpoint. Add it to the allowed browser origins on Application Access.'));

	}

	// The console is served before anything reads a credential. The page is a
	// shell: it names no endpoint and no parameter, all of which it fetches from
	// /docs/endpoints under the description's rule once the reader has typed a
	// key - so handing it out costs nothing that the description does not
	// already guard, the same way the panel's login screen is public while the
	// panel is not. The discovery document is answered here too: it is what a
	// client reads before it holds any credential.
	if (($route['id'] === 'docs') || ($route['id'] === 'discovery')) {

		call_user_func($route['handler'], array());

		api_fail_server();

	}

	api_current_route($route);

	$input = api_request_input();

	// The description of the API is the one thing that can be public, and only
	// when the operator has said so - in either of its two shapes, the JSON
	// document and the console's rendered list. Otherwise it authenticates like
	// everything else.
	if ($route['scope'] === '' && in_array($route['id'], array('openapi', 'docs.endpoints'), true) && $settings['openapi_public']) {

		call_user_func($route['handler'], array());

		api_fail_server();

	}

	// Signing in and renewing a device's tokens are the calls that establish
	// who is calling, so they cannot require it. What guards them instead is
	// the sign-in screen's own throttle on the credentials, and a token that is
	// long, random and only ever compared as a hash.
	$public = !empty($route['public']);

	$app = null;

	if (!$public) {

		$app = api_authenticate($input);

		api_rate_limit_check($app);

		if ($route['scope'] !== '') {

			api_require_route($route);

		}

	}

	// A rehearsal is only offered where the handler has a line to stop on, and
	// the offer is settled before the body is even read: a caller who asked for
	// a dry run and was quietly given a real write would find out from the row
	// that appeared. A read needs no rehearsal and is left alone.
	if (in_array($method, array('POST', 'PUT', 'PATCH', 'DELETE'), true)
		&& api_dry_run_requested() && empty($route['dry_run'])) {

		api_fail(400, 'dry_run_unsupported', lang('This endpoint cannot rehearse a call. Send it without X-Dry-Run or dry_run.'));

	}

	$params = api_validate_input($route, $input);

	// Writes may be retried by the caller, so they run under an idempotency key
	// when one was sent: the answer to the first attempt is recorded and the
	// retry is answered from that record instead of being applied again.
	//
	// A dry run takes no key, even when one was sent. It writes nothing, so
	// there is nothing to protect from a retry - and recording its answer under
	// the key would mean the real call that follows, sent with the same key as
	// the caller intended, is answered with "nothing was written" and never
	// runs. The header is validated here so that a malformed one is refused
	// before the handler starts rather than at the line it happens to check.
	if ((!$public) && (in_array($method, array('POST', 'PUT', 'PATCH', 'DELETE'), true)) && (!api_dry_run_requested())) {

		$key = api_idempotency_column_key(api_idempotency_scoped_key($app, api_idempotency_key()));

		if ($key !== '') {

			$hash = api_idempotency_hash(api_idempotency_input($route, $params));

			api_idempotency_context((int)$app['id'], $key, $hash, isset($route['idempotency_redact']) ? (array)$route['idempotency_redact'] : array(), isset($route['idempotency_restore']) ? (string)$route['idempotency_restore'] : '');

			api_idempotency_replay((int)$app['id'], $key, $hash);

		}

	}

	// An update sent with If-Match is refused with 412 when the record has
	// changed since the client read it (includes/api/preconditions.php).
	api_if_match_check($route);

	// A call that carries an assistant job's token is narrowed to the job
	// (includes/workspace/api_assist_jobs.php).
	api_job_scope($route, $params);

	call_user_func($route['handler'], $params);

	// A handler answers through api_send() and never returns. Reaching this line
	// means one forgot to, which is a fault in the software rather than in the
	// request.
	api_fail_server();

}
