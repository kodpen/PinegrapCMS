<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page in another language asks the files table together for all addresses
 * it rewrites (pg_tr_rewrite_links() in includes/translate/render.php), with
 * the answer each address had when it was asked by itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function translated_page_files_run($addresses)
{
	static $answers = array();

	if (!isset($answers[$addresses])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/translated_page_files_run.php') . ' ' . (int) $addresses . ' 2>&1');
		$answers[$addresses] = json_decode($output, true);
		pg_assert_true(is_array($answers[$addresses]), 'the page was rewritten: ' . substr($output, 0, 500));
	}

	return (array) $answers[$addresses];
}

function test_translated_page_files_keep_every_address()
{
	foreach (array(0, 5, 700) as $addresses) {
		$run = translated_page_files_run($addresses);

		pg_assert_true($run['alone'] === $run['page'], $addresses . ' addresses: the page is the same');
		pg_assert_true($run['alone'] === $run['again'], $addresses . ' addresses: and once more');
		pg_assert_same($run['known alone'], $run['known'], $addresses . ' addresses: the same answer for each');
	}

	$page = translated_page_files_run(5)['page'];

	foreach (array('href="/de/shop/item-1"', 'src="/picture-1.jpg"', 'src="/Picture-3.jpg"', 'href="/catalogue"', 'href="/both"', 'href="/de/shop?x=1#top"',
		'href="/pinegrap/cart.php"', 'href="/nowhere"', '<a hreflang="en" href="/shop">', 'href="https://other.example/shop"', 'href="https://shop.example/de/shop"') as $part) {
		pg_assert_contains($part, $page);
	}
}

function test_translated_page_files_are_asked_together()
{
	$few = translated_page_files_run(5);
	$many = translated_page_files_run(700);

	pg_assert_true($many['alone ran'] > 1400, 'address by address it is a query for each');
	// The address with broken bytes, then two for each 500.
	pg_assert_same(3, $few['page ran'], 'a page of few addresses');
	pg_assert_true($many['page ran'] <= 10, '1,400 addresses: ' . $many['page ran']);
	pg_assert_same(2, $many['again ran'], 'only an address not asked before asks later');
}
