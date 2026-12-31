<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Functions of a file that is too large to load, that runs when it is loaded
 * or whose calls the test answers itself: one by name, or the ones a test
 * names with every function of the same files they call. A test never lists
 * what a copied function calls: a function added to the file later is found
 * by its call.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

/**
 * The text of a function declared at the start of a line, up to the brace
 * that closes it at the start of another.
 *
 * @param string $file below pinegrap/
 * @param string $name
 * @return string
 */
function pg_test_function_text($file, $name)
{
	$code = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	if (!preg_match('/^function ' . preg_quote($name, '/') . '\(.*?^\}/ms', $code, $found)) {
		throw new RuntimeException($name . '() is not in ' . $file);
	}

	return $found[0];
}

/**
 * The functions of a file, each as it stands there, in the file's order.
 * Those declared at the start of a line are read; a function inside a
 * condition or a class is not.
 *
 * @param string $file below pinegrap/
 * @return array name => text
 */
function pg_test_functions_of_file($file)
{
	static $read = array();

	if (isset($read[$file])) {
		return $read[$file];
	}

	$path = PG_FUNCTIONS_DIR . '/' . $file;

	if (!is_file($path)) {
		throw new RuntimeException($file . ' is not there');
	}

	$code = str_replace("\r\n", "\n", (string) file_get_contents($path)) . "\n";
	$read[$file] = array();
	preg_match_all('/^function\s+&?\s*(\w+)\s*\([^\n]*/m', $code, $found, PREG_OFFSET_CAPTURE);

	foreach ($found[1] as $i => $name) {
		$start = $found[0][$i][1];
		$line = rtrim($found[0][$i][0]);
		$end = (substr($line, -1) === '}') ? $start + strlen($line) : strpos($code, "\n}\n", $start);

		if ($end === false) {
			throw new RuntimeException('The end of ' . $name[0] . '() in ' . $file . ' was not found');
		}

		$text = substr($code, $start, $end - $start);
		$read[$file][$name[0]] = $text . ((substr($line, -1) === '}') ? '' : "\n}");
	}

	return $read[$file];
}

/**
 * The functions a text calls or hands over by name.
 *
 * @param string $text
 * @return array of names
 */
function pg_test_functions_called($text)
{
	$tokens = array_values(array_filter(token_get_all('<?php ' . $text), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$called = array();

	foreach ($tokens as $i => $token) {
		if (!is_array($token)) {
			continue;
		}

		if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
			$called[trim($token[1], '\'"')] = true;
		} elseif (($token[0] === T_STRING) && (($tokens[$i + 1] ?? null) === '(')
			&& (!is_array($tokens[$i - 1]) || !in_array($tokens[$i - 1][0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW, T_FUNCTION), true))) {
			$called[$token[1]] = true;
		}
	}

	return array_map('strval', array_keys($called));
}

/**
 * The names a test asks for by their file; a name given alone is of a
 * function that is loaded, and PHP tells its file.
 *
 * @param array $named as pg_test_functions_followed() takes it
 * @return array file below pinegrap/ => names
 */
function pg_test_functions_files(array $named)
{
	$files = array();

	foreach ($named as $file => $names) {
		if (is_int($file)) {
			$function = new ReflectionFunction($names);
			$file = ltrim(substr(str_replace('\\', '/', $function->getFileName()), strlen(str_replace('\\', '/', PG_FUNCTIONS_DIR))), '/');
			$names = array($names);
		}

		$files[$file] = array_merge($files[$file] ?? array(), $names);
	}

	return $files;
}

/**
 * The functions a test asks for and every function of the same files they
 * call, down to the last; what the test answers itself is left out. Only the
 * functions the test calls are named.
 *
 * @param array        $named file below pinegrap/ => names (none: only what
 *                            the others call); a plain list of names when
 *                            the product is loaded, their files are asked of
 *                            PHP then
 * @param array|string $own   the names of the test's own functions, or the
 *                            code that declares them
 * @return array name => text
 */
function pg_test_functions_followed(array $named, $own = array())
{
	$files = pg_test_functions_files($named);

	if (is_string($own)) {
		preg_match_all('/\bfunction\s+&?\s*(\w+)\s*\(/', $own, $found);
		$own = $found[1];
	}

	$own = array_fill_keys($own, true);
	$there = array();
	$waiting = array();

	foreach ($files as $file => $names) {
		$functions = pg_test_functions_of_file($file);

		// The file a function names is its own, wherever its copy runs.
		foreach ($functions as $name => $text) {
			$functions[$name] = strtr($text, array('__FILE__' => var_export(PG_FUNCTIONS_DIR . '/' . $file, true), '__DIR__' => var_export(dirname(PG_FUNCTIONS_DIR . '/' . $file), true)));
		}

		$there += $functions;

		foreach ($names as $name) {
			if (!isset($functions[$name])) {
				throw new RuntimeException($name . '() is not in ' . $file);
			}

			if (isset($own[$name])) {
				throw new RuntimeException($name . '() is asked of ' . $file . ', and the test answers it itself');
			}

			$waiting[] = $name;
		}
	}

	$taken = array();

	while ($waiting) {
		$name = array_shift($waiting);

		if (isset($taken[$name])) {
			continue;
		}

		$taken[$name] = $there[$name];

		foreach (pg_test_functions_called($there[$name]) as $called) {
			if (isset($there[$called]) && !isset($own[$called])) {
				$waiting[] = $called;
			}
		}
	}

	return $taken;
}

/**
 * The constants a text uses, of those the files define at the start of a line
 * with a plain value.
 *
 * @param array  $files below pinegrap/
 * @param string $text
 * @return array name => the line that defines it
 */
function pg_test_constants_of_files(array $files, $text)
{
	$lines = array();

	foreach ($files as $file) {
		preg_match_all('/^define\(\'(\w+)\', *(?:-?[\d.]+|true|false|\'(?:[^\'\\\\]|\\\\.)*\')\);/m', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $found);
		$lines += array_combine($found[1], $found[0]);
	}

	preg_match_all('/\b[A-Z][A-Z0-9_]+\b/', $text, $used);

	return array_intersect_key($lines, array_flip($used[0]));
}

/**
 * Declares those functions beside the ones the script has declared by then:
 * these stay, whatever file they are of. The constants they use come with
 * them, unless the script has defined them. For a script in a process of its
 * own, where a function not declared is the test's to answer.
 *
 * @param array         $named     as pg_test_functions_followed() takes it
 * @param string        $namespace '' for none
 * @param callable|null $change    is given the code and answers what is run
 * @param string        $later     code run afterwards that declares functions
 *                                 of its own: these are left to it
 */
function pg_test_functions_define(array $named, $namespace = '', $change = null, $later = '')
{
	static $defined = array();

	$prefix = ($namespace === '') ? '' : strtolower($namespace) . '\\';
	$named = pg_test_functions_files($named);
	preg_match_all('/^function\s+&?\s*(\w+)\s*\(/m', $later, $found);
	$own = $found[1];

	foreach ($named as $file => $names) {
		foreach (array_keys(pg_test_functions_of_file($file)) as $name) {
			if (function_exists($prefix . $name)) {
				$own[] = $name;
			}
		}

		// Another call may have brought it in already.
		$named[$file] = array_filter($names, function ($name) use ($defined, $prefix) {
			return !isset($defined[$prefix . $name]);
		});
	}

	$functions = pg_test_functions_followed($named, $own);

	// What a write has to say goes through the pure functions of one file.
	$said = 'includes/workspace/change_said.php';

	if (!isset($named[$said]) && preg_match_all('/\bws_change_said_\w+(?=\()/', implode("\n", $functions), $used)) {
		$functions += pg_test_functions_followed(array($said => array_filter(array_values(array_unique($used[0])), function ($name) use ($prefix) {
			return !function_exists($prefix . $name);
		})), $own);
	}

	$code = implode("\n", $functions);

	foreach (array_keys($functions) as $name) {
		$defined[$prefix . $name] = true;
	}

	foreach (pg_test_constants_of_files(array_keys($named), $code) as $name => $line) {
		if (!defined($name)) {
			eval($line);
		}
	}

	eval((($namespace === '') ? '' : 'namespace ' . $namespace . '; ') . (($change === null) ? $code : $change($code)));
}
