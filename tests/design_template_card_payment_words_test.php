<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no text shipped for a site's pages (design templates, block
 * families, starter layouts, legal sample texts) says where card details are
 * kept or who processes a card payment, and that no page of a design
 * template names a payment method (in words or as an icon) as one the shop or
 * the business takes: both would only be true on some shops.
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

// Whether $text promises how card details are kept or who processes the card.
function _test_card_words_promise($text)
{
	if (!preg_match('/\b(cards?|payments?)\b/i', $text)) return false;
	return (bool)preg_match('/\bencrypt|\b(never|not) (see|sees|seen|keep|kept|store|stored|save|saved)\b|\b(processed|handled|taken) by\b|\bpayment (provider|processor|company|gateway)\b/i', $text);
}

// The translated texts written in a PHP or JavaScript source.
function _test_card_words_texts($source)
{
	preg_match_all('/\b(?:lang|_sdT)\(\s*(?:array\(\s*\'string\'\s*=>\s*)?\'((?:[^\'\\\\]|\\\\.)*)\'/s', $source, $found);
	return array_map('stripslashes', $found[1]);
}

function test_card_payment_words_rule()
{
	foreach (array(
		'Card details are encrypted and never stored by us.',
		'Card details are encrypted by the payment provider and never stored by us.',
		'Pay by card or bank transfer. Card payments are processed by the payment provider; we never see or keep your card details.',
		'We do not keep your card number.',
	) as $text) {
		pg_assert_true(_test_card_words_promise($text), 'refused: ' . $text);
	}
	foreach (array(
		'The checkout lists every way you can pay before you place your order.',
		'We accept cards, PayPal and bank transfer.',
		'We never sell or share the details of our donors',
	) as $text) {
		pg_assert_false(_test_card_words_promise($text), 'allowed: ' . $text);
	}
}

function test_card_payment_words_of_shipped_pages()
{
	$root = PG_FUNCTIONS_DIR;
	$files = array_merge(
		glob($root . '/includes/design_templates/*.php'),
		glob($root . '/includes/design_templates/*/*.php'),
		glob($root . '/includes/fn/widgets_starters*.php'),
		array_filter(glob($root . '/assets/js/style_designer_blocks*.js'), function ($file) {
			return substr($file, -7) !== '.min.js';
		})
	);
	$count = 0;
	$promises = array();
	foreach ($files as $file) {
		foreach (_test_card_words_texts((string)pg_test_read_source($file)) as $text) {
			$count++;
			if (_test_card_words_promise($text)) $promises[] = basename($file) . ': ' . $text;
		}
	}
	pg_assert_true($count > 5000, 'the texts were read: ' . $count);

	$legal = glob($root . '/includes/legal_documents/*.en.html');
	pg_assert_true(count($legal) > 0, 'the legal sample texts were read');
	foreach ($legal as $file) {
		foreach (preg_split('/(?<=[.;:])\s+|<[^>]+>/', (string)pg_test_read_source($file)) as $sentence) {
			if (_test_card_words_promise($sentence)) $promises[] = basename($file) . ': ' . $sentence;
		}
	}
	pg_assert_same(array(), $promises, 'no text makes the promise');
}

function test_card_payment_words_store_and_boutique()
{
	$sentence = "lang('The checkout lists every way you can pay before you place your order.')";
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	pg_assert_same(2, substr_count((string)pg_test_read_source($dir . 'pinegrap-store.php'), $sentence), 'Store: the benefits and the help page');
	pg_assert_same(1, substr_count((string)pg_test_read_source($dir . 'pinegrap-boutique.php'), $sentence), 'Boutique: the service notes');
}

// Whether $text tells the visitor of a method to pay with.
function _test_payment_method_named($text)
{
	return (bool)preg_match('/\b(paypal|apple pay|google pay|klarna|bank transfer|(pay|paid|give) (?:[\w ]+ )?by card|by (card|cash)\b|(in|or) cash\b|(take|accept)s? (cards?|cash)|(same|your) card is charged|charged to your card|with the same card|change your card|card you paid with)/i', $text);
}

// The texts of the template files that name a method and may: file => texts.
// Each is the page's own way to give or to ask (a form's answer, the box with
// the account number beside it), or a line of the template's tile.
function _test_payment_method_allowed()
{
	return array(
		'pinegrap-charity.php'          => array('gift amounts, a bank transfer box', 'gift amounts, bank transfer and pledges'),
		'pinegrap-charity/account.php'  => array('A bank transfer', 'Make a pledge by bank transfer'),
		'pinegrap-charity/donate.php'   => array('A bank transfer', 'Bank Transfer', 'Give by bank transfer', 'You can give by bank transfer below.', 'bank transfer, IBAN'),
		'pinegrap-charity/pages_public.php' => array('You can also give by bank transfer.'),
		'pinegrap-courses/assignments.php'  => array('Bank transfer'),
		'pinegrap-dealership/parts.php' => array('Cash or bank transfer', 'or cash: each figure explained.'),
		'pinegrap-dealership/pages_public.php' => array('or cash: how each way to pay works'),
		'pinegrap-gym.php'              => array('Unlimited renewed monthly by card'),
		'pinegrap-podcast.php'          => array('the Friend tier renewed monthly by card'),
		// Issue #20130
		'pinegrap-cafe.php'             => array('By bank transfer against an invoice'),
		'pinegrap-clinic.php'           => array('You can pay by card or cash at reception.'),
	);
}

function test_payment_method_named_rule()
{
	foreach (array(
		'We accept cards, PayPal and bank transfer.',
		'Cards, PayPal, Apple Pay, Google Pay and bank transfer',
		'Pay by card as for any order; the receipt comes by e-mail at once.',
		'No deposit is taken online. The stay is paid at the hotel, by card or in cash.',
		'We take cards, cash and bank transfer',
		'The plan paid by card each month and renewed for you.',
		'Your subscription renews by itself each month with the same card.',
		'Refunds to the card you paid with',
	) as $text) {
		pg_assert_true(_test_payment_method_named($text), 'named: ' . $text);
	}
	foreach (array(
		'The checkout lists every way you can pay before you place your order.',
		'Nothing is paid now: the stay is paid at the hotel.',
		'A gift card for anything in the shop, sent by e-mail with its code.',
		'Greeting cards, wrapping and small things for the desk.',
	) as $text) {
		pg_assert_false(_test_payment_method_named($text), 'not named: ' . $text);
	}
}

function test_payment_method_named_by_no_template()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/';
	$allowed = _test_payment_method_allowed();
	$named = array();
	foreach (array_merge(glob($dir . '*.php'), glob($dir . '*/*.php')) as $file) {
		$source = (string)pg_test_read_source($file);
		$name = substr(str_replace('\\', '/', $file), strlen(str_replace('\\', '/', $dir)));
		foreach (_test_card_words_texts($source) as $text) {
			// A search topic: the words a visitor may type, not a sentence.
			if (!_test_payment_method_named($text) || preg_match('/^[a-z][^.:]*(, [^.:]+)+$/', $text)) continue;
			foreach (isset($allowed[$name]) ? $allowed[$name] : array() as $part) {
				if (strpos($text, $part) !== false) continue 2;
			}
			$named[] = $name . ': ' . $text;
		}
		if (preg_match('/\bbi-paypal\b/', $source)) $named[] = $name . ': bi-paypal';
	}
	pg_assert_same(array(), $named, 'no page names a way to pay');
}

function test_payment_method_marks_in_no_footer()
{
	foreach (array('boutique', 'bookshop', 'store') as $id) {
		$tpl = _pg_tpl_builtin_load(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $id . '.php');
		$footer = json_encode($tpl['shared']['footer']['tree'], JSON_UNESCAPED_UNICODE);
		pg_assert_contains('{{year}}', $footer, $id . ': the footer was read');
		pg_assert_same(0, preg_match('/bi-(credit-card|paypal|apple|google|bank|cash|wallet|shield)/', $footer), $id . ': no mark');
		pg_assert_same(0, preg_match('/payment/i', $footer), $id . ': no word, for a screen reader either');
	}
}
