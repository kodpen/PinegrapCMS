<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends a walk-in queue number's notices (pg_waiting_notify()) on sites set
 * up in different ways: the claim runs on an in-memory SQLite copy of the
 * numbers, the SMS module is the site's own up to its queue, and WhatsApp
 * and the mail queue are stood in for. A process of its own, because the
 * test runner has the real db_q() and email(). Prints one JSON object the
 * tests of tests/walk_in_queue_notice_roads_test.php read.
 * Usage: php walk_in_queue_notice_run.php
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

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE waiting_tickets (id INTEGER PRIMARY KEY, notices INTEGER)');
$pdo->exec('CREATE TABLE sms_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at, send_after, expires_at, status, kind, recipient, body, reference UNIQUE)');

$affected = 0;
$site = array();
$sent = array();

function db_q($sql, $params = array())
{
	global $pdo, $affected, $sent;

	$query = $pdo->prepare($sql);
	$query->execute(array_values($params));
	$affected = $query->rowCount();

	if (strpos($sql, 'INSERT INTO sms_outbox') === 0) {
		$sent[] = array('road' => 'sms', 'to' => $params[4]);
	}

	return $query;
}
function test_affected_rows() { return $GLOBALS['affected']; }
function test_insert_id() { return $GLOBALS['pdo']->lastInsertId(); }
function db_value($sql) { return ''; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_site_lang(callable $build, $own = false) { return $build(); }
function pg_schema_has($table, $column = '') { return true; }
function pg_booking_key() { return 'key'; }
function pg_waiting_page_url() { return 'https://example.com/queue'; }

// The one SMS account of the site, when it has one.
function pg_connect_app($key)
{
	if ($key !== 'sms_' . $GLOBALS['site']['provider']) {
		return null;
	}

	return array('client_id' => 'user', 'client_secret' => 'secret', 'secret_stored' => true, 'enabled' => true, 'options' => array('sender' => 'SENDER'));
}
function pg_whatsapp_message_queue($event, $to, $values, $reference)
{
	if ($GLOBALS['site']['whatsapp']) {
		$GLOBALS['sent'][] = array('road' => 'whatsapp', 'to' => $to);
	}

	return $GLOBALS['site']['whatsapp'];
}
function email($properties)
{
	$GLOBALS['sent'][] = array('road' => 'email', 'to' => $properties['to']);

	return true;
}

// The modules as they are, but for the two answers asked of mysqli and the
// address of the number page, which is read from the site's settings.
foreach (array('sms', 'walk_in_queue', 'walk_in_queue_places', 'walk_in_queue_tickets') as $module) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	eval('?>' . str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_insert_id(db::$con)', 'function pg_waiting_page_url('), array('test_affected_rows()', 'test_insert_id()', 'function test_unused_page_url('), $source));
}

/**
 * One number's notices on one site.
 *
 * @param array $on_site  provider and whatsapp (whether it takes a message)
 * @param array $switches the place's notice switches
 * @param array $given    phone, email
 * @param array $kinds    the notices sent, in order
 * @return array answers, sent, notices (the number's bits after)
 */
function test_notices($on_site, $switches, $given, $kinds = array('taken'))
{
	global $pdo, $site, $sent;
	static $id = 0;

	$id++;
	$site = $on_site + array('provider' => '', 'whatsapp' => false);
	$sent = array();
	$pdo->exec('INSERT INTO waiting_tickets VALUES (' . $id . ', 0)');

	$settings = pg_waiting_place_settings(null);
	$settings['notices'] = $switches + array('sms' => 1, 'whatsapp' => 0, 'email' => 1) + $settings['notices'];
	$place = array('id' => 4, 'name' => 'Town hall', 'settings' => $settings);
	$ticket = $given + array('id' => $id, 'letter' => 'A', 'number' => 12, 'phone' => '', 'email' => '', 'joined_at' => 1700000000, 'called_at' => 1700000600);
	$answers = array();

	foreach ($kinds as $kind) {
		$answers[] = pg_waiting_notify($ticket, $place, $kind, array('desk' => 'Desk 2'));
	}

	return array(
		'answers' => $answers,
		'sent'    => $sent,
		'notices' => (int) $pdo->query('SELECT notices FROM waiting_tickets WHERE id = ' . $id)->fetchColumn(),
	);
}

$both = array('phone' => '905321234567', 'email' => 'a@example.com');
$abroad = array('phone' => '14155552671', 'email' => 'a@example.com');
$netgsm = array('provider' => 'netgsm');

echo json_encode(array(
	'no_provider'          => test_notices(array(), array(), $both),
	'no_provider_phone'    => test_notices(array(), array(), array('phone' => '905321234567')),
	'no_provider_no_email' => test_notices(array(), array('email' => 0), $both),
	'provider'             => test_notices($netgsm, array(), $both),
	'number_refused'       => test_notices($netgsm, array(), $abroad),
	'number_refused_alone' => test_notices($netgsm, array(), array('phone' => '14155552671')),
	'number_refused_no_email' => test_notices($netgsm, array('email' => 0), $abroad),
	'whatsapp'             => test_notices($netgsm + array('whatsapp' => true), array('whatsapp' => 1), $both),
	'whatsapp_refused'     => test_notices($netgsm, array('whatsapp' => 1), $both),
	'whatsapp_and_sms_refused' => test_notices(array(), array('whatsapp' => 1), $both),
	'whatsapp_switch_off'  => test_notices(array('whatsapp' => true), array(), $both),
	'phone_switches_off'   => test_notices($netgsm, array('sms' => 0), $both),
	'email_alone'          => test_notices($netgsm, array(), array('email' => 'a@example.com')),
	'asked_twice'          => test_notices(array(), array(), $both, array('taken', 'taken', 'called', 'called')),
));
