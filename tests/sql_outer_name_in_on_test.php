<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A guard over the product tree: no subquery names a table of the query
 * around it in the ON of a join. MariaDB and MySQL 8 run such a query; MySQL
 * 5.7 answers "Unknown column … in 'on clause'", and the screen that asks it
 * ends in "Query failed.". The condition stands in the subquery's WHERE,
 * which every server reads alike.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

/**
 * The texts of a PHP source, one a statement: its strings put together, a
 * tilde for each expression between them.
 *
 * @param string $source
 * @return array line => text
 */
function sql_outer_name_test_texts($source)
{
	$texts = array();
	$text = '';
	$line = 0;

	foreach (token_get_all($source) as $token) {
		$id = is_array($token) ? $token[0] : 0;
		$part = is_array($token) ? $token[1] : $token;

		if (is_array($token) && ($text === '')) {
			$line = $token[2];
		}

		if (in_array($id, array(T_COMMENT, T_DOC_COMMENT, T_WHITESPACE), true)) {
			continue;
		}

		if (in_array($part, array(';', '{', '}'), true)) {
			if (stripos($text, 'JOIN') !== false) {
				$texts[$line] = $text;
			}

			$text = '';
		} elseif ($id === T_CONSTANT_ENCAPSED_STRING) {
			$text .= stripcslashes(substr($part, 1, -1));
		} elseif ($id === T_ENCAPSED_AND_WHITESPACE) {
			$text .= $part;
		} elseif (substr($text, -1) !== '~') {
			$text .= '~';
		}
	}

	return $texts;
}

/**
 * The names an ON of a subquery uses although the subquery has no table of
 * that name.
 *
 * @param string $sql  a query, or the text of a PHP statement that builds one
 * @return string[] each name with its condition
 */
function sql_outer_name_test_found($sql)
{
	$sql = (string) preg_replace("/'[^']*'/", "''", (string) preg_replace('/\s+/', ' ', $sql));
	$open = array();
	$found = array();

	for ($i = 0, $length = strlen($sql); $i < $length; $i++) {
		if ($sql[$i] === '(') {
			$open[] = $i;
		} elseif (($sql[$i] === ')') && $open) {
			$start = array_pop($open);
			$select = substr($sql, $start + 1, $i - $start - 1);

			if (preg_match('/^\s*SELECT\b/i', $select) && (stripos($select, 'JOIN') !== false)) {
				$found = array_merge($found, sql_outer_name_test_of_select($select));
			}
		}
	}

	return array_values(array_unique($found));
}

/**
 * The tables a FROM names, by alias where they have one.
 *
 * @param string $from  from FROM on
 * @return array name => true
 */
function sql_outer_name_test_tables($from)
{
	$after = '(?!(?:ON|WHERE|INNER|LEFT|RIGHT|CROSS|JOIN|STRAIGHT_JOIN|ORDER|GROUP|HAVING|LIMIT|USE|FORCE|USING)\b)';
	$names = array();
	preg_match_all('/(?:\bFROM|\bJOIN|,)\s*`?([a-z_0-9~]+)`?(?:\s+(?:AS\s+)?' . $after . '`?([a-z_0-9]+)`?)?/i', $from, $tables, PREG_SET_ORDER);

	foreach ($tables as $table) {
		$names[strtolower(isset($table[2]) ? $table[2] : $table[1])] = true;
	}

	// What stands right before an ON or a JOIN is a table, a derived one too,
	// and so is the name after a closed bracket.
	preg_match_all('/([a-z_0-9]+)`?\s+(?:ON|INNER|LEFT|CROSS|JOIN)\b/i', $from, $joined);
	preg_match_all('/\}\s*(?:AS\s+)?' . $after . '`?([a-z_0-9]+)/i', $from, $derived);

	foreach (array_merge($joined[1], $derived[1]) as $name) {
		$names[strtolower($name)] = true;
	}

	return $names;
}

// The names of one SELECT. A subquery in it leaves behind the names that are
// none of its own tables: in an ON they have to be tables of this SELECT.
function sql_outer_name_test_of_select($select)
{
	do {
		$before = $select;
		$select = (string) preg_replace_callback('/\(\s*(SELECT\b[^()]*)\)/i', function ($match) {
			$left = array();

			foreach ((array) preg_split('/\bUNION\b/i', $match[1]) as $part) {
				$names = sql_outer_name_test_tables((string) stristr((string) $part, 'FROM '));
				preg_match_all('/(?<![~\w])([a-z_][a-z_0-9]*)\.[a-z_]/i', (string) $part, $used);

				foreach ($used[1] as $name) {
					if (!isset($names[strtolower($name)])) {
						$left[$name] = $name . '.x';
					}
				}
			}

			return '{~ ' . implode(' ', $left) . '}';
		}, $select);
		$select = (string) preg_replace('/\((?!\s*SELECT)([^()]*)\)/i', '{$1}', $select);
	} while ($select !== $before);

	$found = array();

	// Each part of a UNION has tables of its own.
	foreach ((array) preg_split('/\bUNION\b/i', $select) as $part) {
		$from = (string) stristr((string) $part, 'FROM ');

		// A piece of PHP between the joins may bring tables with it.
		if (preg_match('/~\s*(?:INNER|LEFT|CROSS|STRAIGHT_JOIN|JOIN)\b/i', (string) preg_replace('/\bON\b.*?(?=\b(?:INNER|LEFT|CROSS|STRAIGHT_JOIN|JOIN|WHERE)\b|$)/i', '', $from))) {
			continue;
		}

		$names = sql_outer_name_test_tables($from);
		preg_match_all('/\bON\b(.*?)(?=\b(?:INNER|LEFT|RIGHT|CROSS|JOIN|STRAIGHT_JOIN|WHERE|GROUP BY|ORDER BY|HAVING|LIMIT)\b|$)/i', $from, $conditions);

		foreach ($conditions[1] as $condition) {
			preg_match_all('/(?<![~\w])([a-z_][a-z_0-9]*)\.[a-z_]/i', $condition, $used);

			foreach ($used[1] as $name) {
				if (!isset($names[strtolower($name)])) {
					$found[] = $name . ' in ON ' . trim($condition);
				}
			}
		}
	}

	return $found;
}

function test_sql_outer_name_is_found()
{
	$found = function ($sql) {
		return count(sql_outer_name_test_found($sql));
	};

	pg_assert_same(1, $found('SELECT 1 FROM a WHERE NOT EXISTS (SELECT 1 FROM b LEFT JOIN c ON c.id = b.id AND c.language = a.language WHERE b.x = a.x)'), 'the table around it');
	pg_assert_same(1, $found('SELECT (SELECT COUNT(*) FROM b INNER JOIN c ON c.at > a.at) AS n FROM a'), 'in a column');
	pg_assert_same(0, $found('SELECT 1 FROM a WHERE NOT EXISTS (SELECT 1 FROM b LEFT JOIN c ON c.id = b.id WHERE c.language = a.language)'), 'in WHERE');
	pg_assert_same(0, $found('SELECT 1 FROM a INNER JOIN b ON b.id = a.id'), 'a query of its own');
	pg_assert_same(0, $found('SELECT 1 FROM a WHERE EXISTS (SELECT 1 FROM b AS x INNER JOIN c y ON y.id = x.id AND y.n = (SELECT MAX(d.n) FROM d WHERE d.id = x.id))'), 'aliases and a subquery inside');
	pg_assert_same(1, $found('SELECT (SELECT 1 FROM b INNER JOIN c ON c.id = (SELECT MAX(d.id) FROM d WHERE d.a_id = a.id) WHERE b.a_id = a.id) AS n FROM a'), 'in a subquery of the ON');
}

function test_sql_no_outer_name_in_an_on()
{
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);
	$skip = '#/(includes/(dompdf|phpmailer|vendor|htmlpurifier)|vendor|languages)/#i';
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if ((substr($path, -4) !== '.php') || preg_match($skip, $path)) {
			continue;
		}

		$source = (string) file_get_contents($path);

		// A subquery with a join in it: the other files need no reading.
		if (!preg_match('/\(\s*SELECT\b/i', $source) || (stripos($source, 'JOIN') === false)) {
			continue;
		}

		foreach (sql_outer_name_test_texts($source) as $line => $text) {
			foreach (sql_outer_name_test_found($text) as $name) {
				$found[] = ltrim(substr($path, strlen($root)), '/') . ':' . $line . ' ' . $name;
			}
		}
	}

	pg_assert_same(array(), $found);
}

// The condition names pick_waves, which the guard above cannot read out of
// the function call.
function test_sql_the_wave_list_asks_for_its_packs_in_where()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
	$list = substr($source, (int) strpos($source, 'function pg_pick_wave_list('), 4000);

	pg_assert_contains('pick_waves.created_at', pg_pack_of_wave_sql());
	pg_assert_same(0, preg_match('/JOIN order_packs ON[^\n]*pg_pack_of_wave_sql\(\)/', $list), 'the wave is the query around it');
	pg_assert_contains('AS has_closed_pack', $list);
}

// Read as it is built: the newest invoice comes out of a function.
function test_sql_what_came_in_of_an_order_asks_its_receipt()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_part_payment.php');

	$sql = 'SELECT ' . pg_order_cancel_received_sql() . ' FROM orders';

	pg_assert_contains('last_bill.order_id = cash.order_id', $sql);
	pg_assert_same(array(), sql_outer_name_test_found($sql));
}
