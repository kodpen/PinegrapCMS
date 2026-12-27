<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shopper's account over the storefront API: sign-in, sign-up, refresh,
 * sign-out and password reset. Each goes through the website's own door - its
 * password check and throttle, its registration rules, its reset e-mail -
 * and answers in the API's shape. The tokens are includes/api/storefront_session.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The files arrive before the upgrade step does: without auth_tokens.kind a
// row written here would be a website session.
function api_storefront_require_ready() {

	if (!pg_auth_tokens_table_exists() || !pg_auth_tokens_have_kind()) {

		api_fail(503, 'service_unavailable', lang('Customer sign-in waits for the site\'s database update. Run the software upgrade to finish it.'));

	}

	// The tokens are signed with a key of the site's own.
	if (pg_encryption_key_own() === '') {

		api_fail(503, 'service_unavailable', lang('Customer sign-in is not ready on this site yet. System Status says what is missing.'));

	}

}

// POST /storefront/customer/sign-in
function api_storefront_customer_sign_in($params) {

	require_once(dirname(__FILE__) . '/account.php');

	api_storefront_require_ready();

	$username = trim((string)$params['email']);
	$door = api_auth_password_door($username, isset($params['otp']) ? $params['otp'] : '', array(
		'guard'        => 'api_storefront_sign_in_guard',
		'failed'       => 'api_storefront_sign_in_failed',
		'code_blocked' => 'api_storefront_code_blocked'
	));

	if ($door['refusal'] !== '') {

		log_activity(lang(array(
			'string' => 'customer sign-in through an application was refused (email or username: {var:1})',
			'vars'   => $username
		)), 'UNKNOWN');

		if ($door['refusal'] === 'password') {

			api_fail(401, 'sign_in_failed', lang('The username or password is not correct.'));

		}

		if ($door['refusal'] === 'code') {

			api_storefront_address_failed();

			api_fail(401, 'sign_in_failed', lang('The verification code is not correct.'));

		}

		api_storefront_second_step_refused($door['refusal']);

	}

	$app = api_current_app();
	$issued = api_storefront_session_open($app, $door['user_id']);

	log_activity(lang(array(
		'string' => 'customer signed in through an application ({var:1})',
		'vars'   => api_storefront_app_name($app)
	)), api_storefront_username($door['user_id']));

	api_ok(api_storefront_session_present($issued), 201);

}

// The second step's answers that are not a wrong code.
function api_storefront_second_step_refused($refusal) {

	if ($refusal === 'code_missing') {

		api_fail(401, 'mfa_required', lang('This account uses two-step verification. Send the code from the authenticator app in otp.'));

	}

	if ($refusal === 'unsupported') {

		api_fail(403, 'mfa_unsupported', lang('This account\'s two-step verification uses a passkey, which cannot be used here. Add an authenticator app on the website.'));

	}

	api_fail(403, 'mfa_setup_required', lang('This account must set up two-step verification on the website before it can sign in here.'));

}

// POST /storefront/customer/sign-up
//
// pg_member_register() is the registration form's own check and write; the
// posted fields reach it as the form's do, on a liveform. This entry point
// has no session (integration.php), so what the form keeps there ends with
// the request, and it is emptied before the answer.
function api_storefront_customer_sign_up($params) {

	require_once(dirname(__FILE__) . '/account.php');

	api_storefront_require_ready();

	api_storefront_sign_up_guard();

	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');

	// While the site does not say whether an address has an account, every
	// try counts and the answer is one for every address.
	$after_link = pg_email_confirmation_on();

	if ($after_link) {

		api_storefront_sign_up_counted();
		api_storefront_sign_up_address_guard((string)$params['email']);

	}

	$password = trim(api_account_raw_input('password'));
	$form = new liveform('register');

	foreach (array(
		'first_name'      => (string)$params['first_name'],
		'last_name'       => (string)$params['last_name'],
		'email'           => (string)$params['email'],
		'password'        => $password,
		'password_verify' => $password
	) as $field => $value) {

		$form->assign_field_value($field, $value);

	}

	if (isset($params['username']) && ($params['username'] !== '')) {

		$form->assign_field_value('username', (string)$params['username']);

	}

	if (!empty($params['email_opt_in'])) {

		$form->assign_field_value('opt_in', '1');

	}

	$kvkk = pg_legal_kvkk_settings();

	$registered = pg_member_register($form, array(
		'without_browser' => true,
		'opt_in_asked'    => isset($params['email_opt_in']),
		'app'             => api_storefront_app_name(api_current_app()),
		'kvkk_consent'    => pg_legal_kvkk_consent_given(empty($params['kvkk_consent']) ? null : '1', $kvkk['consent'])
	));

	$errors = ($registered['ok'] || !empty($registered['sent'])) ? array() : api_storefront_form_errors($form);

	$form->remove();

	// The account opens from the link of the e-mail, and so do the welcome
	// e-mail, the staff notice and the session, on the website.
	if (!empty($registered['sent'])) {

		api_ok(array('accepted' => true), 202);

	}

	// Counted when an account was opened and when the answer tells that an
	// address has one, not for a password under the rule.
	if (!$after_link && ($registered['ok'] || ($registered['taken'] !== ''))) {

		api_storefront_sign_up_counted();

	}

	if ($registered['taken'] !== '') {

		api_storefront_taken($registered['taken']);

	}

	if (!$registered['ok']) {

		api_fail_field_errors($errors);

	}

	pg_widget_load('account');
	pg_account_email_send_welcome($registered['user_id'], 'registration', 0);
	api_storefront_staff_notice($registered['user_id']);

	$app = api_current_app();

	log_activity(lang(array(
		'string' => 'customer account opened through an application ({var:1})',
		'vars'   => api_storefront_app_name($app)
	)), api_storefront_username($registered['user_id']));

	api_ok(api_storefront_session_present(api_storefront_session_open($app, $registered['user_id'])), 201);

}

// A 409 for an address or a user name another account has. The website's form
// says as much, and the sign-up limit bounds how many can be asked.
function api_storefront_taken($field) {

	if ($field === 'username') {

		api_fail(409, 'username_taken', lang('The username you entered is already in use. Please enter a different username.'), 'username');

	}

	api_fail(409, 'email_taken', lang('The email address you entered is already in use. Please enter a different email address.'), 'email');

}

// The notice of a new member to the Registration e-mail address. It names the
// account signed in in the session (pg_member_registration_notice()); there
// is no session here, so the account is put in its place for the notice
// alone.
function api_storefront_staff_notice($user_id) {

	$_SESSION['sessionuserid'] = (int)$user_id;

	pg_member_registration_notice();

	unset($_SESSION['sessionuserid']);

}

// What the registration rules refused, one row a field, the texts the form
// shows. The second copy of a value is marked without a text and is not a
// field of the call.
function api_storefront_form_errors($form) {

	$errors = array();

	foreach ($form->field_error_texts() as $field => $message) {

		if (($message !== '') && in_array($field, array('first_name', 'last_name', 'username', 'email', 'password'), true)) {

			$errors[] = api_field_error($field, 'invalid', $message);

		}

	}

	if (empty($errors)) {

		$errors[] = api_field_error('email', 'invalid', lang('The account could not be opened.'));

	}

	return $errors;

}

// POST /storefront/customer/refresh
function api_storefront_customer_refresh($params) {

	api_ok(api_storefront_session_present(api_storefront_refresh_run()));

}

// The exchange, or its refusal. The token is read as sent, so what is
// compared is exactly what was presented.
function api_storefront_refresh_run() {

	require_once(dirname(__FILE__) . '/account.php');

	api_storefront_require_ready();

	$exchanged = api_storefront_session_exchange(api_account_raw_input('refresh_token'), api_current_app());

	if ($exchanged['error'] === 'setup') {

		api_storefront_second_step_refused('setup');

	}

	if ($exchanged['error'] === 'expired') {

		api_fail(401, 'customer_token_expired', lang('The customer has been signed out for too long. Sign in again.'));

	}

	if ($exchanged['error'] !== '') {

		api_fail(401, 'customer_token_invalid', lang('The refresh token is not valid. Sign the customer in again.'));

	}

	return $exchanged;

}

// The 'idempotency_restore' function of the refresh: the retry carries the
// token itself, so the exchange is asked again and answers as it would
// without a key - the same pair within the minute, a refusal after it.
function api_storefront_refresh_restore($stored) {

	return api_storefront_session_present(api_storefront_refresh_run());

}

// POST /storefront/customer/sign-out
function api_storefront_customer_sign_out($params) {

	$token = trim((string)api_header('Pinegrap-Customer-Token'));

	if ($token === '') {

		api_storefront_customer_required();

	}

	api_storefront_require_ready();

	$app = api_current_app();
	$read = api_storefront_access_read($token, (int)$app['id'], time(), pg_encryption_key_own());

	if ($read['state'] === 'invalid') {

		api_fail(401, 'customer_token_invalid', lang('The customer token is not valid. Sign the customer in again.'));

	}

	$row = api_storefront_session_row($read['selector']);

	if ($row !== null) {

		pg_auth_token_revoke($read['selector']);

		log_activity(lang(array(
			'string' => 'customer signed out through an application ({var:1})',
			'vars'   => api_storefront_app_name($app)
		)), (string)$row['user_username']);

	}

	api_ok(array('signed_out' => true));

}

// POST /storefront/customer/password-reset
//
// One answer for every address: the lookup, the token and the mail are the
// website's (pg_password_reset_request()), which spends the same time either
// way.
function api_storefront_customer_password_reset($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/password_reset_request.php');

	$email = trim((string)$params['email']);
	$set_password_url = get_page_type_url('set password');

	if ($set_password_url === false) {

		api_fail(503, 'service_unavailable', lang('Sorry, password reset is not available on this website right now.'));

	}

	$wait = pg_password_reset_target_wait($email);

	if ($wait > 0) {

		api_storefront_too_many($wait, lang(array('string' => 'Too many password reset requests. Please wait {var:1} minutes and try again.', 'vars' => api_storefront_minutes($wait))));

	}

	pg_widget_load('account');
	pg_password_reset_request($email, '', $set_password_url, pg_account_email_setting('forgot_password', 'reset', 0));

	api_ok(array('accepted' => true), 202);

}

/* ---------------------------------------------------------------------------
   Answers
   --------------------------------------------------------------------------- */

function api_storefront_username($user_id) {

	return (string)api_value("SELECT user_username FROM user WHERE user_id = '" . (int)$user_id . "' LIMIT 1");

}

// The part of the answer that is a secret or runs from now, given again by a
// retry.
function api_storefront_session_token_fields($issued) {

	$now = time();

	return array(
		'customer_token'     => $issued['access_token'],
		'expires_in'         => max(0, (int)$issued['access_expires'] - $now),
		'expires_at'         => api_time($issued['access_expires']),
		'refresh_token'      => $issued['refresh_token'],
		'refresh_expires_in' => max(0, (int)$issued['refresh_expires'] - $now),
		'refresh_expires_at' => api_time($issued['refresh_expires'])
	);

}

function api_storefront_session_present($issued) {

	$person = api_row("SELECT user.user_id, user.user_email, contacts.first_name, contacts.last_name
		FROM user
		LEFT JOIN contacts ON contacts.id = user.user_contact
		WHERE user.user_id = '" . (int)$issued['user_id'] . "' LIMIT 1");

	return array_merge(api_storefront_session_token_fields($issued), array(
		'session_id' => $issued['selector'],
		'customer'   => array(
			'id'         => (int)$issued['user_id'],
			'email'      => is_array($person) ? (string)$person['user_email'] : '',
			'first_name' => is_array($person) ? (string)$person['first_name'] : '',
			'last_name'  => is_array($person) ? (string)$person['last_name'] : ''
		)
	));

}

function api_storefront_session_schema() {

	return array(
		'customer_token'     => 'string?',
		'expires_in'         => 'integer',
		'expires_at'         => 'datetime',
		'refresh_token'      => 'string?',
		'refresh_expires_in' => 'integer',
		'refresh_expires_at' => 'datetime',
		'session_id'         => 'string',
		'customer'           => array('id' => 'integer', 'email' => 'string', 'first_name' => 'string', 'last_name' => 'string')
	);

}
