<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The install baseline's reader (includes/fn/install_baseline.php): its
 * statements, its version, and what makes it wrong; and the committed
 * includes/install/baseline.sql passes, which is CI's check of the file
 * (tools/check_install_baseline.php reports the same problems).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_baseline.php');

// The rows of versions.php, read as text: including the file needs the
// installer's constant, which changes how the test run reports a query error.
function install_baseline_test_versions()
{
	preg_match_all("/^\\s*'([0-9][0-9.]*)',/m", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/versions.php'), $match);
	return $match[1];
}

// One column's value in the committed file's config row.
function install_baseline_test_config($sql, $column)
{
	foreach (pg_install_baseline_statements($sql) as $statement) {
		if (preg_match('/^INSERT INTO `config` \(([^)]*)\) VALUES\s*\((.*)\)$/s', $statement['sql'], $match) === 1) {
			$names = explode(',', str_replace('`', '', $match[1]));
			preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'|NULL/s", $match[2], $values);
			pg_assert_same(count($names), count($values[0]), 'a value a column');

			return $values[1][array_search($column, $names, true)];
		}
	}

	return null;
}

function install_baseline_test_sample($version = '2026.4.10', $rows = '')
{
	return "-- Pinegrap install baseline\n-- version: $version\n\n"
		. "CREATE TABLE `config` (`version` varchar(20), `title` text) ENGINE=InnoDB;\n"
		. "INSERT INTO `config` (`version`,`title`) VALUES\n('$version','a; b \\' c');\n"
		. "CREATE TABLE `page` (`page_id` int) ENGINE=InnoDB;\n" . $rows;
}

// The build's own highest account number would make a new site's first
// account start after it.
function test_install_baseline_keeps_no_account_number()
{
	pg_assert_same(false, strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'), 'user_number_highest'));
}

function test_install_baseline_statements_split_outside_quotes()
{
	$statements = pg_install_baseline_statements("-- a comment; not a statement\nCREATE TABLE `a;b` (x int);\n\nINSERT INTO `a;b` VALUES ('x;\\'y'),('z');\n-- end\n");
	pg_assert_same(2, count($statements));
	pg_assert_same('CREATE TABLE `a;b` (x int)', $statements[0]['sql']);
	pg_assert_same("INSERT INTO `a;b` VALUES ('x;\\'y'),('z')", $statements[1]['sql']);
	pg_assert_false($statements[1]['open']);

	$open = pg_install_baseline_statements("INSERT INTO `a` VALUES ('x);\n");
	pg_assert_same(1, count($open));
	pg_assert_true($open[0]['open'], 'an unclosed quote leaves the statement open');
	pg_assert_true(pg_install_baseline_statements("CREATE TABLE `a` (x int)")[0]['open'], 'no semicolon');
}

function test_install_baseline_version_from_the_header()
{
	pg_assert_same('2026.4.10', pg_install_baseline_version(install_baseline_test_sample()));
	pg_assert_same('', pg_install_baseline_version("CREATE TABLE `a` (x int);\n"));
}

function test_install_baseline_problems()
{
	$versions = array('2026.4.9', '2026.4.10', '2026.11.0');

	pg_assert_same(array(), pg_install_baseline_problems(install_baseline_test_sample(), $versions), 'a sound file');
	pg_assert_same(array('The baseline is empty.'), pg_install_baseline_problems(" \n", $versions));

	$problems = pg_install_baseline_problems(install_baseline_test_sample('2026.11.0'), $versions);
	pg_assert_contains('not a released one: 2026.11.0 is open', implode("\n", $problems), 'the open version');
	$problems = pg_install_baseline_problems(install_baseline_test_sample('2025.1.0'), $versions);
	pg_assert_contains('not in versions.php', implode("\n", $problems));
	$problems = pg_install_baseline_problems(str_replace('-- version: 2026.4.10', '', install_baseline_test_sample()), $versions);
	pg_assert_contains('names no version', implode("\n", $problems));

	$problems = pg_install_baseline_problems(install_baseline_test_sample('2026.4.10', "INSERT INTO `page` (`page_id`) VALUES\n('1');\n"), $versions);
	pg_assert_same(array('Statement 4 holds rows of page, a table the baseline leaves empty.'), $problems, 'a row of a content table');

	$problems = pg_install_baseline_problems(install_baseline_test_sample('2026.4.10', "INSERT INTO `states` (`id`) VALUES ('1');\n"), $versions);
	pg_assert_contains('fills table states before it is created', implode("\n", $problems));
	pg_assert_contains('states, a table the baseline leaves empty', implode("\n", $problems), 'a region row');

	$problems = pg_install_baseline_problems(install_baseline_test_sample('2026.4.10', "DROP TABLE `page`;\nCREATE TABLE `page` (x int);\n"), $versions);
	pg_assert_contains('neither CREATE TABLE nor INSERT INTO', implode("\n", $problems));
	pg_assert_contains('creates table page a second time', implode("\n", $problems));

	$problems = pg_install_baseline_problems(install_baseline_test_sample('2026.4.10', "INSERT INTO `config` (`title`) VALUES ('x);\n"), $versions);
	pg_assert_contains('is not closed', implode("\n", $problems));

	$problems = pg_install_baseline_problems(str_replace("('2026.4.10',", "('2026.4.9',", install_baseline_test_sample()), $versions);
	pg_assert_same(array('The config row does not carry version 2026.4.10.'), $problems);

	$problems = pg_install_baseline_problems("-- version: 2026.4.10\nCREATE TABLE `page` (x int);\n", $versions);
	pg_assert_same(array('The baseline has no config row.'), $problems);
}

// CI's check of the committed file: it parses, names a released version and
// holds no row of a content table.
function test_install_baseline_committed_file_is_sound()
{
	$file = pg_install_baseline_path();
	pg_assert_true(is_file($file), 'includes/install/baseline.sql is there');
	$sql = (string) pg_test_read_source($file);
	pg_assert_same(array(), pg_install_baseline_problems($sql, install_baseline_test_versions()));
	pg_assert_same('single recipient', install_baseline_test_config($sql, 'ecommerce_recipient_mode'), 'an order goes to one recipient');
	pg_assert_same('', install_baseline_test_config($sql, 'organization_address_1'), 'no sample address');
	pg_assert_contains('INSERT INTO `countries`', $sql, 'the countries a site runs on');
	pg_assert_false(strpos($sql, 'example.invalid') !== false, 'no address of the build\'s administrator');
}
