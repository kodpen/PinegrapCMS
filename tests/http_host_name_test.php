<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the host name of an outgoing request: one written in letters of
 * its own language is turned into its ASCII form once, and that form is what
 * is checked and what is called (includes/api/outbound/http.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/update.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/link_preview.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_outside.php');

// Who calls the shared senders: file => calls of api_http_request(),
// api_http_post(), api_http_request_many() and api_http_check_url(), and
// requests of pg_curl_run() with check_address.
function http_host_name_test_doors()
{
	return array(
		'import_design.php'                                => 2,
		'includes/api/outbound/connectors/amazon.php'      => 1,
		'includes/api/outbound/connectors/ebay.php'        => 1,
		'includes/api/outbound/connectors/tiktok_shop.php' => 1,
		'includes/api/outbound/webhooks.php'               => 1,
		'includes/api/resources/files.php'                 => 1,
		'includes/api/resources/webhooks.php'              => 1,
		'includes/fn/activitypub.php'                      => 1,
		'includes/fn/activitypub_inbox.php'                => 1,
		'includes/fn/activitypub_outbox.php'               => 1,
		'includes/fn/ad_conversions_ga4.php'               => 1,
		'includes/fn/ad_conversions_meta.php'              => 1,
		'includes/fn/ad_conversions_tiktok.php'            => 1,
		'includes/fn/backup_cloud.php'                     => 2,
		'includes/fn/cloud_file_picker.php'                => 1,
		'includes/fn/connect.php'                          => 6,
		'includes/fn/currency_rates.php'                   => 1,
		'includes/fn/ebay.php'                             => 1,
		'includes/fn/figma.php'                            => 1,
		'includes/fn/google_reviews.php'                   => 1,
		'includes/fn/imap_client.php'                      => 1,
		'includes/fn/notify_channels.php'                  => 1,
		'includes/fn/ops_alerts.php'                       => 1,
		'includes/fn/push_broker.php'                      => 1,
		'includes/fn/quickbooks.php'                       => 1,
		'includes/fn/signature.php'                        => 1,
		'includes/fn/site_push.php'                        => 1,
		'includes/fn/supplier_feed_screen.php'             => 1,
		'includes/import/media.php'                        => 1,
		'includes/mcp/client.php'                          => 2,
		'includes/oauth/server.php'                        => 1,
		'includes/push.php'                                => 1,
		'includes/translate/engine_google.php'             => 1,
		'includes/workspace/agent_queue.php'               => 1,
		'includes/workspace/agents_settings.php'           => 1,
		'includes/workspace/api_agent_door.php'            => 1,
		'includes/workspace/assist_outside.php'            => 1,
		'includes/workspace/link_preview.php'              => 1,
		'includes/workspace/personal_ical.php'             => 1,
		'includes/workspace/scheduled.php'                 => 4,
		'includes/workspace/voice.php'                     => 2,
		'includes/workspace/workdays.php'                  => 1,
	);
}

function test_http_host_name_plain_is_left_as_written()
{
	foreach (array(
		'https://example.com', 'https://Example.COM/A?b=c#d', 'http://user:pa%20ss@example.com:8080/x', 'https://a_b.example.com./', 'https://203.0.113.9/x',
		'https://[2001:db8::1]:444/x', 'https://xn--bcher-kva.example/%C3%BC?q=ü', 'https://example.com?next=https://bücher.example/',
	) as $url) {
		pg_assert_same($url, api_http_ascii_url($url), $url);
	}
}

function test_http_host_name_is_written_in_ascii()
{
	if (!function_exists('idn_to_ascii')) {
		pg_assert_same('', api_http_ascii_url('https://bücher.example/'));

		return;
	}

	foreach (array(
		'https://bücher.example/ü?q=ü'          => 'https://xn--bcher-kva.example/ü?q=ü',
		'https://BÜCHER.example'                => 'https://xn--bcher-kva.example',
		'https://çiçek.example:8443/x'          => 'https://xn--iek-1lab.example:8443/x',
		'http://user:p@ss@bücher.example/'      => 'http://user:p@ss@xn--bcher-kva.example/',
		'https://shop。example/'                 => 'https://shop.example/',
		'https://ｓｈｏｐ.example/'                 => 'https://shop.example/',
	) as $url => $ascii) {
		pg_assert_same($ascii, api_http_ascii_url($url), $url);
		pg_assert_same($ascii, api_http_ascii_url($ascii), 'once is enough');
	}
}

function test_http_host_name_that_cannot_be_written_is_refused()
{
	foreach (array("https://b\xFCcher.example/", 'https://' . str_repeat('ü', 80) . '.example/', 'https://shop%2Eexample/', 'https://b%C3%BCcher.example/') as $url) {
		pg_assert_same('', api_http_ascii_url($url), $url);

		$check = api_http_check_url($url);
		pg_assert_false($check['ok'], $url);
		pg_assert_same('The name in this address cannot be used here as it is written. Write its xn-- form.', $check['error']);
		pg_assert_same($check['error'], api_http_request('GET', $url)['error'], 'said by the request');
		pg_assert_same($check['error'], api_http_request_many(array('a' => array('method' => 'GET', 'url' => $url)))['a']['error'], 'and by one of many');
		pg_assert_same($check['error'], pg_curl_run('GET', $url, array('check_address' => true))['error'], 'and by the other sender');
	}

	// The words of the other refusals stay.
	pg_assert_same('The address is not a valid URL.', api_http_check_url('nothing')['error']);
	pg_assert_same('Outgoing addresses must be https.', api_http_check_url('http://example.com/')['error']);
}

function test_http_host_name_checked_is_the_one_called()
{
	// An address in place of a name needs no lookup.
	$check = api_http_check_url('https://203.0.113.9/x');
	pg_assert_same(array(true, '203.0.113.9', 'https://203.0.113.9/x'), array($check['ok'], $check['ip'], $check['url']));

	if (function_exists('idn_to_ascii')) {
		$check = api_http_check_url('http://２０３.0.113.9/x', true);
		pg_assert_same(array(true, '203.0.113.9', 'http://203.0.113.9/x'), array($check['ok'], $check['ip'], $check['url']));
	}

	// Each sender calls the form the check answers with.
	foreach (array('api_http_request', 'api_http_request_group') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains("api_http_curl_handle(\$check['url'], \$settings, \$check)", $source, $function);
	}

	$source = pg_test_function_source('pg_curl_run');
	pg_assert_contains("\$url = \$check['url'];", $source);
	pg_assert_true(strpos($source, "\$url = \$check['url'];") < strpos($source, 'pg_curl_run_pin($url'), 'before it is held');
	pg_assert_true(strpos($source, 'pg_curl_run_pin($url') < strpos($source, 'pg_curl_run_handle($method, $url'), 'and called');
}

// One conversion, for the senders and for what reads outside pages.
function test_http_host_name_has_one_conversion()
{
	if (function_exists('idn_to_ascii')) {
		pg_assert_same('https://xn--bcher-kva.example/a', ws_link_preview_ascii_url('https://bücher.example/a'));
		pg_assert_same('https://xn--bcher-kva.example/a', ws_assist_outside_address('bücher.example./a'));
	}

	pg_assert_same('', ws_assist_outside_address("https://b\xFCcher.example/"));
	pg_assert_same("https://b\xFCcher.example/", ws_link_preview_ascii_url("https://b\xFCcher.example/"), 'left for its own check to refuse');
	pg_assert_false(ws_link_preview_url_allowed("https://b\xFCcher.example/"));

	foreach (array('ws_link_preview_ascii_url' => 'api_http_ascii_url(', 'ws_assist_outside_address' => 'api_http_ascii_host(') as $function => $used) {
		$source = pg_test_function_source($function);
		pg_assert_contains($used, $source, $function);
		pg_assert_false(strpos($source, 'idn_to_ascii'), $function);
	}
}

// A new caller is counted here once it is seen to call what was checked:
// through a shared sender, or with the url api_http_check_url() answers with.
function test_http_host_name_doors_are_known()
{
	$doors = array();
	$root = PG_FUNCTIONS_DIR . '/';
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen($root)));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0) || in_array($path, array('includes/api/outbound/http.php', 'includes/fn/update.php'), true)) {
			continue;
		}

		$text = (string) file_get_contents((string) $file);

		if (!preg_match('/api_http_|check_address/', $text)) {
			continue;
		}

		$tokens = array_values(array_filter(token_get_all($text), function ($token) {
			return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
		}));

		foreach ($tokens as $at => $token) {
			$next = $tokens[$at + 1] ?? '';

			if (is_array($token) && ((($token[0] === T_STRING) && ($next === '(') && in_array($token[1], array('api_http_request', 'api_http_post', 'api_http_request_many', 'api_http_check_url'), true))
				|| (($token[0] === T_CONSTANT_ENCAPSED_STRING) && (trim($token[1], '\'"') === 'check_address') && is_array($next) && ($next[0] === T_DOUBLE_ARROW)))) {
				$doors[$path] = ($doors[$path] ?? 0) + 1;
			}
		}
	}

	ksort($doors);
	$known = http_host_name_test_doors();
	ksort($known);
	pg_assert_same($known, $doors);

	// Two call the checked address themselves.
	pg_assert_contains("fopen(\$check['url'], 'rb'", (string) file_get_contents($root . 'import_design.php'));
	pg_assert_contains("ws_scheduled_host(\$check['url'])", (string) file_get_contents($root . 'includes/workspace/scheduled.php'));
}

// What a person sees where such a call is set up or fails.
function test_http_host_name_doors_say_the_reason()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/webhooks.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_inbox.php');

	$url = "https://b\xFCcher.example/a";
	$said = lang('The name in this address cannot be used here as it is written. Write its xn-- form.');

	pg_assert_contains($said, json_encode(api_webhook_create_check($url, array(), 0, array())['refusal'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 'a webhook');
	pg_assert_same($said, ws_scheduled_url_input($url)['error'], 'a scheduled action');
	pg_assert_contains($said, ws_scheduled_ssl_check(array('url' => $url, 'days' => 1))['text'], 'a certificate check');
	pg_assert_same($said, ws_agents_settings_address_problem(array('door_kind' => 'push', 'door_url' => $url), null), 'an agent');
	pg_assert_same($said, api_http_failure_text(api_http_request('GET', $url)), 'the words of a failed call');
	pg_assert_false(pg_ap_fetch($url)['ok'], 'another server\'s document');
}
