<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Outgoing HTTP, for addresses the operator supplied.
//
// This is the half of the API that reaches out rather than being reached, and it
// is the dangerous direction: the address comes from a form, and the request is
// made by the server, from inside the network, with whatever the server can see.
// Pointed at 169.254.169.254 or at 127.0.0.1 it becomes a way to read a cloud
// instance's credentials or to knock on an internal service that was never meant
// to be public. So the host is resolved first, the address is checked, and curl
// is then pinned to that exact address - resolving again inside curl would leave
// a window where the name answers something else the second time.
//
// Redirects are not followed for the same reason: a redirect is a second address
// that no check has seen.
//
// The webhook dispatcher uses this today; the marketplace connectors will use
// the same one, which is why the retry classification lives here rather than in
// the webhook code.

if (!defined('PG_INIT_LOADED')) {
	exit;
}

// Addresses the software will not call, whatever the operator typed.
function api_http_address_is_allowed($ip) {

	if (filter_var($ip, FILTER_VALIDATE_IP) === false) {

		return false;

	}

	if (api_http_ipv4_in_blocked_range($ip)) {

		return false;

	}

	// Loopback, private ranges and the reserved blocks - which is where link
	// local, and with it the cloud metadata address, lives.
	return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

}

// Whether an IPv4 address lies in a block no outgoing request is sent to.
//
// FILTER_FLAG_NO_RES_RANGE refuses only 0/8, 127/8, 169.254/16 and 240/4 on
// every PHP from 7.1 to 8.6, so the blocks below that it misses are spelled
// out, and the ones it covers are repeated so the answer never rests on the
// flag. The private ranges stay with FILTER_FLAG_NO_PRIV_RANGE. Anything that
// is not an IPv4 address answers false and is left to the flags.
function api_http_ipv4_in_blocked_range($ip) {

	if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {

		return false;

	}

	$blocks = array(
		'0.0.0.0/8',      // "this network"; 0.0.0.0 itself reaches this server
		'100.64.0.0/10',  // shared address space (carrier NAT), where Alibaba Cloud's metadata service answers at 100.100.100.200
		'127.0.0.0/8',    // loopback
		'169.254.0.0/16', // link local, with the cloud metadata address 169.254.169.254
		'192.0.0.0/24',   // IETF protocol assignments (DS-Lite, NAT64 discovery), never a public server
		'198.18.0.0/15',  // benchmarking, which some networks use internally
		'224.0.0.0/4',    // multicast, which is no single server
		'240.0.0.0/4'     // reserved, up to the broadcast address 255.255.255.255
	);

	$address = ip2long($ip);

	foreach ($blocks as $block) {

		list($network, $bits) = explode('/', $block);

		// The same mask on both sides, so the comparison also holds where
		// ip2long() answers a negative number (32-bit PHP).
		$mask = -1 << (32 - (int)$bits);

		if (($address & $mask) === (ip2long($network) & $mask)) {

			return true;

		}

	}

	return false;

}

// A host as it is looked up and called: a name written in letters of its own
// language (çiçek.com.tr) in its ASCII form (xn--...), any other as it is.
// '' for one that has no such form, or none here (no intl extension), and for
// one with a character no host name has. Pure.
function api_http_ascii_host($host) {

	$host = (string)$host;

	if (preg_match('/[\x80-\xFF]/', $host)) {

		$ascii = (function_exists('idn_to_ascii') && defined('INTL_IDNA_VARIANT_UTS46') && mb_check_encoding($host, 'UTF-8'))
			? @idn_to_ascii(mb_strtolower($host, 'UTF-8'), IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46)
			: false;

		$host = is_string($ascii) ? $ascii : '';

	}

	return preg_match('/\A(?:[a-z0-9._-]+|\[[0-9a-f:.]+\])\z/i', $host) ? $host : '';

}

// An address with its host in that form, everything else as written; '' when
// the host has none. An address with no host is left to its own check. Pure.
function api_http_ascii_url($url) {

	$url = (string)$url;

	// The host stands behind the last @ of the part before the path.
	if (!preg_match('~\A([a-z][a-z0-9+.-]*://(?:[^/?#]*@)?)(\[[^/?#\]]*\]|[^/?#:@]+)(.*)\z~is', $url, $match)) {

		return $url;

	}

	$host = api_http_ascii_host($match[2]);

	return ($host === '') ? '' : $match[1] . $host . $match[3];

}

// Answers array('ok' => bool, 'ip' => string, 'error' => string) and, for an
// address that may be called, 'url': the address in the form that was checked
// (api_http_ascii_url()), which is the one to call.
//
// $allow_http lets a caller that reads public pages rather than sending
// credentials (the site importer) accept plain http; the address check is the
// same either way.
function api_http_check_url($url, $allow_http = false) {

	$parts = @parse_url($url);

	if (!is_array($parts) || !isset($parts['scheme']) || !isset($parts['host'])) {

		return array('ok' => false, 'ip' => '', 'error' => 'The address is not a valid URL.');

	}

	$url = api_http_ascii_url($url);

	$parts = ($url === '') ? false : @parse_url($url);

	if (!is_array($parts) || !isset($parts['host']) || (api_http_ascii_host($parts['host']) !== $parts['host'])) {

		return array('ok' => false, 'ip' => '', 'error' => 'The name in this address cannot be used here as it is written. Write its xn-- form.');

	}

	$scheme = strtolower($parts['scheme']);

	if ($scheme !== 'https' && $scheme !== 'http') {

		return array('ok' => false, 'ip' => '', 'error' => 'Only http and https addresses are called.');

	}

	// Plain http carries the signature, the payload and any credentials in the
	// clear. It is allowed only where the operator has said the network is
	// theirs, which is a setting for a webhook to a machine on the same rack -
	// never for a marketplace on the public internet.
	if ($scheme === 'http' && !$allow_http && (!defined('API_WEBHOOK_ALLOW_HTTP') || API_WEBHOOK_ALLOW_HTTP !== true)) {

		return array('ok' => false, 'ip' => '', 'error' => 'Outgoing addresses must be https.');

	}

	$host = $parts['host'];

	// A bare address needs no lookup, and gethostbyname() would hand it back
	// unchanged anyway.
	$ip = (filter_var($host, FILTER_VALIDATE_IP) !== false) ? $host : (function_exists('gethostbyname') ? gethostbyname($host) : $host);

	if ($ip === $host && filter_var($host, FILTER_VALIDATE_IP) === false) {

		return array('ok' => false, 'ip' => '', 'error' => 'The address does not resolve.');

	}

	if (!api_http_address_is_allowed($ip)) {

		return array('ok' => false, 'ip' => $ip, 'error' => 'That address is inside this network and is not called.');

	}

	return array('ok' => true, 'ip' => $ip, 'error' => '', 'url' => $url);

}

// One POST. Answers like api_http_request().
//
// Kept as its own name because the webhook dispatcher reads that way, and
// because a webhook is always a POST with a signed body.
function api_http_post($url, $body, $headers = array(), $timeout = 10) {

	return api_http_request('POST', $url, array(
		'body'    => $body,
		'headers' => $headers,
		'timeout' => $timeout,
		'agent'   => 'webhook'
	));

}

// Any method, for the connectors.
//
// A marketplace is a conversation rather than a delivery: the catalogue is read
// with GET, an order is approved with PUT, and the answer to a push is fetched
// afterwards with a second call. Options:
//
//   body      string, sent as-is; omitted entirely for GET
//   headers   list of "Name: value" strings
//   timeout   seconds, whole request
//   max_body  bytes of the response to keep. The default suits an error
//             message; a connector reading a result page raises it, because
//             truncating that answer loses which SKU failed.
//   agent     the word after the version in the user agent, for the receiver's
//             log
//   response_headers
//             true to have the answer's headers back as 'headers', by lower-
//             case name (the last one of a repeated name wins). An MCP server
//             says in them which kind of body it sent and which session the
//             client is in.
//   complete  a callable given the body received so far, after each piece
//             curl hands over; true ends the transfer there. For a server
//             that keeps a stream open after it has sent what was asked (an
//             MCP server's event stream): the answer is then a success with
//             the body read so far and the status and headers already
//             received, not a wait until the server closes or the timeout.
//             curl reports the stop as error 23 (a write refused), which is
//             not passed on. Without it the body is read as before.
//   write     a callable given each piece of the body as curl hands it over,
//             for a download kept out of memory (the cloud file picker
//             streams to a file). false ends the transfer as a failure
//             (curl's error 23); the answer's body is then empty, the
//             caller holds what was written.
//
// Options for a caller that reads public pages rather than sending anything
// (the design importer), all off by default:
//
//   allow_http       true to accept a plain http address (api_http_check_url()'s
//                    $allow_http); the address check is the same
//   user_agent       the whole user agent, in place of the Pinegrap one
//   decode           true to accept any compression curl can undo
//   head_get_on_405  true to ask again with GET when a HEAD is answered 405
//
// max_body 0 keeps the whole body.
//
// Answers array('ok', 'status', 'body', 'error', 'errno', 'duration_ms'), and
// 'headers' with response_headers. errno is curl's error number when the
// request failed in curl (28 is a timeout), 0 otherwise - also for an address
// refused before curl ran, whose reason is in error alone.
//
// Everything the webhook client refuses, this refuses: an address inside the
// network, a redirect to an address nothing checked, an unverified certificate.
function api_http_request($method, $url, $options = array()) {

	$started = microtime(true);

	$result = array('ok' => false, 'status' => 0, 'body' => '', 'error' => '', 'errno' => 0, 'duration_ms' => 0);

	if (!empty($options['response_headers'])) {

		$result['headers'] = array();

	}

	$settings = api_http_request_settings($method, $options);

	$method   = $settings['method'];
	$body     = $settings['body'];
	$headers  = $settings['headers'];
	$max_body = $settings['max_body'];

	$check = api_http_check_url($url, $settings['allow_http']);

	if (!$check['ok']) {

		$result['error'] = $check['error'];

		return $result;

	}

	if (!function_exists('curl_init')) {

		$result['error'] = 'curl is not available on this server.';

		return $result;

	}

	$handle = api_http_curl_handle($check['url'], $settings, $check);

	$received = array();

	if (!empty($options['response_headers'])) {

		curl_setopt($handle, CURLOPT_HEADERFUNCTION, function ($curl, $line) use (&$received) {

			$received = api_http_header_line($received, $line);

			return strlen($line);

		});

	}

	// The complete option reads the body through a write function instead of
	// curl's own buffer: set after CURLOPT_RETURNTRANSFER, it takes the body
	// over, and curl_exec() then answers true rather than the body.
	$complete = (isset($options['complete']) && is_callable($options['complete'])) ? $options['complete'] : null;

	$streamed = '';

	$stopped = false;

	if ($complete !== null) {

		curl_setopt($handle, CURLOPT_WRITEFUNCTION, function ($curl, $chunk) use (&$streamed, &$stopped, $complete) {

			return api_http_take_chunk($streamed, $stopped, $chunk, $complete);

		});

	}

	$write = (($complete === null) && isset($options['write']) && is_callable($options['write'])) ? $options['write'] : null;

	if ($write !== null) {

		curl_setopt($handle, CURLOPT_WRITEFUNCTION, function ($curl, $chunk) use ($write) {

			return call_user_func($write, (string)$chunk) ? strlen($chunk) : 0;

		});

	}

	$response = curl_exec($handle);

	// With a write callable curl_exec() answers true, not the body.
	if (($write !== null) && ($response === true)) {

		$response = '';

	}

	// A server that refuses HEAD is asked the same with GET; the headers
	// start over at the new status line.
	if (($response !== false) && api_http_retry_as_get($method, (int)curl_getinfo($handle, CURLINFO_HTTP_CODE), $settings)) {

		curl_setopt($handle, CURLOPT_CUSTOMREQUEST, 'GET');
		curl_setopt($handle, CURLOPT_NOBODY, false);
		curl_setopt($handle, CURLOPT_HTTPGET, true);

		$response = curl_exec($handle);

	}

	// Read to the end, or stopped on purpose: either way the body is what the
	// write function kept, and the status is the one already received.
	if (($complete !== null) && (($response !== false) || api_http_stop_is_success($stopped, curl_errno($handle)))) {

		$response = $streamed;

	}

	if ($response === false) {

		// "unable to get local issuer certificate" on its own sends the operator
		// looking at the receiver. The hint names the cause that is actually on
		// this server.
		$result['errno'] = (int)curl_errno($handle);

		$result['error'] = curl_error($handle)
			. (function_exists('pg_curl_tls_hint') ? pg_curl_tls_hint($result['errno']) : '');

	} else {

		$result['status'] = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);

		$result['body'] = api_http_body(($max_body > 0) ? substr((string)$response, 0, $max_body) : (string)$response);

		$result['ok'] = ($result['status'] >= 200 && $result['status'] < 300);

	}

	unset($handle);

	if (!empty($options['response_headers'])) {

		$result['headers'] = $received;

	}

	$result['duration_ms'] = (int)round((microtime(true) - $started) * 1000);

	return $result;

}

// The body as the readers get it: a page of orders with one name cut in the
// middle of a letter is no JSON for json_decode(), and all its orders would
// wait for that one.
function api_http_body($body) {

	require_once PG_FUNCTIONS_DIR . '/includes/fn/outside_text.php';

	return pg_outside_answer($body);

}

// Several requests sent together, at most $concurrency at a time, each with
// what api_http_request() gives one alone: the address check, the pinned
// address, the agent, the timeout, max_body and, asked for, the response
// headers. $requests holds array('method', 'url', 'options') items under any
// keys; the answer holds api_http_request()'s answer for each under the same
// keys, in the same order. The options that read a body as it arrives
// (complete, write) and head_get_on_405 belong to one request at a time and
// are not taken here. Where curl_multi is missing the requests go one after
// another through api_http_request().
function api_http_request_many($requests, $concurrency = 20) {

	$results = array();

	if (!function_exists('curl_multi_init') || !function_exists('curl_init')) {

		foreach ($requests as $key => $request) {

			$results[$key] = api_http_request($request['method'], $request['url'], isset($request['options']) ? (array)$request['options'] : array());

		}

		return $results;

	}

	foreach (array_chunk($requests, max(1, (int)$concurrency), true) as $group) {

		foreach (api_http_request_group($group) as $key => $result) {

			$results[$key] = $result;

		}

	}

	return $results;

}

// One group of api_http_request_many(), all on the wire at once through
// curl_multi. A request whose address is refused never reaches curl.
function api_http_request_group($requests) {

	$results = array();

	$pending = array();

	$received = array();

	$multi = curl_multi_init();

	foreach ($requests as $key => $request) {

		$options = isset($request['options']) ? (array)$request['options'] : array();

		$results[$key] = array('ok' => false, 'status' => 0, 'body' => '', 'error' => '', 'errno' => 0, 'duration_ms' => 0);

		if (!empty($options['response_headers'])) {

			$results[$key]['headers'] = array();

		}

		$settings = api_http_request_settings($request['method'], $options);

		$check = api_http_check_url($request['url'], $settings['allow_http']);

		if (!$check['ok']) {

			$results[$key]['error'] = $check['error'];

			continue;

		}

		$handle = api_http_curl_handle($check['url'], $settings, $check);

		if (!empty($options['response_headers'])) {

			$received[$key] = array();

			curl_setopt($handle, CURLOPT_HEADERFUNCTION, function ($curl, $line) use (&$received, $key) {

				$received[$key] = api_http_header_line($received[$key], $line);

				return strlen($line);

			});

		}

		curl_multi_add_handle($multi, $handle);

		$pending[$key] = array('handle' => $handle, 'max_body' => $settings['max_body'], 'errno' => 0);

	}

	// Every handle has its own timeout, so the loop ends within the longest.
	do {

		$state = curl_multi_exec($multi, $running);

		if (($running > 0) && (curl_multi_select($multi, 1.0) === -1)) {

			usleep(10000);

		}

	} while (($running > 0) && (($state === CURLM_OK) || ($state === CURLM_CALL_MULTI_PERFORM)));

	// A transfer's own result code is read from the multi handle; curl_errno()
	// on an easy handle run by curl_multi says nothing.
	while ($info = curl_multi_info_read($multi)) {

		foreach ($pending as $key => $item) {

			if ($item['handle'] === $info['handle']) {

				$pending[$key]['errno'] = (int)$info['result'];

			}

		}

	}

	foreach ($pending as $key => $item) {

		$handle = $item['handle'];

		if ($item['errno'] !== 0) {

			$results[$key]['errno'] = $item['errno'];

			$results[$key]['error'] = curl_strerror($item['errno'])
				. (function_exists('pg_curl_tls_hint') ? pg_curl_tls_hint($item['errno']) : '');

		} else {

			$response = (string)curl_multi_getcontent($handle);

			$results[$key]['status'] = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);

			$results[$key]['body'] = api_http_body(($item['max_body'] > 0) ? substr($response, 0, $item['max_body']) : $response);

			$results[$key]['ok'] = ($results[$key]['status'] >= 200 && $results[$key]['status'] < 300);

		}

		if (isset($received[$key])) {

			$results[$key]['headers'] = $received[$key];

		}

		$results[$key]['duration_ms'] = (int)round(((float)curl_getinfo($handle, CURLINFO_TOTAL_TIME)) * 1000);

		curl_multi_remove_handle($multi, $handle);

	}

	curl_multi_close($multi);

	return $results;

}

// A curl handle for one request whose address api_http_check_url() passed:
// the method, body and headers, the timeouts, no redirects, the verified
// certificate, the user agent, and curl pinned to the address that was
// checked. api_http_request() and api_http_request_many() both build theirs
// here, so a request sent with others is guarded as one sent alone.
function api_http_curl_handle($url, $settings, $check) {

	$parts = parse_url($url);

	$port = isset($parts['port'])
		? (int)$parts['port']
		: (strtolower($parts['scheme']) === 'https' ? 443 : 80);

	$handle = curl_init($url);

	$method  = $settings['method'];
	$body    = $settings['body'];
	$headers = $settings['headers'];

	curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);

	// A HEAD answer has no body; without this curl waits for one.
	if ($method === 'HEAD') {

		curl_setopt($handle, CURLOPT_NOBODY, true);

	}

	if ($body !== null && $method !== 'GET' && $method !== 'HEAD') {

		curl_setopt($handle, CURLOPT_POSTFIELDS, $body);

	}

	curl_setopt($handle, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($handle, CURLOPT_TIMEOUT, $settings['timeout']);
	curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, $settings['connect_timeout']);
	curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);

	if ($settings['decode']) {

		curl_setopt($handle, CURLOPT_ENCODING, '');

	}

	// The certificate is verified against the store the site chose
	// (pg_ca_bundle_effective(): the CURL_CA_BUNDLE override, the shipped
	// data/cacert.pem on a host whose own store is missing or failing, else
	// the server's own) - the same choice the update channel makes. There
	// is deliberately no insecure fallback: a delivery whose receiver cannot
	// be identified is a delivery to whoever answered, and this client is
	// what carries webhooks, push and the keys to the shop's marketplace
	// accounts.
	curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, 1);
	curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 2);

	$ca_file = pg_ca_bundle_effective();

	if ($ca_file !== '') {
		curl_setopt($handle, CURLOPT_CAINFO, $ca_file);
	}

	curl_setopt($handle, CURLOPT_USERAGENT, $settings['user_agent']);

	// The address that was checked is the address that is called.
	curl_setopt($handle, CURLOPT_RESOLVE, array($parts['host'] . ':' . $port . ':' . $check['ip']));

	return $handle;

}

// The settings api_http_request() works with, from its method and options.
// Without the opt-in options a request is what it always was: the Pinegrap
// user agent, https only, no decoding, 10 seconds, 1000 bytes of body kept,
// 5 seconds to connect.
function api_http_request_settings($method, $options) {

	$agent = isset($options['agent']) ? (string)$options['agent'] : 'outbound';

	return array(
		'method'          => strtoupper((string)$method),
		'body'            => isset($options['body'])     ? $options['body']          : null,
		'headers'         => isset($options['headers'])  ? $options['headers']       : array(),
		'timeout'         => isset($options['timeout'])  ? (int)$options['timeout']  : 10,
		'connect_timeout' => 5,
		'max_body'        => isset($options['max_body']) ? (int)$options['max_body'] : 1000,
		'user_agent'      => (isset($options['user_agent']) && ((string)$options['user_agent'] !== ''))
			? (string)$options['user_agent']
			: 'Pinegrap/' . (defined('VERSION') ? VERSION : '') . ' (+' . $agent . ')',
		'allow_http'      => !empty($options['allow_http']),
		'decode'          => !empty($options['decode']),
		'head_get_on_405' => !empty($options['head_get_on_405'])
	);

}

// Whether a HEAD answered with $status is asked again with GET: only a 405
// (method not allowed), and only when the caller asked for it.
function api_http_retry_as_get($method, $status, $settings) {

	return ($method === 'HEAD') && ((int)$status === 405) && !empty($settings['head_get_on_405']);

}

// The response headers with one more line taken in, by lower-case name. A
// status line starts the headers over: an interim answer (100 Continue) has
// headers of its own that are not the answer's. A challenge sent in more than
// one WWW-Authenticate line is joined into one list (RFC 9110 5.3), so a
// Bearer challenge after a Basic one is not lost; any other header keeps its
// last line.
function api_http_header_line($received, $line) {

	$line = (string)$line;

	if (stripos($line, 'HTTP/') === 0) {

		return array();

	}

	if (strpos($line, ':') === false) {

		return $received;

	}

	list($name, $value) = explode(':', $line, 2);

	$name = strtolower(trim($name));
	$value = trim($value);

	if (($name === 'www-authenticate') && isset($received[$name]) && ($received[$name] !== '') && ($value !== '')) {

		$value = $received[$name] . ', ' . $value;

	}

	$received[$name] = $value;

	return $received;

}

// One piece of a body read with the complete option: kept in $buffer, then
// the count curl is told was taken. The piece's length goes on; 0, once
// $complete says the body is complete, is a short count, on which curl ends
// the transfer with error 23 and $stopped is set. An empty piece (an empty
// body) asks nothing.
function api_http_take_chunk(&$buffer, &$stopped, $chunk, $complete) {

	$chunk = (string)$chunk;

	$buffer .= $chunk;

	if (($chunk === '') || !call_user_func($complete, $buffer)) {

		return strlen($chunk);

	}

	$stopped = true;

	return 0;

}

// Whether a transfer curl failed is the stop the complete option asked for:
// error 23 (CURLE_WRITE_ERROR) after the write function refused a piece. Any
// other error, or a write error with no stop, stays a failure.
function api_http_stop_is_success($stopped, $errno) {

	return ($stopped === true) && ((int)$errno === 23);

}

// Whether a failed attempt is worth repeating.
//
// A refusal the receiver meant - 400, 404, 410 - will be refused again in an
// hour, and retrying it for a day only fills their log and ours. A timeout, a
// connection error, a 429 or anything in the 500s is the receiver having a
// moment, which is exactly what a retry is for.
function api_http_should_retry($outcome) {

	if ($outcome['ok']) {

		return false;

	}

	if ($outcome['status'] === 0) {

		return true;

	}

	if ($outcome['status'] === 408 || $outcome['status'] === 429) {

		return true;

	}

	return ($outcome['status'] >= 500);

}


// curl's error number behind a failure of api_http_request(), or behind its
// text alone where only that was kept (a webhook queue row); 0 for one with
// no number of its own. Pure.
function api_http_failure_errno($errno, $error) {

	if ((int)$errno > 0) {

		return (int)$errno;

	}

	// In this order: the text of an SSL fault carries this server's own hint
	// about certificates behind curl's words.
	$marks = array(
		array(28, '/timed out|timeout was reached|connection timeout/i'),
		array(6, '/could not resolve|does not resolve/i'),
		array(35, '/ssl_connect/i'),
		array(52, '/empty reply/i'),
		array(56, '/connection reset|(recv|send) failure/i'),
		array(60, '/certificate/i'),
		array(35, '/\bssl|\btls\b/i'),
		array(7, '/failed to connect|connection refused|couldn\'t connect/i')
	);

	foreach ($marks as $mark) {

		if (preg_match($mark[1], (string)$error)) {

			return $mark[0];

		}

	}

	return 0;

}

// Why a call got no answer, in the reader's words. $outcome is an
// api_http_request() answer without a status, or array('error' => text) where
// only its text was kept. $sends: the call did something at the other end, so
// a late or broken answer also says that it may have been received. curl's own
// English text only for a fault not known here.
function api_http_failure_text($outcome, $sends = false) {

	$error = (string)$outcome['error'];

	$received = $sends ? ' ' . lang('The call may have been received all the same, so look there before you try again.') : '';

	switch (api_http_failure_errno(isset($outcome['errno']) ? $outcome['errno'] : 0, $error)) {

		case 28:

			$ms = preg_match('/after ([0-9]+) (?:ms|milliseconds)/i', $error, $match)
				? (int)$match[1]
				: (int)(isset($outcome['duration_ms']) ? $outcome['duration_ms'] : 0);

			$seconds = max(1, (int)round($ms / 1000));

			// The time ran out before a connection stood: nothing was sent.
			if (preg_match('/^(connection time|failed to connect)/i', $error)) {

				return lang(array('string' => 'no connection could be made within {var:1} seconds.', 'vars' => $seconds));

			}

			return lang(array('string' => 'nothing came back within {var:1} seconds.', 'vars' => $seconds)) . $received;

		case 6:

			return lang('the name of the address was not found. Check how it is written.');

		case 7:

			return lang('nothing takes calls at that address at the moment, so no connection could be made.');

		case 60:
		case 51:
		case 77:

			return lang('the security certificate of the address could not be trusted, so nothing was sent. It may have run out or belong to another name, or this server\'s list of trusted certificates is out of date.');

		case 35:

			return lang('a secure connection could not be made, so nothing was sent.');

		case 52:
		case 55:
		case 56:

			return lang('the connection broke off before an answer came.') . $received;

	}

	return ($error !== '') ? lang($error) : '';

}
