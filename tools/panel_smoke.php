<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts of the panel smoke check (the end of tools/check_install.sh) that
 * need no server: which addresses of the main menu are opened, and what
 * counts as a failure. The shell script signs in, fetches the pages with curl
 * and asks this file.
 *
 * Usage:  php tools/panel_smoke.php urls <dashboard.html> <panel path>
 *             The addresses of the main menu's own links (nav#menu) in the
 *             saved dashboard, one per line, in the menu's order, each once:
 *             panel screens directly under <panel path> (/pinegrap/), with
 *             their query and without a fragment. A link that acts or leaves
 *             the panel is left out (panel_smoke_skip_reason()).
 *         php tools/panel_smoke.php check <status> <body file> <server log> <offset> [<error log> <offset>]
 *             Exit 1 and print the reason when the answer is a failure: no
 *             answer or a status of 500 and above, a body holding
 *             "Fatal error" or "Uncaught", a "PHP Fatal" line the server
 *             wrote to its log after <offset> bytes, or a fatal entry the
 *             panel wrote to its own error log (data/temp/php_errors.log,
 *             includes/fn/errors.php) after its <offset>. Anything else (a
 *             warning, a notice, 404, 403, a redirect) passes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * The inside of the main menu's <nav id="menu"> element, nested <nav>
 * elements included; '' when the page has no main menu.
 *
 * @param string $html
 * @return string
 */
function panel_smoke_menu_html($html)
{
	if (!preg_match('/<nav\b[^>]*\bid\s*=\s*["\']menu["\'][^>]*>/i', $html, $open, PREG_OFFSET_CAPTURE)) {
		return '';
	}

	$start = $open[0][1] + strlen($open[0][0]);
	$depth = 1;
	$offset = $start;

	while (preg_match('/<(\/?)nav\b[^>]*>/i', $html, $tag, PREG_OFFSET_CAPTURE, $offset)) {
		$depth += ($tag[1][0] === '/') ? -1 : 1;

		if ($depth === 0) {
			return substr($html, $start, $tag[0][1] - $start);
		}

		$offset = $tag[0][1] + strlen($tag[0][0]);
	}

	// An element that is never closed runs to the end of the page.
	return substr($html, $start);
}

/**
 * The attributes of one start tag, names in lower case, values decoded.
 * An attribute without a value is ''.
 *
 * @param string $tag e.g. <a href='/x.php' target='_blank'>
 * @return array
 */
function panel_smoke_attributes($tag)
{
	$attributes = array();

	preg_match_all('/([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', preg_replace('/^<[a-zA-Z0-9]+|\/?>$/', '', $tag), $matches, PREG_SET_ORDER);

	foreach ($matches as $match) {
		$name = strtolower($match[1]);

		if (isset($attributes[$name])) {
			continue;
		}

		$value = '';

		if (isset($match[4]) && $match[4] !== '') {
			$value = $match[4];
		} else if (isset($match[3]) && $match[3] !== '') {
			$value = $match[3];
		} else if (isset($match[2])) {
			$value = $match[2];
		}

		$attributes[$name] = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
	}

	return $attributes;
}

/**
 * Why a link of the main menu is not opened, '' when it is.
 *
 * Opened: a GET of a screen directly in the panel folder. Left out: a link
 * outside the panel (another host, the public site, a subfolder such as the
 * installer), one that opens in another window, one the panel asks to
 * confirm (it acts), one carrying a token, and one whose file name says it
 * acts (sign out, delete, export, erase, purge, ...).
 *
 * @param array  $attributes the link's attributes (panel_smoke_attributes())
 * @param string $panel_path the panel folder's address, e.g. /pinegrap/
 * @return string
 */
function panel_smoke_skip_reason($attributes, $panel_path)
{
	$href = isset($attributes['href']) ? trim($attributes['href']) : '';

	if ($href === '') {
		return 'no address';
	}

	if (isset($attributes['target']) && !in_array(strtolower($attributes['target']), array('', '_self', '_parent', '_top'), true)) {
		return 'opens in another window';
	}

	if (isset($attributes['data-confirm-content'])) {
		return 'asks to confirm';
	}

	if (strpos($href, $panel_path) !== 0) {
		return 'outside the panel';
	}

	$address = substr($href, strlen($panel_path));
	$address = preg_replace('/#.*$/', '', $address);
	$parts = explode('?', $address, 2);

	if (!preg_match('/^[a-z0-9_]+\.php$/i', $parts[0])) {
		return 'not a panel screen';
	}

	if (preg_match('/(^|_)(log_?out|sign_?out|delete|remove|export|erase|purge|download)(_|\.|$)/i', $parts[0])) {
		return 'acts';
	}

	if (isset($parts[1]) && preg_match('/(^|&)[^=&]*token[^=&]*=/i', $parts[1])) {
		return 'carries a token';
	}

	return '';
}

/**
 * The addresses of the main menu's links that are opened, each once, in the
 * menu's order, without a fragment.
 *
 * @param string $html       the dashboard as served
 * @param string $panel_path the panel folder's address, e.g. /pinegrap/
 * @return array
 */
function panel_smoke_urls($html, $panel_path)
{
	$urls = array();

	preg_match_all('/<a\b[^>]*>/i', panel_smoke_menu_html($html), $tags);

	foreach ($tags[0] as $tag) {
		$attributes = panel_smoke_attributes($tag);

		if (panel_smoke_skip_reason($attributes, $panel_path) !== '') {
			continue;
		}

		$url = preg_replace('/#.*$/', '', trim($attributes['href']));
		$url = preg_replace('/\?$/', '', $url);

		$urls[$url] = true;
	}

	return array_keys($urls);
}

/**
 * The first fatal entry among the panel's error log lines, as
 * "Type: message in file:line"; '' when there is none. The log holds a line
 * a request: "[date time] " and a JSON object (pg_error_entry()); the panel answers such a request with a
 * 500 and "An unexpected error occurred.", so this line is what says why.
 *
 * @param string $lines what the panel wrote to its error log
 * @return string
 */
function panel_smoke_error_log_fatal($lines)
{
	foreach (preg_split('/\r?\n/', $lines) as $line) {
		$entry = json_decode(trim(preg_replace('/^\[[^\]]*\]\s*/', '', $line)), true);

		if (!is_array($entry) || !isset($entry['level']) || ($entry['level'] !== 'fatal')) {
			continue;
		}

		return (isset($entry['type']) ? $entry['type'] : 'Error') . ': '
			. (isset($entry['message']) ? $entry['message'] : '')
			. (isset($entry['file']) ? ' in ' . $entry['file'] . ':' . (isset($entry['line']) ? (int) $entry['line'] : 0) : '');
	}

	return '';
}

/**
 * Why an answer is a failure, '' when it passes. Only a fatal error stops:
 * no answer or a status of 500 and above, a body that shows a fatal error or
 * an uncaught exception, a "PHP Fatal" line in the server's log, or a fatal
 * entry in the panel's error log. The log's line comes first in the reason,
 * because it names the file and the line.
 *
 * @param int    $status         the HTTP status, 0 for no answer
 * @param string $body
 * @param string $log_tail       what the server wrote to its log during the request
 * @param string $error_log_tail what the panel wrote to its error log meanwhile
 * @return string
 */
function panel_smoke_failure($status, $body, $log_tail, $error_log_tail = '')
{
	if (preg_match('/^.*PHP Fatal.*$/m', $log_tail, $line)) {
		return 'server log: ' . trim($line[0]);
	}

	$fatal = panel_smoke_error_log_fatal($error_log_tail);

	if ($fatal !== '') {
		return 'error log: ' . $fatal;
	}

	if (preg_match('/^.*(Fatal error|Uncaught).*$/m', $body, $line)) {
		return 'body: ' . substr(trim(strip_tags($line[0])), 0, 400);
	}

	if ((int) $status === 0) {
		return 'no answer';
	}

	if ((int) $status >= 500) {
		return 'status ' . (int) $status;
	}

	return '';
}

/**
 * A file from a byte offset on; from its start when it is now shorter (the
 * panel's error log was rotated), '' when it is not there.
 *
 * @param string $path
 * @param int    $offset
 * @return string
 */
function panel_smoke_read_from($path, $offset)
{
	if (!is_file($path)) {
		return '';
	}

	clearstatcache(true, $path);

	if (($offset < 0) || ($offset > (int) filesize($path))) {
		$offset = 0;
	}

	return (string) file_get_contents($path, false, null, $offset);
}

// tools/site_smoke.php loads this file for its functions.
if (!defined('PG_TEST_RUNNER') && (realpath($argv[0]) === __FILE__)) {
	$command = isset($argv[1]) ? $argv[1] : '';

	if (($command === 'urls') && isset($argv[3])) {
		$html = @file_get_contents($argv[2]);

		if ($html === false) {
			fwrite(STDERR, 'Cannot read ' . $argv[2] . PHP_EOL);
			exit(2);
		}

		foreach (panel_smoke_urls($html, $argv[3]) as $url) {
			echo $url, PHP_EOL;
		}

		exit(0);
	}

	if (($command === 'check') && isset($argv[5])) {
		$body = (string) @file_get_contents($argv[3]);
		$log_tail = panel_smoke_read_from($argv[4], (int) $argv[5]);
		$error_log_tail = isset($argv[7]) ? panel_smoke_read_from($argv[6], (int) $argv[7]) : '';
		$reason = panel_smoke_failure((int) $argv[2], $body, $log_tail, $error_log_tail);

		if ($reason !== '') {
			echo $reason, PHP_EOL;
			exit(1);
		}

		exit(0);
	}

	fwrite(STDERR, "Usage: php tools/panel_smoke.php urls <dashboard.html> <panel path>\n       php tools/panel_smoke.php check <status> <body file> <server log> <offset> [<error log> <offset>]\n");
	exit(2);
}
