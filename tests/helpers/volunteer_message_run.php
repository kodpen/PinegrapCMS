<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends a volunteer's call (pg_volunteer_send()) and asks whom a shift's
 * call would reach (pg_volunteer_shift_call_ids()) on sites set up in
 * different ways: the SMS module is the site's own up to its queue, an
 * in-memory SQLite table, and WhatsApp and the mail queue are stood in for.
 * A process of its own, because the test runner has the real db_q() and
 * email(). Prints one JSON object the tests of
 * tests/volunteer_message_reach_test.php read.
 * Usage: php volunteer_message_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// A notice of a newer PHP must not stand before the JSON.
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ORGANIZATION_NAME', 'Kodpen');
define('EMAIL_ADDRESS', 'site@example.com');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE sms_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at, send_after, expires_at, status, kind, recipient, body, reference UNIQUE)');

$site = array();
$sent = array();

function db_q($sql, $params = array())
{
	global $pdo, $sent;

	$query = $pdo->prepare($sql);
	$query->execute(array_values($params));

	if (strpos($sql, 'INSERT INTO sms_outbox') === 0) {
		$sent[] = 'sms';
	}

	return $query;
}
function test_insert_id() { return $GLOBALS['pdo']->lastInsertId(); }
function db_value($sql) { return ''; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_site_lang(callable $build, $own = false) { return $build(); }
function pg_schema_has($table, $column = '') { return true; }
function pg_encryption_key_own() { return 'key'; }
function validate_email_address($address) { return strpos((string) $address, '@') !== false; }
function get_absolute_time($properties) { return date('Y-m-d H:i', $properties['timestamp']); }
function pg_waiting_text($value, $length) { return mb_substr(trim((string) $value), 0, $length); }
function pg_form_output_time($time) { return substr((string) $time, 0, 5); }
function pg_booking_hours_clean($hours) { return (array) $hours; }

// The one SMS account of the site, when it has one.
function pg_connect_app($key)
{
	if ($key !== 'sms_' . $GLOBALS['site']['provider']) {
		return null;
	}

	return array('client_id' => 'user', 'client_secret' => 'secret', 'secret_stored' => true, 'enabled' => $GLOBALS['site']['enabled'], 'options' => array('sender' => 'SENDER'));
}
function pg_whatsapp_message_queue($event, $to, $values, $reference)
{
	if ($GLOBALS['site']['whatsapp']) {
		$GLOBALS['sent'][] = 'whatsapp';
	}

	return $GLOBALS['site']['whatsapp'];
}
function pg_whatsapp_messages_refusal(array $events, $no_template)
{
	return $GLOBALS['site']['whatsapp'] ? '' : $no_template;
}
function email($properties)
{
	$GLOBALS['sent'][] = 'email';

	return true;
}

// The SMS module as it is, but for the one answer asked of mysqli.
eval('?>' . str_replace('mysqli_insert_id(db::$con)', 'test_insert_id()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sms.php')));
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_programmes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_shifts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_messages.php');

/**
 * One volunteer's call on one site.
 *
 * @param array $on_site  provider, enabled, whatsapp (whether it takes a message)
 * @param array $channels the programme's call channels
 * @param array $person   call_channel, mobile_phone, email_address
 * @return array by (the answer), sent (the roads it went by), asked (whether
 *               the shift's call counts and asks the volunteer)
 */
function test_call($on_site, $channels, $person)
{
	global $site, $sent;
	static $id = 0;

	$id++;
	$site = $on_site + array('provider' => '', 'enabled' => true, 'whatsapp' => false);
	$sent = array();
	$programme = array('name' => 'Food bank', 'state' => 'open', 'texts' => array(), 'roles' => array('r1' => array('name' => 'Driver')), 'call_days' => 3, 'call_channels' => $channels);
	$shift = array('id' => 7, 'start' => '2026-12-03 09:00:00', 'end' => '2026-12-03 12:00:00', 'place' => '', 'roles' => array('r1' => 3), 'filled' => array(), 'signups' => array());
	$person += array('id' => $id, 'first_name' => 'Ann', 'email_address' => '', 'mobile_phone' => '', 'call_channel' => 'sms', 'home_country' => 'TR', 'business_country' => '',
		'state' => 'active', 'skills' => array(), 'trainings' => array(), 'documents' => array(), 'hours' => array(), 'shifts' => array(), 'calls' => true, 'called' => false);
	$asked = pg_volunteer_shift_call_ids($programme, $shift, array($id => $person), '2026-12-01 10:00:00');
	$by = pg_volunteer_send($programme, $shift, $person, 'call', $channels, pg_volunteer_sms_provider($channels));

	return array('by' => $by, 'sent' => $sent, 'asked' => ($asked === array($id)));
}

$all = array('email', 'sms', 'whatsapp');
$two = array('email', 'sms');
$home = array('mobile_phone' => '+905321234567', 'email_address' => 'ann@example.com');
$abroad = array('mobile_phone' => '+4915112345678', 'email_address' => 'ann@example.com');
$netgsm = array('provider' => 'netgsm');

echo json_encode(array(
	'texted'                => test_call($netgsm, $two, $home),
	'refused'               => test_call($netgsm, $two, $abroad),
	'refused_no_email'      => test_call($netgsm, $two, array('email_address' => '') + $abroad),
	'refused_sms_only'      => test_call($netgsm, array('sms'), $abroad),
	'abroad_other_provider' => test_call(array('provider' => 'twilio'), $two, $abroad),
	'no_provider'           => test_call(array(), $two, $home),
	'switched_off'          => test_call(array('enabled' => false) + $netgsm, $two, $home),
	'no_provider_no_email'  => test_call(array(), $two, array('email_address' => '') + $home),
	'whatsapp'              => test_call($netgsm + array('whatsapp' => true), $all, array('call_channel' => 'whatsapp') + $abroad),
	'whatsapp_refused'      => test_call($netgsm, $all, array('call_channel' => 'whatsapp', 'email_address' => '') + $home),
	'refused_to_whatsapp'   => test_call($netgsm + array('whatsapp' => true), $all, array('email_address' => '') + $abroad),
	'whatsapp_alone'        => test_call(array(), array('whatsapp'), $home),
));
