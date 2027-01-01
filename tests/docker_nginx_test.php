<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * docker/nginx.conf carries the rules the installer writes for nginx
 * (pg_server_config_default('nginx')), so that the Docker image protects the
 * same folders a host does. A rule added to includes/server_config.php fails
 * here until it is in the image's server block too.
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

// The directive lines of a configuration: comments and blank lines dropped,
// indentation removed.
function docker_nginx_test_directives($text)
{
	$lines = array();

	foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
		$line = trim($line);

		if (($line === '') || ($line[0] === '#')) {
			continue;
		}

		$lines[] = $line;
	}

	return $lines;
}

function docker_nginx_test_conf()
{
	$path = dirname(PG_FUNCTIONS_DIR) . '/docker/nginx.conf';

	return is_file($path) ? (string) pg_test_read_source($path) : '';
}

// The index of the location that hands .php addresses to the app service, or
// false: the regular expression location whose block carries fastcgi_pass.
function docker_nginx_test_php_location($directives)
{
	$location = false;

	foreach ($directives as $i => $line) {
		if (strpos($line, 'location ') === 0) {
			$location = $i;
		} elseif (($line === 'fastcgi_pass $pinegrap_app;') && ($location !== false)) {
			return $location;
		}
	}

	return false;
}

// Every directive of the installer's nginx sample is in the image's server
// block, in the same order (a location's order decides which one answers).
function test_docker_nginx_carries_installer_rules()
{
	$conf = docker_nginx_test_conf();
	pg_assert_true($conf !== '', 'docker/nginx.conf exists');

	$sample = docker_nginx_test_directives(pg_server_config_default('nginx'));
	pg_assert_true(count($sample) > 5, 'the sample has rules');

	// The sample is for a site at / in the folder pinegrap, as in the image.
	pg_assert_contains('location / {', $sample);

	$directives = docker_nginx_test_directives($conf);
	$position = -1;

	foreach ($sample as $line) {
		$found = -1;

		for ($i = $position + 1; $i < count($directives); $i++) {
			if ($directives[$i] === $line) {
				$found = $i;
				break;
			}
		}

		pg_assert_true($found >= 0, 'in order: ' . $line);

		if ($found >= 0) {
			$position = $found;
		}
	}
}

// PHP is reached only after the deny rules: the first regular expression
// location that matches answers, so data/ and includes/ never run.
function test_docker_nginx_php_after_deny_rules()
{
	$directives = docker_nginx_test_directives(docker_nginx_test_conf());

	$deny = array_search('location ~ ^/(pinegrap/)?(data|pinegrap/includes)/ {', $directives, true);
	$php = docker_nginx_test_php_location($directives);

	pg_assert_true(is_int($deny), 'deny rule present');
	pg_assert_true(is_int($php), 'PHP location present');
	pg_assert_true(is_int($deny) && is_int($php) && ($deny < $php), 'deny rule before the PHP location');
	pg_assert_contains('set $pinegrap_app app:9000;', $directives);
	pg_assert_contains('fastcgi_pass $pinegrap_app;', $directives);
}

// The external API (integration.php/products) and OAuth (oauth.php/token)
// carry the resource after the script name, in PATH_INFO. The PHP location has
// to take those addresses, split them and pass the rest on: otherwise
// location / sends them to the router and every API call answers the site's
// 404 page.
function test_docker_nginx_php_takes_path_info()
{
	$directives = docker_nginx_test_directives(docker_nginx_test_conf());
	$php = docker_nginx_test_php_location($directives);

	pg_assert_true(is_int($php), 'PHP location present');

	if (!is_int($php)) {
		return;
	}

	pg_assert_true(preg_match('/^location ~ (\S+) \{$/', $directives[$php], $match) == 1, 'PHP location is a regular expression');
	$pattern = '#' . str_replace('#', '\\#', $match[1]) . '#';

	foreach (array('/pinegrap/index.php', '/index.php', '/pinegrap/integration.php/products/12/inventory', '/pinegrap/oauth.php/token') as $address) {
		pg_assert_true(preg_match($pattern, $address) == 1, 'PHP location takes ' . $address);
	}

	pg_assert_true(preg_match($pattern, '/pinegrap/assets/php/readme.txt') == 0, 'PHP location leaves a folder named php alone');

	$split = '';

	foreach ($directives as $line) {
		if (preg_match('/^fastcgi_split_path_info (\S+);$/', $line, $found) == 1) {
			$split = '#' . str_replace('#', '\\#', $found[1]) . '#';
		}
	}

	pg_assert_true($split !== '', 'fastcgi_split_path_info present');

	if ($split !== '') {
		pg_assert_true((preg_match($split, '/pinegrap/integration.php/products/12', $parts) == 1) && ($parts[1] === '/pinegrap/integration.php') && ($parts[2] === '/products/12'), 'script and path split');
	}

	// try_files resets $fastcgi_path_info, so it is kept in a variable first.
	$kept = array_search('set $pinegrap_path_info $fastcgi_path_info;', $directives, true);
	$try = array_search('try_files $fastcgi_script_name /pinegrap/router.php$is_args$args;', $directives, true);

	pg_assert_true(is_int($kept) && is_int($try) && ($kept < $try), 'path info kept before try_files');
	pg_assert_contains('fastcgi_param PATH_INFO $pinegrap_path_info;', $directives);
}

// try_files hands the request on without its query unless the last address
// names it: a picture's ?w=, a feed's ?rss=true and a record's ?r= are lost.
function test_docker_nginx_router_gets_the_query()
{
	foreach (array('docker/nginx.conf' => docker_nginx_test_conf(), 'the sample' => pg_server_config_default('nginx')) as $name => $text) {
		$rules = preg_grep('/^try_files .*router\.php/', docker_nginx_test_directives($text));

		pg_assert_true(count($rules) >= 2, $name . ' sends missing files to the router');

		foreach ($rules as $rule) {
			pg_assert_true((bool) preg_match('/router\.php\$is_args\$args;$/', $rule), $name . ': ' . $rule);
		}
	}
}

// The sample cannot know the site's fastcgi_pass, so it shows the PHP location
// in its comments: the image's own, but for where PHP listens.
function test_docker_nginx_sample_shows_the_php_location()
{
	$conf = docker_nginx_test_directives(docker_nginx_test_conf());
	$image = array_slice($conf, (int) docker_nginx_test_php_location($conf));
	$image = array_slice($image, 0, (int) array_search('}', $image, true) + 1);

	$sample = (string) pg_server_config_default('nginx');
	$shown = docker_nginx_test_directives(preg_replace('/^# ?/m', '', (string) strstr($sample, '# location ~ \.php(/|$) {')));

	$listens = function ($line) {
		return (strpos($line, 'fastcgi_pass ') === 0) ? 'fastcgi_pass' : $line;
	};

	pg_assert_true(count($image) > 5, 'the image has one');
	pg_assert_same(array_map($listens, $image), array_map($listens, $shown));
}
