<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Finds the places of product code that read erp_invoices.order_id: a SQL
 * statement that compares or takes the column, and an array key 'order_id'
 * read from a row of that table. The column holds 0 on an invoice of several
 * orders, so such a place misses those orders unless it also asks
 * includes/erp/invoice_orders.php.
 *
 * It reads tokens, not a grammar: the texts of one statement are joined, and
 * a variable counts as an invoice row when the statement that fills it reads
 * erp_invoices, or by its name. A row handed to a function under another name
 * is not seen.
 *
 * Not a test file (tools/test.php runs tests/*_test.php only): a test
 * requires it with require_once(__DIR__ . '/helpers/invoice_order_scan.php').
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
 * The statements of a source, each cut at ; { and }.
 *
 * @param string $source
 * @return array rows of function ('' outside one), line, code (without comments) and sql (its texts
 *               joined, with ? for what stands between them)
 */
function pg_test_statements($source)
{
	$tokens = token_get_all($source);
	$empty = array('function' => '', 'line' => 0, 'code' => '', 'sql' => '');
	$found = array();
	$statement = $empty;
	$function = '';
	$function_depth = 0;
	$depth = 0;
	$line = 1;

	foreach ($tokens as $index => $token) {
		$id = is_array($token) ? $token[0] : null;
		$text = is_array($token) ? $token[1] : $token;
		$line = is_array($token) ? $token[2] : $line;

		if (in_array($id, array(T_COMMENT, T_DOC_COMMENT, T_WHITESPACE), true)) {
			$statement['code'] .= ' ';
			continue;
		}

		if ($id === T_FUNCTION) {
			$name = $tokens[$index + 2] ?? null;

			if (is_array($name) && ($name[0] === T_STRING)) {
				$function = $name[1];
				$function_depth = $depth;
			}
		}

		if (($text === '{') || ($id === T_CURLY_OPEN) || ($id === T_DOLLAR_OPEN_CURLY_BRACES)) {
			$depth++;
		} elseif ($text === '}') {
			$depth--;
		}

		if ($statement['line'] === 0) {
			$statement['line'] = $line;
			$statement['function'] = $function;
		}

		$statement['code'] .= $text;

		if (($id === null) && in_array($text, array(';', '{', '}'), true)) {
			$found[] = $statement;
			$statement = $empty;

			if (($text === '}') && ($depth === $function_depth)) {
				$function = '';
			}
		} elseif ($id === T_CONSTANT_ENCAPSED_STRING) {
			$statement['sql'] .= substr($text, 1, -1);
		} elseif ($id === T_ENCAPSED_AND_WHITESPACE) {
			$statement['sql'] .= $text;
		} elseif (($id === T_VARIABLE) || ($id === T_STRING)) {
			$statement['sql'] .= '?';
		}
	}

	return $found;
}

/**
 * Whether a statement's SQL compares or takes the order of an invoice's header.
 *
 * @param string $sql
 * @return bool
 */
function pg_test_sql_reads_invoice_order($sql)
{
	$reads = (preg_match('/\b(?:FROM|JOIN|UPDATE)\s+erp_invoices\b/i', $sql) === 1);

	if (!$reads && (strpos($sql, 'erp_invoices.order_id') === false)) {
		return false;
	}

	$names = array('erp_invoices');

	if (preg_match_all('/\berp_invoices\s+(?:AS\s+)?(?!(?:WHERE|SET|ON|LEFT|INNER|JOIN|ORDER|GROUP|LIMIT|FORCE|USE|SELECT|USING|UNION)\b)([a-z_]\w*)/i', $sql, $matches)) {
		$names = array_merge($names, $matches[1]);
	}

	foreach (array_unique($names) as $name) {
		$column = '\b' . preg_quote($name, '/') . '\.order_id\b';

		if (preg_match('/' . $column . '\s*(?:=|<|>|!|IN\b|NOT\b|IS\b)|(?:=|<|>|\bIN|DISTINCT|SELECT|\()\s*\(?\s*' . $column . '/i', $sql)) {
			return true;
		}
	}

	return $reads && (preg_match('/\bWHERE\b.*(?<![.\w])order_id\s*(?:=|<|>|!|IN\b)/is', $sql) === 1);
}

/**
 * The places of a source that read the order of an invoice's header.
 *
 * @param string $source
 * @return array rows of function and line
 */
function pg_test_invoice_order_reads($source)
{
	$found = array();
	$rows = array();
	$function = null;

	foreach (pg_test_statements($source) as $statement) {
		$code = $statement['code'];

		if ($statement['function'] !== $function) {
			$function = $statement['function'];
			$rows = array();
		}

		$invoices = (preg_match('/\b(?:FROM|JOIN|UPDATE)\s+erp_invoices\b/i', $statement['sql']) === 1);

		if (preg_match('/foreach\s*\((.*)\bas\s+(?:\$\w+\s*=>\s*)?(\$\w+)\s*\)/s', $code, $matches)) {
			preg_match_all('/\$\w+/', $matches[1], $sources);
			$rows[$matches[2]] = $invoices || array_filter(array_intersect_key($rows, array_flip($sources[0])));
		} elseif (preg_match('/^\s*(\$\w+)\s*=(?![=>])\s*(?:\(array\)\s*)?(\$\w+)?/', $code, $matches)) {
			// A variable filled again keeps what it held, unless it is filled
			// from another table: a list goes through functions and back.
			$other = !$invoices && (preg_match('/\bFROM\s+\w/i', $statement['sql']) === 1);
			$rows[$matches[1]] = !$other && ($invoices || !empty($rows[$matches[1]]) || !empty($rows[$matches[2] ?? '']));
		} elseif ($invoices && preg_match('/^\s*(\$\w+)\s*\[[^\]]*\]\s*=(?!=)/', $code, $matches)) {
			$rows[$matches[1]] = true;
		}

		$reads = pg_test_sql_reads_invoice_order($statement['sql']);

		if (preg_match_all('/(\$\w+)(?:\[\$?\w+\])?\[\'order_id\'\](?!\s*=[^=>])/', $code, $matches)) {
			foreach ($matches[1] as $name) {
				$reads = $reads || !empty($rows[$name]) || in_array($name, array('$invoice', '$parent', '$doc', '$document', '$bill', '$original'), true);
			}
		}

		if ($reads) {
			$found[] = array('function' => $statement['function'], 'line' => $statement['line']);
		}
	}

	return $found;
}

/**
 * The same over every PHP file below a directory.
 *
 * @param string $directory
 * @return array 'file function' (the path below the directory, the function or 'top level') => lines
 */
function pg_test_invoice_order_readers($directory)
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (strtolower($file->getExtension()) !== 'php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'order_id') === false) || !preg_match('/erp_invoice|\$invoice\b/', $source)) {
			continue;
		}

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));

		foreach (pg_test_invoice_order_reads($source) as $read) {
			$found[$path . ' ' . ($read['function'] ?: 'top level')][] = $read['line'];
		}
	}

	ksort($found);

	return $found;
}
