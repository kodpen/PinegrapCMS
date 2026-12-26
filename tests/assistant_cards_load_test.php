<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card files of the assistants (assistant_channel_cards.php,
 * assistant_task_cards.php, assistant_note_cards.php) stay out of the Workspace module's load, and
 * every function that calls one of theirs loads them first
 * (ws_ai_cards_load()): a call without it ends the request.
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
 * The names of these files: their functions and constants, lower case.
 *
 * @return array name => true
 */
function assistant_cards_load_names()
{
	$names = array();

	foreach (array('assistant_channel_cards.php', 'assistant_task_cards.php', 'assistant_note_cards.php', 'assistant_page_proposals.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		preg_match_all('/^function\s+(\w+)\s*\(/m', $source, $functions);
		preg_match_all('/^\s*define\(\'(\w+)\'/m', $source, $constants);

		foreach (array_merge($functions[1], $constants[1]) as $name) {
			$names[strtolower($name)] = true;
		}
	}

	return $names;
}

/**
 * The uses of these names in a file that no load stands before, as
 * "function: name". A load counts from its own place to the end of the block
 * it stands in, and only inside its function. A name in a string counts as a
 * use: a callback is called too.
 *
 * @param string $code
 * @param array  $names
 * @return array array(missing => string[], uses => int)
 */
function assistant_cards_load_missing($code, $names)
{
	$tokens = array_values(array_filter(token_get_all($code), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$missing = array();
	$uses = 0;
	$function = '';
	$start = -1;
	$depth = 0;
	$loaded = array();

	foreach ($tokens as $at => $token) {
		if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
			$depth++;
			continue;
		}

		if ($token === '}') {
			unset($loaded[$depth]);
			$depth--;
			continue;
		}

		if (!is_array($token)) {
			continue;
		}

		if (($token[0] === T_FUNCTION) && is_array($tokens[$at + 1]) && ($tokens[$at + 1][0] === T_STRING)) {
			$function = $tokens[$at + 1][1];
			$loaded = array();
			continue;
		}

		if (!in_array($token[0], array(T_STRING, T_CONSTANT_ENCAPSED_STRING), true)) {
			continue;
		}

		$name = strtolower(trim($token[1], '\'"'));

		if (($name === 'ws_ai_cards_load') && (($tokens[$at + 1] ?? null) === '(')) {
			$loaded[$depth] = true;
		} elseif (isset($names[$name])) {
			$uses++;

			if (!$loaded) {
				$missing[] = $function . ': ' . $name;
			}
		}
	}

	return array('missing' => $missing, 'uses' => $uses);
}

function test_assistant_cards_load_reader()
{
	$names = array('ws_ai_made_of' => true);
	$cases = array(
		'<?php function a() { ws_ai_made_of(1); }'                                       => 1,
		'<?php function a() { ws_ai_cards_load(); ws_ai_made_of(1); }'                   => 0,
		'<?php function a() { if ($x) { ws_ai_cards_load(); } ws_ai_made_of(1); }'       => 1,
		'<?php function a() { ws_ai_made_of(1); ws_ai_cards_load(); }'                   => 1,
		'<?php function a() { ws_ai_cards_load(); } function b() { ws_ai_made_of(1); }'  => 1,
		'<?php function a() { array_map("ws_ai_made_of", $x); }'                         => 1,
		'<?php function a() { /* ws_ai_made_of() */ return 1; }'                         => 0,
	);

	foreach ($cases as $code => $count) {
		pg_assert_same($count, count(assistant_cards_load_missing($code, $names)['missing']), $code);
	}
}

// Every call in the product, whatever file it stands in.
function test_assistant_cards_load_before_each_call()
{
	$names = assistant_cards_load_names();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));
	$uses = 0;

	pg_assert_true(count($names) > 40, 'the names are read');

	foreach ($files as $file) {
		$path = $file->getPathname();

		if ((substr($path, -4) !== '.php') || in_array(basename($path), array('assistant_channel_cards.php', 'assistant_task_cards.php', 'assistant_note_cards.php', 'assistant_page_proposals.php'), true)) {
			continue;
		}

		$code = (string) file_get_contents($path);

		if (!preg_match('/ws_ai_(made|task|note|pages?)_|ws_claude_(task|note)_made/i', $code)) {
			continue;
		}

		$read = assistant_cards_load_missing($code, $names);
		$uses += $read['uses'];

		pg_assert_same(array(), $read['missing'], str_replace(PG_FUNCTIONS_DIR . '/', '', $path) . ' calls ws_ai_cards_load() first');
	}

	pg_assert_true($uses > 40, 'the calls are found');
}

// The module does not bring the files, and the loader brings them.
function test_assistant_cards_load_not_with_the_module()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("ECOMMERCE", true); require PG_FUNCTIONS_DIR . "/functions.php"; require PG_FUNCTIONS_DIR . "/includes/workspace/bootstrap.php"; '
		. '$before = function_exists("ws_ai_made_of") || function_exists("ws_ai_task_add_refusal") || function_exists("ws_ai_note_made_run"); ws_ai_cards_load(); echo json_encode(array($before, function_exists("ws_ai_made_of") && function_exists("ws_ai_task_add_refusal") && function_exists("ws_ai_note_made_run")));';
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=1G -r ' . escapeshellarg($code) . ' 2>&1', $lines);

	pg_assert_same(array(false, true), json_decode(implode("\n", $lines), true), implode(' ', $lines));
}
