<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cart and special offer labels of an Express Order page's
 * settings row: a built-in text stored by the page's first view is worded in
 * the language of the page it is read on, the shop's own and an empty label
 * stay as stored (pg_express_order_labels()).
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
require_once(__DIR__ . '/helpers/php_run.php');

// The labels read on a page in the case's language, on a site whose source
// language is German and whose panel speaks Turkish.
function express_order_stored_labels_test_read(array $cases)
{
	return pg_test_php_run('$cases = ' . var_export($cases, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('SOFTWARE_LANGUAGE', 'tr');
$held = '';
function pg_software_languages() { return array('en' => '', 'de' => '', 'es' => '', 'fr' => '', 'tr' => ''); }
function pg_tr_suspend() { return false; }
function pg_tr_held_language() { return $GLOBALS['held']; }
function pg_tr_hold_language($code, $build) { $was = $GLOBALS['held']; $GLOBALS['held'] = $code; try { return $build(); } finally { $GLOBALS['held'] = $was; } }
function pg_tr_source_language() { return 'de'; }
function pg_tr_language() { return $GLOBALS['held']; }
function pg_tr_active() { return $GLOBALS['held'] !== ''; }
function pg_tr_text($text) { return pg_tr_active() ? ($GLOBALS['case'][2][$text] ?? $text) : $text; }
require $pg_dir . '/includes/fn/lang_files.php';
require $pg_dir . '/includes/fn/lang.php';
require $pg_dir . '/includes/fn/order_completion.php';
require $pg_dir . '/includes/fn/widgets_express_order.php';
$out = array();
foreach ($cases as $case) {
	$out[] = pg_tr_hold_language($case[0], function () use ($case) { return pg_express_order_labels($case[1]); });
}
echo json_encode($out);
PHP
	);
}

function express_order_stored_labels_test_row($cart, $offer)
{
	return array('shopping_cart_label' => $cart, 'special_offer_code_label' => $offer);
}

function test_express_order_stored_labels_follow_the_page()
{
	$words = array(
		'en' => express_order_stored_labels_test_row('cart', 'Special Offer Code'),
		'de' => express_order_stored_labels_test_row('Warenkorb', 'Sonderangebotscode'),
		'es' => express_order_stored_labels_test_row('carrito', 'Código de oferta especial'),
		'fr' => express_order_stored_labels_test_row('panier', 'Code promo'),
		'tr' => express_order_stored_labels_test_row('sepet', 'Özel Teklif Kodu'),
	);
	$cases = $expected = array();

	foreach ($words as $language => $word) {
		foreach ($words as $stored) {
			$cases[] = array($language, $stored, array());
			$expected[] = $word;
		}
	}

	// No translated page: the language lang() speaks, as in the sentence around the label.
	$cases[] = array('', $words['en'], array());
	$expected[] = $words['tr'];

	// The site's own translation of the text, also in a language the software has no texts for.
	$cases[] = array('it', $words['en'], array('Warenkorb' => 'carrello', 'Sonderangebotscode' => 'Codice sconto'));
	$expected[] = express_order_stored_labels_test_row('carrello', 'Codice sconto');
	$cases[] = array('it', $words['tr'], array());
	$expected[] = $words['en'];

	$read = express_order_stored_labels_test_read($cases);

	if ($read === null) {
		return;
	}

	pg_assert_same($expected, $read, 'whatever language the first view left in the row');
}

function test_express_order_stored_labels_of_the_shop_and_empty_ones_stay()
{
	$cases = array();

	foreach (array('', 'en', 'de', 'tr') as $language) {
		foreach (array(array('Order', 'Offer Code'), array('Cart', 'special offer code'), array(' Mein Korb ', 'Gutschein'), array('0', '0'), array('', ''), array('  ', ' '), array('', 'Gutschein')) as $own) {
			$cases[] = array($language, express_order_stored_labels_test_row($own[0], $own[1]), array());
		}
	}

	// Other columns are not touched, a missing or null label is not made.
	$cases[] = array('de', array('form' => 'cart', 'update_button_label' => 'Special Offer Code', 'shopping_cart_label' => null), array());
	$cases[] = array('de', array(), array());
	$read = express_order_stored_labels_test_read($cases);

	if ($read === null) {
		return;
	}

	pg_assert_same(array_column($cases, 1), $read, 'to the letter, in every language');
}

// An own label that is the built-in text word for word cannot be told from it.
function test_express_order_stored_labels_equal_to_the_built_in_text()
{
	$read = express_order_stored_labels_test_read(array(
		array('en', express_order_stored_labels_test_row('Warenkorb', 'Gutschein'), array()),
		array('de', express_order_stored_labels_test_row('Korb', 'Code promo'), array()),
	));

	if ($read === null) {
		return;
	}

	pg_assert_same(array(
		express_order_stored_labels_test_row('cart', 'Gutschein'),
		express_order_stored_labels_test_row('Korb', 'Sonderangebotscode'),
	), $read, 'each label on its own');
}

function test_express_order_stored_labels_every_reader_asks()
{
	foreach (array('express_order.php', 'get_express_order.php', 'includes/fn/widgets_cart.php') as $file) {
		pg_assert_contains('pg_express_order_labels(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
