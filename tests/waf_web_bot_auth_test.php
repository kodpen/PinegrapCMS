<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Web Bot Auth in the firewall (waf_signature_verdict() and its
 * helpers in waf.php, pg_waf_signature_keys() in includes/fn/cron.php): an AI
 * agent proven by the signature of its request (RFC 9421), with the test
 * vectors of RFC 9421 B.2.6 and of draft-ietf-webbotauth-httpsig-protocol-01
 * E.2, and with a key pair made here. IS_BOT is never defined here: the
 * runner shares one process.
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

const WAF_WBA_TEST_NOW = 1800000000;

// Whether this PHP can sign and verify at all (PHP 7.1 has no sodium).
function waf_wba_test_can_sign()
{
	return function_exists('sodium_crypto_sign_keypair');
}

function waf_wba_test_b64url($bytes)
{
	return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

// One key pair for the whole file: array(secret, stored key row).
function waf_wba_test_key()
{
	static $key = null;

	if ($key === null) {
		$pair = sodium_crypto_sign_keypair();
		$x = waf_wba_test_b64url(sodium_crypto_sign_publickey($pair));
		$keys = pg_waf_signature_keys(json_encode(array('keys' => array(array('kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $x)))));
		$key = array(sodium_crypto_sign_secretkey($pair), $keys[0]);
	}

	return $key;
}

// A listed agent of the test's own.
function waf_wba_test_agents()
{
	return array('test' => array('url' => 'https://agent.example', 'name' => 'Test Agent', 'token' => 'chatgpt-user', 'setting' => 'waf_allow_ai_fetchers'));
}

// The stored directory of that agent, as the loader hands it over.
function waf_wba_test_directory(array $change = array())
{
	$key = waf_wba_test_key();

	return function ($id) use ($key, $change) {
		return ($id === 'test') ? $change + array('fetched_at' => WAF_WBA_TEST_NOW - 3600, 'keys' => array($key[1])) : false;
	};
}

// A signed request. $change: components, params (name => raw text, null drops
// it), signed (values the signer saw), request (what the site receives).
function waf_wba_test_request(array $change = array())
{
	$key = waf_wba_test_key();
	$seen = (isset($change['signed']) ? $change['signed'] : array()) + array(
		'"@authority"' => 'shop.example',
		'"@method"' => 'GET',
		'"@path"' => '/cart',
		'"signature-agent";key="sig1"' => '"https://agent.example"',
		'"signature-agent"' => '"https://agent.example"',
	);
	$components = isset($change['components']) ? $change['components'] : array('"@authority"', '"@method"', '"@path"', '"signature-agent";key="sig1"');
	$params = (isset($change['params']) ? $change['params'] : array()) + array(
		'created' => WAF_WBA_TEST_NOW - 10,
		'expires' => WAF_WBA_TEST_NOW + 300,
		'keyid' => '"' . $key[1]['thumb'] . '"',
		'alg' => '"ed25519"',
		'tag' => '"web-bot-auth"',
	);
	$input = '(' . implode(' ', $components) . ')';

	foreach ($params as $name => $value) {
		if ($value !== null) {
			$input .= ';' . $name . '=' . $value;
		}
	}

	$base = '';

	foreach ($components as $component) {
		$base .= $component . ': ' . (isset($seen[$component]) ? $seen[$component] : '') . "\n";
	}

	$signature = sodium_crypto_sign_detached($base . '"@signature-params": ' . $input, $key[0]);

	return (isset($change['request']) ? $change['request'] : array()) + array(
		'signature_agent' => 'sig1="https://agent.example"',
		'signature_input' => 'sig1=' . $input,
		'signature'       => 'sig1=:' . base64_encode($signature) . ':',
		'method'          => 'GET',
		'authority'       => 'shop.example',
		'path'            => '/cart',
		'own_host'        => 'shop.example',
	);
}

// The verdict's word for a changed request.
function waf_wba_test_verdict(array $change = array(), array $directory = array(), $now = WAF_WBA_TEST_NOW)
{
	$answer = waf_signature_verdict(waf_wba_test_request($change), waf_wba_test_agents(), waf_wba_test_directory($directory), $now);

	return $answer['verdict'];
}

// RFC 9421 B.2.6: the base is built from the parsed header and the published
// signature fits it. The vector carries neither a tag nor an expiry, so it is
// the primitive's test, not the verdict's.
function test_waf_signature_rfc_9421_ed25519_vector()
{
	$input = waf_sf_dictionary('sig-b26=("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"');
	pg_assert_true(is_array($input), 'the header parses');
	$member = $input['sig-b26'];
	pg_assert_same('("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"', $member['raw'], 'serialized as sent');

	$values = array('"date"' => 'Tue, 20 Apr 2021 02:07:55 GMT', '"@method"' => 'POST', '"@path"' => '/foo', '"@authority"' => 'example.com', '"content-type"' => 'application/json', '"content-length"' => '18');
	$base = waf_signature_base($member, $values);
	pg_assert_same("\"date\": Tue, 20 Apr 2021 02:07:55 GMT\n\"@method\": POST\n\"@path\": /foo\n\"@authority\": example.com\n\"content-type\": application/json\n\"content-length\": 18\n\"@signature-params\": " . $member['raw'], $base, 'the base of the RFC');
	unset($values['"date"']);
	pg_assert_same(false, waf_signature_base($member, $values), 'a component without a value builds no base');

	if (!waf_wba_test_can_sign()) {
		return;
	}

	$signature = waf_sf_dictionary('sig-b26=:wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==:');
	$public = base64_decode('JrQLj5P/89iXES9+vFgrIy29clF9CC/oPPsw3c5D0bs=');
	pg_assert_true(waf_signature_fits($signature['sig-b26']['value'], $base, $public), 'the signature of the RFC');
	pg_assert_false(waf_signature_fits($signature['sig-b26']['value'], $base . ' ', $public), 'one byte more');
}

// The draft's E.2.2 (the bare string form OpenAI sends) is verified whole;
// E.2.1 is signed for a hundred years, longer than the draft's own 24 hours.
function test_waf_signature_draft_vectors()
{
	if (!waf_wba_test_can_sign()) {
		return;
	}

	$agents = array('draft' => array('url' => 'https://signature-agent.test', 'name' => 'Draft', 'token' => '', 'setting' => ''));
	$thumb = 'poqkLGiymh_W0uP6PZFw-dvez3QJT5SolqXBCW38r0U';
	$directory = function () use ($thumb) {
		return array('fetched_at' => 1735689600, 'keys' => array(array('x' => 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs', 'kid' => '', 'thumb' => $thumb, 'nbf' => 0, 'exp' => 0)));
	};
	$request = array(
		'signature_agent' => '"https://signature-agent.test"',
		'signature_input' => 'sig2=("@authority" "signature-agent");created=1735689600;keyid="' . $thumb . '";alg="ed25519";expires=1735693200;nonce="e8N7S2MFd/qrd6T2R3tdfAuuANngKI7LFtKYI/vowzk4lAZYadIX6wW25MwG7DCT9RUKAJ0qVkU0mEeLElW1qg==";tag="web-bot-auth"',
		'signature'       => 'sig2=:jdq0SqOwHdyHr9+r5jw3iYZH6aNGKijYp/EstF4RQTQdi5N5YYKrD+mCT1HA1nZDsi6nJKuHxUi/5Syp3rLWBA==:',
		'method' => 'GET', 'authority' => 'example.com', 'path' => '/', 'own_host' => 'example.com',
	);
	pg_assert_same(array('verdict' => 'verified', 'agent' => 'draft'), waf_signature_verdict($request, $agents, $directory, 1735690000), 'E.2.2');

	$request['signature_agent'] = 'sig2="https://signature-agent.test"';
	$request['signature_input'] = 'sig2=("@authority" "signature-agent";key="sig2");created=1735689600;keyid="' . $thumb . '";alg="ed25519";expires=4889289600;nonce="n9p433xm+NJ3ph3upfBIGmsuwHw387YV7Q/F+6BSpGCVjYCqQw6rznNA8PVVLySrAWsv0hQtFioQb6E1YsauiA==";tag="web-bot-auth"';
	$request['signature'] = 'sig2=:CGokAoY/FrPpyuzTe1Fb2kLTAH9Idw6qSFd1+D77r1firsMRCxeuLu5e6O+ek3zQgDMAzjiXtLVfqE00xnABCQ==:';
	$answer = waf_signature_verdict($request, $agents, $directory, 1735690000);
	pg_assert_same('unknown', $answer['verdict'], 'E.2.1 is signed for more than a day');
}

function test_waf_signature_right()
{
	if (!waf_wba_test_can_sign()) {
		return;
	}

	pg_assert_same('verified', waf_wba_test_verdict(), 'the dictionary form');
	pg_assert_same('verified', waf_wba_test_verdict(array('components' => array('"@authority"', '"@method"', '"@path"', '"signature-agent"'), 'request' => array('signature_agent' => '"https://agent.example"'))), 'the bare string form');
	pg_assert_same('verified', waf_wba_test_verdict(array('components' => array('"@authority"', '"signature-agent";key="sig1"'))), 'the least the draft asks');
	pg_assert_same('verified', waf_wba_test_verdict(array('params' => array('alg' => null, 'nonce' => '"abc"'))), 'no alg, a nonce');
	pg_assert_same('verified', waf_wba_test_verdict(array('request' => array('authority' => 'Shop.Example:443'))), 'the authority in capitals with the default port');
	pg_assert_same('verified', waf_wba_test_verdict(array('signed' => array('"@authority"' => 'www.shop.example'), 'request' => array('authority' => 'www.shop.example'))), 'the www name of the site');

	$directory = 'https://agent.example/.well-known/http-message-signatures-directory';
	pg_assert_same('verified', waf_wba_test_verdict(array('signed' => array('"signature-agent";key="sig1"' => '"' . $directory . '"'), 'request' => array('signature_agent' => 'sig1="' . $directory . '"'))), 'the address of the directory itself');

	// Spaces a proxy may leave in a header are not part of what was signed.
	$request = waf_wba_test_request();
	$request['signature_input'] = str_replace(array('" "', ';created'), array('"  "', '; created'), $request['signature_input']);
	$answer = waf_signature_verdict($request, waf_wba_test_agents(), waf_wba_test_directory(), WAF_WBA_TEST_NOW);
	pg_assert_same('verified', $answer['verdict'], 'other spacing');

	// A second signature by somebody unlisted does not hide the agent's.
	$request = waf_wba_test_request();
	$request['signature_agent'] = 'other="https://other.example", ' . $request['signature_agent'];
	$request['signature_input'] = 'other=("@authority" "signature-agent";key="other");created=1;expires=2;keyid="k";tag="web-bot-auth", ' . $request['signature_input'];
	$request['signature'] = 'other=:AAAA:, ' . $request['signature'];
	$answer = waf_signature_verdict($request, waf_wba_test_agents(), waf_wba_test_directory(), WAF_WBA_TEST_NOW);
	pg_assert_same('verified', $answer['verdict'], 'two signatures');
}

// The listed agent's known key does not fit: told apart from 'unknown' for the
// log's sake alone, as something on the way may have changed the request.
function test_waf_signature_unfit()
{
	if (!waf_wba_test_can_sign()) {
		return;
	}

	$wrong = base64_encode(str_repeat("\x01", 64));
	pg_assert_same('unfit', waf_wba_test_verdict(array('request' => array('signature' => 'sig1=:' . $wrong . ':'))), 'another signature');
	pg_assert_same('unfit', waf_wba_test_verdict(array('signed' => array('"@authority"' => 'other.example'))), 'signed for another site, sent here');
	pg_assert_same('unfit', waf_wba_test_verdict(array('request' => array('path' => '/checkout'))), 'signed for another page');
	pg_assert_same('unfit', waf_wba_test_verdict(array('request' => array('method' => 'POST'))), 'signed for another method');
}

// A proxy may hand the request on under the site's other name: the signature is
// checked once more under the stored host name, and under no third one.
function test_waf_signature_behind_a_rewritten_host()
{
	if (!waf_wba_test_can_sign()) {
		return;
	}

	$www = array('"@authority"' => 'www.shop.example');
	pg_assert_same('verified', waf_wba_test_verdict(array('signed' => $www, 'request' => array('authority' => 'shop.example', 'own_host' => 'www.shop.example'))), 'www taken off on the way');
	pg_assert_same('verified', waf_wba_test_verdict(array('request' => array('authority' => 'www.shop.example', 'own_host' => 'shop.example'))), 'www put on on the way');
	pg_assert_same('verified', waf_wba_test_verdict(array('signed' => $www, 'request' => array('authority' => 'www.shop.example', 'own_host' => 'shop.example'))), 'the name the server saw is still tried');
	pg_assert_same('unfit', waf_wba_test_verdict(array('signed' => $www, 'request' => array('authority' => 'shop.example', 'own_host' => 'shop.example'))), 'neither name');
	pg_assert_same('unknown', waf_wba_test_verdict(array('request' => array('authority' => 'proxy.internal', 'own_host' => 'shop.example'))), 'a host that is not the site\'s');
}

// Nothing proven either way: no privilege and no offence.
function test_waf_signature_unknown()
{
	if (!waf_wba_test_can_sign()) {
		return;
	}

	$now = WAF_WBA_TEST_NOW;
	$key = waf_wba_test_key();
	$cases = array(
		'a host that is not the site\'s' => array(array('signed' => array('"@authority"' => 'other.example'), 'request' => array('authority' => 'other.example'))),
		'a port of its own'              => array(array('signed' => array('"@authority"' => 'shop.example:8443'), 'request' => array('authority' => 'shop.example:8443'))),
		'no site host known'             => array(array('request' => array('own_host' => ''))),
		'expired'                        => array(array('params' => array('created' => $now - 600, 'expires' => $now - 120))),
		'not yet valid'                  => array(array('params' => array('created' => $now + 600, 'expires' => $now + 900))),
		'longer than a day'              => array(array('params' => array('expires' => $now + 86400))),
		'expires before created'         => array(array('params' => array('created' => $now + 30, 'expires' => $now + 20))),
		'no created'                     => array(array('params' => array('created' => null))),
		'no expires'                     => array(array('params' => array('expires' => null))),
		'an unknown key id'              => array(array('params' => array('keyid' => '"another"'))),
		'an empty key id'                => array(array('params' => array('keyid' => '""'))),
		'no key id'                      => array(array('params' => array('keyid' => null))),
		'another algorithm'              => array(array('params' => array('alg' => '"rsa-pss-sha512"'))),
		'another tag'                    => array(array('params' => array('tag' => '"other"'))),
		'no tag'                         => array(array('params' => array('tag' => null))),
		// IIS decodes the path before PHP sees it, so it is not what was signed.
		'a path the server decoded'      => array(array('signed' => array('"@path"' => '/%C4%9F'), 'request' => array('path' => '/ğ'))),
		'a space the server decoded'     => array(array('signed' => array('"@path"' => '/a%20b'), 'request' => array('path' => '/a b'))),
		'the host not covered'           => array(array('components' => array('"@method"', '"signature-agent";key="sig1"'))),
		'the agent not covered'          => array(array('components' => array('"@authority"'))),
		'a component not built'          => array(array('components' => array('"@authority"', '"content-digest"', '"signature-agent";key="sig1"'))),
		'a component with a parameter'   => array(array('components' => array('"@authority"', '"@path";req', '"signature-agent";key="sig1"'))),
		'a component twice'              => array(array('components' => array('"@authority"', '"@authority"', '"signature-agent";key="sig1"'))),
		'an unlisted agent'              => array(array('request' => array('signature_agent' => 'sig1="https://agent.example.evil.test"'))),
		'the agent over http'            => array(array('request' => array('signature_agent' => 'sig1="http://agent.example"'))),
		'an agent with a parameter'      => array(array('request' => array('signature_agent' => 'sig1="https://agent.example";a=1'))),
		'keys older than 30 days'        => array(array(), array('fetched_at' => $now - 2592001)),
		'no keys'                        => array(array(), array('keys' => array())),
		'a key that has ended'           => array(array(), array('keys' => array(array('exp' => $now - 1) + $key[1]))),
		'a key not yet begun'            => array(array(), array('keys' => array(array('nbf' => $now + 1) + $key[1]))),
		'no signature header'            => array(array('request' => array('signature' => ''))),
		'a signature of another length'  => array(array('request' => array('signature' => 'sig1=:AAAA:'))),
		'another label'                  => array(array('request' => array('signature' => 'sig9=:AAAA:'))),
		'a broken input'                 => array(array('request' => array('signature_input' => 'sig1=("@authority"'))),
		'an input that is no list'       => array(array('request' => array('signature_input' => 'sig1="text"'))),
		'a broken agent'                 => array(array('request' => array('signature_agent' => 'https://agent.example'))),
		'a header over the length'       => array(array('params' => array('nonce' => '"' . str_repeat('a', 5000) . '"'))),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same('unknown', waf_wba_test_verdict($case[0], isset($case[1]) ? $case[1] : array()), $name);
	}

	// The clocks of two hosts differ by a little.
	pg_assert_same('verified', waf_wba_test_verdict(array('params' => array('created' => $now + 30, 'expires' => $now + 300))), 'half a minute ahead');
	pg_assert_same('verified', waf_wba_test_verdict(array('params' => array('created' => $now - 300, 'expires' => $now - 30))), 'half a minute late');
}

// Without the sodium extension nothing can be checked, so nothing is judged.
function test_waf_signature_without_sodium()
{
	$request = array(
		'signature_agent' => 'sig1="https://agent.example"',
		'signature_input' => 'sig1=("@authority" "signature-agent";key="sig1");created=' . (WAF_WBA_TEST_NOW - 10) . ';expires=' . (WAF_WBA_TEST_NOW + 60) . ';keyid="k";tag="web-bot-auth"',
		'signature' => 'sig1=:' . base64_encode(str_repeat("\x01", 64)) . ':',
		'method' => 'GET', 'authority' => 'shop.example', 'path' => '/', 'own_host' => 'shop.example',
	);
	$asked = 0;
	$directory = function () use (&$asked) {
		$asked++;

		return array('fetched_at' => WAF_WBA_TEST_NOW, 'keys' => array(array('x' => waf_wba_test_b64url(str_repeat("\x02", 32)), 'kid' => 'k', 'thumb' => 't', 'nbf' => 0, 'exp' => 0)));
	};

	pg_assert_same(array('verdict' => 'unknown', 'agent' => ''), waf_signature_verdict($request, waf_wba_test_agents(), $directory, WAF_WBA_TEST_NOW, false));
	pg_assert_same(0, $asked, 'no keys are read for it');
}

// A request without the header is none, and the keys are not read; nor are
// they for an agent that is not in the list.
function test_waf_signature_none_reads_no_keys()
{
	$directory = function () {
		throw new Exception('the keys were read');
	};
	$request = array('signature_agent' => '', 'signature_input' => 'sig1=()', 'signature' => 'sig1=:AAAA:', 'method' => 'GET', 'authority' => 'shop.example', 'path' => '/', 'own_host' => 'shop.example');

	pg_assert_same(array('verdict' => 'none', 'agent' => ''), waf_signature_verdict($request, waf_signature_agents(), $directory, 1));

	$request['signature_agent'] = 'sig1="https://unlisted.example"';
	$request['signature_input'] = 'sig1=("@authority" "signature-agent";key="sig1");created=1;expires=2;keyid="k";tag="web-bot-auth"';
	pg_assert_same(array('verdict' => 'unknown', 'agent' => ''), waf_signature_verdict($request, waf_signature_agents(), $directory, 1, true));
}

// The listed agents are fetchers of the "Allow AI Assistant Fetchers" switch,
// their addresses https origins, their row names kept from the address lists.
function test_waf_signature_agents_list()
{
	$ai = waf_ai_bots();
	$ranges = pg_waf_ai_range_sources();

	foreach (waf_signature_agents() as $id => $agent) {
		pg_assert_true(preg_match('~^https://[a-z0-9.-]+$~', $agent['url']) === 1, $id . ' is an https origin');
		pg_assert_true(strlen(waf_signature_provider($id)) <= 40, $id . ' fits the provider column');
		pg_assert_false(isset($ranges[waf_signature_provider($id)]), $id . ' has a row of its own');
		pg_assert_same('waf_allow_ai_fetchers', $agent['setting']);

		if ($agent['token'] !== '') {
			pg_assert_same($ai[$agent['token']]['setting'], $agent['setting'], $id . ' speaks for a fetcher');
		}

		pg_assert_false(isset(waf_ai_training_bots()[$agent['token']]), $id . ' is no training crawler');
	}
}

// Which requests a signature may speak for.
function test_waf_signature_applies()
{
	$agent = array('token' => 'chatgpt-user', 'setting' => 'waf_allow_ai_fetchers');
	$on = array('waf_allow_ai_fetchers' => 1, 'waf_verify_bots' => 1);

	foreach (array('human', 'generic', 'empty') as $class) {
		pg_assert_true(waf_signature_applies(array('class' => $class, 'token' => ''), 'Mozilla/5.0', $agent, $on), $class);
		pg_assert_false(waf_signature_applies(array('class' => $class, 'token' => ''), 'Mozilla/5.0', $agent, array('waf_allow_ai_fetchers' => 0) + $on), $class . ' with the switch off');
	}

	pg_assert_true(waf_signature_applies(array('class' => 'good', 'token' => 'chatgpt-user'), 'ChatGPT-User/1.0', $agent, $on), 'its own name');
	pg_assert_true(waf_signature_applies(array('class' => 'good', 'token' => 'chatgpt-user'), 'ChatGPT-User/1.0', $agent, array('waf_allow_ai_fetchers' => 0) + $on), 'its own name typed into Allowed Bots');
	pg_assert_false(waf_signature_applies(array('class' => 'good', 'token' => 'claude-user'), 'Claude-User/1.0', $agent, $on), 'another operator\'s name');
	pg_assert_false(waf_signature_applies(array('class' => 'good', 'token' => 'googlebot'), 'Googlebot/2.1', array('token' => '') + $agent, $on), 'a search engine\'s name');

	foreach (array('attack', 'bad', 'training') as $class) {
		pg_assert_false(waf_signature_applies(array('class' => $class, 'token' => 'gptbot'), 'GPTBot/1.2', $agent, $on), $class);
	}

	pg_assert_false(waf_signature_applies(array('class' => 'human', 'token' => ''), 'Mozilla/5.0', $agent, array('waf_verify_bots' => 0) + $on), 'bot verification off');
	pg_assert_false(waf_signature_applies(array('class' => 'generic', 'token' => 'curl/'), 'curl/8.0 MyFetcher', $agent, array('waf_blocked_agents' => 'myfetcher') + $on), 'a name the operator blocked by hand');
}

// The directory as it is kept: Ed25519 signing keys only, each under its kid
// and its thumbprint, never the published test key.
function test_waf_signature_keys_from_a_directory()
{
	$x = waf_wba_test_b64url(str_repeat("\x07", 32));
	$good = array('kty' => 'OKP', 'crv' => 'Ed25519', 'x' => $x, 'kid' => 'mhxuPw', 'alg' => 'EdDSA', 'use' => 'sig', 'nbf' => 10, 'exp' => 20);
	$bad = array(
		array('crv' => 'X25519') + $good,
		array('kty' => 'RSA') + $good,
		array('use' => 'enc') + $good,
		array('alg' => 'RS256') + $good,
		array('x' => 'AAAA') + $good,
		array('x' => array('a')) + $good,
		array('exp' => 'soon') + $good,
		array('x' => 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs') + $good,
		'text',
	);
	$keys = pg_waf_signature_keys(json_encode(array('keys' => array_merge($bad, array($good)))));

	pg_assert_same(1, count($keys));
	pg_assert_same(array('x' => $x, 'kid' => 'mhxuPw', 'thumb' => waf_wba_test_b64url(hash('sha256', '{"crv":"Ed25519","kty":"OKP","x":"' . $x . '"}', true)), 'nbf' => 10, 'exp' => 20), $keys[0]);

	foreach (array('', 'text', '[]', '{"keys":[]}', '{"keys":"x"}', json_encode(array('keys' => $bad)), json_encode(array('keys' => array_fill(0, 65, $good)))) as $body) {
		pg_assert_same(array(), pg_waf_signature_keys($body), 'no keys, so the stored ones stay: ' . substr($body, 0, 20));
	}

	// The thumbprint the draft gives for the RFC's test key.
	pg_assert_same('poqkLGiymh_W0uP6PZFw-dvez3QJT5SolqXBCW38r0U', pg_waf_signature_thumbprint('JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs'));
}

// The log's line in the panel's words; any other row keeps what was matched.
function test_waf_signature_log_line()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/waf_log_list.php');

	$line = pg_waf_log_matched_text(array('rule_id' => 'bot-signature', 'target' => 'ChatGPT', 'matched' => 'x'));
	pg_assert_contains('ChatGPT', $line);
	pg_assert_true($line !== 'x', 'written for the reader');
	pg_assert_same('sqlmap/1.0', pg_waf_log_matched_text(array('rule_id' => 'ua-sqlmap', 'target' => 'USER_AGENT', 'matched' => 'sqlmap/1.0')));
}

// How the verdict is wired in: a request without the header takes the path it
// took, nothing is fetched and no address is given the verdict.
function test_waf_signature_wiring()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/waf.php');
	$cut = function ($name) use ($source) {
		$start = strpos($source, "\nfunction " . $name . '(');
		pg_assert_true($start !== false, $name . '() is there');

		return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	};
	$handle = $cut('waf_handle_bot');

	pg_assert_same(1, substr_count($handle, "\$signed = isset(\$_SERVER['HTTP_SIGNATURE_AGENT']);"), 'one isset');
	pg_assert_contains("if (\$bot['class'] === 'human' && !\$signed) {", $handle, 'a person without the header leaves first');
	pg_assert_contains("if (\$signed && !\$legacy_only && waf_handle_bot_signature(\$bot, \$agent)) {", $handle, 'nothing else is asked without it');

	$at = strpos($handle, 'waf_handle_bot_signature(');
	pg_assert_true(strpos($handle, "=== 'training'") < $at, 'after the training crawlers');
	pg_assert_true(strpos($handle, "=== 'attack'") < $at, 'after the attack tools');
	pg_assert_true(strpos($handle, 'waf_is_api_request() && !waf_is_site_api_request()') < $at, 'after the credential checked endpoints');

	// A signature that does not fit is a line in the log and nothing else: the
	// address check and the plain visitor go on as without the header.
	$signature = $cut('waf_handle_bot_signature');
	$verified = strpos($signature, "if (\$answer['verdict'] !== 'verified') {");
	pg_assert_true($verified !== false, 'only verified is acted on');
	pg_assert_true($verified < strpos($signature, "define('IS_BOT'"), 'an unfitting signature marks no bot');

	foreach (array('waf_handle_bot_signature', 'waf_signature_unfit_log') as $name) {
		pg_assert_false(strpos($cut($name), 'waf_register_offence('), $name . ' registers no offence');
		pg_assert_false(strpos($cut($name), 'waf_deny('), $name . ' refuses nobody');
	}

	$log = $cut('waf_signature_unfit_log');
	pg_assert_contains("waf_log_event('log', 'bot-signature', 'system', 0,", $log, 'recorded without points');
	pg_assert_contains('- 3600)', $log, 'once an hour');
	pg_assert_contains("waf_last_rule(\$rule);", $log, 'the request does not read as one the firewall refused');

	foreach (array('waf_handle_bot_signature', 'waf_signature_verdict', 'waf_signature_directory') as $name) {
		pg_assert_false(strpos($cut($name), 'waf_ip_reputation'), $name . ' gives no address the verdict');
		pg_assert_false(strpos($cut($name), 'curl'), $name . ' fetches nothing');
	}

	pg_assert_contains("waf_bot_verified() && (waf_signed_agent() === '')", $cut('waf_country_request_exempt'), 'the country rule holds for a signed agent');
}
