<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How often a shopper may try over the storefront API.
 *
 * What is counted by account or by e-mail address is the website's own
 * counter, so a password list or a mail flood has one allowance through both
 * doors. What is counted by address is the storefront's own, kept per
 * application: a shop front calls from one server for all its shoppers, so
 * counting it with the website's visitors would close the website's sign-in
 * for that server, and one shop's for all of its shoppers. Nothing here is
 * reported to the firewall; the application's own misuse (a wrong secret,
 * more calls than its limit) is counted where it always was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// Sign-ups an hour, per application and address.
function api_storefront_sign_ups_per_hour() {

	return 5;

}

// The address a Pinegrap-Shopper-Address header states, in the firewall's one
// written form, or '' for anything that is not exactly one public address: a
// list, a repeated header (which PHP joins with a comma), a port, a private
// or reserved address.
function api_storefront_stated_address($value) {

	$value = trim((string)$value);

	if (($value === '') || !waf_is_ip($value)) {

		return '';

	}

	$address = (string)waf_ip_normalize($value);

	return waf_ip_is_private_or_reserved($address) ? '' : $address;

}

// The address a shopper's limits are counted on: the one the application
// states, else the calling one. Asked by the limits and nothing else: it is
// the application's word, so no permission, no log line, no consent record
// and no session row is made from it. Read after api_authenticate(), which
// every storefront route passes.
function api_storefront_shopper_address() {

	$stated = api_storefront_stated_address(api_header('Pinegrap-Shopper-Address'));

	return ($stated !== '') ? $stated : (string)api_client_ip();

}

// The subject of an address counter: the application with the address (the
// /64 of an IPv6 one).
function api_storefront_address_subject() {

	$app = api_current_app();

	return 'storefront:' . (int)$app['id'] . ':' . waf_ip_subject(api_storefront_shopper_address());

}

function api_storefront_too_many($seconds, $message) {

	api_extra_headers('Retry-After', (string)(int)$seconds);

	api_fail(429, 'rate_limited', $message);

}

function api_storefront_minutes($seconds) {

	return max(1, (int)round($seconds / 60));

}

// Refuses a sign-in while the account is locked, by the website's lock, or
// the address has used up its failures, before the password is looked at.
function api_storefront_sign_in_guard($username) {

	if (!pg_login_throttle_enabled()) {

		return;

	}

	$limits = pg_login_throttle_limits();
	$account = pg_login_throttle_account_subject($username);

	if (($account !== '') && (waf_rate_hold_state($account, 'locku', $limits['lockout'])['hits'] > 0)) {

		api_storefront_too_many($limits['lockout'], lang(array('string' => 'Too many failed sign-in attempts. Please wait {var:1} minutes and try again.', 'vars' => api_storefront_minutes($limits['lockout']))));

	}

	if (waf_rate_hits(api_storefront_address_subject(), 'sfi', $limits['window']) >= $limits['attempts_address']) {

		api_storefront_too_many($limits['window'], lang(array('string' => 'Too many failed sign-in attempts. Please wait {var:1} minutes and try again.', 'vars' => api_storefront_minutes($limits['window']))));

	}

}

// Counts a wrong password: on the account as pg_login_record_failure() does,
// lock included, and on the storefront's own address counter.
function api_storefront_sign_in_failed($username) {

	if (!pg_login_throttle_enabled()) {

		return;

	}

	if (mt_rand(1, 50) === 1) {

		waf_rate_sweep();

	}

	$limits = pg_login_throttle_limits();
	$account = pg_login_throttle_account_subject($username);

	api_storefront_address_failed();

	if (($account === '') || (waf_rate_record($account, 'failu', $limits['window']) <= $limits['attempts'])) {

		return;

	}

	waf_rate_hold($account, 'locku');

	log_activity(pg_log_lang(array(
		'string' => 'sign-in locked for {var:1} after {var:2} failed attempts',
		'vars'   => array(trim((string)$username), $limits['attempts'])
	)), 'UNKNOWN');

	api_storefront_too_many($limits['lockout'], lang(array('string' => 'Too many failed sign-in attempts. Please wait {var:1} minutes and try again.', 'vars' => api_storefront_minutes($limits['lockout']))));

}

function api_storefront_address_failed() {

	if (pg_login_throttle_enabled()) {

		waf_rate_record(api_storefront_address_subject(), 'sfi', pg_login_throttle_limits()['window']);

	}

}

// Whether the account has tried too many codes: the account's half of
// pg_mfa_attempt_blocked(), in its counter. The address's half is the
// website's visitors' and is left alone.
function api_storefront_code_blocked($user_id) {

	return waf_rate_exceeded((string)(int)$user_id, 'mfa-u', 5, 600);

}

function api_storefront_sign_up_guard() {

	if (waf_rate_hits(api_storefront_address_subject(), 'sfu', 3600) >= api_storefront_sign_ups_per_hour()) {

		api_storefront_sign_up_refused();

	}

}

// The website's limit of tries with one typed e-mail address, with the same
// refusal. Asked while the site does not say whether an address has an
// account (pg_email_confirmation_on()).
function api_storefront_sign_up_address_guard($email) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_write_limit.php');

	if (pg_visitor_typed_address_throttled($email)) {

		api_storefront_sign_up_refused();

	}

}

function api_storefront_sign_up_refused() {

	api_storefront_too_many(3600, lang(array('string' => 'Too many accounts were opened from this address. Please wait {var:1} minutes and try again.', 'vars' => api_storefront_minutes(3600))));

}

function api_storefront_sign_up_counted() {

	waf_rate_record(api_storefront_address_subject(), 'sfu', 3600);

}
