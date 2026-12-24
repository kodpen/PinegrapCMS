<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words that follow the store's country (includes/fn/country_words.php):
 * the tax's name, the invoice's title, an address's place line, and a design
 * template's tax row and sample telephone number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_country_words_tax_name_by_country()
{
	foreach (array('US' => 'Sales tax', 'CA' => 'Tax', 'AU' => 'GST', 'in' => 'GST', 'NZ' => 'GST', 'TR' => '', 'CH' => '', 'DE' => '', 'GB' => '', '' => '') as $country => $name) {
		pg_assert_same($name, pg_country_tax_name($country), 'country ' . $country);
		pg_assert_same($name, pg_country_tax_name_text($country, 'en'), 'text ' . $country);
	}
}

function test_country_words_new_site_names_its_tax()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/install_region.php';

	foreach (array('AU' => 'GST', 'CA' => 'Tax', 'US' => 'Sales tax') as $country => $name) {
		$region = pg_install_region_for_country($country);
		pg_assert_same(array(), pg_install_region_problems($region), $country);
		$config = pg_install_region_config($region['config'], 'en');
		pg_assert_same($name, $config['erp_tax_name'], $country);
		pg_assert_contains("erp_tax_name = '" . $name . "'", implode("\n", pg_install_region_statements($region, 'en')));
	}

	foreach (array('TR', 'DE', 'CH', 'GB') as $country) {
		pg_assert_false(isset(pg_install_region_for_country($country)['config']['erp_tax_name']), $country . ' keeps VAT');
	}
}

function test_country_words_invoice_title()
{
	pg_assert_same('TAX INVOICE', pg_country_invoice_title('AU', 'invoice', 1290, '51 824 753 556'));
	pg_assert_same('ADJUSTMENT NOTE', pg_country_invoice_title('AU', 'return', 1290, '51 824 753 556'));
	pg_assert_same('CREDIT NOTE', pg_country_invoice_title('in', 'return', 1290, '27AAPFU0939F1ZV'));
	pg_assert_same('', pg_country_invoice_title('AU', 'invoice', 0, '51 824 753 556'), 'no tax on it');
	pg_assert_same('', pg_country_invoice_title('AU', 'invoice', 1290, ' '), 'a seller without a number');
	pg_assert_same('', pg_country_invoice_title('AU', 'proforma', 1290, '51 824 753 556'));

	foreach (array('TR', 'US', 'CA', 'DE', '') as $country) {
		pg_assert_same('', pg_country_invoice_title($country, 'invoice', 1290, '1'), $country);
	}
}

function test_country_words_place_line()
{
	pg_assert_same('Montréal, QC H2X 1Y4', _pg_sw_list_order_city_line('H2X 1Y4', 'Montréal', 'QC', '', 'CA'));
	pg_assert_same('Melbourne, VIC 3000', _pg_sw_list_order_city_line('3000', 'Melbourne', 'VIC', '', 'AU'));
	pg_assert_same('Bengaluru, KA 560001', _pg_sw_list_order_city_line('560001', 'Bengaluru', 'KA', '', 'IN'));
	pg_assert_same('London SW1A 1AA', _pg_sw_list_order_city_line('SW1A 1AA', 'London', '', '', 'GB'));
	pg_assert_same('Auckland 1010', _pg_sw_list_order_city_line('1010', 'Auckland', '', '', 'NZ'));
	pg_assert_same('34710 Moda Kadıköy İstanbul', _pg_sw_list_order_city_line('34710', 'Kadıköy', 'İstanbul', 'Moda', 'TR'));
	pg_assert_same('3011 Bern', _pg_sw_list_order_city_line('3011', 'Bern', '', '', 'CH'));
	pg_assert_same('Austin', _pg_sw_list_order_city_line('', 'Austin', '', '', 'US'));
	pg_assert_same('78701 Austin TX', _pg_sw_list_order_city_line('78701', 'Austin', 'TX'), 'no country known');

	$row = array('id' => 1, 'city' => 'Montréal', 'state' => 'QC', 'zip_code' => 'H2X 1Y4', 'country' => 'CA', 'country_label' => 'Canada');
	pg_assert_same('Montréal, QC H2X 1Y4, Canada', pg_sw_list_order_shipment_row($row, null)['__shipping_full_address']);
	pg_assert_same('Montréal, QC H2X 1Y4, Canada', pg_sw_list_order_item_ship_to(array('st_city' => 'Montréal', 'st_state' => 'QC',
		'st_zip' => 'H2X 1Y4', 'st_country' => 'CA', 'st_country_label' => 'Canada')));
}

function test_country_words_template()
{
	$tpl = array('id' => 'x', 'name' => 'VAT', 'pages' => array(array('tree' => array(
		array('props' => array('text' => 'VAT', 'cssClass' => 'VAT')),
		array('props' => array('text' => 'Prices include VAT.')),
		array('props' => array('text' => '+90 555 000 00 00', 'href' => 'tel:+905550000000')),
		array('props' => array('text' => 'Call +90 555 000 00 00', 'order' => 3)),
	))));
	$out = pg_design_template_country_words($tpl, 'VAT', 'GST', '61');
	$tree = $out['pages'][0]['tree'];

	pg_assert_same('VAT', $out['name'], 'a key that is no text');
	pg_assert_same(array('text' => 'GST', 'cssClass' => 'VAT'), $tree[0]['props']);
	pg_assert_same('Prices include VAT.', $tree[1]['props']['text'], 'a sentence stays');
	pg_assert_same(array('text' => '+61 555 000 00 00', 'href' => 'tel:+615550000000'), $tree[2]['props']);
	pg_assert_same($tpl['pages'][0]['tree'][3], $tree[3]);
	pg_assert_same($tpl, pg_design_template_country_words($tpl, 'VAT', 'VAT', '90'), 'a Turkish store');
}

// The installer reads the chosen template before a database is connected.
function test_country_words_template_without_database()
{
	pg_assert_same(array('text' => 'VAT'), pg_design_template_for_store(array('text' => 'VAT')));
	pg_assert_same(null, pg_design_template_for_store(null));
}

// The installer's browser builds the checkout without the store's data.
function test_country_words_starter_layout()
{
	$box = function ($field) {
		return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'label', 'text' => 'Tax Office'), 'children' => array()),
			array('type' => 'semantic', 'props' => array('tag' => 'input', '_bindings' => array('eo_field' => $field)), 'children' => array()),
		));
	};
	$text = function ($text) {
		return array('type' => 'semantic', 'props' => array('text' => $text), 'children' => array());
	};
	$row = function ($children) {
		return array(array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => $children));
	};
	$tree = $row(array($box('tax_number'), $box('tax_office'), $text('VAT'), $text('Tax (VAT)'), $text('Total')));

	pg_assert_same($row(array($box('tax_number'), $text('GST'), $text('GST'), $text('Total'))),
		pg_design_starter_country_words($tree, array('VAT', 'Tax (VAT)'), 'GST', false));
	pg_assert_same($tree, pg_design_starter_country_words($tree, array('VAT', 'Tax (VAT)'), '', true), 'a Turkish store');
	pg_assert_false(pg_design_starter_is_tax_office($row(array($box('tax_office')))[0]), 'the row around the box stays');
}

// The coin of one country is no measure for the others.
function test_country_words_return_form_names_no_coin()
{
	pg_assert_same(false, stripos((string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php'), 'kurus.'));
}
