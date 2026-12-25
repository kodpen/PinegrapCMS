<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads a migration file (pinegrap/includes/migrations/<version>.php) as text
 * and says in which shape each table is created and what the other steps of
 * the same file do to it. The rule it serves: a table the version creates is
 * created in its last shape, and a later step is only the catch-up for a
 * database that ran an earlier one
 * (docs/memory/release/open-version-creates-last-shape.md).
 *
 * The steps are followed, not searched for: from upgrade_to_<version>() every
 * function of the file is walked in the order of its call, with the values its
 * variables hold, so a column added in a loop over a list, a group of columns
 * added at once, a closure and a written-out ALTER TABLE all count. Both sides
 * of an if are walked. A value only the database knows is MIGRATION_SHAPE_UNKNOWN.
 *
 * No file is included and no database is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

// Stands for a value, or a part of one, that the source does not show.
define('MIGRATION_SHAPE_UNKNOWN', "\0");

/**
 * What the steps of a migration file do to tables, in the order they run.
 *
 * @param  string $source the file's text
 * @return array[] op (create, add_column, add_index, modify_column,
 *                 drop_column, drop_index, drop_table, rename), table, name
 *                 (column or index), definition, step (the function
 *                 upgrade_to_<version>() calls) and line; a create carries
 *                 columns and indexes, name => definition
 */
function migration_shape_events($source)
{
	$tokens = array();
	$line = 1;

	foreach (token_get_all($source) as $token) {
		if (is_array($token)) {
			$line = $token[2];
			if (!in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
				$tokens[] = $token;
			}
		} else {
			$tokens[] = array(0, $token, $line);
		}
	}

	$run = array('tokens' => $tokens, 'functions' => array(), 'events' => array(), 'step' => '', 'depth' => 0);
	$entry = '';

	for ($i = 0, $count = count($tokens); $i < $count; $i++) {
		if (($tokens[$i][0] === T_FUNCTION) && isset($tokens[$i + 1]) && ($tokens[$i + 1][0] === T_STRING)) {
			$name = $tokens[$i + 1][1];
			$run['functions'][$name] = migration_shape_function($tokens, $i + 2);
			$i = $run['functions'][$name]['end'];

			if (strpos($name, 'upgrade_to_') === 0) {
				$entry = $name;
			}
		}
	}

	if ($entry !== '') {
		$env = array();
		migration_shape_walk($run, $run['functions'][$entry]['start'], $run['functions'][$entry]['end'], $env);
	}

	return $run['events'];
}

/**
 * The changes a creating step does not hold: a column or an index another step
 * adds that the CREATE TABLE lacks, one it writes in another shape, one a
 * later step drops, and a column the version adds to an older table and then
 * retypes. A second statement inside the creating step itself is no change.
 *
 * @param  string $source the file's text
 * @return array[] table, name, op, reason (missing, other shape, dropped,
 *                 unread),
 *                 step, line, and of what brought it first created_op
 *                 (create or add_column), created_step, created_line
 */
function migration_shape_findings($source)
{
	$tables = array();
	$added = array();
	$findings = array();

	foreach (migration_shape_events($source) as $event) {
		$table = $event['table'];
		$name = $event['name'];

		if ($event['op'] === 'create') {
			if (!isset($tables[$table])) {
				$tables[$table] = $event;
			}

			continue;
		}

		$reason = '';
		$from = null;

		if (isset($tables[$table])) {
			$from = $tables[$table];
			$list = in_array($event['op'], array('add_index', 'drop_index'), true) ? $from['indexes'] : $from['columns'];
			$held = isset($list[$name]) ? $list[$name] : null;

			if ($event['op'] === 'drop_column' || $event['op'] === 'drop_index') {
				$reason = ($held !== null) ? 'dropped' : '';
			} elseif ($event['op'] === 'drop_table' || $event['op'] === 'rename') {
				$reason = 'dropped';
			} elseif ($held === null) {
				$reason = 'missing';
			} else {
				$reason = migration_shape_compare($held, $event['definition']);
			}
		} elseif ($event['op'] === 'add_column') {
			if (!isset($added[$table][$name])) {
				$added[$table][$name] = $event;
			}
		} elseif (isset($added[$table][$name]) && ($event['op'] === 'modify_column' || $event['op'] === 'drop_column')) {
			$from = $added[$table][$name];

			if ($event['op'] === 'drop_column') {
				$reason = 'dropped';
			} else {
				$reason = migration_shape_compare($from['definition'], $event['definition']);
			}
		}

		if (($reason === '') || ($from['step'] === $event['step'])) {
			continue;
		}

		// A group added at once is written a second time, column by column,
		// for a server that refuses it: one change.
		$findings[$event['step'] . '|' . $event['op'] . '|' . $table . '|' . $name] = array(
			'table' => $table,
			'name' => $name,
			'op' => $event['op'],
			'reason' => $reason,
			'step' => $event['step'],
			'line' => $event['line'],
			'created_op' => $from['op'],
			'created_step' => $from['step'],
			'created_line' => $from['line'],
		);
	}

	return array_values($findings);
}

/**
 * The findings as a text for whoever has to act on them: a line for each,
 * with the place that changes the table and the place that creates it, and
 * what to do about them.
 *
 * @param  array[] $findings what migration_shape_findings() answers
 * @param  string  $file     the migration file's name
 * @return string  '' when there is no finding
 */
function migration_shape_message($findings, $file)
{
	if (count($findings) === 0) {
		return '';
	}

	$reasons = array(
		'missing' => 'missing in the creating step',
		'other shape' => 'another shape in the creating step',
		'dropped' => 'dropped later, so the creating step leaves it out',
		'unread' => 'not readable, the source does not show its shape: write it plainly',
	);
	$done = array(
		'add_column' => 'added', 'add_index' => 'added', 'modify_column' => 'changed',
		'drop_column' => 'dropped', 'drop_index' => 'dropped', 'drop_table' => 'dropped', 'rename' => 'renamed',
	);
	$lines = array($file . ' changes in a later step what it creates itself:');

	foreach ($findings as $finding) {
		$what = 'table ' . $finding['table'];

		if ($finding['name'] !== '') {
			$kind = in_array($finding['op'], array('add_index', 'drop_index'), true) ? 'index ' : 'column ';
			$what = $kind . $finding['table'] . '.' . str_replace(MIGRATION_SHAPE_UNKNOWN, '(name not readable)', $finding['name']);
		}

		$reason = ($finding['op'] === 'rename') ? 'renamed later, so the creating step uses the new name' : $reasons[$finding['reason']];

		$lines[] = '- ' . $what . ': ' . $reason
			. '; ' . $done[$finding['op']] . ' by ' . $finding['step'] . '(), line ' . $finding['line']
			. '; ' . (($finding['created_op'] === 'create') ? 'CREATE TABLE in ' : 'first added in ') . $finding['created_step'] . '(), line ' . $finding['created_line'];
	}

	$lines[] = 'The change belongs into the creating step, with the catch-up step in the same PR for sites that installed a beta: docs/memory/release/open-version-creates-last-shape.md';

	return implode("\n", $lines);
}

/**
 * What keeps a held definition from giving the asked one: '' for nothing,
 * "other shape", or "unread" where the source does not show what is asked.
 * Of an ENUM widened from what the database holds, the values the source
 * does show have to be in the held one.
 */
function migration_shape_compare($held, $asked)
{
	if (strpos($asked, MIGRATION_SHAPE_UNKNOWN) === false) {
		return (migration_shape_normal($held) === migration_shape_normal($asked)) ? '' : 'other shape';
	}

	if (preg_match('/^\s*ENUM\s*\((.*)\)/is', $asked, $list) !== 1) {
		return 'unread';
	}

	preg_match_all("/'([^']+)'/", str_replace("'" . MIGRATION_SHAPE_UNKNOWN . "'", '', $list[1]), $values);

	foreach ($values[1] as $value) {
		if (strpos($held, "'" . $value . "'") === false) {
			return 'other shape';
		}
	}

	return (count($values[1]) > 0) ? '' : 'unread';
}

/**
 * One spelling of a column's or an index's definition: no place in the table,
 * no display width of an integer, INDEX as KEY, upper case outside quotes.
 */
function migration_shape_normal($definition)
{
	$parts = preg_split("/('(?:[^'\\\\]|\\\\.|'')*')/", trim($definition), -1, PREG_SPLIT_DELIM_CAPTURE);

	foreach ($parts as $i => $part) {
		if (($i % 2) === 0) {
			$part = strtoupper(str_replace('`', '', $part));
			$part = preg_replace('/\s+/', ' ', $part);
			// TINYINT(1) is kept: servers tell it from TINYINT.
			$part = preg_replace('/\b(SMALLINT|MEDIUMINT|INT|BIGINT)\(\d+\)/', '$1', $part);
			$part = preg_replace('/\bTINYINT\((?!1\))\d+\)/', 'TINYINT', $part);
			$part = preg_replace('/\s*([(),])\s*/', '$1', $part);
			$part = preg_replace('/\bINDEX\b/', 'KEY', $part);
			$part = preg_replace('/ (AFTER \w+|FIRST)$/', '', $part);
			$parts[$i] = $part;
		}
	}

	$text = trim(implode('', $parts));

	// NULL and DEFAULT NULL are what a column is without them.
	if (strpos($text, 'NOT NULL') === false) {
		$text = trim(preg_replace('/( DEFAULT)? NULL\b/', '', $text));
	}

	return $text;
}

/**
 * The columns and the indexes of a CREATE TABLE statement, name => definition.
 *
 * @return array table, columns, indexes, or an empty array for another text
 */
function migration_shape_create($sql)
{
	if (preg_match('/^\s*CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`?(\w+)`?\s*\((.*)\)[^)]*$/is', $sql, $match) !== 1) {
		return array();
	}

	$columns = array();
	$indexes = array();

	foreach (migration_shape_split($match[2]) as $part) {
		if (preg_match('/^PRIMARY KEY/i', $part)) {
			$indexes['PRIMARY'] = $part;
		} elseif (preg_match('/^(?:(?:UNIQUE|FULLTEXT|SPATIAL)\s+)?(?:KEY|INDEX)\s+`?(\w+)/i', $part, $name) || preg_match('/^(?:UNIQUE|FULLTEXT|SPATIAL)\s+`?(\w+)/i', $part, $name)) {
			$indexes[$name[1]] = $part;
		} elseif (preg_match('/^`?(\w+)`?\s+(.*)$/s', $part, $name)) {
			$columns[$name[1]] = $name[2];
		}
	}

	return array('table' => $match[1], 'columns' => $columns, 'indexes' => $indexes);
}

/**
 * The parts of a list, cut at the commas outside brackets and quotes.
 */
function migration_shape_split($text)
{
	$parts = array('');
	$depth = 0;
	$quote = '';

	for ($i = 0, $length = strlen($text); $i < $length; $i++) {
		$char = $text[$i];

		if ($quote !== '') {
			if ($char === $quote) {
				$quote = '';
			}
		} elseif (($char === "'") || ($char === '"') || ($char === '`')) {
			$quote = $char;
		} elseif ($char === '(') {
			$depth++;
		} elseif ($char === ')') {
			$depth--;
		} elseif (($char === ',') && ($depth === 0)) {
			$parts[] = '';

			continue;
		}

		$parts[count($parts) - 1] .= $char;
	}

	return array_values(array_filter(array_map('trim', $parts), 'strlen'));
}

/**
 * The changes a written-out ALTER TABLE, CREATE INDEX, DROP TABLE or RENAME
 * TABLE makes: op, table, name and definition of each.
 */
function migration_shape_statement($sql)
{
	$changes = array();

	if (preg_match('/^\s*DROP TABLE\s+(?:IF EXISTS\s+)?`?([\w\x00]+)/i', $sql, $match)) {
		return array(array('drop_table', $match[1], '', ''));
	}

	if (preg_match('/^\s*RENAME TABLE\s+`?([\w\x00]+)/i', $sql, $match)) {
		return array(array('rename', $match[1], '', ''));
	}

	if (preg_match('/^\s*CREATE\s+((?:UNIQUE|FULLTEXT|SPATIAL)\s+)?INDEX\s+`?(\w+)`?\s+ON\s+`?([\w\x00]+)`?\s*(\(.*)$/is', $sql, $match)) {
		return array(array('add_index', $match[3], $match[2], $match[1] . 'KEY ' . $match[2] . ' ' . $match[4]));
	}

	if (preg_match('/^\s*ALTER TABLE\s+`?([\w\x00]+)`?\s+(.*)$/is', $sql, $match) !== 1) {
		return $changes;
	}

	foreach (migration_shape_split($match[2]) as $part) {
		if (preg_match('/^ADD\s+(PRIMARY KEY.*)$/is', $part, $m)) {
			$changes[] = array('add_index', $match[1], 'PRIMARY', $m[1]);
		} elseif (preg_match('/^ADD\s+((?:(?:UNIQUE|FULLTEXT|SPATIAL)\s+)?(?:KEY|INDEX)\s+`?(\w+).*)$/is', $part, $m) || preg_match('/^ADD\s+((?:UNIQUE|FULLTEXT|SPATIAL)\s+`?(\w+).*)$/is', $part, $m)) {
			$changes[] = array('add_index', $match[1], $m[2], $m[1]);
		} elseif (preg_match('/^ADD\s+(?:COLUMN\s+)?`?([\w\x00]+)`?\s+(.*)$/is', $part, $m)) {
			$changes[] = array('add_column', $match[1], $m[1], $m[2]);
		} elseif (preg_match('/^MODIFY\s+(?:COLUMN\s+)?`?([\w\x00]+)`?\s+(.*)$/is', $part, $m)) {
			$changes[] = array('modify_column', $match[1], $m[1], $m[2]);
		} elseif (preg_match('/^(?:CHANGE\s+(?:COLUMN\s+)?|RENAME\s+COLUMN\s+)`?([\w\x00]+)/i', $part, $m)) {
			$changes[] = array('rename', $match[1], $m[1], $part);
		} elseif (preg_match('/^RENAME\b/i', $part)) {
			$changes[] = array('rename', $match[1], '', $part);
		} elseif (preg_match('/^DROP\s+PRIMARY KEY/i', $part)) {
			$changes[] = array('drop_index', $match[1], 'PRIMARY', '');
		} elseif (preg_match('/^DROP\s+(?:KEY|INDEX)\s+`?([\w\x00]+)/i', $part, $m)) {
			$changes[] = array('drop_index', $match[1], $m[1], '');
		} elseif (preg_match('/^DROP\s+(?:COLUMN\s+)?`?([\w\x00]+)/i', $part, $m)) {
			$changes[] = array('drop_column', $match[1], $m[1], '');
		}
	}

	return $changes;
}

// ─── Following the steps ─────────────────────────────────────────────────────

/**
 * The parameters and the body of a function whose parameter list opens at $i:
 * start and end are the places inside its braces.
 */
function migration_shape_function($tokens, $i)
{
	while ($tokens[$i][1] !== '(') {
		$i++;
	}

	$close = migration_shape_close($tokens, $i);
	$params = array();

	for ($p = $i; $p < $close; $p++) {
		if ($tokens[$p][0] === T_VARIABLE) {
			$params[] = $tokens[$p][1];
		}
	}

	while ($tokens[$close][1] !== '{') {
		$close++;
	}

	return array('params' => $params, 'start' => $close + 1, 'end' => migration_shape_close($tokens, $close));
}

/**
 * The place of the bracket that closes the one at $i.
 */
function migration_shape_close($tokens, $i)
{
	$depth = 0;

	for ($count = count($tokens); $i < $count; $i++) {
		$text = $tokens[$i][1];

		if (($text === '(') || ($text === '[') || ($text === '{') || ($text === '${')) {
			$depth++;
		} elseif (($text === ')') || ($text === ']') || ($text === '}')) {
			$depth--;

			if ($depth === 0) {
				return $i;
			}
		}
	}

	return $i - 1;
}

/**
 * The ranges between $start and $end cut at a mark outside every bracket.
 */
function migration_shape_ranges($tokens, $start, $end, $mark)
{
	$ranges = array();
	$from = $start;
	$quoted = false;

	for ($i = $start; $i < $end; $i++) {
		$text = $tokens[$i][1];

		if ($text === '"') {
			$quoted = !$quoted;
		} elseif ($quoted) {
			continue;
		} elseif (($text === '(') || ($text === '[') || ($text === '{')) {
			$i = migration_shape_close($tokens, $i);
		} elseif ($text === $mark) {
			$ranges[] = array($from, $i);
			$from = $i + 1;
		}
	}

	if ($from < $end) {
		$ranges[] = array($from, $end);
	}

	return $ranges;
}

/**
 * Walks the tokens from $start to $end: keeps what the variables hold, runs a
 * loop over a known list once for each entry, goes into the functions of the
 * file and the closures, and notes what the helpers do.
 */
function migration_shape_walk(&$run, $start, $end, &$env)
{
	$tokens = $run['tokens'];

	for ($i = $start; $i < $end; $i++) {
		$id = $tokens[$i][0];
		$text = $tokens[$i][1];
		$next = isset($tokens[$i + 1]) ? $tokens[$i + 1][1] : '';

		if (($id === T_VARIABLE) && ($next === '=')) {
			if ($tokens[$i + 2][0] === T_FUNCTION) {
				$env[$text] = array('closure' => migration_shape_function($tokens, $i + 3));
				$i = $env[$text]['closure']['end'];

				continue;
			}

			$ranges = migration_shape_ranges($tokens, $i + 2, $end, ';');
			$env[$text] = migration_shape_value($tokens, $ranges[0][0], $ranges[0][1], $env);
		} elseif (($id === T_VARIABLE) && ($next === '[') && ($tokens[$i + 2][1] === ']') && ($tokens[$i + 3][1] === '=')) {
			$ranges = migration_shape_ranges($tokens, $i + 4, $end, ';');
			$value = migration_shape_value($tokens, $ranges[0][0], $ranges[0][1], $env);

			if (!isset($env[$text]) || !is_array($env[$text])) {
				$env[$text] = array();
			}

			$env[$text][] = $value;
		} elseif (($id === T_VARIABLE) && ($next === '(') && isset($env[$text]) && is_array($env[$text]) && isset($env[$text]['closure'])) {
			migration_shape_enter($run, $env[$text]['closure'], migration_shape_arguments($tokens, $i + 1, $env));
		} elseif (($id === T_LIST) && ($next === '(')) {
			$i = migration_shape_unpack($tokens, $i + 1, $end, $env);
		} elseif ($id === T_FOREACH) {
			$i = migration_shape_loop($run, $i, $end, $env);
		} elseif (($id === T_STRING) && ($next === '(')) {
			if (isset($run['functions'][$text])) {
				if ($run['depth'] === 0) {
					$run['step'] = $text;
				}

				migration_shape_enter($run, $run['functions'][$text], migration_shape_arguments($tokens, $i + 1, $env));
			} else {
				migration_shape_note($run, $text, migration_shape_arguments($tokens, $i + 1, $env), $tokens[$i][2]);
			}
		}
	}
}

/**
 * Gives the variables of list($a, $b) = <list> their values, the bracket at
 * $i, and answers its last place.
 */
function migration_shape_unpack($tokens, $i, $end, &$env)
{
	$close = migration_shape_close($tokens, $i);

	if (($close + 1 >= $end) || ($tokens[$close + 1][1] !== '=')) {
		return $close;
	}

	$ranges = migration_shape_ranges($tokens, $close + 2, $end, ';');
	$value = migration_shape_value($tokens, $ranges[0][0], $ranges[0][1], $env);

	foreach (migration_shape_ranges($tokens, $i + 1, $close, ',') as $place => $range) {
		if ($tokens[$range[0]][0] === T_VARIABLE) {
			$env[$tokens[$range[0]][1]] = (is_array($value) && isset($value[$place])) ? $value[$place] : MIGRATION_SHAPE_UNKNOWN;
		}
	}

	return $close;
}

/**
 * Walks a function's or a closure's body with its arguments.
 */
function migration_shape_enter(&$run, $function, $arguments)
{
	if ($run['depth'] >= 6) {
		return;
	}

	$env = array();

	foreach ($function['params'] as $i => $name) {
		$env[$name] = array_key_exists($i, $arguments) ? $arguments[$i] : MIGRATION_SHAPE_UNKNOWN;
	}

	$run['depth']++;
	migration_shape_walk($run, $function['start'], $function['end'], $env);
	$run['depth']--;
}

/**
 * Walks a foreach at $i and answers its last place.
 */
function migration_shape_loop(&$run, $i, $end, &$env)
{
	$tokens = $run['tokens'];
	$close = migration_shape_close($tokens, $i + 1);
	$as = $i + 2;

	while (($as < $close) && ($tokens[$as][0] !== T_AS)) {
		$as = in_array($tokens[$as][1], array('(', '['), true) ? migration_shape_close($tokens, $as) + 1 : $as + 1;
	}

	$list = migration_shape_value($tokens, $i + 2, $as, $env);
	$names = array();

	for ($p = $as; $p < $close; $p++) {
		if ($tokens[$p][0] === T_VARIABLE) {
			$names[] = $tokens[$p][1];
		}
	}

	if ($tokens[$close + 1][1] === '{') {
		$from = $close + 2;
		$last = migration_shape_close($tokens, $close + 1);
	} else {
		$from = $close + 1;
		$ranges = migration_shape_ranges($tokens, $from, $end, ';');
		$last = $ranges[0][1];
	}

	if (!is_array($list) || isset($list['closure'])) {
		$list = array(MIGRATION_SHAPE_UNKNOWN => MIGRATION_SHAPE_UNKNOWN);
	}

	foreach ($list as $key => $value) {
		if (count($names) > 1) {
			$env[$names[0]] = (string) $key;
		}

		if (count($names) > 0) {
			$env[$names[count($names) - 1]] = $value;
		}

		migration_shape_walk($run, $from, $last, $env);
	}

	return $last;
}

/**
 * The values of a call's arguments, its bracket at $i.
 */
function migration_shape_arguments($tokens, $i, $env)
{
	$values = array();

	foreach (migration_shape_ranges($tokens, $i + 1, migration_shape_close($tokens, $i), ',') as $range) {
		$values[] = migration_shape_value($tokens, $range[0], $range[1], $env);
	}

	return $values;
}

/**
 * What an expression holds: a text, a list, or MIGRATION_SHAPE_UNKNOWN where
 * the source does not say, also as a part of a text.
 */
function migration_shape_value($tokens, $start, $end, $env)
{
	$parts = migration_shape_ranges($tokens, $start, $end, '.');

	if (count($parts) > 1) {
		$text = '';

		foreach ($parts as $part) {
			$value = migration_shape_value($tokens, $part[0], $part[1], $env);
			$text .= is_array($value) ? MIGRATION_SHAPE_UNKNOWN : $value;
		}

		return $text;
	}

	if ($start >= $end) {
		return MIGRATION_SHAPE_UNKNOWN;
	}

	$id = $tokens[$start][0];
	$text = $tokens[$start][1];
	$next = ($start + 1 < $end) ? $tokens[$start + 1][1] : '';

	if (($id === T_ARRAY) || ($text === '[')) {
		$open = ($id === T_ARRAY) ? $start + 1 : $start;
		$list = array();

		if (migration_shape_close($tokens, $open) !== $end - 1) {
			return MIGRATION_SHAPE_UNKNOWN;
		}

		foreach (migration_shape_ranges($tokens, $open + 1, $end - 1, ',') as $range) {
			$pair = migration_shape_ranges($tokens, $range[0], $range[1], '=>');
			$value = migration_shape_value($tokens, $pair[count($pair) - 1][0], $range[1], $env);

			if (count($pair) > 1) {
				$key = migration_shape_value($tokens, $pair[0][0], $pair[0][1], $env);
				$list[is_array($key) ? MIGRATION_SHAPE_UNKNOWN : $key] = $value;
			} else {
				$list[] = $value;
			}
		}

		return $list;
	}

	if ($text === '"') {
		$value = '';

		for ($i = $start + 1; $i < $end - 1; $i++) {
			if ($tokens[$i][0] === T_ENCAPSED_AND_WHITESPACE) {
				$value .= stripcslashes($tokens[$i][1]);
			} elseif (($tokens[$i][0] === T_VARIABLE) && isset($env[$tokens[$i][1]]) && is_string($env[$tokens[$i][1]])) {
				$value .= $env[$tokens[$i][1]];
			} elseif (!in_array($tokens[$i][1], array('{', '}'), true)) {
				$value .= MIGRATION_SHAPE_UNKNOWN;
			}
		}

		return $value;
	}

	if (($id === T_VARIABLE) && isset($env[$text])) {
		$value = $env[$text];

		for ($i = $start + 1; $i < $end; $i = $close + 1) {
			if ($tokens[$i][1] !== '[') {
				return MIGRATION_SHAPE_UNKNOWN;
			}

			$close = migration_shape_close($tokens, $i);
			$key = migration_shape_value($tokens, $i + 1, $close, $env);

			if (!is_array($value) || is_array($key) || !isset($value[$key])) {
				return MIGRATION_SHAPE_UNKNOWN;
			}

			$value = $value[$key];
		}

		return $value;
	}

	if (($id === T_STRING) && ($next === '(') && (migration_shape_close($tokens, $start + 1) === $end - 1)) {
		$arguments = migration_shape_arguments($tokens, $start + 1, $env);

		if ((strtolower($text) === 'implode') && isset($arguments[1]) && is_array($arguments[1]) && !is_array($arguments[0])) {
			return implode($arguments[0], array_filter($arguments[1], 'is_string'));
		}

		if (strtolower($text) === 'array_values') {
			return $arguments[0];
		}

		// What the database already holds is not known, so nothing is taken off.
		if ((strtolower($text) === 'array_diff') && is_array($arguments[0])) {
			return $arguments[0];
		}

		if (strtolower($text) === 'array_merge') {
			$merged = array();

			foreach ($arguments as $argument) {
				$merged = is_array($argument) ? array_merge($merged, $argument) : array_merge($merged, array(MIGRATION_SHAPE_UNKNOWN));
			}

			return $merged;
		}

		if (($text === 'install_quote_name') && isset($arguments[0]) && is_string($arguments[0])) {
			return $arguments[0];
		}
	}

	if ($start + 1 === $end) {
		if ($id === T_CONSTANT_ENCAPSED_STRING) {
			$inner = substr($text, 1, -1);

			return ($text[0] === "'") ? strtr($inner, array("\\'" => "'", '\\\\' => '\\')) : stripcslashes($inner);
		}

		if ($id === T_LNUMBER) {
			return $text;
		}
	}

	return MIGRATION_SHAPE_UNKNOWN;
}

/**
 * Notes what a call of a helper, or of db(), does to a table.
 */
function migration_shape_note(&$run, $function, $arguments, $line)
{
	$changes = array();
	$text = array();

	for ($i = 0; $i < 4; $i++) {
		$text[$i] = (isset($arguments[$i]) && !is_array($arguments[$i])) ? $arguments[$i] : '';
	}

	switch ($function) {
		case 'install_create_table':
			$create = migration_shape_create($text[1]);
			$run['events'][] = array(
				'op' => 'create', 'table' => $text[0], 'name' => '', 'definition' => '',
				'columns' => $create ? $create['columns'] : array(),
				'indexes' => $create ? $create['indexes'] : array(),
				'step' => $run['step'], 'line' => $line,
			);

			return;

		case 'install_add_column':
			$changes[] = array('add_column', $text[0], $text[1], $text[2]);
			break;

		case 'install_add_columns_instant':
			$columns = (isset($arguments[1]) && is_array($arguments[1])) ? $arguments[1] : array(MIGRATION_SHAPE_UNKNOWN => MIGRATION_SHAPE_UNKNOWN);

			foreach ($columns as $column => $definition) {
				$changes[] = array('add_column', $text[0], (string) $column, is_array($definition) ? MIGRATION_SHAPE_UNKNOWN : $definition);
			}

			break;

		case 'install_add_index':
			$changes[] = array('add_index', $text[0], $text[1], $text[2]);
			break;

		case 'install_modify_column':
			$changes[] = array('modify_column', $text[0], $text[1], $text[2]);
			break;

		case 'install_drop_column':
			$changes[] = array('drop_column', $text[0], $text[1], '');
			break;

		case 'install_drop_index':
			$changes[] = array('drop_index', $text[0], $text[1], '');
			break;

		case 'install_drop_table':
			$changes[] = array('drop_table', $text[0], '', '');
			break;

		case 'install_rename_column':
			$changes[] = array('rename', $text[0], $text[1], $text[2]);
			break;

		case 'install_rename_table':
			$changes[] = array('rename', $text[0], '', $text[1]);
			break;

		case 'db':
		case 'db_q':
		case 'mysqli_query':
			$sql = ($function === 'mysqli_query') ? $text[1] : $text[0];
			$create = migration_shape_create($sql);

			if ($create) {
				$run['events'][] = array(
					'op' => 'create', 'table' => $create['table'], 'name' => '', 'definition' => '',
					'columns' => $create['columns'], 'indexes' => $create['indexes'],
					'step' => $run['step'], 'line' => $line,
				);

				return;
			}

			$changes = migration_shape_statement($sql);
			break;
	}

	foreach ($changes as $change) {
		$run['events'][] = array('op' => $change[0], 'table' => $change[1], 'name' => $change[2], 'definition' => $change[3], 'step' => $run['step'], 'line' => $line);
	}
}
