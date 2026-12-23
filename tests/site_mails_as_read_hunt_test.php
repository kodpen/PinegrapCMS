<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's e-mails as the person who gets them reads them: the
 * name shown as the sender, the look on a phone and in a dark mail program,
 * the text part and the first line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The array of every email(array(…)) call in the product, "file:line" => text.
 *
 * @return array
 */
function site_mails_as_read_calls()
{
	$calls = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', (string) $file);

		if ((substr($path, -4) !== '.php') || preg_match('#/(vendor|phpmailer)/#i', $path)) {
			continue;
		}

		$source = (string) file_get_contents($path);

		if (!preg_match_all('/(?<![\w>$:])email\(\s*(?:array\(|\[)/', $source, $found, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($found[0] as $match) {
			$start = $match[1];
			$depth = 0;
			$length = strlen($source);

			for ($at = $start + 5; $at < $length; $at++) {
				$depth += ($source[$at] === '(') ? 1 : (($source[$at] === ')') ? -1 : 0);

				if ($depth === 0) {
					break;
				}
			}

			$calls[substr($path, strlen(PG_FUNCTIONS_DIR) + 1) . ':' . (substr_count($source, "\n", 0, $start) + 1)] = substr($source, $start, $at - $start + 1);
		}
	}

	return $calls;
}

// Without from_name a list of mails shows the bare address as the sender.
// The two of application_jurors.php are known and still to be named.
function test_site_mails_name_their_sender()
{
	$calls = site_mails_as_read_calls();
	$nameless = array();

	foreach ($calls as $place => $call) {
		if ((strpos($call, "'from_name'") === false) && (strpos($place, 'application_jurors.php:') === false)) {
			$nameless[] = $place;
		}
	}

	pg_assert_true(count($calls) > 60, 'the calls are found');
	pg_assert_same(array(), $nameless, 'every e-mail names its sender');
}
