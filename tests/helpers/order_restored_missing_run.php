<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads what a restored order's e-mail says is missing
 * (includes/fn/order_restored_missing.php) for a few stories, with stand-ins
 * for what reads the order. Prints them as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_state_mails_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderRestoredMissing;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function pg_tr_data_text($text) { return 'tr:' . $text; }
function pg_calendar_event_reserved($event_id, $date) { return array('name' => 'Harvest', 'date_and_time_range' => '3 May 10:00 &ndash; 12:00'); }
function pg_booking_deposit_of_order($order_id) { return $GLOBALS['booking']; }
function pg_booking_deposit_name($facts) { return $facts['service'] . ' · ' . $facts['when']; }
function pg_order_subscriptions_stopped_count($order_id) { return $GLOBALS['stopped']; }
function pg_order_subscriptions_not_restarted_text($count) { return $count ? $count . ' not started again' : ''; }

$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_restored_missing.php');
eval('namespace PgOrderRestoredMissing; ?>' . preg_replace('/^\s*require_once\(.*\);\s*$/m', '', $source));

$lamp = array('name' => 'Lamp', 'label' => 'Lamp (Depot)', 'asked' => 3, 'had' => 1);
$places = array('event_id' => 4, 'date' => 0, 'label' => 'Harvest', 'asked' => 4, 'free' => 1);
$cancelled = array('state' => 'cancelled', 'service' => 'Fitting', 'when' => '3 May');

// Name => what the restore found, the booking, the subscriptions stopped.
$stories = array(
	'nothing found' => array(array(), null, 0),
	'all there'     => array(array('stock' => array(array('had' => 3) + $lamp), 'places' => array(array('free' => 9) + $places)), array('state' => 'confirmed') + $cancelled, 0),
	'stock'         => array(array('stock' => array($lamp)), null, 0),
	'places'        => array(array('places' => array($places)), null, 0),
	'booking'       => array(array(), $cancelled, 0),
	'subscription'  => array(array(), null, 1),
	'all'           => array(array('stock' => array($lamp), 'places' => array($places)), $cancelled, 1),
);
$result = array();

foreach ($stories as $name => $story) {
	list($found, $booking, $stopped) = $story;
	$result[$name] = pg_order_restored_missing(7, $found);
}

echo '@@RESULT@@' . json_encode($result);
