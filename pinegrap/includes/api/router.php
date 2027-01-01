<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Reading the request, matching it to a route, and checking its input.
//
// Routing is on the path and the HTTP verb rather than an action parameter, so
// the same resource reads and writes through one address and the verb says which.
// The path arrives through PATH_INFO, which every server hands to PHP without a
// rewrite rule - the software is installed on IIS as often as on Apache, and an
// API that only works where mod_rewrite is available is an API that half the
// installations cannot use.

if (!defined('PG_API_ENTRY')) {
	exit;
}

// The four readers below take a value as well as giving one: the MCP endpoint
// (includes/mcp/) runs a route inside its own request, and sets the verb, the
// path, the input and the headers that route would have arrived with before
// anything reads them.
function api_request_method($set = null) {

	static $method = '';

	if ($set !== null) {

		$method = strtoupper((string)$set);

	}

	if ($method !== '') {

		return $method;

	}

	$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';

	// HEAD is the GET of the same address; api_send() leaves the body out
	// (api_request_is_head()).
	$method = api_route_method($method);

	// Some managed hosts and corporate proxies drop PATCH and DELETE outright.
	// The override header is the usual way round it and is honoured only on a
	// POST, so it can never widen what a GET is allowed to do.
	if ($method === 'POST') {

		$override = strtoupper(trim(api_header('X-HTTP-Method-Override')));

		if (in_array($override, array('PATCH', 'PUT', 'DELETE'), true)) {

			$method = $override;

		}

	}

	return $method;

}

// The part after the entry point: /products/12 out of
// .../integration.php/products/12. The query fallback is for the rare server
// that will not populate PATH_INFO at all.
function api_request_path($set = null) {

	static $path = null;

	if ($set !== null) {

		$path = (string)$set;

	}

	if ($path !== null) {

		return $path;

	}

	$path = isset($_SERVER['PATH_INFO']) ? (string)$_SERVER['PATH_INFO'] : '';

	// IIS does not always set PATH_INFO, and when it does not it puts the WHOLE
	// original URL into ORIG_PATH_INFO - script name included. Read raw, a call
	// to the bare entry point therefore arrives as the route
	// "/pinegrap/integration.php", which is answered "no such endpoint" and
	// logged under that path instead of being recognised as an empty one.
	// The script's own name comes off first.
	if ($path === '' && isset($_SERVER['ORIG_PATH_INFO'])) {

		$original = (string)$_SERVER['ORIG_PATH_INFO'];

		$script = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '';

		if ($script !== '' && strpos($original, $script) === 0) {

			$original = substr($original, strlen($script));

		}

		$path = $original;

	}

	if ($path === '' && isset($_GET['path'])) {

		$path = (string)$_GET['path'];

	}

	// One leading slash, no trailing slash, no doubled separators, so
	// /products/, //products and /products all reach the same route.
	$path = '/' . trim(preg_replace('#/+#', '/', $path), '/');

	return $path;

}

// A request header by name, case-insensitively, whichever way the server exposes
// it. Authorization is the awkward one: several server configurations strip it
// from the CGI environment and leave it only in apache_request_headers(), and an
// API that reads it in one place only fails on those hosts with no clue why.
function api_header($name, $set = null) {

	static $headers = null;

	if ($headers === null) {

		$headers = array();

		if (function_exists('apache_request_headers')) {

			$apache = apache_request_headers();

			if (is_array($apache)) {

				foreach ($apache as $key => $value) {

					$headers[strtolower($key)] = $value;

				}

			}

		}

		foreach ($_SERVER as $key => $value) {

			if (strpos($key, 'HTTP_') === 0) {

				$headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;

			}

		}

		// Written by a common rewrite rule on hosts that strip the header.
		if (!isset($headers['authorization']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {

			$headers['authorization'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];

		}

	}

	$name = strtolower($name);

	if ($set !== null) {

		$headers[$name] = (string)$set;

	}

	return isset($headers[$name]) ? trim((string)$headers[$name]) : '';

}

// The caller's real address. The firewall already resolves this through any
// trusted proxy or CDN; reading REMOTE_ADDR directly behind Cloudflare reports
// the edge server, which makes an address allow list meaningless.
function api_client_ip() {

	static $ip = null;

	if ($ip === null) {

		$ip = function_exists('waf_client_ip')
			? waf_client_ip()
			: (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

	}

	return $ip;

}

// Everything the caller sent, merged into one array: the JSON body when there is
// one, the form fields otherwise, with the query string underneath.
//
// Cookies are deliberately not part of this. They were left out of the previous
// surface for the same reason and it is worth restating: a browser attaches
// cookies to a cross-site request without the user's involvement, so a parameter
// that can arrive in a cookie is a parameter an attacker can set.
// The keys the request body carried, as opposed to the query string.
//
// Only the body is checked for parameters the endpoint does not know, below. A
// query string collects things that have nothing to do with the endpoint - a
// cache buster, an analytics tag, a proxy's own marker - and refusing those
// would break callers for no gain. A body key nobody reads is a different
// matter: it is a field the integration believes it is writing.
function api_request_body_keys($keys = null) {

	static $stored = array();

	if ($keys !== null) {

		$stored = $keys;

	}

	return $stored;

}

function api_request_input($set = null) {

	static $input = null;

	if (is_array($set)) {

		$input = $set;

	}

	if ($input !== null) {

		return $input;

	}

	$input = $_GET;

	unset($input['path']);

	$raw = (string)@file_get_contents('php://input');

	if ($raw !== '') {

		$content_type = strtolower(api_header('Content-Type'));

		if (strpos($content_type, 'json') !== false) {

			$decoded = json_decode($raw, true);

			if (!is_array($decoded)) {

				api_fail(400, 'invalid_json', lang('The request body is not valid JSON.'));

			}

			// A list with items decodes to an array too, and its 0, 1, 2 were
			// read as field names: the endpoint answered "name is required".
			// An empty [] stays an empty body, since json_encode() writes an
			// empty PHP array that way.
			if (api_json_body_is_list($raw, $decoded)) {

				api_fail(400, 'invalid_json', lang('The request body must be a JSON object, not a list.'));

			}

			api_request_body_keys(array_keys($decoded));

			$input = array_merge($input, $decoded);

		} elseif (api_json_body_untyped($raw, $content_type)) {

			api_fail(400, 'invalid_json', lang('The body is JSON, but its Content-Type does not say so. Send the header Content-Type: application/json.'));

		} elseif (!empty($_POST)) {

			api_request_body_keys(array_keys($_POST));

			$input = array_merge($input, $_POST);

		} elseif (strpos($content_type, 'multipart/form-data') !== false) {

			// A form PHP threw away for being over post_max_size: the raw body
			// is still readable, but it is not url-encoded text, and reading
			// it as such turns its boundary into a field nobody sent. The
			// endpoint finds the form empty and says what it is missing.
			api_request_body_keys(array());

		} else {

			// A body with no content type, or one PHP did not parse itself.
			$parsed = array();

			parse_str($raw, $parsed);

			api_request_body_keys(array_keys($parsed));

			$input = array_merge($input, $parsed);

		}

	} elseif (!empty($_POST)) {

		api_request_body_keys(array_keys($_POST));

		$input = array_merge($input, $_POST);

	}

	return $input;

}

// The route this request matched, once it has been. The response layer reads
// it to know whether the answer is a record it may trim to the fields asked for
// (see api_response_fields()), which the description documents are not.
function api_current_route($route = null) {

	static $current = null;

	if ($route !== null) {

		$current = $route;

	}

	return $current;

}

// All routes: the ones that need credentials and the ones that do not.
function api_all_routes() {

	return array_merge(api_open_routes(), api_discovery_routes(), api_schema());

}

// The path patterns of every GET route, for the Location of a 201
// (api_location_path()).
function api_get_route_patterns() {

	static $patterns = null;

	if ($patterns === null) {

		$patterns = array();

		foreach (api_all_routes() as $route) {

			if ($route['method'] === 'GET') {

				$patterns[] = api_route_pattern($route);

			}

		}

	}

	return $patterns;

}

// The regular expression a route's path matches, with each placeholder narrowed
// to what its parameter is declared to be.
//
// A placeholder that matched anything would swallow its neighbours: with {id} as
// ([^/]+), POST /products/inventory - the bulk stock endpoint - is also a match
// for POST /products/{id}, and whichever route happens to be declared first
// wins. Reading the declared type turns {id} into a run of digits, so a path can
// only reach the handler it was written for.
function api_route_pattern($route) {

	$types = array();

	foreach ($route['params'] as $param) {

		if (isset($param['in']) && $param['in'] === 'path') {

			$types[$param['name']] = isset($param['type']) ? $param['type'] : 'string';

		}

	}

	// preg_quote escapes the braces, so a placeholder reads as \{name\} here.
	$quoted = preg_quote($route['path'], '#');

	$body = preg_replace_callback('#\\\{([a-z_]+)\\\}#i', function ($found) use ($types) {

		$type = isset($types[$found[1]]) ? $types[$found[1]] : 'string';

		return ($type === 'int') ? '([0-9]+)' : '([^/]+)';

	}, $quoted);

	return '#^' . $body . '$#i';

}

// Finds the route for this request. A path that exists under another verb is
// answered 405 with an Allow header rather than 404, because "you used the wrong
// method" and "there is no such thing" send a developer to very different places.
function api_route_match($method, $path) {

	$allowed = array();

	foreach (api_all_routes() as $route) {

		if (!preg_match(api_route_pattern($route), $path, $matches)) {

			continue;

		}

		// A route names the method it is documented under, and may accept others.
		// The updates accept PATCH beside POST: PATCH is the more precise verb,
		// but a default IIS install answers it with a 405 out of its WebDAV
		// handler before PHP is reached, so an API that only spoke PATCH would
		// have two endpoints that simply do not exist on a large share of the
		// installations. Removing WebDAV is a server-level change that cannot be
		// made from the web root - the sections it lives in are locked, and
		// writing them into web.config takes the whole site down with a 500.
		$accepted = array($route['method']);

		if (isset($route['also_accepts'])) {

			$accepted = array_merge($accepted, $route['also_accepts']);

		}

		if (!in_array($method, $accepted, true)) {

			$allowed = array_merge($allowed, $accepted);

			continue;

		}

		// Path placeholders, in the order they appear, paired with their names.
		$names = array();

		preg_match_all('#\{([a-z_]+)\}#i', $route['path'], $names);

		$path_values = array();

		foreach ($names[1] as $index => $name) {

			$path_values[$name] = isset($matches[$index + 1]) ? urldecode($matches[$index + 1]) : '';

		}

		$route['path_values'] = $path_values;

		return $route;

	}

	if (!empty($allowed)) {

		api_extra_headers('Allow', implode(', ', api_allow_methods($allowed)));

		api_fail(405, 'method_not_allowed', lang(array(
			'string' => 'This address does not accept {var:1} requests.',
			'vars'   => $method
		)));

	}

	return null;

}

/* ---------------------------------------------------------------------------
   Input validation
   ---------------------------------------------------------------------------
   Every parameter is checked against its declaration in the schema before a
   handler sees it, so a handler works with values of the right type and never
   has to guess what arrived. A value that is wrong is refused with the name of
   the field, rather than being cast into something plausible - the old surface
   turned a price of "cheap" into zero and reported success.
   --------------------------------------------------------------------------- */

// Every refusal of the router's own checks - a declared parameter, an
// unknown field - is collected and answered at once (api_validate_collect()),
// so a client fixes its call in one round instead of one field a round.
// error.field and error.message stay the first refusal; error.errors lists
// them all, at most api_field_errors_max(). A handler's own refusal stays one.
function api_validate_input($route, $input) {

	$checked = api_validate_collect($route, $input, api_request_body_keys());

	// A route the MCP endpoint runs has no form of its own.
	$part = (!empty($route['form_file']) && (api_send_hook() === null)) ? api_form_part_name_error($route, $_FILES, $checked['values']) : null;

	if ($part !== null) {

		$checked['errors'][] = $part;

	}

	if (!empty($checked['errors'])) {

		api_fail_field_errors($checked['errors']);

	}

	$unread = api_unread_fields($route, $checked['values']);

	// A route that takes no list of objects leaves the note as it is: a read
	// run inside a write must not clear the write's own.
	if ($unread !== null) {

		api_unread_note($unread);

	}

	$nulls = api_null_fields($route, $input);

	if (!empty($nulls)) {

		api_null_note($nulls);

	}

	// 'permanent' deletes past the Recycle Bin only for a caller who may.
	require_once(PG_FUNCTIONS_DIR . '/includes/api/permanent_delete.php');

	return api_permanent_gate($route, $checked['values']);

}

/* ---------------------------------------------------------------------------
   Fields nobody reads inside a list
   ---------------------------------------------------------------------------
   A field the endpoint does not take is a 422 at the top of the body. Inside
   an item of a list it was dropped without a word: a "price" on a line of
   POST /orders was sold at the catalogue price with a 201. Refusing it now
   would stop clients that send such keys and work, so the call goes on and
   the answer names what was not read (api_unread_answered()).

   What an item takes is its list's 'of' map in the route table, the same one
   the description and the MCP tools are written from. A list whose map names
   only the common fields, because the others depend on the item, says so
   with 'more_fields' => true and is passed over. A handler that refuses an
   unknown field itself still does: a refusal carries no note.
   --------------------------------------------------------------------------- */

// The fields sent inside the lists of a request that their items do not take:
// param name => item index => array('names' => the first few, 'count' => all).
// Null for a route without a list of objects. Pure.
function api_unread_fields($route, $values) {

	$out = null;

	foreach ($route['params'] as $param) {

		if ((isset($param['type']) ? $param['type'] : 'string') !== 'list'
			|| !isset($param['of']) || !is_array($param['of']) || !empty($param['more_fields'])) {

			continue;

		}

		$out = ($out === null) ? array() : $out;

		$items = isset($values[$param['name']]) ? $values[$param['name']] : null;

		foreach (is_array($items) ? $items : array() as $index => $item) {

			$found = array('names' => array(), 'count' => 0);

			api_unread_item($param['of'], $item, '', $found);

			if ($found['count'] > 0) {

				$out[$param['name']][$index] = $found;

			}

		}

	}

	return $out;

}

// Adds to $found the keys of one item that its field map does not name, the
// lists of objects inside it included (attributes[0].label). A field declared
// as a plain 'object' holds whatever its handler says and is not looked into;
// an item that is no object is the handler's to refuse. Pure.
function api_unread_item($fields, $item, $prefix, &$found) {

	if (!is_array($item) || (array_values($item) === $item)) {

		return;

	}

	foreach ($item as $key => $value) {

		$name = $prefix . api_unread_name($key);

		if (!array_key_exists($key, $fields)) {

			$found['count']++;

			if (count($found['names']) < api_unread_names_max()) {

				$found['names'][] = $name;

			}

		} else if (is_array($fields[$key]) && is_array($value)) {

			// array(array(...)) is a list of objects, array(...) one object.
			if (!isset($fields[$key][0])) {

				api_unread_item($fields[$key], $value, $name . '.', $found);

				continue;

			}

			foreach (is_array($fields[$key][0]) ? $value : array() as $index => $inner) {

				api_unread_item($fields[$key][0], $inner, $name . '[' . api_unread_name($index) . '].', $found);

			}

		}

	}

}

// How many names one note says; the rest are counted.
function api_unread_names_max() {

	return 5;

}

// A key as a note may repeat it: cut to 40 characters, and anything but
// letters, digits, a space, _ . and - written as ?, so a name carries no
// markup, quote or control character into the screen or log it is shown in.
function api_unread_name($key) {

	$name = preg_replace('/[^\p{L}\p{N}_ .\-]/u', '?', mb_substr((string)$key, 0, 40));

	return is_string($name) ? $name : '?';

}

// What the request's lists held unread, kept from the validation to the answer.
function api_unread_note($set = null) {

	static $unread = array();

	if ($set !== null) {

		$unread = $set;

	}

	return $unread;

}

// The sentence of a note: names, never values.
function api_unread_sentence($names, $count) {

	$names = array_slice(array_values($names), 0, api_unread_names_max());

	if ($count > count($names)) {

		return lang(array(
			'string' => 'Not read, as the items of the list take no such field: {var:1} and {var:2} more.',
			'vars'   => array(implode(', ', $names), $count - count($names))
		));

	}

	return lang(array(
		'string' => 'Not read, as the items of the list take no such field: {var:1}.',
		'vars'   => implode(', ', $names)
	));

}

// The one sentence for every item of $unread, each name with its place
// (items[0].price); '' when there is none. Pure but for the translation.
function api_unread_warning($unread) {

	$names = array();

	$count = 0;

	foreach ($unread as $param => $items) {

		foreach ($items as $index => $found) {

			$count += $found['count'];

			foreach ($found['names'] as $name) {

				if (count($names) >= api_unread_names_max()) {

					break;

				}

				$names[] = $param . '[' . api_unread_name($index) . '].' . $name;

			}

		}

	}

	return ($count > 0) ? api_unread_sentence($names, $count) : '';

}

// The same sentence for a handler that puts it into its answer itself, since
// its warnings are objects, with the one of the null fields after it; '' when
// all was read. The notes are then settled.
function api_unread_take() {

	$warning = trim(api_unread_warning(api_unread_note()) . ' ' . api_null_warning(api_null_note()));

	api_unread_note(array());
	api_null_note(array());

	return $warning;

}

// The body fields an update got as null that take no null: null counts as not
// sent there, so the record keeps what it has. A create, whose null means the
// default, names none, nor does a field declared nullable, which null clears.
// Pure.
function api_null_fields($route, $input) {

	$methods = array_merge(array(isset($route['method']) ? $route['method'] : ''), isset($route['also_accepts']) ? (array)$route['also_accepts'] : array());

	$found = array();

	foreach (in_array('PATCH', $methods, true) ? $route['params'] : array() as $param) {

		$name = $param['name'];

		if ((isset($param['in']) ? $param['in'] : 'query') === 'body' && empty($param['nullable']) && !array_key_exists('default', $param)
			&& is_array($input) && array_key_exists($name, $input) && ($input[$name] === null)) {

			$found[] = $name;

		}

	}

	return $found;

}

// Those names, kept from the validation to the answer.
function api_null_note($set = null) {

	static $nulls = array();

	if ($set !== null) {

		$nulls = $set;

	}

	return $nulls;

}

// The sentence of them; '' for none. Pure but for the translation.
function api_null_warning($names) {

	return empty($names) ? '' : lang(array(
		'string' => 'Not read, as null counts as not sent: {var:1}. To clear a field that may be empty, send "".',
		'vars'   => implode(', ', $names)
	));

}

// A success with that sentence as a line in warnings.
function api_null_answered($body, $names) {

	return api_answer_warned($body, empty($names) ? null : array(api_null_warning($names)));

}

// A success with what was not read named in it. A batch answers its list under
// the name it came in, a row per item with its index (a rehearsal, inside
// detail): there the note is the row's message, after one it has. Everywhere
// else it is a line in warnings.
function api_unread_answered($body, $unread) {

	if (empty($unread) || !is_array($body) || (!empty($body) && (array_values($body) === $body))) {

		return $body;

	}

	foreach ($unread as $param => $items) {

		if (isset($body[$param]) && is_array($body[$param])) {

			$rows = &$body[$param];

		} else if (isset($body['detail']) && is_array($body['detail']) && isset($body['detail'][$param]) && is_array($body['detail'][$param])) {

			$rows = &$body['detail'][$param];

		} else {

			continue;

		}

		foreach ($rows as $at => $row) {

			if (!is_array($row) || !isset($row['index']) || !is_scalar($row['index']) || !isset($items[$row['index']])) {

				continue;

			}

			$found = $items[$row['index']];

			$rows[$at]['message'] = trim((isset($row['message']) ? $row['message'] : '') . ' ' . api_unread_sentence($found['names'], $found['count']));

			unset($unread[$param][$row['index']]);

		}

		unset($rows);

	}

	$warning = api_unread_warning($unread);

	if ($warning !== '') {

		$body['warnings'] = array_merge((isset($body['warnings']) && is_array($body['warnings'])) ? $body['warnings'] : array(), array($warning));

	}

	return $body;

}

// The values and the refusals of a request, without answering: array('values'
// => the typed values, 'errors' => list of array('field', 'code', 'message')).
// $body_keys are the keys the body was sent with (api_request_body_keys()).
function api_validate_collect($route, $input, $body_keys) {

	$errors = array();

	$values = array();

	$path_values = isset($route['path_values']) ? $route['path_values'] : array();

	foreach ($route['params'] as $param) {

		$name = $param['name'];

		$where = isset($param['in']) ? $param['in'] : 'query';

		if ($where === 'path') {

			$raw     = isset($path_values[$name]) ? $path_values[$name] : null;
			$present = ($raw !== null && $raw !== '');

		} else if ($where === 'body') {

			// A nullable body parameter accepts JSON null as the clear as well as
			// an empty string. null is the idiomatic way to empty a nullable
			// field and would otherwise be read as "field not sent".
			if (!empty($param['nullable']) && array_key_exists($name, $input) && $input[$name] === null) {

				$values[$name] = '';

				continue;

			}


			// In a body an empty string is a value, not an absence: it is how a
			// caller clears a field. Dropping it made a column impossible to
			// empty through the API - the write returned 200 and changed
			// nothing, which is worse than refusing.
			//
			// Nothing is let through untyped by this: a body parameter that is
			// not a string refuses an empty string in api_validate_value(), so
			// {"price": ""} is a 422 rather than a silent zero.
			$present = array_key_exists($name, $input) && $input[$name] !== null;
			$raw     = $present ? $input[$name] : null;

		} else {

			// A query string cannot express absence any other way: ?search=
			// with nothing after it is the same as not asking.
			$present = array_key_exists($name, $input) && $input[$name] !== null && $input[$name] !== '';
			$raw     = $present ? $input[$name] : null;

		}

		if (!$present) {

			if (!empty($param['required'])) {

				$errors[] = api_field_error($name, 'required', lang(array('string' => '{var:1} is required.', 'vars' => $name)));

			}

			if (array_key_exists('default', $param)) {

				$values[$name] = $param['default'];

			}

			continue;

		}

		// Before the value is used anywhere: the patterns that read text (tags,
		// links) give false on broken bytes, and the handler ended in a 500
		// or stored question marks.
		if (!api_value_is_utf8($raw)) {

			$errors[] = api_utf8_error($name);

			continue;

		}

		// A nullable parameter takes an empty value as an instruction to clear
		// the field. The type check would refuse it - an empty string is not a
		// number - so it is answered before the type is looked at, and the
		// handler decides what clearing means for its column.
		//
		// 'blank' takes the empty text alone, where the read answers one: null
		// still counts as not sent there.
		if ($raw === '' && (!empty($param['nullable']) || !empty($param['blank']))) {

			$values[$name] = '';

			continue;

		}

		try {

			$values[$name] = api_validate_value($param, $raw);

		} catch (ApiFieldRefused $refused) {

			$errors[] = $refused->row;

		}

	}

	// A field the endpoint does not take is refused rather than dropped.
	//
	// Silently ignoring it is how an integration sends "stock" for a year,
	// gets 200 every time and never writes a single quantity. The name is
	// reported back so the mistake is obvious from the response alone.
	//
	// A query parameter sent in the body is taken: the body is merged over
	// the query string (api_request_input()), so its value is read above.
	// Only a path parameter's name is refused there, since the address alone
	// says which record.
	$accepted = array('api_key', 'api_secret');

	foreach ($route['params'] as $param) {

		if ((isset($param['in']) ? $param['in'] : 'query') !== 'path') {

			$accepted[] = $param['name'];

		}

	}

	foreach ((array)$body_keys as $sent) {

		if (in_array($sent, $accepted, true)) {

			continue;

		}

		$shown = mb_substr((string)$sent, 0, 60);

		$errors[] = api_field_error($shown, 'unknown_field', lang(array(
			'string' => 'This endpoint does not take a field called {var:1}.',
			'vars'   => $shown
		)));

	}

	return array('values' => $values, 'errors' => $errors);

}


// Whether every text of a value, keys included, is valid UTF-8. JSON always
// is; a form field or a query string holds whatever bytes the client put
// there, and a Windows shell puts its own code page (Windows-1254). Pure.
function api_value_is_utf8($value) {

	if (is_array($value)) {

		foreach ($value as $key => $item) {

			if (!api_value_is_utf8($key) || !api_value_is_utf8($item)) {

				return false;

			}

		}

		return true;

	}

	return !is_string($value) || mb_check_encoding($value, 'UTF-8');

}

// The refusal of a field whose text is not valid UTF-8.
function api_utf8_error($name) {

	return api_field_error($name, 'not_utf8', lang(array(
		'string' => '{var:1} is not valid UTF-8 text. A Windows shell sends typed letters in its own code page: send the text from a file saved as UTF-8, or in a JSON body.',
		'vars'   => $name
	)));

}

// The refusal of a form part's own file name that is not valid UTF-8, null
// for none. A name sent beside the part takes its place, so then the part's
// own is not read. Pure but for the translation.
function api_form_part_name_error($route, $files, $values) {

	$field = isset($route['form_file']) ? (string)$route['form_file'] : '';

	$sent = (($field !== '') && isset($files[$field]['name'])) ? $files[$field]['name'] : '';

	if (api_value_is_utf8($sent) || (isset($values['name']) && is_string($values['name']) && (trim($values['name']) !== ''))) {

		return null;

	}

	return api_utf8_error($field);

}

// The most rows error.errors carries: enough for any form a client sends,
// small enough that a body of a thousand unknown keys is not echoed back.
function api_field_errors_max() {

	return 20;

}

// The 422 for the refusals api_validate_collect() found: the first as
// error.field and error.message, every one (capped) in error.errors.
function api_fail_field_errors($errors) {

	$errors = array_slice(array_values((array)$errors), 0, api_field_errors_max());

	api_fail(422, 'validation_failed', $errors[0]['message'], $errors[0]['field'], $errors);

}

// One row of error.errors.
function api_field_error($field, $code, $message) {

	return array('field' => (string)$field, 'code' => (string)$code, 'message' => (string)$message);

}

// Thrown by api_validate_value() for one parameter, caught by
// api_validate_collect(), which goes on with the next.
class ApiFieldRefused extends Exception {

	public $row;

	public function __construct($row) {

		parent::__construct($row['message']);

		$this->row = $row;

	}

}

// A value refused by its declaration.
function api_field_refuse($param, $code, $message) {

	throw new ApiFieldRefused(api_field_error($param['name'], $code, $message));

}

// Whether a JSON body is a list with items: a body that starts with [ and
// decoded to anything but the empty array.
function api_json_body_is_list($raw, $decoded) {

	return is_array($decoded) && !empty($decoded) && (substr(ltrim((string)$raw), 0, 1) === '[');

}

// Whether a body is a JSON object sent without a content type that names
// JSON, as curl -d sends it. Read as a form it is one field whose name is the
// whole text, and the refusal of that field did not say what is wrong. Pure.
function api_json_body_untyped($raw, $content_type) {

	$content_type = strtolower((string)$content_type);

	if ((strpos($content_type, 'json') !== false) || (strpos($content_type, 'multipart/') === 0)
		|| (substr(ltrim((string)$raw), 0, 1) !== '{')) {

		return false;

	}

	return is_array(json_decode((string)$raw, true));

}

// The 'min' and 'max' a number parameter declares. int, decimal and money all
// answer through here, so one field is refused in the same words whatever its
// type, and a bound written in the schema is never left to the handler.
function api_validate_bounds($param, $value) {

	$name = $param['name'];

	if (isset($param['min']) && $value < $param['min']) {

		api_field_refuse($param, 'below_min', lang(array('string' => '{var:1} is below the smallest accepted value.', 'vars' => $name)));

	}

	if (isset($param['max']) && $value > $param['max']) {

		api_field_refuse($param, 'above_max', lang(array('string' => '{var:1} is above the largest accepted value.', 'vars' => $name)));

	}

	return $value;

}

// Whether a value fits a field that takes one value. A JSON list or object
// decodes to an array, and (string) on an array gives "Array" with a PHP
// warning: a text field was stored as "Array" with 200. Only the list and
// object types take one.
function api_value_is_single($param, $raw) {

	$type = isset($param['type']) ? $param['type'] : 'string';

	if (in_array($type, array('list', 'object'), true)) {

		return true;

	}

	return !is_array($raw) && !is_object($raw);

}

// Whether every item of a list declared with a one-value item type
// ('of' => 'string' or 'integer') is a single value. The handlers cast each
// item with (string) or (int), and (string) on a nested JSON list or object
// gave "Array" and a PHP warning before the refusal. A list of objects ('of'
// as a field map) or one with no item type is checked by its handler.
function api_list_items_are_single($param, $raw) {

	if (!isset($param['of']) || !is_string($param['of']) || !is_array($raw)) {
		return true;
	}

	foreach ($raw as $item) {
		if (is_array($item) || is_object($item)) {
			return false;
		}
	}

	return true;

}

// Whether no item of a list of ids ('of' => 'integer') would be read as the
// number at its front. The handlers cast each item with (int), so "500-BLK",
// "0500" and 501.9 named the records 500 and 501, and true the record 1. An
// item no number starts (an empty one, "abc") names no record: the handler
// passes over it or refuses it, as it always has. Pure.
function api_list_items_are_whole($param, $raw) {

	if (!isset($param['of']) || ($param['of'] !== 'integer') || !is_array($raw)) {

		return true;

	}

	foreach ($raw as $item) {

		if (($item === true) || (is_scalar($item) && ((int)$item !== 0) && !pg_is_whole_number($item))) {

			return false;

		}

	}

	return true;

}

// Whether a money value is a whole number of minor units: a JSON integer or a
// string of digits with an optional minus sign. is_numeric() alone also takes
// the exponent form, and (int)"1999e-2" is 19, so a price of 19.99 written
// that way would be stored as 0.19. A JSON float is refused for the same
// reason a decimal string is: the field counts kurus, not lira.
function api_money_is_whole($raw) {

	if (is_int($raw)) {

		return true;

	}

	if (!is_string($raw)) {

		return false;

	}

	return (bool)preg_match('/^-?\d+$/', trim($raw));

}

function api_validate_value($param, $raw) {

	$name = $param['name'];

	$type = isset($param['type']) ? $param['type'] : 'string';

	if (!api_value_is_single($param, $raw)) {

		api_field_refuse($param, 'not_single', lang(array('string' => '{var:1} must be a single value, not a list or an object.', 'vars' => $name)));

	}

	switch ($type) {

		case 'int':

			if (!is_numeric($raw) || (string)(int)$raw !== (string)trim((string)$raw)) {

				api_field_refuse($param, 'not_integer', lang(array('string' => '{var:1} must be a whole number.', 'vars' => $name)));

			}

			return api_validate_bounds($param, (int)$raw);

		case 'money':

			// Minor units only. A decimal here means the caller is thinking in
			// lira while the field counts kurus, and quietly rounding it would
			// change a price by a hundredfold in the wrong direction.
			if (!api_money_is_whole($raw)) {

				api_field_refuse($param, 'not_minor_units', lang(array(
					'string' => '{var:1} must be a whole number of minor units, with no decimal separator.',
					'vars'   => $name
				)));

			}

			return api_validate_bounds($param, (int)$raw);

		case 'decimal':

			if (!is_numeric($raw)) {

				api_field_refuse($param, 'not_number', lang(array('string' => '{var:1} must be a number.', 'vars' => $name)));

			}

			// The bounds were declared in the schema and were being ignored
			// here, so a tax rate of 150 reached the write and was silently
			// clamped instead of refused.
			return api_validate_bounds($param, (float)$raw);

		case 'bool':

			// JSON carries true and false as booleans, and (string)false is the
			// empty string, which matches neither list below. Without this a
			// client could turn a switch on and never off: every {"field": false}
			// came back 422 while {"field": true} was accepted.
			if (is_bool($raw)) {

				return $raw;

			}

			$normalised = strtolower(trim((string)$raw));

			if (in_array($normalised, array('1', 'true', 'yes', 'on', 'enabled'), true)) {

				return true;

			}

			if (in_array($normalised, array('0', 'false', 'no', 'off', 'disabled'), true)) {

				return false;

			}

			api_field_refuse($param, 'not_boolean', lang(array('string' => '{var:1} must be true or false.', 'vars' => $name)));

			return false;

		case 'enum':

			$normalised = trim((string)$raw);

			if (!in_array($normalised, $param['values'], true)) {

				api_field_refuse($param, 'not_allowed', lang(array(
					'string' => '{var:1} must be one of: {var:2}',
					'vars'   => array($name, implode(', ', $param['values']))
				)));

			}

			return $normalised;

		case 'datetime':

			// An end bound given as a bare day counts that day whole
			// (includes/api/time.php).
			$parsed = api_param_is_end_bound($name) ? api_time_parse_end_bound($raw) : api_time_parse($raw);

			if ($parsed === null) {

				api_field_refuse($param, 'not_date', lang(array(
					'string' => '{var:1} must be a date, in ISO-8601 or YYYY-MM-DD form.',
					'vars'   => $name
				)));

			}

			// A moment that is written, not a bound of a search.
			if (!empty($param['real_clock']) && api_time_skipped($raw)) {

				api_field_refuse($param, 'time_skipped', lang(array(
					'string' => '{var:1} is a time the clocks skip that day in the site\'s time zone ({var:2}). Send another time, or one with its offset.',
					'vars'   => array($name, date_default_timezone_get())
				)));

			}

			return $parsed;

		case 'object':

			// A JSON object, decoded as an array with keys. A list in its place
			// is refused here, so the handler never reads 0, 1, 2 as field names.
			if (!is_array($raw) || (!empty($raw) && array_values($raw) === $raw)) {

				api_field_refuse($param, 'not_object', lang(array('string' => '{var:1} must be an object.', 'vars' => $name)));

			}

			return $raw;

		case 'list':

			if (!is_array($raw)) {

				api_field_refuse($param, 'not_list', lang(array('string' => '{var:1} must be a list.', 'vars' => $name)));

			}

			if (isset($param['max_items']) && count($raw) > $param['max_items']) {

				api_field_refuse($param, 'too_many_items', lang(array(
					'string' => '{var:1} holds more than the {var:2} items accepted in one request.',
					'vars'   => array($name, $param['max_items'])
				)));

			}

			if (!api_list_items_are_single($param, $raw)) {

				api_field_refuse($param, 'items_not_single', lang(array(
					'string' => '{var:1} must hold single values, not lists or objects.',
					'vars'   => $name
				)));

			}

			if (!api_list_items_are_whole($param, $raw)) {

				api_field_refuse($param, 'items_not_integer', lang(array(
					'string' => '{var:1} must hold whole numbers.',
					'vars'   => $name
				)));

			}

			return $raw;

		default:

			$value = (($name === 'phone') && (($param['in'] ?? '') === 'query')) ? api_phone_from_query($raw) : trim((string)$raw);

			// An address with a domain like 例え.jp is kept, looked for and
			// measured in its one spelling.
			if ((strpos($name, 'email') !== false) || in_array($name, array('username', 'reply_to', 'bcc'), true)) {

				$value = pg_email_one_spelling($value);

			}

			if (isset($param['max_length']) && mb_strlen($value) > $param['max_length']) {

				api_field_refuse($param, 'too_long', lang(array(
					'string' => '{var:1} is longer than the {var:2} characters accepted.',
					'vars'   => array($name, $param['max_length'])
				)));

			}

			return $value;

	}

}

// A phone number of a query string. A + that was not encoded arrives as a
// space, so one space before the number's first digit is the + it was. Pure.
function api_phone_from_query($text) {

	return trim((string)preg_replace('/^ (?=[1-9])/', '+', (string)$text));

}
