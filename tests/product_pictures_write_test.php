<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one writer of a product's pictures
 * (includes/fn/product_pictures_write.php) and the one ordered reader
 * (pg_product_more_images()): what a save, a copy, an import and a rename
 * leave in a small shop in SQLite, and that no other file writes or reads
 * the rows by itself.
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

// What the helper's shop answers, null when this PHP has no SQLite.
function product_pictures_write_test_run()
{
	static $answer = false;

	if ($answer === false) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_pictures_write_run.php') . ' 2>&1', $lines);
		$answer = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($answer), implode("\n", $lines));
		$answer = (is_array($answer) && !isset($answer['skipped'])) ? $answer : null;
	}

	return $answer;
}

function test_product_pictures_write_order_is_the_list_given()
{
	$run = product_pictures_write_test_run();

	if ($run === null) {
		return;
	}

	foreach (array('old', 'new') as $shop) {
		pg_assert_same('front.jpg | lit.jpg dark.jpg', $run[$shop]['start'], $shop . ': as it was stored');
		pg_assert_same('dark.jpg | front.jpg lit.jpg', $run[$shop]['reordered'], $shop . ': dragged into another order');
		pg_assert_same('dark.jpg | front.jpg lit.jpg', $run[$shop]['copy'], $shop . ': a copy');
		pg_assert_same(' | lit.jpg', $run[$shop]['no_cover_copy'], $shop . ': a copy of one without a main picture');
		pg_assert_same('lit.jpg | front.jpg', $run[$shop]['imported'], $shop . ': an import names one of the gallery: it moves to the front, the old main one goes');
		pg_assert_same(array(false, false), $run[$shop]['imported_again'], $shop . ': the same file again, or an empty cell, changes nothing');
		pg_assert_same(' | ', $run[$shop]['emptied'], $shop . ': an empty list takes all off');
	}
}

// The text belongs to the picture of this product, not to its place.
function test_product_pictures_write_alt_text_follows_its_picture()
{
	$run = product_pictures_write_test_run();

	if ($run === null) {
		return;
	}

	$alts = $run['new']['alts'];

	pg_assert_same("a.jpg=Lamp b.jpg= c.jpg=O'Neil", $alts['given'], 'by the name, whatever its case');
	pg_assert_same("c.jpg=O'Neil a.jpg=Lamp b.jpg=", $alts['reordered'], 'another order, the main picture too');
	pg_assert_same("c.jpg=O'Neil a.jpg= b.jpg=Two lines", $alts['changed'], 'only those named change, in one line');
	pg_assert_same($alts['changed'], $alts['copy'], 'a copy');
	pg_assert_same("new.jpg=O'Neil b.jpg=Two lines", $alts['moved'], 'an address that became a file');
	pg_assert_same('b.jpg=Two lines new.jpg=', $alts['taken_off'], 'a picture taken off takes its text with it');
	pg_assert_same('x.jpg= b.jpg=Box', $alts['imported'], 'the text of the main picture before it is not the new one\'s');
	pg_assert_same('b.jpg=Box', $alts['imported_gallery']);
	pg_assert_same(255, $alts['long'], 'what the column holds, in letters');
	pg_assert_same(array('5' => array('b.jpg' => 'Box'), '6' => array('c.jpg' => "O'Neil", 'b.jpg' => 'Two lines')), $alts['read'], 'the pictures with a text alone');
	pg_assert_same(array(array(1, 2), ' | lit.jpg'), $alts['old_order'], 'the place is stored; a row from before has none and is read by its id');
}

// Every other file goes through the writer and the reader.
function test_product_pictures_write_nobody_else_touches_the_rows()
{
	$writes = array();
	$reads = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'includes/migrations/') === 0)) {
			continue;
		}

		$code = file_get_contents($file->getPathname());

		if (strpos($code, 'products_images_xref') === false) {
			continue;
		}

		if (preg_match('/(INSERT\s+INTO|UPDATE|REPLACE\s+INTO)\s+`?products_images_xref|pg_pb_insert_row\(\s*\'products_images_xref/i', $code)) {
			$writes[] = $path;
		}

		if (preg_match('/SELECT\s+(product,\s*)?file_name\s+FROM\s+products_images_xref/i', $code)) {
			$reads[] = $path;
		}
	}

	pg_assert_same(array('includes/fn/product_pictures_write.php'), $writes, 'the writer');
	// ws_pt_shared() counts the products that show a picture, by its name: no
	// product's pictures are listed there, so their order is not asked.
	sort($reads);
	pg_assert_same(array('includes/fn/ecommerce.php', 'includes/workspace/product_picture_texts.php'), $reads, 'the reader, and the count by name');
}
