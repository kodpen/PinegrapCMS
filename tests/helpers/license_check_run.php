<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs license_check() once on a licence state given as JSON and prints the
 * card and the session it leaves as JSON after @@RESULT@@. The Kodpen API's
 * address is set to one no call is made to, so the check gets no answer and
 * nothing leaves the machine.
 *
 * Arguments: the subscription key, the state (`ends`: the end date in days
 * from today, `age`: seconds since the last check, `quota`: the kept Pinegrap
 * AI counter, the rest as the session
 * holds it).
 *
 * Not a test file: tests/license_kept_test.php runs it as a process of its
 * own, because license_check() asks the server once a process.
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

define('PG_VENDOR_API_URL', 'no address');
define('SUBSCRIPTION_KEY', (string) $argv[1]);
define('DATE_FORMAT', 'day_month');
define('TIME_FORMAT', 'twenty_four_hours');

require_once(dirname(dirname(__DIR__)) . '/pinegrap/functions.php');

$state = json_decode((string) $argv[2], true);

// The card's token counter, set so that the database is not read: none, or
// the one of the state's `quota`.
pg_ai_quota_kept($state['quota'] ?? null);
$ends = new DateTime('today');
$ends->modify((int) $state['ends'] . ' days');
$state['expiration_date_formatted'] = $ends;
$state['last_check'] = time() - (int) $state['age'];
unset($state['ends'], $state['age'], $state['quota']);

$user = array('role' => 1);
$_SESSION = array('software' => array('settings' => array('license' => $state)));

$started = time();
$bar = license_check(array('output' => 'bar'));
$badge = license_check(array('output' => 'badge'));
$campaign = license_check(array('output' => 'campaign'));
$after = $_SESSION['software']['settings']['license'];

echo '@@RESULT@@' . json_encode(array(
	'bar' => $bar,
	'badge' => $badge,
	'campaign' => $campaign,
	'asked' => ((int) $after['last_check'] >= $started),
	'state' => $after,
));
