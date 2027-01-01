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
