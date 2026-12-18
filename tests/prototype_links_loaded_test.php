<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every module functions.php loads, whose function calls a
 * prototype link function (includes/fn/prototype_links.php), loads that
 * module itself inside the function: functions.php does not load it, so a
 * call from the scheduled job or a panel request would otherwise stop with
 * "Call to undefined function".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function names declared at the top level of a PHP source, lowercased.
function prototype_links_loaded_test_declared($source)
{
	$names = array();
	$tokens = token_get_all($source);
	$count = count($tokens);

	for ($i = 0; $i < $count; $i++) {
		if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
			continue;
		}

		for ($j = $i + 1; $j < $count; $j++) {
			if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
				$names[strtolower($tokens[$j][1])] = true;
				break;
			}

			if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_WHITESPACE) {
				break;
			}
		}
	}

	return $names;
}

// Each named function of a source as name => body text.
function prototype_links_loaded_test_bodies($source)
{
	$bodies = array();
	$tokens = token_get_all($source);
	$count = count($tokens);

	for ($i = 0; $i < $count; $i++) {
		if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
			continue;
		}

		$name = '';

		for ($j = $i + 1; $j < $count; $j++) {
			if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
				$name = $tokens[$j][1];
				break;
			}

			if (!is_array($tokens[$j]) || $tokens[$j][0] !== T_WHITESPACE) {
				break;
			}
		}

		if ($name === '') {
			continue;
		}

		while ($j < $count && $tokens[$j] !== '{' && $tokens[$j] !== ';') {
			$j++;
		}

		if ($j >= $count || $tokens[$j] === ';') {
			continue;
		}

		$depth = 0;
		$body = '';

		for (; $j < $count; $j++) {
			$token = $tokens[$j];
			$text = is_array($token) ? $token[1] : $token;

			if ($token === '{' || (is_array($token) && ($token[0] === T_CURLY_OPEN || $token[0] === T_DOLLAR_OPEN_CURLY_BRACES))) {
				$depth++;
			} elseif ($token === '}') {
				$depth--;
			}

			$body .= $text;

			if ($depth === 0) {
				break;
			}
		}

		$bodies[$name] = $body;
		$i = $j;
	}

	return $bodies;
}

function test_prototype_links_loaded_where_called()
{
	$functions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php');
	$links = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');

	pg_assert_true(strpos($links, 'function pg_proto_link_get(') !== false, 'the link module declares its functions');

	if (strpos($functions, "/includes/fn/prototype_links.php'") !== false) {
		pg_assert_true(true, 'functions.php loads the link module for every caller');
		return;
	}

	$link_functions = prototype_links_loaded_test_declared($links);

	preg_match_all("#require_once\(PG_FUNCTIONS_DIR \. '/(includes/fn/[a-z0-9_]+\.php)'\)#", $functions, $matches);
	$modules = array_unique($matches[1]);
	pg_assert_true(in_array('includes/fn/prototype_review_mails.php', $modules, true), 'functions.php loads the review mails module');

	$missing = array();

	foreach ($modules as $module) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $module);

		foreach (prototype_links_loaded_test_bodies($source) as $name => $body) {
			if (!preg_match_all('/\b(pg_proto_links?_[a-z0-9_]+)\s*\(/i', $body, $calls)) {
				continue;
			}

			$called = array();

			foreach ($calls[1] as $call) {
				if (isset($link_functions[strtolower($call)]) && strpos($body, "function_exists('" . $call . "')") === false) {
					$called[$call] = true;
				}
			}

			if ($called && strpos($body, "/includes/fn/prototype_links.php'") === false) {
				$missing[] = $module . ' ' . $name . '() calls ' . implode(', ', array_keys($called));
			}
		}
	}

	pg_assert_same(array(), $missing, 'every function of a functions.php module calling a link function loads prototype_links.php');
}
