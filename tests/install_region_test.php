<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region a new site starts with (includes/fn/install_region.php and
 * includes/install/regions/): which file a language takes, the shape of
 * every file, its names in the site's language and the statements written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');

// The country codes the baseline's countries rows carry.
function install_region_test_baseline_countries()
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match_all("/^\\('\\d+','[^']*','([A-Z]{2})',/m", $sql, $matches);

	return $matches[1];
}

function test_install_region_turkish_takes_tr_every_other_language_default()
{
	pg_assert_same('tr', pg_install_region_for_language('tr'));
	pg_assert_same('default', pg_install_region_for_language('en'));
	pg_assert_same('default', pg_install_region_for_language('de'));
	pg_assert_same('default', pg_install_region_for_language(''));
	pg_assert_same('default', pg_install_region_for_language(null));
}

function test_install_region_unknown_name_has_no_file()
{
	pg_assert_same('', pg_install_region_file('../tr'));
	pg_assert_same('', pg_install_region_file('xx'));
	pg_assert_same(array(), pg_install_region_data('xx'));
}

function test_install_region_every_file_is_whole_and_covers_the_baseline_countries()
{
	$countries = install_region_test_baseline_countries();
	pg_assert_same(240, count($countries), 'baseline countries');

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/regions/*.php') as $file) {
		$region = basename($file, '.php');
		$data = pg_install_region_data($region);

		pg_assert_same(array(), pg_install_region_problems($data), $region);
		pg_assert_same($countries, array_keys($data['transit_days']), $region . ' transit days');
		pg_assert_same(0, $data['transit_days'][$data['country']], $region . ' selected country');
	}
}

function test_install_region_tr_is_turkiye_with_the_current_vat_rate()
{
	$data = pg_install_region_data('tr');

	pg_assert_same('TR', $data['country']);
	pg_assert_same('Europe/Istanbul', $data['config']['timezone']);
	pg_assert_same('day_month', $data['config']['date_format']);
	pg_assert_same(0, $data['config']['ecommerce_tax_exempt']);

	$provinces = array();

	foreach ($data['states'] as $state) {
		if ($state['country'] === 'TR') {
			$provinces[$state['code']] = $state['plate_code'];
		}
	}

	pg_assert_same(81, count($provinces));
	pg_assert_same('35', $provinces['İzmir']);
	pg_assert_same('34', $provinces['İstanbul']);

	$zone = $data['tax_zones'][1];
	pg_assert_same('Türkiye Sales Tax', $zone['name']['string']);
	pg_assert_same('20.000', $zone['tax_rate']);
	pg_assert_same(array('TR'), $zone['countries']);
	pg_assert_same(81, count($zone['states']['TR']));

	$base = array_values(array_filter($data['currencies'], function ($currency) {
		return !empty($currency['base']);
	}));
	pg_assert_same('TRY', $base[0]['code']);
}

function test_install_region_default_is_the_united_states()
{
	$data = pg_install_region_data('default');

	pg_assert_same('US', $data['country']);
	pg_assert_same('US/Central', $data['config']['timezone']);
	pg_assert_same('month_day', $data['config']['date_format']);
	pg_assert_same('twelve_hours', $data['config']['time_format']);
	pg_assert_same(1, $data['config']['ecommerce_tax_exempt']);
	pg_assert_same(62, count($data['states']));
	pg_assert_same(1, count($data['tax_zones']));
	pg_assert_same('8.250', $data['tax_zones'][0]['tax_rate']);
	pg_assert_same(array('US' => array('TX')), $data['tax_zones'][0]['states']);
}

function test_install_region_problems_names_a_broken_file()
{
	$data = pg_install_region_data('default');
	$data['tax_zones'][0]['states'] = array('US' => array('ZZ'));
	$data['currencies'][0]['base'] = 0;

	$problems = pg_install_region_problems($data);

	pg_assert_contains('unknown state US ZZ', implode('; ', $problems));
	pg_assert_contains('0 base currencies', implode('; ', $problems));
	pg_assert_same(array('no country', 'no transit_days', 'no states', 'no currencies', 'no tax_zones', 'no config'), pg_install_region_problems(array()));
}

function test_install_region_names_are_written_in_the_site_language()
{
	$turkish = implode("\n", pg_install_region_statements(pg_install_region_data('tr'), 'tr'));
	pg_assert_contains("'Türkiye Satış Vergisi', '20.000'", $turkish);
	pg_assert_contains("'Türk Lirası', 'TRY'", $turkish);
	pg_assert_contains("UPDATE countries SET default_selected = 1 WHERE code = 'TR'", $turkish);

	$english = implode("\n", pg_install_region_statements(pg_install_region_data('default'), 'en'));
	pg_assert_contains("'Texas Sales Tax', '8.250'", $english);
	pg_assert_contains("'US Dollar', 'USD'", $english);
	pg_assert_contains("timezone = 'US/Central'", $english);
}

function test_install_region_links_follow_their_zone()
{
	$statements = pg_install_region_statements(pg_install_region_data('default'), 'en');
	$zone = null;

	foreach ($statements as $index => $statement) {
		if (strpos($statement, 'INSERT INTO tax_zones ') === 0) {
			$zone = $index;
		}
	}

	pg_assert_contains('INSERT INTO tax_zones_countries_xref', $statements[$zone + 1]);
	pg_assert_contains("countries.code = 'US' AND states.code IN ('TX')", $statements[$zone + 2]);
	pg_assert_contains('UPDATE config SET ', end($statements));
}
