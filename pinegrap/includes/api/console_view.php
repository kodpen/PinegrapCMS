<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The endpoint documentation and the "Try it" machinery shared by the panel's
 * api_docs.php and the session-less console at integration.php/docs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Two screens show this API's endpoints: the panel's documentation page and the
// console the API serves to an outside developer. They are one renderer here so
// they cannot drift apart - a parameter added to the route table appears on
// both, and a fix to how a list field is read applies to both.
//
// Everything on this side reads includes/api/schema.php, the same table the
// router dispatches from. The two pages keep only their own chrome: the panel
// shell and application picker on one side, the standalone document and the
// connect card on the other. What differs between them in behaviour is where
// the credential for a call comes from, and that is handed in as a function.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The heading of each endpoint group, keyed by the route id's prefix. A group
// a resource or module adds needs its line here, or it falls back to the
// prefix itself.
function api_console_group_labels() {

	return array(
		'meta'           => lang('Site info'),
		'guide'          => lang('Guide for AI agents'),
		'batch'          => lang('Several reads at once'),
		'products'       => lang('Products'),
		'product_groups' => lang('Product Groups'),
		'product_attributes' => lang('Product Attributes'),
		'inventory'      => lang('Inventory'),
		'marketplaces'   => lang('Marketplaces'),
		'supplier_feeds' => lang('Supplier feeds'),
		'orders'         => lang('Orders'),
		'shipments'      => lang('Shipments'),
		'pick_waves'     => lang('Pick waves'),
		'feedback'       => lang('Satisfaction surveys'),
		'volunteer'      => lang('Volunteers'),
		'customers'      => lang('Customers'),
		'pages'          => lang('Pages'),
		'folders'        => lang('Folders'),
		'menus'          => lang('Menus'),
		'comments'       => lang('Comments'),
		'short_links'    => lang('Short Links'),
		'store'          => lang('Store set-up'),
		'gift_cards'     => lang('Gift Cards'),
		'commissions'    => lang('Commissions'),
		'site_log'       => lang('Site Log'),
		'privacy'        => lang('Privacy'),
		'fediverse'      => lang('Fediverse'),
		'campaigns'      => lang('Campaigns'),
		'contact_groups' => lang('Contact Groups'),
		'users'          => lang('Users'),
		'files'          => lang('Files'),
		'forms'          => lang('Forms'),
		'seo'            => lang('SEO'),
		'content_review' => lang('Content review'),
		'system'         => lang('System'),
		'launch'         => lang('Launch'),
		'security_scan'  => lang('Security Scan'),
		'reports'        => lang('Reports'),
		'offers'         => lang('Offers'),
		'key_codes'      => lang('Key Codes'),
		'calendars'      => lang('Calendars'),
		'webhooks'       => lang('Webhooks'),
		// The groups the later resources and the modules add (includes/api/
		// modules.php); without a line here they showed the bare route prefix.
		'design'         => lang('Page Design Studio'),
		'auth'           => lang('Sign-in'),
		'storefront'     => lang('Storefront'),
		'devices'        => lang('Devices'),
		'notifications'  => lang('Notifications'),
		'push'           => lang('Push notifications'),
		'erp'            => lang('ERP'),
		'workspace'      => lang('Workspace'),
		'translations'   => lang('Translations'),
		'returns'        => lang('Returns'),
		'withdrawals'    => lang('Withdrawals'),
		'cart_quotes'    => lang('Cart quotes'),
		'audit_log'      => lang('Audit trail'),
		'changes'        => lang('Deleted records'),
		'affiliates'     => lang('Affiliates'),
		'subscriptions'  => lang('Subscriptions'),
		'experiments'    => lang('Experiments'),
		'bookings'       => lang('Bookings'),
		'queue'          => lang('Queue'),
		'docs'           => lang('Documentation')
	);

}

// The allowed range of a parameter as one short note: both ends as "1–100", one
// end as "≥ 1" or "≤ 100", '' when neither is declared.
function api_console_range_note($param) {

	$has_min = isset($param['min']);

	$has_max = isset($param['max']);

	if ($has_min && $has_max) { return $param['min'] . '–' . $param['max']; }

	if ($has_min) { return '≥ ' . $param['min']; }

	if ($has_max) { return '≤ ' . $param['max']; }

	return '';

}

// A parameter's default as the note prints it after "default", '' when none is
// declared. A switch reads true or false: h() of false is the empty string, so
// a switch that is off unless sent read "default" with nothing after it.
function api_console_default_note($param) {

	if (!isset($param['default'])) { return ''; }

	if (is_bool($param['default'])) { return $param['default'] ? 'true' : 'false'; }

	return (string)$param['default'];

}

// The rules every endpoint shares, in reading order, as the code answers them:
// a list of array('id', 'title', 'text', optional 'example'). $base_url is the
// API's address, used in the first call's example. Each sentence states what
// response.php, fault.php, idempotency.php, dry_run.php, ratelimit.php and
// router.php do now; a rule that is not built is not described.
function api_console_conventions($base_url) {

	return array(
		array(
			'id'      => 'credentials',
			'title'   => lang('Credentials'),
			'text'    => lang('Send the application key and its secret as HTTP Basic credentials: the user name is the key, the password is the secret. A client that cannot set the Authorization header may send them in X-Pinegrap-Key and X-Pinegrap-Secret. A team devices session and an OAuth connection send Authorization: Bearer with their access token instead. Only a test key (pg_test_…) is read from the query string or the body; a live key there is ignored, and the call is answered 401.'),
			'example' => 'curl -u APPLICATION_KEY:SECRET_KEY "' . $base_url . '/meta"'
		),
		array(
			'id'      => 'errors',
			'title'   => lang('Errors and X-Request-Id'),
			'text'    => lang('A failure answers with its HTTP status and one error object: code is the stable name to branch on, message is a sentence for a person, field names the input at fault when there is one, and request_id identifies the call. A refusal about how the call was made (400, 401, 403, 405, 422, 429) also carries docs, the address of this page. Every answer carries the same id in the X-Request-Id header: quote it when you ask the site\'s operator about a call. A 409 is named in the description of the endpoint that can answer it; the full list of codes is under Errors at the end.') . ' ' . lang('Before an endpoint does its work, the fields sent are checked: a missing, unknown or wrong one is a 422 that lists every refused field in errors, each with field, code and message, at most 20; field and message above are the first of them. A 422 the endpoint finds later, such as a product that does not exist, names one problem in message, and mostly its field, and has no errors.') . ' ' . lang('Some codes also carry hint, what to do next in one English sentence, and guide, the section of GET /guide that explains it (topic#section).'),
			'example' => '{"error": {"code": "validation_failed", "message": "...", "field": "limit", "request_id": "8f2c...", "docs": "...", "errors": [{"field": "limit", "code": "above_max", "message": "..."}]}}'
		),
		array(
			'id'      => 'paging',
			'title'   => lang('Paging'),
			'text'    => lang('A listing answers data, the records of one page, and page: limit, has_more and next_cursor. Ask for the next page with cursor set to next_cursor, and stop when next_cursor is null. has_more true with next_cursor null means the list was cut and has no next page: go on the way the listing describes, such as since_id, or narrow the filters. limit sets the rows per page within the range the listing declares. A cursor is opaque: send it back as it came.'),
			'example' => '{"data": [...], "page": {"limit": 50, "has_more": true, "next_cursor": "..."}}'
		),
		array(
			'id'      => 'idempotency',
			'title'   => lang('Idempotency-Key'),
			'text'    => lang('A write (POST, PUT, PATCH or DELETE) may carry an Idempotency-Key of up to 64 characters, kept for the application that sent it. The first call stores its answer under the key for about a day; the same call sent again with the same key gets that answer back with Idempotent-Replay: true instead of being carried out twice. The same key with another method, path or body is refused with 409 idempotency_key_reused; a retry that arrives while the first call is still running gets 409 idempotency_in_progress with Retry-After: 1. A failed call keeps nothing, so it can be sent again with the same key.')
		),
		array(
			'id'      => 'dry-run',
			'title'   => lang('Dry run'),
			'text'    => lang('A write marked "Can be rehearsed" takes X-Dry-Run: true, or dry_run=true in the query. It makes every check the real call makes, writes nothing and answers 200 with dry_run, would, resource and, where there is one, detail; a refusal is the one the real call would get. Only what the write itself would find, such as a name taken in the meantime, is not foreseen. Any other write refuses a rehearsal with 400 dry_run_unsupported. A rehearsal stores nothing under an Idempotency-Key, so the real call can follow with the same key.'),
			'example' => '{"dry_run": true, "would": "updated", "resource": "product", "detail": {"id": 12, "fields": 2}}'
		),
		array(
			'id'      => 'etag',
			'title'   => lang('ETag and If-Match'),
			'text'    => lang('Every successful GET carries an ETag. Send it back in If-None-Match and, while the answer is unchanged, the call is answered 304 Not Modified with no body; the tag is weak and compared without W/. Nothing is cached on the server: answers carry Cache-Control: no-store. A file download also answers Range requests.') . ' ' . lang('An update whose address a GET also reads takes that ETag in If-Match: when the record has changed since, the update is refused with 412 precondition_failed and nothing is written, and * matches any record that exists. The tag is the one of the full GET, without fields=. It is checked right before the write: updates of one record through the API wait for each other, but a change made on a panel screen in between is not caught. Without If-Match, or on an update with no GET of its own, the later write stands; the OpenAPI description lists If-Match on the updates that read it.')
		),
		array(
			'id'      => 'rate-limit',
			'title'   => lang('Rate limit'),
			'text'    => lang('Calls are counted per application and minute against the limit on its row in Application Access (120 by default); a team devices session and an OAuth connection are each counted on their own against the same limit. Every answer to a signed-in call carries X-RateLimit-Limit, X-RateLimit-Remaining and X-RateLimit-Reset, the Unix time the minute ends. Past the limit the call is refused with 429 rate_limited and Retry-After in seconds.')
		),
		array(
			'id'      => 'post-twins',
			'title'   => lang('POST in place of PATCH and DELETE'),
			'text'    => lang('Some servers refuse PATCH and DELETE before the call reaches the site. So an update is a POST, and an endpoint that takes PATCH as well says so; a delete has a POST twin, its address followed by /delete, listed beside it, or its description names the POST address. A POST may also carry X-HTTP-Method-Override: PATCH, PUT or DELETE.')
		),
		array(
			'id'      => 'formats',
			'title'   => lang('Formats'),
			'text'    => lang('Answers are JSON in UTF-8, apart from file downloads and this page. A body is read as JSON when its Content-Type names JSON, otherwise as a form (application/x-www-form-urlencoded, or multipart/form-data where a file is sent). Money is in minor units: hundredths, also in yen. 1999 is 19.99, and 500000 is 5000 yen. Times are ISO-8601 in UTC. On a GET, fields=name,price keeps only those top-level fields of each record; id always stays.') . ' ' . lang('A time you send may be ISO-8601, a day (YYYY-MM-DD) or a Unix time in seconds. Write a Z or an offset such as +03:00 after the time: without one it is read in the site\'s own time zone, which GET /meta names, and not in UTC.')
		),
		array(
			'id'      => 'language',
			'title'   => lang('Language'),
			'text'    => lang('error.message and the other texts written for a person come in the site\'s language, which GET /meta names in language. Codes, field names and the values a client branches on do not change with it.')
		)
	);

}

// The Conventions section both pages print above the endpoint list: one h2,
// the line saying the reference is in English, and an h3 per topic with an id
// of its own to link to. $items is api_console_conventions()'s list.
function api_console_conventions_html($items) {

	$topics = '';

	foreach ($items as $item) {

		$example = isset($item['example'])
			? '<div class="doc-curl"><code>' . h($item['example']) . '</code></div>'
			: '';

		$topics .= '
			<div class="doc-conv-item" id="conv_' . h($item['id']) . '">
				<h3 class="pg-title-status doc-conv-h">' . h($item['title']) . '</h3>
				<p class="doc-desc mb-0">' . h($item['text']) . '</p>
				' . $example . '
			</div>';

	}

	return '<section class="doc-conv card mb-5" id="conventions" aria-labelledby="conventions_h">
		<div class="card-body py-5">
			<h2 class="pg-title-section mb-2" id="conventions_h">' . h(lang('Conventions')) . '</h2>
			<p class="pg-text-2 mb-0"><i class="bi bi-translate me-1" aria-hidden="true"></i>' . h(lang('This reference is in English: endpoint summaries, descriptions and field names are the API\'s own words and are not translated.')) . '</p>
			<div class="doc-conv-grid">' . $topics . '
			</div>
		</div>
	</section>';

}

// The endpoint blocks and the index beside them, grouped by resource in the
// order the schema declares them. Returns array('nav' => html, 'panels' => html,
// 'count' => endpoints, 'groups' => groups). $try_hint is a sentence shown
// beside the Try button, or '' for none.
function api_console_endpoints_html($try_hint = '') {

	$groups = array();

	foreach (api_schema() as $route) {

		$parts = explode('.', $route['id']);

		$tag = $parts[0];

		if (!isset($groups[$tag])) { $groups[$tag] = array(); }

		$groups[$tag][] = $route;

	}

	$group_labels = api_console_group_labels();

	$nav = '';

	$panels = '';

	$count = 0;

	// The index opens with the rules every endpoint shares. The section itself
	// is printed by each page above the list (api_console_conventions_html()),
	// so the console shows it before a key is entered.
	$nav .= '<a class="doc-nav-item doc-nav-conv" href="#conventions">
		<i class="bi bi-book" aria-hidden="true"></i>
		<span>' . h(lang('Conventions')) . '</span></a>';

	foreach ($groups as $tag => $routes) {

		// A prefix with no line in the list still reads as words, never as
		// cart_quotes: the group headings are set in capitals.
		$label = isset($group_labels[$tag]) ? $group_labels[$tag] : ucfirst(str_replace('_', ' ', $tag));

		$nav .= '<div class="doc-nav-group">' . h($label) . '</div>';

		$panels .= '<h2 class="doc-group-h" id="group_' . h($tag) . '">' . h($label) . '</h2>';

		foreach ($routes as $route) {

			$count++;

			$anchor = 'ep_' . str_replace('.', '_', $route['id']);

			$method_class = strtolower($route['method']);

			$nav .= '<a class="doc-nav-item" href="#' . $anchor . '">
				<span class="doc-m ' . $method_class . '">' . h($route['method']) . '</span>
				<span>' . h($route['summary']) . '</span></a>';

			// Parameters, split the way the caller has to think about them. The
			// declared type, place and allowed values ride on the row so the Try
			// panel is built from the table without a second copy of the schema.
			$path_params = '';
			$query_params = '';
			$body_params = '';

			foreach ($route['params'] as $param) {

				$where = isset($param['in']) ? $param['in'] : 'query';

				$type = isset($param['type']) ? $param['type'] : 'string';

				$notes = array();

				if (!empty($param['required'])) { $notes[] = '<b class="fg-danger">' . lang('required') . '</b>'; }

				if (isset($param['values'])) { $notes[] = h(implode(' | ', $param['values'])); }

				$range = api_console_range_note($param);

				if ($range !== '') { $notes[] = h($range); }

				$default = api_console_default_note($param);

				if ($default !== '') { $notes[] = lang('default') . ' ' . h($default); }

				if (isset($param['description']) || isset($param['unit'])) { $notes[] = h(api_param_said($param)); }

				$values = isset($param['values']) ? ' data-values="' . h(json_encode(array_values($param['values']))) . '"' : '';

				$row = '<tr data-name="' . h($param['name']) . '" data-where="' . h($where) . '" data-type="' . h($type) . '"' . $values . '>
					<td><code>' . h($param['name']) . '</code></td>
					<td><span class="doc-type">' . h($type) . '</span></td>
					<td class="doc-note">' . implode(' &middot; ', $notes) . '</td></tr>';

				if ($where === 'path') { $path_params .= $row; }
				elseif ($where === 'body') { $body_params .= $row; }
				else { $query_params .= $row; }

			}

			$tables = '';

			foreach (array(
				array(lang('Path'), $path_params),
				array(lang('Query'), $query_params),
				array(lang('Body'), $body_params)
			) as $set) {

				if ($set[1] === '') { continue; }

				$tables .= '<div class="doc-params"><span class="doc-params-h">' . h($set[0]) . '</span>
					<table class="table table-sm mb-0"><tbody>' . $set[1] . '</tbody></table></div>';

			}

			if ($tables === '') {

				$tables = '<p class="small fg-2 mb-0">' . lang('This endpoint takes no parameters.') . '</p>';

			}

			// Which writes can be rehearsed. The OpenAPI document declares
			// X-Dry-Run on exactly the routes that stop for it; this page said
			// so only in one sentence at the top, so a reader could not tell
			// which call takes it and which answers 400 dry_run_unsupported.
			if (!empty($route['dry_run'])) {

				$tables .= '<p class="doc-desc mb-0 mt-3"><i class="bi bi-shield-check me-1"></i>'
					. h(lang('Can be rehearsed: with X-Dry-Run: true, or dry_run=true in the query, it makes every check and answers without writing.')) . '</p>';

			}

			// The status of a success, where it is not a plain 200. The
			// OpenAPI document carries it in responses; a reader of this page
			// who checks for 200 alone would read a create as a failure.
			$codes = api_openapi_success_codes($route);

			$answers = '';

			if ($codes === array(201)) {

				$answers = lang('Answers 201 Created with the new record.');

			} elseif (in_array(201, $codes, true)) {

				$answers = lang('Answers 201 Created with the new record, or 200 with the one already there, as described above.');

			} elseif (in_array(204, $codes, true)) {

				$answers = lang('Answers 204 with no body.');

			}

			if ($answers !== '') {

				if (!empty($route['dry_run'])) {

					$answers .= ' ' . lang('A rehearsal answers 200, as nothing is written.');

				}

				$tables .= '<p class="doc-desc mb-0 mt-3"><i class="bi bi-reply me-1"></i>' . h($answers) . '</p>';

			}

			$accepts = '';

			if (isset($route['also_accepts'])) {

				$accepts = ' <span class="doc-also">' . lang(array(
					'string' => '{var:1} is accepted as well',
					'vars'   => implode(', ', $route['also_accepts'])
				)) . '</span>';

			}

			// The call as one line to paste, on every endpoint rather than in a
			// paragraph at the top of the page. The -u flag is the whole
			// authentication story: somebody reading one endpoint should not
			// have to go looking for how to sign in, and "which method?" is the
			// first question an integrator asks and the last one a reference
			// page tends to answer.
			$curl = 'curl -u APPLICATION_KEY:SECRET_KEY';

			if ($route['method'] !== 'GET') {

				$curl .= ' -X ' . $route['method'];

			}

			if ($body_params !== '') {

				$curl .= ' -H "Content-Type: application/json" -d \'{...}\'';

			}

			$curl .= ' "' . api_openapi_base_url() . $route['path'] . '"';

			$hint = ($try_hint === '') ? '' : '<span class="doc-try-hint small fg-2">' . h($try_hint) . '</span>';

			$panels .= '
			<div class="doc-ep" id="' . $anchor . '" data-id="' . h($route['id']) . '"
				data-method="' . h($route['method']) . '" data-path="' . h($route['path']) . '">
				<h3 class="doc-ep-head">
					<span class="doc-m ' . $method_class . '">' . h($route['method']) . '</span>
					<code class="doc-path">' . h($route['path']) . '</code>
					' . ($route['scope'] !== '' ? '<span class="doc-scope"><i class="bi bi-shield-check"></i> ' . h(implode(' / ', array_merge(array($route['scope']), isset($route['also_scopes']) ? (array)$route['also_scopes'] : array()))) . '</span>' : '') . '
				</h3>
				<div class="doc-ep-body">
					<p class="doc-summary">' . h($route['summary']) . $accepts . '</p>
					' . (isset($route['description']) ? '<p class="doc-desc">' . h($route['description']) . '</p>' : '') . '
					' . $tables . '
					<div class="doc-curl"><code>' . h($curl) . '</code></div>
					<div class="doc-try">
						<button type="button" class="btn btn-sm btn-outline theme-primary doc-try-btn">
							<i class="bi bi-play-fill me-1"></i>' . lang('Try it') . '</button>
						' . $hint . '
					</div>
					<div class="doc-try-panel d-none"></div>
				</div>
			</div>';

		}

	}

	// What the site can tell an application about, with its own place in the
	// list on the left. Until now the catalogue lived in the source and in the
	// panel's subscription form, so an integrator reading these pages could not
	// find out what there was to subscribe to.
	$nav .= '<div class="doc-nav-group">' . h(lang('Webhook events')) . '</div>
		<a class="doc-nav-item" href="#ep_events">
			<span class="doc-m post">~</span>
			<span>' . h(lang('What this site can tell you')) . '</span></a>';

	$panels .= '<h2 class="doc-group-h" id="group_events">' . h(lang('Webhook events')) . '</h2>' . api_console_events_html();

	// The failures, last, with their own place in the list on the left. Neither
	// block is counted as an endpoint - neither is one - so "31 endpoints"
	// keeps meaning what it says.
	$nav .= '<div class="doc-nav-group">' . h(lang('Errors')) . '</div>
		<a class="doc-nav-item" href="#ep_errors">
			<span class="doc-m del">!</span>
			<span>' . h(lang('Codes and the answer shape')) . '</span></a>';

	$panels .= '<h2 class="doc-group-h" id="group_errors">' . h(lang('Errors')) . '</h2>' . api_console_errors_html();

	return array('nav' => $nav, 'panels' => $panels, 'count' => $count, 'groups' => count($groups));

}

// The event catalogue, as one block both pages print under the endpoint list,
// then one block for each event with what its data carries.
//
// A webhook is only worth registering if you know what can arrive at it, and
// the names were readable nowhere but the source and the panel's own form. Each
// line says what the event really covers, including where it does not fire: a
// bulk import writes thousands of contacts and stays quiet on purpose, and an
// integrator needs to read that here rather than discover it in production.
// The catalogue lines link to the event blocks below them: a receiver is
// written against the fields of data, which GET /webhooks/events also lists.
function api_console_events_html() {

	require_once(dirname(__FILE__) . '/outbound/webhooks.php');
	require_once(dirname(__FILE__) . '/resources/webhooks.php');

	$events = api_webhook_events();

	$rows = '';

	foreach ($events as $event => $description) {

		$rows .= '<tr>
			<td><a href="#' . h(api_console_event_anchor($event)) . '"><code>' . h($event) . '</code></a></td>
			<td class="doc-note">' . h($description) . '</td></tr>';

	}

	return '<div class="doc-ep" id="ep_events">
		<h3 class="doc-ep-head">
			<span class="doc-m post">' . h(lang('Webhook events')) . '</span>
			<code class="doc-path">' . h(lang('Registered with POST /webhooks')) . '</code>
		</h3>
		<div class="doc-ep-body">
			<p class="doc-desc">' . h(lang('Rather than ask this API on a timer, an application can register an address and be told. The site posts a JSON body carrying the event name, created_at as a UTC instant, and the few fields in data that identify the thing, and signs it with the subscription secret in the X-Pinegrap-Signature header. Delivery is queued and sent by the scheduled task, so nothing an outside server does can slow down a checkout. Fetch the object itself when you need more than the identifiers.')) . '</p>
			<div class="doc-curl"><code>{"event": "order.created", "created_at": "2026-01-25T09:14:03Z", "data": {"id": 1042}}</code></div>
			<div class="doc-params mt-5"><span class="doc-params-h">' . h(lang('Webhook events')) . '</span>
				<table class="table table-sm mb-0"><tbody>' . $rows . '</tbody></table></div>
		</div>
	</div>' . api_console_event_blocks_html(api_webhook_event_rows($events, api_webhook_event_modules(), api_webhook_event_payloads()));

}

// The anchor of an event's block: order.created is #ev_order_created.
function api_console_event_anchor($event) {

	return 'ev_' . preg_replace('/[^a-z0-9_]/', '_', strtolower((string)$event));

}

// The body a delivery of an event's sample carries (api_webhook_body()), one
// key to a line: a sample with a list of parcels runs past a hundred
// characters, and a body cut only where the screen ends cannot be read
// against the Data table above it. Decoded to objects, not arrays, so an
// empty object stays {}. '' when the sample cannot be written. Pure.
function api_console_event_example($event, $sample) {

	$body = api_webhook_body($event, $sample, '2026-01-25T09:14:03Z');

	if ($body === null) {

		return '';

	}

	$pretty = json_encode(json_decode($body), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	return is_string($pretty) ? $pretty : $body;

}

// One block for each event of GET /webhooks/events' rows
// (api_webhook_event_rows()): its description, the fields of data with their
// type and meaning, and the body a delivery of its sample would carry. Built
// from the same rows as that route, so the page and an application's event
// chooser cannot tell two stories. An event without fields says so instead of
// printing an empty table. Pure.
function api_console_event_blocks_html($rows) {

	$modules = array('erp' => lang('ERP'), 'workspace' => lang('Workspace'));

	$html = '';

	foreach ($rows as $row) {

		$fields = '';

		foreach ($row['fields'] as $field) {

			$note = h($field['description']);

			if (!empty($field['nullable'])) {

				$note = h(lang('can be null')) . ' &middot; ' . $note;

			}

			$fields .= '<tr>
				<td><code>' . h($field['name']) . '</code></td>
				<td><span class="doc-type">' . h($field['type']) . '</span></td>
				<td class="doc-note">' . $note . '</td></tr>';

		}

		if ($fields === '') {

			$table = '<p class="small fg-2 mb-0">' . h(lang('This event carries no fields in data.')) . '</p>';

		} else {

			$table = '<div class="doc-params"><span class="doc-params-h">' . h(lang('Data')) . '</span>
				<table class="table table-sm mb-0"><tbody>' . $fields . '</tbody></table></div>';

		}

		$sample = '';

		if ($row['sample'] !== null) {

			$body = api_console_event_example($row['name'], $row['sample']);

			if ($body !== '') {

				$sample = '<div class="doc-params"><span class="doc-params-h">' . h(lang('Example')) . '</span>
					<div class="doc-curl doc-sample mt-1"><code>' . h($body) . '</code></div></div>';

			}

		}

		$module = (isset($modules[$row['module']]))
			? '<span class="doc-scope">' . h($modules[$row['module']]) . '</span>'
			: '';

		$html .= '
		<div class="doc-ep doc-event" id="' . h(api_console_event_anchor($row['name'])) . '">
			<h3 class="doc-ep-head">
				<span class="doc-m post">' . h(lang('Webhook event')) . '</span>
				<code class="doc-path">' . h($row['name']) . '</code>
				' . $module . '
			</h3>
			<div class="doc-ep-body">
				<p class="doc-summary">' . h($row['description']) . '</p>
				' . $table . '
				' . $sample . '
			</div>
		</div>';

	}

	return $html;

}

// The failures, as one block both pages print under the endpoint list.
//
// An integrator meets these before they meet half the endpoints, and until now
// the only way to learn what a code meant was to cause it. The envelope is
// printed too: every failure has the same four fields, and the request_id is
// what the operator needs to find the call in the site\'s API log.
function api_console_errors_html() {

	$rows = '';

	foreach (api_error_catalogue() as $code => $entry) {

		$rows .= '<tr>
			<td><code>' . h($code) . '</code></td>
			<td><span class="doc-type">' . (int)$entry[0] . '</span></td>
			<td class="doc-note">' . h($entry[1]) . '</td></tr>';

	}

	return '<div class="doc-ep" id="ep_errors">
		<h3 class="doc-ep-head">
			<span class="doc-m del">' . h(lang('Errors')) . '</span>
			<code class="doc-path">' . h(lang('Every failure answers with the same shape')) . '</code>
		</h3>
		<div class="doc-ep-body">
			<p class="doc-desc">' . h(lang('A failure carries the code to branch on, a message written for a person, the request_id that identifies the call in this site\'s API log, and - when the failure is about how the call was made - the address of this page. The message may be reworded or translated; the code will not be.')) . '</p>
			<div class="doc-curl"><code>{"error": {"code": "validation_failed", "message": "...", "field": "limit", "request_id": "8f2c...", "docs": "..."}}</code></div>
			<div class="doc-params mt-5"><span class="doc-params-h">' . h(lang('Codes')) . '</span>
				<table class="table table-sm mb-0"><tbody>' . $rows . '</tbody></table></div>
		</div>
	</div>';

}

// The stylesheet for the blocks above, without the <style> tags. Both pages
// print it inside their own style element beside their page-specific rules.
function api_console_css() {

	return '
.doc-wrap { display: grid; grid-template-columns: 260px 1fr; gap: 20px; align-items: start; }
/* A grid item defaults to min-width:auto, which means it refuses to become
   narrower than its widest content - so the parameter table with its minimum
   width pushed this column past the screen and took the whole page with it,
   and the overflow-x below never had anything to scroll. Letting the columns
   shrink is what hands the scrolling back to the element that asked for it. */
.doc-wrap > * { min-width: 0; }
.doc-nav { position: sticky; top: 16px; max-height: calc(100vh - 120px); overflow: auto; }
/* One column once the endpoint panels no longer have room beside the index.
   The index stops being sticky at the same point: pinned to the top of a narrow
   screen it would take a third of the height and leave the endpoint it links to
   with no room to be read. */
@media (max-width: 1024px) {
	.doc-wrap { grid-template-columns: 1fr; }
	.doc-nav { position: static; max-height: 260px; }
}
.doc-nav-group { font-size: 0.65625rem; text-transform: uppercase; letter-spacing: .06em; color: var(--pg-fg-2);
	padding: 12px 10px 5px; }
.doc-nav-item { display: flex; align-items: center; gap: 8px; padding: 6px 10px; border-radius: 7px;
	font-size: 0.75rem; text-decoration: none; color: inherit; }
.doc-nav-item:hover { background: var(--pg-bg-1); color: inherit; }
.doc-m { font-size: 0.59375rem; font-weight: 700; letter-spacing: .03em; padding: 2px 6px; border-radius: 4px;
	background: var(--pg-bg-1); flex: none; min-width: 42px; text-align: center; }
.doc-m.post { color: var(--pg-success-fg-emphasis); }
.doc-m.get { color: var(--pg-primary-fg-emphasis); }
.doc-m.patch, .doc-m.put { color: var(--pg-warning-fg-emphasis); }
.doc-m.delete { color: var(--pg-danger-fg-emphasis); }
.doc-group-h { font-size: 0.6875rem; font-weight: var(--pg-weight-strong); line-height: var(--pg-leading); text-transform: uppercase; letter-spacing: .06em; color: var(--pg-fg-2); margin: 22px 0 10px; scroll-margin-top: 16px; }
.doc-group-h:first-child { margin-top: 0; }
.doc-nav-conv { font-weight: var(--pg-weight-medium); }
.doc-ep { border: 1px solid var(--pg-border-color); border-radius: 10px; margin-bottom: 14px; overflow: hidden; }
.doc-ep-head { display: flex; align-items: center; gap: 10px; padding: 11px 14px; background: var(--pg-bg-1);
	margin: 0; font-size: inherit; font-weight: inherit; line-height: inherit; }
/* The Conventions section: two columns of topics where there is room. */
.doc-conv-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px 28px; margin-top: 18px; }
.doc-conv-h { margin: 0 0 6px; }
.doc-conv-item { min-width: 0; scroll-margin-top: 16px; }
.doc-conv-item .doc-curl { margin-top: 8px; }
@media (max-width: 1024px) {
	.doc-conv-grid { grid-template-columns: 1fr; }
}
.doc-path { font-size: 0.8125rem; font-weight: 600; word-break: break-all; }
.doc-scope { margin-left: auto; font-size: 0.65625rem; opacity: .7; }
.doc-ep-body { padding: 14px; }
.doc-summary { font-size: 0.8125rem; margin-bottom: 6px; }
.doc-also { font-size: 0.65625rem; color: var(--pg-fg-2); }
.doc-desc { font-size: 0.75rem; opacity: .75; line-height: 1.55; }
.doc-params { margin-top: 12px; }
.doc-params-h { font-size: 0.65625rem; text-transform: uppercase; letter-spacing: .06em; color: var(--pg-fg-2); }
/* The parameter table has two fixed columns and one that carries a sentence, so
   below roughly 560px it squeezes rather than overflows - the note column drops
   to a word per line. It scrolls sideways instead, the same as the application
   list does on the screen this page is reached from. */
.doc-params { overflow-x: auto; }
.doc-params table { min-width: 520px; }
.doc-params table td { padding: 5px 8px; font-size: 0.75rem; vertical-align: top; border-color: var(--pg-border-color); }
.doc-params table td:first-child { width: 10.625rem; }
.doc-params table td:nth-child(2) { width: 5.625rem; }
.doc-type { font-size: 0.65625rem; padding: 1px 6px; border-radius: 4px; border: 1px solid var(--pg-border-color); opacity: .8; }
.doc-note { font-size: 0.71875rem; opacity: .75; }
/* The paste-me line. Quiet enough not to compete with the parameter table,
   wide enough to select in one drag, and it wraps rather than scrolls: a
   command that is cut off at the right edge is copied cut off too. */
.doc-curl { margin-top: 12px; background: var(--pg-bg-1); border-radius: 6px;
	padding: 7px 10px; overflow-wrap: anywhere; }
.doc-curl code { font-size: 0.71875rem; color: var(--pg-fg-body); opacity: .75; }
/* The example body of an event keeps its line breaks and indents, one key to a line. */
.doc-sample code { white-space: pre-wrap; }
.doc-try { display: flex; align-items: center; gap: 10px; margin-top: 14px; }
.doc-try-panel { margin-top: 12px; }
.doc-try-panel pre { background: #1e1e1e; color: #d4d4d4; border-radius: 8px; padding: 12px;
	font-size: 0.75rem; max-height: 380px; overflow: auto; margin: 0; white-space: pre-wrap; word-break: break-word; }
.doc-problem { font-size: 0.75rem; }
@media (max-width: 768px) {
	.doc-ep-head { flex-wrap: wrap; }
	.doc-scope { margin-left: 0; flex-basis: 100%; }
}
';

}

// The script for the Try panels, without the <script> tags. It defines one
// global, pgApiConsole, and does nothing until a page calls
//
//   pgApiConsole.init({
//       base:          "https://site/pinegrap/integration.php",
//       hasCredential: function () { return true|false; },
//       getCredential: function () { return Promise.resolve({key: "", secret: ""}); },
//       missing:       "sentence shown when hasCredential() is false"
//   });
//
// Where the credential comes from is the one thing the two pages do
// differently: the panel fetches a fifteen-minute temporary one for the chosen
// application, the public console returns what was typed into its connect
// card. Everything from the field list to the response print-out is here.
function api_console_script() {

	return '
window.pgApiConsole = (function () {

	var T = {
		send:      ' . json_encode(lang('Send'), JSON_UNESCAPED_UNICODE) . ',
		sending:   ' . json_encode(lang('Sending…'), JSON_UNESCAPED_UNICODE) . ',
		empty:     ' . json_encode(lang('(empty)'), JSON_UNESCAPED_UNICODE) . ',
		response:  ' . json_encode(lang('Response'), JSON_UNESCAPED_UNICODE) . ',
		noContent: ' . json_encode(lang('(no content)'), JSON_UNESCAPED_UNICODE) . ',
		ms:        ' . json_encode(lang('ms'), JSON_UNESCAPED_UNICODE) . ',
		rateLimit: ' . json_encode(lang('Rate limit'), JSON_UNESCAPED_UNICODE) . ',
		retry:     ' . json_encode(lang(array('string' => 'Retry after {var:1} s', 'vars' => '%VALUE%')), JSON_UNESCAPED_UNICODE) . ',
		pathMissing: ' . json_encode(lang(array('string' => '{var:1} is required: it is part of the address.', 'vars' => '%NAME%')), JSON_UNESCAPED_UNICODE) . ',
		listUnreadable: ' . json_encode(lang(array(
			'string' => '{var:1} could not be read as a list. Enter a JSON array such as ["a", "b"], or values separated by commas.',
			'vars'   => '%NAME%'
		)), JSON_UNESCAPED_UNICODE) . ',
		objectUnreadable: ' . json_encode(lang(array(
			'string' => '{var:1} could not be read as an object. Enter a JSON object such as {"key": "value"}.',
			'vars'   => '%NAME%'
		)), JSON_UNESCAPED_UNICODE) . ',
		noCredential: ' . json_encode(lang('No credential is available for this call.'), JSON_UNESCAPED_UNICODE) . ',
		where: ' . json_encode(array('path' => lang('Path'), 'query' => lang('Query'), 'body' => lang('Body')), JSON_UNESCAPED_UNICODE) . '
	};

	var settings = null;

	function esc(text) {
		return String(text === undefined || text === null ? "" : text)
			.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/\'/g, "&#39;");
	}

	// Field ids come from one counter for the whole page: several panels can be
	// open at once, parameter names repeat across endpoints and a panel builds
	// its fields again each time it opens, so the ids never collide.
	var fieldSeq = 0;

	// One input per parameter row of the endpoint\'s tables. The declared type
	// travels with the field so send() knows which values need parsing: a list
	// gets a textarea whose placeholder shows the JSON form it expects, an
	// enumeration and a switch get a select so a typo is not possible. The
	// caption is the field\'s label, so it is the name screen readers and
	// voice control use.
	function fieldsFor(endpoint) {
		var html = "<div class=\'row g-3 mb-3\'>";
		endpoint.querySelectorAll(".doc-params table tr").forEach(function (row) {
			var name = row.dataset.name;
			var type = row.dataset.type || "string";
			var where = row.dataset.where || "query";
			var id = "doc_field_" + (++fieldSeq);
			var attributes = " id=\'" + id + "\' data-name=\'" + esc(name) + "\' data-type=\'" + esc(type) + "\' data-where=\'" + esc(where) + "\'";
			html += "<div class=\'col-6 lg:col-4\'><label for=\'" + id + "\' class=\'form-label small mb-1\'>" + esc(name) +
				" <span class=\'fg-2\'>" + esc(T.where[where] || where) + "</span></label>";
			if (type === "list") {
				html += "<textarea rows=\'2\' class=\'form-control form-control-sm doc-field\'" + attributes +
					" placeholder=\'[&quot;a&quot;, &quot;b&quot;]\'></textarea>";
			} else if (type === "object") {
				html += "<textarea rows=\'3\' class=\'form-control form-control-sm doc-field\'" + attributes +
					" spellcheck=\'false\' placeholder=\'{&quot;key&quot;: &quot;value&quot;}\'></textarea>";
			} else if (type === "enum") {
				var values = [];
				try { values = JSON.parse(row.dataset.values || "[]"); } catch (e) {}
				html += "<select class=\'form-control form-control-sm doc-field\'" + attributes + "><option value=\'\'>" + esc(T.empty) + "</option>";
				values.forEach(function (value) { html += "<option value=\'" + esc(value) + "\'>" + esc(value) + "</option>"; });
				html += "</select>";
			} else if (type === "bool") {
				html += "<select class=\'form-control form-control-sm doc-field\'" + attributes + "><option value=\'\'>" + esc(T.empty) +
					"</option><option value=\'true\'>true</option><option value=\'false\'>false</option></select>";
			} else {
				html += "<input type=\'text\' class=\'form-control form-control-sm doc-field\'" + attributes + " autocomplete=\'off\' spellcheck=\'false\'>";
			}
			html += "</div>";
		});
		return html + "</div>";
	}

	// A JSON array is taken as written; a plain line such as "a, b" is split
	// on commas for a list of words. Anything else that opens a bracket is a
	// broken JSON attempt and comes back as null so the caller can say so.
	function parseList(text) {
		try {
			var parsed = JSON.parse(text);
			if (Array.isArray(parsed)) { return parsed; }
		} catch (e) {}
		if (text.indexOf("[") > -1 || text.indexOf("{") > -1) { return null; }
		return text.split(",").map(function (item) { return item.trim(); })
			.filter(function (item) { return item !== ""; });
	}

	// An object field has to be a JSON object: an array, a number or plain
	// text comes back as null so the caller can name the field.
	function parseObject(text) {
		try {
			var parsed = JSON.parse(text);
			if (parsed !== null && typeof parsed === "object" && !Array.isArray(parsed)) { return parsed; }
		} catch (e) {}
		return null;
	}

	function showProblem(panel, text) {
		var box = panel.querySelector(".doc-problem");
		box.textContent = text;
		box.classList.remove("d-none");
	}

	function openPanel(endpoint, panel) {
		panel.classList.remove("d-none");
		panel.innerHTML = fieldsFor(endpoint) +
			"<button type=\'button\' class=\'btn btn-sm btn-solid theme-primary doc-send\'>" + esc(T.send) + "</button>" +
			"<div class=\'doc-problem fg-danger mt-3 d-none\'></div>" +
			"<pre class=\'mt-3 d-none\' tabindex=\'0\' role=\'region\' aria-label=\'" + esc(T.response) + "\'></pre>";
		panel.querySelector(".doc-send").addEventListener("click", function () {
			send(endpoint, panel, this);
		});
	}

	function toggle(endpoint) {
		var panel = endpoint.querySelector(".doc-try-panel");

		if (!settings.hasCredential()) {
			// The warning stands in for the fields; a second click on Try it
			// closes it again, like it closes an open panel.
			if (!panel.classList.contains("d-none") && !panel.querySelector(".doc-send")) {
				panel.classList.add("d-none");
				return;
			}
			panel.classList.remove("d-none");
			panel.innerHTML = "<div class=\'alert theme-warning py-3 px-5 small mb-0\'>" + esc(settings.missing) + "</div>";
			return;
		}

		if (panel.classList.contains("d-none") || !panel.querySelector(".doc-send")) {
			openPanel(endpoint, panel);
			return;
		}

		panel.classList.add("d-none");
	}

	function send(endpoint, panel, button) {

		var method = endpoint.dataset.method;
		var path = endpoint.dataset.path;
		var output = panel.querySelector("pre");
		var body = {};
		var query = [];
		var hasBody = false;
		var problem = null;

		panel.querySelector(".doc-problem").classList.add("d-none");

		panel.querySelectorAll(".doc-field").forEach(function (field) {
			if (problem !== null) { return; }
			var name = field.dataset.name;
			var where = field.dataset.where;
			var value = field.value;

			// A path placeholder has to be filled: the address is not an
			// address without it, and the router would answer 404 for a
			// literal "{id}" rather than say which value was missing.
			if (where === "path") {
				if (value.trim() === "") {
					problem = T.pathMissing.replace("%NAME%", name);
					return;
				}
				path = path.replace("{" + name + "}", encodeURIComponent(value.trim()));
				return;
			}

			if (value === "") { return; }

			if (where === "query" || method === "GET") {
				query.push(encodeURIComponent(name) + "=" + encodeURIComponent(value));
			} else if (field.dataset.type === "list") {
				// The router casts booleans and integers from their string
				// form, so those travel as typed; a list has to arrive as a
				// JSON array or validation rejects it, hence the parsing here.
				var list = parseList(value);
				if (list === null) {
					problem = T.listUnreadable.replace("%NAME%", name);
					return;
				}
				body[name] = list;
				hasBody = true;
			} else if (field.dataset.type === "object") {
				var object = parseObject(value);
				if (object === null) {
					problem = T.objectUnreadable.replace("%NAME%", name);
					return;
				}
				body[name] = object;
				hasBody = true;
			} else {
				body[name] = value;
				hasBody = true;
			}
		});

		if (problem !== null) {
			showProblem(panel, problem);
			return;
		}

		if (query.length) { path += "?" + query.join("&"); }

		button.disabled = true;
		output.classList.remove("d-none");
		output.textContent = T.sending;

		var started = performance.now();

		settings.getCredential().then(function (c) {

			if (!c) { throw new Error(T.noCredential); }

			// X-Requested-With keeps a 401 readable: without it the browser
			// answers the challenge header with its own login dialog.
			var options = { method: method, headers: {
				"Authorization": "Basic " + btoa(c.key + ":" + c.secret),
				"X-Requested-With": "XMLHttpRequest" } };

			if (method !== "GET" && hasBody) {
				options.headers["Content-Type"] = "application/json";
				options.body = JSON.stringify(body);
			}

			return fetch(settings.base + path, options).then(function (response) {
				return response.text().then(function (text) {
					var pretty = text;
					try { pretty = JSON.stringify(JSON.parse(text), null, 2); } catch (e) {}
					if (response.status === 204 || pretty === "") { pretty = T.noContent; }

					var lines = [method + " " + path,
						response.status + " · " + Math.round(performance.now() - started) + " " + T.ms];

					// The rate limit counters and the wait the API asks for
					// are the headers an integrator has to read, so they are
					// printed where they can be seen.
					var limit = response.headers.get("X-RateLimit-Limit");
					var remaining = response.headers.get("X-RateLimit-Remaining");
					var reset = response.headers.get("X-RateLimit-Reset");
					var retry = response.headers.get("Retry-After");
					if (limit !== null || remaining !== null) {
						lines.push(T.rateLimit + ": " + (remaining === null ? "?" : remaining) + "/" + (limit === null ? "?" : limit) +
							(reset !== null ? " · " + new Date(parseInt(reset, 10) * 1000).toISOString() : ""));
					}
					if (retry !== null) { lines.push(T.retry.replace("%VALUE%", retry)); }
					var requestId = response.headers.get("X-Request-Id");
					if (requestId !== null) { lines.push("X-Request-Id: " + requestId); }

					output.textContent = lines.join("\\n") + "\\n\\n" + pretty;
				});
			});

		}).catch(function (error) {
			output.textContent = String(error && error.message ? error.message : error);
		}).then(function () {
			button.disabled = false;
		});

	}

	// A parameter, event or code table scrolls sideways in its holder on a
	// narrow screen. While it does, the holder is a named Tab stop so the
	// arrow keys can scroll it (Safari never focuses a scroller by itself);
	// when it fits, the stop goes, so Tab does not land on a box with
	// nothing to scroll. The name is the endpoint and the table heading.
	function markScrollers(root) {
		(root || document).querySelectorAll(".doc-params").forEach(function (holder) {
			if (holder.scrollWidth > holder.clientWidth) {
				var endpoint = holder.closest(".doc-ep");
				var path = endpoint ? endpoint.querySelector(".doc-path") : null;
				var heading = holder.querySelector(".doc-params-h");
				holder.setAttribute("tabindex", "0");
				holder.setAttribute("role", "region");
				holder.setAttribute("aria-label", (path ? path.textContent.trim() + " – " : "") + (heading ? heading.textContent.trim() : ""));
			} else {
				holder.removeAttribute("tabindex");
				holder.removeAttribute("role");
				holder.removeAttribute("aria-label");
			}
		});
	}

	var resizeBound = false;
	var resizeTimer = null;

	// Wires every Try button under root (the document when omitted). Safe to
	// call again after new blocks were inserted: a button is bound once.
	function init(options, root) {
		settings = options;
		markScrollers(root);
		if (!resizeBound) {
			resizeBound = true;
			window.addEventListener("resize", function () {
				clearTimeout(resizeTimer);
				resizeTimer = setTimeout(function () { markScrollers(); }, 200);
			});
		}
		(root || document).querySelectorAll(".doc-try-btn").forEach(function (button) {
			if (button.dataset.bound) { return; }
			button.dataset.bound = "1";
			button.addEventListener("click", function () { toggle(button.closest(".doc-ep")); });
		});
	}

	// Closes and empties every Try panel - for when the credential is gone.
	function reset(root) {
		(root || document).querySelectorAll(".doc-try-panel").forEach(function (panel) {
			panel.classList.add("d-none");
			panel.innerHTML = "";
		});
	}

	return { init: init, reset: reset, parseList: parseList };

})();
';

}
