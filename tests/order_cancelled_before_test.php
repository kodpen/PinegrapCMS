<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The restore of an order that was cancelled before the site's update to
 * 2026.11.0 (includes/fn/order_cancelled_before.php). The older release took
 * no access and no membership days back, so a restore after the update gave a
 * month bought once a second time, and the gift cards it had ended stayed so
 * without a word.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancelled_before.php');

// The update ran at 1000; the audit trail began with it.
function test_order_cancelled_before_by_the_time_of_the_update()
{
	pg_assert_true(pg_order_cancelled_before_is(900, '1000', 1200), 'cancelled, then updated');
	pg_assert_true(pg_order_cancelled_before_is(900, '1000', 0), 'nothing written to the trail yet');
	pg_assert_true(pg_order_cancelled_before_is(null, '1000', 1200), 'the full refund of the older release wrote no time');
	pg_assert_same(false, pg_order_cancelled_before_is(1000, '1000', 1200), 'in the second of the update');
	pg_assert_same(false, pg_order_cancelled_before_is(1100, '1000', 1200), 'after it');
	pg_assert_same(false, pg_order_cancelled_before_is(900, '1000', 800), 'a test version of this release cancelled it: the trail was there already');
	pg_assert_same(false, pg_order_cancelled_before_is(900, '', 1200), 'the time of the update is not kept: as every order');
}

// The access is given again only for a cancellation that took it.
function test_order_cancelled_before_access_is_not_given_twice()
{
	$code = implode('', array_map('pg_test_source_text', pg_test_source_tokens(pg_test_function_source('pg_order_restore_cancelled_locked'))));
	$gate = strpos($code, "if (empty(\$found['before']['old'])) {");

	pg_assert_true($gate !== false, 'the restore asks when the order was cancelled');

	$block = substr($code, $gate, strpos($code, "\n    }", $gate) - $gate);

	pg_assert_contains('pg_order_folder_access_restored($cancelled_order)', $block, 'the folder access');
	pg_assert_contains('pg_order_membership_give_again($order_id)', $block, 'the membership days');
	pg_assert_same(1, substr_count($code, 'pg_order_folder_access_restored('), 'nowhere else');
	pg_assert_same(1, substr_count($code, 'pg_order_membership_give_again('), 'nowhere else');
}

// Staff read why nothing is given, before the restore and after it.
function test_order_cancelled_before_access_is_said()
{
	pg_assert_same('', pg_order_cancelled_before_access_text(array()), 'nothing read: nothing said');
	pg_assert_same('', pg_order_cancelled_before_access_text(array('old' => true, 'access' => false)), 'it sold no access');
	pg_assert_contains('not given a second time', pg_order_cancelled_before_access_text(array('old' => true, 'access' => true)));
}

// The cards that still have the end the cancellation gave them.
function test_order_cancelled_before_cards()
{
	$at = strtotime('2026-12-20 15:00');
	$line = 'This gift card was automatically expired because the associated order was cancelled.';
	$card = array('expiration_date' => '2026-12-19', 'notes' => $line);
	$count = function (array $cards) use ($at, $line) {
		return pg_order_cancelled_before_cards_count($cards, $at, array($line, 'Bu kart sona erdi.'));
	};

	pg_assert_same(2, $count(array($card, array('notes' => "Given at the fair\r\n" . $line) + $card)), 'under a line of its own too');
	pg_assert_same(1, $count(array(array('notes' => 'Bu kart sona erdi.') + $card)), 'the line in another language');
	pg_assert_same(0, $count(array(array('expiration_date' => '2027-06-30') + $card, array('expiration_date' => '0000-00-00') + $card)), 'somebody set another day');
	pg_assert_same(0, $count(array(array('notes' => '') + $card, array('notes' => 'Customer called') + $card)), 'it ended that day by itself');
	pg_assert_same(0, pg_order_cancelled_before_cards_count(array($card), 0, array($line)), 'no time of the cancellation');
	pg_assert_true(in_array($line, pg_order_cancelled_before_card_notes(), true), 'the line as the older release wrote it');

	pg_assert_same('', pg_order_cancelled_before_cards_text(array()));
	pg_assert_contains('The gift card this order sold stays expired', pg_order_cancelled_before_cards_text(array('cards' => 1)));
	pg_assert_contains('The 3 gift cards', pg_order_cancelled_before_cards_text(array('cards' => 3)));
}
