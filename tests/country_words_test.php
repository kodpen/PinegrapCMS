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
	// The number inside a longer line was once left alone, so a receipt kept
	// Turkey's code under a footer with the country's own.
	pg_assert_same(array('text' => 'Call +61 555 000 00 00', 'order' => 3), $tree[3]['props'], 'a line that holds the number');
	pg_assert_same($tpl, pg_design_template_country_words($tpl, 'VAT', 'VAT', '90'), 'a Turkish store');
}

// Every writing the shipped templates use, and nothing a shop typed itself.
function test_country_words_sample_phone_alone()
{
	$cases = array(
		'Foundry Street 8, Riverside · +90 555 000 00 00' => 'Foundry Street 8, Riverside · +49 555 000 00 00',
		'+90 555 000 00 00, or +90 555 000 01 53.' => '+49 555 000 00 00, or +49 555 000 01 53.',
		'<a href="tel:+905550000040">+90 555 000 00 40</a>' => '<a href="tel:+495550000040">+49 555 000 00 40</a>',
		'+90 212 555 01 99' => '+49 212 555 01 99',
		'+90 555 111 11 11' => '+49 555 111 11 11',
		'+90 532 123 45 67' => '',
		'Call +90 212 444 01 99' => '',
		'tel:+905321234567' => '',
		'+90 555 000 00 001' => '',
		'+1 555 000 00 00' => '',
	);

	foreach ($cases as $text => $expected) {
		pg_assert_same(($expected === '') ? $text : $expected, pg_design_template_country_words($text, 'VAT', 'VAT', '49'), $text);
		pg_assert_same($text, pg_design_template_country_words($text, 'VAT', 'VAT', ''), 'no code: ' . $text);
	}

	// A sample record keeps its number under a key of its own.
	pg_assert_same(array('phone' => '+1 555 000 00 01', 'title' => 'VAT'), pg_design_template_country_words(array('phone' => '+90 555 000 00 01', 'title' => 'VAT'), 'VAT', 'Sales tax', '1'));
}

// A number written another way in a template or a language would keep
// Turkey's code on every site.
function test_country_words_shipped_numbers_are_samples()
{
	$root = PG_FUNCTIONS_DIR . '/includes';
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/design_templates', FilesystemIterator::SKIP_DOTS));
	$found = 0;
	$other = array();
	$look = function ($text, $where) use (&$found, &$other) {
		preg_match_all('/(?:\+|\b00) ?90[ .()-]*[0-9][0-9 .()-]{7,}[0-9]|\b0 ?\(?(?:555|212)\)?[ .-]?[0-9]{3}[ .-]?[0-9]{2}[ .-]?[0-9]{2}/', $text, $numbers);

		foreach ($numbers[0] as $number) {
			$found++;

			if (pg_design_template_country_words($number, 'VAT', 'VAT', '1') !== '+1' . substr($number, 3)) {
				$other[] = $where . ': ' . $number;
			}
		}
	};

	foreach ($files as $file) {
		if ($file->getExtension() === 'php') {
			$look((string) file_get_contents($file->getPathname()), $file->getFilename());
		}
	}

	pg_assert_true($found > 100, 'the templates were read');

	foreach (glob($root . '/local/*', GLOB_ONLYDIR) as $folder) {
		foreach (pg_lang_read_folder($folder) as $english => $text) {
			if (is_string($text) && (strpos($english, '+90') !== false)) {
				$look($text, basename($folder));
				pg_assert_true(strpos($text, '+90') !== false, basename($folder) . ' keeps the number of: ' . $english);
			}
		}
	}

	pg_assert_same(array(), $other);
}

// The receipt's foot and its thanks name the shop's number.
function test_country_words_receipt_of_a_shipped_template()
{
	$tpl = pg_design_template_country_words(_pg_tpl_builtin_load(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bakery.php'), 'VAT', 'VAT', '49');
	$all = json_encode($tpl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	pg_assert_false(strpos($all, '+90') !== false, 'no text keeps the code');
	pg_assert_true(preg_match('/[^"] \+49 555 000 00 00/', $all) === 1, 'a line that holds it');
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
	// The receipt's thanks name the number in a sentence, over that footer.
	pg_assert_same('Unit 4 · call +49 555 000 00 00',
		pg_design_template_country_words('Unit 4 · call +90 555 000 00 00', 'VAT', 'VAT', '49'), 'a number in a sentence');
	pg_assert_same('Unit 4 · 10:00', pg_design_template_country_words('Unit 4 · 10:00', 'VAT', 'VAT', '49'), 'no number');
}

function test_country_words_invoice_title_in_the_emirates()
{
	pg_assert_same('TAX INVOICE', pg_country_invoice_title('AE', 'invoice', 166, '100123456700003'));
	pg_assert_same('TAX CREDIT NOTE', pg_country_invoice_title('ae', 'return', 166, '100123456700003'));
	pg_assert_same('', pg_country_invoice_title('AE', 'invoice', 166, ''), 'a seller without a number');
	pg_assert_same('', pg_country_invoice_title('AE', 'invoice', 0, '100123456700003'), 'no tax on it');
}
