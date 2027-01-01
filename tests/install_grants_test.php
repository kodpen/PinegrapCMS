<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the upgrade screen's "Database privileges" line: the lines of
 * SHOW GRANTS as MySQL 5.7, 8.0, 8.4 and MariaDB 10.3, 10.11, 11.4 write
 * them, against database names. Every expected answer is what the user could
 * really do on that server. install_check_grants() runs in a child process
 * on fake query helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// name => array(lines, database, state, missing[, server variables])
require_once PG_FUNCTIONS_DIR . '/includes/fn/install_grants.php';

function install_grants_test_cases()
{
	$to57 = " TO 'u'@'localhost'";
	$to = ' TO `u`@`localhost`';
	$usage = 'GRANT USAGE ON *.*' . $to;
	$maria = 'GRANT USAGE ON *.*' . $to . " IDENTIFIED BY PASSWORD '*2470C0C06DEE42FD1618BB99005ADCA2EC9D1E19'";
	$pattern = 'GRANT ALL PRIVILEGES ON `shop\_%`.*' . $to;
	$read = 'SELECT, INSERT, UPDATE, DELETE';
	$shape = 'CREATE, DROP, INDEX, ALTER';
	$every = array('SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX');
	$shape_missing = array('CREATE', 'DROP', 'ALTER', 'INDEX');
	$public = 'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, REFERENCES, INDEX, ALTER, DELETE HISTORY ON `test\_%`.* TO PUBLIC';
	$folds = array('lower_case_table_names' => '1');
	$partial = array('partial_revokes' => 'ON');

	return array(
		// on everything
		'5.7 all on *.*' => array(array('GRANT ALL PRIVILEGES ON *.*' . $to57 . ' WITH GRANT OPTION'), 'shop_site', 'ok', array()),
		'8.0 named on *.*' => array(array('GRANT ' . $read . ', CREATE, DROP, RELOAD, INDEX, ALTER, SUPER ON *.*' . $to . ' WITH GRANT OPTION', 'GRANT BACKUP_ADMIN,XA_RECOVER_ADMIN ON *.*' . $to), 'shop_site', 'ok', array()),
		'10.3 all on *.*' => array(array(str_replace('USAGE', 'ALL PRIVILEGES', $maria) . ' WITH GRANT OPTION'), 'shop_site', 'ok', array()),
		'nothing' => array(array($usage), 'shop_site', 'warning', $every),

		// on the name itself
		'exact, unescaped' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop_site`.*' . $to), 'shop_site', 'ok', array()),
		'exact, escaped' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop\_site`.*' . $to), 'shop_site', 'ok', array()),
		'exact, no CREATE' => array(array($usage, 'GRANT ' . $read . ', DROP, INDEX, ALTER ON `shop_site`.*' . $to . ' WITH GRANT OPTION'), 'shop_site', 'warning', array('CREATE')),
		'ANSI quotes' => array(array('GRANT USAGE ON *.* TO "u"@"localhost"', 'GRANT ALL PRIVILEGES ON "shop\_%".* TO "u"@"localhost"'), 'shop_site', 'ok', array()),
		'no quotes' => array(array('GRANT ALL PRIVILEGES ON shop_site.* TO u@localhost'), 'shop_site', 'ok', array()),
		'a quote in the name' => array(array($usage, 'GRANT ALL PRIVILEGES ON `a``b`.*' . $to), 'a`b', 'ok', array()),
		'a dot and a word in the name' => array(array($usage, 'GRANT ALL PRIVILEGES ON `my.shop to x`.*' . $to), 'my.shop to x', 'ok', array()),

		// on a pattern
		'5.7 pattern' => array(array('GRANT USAGE ON *.*' . $to57, 'GRANT ALL PRIVILEGES ON `shop\_%`.*' . $to57), 'shop_site', 'ok', array()),
		'8.0 pattern' => array(array($usage, $pattern), 'shop_site', 'ok', array()),
		'10.3 pattern' => array(array($maria, $pattern), 'shop_site', 'ok', array()),
		'pattern, nothing after' => array(array($usage, $pattern), 'shop_', 'ok', array()),
		'pattern, \_ is not any character' => array(array($usage, $pattern), 'shopXsite', 'warning', $every),
		'pattern of another account' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop\_x%`.*' . $to), 'shop_site', 'warning', $every),
		'pattern, only the start' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop`.*' . $to), 'shop_site', 'warning', $every),
		'unescaped _ is any character' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop_site`.*' . $to), 'shopXsite', 'ok', array()),
		'\% is the character' => array(array($usage, 'GRANT ALL PRIVILEGES ON `a\%b`.*' . $to), 'a%b', 'ok', array()),
		'\% is nothing else' => array(array($usage, 'GRANT ALL PRIVILEGES ON `a\%b`.*' . $to), 'axxb', 'warning', $every),
		'% alone' => array(array($usage, 'GRANT ALL PRIVILEGES ON `%`.*' . $to), 'shop_site', 'ok', array()),
		'pattern, characters of an expression' => array(array($usage, 'GRANT ALL PRIVILEGES ON `a.b(%`.*' . $to), 'axb(c', 'warning', $every),
		'_ is one byte' => array(array($usage, 'GRANT ALL PRIVILEGES ON `a_b`.*' . $to), "a\xC3\xA9b", 'warning', $every),
		'__ is a letter of two' => array(array($usage, 'GRANT ALL PRIVILEGES ON `a__b`.*' . $to), "a\xC3\xA9b", 'ok', array()),

		// case
		'case counts' => array(array($usage, $pattern), 'Shop_Site', 'warning', $every),
		'case counts, name' => array(array($usage, 'GRANT ALL PRIVILEGES ON `SHOP_SITE`.*' . $to), 'shop_site', 'warning', $every),
		'case does not count' => array(array($usage, $pattern), 'Shop_Site', 'ok', array(), $folds),

		// several grants
		'*.* and a pattern' => array(array('GRANT SELECT ON *.*' . $to, 'GRANT INSERT, UPDATE, DELETE, ' . $shape . ' ON `shop\_%`.*' . $to), 'shop_site', 'ok', array()),
		'*.* and the other half elsewhere' => array(array('GRANT ' . $read . ' ON *.*' . $to, 'GRANT ' . $shape . ' ON `blog\_%`.*' . $to), 'shop_site', 'warning', $shape_missing),
		'the name before a pattern' => array(array($usage, 'GRANT ' . $shape . ' ON `shop\_%`.*' . $to, 'GRANT ' . $read . ' ON `shop\_site`.*' . $to), 'shop_site', 'warning', $shape_missing),
		'the name has all, a pattern some' => array(array($usage, 'GRANT SELECT ON `shop\_%`.*' . $to, 'GRANT ALL PRIVILEGES ON `shop\_site`.*' . $to), 'shop_site', 'ok', array()),
		'two patterns, each lacks' => array(array($usage, 'GRANT ' . $shape . ' ON `shop%`.*' . $to, 'GRANT ' . $read . ' ON `shop\_%`.*' . $to), 'shop_site', 'unknown', array()),
		'two patterns, the same right lacks' => array(array($usage, 'GRANT SELECT ON `shop%`.*' . $to, 'GRANT SELECT ON `shop\_%`.*' . $to), 'shop_site', 'warning', array_slice($every, 1)),
		'two patterns, all on both' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop%`.*' . $to, $pattern), 'shop_site', 'ok', array()),
		'two patterns, servers differ' => array(array($usage, 'GRANT SELECT ON `shop\_%`.*' . $to, 'GRANT ALL PRIVILEGES ON `shop_site`.*' . $to), 'shop_site', 'unknown', array()),

		// lines that give nothing on the database
		'a table' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop_site`.`t`' . $to, 'GRANT SELECT (`a`) ON `shop_site`.`t`' . $to), 'shop_site', 'warning', $every),
		'routines and views' => array(array($usage, 'GRANT CREATE TEMPORARY TABLES, EXECUTE, CREATE VIEW, SHOW VIEW, CREATE ROUTINE, ALTER ROUTINE ON `shop_site`.*' . $to, 'GRANT EXECUTE ON PROCEDURE `shop_site`.`p`' . $to), 'shop_site', 'warning', $every),
		'5.7 PROXY' => array(array('GRANT USAGE ON *.*' . $to57, "GRANT PROXY ON 'root'@'localhost'" . $to57), 'shop_site', 'warning', $every),
		'8.0 PROXY and a pattern' => array(array($usage, $pattern, 'GRANT PROXY ON `root`@`localhost`' . $to . ' WITH GRANT OPTION'), 'shop_site', 'ok', array()),
		'10.11 PUBLIC elsewhere' => array(array($maria, $public), 'shop_site', 'warning', $every),
		'10.11 PUBLIC here' => array(array($maria, $public), 'test_site', 'ok', array()),

		// roles
		'8.0 role, active' => array(array($usage, $pattern, 'GRANT `r1`@`%`' . $to), 'shop_site', 'ok', array()),
		'8.0 role, not active' => array(array($usage, 'GRANT `r1`@`%`,`r2`@`%`' . $to), 'shop_site', 'unknown', $every),
		'10.3 role, active' => array(array('GRANT `r1`' . $to, $maria, 'GRANT USAGE ON *.* TO `r1`', 'GRANT ALL PRIVILEGES ON `shop\_%`.* TO `r1`', 'SET DEFAULT ROLE `r1` FOR `u`@`localhost`'), 'shop_site', 'ok', array()),
		'10.3 role adds to the user' => array(array('GRANT `r1`' . $to, $maria, 'GRANT ' . $read . ' ON `shop\_site`.*' . $to, 'GRANT USAGE ON *.* TO `r1`', 'GRANT ' . $shape . ' ON `shop\_%`.* TO `r1`'), 'shop_site', 'ok', array()),
		'10.3 role, not active' => array(array('GRANT `r1`' . $to . ' WITH ADMIN OPTION', $maria), 'shop_site', 'unknown', $every),

		// partial_revokes
		'partial revoke here' => array(array('GRANT ' . $read . ', ' . $shape . ' ON *.*' . $to, 'REVOKE CREATE ON `shop_site`.* FROM `u`@`localhost`'), 'shop_site', 'warning', array('CREATE'), $partial),
		'partial revoke elsewhere' => array(array('GRANT ' . $read . ', ' . $shape . ' ON *.*' . $to, 'REVOKE CREATE ON `shopXsite`.* FROM `u`@`localhost`'), 'shop_site', 'ok', array(), $partial),
		'partial_revokes, a pattern is a name' => array(array($usage, $pattern), 'shop_site', 'warning', $every, $partial),
		'partial_revokes, the name' => array(array($usage, 'GRANT ALL PRIVILEGES ON `shop_site`.*' . $to), 'shop_site', 'ok', array(), $partial),

		// a server that answers nothing
		'no lines' => array(array(), 'shop_site', 'unknown', array()),
	);
}

function test_install_grants_against_database_names()
{
	$cases = install_grants_test_cases();

	// DB_DATABASE is a constant: one child process a database name.
	$by_database = array();

	foreach ($cases as $name => $case) {
		$by_database[$case[1]][$name] = $case;
	}

	foreach ($by_database as $database => $group) {
		$file = tempnam(sys_get_temp_dir(), 'pggrants');
		file_put_contents($file, "<?php\ndefine('INSTALL_OR_UPDATE', true);\ndefine('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
			. "define('DB_DATABASE', " . var_export((string) $database, true) . ");\n"
			. "function db_values(\$sql) { return \$GLOBALS['case'][0]; }\n"
			. "function db_items(\$sql) { \$rows = array(); foreach (isset(\$GLOBALS['case'][4]) ? \$GLOBALS['case'][4] : array() as \$name => \$value) { \$rows[] = array('Variable_name' => \$name, 'Value' => \$value); } return \$rows; }\n"
			. "require PG_FUNCTIONS_DIR . '/includes/migrations/runner.php';\n"
			. '$answers = array(); foreach (' . var_export($group, true) . " as \$name => \$case) { \$GLOBALS['case'] = \$case; \$answers[\$name] = install_check_grants(); }\n"
			. "echo json_encode(\$answers);\n");

		$out = array();
		@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
		@unlink($file);

		$answers = json_decode(implode("\n", $out), true);
		pg_assert_true(is_array($answers), 'the check answers: ' . implode("\n", $out));

		foreach ($group as $name => $case) {
			pg_assert_same(array('state' => $case[2], 'missing' => $case[3]), isset($answers[$name]) ? $answers[$name] : null, $name);
		}
	}
}

// What the Database step says of a user that may not do what an installation does.
function test_install_grants_refusal()
{
	$say = function (array $lines) {
		return pg_install_grants_refusal(pg_install_grants_state($lines, 'shop', pg_install_grants_needed()), 'web', 'shop');
	};

	pg_assert_same('', $say(array("GRANT USAGE ON *.* TO `web`@`localhost`", "GRANT ALL PRIVILEGES ON `shop`.* TO `web`@`localhost`")));
	pg_assert_same('', $say(array("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER ON `shop`.* TO `web`@`localhost`")), 'an installation does without INDEX');
	pg_assert_same('', $say(array('GRANT `role`@`%` TO `web`@`localhost`')), 'what cannot be told is not refused');

	$text = $say(array("GRANT SELECT, INSERT, UPDATE, DELETE ON `shop`.* TO `web`@`localhost`"));
	pg_assert_contains('CREATE, DROP, ALTER', $text);
	pg_assert_contains('web', $text);
	pg_assert_contains('shop', $text);
}
