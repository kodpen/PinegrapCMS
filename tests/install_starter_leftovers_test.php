<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a design template at installation takes of the starter site beside
 * its pages (includes/fn/install_starter_leftovers.php): the menu items
 * whose page is gone, the common regions no page uses and the starter's
 * empty folders, and the installer's second request calling them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_starter_leftovers.php');

function _idt_item($id, $parent, $page, $url = '')
{
	return array('id' => $id, 'parent_id' => $parent, 'link_page_id' => $page, 'link_url' => $url);
}

function test_install_starter_menu_items_to_remove()
{
	$items = array(
		_idt_item(1, 0, 10),            // gone page
		_idt_item(2, 0, 20),            // kept page
		_idt_item(3, 0, 0, 'https://x'),// address
		_idt_item(4, 0, 0),             // heading, all sub-items gone
		_idt_item(5, 4, 11),
		_idt_item(6, 4, 12),
		_idt_item(7, 0, 0),             // heading, one sub-item kept
		_idt_item(8, 7, 13),
		_idt_item(9, 7, 20),
		_idt_item(10, 0, 14),           // gone page, but a kept sub-item
		_idt_item(11, 10, 0, '/x'),
		_idt_item(12, 0, 0),            // heading that never had sub-items
		_idt_item(13, 0, 15),           // not the starter's
		_idt_item(14, 1, 16),           // under a gone item
		_idt_item(15, 0, 0, '#mega-menu'), // mega menu column, its sub-items gone
		_idt_item(16, 15, 0, '#title'),
		_idt_item(17, 16, 17),
		_idt_item(18, 0, 0, '#hide'),   // a mark with no sub-items
		_idt_item(19, 0, 0, '#mega-menu'), // a column holding an address
		_idt_item(20, 19, 0, '{path}blog/a-post'),
		_idt_item(21, 15, 0, '#title'),  // a label in a column that goes
		_idt_item(22, 19, 0, '#title'),  // a label in a column that stays
		_idt_item(23, 0, 0, '{path}shop-product/Chair'), // address of a gone page
		_idt_item(24, 0, 0, '{path}'),   // the home page
	);
	$starter = array(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24);
	$left = array(20 => 'blog');
	pg_assert_same(array(1, 4, 5, 6, 8, 14, 15, 16, 17, 21, 23), pg_idt_menu_items_to_remove($items, $starter, $left));
	pg_assert_same(array(), pg_idt_menu_items_to_remove($items, array(), array()), 'no item the starter did not have is touched');
	pg_assert_same(array(), pg_idt_menu_items_to_remove(array(_idt_item(1, 0, 20)), array(1), $left), 'a link to a kept page stays');
	pg_assert_same(array(1), pg_idt_menu_items_to_remove(array(_idt_item(1, 0, 0, '{path}Old-Page')), array(1), array(5 => 'old-page2')), 'a name is matched whole');
}

function test_install_starter_regions_to_remove()
{
	$regions = array(
		1 => array('name' => 'header', 'content' => ''),
		2 => array('name' => 'footer', 'content' => 'x <cregion>social</cregion>'),
		3 => array('name' => 'social', 'content' => ''),
		4 => array('name' => 'old banner', 'content' => '<cregion>old inner</cregion>'),
		5 => array('name' => 'old inner', 'content' => ''),
		6 => array('name' => 'converted', 'content' => ''),
		7 => array('name' => 'tree/region', 'content' => ''),
		8 => array('name' => 'template region', 'content' => ''),
		9 => array('name' => 'Çalışma', 'content' => ''),
	);
	$texts = array(
		'<div><CREGION>header</CREGION></div>',                       // a kept page's region
		'{"type":"region","props":{"regionType":"common","regionName":"footer"}}',
		'{"props":{"regionName":"tree\/region"}}',
		'{"props":{"regionName":"Çalışma"}}',
	);
	pg_assert_same(array(4, 5), pg_idt_regions_to_remove($regions, array(1, 2, 3, 4, 5, 6, 7, 9), $texts, array(6)));
	pg_assert_same(array(), pg_idt_regions_to_remove($regions, array(), array(), array()), 'a region the starter did not have stays');
	pg_assert_true(pg_idt_text_names_region('{"regionName": "Çalışma"}', 'Çalışma'), 'unescaped unicode in a tree');
	pg_assert_false(pg_idt_text_names_region('<cregion>header2</cregion>', 'header'), 'another name');
}

function test_install_starter_folders_to_remove()
{
	$folders = array(
		1 => 0,  // root
		2 => 1,  // empty
		3 => 2,  // empty, under an empty one
		4 => 1,  // holds a page
		5 => 1,  // holds a product's private folder
		6 => 5,  // empty, under a held one
		7 => 1,  // empty, a template folder under it
		8 => 7,  // the template's
		9 => 1,  // the template's, empty
		10 => 1, // the Recycle Bin
	);
	$starter = array(1, 2, 3, 4, 5, 6, 7, 10);
	pg_assert_same(array(2, 3, 6), pg_idt_folders_to_remove($folders, $starter, array(4, 5, 10)));
	pg_assert_same(array(), pg_idt_folders_to_remove(array(1 => 0), array(1), array()), 'the root folder stays');
}

function test_install_starter_leftovers_called_by_the_installer()
{
	$src = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install_design_template.php');
	pg_assert_contains('install_starter_removal.php', $src);
	pg_assert_contains('install_starter_leftovers.php', (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install_starter_removal.php'));
	pg_assert_contains('pg_idt_remove_starter_leftovers(', $src);
	// The starter's rows are read before the template writes its own.
	pg_assert_true(strpos($src, 'pg_idt_starter_rows()') < strpos($src, 'pg_design_template_install($idt_template'), 'snapshot before the template');
}

// Table => column list of the install schema: includes/install/baseline.sql,
// which records the last released version and is rebuilt only at a release,
// plus what the migration files of every later version (the open one) add.
// A page column an open-version step adds is checked before the release.
function _idt_schema_columns()
{
	$sql = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	preg_match_all('/CREATE TABLE `(\w+)` \((.*?)\n\)/s', $sql, $tables, PREG_SET_ORDER);
	$out = array();
	foreach ($tables as $table) {
		preg_match_all('/^\s*`(\w+)`/m', $table[2], $columns);
		$out[$table[1]] = $columns[1];
	}
	pg_assert_true(preg_match('/^-- version: (\S+)/m', $sql, $match) === 1, 'the baseline names its version');
	preg_match_all("/^\\s*'([0-9][0-9.]*)',/m", (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/versions.php'), $rows);
	pg_assert_true(in_array($match[1], $rows[1], true), 'the baseline version is in versions.php');
	foreach ($rows[1] as $version) {
		$file = PG_FUNCTIONS_DIR . '/includes/migrations/' . $version . '.php';
		if (!version_compare($version, $match[1], '>') || !is_file($file)) continue;
		$read = _idt_migration_schema((string)pg_test_read_source($file), $out);
		pg_assert_same(array(), $read['problems'], 'includes/migrations/' . $version . '.php is read without a database');
		$out = $read['schema'];
	}
	return $out;
}

// Adds to $schema (table => columns) the tables and columns a migration
// file's text creates with install_create_table(), install_add_column(),
// install_add_columns_instant(), install_rename_column() and
// install_rename_table(). A table or column name that is not a literal, a
// variable assigned one or a foreach over a literal array is a problem
// naming its line, so a new call shape fails rather than being skipped.
function _idt_migration_schema($src, array $schema = array())
{
	$tokens = array();
	foreach (token_get_all($src) as $token) {
		if (is_array($token)) {
			if (in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG), true)) continue;
			$tokens[] = array($token[0], $token[1], $token[2]);
		} else {
			$tokens[] = array(0, $token, 0);
		}
	}
	$line = 1;
	foreach ($tokens as $i => $token) {
		if ($token[2] === 0) $tokens[$i][2] = $line;
		$line = $tokens[$i][2];
	}
	$problems = array();
	$helpers = array('install_create_table', 'install_add_column', 'install_add_columns_instant', 'install_rename_column', 'install_rename_table');
	foreach ($tokens as $i => $token) {
		if ($token[0] !== T_STRING || !in_array($token[1], $helpers, true)) continue;
		if (!isset($tokens[$i + 1]) || $tokens[$i + 1][1] !== '(') continue;
		if (isset($tokens[$i - 1]) && in_array($tokens[$i - 1][0], array(T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON), true)) continue;
		$args = _idt_call_args($tokens, $i + 1);
		$where = 'line ' . $token[2] . ': ' . $token[1] . '()';
		$tables = _idt_strings(_idt_value($tokens, $args[0], $i));
		if ($tables === null) {
			$problems[] = $where . ' names its table in a way the guard cannot read';
			continue;
		}
		foreach ($tables as $table) {
			if (!isset($schema[$table])) $schema[$table] = array();
		}
		$columns = array();
		if ($token[1] === 'install_create_table') {
			$statement = isset($args[1]) ? _idt_value($tokens, $args[1], $i) : null;
			$columns = ($statement !== null && $statement[0] === 'str') ? _idt_create_columns($statement[1]) : null;
		} elseif ($token[1] === 'install_add_column') {
			$columns = isset($args[1]) ? _idt_strings(_idt_value($tokens, $args[1], $i)) : null;
		} elseif ($token[1] === 'install_add_columns_instant') {
			$columns = isset($args[1]) ? _idt_keys(_idt_value($tokens, $args[1], $i)) : null;
		} elseif ($token[1] === 'install_rename_column') {
			$columns = isset($args[2]) ? _idt_strings(_idt_value($tokens, $args[2], $i)) : null;
		} else {
			$new = isset($args[1]) ? _idt_strings(_idt_value($tokens, $args[1], $i)) : null;
			if ($new === null) {
				$problems[] = $where . ' names its new table in a way the guard cannot read';
				continue;
			}
			foreach ($tables as $table) {
				foreach ($new as $name) $schema[$name] = $schema[$table];
			}
			continue;
		}
		if ($columns === null || $columns === array()) {
			$problems[] = $where . ' names its columns in a way the guard cannot read';
			continue;
		}
		foreach ($tables as $table) {
			$schema[$table] = array_values(array_unique(array_merge($schema[$table], $columns)));
		}
	}
	return array('schema' => $schema, 'problems' => $problems);
}

// The token ranges (array(first, last)) of the arguments of the call whose
// "(" is at $open.
function _idt_call_args(array $tokens, $open)
{
	$args = array();
	$depth = 0;
	$start = $open + 1;
	for ($i = $open; isset($tokens[$i]); $i++) {
		$text = $tokens[$i][1];
		if (in_array($text, array('(', '[', '{'), true) || in_array($tokens[$i][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true)) {
			$depth++;
		} elseif (in_array($text, array(')', ']', '}'), true)) {
			$depth--;
			if ($depth === 0) {
				if ($i > $start) $args[] = array($start, $i - 1);
				break;
			}
		} elseif ($text === ',' && $depth === 1) {
			$args[] = array($start, $i - 1);
			$start = $i + 1;
		}
	}
	return $args;
}

// What the tokens of $range hold: array('str', s), array('arr', list of
// array(key or null, value)), array('any', list of values) for a foreach
// variable, or null when it cannot be read. A variable is taken from its
// nearest assignment or foreach before token $at.
function _idt_value(array $tokens, array $range, $at)
{
	list($first, $last) = $range;
	if ($first > $last) return null;
	if ($first === $last && $tokens[$first][0] === T_CONSTANT_ENCAPSED_STRING) {
		$text = $tokens[$first][1];
		$body = substr($text, 1, -1);
		return array('str', ($text[0] === "'") ? str_replace(array("\\'", '\\\\'), array("'", '\\'), $body) : stripcslashes($body));
	}
	if ($first === $last && $tokens[$first][0] === T_VARIABLE) {
		return _idt_variable($tokens, $tokens[$first][1], $at);
	}
	$open = null;
	if (strtolower($tokens[$first][1]) === 'array' && isset($tokens[$first + 1]) && $tokens[$first + 1][1] === '(') {
		$open = $first + 1;
	} elseif ($tokens[$first][1] === '[') {
		$open = $first;
	}
	if ($open === null || !in_array($tokens[$last][1], array(')', ']'), true)) return null;
	$entries = array();
	foreach (_idt_call_args($tokens, $open) as $item) {
		$arrow = null;
		$depth = 0;
		for ($i = $item[0]; $i <= $item[1]; $i++) {
			if (in_array($tokens[$i][1], array('(', '['), true)) $depth++;
			if (in_array($tokens[$i][1], array(')', ']'), true)) $depth--;
			if ($depth === 0 && $tokens[$i][0] === T_DOUBLE_ARROW) {
				$arrow = $i;
				break;
			}
		}
		if ($arrow === null) {
			$entries[] = array(null, _idt_value($tokens, $item, $at));
		} else {
			$entries[] = array(_idt_value($tokens, array($item[0], $arrow - 1), $at), _idt_value($tokens, array($arrow + 1, $item[1]), $at));
		}
	}
	return array('arr', $entries);
}

// The value of $name at token $at: its nearest "$name = …;" or
// "foreach (… as $name)" / "as $name => …" / "as … => $name" before it.
function _idt_variable(array $tokens, $name, $at)
{
	for ($i = $at - 1; $i >= 0; $i--) {
		if ($tokens[$i][0] !== T_VARIABLE || $tokens[$i][1] !== $name || !isset($tokens[$i + 1])) continue;
		if ($tokens[$i + 1][1] === '=') {
			for ($end = $i + 2; isset($tokens[$end]) && $tokens[$end][1] !== ';'; $end++);
			$depth = 0;
			for ($j = $i + 2; $j < $end; $j++) {
				if (in_array($tokens[$j][1], array('(', '['), true)) $depth++;
				if (in_array($tokens[$j][1], array(')', ']'), true)) $depth--;
			}
			return ($depth === 0) ? _idt_value($tokens, array($i + 2, $end - 1), $i) : null;
		}
		if (!isset($tokens[$i - 1]) || !in_array($tokens[$i - 1][0], array(T_AS, T_DOUBLE_ARROW), true)) continue;
		$as = ($tokens[$i - 1][0] === T_AS) ? $i - 1 : $i - 3;
		if (!isset($tokens[$as]) || $tokens[$as][0] !== T_AS) continue;
		$is_key = ($tokens[$i - 1][0] === T_AS) && $tokens[$i + 1][0] === T_DOUBLE_ARROW;
		for ($open = $as - 1; $open >= 0 && $tokens[$open][0] !== T_FOREACH; $open--);
		if ($open < 0) return null;
		$list = _idt_value($tokens, array($open + 2, $as - 1), $open);
		$arrays = ($list !== null && $list[0] === 'any') ? $list[1] : array($list);
		$values = array();
		foreach ($arrays as $array) {
			if ($array === null || $array[0] !== 'arr') return null;
			foreach ($array[1] as $entry) {
				if ($is_key && $entry[0] === null) return null;
				$values[] = $is_key ? $entry[0] : $entry[1];
			}
		}
		return array('any', $values);
	}
	return null;
}

// The strings a value can be, or null when one of them is not a string.
function _idt_strings($value)
{
	if ($value === null) return null;
	if ($value[0] === 'str') return array($value[1]);
	if ($value[0] !== 'any') return null;
	$out = array();
	foreach ($value[1] as $one) {
		$strings = _idt_strings($one);
		if ($strings === null) return null;
		$out = array_merge($out, $strings);
	}
	return array_values(array_unique($out));
}

// The string keys of an array value (or of every array a foreach variable
// can be), or null when one cannot be read.
function _idt_keys($value)
{
	if ($value === null) return null;
	$arrays = ($value[0] === 'any') ? $value[1] : array($value);
	$out = array();
	foreach ($arrays as $array) {
		if ($array === null || $array[0] !== 'arr') return null;
		foreach ($array[1] as $entry) {
			if ($entry[0] === null || $entry[0][0] !== 'str') return null;
			$out[] = $entry[0][1];
		}
	}
	return array_values(array_unique($out));
}

// The column names of a CREATE TABLE statement: the first word of each
// top-level item between its parentheses that is not a key or constraint.
function _idt_create_columns($statement)
{
	$open = strpos($statement, '(');
	if ($open === false) return null;
	$items = array();
	$depth = 0;
	$item = '';
	for ($i = $open + 1, $n = strlen($statement); $i < $n; $i++) {
		$char = $statement[$i];
		if ($char === '(') $depth++;
		if ($char === ')') {
			if ($depth === 0) break;
			$depth--;
		}
		if ($char === ',' && $depth === 0) {
			$items[] = $item;
			$item = '';
			continue;
		}
		$item .= $char;
	}
	$items[] = $item;
	$columns = array();
	foreach ($items as $item) {
		if (preg_match('/^\s*`?(\w+)`?/', $item, $word) !== 1) continue;
		if (in_array(strtoupper($word[1]), array('PRIMARY', 'KEY', 'INDEX', 'UNIQUE', 'FULLTEXT', 'SPATIAL', 'CONSTRAINT', 'FOREIGN', 'CHECK'), true)) continue;
		$columns[] = $word[1];
	}
	return $columns;
}

function test_install_starter_schema_reads_open_version_steps()
{
	$src = <<<'PHP'
<?php
function upgrade_to_2099_1_0()
{
	install_add_column('config', 'example_page_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_create_table('example_links', "CREATE TABLE example_links (
		id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
		page_id  INT UNSIGNED NOT NULL DEFAULT 0,
		label    ENUM('a','b') NOT NULL DEFAULT 'a',
		PRIMARY KEY (id),
		KEY idx_page (page_id)
	) ENGINE=InnoDB");
	$tables = array(
		'products' => array('promo_page_id' => "INT UNSIGNED NOT NULL DEFAULT 0", 'promo_note' => "TEXT NULL"),
	);
	foreach ($tables as $table => $columns) {
		if (!install_add_columns_instant($table, $columns)) {
			foreach ($columns as $column => $definition) install_add_column($table, $column, $definition);
		}
	}
	foreach (array('offers', 'calendar_events') as $table) {
		install_add_column($table, 'teaser_page_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	}
	install_rename_table('example_links', 'example_page_links');
}
PHP;
	$read = _idt_migration_schema($src, array('config' => array('id', 'title'), 'products' => array('id')));
	pg_assert_same(array(), $read['problems']);
	pg_assert_same(array('id', 'title', 'example_page_id'), $read['schema']['config']);
	pg_assert_same(array('id', 'page_id', 'label'), $read['schema']['example_links']);
	pg_assert_same(array('id', 'page_id', 'label'), $read['schema']['example_page_links']);
	pg_assert_same(array('id', 'promo_page_id', 'promo_note'), $read['schema']['products']);
	pg_assert_same(array('teaser_page_id'), $read['schema']['offers']);
	pg_assert_same(array('teaser_page_id'), $read['schema']['calendar_events']);

	$bad = _idt_migration_schema("<?php\n\ninstall_add_column(\$name, 'example_page_id', 'INT');\ninstall_add_column('config', 'x_' . \$y, 'INT');\n");
	pg_assert_same(array(
		'line 3: install_add_column() names its table in a way the guard cannot read',
		'line 4: install_add_column() names its columns in a way the guard cannot read',
	), $bad['problems']);
}

function test_install_starter_clears_every_page_setting()
{
	// The settings the panel's page usage lists (handle_page_usage.php):
	// columns "*_page_id", "send_to_page" and "email_page" of these tables.
	$schema = _idt_schema_columns();
	$lists = pg_idt_page_setting_columns();
	foreach (array('config', 'products', 'offers', 'calendar_events') as $table) {
		pg_assert_true(isset($schema[$table]), $table . ' is in the schema');
		foreach ($schema[$table] as $column) {
			if (($column === 'page_id') || !(preg_match('/_page_id$/', $column) || in_array($column, array('send_to_page', 'email_page'), true))) continue;
			pg_assert_true(isset($lists[$table]) && in_array($column, $lists[$table], true), $table . '.' . $column . ' is cleared when its page is removed');
		}
	}
}

function test_install_starter_takes_every_row_of_a_removed_page()
{
	// Kept on purpose: statistics (visitor and click counts, not shown per
	// removed page), revisions (their daily sweep takes a gone page's rows,
	// a new page forgets its id's), the designer's lock and presence rows
	// (they time out) and records that name a page as a setting rather than
	// hang on it; a starter site has none of the latter.
	$kept = array(
		'ai_fetch_daily', 'page_click_daily', 'page_vitals_hourly', 'visitor_content_hourly',
		'page_revisions', 'designer_page_lock', 'designer_presence',
		'application_programs', 'course_lesson', 'volunteer_programmes', 'email_campaigns',
		'experiments', 'design_proposals', 'prototype_comments', 'prototype_verdicts',
		'record_revisions', 'seo_record', 'form_old_address', 'ws_ai_requests',
	);
	$taken = array();
	foreach (pg_idt_page_row_columns() as $pair) $taken[$pair[0]] = true;
	foreach (pg_idt_page_setting_columns() as $table => $columns) $taken[$table] = true;
	foreach (_idt_schema_columns() as $table => $columns) {
		if (($table === 'page') || !in_array('page_id', $columns, true) || in_array($table, $kept, true)) continue;
		pg_assert_true(isset($taken[$table]), $table . '.page_id goes with its page');
	}
}
