<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words that follow the store's country (includes/fn/country_words.php):
 * the tax's name, the invoice's title, and a design template's tax row and sample telephone number.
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

	// A country with a file of its own takes the name as one without does.
	$file = array('country' => 'AU', 'config' => array('timezone' => 'Australia/Sydney'));
	pg_assert_same(array('timezone' => 'Australia/Sydney', 'erp_tax_name' => array('string' => 'GST')), pg_install_region_tax_named($file)['config']);
	$file['config']['erp_tax_name'] = 'Own word';
	pg_assert_same($file, pg_install_region_tax_named($file), 'the file\'s own word stays');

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

	foreach (array('TR', 'US', 'CA', 'DE', 'NZ', '') as $country) {
		pg_assert_same('', pg_country_invoice_title($country, 'invoice', 1290, '1'), $country);
	}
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

// The installer may be connected to a database that is still empty
// (data/config.php names it): the template is read before the first table.
function test_country_words_template_with_empty_database()
{
	$state = &pg_schema_cache_state();
	$saved_state = $state;
	$saved_con = db::$con;

	// An object that is no mysqli link: a query on it is an error of its own.
	db::$con = new stdClass();
	$tpl = array('text' => 'VAT', 'href' => 'tel:+905550000000');

	try {
		$cases = array(
			'no table yet' => array('tables' => array(), 'missing' => array('countries', 'config')),
			'a table without the default column' => array('tables' => array('countries' => array('id', 'code')), 'missing' => array('config')),
		);

		foreach ($cases as $name => $cache) {
			$state = array('loaded' => true, 'file' => '', 'cache' => $cache, 'forgotten' => array());
			$out = null;

			try {
				$out = pg_design_template_for_store($tpl);
				pg_assert_same('', pg_address_default_country(), $name . ': the country');
				pg_assert_same(lang('VAT'), pg_store_tax_word(), $name . ': the tax word');
			} catch (Throwable $error) {
				$out = 'a query was sent: ' . $error->getMessage();
			}

			pg_assert_same($tpl, $out, $name);
		}
	} finally {
		db::$con = $saved_con;
		$state = $saved_state;
	}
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

// The e-mails' footer names address and number in one line.
function test_country_words_template_footer_number()
{
	pg_assert_same('Unit 4, Canal Street · +49 555 000 00 00',
		pg_design_template_country_words('Unit 4, Canal Street · +90 555 000 00 00', 'VAT', 'VAT', '49'));
	pg_assert_same('Unit 4 · call +90 555 000 00 00',
		pg_design_template_country_words('Unit 4 · call +90 555 000 00 00', 'VAT', 'VAT', '49'), 'a number in a sentence');
	pg_assert_same('Unit 4 · 10:00', pg_design_template_country_words('Unit 4 · 10:00', 'VAT', 'VAT', '49'), 'no number');
}
