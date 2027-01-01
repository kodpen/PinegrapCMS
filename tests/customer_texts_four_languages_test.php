<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Wordings a customer acts by, read on the page that shows them: a text may
 * be right by itself and say something else beside its neighbour.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');

function test_customer_texts_yes_cancel_does_not_read_as_leave_it()
{
	// Under "Abonnement kündigen" and "Buchung stornieren", "abbrechen" closes
	// the question and cancels nothing.
	pg_assert_same('Ja, stornieren', pg_test_language_map('de')['Yes, cancel']);
}

function test_customer_texts_total_left_after_a_refund_is_no_net_price()
{
	// It is the total less what went back, and stands beside the tax: "HT",
	// "Netto" and the like say a price without tax.
	foreach (array('tr' => '~\bnet\b~iu', 'de' => '~netto~iu', 'es' => '~\bneto\b~iu', 'fr' => '~\bHT\b|\bnet\b~u') as $code => $net) {
		$text = pg_test_language_map($code)['Net Total'];

		pg_assert_false((bool) preg_match($net, $text), $code . ': ' . $text);
	}
}

function test_customer_texts_a_proof_approved_by_the_shop_says_on_whose_behalf()
{
	// "für Sie freigegeben" says that the proof may now be looked at.
	$map = pg_test_language_map('de');

	foreach (array('The shop approved it for you on {var:1}', 'Your proof was approved for you: order #{var:1}', 'Your proof was approved for you',
		'We approved the proof of {var:1} from order #{var:2} for you and start making it.') as $key) {
		pg_assert_contains('in Ihrem Namen', $map[$key]);
	}
}

function test_customer_texts_french_skip_is_undone_not_resumed()
{
	$map = pg_test_language_map('fr');

	// "Reprendre" is the button that resumes a paused subscription; the one
	// that takes a skip back is "Annuler le saut".
	pg_assert_contains('annuler', $map['It can be taken back until the day before.']);
	pg_assert_contains('jusqu’au {var:1}', $map['Open until {var:1}']);
}

function test_customer_texts_subscription_calls_its_charge_and_its_skip_one_thing()
{
	// The label names the charge; the sentences beside it, the answer after a
	// button and the e-mail about a change have to name the same.
	$keys = array(
		'Next charge', 'Next charge:', 'Next charge if resumed', 'Next charge: {var:1}', 'Amount of each charge: {var:1}',
		'No further charges will be made and the subscription ends.',
		'No further charges will be made. The subscription runs until the end of the period already paid.',
		'Your subscription has been cancelled. No further charges will be made.',
		'Nothing is charged or sent on {var:1}. The next charge is on {var:2}.',
		'Your next delivery is skipped. The date of the next charge is shown with the subscription.',
		'The skip is taken back. The date of the next charge is shown with the subscription.',
		'The skipped delivery is made after all: the next charge is on {var:1}, not on {var:2}.',
		'One delivery is already skipped. The next one can be skipped after the next charge; for a longer break the subscription can be paused.',
		'The next delivery cannot be skipped any more: its charge day has come.',
		'The subscription cannot be changed today: its charge day has come. It can be changed again after the charge.',
		'The amount or the next charge has changed meanwhile. Please look at it again before you save.',
		'My Account named {var:1} as the next charge until now.',
	);
	$others = array('tr' => '~tahsilat|çekim~iu', 'de' => '~überspr~iu', 'es' => '~\bcargos?\b~iu', 'fr' => '~débit|ignor~iu');

	foreach ($others as $code => $other) {
		foreach ($keys as $key) {
			$text = pg_test_language_map($code)[$key];

			pg_assert_false((bool) preg_match($other, $text), $code . ': ' . $text);
		}
	}
}

function test_customer_texts_booking_calls_its_deposit_one_thing()
{
	// The row of the booking's page and the sentence under it. The plain word
	// is a car's down payment in the packs, and in Spanish money that is given
	// back.
	$words = array('tr' => 'kapora', 'de' => 'anzahlung', 'es' => 'anticipo', 'fr' => 'acompte');

	foreach ($words as $code => $word) {
		$map = pg_test_language_map($code);

		pg_assert_same($word, mb_strtolower((string) ($map['Deposit (of a booking)'] ?? ''), 'UTF-8'));

		foreach (array('The deposit you paid is not refunded automatically. Please contact us about it.', 'Deposit paid', 'Deposit not paid', 'Deposit awaiting refund', 'Deposit refunded') as $key) {
			pg_assert_contains($word, mb_strtolower($map[$key], 'UTF-8'));
		}
	}

	foreach (array('booking_manage.php', 'edit_booking.php', 'includes/settings/bookings.php') as $file) {
		pg_assert_contains("lang(array('string' => 'Deposit (of a booking)', 'if_known' => true)) ?? lang('Deposit')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	}
}
