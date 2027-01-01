<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds the sentences of a restore (includes/fn/order_restore_said.php) for
 * a few stories, with stand-ins for what reads the order. Prints them as JSON
 * after @@RESULT@@. The modules are read into a namespace where the stand-ins
 * take the place of the readers.
 *
 * Not a test file: tests/order_restore_said_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderRestoreSaid;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

$story = array();

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ($text['vars'] as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_booking_deposit_of_order($order_id) { return $GLOBALS['story']['booking'] ?? null; }
function pg_booking_deposit_name($facts) { return $facts['service'] . ' · ' . $facts['when']; }
function pg_order_subscriptions_stopped_count($order_id) { return $GLOBALS['story']['subscriptions'] ?? 0; }
function pg_order_subscriptions_not_restarted_text($count) { return $count ? 'The subscription this order started is not started again.' : ''; }
function pg_preorder_restore_notice($over) { return ($over === '') ? '' : 'Over the limit: ' . $over; }
function pg_order_key_code_elsewhere_text($order_id) { return $GLOBALS['story']['key_code'] ?? ''; }
function pg_withdrawal_restored_text($order_id) { return $GLOBALS['story']['withdrawal'] ?? ''; }
function pg_order_state_restored_unsent($order_id) { return !empty($GLOBALS['story']['unsent']); }
function pg_booking_agenda_user_scope($user) { return $user; }
function pg_booking_agenda_scope_allows($scope, $staff_id) { return $scope['staff_id'] === $staff_id; }

$places = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
$start = strpos($places, 'function pg_order_view_restore_places_text(');
eval('namespace PgOrderRestoreSaid; ' . substr($places, $start, strpos($places, "\n}\n", $start) + 3 - $start));

foreach (array('order_restore_erp', 'order_cancelled_before', 'order_restore_said') as $module) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	eval('namespace PgOrderRestoreSaid; ?>' . preg_replace('/^\s*require_once\(.*\);\s*$/m', '', $source));
}

$lamp = array('label' => 'Lamp', 'asked' => 3, 'had' => 1, 'closed' => '');
$short = array('stock' => array($lamp));
$booking = array('booking' => array('id' => 9, 'staff_id' => 2, 'state' => 'cancelled', 'service' => 'Fitting', 'when' => '3 May'));
$everything = $short + array('places' => array(array('event_id' => 3, 'label' => 'Harvest', 'asked' => 4, 'free' => 2)), 'preorder_over' => 'Map × 1');
$all = $booking + array('subscriptions' => 1, 'key_code' => 'Key code.', 'withdrawal' => 'Withdrawal.', 'unsent' => true);

// Name => the order's facts, what the restore found, the answer, the reader.
$stories = array(
	'none'         => array(array(), array()),
	'stock enough' => array(array(), array('stock' => array(array('had' => 3) + $lamp))),
	'stock short'  => array(array(), $short),
	'booking'      => array($booking, array()),
	'subscription' => array(array('subscriptions' => 1), array()),
	'all'          => array($all, $everything),
	'erp'          => array(array(), array('erp' => array('paid_back' => '15.00 USD', 'returned' => true))),
	'before'       => array(array(), array('before' => array('old' => true, 'access' => true))),
	'before, cards' => array(array(), array('before' => array('old' => true, 'access' => false, 'cards' => 2))),
	'before, none' => array(array(), array('before' => array('old' => true, 'access' => false))),
	'two events'   => array(array(), array('places' => array(array('event_id' => 3, 'label' => 'Harvest', 'asked' => 4, 'free' => 2), array('event_id' => 5, 'label' => 'Walk', 'asked' => 1, 'free' => 0)))),
	'question'     => array($all, $everything, false),
	'opens'        => array($booking, array(), true, array('staff_id' => 2)),
	'opens not'    => array($booking, array(), true, array('staff_id' => 5)),
);
$result = array();

foreach ($stories as $name => $one) {
	$story = $one[0];
	$result[$name] = pg_order_restore_sentences(7, $one[1], $one[2] ?? true, $one[3] ?? null);
}

echo '@@RESULT@@' . json_encode($result);
