<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The places where the product starts another program, each written into the
 * list below with what it is handed. A new exec(), shell_exec(), system(),
 * passthru(), proc_open(), popen(), pcntl_exec() or backtick, and a mail()
 * with its fifth argument, turns this red until it has its row; a row whose
 * call is gone does too. A visitor's words never reach a shell unescaped.
 *
 * Libraries are listed apart: their calls are theirs, but which library may
 * start a program is ours to know.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 'file: function' => array(number of calls, what they are handed).
function shell_calls_listed_test_product()
{
	return array(
		'get_page.php: shell_exec' => array(2, 'two fixed paths of wkhtmltopdf with --version'),
		'get_page.php: proc_open' => array(1, 'one of those fixed paths; the page goes to its standard input'),
		'includes/fn/ffmpeg.php: proc_open' => array(1, 'an argument list, no shell between'),
		'includes/fn/forms.php: shell_exec' => array(2, 'two fixed paths of aspell with --version'),
		'update_search_index.php: shell_exec' => array(2, 'a fixed "which"; the path from that or from PDFTOTEXT_PATH of config.php, with the file\'s path in escapeshellarg()'),
	);
}

function shell_calls_listed_test_libraries()
{
	return array(
		'includes/phpmailer/class.phpmailer.php: popen' => array(2, 'the sendmail path and the sender'),
		'includes/phpmailer/class.phpmailer.php: mail' => array(1, 'the sender as the fifth argument'),
		'includes/phpmailer/src/PHPMailer.php: popen' => array(2, 'the sendmail path and the sender'),
		'includes/phpmailer/src/PHPMailer.php: mail' => array(1, 'the sender as the fifth argument'),
	);
}

/**
 * The calls in one file's source: function name => how many. A method, a
 * function of the same name being declared, a comment and the JavaScript in
 * a string are no call.
 */
function shell_calls_listed_test_found($source)
{
	$names = array('exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'mail');
	$found = array();

	if (preg_match('/`|\b(?:' . implode('|', $names) . ')\s*(?:\(|\/)/i', $source) !== 1) {
		return $found;
	}

	$tokens = array();

	foreach (token_get_all($source) as $token) {
		if (!is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
			$tokens[] = $token;
		}
	}

	$ticks = 0;

	foreach ($tokens as $index => $token) {
		if ($token === '`') {
			// One opens the command, one closes it.
			if ((++$ticks % 2) === 1) {
				$found['backtick'] = (isset($found['backtick']) ? $found['backtick'] : 0) + 1;
			}

			continue;
		}

		if (!is_array($token) || ($token[0] === T_INLINE_HTML) || (($tokens[$index + 1] ?? '') !== '(')) {
			continue;
		}

		$name = strtolower(ltrim($token[1], '\\'));
		$before = $tokens[$index - 1] ?? '';

		if (!in_array($name, $names, true)
			|| (is_array($before) && in_array($before[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW), true))) {
			continue;
		}

		if (($name === 'mail') && (shell_calls_listed_test_arguments($tokens, $index + 1) < 5)) {
			continue;
		}

		$found[$name] = (isset($found[$name]) ? $found[$name] : 0) + 1;
	}

	return $found;
}

// How many arguments the call has whose bracket opens at $open.
function shell_calls_listed_test_arguments(array $tokens, $open)
{
	$depth = 0;
	$arguments = 1;

	for ($index = $open; isset($tokens[$index]); $index++) {
		$token = $tokens[$index];

		if (in_array($token, array('(', '[', '{'), true)) {
			$depth++;
		} elseif (in_array($token, array(')', ']', '}'), true)) {
			if (--$depth === 0) {
				break;
			}
		} elseif (($token === ',') && ($depth === 1)) {
			$arguments++;
		}
	}

	return $arguments;
}

function test_shell_calls_listed_the_reader()
{
	$source = '<?php $a = ' . pg_test_join('shell_', 'exec') . '("x"); $b = \\' . pg_test_join('sys', 'tem') . ' ("x"); $o->exec("x"); /* exec("x") */ $s = "exec(1)"; '
		. '$c = ' . pg_test_join('`', 'ls', '`') . '; mail($a, $b, $c, array(1, 2, 3)); mail($a, $b, $c, $d, "-f" . $e); class K { function exec() {} }';

	pg_assert_same(array('shell_exec' => 1, 'system' => 1, 'backtick' => 1, 'mail' => 1), shell_calls_listed_test_found($source));
}

function test_shell_calls_listed_every_call_has_its_row()
{
	$product = array();
	$libraries = array();
	$root = PG_FUNCTIONS_DIR . '/';
	$skip = array('data');
	$library = '/^(?:includes\/(?:phpmailer|stripe|iyzipay-php|boxpacker|dompdf)|assets\/lib)\//';
	$filter = new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		function ($file) use ($root, $skip) {
			$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));

			return $file->isDir() ? !in_array($path, $skip, true) : (substr($path, -4) === '.php');
		}
	);

	foreach (new RecursiveIteratorIterator($filter) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));

		foreach (shell_calls_listed_test_found((string) file_get_contents($file->getPathname())) as $name => $count) {
			if (preg_match($library, $path) === 1) {
				$libraries[$path . ': ' . $name] = $count;
			} else {
				$product[$path . ': ' . $name] = $count;
			}
		}
	}

	foreach (array(array(shell_calls_listed_test_product(), $product), array(shell_calls_listed_test_libraries(), $libraries)) as $pair) {
		$listed = array_map('current', $pair[0]);
		ksort($listed);
		ksort($pair[1]);
		pg_assert_same($listed, $pair[1], 'write a new call into the list of this file, with what it is handed');
	}
}
