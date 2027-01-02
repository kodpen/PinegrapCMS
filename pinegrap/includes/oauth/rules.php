<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The OAuth 2.1 rules that need no database: which redirect addresses a
 * client may register, how a presented one is matched against them, PKCE,
 * the scope string and the client metadata documents a client may identify
 * itself with. Kept apart from the server so they can be tested on their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED') && !defined('PG_OAUTH_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// RFC 4648 section 5, without padding: what PKCE and the tokens are written in.
function pg_oauth_base64url($binary) {

	return rtrim(strtr(base64_encode((string)$binary), '+/', '-_'), '=');

}

// The loopback names a native application may listen on. RFC 8252 7.3 lets
// such an application pick its port at the moment it signs in, so these are
// the only hosts where the port is not part of the match.
function pg_oauth_is_loopback_host($host) {

	$host = strtolower(trim((string)$host, '[]'));

	return in_array($host, array('127.0.0.1', '::1', 'localhost'), true);

}

// Schemes a redirect address may never use. Each would hand the code to
// something other than the application that asked for it: a script run in the
// page, a file or a blob on the machine, or another kind of program - mail,
// telephone, a socket, an Android intent.
function pg_oauth_forbidden_redirect_schemes() {

	return array('javascript', 'vbscript', 'data', 'file', 'blob', 'about', 'filesystem',
		'view-source', 'jar', 'ftp', 'ws', 'wss', 'mailto', 'tel', 'sms', 'intent');

}

// Whether an address may be registered as a redirect target.
//
// https to any host; plain http only to the machine the client runs on; and a
// private-use scheme for an application on the person's own device. RFC 8252
// 7.1 asks for that scheme to be a reversed domain name (com.example.app:/cb),
// but the desktop applications people connect use their product's name -
// cursor://, vscode://, kiro:// - so a single word is accepted too. What
// keeps the code safe either way is PKCE: another program that claimed the
// same scheme did not start the request and does not hold the verifier. No
// fragment (RFC 6749 3.1.2) and no user name in front of the host, which is
// how https://site.com@evil.com/ reads as the site at a glance. No backslash
// either: it is no URI character (RFC 3986), and a browser reads it as a slash
// in an http(s) address, so https://evil.com\.site.com/ goes to evil.com while
// the consent screen would name the whole string as its host. The host of an
// http(s) address is plain ASCII letters, digits, dots, hyphens and
// underscores, or a bracketed IPv6 address: the consent screen names it, and
// a letter from another alphabet (https://\u0441laude.ai/), a full-width dot
// or a percent-escape (claude.ai%2eevil.com) would show one host while the
// browser goes to another. A client on an international domain registers it
// in its xn-- form.
function pg_oauth_redirect_uri_is_acceptable($uri) {

	if (!is_string($uri) || ($uri === '') || (strlen($uri) > 1000)) {

		return false;

	}

	if (preg_match('/[\x00-\x20\x7F\\\\]/', $uri) === 1) {

		return false;

	}

	$parts = parse_url($uri);

	if (!is_array($parts) || !isset($parts['scheme'])) {

		return false;

	}

	if (isset($parts['fragment']) || (strpos($uri, '#') !== false)) {

		return false;

	}

	$scheme = strtolower($parts['scheme']);

	if (($scheme === 'https') || ($scheme === 'http')) {

		if (!isset($parts['host']) || ($parts['host'] === '') || isset($parts['user']) || isset($parts['pass'])) {

			return false;

		}

		if (preg_match('/^(?:\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9._\-]+)$/D', $parts['host']) !== 1) {

			return false;

		}

		if ($scheme === 'http') {

			return pg_oauth_is_loopback_host($parts['host']);

		}

		return true;

	}

	if ((preg_match('/^[a-z][a-z0-9+.\-]*$/', $scheme) !== 1)
		|| in_array($scheme, pg_oauth_forbidden_redirect_schemes(), true)
		|| isset($parts['user']) || isset($parts['pass'])) {

		return false;

	}

	// Something after the colon: a scheme on its own names no place.
	return (trim((string)substr($uri, strlen($parts['scheme']) + 1), '/') !== '');

}

// What is left of a loopback http address once the parts that do not matter
// are taken away - the port, which the application picks when it signs in
// (RFC 8252 7.3), and which of the three loopback names it was written with,
// all of which reach the same machine: a client that registered 127.0.0.1
// and listens on localhost is the same client. An empty path is the root
// (RFC 3986 6.2.3). Null for any other address.
function pg_oauth_loopback_rest($uri) {

	$parts = is_string($uri) ? parse_url($uri) : false;

	if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
		|| (strtolower($parts['scheme']) !== 'http')
		|| !pg_oauth_is_loopback_host($parts['host'])
		|| isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {

		return null;

	}

	$path = isset($parts['path']) ? $parts['path'] : '';

	return (($path === '') ? '/' : $path) . (isset($parts['query']) ? '?' . $parts['query'] : '');

}

// Whether the redirect address on a request is one the client registered.
//
// Compared as strings, exactly (OAuth 2.1 section 2.3.1): no prefix matching,
// no normalising, nothing that would let a path or a query string the client
// never registered through. The one exception is a loopback http address,
// compared by its path and query alone (pg_oauth_loopback_rest()).
function pg_oauth_redirect_uri_matches($registered, $presented) {

	if (!is_array($registered) || !is_string($presented) || ($presented === '')) {

		return false;

	}

	foreach ($registered as $uri) {

		if (is_string($uri) && ($uri === $presented)) {

			return true;

		}

	}

	$presented_rest = pg_oauth_loopback_rest($presented);

	if ($presented_rest === null) {

		return false;

	}

	foreach ($registered as $uri) {

		if (pg_oauth_loopback_rest($uri) === $presented_rest) {

			return true;

		}

	}

	return false;

}

// Where an authorization answer goes, as the consent screen names it:
// array('kind' => ..., 'text' => ...). 'web' is an https address, named by its
// host. 'device' is a loopback address - a program on the person's own
// computer - named by its host and port. 'app' is a private-use scheme, named
// by the scheme and host, because the scheme is what says which application
// receives it.
function pg_oauth_redirect_destination($uri) {

	$parts = is_string($uri) ? parse_url($uri) : false;

	if (!is_array($parts) || !isset($parts['scheme'])) {

		return array('kind' => 'web', 'text' => (string)$uri);

	}

	$scheme = strtolower($parts['scheme']);

	$host = isset($parts['host']) ? strtolower($parts['host']) : '';

	if (pg_oauth_loopback_rest($uri) !== null) {

		return array('kind' => 'device', 'text' => $host . (isset($parts['port']) ? ':' . (int)$parts['port'] : ''));

	}

	if (($scheme === 'https') || ($scheme === 'http')) {

		return array('kind' => 'web', 'text' => $host);

	}

	return array(
		'kind' => 'app',
		'text' => ($host !== '')
			? $scheme . '://' . $host
			: mb_substr($scheme . ':' . (isset($parts['path']) ? $parts['path'] : ''), 0, 80)
	);

}

// Whether an authorize request's state can be carried through the consent
// screen and handed back. It is returned exactly as it came (RFC 6749 4.1.2):
// a client signs or encrypts it and compares it whole, so a state cut to fit
// fails its check as surely as a forged one. Signed states run to a kilobyte
// or two; a longer one is refused rather than shortened.
function pg_oauth_state_max() {

	return 4096;

}

function pg_oauth_state_is_acceptable($state) {

	return is_string($state) && (strlen($state) <= pg_oauth_state_max());

}

// A code_challenge for S256 is the base64url form of a SHA-256 digest: 43
// characters, nothing else. The D modifier keeps $ from matching before a
// final line break, which would let "<43 characters>\n" through.
function pg_oauth_challenge_is_valid($challenge) {

	return is_string($challenge) && (preg_match('/^[A-Za-z0-9_\-]{43}$/D', $challenge) === 1);

}

// Whether the verifier sent to the token endpoint is the one the challenge was
// made from (RFC 7636 4.6). Only S256: the plain method hands the secret over
// on the front channel and OAuth 2.1 drops it.
function pg_oauth_pkce_verify($verifier, $challenge) {

	if (!is_string($verifier) || (preg_match('/^[A-Za-z0-9\-._~]{43,128}$/D', $verifier) !== 1)) {

		return false;

	}

	if (!pg_oauth_challenge_is_valid($challenge)) {

		return false;

	}

	return hash_equals($challenge, pg_oauth_base64url(hash('sha256', $verifier, true)));

}

// The scope parameter as a list: space separated, each value once, in the
// order given. The API's scopes are lower case, so the comparison is too.
function pg_oauth_scope_parse($scope) {

	if (!is_string($scope)) {

		return array();

	}

	$list = array();

	foreach (preg_split('/ +/', trim($scope), -1, PREG_SPLIT_NO_EMPTY) as $value) {

		$value = strtolower($value);

		if (!in_array($value, $list, true)) {

			$list[] = $value;

		}

	}

	return $list;

}

function pg_oauth_scope_string($scopes) {

	return is_array($scopes) ? implode(' ', array_values($scopes)) : '';

}

// The access scopes a refresh asks for (RFC 6749 6): $scope is the request's
// scope value, $known every scope the site has, $granted the consent with
// each write scope's read added (api_scopes_expand()). Values the site has no
// scope of are passed over, as on the consent screen. Returns null when the
// new access token holds the whole consent - no scope sent, nothing known
// asked for, or all of it asked for again - false when more than was granted
// is asked for, else the narrower list, sorted. The consent itself never
// changes, so the next refresh may ask for all of it again.
function pg_oauth_refresh_scopes($scope, $known, $granted) {

	$granted = is_array($granted) ? array_values($granted) : array();

	$asked = array_values(array_intersect(pg_oauth_scope_parse($scope), is_array($known) ? $known : array()));

	if (empty($asked)) {

		return null;

	}

	if (count(array_diff($asked, $granted)) > 0) {

		return false;

	}

	if (count(array_diff($granted, $asked)) === 0) {

		return null;

	}

	sort($asked);

	return $asked;

}

// What an access token may do on this request: $effective is the
// connection's scopes today (pg_oauth_effective_scopes()), $narrowed the set
// its last refresh asked for, with each write scope's read added, or null when
// it asked for none. The person's rights and the ceiling still apply, since
// $effective is worked out on every call.
function pg_oauth_access_scopes($effective, $narrowed) {

	$effective = is_array($effective) ? array_values($effective) : array();

	if (!is_array($narrowed)) {

		return $effective;

	}

	$scopes = array_intersect($effective, $narrowed);

	sort($scopes);

	return array_values($scopes);

}

// The narrowed set stored on a connection's row (api_devices.access_scopes,
// a JSON list) as a list, or null when the column is empty, missing or not a
// list: then the consent applies.
function pg_oauth_stored_access_scopes($value) {

	if (($value === null) || ($value === '')) {

		return null;

	}

	$list = json_decode((string)$value, true);

	return is_array($list) ? array_values(array_filter($list, 'is_string')) : null;

}

// The scopes an authorization request asks for, as the consent screen offers
// them: $known is every scope the site has, $available what this person may
// hand over. Values the site has no scope of - openid, offline_access, a
// client's own word for "everything" - are passed over (RFC 6749 3.3 lets the
// server ignore part of a request), so a client that adds them to real ones
// connects with the real ones, and one that asks for nothing this site knows
// is treated like one that asked for nothing: everything available is listed
// and the person chooses. Empty when every real scope asked for is out of
// this person's reach.
function pg_oauth_scope_requested($scope, $known, $available) {

	$available = is_array($available) ? array_values($available) : array();

	$asked = array_intersect(pg_oauth_scope_parse($scope), is_array($known) ? $known : array());

	if (empty($asked)) {

		return $available;

	}

	return array_values(array_intersect($available, $asked));

}

// The consent screen's presets, in the order shown: key => label (English,
// lang() at the screen) and the scopes it ticks. $groups is api_scope_groups(),
// $all the scopes "All" ticks (api_assistant_scopes() without the reads it
// leaves out). Every preset ticks writing in the Workspace and the Tasks, so
// the application can always propose a record change as a card
// (workspace.changes.propose). "Change records too" alone ticks other writes:
// what "All" ticks and pg_oauth_consent_record_writes() without $never, what
// sign-in gives nobody (api_missing_never()); under the others the person
// ticks a write by hand. A group the site lacks (a module switched off) adds
// nothing.
function pg_oauth_consent_presets(array $groups, array $all, array $never = array()) {

	$scopes = function (array $keys, array $halves) use ($groups) {

		$list = array();

		foreach ($keys as $key) {

			foreach ($halves as $half) {

				if (isset($groups[$key][$half]) && ((string)$groups[$key][$half] !== '')) {

					$list[] = (string)$groups[$key][$half];

				}

			}

		}

		return $list;

	};

	$base = $scopes(pg_oauth_consent_base_groups(), array('read', 'write'));

	$reads = function (array $keys) use ($scopes) {

		return $scopes($keys, array('read'));

	};

	$all = array_values(array_unique(array_merge($base, $all)));

	$writes = array_diff(pg_oauth_consent_record_writes($groups, $all), $never);

	return array(
		'workspace'  => array('label' => 'Workspace', 'scopes' => $base),
		'design'     => array('label' => 'Design', 'scopes' => array_merge($base, $reads(pg_oauth_consent_design_groups()))),
		'content'    => array('label' => 'Content', 'scopes' => array_merge($base, $reads(pg_oauth_consent_content_groups()))),
		'store'      => array('label' => 'Store', 'scopes' => array_merge($base, $reads(pg_oauth_consent_store_groups()))),
		'accounting' => array('label' => 'Accounting', 'scopes' => array_merge($base, $reads(array('erp', 'erp_cash')))),
		'all'        => array('label' => 'All', 'scopes' => $all),
		'writes'     => array('label' => 'Change records too', 'scopes' => array_values(array_unique(array_merge($all, $writes))))
	);

}

// The writes of the site's permission list a preset may tick beside the
// Workspace's and the Tasks': every one, so a permission added to the list
// enters by itself, but for a row that says a person ticks it ('no_preset'
// with its reason, or 'by_hand', api_scope_groups()) and for a write that
// brings a read which is not among $all, the scopes "All" ticks.
function pg_oauth_consent_record_writes(array $groups, array $all) {

	$writes = array();

	foreach (array_diff_key($groups, array_flip(pg_oauth_consent_base_groups())) as $group) {

		$read = isset($group['brings']) ? (string)$group['brings'] : (string)$group['read'];

		if (((string)$group['write'] !== '') && empty($group['by_hand']) && empty($group['no_preset'])
			&& (($read === '') || in_array($read, $all, true))) {

			$writes[] = (string)$group['write'];

		}

	}

	return $writes;

}

// The boxes on the screen ($asked) the preset that ticks the writes left
// unticked ($ticked), for naming them: scope => the reason on its row, '' for
// a read or a row without one. One a group, its write before its read; a read whose
// write is ticked comes with it and is left out.
function pg_oauth_consent_left_out(array $groups, array $asked, array $ticked) {

	$left = array();

	foreach ($groups as $group) {

		foreach (array('write', 'read') as $half) {

			$scope = (string)$group[$half];

			if (($scope === '') || !in_array($scope, $asked, true)) {

				continue;

			}

			if (!in_array($scope, $ticked, true)) {

				$reason = isset($group['no_preset']) ? $group['no_preset'] : (isset($group['read_note']) ? $group['read_note'] : '');

				$left[$scope] = ($half === 'write') ? (string)$reason : '';

			}

			break;

		}

	}

	return $left;

}

// Whether the chosen preset is the one that ticks record writes and one is
// among the boxes ticked ($ticked): the application or the site may leave
// none to tick, and then nothing is changed without a card.
function pg_oauth_consent_writes_records($preset, array $ticked, array $groups) {

	$writes = array_column(array_diff_key($groups, array_flip(pg_oauth_consent_base_groups())), 'write');

	return ($preset === 'writes') && (count(array_intersect($ticked, array_filter($writes))) > 0);

}

// The scope groups every preset ticks to read and write. The sign-in card of
// New application (api_app_templates()) ticks the same ones, so a site's
// sign-in application holds what each preset offers.
function pg_oauth_consent_base_groups() {

	return array('workspace', 'tasks');

}

// Whether the site offers all of pg_oauth_consent_base_groups(), which is
// while the Workspace is on: switched off, it keeps a smaller workspace group
// (flows, tables, mail) and there are no messages, tasks or cards.
function pg_oauth_consent_base_on(array $groups) {

	return count(array_diff(pg_oauth_consent_base_groups(), array_keys($groups))) === 0;

}

// The scope groups the store preset reads.
function pg_oauth_consent_store_groups() {

	return array('products', 'orders', 'customers', 'offers', 'comments', 'commissions', 'campaigns', 'contact_groups');

}

// The scope groups the design preset reads: the designed pages' layouts,
// the pages and files they use, and their A/B experiments.
function pg_oauth_consent_design_groups() {

	return array('design', 'pages', 'files', 'experiments');

}

// The scope groups the content preset reads: pages, files, events, form
// entries, SEO findings, content review, visitor comments and translations
// (a module's group, which adds nothing while the module is switched off).
function pg_oauth_consent_content_groups() {

	return array('pages', 'files', 'calendars', 'forms', 'seo', 'content_review', 'comments', 'translations');

}

// The preset the screen opens with, and the one a request names when it is
// one of $presets (pg_oauth_consent_presets()).
function pg_oauth_consent_preset_key($requested, array $presets) {

	$requested = is_string($requested) ? $requested : '';

	return isset($presets[$requested]) ? $requested : 'all';

}

// The boxes ticked on the consent screen: what the preset ticks of what the
// application asked for ($asked), in $asked's order.
function pg_oauth_consent_ticked(array $asked, array $preset_scopes) {

	return array_values(array_intersect($asked, $preset_scopes));

}

// Which of the Workspace's and the Tasks' writes, ticked by every preset, the
// screen cannot offer, and why: group key => 'account' (the person's own
// account lacks the right), 'site' (the operator's sign-in application does
// not hold it) or 'asked' (the application asked for less). $groups is
// api_scope_groups(), $asked what the screen offers, $ceiling the sign-in
// application's scopes (pg_oauth_ceiling()), $owner the person's
// (api_owner_scopes()). Nothing is missing while the Workspace is off. Without this
// the screen drops the box in silence and the connection finds no task tool.
function pg_oauth_consent_base_missing(array $groups, array $asked, array $ceiling, array $owner) {

	$missing = array();

	if (!pg_oauth_consent_base_on($groups)) {

		return $missing;

	}

	foreach (pg_oauth_consent_base_groups() as $key) {

		$scope = isset($groups[$key]['write']) ? (string)$groups[$key]['write'] : '';

		if (($scope === '') || in_array($scope, $asked, true)) {

			continue;

		}

		if (!in_array($scope, $owner, true)) {

			$missing[$key] = 'account';

		} elseif (!in_array($scope, $ceiling, true)) {

			$missing[$key] = 'site';

		} else {

			$missing[$key] = 'asked';

		}

	}

	return $missing;

}

// The scopes the application is after, for naming what it cannot be given:
// $scope is the request's scope value, $known every scope the site has,
// $ceiling the sign-in application's (pg_oauth_ceiling()). All of them when
// the request names none the site knows, and also when it names all of
// $ceiling: that is the list the site publishes (scopes_supported), so such
// an application asked for everything it was told of.
function pg_oauth_consent_wanted($scope, array $known, array $ceiling) {

	$asked = array_values(array_intersect($known, pg_oauth_scope_parse($scope)));

	if (empty($asked) || (count(array_diff(array_intersect($ceiling, $known), $asked)) === 0)) {

		return array_values($known);

	}

	return $asked;

}

// The permissions the screen has no box for because the site's sign-in
// application does not hold them, one scope a group: its write, which brings
// the read, or its read. Only what this person could hand over and the
// application is after: $wanted is pg_oauth_consent_wanted(), $owner the
// person's scopes (api_owner_scopes(), which leaves out a module that is
// switched off), $never what sign-in gives nobody (api_missing_never()),
// $told the group keys a notice of pg_oauth_consent_base_missing() names.
// The groups the chosen preset ticks ($preset_scopes) come first, the rest
// follow in $groups' order.
function pg_oauth_consent_not_held(array $groups, array $wanted, array $ceiling, array $owner, array $never, array $told, array $preset_scopes) {

	$missing = array_diff(array_intersect($wanted, $owner), $ceiling, $never);

	$first = array();

	$rest = array();

	foreach ($groups as $key => $group) {

		if (in_array($key, $told, true)) {

			continue;

		}

		foreach (array('write', 'read') as $half) {

			$scope = isset($group[$half]) ? (string)$group[$half] : '';

			if (($scope === '') || !in_array($scope, $missing, true)) {

				continue;

			}

			if (array_intersect(array((string)$group['read'], (string)$group['write']), $preset_scopes)) {

				$first[] = $scope;

			} else {

				$rest[] = $scope;

			}

			break;

		}

	}

	return array_merge($first, $rest);

}

// The redirect address with the answer added to its query string, keeping any
// query it was registered with.
function pg_oauth_redirect_with($redirect_uri, $params) {

	$query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

	if ($query === '') {

		return $redirect_uri;

	}

	return $redirect_uri . ((strpos($redirect_uri, '?') === false) ? '?' : '&') . $query;

}

// A resource indicator (RFC 8707 2): an absolute address with no fragment.
// Trailing slashes are not significant to anybody comparing them by eye, so
// they are not significant here either.
function pg_oauth_resource_normalise($resource) {

	if (!is_string($resource)) {

		return '';

	}

	$resource = trim($resource);

	if (($resource === '') || (strpos($resource, '#') !== false)) {

		return '';

	}

	$parts = parse_url($resource);

	if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {

		return '';

	}

	return rtrim($resource, '/');

}

// The resource a code's tokens are issued for (RFC 8707 2.2): the one the
// authorization request named ($stored), or, when it named none, the one the
// token request names ($asked, already checked and in the site's own
// spelling). Empty when neither did: the token is good on every resource.
function pg_oauth_issued_resource($stored, $asked) {

	$stored = is_string($stored) ? $stored : '';

	return ($stored !== '') ? $stored : (is_string($asked) ? $asked : '');

}

// The link that opens Claude's "Add custom connector" dialog with the name and
// the MCP server address filled in, or '' when the address cannot be a
// connector: Claude connects only to https. The address is passed exactly as
// the site names it in its answers, because the client compares the two; only
// its own query and fragment are left out, so nothing in it can add a
// parameter to the link. Both values are URL-encoded; the caller escapes the
// link for the attribute it is printed in.
function pg_oauth_claude_connect_link($mcp_address, $name) {

	if (!is_string($mcp_address)) {

		return '';

	}

	$address = trim($mcp_address);

	$cut = strcspn($address, '?#');

	$address = substr($address, 0, $cut);

	$parts = parse_url($address);

	if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
		|| (strtolower($parts['scheme']) !== 'https') || ($parts['host'] === '')
		|| isset($parts['user']) || isset($parts['pass'])) {

		return '';

	}

	$name = is_string($name) ? trim($name) : '';

	if ($name === '') {

		$name = 'Pinegrap';

	}

	return 'https://claude.ai/customize/connectors?modal=add-custom-connector'
		. '&connectorName=' . rawurlencode($name)
		. '&connectorUrl=' . rawurlencode($address);

}

// The largest client metadata document read, in bytes. The document holds a
// name, a few addresses and a handful of flags; the draft that defines it
// suggests 5 KB, and anything much bigger is not a client describing itself.
function pg_oauth_metadata_document_limit() {

	return 5120;

}

// Whether a client_id is the address of a client metadata document
// (draft-ietf-oauth-client-id-metadata-document 3): https, with a path, and
// none of the parts that make two spellings of an address differ or hide
// where it points - no fragment, no user name, no dot segments. A query
// string is allowed but not encouraged by the draft, and not needed by any
// client, so it is refused too.
function pg_oauth_client_id_is_url($client_id) {

	if (!is_string($client_id) || (strlen($client_id) > 255) || (stripos($client_id, 'https://') !== 0)) {

		return false;

	}

	if (preg_match('/[^\x21-\x7E]/', $client_id) === 1) {

		return false;

	}

	$parts = parse_url($client_id);

	if (!is_array($parts) || !isset($parts['host']) || ($parts['host'] === '')
		|| isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
		|| isset($parts['fragment']) || (strpos($client_id, '#') !== false) || (strpos($client_id, '?') !== false)) {

		return false;

	}

	$path = isset($parts['path']) ? $parts['path'] : '';

	if (($path === '') || ($path === '/')) {

		return false;

	}

	foreach (explode('/', $path) as $segment) {

		if (($segment === '.') || ($segment === '..')) {

			return false;

		}

	}

	return true;

}

// A text an application says of itself, on one line and cut to $length
// letters. Characters that turn the reading direction or that nobody sees are
// taken out, so its name reads on every screen as it is stored; the one that
// joins an emoji stays.
function pg_oauth_client_text($value, $length) {

	if (!is_string($value)) {

		return '';

	}

	$value = (string)preg_replace('/[\x{061C}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]+/u', '', $value);

	return mb_substr(trim((string)preg_replace('/[\p{Cc}\x{2028}\x{2029}]+/u', ' ', $value)), 0, $length);

}

// Reads a client metadata document fetched from $client_id. Answers
// array('ok' => bool, 'error' => string, 'client' => array) where client
// holds what the site keeps: name, client_uri, redirect_uris, software_id,
// software_version.
//
// The document must name the address it was read from as its client_id -
// otherwise any page could pass itself off as another client. It describes a
// public client: a shared secret cannot be published at a public address, so
// a document carrying one, or asking for a secret-based method, is refused.
// Errors are English and ASCII: they end up in an OAuth error_description.
function pg_oauth_metadata_document_client($client_id, $json) {

	$fail = function ($error) {

		return array('ok' => false, 'error' => $error, 'client' => array());

	};

	if (!is_string($json) || ($json === '') || (strlen($json) > pg_oauth_metadata_document_limit())) {

		return $fail('The client metadata document is empty or larger than 5 KB.');

	}

	$document = json_decode($json, true);

	if (!is_array($document) || (array_keys($document) === range(0, count($document) - 1))) {

		return $fail('The client metadata document is not a JSON object.');

	}

	if (!isset($document['client_id']) || !is_string($document['client_id']) || ($document['client_id'] !== $client_id)) {

		return $fail('The client metadata document does not name its own address as client_id.');

	}

	if (isset($document['client_secret']) || isset($document['client_secret_expires_at'])) {

		return $fail('A client metadata document cannot carry a client secret.');

	}

	$method = isset($document['token_endpoint_auth_method']) ? $document['token_endpoint_auth_method'] : 'none';

	if ($method !== 'none') {

		return $fail('Only token_endpoint_auth_method none is supported for a client metadata document.');

	}

	if (isset($document['grant_types'])
		&& (!is_array($document['grant_types']) || !in_array('authorization_code', $document['grant_types'], true))) {

		return $fail('The client metadata document does not allow the authorization_code grant.');

	}

	if (isset($document['response_types'])
		&& (!is_array($document['response_types']) || !in_array('code', $document['response_types'], true))) {

		return $fail('The client metadata document does not allow response_type code.');

	}

	if (!isset($document['redirect_uris']) || !is_array($document['redirect_uris'])
		|| empty($document['redirect_uris']) || (count($document['redirect_uris']) > 10)) {

		return $fail('The client metadata document must list between one and ten redirect_uris.');

	}

	$redirect_uris = array();

	foreach ($document['redirect_uris'] as $uri) {

		if (!pg_oauth_redirect_uri_is_acceptable($uri)) {

			return $fail('A redirect_uri in the client metadata document is not acceptable.');

		}

		$redirect_uris[] = $uri;

	}

	$text = function ($name, $length) use ($document) {

		return pg_oauth_client_text(isset($document[$name]) ? $document[$name] : '', $length);

	};

	$client_uri = $text('client_uri', 255);

	if (($client_uri !== '') && (stripos($client_uri, 'https://') !== 0)) {

		$client_uri = '';

	}

	return array(
		'ok'     => true,
		'error'  => '',
		'client' => array(
			'name'             => $text('client_name', 100),
			'client_uri'       => $client_uri,
			'redirect_uris'    => array_values(array_unique($redirect_uris)),
			'software_id'      => $text('software_id', 100),
			'software_version' => $text('software_version', 40)
		)
	);

}
