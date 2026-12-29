<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Jersey, Guernsey and the Isle of Man: a new site's lists hold
 * them, they stand in the shipping zone the United Kingdom stands in, and
 * the Isle of Man alone follows the tax zone of the United Kingdom
 * (pg_country_taxed_as(), pg_zone_address_zone_ids()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');

// Wherever a region file's shipping zone holds the United Kingdom it holds
// the three, and no tax zone names Jersey or Guernsey.
function test_crown_dependencies_stand_in_the_shipping_zone_of_the_united_kingdom()
{
	$with = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/regions/*.php') as $file) {
		$data = pg_install_region_data(basename($file, '.php'));

		foreach ($data['zones'] ?? array() as $name => $zone) {
			$has = in_array('GB', $zone['countries'], true);
			$with += $has ? 1 : 0;

			foreach (array('JE', 'GG', 'IM') as $code) {
				pg_assert_same($has, in_array($code, $zone['countries'], true), basename($file) . ' ' . $name . ' ' . $code);
			}
		}

		foreach ($data['tax_zones'] ?? array() as $zone) {
			foreach (array('JE', 'GG') as $code) {
				pg_assert_false(in_array($code, $zone['countries'] ?? array(), true), basename($file) . ' taxes ' . $code);
			}
		}
	}

	pg_assert_same(2, $with, 'the region files with an international zone');
}

// The sample site's dump holds the same rows as the baseline.
function test_crown_dependencies_are_in_the_sample_site()
{
	$dump = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/data/backups/english_default/sql.sql');
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match('/INSERT INTO `zones_countries_xref` VALUES ([^;]*);/', $dump, $links);

	foreach (array('JE' => array(295, 'Jersey'), 'GG' => array(296, 'Guernsey'), 'IM' => array(297, 'Isle of Man')) as $code => $row) {
		pg_assert_contains('(' . $row[0] . ",'" . $row[1] . "','" . $code . "',", $dump, $code);
		pg_assert_contains("('" . $row[0] . "','','" . $code . "',", $baseline, $code);
		pg_assert_contains('(3,' . $row[0] . ')', $links[1] ?? '', $code . ' in the zone of the United Kingdom');
	}
}

// Zone 1 taxes the United Kingdom, zone 2 ships to all four; zone 3 is
// a tax zone of the Isle of Man's own, added last.
function test_crown_dependencies_tax_follows_the_ruling()
{
	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_INIT_LOADED', true);
require $pg_dir . '/../tests/helpers/sqlite.php';
$GLOBALS['pdo'] = pg_test_sqlite();
function db_q_rows($sql, $params = array())
{
	$statement = $GLOBALS['pdo']->prepare($sql);
	$statement->execute($params);

	return $statement->fetchAll(PDO::FETCH_ASSOC);
}
require $pg_dir . '/includes/fn/forms.php';
foreach (array(
	'CREATE TABLE countries (id INTEGER, code TEXT)',
	'CREATE TABLE states (id INTEGER, code TEXT, name TEXT, country_id INTEGER)',
	'CREATE TABLE tax_zones (id INTEGER, tax_rate TEXT)',
	'CREATE TABLE tax_zones_countries_xref (tax_zone_id INTEGER, country_id INTEGER)',
	'CREATE TABLE tax_zones_states_xref (tax_zone_id INTEGER, state_id INTEGER)',
	'CREATE TABLE zones_countries_xref (zone_id INTEGER, country_id INTEGER)',
	'CREATE TABLE zones_states_xref (zone_id INTEGER, state_id INTEGER)',
	"INSERT INTO countries VALUES (240, 'GB'), (295, 'JE'), (296, 'GG'), (297, 'IM')",
	"INSERT INTO tax_zones VALUES (1, '20.000')",
	'INSERT INTO tax_zones_countries_xref VALUES (1, 240)',
	'INSERT INTO zones_countries_xref VALUES (2, 240), (2, 295), (2, 296)',
) as $sql) {
	$GLOBALS['pdo']->exec($sql);
}
$rates = function () {
	$rates = array();
	foreach (array('GB', 'JE', 'GG', 'IM') as $code) {
		$rates[$code] = get_tax_rate_for_address($code, 'Any county');
	}
	return $rates;
};
$answer = array('uk_zone' => $rates(), 'ships_im' => pg_zone_address_zone_ids('shipping', 'IM', ''), 'ships_je' => pg_zone_address_zone_ids('shipping', 'JE', ''));
$GLOBALS['pdo']->exec("INSERT INTO tax_zones VALUES (3, '5.000')");
$GLOBALS['pdo']->exec('INSERT INTO tax_zones_countries_xref VALUES (3, 297)');
$answer['own_zone'] = $rates();
$GLOBALS['pdo']->exec('DELETE FROM tax_zones_countries_xref');
$answer['no_zone'] = $rates();
echo json_encode($answer);
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('GB' => '20.000', 'JE' => false, 'GG' => false, 'IM' => '20.000'), $result['uk_zone'] ?? $result);
	pg_assert_same('5.000', $result['own_zone']['IM'], 'a tax zone that lists it wins');
	pg_assert_same(false, $result['own_zone']['JE']);
	pg_assert_same(array('GB' => false, 'JE' => false, 'GG' => false, 'IM' => false), $result['no_zone']);
	pg_assert_same(array(), $result['ships_im'], 'shipping is by the zones alone');
	pg_assert_same(array(2), $result['ships_je']);
}
