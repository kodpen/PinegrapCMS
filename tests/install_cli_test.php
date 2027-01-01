<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the installation from the command line (includes/install_cli.php):
 * how the PG_INSTALL_* variables become the fields of the installation form,
 * which values are refused before anything is installed, and how a step of
 * the installer is printed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/install_cli.php');

// config_file_test_values_of(): runs a config.php in a separate process.
require_once(__DIR__ . '/config_file_test.php');

// The starter sites as install/index.php hands them over: folder => language.
function install_cli_test_starters()
{
	return array('turkish_default' => 'tr', 'english_default' => 'en');
}

// The variables a complete installation needs.
function install_cli_test_env()
{
	return array(
		'PG_INSTALL_DB_HOST' => 'db',
		'PG_INSTALL_DB_NAME' => 'pinegrap',
		'PG_INSTALL_DB_USER' => 'pinegrap',
		'PG_INSTALL_DB_PASSWORD' => 'secret',
		'PG_INSTALL_ADMIN_EMAIL' => 'admin@example.test',
		'PG_INSTALL_ADMIN_PASSWORD' => 'Admin-pass-1',
	);
}

// The fields are the ones the installation screen posts for a new site, the confirmation
// fields repeat the e-mail address and the password, and no confirmation e-mail is sent.
function test_install_cli_read_fills_the_form_fields()
{
	$read = install_cli_read(install_cli_test_env(), array(), install_cli_test_starters());

	pg_assert_same(array(), $read['problems'], 'no problems');

	pg_assert_same(array(
		'submit' => '1',
		'install_type' => 'install',
		'install_from_folder' => 'english_default',
		'default_software_language' => 'en',
		'db_host' => 'db',
		'db_username' => 'pinegrap',
		'db_password' => 'secret',
		'db_database' => 'pinegrap',
		'admin_username' => 'admin',
		'admin_email_address' => 'admin@example.test',
		'admin_confirm_email_address' => 'admin@example.test',
		'admin_password' => 'Admin-pass-1',
		'admin_confirm_password' => 'Admin-pass-1',
		'send_email' => 'false',
	), $read['fields']);

	pg_assert_same(array(
		'starter' => 'english_default',
		'language' => 'en',
		'hostname' => 'localhost',
		'scheme' => '',
		'path' => '/',
		'server_software' => '',
	), $read['settings']);
}

// Each required variable is named when it is missing; an empty one counts as missing.
function test_install_cli_read_names_missing_variables()
{
	$read = install_cli_read(array('PG_INSTALL_DB_HOST' => '  ', 'PG_INSTALL_DB_PASSWORD' => 'x'), array(), install_cli_test_starters());

	pg_assert_same(array(
		'PG_INSTALL_DB_HOST is not set.',
		'PG_INSTALL_DB_NAME is not set.',
		'PG_INSTALL_DB_USER is not set.',
		'PG_INSTALL_ADMIN_EMAIL is not set.',
		'PG_INSTALL_ADMIN_PASSWORD is not set.',
	), $read['problems']);
}

// An administrator e-mail address that is not one is refused before anything is installed:
// it becomes the site's own address and the fallback recipient of the operations alerts.
function test_install_cli_read_refuses_an_admin_email_that_is_not_one()
{
	$env = install_cli_test_env();
	$env['PG_INSTALL_ADMIN_EMAIL'] = 'not-an-email';

	pg_assert_same(array('PG_INSTALL_ADMIN_EMAIL must be an e-mail address, such as admin@example.com.'), install_cli_read($env, array(), install_cli_test_starters())['problems']);

	$env['PG_INSTALL_ADMIN_EMAIL'] = 'yönetici@örnek.test';
	pg_assert_same(1, count(install_cli_read($env, array(), install_cli_test_starters())['problems']), 'what the browser field refuses is refused here too');

	$env['PG_INSTALL_ADMIN_EMAIL'] = 'Admin.Name+site@example.co.uk';
	pg_assert_same(array(), install_cli_read($env, array(), install_cli_test_starters())['problems'], 'an ordinary address');
}

// The installer writes the site's path next to its host name, so a job run from the command
// line before the site is first opened (CLI PATH comes from config.path) links to the site,
// not to the starter dump's /dev/.
function test_install_writes_the_site_path()
{
	$installer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains('db_q("UPDATE config SET url_scheme = ?, hostname = ?, path = ?", array(pg_install_url_scheme($install_scheme, $install_plain), (string) $_SERVER[\'HTTP_HOST\'], (string) PATH))', $installer, 'scheme, hostname and path in one update');
}

// A data/config.php that names the database fills in the database variables that are not set;
// a variable that is set wins.
function test_install_cli_read_takes_the_database_from_the_config()
{
	$env = install_cli_test_env();

	unset($env['PG_INSTALL_DB_HOST'], $env['PG_INSTALL_DB_NAME'], $env['PG_INSTALL_DB_PASSWORD']);

	$read = install_cli_read($env, array(
		'PG_INSTALL_DB_HOST' => 'localhost',
		'PG_INSTALL_DB_NAME' => 'site',
		'PG_INSTALL_DB_USER' => 'config-user',
		'PG_INSTALL_DB_PASSWORD' => 'config-pass',
	), install_cli_test_starters());

	pg_assert_same(array(), $read['problems'], 'no problems');
	pg_assert_same('localhost', $read['fields']['db_host'], 'host from the config');
	pg_assert_same('site', $read['fields']['db_database'], 'name from the config');
	pg_assert_same('pinegrap', $read['fields']['db_username'], 'user from the variable');
	pg_assert_same('config-pass', $read['fields']['db_password'], 'password from the config');
}

// A quote, a backslash or a closing tag in a database value is taken as it is: the installer writes the
// values into data/config.php with pg_config_install_content(), which reads them back unchanged.
function test_install_cli_read_takes_quotes_in_database_values()
{
	$fields = array(
		'PG_INSTALL_DB_HOST' => 'db_host',
		'PG_INSTALL_DB_NAME' => 'db_database',
		'PG_INSTALL_DB_USER' => 'db_username',
		'PG_INSTALL_DB_PASSWORD' => 'db_password'
	);

	foreach ($fields as $name => $field) {

		foreach (array("it's", 'back\\slash', 'ends\\', 'x?>y') as $value) {

			$env = install_cli_test_env();

			$env[$name] = $value;

			$read = install_cli_read($env, array(), install_cli_test_starters());

			pg_assert_same(array(), $read['problems'], $name . ' = ' . $value);
			pg_assert_same($value, $read['fields'][$field], $name . ' = ' . $value . ' in the form');

		}

	}

	// The administrator's values go into queries through escape(), not into the file.
	$env = install_cli_test_env();

	$env['PG_INSTALL_ADMIN_PASSWORD'] = "o'neil\\1";

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same(array(), $read['problems'], 'quote in the administrator password');
	pg_assert_same("o'neil\\1", $read['fields']['admin_password']);
}

// The fields the command line fills in become a data/config.php that defines the database the
// variables named, quotes and backslashes included.
function test_install_cli_fields_write_a_config_that_runs()
{
	$env = install_cli_test_env();

	$env['PG_INSTALL_DB_HOST'] = "db'host";
	$env['PG_INSTALL_DB_USER'] = 'user\\';
	$env['PG_INSTALL_DB_PASSWORD'] = "p'a\\ss?>\\";
	$env['PG_INSTALL_DB_NAME'] = 'site';

	$fields = install_cli_read($env, array(), install_cli_test_starters())['fields'];

	$content = pg_config_install_content(function ($name) use ($fields) {
		return isset($fields[$name]) ? $fields[$name] : '';
	}, '0123456789abcdef0123456789abcdef');

	pg_assert_same(array(
		'DB_HOST' => "db'host",
		'DB_USERNAME' => 'user\\',
		'DB_PASSWORD' => "p'a\\ss?>\\",
		'DB_DATABASE' => 'site',
		'DEFAULT_SOFTWARE_LANGUAGE' => 'en',
	), config_file_test_values_of($content, array('DB_HOST', 'DB_USERNAME', 'DB_PASSWORD', 'DB_DATABASE', 'DEFAULT_SOFTWARE_LANGUAGE'), 'command line'));
}

// The starter site must be one that is there, and the language follows it unless it is set.
function test_install_cli_read_starter_and_language()
{
	$env = install_cli_test_env();

	$env['PG_INSTALL_STARTER'] = 'turkish_default';

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same(array(), $read['problems'], 'no problems');
	pg_assert_same('turkish_default', $read['fields']['install_from_folder']);
	pg_assert_same('tr', $read['fields']['default_software_language'], 'language of the starter site');

	$env['PG_INSTALL_LANGUAGE'] = 'en';

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same('en', $read['fields']['default_software_language'], 'language set');

	$env['PG_INSTALL_LANGUAGE'] = 'it';

	$env['PG_INSTALL_STARTER'] = 'my_backup';

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same(array(
		'PG_INSTALL_STARTER is my_backup; the starter sites here are turkish_default, english_default.',
		'PG_INSTALL_LANGUAGE must be en or tr or de or es or fr.',
	), $read['problems']);

	$read = install_cli_read(install_cli_test_env(), array(), array());

	pg_assert_same(array('PG_INSTALL_STARTER is english_default; the starter sites here are missing from data/backups.'), $read['problems'], 'no starter sites');
}

// turkish_default with no such folder is an old name: english_default with the language Turkish,
// one note, no problem. A turkish_default folder still there is installed as it is.
function test_install_cli_read_old_turkish_starter_name()
{
	$env = install_cli_test_env();

	$env['PG_INSTALL_STARTER'] = 'turkish_default';

	$english_only = array('english_default' => 'en');

	$read = install_cli_read($env, array(), $english_only);

	pg_assert_same(array(), $read['problems'], 'the run does not fail');
	pg_assert_same('english_default', $read['fields']['install_from_folder'], 'the classic sample site');
	pg_assert_same('english_default', $read['settings']['starter']);
	pg_assert_same('tr', $read['fields']['default_software_language'], 'software language Turkish');
	pg_assert_same('tr', $read['settings']['language']);
	pg_assert_same(array('PG_INSTALL_STARTER turkish_default is an old name: english_default is installed, and its sample content is English.'), $read['notes'], 'one line');

	$env['PG_INSTALL_LANGUAGE'] = 'en';

	$read = install_cli_read($env, array(), $english_only);

	pg_assert_same('en', $read['fields']['default_software_language'], 'PG_INSTALL_LANGUAGE wins');
	pg_assert_same('english_default', $read['fields']['install_from_folder']);
	pg_assert_same(1, count($read['notes']), 'the note stays');

	unset($env['PG_INSTALL_LANGUAGE']);

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same('turkish_default', $read['fields']['install_from_folder'], 'a folder still in data/backups');
	pg_assert_same(array(), $read['notes'], 'no note for a folder that is there');

	$read = install_cli_read($env, array(), array());

	pg_assert_same(array('PG_INSTALL_STARTER is turkish_default; the starter sites here are missing from data/backups.'), $read['problems'], 'no starter sites at all');

	$read = install_cli_read(install_cli_test_env(), array(), $english_only);

	pg_assert_same(array(), $read['notes'], 'no note for english_default');
	pg_assert_same('en', $read['fields']['default_software_language']);
}

// The help text names english_default alone.
function test_install_cli_usage_names_english_default_alone()
{
	$usage = install_cli_usage();

	pg_assert_contains('english_default', $usage);
	pg_assert_false(strpos($usage, 'turkish_default') !== false, 'the old name is not offered');
}

// The address, the path and the web server go into the settings, as the request would carry them.
function test_install_cli_read_address_and_server()
{
	$env = install_cli_test_env();

	$env['PG_INSTALL_HOSTNAME'] = 'localhost:8080';

	$env['PG_INSTALL_PATH'] = 'shop';

	$env['PG_INSTALL_WEB_SERVER'] = 'NGINX';

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same(array(), $read['problems'], 'no problems');
	pg_assert_same('localhost:8080', $read['settings']['hostname']);
	pg_assert_same('/shop/', $read['settings']['path']);
	pg_assert_same('nginx', $read['settings']['server_software']);

	$env['PG_INSTALL_WEB_SERVER'] = 'iis';

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same('Microsoft-IIS', $read['settings']['server_software'], 'iis');

	$env['PG_INSTALL_HOSTNAME'] = 'example.com/admin';

	$env['PG_INSTALL_PATH'] = '/a/../b';

	$env['PG_INSTALL_WEB_SERVER'] = 'caddy';

	$read = install_cli_read($env, array(), install_cli_test_starters());

	pg_assert_same(array(
		'PG_INSTALL_HOSTNAME must be a host name with an optional :port, such as localhost:8080.',
		'PG_INSTALL_PATH must be a URL path such as / or /shop/.',
		'PG_INSTALL_WEB_SERVER must be apache, nginx or iis.',
	), $read['problems']);
}

function test_install_cli_hostname_valid()
{
	foreach (array('localhost', 'localhost:8080', 'example.com', 'shop.example.com.tr', '127.0.0.1:8089', '[::1]:8080', '[2001:db8::1]', 'a') as $hostname) {
		pg_assert_true(install_cli_hostname_valid($hostname), $hostname);
	}

	foreach (array('', 'example.com/', 'user@example.com', 'example.com:', 'example.com:123456', '-example.com', 'example.com-', 'exa mple.com', "example.com\n", 'http://example.com') as $hostname) {
		pg_assert_false(install_cli_hostname_valid($hostname), var_export($hostname, true));
	}
}

function test_install_cli_path()
{
	pg_assert_same('/', install_cli_path(''), 'empty');
	pg_assert_same('/', install_cli_path('/'), 'root');
	pg_assert_same('/', install_cli_path('//'), 'slashes only');
	pg_assert_same('/shop/', install_cli_path('/shop'), 'no trailing slash');
	pg_assert_same('/shop/', install_cli_path('shop/'), 'no leading slash');
	pg_assert_same('/a/b-c_d.e~f/', install_cli_path('/a//b-c_d.e~f/'), 'segments');

	foreach (array('/..', '/a/./b', '/a b/', '/ürün/', '/a%20b/', '/a?b', '/a#b', '\\a', "/shop\n") as $path) {
		pg_assert_same('', install_cli_path($path), $path);
	}
}

// The screen's messages carry markup and entities; the command line prints one line of text.
function test_install_cli_text()
{
	pg_assert_same('The site was not changed: it is <kept> & "safe".', install_cli_text("The site was <b>not</b> changed:<br>it is &lt;kept&gt; &amp; &quot;safe&quot;."));
	pg_assert_same('a b c', install_cli_text("  a\n\tb  <br/>c "));
	pg_assert_same('', install_cli_text(''));
}

// A step as the screen's console prints it: seconds, the label, then the detail.
function test_install_cli_step_line()
{
	pg_assert_same('[  0.0 s] Connected to the database: pinegrap@db', install_cli_step_line(0.01, 'Connected to the database', 'pinegrap@db'));
	pg_assert_same('[ 12.3 s] Wrote the configuration', install_cli_step_line(12.34, 'Wrote the configuration'));
	pg_assert_same('[123.5 s] warning: No files: kept', install_cli_step_line(123.45, 'No files', 'kept', 'warning'));
	pg_assert_same('[1234.0 s] error: Version 2026.11.0 failed: Table x — ALTER TABLE x', install_cli_step_line(1234, 'Version 2026.11.0 failed', 'Table x — ALTER TABLE x', 'error'));
}

// The country and the time zone are posted when they are set, and only then.
function test_install_cli_read_country_and_time_zone()
{
	$env = install_cli_test_env();
	$unasked = install_cli_read($env, array(), install_cli_test_starters());
	$fields = $unasked['fields'];
	pg_assert_same(array(), $unasked['notes']);
	pg_assert_true(!isset($fields['install_country']) && !isset($fields['install_timezone']), 'neither is posted unasked');

	$read = install_cli_read($env + array('PG_INSTALL_COUNTRY' => ' de ', 'PG_INSTALL_TIMEZONE' => 'Asia/Tokyo'), array(), install_cli_test_starters());
	pg_assert_same(array(), $read['problems']);
	pg_assert_same('DE', $read['fields']['install_country']);
	pg_assert_same('Asia/Tokyo', $read['fields']['install_timezone'], 'another country\'s time zone is the person\'s own');

	pg_assert_same(1, count($read['notes']), 'one line says what the classic sample site keeps');
	pg_assert_contains('keeps its own country', $read['notes'][0]);
	pg_assert_contains('PG_INSTALL_COUNTRY only decides whether its checkout asks for the Turkish legal documents', $read['notes'][0], 'and what the country is still read for');
	pg_assert_same(1, count(install_cli_read($env + array('PG_INSTALL_TIMEZONE' => 'Asia/Tokyo'), array(), install_cli_test_starters())['notes']), 'the time zone alone');

	foreach (array('Germany', 'AN', 'XX', '../tr', '419') as $country) {
		$problems = install_cli_read($env + array('PG_INSTALL_COUNTRY' => $country), array(), install_cli_test_starters())['problems'];
		pg_assert_same(1, count($problems), $country);
		pg_assert_contains('PG_INSTALL_COUNTRY', $problems[0]);
	}

	foreach (array('Mars/Olympus', '+03:00', 'CEST') as $timezone) {
		$problems = install_cli_read($env + array('PG_INSTALL_TIMEZONE' => $timezone), array(), install_cli_test_starters())['problems'];
		pg_assert_same(1, count($problems), $timezone);
		pg_assert_contains('PG_INSTALL_TIMEZONE', $problems[0]);
	}
}

// The usage text names every variable that is read.
function test_install_cli_usage_lists_every_variable()
{
	$usage = install_cli_usage();

	pg_assert_contains('php pinegrap/install/index.php install', $usage);

	foreach (array_keys(install_cli_variables()) as $name) {
		pg_assert_contains('  ' . $name . ' ', $usage, $name);
	}

	pg_assert_same(17, count(install_cli_variables()), 'variables');

	foreach (array('PG_INSTALL_DESIGN', 'PG_INSTALL_COUNTRY', 'PG_INSTALL_TIMEZONE') as $name) {
		pg_assert_true(isset(install_cli_variables()[$name]), $name);
	}

	pg_assert_contains('later', install_cli_variables()['PG_INSTALL_DESIGN'], 'the one value it takes');
}

// PG_INSTALL_DESIGN puts the installation on the screen's own path for a new site: the baseline,
// the words of the language and the region of the country.
function test_install_cli_read_design_later()
{
	$env = install_cli_test_env() + array('PG_INSTALL_DESIGN' => ' Later ', 'PG_INSTALL_COUNTRY' => 'jp', 'PG_INSTALL_TIMEZONE' => 'Asia/Tokyo', 'PG_INSTALL_LANGUAGE' => 'de');

	$read = install_cli_read($env, array(), array('english_default' => 'en'));

	pg_assert_same(array(), $read['problems'], 'no problems');
	pg_assert_same(array(), $read['notes'], 'the country and the time zone are used: no note');
	pg_assert_same('later', $read['fields']['design_template']);
	pg_assert_same('JP', $read['fields']['install_country']);
	pg_assert_same('Asia/Tokyo', $read['fields']['install_timezone']);
	pg_assert_same('de', $read['fields']['default_software_language'], 'the words\' language');
	pg_assert_same('de', $read['settings']['language']);

	// As the installer reads them.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_region.php');

	pg_assert_true(pg_install_from_baseline('en', $read['fields']['design_template'], true), 'starts from the baseline');

	$region = pg_install_region_for_country(pg_install_region_country('de', $read['fields']['install_country']), $read['fields']['install_timezone']);

	pg_assert_same('JP', $region['country']);
	pg_assert_same('JPY', $region['currencies'][0]['code']);
	pg_assert_same(array(), $region['tax_zones']);
	pg_assert_same('Asia/Tokyo', $region['config']['timezone']);

	$read = install_cli_read(install_cli_test_env() + array('PG_INSTALL_DESIGN' => 'later'), array(), array('english_default' => 'en'));

	pg_assert_same(array(), $read['problems'], 'the country and the time zone are optional');
	pg_assert_true(!isset($read['fields']['install_country']) && !isset($read['fields']['install_timezone']), 'then the language\'s home country');
}

// Nobody sees the problem report's question on the command line: the report stays off
// unless the variable asks for it, with a design and without one.
function test_install_cli_read_problem_report()
{
	$asked = array('problem_report_question', 'problem_report_on', 'problem_report_identity');

	foreach (array(array(), array('PG_INSTALL_PROBLEM_REPORT' => ''), array('PG_INSTALL_DESIGN' => 'later')) as $env) {
		$read = install_cli_read(install_cli_test_env() + $env, array(), install_cli_test_starters());
		pg_assert_same(array(), array_intersect($asked, array_keys($read['fields'])), 'not posted unasked');
	}

	foreach (array('anonymous' => '1', ' Domain ' => '2') as $value => $identity) {
		$read = install_cli_read(install_cli_test_env() + array('PG_INSTALL_PROBLEM_REPORT' => $value), array(), install_cli_test_starters());
		pg_assert_same(array(), $read['problems'], $value);
		pg_assert_same(array(), $read['notes'], $value);
		pg_assert_same(array('1', '1', $identity), array($read['fields']['problem_report_question'], $read['fields']['problem_report_on'], $read['fields']['problem_report_identity']), $value);
	}

	foreach (array('1', 'yes', 'off') as $value) {
		$problems = install_cli_read(install_cli_test_env() + array('PG_INSTALL_PROBLEM_REPORT' => $value), array(), install_cli_test_starters())['problems'];
		pg_assert_same(1, count($problems), $value);
		pg_assert_contains('PG_INSTALL_PROBLEM_REPORT', $problems[0]);
	}
}

// Without PG_INSTALL_DESIGN, or with an empty one as Docker passes it, the form is the one the
// command line always posted.
function test_install_cli_read_without_a_design_posts_what_it_always_did()
{
	$plain = install_cli_read(install_cli_test_env(), array(), install_cli_test_starters());

	pg_assert_false(isset($plain['fields']['design_template']), 'no answer to the Design step');
	pg_assert_same($plain, install_cli_read(install_cli_test_env() + array('PG_INSTALL_DESIGN' => '', 'PG_INSTALL_COUNTRY' => '', 'PG_INSTALL_TIMEZONE' => ''), array(), install_cli_test_starters()));
}

// A value it does not take is refused by name, a template's key included: each shipped template
// has widgets whose layouts the editor builds in the browser.
function test_install_cli_read_refuses_another_design()
{
	foreach (array('pinegrap-store', 'standard', 'none', '../later') as $design) {
		$problems = install_cli_read(install_cli_test_env() + array('PG_INSTALL_DESIGN' => $design), array(), install_cli_test_starters())['problems'];
		pg_assert_same(1, count($problems), $design);
		pg_assert_contains('PG_INSTALL_DESIGN must be later', $problems[0], $design);
	}

	$index = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/index.json'), true);

	pg_assert_true(count($index) > 0, 'templates');

	foreach ($index as $id => $entry) {
		pg_assert_true(count($entry['starter_kinds']) > 0, $id . ' installs without a browser: PG_INSTALL_DESIGN could take it');
	}
}

// The classic sample site keeps its own region, so the two are not taken together.
function test_install_cli_read_refuses_a_starter_with_a_design()
{
	foreach (array('english_default', 'turkish_default') as $starter) {
		$problems = install_cli_read(install_cli_test_env() + array('PG_INSTALL_DESIGN' => 'later', 'PG_INSTALL_STARTER' => $starter), array(), array('english_default' => 'en'))['problems'];
		pg_assert_same(1, count($problems), $starter);
		pg_assert_contains('PG_INSTALL_STARTER', $problems[0]);
		pg_assert_contains('PG_INSTALL_DESIGN', $problems[0]);
	}

	pg_assert_same(array(), install_cli_read(install_cli_test_env() + array('PG_INSTALL_DESIGN' => 'later', 'PG_INSTALL_STARTER' => ''), array(), array('english_default' => 'en'))['problems'], 'an empty one is not set');
}

// The install service of the compose file hands the optional variables to the installer.
function test_install_cli_docker_passes_the_variables()
{
	$compose = (string) file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/docker/docker-compose.yml');

	foreach (array('PG_INSTALL_DESIGN', 'PG_INSTALL_COUNTRY', 'PG_INSTALL_TIMEZONE', 'PG_INSTALL_SCHEME') as $name) {
		pg_assert_contains('      ' . $name . ': ${' . $name . ':-}' . "\n", str_replace("\r", '', $compose), $name);
		pg_assert_contains('#   ' . $name . ' ', $compose, $name . ' in the header');
	}
}

// PG_INSTALL_SCHEME says that the site is on https. Not set, nothing is said and the installer
// records what it always did.
function test_install_cli_read_scheme()
{
	$read = function ($set) {
		return install_cli_read($set + install_cli_test_env(), array(), install_cli_test_starters());
	};

	foreach (array(array(), array('PG_INSTALL_SCHEME' => '')) as $unset) {
		pg_assert_same('', $read($unset)['settings']['scheme'], 'not set');
		pg_assert_same(array(), $read($unset)['problems']);
		pg_assert_same(array(), $read($unset)['notes']);
	}

	$https = $read(array('PG_INSTALL_SCHEME' => 'HTTPS', 'PG_INSTALL_HOSTNAME' => 'example.com'));
	pg_assert_same(array(), $https['problems']);
	pg_assert_same('https://', $https['settings']['scheme']);
	pg_assert_same('example.com', $https['settings']['hostname']);
	pg_assert_same(1, count($https['notes']), 'the redirect that is not switched on is said');

	// The note and the usage text both say what https asks for, what the line does and the way back.
	foreach (array($https['notes'][0], install_cli_variables()['PG_INSTALL_SCHEME']) as $text) {
		foreach (array('cannot be signed in to until', 'REQUIRE_SECURE_MODE', 'take it out once the certificate works', 'url_scheme', 'set to http://') as $part) {
			pg_assert_contains($part, $text);
		}
	}

	$http = $read(array('PG_INSTALL_SCHEME' => 'http'));
	pg_assert_same('http://', $http['settings']['scheme']);
	pg_assert_same(array(), $http['problems'], 'http needs no host name');
	pg_assert_same(array(), $http['notes']);

	foreach (array('https://', 'ftp', 'on') as $wrong) {
		pg_assert_same(array('PG_INSTALL_SCHEME must be http or https.'), $read(array('PG_INSTALL_SCHEME' => $wrong))['problems'], $wrong);
	}

	pg_assert_same(1, count($read(array('PG_INSTALL_SCHEME' => 'https'))['problems']), 'https without a host name');
}

// The scheme's own port is not part of the address a browser sends; the other scheme's is a
// contradiction.
function test_install_cli_read_scheme_and_port()
{
	$read = function ($scheme, $hostname) {
		return install_cli_read(array('PG_INSTALL_SCHEME' => $scheme, 'PG_INSTALL_HOSTNAME' => $hostname) + install_cli_test_env(), array(), install_cli_test_starters());
	};

	foreach (array(
		array('https', 'example.com:443', 'example.com'),
		array('http', 'example.com:80', 'example.com'),
		array('https', 'example.com:8443', 'example.com:8443'),
		array('http', 'localhost:8080', 'localhost:8080'),
		array('https', '[2001:db8::1]:443', '[2001:db8::1]'),
		array('https', '[2001:db8::443]', '[2001:db8::443]'),
		array('', 'example.com:443', 'example.com:443'),
	) as $case) {
		$found = $read($case[0], $case[1]);
		pg_assert_same(array(), $found['problems'], implode(' ', $case));
		pg_assert_same($case[2], $found['settings']['hostname'], implode(' ', $case));
	}

	pg_assert_same(1, count($read('https', 'example.com:80')['problems']), 'https on port 80');
	pg_assert_same(1, count($read('http', 'example.com:443')['problems']), 'http on port 443');
}

// https alone must not send every plain request to an address whose certificate may not be there
// yet: data/config.php says so, and still runs.
function test_install_cli_config_keeps_http_open()
{
	$content = install_cli_config_content("<?php\ndefine('DB_HOST', 'db');\n?>", 'https://');

	pg_assert_contains("define('REQUIRE_SECURE_MODE', false);", $content);
	pg_assert_true(strpos($content, 'REQUIRE_SECURE_MODE') < strrpos($content, '?>'), 'before the closing tag');
	pg_assert_same("<?php\n?>", install_cli_config_content("<?php\n?>", 'http://'));
	pg_assert_same("<?php\n?>", install_cli_config_content("<?php\n?>", ''), 'not set');

	// Not set, the installer keeps the scheme of the request and of the loaded site.
	$installer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	pg_assert_contains("(\$install_cli_settings['scheme'] !== '')) ? \$install_cli_settings['scheme'] : db_value(\"SELECT url_scheme FROM config\")", $installer);
	pg_assert_contains("if (\$install_cli_settings['scheme'] !== '') {", $installer);
}
