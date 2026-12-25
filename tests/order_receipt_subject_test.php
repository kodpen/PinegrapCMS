<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the subject of an order receipt's e-mail: a page view writes no
 * built-in text into the settings row, and a subject left empty, or filled
 * with a built-in text by an earlier view, is worded in the order's language
 * (pg_order_receipt_subject(), pg_eo_receipt_settings()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_order_receipt_subject_stored_text_against_the_built_in_list()
{
	$known = array('Order Receipt #', 'Bestellbeleg #', 'Sipariş Fişi #');

	foreach (array('', '  ', null, 'Order Receipt #', 'Sipariş Fişi #', ' Bestellbeleg # ') as $stored) {
		pg_assert_same('Bestellbeleg #', pg_order_receipt_subject_pick($stored, 'Bestellbeleg #', $known), var_export($stored, true) . ' is the built-in one');
	}

	foreach (array('Your order ', 'Order Receipt', 'order receipt #', 'Gift Receipt #', '0', ' Danke! Nr. ') as $stored) {
		pg_assert_same($stored, pg_order_receipt_subject_pick($stored, 'Bestellbeleg #', $known), $stored . ' is the shop\'s own, to the letter');
	}
}

// Whatever language the last visitor left in the row.
function test_order_receipt_subject_is_worded_in_the_language_asked_for()
{
	$words = array('en' => 'Order Receipt #', 'de' => 'Bestellbeleg #', 'es' => 'Recibo del pedido n.º', 'fr' => 'Reçu de commande n°', 'tr' => 'Sipariş Fişi #');

	foreach ($words as $language => $word) {
		pg_assert_same($word, pg_order_receipt_subject_in('', $language), $language . ': empty');

		foreach ($words as $left) {
			pg_assert_same($word, pg_order_receipt_subject_in($left, $language), $language . ': ' . $left);
		}

		pg_assert_same('Your order ', pg_order_receipt_subject_in('Your order ', $language), $language . ': the shop\'s own');
	}

	pg_assert_same('Order Receipt #', pg_order_receipt_subject_in('Sipariş Fişi #', 'it'), 'a site language the software has no texts for');
}

// The settings a drawn Express Order widget writes into its page's row.
function test_order_receipt_subject_of_a_view_is_not_a_built_in_text()
{
	foreach (array('en', 'de', 'tr') as $language) {
		$row = pg_tr_hold_language($language, function () {
			return pg_eo_receipt_settings(array('order_receipt_email_page_id' => 12), 12);
		});

		pg_assert_same(array('order_receipt_email' => 1, 'order_receipt_email_page_id' => 12, 'order_receipt_email_format' => 'html', 'order_receipt_email_subject' => ''), $row, $language);
	}

	pg_assert_same('Your order', pg_eo_receipt_settings(array('order_receipt_email_subject' => ' Your order '), 12)['order_receipt_email_subject'], 'the widget\'s own subject');
	pg_assert_same(255, mb_strlen(pg_eo_receipt_settings(array('order_receipt_email_subject' => str_repeat('ş', 300)), 12)['order_receipt_email_subject']), 'no longer than the column');

	$off = pg_eo_receipt_settings(array(), 0);
	pg_assert_same(array(0, 0, 'plain_text'), array($off['order_receipt_email'], $off['order_receipt_email_page_id'], $off['order_receipt_email_format']), 'no page: no receipt e-mail');

	$widget = pg_test_function_source('_render_system_widget_express_order');
	pg_assert_contains('pg_eo_receipt_settings($cfg, $_eo_receipt_page)', $widget);
	pg_assert_true(strpos($widget, 'Order Receipt #') === false, 'the widget words no subject');
}

// The site translation is offered the subject the mail is built from.
function test_order_receipt_subject_offered_for_translation()
{
	$row = array('order_receipt_email' => '1', 'order_receipt_email_format' => 'html');
	$position = 0;

	foreach (array('', 'Sipariş Fişi #') as $stored) {
		pg_assert_same(array(pg_order_receipt_subject_in('', pg_tr_source_language())), array_column(pg_tr_receipt_segments(array('order_receipt_email_subject' => $stored) + $row, $position), 'text'), 'stored: ' . $stored);
	}

	pg_assert_same(array('Your order'), array_column(pg_tr_receipt_segments(array('order_receipt_email_subject' => 'Your order') + $row, $position), 'text'));
}

function test_order_receipt_subject_is_read_where_the_mail_is_built()
{
	pg_assert_contains("\$subject = pg_order_receipt_subject(\$receipt['subject'] ?? '');", pg_test_function_source('pg_order_complete_receipt'));

	$source = pg_test_function_source('pg_order_receipt_subject');
	pg_assert_contains('pg_tr_active() ? pg_tr_language() : pg_tr_source_language()', $source, 'the language the order is mailed in, never the panel\'s');
}

// The mail's own subject on a site in $source whose order was placed in
// $language ('' for the source language), with the translations it holds.
function order_receipt_subject_test_mail(array $cases)
{
	return pg_test_php_run('$cases = ' . var_export($cases, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('SOFTWARE_LANGUAGE', 'tr');
$held = '';
function pg_software_languages() { return array('en' => '', 'de' => '', 'es' => '', 'fr' => '', 'tr' => ''); }
function pg_tr_suspend() { return false; }
function pg_tr_held_language() { return $GLOBALS['held']; }
function pg_tr_hold_language($code, $build) { $was = $GLOBALS['held']; $GLOBALS['held'] = $code; try { return $build(); } finally { $GLOBALS['held'] = $was; } }
function pg_tr_source_language() { return $GLOBALS['case'][0]; }
function pg_tr_language() { return $GLOBALS['held']; }
function pg_tr_active() { return $GLOBALS['held'] !== ''; }
function pg_tr_text($text) { return pg_tr_active() ? ($GLOBALS['case'][3][trim($text)] ?? $text) : $text; }
require $pg_dir . '/includes/fn/lang_files.php';
require $pg_dir . '/includes/fn/lang.php';
require $pg_dir . '/includes/fn/order_completion.php';
$out = array();
foreach ($cases as $case) {
	$out[] = pg_tr_hold_language($case[1], function () use ($case) { return pg_order_receipt_subject($case[2]); });
}
echo json_encode($out);
PHP
	);
}

function test_order_receipt_subject_of_the_mail()
{
	$cases = array(
		// source, order's language, stored, the site's translations, expected
		array('de', '', '', array(), 'Bestellbeleg #'),
		array('de', '', 'Order Receipt #', array(), 'Bestellbeleg #'),
		array('de', 'en', 'Bestellbeleg #', array(), 'Order Receipt #'),
		array('de', 'fr', 'Order Receipt #', array('Bestellbeleg #' => 'Votre reçu n°'), 'Votre reçu n°'),
		array('en', 'it', '', array('Order Receipt #' => 'Ricevuta n.'), 'Ricevuta n.'),
		array('en', 'it', '', array(), 'Order Receipt #'),
		array('en', 'de', 'Your order ', array('Your order' => 'Ihre Bestellung'), 'Ihre Bestellung '),
		array('en', 'de', 'Your order ', array(), 'Your order '),
	);
	$answers = order_receipt_subject_test_mail($cases);

	if ($answers === null) {
		return;
	}

	pg_assert_same(array_column($cases, 4), $answers, 'never in the panel\'s language, never in the last visitor\'s');
}
