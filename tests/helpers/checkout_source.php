<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The source of a checkout handler as it runs: submit_order.php and
 * express_order.php with the functions of includes/fn/order_checks.php and
 * includes/fn/checkout_contact.php written in place of their calls. A test
 * that says "this is asked before that" reads the order of the steps from it,
 * whichever file a step stands in.
 *
 * Not a test file (tools/test.php runs tests/*_test.php only): a test
 * requires it with require_once(__DIR__ . '/helpers/checkout_source.php').
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/source_reader.php');

/**
 * The functions of a module: name => parameters and body, the body without
 * its braces.
 *
 * @param string $path
 * @return array
 */
function pg_test_checkout_functions($path)
{
	$source = (string) pg_test_read_source($path);
	$functions = array();
	preg_match_all('/^function (\w+)\(([^)\n]*(?:\([^)\n]*\)[^)\n]*)*)\)\n\{\n(.*?)^\}$/ms', $source, $found, PREG_SET_ORDER);

	foreach ($found as $function) {
		preg_match_all('/\$(\w+)/', $function[2], $names);
		$functions[$function[1]] = array('parameters' => $names[1], 'body' => $function[3]);
	}

	return $functions;
}

/**
 * The arguments of a call as they are written, and where the call ends.
 *
 * @param string $source
 * @param int    $open  the place of the call's opening bracket
 * @return array  arguments, end
 */
function pg_test_checkout_arguments($source, $open)
{
	$arguments = array('');
	$depth = 0;

	for ($at = $open, $length = strlen($source); $at < $length; $at++) {
		$sign = $source[$at];
		$depth += in_array($sign, array('(', '['), true) ? 1 : (in_array($sign, array(')', ']'), true) ? -1 : 0);

		if ($depth === 0) {
			break;
		}

		if (($sign === ',') && ($depth === 1)) {
			$arguments[] = '';
		} elseif ($at > $open) {
			$arguments[count($arguments) - 1] .= $sign;
		}
	}

	return array('arguments' => array_map('trim', $arguments), 'end' => $at);
}

/**
 * A file under pinegrap/ with the calls written out; one that calls none of
 * them comes as it is. A call that is a statement gives way to the body; the body of a call whose answer is used is
 * written before the line that uses it.
 *
 * @param string $file
 * @return string
 */
function pg_test_checkout_source($file)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$functions = pg_test_checkout_functions(PG_FUNCTIONS_DIR . '/includes/fn/order_checks.php')
		+ pg_test_checkout_functions(PG_FUNCTIONS_DIR . '/includes/fn/checkout_contact.php');

	foreach ($functions as $name => $function) {
		if (preg_match('/(?<!function )\b' . $name . '\(/', $source, $found, PREG_OFFSET_CAPTURE) !== 1) {
			continue;
		}

		$at = $found[0][1];

		$call = pg_test_checkout_arguments($source, $at + strlen($name));
		$values = array();

		foreach ($function['parameters'] as $index => $parameter) {
			if (isset($call['arguments'][$index]) && ($call['arguments'][$index] !== '$' . $parameter)) {
				$values[$parameter] = $call['arguments'][$index];
			}
		}

		$body = (string) preg_replace_callback('/(\(int\) )?\$(\w+)\b/', function ($word) use ($values) {
			$value = $values[$word[2]] ?? null;

			return ($value === null) ? $word[0] : (((strpos($value, '(int) ') === 0) ? '' : $word[1]) . $value);
		}, $function['body']);

		$line = (int) strrpos(substr($source, 0, $at), "\n") + 1;
		$indent = substr($source, $line, strspn($source, ' ', $line));
		$body = (string) preg_replace('/^    (?=\S| )/m', $indent, $body);
		$statement = (trim(substr($source, $line, $at - $line)) === '') && (($source[$call['end'] + 1] ?? '') === ';');
		$source = $statement
			? substr($source, 0, $line) . $body . substr($source, $call['end'] + 3)
			: substr($source, 0, $line) . $body . substr($source, $line);
	}

	return $source;
}
