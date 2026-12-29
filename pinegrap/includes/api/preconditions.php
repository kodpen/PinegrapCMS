<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// If-Match on an update: a client that read a record sends its ETag back with
// the change, and the change is refused with 412 precondition_failed when the
// record no longer answers with that tag - someone else changed it since. A
// client that sends no If-Match is answered as before: the later write stands.
//
// The tag compared is the one the GET route of the same path answers this
// caller in full (no fields=), so an update is only conditional where such a
// route exists; elsewhere the header is ignored and the API document leaves
// it out of that operation. The record is read right before the handler runs,
// under the lock api_update_lock() takes on it: another update of the API
// waits, a save on a panel screen does not. When that read fails on the
// server side (5xx), the update answers that error rather than 412: a broken
// read says nothing about the record.
//
// The pure helpers come first; api_if_match_check() is what the router calls.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/route_files.php');

// Whether a route changes an existing record: it is reached by PATCH or PUT,
// as its own method or beside POST ('also_accepts').
function api_route_is_update($route) {

	$methods = array(isset($route['method']) ? (string)$route['method'] : '');

	if (isset($route['also_accepts'])) {

		$methods = array_merge($methods, (array)$route['also_accepts']);

	}

	return (bool)array_intersect($methods, array('PATCH', 'PUT'));

}

// The record an update changes, named for a lock: the route's path with the
// values of this call, '' when the route is no update or names no record in
// its path (then every caller would wait for every other). Pure.
function api_update_lock_key($route, $params) {

	$path = isset($route['path']) ? (string)$route['path'] : '';

	if (!api_route_is_update($route) || (strpos($path, '{') === false)) {

		return '';

	}

	return preg_replace_callback('#\{([^}]+)\}#', function ($name) use ($params) {

		return (isset($params[$name[1]]) && is_scalar($params[$name[1]])) ? rawurlencode((string)$params[$name[1]]) : '';

	}, $path);

}

// Two updates of one record run one after the other. An update takes only the
// fields sent, but several handlers read the record and write all of its
// columns back, so of two updates that met, each changing a field of its own,
// one was lost while both were answered 200. GET_LOCK names belong to the
// whole database server, hence the database. An update that waited ten
// seconds goes on without the lock. It is given back when the request ends,
// before the work a handler leaves for after its answer.
function api_update_lock($route, $params) {

	$key = api_update_lock_key($route, $params);

	if ($key === '') {

		return;

	}

	$lock = "CONCAT('pg_api_update_', MD5(CONCAT(DATABASE(), ':', '" . e($key) . "')))";

	if ((int)db_value("SELECT GET_LOCK(" . $lock . ", 10)") === 1) {

		register_shutdown_function(function () use ($lock) {

			db_value("SELECT RELEASE_LOCK(" . $lock . ")");

		});

	}

}

// The GET route of the same path as an update, whose answer the If-Match tag
// is compared with; null when the route is no update or no GET reads its path.
// A file download ('binary') is no twin: its tag is not the JSON tag, and its
// handler sends the file itself rather than through api_send(), so running it
// inside the update would answer the update with the file.
function api_update_get_twin($route, $routes) {

	if (!api_route_is_update($route)) {

		return null;

	}

	foreach ((array)$routes as $candidate) {

		if (isset($candidate['method'], $candidate['path'])
			&& ($candidate['method'] === 'GET')
			&& ($candidate['path'] === $route['path'])
			&& empty($candidate['binary'])) {

			return $candidate;

		}

	}

	return null;

}

// Whether an If-Match header holds for the record's current tag. $current is
// null when there is no record: then nothing matches, * included (RFC 9110
// 13.1.1). * matches any record that exists. Otherwise the header is a comma
// separated list, and one tag equal to the current one is enough; W/ is
// ignored on both sides, as If-None-Match does (api_etag_matches()), since
// every answer's tag is weak and a proxy may add or drop the marker.
function api_if_match_holds($header, $current) {

	if ($current === null || $current === '') {

		return false;

	}

	$header = trim((string)$header);

	if ($header === '*') {

		return true;

	}

	$bare = preg_replace('#^W/#', '', trim((string)$current));

	foreach (explode(',', $header) as $candidate) {

		$candidate = trim($candidate);

		if ($candidate !== '' && preg_replace('#^W/#', '', $candidate) === $bare) {

			return true;

		}

	}

	return false;

}

// The status an update's If-Match leads to, from the inner read of the record
// (api_current_read(): array('status', 'body', 'tag')): 0 to write, 412 when
// the record changed or there is none, and the read's own status when it
// failed on the server side (5xx), since that says nothing about the record.
function api_if_match_status($header, $read) {

	$status = isset($read['status']) ? (int)$read['status'] : 0;

	if ($status >= 500 && $status <= 599) {

		return $status;

	}

	$tag = ($status === 200 && isset($read['tag'])) ? $read['tag'] : null;

	return api_if_match_holds($header, $tag) ? 0 : 412;

}

// What the router does with an update's If-Match: null to write, or the
// refusal array(status, code, message), with the error body to send as it is
// as a fourth member when the inner read failed on the server side.
// $read($get_route) gives the inner read (api_current_read()); it is called
// only when the header was sent and the path has a GET route.
function api_if_match_refusal($route, $routes, $header, $read) {

	if (trim((string)$header) === '') {

		return null;

	}

	$get_route = api_update_get_twin($route, $routes);

	if ($get_route === null) {

		return null;

	}

	$answer = call_user_func($read, $get_route);

	$status = api_if_match_status($header, $answer);

	if ($status === 0) {

		return null;

	}

	if ($status !== 412) {

		$body = isset($answer['body']) ? $answer['body'] : array();

		$error = (is_array($body) && isset($body['error']) && is_array($body['error'])) ? $body['error'] : array();

		$code = isset($error['code']) ? (string)$error['code'] : '';

		$message = isset($error['message']) ? (string)$error['message'] : '';

		return array($status, $code, $message, $body);

	}

	return array(412, 'precondition_failed', lang('The record has changed since the ETag sent in If-Match was read. Read it again and repeat the change.'));

}

// What a GET route answers this caller for the record at $path_values:
// array('status', 'body', 'tag'), the tag set only on a 200; status 0 when
// the handler answered nothing. The GET handler runs in this request
// with the GET's own method, an empty input and its declared defaults, and its
// answer is caught before api_send() sends or logs it (api_send_capture()).
// Everything the read changes is put back afterwards, also when the handler
// throws: the headers it added (they would ride on the update's answer), and
// the capture as it was, so an in-process caller that already captures keeps
// doing so.
function api_current_read($get_route, $path_values) {

	$saved_method = api_request_method();

	$saved_input = api_request_input();

	$saved_body_keys = api_request_body_keys();

	$saved_route = api_current_route();

	$saved_headers = api_extra_headers();

	$saved_capture = api_send_capture();

	$get_route['path_values'] = (array)$path_values;

	api_request_method('GET');

	api_request_input(array());

	api_request_body_keys(array());

	api_current_route($get_route);

	api_send_capture(true);

	$read = array('status' => 0, 'body' => null, 'tag' => null);

	try {

		$checked = api_validate_collect($get_route, array(), array());

		if (empty($checked['errors'])) {

			api_route_load($get_route);

			call_user_func($get_route['handler'], $checked['values']);

		}

	} catch (ApiAnswerCaptured $answer) {

		$read['status'] = $answer->status;

		$read['body'] = $answer->body;

		if ($answer->status === 200) {

			$json = api_json_encode($answer->body);

			$read['tag'] = ($json === null) ? null : api_etag_of_json($json);

		}

	} finally {

		api_send_capture($saved_capture);

		api_request_method($saved_method);

		api_request_input($saved_input);

		api_request_body_keys($saved_body_keys);

		api_extra_headers($saved_headers);

		if ($saved_route !== null) {

			api_current_route($saved_route);

		}

	}

	return $read;

}

// The tag a GET route answers this caller for the record at $path_values, or
// null when it answers anything but 200 (api_current_read()).
function api_current_etag($get_route, $path_values) {

	$read = api_current_read($get_route, $path_values);

	return $read['tag'];

}

// Refuses the update with 412 when its If-Match does not hold, or answers the
// inner read's own error when that read failed on the server side; $routes is
// api_all_routes() unless given. Called by the router right before the
// handler, after validation and the idempotency replay, so a repeat of a
// change that went through gets the first answer.
function api_if_match_check($route, $routes = null) {

	$refusal = api_if_match_refusal($route, ($routes === null) ? api_all_routes() : $routes, api_header('If-Match'), function ($get_route) use ($route) {

		return api_current_read($get_route, isset($route['path_values']) ? $route['path_values'] : array());

	});

	if ($refusal !== null && isset($refusal[3])) {

		api_send($refusal[0], $refusal[3], $refusal[1]);

	}

	if ($refusal !== null) {

		api_fail($refusal[0], $refusal[1], $refusal[2]);

	}

}
