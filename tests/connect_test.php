<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the connected-accounts rules that need no database
 * (includes/fn/connect.php): the provider and purpose files, the address the
 * person is sent to, scopes, where access tokens are cached, the identity
 * token checks and the screen a connection returns to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every provider file carries what the screens and the flow read.
function test_connect_providers_load_with_their_endpoints()
{
	$providers = pg_connect_providers();

	pg_assert_true(isset($providers['google']), 'Google');
	pg_assert_true(isset($providers['microsoft']), 'Microsoft');

	foreach ($providers as $key => $provider) {
		pg_assert_same($key, $provider['key'], $key . ': key is the file name');
		pg_assert_true($provider['label'] !== '', $key . ': label');
		// A provider connected from a pasted refresh token (Amazon) has no
		// consent page to send the browser to.
		if (pg_connect_pasted($provider)) {
			pg_assert_same('', $provider['authorize_url'], $key . ': no consent page');
		} else {
			pg_assert_same(0, strpos($provider['authorize_url'], 'https://'), $key . ': authorize over https');
		}
		pg_assert_same(0, strpos($provider['token_url'], 'https://'), $key . ': token over https');
		// A sign-in-only provider (Apple) is never connected, so it asks for
		// what its sign-in needs instead (tests/signin_test.php).
		// A provider that is not an OpenID provider (GitHub) names the
		// fields of its userinfo answer instead and has no issuer to check.
		// A provider that is not an identity provider at all (eBay) has one
		// connection per owner, named by its account_label.
		if (!empty($provider['identity_fields'])) {
			pg_assert_same(0, strpos($provider['userinfo_url'], 'https://'), $key . ': asks who the account is over https');
			pg_assert_true(isset($provider['identity_fields']['id']), $key . ': names its id field');
		} elseif (isset($provider['identity']) && ($provider['identity'] === false) && empty($provider['identity_scopes'])) {
			pg_assert_true(!empty($provider['account_label']), $key . ': names the one account');
		} else {
			if (!isset($provider['accounts']) || ($provider['accounts'] !== false)) {
				pg_assert_true(in_array('openid', $provider['identity_scopes'], true), $key . ': asks who the account is');
			}
			pg_assert_true(!empty($provider['issuers']) || !empty($provider['issuer_pattern']), $key . ': knows its issuer');
		}
		pg_assert_true(is_array($provider['setup']) && $provider['setup'], $key . ': setup steps');
	}

	pg_assert_same(null, pg_connect_provider('nope'), 'unknown provider');
	pg_assert_same(null, pg_connect_provider('../fn/connect'), 'a path is not a key');
}

function test_connect_account_purpose_serves_both_providers_and_owners()
{
	$purpose = pg_connect_purpose('account');

	pg_assert_true(is_array($purpose), 'account purpose');
	pg_assert_true(pg_connect_purpose_allows($purpose, 'google', 'site'), 'Google, the site');
	pg_assert_true(pg_connect_purpose_allows($purpose, 'microsoft', 'person'), 'Microsoft, a person');
	pg_assert_false(pg_connect_purpose_allows($purpose, 'example', 'site'), 'a provider it does not list');

	$site_only = array('owner' => 'site', 'scopes' => array('google' => array('x')));

	pg_assert_true(pg_connect_purpose_allows($site_only, 'google', 'site'), 'site-owned purpose, the site');
	pg_assert_false(pg_connect_purpose_allows($site_only, 'google', 'person'), 'site-owned purpose, a person');
	pg_assert_false(pg_connect_purpose_allows(null, 'google', 'site'), 'no purpose');
}

// The RFC 7636 appendix B example.
function test_connect_pkce_challenge_is_s256()
{
	$pkce = pg_connect_pkce('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk');

	pg_assert_same('E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', $pkce['challenge'], 'challenge');

	$fresh = pg_connect_pkce();

	pg_assert_true(strlen($fresh['verifier']) >= 43, 'a fresh verifier is long enough');
	pg_assert_same(1, preg_match('/^[A-Za-z0-9_-]+$/', $fresh['verifier']), 'and uses the unreserved characters');
}

function test_connect_scope_list_dedupes_and_keeps_order()
{
	pg_assert_same(array('openid', 'email', 'b'), pg_connect_scope_list("  openid email\topenid  b "), 'string');
	pg_assert_same(array('a', 'b'), pg_connect_scope_list(array('a', '', 'b', 'a', ' ')), 'list');
	pg_assert_same(array(), pg_connect_scope_list(''), 'empty');
}

function test_connect_request_scopes_add_the_purpose_to_the_identity()
{
	$provider = pg_connect_provider('google');
	$purpose = array('scopes' => array('google' => array('https://www.googleapis.com/auth/gmail.send', 'email')));

	pg_assert_same(
		array('openid', 'email', 'profile', 'https://www.googleapis.com/auth/gmail.send'),
		pg_connect_request_scopes($provider, $purpose),
		'identity first, the purpose after, no repeats');

	pg_assert_same(array('openid', 'email', 'profile'), pg_connect_request_scopes($provider, pg_connect_purpose('account')), 'account alone');

	$microsoft = pg_connect_request_scopes(pg_connect_provider('microsoft'), pg_connect_purpose('account'));

	pg_assert_true(in_array('offline_access', $microsoft, true), 'Microsoft asks for lasting access');
	pg_assert_true(in_array('https://graph.microsoft.com/User.Read', $microsoft, true), 'and for the scope its default token uses');
}

// Google: one token for everything. Microsoft: one per resource, cached
// apart, the same key whatever the order the scopes are named in.
function test_connect_token_scopes_and_access_key()
{
	$google = pg_connect_provider('google');
	$microsoft = pg_connect_provider('microsoft');

	pg_assert_same(array(), pg_connect_token_scopes($google, array('x')), 'Google needs no scopes on refresh');
	pg_assert_same('default', pg_connect_access_key($google, array()), 'Google: one cache entry');

	pg_assert_same(array('https://graph.microsoft.com/User.Read'), pg_connect_token_scopes($microsoft, array()), 'Microsoft default');

	$smtp = pg_connect_token_scopes($microsoft, array('https://outlook.office.com/SMTP.Send'));
	$key = pg_connect_access_key($microsoft, $smtp);

	pg_assert_same(16, strlen($key), 'a key per scope set');
	pg_assert_false($key === pg_connect_access_key($microsoft, pg_connect_token_scopes($microsoft, array())), 'another resource, another key');
	pg_assert_same(
		pg_connect_access_key($microsoft, array('b', 'a')),
		pg_connect_access_key($microsoft, array('a', 'b', 'a')),
		'order and repeats do not matter');
}

function test_connect_endpoint_fills_the_tenant()
{
	$microsoft = pg_connect_provider('microsoft');

	pg_assert_same(
		'https://login.microsoftonline.com/common/oauth2/v2.0/token',
		pg_connect_endpoint($microsoft, array('options' => array()), 'token_url'),
		'no tenant: common');

	pg_assert_same(
		'https://login.microsoftonline.com/contoso.onmicrosoft.com/oauth2/v2.0/token',
		pg_connect_endpoint($microsoft, array('options' => array('tenant' => 'contoso.onmicrosoft.com')), 'token_url'),
		'a domain');

	pg_assert_same(
		'',
		pg_connect_endpoint($microsoft, array('options' => array('tenant' => '../evil?x=')), 'authorize_url'),
		'anything else gives no address, never the open common directory');

	pg_assert_same('', pg_connect_endpoint($microsoft, array(), 'revoke_url'), 'no revoke endpoint');
	pg_assert_same('https://oauth2.googleapis.com/token', pg_connect_endpoint(pg_connect_provider('google'), array(), 'token_url'), 'Google has no tenant');
}

function test_connect_tenant_option_is_checked()
{
	$option = pg_connect_provider('microsoft')['options']['tenant'];

	foreach (array('common', 'organizations', 'consumers', 'contoso.onmicrosoft.com', '9188040d-6c67-4c5b-b112-36a304b66dad') as $good) {
		pg_assert_true(pg_connect_option_valid($option, $good), 'valid: ' . $good);
	}

	foreach (array('contoso_corp', 'pg test', '<b>x</b>', '-common', '../evil') as $bad) {
		pg_assert_true(!pg_connect_option_valid($option, $bad), 'refused: ' . $bad);
	}

	pg_assert_true(pg_connect_option_valid(array('label' => 'x'), 'any text'), 'an option without a pattern takes anything');
	pg_assert_true(pg_connect_app_options_valid('microsoft', array('tenant' => 'common')), 'stored common');
	pg_assert_true(!pg_connect_app_options_valid('microsoft', array('tenant' => 'contoso_corp')), 'stored typo');
	pg_assert_true(pg_connect_app_options_valid('dropbox', array('tenant' => 'contoso_corp')), 'a provider without options');

	$app = array('client_id' => 'id', 'client_secret' => 'secret', 'options' => array(), 'enabled' => true);

	pg_assert_true(pg_connect_app_ready($app), 'ready without the flag');
	pg_assert_true(!pg_connect_app_ready($app + array('options_valid' => false)), 'an invalid option is not ready');
}

function test_connect_authorize_url_carries_the_request()
{
	$google = pg_connect_provider('google');

	$url = pg_connect_authorize_url($google, array('client_id' => 'abc.apps.googleusercontent.com'), array(
		'redirect_uri' => 'https://example.com/pinegrap/connect.php',
		'scopes'       => array('openid', 'email'),
		'state'        => 'st',
		'challenge'    => 'ch',
		'nonce'        => 'no',
		'login_hint'   => 'a@example.com',
	));

	pg_assert_same(0, strpos($url, 'https://accounts.google.com/o/oauth2/v2/auth?'), 'endpoint');

	parse_str(parse_url($url, PHP_URL_QUERY), $query);

	pg_assert_same('code', $query['response_type'], 'response_type');
	pg_assert_same('abc.apps.googleusercontent.com', $query['client_id'], 'client_id');
	pg_assert_same('https://example.com/pinegrap/connect.php', $query['redirect_uri'], 'redirect_uri');
	pg_assert_same('openid email', $query['scope'], 'scope');
	pg_assert_same('st', $query['state'], 'state');
	pg_assert_same('ch', $query['code_challenge'], 'challenge');
	pg_assert_same('S256', $query['code_challenge_method'], 'S256');
	pg_assert_same('no', $query['nonce'], 'nonce');
	pg_assert_same('a@example.com', $query['login_hint'], 'login_hint');
	pg_assert_same('offline', $query['access_type'], 'Google: a refresh token');
	pg_assert_same('consent', $query['prompt'], 'Google: asked again, so the refresh token comes again');
	pg_assert_contains('scope=openid%20email', $url, 'spaces as %20');

	$plain = pg_connect_authorize_url($google, array('client_id' => 'x'), array(
		'redirect_uri' => 'https://example.com/c', 'scopes' => 'openid', 'state' => 's', 'challenge' => 'c'));

	pg_assert_false(strpos($plain, 'nonce=') !== false, 'no empty nonce');
	pg_assert_false(strpos($plain, 'login_hint=') !== false, 'no empty login_hint');

	$none = pg_connect_authorize_url(array('key' => 'mcp_7', 'authorize_url' => 'https://as.example/authorize', 'authorize_params' => array('resource' => 'https://mcp.example/mcp')),
		array('client_id' => 'x'), array('redirect_uri' => 'https://example.com/c', 'scopes' => array(), 'state' => 's', 'challenge' => 'c'));

	pg_assert_false(strpos($none, 'scope=') !== false, 'no empty scope (an MCP server that asks for none)');
	pg_assert_contains('resource=https%3A%2F%2Fmcp.example%2Fmcp', $none, 'the resource');
}

function test_connect_token_response_shape()
{
	$response = pg_connect_token_response(array(
		'access_token'  => 'at',
		'refresh_token' => 'rt',
		'expires_in'    => 3599,
		'scope'         => 'openid https://www.googleapis.com/auth/gmail.send',
		'id_token'      => 'id',
	), 1000);

	pg_assert_same('at', $response['access_token'], 'access');
	pg_assert_same('rt', $response['refresh_token'], 'refresh');
	pg_assert_same(4599, $response['expires_at'], 'expiry');
	pg_assert_same(array('openid', 'https://www.googleapis.com/auth/gmail.send'), $response['scopes'], 'scopes');

	$bare = pg_connect_token_response(array('access_token' => 'at'), 1000);

	pg_assert_same('', $bare['refresh_token'], 'no refresh token');
	pg_assert_same(4600, $bare['expires_at'], 'an hour when the provider does not say');

	$lasting = pg_connect_token_response(array('access_token' => 'at'), 1000, 86400);

	pg_assert_same(87400, $lasting['expires_at'], 'the provider\'s own default when the answer does not say');
	pg_assert_same(3600, pg_connect_default_ttl(array()), 'an hour by default');
	pg_assert_same(86400, pg_connect_default_ttl(array('default_ttl' => 86400)), 'the provider\'s default');
}

function test_connect_claims_are_checked()
{
	$google = pg_connect_provider('google');
	$now = 1700000000;
	$claims = array(
		'iss'   => 'https://accounts.google.com',
		'aud'   => 'abc',
		'exp'   => $now + 3000,
		'nonce' => 'n1',
		'sub'   => '1234',
		'email' => 'a@example.com',
	);

	pg_assert_same('', pg_connect_claims_problem($google, $claims, 'abc', 'n1', $now), 'good');
	pg_assert_same('', pg_connect_claims_problem($google, array_merge($claims, array('iss' => 'accounts.google.com')), 'abc', 'n1', $now), 'the short issuer Google also uses');
	pg_assert_same('', pg_connect_claims_problem($google, array_merge($claims, array('aud' => array('other', 'abc'))), 'abc', 'n1', $now), 'audience list');

	pg_assert_true(pg_connect_claims_problem($google, array_merge($claims, array('iss' => 'https://evil.example')), 'abc', 'n1', $now) !== '', 'issuer');
	pg_assert_true(pg_connect_claims_problem($google, array_merge($claims, array('aud' => 'other')), 'abc', 'n1', $now) !== '', 'audience');
	pg_assert_true(pg_connect_claims_problem($google, array_merge($claims, array('exp' => $now - 400)), 'abc', 'n1', $now) !== '', 'expired');
	pg_assert_same('', pg_connect_claims_problem($google, array_merge($claims, array('exp' => $now - 100)), 'abc', 'n1', $now), 'within the clock skew');
	pg_assert_true(pg_connect_claims_problem($google, array_merge($claims, array('nonce' => 'n2')), 'abc', 'n1', $now) !== '', 'another request');
	pg_assert_true(pg_connect_claims_problem($google, array_merge($claims, array('sub' => '')), 'abc', 'n1', $now) !== '', 'no account');
	pg_assert_true(pg_connect_claims_problem($google, null, 'abc', 'n1', $now) !== '', 'unreadable');

	$no_nonce = $claims;
	unset($no_nonce['nonce']);

	pg_assert_true(pg_connect_claims_problem($google, $no_nonce, 'abc', 'n1', $now) !== '', 'a nonce was sent but none came back');
}

function test_connect_microsoft_issuer_is_a_directory()
{
	$microsoft = pg_connect_provider('microsoft');

	pg_assert_true(pg_connect_issuer_matches($microsoft, 'https://login.microsoftonline.com/9188040d-6c67-4c5b-b112-36a304b66dad/v2.0'), 'personal accounts directory');
	pg_assert_true(pg_connect_issuer_matches($microsoft, 'https://login.microsoftonline.com/72f988bf-86f1-41af-91ab-2d7cd011db47/v2.0'), 'an organization');
	pg_assert_false(pg_connect_issuer_matches($microsoft, 'https://login.microsoftonline.com/common/v2.0'), 'not a directory');
	pg_assert_false(pg_connect_issuer_matches($microsoft, 'https://login.microsoftonline.com/72f988bf-86f1-41af-91ab-2d7cd011db47/v2.0/x'), 'trailing path');
	pg_assert_false(pg_connect_issuer_matches($microsoft, ''), 'empty');
	pg_assert_false(pg_connect_issuer_matches(pg_connect_provider('google'), 'https://login.microsoftonline.com/72f988bf-86f1-41af-91ab-2d7cd011db47/v2.0'), 'Google does not take it');
}

// GitHub names itself on the redirect (RFC 9207; authorization server
// metadata at github.com/.well-known/oauth-authorization-server/login/oauth)
// and says it always does, so the redirect has to carry its issuer.
function test_connect_github_redirect_issuer()
{
	$github = pg_connect_provider('github');

	pg_assert_true(pg_connect_issuer_matches($github, 'https://github.com/login/oauth'), 'GitHub\'s issuer');
	pg_assert_false(pg_connect_issuer_matches($github, 'https://github.com'), 'another issuer');
	pg_assert_false(pg_connect_issuer_matches($github, 'https://accounts.google.com'), 'Google\'s issuer');
	pg_assert_false(pg_connect_issuer_matches($github, ''), 'empty');
	pg_assert_true(!empty($github['iss_required']), 'the redirect has to name it');
}

// Etsy's metadata (api.etsy.com/.well-known/oauth-authorization-server) names
// its issuer and says the redirect carries it.
function test_connect_etsy_redirect_issuer()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/etsy.php');

	$etsy = pg_etsy_provider();

	pg_assert_true(pg_connect_issuer_matches($etsy, 'https://openapi.etsy.com'), 'Etsy\'s issuer');
	pg_assert_false(pg_connect_issuer_matches($etsy, 'https://www.etsy.com'), 'another issuer');
}

// A redirect refused for its issuer leaves a line in the activity log that
// names the provider and the clipped iss value.
function test_connect_issuer_refused_log_line()
{
	$github = pg_connect_provider('github');

	$line = pg_connect_issuer_refused_note($github, 'https://evil.example/' . str_repeat('a', 400));

	pg_assert_contains('GitHub', $line, 'the provider');
	pg_assert_contains('https://evil.example/', $line, 'the issuer');
	pg_assert_true(strlen($line) < 400, 'clipped');
	pg_assert_contains('(none)', pg_connect_issuer_refused_note($github, ''), 'a missing issuer is named');
}

function test_connect_identity_label()
{
	pg_assert_same(array('id' => 's', 'label' => 'a@example.com'), pg_connect_identity(array('sub' => 's', 'email' => 'a@example.com', 'name' => 'A')), 'e-mail first');
	pg_assert_same(array('id' => 's', 'label' => 'a@contoso.com'), pg_connect_identity(array('sub' => 's', 'email' => ' ', 'preferred_username' => 'a@contoso.com')), 'Microsoft user name');
	pg_assert_same(array('id' => '', 'label' => ''), pg_connect_identity(array()), 'nothing');
}

// GitHub is not an OpenID provider: its /user answer has a numeric id and a
// login, and its token answer lists the scopes with commas.
function test_connect_github_identity_and_scopes()
{
	$github = pg_connect_provider('github');

	pg_assert_true(is_array($github), 'GitHub is a provider');

	$user = array('id' => 583231, 'login' => 'octocat', 'name' => 'The Octocat', 'email' => null, 'sub' => 'ignored');

	pg_assert_same(array('id' => '583231', 'label' => 'octocat'), pg_connect_identity($user, $github['identity_fields']), 'id and login');
	pg_assert_same(array('id' => '', 'label' => ''), pg_connect_identity(array('id' => array(1), 'login' => array('x')), $github['identity_fields']), 'no id from a list');

	$token = pg_connect_token_response(array('access_token' => 'gho_x', 'token_type' => 'bearer', 'scope' => 'admin:repo_hook,read:org'),
		1000, pg_connect_default_ttl($github), pg_connect_scope_delimiter($github));

	pg_assert_same(array('admin:repo_hook', 'read:org'), $token['scopes'], 'comma-separated scopes');
	pg_assert_same('', $token['refresh_token'], 'no refresh token');
	pg_assert_true($token['expires_at'] > 1000 + 365 * 86400, 'a token that does not end is kept for years');
	pg_assert_true(!empty($github['refresh_optional']), 'connected without a refresh token');

	$standard = pg_connect_token_response(array('access_token' => 'at', 'scope' => 'a,b c'), 1000);

	pg_assert_same(array('a,b', 'c'), $standard['scopes'], 'a comma stays part of a standard scope');
	pg_assert_same('', pg_connect_scope_delimiter(pg_connect_provider('google')), 'Google: white space only');

	$purpose = pg_connect_purpose('channel_links');

	pg_assert_same(array('admin:repo_hook'), pg_connect_request_scopes($github, $purpose), 'channel links ask only for hooks');
	pg_assert_true(pg_connect_purpose_allows($purpose, 'github', 'site'), 'the site\'s own account');
	pg_assert_false(pg_connect_purpose_allows($purpose, 'github', 'person'), 'not a person\'s');
	pg_assert_false(pg_connect_purpose_allows($purpose, 'google', 'site'), 'only GitHub');
	pg_assert_same('channel_links', $github['connect_purpose'], 'Connected accounts connects it for channel links');

	$url = pg_connect_authorize_url($github, array('client_id' => 'Iv1.abc'), array('redirect_uri' => 'https://example.com/pinegrap/connect.php',
		'scopes' => pg_connect_request_scopes($github, $purpose), 'state' => 's', 'challenge' => 'c'));

	pg_assert_contains('scope=admin%3Arepo_hook', $url, 'the scope');
	pg_assert_contains('allow_signup=false', $url, 'no sign-up on the way');
	pg_assert_false(strpos($url, 'nonce=') !== false, 'no nonce');
}

function test_connect_revoke_url_names_the_application()
{
	$github = pg_connect_provider('github');

	pg_assert_same('https://api.github.com/applications/Iv1.a%2Fb/token', pg_connect_revoke_url($github, array('client_id' => 'Iv1.a/b')), 'the client ID in the path');
	pg_assert_same('', pg_connect_revoke_url($github, array('client_id' => '')), 'none without a client ID');
	pg_assert_same('https://api.dropboxapi.com/2/auth/token/revoke', pg_connect_revoke_url(pg_connect_provider('dropbox'), array('client_id' => 'x')), 'a fixed address stays');
}

// The return address cannot leave the panel or carry a header.
function test_connect_return_path_stays_in_the_panel()
{
	pg_assert_same('smtp_settings.php', pg_connect_return_path('smtp_settings.php'), 'a screen');
	pg_assert_same('backups.php?tab=remote#drive', pg_connect_return_path('backups.php?tab=remote#drive'), 'with a query and a fragment');

	foreach (array('', 'https://evil.example/x.php', '//evil.example/x.php', '../x.php', 'a/b.php', 'x.php?a=b c', "x.php\r\nSet-Cookie: a=b", 'x.html', null, array('x.php')) as $bad) {
		pg_assert_same('connections.php', pg_connect_return_path($bad), var_export($bad, true));
	}
}

function test_connect_access_cache()
{
	$now = 1000;
	$secret = array('refresh_token' => 'rt');

	pg_assert_same('', pg_connect_cached_access($secret, 'default', $now), 'nothing cached');

	$secret = pg_connect_store_access($secret, 'default', 'at1', $now + 3600, $now);

	pg_assert_same('at1', pg_connect_cached_access($secret, 'default', $now), 'cached');
	pg_assert_same('', pg_connect_cached_access($secret, 'default', $now + 3500), 'about to end: renewed early');
	pg_assert_same('rt', $secret['refresh_token'], 'the refresh token stays');

	$secret['access']['old'] = array('token' => 'x', 'expires' => $now - 1);
	$secret = pg_connect_store_access($secret, 'k2', 'at2', $now + 100, $now);

	pg_assert_false(isset($secret['access']['old']), 'expired entries are dropped');
	pg_assert_same('at1', pg_connect_cached_access($secret, 'default', $now), 'others stay');
	pg_assert_same('at2', pg_connect_cached_access($secret, 'k2', $now, 60), 'per key, with a margin');
}

function test_connect_clip()
{
	pg_assert_same('a b c', pg_connect_clip("  a\n b <b>c</b> "), 'one line, no markup');
	pg_assert_same(250, strlen(pg_connect_clip(str_repeat('x', 400))), 'fits the column');
}

// Sending e-mail from a connected account (includes/fn/mail.php).

function test_connect_mail_purpose_sends_through_both_providers()
{
	$purpose = pg_connect_purpose('mail');

	pg_assert_true(is_array($purpose), 'mail purpose');
	pg_assert_same('site', $purpose['owner'], 'the site sends');

	foreach (array('google', 'microsoft') as $provider_key) {
		pg_assert_true(pg_connect_purpose_allows($purpose, $provider_key, 'site'), $provider_key);
		pg_assert_same(0, strpos($purpose['send'][$provider_key]['url'], 'https://'), $provider_key . ': https');
	}

	pg_assert_same(array('https://www.googleapis.com/auth/gmail.send'), $purpose['scopes']['google'], 'Gmail: sending only, not the mailbox');
	pg_assert_same($purpose['scopes']['microsoft'], $purpose['send']['microsoft']['scopes'], 'Microsoft: the Graph token asks for what was granted');
}

function test_connect_mail_from_is_the_account()
{
	pg_assert_same(
		array('from' => 'shop@gmail.com', 'reply_to' => 'info@example.com'),
		pg_mail_connection_from('shop@gmail.com', 'info@example.com', ''),
		'from the account, replies to the address it was meant to come from');

	pg_assert_same(
		array('from' => 'shop@gmail.com', 'reply_to' => 'customer@example.org'),
		pg_mail_connection_from('shop@gmail.com', 'info@example.com', 'customer@example.org'),
		'a Reply-To given is kept');

	pg_assert_same(
		array('from' => 'Info@Example.com', 'reply_to' => ''),
		pg_mail_connection_from('info@example.com', 'Info@Example.com', ''),
		'the same address: nothing changes');

	pg_assert_same(
		array('from' => 'info@example.com', 'reply_to' => ''),
		pg_mail_connection_from('Erdal', 'info@example.com', ''),
		'an account label that is not an address changes nothing');
}

function test_connect_mail_mime_carries_bcc_and_crlf()
{
	$mail = new PHPMailer\PHPMailer\PHPMailer(true);
	$mail->isSMTP();
	$mail->CharSet = 'utf-8';
	$mail->setFrom('shop@gmail.com', 'Mağaza');
	$mail->addAddress('customer@example.org');
	$mail->addBCC('owner@example.com');
	$mail->Subject = 'Siparişiniz';
	$mail->Body = "Merhaba\nTeşekkürler";

	$mime = pg_mail_connection_mime($mail);

	pg_assert_same(0, strpos($mime, 'Bcc: owner@example.com' . "\r\n"), 'Bcc first, for the provider to read');
	pg_assert_contains("To: customer@example.org\r\n", $mime, 'To');
	pg_assert_contains('Subject: =?utf-8?', $mime, 'encoded subject');
	pg_assert_false(preg_match("/[^\r]\n/", $mime) === 1, 'every line ends in CRLF');

	$plain = new PHPMailer\PHPMailer\PHPMailer(true);
	$plain->isSMTP();
	$plain->setFrom('shop@gmail.com');
	$plain->addAddress('customer@example.org');
	$plain->Subject = 'x';
	$plain->Body = 'y';

	pg_assert_false(strpos(pg_mail_connection_mime($plain), 'Bcc:') !== false, 'no Bcc, no header');
}

function test_connect_mail_request_per_provider()
{
	$purpose = pg_connect_purpose('mail');
	$mime = "To: a@example.org\r\n\r\nHello";

	$google = pg_mail_connection_request($purpose['send']['google'], $mime);

	pg_assert_true($google['ok'], 'Gmail');
	pg_assert_same($mime, $google['body'], 'Gmail takes the message itself');
	pg_assert_true(in_array('Content-Type: message/rfc822', $google['headers'], true), 'as a message');

	$microsoft = pg_mail_connection_request($purpose['send']['microsoft'], $mime);

	pg_assert_same(base64_encode($mime), $microsoft['body'], 'Graph takes it in base64');
	pg_assert_true(in_array('Content-Type: text/plain', $microsoft['headers'], true), 'as text/plain');

	$too_big = pg_mail_connection_request($purpose['send']['microsoft'], str_repeat('x', 3200000));

	pg_assert_false($too_big['ok'], 'over 4 MB once encoded');
	pg_assert_true($too_big['error'] !== '', 'says why');
}

// A provider made at run time (an MCP server's): the builder of its prefix
// answers it, a file of the same name would win, and the screens that list
// the provider files do not list it.
function test_connect_built_provider_comes_from_its_prefix()
{
	pg_connect_provider_builders('tst_', function ($key) {
		return ($key === 'tst_7') ? array('label' => 'Test 7', 'authorize_url' => 'https://as.example/authorize', 'identity' => false) : null;
	});

	pg_connect_provider_builders('Bad', function ($key) {
		return array('label' => 'never');
	});

	$builders = pg_connect_provider_builders();

	pg_assert_true(isset($builders['tst_']), 'registered');
	pg_assert_false(isset($builders['Bad']), 'a prefix not in lower case ending in _ is refused');

	$provider = pg_connect_provider('tst_7');

	pg_assert_true(is_array($provider), 'built');
	pg_assert_same('tst_7', $provider['key'], 'key is the whole key');
	pg_assert_true($provider['built'], 'marked as built');
	pg_assert_same(null, pg_connect_provider('tst_8'), 'the builder answered null');
	pg_assert_same(null, pg_connect_provider('other_7'), 'no builder for the prefix');
	pg_assert_same(null, pg_connect_built_provider('tst_../x'), 'not a key');
	pg_assert_false(isset(pg_connect_providers()['tst_7']), 'not among the provider files');
	pg_assert_same('Google', pg_connect_provider('google')['label'], 'files still answer');
}

function test_connect_purpose_by_provider_prefix()
{
	$purpose = array('owner' => 'any', 'scopes' => array(), 'provider_prefix' => 'tst_');

	pg_assert_true(pg_connect_purpose_allows($purpose, 'tst_7', 'person'), 'a provider of the prefix');
	pg_assert_true(pg_connect_purpose_allows($purpose, 'tst_7', 'site'), 'the site too');
	pg_assert_false(pg_connect_purpose_allows($purpose, 'google', 'site'), 'another provider');

	$person_only = array('owner' => 'person', 'scopes' => array(), 'provider_prefix' => 'tst_');

	pg_assert_false(pg_connect_purpose_allows($person_only, 'tst_7', 'site'), 'the owner rule still holds');
}

// A public client (no secret: a metadata document or a dynamic registration
// without one) is ready with its id alone; any other needs its secret.
function test_connect_public_app_is_ready_without_a_secret()
{
	$app = array('client_id' => 'https://site.example/client', 'client_secret' => '', 'options' => array('public' => true), 'enabled' => true);

	pg_assert_true(pg_connect_app_public($app), 'public');
	pg_assert_true(pg_connect_app_ready($app), 'ready without a secret');

	$app['options'] = array();

	pg_assert_false(pg_connect_app_public($app), 'not public');
	pg_assert_false(pg_connect_app_ready($app), 'a confidential client needs its secret');

	$app['client_secret'] = 's';

	pg_assert_true(pg_connect_app_ready($app), 'with its secret');

	$app['enabled'] = false;

	pg_assert_false(pg_connect_app_ready($app), 'turned off');
	pg_assert_false(pg_connect_app_public(null), 'no application');
}

// Renewing a connection reads its account and purposes only when it is the
// owner's own: the site's (user 0) for a site connection, the person's for a
// personal one, and the same provider.
function test_connect_renewal_only_of_the_owners_own_connection()
{
	$site = array('provider' => 'google', 'user_id' => 0, 'label' => 'shop@example.com');
	$mine = array('provider' => 'google', 'user_id' => 7, 'label' => 'me@example.com');
	$theirs = array('provider' => 'google', 'user_id' => 8, 'label' => 'them@example.com');

	pg_assert_true(pg_connect_renewal_allowed($site, 'google', 'site', 7), 'the site\'s connection, as the site');
	pg_assert_true(pg_connect_renewal_allowed($mine, 'google', 'person', 7), 'my own connection, as me');

	pg_assert_false(pg_connect_renewal_allowed($site, 'google', 'person', 7), 'the site\'s connection, as a person');
	pg_assert_false(pg_connect_renewal_allowed($theirs, 'google', 'person', 7), 'another person\'s connection');
	pg_assert_false(pg_connect_renewal_allowed($mine, 'google', 'site', 7), 'a person\'s connection, as the site');
	pg_assert_false(pg_connect_renewal_allowed($mine, 'microsoft', 'person', 7), 'another provider');
	pg_assert_false(pg_connect_renewal_allowed(null, 'google', 'site', 7), 'no connection');
}

// A renewal waits for the connection's lock; one that did not get it within
// the wait never renews beside the request that holds it (a provider that
// rotates its refresh token would retire the one the other uses), and takes
// a token the holder stored meanwhile.
function test_connect_renewal_runs_only_under_the_lock()
{
	pg_assert_same('cached', pg_connect_renew_step(true, 'new', '', false), 'a token stored while waiting');
	pg_assert_same('cached', pg_connect_renew_step(false, 'new', '', false), 'a token stored while waiting, lock not had');
	pg_assert_same('cached', pg_connect_renew_step(true, 'new', 'old', true), 'forced, another request renewed it');
	pg_assert_same('refresh', pg_connect_renew_step(true, '', '', false), 'nothing cached, lock had');
	pg_assert_same('refresh', pg_connect_renew_step(true, 'old', 'old', true), 'forced, the refused token still cached');
	pg_assert_same('busy', pg_connect_renew_step(false, '', '', false), 'nothing cached, lock not had');
	pg_assert_same('busy', pg_connect_renew_step(false, 'old', 'old', true), 'forced, lock not had');
}

// Google ends the whole permission of the account for the application when
// one of its tokens is revoked: a connection of the same account that stays
// (the site's and a person's own, two purposes) would stop with it.
function test_connect_revoke_spares_a_shared_grant()
{
	$google = pg_connect_provider('google');
	$github = pg_connect_provider('github');
	$anonymous = array('key' => 'mcp_3', 'identity' => false, 'revoke_ends_grant' => true);

	pg_assert_true(pg_connect_revoke_allowed($google, 0), 'Google, the only connection of the account');
	pg_assert_false(pg_connect_revoke_allowed($google, 1), 'Google, the account is connected once more');
	pg_assert_true(pg_connect_revoke_allowed($github, 1), 'GitHub ends only the one token');
	pg_assert_true(pg_connect_revoke_allowed($anonymous, 2), 'a provider that names no account: each owner is its own sign-in');
	pg_assert_false(pg_connect_revoke_allowed(null, 0), 'an unknown provider');
}

function test_connect_app_rejected_reads_the_stored_error_code()
{
	pg_assert_true(pg_connect_app_rejected('invalid_client: Unauthorized'), 'a wrong client secret');
	pg_assert_true(pg_connect_app_rejected('unauthorized_client: Unauthorized'), 'a client not allowed the grant');
	pg_assert_true(pg_connect_app_rejected('invalid_client'), 'the code alone');
	pg_assert_false(pg_connect_app_rejected('Operation timed out after 20000 milliseconds'), 'a timeout');
	pg_assert_false(pg_connect_app_rejected('invalid_grant: Token has been expired or revoked.'), 'a withdrawn grant is the account\'s fault');
	pg_assert_false(pg_connect_app_rejected('HTTP 500: invalid_client'), 'the code only counts at the start');
	pg_assert_false(pg_connect_app_rejected(''), 'no error');
}

// A connection Google refused for the site's application names the place to
// correct it, Google's words after it; other errors and providers stay.
function test_connect_refused_text_names_the_place()
{
	$google = array('key' => 'google', 'label' => 'Google');
	$raw = 'invalid_client: The provided client secret is invalid.';

	$text = pg_connect_refused_text($google, array('source' => 'signin'), 'invalid_client', $raw);
	pg_assert_contains('Connections › Google › Sign in with Google application', $text, 'the application connecting used');
	pg_assert_contains($raw, $text, 'Google\'s own words kept');

	pg_assert_contains('Connected accounts application', pg_connect_refused_text($google, array('source' => 'connect'), 'unauthorized_client', 'unauthorized_client'), 'the redirect\'s error code');
	pg_assert_same('invalid_grant: Bad Request', pg_connect_refused_text($google, array('source' => 'connect'), 'invalid_grant', 'invalid_grant: Bad Request'), 'the account\'s fault stays');
	pg_assert_same($raw, pg_connect_refused_text(array('key' => 'microsoft', 'label' => 'Microsoft'), array('source' => 'connect'), 'invalid_client', $raw), 'another provider\'s page has no such part');
}
