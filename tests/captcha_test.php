<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the CAPTCHA providers (includes/fn/captcha.php): the provider
 * list, what a siteverify answer means, the widget markup, the posted token,
 * the security policy sources and what a post of the Spam Protection card
 * decides; and the answer check of the built-in question.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/waf.php');

// Every provider names what the widget, the check and the policy need, over
// https only.
function test_captcha_providers_shape()
{
	pg_assert_same(array('turnstile', 'hcaptcha'), array_keys(pg_captcha_providers()));

	foreach (pg_captcha_providers() as $key => $definition) {
		foreach (array('label', 'portal', 'script', 'class', 'field', 'verify') as $name) {
			pg_assert_true(isset($definition[$name]) && is_string($definition[$name]) && ($definition[$name] !== ''), $key . ' ' . $name);
		}

		foreach (array('portal', 'script', 'verify') as $name) {
			pg_assert_same(0, strpos($definition[$name], 'https://'), $key . ' ' . $name . ' over https');
		}

		pg_assert_true(isset($definition['csp']['script-src'], $definition['csp']['frame-src']), $key . ' script and frame sources');
	}

	pg_assert_same(null, pg_captcha_provider_definition('recaptcha'));
	pg_assert_same(null, pg_captcha_provider_definition(''));
	pg_assert_same('captcha_turnstile', pg_captcha_app_key('turnstile'));
}

// A good token passes; a refused token asks the visitor again.
function test_captcha_verify_outcome_pass_and_retry()
{
	pg_assert_same('pass', pg_captcha_verify_outcome(200, '{"success":true,"error-codes":[]}'));
	pg_assert_same('pass', pg_captcha_verify_outcome(200, '{"success":true}'), 'hCaptcha leaves the codes out');

	foreach (array('missing-input-response', 'invalid-input-response', 'timeout-or-duplicate', 'expired-input-response', 'already-seen-response') as $code) {
		pg_assert_same('retry', pg_captcha_verify_outcome(200, '{"success":false,"error-codes":["' . $code . '"]}'), $code);
	}

	pg_assert_same('retry', pg_captcha_verify_outcome(200, '{"success":false}'), 'refused without a reason');
	pg_assert_same('retry', pg_captcha_verify_outcome(200, '{"success":false,"error-codes":["INVALID-INPUT-RESPONSE"]}'), 'case of a code');
}

// Keys the provider refuses are the site's fault, whatever the token.
function test_captcha_verify_outcome_misconfigured()
{
	foreach (array('missing-input-secret', 'invalid-input-secret', 'sitekey-secret-mismatch', 'invalid-sitekey') as $code) {
		pg_assert_same('misconfigured', pg_captcha_verify_outcome(200, '{"success":false,"error-codes":["' . $code . '"]}'), $code);
	}

	pg_assert_same('misconfigured', pg_captcha_verify_outcome(200, '{"success":false,"error-codes":["invalid-input-response","invalid-input-secret"]}'), 'the keys before the token');

	// hCaptcha's test site key with a real secret (answer of api.hcaptcha.com
	// to the test key's token), and the code its page names for the same
	// mismatch: the site's keys, not the visitor's answer.
	pg_assert_same('misconfigured', pg_captcha_verify_outcome(200, '{"success":false,"credit":false,"hostname":"dummy-key-pass","error-codes":["not-using-dummy-secret"]}'), 'test site key, real secret');
	pg_assert_same('misconfigured', pg_captcha_verify_outcome(200, '{"success":false,"error-codes":["not-using-dummy-passcode"]}'), 'test site key, other secret');
	pg_assert_same('misconfigured', pg_captcha_verify_outcome(400, '{"success":false,"error-codes":["invalid-input-secret"]}'), 'with an error status');
}

// No answer, an unreadable one or an error of the provider: it could not
// judge, and the form fails closed.
function test_captcha_verify_outcome_unavailable()
{
	pg_assert_same('unavailable', pg_captcha_verify_outcome(0, false), 'no answer');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(200, ''), 'empty');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(200, '<html>Bad gateway</html>'), 'not JSON');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(200, '{"error":"x"}'), 'no success field');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(200, '[true]'), 'a list');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(200, '{"success":false,"error-codes":["internal-error"]}'), 'internal error');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(200, '{"success":false,"error-codes":["bad-request"]}'), 'bad request');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(502, '{"success":false}'), 'a gateway error');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(500, '{"success":true}'), 'success under an error status');
	pg_assert_same('unavailable', pg_captcha_verify_outcome(200, '{"success":"true"}'), 'success as a string');
}

// Only well-formed codes reach the log.
function test_captcha_error_codes()
{
	pg_assert_same(array('invalid-input-secret', 'bad-request'), pg_captcha_error_codes('{"success":false,"error-codes":["invalid-input-secret","Bad-Request",["x"],"<script>"]}'));
	pg_assert_same(array(), pg_captcha_error_codes('{"success":false,"error-codes":"invalid-input-secret"}'));
	pg_assert_same(array(), pg_captcha_error_codes(false));
}

// The widget carries the site key escaped; the script comes only when asked.
function test_captcha_widget_html()
{
	$line = pg_captcha_refused_line();
	$handler = ' onerror="' . h(pg_captcha_refused_script()) . '"';

	pg_assert_same(
		'<div class="cf-turnstile software_captcha_widget" data-sitekey="0x4AAA&quot;&gt;&lt;x"></div>' . $line . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer' . $handler . '></script>',
		pg_captcha_widget_html('turnstile', '0x4AAA"><x', true));

	pg_assert_same(
		'<div class="h-captcha software_captcha_widget" data-sitekey="10000000-ffff-ffff-ffff-000000000001"></div>' . $line,
		pg_captcha_widget_html('hcaptcha', '10000000-ffff-ffff-ffff-000000000001', false));

	pg_assert_same('', pg_captcha_widget_html('recaptcha', 'x', true));
}

// A browser that refuses the provider's script (a content blocker, a company
// network) leaves the widget's place empty, and the form asked for a check
// nobody saw. Every widget carries a hidden line that says why; the script's
// error event shows the ones in the page and, once it is read to its end,
// those that came later.
function test_captcha_says_when_the_browser_refuses_the_provider()
{
	$line = pg_captcha_refused_line();
	pg_assert_true((bool) preg_match('/^<p class="software_captcha_refused" data-pg-captcha-refused role="alert" hidden>[^<]+<\/p>$/', $line), $line);

	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pg_captcha') . '.js';
	file_put_contents($file, "var lines = [{hidden: true}], ready = null;\n"
		. "var document = {querySelectorAll: function (s) { return s === '[data-pg-captcha-refused]' ? lines : []; }, addEventListener: function (name, call) { ready = name === 'DOMContentLoaded' ? call : null; }};\n"
		. pg_captcha_refused_script() . ";\nvar first = lines[0].hidden;\nlines.push({hidden: true});\nready();\n"
		. "console.log([first, lines[1].hidden].join(','));\n");
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	pg_assert_same('false,false', implode("\n", $lines), 'the line of this widget, then of a later one');
}

// The widget speaks the page's language, not the browser's: Turnstile takes
// it on the widget (data-language), hCaptcha on its script (hl). A code that
// is no language code is left to the provider.
function test_captcha_widget_speaks_the_page_language()
{
	$line = pg_captcha_refused_line();
	$handler = ' onerror="' . h(pg_captcha_refused_script()) . '"';

	pg_assert_same('tr', pg_captcha_widget_language('tr'));
	pg_assert_same('pt-br', pg_captcha_widget_language('pt_BR'));
	pg_assert_same('de', pg_captcha_widget_language(' DE '));
	pg_assert_same('', pg_captcha_widget_language(''));
	pg_assert_same('', pg_captcha_widget_language('tr"><x'));
	pg_assert_same('', pg_captcha_widget_language(array('tr')));

	pg_assert_same(
		'<div class="cf-turnstile software_captcha_widget" data-sitekey="0xsite" data-language="tr"></div>' . $line . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer' . $handler . '></script>',
		pg_captcha_widget_html('turnstile', '0xsite', true, 'tr'));

	pg_assert_same(
		'<div class="h-captcha software_captcha_widget" data-sitekey="0xsite"></div>' . $line . '<script src="https://js.hcaptcha.com/1/api.js?hl=de" async defer' . $handler . '></script>',
		pg_captcha_widget_html('hcaptcha', '0xsite', true, 'de'));

	pg_assert_same(
		'<div class="h-captcha software_captcha_widget" data-sitekey="0xsite"></div>' . $line . '<script src="https://js.hcaptcha.com/1/api.js" async defer' . $handler . '></script>',
		pg_captcha_widget_html('hcaptcha', '0xsite', true, 'x"y'), 'no language code, no hl');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/captcha.php');
	pg_assert_contains("pg_captcha_widget_language(lang(array('info' => '')))", $source, 'the widget is drawn in the page\'s language');
}

// The token is read from the provider's own field, as one string.
function test_captcha_token()
{
	pg_assert_same('abc', pg_captcha_token('turnstile', array('cf-turnstile-response' => ' abc ')));
	pg_assert_same('def', pg_captcha_token('hcaptcha', array('h-captcha-response' => 'def', 'cf-turnstile-response' => 'abc')));
	pg_assert_same('', pg_captcha_token('hcaptcha', array('cf-turnstile-response' => 'abc')), 'the other provider\'s field');
	pg_assert_same('', pg_captcha_token('turnstile', array('cf-turnstile-response' => array('abc'))), 'an array');
	pg_assert_same('', pg_captcha_token('turnstile', array('cf-turnstile-response' => str_repeat('a', 4097))), 'too long');
	pg_assert_same('', pg_captcha_token('', array('cf-turnstile-response' => 'abc')), 'no provider');
}

// The provider's hosts join the policy, beside a payment service's frame
// sources whichever comes first; the built-in question adds nothing.
function test_captcha_csp_sources_merge()
{
	$built_in = "default-src 'self' blob:; script-src 'self' 'unsafe-inline'; style-src 'self'; connect-src 'self'; object-src 'none'";

	pg_assert_same($built_in, waf_csp_add_sources($built_in, pg_captcha_csp_sources('')), 'built-in question');

	pg_assert_same(
		"default-src 'self' blob:; script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com; style-src 'self'; connect-src 'self'; object-src 'none'; frame-src 'self' blob: https://challenges.cloudflare.com",
		waf_csp_add_sources($built_in, pg_captcha_csp_sources('turnstile')));

	$payment = array('script-src' => array('https://js.stripe.com'), 'frame-src' => array('https://js.stripe.com'));

	pg_assert_same(
		"default-src 'self' blob:; script-src 'self' 'unsafe-inline' https://js.stripe.com https://challenges.cloudflare.com; style-src 'self'; connect-src 'self'; object-src 'none'; frame-src 'self' blob: https://js.stripe.com https://challenges.cloudflare.com",
		waf_csp_add_sources(waf_csp_add_sources($built_in, $payment), pg_captcha_csp_sources('turnstile')),
		'payment first');

	pg_assert_same(
		"default-src 'self' blob:; script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com https://js.stripe.com; style-src 'self'; connect-src 'self'; object-src 'none'; frame-src 'self' blob: https://challenges.cloudflare.com https://js.stripe.com",
		waf_csp_add_sources(waf_csp_add_sources($built_in, pg_captcha_csp_sources('turnstile')), $payment),
		'CAPTCHA first');

	pg_assert_same(
		"default-src 'self' blob:; script-src 'self' 'unsafe-inline' https://hcaptcha.com https://*.hcaptcha.com; style-src 'self' https://hcaptcha.com https://*.hcaptcha.com; connect-src 'self' https://hcaptcha.com https://*.hcaptcha.com; object-src 'none'; frame-src 'self' blob: https://hcaptcha.com https://*.hcaptcha.com",
		waf_csp_add_sources($built_in, pg_captcha_csp_sources('hcaptcha')));

	pg_assert_same('script-src https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com', pg_captcha_csp_text('turnstile'));
}

// The providers' published test keys let every answer through (Turnstile's
// always-pass secret passes even a made-up token), so they are no check:
// forms keep the built-in question, the settings refuse them, and a pass
// answered under a testing key is not taken as one.
function test_captcha_test_keys_are_no_check()
{
	pg_assert_true(pg_captcha_test_keys('turnstile', '1x00000000000000000000AA', '0x4AAAAAAAsecret'), 'Turnstile always-pass site key');
	pg_assert_true(pg_captcha_test_keys('turnstile', '3x00000000000000000000FF', ''), 'Turnstile forced-challenge site key');
	pg_assert_true(pg_captcha_test_keys('turnstile', '0x4AAAAAAAB', '1x0000000000000000000000000000000AA'), 'Turnstile always-pass secret');
	pg_assert_true(pg_captcha_test_keys('hcaptcha', '10000000-ffff-ffff-ffff-000000000001', 'ES_secret'), 'hCaptcha test site key');
	pg_assert_true(pg_captcha_test_keys('hcaptcha', 'a1b2c3d4-0000-1111-2222-333344445555', '0x0000000000000000000000000000000000000000'), 'hCaptcha test secret');
	pg_assert_false(pg_captcha_test_keys('turnstile', '0x4AAAAAAAB', '0x4AAAAAAAsecret'), 'real Turnstile keys');
	pg_assert_false(pg_captcha_test_keys('hcaptcha', 'a1b2c3d4-0000-1111-2222-333344445555', 'ES_secret'), 'real hCaptcha keys');
	pg_assert_false(pg_captcha_test_keys('recaptcha', '1x00000000000000000000AA', ''), 'no such provider');

	// Answers of the two endpoints to their test keys.
	pg_assert_same('misconfigured', pg_captcha_verify_outcome(200, '{"challenge_ts":"2026-12-18T05:37:36.196Z","error-codes":[],"hostname":"example.com","metadata":{"result_with_testing_key":true},"success":true}'), 'Turnstile test secret');
	pg_assert_same('misconfigured', pg_captcha_verify_outcome(200, '{"success":true,"credit":false,"hostname":"dummy-key-pass","challenge_ts":"2026-12-18T05:38:13.435Z"}'), 'hCaptcha test keys');
	pg_assert_same('pass', pg_captcha_verify_outcome(200, '{"success":true,"hostname":"www.example.com","metadata":{"result_with_testing_key":false}}'), 'a real pass');

	$empty = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('', '', false));

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('turnstile', array(
		'captcha_turnstile_site_key' => '1x00000000000000000000AA',
		'captcha_turnstile_secret'   => '1x0000000000000000000000000000000AA',
	)), $empty, '');

	pg_assert_same('', $decision['ask'], 'test keys are not asked about');
	pg_assert_true(isset($decision['marks']['captcha_turnstile_secret']), 'test keys are refused on the secret');

	$stored = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('10000000-ffff-ffff-ffff-000000000001', '0x0000000000000000000000000000000000000000', false));
	$decision = pg_captcha_settings_decide(array('captcha_provider' => 'hcaptcha'), $stored, '');

	pg_assert_same('none', $decision['apps']['hcaptcha']['action'], 'stored test keys are not switched on');
	pg_assert_true(isset($decision['marks']['captcha_provider']), 'the choice is refused');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/captcha.php');
	pg_assert_contains('!pg_captcha_test_keys($provider, $site_key, $secret)', $source, 'forms never use test keys');
}

// A stored provider's keys as the card's decision reads them.
function pg_captcha_test_app($site_key, $secret, $enabled)
{
	return array('site_key' => $site_key, 'secret' => $secret, 'secret_stored' => ($secret !== ''), 'enabled' => $enabled);
}

function pg_captcha_test_post($provider, $fields)
{
	return array_merge(array(
		'captcha_provider'            => $provider,
		'captcha_turnstile_site_key'  => '',
		'captcha_turnstile_secret'    => '',
		'captcha_hcaptcha_site_key'   => '',
		'captcha_hcaptcha_secret'     => '',
	), $fields);
}

// No card, nothing stored, nothing typed: nothing to write or ask.
function test_captcha_settings_decide_nothing()
{
	$empty = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('', '', false));

	pg_assert_same(null, pg_captcha_settings_decide(array('captcha' => '1'), $empty, ''), 'a post without the card');

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('', array()), $empty, '');

	pg_assert_same('', $decision['provider']);
	pg_assert_same('none', $decision['apps']['turnstile']['action']);
	pg_assert_same('none', $decision['apps']['hcaptcha']['action']);
	pg_assert_same('', $decision['ask']);
	pg_assert_same(array(), $decision['marks']);

	pg_assert_same('', pg_captcha_settings_decide(pg_captcha_test_post('recaptcha', array()), $empty, '')['provider'], 'an unknown provider is the built-in question');
}

// Choosing a provider with new keys saves them, switches it on and asks the
// provider about them.
function test_captcha_settings_decide_choose_new()
{
	$empty = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('', '', false));

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('turnstile', array(
		'captcha_turnstile_site_key' => ' 0x4AAAAAAAB ',
		'captcha_turnstile_secret'   => '0x4AAAAAAAsecret',
	)), $empty, '');

	pg_assert_same('turnstile', $decision['provider']);
	pg_assert_same(array('action' => 'save', 'site_key' => '0x4AAAAAAAB', 'secret' => '0x4AAAAAAAsecret', 'enabled' => true), $decision['apps']['turnstile']);
	pg_assert_same('none', $decision['apps']['hcaptcha']['action']);
	pg_assert_same('turnstile', $decision['ask']);
	pg_assert_same('0x4AAAAAAAsecret', $decision['secret']);
	pg_assert_same(array(), $decision['marks']);
}

// A chosen provider needs both keys; a stored secret counts, one the site
// cannot read does not.
function test_captcha_settings_decide_required_keys()
{
	$empty = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('', '', false));

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('hcaptcha', array('captcha_hcaptcha_site_key' => 'abc')), $empty, '');
	pg_assert_true(isset($decision['marks']['captcha_hcaptcha_secret']), 'secret missing');
	pg_assert_same('', $decision['ask'], 'not asked with a mark');

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('hcaptcha', array('captcha_hcaptcha_secret' => '0xsecret')), $empty, '');
	pg_assert_true(isset($decision['marks']['captcha_hcaptcha_site_key']), 'site key missing');

	$stored = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('abc', '0xstored', false));
	$decision = pg_captcha_settings_decide(pg_captcha_test_post('hcaptcha', array('captcha_hcaptcha_site_key' => 'abc')), $stored, '');
	pg_assert_same(array(), $decision['marks'], 'the stored secret');
	pg_assert_same('hcaptcha', $decision['ask'], 'switching on is checked');
	pg_assert_same('0xstored', $decision['secret']);
	pg_assert_same('', $decision['apps']['hcaptcha']['secret'], 'the stored secret is not written again');

	$unreadable = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => array('site_key' => 'abc', 'secret' => '', 'secret_stored' => true, 'enabled' => false));
	$decision = pg_captcha_settings_decide(pg_captcha_test_post('hcaptcha', array('captcha_hcaptcha_site_key' => 'abc')), $unreadable, '');
	pg_assert_true(isset($decision['marks']['captcha_hcaptcha_secret']), 'a secret the site cannot read');

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('turnstile', array('captcha_turnstile_site_key' => 'a b', 'captcha_turnstile_secret' => 'x y')), $empty, '');
	pg_assert_true(isset($decision['marks']['captcha_turnstile_site_key'], $decision['marks']['captcha_turnstile_secret']), 'malformed keys');
}

// Moving to another provider switches the old one off without touching its
// keys; the built-in question with emptied keys forgets them.
function test_captcha_settings_decide_switch_and_forget()
{
	$before = array('turnstile' => pg_captcha_test_app('0xsite', '0xsecret', true), 'hcaptcha' => pg_captcha_test_app('abc', '0xh', false));

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('hcaptcha', array(
		'captcha_turnstile_site_key' => '0xsite',
		'captcha_hcaptcha_site_key'  => 'abc',
	)), $before, '');

	pg_assert_same('disable', $decision['apps']['turnstile']['action']);
	pg_assert_same('save', $decision['apps']['hcaptcha']['action']);
	pg_assert_same(true, $decision['apps']['hcaptcha']['enabled']);
	pg_assert_same('hcaptcha', $decision['ask']);

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('', array('captcha_hcaptcha_site_key' => 'abc')), $before, '');
	pg_assert_same('forget', $decision['apps']['turnstile']['action'], 'emptied');
	pg_assert_same('none', $decision['apps']['hcaptcha']['action'], 'kept as it was');
	pg_assert_same('', $decision['ask']);

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('turnstile', array('captcha_turnstile_site_key' => '0xsite', 'captcha_hcaptcha_site_key' => 'abc')), $before, '');
	pg_assert_same('none', $decision['apps']['turnstile']['action'], 'unchanged is not written');
	pg_assert_same('', $decision['ask'], 'nor asked about');
}

// Without an encryption key nothing new is kept: the chosen provider is
// refused on the card, another one is only switched off.
function test_captcha_settings_decide_refusal()
{
	$before = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('abc', '', true));

	$decision = pg_captcha_settings_decide(pg_captcha_test_post('turnstile', array(
		'captcha_turnstile_site_key' => '0xsite',
		'captcha_turnstile_secret'   => '0xsecret',
		'captcha_hcaptcha_site_key'  => 'abcd',
	)), $before, 'no key');

	pg_assert_same('no key', $decision['marks']['captcha_provider']);
	pg_assert_same('none', $decision['apps']['turnstile']['action']);
	pg_assert_same('disable', $decision['apps']['hcaptcha']['action']);
	pg_assert_same(1, count($decision['notices']));
	pg_assert_same('', $decision['ask']);
}

// The Spam Protection card draws no keys: they are typed on the provider's
// page of Connections. Its choice switches a provider on with the stored
// keys, asked about first, or off, and leaves the keys alone.
function test_captcha_settings_decide_fields_not_drawn()
{
	$before = array('turnstile' => pg_captcha_test_app('0xsite', '0xsecret', true), 'hcaptcha' => pg_captcha_test_app('', '', false));

	$decision = pg_captcha_settings_decide(array('captcha_provider' => ''), $before, '');
	pg_assert_same('disable', $decision['apps']['turnstile']['action'], 'the built-in question switches it off');
	pg_assert_same('none', $decision['apps']['hcaptcha']['action']);
	pg_assert_same('', $decision['ask']);

	$decision = pg_captcha_settings_decide(array('captcha_provider' => 'turnstile'), $before, '');
	pg_assert_same('none', $decision['apps']['turnstile']['action'], 'kept as it was');
	pg_assert_same('', $decision['ask'], 'not asked again');

	$off = array('turnstile' => pg_captcha_test_app('0xsite', '0xsecret', false), 'hcaptcha' => pg_captcha_test_app('', '', false));
	$decision = pg_captcha_settings_decide(array('captcha_provider' => 'turnstile'), $off, '');
	pg_assert_same(array('action' => 'enable', 'site_key' => '0xsite', 'secret' => '', 'enabled' => true), $decision['apps']['turnstile'], 'switched on with the stored keys');
	pg_assert_same('turnstile', $decision['ask'], 'asked about first');
	pg_assert_same('0xsecret', $decision['secret']);
	pg_assert_same('captcha_provider', $decision['field'], 'an answer is marked on the choice');

	$decision = pg_captcha_settings_decide(array('captcha_provider' => 'hcaptcha'), $off, '');
	pg_assert_true(isset($decision['marks']['captcha_provider']), 'no keys yet: set them up on its page first');
	pg_assert_same('none', $decision['apps']['hcaptcha']['action']);
	pg_assert_same('', $decision['ask']);

	$decision = pg_captcha_settings_decide(array('captcha_provider' => 'turnstile'), $off, 'no key');
	pg_assert_same('no key', $decision['marks']['captcha_provider'], 'a refusal is marked on the choice');
	pg_assert_same('', $decision['ask']);

	$refused = pg_captcha_settings_answer(pg_captcha_settings_decide(array('captcha_provider' => 'turnstile'), $off, ''), array('outcome' => 'misconfigured', 'detail' => 'invalid-input-secret'));
	pg_assert_true(isset($refused['marks']['captcha_provider']), 'refused stored keys are marked on the choice');

	$unreachable = pg_captcha_settings_answer(pg_captcha_settings_decide(array('captcha_provider' => 'turnstile'), $off, ''), array('outcome' => 'unavailable', 'detail' => 'timeout'));
	pg_assert_same(false, $unreachable['apps']['turnstile']['enabled'], 'a provider that cannot be reached is not switched on');
}

// The card's provider fields are a line per provider leading to its page.
function test_captcha_settings_fields_lead_to_connections()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/captcha.php');
	pg_assert_contains("pg_connections_lead_url(\$key, 'security', 'pgset-captcha')", $source, 'each provider leads to its page');
	pg_assert_false(strpos($source, '<input type="password" name="') !== false, 'the card draws no secret field');
}

// The provider's answer to the settings check: refused keys are marked on the
// secret, a provider this server cannot reach is kept off with its keys saved,
// and a good answer changes nothing.
function test_captcha_settings_answer()
{
	$empty = array('turnstile' => pg_captcha_test_app('', '', false), 'hcaptcha' => pg_captcha_test_app('', '', false));
	$decision = pg_captcha_settings_decide(pg_captcha_test_post('turnstile', array(
		'captcha_turnstile_site_key' => '0xsite',
		'captcha_turnstile_secret'   => '0xsecret',
	)), $empty, '');

	pg_assert_same($decision, pg_captcha_settings_answer($decision, array('outcome' => 'retry', 'detail' => 'invalid-input-response')), 'keys accepted');
	pg_assert_same($decision, pg_captcha_settings_answer($decision, array('outcome' => 'pass', 'detail' => 'HTTP 200')), 'passed');

	$refused = pg_captcha_settings_answer($decision, array('outcome' => 'misconfigured', 'detail' => 'invalid-input-secret'));
	pg_assert_true(isset($refused['marks']['captcha_turnstile_secret']), 'refused keys are marked');
	pg_assert_true(strpos($refused['marks']['captcha_turnstile_secret'], 'invalid-input-secret') !== false, 'with the code');

	$unreachable = pg_captcha_settings_answer($decision, array('outcome' => 'unavailable', 'detail' => 'Could not resolve host'));
	pg_assert_same(array(), $unreachable['marks'], 'not a mistake in the keys');
	pg_assert_same('save', $unreachable['apps']['turnstile']['action'], 'the keys are kept');
	pg_assert_same(false, $unreachable['apps']['turnstile']['enabled'], 'but not switched on');
	pg_assert_same('', $unreachable['provider'], 'forms keep the built-in question');
	pg_assert_same(1, count($unreachable['notices']));
}

// Settings without cURL are refused, so no provider is switched on that
// could never be asked.
function test_captcha_settings_refusal_without_curl()
{
	if (function_exists('curl_init')) {
		pg_assert_true(strpos(pg_captcha_settings_refusal(), 'cURL') === false, 'cURL present');
	} else {
		pg_assert_true(strpos(pg_captcha_settings_refusal(), 'cURL') !== false, 'cURL missing');
	}
}

// A liveform stand-in that only keeps errors.
class pg_captcha_test_form
{
	public $errors = array();

	public function mark_error($field, $sentence)
	{
		$this->errors[$field] = $sentence;
	}

	public function check_form_errors()
	{
		return count($this->errors) > 0;
	}
}

// A missing token is sent back without asking the provider; a form that
// already has an error is not checked at all.
function test_captcha_check_without_asking()
{
	$active = array('provider' => 'turnstile', 'site_key' => '0xsite', 'secret' => '0xsecret');
	$post = $_POST;

	$_POST = array();
	$form = new pg_captcha_test_form();
	pg_assert_same('retry', pg_captcha_check($form, $active), 'no token');
	pg_assert_true(isset($form->errors['captcha_submitted_answer']), 'marked on the answer');

	$_POST = array('cf-turnstile-response' => 'made-up');
	$form = new pg_captcha_test_form();
	$form->mark_error('email', 'required');
	pg_assert_same('skipped', pg_captcha_check($form, $active), 'an earlier error');
	pg_assert_same(array('email'), array_keys($form->errors), 'nothing added');

	$_POST = $post;
}

// The built-in question (pg_form_captcha_check()): a key or an answer posted
// as a list is no key or answer. It is refused, as a wrong answer is, without
// the "Array to string conversion" warning, and the question is spent.
function test_form_captcha_check_list_values_refused()
{
	$saved = isset($_SESSION['software']['form_captcha']) ? $_SESSION['software']['form_captcha'] : null;
	$_SESSION['software']['form_captcha'] = array(
		'k1' => array('answer' => 7, 'issued' => time()),
		'k2' => array('answer' => 7, 'issued' => time()),
	);

	pg_assert_false(pg_form_captcha_check('k1', array('7')), 'answer posted as a list');
	pg_assert_false(isset($_SESSION['software']['form_captcha']['k1']), 'the question is spent');
	pg_assert_false(pg_form_captcha_check(array('k2'), '7'), 'key posted as a list');
	pg_assert_true(pg_form_captcha_check('k2', ' 7 '), 'the right answer still passes');

	if ($saved === null) {
		unset($_SESSION['software']['form_captcha']);
	} else {
		$_SESSION['software']['form_captcha'] = $saved;
	}
}

// A provider's page of Connections says forms use it only while the CAPTCHA
// switch is on: with the switch off forms ask nothing, whatever provider is
// chosen.
function test_captcha_in_use_follows_the_switch()
{
	pg_assert_true(pg_captcha_in_use('turnstile', true, 'turnstile'), 'chosen, keys readable, switch on');
	pg_assert_false(pg_captcha_in_use('turnstile', false, 'turnstile'), 'the switch is off');
	pg_assert_false(pg_captcha_in_use('hcaptcha', true, 'turnstile'), 'another provider is chosen');
	pg_assert_false(pg_captcha_in_use('', true, ''), 'the built-in question is no provider');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/connections.php');
	pg_assert_contains("pg_captcha_in_use(\$id, defined('CAPTCHA') && CAPTCHA, pg_captcha_provider())", $screen, 'the page asks with the switch');
}

// A provider's page of Connections leads to the card where forms' check is
// chosen by that card's name, Forms and spam (the Spam Protection card is
// gone).
function test_captcha_connections_page_names_the_card()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/connections.php');
	$start = strpos($screen, 'function connections_captcha_page(');
	pg_assert_true($start !== false, 'the page is there');
	$page = substr($screen, $start, strpos($screen, "\n}\n", $start) - $start);

	pg_assert_false(strpos($page, 'Spam Protection') !== false, 'no card of that name');
	pg_assert_contains('Accounts and sign-in › Forms and spam', $page, 'the help names the card');
	pg_assert_contains("h(lang('Forms and spam'))", $page, 'and so does the row to it');
	pg_assert_contains("'pgset-captcha'    => lang('Forms and spam'),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php'), 'the card\'s name in the settings');
}

// The activity log line for keys a provider refused sends the operator to
// where the keys are typed, the provider's page of Connections: the Security
// settings hold no key fields.
function test_captcha_log_line_leads_to_the_keys()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/captcha.php');
	$start = strpos($source, 'function pg_captcha_log_failure(');
	pg_assert_true($start !== false, 'the log function is there');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_false(strpos($body, 'in the Security settings') !== false, 'not the Security settings');
	pg_assert_contains('until the keys are corrected on its page of Connections', $body, 'the provider\'s page');
}
