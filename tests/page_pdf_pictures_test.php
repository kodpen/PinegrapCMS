<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pictures of a page's PDF (includes/fn/page_pdf_pictures.php): read from
 * the disk only when they are a file of Files its reader may open; every
 * other address stays a web address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/image.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_pdf_pictures.php');

// A files folder with made-up files beside one that is not in it.
function page_pdf_pictures_test_folder()
{
	static $folder = '';

	if ($folder === '') {
		$folder = sys_get_temp_dir() . '/pgpdf' . getmypid();
		mkdir($folder . '/files/sub', 0700, true);

		foreach (array('files/photo.jpg', 'files/two words.jpg', 'files/closed.jpg', 'files/sub/photo.jpg', 'beside.jpg') as $name) {
			file_put_contents($folder . '/' . $name, 'x');
		}

		@symlink($folder . '/beside.jpg', $folder . '/files/linked.jpg');

		register_shutdown_function(function () use ($folder) {
			foreach (array('files/sub/photo.jpg', 'files/photo.jpg', 'files/two words.jpg', 'files/closed.jpg', 'files/linked.jpg', 'beside.jpg') as $name) {
				@unlink($folder . '/' . $name);
			}

			@rmdir($folder . '/files/sub');
			@rmdir($folder . '/files');
			@rmdir($folder);
		});
	}

	return $folder . '/files';
}

function page_pdf_pictures_test_run($html, $path = '/', &$asked = null)
{
	return pg_page_pdf_pictures($html, $path, page_pdf_pictures_test_folder(), function ($names) use (&$asked) {
		$asked[] = $names;

		// Every name but one is a file the reader may open, whatever it says.
		return array_values(array_diff($names, array('closed.jpg')));
	});
}

function test_page_pdf_pictures_a_file_the_reader_may_open_is_read_from_the_disk()
{
	$folder = page_pdf_pictures_test_folder();
	$on_disk = '<img alt="a" src="file://' . $folder . '/photo.jpg" width="5">';

	foreach (array('/photo.jpg', '/files/photo.jpg', '/photo.jpg?v=1700000000', '/photo.jpg?w=300&amp;v=1700000000', '/photo.jpg#x', '/ph&#111;to.jpg') as $src) {
		pg_assert_same($on_disk, page_pdf_pictures_test_run('<img alt="a" src="' . $src . '" width="5">'), $src);
	}

	pg_assert_same('<IMG src=\'file://' . $folder . '/photo.jpg\'>', page_pdf_pictures_test_run('<IMG src=\'/site/photo.jpg\'>', '/site/'));
	pg_assert_same('<img src="file://' . $folder . '/two%20words.jpg">', page_pdf_pictures_test_run('<img src="/two%20words.jpg">'));
}

function test_page_pdf_pictures_every_other_address_stays()
{
	foreach (array(
		'/closed.jpg', '/missing.jpg', '/linked.jpg', '/sub/photo.jpg', '/../beside.jpg', '/..%2Fbeside.jpg', '/%2e%2e/beside.jpg',
		'/files/../../beside.jpg', '/&period;&period;/beside.jpg', '/..\\beside.jpg', '/..%5Cbeside.jpg', '/photo.jpg%00.png', '/.', '/..', '/',
		'/pinegrap/assets/images/logo.png', 'photo.jpg', '//photo.jpg', 'https://other.example/photo.jpg', 'data:image/png;base64,AAAA', '',
	) as $src) {
		$html = '<p><img src="' . $src . '"></p>';
		pg_assert_same($html, page_pdf_pictures_test_run($html), $src);
	}
}

function test_page_pdf_pictures_the_rest_of_the_page_is_left()
{
	foreach (array(
		'<img data-src="/photo.jpg" alt="src=/photo.jpg">',
		'<div style="background-image:url(/photo.jpg)"></div>',
		'<source srcset="/photo.jpg 1x"><video src="/photo.jpg"></video>',
		'<image src="/photo.jpg">',
		'<a href="/photo.jpg">photo</a>',
	) as $html) {
		pg_assert_same($html, page_pdf_pictures_test_run($html));
	}

	$out = page_pdf_pictures_test_run('<img src="/photo.jpg" srcset="/photo.jpg?w=300 300w"><b>$1</b>');
	pg_assert_contains('srcset="/photo.jpg?w=300 300w"><b>$1</b>', $out);
}

function test_page_pdf_pictures_all_files_are_asked_at_once()
{
	$asked = array();
	page_pdf_pictures_test_run('<img src="/photo.jpg"><img src="/closed.jpg"><img src="/photo.jpg?v=1"><img src="/missing.jpg">', '/', $asked);
	pg_assert_same(array(array('photo.jpg', 'closed.jpg', 'missing.jpg')), $asked);

	$asked = array();
	page_pdf_pictures_test_run('<p>No picture</p>', '/', $asked);
	pg_assert_same(array(), $asked);
}

// The answer is get_file.php's own (pg_files_open()), for the request's
// visitor; of two rows with one name both must be open.
function test_page_pdf_pictures_names_open_by_the_one_answer()
{
	$rows = array(
		array('id' => 1, 'name' => 'photo.jpg'), array('id' => 2, 'name' => 'closed.jpg'),
		array('id' => 3, 'name' => 'twice.jpg'), array('id' => 4, 'name' => 'twice.jpg'),
	);
	$answers = array(1 => array('open' => true), 2 => array('open' => false), 3 => array('open' => true), 4 => array('open' => false));

	pg_assert_same(array('photo.jpg'), pg_page_pdf_names_open($rows, $answers));

	$source = pg_test_function_source('pg_page_pdf_files_open');
	pg_assert_contains('pg_files_open($rows)', $source);

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_contains('pg_page_pdf_pictures($content, PATH, FILE_DIRECTORY_PATH)', $page);
	pg_assert_same(false, strpos($page, "'file://'"), 'the page writes no disk address of its own');
}
