<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the helper that hands a test the functions of a product file
 * beside the test's own ones (tests/helpers/function_text.php): what a
 * function calls comes with it, so a function added to the file later needs
 * no test edited.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script in a process of its own whose product is one made-up file,
 * a.php, with $code in it.
 *
 * @return mixed as pg_test_php_run() answers
 */
function function_text_helper_run($code, $script)
{
	$folder = sys_get_temp_dir() . '/pgfollow' . getmypid() . mt_rand();
	mkdir($folder);
	file_put_contents($folder . '/a.php', "<?php\n" . $code);
	file_put_contents($folder . '/b.php', "<?php\nfunction other() { return 'b'; }\n");

	$got = pg_test_php_run('define("PG_FUNCTIONS_DIR", ' . var_export($folder, true) . "); require " . var_export(__DIR__ . '/helpers/function_text.php', true) . ";\n" . $script);

	unlink($folder . '/a.php');
	unlink($folder . '/b.php');
	rmdir($folder);

	return $got;
}

function test_function_text_helper_follows_the_calls()
{
	$code = "function asked(\$a)\n{\n\t// A brace } in a comment, unasked() too.\n\treturn first(\$a) . \" {\$a} \" . implode(',', array_map('handed', array(1, 2)));\n}\n\n"
		. "function first(\$a)\n{\n\treturn deeper(\$a);\n}\n\nfunction &deeper(\$a)\n{\n\t\$b = 'd' . \$a;\n\n\treturn \$b;\n}\n\n"
		. "function handed(\$n) { return \$n * 2; }\n\nfunction unasked()\n{\n\treturn missing_everywhere();\n}\n";

	$got = function_text_helper_run($code, '
		$followed = array_keys(pg_test_functions_followed(array("a.php" => array("asked"))));
		sort($followed);
		pg_test_functions_define(array("a.php" => array("asked")));
		echo json_encode(array($followed, asked("x"), function_exists("unasked")));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('asked', 'deeper', 'first', 'handed'), 'dx x 2,4', false), $got);
}

function test_function_text_helper_keeps_the_tests_own()
{
	$code = "function asked()\n{\n\treturn first();\n}\n\nfunction first()\n{\n\treturn 'real' . behind();\n}\n\nfunction behind()\n{\n\treturn 'behind';\n}\n";

	$got = function_text_helper_run($code, '
		function first() { return "own"; }
		eval("namespace Apart; function behind() { return \"-own\"; }");
		$out = array(array_keys(pg_test_functions_followed(array("a.php" => array("asked")), "function first() { return 1; }")));
		$out[] = array_keys(pg_test_functions_followed(array("a.php" => array("asked")), array("first")));
		pg_test_functions_define(array("a.php" => array("asked")));
		pg_test_functions_define(array("a.php" => array("asked")));
		pg_test_functions_define(array("a.php" => array("asked"), "b.php" => array()), "Apart", function ($code) { return str_replace("real", "changed", $code); });
		$out[] = asked();
		$out[] = \Apart\asked();
		$out[] = array(function_exists("behind"), function_exists("Apart\\\\other"));
		foreach (array("first", "nowhere") as $name) {
			try { pg_test_functions_define(array("a.php" => array($name))); $out[] = "taken"; } catch (RuntimeException $e) { $out[] = $e->getMessage(); }
		}
		echo json_encode($out);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('asked'), array('asked'), 'own', 'changed-own', array(false, false),
		'first() is asked of a.php, and the test answers it itself', 'nowhere() is not in a.php'), $got);
}

// The plain constants a copied function uses come with it; one the script has
// defined stays, and so does a function its later code declares.
function test_function_text_helper_brings_the_constants()
{
	$code = "define('PGT_MOST', 40);\ndefine('PGT_WORD', 'it\\'s');\ndefine('PGT_OWN', 1);\ndefine('PGT_UNUSED', 5);\n\n"
		. "function asked()\n{\n\treturn PGT_MOST . PGT_WORD . PGT_OWN . later();\n}\n\nfunction later()\n{\n\treturn 'real';\n}\n";

	$got = function_text_helper_run($code, '
		define("PGT_OWN", 2);
		$later = "function later() { return \"-later\"; }";
		pg_test_functions_define(array("a.php" => array("asked")), "", null, $later);
		eval($later);
		echo json_encode(array(asked(), defined("PGT_UNUSED")));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array("40it's2-later", false), $got);
}

// In the runner's own process the file of a loaded function is asked of PHP,
// and every function of a product file is read to its end.
function test_function_text_helper_reads_the_product()
{
	require_once(__DIR__ . '/helpers/source_reader.php');

	$followed = pg_test_functions_followed(array('pg_catalog_bin_statements'), array());
	pg_assert_same(trim(pg_test_function_source('pg_catalog_bin_statements')), $followed['pg_catalog_bin_statements']);

	foreach (array('includes/workspace/ai.php', 'includes/fn/ecommerce.php', 'includes/fn/core.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$functions = pg_test_functions_of_file($file);
		pg_assert_same(preg_match_all('/^function /m', $source), count($functions), $file);

		foreach ($functions as $name => $text) {
			$depth = 0;

			foreach (token_get_all('<?php ' . $text) as $token) {
				if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
					$depth++;
				} elseif ($token === '}') {
					$depth--;
				}
			}

			if ($depth !== 0) {
				pg_assert_same(0, $depth, $name . '() of ' . $file . ' is read to its end');
			}
		}
	}
}
