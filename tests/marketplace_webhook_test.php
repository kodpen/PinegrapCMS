<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the marketplace webhook: the receiver's checks
 * (includes/api/outbound/webhook_receiver.php) - which key a delivery
 * presents, which status refuses it, when a webhook may be registered - the
 * Trendyol connector's webhook calls (read a delivery, register, remove), the
 * job's rebuilt package for accepting webhook-imported orders, and the account
 * screen keeping the webhook's key and id across a Save.
 *
 * Trendyol is never called: the connector takes a transport with the signature
 * of api_http_request(), and the one here answers from the saved responses in
 * tests/fixtures/trendyol/ (built in the shape of their webhook documentation,
 * October 2026, not recorded from a live account).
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

// The outbound files sit behind init.php's gate and only declare functions
// behind it, so the gate is answered here.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_receiver.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/trendyol.php');

function webhook_test_account($overrides = array(), $credentials = array())
{
	return array_merge(array(
		'id'          => 7,
		'provider'    => 'trendyol',
		'status'      => 'active',
		'pull_orders' => 1,
		'credentials' => array_merge(array(
			'seller_id'   => '123456',
			'api_key'     => 'key-abc',
			'api_secret'  => 'secret-xyz',
			'environment' => 'production',
			'webhook_key' => 'k3y-0f-th1rty-tw0-r4nd0m-byt3s-wr1tt3n-url-s4f3',
			'webhook_id'  => '6f1c2a9e-3b4d-4e5f-8a7b-9c0d1e2f3a4b',
		), $credentials),
	), $overrides);
}

function webhook_test_fixture($name)
{
	return (string) file_get_contents(dirname(__FILE__) . '/fixtures/trendyol/' . $name);
}

// A transport that answers every call with $status and $body and writes each
// call it was given into $calls.
function webhook_test_transport($status, $body, &$calls)
{
	return function ($method, $url, $options) use ($status, $body, &$calls) {

		$calls[] = array('method' => $method, 'url' => $url, 'options' => $options);

		return array('ok' => ($status >= 200 && $status < 300), 'status' => $status, 'body' => $body,
			'error' => '', 'duration_ms' => 1);
	};
}

/* ------------------------------------------------------------- the key */

function test_marketplace_webhook_presented_key_reads_the_api_key_header_first()
{
	pg_assert_same('abc', mp_webhook_presented_key(array(
		'HTTP_X_API_KEY'     => ' abc ',
		'PHP_AUTH_PW'        => 'basic-password',
		'HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('user:other'),
	)), 'x-api-key wins, trimmed');

	pg_assert_same('', mp_webhook_presented_key(array()), 'nothing presented');
	pg_assert_same('', mp_webhook_presented_key(array('HTTP_X_API_KEY' => '   ')), 'a blank header is no key');
	pg_assert_same('', mp_webhook_presented_key(array('HTTP_X_API_KEY' => array('x'))), 'not text');
}

function test_marketplace_webhook_presented_key_reads_basic_authentication()
{
	pg_assert_same('pw', mp_webhook_presented_key(array('PHP_AUTH_USER' => 'u', 'PHP_AUTH_PW' => 'pw')));

	pg_assert_same('pa:ss', mp_webhook_presented_key(array('HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('user:pa:ss'))),
		'the password is everything after the first colon');

	pg_assert_same('pw2', mp_webhook_presented_key(array('REDIRECT_HTTP_AUTHORIZATION' => 'basic ' . base64_encode('u:pw2'))),
		'the header a rewrite rule passes on, in any case');

	pg_assert_same('', mp_webhook_presented_key(array('HTTP_AUTHORIZATION' => 'Bearer abc')), 'a bearer token is not a key');
	pg_assert_same('', mp_webhook_presented_key(array('HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('no-colon'))));
	pg_assert_same('', mp_webhook_presented_key(array('HTTP_AUTHORIZATION' => 'Basic %%%')), 'not base64');
}

/* -------------------------------------------------------- the refusals */

function test_marketplace_webhook_gate_answers_each_refusal_with_its_status()
{
	$key = 'k3y-0f-th1rty-tw0-r4nd0m-byt3s-wr1tt3n-url-s4f3';

	pg_assert_same(0, mp_webhook_gate('POST', webhook_test_account(), $key), 'the right key on an account that takes deliveries');

	pg_assert_same(405, mp_webhook_gate('GET', webhook_test_account(), $key));
	pg_assert_same(404, mp_webhook_gate('POST', null, $key), 'no such account');

	pg_assert_same(403, mp_webhook_gate('POST', webhook_test_account(array('status' => 'paused')), $key), 'paused');
	pg_assert_same(403, mp_webhook_gate('POST', webhook_test_account(array('pull_orders' => 0)), $key), 'not bringing orders in');
	pg_assert_same(403, mp_webhook_gate('POST', webhook_test_account(array('provider' => 'n11')), $key), 'a connector without webhooks');

	// Removed here, the webhook is not this account's any more, whatever key
	// still arrives with it: the key is kept for a later registration.
	pg_assert_same(403, mp_webhook_gate('POST', webhook_test_account(array(), array('webhook_id' => '')), $key), 'no webhook registered');

	$removed = webhook_test_account();
	unset($removed['credentials']['webhook_id']);

	pg_assert_same(403, mp_webhook_gate('POST', $removed, $key), 'the id dropped by Remove webhook');
	pg_assert_same(403, mp_webhook_gate('POST', webhook_test_account(array(), array('webhook_id' => array('x'))), $key), 'not an id');

	pg_assert_same(401, mp_webhook_gate('POST', webhook_test_account(), 'wrong'));
	pg_assert_same(401, mp_webhook_gate('POST', webhook_test_account(), ''), 'no key presented');
	pg_assert_same(401, mp_webhook_gate('POST', webhook_test_account(array(), array('webhook_key' => '')), ''),
		'no key stored: nothing matches, not even nothing');
	pg_assert_same(401, mp_webhook_gate('POST', webhook_test_account(array(), array('webhook_key' => array('x'))), 'x'));
}

function test_marketplace_webhook_register_problem()
{
	pg_assert_contains('already registered', mp_webhook_register_problem(webhook_test_account()), 'one at a time');

	$fresh = webhook_test_account(array(), array('webhook_id' => ''));

	pg_assert_same('', mp_webhook_register_problem($fresh));
	pg_assert_contains('Switch the account on', mp_webhook_register_problem(array_merge($fresh, array('status' => 'paused'))));
	pg_assert_contains('Switch the account on', mp_webhook_register_problem(array_merge($fresh, array('pull_orders' => 0))));
}

/* ------------------------------------------------------- the connector */

function test_marketplace_webhook_trendyol_names_its_webhook_entries()
{
	pg_assert_true(mp_can('trendyol', 'webhook_packages'));
	pg_assert_true(mp_can('trendyol', 'register_webhook'));
	pg_assert_true(mp_can('trendyol', 'remove_webhook'));
	pg_assert_false(mp_can('n11', 'webhook_packages'), 'n11 has no webhooks');
}

function test_marketplace_webhook_trendyol_reads_a_delivery()
{
	$result = mp_trendyol_webhook_packages(webhook_test_account(), json_decode(webhook_test_fixture('webhook-package.json'), true));

	pg_assert_true($result['ok']);
	pg_assert_same(1, count($result['data']['packages']));

	$package = $result['data']['packages'][0];

	pg_assert_same('3330111144', $package['remote_package_id']);
	pg_assert_same('10654433333', $package['remote_order_id']);
	pg_assert_same('Created', $package['remote_status']);
	pg_assert_same(1792720500, $package['placed_at']);
	pg_assert_same('8680000000028', $package['lines'][0]['code']);
	pg_assert_same(1000, $package['lines'][0]['discount_total']);

	$totals = mp_order_totals($package['lines']);

	pg_assert_same(16980, $totals['total'], 'packageGrossAmount - packageSellerDiscount');
}

function test_marketplace_webhook_trendyol_reads_a_bare_package_and_skips_the_rest()
{
	$page = json_decode(webhook_test_fixture('webhook-package.json'), true);

	$bare = mp_trendyol_webhook_packages(webhook_test_account(), $page['content'][0]);

	pg_assert_same(array('3330111144'), array_column($bare['data']['packages'], 'remote_package_id'), 'one package without the page around it');

	$awaiting = $page;
	$awaiting['content'][0]['status'] = 'Awaiting';

	pg_assert_same(array(), mp_trendyol_webhook_packages(webhook_test_account(), $awaiting)['data']['packages'], 'payment not confirmed');
	pg_assert_same(array(), mp_trendyol_webhook_packages(webhook_test_account(), array('hello' => 'world'))['data']['packages']);
	pg_assert_true(mp_trendyol_webhook_packages(webhook_test_account(), array())['ok'], 'nothing to import is not an error');
}

// A bare package under the older field name (id, not shipmentPackageId) and a
// body that is a list of packages are read as well; a list entry that is no
// package is left out.
function test_marketplace_webhook_trendyol_reads_an_older_bare_package_and_a_list()
{
	$page = json_decode(webhook_test_fixture('webhook-package.json'), true);

	$older = $page['content'][0];
	unset($older['shipmentPackageId']);
	$older['id'] = 3330111144;

	$bare = mp_trendyol_webhook_packages(webhook_test_account(), $older);

	pg_assert_same(array('3330111144'), array_column($bare['data']['packages'], 'remote_package_id'), 'older field name');

	$second = $page['content'][0];
	$second['shipmentPackageId'] = 3330111145;

	$list = mp_trendyol_webhook_packages(webhook_test_account(), array($page['content'][0], $second, array('id' => 5)));

	pg_assert_same(array('3330111144', '3330111145'), array_column($list['data']['packages'], 'remote_package_id'), 'a list of packages');

	pg_assert_same(array(), mp_trendyol_webhook_packages(webhook_test_account(), array('id' => 5))['data']['packages'],
		'an id without lines is no package');
	pg_assert_false(mp_trendyol_webhook_is_package('x'));
}

function test_marketplace_webhook_trendyol_registers_with_an_api_key_for_every_status()
{
	$calls = array();
	$url = 'https://shop.example.com/pinegrap/marketplace_webhook.php?account=7';

	$result = mp_trendyol_register_webhook(webhook_test_account(), $url, 'the-key',
		webhook_test_transport(200, webhook_test_fixture('webhook-created.json'), $calls));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same('6f1c2a9e-3b4d-4e5f-8a7b-9c0d1e2f3a4b', $result['data']['webhook_id']);

	pg_assert_same(1, count($calls));
	pg_assert_same('POST', $calls[0]['method']);
	pg_assert_same('https://apigw.trendyol.com/integration/webhook/sellers/123456/webhooks', $calls[0]['url']);
	pg_assert_same('{"url":"' . $url . '","authenticationType":"API_KEY","apiKey":"the-key","subscribedStatuses":[]}',
		$calls[0]['options']['body'], 'every status: an empty list');
}

function test_marketplace_webhook_trendyol_refuses_an_address_they_would_refuse()
{
	$calls = array();
	$transport = webhook_test_transport(200, webhook_test_fixture('webhook-created.json'), $calls);

	$result = mp_trendyol_register_webhook(webhook_test_account(), 'http://shop.example.com/marketplace_webhook.php?account=7', 'k', $transport);

	pg_assert_false($result['ok']);
	pg_assert_contains('https', $result['error']);

	foreach (array('https://trendyol-shop.example.com/x', 'https://shop.example.com/DOLAP/x', 'https://LocalHost/x') as $url) {
		$result = mp_trendyol_register_webhook(webhook_test_account(), $url, 'k', $transport);

		pg_assert_false($result['ok'], $url);
		pg_assert_contains('"trendyol", "dolap" or "localhost"', $result['error'], $url);
	}

	pg_assert_same(0, count($calls), 'nothing was sent');
}

function test_marketplace_webhook_trendyol_registration_without_an_id_is_an_error()
{
	$calls = array();

	$result = mp_trendyol_register_webhook(webhook_test_account(), 'https://shop.example.com/x', 'k',
		webhook_test_transport(200, '{}', $calls));

	pg_assert_false($result['ok']);
	pg_assert_contains('did not return an id', $result['error']);

	$result = mp_trendyol_register_webhook(webhook_test_account(), 'https://shop.example.com/x', 'k',
		webhook_test_transport(400, webhook_test_fixture('error-400.json'), $calls));

	pg_assert_false($result['ok']);
	pg_assert_same('Kategori bulunamadı', $result['error'], 'their refusal is passed on');
}

function test_marketplace_webhook_trendyol_removes_it_and_takes_a_404_as_gone()
{
	foreach (array(200, 204, 404) as $status) {
		$calls = array();

		$result = mp_trendyol_remove_webhook(webhook_test_account(), webhook_test_transport($status, '', $calls));

		pg_assert_true($result['ok'], $status . ': ' . $result['error']);
		pg_assert_same('DELETE', $calls[0]['method']);
		pg_assert_same('https://apigw.trendyol.com/integration/webhook/sellers/123456/webhooks/6f1c2a9e-3b4d-4e5f-8a7b-9c0d1e2f3a4b',
			$calls[0]['url']);
		pg_assert_false(isset($calls[0]['options']['body']), 'a DELETE carries no body');
	}

	$calls = array();

	$result = mp_trendyol_remove_webhook(webhook_test_account(), webhook_test_transport(500, '', $calls));

	pg_assert_false($result['ok'], 'their outage is not a removal');
	pg_assert_true($result['retry']);
}

function test_marketplace_webhook_trendyol_removes_nothing_without_an_id()
{
	$calls = array();
	$transport = webhook_test_transport(200, '', $calls);

	$result = mp_trendyol_remove_webhook(webhook_test_account(array(), array('webhook_id' => '')), $transport);

	pg_assert_false($result['ok']);
	pg_assert_contains('No webhook is registered', $result['error']);

	$result = mp_trendyol_remove_webhook(webhook_test_account(array(), array('webhook_id' => '../../products')), $transport);

	pg_assert_false($result['ok'], 'an id that is not one stays out of the path');

	pg_assert_same(0, count($calls));
}

/* ------------------------------------------------------------ the job */

function test_marketplace_webhook_package_rebuilt_from_the_map_row()
{
	$lines = array(array('remote_line_id' => '4765111141', 'code' => '8680000000028', 'quantity' => 2));

	$package = mp_sync_package_from_row(array(
		'order_id'          => '91',
		'remote_order_id'   => '10654433333',
		'remote_package_id' => '3330111144',
		'remote_status'     => 'Created',
		'lines_json'        => json_encode($lines),
	));

	pg_assert_same(array(
		'remote_order_id'   => '10654433333',
		'remote_package_id' => '3330111144',
		'remote_status'     => 'Created',
		'lines'             => $lines,
	), $package);

	pg_assert_true(mp_sync_approvable(webhook_test_account(), $package));

	pg_assert_same(array(), mp_sync_package_from_row(array('lines_json' => 'not json'))['lines']);
	pg_assert_same(array(), mp_sync_package_from_row(array('lines_json' => null))['lines']);
}

// The acceptance pass works on the account as it is now: paused, switched
// off or no longer accepting by itself in the meantime, it accepts nothing.
function test_marketplace_webhook_acceptance_pass_reads_the_account_as_it_is_now()
{
	$account = webhook_test_account(array('auto_approve' => 1));

	pg_assert_same($account, mp_sync_approve_account($account));
	pg_assert_same(null, mp_sync_approve_account(null), 'deleted during the pull');
	pg_assert_same(null, mp_sync_approve_account(webhook_test_account(array('auto_approve' => 0))), 'auto-accept switched off');
	pg_assert_same(null, mp_sync_approve_account(webhook_test_account(array('auto_approve' => 1, 'status' => 'paused'))), 'paused');
	pg_assert_same(null, mp_sync_approve_account(webhook_test_account()), 'never asked to accept');
}

// The pull accepts the packages it imports on the account as it is after the
// pages were walked, not on the row the job loaded before its first pull: a
// row loaded with auto_approve 1 while the stored one reads 0 or paused
// accepts nothing. The account is read once per pull, not once per package.
function test_marketplace_webhook_pull_accepts_on_the_account_as_it_is_now()
{
	pg_assert_same(null, mp_sync_approve_account(webhook_test_account(array('auto_approve' => 0))), 'switched off during the pull');
	pg_assert_same(null, mp_sync_approve_account(webhook_test_account(array('auto_approve' => 1, 'status' => 'paused'))), 'paused during the pull');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/sync.php');
	$start = strpos($source, 'function mp_sync_orders_account(');
	$end = strpos($source, "\nfunction ", $start + 10);
	$body = substr($source, $start, $end - $start);
	$loop = strpos($body, 'foreach (mp_order_cancellations_first(');
	$read = strpos($body, '$accepting = $packages ? mp_sync_approve_account(mp_account($account_id)) : null;');

	pg_assert_true($read !== false && $loop !== false && $read < $loop, 'the account is read again once, before the import loop');
	pg_assert_contains('if ($accepting !== null) {', $body);
	pg_assert_contains('mp_sync_approve($accepting, $package, (int)$outcome[\'order_id\']);', $body);
	pg_assert_false(strpos($body, 'mp_sync_approve($account,') !== false, 'never on the row loaded before the pull');
}

/* ------------------------------------------------- firewall and screen */

// The marketplace posts without a browser's user agent; the endpoint is one
// of the firewall's API scripts, so the bot policy does not turn it away.
function test_marketplace_webhook_endpoint_is_an_api_script_for_the_firewall()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/waf.php');

	$start = strpos($source, 'function waf_is_api_request()');

	pg_assert_true($start !== false);
	pg_assert_contains("'marketplace_webhook.php'", substr($source, $start, 400));
}

// A wrong or missing key goes to the firewall with the weight of a wrong API
// secret, before the refusal is answered; no other refusal does, because a
// paused account or a removed webhook is refused for the marketplace's own
// servers, which also deliver the account's current webhook.
function test_marketplace_webhook_wrong_key_counts_with_the_firewall()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_receiver.php');

	$start = strpos($source, 'function mp_webhook_receive() {');
	$end = strpos($source, '$length = isset($_SERVER[\'CONTENT_LENGTH\'])', (int) $start);

	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end));

	$refusal = substr($source, $start, $end - $start);

	$only_401 = strpos($refusal, 'if ($status === 401) {');
	$offence = strpos($refusal, 'mp_webhook_offence();');
	$answer = strpos($refusal, 'mp_webhook_answer($status, array(\'ok\' => false));');

	pg_assert_true($only_401 !== false, 'only a 401 counts');
	pg_assert_true(($only_401 !== false) && ($offence !== false) && ($only_401 < $offence), 'inside that check');
	pg_assert_true(($offence !== false) && ($answer !== false) && ($offence < $answer), 'before the answer ends the request');
	pg_assert_same(1, substr_count($source, 'mp_webhook_offence();'), 'nowhere else');

	$auth = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
	$line = "waf_register_offence(waf_client_ip(), 5, (waf_mode() === 'block'));";

	pg_assert_contains($line, $auth, 'the weight of a wrong API secret');
	pg_assert_contains($line, $source, 'is the weight given here');

	$body_start = strpos($source, 'function mp_webhook_offence() {');
	$guard = strpos($source, "!function_exists('waf_register_offence')", (int) $body_start);
	$call = strpos($source, $line, (int) $body_start);

	pg_assert_true(($body_start !== false) && ($guard !== false) && ($guard < $call), 'a firewall that is not loaded is skipped');

	pg_assert_same(401, mp_webhook_gate('POST', webhook_test_account(), 'wrong'), 'a wrong key is the 401');
	pg_assert_same(401, mp_webhook_gate('POST', webhook_test_account(), ''), 'and so is none');
	pg_assert_same(403, mp_webhook_gate('POST', webhook_test_account(array('status' => 'paused')), 'wrong'),
		'a paused account answers before the key is looked at');
}

// A run of posts from one address is answered 429 before the account is read,
// on a bucket of its own: the firewall's own limits are off in monitor mode,
// and its offence counter then bans nobody, so nothing else would slow a
// flood down. The firewall's guard is the same as the offence's.
function test_marketplace_webhook_is_rate_limited_before_the_account_is_read()
{
	pg_assert_same(300, mp_webhook_per_minute());

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_receiver.php');

	$start = strpos($source, 'function mp_webhook_receive() {');
	$throttle = strpos($source, 'if (($method === \'POST\') && mp_webhook_throttled()) {', (int) $start);
	$answer = strpos($source, 'mp_webhook_answer(429, array(\'ok\' => false));', (int) $start);
	$lookup = strpos($source, 'mp_account($account_id)', (int) $start);

	pg_assert_true(($start !== false) && ($throttle !== false) && ($answer !== false) && ($lookup !== false));
	pg_assert_true(($throttle < $answer) && ($answer < $lookup), 'refused before the account is looked up');

	$body = substr($source, (int) strpos($source, 'function mp_webhook_throttled() {'), 1500);

	pg_assert_contains("waf_rate_exceeded(waf_ip_subject(\$ip), 'marketplace_webhook', mp_webhook_per_minute(), 60)", $body);
	pg_assert_contains("!function_exists('waf_rate_exceeded')", $body, 'a firewall that is not loaded is not a reason to fail');
	pg_assert_contains('waf_ip_is_counted($ip)', $body, 'an allow-listed address is not counted');
}

// A Save writes the form's credential fields; the webhook's key and id are not
// among them and must survive it, or a registered webhook delivers with a key
// nothing here knows.
function test_marketplace_webhook_account_save_keeps_the_webhook_credentials()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$start = strpos($source, "if (\$action === 'update' && \$account) {");
	$end = strpos($source, "if (\$action === 'test' && \$account) {");

	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end));

	$update = substr($source, $start, $end - $start);

	$merge = strpos($update, 'array_merge((array)$account[\'credentials\'], $credentials)');
	$write = strpos($update, 'mp_credentials_encode($credentials)');

	pg_assert_true($merge !== false, 'the stored credentials are merged under the posted ones');
	pg_assert_true(($merge !== false) && ($write !== false) && ($merge < $write), 'before they are written');
}

// The key is made and read only where the screen handles a write; nothing
// that draws the page touches it.
function test_marketplace_webhook_screen_never_draws_the_key()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$writes_end = strpos($source, '// When something last happened, in words.');

	pg_assert_true($writes_end !== false);

	$offset = 0;
	$seen = 0;

	while (($found = strpos($source, 'webhook_key', $offset)) !== false) {
		$seen++;
		pg_assert_true($found < $writes_end, 'webhook_key at offset ' . $found . ' is outside the writes');
		$offset = $found + 1;
	}

	pg_assert_true($seen > 0, 'the register action keeps the key');
	pg_assert_contains("mp_webhook_register_problem(\$account)", $source, 'registration is refused while one is registered');
}

// Every registration makes a new key and Remove drops the old one with the
// id, so a webhook removed here but still alive at the marketplace presents a
// key no later registration accepts.
function test_marketplace_webhook_key_is_new_for_every_registration()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$start = strpos($source, "if (\$action === 'webhook_register' && \$account) {");
	$middle = strpos($source, "if (\$action === 'webhook_remove' && \$account) {");

	pg_assert_true(($start !== false) && ($middle !== false) && ($start < $middle));

	$register = substr($source, $start, $middle - $start);
	$remove = substr($source, $middle, 3000);

	pg_assert_contains('$key = pg_short_link_new_token();', $register);
	pg_assert_true(strpos($register, "\$credentials['webhook_key'] = \$key;") !== false, 'the new key is stored');
	pg_assert_same(1, substr_count($register, 'webhook_key'), 'the stored key is never read back');
	pg_assert_contains("\$credentials = mp_webhook_dropped((array)(mp_account(\$account_id) ?: \$account)['credentials']);", $remove,
		'a save made while the marketplace was asked stays');

	$old = webhook_test_account();
	$new = webhook_test_account(array(), array('webhook_key' => 'a-n3w-k3y-fr0m-th3-n3xt-r3g1str4t10n-0f-32-byt3s'));

	pg_assert_same(0, mp_webhook_gate('POST', $old, $old['credentials']['webhook_key']));
	pg_assert_same(401, mp_webhook_gate('POST', $new, $old['credentials']['webhook_key']),
		'the earlier webhook\'s key is refused once a new one is registered');
}

// Remove keeps the dropped key among the last five retired ones. A webhook
// still alive at the marketplace after a later registration presents it and is
// refused as removed (403), never as a wrong key: a wrong key is an offence,
// and five of them ban the marketplace's sending address, which also carries
// the deliveries of the account's current webhook.
function test_marketplace_webhook_retired_key_is_refused_without_an_offence()
{
	$first = webhook_test_account();
	$old_key = $first['credentials']['webhook_key'];

	$dropped = mp_webhook_dropped($first['credentials']);

	pg_assert_false(isset($dropped['webhook_id']), 'the id goes');
	pg_assert_false(isset($dropped['webhook_key']), 'the key goes');
	pg_assert_same(array($old_key), mp_webhook_retired_keys($dropped), 'and joins the retired keys');
	pg_assert_same('123456', $dropped['seller_id'], 'the rest stays');

	// Removed and not registered again: refused before the key is read.
	pg_assert_same(403, mp_webhook_gate('POST', array_merge($first, array('credentials' => $dropped)), $old_key));

	// Registered again with a new key, the old webhook still delivering.
	$again = $first;
	$again['credentials'] = array_merge($dropped, array('webhook_key' => 'n3w-k3y', 'webhook_id' => 'new-id'));

	pg_assert_same(0, mp_webhook_gate('POST', $again, 'n3w-k3y'));
	pg_assert_same(403, mp_webhook_gate('POST', $again, $old_key), 'the old webhook\'s key is refused as removed');
	pg_assert_same(401, mp_webhook_gate('POST', $again, 'guess'), 'any other key is still a wrong key');
	pg_assert_same(401, mp_webhook_gate('POST', $again, ''), 'and so is none');

	// Five are kept, the newest last; a key is kept once.
	$credentials = $first['credentials'];

	for ($i = 1; $i <= 7; $i++) {
		$credentials['webhook_key'] = 'key-' . $i;
		$credentials['webhook_id'] = 'id-' . $i;
		$credentials = mp_webhook_dropped($credentials);
	}

	pg_assert_same(array('key-3', 'key-4', 'key-5', 'key-6', 'key-7'), mp_webhook_retired_keys($credentials));

	$credentials['webhook_key'] = 'key-7';
	pg_assert_same(array('key-3', 'key-4', 'key-5', 'key-6', 'key-7'), mp_webhook_retired_keys(mp_webhook_dropped($credentials)));

	pg_assert_same(array(), mp_webhook_retired_keys(array('webhook_retired' => array('x'))), 'not a list of keys');
	pg_assert_same($credentials['webhook_retired'], mp_webhook_dropped(array('webhook_retired' => $credentials['webhook_retired']))['webhook_retired'],
		'no key to drop changes nothing');
}

// Register and Remove run one at a time per account, under a lock named after
// the database and the account, and read the account again once they hold it:
// two presses that both found no webhook would register two, and a removal
// writing credentials it read before a registration finished would drop the
// new webhook's id.
function test_marketplace_webhook_register_and_remove_run_one_at_a_time()
{
	$receiver = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_receiver.php');
	$name_start = strpos($receiver, 'function mp_webhook_lock_name($account_id) {');

	pg_assert_true($name_start !== false);

	$name = substr($receiver, $name_start, 400);

	pg_assert_contains("DB_DATABASE . '@'", $name, 'the database is part of the name');
	pg_assert_contains("'pg_mp_webhook_' . md5(\$database) . '_' . (int)\$account_id", $name);
	pg_assert_true(strlen('pg_mp_webhook_' . md5('x') . '_' . '99999999999') <= 64, 'within the 64 characters of a lock name');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$start = strpos($source, "if (\$action === 'webhook_register' && \$account) {");
	$middle = strpos($source, "if (\$action === 'webhook_remove' && \$account) {");
	$end = strpos($source, "exit();", (int) $middle);

	pg_assert_true(($start !== false) && ($middle !== false) && ($end !== false) && ($start < $middle));

	foreach (array('register' => substr($source, $start, $middle - $start), 'remove' => substr($source, $middle, $end - $middle)) as $what => $block) {
		$lock = strpos($block, '$lock = mp_webhook_lock_name($account_id);');
		$get = strpos($block, "GET_LOCK('\" . e(\$lock) . \"', 0)");
		$reread = strpos($block, '$account = ');
		$call = strpos($block, "mp_settings_ask(\$account['provider'], '" . $what . "_webhook'");
		$release = strrpos($block, "RELEASE_LOCK('\" . e(\$lock) . \"')");

		pg_assert_true(($lock !== false) && ($get !== false) && ($lock < $get), $what . ': the lock is taken without waiting');
		pg_assert_true(($reread !== false) && ($get < $reread), $what . ': the account is read again after it');
		pg_assert_contains('mp_account($account_id)', substr($block, (int) $reread, 80), $what . ': from the database');
		pg_assert_true(($call !== false) && ($reread < $call), $what . ': before the marketplace is called');
		pg_assert_true(($release !== false) && ($call < $release), $what . ': and let go after the answer is written');
	}

	$register = substr($source, $start, $middle - $start);

	pg_assert_contains('mp_webhook_register_problem($account)', substr($register, (int) strpos($register, '$account = mp_account($account_id);'), 400),
		'the re-read account is the one checked for a webhook already there');
}

// The register button disables itself on submit, without a new label: the
// call waits on the marketplace, longer than the panel's three-second guard.
function test_marketplace_webhook_register_button_disables_itself()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$start = strpos($source, "\$webhook_action = 'webhook_register';");
	$end = strpos($source, '$webhook_block = \'', (int) $start);

	pg_assert_true(($start !== false) && ($end !== false));

	$register = substr($source, $start, $end - $start);

	pg_assert_contains("onsubmit=\"this.querySelector(\\'button[type=submit]\\').disabled = true;\"", $register);
	pg_assert_false(strpos($register, 'textContent') !== false || strpos($register, 'innerHTML') !== false, 'the label stays');
	pg_assert_false(strpos($register, ' name=') !== false, 'a disabled button with a name would drop it from the request');
	pg_assert_contains("class=\"d-inline\"' . \$webhook_onsubmit . '>", $source, 'the form carries it');
	pg_assert_contains("\$webhook_onsubmit = '';", $source, 'Remove has its confirm and no such handler');
}

// Deleting an account removes its webhook from the marketplace first, and a
// failed removal leaves the account in place: a webhook left behind delivers
// to an address answering 404 for ever.
function test_marketplace_webhook_account_delete_removes_the_webhook_first()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$start = strpos($source, "if (\$action === 'delete' && \$account) {");
	$end = strpos($source, "if (\$action === 'clear_stale_matches' && \$account) {");

	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end));

	$delete = substr($source, $start, $end - $start);

	$remove = strpos($delete, "mp_settings_ask(\$account['provider'], 'remove_webhook', array(\$account))");
	$refuse = strpos($delete, 'if (!$removed[\'ok\']) {');
	$back = strpos($delete, "header('Location: ' . \$screen_url . '?account=' . \$account_id);", (int) $refuse);
	$first_delete = strpos($delete, 'DELETE FROM');

	pg_assert_true(($remove !== false) && (strpos($delete, 'GET_LOCK(') < $remove), 'the webhook is removed, under the lock a registration holds');
	pg_assert_true(($remove !== false) && ($first_delete !== false) && ($remove < $first_delete), 'before anything is deleted');
	pg_assert_true(($refuse !== false) && ($back !== false) && ($refuse < $back) && ($back < $first_delete),
		'a failed removal goes back to the account without deleting');
	pg_assert_contains("mp_can(\$account['provider'], 'remove_webhook')", $delete);
	pg_assert_contains('h($removed[\'error\'])', $delete, 'the connector\'s message is escaped');
}

// An account whose credentials no longer work could never be deleted while its
// webhook cannot be removed. A ticked box lets the delete go on, after one
// activity-log line naming the webhook left behind; unticked, the refusal
// stands and points at the box.
function test_marketplace_webhook_account_delete_can_leave_the_webhook_behind_when_asked()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$start = strpos($source, "if (\$action === 'delete' && \$account) {");
	$end = strpos($source, "if (\$action === 'categories' && \$account) {");

	$delete = substr($source, $start, $end - $start);

	$refuse = strpos($delete, 'if (!$removed[\'ok\']) {');
	$forced = strpos($delete, "if (!empty(\$_POST['webhook_force'])) {");
	$logged = ($forced === false) ? false : strpos($delete, 'log_activity(', $forced);
	$back = strpos($delete, "header('Location: ' . \$screen_url . '?account=' . \$account_id);", (int) $refuse);
	$first_delete = strpos($delete, 'DELETE FROM');

	pg_assert_true(($refuse !== false) && ($forced !== false) && ($refuse < $forced), 'the box is read only when the removal failed');
	pg_assert_true(($logged !== false) && ($back !== false) && ($logged < $back), 'a forced delete logs the webhook left behind first');
	pg_assert_contains("'vars'   => array(\$account['name'], \$webhook_id, mp_provider_name(\$account['provider']))", $delete,
		'the log line names the webhook id');
	pg_assert_true(($back !== false) && ($first_delete !== false) && ($back < $first_delete), 'unticked, it goes back without deleting');
	pg_assert_contains('or tick the box below the button to remove the marketplace anyway', $delete);

	// The box is drawn only for an account that has a webhook to leave behind.
	$box = strpos($source, 'name="webhook_force"');
	$gate = strrpos(substr($source, 0, (int)$box), "!empty(\$selected['credentials']['webhook_id'])");

	pg_assert_true($box !== false, 'the box is drawn');
	pg_assert_true(($gate !== false) && (($box - $gate) < 600), 'behind the webhook check');
	pg_assert_contains("'string' => 'Remove the marketplace even if its webhook cannot be removed from {var:1} (then remove the webhook in the seller panel)'", $source);
}

/* ---------------------------------------------------- whose webhook */

// A webhook belongs to one seller in one environment. A save that changed
// either under it would let the old one keep delivering - test packages
// imported as real orders - so those changes are refused while it exists.
function test_marketplace_webhook_owner_change_is_the_seller_or_the_environment()
{
	$stored = webhook_test_account()['credentials'];

	pg_assert_true(mp_webhook_owner_changed('trendyol', $stored, array_merge($stored, array('environment' => 'stage'))), 'live to test');
	pg_assert_true(mp_webhook_owner_changed('trendyol', $stored, array_merge($stored, array('seller_id' => '654321'))), 'another seller');

	pg_assert_false(mp_webhook_owner_changed('trendyol', $stored, $stored), 'nothing changed');
	pg_assert_false(mp_webhook_owner_changed('trendyol', $stored, array_merge($stored, array('api_key' => 'new', 'api_secret' => 'new'))),
		'a new key and secret for the same seller');
	pg_assert_false(mp_webhook_owner_changed('trendyol', $stored, array_merge($stored, array('seller_id' => ' 123456 '))), 'the same id, spaced');

	$old = $stored;
	unset($old['environment']);

	pg_assert_false(mp_webhook_owner_changed('trendyol', $old, array_merge($stored, array('environment' => 'production'))),
		'a row saved before the environment existed is live, like the default');
	pg_assert_true(mp_webhook_owner_changed('trendyol', $old, array_merge($stored, array('environment' => 'stage'))));

	pg_assert_false(mp_webhook_owner_changed('n11', array('app_key' => 'a'), array('app_key' => 'b')), 'a provider that names no owner fields');
	pg_assert_same(array('seller_id', 'environment'), mp_providers()['trendyol']['webhook_owner_fields']);
}

// The screen asks before it writes anything, and goes back without writing.
function test_marketplace_webhook_save_refuses_to_change_the_webhooks_owner()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	$start = strpos($source, "if (\$action === 'update' && \$account) {");
	$end = strpos($source, "if (\$action === 'test' && \$account) {");

	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end));

	$update = substr($source, $start, $end - $start);

	$check = strpos($update, "mp_webhook_owner_changed(\$account['provider'], \$account['credentials'], \$credentials)");
	$back = ($check === false) ? false : strpos($update, "header('Location: ' . \$screen_url . '?account=' . \$account_id);", $check);
	$write = strpos($update, 'UPDATE marketplace_accounts SET');

	pg_assert_true($check !== false, 'the owner fields are compared');
	pg_assert_true(($check !== false) && ($back !== false) && ($write !== false) && ($back < $write), 'and the save goes back before anything is written');
	pg_assert_contains("lang('Remove the webhook before changing the environment or the seller ID: the webhook was registered for the current ones and would keep delivering their packages.')", $update);
}
