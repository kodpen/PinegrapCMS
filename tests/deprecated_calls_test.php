<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that Pinegrap's own code (the product, the root files, tools/ and
 * tests/, the code tests hold in strings too) calls nothing PHP 8.1 to 8.6
 * deprecates (tools/deprecated_calls.php), and that tools/lint.php says so of
 * the files a push or a pull request changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/deprecated_calls.php');
require_once(__DIR__ . '/helpers/sqlite.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_deprecated_calls_scan_finds_each_family()
{
	$source = "<?php\ncurl_close(\$ch);\n"
		. "\$x = (integer) \$y;\n"
		. "\$out = `ls`;\n"
		. "fputcsv(\$h, \$row, ',', '\"');\n"
		. "\$f = FILTER_SANITIZE_STRING;\n"
		. "\$a = PDO::MYSQL_ATTR_INIT_COMMAND;\n"
		. "\$r->setAccessible(true);\n"
		. "echo get_class();\n"
		. "\\utf8_encode(\$s);\n"
		. "\$k = spl_object_hash(\$o) . mb_ereg_replace('a', 'b', \$s);\n"
		. "sort(\$a, SORT_LOCALE_STRING);\n"
		. "\$c = \$db->get_charset();\n"
		. "define('A', 1, true);\n"
		. "try { f(); } finally { return 1; }\n"
		. "\$n = count(array_unique(array_map('spl_object_hash', \$rows)));\n"
		. "usort(\$a, \"strcoll\"); call_user_func('\\\\UTF8_ENCODE', \$s);\n";

	pg_assert_same(array(
		'2: curl_close() (8.5)',
		'3: the cast (integer) (8.5)',
		'4: the backtick operator (8.5)',
		'4: the backtick operator (8.5)',
		'5: fputcsv() without its escape argument (8.4)',
		'6: FILTER_SANITIZE_STRING (constant)',
		'7: PDO::MYSQL_ATTR_INIT_COMMAND (8.5)',
		'8: ->setAccessible() (8.5)',
		'9: get_class() without an argument (8.3)',
		'10: utf8_encode() (8.2)',
		'11: spl_object_hash() (8.6)',
		'11: mb_ereg_replace() (8.6)',
		'12: SORT_LOCALE_STRING (constant)',
		'13: ->get_charset() (8.6)',
		'14: define() with a third argument (8.6)',
		'15: return in a finally block (8.6)',
		'16: spl_object_hash as a callback (8.6)',
		'17: strcoll as a callback (8.6)',
		'17: utf8_encode as a callback (8.2)',
	), deprecated_calls_scan($source));
}

function test_deprecated_calls_scan_lets_through_what_is_not_deprecated()
{
	$source = "<?php\n"
		. "// curl_close(\$ch) in a comment\n"
		. "\$s = 'curl_close(\$ch)';\n"
		. "\$client->curl_close();\n"
		. "Http::curl_close();\n"
		. "function strftime_like() {}\n"
		. "\$x = (int) \$y + (bool) \$z + (float) \$w;\n"
		. "fputcsv(\$h, \$row, ',', '\"', '\\\\');\n"
		. "str_getcsv(\$line, ';', '\"', '\\\\');\n"
		. "fgetcsv(...\$args);\n"
		. "echo get_class(\$e);\n"
		. "if (PHP_VERSION_ID < 80000) { curl_close(\$ch); } // phpcs:ignore -- guarded\n"
		. "\$c = \\Pdo\\Mysql::ATTR_USE_BUFFERED_QUERY;\n"
		. "\$e = 2048; // E_STRICT\n"
		. "define('B', array(1, 2));\n"
		. "\$id = spl_object_id(\$o) + is_int(\$x) + is_float(\$y);\n"
		. "try { f(); } finally { \$g = function () { return 1; }; }\n"
		. "function h() { try { return 1; } finally { log_it(); } }\n"
		. "error_log('spl_object_hash failed'); \$m = lang('spl_object_hash');\n"
		. "\$v = array('utf8_encode' => '8.2'); \$ok = function_exists('curl_close') && is_callable('strftime');\n"
		. "\$k = array_map('spl_object_id', \$rows); \$l = in_array(\$n, array('curl_close', 'finfo_close'), true) || in_array(\$n, ['strftime']);\n";

	pg_assert_same(array(), deprecated_calls_scan($source));
}

// SQLite's old methods: refused alone, right beside the new name, in the
// code a string holds as in the file's own.
function test_deprecated_calls_sqlite_methods()
{
	$old = "\$pdo->sqliteCreateFunction('IF', 'f');\n";
	$both = "if (\$pdo instanceof \\Pdo\\Sqlite) {\n\t\$pdo->createFunction('IF', 'f');\n} else {\n\t" . $old . "}\n";
	$chosen = "\$add = (\$class === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';\n\$pdo->\$add('IF', 'f');\n";

	pg_assert_same(array('2: ->sqliteCreateFunction() (8.5)'), deprecated_calls_scan("<?php\n" . $old));
	pg_assert_same(array('2: ->sqliteCreateCollation() (8.5)', '3: PDO::SQLITE_DETERMINISTIC (8.5)'), deprecated_calls_scan("<?php\n\$db->sqliteCreateCollation('C', 'f');\n\$f = PDO::SQLITE_DETERMINISTIC;\n"));
	pg_assert_same(array(), deprecated_calls_scan("<?php\n" . $both . $chosen));
	pg_assert_same(array('16: ->sqliteCreateFunction() (8.5)'), deprecated_calls_scan("<?php\n\$pdo->createFunction('A', 'f');\n" . str_repeat("\n", 13) . $old), 'the new name far above is another call');

	// A nowdoc, a heredoc, a quoted string, one with variables.
	$found = array('4: ->sqliteCreateFunction() (8.5)');
	pg_assert_same($found, deprecated_calls_scan("<?php\n\$s = <<<'PHP'\n\$a = 1;\n" . $old . "PHP;\n", true), 'a nowdoc');
	pg_assert_same($found, deprecated_calls_scan("<?php\n\$s = <<<PHP\n\\\$a = \$b;\n\\" . $old . "PHP;\n", true), 'a heredoc');
	pg_assert_same($found, deprecated_calls_scan("<?php\n\$s = '\n\$a = 1;\n" . str_replace("'", "\\'", $old) . "';\n", true), 'a quoted string');
	pg_assert_same($found, deprecated_calls_scan("<?php\n\$s = \"\n\$a = 1;\n\\" . $old . "\";\n", true), 'one with variables');
	pg_assert_same(array(), deprecated_calls_scan("<?php\n\$s = '\n" . str_replace("'", "\\'", $both . $chosen) . "';\n", true), 'right in a string');
	pg_assert_same(array(), deprecated_calls_scan("<?php\n\$s = 'curl_close() is gone; use unset()';\n\$q = 'SELECT `a`; (double)';\n// \$pdo->sqliteCreateFunction()\n"), 'text, SQL and comments');
}

// The files let through with SQLite's old method are helpers, and no more of
// them than there were.
function test_deprecated_calls_standing_list_only_shrinks()
{
	$standing = deprecated_calls_sqlite_standing();

	pg_assert_true(count($standing) <= 5, 'a new file takes tests/helpers/sqlite.php');
	pg_assert_same($standing, preg_grep('#^tests/helpers/[a-z0-9_]+_run\.php$#', $standing));
}

function test_deprecated_calls_say_what_to_write()
{
	pg_assert_contains('tests/helpers/sqlite.php', deprecated_calls_instead('3: ->sqliteCreateFunction() (8.5)'));
	pg_assert_same('(int)', deprecated_calls_instead('3: the cast (integer) (8.5)'));
	pg_assert_same('', deprecated_calls_instead('3: metaphone() (8.6)'));
}

// What a push and CI run on the changed files, on this PHP.
function test_deprecated_calls_stop_the_syntax_check()
{
	$root = dirname(__DIR__);
	$name = 'tests/helpers/pgdeprecated' . bin2hex(random_bytes(6)) . '.php';
	$list = tempnam(sys_get_temp_dir(), 'pglint');
	$run = function ($source) use ($root, $name, $list) {
		file_put_contents($root . '/' . $name, $source);
		file_put_contents($list, $name . "\n");
		$lines = array();
		$code = 0;
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/lint.php') . ' ' . escapeshellarg('--files=' . $list) . ' 2>&1', $lines, $code);

		return array($code, implode("\n", $lines));
	};

	try {
		$bad = $run("<?php\n\$script = <<<'PHP'\n\$pdo->sqliteCreateFunction('IF', 'f');\nPHP;\n");
		$good = $run("<?php\n\$x = 1;\n");
	} finally {
		@unlink($root . '/' . $name);
		@unlink($list);
	}

	pg_assert_same(1, $bad[0], $bad[1]);
	pg_assert_contains($name . ':3: ->sqliteCreateFunction() (8.5)', $bad[1]);
	pg_assert_contains('Write instead: open the database with pg_test_sqlite()', $bad[1]);
	pg_assert_same(0, $good[0], $good[1]);

	$push = (string) file_get_contents($root . '/tools/pre_push.sh');
	pg_assert_true(strpos($push, 'lint.php "--files=') < strpos($push, 'check_lang.php'), 'before the longer checks');
}

// The helper a test takes instead, here and in a process of its own.
function test_sqlite_helper_gives_a_database_with_functions()
{
	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$pdo = pg_test_sqlite(array('GREATEST' => 'max'));
	pg_test_sqlite_function($pdo, 'IF', function ($is, $yes, $no) { return $is ? $yes : $no; }, 3);
	pg_assert_same('7', (string) $pdo->query('SELECT IF(1, GREATEST(3, 7, 5), 0)')->fetchColumn());

	$alone = pg_test_php_run("require \$pg_dir . '/../tests/helpers/sqlite.php';\n\$pdo = pg_test_sqlite(array('TWICE' => function (\$n) { return 2 * \$n; }));\necho json_encode((int) \$pdo->query('SELECT TWICE(4)')->fetchColumn());");
	pg_assert_true(($alone === null) || ($alone === 8), json_encode($alone));
}

function test_own_code_calls_nothing_deprecated()
{
	$root = str_replace('\\', '/', dirname(PG_FUNCTIONS_DIR));
	$found = array();
	$files = deprecated_calls_files();

	foreach ($files as $file) {
		$path = ltrim(substr(str_replace('\\', '/', $file), strlen($root)), '/');

		foreach (deprecated_calls_file($path) as $use) {
			$found[] = $path . ':' . $use;
		}
	}

	pg_assert_true(count($files) > 500, 'own code files read: ' . count($files));
	pg_assert_same(array(), $found, 'deprecated calls in own code');
}
