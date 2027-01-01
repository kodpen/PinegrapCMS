<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the contract and the pre-information form say about the
 * delivery of a pre-order: the ^^preorder_delivery^^ field, the shipped
 * paragraph with and without it, and the note a shop with a text of its own
 * reads once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** A line of an order, sold on pre-order when it has a day. */
function legal_preorder_line($name, $day = '', $ships = true)
{
	return array('name' => $name . (($day !== '') ? ' - Pre-order, ships from ' . $day : ''), 'quantity' => 1, 'unit_price' => 1000, 'line_total' => 1000, 'title' => $name, 'preorder_day' => $day, 'preorder_ships' => $ships);
}

/** The delivery part of a shipped document for these lines, as printed. */
function legal_preorder_delivery($type, $language, array $lines)
{
	$values = pg_legal_document_values(
		array('billing_address_1' => 'Kordon 5', 'billing_city' => 'Izmir', 'total' => 1000),
		$lines,
		array(array('name' => 'Ada', 'address' => 'Kordon 5', 'method' => 'Cargo', 'arrival_date' => '')),
		array('name' => 'Shop'),
		array('today' => '1/2/2027'),
		function ($minor) {
			return number_format($minor / 100, 2, '.', '');
		}
	);
	$html = pg_legal_document_render(pg_legal_document_default_template($type, $language), $values['text'], $values['html']);
	$parts = explode('<h3>', $html);

	return $parts[4];
}

/** Every shipped text: type and language, read from the folder. */
function legal_preorder_shipped()
{
	$shipped = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/legal_documents/*.html') as $file) {
		$shipped[] = array_slice(explode('.', basename($file)), 0, 2);
	}

	return $shipped;
}

function test_legal_preorder_sentence_names_each_product_with_its_day()
{
	$plant = legal_preorder_line('Hydrangea', '10/4/2027');
	$rose = legal_preorder_line('Rose', '10/4/2027');
	$fig = legal_preorder_line('Fig', '1/5/2027');
	$soil = legal_preorder_line('Soil');

	pg_assert_same('', pg_legal_document_preorder_text(array()), 'no line');
	pg_assert_same('', pg_legal_document_preorder_text(array($soil, array('name' => 'A line without the keys'))), 'goods in stock');
	pg_assert_same('Pre-order in this order: Hydrangea, delivered from 10/4/2027.', pg_legal_document_preorder_text(array($soil, $plant)), 'one beside goods in stock');
	pg_assert_same('Pre-order in this order: Hydrangea, delivered from 10/4/2027; Rose, delivered from 10/4/2027.', pg_legal_document_preorder_text(array($plant, $rose)), 'the same day');
	pg_assert_same('Pre-order in this order: Hydrangea, delivered from 10/4/2027; Fig, delivered from 1/5/2027.', pg_legal_document_preorder_text(array($plant, $fig)), 'two days');
	pg_assert_same('Pre-order in this order: Hydrangea, delivered from 10/4/2027.', pg_legal_document_preorder_text(array($plant, $plant)), 'sent to two addresses');
	pg_assert_same('Pre-order in this order: Hydrangea, delivered from 10/4/2027; Plant care, the e-book, available from 1/5/2027.', pg_legal_document_preorder_text(array($plant, legal_preorder_line('Plant care, the e-book', '1/5/2027', false))), 'a file is not delivered');
}

// Every shipped text says that the thirty days do not hold for a pre-order,
// and prints clean with the field empty and filled.
function test_legal_preorder_shipped_paragraphs()
{
	$limits = array('en' => 'within thirty days', 'tr' => 'otuz gün');
	$except = array('en' => ' at the latest, except for a product sold as a pre-order, which is delivered, or made available if it is not shipped, from the day named for it and agreed with the order.', 'tr' => '; ön satış olarak satılan ürün bunun dışındadır, bu ürün kendisi için belirtilen ve siparişle kararlaştırılan günden itibaren teslim edilir, gönderilmeyen bir ürünse kullanıma açılır.');
	$shipped = legal_preorder_shipped();

	pg_assert_same(4, count($shipped), 'a new language brings its words here');

	foreach ($shipped as $file) {
		list($type, $language) = $file;
		$label = $type . '.' . $language;
		$template = pg_legal_document_default_template($type, $language);

		pg_assert_same(1, substr_count($template, $limits[$language]), $label . ' names the limit once');
		pg_assert_same(1, substr_count($template, $except[$language] . '[[ ^^preorder_delivery^^]]'), $label . ' leaves the pre-order out of it');

		$plain = legal_preorder_delivery($type, $language, array(legal_preorder_line('Soil')));
		$sold = legal_preorder_delivery($type, $language, array(legal_preorder_line('Soil'), legal_preorder_line('Salt & "Pepper"', '10/4/2027')));
		$sentence = ' Pre-order in this order: Salt &amp; &quot;Pepper&quot;, delivered from 10/4/2027.';

		pg_assert_same(1, substr_count($sold, $sentence), $label . ' escapes the name once');
		pg_assert_same($plain, str_replace($sentence, '', $sold), $label . ' differs by the sentence alone');

		foreach (array($plain, $sold) as $html) {
			pg_assert_same(0, preg_match('/  | \.|\.\.|\[\[|\]\]|\^\^|<p>\s*<\/p>/', $html), $label . ' leaves no trace of the field');
		}
	}
}

// The day of the sentence is the day of the product's line.
function test_legal_preorder_day_comes_with_the_order()
{
	$source = pg_test_function_source('pg_legal_documents_for_order');

	pg_assert_contains('pg_preorder_days_text(array_column($lines, \'product_id\'))', $source, 'the running pre-orders of its products are read');
	pg_assert_contains('order_items.product_id,', $source, 'the read brings the product');
	pg_assert_contains('pg_preorder_active_date(', pg_test_function_source('pg_preorder_days_text'), 'by the rule of the note');
	pg_assert_same(array(), pg_preorder_days_text(array(0, '')), 'no product');
}

function test_legal_preorder_note_is_said_once_to_a_text_of_its_own()
{
	$own = '<p>Our own words, thirty days.</p>';
	$placed = $own . '[[ ^^preorder_delivery^^]]';

	pg_assert_same(array(), pg_legal_document_field_news(array('preinfo' => '', 'contract' => null), ''), 'the built-in texts');
	pg_assert_same(array('contract'), pg_legal_document_field_news(array('preinfo' => '', 'contract' => $own), ''), 'one of its own');
	pg_assert_same(array('preinfo', 'contract'), pg_legal_document_field_news(array('preinfo' => $own, 'contract' => $own), ''), 'both');
	pg_assert_same(array(), pg_legal_document_field_news(array('preinfo' => '', 'contract' => $placed), ''), 'the field is placed');
	pg_assert_same(array(), pg_legal_document_field_news(array('preinfo' => $own, 'contract' => $own), 'preorder_delivery'), 'closed');

	pg_assert_same('', pg_legal_document_field_note_html(array()), 'nothing to say');
	$note = pg_legal_document_field_note_html(array('contract'));
	pg_assert_contains('Distance Sales Contract', $note, 'names the text');
	pg_assert_same(false, strpos($note, 'Pre-Information Form'), 'and only that one');
	pg_assert_contains('name="legal_field_seen" value="1"', $note, '"Got it"');

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/privacy.save.php');
	$asked = strpos($save, "(post_value('legal_field_seen') === '1') || !pg_legal_document_field_news_now()");
	pg_assert_true(($asked !== false) && ($asked < strpos($save, '$sql_legal_documents .=')), 'asked of the texts as they were');
	pg_assert_contains("pg_config_text_save(pg_legal_document_field_seen_name(), 'preorder_delivery')", $save, 'kept');
}
