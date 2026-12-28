<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many public pages of a site the page cache keeps, and which form keeps
 * the others out. Reads the site's sitemap.xml and asks for every address in
 * it as a signed-out visitor: twice without cookies (the second answer says
 * whether the page was kept), then the whole list twice with one cookie jar
 * (whether looking at some page ended the cache for the visit). For a page
 * that is not kept it names the scripts its token-carrying forms post to;
 * "query" is an address with a query, "other" a page without such a form.
 *
 * The site must run with the page cache on (define('PAGE_CACHE_TTL', 3600) in
 * data/config.php). It only sends GET requests, but they count as visits: use
 * it on a sandbox (tools/setup_sandbox.sh).
 *
 * Usage:  php tools/measure_page_cache.php <base URL> [<base URL> ...]
 *                                          [--pages]  one line a page too
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

/**
 * The addresses of a sitemap, as path and query. Pure.
 *
 * @param string $xml
 * @return array
 */
function measure_page_cache_addresses($xml)
{
	preg_match_all('#<loc>\s*https?://[^/<]+([^<]*?)\s*</loc>#', (string) $xml, $found);

	return array_values(array_unique(array_map(function ($path) {
		$path = html_entity_decode($path, ENT_QUOTES, 'UTF-8');

		return ($path === '') ? '/' : $path;
	}, $found[1])));
}

/**
 * Why a page is likely not kept: the scripts the forms with a form token post
 * to, sorted, joined with " + "; else "query" or "other". Pure.
 *
 * @param string $path
 * @param string $html
 * @return string
 */
function measure_page_cache_cause($path, $html)
{
	if (strpos((string) $path, '?') !== false && !preg_match('/\?r=[A-Za-z0-9]+$/D', (string) $path)) {
		return 'query';
	}

	$scripts = array();
	preg_match_all('#<form\b([^>]*)>(.*?)</form>#s', (string) $html, $forms, PREG_SET_ORDER);

	foreach ($forms as $form) {
		if (strpos($form[2], 'name="token"') !== false) {
			$action = preg_match('/\baction="([^"?]*)/', $form[1], $match) ? basename($match[1]) : '';
			$scripts[($action === '') ? '(the page itself)' : $action] = true;
		}
	}

	ksort($scripts);

	return $scripts ? implode(' + ', array_keys($scripts)) : 'other';
}

/**
 * One GET request.
 *
 * @param string     $url
 * @param array|null $jar name => value, changed by the answer; null for none
 * @return array [status, whether the answer came from the cache, body]
 */
function measure_page_cache_get($url, &$jar)
{
	$cookies = array();
	$cache = '';
	$handle = curl_init($url);

	$sent = array();
	foreach ((array) $jar as $name => $value) {
		$sent[] = $name . '=' . $value;
	}

	curl_setopt_array($handle, array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 120,
		CURLOPT_PROXY => '',
		CURLOPT_USERAGENT => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
		CURLOPT_COOKIE => implode('; ', $sent),
		CURLOPT_HEADERFUNCTION => function ($handle, $line) use (&$cookies, &$cache) {
			if (preg_match('/^set-cookie:\s*([^=;\s]+)=([^;]*)(.*)$/i', trim($line), $match)) {
				$gone = ($match[2] === '') || ($match[2] === 'deleted')
					|| (preg_match('/expires=([^;]+)/i', $match[3], $until) && (strtotime($until[1]) < time()));
				$cookies[$match[1]] = $gone ? null : $match[2];
			} elseif (preg_match('/^x-pinegrap-cache:\s*(\w+)/i', $line, $match)) {
				$cache = strtolower($match[1]);
			}

			return strlen($line);
		},
	));

	$body = (string) curl_exec($handle);
	$status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);

	if ($jar !== null) {
		$jar = array_filter(array_merge($jar, $cookies), 'is_string');
	}

	return array($status, ($cache === 'hit') || ($cache === 'stale'), $body);
}

if (defined('PG_TEST_RUNNER')) {
	return;
}

$list = in_array('--pages', $argv, true);
$sites = array_values(array_filter(array_slice($argv, 1), function ($argument) {
	return strpos($argument, '--') !== 0;
}));

if (!$sites) {
	fwrite(STDERR, "Usage: php tools/measure_page_cache.php <base URL> [<base URL> ...] [--pages]\n");
	exit(2);
}

$total = array('pages' => 0, 'kept' => 0, 'visit' => 0);
$causes = array();

foreach ($sites as $site) {
	$site = rtrim($site, '/');
	$none = null;
	$answer = measure_page_cache_get($site . '/sitemap.xml', $none);
	$paths = measure_page_cache_addresses($answer[2]);

	if (!$paths) {
		fwrite(STDERR, $site . ": no address in sitemap.xml (status " . $answer[0] . ")\n");
		continue;
	}

	$kept = $visit = 0;

	foreach ($paths as $path) {
		$page = measure_page_cache_get($site . $path, $none);
		$again = measure_page_cache_get($site . $path, $none);
		$cause = $again[1] ? 'kept' : measure_page_cache_cause($path, $page[2]);
		$kept += $again[1] ? 1 : 0;

		if (!$again[1]) {
			$causes[$cause] = ($causes[$cause] ?? 0) + 1;
		}

		if ($list) {
			echo '  ', $page[0], ' ', $path, '  ', $cause, "\n";
		}
	}

	$jar = array();

	foreach (array(1, 2) as $round) {
		$visit = 0;

		foreach ($paths as $path) {
			$answer = measure_page_cache_get($site . $path, $jar);
			$visit += $answer[1] ? 1 : 0;
		}
	}

	echo $site, ': ', count($paths), ' pages, ', $kept, ' kept, ', $visit, " in one visit\n";
	$total['pages'] += count($paths);
	$total['kept'] += $kept;
	$total['visit'] += $visit;
}

arsort($causes);
echo 'All: ', $total['pages'], ' pages, ', $total['kept'], ' kept, ', $total['visit'], " in one visit\n";

foreach ($causes as $cause => $count) {
	echo '  ', $count, '  ', $cause, "\n";
}
