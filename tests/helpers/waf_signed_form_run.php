<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the firewall's scan (waf_scan_request()) over posts to a script, the
 * SMS account answered by a stand-in instead of the database, and prints
 * each one's score and targets as JSON after @@RESULT@@. The function that
 * checks the signature is loaded by waf.php itself, as on a site.
 *
 * Not a test file: tests/waf_signed_form_test.php runs it as a process of
 * its own, one per script name, because waf_script_name() is read once a
 * request and other tests load the real pg_sms_app().
 *
 * Usage: php waf_signed_form_run.php <script name>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

// The account a site would have stored: a made-up token.
function pg_sms_app($provider)
{
	return $GLOBALS['app'];
}

$_SERVER['SCRIPT_NAME'] = '/pinegrap/' . $argv[1];
$_SERVER['REQUEST_URI'] = '/pinegrap/' . $argv[1] . '?provider=twilio';
$_SERVER['HTTP_USER_AGENT'] = 'TwilioProxy/1.1';
unset($_SERVER['CONTENT_LENGTH']);

require_once(PG_FUNCTIONS_DIR . '/waf.php');

const WAF_SIGNED_FORM_TOKEN = 'made-up-token-of-this-test';

function waf_signed_form_run_sign($fields, $token = WAF_SIGNED_FORM_TOKEN)
{
	ksort($fields, SORT_STRING);
	$data = 'https://shop.example/pinegrap/sms_webhook.php?provider=twilio';

	foreach ($fields as $name => $value) {
		$data .= $name . (is_array($value) ? '' : $value);
	}

	return base64_encode(hash_hmac('sha1', $data, $token, true));
}

$words = array('MessageSid' => 'SM0123456789abcdef', 'From' => '+905320000000', 'Body' => 'The page shows <script>alert(1)</script>; rm -rf / why?');
$good = waf_signed_form_run_sign($words);
$list = array('Body' => array('<script>alert(1)</script>')) + $words;
$on = array('enabled' => true, 'password' => WAF_SIGNED_FORM_TOKEN);
$twilio = array('provider' => 'twilio');

// name => fields, signature header (null: none), query, account, more $_SERVER
$cases = array(
	'signed'           => array($words, $good, $twilio, $on, array()),
	'no signature'     => array($words, null, $twilio, $on, array()),
	'empty signature'  => array($words, '', $twilio, $on, array()),
	'wrong signature'  => array($words, base64_encode(str_repeat('x', 20)), $twilio, $on, array()),
	'another token'    => array($words, waf_signed_form_run_sign($words, 'another'), $twilio, $on, array()),
	'changed field'    => array(array('From' => '+905320000001') + $words, $good, $twilio, $on, array()),
	'added field'      => array($words + array('Extra' => '1'), $good, $twilio, $on, array()),
	'a list'           => array($list, waf_signed_form_run_sign($list), $twilio, $on, array()),
	'another provider' => array($words, $good, array('provider' => 'netgsm'), $on, array()),
	'no provider'      => array($words, $good, array(), $on, array()),
	'switched off'     => array($words, $good, $twilio, array('enabled' => false) + $on, array()),
	'no token'         => array($words, waf_signed_form_run_sign($words, ''), $twilio, array('password' => '') + $on, array()),
	'too large'        => array($words, $good, $twilio, $on, array('CONTENT_LENGTH' => '65537')),
	'signed, query'    => array($words, $good, $twilio + array('x' => '<script>'), $on, array()),
	'signed, referrer' => array($words, $good, $twilio, $on, array('HTTP_REFERER' => 'https://x.example/<script>')),
);
$results = array();
$server = $_SERVER;

foreach ($cases as $name => $case) {
	list($_POST, $signature, $_GET, $app, $more) = $case;
	$_SERVER = $more + $server;

	if ($signature !== null) {
		$_SERVER['HTTP_X_TWILIO_SIGNATURE'] = $signature;
	}

	$scan = waf_scan_request();
	$results[$name] = array($scan['score'], array_values(array_unique(array_column($scan['hits'], 'target'))));
}

echo '@@RESULT@@' . json_encode($results);
