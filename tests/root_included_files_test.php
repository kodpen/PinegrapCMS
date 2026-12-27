<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The files at the software's root that are only included by others end
 * quietly when somebody opens them by their address: no fatal error, no 500,
 * nothing printed. One that loads a module of includes/ as it is read does so
 * behind the PG_FUNCTIONS_DIR gate, since nothing has defined the constant
 * then.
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

/**
 * What a file runs as it is read: its code without the functions and classes
 * it declares. Null for a file that declares none.
 *
 * @param string $code
 * @return string|null
 */
function root_included_files_test_top_code($code)
{
	$tokens = token_get_all($code);
	$count = count($tokens);
	$top = '';
	$declares = false;

	for ($i = 0; $i < $count; $i++) {
		$token = $tokens[$i];

		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_WHITESPACE), true)) {
			$top .= ' ';
			continue;
		}

		if (!is_array($token) || !in_array($token[0], array(T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT), true)) {
			$top .= pg_test_source_text($token);
			continue;
		}

		// A name follows a declaration, a closure has none.
		$next = $i + 1;

		while (isset($tokens[$next]) && in_array(trim(pg_test_source_text($tokens[$next])), array('', '&'), true)) {
			$next++;
		}

		$declares = $declares || (is_array($tokens[$next] ?? null) && ($tokens[$next][0] === T_STRING));

		for ($depth = 0; $i < $count; $i++) {
			$text = pg_test_source_text($tokens[$i]);

			if (($text === '{') || ($text === '${')) {
				$depth++;
			} elseif (($text === '}') && (--$depth === 0)) {
				break;
			}
		}
	}

	return $declares ? $top : null;
}

/**
 * Is a root file only included? It declares functions or a class, and what it
 * runs as it is read loads no other root file (init.php, functions.php, the
 * screen it stands for) and does not look at the request.
 *
 * @param string $code
 * @return bool
 */
function root_included_files_test_only_included($code)
{
	$top = root_included_files_test_top_code($code);

	return ($top !== null)
		&& !preg_match('~\$_(?:SERVER|GET|POST|REQUEST|COOKIE|SESSION)\b|\bPHP_SAPI\b~', $top)
		&& !preg_match('~\b(?:include|require)(?:_once)?\b[^;]*[\'"/][a-z_.0-9]+\.php~i', preg_replace('~/?includes/[^\'"]+~', '', $top));
}

/**
 * Opens each file on its own, as a request for its address does.
 *
 * @param string[] $files
 * @return string[] name => how it ended, of those that did not end quietly
 */
function root_included_files_test_open($files)
{
	$loud = array();

	foreach (array_chunk($files, 4) as $some) {
		$runs = array();

		foreach ($some as $file) {
			$pipes = array();
			$run = proc_open(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d log_errors=0 ' . escapeshellarg($file) . ' 2>&1', array(1 => array('pipe', 'w')), $pipes);
			$runs[] = array($file, $run, $pipes[1]);
		}

		foreach ($runs as $one) {
			$said = trim((string) stream_get_contents($one[2]));
			fclose($one[2]);
			$status = proc_close($one[1]);

			if (($status !== 0) || ($said !== '')) {
				$loud[basename($one[0])] = $status . ' ' . substr($said, 0, 160);
			}
		}
	}

	return $loud;
}

function test_root_included_files_end_quietly_when_opened()
{
	$files = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/*.php') as $file) {
		if (root_included_files_test_only_included((string) file_get_contents($file))) {
			$files[] = $file;
		}
	}

	$names = array_map('basename', $files);

	foreach (array('get_catalog.php', 'edit_offer_f.php', 'liveform.class.php', 'import_products_f.php', 'view_folder_and_files_f.php', 'forms.php', 'seo.php') as $name) {
		pg_assert_true(in_array($name, $names, true), $name . ' is one of the files opened');
	}

	foreach (array('index.php', 'init.php', 'functions.php', 'view_products.php', 'custom_form.php') as $name) {
		pg_assert_true(!in_array($name, $names, true), $name . ' is a page of its own');
	}

	pg_assert_true(count($files) >= 70, 'files opened: ' . count($files));
	pg_assert_same(array(), root_included_files_test_open($files), 'root files that are only included and do not end quietly: start them with the PG_FUNCTIONS_DIR gate');
}

function test_root_included_files_are_told_from_pages()
{
	$gate = 'if (!defined("PG_FUNCTIONS_DIR")) { exit; } ';

	pg_assert_true(root_included_files_test_only_included('<?php function a() { include("init.php"); return "{$_GET["b"]}"; }'), 'what a function does is not run');
	pg_assert_true(root_included_files_test_only_included('<?php ' . $gate . 'require_once(PG_FUNCTIONS_DIR . "/includes/fn/mail.php"); class a { }'), 'a module of includes/');
	pg_assert_true(!root_included_files_test_only_included('<?php include("init.php"); function a() { }'), 'a page');
	pg_assert_true(!root_included_files_test_only_included('<?php require(dirname(__FILE__) . "/signin.php");'), 'an address of another page');
	pg_assert_true(!root_included_files_test_only_included('<?php $a = $_SERVER["REQUEST_METHOD"]; function b() { }'), 'an answer to a request');
}
