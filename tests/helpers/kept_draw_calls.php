<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the product's functions for tests/db_kept_raw_writes_test.php: which
 * functions a function calls, and which of its statements go to mysqli
 * without the db helpers. Nothing is run.
 *
 * Not a test file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * The functions of a PHP source. Pure.
 *
 * calls: the names called, and the function names handed on as a text
 * ('pg_name' as an argument or an array's value).
 * raw: one entry for each mysqli_query() or ->query() and their like: the
 * line, and kind: 'write' for a statement that writes a table, 'read' for one
 * that does not, 'unknown' when its text is not in the function.
 * writes: the tables its own statements write, whoever runs them.
 *
 * @param string $source
 * @return array name in lower case => array(line, unkept, calls, raw, writes, drops)
 */
function kept_draw_functions($source)
{
	$tokens = array();

	foreach (token_get_all($source) as $token) {
		if (!is_array($token)) {
			$tokens[] = array(0, $token, 0);
		} elseif (!in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML), true)) {
			$tokens[] = $token;
		}
	}

	$functions = array();
	$count = count($tokens);

	for ($i = 0; $i < $count; $i++) {
		if ($tokens[$i][0] !== T_FUNCTION) {
			continue;
		}

		$at = $i + (($tokens[$i + 1][1] === '&') ? 2 : 1);

		// A closure outside a function is no function of its own.
		if ($tokens[$at][0] !== T_STRING) {
			continue;
		}

		while (($at < $count) && !in_array($tokens[$at][1], array('{', ';'), true)) {
			$at++;
		}

		$body = array();
		$depth = 0;

		for (; $at < $count; $at++) {
			$text = $tokens[$at][1];
			$depth += (($text === '{') || ($text === '${')) ? 1 : (($text === '}') ? -1 : 0);
			$body[] = $tokens[$at];

			if ($depth <= 0) {
				break;
			}
		}

		$name = $tokens[$i + (($tokens[$i + 1][1] === '&') ? 2 : 1)];
		$functions[strtolower($name[1])] = array('line' => $name[2]) + kept_draw_body($body);
		$i = $at;
	}

	return $functions;
}

/** What the tokens of a function's body call and ask. Pure. */
function kept_draw_body(array $body)
{
	$calls = array();
	$raw = array();
	$writes = array();

	foreach ($body as $i => $token) {
		$next = $body[$i + 1][1] ?? '';
		$before = $body[$i - 1][1] ?? '';

		if (($token[0] === T_CONSTANT_ENCAPSED_STRING) && in_array($before, array('(', ',', '=>', ':', '?'), true)
			&& (preg_match('/^[\'"](_?[a-z]\w+_\w+)[\'"]$/i', $token[1], $found) === 1)) {
			$calls[strtolower($found[1])] = true;
		}

		if (in_array($token[0], array(T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE), true)
			&& (preg_match('/^[\s\'"(]*(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?(\w+)/i', $token[1], $found) === 1)) {
			$writes[strtolower($found[1])] = true;
		}

		if (($token[0] !== T_STRING) || ($next !== '(')) {
			continue;
		}

		$name = strtolower($token[1]);

		if (($before === '->') ? in_array($name, array('query', 'real_query', 'multi_query'), true)
			: in_array($name, array('mysqli_query', 'mysqli_real_query', 'mysqli_multi_query', 'mysqli_prepare'), true)) {
			$raw[] = array('line' => $token[2], 'kind' => kept_draw_statement($body, $i + 2, $before !== '->'));
		} else {
			$calls[$name] = true;
		}
	}

	return array('unkept' => kept_draw_unkept($body), 'calls' => array_keys($calls), 'raw' => $raw, 'writes' => array_keys($writes), 'drops' => isset($calls['pg_db_kept_drop']));
}

/**
 * Whether the whole body runs with nothing kept: it is one
 * "return pg_db_not_keeping(function () { ... });" and no more. Pure.
 */
function kept_draw_unkept(array $body)
{
	$texts = array_column($body, 1);

	if (array_slice($texts, 0, 5) !== array('{', 'return', 'pg_db_not_keeping', '(', 'function')) {
		return false;
	}

	$depth = 0;

	for ($i = 3; $i < count($texts); $i++) {
		$depth += ($texts[$i] === '(') ? 1 : (($texts[$i] === ')') ? -1 : 0);

		if ($depth === 0) {
			return array_slice($texts, $i) === array(')', ';', '}');
		}
	}

	return false;
}

/**
 * Whether the statement given to mysqli writes: its own text, or every text
 * the function gives the variable it stands in. Pure.
 *
 * @param array $body
 * @param int   $at         the first token of the arguments
 * @param bool  $connection whether the first argument is the connection
 * @return string write, read or unknown
 */
function kept_draw_statement(array $body, $at, $connection)
{
	$depth = 0;

	while ($connection && isset($body[$at])) {
		$text = $body[$at][1];
		$at++;

		if (($text === ',') && ($depth === 0)) {
			break;
		}

		$depth += in_array($text, array('(', '['), true) ? 1 : (in_array($text, array(')', ']'), true) ? -1 : 0);
	}

	$starts = array($at);

	if (($body[$at][0] ?? 0) === T_VARIABLE) {
		$starts = array();

		foreach ($body as $i => $token) {
			if (($token[0] === T_VARIABLE) && ($token[1] === $body[$at][1]) && (($body[$i + 1][1] ?? '') === '=')) {
				$starts[] = $i + 2;
			}
		}
	}

	$kinds = array();

	foreach ($starts as $start) {
		while (in_array($body[$start][1] ?? '', array('"', '('), true)) {
			$start++;
		}

		$text = ltrim((string) ($body[$start][1] ?? ''), "'\" \t\r\n(");
		$kinds[] = (preg_match('/^(INSERT|REPLACE|UPDATE|DELETE|TRUNCATE|ALTER|CREATE|DROP|RENAME|LOAD|CALL)\b/i', $text) === 1) ? 'write'
			: ((preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|SET)\b/i', $text) === 1) ? 'read' : 'unknown');
	}

	foreach (array('write', 'unknown', 'read') as $kind) {
		if (in_array($kind, $kinds, true)) {
			return $kind;
		}
	}

	return 'unknown';
}

/**
 * The product's PHP sources that a page's drawing may use.
 *
 * @param string $root the pinegrap folder
 * @return array file => source
 */
function kept_draw_sources($root)
{
	static $sources = array();

	if ($sources) {
		return $sources;
	}

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $path) {
		$file = str_replace('\\', '/', substr((string) $path, strlen($root) + 1));

		// get_file.php runs without the rest and carries its own db helpers.
		if ((substr($file, -4) === '.php') && ($file !== 'get_file.php') && (preg_match('#(^|/)(vendor|libraries|data|install|migrations)/#', $file) !== 1)) {
			$sources[$file] = str_replace("\r\n", "\n", (string) file_get_contents((string) $path));
		}
	}

	return $sources;
}

/**
 * Every function of the product a page's drawing can reach by name with
 * answers kept: what a function does inside pg_db_not_keeping() is not followed.
 *
 * @param string $root  the pinegrap folder
 * @param array  $roots the functions the drawing starts in
 * @param array  $stops names whose calls are not followed
 * @return array name => array(file => its functions' entry, with 'by': the caller's name)
 */
function kept_draw_reached($root, array $roots, array $stops)
{
	$sources = kept_draw_sources($root);
	$defined = array();

	foreach ($sources as $file => $source) {
		if (preg_match_all('/^[ \t]*(?:(?:public|protected|private|static|final)\s+)*function\s+&?(\w+)\s*\(/mi', $source, $found)) {
			foreach ($found[1] as $name) {
				$defined[strtolower($name)][$file] = true;
			}
		}
	}

	$read = array();
	$reached = array();
	$queue = array_fill_keys($roots, '');

	while ($queue) {
		$name = key($queue);
		$by = $queue[$name];
		unset($queue[$name]);
		$reached[$name] = array();

		foreach (array_keys($defined[$name] ?? array()) as $file) {
			if (!isset($read[$file])) {
				$read[$file] = kept_draw_functions($sources[$file]);
			}

			if (!isset($read[$file][$name])) {
				continue;
			}

			$reached[$name][$file] = $read[$file][$name] + array('by' => $by);

			foreach ((in_array($name, $stops, true) || $read[$file][$name]['unkept']) ? array() : $read[$file][$name]['calls'] as $call) {
				if (isset($defined[$call]) && !isset($reached[$call]) && !isset($queue[$call])) {
					$queue[$call] = $name;
				}
			}
		}
	}

	return $reached;
}
