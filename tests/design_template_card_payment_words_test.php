<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no text shipped for a site's pages (design templates, block
 * families, starter layouts, legal sample texts) says where card details are
 * kept or who processes a card payment: such a sentence would only be true
 * on some shops.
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
