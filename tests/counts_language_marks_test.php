<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Counts shown to a person carry the marks of their language: number_format()
 * with one argument writes the English comma in every language, so a count
 * goes through pg_format_number().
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
 * The calls of number_format() with one argument in a source, as lines.
 */
function counts_language_marks_plain_calls($source)
{
	$tokens = array_values(array_filter(token_get_all($source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$lines = array();

	foreach ($tokens as $i => $token) {
		if (!is_array($token) || !in_array(strtolower(ltrim($token[1], '\\')), array('number_format'), true) || ($token[0] === T_CONSTANT_ENCAPSED_STRING) || (($tokens[$i + 1] ?? '') !== '(')) {
			continue;
		}

		$depth = 0;
		$commas = 0;

		for ($at = $i + 1; isset($tokens[$at]); $at++) {
			$mark = $tokens[$at];

			if (($mark === '(') || ($mark === '[')) {
				$depth++;
			} elseif (($mark === ')') || ($mark === ']')) {
				$depth--;
			} elseif (($mark === ',') && ($depth === 1)) {
				$commas++;
			}

			if ($depth === 0) {
				break;
			}
		}

		if ($commas === 0) {
			$lines[] = $token[2];
		}
	}

	return $lines;
}

function test_counts_language_marks_finds_a_plain_call()
{
	pg_assert_same(array(2, 3), counts_language_marks_plain_calls("<?php\necho number_format(count(array(1, 2)));\necho h(number_format(\$n[1])), number_format(\$n, 0, ',', '.');\n// number_format(\$n)"));
}

function test_counts_language_marks_in_the_panel()
{
	$found = array();
	// The first install and an update run without the language's marks.
	$apart = '~^(?:install|includes/(?:lib|install|migrations)|data|vendor)/~';

	foreach (new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS), function ($file) use ($apart) {
		return !$file->isDir() || !preg_match($apart, str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1)) . '/');
	})) as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (strpos($source, 'number_format(') === false) {
			continue;
		}

		$rows = explode("\n", $source);

		foreach (counts_language_marks_plain_calls($source) as $line) {
			// The marks written where the function is not loaded.
			if (strpos($rows[$line - 1], "function_exists('pg_format_number')") === false) {
				$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1)) . ':' . $line;
			}
		}
	}

	$open = array('add_referral_source.php', 'import_contacts.php', 'import_key_codes.php', 'import_products.php', 'import_submitted_forms.php');
	$found = array_values(array_filter($found, function ($place) use ($open) {
		return !in_array(strstr($place, ':', true), $open, true);
	}));
	pg_assert_same(array(), $found, 'number_format() with one argument writes the English comma: pg_format_number($n, 0)');
}
