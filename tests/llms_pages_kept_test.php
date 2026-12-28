<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kept page list of llms.txt (includes/fn/ai_crawlers.php): one
 * request at a time adds up the views, the others get the kept list, or a
 * list ranked without the views while there is none. The states run in a PHP
 * of their own (tests/helpers/llms_pages_kept_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_llms_pages_are_made_by_one_request_and_kept()
{
	if (!function_exists('exec')) {
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/llms_pages_kept_run.php') . ' 2>&1', $lines);
	$answers = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answers), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	if (!is_array($answers)) {
		return;
	}

	foreach (array(
		'no copy, another request makes it' => array('unranked', array(false)),
		'no copy' => array('miss', array(true)),
		'kept' => array('hit', array()),
		'a write, another request makes it' => array('stale', array()),
		'a write' => array('miss', array(true)),
		'kept again' => array('hit', array()),
		'a cut file' => array('miss', array(true)),
	) as $name => $expected) {
		pg_assert_same($expected, array($answers[$name]['cache'], $answers[$name]['made']), $name);
	}

	pg_assert_false($answers['a write']['locked'], 'the lock is given back');
}

function test_llms_kept_file_of_another_shape_is_no_copy()
{
	$meta = array('created' => 5, 'generation' => 2, 'version' => 'v');
	$pages = array(array('title' => 'Çiçek', 'url' => 'https://example.com/', 'description' => '', 'home' => true));

	pg_assert_same(array('meta' => $meta, 'pages' => $pages), pg_llms_txt_kept_unpack(pg_llms_txt_kept_pack($meta, $pages)), 'read back');
	pg_assert_same(null, pg_llms_txt_kept_unpack(''), 'empty');
	pg_assert_same(null, pg_llms_txt_kept_unpack('{"meta":{"created":1},"pages":[]}'), 'fields missing');
	pg_assert_same(null, pg_llms_txt_kept_unpack('{"meta":{"created":1,"generation":1,"version":"v"},"pages":[{"title":"x"}]}'), 'a page of another shape');
}

function test_llms_address_reads_the_kept_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_llms.txt.php');

	pg_assert_contains('pg_llms_txt_pages_kept()', $source, 'the kept list');
	pg_assert_false(strpos($source, 'pg_llms_txt_pages()') !== false, 'never the list itself');
}
