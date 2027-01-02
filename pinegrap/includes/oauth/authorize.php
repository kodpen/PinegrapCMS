<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The authorization endpoint: the page where a person signed in on the site
 * lets an outside application act for them, or refuses.
 *
 * Two kinds of failure are told apart, as RFC 6749 4.1.2.1 requires. Until
 * the client and its redirect address are known to be genuine, nothing is
 * sent anywhere: the page says what is wrong, because redirecting to an
 * address that was never registered would turn this endpoint into an open
 * redirect. After that, every refusal goes back to the client with an error
 * code, so the application can tell its user what happened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_OAUTH_ENTRY')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/api/missing_permission.php');

// A page with nothing but a message, for the failures that cannot go back to
// the client. $detail is the technical reason, in English, for whoever
// develops the application.
function pg_oauth_authorize_page_error($message, $detail = '') {

	http_response_code(400);

	pg_oauth_authorize_headers();

	echo output_header_secure(array('title' => lang('Connect an application')))
		. '<main class="container py-7 md:py-12">
			<div class="card mx-auto shadow-sm" style="max-width: 30rem;">
				<div class="card-body p-7">
					<h1 class="h5 mb-5"><i class="bi bi-plug me-3" aria-hidden="true"></i>' . h(lang('Connect an application')) . '</h1>
					<div class="alert theme-danger mb-0" role="alert"><i class="bi bi-exclamation-triangle-fill me-3" aria-hidden="true"></i>' . h($message) . '</div>'
						. (($detail !== '') ? '<p class="small fg-secondary mt-5 mb-0"><code>' . h($detail) . '</code></p>' : '') . '
				</div>
			</div>
		</main>'
		. output_footer_secure();

	exit();

}

// The consent screen is never drawn inside another site's frame: a page that
// can be framed can be clicked through by a person who cannot see it.
function pg_oauth_authorize_headers() {

	if (headers_sent()) {

		return;

	}

	header('X-Frame-Options: DENY');

	header("Content-Security-Policy: frame-ancestors 'none'", false);

	header('Cache-Control: no-store');

	header('Referrer-Policy: no-referrer');

}

// Sends the answer back to the client and stops. state is returned exactly as
// it came; iss names this server (RFC 9207), so a client talking to several
// cannot be handed a code from the wrong one.
function pg_oauth_authorize_return($redirect_uri, $params, $state) {

	if ($state !== '') {

		$params['state'] = $state;

	}

	$params['iss'] = pg_oauth_issuer();

	header('Location: ' . pg_oauth_redirect_with($redirect_uri, $params), true, 302);

	exit();

}

// Why the signed-in person may not connect an application, as English for
// the client's developer (RFC 6749 4.1.2.1), or '' when they may. $session is
// the session ($_SESSION); $has_rights is api_device_account_has_rights().
//
// An operator who used "Log in as" holds the other person's session: a
// connection made from it would leave them a token in that person's name
// that outlives the session and that the person never agreed to, which is
// why device pairing refuses it too (api_pairing_refusal()). Pure.
function pg_oauth_authorize_account_refusal($session, $has_rights) {

	if (is_array($session) && !empty($session['software']['logged_in_as_different_user'])) {

		return 'An application cannot be connected while signed in as another user.';

	}

	if (!$has_rights) {

		return 'This account cannot connect applications.';

	}

	return '';

}

function pg_oauth_authorize() {

	$post = ($_SERVER['REQUEST_METHOD'] === 'POST');

	$request = $post ? $_POST : $_GET;

	$param = function ($name) use ($request) {

		return (isset($request[$name]) && is_string($request[$name])) ? $request[$name] : '';

	};

	// Is there anything to connect to at all.
	if (!pg_oauth_ready() || !api_settings()['enabled'] || !pg_oauth_active()) {

		pg_oauth_authorize_page_error(lang('Connecting applications is not switched on for this site.'));

	}

	if (api_settings()['require_https'] && !pg_request_is_https()) {

		pg_oauth_authorize_page_error(lang('This API requires a secure (https) connection.'));

	}

	$signed_in = isset($_SESSION['sessionuserid']) && ((string)$_SESSION['sessionuserid'] !== '');

	// A client that names itself with the address of its metadata document is
	// read from that address, which only happens for somebody signed in: the
	// person signs in first, on the site's own page, and comes back here.
	// Nothing goes to the client on the way, so this is no open redirect.
	if (pg_oauth_client_id_is_url($param('client_id')) && !$signed_in) {

		if ($post) {

			pg_oauth_authorize_page_error(lang('Your session has ended. Start again from the application.'));

		}

		header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/index.php?send_to=' . urlencode(get_request_uri()));

		exit();

	}

	// The client and where it wants the answer. Nothing is sent to the client
	// until both are known to be its own.
	$resolved = pg_oauth_client_resolve($param('client_id'));

	$client = $resolved['client'];

	if ($client === null) {

		// A client registered long ago and swept as unused still holds its
		// old client_id and sends it here; only adding it again makes it
		// register anew.
		pg_oauth_authorize_page_error(lang('The application asking to connect is not known to this site. Start again from the application; if this keeps happening, remove the server there and add it again.'), $resolved['error']);

	}

	if ($client['status'] !== 'active') {

		pg_oauth_authorize_page_error(lang('This application has been turned off on this site and cannot connect. Ask the site\'s administrator if you need it.'));

	}

	$registered = pg_oauth_client_redirect_uris($client);

	// As the client sent it: the token request has to repeat it only when it
	// was sent (OAuth 2.1 4.1.3), so the code keeps this spelling.
	$presented_redirect = $param('redirect_uri');

	$redirect_uri = $presented_redirect;

	if (($redirect_uri === '') && (count($registered) === 1)) {

		$redirect_uri = $registered[0];

	}

	// Checked again here as well as at registration: a client registered
	// before a rule was added still holds the address it registered then.
	if (!pg_oauth_redirect_uri_matches($registered, $redirect_uri) || !pg_oauth_redirect_uri_is_acceptable($redirect_uri)) {

		pg_oauth_authorize_page_error(lang('The return address does not belong to the application asking to connect.'));

	}

	$state = $param('state');

	// From here a refusal goes back to the client. Its description is for the
	// client's developer and RFC 6749 4.1.2.1 keeps it to printable ASCII, so
	// it is written in English; the person reads the client's own message.
	$fail = function ($error, $description) use ($redirect_uri, $state) {

		pg_oauth_authorize_return($redirect_uri, array(
			'error'             => $error,
			'error_description' => $description
		), $state);

	};

	// Handed back whole with the refusal too: the client still finds its own
	// state on the answer.
	if (!pg_oauth_state_is_acceptable($state)) {

		$fail('invalid_request', 'The state is longer than ' . pg_oauth_state_max() . ' bytes.');

	}

	if ($param('response_type') !== 'code') {

		$fail('unsupported_response_type', 'Only response_type=code is supported.');

	}

	// PKCE on every request, S256 only (OAuth 2.1 4.1.1).
	$challenge = $param('code_challenge');

	if (!pg_oauth_challenge_is_valid($challenge) || ($param('code_challenge_method') !== 'S256')) {

		$fail('invalid_request', 'A code_challenge with code_challenge_method=S256 is required.');

	}

	// The resource the tokens are for. Stored in the site's own spelling, so
	// the token endpoint and the resource compare like with like.
	$resource = '';

	if ($param('resource') !== '') {

		$key = pg_oauth_resource_key($param('resource'));

		if ($key === '') {

			$fail('invalid_target', 'The resource is not one this site serves.');

		}

		$resources = pg_oauth_resources();

		$resource = rtrim($resources[$key], '/');

	}

	// Who is connecting. Somebody who is not signed in goes to the sign-in
	// screen, two-step verification included, and comes back here.
	if (!$signed_in) {

		if ($post) {

			pg_oauth_authorize_page_error(lang('Your session has ended. Start again from the application.'));

		}

		header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/index.php?send_to=' . urlencode(get_request_uri()));

		exit();

	}

	validate_user();

	$user_id = (int)$_SESSION['sessionuserid'];

	$owner = api_load_owner($user_id);

	$refusal = pg_oauth_authorize_account_refusal($_SESSION, ($owner !== null) && api_device_account_has_rights($owner));

	if ($refusal !== '') {

		$fail('access_denied', $refusal);

	}

	$app = pg_oauth_app();

	$available = pg_oauth_available_scopes($app, $owner);

	// No scope asked for means everything this person may hand over; the
	// screen lists it and they choose. Values the site does not know are
	// passed over (pg_oauth_scope_requested()).
	$asked = pg_oauth_scope_requested($param('scope'), api_scopes_all(), $available);

	if (empty($asked)) {

		$fail('invalid_scope', 'None of the requested scopes can be granted by this account.');

	}

	if ($post) {

		validate_token_field();

		if ($param('pg_oauth_action') !== 'allow') {

			$fail('access_denied', 'The person declined the connection.');

		}

		$chosen = (isset($_POST['grant']) && is_array($_POST['grant']))
			? array_values(array_intersect($asked, array_filter($_POST['grant'], 'is_string')))
			: array();

		if (empty($chosen)) {

			$fail('access_denied', 'No permission was granted.');

		}

		$code = pg_oauth_code_issue($client, $user_id, $presented_redirect, $chosen, $resource, $challenge);

		pg_oauth_authorize_return($redirect_uri, array('code' => $code), $state);

	}

	$groups = api_scope_groups();

	$ceiling = pg_oauth_ceiling($app);

	$owner_scopes = api_owner_scopes($owner);

	pg_oauth_authorize_consent($client, $owner, $asked, $redirect_uri, array(
		'client_id'             => (string)$client['client_id'],
		'redirect_uri'          => $presented_redirect,
		'response_type'         => 'code',
		'state'                 => $state,
		'code_challenge'        => $challenge,
		'code_challenge_method' => 'S256',
		'scope'                 => $param('scope'),
		'resource'              => $param('resource')
	), $param('pg_oauth_preset'), pg_oauth_consent_base_missing($groups, $asked, $ceiling, $owner_scopes), array(
		'wanted'  => pg_oauth_consent_wanted($param('scope'), api_scopes_all(), $ceiling),
		'ceiling' => $ceiling,
		'owner'   => $owner_scopes
	));

}

// The sentence under the box of a permission whose name does not say what it
// takes away, '' for any other.
function pg_oauth_authorize_grant_note($scope) {

	return ($scope === 'records:delete_permanently')
		? lang('If this is ticked, the application can delete records beyond recovery. Otherwise what it deletes goes to the Recycle Bin.')
		: '';

}

// What a preset's connection writes at once and what it only proposes as a
// card, one sentence shown under the preset. A card needs the read of its
// record (ws_proposal_scopes()), so each names the records the preset reads.
// $ticked is the boxes it ticked on this screen, null when not asked. With none
// but the Workspace's, the Tasks' and the two reads every account has, which
// no kind of card asks for - the person has no right to the preset's records,
// or the site lacks their module - no card can come.
function pg_oauth_authorize_preset_sentence($preset, $ticked = null) {

	if ($ticked !== null) {

		$without_card = array_merge(pg_oauth_consent_base_groups(), array('meta', 'content_review'));

		$records = array_filter($ticked, function ($scope) use ($without_card) {

			return !in_array(strtok($scope, ':'), $without_card, true);

		});

		$preset = empty($records) ? 'workspace' : $preset;

	}

	switch ($preset) {

		case 'workspace':

			return lang('Messages, notes, tasks and plans are written at once; products, pages and the site\'s other records are neither read nor changed, so no card comes for them.');

		case 'design':

			return lang('Messages, notes, tasks and plans are written at once; a change to a page, a file or a shared region arrives as a card for you to apply.');

		case 'content':

			return lang('Messages, notes, tasks and plans are written at once; a change to a page, a form record or an event arrives as a card for you to apply.');

		case 'store':

			return lang('Messages, notes, tasks and plans are written at once; a change to a product, an order or a contact arrives as a card for you to apply.');

		case 'accounting':

			return lang('Messages, notes, tasks and plans are written at once; a change to an account or a quote arrives as a card for you to apply.');

		case 'writes':

			return lang('Messages, notes, tasks and plans are written at once, and so is a change to a product, a page or another record ticked below; no card comes for them.');

	}

	return lang('Messages, notes, tasks and plans are written at once; a change to a product, a page or another record arrives as a card for you to apply.');

}

// The list of the boxes the preset that ticks the writes did not tick, each
// with why, or '' for none. $left is pg_oauth_consent_left_out(); a name leads
// to its box, and names with the same reason share a line.
function pg_oauth_authorize_left_out_html(array $groups, array $left) {

	$lines = array();

	foreach ($left as $scope => $reason) {

		if ($reason !== '') {

			$reason = lang($reason);

		} elseif (substr($scope, -5) === ':read') {

			$reason = lang('Reads data outside everyday work, such as logs, codes or system details.');

		} else {

			$reason = lang('Also reads data that "All" leaves out.');

		}

		$label = api_missing_label($groups, $scope);

		$lines[$reason][] = '<a href="#' . h(pg_oauth_authorize_grant_id($scope)) . '">' . h($label['group']) . '</a>';

	}

	if (empty($lines)) {

		return '';

	}

	$items = '';

	foreach ($lines as $reason => $names) {

		$items .= '<li>' . implode(', ', $names) . ': <span class="fg-secondary">' . h($reason) . '</span></li>';

	}

	return '<div class="small mb-5"><p class="mb-1">' . h(lang('These were left unticked. Tick the ones you want to give by hand:')) . '</p><ul class="mb-0 ps-5">' . $items . '</ul></div>';

}

// The id of a permission's box.
function pg_oauth_authorize_grant_id($scope) {

	return 'grant_' . preg_replace('/[^a-z0-9]+/', '_', $scope);

}

// What stands before the Allow button about the writes: a warning while the
// chosen preset ticked record writes ($writes, pg_oauth_consent_writes_records()),
// else when to tick one by hand.
function pg_oauth_authorize_writes_note($writes) {

	if ($writes) {

		return '<div class="alert theme-warning small mb-5" role="alert"><i class="bi bi-exclamation-triangle-fill me-3" aria-hidden="true"></i>'
			. h(lang('The application will change records itself, without showing you an approval card. Untick above what it should not change.')) . '</div>';

	}

	return '<p class="small fg-secondary mb-5">' . h(lang('Tick a write permission only if the application should change those records itself, without a card.')) . '</p>';

}

// What the screen says for a permission every preset ticks but it cannot
// offer ($why of pg_oauth_consent_base_missing()): which, and who can change
// it. $label is the permission's name on the screen.
function pg_oauth_authorize_missing_sentence($label, $why) {

	if ($why === 'account') {

		return lang(array('string' => 'The "{var:1}" permission cannot be given: your own account has no right to it.', 'vars' => $label));

	}

	if ($why === 'site') {

		return lang(array('string' => 'The "{var:1}" permission cannot be given: the sign-in application of this site does not hold it. An administrator ticks it in Application Access; then connect again.', 'vars' => $label));

	}

	return lang(array('string' => 'The "{var:1}" permission is not offered: the application did not ask for it. Remove the connection in the application and add it again.', 'vars' => $label));

}

// The line that names the permissions the site's sign-in application does not
// hold ($labels, as the boxes are written), or '' for none. $settings_url is
// Application Access for a person who opens it, '' for anybody else, who is
// told to tell the administrator. $told is whether a notice above already
// says who ticks a permission there and to connect again. A long list shows
// its first names, the rest open on a press.
function pg_oauth_authorize_not_held_html(array $labels, $settings_url, $told) {

	if (empty($labels)) {

		return '';

	}

	$shown = (count($labels) > 8) ? 6 : count($labels);

	$rest = array_slice($labels, $shown);

	$html = h(lang(array(
		'string' => $told
			? 'It does not hold these either: {var:1}'
			: 'The sign-in application of this site does not hold: {var:1}',
		'vars'   => implode(', ', array_slice($labels, 0, $shown))
	)));

	if (!empty($rest)) {

		$html .= '<details><summary>' . h(lang(array('string' => 'and {var:1} more', 'vars' => count($rest)))) . '</summary>' . h(implode(', ', $rest)) . '</details>';

	} else {

		$html .= '<br/>';

	}

	// A new tab keeps this request open beside the settings.
	$link = function ($words) use ($settings_url) {

		return '<a href="' . h($settings_url) . '" target="_blank" rel="noopener">' . h(lang($words)) . '</a>';

	};

	if ($settings_url !== '') {

		$html .= $told
			? $link('Open Application Access')
			: str_replace('{var:1}', $link('Application Access'), h(lang('To offer them, tick them in {var:1}, then connect the application again.')));

	} elseif (!$told) {

		$html .= h(lang('If the application needs them, tell the site\'s administrator.'));

	}

	return '<div class="small fg-secondary mb-3">' . $html . '</div>';

}

// The consent screen itself. $redirect_uri is where the answer goes; $hidden
// is the request as it came, posted back with the person's choice; $preset
// the preset the person picked (pg_oauth_consent_presets()), "all" if none;
// $missing is pg_oauth_consent_base_missing(); $held holds what
// pg_oauth_consent_not_held() compares: 'wanted', 'ceiling' and 'owner'.
function pg_oauth_authorize_consent($client, $owner, $asked, $redirect_uri, $hidden, $preset, $missing, $held) {

	pg_oauth_authorize_headers();

	$name = pg_oauth_client_name($client);

	$site = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== '')) ? ORGANIZATION_NAME : pg_oauth_host();

	$destination = pg_oauth_redirect_destination($redirect_uri);

	$return_host = parse_url($redirect_uri, PHP_URL_HOST);

	// A program on this computer or an application on this device is said so
	// in words; its address alone reads like a web site.
	$destination_labels = array(
		'device' => lang('A program on this computer'),
		'app'    => lang('An application on this device')
	);

	$destination_html = (isset($destination_labels[$destination['kind']])
			? h($destination_labels[$destination['kind']]) . '<br/>'
			: '')
		. '<code>' . h($destination['text']) . '</code>';

	$warning = function ($text) {

		return '<div class="alert theme-warning small" role="alert"><i class="bi bi-exclamation-triangle-fill me-3" aria-hidden="true"></i>' . h($text) . '</div>';

	};

	// The presets tick a set of what the application asked for: writing in
	// the Workspace and the Tasks, so it can propose a record change as a
	// card, and reads; a record write is ticked by hand or by the one preset
	// made for it. Each preset is a link to this page, so it works without a
	// script.
	$groups = api_scope_groups();

	$presets = pg_oauth_consent_presets($groups, api_assistant_scopes($groups, api_assistant_scopes_left_out()), api_missing_never('oauth'));

	$preset = pg_oauth_consent_preset_key($preset, $presets);

	$ticked = pg_oauth_consent_ticked($asked, $presets[$preset]['scopes']);

	$writes = pg_oauth_consent_writes_records($preset, $ticked, $groups);

	$left_out = ($preset === 'writes') ? pg_oauth_authorize_left_out_html($groups, pg_oauth_consent_left_out($groups, $asked, $ticked)) : '';

	$preset_links = '';

	foreach ($presets as $key => $entry) {

		$active = ($key === $preset);

		$preset_links .= '
			<a class="pg-seg-item"' . ($active ? ' aria-current="true"' : '')
				. ' href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/oauth.php/authorize?' . http_build_query($hidden + array('pg_oauth_preset' => $key), '', '&', PHP_QUERY_RFC3986)) . '">'
				. h(lang($entry['label'])) . '</a>';

	}

	// The sentence speaks of messages and tasks written at once, so it stands
	// only while both can be given; otherwise the screen says which cannot,
	// and nothing on a site whose Workspace is off.
	$preset_note = '';

	foreach ($missing as $key => $why) {

		$preset_note .= $warning(pg_oauth_authorize_missing_sentence(lang($groups[$key]['label']), $why));

	}

	if (($preset_note === '') && pg_oauth_consent_base_on($groups)) {

		$preset_note = '<p class="small fg-secondary mb-3">' . h(pg_oauth_authorize_preset_sentence((($preset === 'writes') && !$writes) ? 'all' : $preset, $ticked)) . '</p>';

	}

	// A permission the sign-in application does not hold has no box below, so
	// the person reads here why. Application Access opens to a manager and
	// above, as api_settings.php checks it.
	$labels = array();

	foreach (pg_oauth_consent_not_held($groups, $held['wanted'], $held['ceiling'], $held['owner'], api_missing_never('oauth'), array_keys($missing), $presets[$preset]['scopes']) as $scope) {

		$label = api_missing_label($groups, $scope);

		$labels[] = $label['label'];

	}

	$preset_note .= pg_oauth_authorize_not_held_html(
		$labels,
		((int)$owner['role'] < 3) ? PATH . SOFTWARE_DIRECTORY . '/api_settings.php' : '',
		in_array('site', $missing, true)
	);

	// One line per permission, grouped the way the API settings screen shows
	// them, the preset's boxes ticked to begin with: the person narrows what
	// the application asked for, never widens it.
	$rows = '';

	foreach (api_scope_groups() as $group) {

		$halves = array(
			'read'  => lang('Read only'),
			'write' => ($group['read'] === '') ? lang('Manage') : lang('Read and write')
		);

		foreach ($halves as $half => $label) {

			$scope = $group[$half];

			if (($scope === '') || !in_array($scope, $asked, true)) {

				continue;

			}

			$id = pg_oauth_authorize_grant_id($scope);

			$note = pg_oauth_authorize_grant_note($scope);

			$rows .= '
				<div class="form-field mb-1">
					<input class="check" type="checkbox" name="grant[]" value="' . h($scope) . '" id="' . h($id) . '"' . (in_array($scope, $ticked, true) ? ' checked="checked"' : '') . (($note !== '') ? ' aria-describedby="' . h($id) . '_note"' : '') . '/>
					<label class="" for="' . h($id) . '">' . h(lang($group['label'])) . ' <span class="fg-secondary">&middot; ' . h($label) . '</span>' . (($note !== '') ? '
						<span class="d-block small fg-secondary" id="' . h($id) . '_note">' . h($note) . '</span>' : '') . '</label>
				</div>';

		}

	}

	$fields = get_token_field();

	foreach ($hidden as $field => $value) {

		$fields .= '<input type="hidden" name="' . h($field) . '" value="' . h($value) . '"/>';

	}

	$unverified = ((string)$client['registered_by'] === 'dynamic')
		? $warning(lang('This application registered itself with the site. Connect it only if you started this from the application yourself.'))
		: '';

	// A client identified by its metadata document is known by the host that
	// published the document, which https vouches for; the name in the
	// document is whatever its author wrote. The answer going to another host
	// is allowed but worth a second look.
	$identity = pg_oauth_client_identity_host($client);

	$identity_row = '';

	if ($identity !== '') {

		$identity_row = '<dt>' . h(lang('Identified by')) . '</dt><dd><code>' . h($identity) . '</code></dd>';

		$redirect_scheme = strtolower((string)parse_url($redirect_uri, PHP_URL_SCHEME));

		if (($redirect_scheme === 'https') && is_string($return_host)
			&& (strtolower($return_host) !== $identity)
			&& (substr(strtolower($return_host), -strlen('.' . $identity)) !== '.' . $identity)) {

			$unverified = $warning(lang('The answer goes to a different address than the one this application is identified by. Connect it only if you expected that.'));

		}

	}

	$title = lang(array('string' => 'Connect {var:1}', 'vars' => $name));

	echo output_header_secure(array('title' => $title))
		. '<main class="container py-7 md:py-12">
			<div class="card mx-auto shadow-sm" style="max-width: 30rem;">
				<div class="card-body p-7">
					<h1 class="h5 mb-5"><i class="bi bi-plug me-3" aria-hidden="true"></i>' . h($title) . '</h1>
					<p class="mb-5">' . h(lang(array(
						'string' => '{var:1} wants to use {var:2} on your behalf.',
						'vars'   => array($name, $site)
					))) . '</p>
					' . $unverified . '
					<dl class="small mb-5">
						' . $identity_row . '
						<dt>' . h(lang('Signed in as')) . '</dt>
						<dd>' . h($owner['username']) . '</dd>
						<dt>' . h(lang('Answer goes to')) . '</dt>
						<dd>' . $destination_html . '</dd>
					</dl>
					<form method="post" action="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/oauth.php/authorize') . '">
						' . $fields . '
						<p class="fw-semibold mb-3">' . h(lang('It will be able to:')) . '</p>
						<div class="pg-seg pg-seg-wrap mb-3" role="group" aria-label="' . h(lang('Permission presets')) . '">' . $preset_links . '</div>
						' . $preset_note . '
						<div class="border rounded-4 p-5 mb-3">' . $rows . '</div>
						' . $left_out . pg_oauth_authorize_writes_note($writes) . '
						<p class="small fg-secondary">' . h(lang('It never gets more than your own account may do. You can end the connection at any time on the Connected applications screen, in your account menu on the panel.')) . '</p>
						<button type="submit" name="pg_oauth_action" value="allow" class="pg-button pg-button-fill w-100">' . h(lang('Allow')) . '</button>
						<button type="submit" name="pg_oauth_action" value="deny" class="pg-button pg-button-quiet w-100 mt-3">' . h(lang('Cancel')) . '</button>
					</form>
				</div>
			</div>
		</main>'
		. output_footer_secure();

	exit();

}
