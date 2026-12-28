<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the letters a PDF cannot draw (includes/fn/pdf_letters.php): which
 * ones are named, which are not, the part of the document that holds them, a
 * template with a font of its own, and the screens and answers that say it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_merge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_rtl.php');
if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/pdf_letters.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_letters.php');
}

/**
 * A document of a shop in the United States, with the given fields changed.
 */
function pdf_letters_test_data($changes = array())
{
	return array_replace_recursive(array(
		'seller' => array('title' => 'Oak & Pine Ltd.', 'address_1' => '12 Main St', 'locality' => 'Austin, TX 78701', 'logo_data_uri' => ''),
		'account' => array('title' => 'Smith & Sons', 'address' => '1 High St', 'locality' => 'Dallas, TX 75201'),
		'invoice' => array('full_number' => 'INV-1', 'notes' => '', 'carrier_title' => ''),
		'lines' => array(array('description' => 'Desk'), array('description' => 'Chair')),
		'label' => array('total' => 'Total'),
	), $changes);
}

function pdf_letters_test_html($data, $extra = '')
{
	$html = '<html><head><title>x</title><style>p { color: #222; }</style></head><body>' . $extra;

	array_walk_recursive($data, function ($value) use (&$html) {
		$html .= '<p>' . htmlspecialchars((string) $value, ENT_QUOTES) . '</p>';
	});

	return $html . '</body></html>';
}

function test_pdf_letters_names_what_would_be_an_empty_box()
{
	pg_assert_same(array('東', '京'), pg_pdf_missing_letters('東京 Tower 東京'), 'Japanese, each once');
	pg_assert_same(array('カ', 'タ'), pg_pdf_missing_letters('カタ'), 'Katakana');
	pg_assert_same(array('서', '울'), pg_pdf_missing_letters('서울'), 'Korean');
	pg_assert_same(array('广', '州'), pg_pdf_missing_letters('广州'), 'Chinese');
	pg_assert_same(array('ก', 'ร'), pg_pdf_missing_letters('กรุ'), 'Thai: the vowel below is a mark of its letter');
	pg_assert_same(array('द', 'ल'), pg_pdf_missing_letters('दिल'), 'Hindi');
	pg_assert_same(array("\u{20BB7}"), pg_pdf_missing_letters("\u{20BB7}"), 'a rare Han letter, which the PDF leaves out of a name');
	pg_assert_same(array('⭐'), pg_pdf_missing_letters('⭐ A'), 'a sign that comes out as a box');
}

function test_pdf_letters_says_nothing_of_what_is_drawn_or_left_out()
{
	foreach (array(
		'Vietnamese' => 'Nguyễn Thị Ánh Tuyết, Đường Lê Lợi, Quận 1',
		'Vietnamese, decomposed' => "Nguye\u{0302}\u{0303}n Thi\u{0323}",
		'Polish' => 'Zażółć gęślą jaźń, Łódź',
		'Turkish' => 'İstanbul, Şişli, Iğdır',
		'Greek' => 'Αθήνα, Λεωφόρος Κηφισίας',
		'Cyrillic' => 'Київ, вулиця Хрещатик',
		'Arabic' => 'شركة الرياض للتجارة',
		'Arabic with vowel signs' => 'مُحَمَّد',
		'Urdu' => 'لاہور ۔ گلبرگ ے',
		'Hebrew' => 'תל אביב',
		'Georgian and Armenian' => 'თბილისი Երևան',
		'emoji' => "Ann \u{1F469}\u{200D}\u{1F4BB} \u{1F44D}\u{1F3FD}",
		'joiners and direction marks' => "a\u{200D}b\u{200C}c\u{200E}\u{200F}\u{202A}\u{202C}\u{2060}\u{FEFF}\u{FE0F}\u{AD}",
		'line ends' => "a\r\n\tb",
		'text that is not UTF-8' => "\xFF\xFE",
		'nothing' => '',
	) as $name => $text) {
		pg_assert_same(array(), pg_pdf_missing_letters($text), $name);
	}
}

function test_pdf_letters_common_signs_are_all_in_the_font()
{
	// The letters taken as drawn without a question must be in the font.
	$list = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dompdf/vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ufm');
	preg_match_all('/^U (\d+) ;/m', $list, $codes);
	$codes = array_flip($codes[1]);
	$missing = array();

	foreach (pg_pdf_letters_common() as $range) {
		for ($code = $range[0]; $code <= $range[1]; $code++) {
			if (!isset($codes[$code])) {
				$missing[] = dechex($code);
			}
		}
	}

	pg_assert_same(array(), $missing);
}

function test_pdf_letters_reads_the_text_of_a_document_alone()
{
	$html = "<!-- 東 --><html><head><title>京</title><style>p:before { content: '都'; }</style></head><body><p title=\"市\">A&#26449; &amp;lt;</p><script>'区'</script></body></html>";

	pg_assert_same(array('村'), pg_pdf_missing_letters(pg_pdf_document_text($html)));
}

function test_pdf_letters_names_the_part_that_holds_them()
{
	$parts = function ($changes, $extra = '') {
		$data = pdf_letters_test_data($changes);
		return erp_pdf_letters(pdf_letters_test_html($data, $extra), function () use ($data) { return $data; });
	};

	pg_assert_same(array(), $parts(array()), 'nothing to say');

	$found = $parts(array('account' => array('title' => '山田商店')));
	pg_assert_same(array('account_name'), $found['parts']);
	pg_assert_same(array('山', '田', '商', '店'), $found['letters']);

	pg_assert_same(array('account_address'), $parts(array('account' => array('locality' => 'กรุงเทพ')))['parts'], 'a Thai address');
	pg_assert_same(array('lines'), $parts(array('lines' => array(1 => array('description' => '椅子'))))['parts']);
	pg_assert_same(array('notes'), $parts(array('invoice' => array('notes' => '注意')))['parts']);
	pg_assert_same(array('transport'), $parts(array('invoice' => array('carrier_title' => 'ヤマト')))['parts']);
	pg_assert_same(array('delivery_address'), $parts(array('ship_to' => array('title' => '배송')))['parts']);
	pg_assert_same(array('other'), $parts(array('invoice' => array('order_number' => '注')))['parts']);

	$found = $parts(array('account' => array('title' => '山田'), 'seller' => array('title' => '東京')));
	pg_assert_same(array('account_name', 'seller'), $found['parts'], 'the company\'s own name is named beside another part');
}

function test_pdf_letters_what_the_company_prints_everywhere_is_not_said_on_a_document()
{
	$own = pdf_letters_test_data(array('seller' => array('title' => '東京木工', 'address_1' => '千代田区')));

	pg_assert_same(array(), erp_pdf_letters(pdf_letters_test_html($own), function () use ($own) { return $own; }), 'the company\'s name');

	$plain = pdf_letters_test_data();
	pg_assert_same(array(), erp_pdf_letters(pdf_letters_test_html($plain, '<h1>請求書</h1>'), function () use ($plain) { return $plain; }), 'a word of the template');

	pg_assert_same(array('東', '京', '請', '求', '書'), erp_pdf_letters_own(array('東京', 'Austin'), array('<h1>請求書 {{account.title}}</h1>', '<p>Total</p>')), 'the settings say both');
	pg_assert_same(array(), erp_pdf_letters_own(array('Ünal Ağaç'), array('<!-- 書 --><p>{{label.total}}</p>')));
}

function test_pdf_letters_does_not_build_the_data_of_a_plain_document()
{
	$asked = 0;
	erp_pdf_letters(pdf_letters_test_html(pdf_letters_test_data()), function () use (&$asked) { $asked++; return array(); });
	pg_assert_same(0, $asked);
	pg_assert_same(array(), erp_pdf_letters(false, function () { return false; }), 'no document');
}

function test_pdf_letters_asks_the_font_the_template_brings()
{
	// The template's own font is a file of the software directory; the one
	// here stands in for it and has the letter A alone.
	$draws = pg_pdf_letters_template_draws('<style>@font-face { font-family: "Own"; src: url("' . PG_FUNCTIONS_DIR . '/includes/dompdf/vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf") format("truetype"); }</style>');
	pg_assert_true($draws('A'));
	pg_assert_true($draws('ก') === false);

	$none = pg_pdf_letters_template_draws('<style>p { color: red; }</style>');
	pg_assert_same('pg_pdf_font_draws', $none);

	foreach (array('/etc/hostname', 'https://example.com/a.ttf', '../../../etc/hostname', 'nothing.ttf') as $url) {
		pg_assert_same('pg_pdf_font_draws', pg_pdf_letters_template_draws('<style>@font-face { font-family: X; src: url(' . $url . '); }</style>'), $url);
	}
}

function test_pdf_letters_the_print_page_opens_the_browsers_print()
{
	$page = erp_document_print_page('<html><body><p>東京</p></body></html>');
	pg_assert_true(strpos($page, 'window.print()') !== false);
	pg_assert_true(strpos($page, 'window.print()') < strpos($page, '</body>'));
	pg_assert_true(strpos(erp_document_print_page('<p>東京</p>'), 'window.print()') !== false, 'a template without a body tag');
}

function test_pdf_letters_every_screen_and_answer_says_it()
{
	foreach (array(
		'edit_erp_invoice.php' => 'erp_pdf_letters_notice(',
		'edit_erp_quote.php' => 'erp_pdf_letters_notice(',
		'edit_erp_purchase_order.php' => 'erp_pdf_letters_notice(',
		'edit_erp_waybill.php' => 'erp_pdf_letters_notice(',
		'erp_reconciliation.php' => 'erp_pdf_letters_notice(',
		'erp_settings.php' => 'erp_pdf_letters_settings_notice(',
		'includes/erp/settings_cards.php' => 'erp_pdf_letters_settings_notice(',
		'includes/erp/archive.php' => 'erp_pdf_letters_log(',
		'includes/erp/api_documents.php' => 'erp_pdf_letters_api_warn(',
		'includes/erp/api_purchase_orders.php' => 'erp_pdf_letters_api_warn(',
		'includes/erp/api_resources.php' => 'erp_pdf_letters_api_warn(',
	) as $file => $call) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $call) !== false, $file);
	}

	foreach (array('invoice', 'waybill', 'quote', 'purchase_order', 'receipt', 'reconciliation') as $document) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/get_erp_' . $document . '_pdf.php'), 'erp_document_print_page(') !== false, $document);
	}

	// The customer's own ways never carry words meant for the shop.
	foreach (array('get_account_document.php', 'erp_invoice.php', 'erp_quote.php') as $file) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'erp_pdf_letters') === false, $file);
	}
}
