<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where an application may send a shopper back to after a payment at a
 * payment service: the hosts written in the application's settings by the
 * person who gives it "Storefront checkout", and the check of an address the
 * application names. With no host listed the shopper comes back to the
 * site's own order page.
 *
 * A list is one config_text row an application. It holds the application's
 * public key beside the hosts, so a row left behind never speaks for another
 * application that later gets the same number.
 *
 * Pure helpers first; api_return_hosts_of() and api_return_hosts_write() use
 * the database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/cors.php');

// The most hosts one application may list.
define('PG_API_RETURN_HOSTS_MAX', 10);

// The longest return address taken, in bytes.
define('PG_API_RETURN_ADDRESS_MAX', 1000);

// The config_text name an application's list is kept under.
function api_return_hosts_name($app_id) {

	return 'api_app_return_hosts_' . (int)$app_id;

}

// A host with its port in the one spelling two hosts are compared in: lower
// case, its own letters in their ASCII (punycode) form, no trailing dot, the
// port only when it is not 443. '' for anything that is no public host name:
// a wildcard, a user part, a path, an IP address in any notation, a name
// without a dot (localhost).
function api_return_host_normalize($host) {

	$parts = api_return_host_split($host);

	if ($parts === null) {

		return '';

	}

	list($name, $port) = $parts;

	$labels = explode('.', $name);

	// A last label of digits, or 0x and hex digits, makes the whole an IPv4
	// address to a browser.
	if ((count($labels) < 2) || preg_match('~^(?:[0-9]+|0x[0-9a-f]*)$~D', end($labels))) {

		return '';

	}

	return $name . ((($port === 0) || ($port === 443)) ? '' : ':' . $port);

}

// array(name, port) of a host as typed, the port 0 when none is given, or
// null when it is no host name at all.
function api_return_host_split($host) {

	if (!is_string($host) || ($host === '')) {

		return null;

	}

	if (preg_match('~[^\x00-\x7f]~', $host)) {

		$ascii = api_cors_idn_ascii('https://' . $host);

		if ($ascii === '') {

			return null;

		}

		$host = substr($ascii, 8);

	}

	$host = strtolower($host);

	if (!preg_match('~^((?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*)\.?(?::([0-9]{1,5}))?$~D', $host, $match)) {

		return null;

	}

	$port = isset($match[2]) ? (int)$match[2] : 0;

	if ((strlen($match[1]) > 253) || (isset($match[2]) && (($port < 1) || ($port > 65535)))) {

		return null;

	}

	return array($match[1], $port);

}

// The hosts of a typed text - one a line, or parted by commas or spaces -
// normalised and without repeats, and the entries that are no host as they
// were typed. An entry may be pasted as https://host/.
function api_return_hosts_parse($text) {

	$hosts = array();

	$invalid = array();

	foreach (preg_split('~[\s,;]+~', is_string($text) ? $text : '', -1, PREG_SPLIT_NO_EMPTY) as $entry) {

		$host = api_return_host_normalize(preg_replace('~^https://([^/]*)/?$~iD', '$1', $entry));

		if ($host === '') {

			$invalid[] = $entry;

		} elseif (!in_array($host, $hosts, true)) {

			$hosts[] = $host;

		}

	}

	return array('hosts' => $hosts, 'invalid' => $invalid);

}

// The stored text of a list; '' for none, which removes the row.
function api_return_hosts_text($api_key, $hosts) {

	return $hosts ? json_encode(array('key' => (string)$api_key, 'hosts' => array_values($hosts))) : '';

}

// The hosts of a stored text, checked again on the way out so a hand-edited
// row can never widen them; none when the row is another application's.
function api_return_hosts_read($text, $api_key) {

	$stored = json_decode((string)$text, true);

	if (!is_array($stored) || !isset($stored['key'], $stored['hosts']) || !is_array($stored['hosts'])
		|| ((string)$api_key === '') || ($stored['key'] !== (string)$api_key)) {

		return array();

	}

	$parsed = api_return_hosts_parse(implode("\n", array_filter($stored['hosts'], 'is_string')));

	return array_slice($parsed['hosts'], 0, PG_API_RETURN_HOSTS_MAX);

}

// Whether an application may send a shopper back to this address.
//   $address the address as the application sent it
//   $hosts   the application's list
//   $api_key its public key: a test key may also return to localhost, over
//            http too and on any port, and that host can stand in no list
// Returns array('address' => the address with its host in the compared
// spelling, 'refused' => '') or array('address' => '', 'refused' => why):
//   invalid  no whole address: a missing scheme, a control character, a
//            space, a backslash, a quote or an angle bracket, a letter
//            outside ASCII after the host, a fragment, or too long
//   scheme   not https
//   user     a user name or password in it
//   host     the host is not one of the listed
// The path and the query stay the application's.
function api_return_address_check($address, $hosts, $api_key) {

	$refuse = function ($why) {
		return array('address' => '', 'refused' => $why);
	};

	// A browser reads a backslash as a slash and drops a tab or a line break,
	// so an address holding one is not what it looks like.
	if (!is_string($address) || (strlen($address) > PG_API_RETURN_ADDRESS_MAX)
		|| !preg_match('~^([a-z][a-z0-9+.-]*)://([^/?#\\\\\x00-\x20\x7f]+)((?:[/?][\x21\x24-\x3b\x3d\x3f-\x5b\x5d-\x5f\x61-\x7e]*)?)$~iD', $address, $match)) {

		return $refuse('invalid');

	}

	$scheme = strtolower($match[1]);

	if (($scheme !== 'https') && ($scheme !== 'http')) {

		return $refuse('scheme');

	}

	if (strpos($match[2], '@') !== false) {

		return $refuse('user');

	}

	$rest = $match[3];

	if (strpos((string)$api_key, 'pg_test_') === 0) {

		$parts = api_return_host_split($match[2]);

		if (($parts !== null) && ($parts[0] === 'localhost')) {

			return array('address' => $scheme . '://localhost' . ($parts[1] ? ':' . $parts[1] : '') . $rest, 'refused' => '');

		}

	}

	if ($scheme !== 'https') {

		return $refuse('scheme');

	}

	$host = api_return_host_normalize($match[2]);

	if (($host === '') || !in_array($host, (array)$hosts, true)) {

		return $refuse('host');

	}

	return array('address' => 'https://' . $host . $rest, 'refused' => '');

}

// An application's stored list.
function api_return_hosts_of($app_id, $api_key) {

	return api_return_hosts_read(pg_config_text(api_return_hosts_name($app_id)), $api_key);

}

// Writes an application's list and says in the Site Log and the audit log
// which hosts were added and removed. False when it could not be written;
// true without a line when nothing differs.
function api_return_hosts_write($app_id, $api_key, $name, $before, $after, $username) {

	$added = array_values(array_diff($after, $before));

	$removed = array_values(array_diff($before, $after));

	if (!$added && !$removed) {

		return true;

	}

	if (!pg_config_text_save(api_return_hosts_name($app_id), api_return_hosts_text($api_key, $after))) {

		return false;

	}

	pg_audit('update', 'api_apps', (int)$app_id, array('return_hosts' => implode(', ', $before)), array('return_hosts' => implode(', ', $after)), $name);

	if ($added) {

		log_activity(lang(array(
			'string' => '{var:1} may now send shoppers back to {var:2} after a payment',
			'vars'   => array($name, implode(', ', $added))
		)), $username);

	}

	if ($removed) {

		log_activity(lang(array(
			'string' => '{var:1} may no longer send shoppers back to {var:2} after a payment',
			'vars'   => array($name, implode(', ', $removed))
		)), $username);

	}

	return true;

}
