<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The response contract: one JSON shape, real HTTP status codes, one exit path.
//
// The previous surface answered every outcome with 200 and an English string in
// a "message" field, so a client could not tell "no such product" from "your key
// is wrong" without parsing prose, and no HTTP client, retry policy or generated
// SDK could work with it at all. Everything here exists to make the status line
// carry the meaning and the body carry a stable machine-readable code.

if (!defined('PG_API_ENTRY')) {
	exit;
}

// Codes are stable identifiers and stay English: they are compared in client
// code and must never change with the panel's language. The human sentence
// beside each one is translated.
function api_status_text($code) {

	$texts = array(
		200 => 'OK',
		201 => 'Created',
		202 => 'Accepted',
		204 => 'No Content',
		206 => 'Partial Content',
		304 => 'Not Modified',
		400 => 'Bad Request',
		401 => 'Unauthorized',
		403 => 'Forbidden',
		404 => 'Not Found',
		405 => 'Method Not Allowed',
		409 => 'Conflict',
		410 => 'Gone',
		412 => 'Precondition Failed',
		413 => 'Payload Too Large',
		416 => 'Range Not Satisfiable',
		422 => 'Unprocessable Entity',
		429 => 'Too Many Requests',
		500 => 'Internal Server Error',
		503 => 'Service Unavailable'
	);

	return isset($texts[$code]) ? $texts[$code] : 'Internal Server Error';

}

// What a write has to say beside its answer, as plain sentences: a handler
// notes them before api_dry_run_stop(), and the success or the rehearsal
// carries them in warnings; a refusal does not. A handler that notes an empty
// list has the field in every answer. null for a request that noted nothing.
function api_answer_warnings($add = null) {

	static $noted = null;

	if ($add !== null) {

		$noted = array_merge(($noted === null) ? array() : $noted, array_values((array)$add));

	}

	return $noted;

}

// An answer with those sentences after the ones the handler wrote itself.
function api_answer_warned($body, $warnings) {

	if (($warnings === null) || !is_array($body) || (!empty($body) && (array_values($body) === $body))) {

		return $body;

	}

	$body['warnings'] = array_merge((isset($body['warnings']) && is_array($body['warnings'])) ? $body['warnings'] : array(), $warnings);

	return $body;

}

// The single exit. Everything that answers a request comes through here, which
// is what guarantees the log line is written exactly once and that no handler
// can return without one.
function api_send($status_code, $body, $error_code = '') {

	// A stored title that names a record is read by the scopes of the caller
	// and by what its person may see.
	// Before anything else, so an ETag, an MCP answer and a repeated request
	// are made of what is read.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');

	$body = ws_app_answer_as_read($body, function () {

		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
		return ws_change_reader_scopes();

	}, function () {

		$app = function_exists('api_current_app') ? api_current_app() : null;

		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

		return is_array($app) ? ws_viewer((array) ($app['owner'] ?? array())) : null;

	});

	// An answer read inside this request (api_current_etag()) is handed back
	// before anything is printed, sent or logged.
	if (api_send_capture()) {

		throw new ApiAnswerCaptured($status_code, $body);

	}

	// A call of the Site keeper's run is given no more of a customer than its
	// work needs, and is counted, with what it was told
	// (includes/workspace/site_keeper_outside.php).
	if (function_exists('ws_keeper_outside_heard')) {

		$body = ws_keeper_outside_least($status_code, $body);
		ws_keeper_outside_heard($status_code, $body);

	}

	// A write of Claude's that went to a wider place leaves its line
	// (includes/workspace/api_claude_wider.php).
	if (($status_code >= 200) && ($status_code < 300) && function_exists('ws_api_claude_wider_line')) {

		ws_api_claude_wider_line(false);

	}

	if (($status_code >= 200) && ($status_code < 300)) {

		$body = api_answer_warned($body, api_answer_warnings());

	}

	// What the items of a list held that nobody reads (router.php). Before the
	// hook and the Idempotency-Key's record, so an MCP client and a retry read
	// it too.
	if (($status_code >= 200) && ($status_code < 300) && function_exists('api_unread_answered')) {

		$body = api_unread_answered($body, api_unread_note());

		$body = api_null_answered($body, api_null_note());

	}

	// Anything the shared code printed on the way here - a notice out of
	// functions.php, a stray warning - is in the buffer and would sit in front
	// of the JSON and make it unparseable. That is precisely how the previous
	// surface broke: an undefined variable in a logging call put a PHP warning
	// ahead of the body on every write. Keep the buffer for the log when
	// debugging is on, drop it either way.
	$stray = '';

	if (ob_get_level() > 0) {

		$stray = (string)ob_get_clean();

	}

	if ($stray !== '' && defined('DEBUG') && DEBUG) {

		$body['_debug_output'] = $stray;

	}

	// A route run by the MCP endpoint answers inside a JSON-RPC result rather
	// than as a response of its own (includes/mcp/tools.php). The request is
	// logged as any other; the answer is written by the hook, which exits.
	$hook = api_send_hook();

	if ($hook !== null) {

		require_once(PG_FUNCTIONS_DIR . '/includes/api/log.php');
		api_log_request($status_code, $error_code);

		call_user_func($hook, $status_code, $body);

		exit();

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');

	// A read may ask for part of each record (?fields=) and may already hold
	// the answer (If-None-Match). Both are settled on the finished body, so
	// every endpoint gets them without a line of its own - see the two helpers
	// below.
	$read = (($status_code === 200) && (api_request_method() === 'GET'));

	if ($read) {

		$body = api_response_fields($body);

	}

	$json = ($status_code !== 204) ? api_json_encode($body) : '';

	// An answer that cannot be written as JSON at all (INF, NAN) would go out
	// with its status and no body: no code, no request id, and on a read an
	// ETag every such answer shared. The operator finds the reason in the
	// error log; the client gets the contract's shape.
	if ($json === null) {

		if (function_exists('pg_error_write') && function_exists('pg_error_entry')) {

			pg_error_write(pg_error_entry(
				'warning',
				'E_USER_WARNING',
				'API: the answer to ' . api_request_method() . ' ' . api_request_path() . ' could not be encoded as JSON: ' . json_last_error_msg(),
				__FILE__,
				__LINE__,
				array()));

		}

		$status_code = 500;

		$error_code = 'server_error';

		$read = false;

		$body = array('error' => array(
			'code'       => 'server_error',
			'message'    => lang('A system error occurred.'),
			'request_id' => api_request_id()
		));

		$json = (string)api_json_encode($body);

	}

	if ($read) {

		$etag = api_etag_of_json((string)$json);

		api_extra_headers('ETag', $etag);

		if (api_etag_matches($etag)) {

			$status_code = 304;

		}

	}

	// A new record's address, where a GET route reads it.
	$extra = api_extra_headers();

	if (($status_code === 201) && !isset($extra['Location'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/api/manners.php');
		$location = api_location_path(api_request_path(), $body, api_get_route_patterns());

		if ($location !== '') {

			require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
			api_extra_headers('Location', api_openapi_base_url() . $location);

		}

	}

	// The language of error.message (api/api-meta-language-timezone.md).
	$language = function_exists('api_text_language') ? api_answer_language($body, api_text_language()) : '';

	if ($language !== '') {

		api_extra_headers('Content-Language', $language);

	}

	$head = api_request_is_head();

	if (!headers_sent()) {

		header('Content-Type: application/json; charset=utf-8');

		header('X-Request-Id: ' . api_request_id());

		// An integration reads its own data; a cache or a shared proxy holding
		// on to it is a leak, not a saving.
		header('Cache-Control: no-store');

		pg_send_nosniff();

		// HEAD answers the length the GET body would have.
		if ($head && ($status_code !== 204) && ($status_code !== 304)) {

			header('Content-Length: ' . strlen((string)$json));

		}

		foreach (api_with_exposed_headers(api_extra_headers()) as $name => $value) {

			header($name . ': ' . $value);

		}

		// PHP's own status line, so this works under CGI, FastCGI and mod_php
		// alike without depending on SAPI-specific behaviour.
		http_response_code($status_code);

	}

	// Recorded before the body goes out, so a client that retries the instant it
	// receives the answer already finds it on file.
	if (function_exists('api_idempotency_finish')) {

		api_idempotency_finish($status_code, $body);

	}

	api_log_request($status_code, $error_code);

	if (($status_code !== 204) && ($status_code !== 304) && !$head) {

		echo $json;

	}

	exit();

}

// The answer as JSON text, or null when it cannot be written as JSON.
//
// A string that is not valid UTF-8 - a form field from a client that encodes
// Windows-1254, a value read back from a damaged row - made json_encode()
// return false for the whole answer. Such bytes, in keys and values, are
// written as U+FFFD on every PHP version (pg_json_encode_answer(), shared with
// the MCP server). What still cannot be encoded (INF, NAN) answers null.
function api_json_encode($body) {

	return pg_json_encode_answer($body);

}

// While on, api_send() throws its answer as an ApiAnswerCaptured instead of
// answering: a GET route is run inside an update to read the record's current
// ETag (includes/api/preconditions.php).
function api_send_capture($on = null) {

	static $capturing = false;

	if ($on !== null) {

		$capturing = (bool)$on;

	}

	return $capturing;

}

class ApiAnswerCaptured extends Exception {

	public $status;

	public $body;

	public function __construct($status, $body) {

		parent::__construct('HTTP ' . (int)$status);

		$this->status = (int)$status;

		$this->body = $body;

	}

}

// The weak ETag of a JSON answer: a digest of the exact bytes sent.
function api_etag_of_json($json) {

	return 'W/"' . substr(sha1((string)$json), 0, 32) . '"';

}

// Where api_send() hands its answer instead of sending it, when set.
function api_send_hook($hook = null) {

	static $current = null;

	if ($hook !== null) {

		$current = $hook;

	}

	return $current;

}

// The fields a read asked for, applied to its answer.
//
// ?fields=id,name,price keeps those top-level fields of each record - of every
// row of a listing (api_route_returns_listing()), or of the one record a
// single read returns - and drops the rest before the answer is encoded. It
// is how a phone on a slow connection asks a listing for the three columns its
// screen draws rather than the forty the record has. id is always kept,
// because a row without it cannot be told apart from the others. A name the
// record does not have is not an error: it is simply not there, which is also
// what an older site answers for a field a newer one added.
//
// The descriptions of the API are left whole; they are documents, not records.
function api_response_fields($body) {

	require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
	$route = api_current_route();

	if (!is_array($body) || !is_array($route) || in_array($route['id'], array('openapi', 'docs.endpoints'), true)) {

		return $body;

	}

	$raw = isset($_GET['fields']) ? $_GET['fields'] : '';

	if (!is_string($raw) || (trim($raw) === '')) {

		return $body;

	}

	$keep = array('id' => true);

	foreach (explode(',', $raw) as $name) {

		$name = trim($name);

		if ($name !== '') {

			$keep[$name] = true;

		}

	}

	$trim = function ($record) use ($keep) {

		return api_response_fields_kept($record, $keep);

	};

	require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');

	// A listing is trimmed row by row and keeps the rest of its envelope: page,
	// and what a route declares beside data, such as the event catalogue of
	// GET /webhooks. Read as one record, that answer kept neither data nor
	// events, and ?fields=url came back as [].
	if (isset($body['data']) && is_array($body['data'])
		&& (array_key_exists('page', $body) || api_route_returns_listing($route))) {

		$body['data'] = array_map($trim, $body['data']);

		return $body;

	}

	return $trim($body);

}

// One record, or one row of a listing, with the named fields alone. With none
// of them and no id it is still an object, never an empty list.
function api_response_fields_kept($record, $keep) {

	if (!is_array($record)) {

		return $record;

	}

	$kept = array_intersect_key($record, $keep);

	return (($kept === array()) && !empty($record) && (array_values($record) !== $record)) ? (object)array() : $kept;

}

// Whether the caller already holds this answer.
//
// The ETag is a digest of the exact bytes that would be sent, so it changes when
// anything in the answer changes and not otherwise. A client that sends it back
// in If-None-Match is answered 304 with no body when nothing has changed -
// polling the unread count or re-reading a list on every screen open then costs
// a status line instead of the list. The comparison is the weak one (RFC 9110
// 8.8.3.2): the W/ marker is ignored on both sides, since a proxy may add or
// drop it.
//
// Nothing is cached on the server, and Cache-Control stays no-store: the
// saving is the transfer, and the copy the client keeps is its own.
function api_etag_matches($etag) {

	require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
	$header = api_header('If-None-Match');

	if ($header === '') {

		return false;

	}

	if (trim($header) === '*') {

		return true;

	}

	$bare = preg_replace('#^W/#', '', $etag);

	foreach (explode(',', $header) as $candidate) {

		if (preg_replace('#^W/#', '', trim($candidate)) === $bare) {

			return true;

		}

	}

	return false;

}

// The one exit for an HTML answer. The console at /docs is the only route that
// answers with a document rather than JSON; it goes through the same buffer
// reset and writes the same log row as api_send(), so a stray warning cannot
// land in front of the markup and the request is counted like any other.
//
// The page carries an inline script and stylesheet of its own and loads the
// panel's bundled Bootstrap files from this site; the policy allows exactly
// that and nothing from anywhere else. The frame and referrer headers are
// there because a key is typed into this page: it must not be embeddable in
// another site's frame, and its address must not travel with a link click.
function api_send_html($status_code, $html) {

	if (ob_get_level() > 0) {

		ob_end_clean();

	}

	if (!headers_sent()) {

		header('Content-Type: text/html; charset=utf-8');

		header('X-Request-Id: ' . api_request_id());

		header('Cache-Control: no-store');

		pg_send_nosniff();

		header('X-Frame-Options: DENY');

		header('Referrer-Policy: no-referrer');

		header("Content-Security-Policy: default-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");

		foreach (api_extra_headers() as $name => $value) {

			header($name . ': ' . $value);

		}

		http_response_code($status_code);

	}

	api_log_request($status_code, '');

	if (!api_request_is_head()) {

		echo $html;

	}

	exit();

}

// The one exit for a file. A record is JSON and goes through api_send(); a file
// a record points at - a picture posted in a channel - is sent as its own bytes,
// so a phone can show it or save it without decoding a JSON string first, and a
// large one is never held in memory three times over. It writes the same log
// row as api_send(), and every output buffer is dropped first: a stray warning
// must not land inside the file, and a buffer would hold the whole file.
//
// The ETag is the file's address, size and modification time, so a client that
// kept its copy is answered 304 with no body. Cache-Control is private and
// no-store as for every answer: the copy the client keeps is its own. A type a
// browser shows (a picture, a PDF) may go inline; everything else is an
// attachment, and nosniff keeps a browser from reading it as anything else.
//
// A Range header gets that part of the file alone (206), so a player starts a
// video from its first bytes and jumps ahead without fetching the rest; If-Range
// with an ETag that no longer matches gets the whole file instead, so a part of
// the old file is never stitched onto the new one. If-None-Match is settled
// first, as RFC 9110 13.2.2 orders them.
function api_send_file($path, $mime, $file_name, $inline = false) {

	// A buffer PHP will not let go of (zlib.output_compression) ends the loop
	// rather than spinning on it.
	while ((ob_get_level() > 0) && @ob_end_clean()) {

	}

	clearstatcache(true, $path);

	$size = (int)@filesize($path);

	$etag = '"' . substr(sha1($path . '|' . $size . '|' . (int)@filemtime($path)), 0, 32) . '"';

	$status_code = api_etag_matches($etag) ? 304 : 200;

	$range = null;

	if ($status_code === 200) {

		$range = pg_http_range_answer(api_header('Range'), api_header('If-Range'), array($etag), $size);

		if ($range === false) {

			$status_code = 416;

		} elseif (is_array($range)) {

			$status_code = 206;

		}

	}

	if (!headers_sent()) {

		header('X-Request-Id: ' . api_request_id());

		header('Cache-Control: private, no-store');

		pg_send_nosniff();

		header('ETag: ' . $etag);

		header('Accept-Ranges: bytes');

		foreach (api_with_exposed_headers(api_extra_headers()) as $name => $value) {

			header($name . ': ' . $value);

		}

		if (($status_code === 200) || ($status_code === 206)) {

			// A name in plain letters for old clients beside the real one
			// (RFC 6266); neither can break out of the header.
			$ascii = trim(preg_replace('/[^A-Za-z0-9._ -]+/', '_', (string)$file_name));

			header('Content-Type: ' . $mime);

			header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . (($ascii !== '') ? $ascii : 'file') . '"; filename*=UTF-8\'\'' . rawurlencode((string)$file_name));

		}

		if ($status_code === 200) {

			header('Content-Length: ' . $size);

		} elseif ($status_code === 206) {

			header('Content-Range: ' . pg_http_content_range($range, $size));

			header('Content-Length: ' . ($range[1] - $range[0] + 1));

		} elseif ($status_code === 416) {

			header('Content-Range: ' . pg_http_content_range(false, $size));

			header('Content-Length: 0');

		}

		http_response_code($status_code);

	}

	api_log_request($status_code, '');

	if (api_request_is_head()) {

		exit();

	}

	if ($status_code === 200) {

		readfile($path);

	} elseif ($status_code === 206) {

		pg_http_send_file_part($path, $range[0], $range[1] - $range[0] + 1);

	}

	exit();

}

// Headers collected during the request (rate limit counters, Retry-After,
// Location) and flushed by api_send(). Kept in one place so a handler can add
// one without reaching for header() and losing it to the buffer reset.
function api_extra_headers($name = null, $value = null) {

	static $headers = array();

	if ($name === null) {

		return $headers;

	}

	// A whole set in place of the current one: POST /batch puts back the
	// headers an entry added (includes/api/resources/batch.php).
	if (is_array($name)) {

		$headers = $name;

		return $headers;

	}

	$headers[$name] = $value;

	return $headers;

}

// A per-request identifier, echoed in the X-Request-Id header and stored on the
// log row. It is what turns "the API failed this morning" into one row.
function api_request_id() {

	static $id = '';

	if ($id === '') {

		if (function_exists('random_bytes')) {

			$id = bin2hex(random_bytes(16));

		} else {

			$id = md5(uniqid((string)mt_rand(), true));

		}

	}

	return $id;

}

function api_ok($data, $status_code = 200) {

	api_send($status_code, $data);

}

// A page of a collection. next_cursor is null on the last page, which is what a
// client loops on. A list cut without a cursor for the rest says so with $cut:
// has_more is then true and next_cursor null, and the client goes on as the
// route's description says (since_id, a narrower filter) or stops. total is absent unless it was asked for, because COUNT(*)
// over a large catalogue on every poll costs more than it tells. A listing may
// carry a field or two of its own beside data and page ($extra, declared next
// to 'list' in its route's returns), such as the inbox's reload.
function api_ok_list($rows, $limit, $next_cursor = null, $total = null, $extra = array(), $cut = false) {

	$page = array(
		'limit'       => (int)$limit,
		'has_more'    => ($next_cursor !== null) || $cut,
		'next_cursor' => $next_cursor
	);

	if ($total !== null) {

		$page['total'] = (int)$total;

	}

	api_send(200, array('data' => array_values($rows), 'page' => $page) + (array)$extra);

}

// The only way to fail. $code is the stable machine identifier, $message the
// translated sentence, $field the offending input when there is one, $errors
// every refused field when the router found more than one way the call was
// wrong (api_fail_field_errors()), $id the record already there that a conflict
// is about, for a client that goes on with it, $more further fields of one code.
function api_fail($status_code, $code, $message, $field = null, $errors = null, $id = null, $more = array()) {

	// Claude's own key without the number of the request it works on is told
	// to send it (includes/workspace/api_claude.php).
	if (($status_code === 404) && function_exists('ws_api_claude_request_missing')) {

		$message = ws_api_claude_request_missing() ?: $message;

	}

	// Loaded by api_validate_input(); a refusal before it is none of its.
	if (function_exists('api_permanent_fail_message')) {

		$message = api_permanent_fail_message($code, $message);

	}

	$error = array(
		'code'       => $code,
		'message'    => $message,
		'request_id' => api_request_id()
	);

	if ($field !== null) {

		$error['field'] = $field;

	}

	if (is_array($errors) && !empty($errors)) {

		$error['errors'] = array_values($errors);

	}

	if ($id !== null) {

		$error['id'] = (int)$id;

	}

	$error += $more;

	// Where to read about it, on the failures that are about how the call was
	// made rather than about the record it asked for. A 404 for product 91 is
	// answered by the catalogue, not by the documentation, and a link on it
	// would be noise on the one error integrations see most.
	if (in_array($status_code, array(400, 401, 403, 405, 422, 429), true)
		&& function_exists('api_openapi_base_url')) {

		$error['docs'] = api_openapi_base_url() . '/docs';

	}

	// What to do next, in English, and the guide section that explains it,
	// from the registry by code (includes/fn/agent_guide_hints.php).
	$error = api_error_with_hint($error, $code);

	// Refused for want of a valid token: say where one is to be had, the way
	// an OAuth client expects to find out (includes/oauth/server.php).
	if (($status_code === 401) && function_exists('pg_oauth_bearer_challenge')) {

		$challenge = pg_oauth_bearer_challenge();

		if ($challenge !== '') {

			api_extra_headers('WWW-Authenticate', $challenge);

		}

	}

	// A Bearer token refused while OAuth is off still gets its scheme named.
	if ($status_code === 401) {

		$extra = api_extra_headers();

		require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/api/manners.php');
		$fallback = isset($extra['WWW-Authenticate']) ? '' : api_bearer_challenge_fallback(api_header('Authorization'));

		if ($fallback !== '') {

			api_extra_headers('WWW-Authenticate', $fallback);

		}

	}

	api_send($status_code, array('error' => $error), $code);

}

// An error object with hint and guide added when the registry holds its code;
// unchanged otherwise. Kept apart from api_fail(), which exits, so a test can
// read it.
function api_error_with_hint($error, $code) {

	if (!function_exists('pg_agent_guide_hint')) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');

	}

	$found = pg_agent_guide_hint((string)$code);

	if ($found !== null) {

		$error['hint'] = $found['hint'];

		$error['guide'] = $found['guide'];

	}

	return $error;

}

// Failures common enough to be worth naming, so that every handler reports the
// same code for the same situation.

function api_fail_unauthorized($message = '') {

	// The reason is deliberately not narrowed. "No such key" and "wrong secret"
	// answered differently is a way to enumerate valid keys.
	if ($message === '') {

		$message = lang('Invalid credentials.');

	}

	// The challenge header makes a browser put its own login dialog in front
	// of the answer, and a script that made the request through fetch() never
	// sees the response until the dialog is dismissed - the console at /docs
	// would hang on a mistyped secret. A request that identifies itself as
	// script-made is therefore answered without it; a command-line client or a
	// generated SDK never sends that header and keeps the challenge.
	api_basic_challenge();

	api_fail(401, 'unauthorized', $message);

}

// The Basic challenge on a 401, unless the call is script-made
// (api_basic_challenge_wanted()). A Bearer challenge api_fail() adds while
// OAuth is on takes its place.
function api_basic_challenge() {

	if (api_basic_challenge_wanted(api_header('X-Requested-With'))) {

		api_extra_headers('WWW-Authenticate', 'Basic realm="Pinegrap API"');

	}

}

// Whether the refusal of $needed is kept for a card under Claude's answer.
// Asked only for an application's own key, never for a person's device.
function api_fail_scope_card($needed) {

	if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !api_current_app() || (api_current_device() !== null)) {

		return false;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	return function_exists('ws_ai_permission_claude_stop') && ws_ai_permission_claude_stop($needed);

}

// A permission of a module that is switched off is refused with that, as the
// calendar routes always meant to (api_calendars_require()): "does not hold
// the permission" sent the key's owner to grant one it already had.
function api_fail_scope($needed) {

	require_once(dirname(__FILE__) . '/scopes.php');

	$off = api_scope_module_off(
		$needed,
		api_scope_shop_open($needed),
		!defined('CALENDARS') || (CALENDARS === true));

	if ($off === 'ecommerce') {

		api_fail(503, 'service_unavailable', lang('The shop is switched off on this site.'));

	}

	if ($off === 'calendars') {

		api_fail(503, 'service_unavailable', lang('Calendars are switched off on this site.'));

	}

	$message = lang(array(
		'string' => 'This application does not hold the {var:1} permission.',
		'vars'   => $needed
	));

	if ($needed === 'customers:addresses') {

		$message .= ' ' . lang('The addresses a subscription can be sent to, with their numbers, are on the Subscriptions screen of the panel.');

	}

	// Claude at work on a person's request: its answer carries a card that
	// asks for the permission (assistant_permission_card.php).
	if (api_fail_scope_card($needed)) {

		$message .= ' ' . ws_ai_permission_note();

	}

	api_fail(403, 'insufficient_scope', $message);

}

function api_fail_not_found($what = '') {

	if ($what === '') {

		$what = lang('Resource');

	}

	api_fail(404, 'not_found', lang(array('string' => '{var:1} not found.', 'vars' => $what)));

}

// Refuses a text longer than its column holds on this site: the schema's
// max_length is the open version's, and a column its upgrade has not widened
// yet would keep the text without its end.
function api_fail_text_too_long($field, $value, $length) {

	if (mb_strlen((string)$value) > $length) {

		api_fail_field_errors(array(api_field_error($field, 'too_long', lang(array(
			'string' => '{var:1} is longer than the {var:2} characters accepted.',
			'vars'   => array($field, $length)
		)))));

	}

}

function api_fail_validation($message, $field = null) {

	api_fail(422, 'validation_failed', $message, $field);

}

function api_fail_server($message = '') {

	if ($message === '') {

		$message = lang('A system error occurred.');

	}

	api_fail(500, 'server_error', $message);

}

/* ---------------------------------------------------------------------------
   Cursor pagination
   ---------------------------------------------------------------------------
   Offset paging over a table that is being written to skips and repeats rows:
   insert one product while a sync is on page three and page four starts one row
   late. The cursor is the sort key of the last row handed out - a timestamp and
   an id, the id breaking ties between rows written in the same second - so the
   next page resumes exactly where the previous one stopped no matter what has
   been inserted in between.
   --------------------------------------------------------------------------- */

function api_cursor_encode($sort_value, $id) {

	$packed = json_encode(array('v' => (int)$sort_value, 'i' => (int)$id));

	return rtrim(strtr(base64_encode($packed), '+/', '-_'), '=');

}

// Returns array('v' => int, 'i' => int) or null when the cursor is missing or
// unreadable. A damaged cursor is a client mistake, so the caller answers 400
// rather than silently starting from the beginning and re-sending every row.
function api_cursor_decode($cursor) {

	$cursor = trim((string)$cursor);

	if ($cursor === '') {

		return null;

	}

	$padded = strtr($cursor, '-_', '+/');

	$remainder = strlen($padded) % 4;

	if ($remainder > 0) {

		$padded .= str_repeat('=', 4 - $remainder);

	}

	$decoded = base64_decode($padded, true);

	if ($decoded === false) {

		return null;

	}

	$parsed = json_decode($decoded, true);

	if (!is_array($parsed) || !isset($parsed['v']) || !isset($parsed['i'])) {

		return null;

	}

	return array('v' => (int)$parsed['v'], 'i' => (int)$parsed['i']);

}

/* ---------------------------------------------------------------------------
   Value formatting
   --------------------------------------------------------------------------- */

// Money crosses the wire as an integer count of minor units, never a decimal
// string and never a float. The previous surface accepted lira on the way in
// and returned lira on one endpoint, kurus on another; one of those had to be
// wrong in any given client.
function api_money($minor_units) {

	// The Site keeper's agent writes the amount as a visitor sees it
	// (includes/workspace/site_keeper_outside.php).
	if (function_exists('ws_keeper_outside_money')) {
		ws_keeper_outside_money(false, (int)$minor_units);
	}

	return (int)$minor_units;

}

// Timestamps cross the wire as ISO-8601 UTC. The unix integer is kept beside it
// because the store works in unix internally and a client that already has that
// habit should not have to parse a string back.
function api_time($unix) {

	$unix = (int)$unix;

	if ($unix <= 0) {

		return null;

	}

	return gmdate('Y-m-d\TH:i:s\Z', $unix);

}
