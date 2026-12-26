<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Checks that every translation key used in the code exists in the language
 * file, and that the designer's keys follow the literal-only rule.
 *
 * These contracts are enforced:
 *   1. lang('English text') in PHP and _sdT('English text') in the style
 *      designer must resolve to a key present in the Turkish shards under
 *      includes/local/tr/ (or a single includes/local/tr.json when there is
 *      no folder); each shard must be in its exact form (lang_files.php).
 *   2. _sdT() takes a single-quoted literal only. The server scans the file
 *      for that exact pattern, so _sdT("x"), _sdT($x) and _sdT('a' . $b)
 *      silently ship untranslated text.
 *   3. The language holds every key once. json_decode() keeps the last copy
 *      without a word, so a second copy with another value hides the first
 *      one's translation. Each duplicate is reported with every line it is
 *      on, and whether the copies' values differ.
 *   4. Every other language (a folder includes/local/<code>/ or a single
 *      <code>.json, en.json's English overrides aside) is in the same exact
 *      form, holds each key once, holds only keys Turkish has, and keeps
 *      each key's placeholders, tags, entities and end spaces
 *      (pg_lang_pack_problems()). A key it lacks is no fault: lang() shows
 *      the English.
 *   5. A Turkish value speaks to its reader as "siz": the pronoun "sen" in any
 *      of its forms is refused as a whole word, unless its key is listed in
 *      pg_lang_tone_allowed() (pg_lang_tone_problems()).
 *
 * Usage:  php tools/check_lang.php [directory]     (default: pinegrap/)
 * Exit:   0 when everything resolves, 1 otherwise.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

$skip_directories = array(
	'includes/phpmailer',
	'includes/stripe',
	'includes/iyzipay-php',
	'includes/boxpacker',
	'assets/lib',
	'data/backups',
	'data/temp',
	'data/cache',
);

$language_file = 'includes/local/tr.json';

$designer_file = 'assets/js/style_designer.src.js';
// Its block family files, the parts cut out of it (style_designer_<name>.js) and the Assistant part.
// Its block family files and the parts cut out of it (style_designer_<name>.js).
$designer_family_pattern = '~^assets/js/(style_designer_[a-z0-9_]+|designer_ai)\.js$~';

$root = isset($argv[1]) ? rtrim($argv[1], '/\\') : dirname(__DIR__) . '/pinegrap';

$root_real = realpath($root);

if ($root_real === false) {
	fwrite(STDERR, "Directory not found: $root\n");
	exit(1);
}

// -- the language file is the single source of truth -------------------------

// pg_json_duplicate_keys(), pg_lang_read_folder() (includes/fn/core.php) and
// pg_lang_shard_problems() (includes/fn/lang_files.php): functions.php loads
// the modules under includes/fn/ without a connection.
require_once(dirname(__DIR__) . '/pinegrap/functions.php');

$language_path = $root_real . '/' . $language_file;

// The language as shards (includes/local/tr/*.json): docs/memory/core/lang-files.md.
// lang() reads the folder first (pg_lang_source()), so a single file left
// beside it would be stale.
$language_folder = $root_real . '/includes/local/tr';

$duplicates = array();

$shard_problems = array();

if (is_dir($language_folder)) {

	if (is_file($language_path)) {
		fwrite(STDERR, 'Both includes/local/tr/ and ' . $language_file . " exist; lang() reads the folder, so the file is stale: remove one.\n");
		exit(1);
	}

	$language_file = 'includes/local/tr/';

	$shard_files = glob($language_folder . '/*.json');
	$shard_files = is_array($shard_files) ? $shard_files : array();
	sort($shard_files, SORT_STRING);

	foreach ($shard_files as $shard_file) {

		$shard_json = (string) file_get_contents($shard_file);
		$shard_name = basename($shard_file, '.json');

		foreach (pg_lang_shard_problems($shard_name, $shard_json) as $problem) {
			$shard_problems[] = $language_file . $shard_name . '.json: ' . $problem;
		}

		$shard_duplicates = pg_json_duplicate_keys($shard_json);

		foreach (is_array($shard_duplicates) ? $shard_duplicates : array() as $duplicate) {
			$duplicate['file'] = $language_file . $shard_name . '.json';
			$duplicates[] = $duplicate;
		}

	}

	$translations = pg_lang_read_folder($language_folder);

	if (!is_array($translations)) {
		fwrite(STDERR, "The language folder includes/local/tr/ holds no shard.\n");
		exit(1);
	}

} else {

	if (!is_file($language_path)) {
		fwrite(STDERR, "Language file not found: $language_path\n");
		exit(1);
	}

	$language_json = file_get_contents($language_path);

	$translations = json_decode($language_json, true);

	if (!is_array($translations)) {
		fwrite(STDERR, 'Language file is not valid JSON: ' . json_last_error_msg() . "\n");
		exit(1);
	}

	$duplicates = pg_json_duplicate_keys($language_json);

	if (!is_array($duplicates)) {
		fwrite(STDERR, 'Could not scan ' . $language_file . " for duplicate keys.\n");
		exit(1);
	}

}

// -- every other language ------------------------------------------------------

// The form problems of the language at $source (a folder of shards or a
// single file, its name relative to includes/local/ in $label), appended to
// $shard_problems and $duplicates as the Turkish ones are; its map, or null
// when it cannot be read.
function check_other_language($source, $label, &$shard_problems, &$duplicates)
{
	if (is_dir($source)) {

		$files = glob($source . '/*.json');
		$files = is_array($files) ? $files : array();
		sort($files, SORT_STRING);

		foreach ($files as $file) {

			$json = (string) file_get_contents($file);
			$name = basename($file, '.json');

			foreach (pg_lang_shard_problems($name, $json) as $problem) {
				$shard_problems[] = $label . $name . '.json: ' . $problem;
			}

			$found = pg_json_duplicate_keys($json);

			foreach (is_array($found) ? $found : array() as $duplicate) {
				$duplicate['file'] = $label . $name . '.json';
				$duplicates[] = $duplicate;
			}

		}

		return pg_lang_read_folder($source);

	}

	$json = (string) file_get_contents($source);
	$map = json_decode($json, true);

	if (!is_array($map) || (ltrim($json) === '') || (ltrim($json)[0] !== '{')) {
		$shard_problems[] = $label . ': not a JSON object';
		return null;
	}

	$found = pg_json_duplicate_keys($json);

	if (!is_array($found)) {
		$shard_problems[] = $label . ': could not be scanned for duplicate keys';
	}

	foreach (is_array($found) ? $found : array() as $duplicate) {
		$duplicate['file'] = $label;
		$duplicates[] = $duplicate;
	}

	return $map;
}

$local_folder = $root_real . '/includes/local';

$other_languages = array();   // code => source path

foreach (array_merge((array) glob($local_folder . '/*', GLOB_ONLYDIR), (array) glob($local_folder . '/*.json')) as $source) {

	if (!is_string($source)) {
		continue;
	}

	$code = basename($source, '.json');

	if (($code === 'tr') || ($code === 'en')) {
		continue;
	}

	if (isset($other_languages[$code])) {
		$shard_problems[] = 'includes/local/' . $code . '/ and includes/local/' . $code . '.json both exist; lang() reads the folder, so the file is stale: remove one';
		continue;
	}

	$other_languages[$code] = $source;

}

ksort($other_languages, SORT_STRING);

$tone_problems = pg_lang_tone_problems(array_filter($translations, 'is_string'));

$pack_problems = array();

foreach ($other_languages as $code => $source) {

	$label = 'includes/local/' . $code . (is_dir($source) ? '/' : '.json');

	$map = check_other_language($source, $label, $shard_problems, $duplicates);

	foreach (pg_lang_pack_problems($translations, is_array($map) ? $map : array()) as $problem) {
		$pack_problems[] = $label . ': ' . $problem;
	}

}

// -- helpers -----------------------------------------------------------------

// A single-quoted PHP/JS literal, with escapes, as written in the source.
$literal = "'((?:[^'\\\\]|\\\\.)*)'";

function unescape_single_quoted($value) {
	return str_replace(array("\\'", '\\\\'), array("'", '\\'), $value);
}

// Comments are not code: a lang() example in a docblock is documentation, and
// flagging it sends people chasing keys that were never meant to exist.
// Blanked-out text keeps its newlines so reported line numbers stay true.
function strip_php_comments($contents) {

	$tokens = @token_get_all($contents);

	if (!is_array($tokens)) {
		return $contents;
	}

	$stripped = '';

	foreach ($tokens as $token) {

		if (!is_array($token)) {
			$stripped .= $token;
			continue;
		}

		if (($token[0] === T_COMMENT) || ($token[0] === T_DOC_COMMENT)) {
			$stripped .= str_repeat("\n", substr_count($token[1], "\n"));
			continue;
		}

		$stripped .= $token[1];

	}

	return $stripped;

}

// The JavaScript side gets a line-based pass rather than a tokenizer: blanking
// whole comment lines cannot be fooled by a quoted "/*" inside the CSS this
// file generates.
function strip_js_comment_lines($contents) {

	$lines = explode("\n", $contents);

	foreach ($lines as $number => $line) {

		$start = ltrim($line);

		if ((strpos($start, '//') === 0) || (strpos($start, '*') === 0) || (strpos($start, '/*') === 0)) {
			$lines[$number] = '';
		}

	}

	return implode("\n", $lines);

}

function is_skipped($path, $prefixes) {

	foreach ($prefixes as $prefix) {

		if (strpos($path, $prefix) === 0) {
			return true;
		}

	}

	return false;

}

$skip_real = array();

foreach ($skip_directories as $relative) {

	$path = realpath($root_real . '/' . $relative);

	if ($path !== false) {
		$skip_real[] = $path . DIRECTORY_SEPARATOR;
	}

}

// -- collect the keys the code asks for --------------------------------------

$used = array();      // key => "file:line" of its first use
$violations = array();

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator($root_real, FilesystemIterator::SKIP_DOTS),
	RecursiveIteratorIterator::LEAVES_ONLY
);

$scanned = 0;

foreach ($iterator as $file) {

	$extension = strtolower($file->getExtension());

	if (($extension !== 'php') && ($extension !== 'js')) {
		continue;
	}

	$path = $file->getPathname();

	if (is_skipped($path, $skip_real)) {
		continue;
	}

	$relative = str_replace($root_real . DIRECTORY_SEPARATOR, '', $path);

	// The designer's core, its block family files and its parts (pg_designer_js_all_sources()).
	$is_designer = (str_replace('\\', '/', $relative) === $designer_file)
		|| (preg_match($designer_family_pattern, str_replace('\\', '/', $relative)) === 1);

	// Minified twins are generated from their .src.js, so they are not scanned.
	if (($extension === 'js') && (!$is_designer)) {
		continue;
	}

	$contents = file_get_contents($path);

	$contents = ($extension === 'php') ? strip_php_comments($contents) : strip_js_comment_lines($contents);

	$scanned++;

	$patterns = array();

	if ($extension === 'php') {
		$patterns['lang'] = '/\blang\(\s*' . $literal . '/';
		$patterns['lang array'] = "/'string'\s*=>\s*" . $literal . '/';
	}

	if ($is_designer) {
		$patterns['_sdT'] = '/\b_sdT\(\s*' . $literal . '/';
	}

	foreach ($patterns as $matches_of => $pattern) {

		if (preg_match_all($pattern, $contents, $matches, PREG_OFFSET_CAPTURE)) {

			foreach ($matches[1] as $match) {

				$key = unescape_single_quoted($match[0]);

				if (!isset($used[$key])) {
					$line = substr_count($contents, "\n", 0, $match[1]) + 1;
					$used[$key] = $relative . ':' . $line;
				}

			}

		}

	}

	// A key behind a condition is a key too: both sides of ?: are said.
	if ($extension === 'php') {

		foreach (pg_lang_conditional_keys($contents) as $found) {

			if (!isset($used[$found[0]])) {
				$used[$found[0]] = $relative . ':' . $found[1];
			}

		}

	}

	// _sdT() with anything other than a single-quoted literal is invisible to
	// the server-side scanner, so the string never reaches the translator.
	if ($is_designer) {

		// The declaration itself is not a call.
		if (preg_match_all('/(?<!function )\b_sdT\(\s*(?!\')(.{0,40})/', $contents, $matches, PREG_OFFSET_CAPTURE)) {

			foreach ($matches[1] as $match) {
				$line = substr_count($contents, "\n", 0, $match[1]) + 1;
				$violations[] = $relative . ':' . $line . '  _sdT() needs a single-quoted literal: _sdT(' . trim(substr($match[0], 0, 30)) . '…';
			}

		}

	}

}

// -- report ------------------------------------------------------------------

$missing = array();

foreach ($used as $key => $where) {

	if (!array_key_exists($key, $translations)) {
		$missing[$key] = $where;
	}

}

foreach ($violations as $violation) {
	echo 'RULE  ' . $violation . "\n";
}

foreach ($missing as $key => $where) {
	echo 'MISS  ' . $where . "\n";
	echo '      not in ' . $language_file . ': ' . $key . "\n";
}

foreach ($shard_problems as $problem) {
	echo 'SHARD ' . $problem . "\n";
}

foreach ($pack_problems as $problem) {
	echo 'PACK  ' . $problem . "\n";
}

foreach ($tone_problems as $problem) {
	echo 'TONE  ' . $language_file . ': ' . $problem . "\n";
}

foreach ($duplicates as $duplicate) {
	echo 'DUPE  ' . (isset($duplicate['file']) ? $duplicate['file'] : $language_file) . ':' . implode(', ', $duplicate['lines']) . "\n";
	echo '      key written ' . count($duplicate['lines']) . ' times: ' . $duplicate['key'] . "\n";

	if ($duplicate['values_differ']) {
		echo '      the values differ; json_decode() keeps the last one' . "\n";
	}
}

echo "\n";
echo 'Scanned ' . $scanned . ' file(s); ' . count($used) . ' key(s) used, ' . count($translations) . ' key(s) defined.' . "\n";

if ((count($missing) > 0) || (count($violations) > 0) || (count($duplicates) > 0) || (count($shard_problems) > 0) || (count($pack_problems) > 0) || (count($tone_problems) > 0)) {
	echo 'FAILED: ' . count($missing) . ' missing key(s), ' . count($violations) . ' rule violation(s), ' . count($duplicates) . ' duplicate key(s), ' . count($shard_problems) . ' shard problem(s), ' . count($pack_problems) . ' language pack problem(s), ' . count($tone_problems) . ' value(s) that say "sen".' . "\n";
	exit(1);
}

echo "OK: every key resolves, and none is written twice in " . $language_file . (count($other_languages) > 0 ? ' or in ' . count($other_languages) . ' other language(s)' : '') . ".\n";
exit(0);
