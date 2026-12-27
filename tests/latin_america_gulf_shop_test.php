<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a shop in Brazil, Mexico, the Emirates and Saudi Arabia: the tax
 * number typed at a checkout, a price file with a decimal comma, a currency
 * sign the PDF's font lacks, the search by tax number and the address type.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_merge.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

function test_latam_gulf_checkout_tax_number_is_kept_as_written()
{
	pg_assert_same('12.345.678/0001-95', pg_checkout_tax_number(' 12.345.678/0001-95 ', 'BR'), 'a company in Brazil');
	pg_assert_same('123.456.789-09', pg_checkout_tax_number('123.456.789-09', 'BR'), 'a person in Brazil');
	pg_assert_same('MUPM800101AB1', pg_checkout_tax_number("MUPM800101AB1\u{200F}", 'MX'), 'a mark copied along goes');
	pg_assert_same('310987654300003', pg_checkout_tax_number('310987654300003', 'SA'), 'fifteen digits');
	pg_assert_same('3130557669', pg_checkout_tax_number('313 055.76-69', 'tr'), 'a Turkish number is its digits');
	pg_assert_same('10000000146', pg_checkout_tax_number(' 100 000 001 46 ', 'TR'), 'a Turkish person');
	pg_assert_same(20, mb_strlen(pg_checkout_tax_number(str_repeat('7', 30), 'BR')), 'cut to the column');
	pg_assert_same(array('tax_number' => '12.345.678/0001-95'), pg_checkout_contact_tax_fill(array('tax_number' => '', 'tax_office' => ''), '12.345.678/0001-95', '', 'BR'), 'an empty card takes it so');
}

function test_latam_gulf_checkouts_pass_the_country()
{
	foreach (array('express_order.php', 'submit_order.php', 'billing_information.php') as $file) {
		pg_assert_contains("(string) \$liveform->get_field_value('tax_office'), (string) \$liveform->get_field_value('billing_country'), (int) \$user_id", pg_test_checkout_source($file), $file);
	}

	pg_assert_contains("pg_checkout_tax_number((string) \$liveform->get_field_value('tax_number'), (string) \$liveform->get_field_value('billing_country'))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php'), 'the one-page checkout');
}

function test_latam_gulf_price_file_with_a_decimal_comma()
{
	pg_assert_same(true, pg_products_import_comma_prices(array('59,90', '1.299,00', '1.234', '100', '')), 'a file saved in Brazil');
	pg_assert_same(true, pg_products_import_comma_prices(array('R$ 1.234', 'R$ 59,9')), 'with the sign');
	pg_assert_same(false, pg_products_import_comma_prices(array('1.234', '100')), 'nothing says which mark is the decimal one');
	pg_assert_same(false, pg_products_import_comma_prices(array('59,90', '59.90')), 'both marks');
	pg_assert_same(false, pg_products_import_comma_prices(array('59.90', '1,299.00', '1,234')), 'a file saved in Mexico');
	pg_assert_same(false, pg_products_import_comma_prices(array('59,90', '1799.988')), 'a stored figure of three decimals');
	pg_assert_same(false, pg_products_import_comma_prices(array('59,90', '0.999')), 'a stored figure under one');

	pg_assert_same(123400, pg_products_import_price_read('1.234', true)['cents'], 'thousands beside a decimal comma');
	pg_assert_same(123456700, pg_products_import_price_read('1.234.567', true)['cents'], 'millions');
	pg_assert_same(5990, pg_products_import_price_read('59,90', true)['cents'], 'a decimal comma');
	pg_assert_same(10000, pg_products_import_price_read('100', true)['cents'], 'a whole price');
	pg_assert_same(123, pg_products_import_price_read('1.234')['cents'], 'without the file\'s word a point is a decimal point');

	$row = pg_products_import_row_prices(array('A', '1.234', '2.500'), array('price' => 1, 'compare_at_price' => 2), true);
	pg_assert_same(array('price' => 123400, 'compare_at_price' => 250000), $row['prices'], 'every money column');
}

function test_latam_gulf_price_file_is_read_from_its_first_row_again()
{
	$handle = fopen('php://temp', 'w+');
	fwrite($handle, "name;price\nA;1.234\nB;\"59,90\"\n");
	rewind($handle);
	pg_products_import_read_row($handle, ';');

	pg_assert_same(true, pg_products_import_file_comma($handle, ';', array('price' => 1)), 'the file is told');
	pg_assert_same(array('A', '1.234'), pg_products_import_read_row($handle, ';'), 'and read from the row below its header');
	pg_assert_same(false, pg_products_import_file_comma($handle, ';', array()), 'a file without a price column');
	fclose($handle);
	pg_assert_contains("(\$import_temp_path == '') && pg_products_import_file_comma(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php'), 'only a CSV file, a workbook stores numbers');
}

function test_latam_gulf_pdf_writes_the_code_for_a_sign_its_font_lacks()
{
	pg_assert_same(false, pg_pdf_font_draws("\u{20C1}"), 'the riyal sign is not in the font');
	pg_assert_same(true, pg_pdf_font_draws("\u{20BA}"), 'the lira sign is');

	$riyal = array(array('code' => 'SAR', 'symbol' => "\u{20C1} "), array('code' => 'TRY', 'symbol' => '&#8378;'), array('code' => 'BRL', 'symbol' => 'R$'));
	pg_assert_same("<td>SAR\u{00A0}129.00</td><td>-SAR\u{00A0}5.00</td>", pg_pdf_currency_signs("<td>\u{20C1} 129.00</td><td>-\u{20C1} 5.00</td>", $riyal), 'with a blank behind the sign');
	pg_assert_same("SAR\u{00A0}129.00", pg_pdf_currency_signs("\u{20C1}129.00", $riyal), 'and without');
	pg_assert_same('₺129,00 R$5,00', pg_pdf_currency_signs('₺129,00 R$5,00', $riyal), 'a sign the font has stays');
	pg_assert_same("AZN\u{00A0}5.00", pg_pdf_currency_signs("\u{20BC}5.00", array(array('code' => 'AZN', 'symbol' => '&#8380;'))), 'a sign stored as an entity');
	$manat = array(array('code' => 'AZN', 'symbol' => "\u{20BC}"));
	pg_assert_same("<td>-5,00\u{00A0}AZN</td><td>7,00\u{00A0}AZN</td>", pg_pdf_currency_signs("<td>-5,00\u{00A0}\u{20BC}</td><td>7,00&nbsp;\u{20BC}</td>", $manat), 'a sign behind its figure');
	pg_assert_same("AZN\u{00A0}5,00 AZN\u{00A0}6,00", pg_pdf_currency_signs("\u{20BC}5,00 \u{20BC}6,00", $manat), 'signs in front, side by side');
	pg_assert_same("\u{20C1}5", pg_pdf_currency_signs("\u{20C1}5", array(array('code' => '', 'symbol' => "\u{20C1}"))), 'no code to write');
	pg_assert_contains('pg_pdf_currency_signs($html, ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/document.php'), 'every ERP paper');
}

function test_latam_gulf_tax_number_is_found_however_it_is_written()
{
	pg_assert_same('12345678909', erp_tax_number_search_key('123.456.789-09'), 'a person in Brazil');
	pg_assert_same('12ABC34501DE35', erp_tax_number_search_key('12.abc.345/01de-35'), 'a company with letters');
	pg_assert_same('', erp_tax_number_search_key('Silva'), 'a name');
	pg_assert_same('', erp_tax_number_search_key('12.50'), 'an amount');
	pg_assert_same('', erp_tax_number_search_key("x' OR 1=1"), 'another sign');
	pg_assert_same('', erp_tax_number_search_or_sql('tax_number', 'Silva'), 'nothing is added for a name');
	pg_assert_contains("LIKE '%12345678909%'", erp_tax_number_search_or_sql('tax_number', '123.456.789-09'), 'compared separators aside');
	pg_assert_contains("erp_tax_number_search_column('erp_accounts.tax_number')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php'), 'the accounts list');

	$till = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_order.php');
	pg_assert_contains("erp_tax_number_search_or_sql('tax_number', \$q)", $till, 'the counter sale, an account');
	pg_assert_contains("erp_tax_number_search_or_sql('c.tax_number', \$q)", $till, 'the counter sale, a contact');
}

function test_latam_gulf_address_type()
{
	foreach (array('P.O. Box 4455, Villa 12', 'PO Box 12', 'p o box 12', 'P,O. Box 1', 'POB 77', 'PO 123', 'Post Office Box 4', 'RR 2 Box 15', 'HC 1 Box 4', 'Rt. 4 Box 9', 'Route 2 Box 7', 'P.B. 12',
		'Caixa Postal 123', 'Apartado Postal 45', 'Apdo. 45', 'ص.ب 4455', 'ص ب ٤٤٥٥', 'صندوق بريد 12') as $box) {
		pg_assert_same('po box', get_address_type($box), $box);
	}

	foreach (array('P. de los Héroes 9250 Int. 4', 'P. de la Reforma 222', 'Route de Lyon 4', 'Rr. Myslym Shyri 12', 'Po Shan Road 5', 'Rtanjska 3', 'Rouen Str. 9', 'HCM City Tower', 'Rua das Flores, 99',
		'8228 شارع الأمير سلطان', 'صبحي سالم 4', '', '12 Main Street') as $street) {
		pg_assert_same('street address', get_address_type($street), $street);
	}
}

function test_latam_gulf_a_shipping_method_without_a_code()
{
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'), "h(\$recipient['shipping_method_name']) . ' (' . h(\$recipient['shipping_method_code']) . ')'"), 'no empty brackets behind the name');
}
