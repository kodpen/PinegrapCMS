<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The compression and static caching blocks of the web-root server rules
 * (includes/server_config.php): every default passes its own detects, a
 * repair adds what is missing at the right place, and a second repair adds
 * nothing. IIS gets one <staticContent> only, since a second one is a 500.19
 * for the whole site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What pg_server_config_repair() does to the text, without the file: every
// block whose detect misses is inserted at its anchor, in list order.
function server_config_blocks_test_repair($contents, $server)
{
	foreach (pg_server_config_blocks($server) as $block) {
		if (preg_match($block['detect'], $contents)) {
			continue;
		}

		$merged = ($server === 'iis')
			? pg_server_config_insert_iis($contents, $block)
			: pg_server_config_insert_apache($contents, $block);

		if ($merged !== null) {
			$contents = $merged;
		}
	}

	return $contents;
}

function server_config_blocks_test_xml_ok($contents)
{
	$previous = libxml_use_internal_errors(true);
	$ok = (simplexml_load_string($contents) !== false);
	libxml_clear_errors();
	libxml_use_internal_errors($previous);

	return $ok;
}

// The <clientCache> sits inside the one <staticContent>.
function server_config_blocks_test_cache_inside($contents)
{
	return (bool) preg_match('/<staticContent\b[^>]*>(?:(?!<\/staticContent>).)*<clientCache\b(?:(?!<\/staticContent>).)*<\/staticContent>/is', $contents);
}

function test_server_config_blocks_defaults_pass_their_detects()
{
	foreach (array('apache', 'iis', 'nginx') as $server) {
		$default = pg_server_config_default($server);

		foreach (pg_server_config_blocks($server) as $block) {
			pg_assert_true((bool) preg_match($block['detect'], $default), $server . ': ' . $block['key']);
		}
	}
}

function test_server_config_blocks_new_keys_are_recommended()
{
	foreach (array('apache', 'iis') as $server) {
		$levels = array();

		foreach (pg_server_config_blocks($server) as $block) {
			$levels[$block['key']] = $block['level'];
		}

		pg_assert_same('recommended', $levels['compression'] ?? '', $server . ': compression');
		pg_assert_same('recommended', $levels['cache'] ?? '', $server . ': cache');
	}
}

// Only static types: pages carry CSRF tokens, and server-sent events or the
// installer's streamed progress would be held back.
function test_server_config_blocks_compression_leaves_pages_and_streams_alone()
{
	foreach (array('apache', 'iis', 'nginx') as $server) {
		$default = pg_server_config_default($server);

		pg_assert_false((bool) preg_match('/text\/html/i', $default), $server . ': no text/html');
		pg_assert_false((bool) preg_match('/event-stream/i', $default), $server . ': no event-stream');
	}

	$iis = pg_server_config_default('iis');
	pg_assert_true((bool) preg_match('/<urlCompression\s+doStaticCompression="true"\s+doDynamicCompression="false"\s*\/>/', $iis), 'iis: static only');
	pg_assert_false((bool) preg_match('/<httpCompression\b/i', $iis), 'iis: httpCompression left to the server');

	// Apache: both blocks act on real files only, never on router.php.
	$apache = pg_server_config_default('apache');
	pg_assert_same(2, preg_match_all('/<FilesMatch "\\\\\.\((css\|js\|)[^"]*\)\$">/', $apache), 'apache: two static FilesMatch');
	pg_assert_false((bool) preg_match('/<FilesMatch "[^"]*php/i', $apache), 'apache: no php in FilesMatch');
}

function test_server_config_blocks_iis_default_one_static_content()
{
	$iis = pg_server_config_default('iis');

	pg_assert_same(1, preg_match_all('/<staticContent\b/i', $iis), 'one staticContent');
	pg_assert_true(server_config_blocks_test_cache_inside($iis), 'clientCache inside it');
	pg_assert_true(server_config_blocks_test_xml_ok($iis), 'parses');
}

// The charset block comes first: its detect is <staticContent>, and the cache
// block goes into the element it writes.
function test_server_config_blocks_iis_cache_after_charset()
{
	$keys = array();
	foreach (pg_server_config_blocks('iis') as $block) {
		$keys[] = $block['key'];
	}

	pg_assert_true(array_search('charset', $keys, true) < array_search('cache', $keys, true), 'charset before cache');
}

function test_server_config_blocks_iis_repair_into_existing_static_content()
{
	$file = '<?xml version="1.0" encoding="UTF-8"?>
<configuration>
	<system.webServer>
		<staticContent>
			<mimeMap fileExtension=".webmanifest" mimeType="application/manifest+json" />
		</staticContent>
		<rewrite>
			<rules>
			</rules>
		</rewrite>
	</system.webServer>
</configuration>
';

	$once = server_config_blocks_test_repair($file, 'iis');

	pg_assert_same(1, preg_match_all('/<staticContent\b/i', $once), 'still one staticContent');
	pg_assert_true(server_config_blocks_test_cache_inside($once), 'clientCache inside it');
	pg_assert_contains('.webmanifest', $once, 'operator mapping kept');
	pg_assert_same(1, preg_match_all('/<urlCompression\b/i', $once), 'compression added');
	pg_assert_true(server_config_blocks_test_xml_ok($once), 'parses');
	pg_assert_same($once, server_config_blocks_test_repair($once, 'iis'), 'second repair adds nothing');
}

function test_server_config_blocks_iis_repair_without_static_content()
{
	$file = '<?xml version="1.0" encoding="UTF-8"?>
<configuration>
    <system.webServer>
        <rewrite>
            <rules>
            </rules>
        </rewrite>
    </system.webServer>
</configuration>
';

	$once = server_config_blocks_test_repair($file, 'iis');

	pg_assert_same(1, preg_match_all('/<staticContent\b/i', $once), 'one staticContent');
	pg_assert_true(server_config_blocks_test_cache_inside($once), 'clientCache inside the charset element');
	pg_assert_true(server_config_blocks_test_xml_ok($once), 'parses');
	pg_assert_same($once, server_config_blocks_test_repair($once, 'iis'), 'second repair adds nothing');
}

function test_server_config_blocks_iis_cache_anchor()
{
	$block = null;
	foreach (pg_server_config_blocks('iis') as $candidate) {
		if ($candidate['key'] === 'cache') {
			$block = $candidate;
		}
	}

	pg_assert_same('static-content', $block['anchor'], 'anchor');

	// A self-closing element is opened up, not doubled.
	$self_closing = "<configuration>\n    <system.webServer>\n        <staticContent />\n    </system.webServer>\n</configuration>\n";
	$merged = pg_server_config_insert_iis($self_closing, $block);
	pg_assert_same(1, preg_match_all('/<staticContent\b/i', $merged), 'self-closing: one staticContent');
	pg_assert_true(server_config_blocks_test_cache_inside($merged), 'self-closing: inside');
	pg_assert_true(server_config_blocks_test_xml_ok($merged), 'self-closing: parses');

	// No element at all: created inside <system.webServer>.
	$bare = "<configuration>\n    <system.webServer>\n    </system.webServer>\n</configuration>\n";
	$merged = pg_server_config_insert_iis($bare, $block);
	pg_assert_true(server_config_blocks_test_cache_inside($merged), 'absent: created');
	pg_assert_true(server_config_blocks_test_xml_ok($merged), 'absent: parses');

	// Nowhere to go: skipped.
	pg_assert_same(null, pg_server_config_insert_iis('<configuration></configuration>', $block), 'no system.webServer');
}

function test_server_config_blocks_apache_repair()
{
	$file = "RewriteEngine on\n\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . pinegrap/router.php [L]\n";

	$once = server_config_blocks_test_repair($file, 'apache');

	pg_assert_same(1, preg_match_all('/#\s*pg-compression\b/', $once), 'compression added once');
	pg_assert_same(1, preg_match_all('/#\s*pg-static-cache\b/', $once), 'cache added once');
	pg_assert_true(strpos($once, 'pg-static-cache') < strpos($once, 'RewriteEngine on'), 'above the rewrite rules');
	pg_assert_same($once, server_config_blocks_test_repair($once, 'apache'), 'second repair adds nothing');

	// The operator's own compression and Expires count as present.
	$own = "SetOutputFilter DEFLATE\nExpiresActive On\n" . $file;
	$keys = array();
	foreach (pg_server_config_blocks('apache') as $block) {
		if (!preg_match($block['detect'], $own)) {
			$keys[] = $block['key'];
		}
	}
	pg_assert_false(in_array('compression', $keys, true), 'own compression');
	pg_assert_false(in_array('cache', $keys, true), 'own expires');
}

// The static location comes after the deny rules (the first matching regular
// expression answers) and still hands a missing file to the router, which
// serves uploaded files at root addresses.
function test_server_config_blocks_nginx_static_location()
{
	$sample = pg_server_config_default('nginx');

	$deny = strpos($sample, 'deny all;');
	$static = strpos($sample, 'location ~* ^/.+\.(css|js|');
	$router = strpos($sample, 'location / {');

	pg_assert_true(is_int($deny) && is_int($static) && ($deny < $static), 'after the deny rules');
	pg_assert_true(is_int($router) && ($static < $router), 'before the router location');
	pg_assert_true((bool) preg_match('/location ~\* \^\/\.\+[^{]*\{[^}]*gzip on;[^}]*expires 7d;[^}]*try_files \$uri \/pinegrap\/router\.php\$is_args\$args;[^}]*\}/', $sample), 'gzip, expires and the router fallback in the static location');
	pg_assert_false((bool) preg_match('/^gzip on;/m', $sample), 'gzip not switched on for the whole server');
}

// IIS often maps no .webp: the panel logo's poster and
// fallback picture answered 404.3. The block goes into the one
// <staticContent>, with a <remove> before the mimeMap, and reaches an
// existing site whose element came from an older default.
function test_server_config_blocks_iis_webp_mime_map()
{
	$iis = pg_server_config_default('iis');
	pg_assert_true((bool) preg_match('/<remove fileExtension="\.webp" \/>\s*<mimeMap fileExtension="\.webp" mimeType="image\/webp" \/>/', $iis), 'default: remove then mimeMap');
	pg_assert_same(1, preg_match_all('/<staticContent\b/i', $iis), 'default: one staticContent');

	$file = '<?xml version="1.0" encoding="UTF-8"?>
<configuration>
    <system.webServer>
        <staticContent>
            <remove fileExtension=".css" />
            <mimeMap fileExtension=".css" mimeType="text/css; charset=utf-8" />
            <clientCache cacheControlMode="UseMaxAge" cacheControlMaxAge="7.00:00:00" />
        </staticContent>
    </system.webServer>
</configuration>
';

	$once = server_config_blocks_test_repair($file, 'iis');

	pg_assert_same(1, preg_match_all('/<staticContent\b/i', $once), 'repair: still one staticContent');
	pg_assert_true((bool) preg_match('/<staticContent>(?:(?!<\/staticContent>).)*<mimeMap fileExtension="\.webp"(?:(?!<\/staticContent>).)*<\/staticContent>/s', $once), 'repair: webp inside it');
	pg_assert_true(server_config_blocks_test_xml_ok($once), 'repair: parses');
	pg_assert_same($once, server_config_blocks_test_repair($once, 'iis'), 'second repair adds nothing');

	// The shipped web-root web.config carries it too.
	$shipped = (string) file_get_contents(dirname(__DIR__) . '/web.config');
	pg_assert_true((bool) preg_match('/<mimeMap fileExtension="\.webp" mimeType="image\/webp" \/>/', $shipped), 'web-root web.config');
}

// The dot file rule refuses .well-known as well, so the section that opens it
// again stands below that rule: in a new file, in one that has the rule from
// an older version, and in one that gets both at once.
function test_server_config_blocks_apache_well_known_stays_open()
{
	$router = "RewriteEngine on\n\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . pinegrap/router.php [L]\n";
	$hidden = '';

	foreach (pg_server_config_blocks('apache') as $block) {
		if ($block['key'] === 'hidden') {
			$hidden = $block['snippet'];
		}
	}

	$files = array(
		'default' => pg_server_config_default('apache'),
		'older file' => server_config_blocks_test_repair($hidden . "\n\n" . $router, 'apache'),
		'bare file' => server_config_blocks_test_repair($router, 'apache')
	);

	foreach ($files as $name => $file) {
		pg_assert_same(1, preg_match_all('/<Files "\.well-known">/', $file), $name . ': once');
		pg_assert_true((int) strpos($file, '<FilesMatch "(^\\.|') < (int) strpos($file, '<Files ".well-known">'), $name . ': below the dot file rule');
		pg_assert_same($file, server_config_blocks_test_repair($file, 'apache'), $name . ': a repair adds nothing more');
	}
}

// Apache gives PHP-FPM every header but Authorization. A line of the
// operator's own that does, in any of its usual forms, counts as present; one
// that is commented out does not.
function test_server_config_blocks_apache_authorization_reaches_php()
{
	$detect = '';

	foreach (pg_server_config_blocks('apache') as $block) {
		if ($block['key'] === 'authorization') {
			$detect = $block['detect'];
		}
	}

	pg_assert_true($detect !== '', 'the block is there');

	if ($detect === '') {
		return;
	}

	pg_assert_true(strpos(pg_server_config_default('apache'), "\n    SetEnvIfNoCase ^Authorization$ \"(.+)\" HTTP_AUTHORIZATION=$1\n") !== false, 'in the default');

	foreach (array('CGIPassAuth On', 'RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]', '  SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1') as $own) {
		pg_assert_same(1, preg_match($detect, "RewriteEngine on\n" . $own . "\n"), $own);
		pg_assert_same(0, preg_match($detect, "RewriteEngine on\n# " . $own . "\n"), 'commented out: ' . $own);
	}
}
