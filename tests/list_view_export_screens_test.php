<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that no screen printing a list whole sends output before the list
 * is built. "Export this view to Excel" of such a list runs the screen
 * again by a GET and writes the file from pg_list_table_printed(), which
 * ends the request (pg_list_view_export_printed()): an echo, a print or
 * HTML outside PHP before that call would have gone out ahead of the file.
 *
 * An echo inside a function, or in a block that ends the request itself
 * (exit or die after it in that block or an enclosing one, e.g. a CSV
 * export or a JSON answer), or in a branch beside the one building the list
 * (if … else), is not output of the screen's GET.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The PHP files of the product, relative to pinegrap/, tests left out.
function list_view_export_screens_test_files()
{
	$files = array();
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) === '.php') && !preg_match('#^(data|assets|vendor|tests)/#', $path)) {
			$files[] = $path;
		}
	}

	sort($files);

	return $files;
}

// The tokens of a file, white space and comments dropped.
function list_view_export_screens_test_tokens($path)
{
	$tokens = array();

	foreach (token_get_all((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path)) as $token) {
		if (is_array($token) && in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
			continue;
		}

		$tokens[] = $token;
	}

	return $tokens;
}

/**
 * The blocks of a file: for each token, the stack of open braces around it,
 * each as array(start index, is a function body). Curly braces of strings
 * (T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES) close with a plain }.
 */
function list_view_export_screens_test_blocks(array $tokens)
{
	$stack = array();
	$around = array();
	$function_pending = false;

	foreach ($tokens as $i => $token) {
		$around[$i] = $stack;

		if (is_array($token) && in_array($token[0], array(T_FUNCTION, T_CLASS, T_TRAIT, T_INTERFACE), true)) {
			$function_pending = true;
		} elseif (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			$stack[] = array($i, $function_pending && ($token === '{'));
			$function_pending = false;
		} elseif ($token === '}') {
			array_pop($stack);
		} elseif ($token === ';') {
			// An abstract or interface method has no body.
			$function_pending = false;
		}
	}

	return $around;
}

// The index of the } closing the block opened at $start.
function list_view_export_screens_test_block_end(array $tokens, $start)
{
	$depth = 0;

	for ($i = $start, $n = count($tokens); $i < $n; $i++) {
		$token = $tokens[$i];

		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			$depth++;
		} elseif (($token === '}') && (--$depth === 0)) {
			return $i;
		}
	}

	return count($tokens);
}

// Whether the block opened at $start (or the file, at -1) runs exit or die
// at its own level after $from.
function list_view_export_screens_test_exits_after(array $tokens, $start, $from)
{
	$end = ($start < 0) ? count($tokens) : list_view_export_screens_test_block_end($tokens, $start);
	$depth = 0;

	for ($i = $from + 1; $i < $end; $i++) {
		$token = $tokens[$i];

		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			$depth++;
		} elseif ($token === '}') {
			$depth--;
		} elseif (($depth <= 0) && is_array($token) && ($token[0] === T_EXIT)) {
			return true;
		}
	}

	return false;
}

// Whether the block opened at $start is a branch of an if chain whose
// later branch (elseif or else) holds the token at $at: the two never run
// in one request.
function list_view_export_screens_test_other_branch(array $tokens, $start, $at)
{
	$end = list_view_export_screens_test_block_end($tokens, $start);

	if ($at <= $end) {
		return false;
	}

	while (is_array($tokens[$end + 1] ?? null) && in_array($tokens[$end + 1][0], array(T_ELSE, T_ELSEIF), true)) {
		$open = $end + 1;

		while (isset($tokens[$open]) && ($tokens[$open] !== '{')) {
			$open++;
		}

		$end = list_view_export_screens_test_block_end($tokens, $open);

		if (($at > $open) && ($at < $end)) {
			return true;
		}
	}

	return false;
}

/**
 * The output a file sends before the token at $until: each as
 * "echo on line 12". An echo in a function body, in a block that ends the
 * request after it, or in a branch of an if chain whose later branch holds
 * the call, does not count.
 */
function list_view_export_screens_test_output_before(array $tokens, $until)
{
	$around = list_view_export_screens_test_blocks($tokens);
	$found = array();
	$opened = false;

	for ($i = 0; $i < $until; $i++) {
		$token = $tokens[$i];

		if (!is_array($token)) {
			continue;
		}

		if ($token[0] === T_OPEN_TAG) {
			$opened = true;
			continue;
		}

		$kinds = array(T_ECHO => 'echo', T_PRINT => 'print', T_CLOSE_TAG => 'closing PHP tag', T_INLINE_HTML => 'HTML', T_OPEN_TAG_WITH_ECHO => 'short echo tag');

		if (!isset($kinds[$token[0]]) || (($token[0] === T_INLINE_HTML) && !$opened)) {
			continue;
		}

		$blocks = $around[$i];
		$in_function = false;
		$ends = false;

		foreach ($blocks as $block) {
			$in_function = $in_function || $block[1];
		}

		if (!$in_function && in_array($token[0], array(T_ECHO, T_PRINT), true)) {
			foreach (array_reverse($blocks) as $block) {
				if (list_view_export_screens_test_exits_after($tokens, $block[0], $i)) {
					$ends = true;
					break;
				}
			}

			$ends = $ends || list_view_export_screens_test_exits_after($tokens, -1, $i);

			foreach ($blocks as $block) {
				$ends = $ends || list_view_export_screens_test_other_branch($tokens, $block[0], $until);
			}
		}

		if (!$in_function && !$ends) {
			$found[] = $kinds[$token[0]] . ' on line ' . $token[2];
		}
	}

	return $found;
}

// Every call of $name in $tokens (not its definition): the indexes.
function list_view_export_screens_test_calls(array $tokens, $name)
{
	$calls = array();

	foreach ($tokens as $i => $token) {
		if (is_array($token) && ($token[0] === T_STRING) && (strcasecmp($token[1], $name) === 0)
			&& (($tokens[$i + 1] ?? '') === '(')
			&& !(is_array($tokens[$i - 1] ?? null) && in_array($tokens[$i - 1][0], array(T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON), true))) {
			$calls[] = $i;
		}
	}

	return $calls;
}

// The name of the innermost named function around the token at $at, or
// '' outside any function (a closure counts as no name: null).
function list_view_export_screens_test_function_at(array $tokens, array $around, $at)
{
	$function = '';

	foreach ($around[$at] as $block) {
		if (!$block[1]) {
			continue;
		}

		$function = null;

		for ($j = $block[0] - 1; $j >= 0; $j--) {
			if (is_array($tokens[$j]) && ($tokens[$j][0] === T_FUNCTION)) {
				$function = (is_array($tokens[$j + 1]) && ($tokens[$j + 1][0] === T_STRING)) ? $tokens[$j + 1][1] : null;
				break;
			}
		}
	}

	return $function;
}

/**
 * Every screen that builds a list printed whole, as file => the index of
 * its first such call in its tokens: the screens calling
 * pg_list_table_printed() themselves, and the screens calling a module's
 * function that does (followed through the modules to the screen).
 */
function list_view_export_screens_test_places()
{
	$tokens = array();
	$places = array();
	$wanted = array('pg_list_table_printed' => true);
	$seen = array();

	foreach (list_view_export_screens_test_files() as $path) {
		if ($path !== 'includes/fn/list_table.php') {
			$tokens[$path] = list_view_export_screens_test_tokens($path);
		}
	}

	// Each round: the files calling a wanted name; a call inside a function
	// makes that function wanted in turn, a call outside one is a screen.
	for ($round = 0; $wanted && ($round < 5); $round++) {
		$next = array();

		foreach ($tokens as $path => $list) {
			$around = null;

			foreach (array_keys($wanted) as $name) {
				foreach (list_view_export_screens_test_calls($list, $name) as $at) {
					$around = $around ?? list_view_export_screens_test_blocks($list);
					$function = list_view_export_screens_test_function_at($list, $around, $at);

					if ($function === '') {
						$places[$path] = min($places[$path] ?? PHP_INT_MAX, $at);
					} elseif (($function !== null) && !isset($seen[strtolower($function)])) {
						$seen[strtolower($function)] = true;
						$next[$function] = true;
					}
				}
			}
		}

		$wanted = $next;
	}

	ksort($places);

	return $places;
}

/**
 * Screens left out until the open change holding them lands, each with the
 * reason; the test names one that no longer needs it.
 */
function list_view_export_screens_test_exceptions()
{
	return array();
}

function test_list_view_export_screens_are_found()
{
	$places = list_view_export_screens_test_places();

	// Screens calling pg_list_table_printed() themselves and through a
	// module's function (All Countries through country_list_edit.php).
	pg_assert_true(count($places) >= 60, 'the screens printing a list whole are found: ' . count($places));
	pg_assert_true(isset($places['view_short_links.php']), 'All Short Links is found');
	pg_assert_true(isset($places['view_orders.php']), 'All Orders, whose list is built in a branch, is found');
	pg_assert_true(isset($places['view_countries.php']), 'All Countries is found through its module');
	pg_assert_true(isset($places['erp_account_sync.php']), 'the ERP account matching screen is found');
}

function test_list_view_export_screens_send_nothing_before_the_list()
{
	$exceptions = list_view_export_screens_test_exceptions();

	foreach (list_view_export_screens_test_places() as $path => $at) {
		$found = list_view_export_screens_test_output_before(list_view_export_screens_test_tokens($path), $at);

		if (isset($exceptions[$path])) {
			pg_assert_true((bool) $found, $path . ' sends nothing before its list any more: take it off the exceptions');
			continue;
		}

		pg_assert_same(array(), $found, $path . ' sends output before its list is built');
	}
}

function test_list_view_export_screens_rule_reads_the_cases()
{
	$read = function ($code) {
		$tokens = token_get_all($code);
		$tokens = array_values(array_filter($tokens, function ($token) {
			return !(is_array($token) && in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true));
		}));

		$calls = list_view_export_screens_test_calls($tokens, 'pg_list_table_printed');

		return list_view_export_screens_test_output_before($tokens, (int) ($calls[0] ?? 0));
	};

	pg_assert_same(array(), $read("<?php\nif (\$a) {\n    foreach (\$b as \$c) {\n        echo \$c;\n    }\n    exit;\n}\n\$l = pg_list_table_printed(array());\n"), 'an export branch that exits is no output');
	pg_assert_same(array(), $read("<?php\nfunction f() { echo 1; }\n\$l = pg_list_table_printed(array());\n"), 'an echo in a function is no output');
	pg_assert_same(array('echo on line 2'), $read("<?php\necho 'x';\n\$l = pg_list_table_printed(array());\n"), 'an echo at the top is output');
	pg_assert_same(array(), $read("<?php\nif (\$a) { echo 'x'; } elseif (\$b) { print 'y'; } else {\n\$l = pg_list_table_printed(array());\n}\n"), 'an export in a branch beside the list is no output');
	pg_assert_same(array('echo on line 2'), $read("<?php\nif (\$a) { echo 'x'; }\n\$l = pg_list_table_printed(array());\n"), 'an echo in a branch that goes on is output');
	pg_assert_same(array('closing PHP tag on line 2', 'HTML on line 3'), $read("<?php\n?>\n<p>x</p>\n<?php \$l = pg_list_table_printed(array());\n"), 'HTML outside PHP is output');
}
