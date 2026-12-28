<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which QR posters the volunteer check-in page opens
 * (assets/js/volunteer_check_in.js), run under Node with a scanner of the
 * test's own. Without Node nothing is checked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Reads one text with the page opened at $page_url: the address it opens,
// or the hint it shows; null without Node.
function volunteer_check_in_scan_run($page_url, $text)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgvolunteer');
	file_put_contents($file, <<<'JS'
const page = new URL(process.argv[3]);
const label = {};
const parts = {
    vc_scan: { getAttribute: (name) => (name === 'data-page') ? '/pinegrap/volunteer_check_in.php' : JSON.stringify({ other: 'OTHER', camera: {} }) },
    vc_video: {},
    vc_camera: { querySelector: () => label, addEventListener: () => {} },
    vc_hint: { textContent: '' }
};
let options;
const pageWindow = {
    location: { href: page.href, origin: page.origin, host: page.host, protocol: page.protocol },
    PgQrScan: { on: (video, given) => { options = given; return { stop: () => {}, wanted: () => false, start: () => {} }; } }
};
new Function('window', 'document', require('fs').readFileSync(process.argv[2], 'utf8'))(pageWindow, { getElementById: (id) => parts[id] });
options.found(process.argv[4]);
console.log((pageWindow.location.href === page.href) ? parts.vc_hint.textContent : pageWindow.location.href);
JS
	);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/volunteer_check_in.js')
		. ' ' . escapeshellarg($page_url) . ' ' . escapeshellarg($text) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the page runs: ' . implode("\n", $out));

	return implode("\n", $out);
}

// The camera works over https only, but the poster was printed while the site
// was still on http, or carries its other name: "not a poster of this site".
function test_volunteer_check_in_opens_every_poster_of_its_own_site()
{
	$query = '/pinegrap/volunteer_check_in.php?pr=3&pl=K%C3%BCche&c=0123456789abcdef0123';
	$page = 'https://www.example.org/pinegrap/volunteer_check_in.php';

	if (volunteer_check_in_scan_run($page, 'https://www.example.org' . $query) === null) {
		return;
	}

	foreach (array('https://www.example.org', 'http://www.example.org', 'https://example.org', 'http://EXAMPLE.org') as $site) {
		pg_assert_same('https://www.example.org' . $query, volunteer_check_in_scan_run($page, $site . $query), 'opened where the camera works: ' . $site);
	}

	pg_assert_same('https://example.org' . $query, volunteer_check_in_scan_run('https://example.org/pinegrap/volunteer_check_in.php', 'http://www.example.org' . $query), 'the page without www');
}

function test_volunteer_check_in_opens_nothing_else()
{
	$query = '/pinegrap/volunteer_check_in.php?pr=3&pl=Hall&c=0123456789abcdef0123';
	$page = 'https://example.org/pinegrap/volunteer_check_in.php';
	$others = array(
		'another site'     => 'https://example.com' . $query,
		'a longer name'    => 'https://example.org.example.com' . $query,
		'a subdomain'      => 'https://shop.example.org' . $query,
		'another port'     => 'https://example.org:8443' . $query,
		'a name before @'  => 'https://example.org@example.com' . $query,
		'another scheme'   => 'ftp://example.org' . $query,
		'a script'         => 'javascript:alert(1)',
		'another page'     => 'https://example.org/pinegrap/logout.php?c=1',
		'no code'          => 'https://example.org/pinegrap/volunteer_check_in.php?pr=3',
		'a ticket'         => 'AAAA-BBBB-CCCC',
	);

	foreach ($others as $what => $text) {
		if (volunteer_check_in_scan_run($page, $text) === null) {
			return;
		}

		pg_assert_same('OTHER', volunteer_check_in_scan_run($page, $text), $what);
	}
}
