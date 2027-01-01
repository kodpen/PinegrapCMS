<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The office files, text and CSV POST /files takes: each accepted with its own
 * bytes and refused with another type's, macros refused, an extension
 * completed from the bytes, and the types served as a download.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/file_store_serve.php');

// A package as the office programs write one: its main part, that part's
// content type, and any further parts and declarations.
function api_files_office_test_package($main, $type, $more = array(), $declared = '', $target = null)
{
	$path = tempnam(sys_get_temp_dir(), 'pgoff');
	@unlink($path);
	$zip = new ZipArchive();
	$zip->open($path . '.zip', ZipArchive::CREATE);
	$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
		. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
		. (($type === '') ? '' : '<Override PartName="/' . $main . '" ContentType="' . $type . '"/>') . $declared . '</Types>');
	$zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
		. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="' . (($target === null) ? $main : $target) . '"/></Relationships>');
	$zip->addFromString($main, '<x/>');

	foreach ($more as $name => $bytes) {
		$zip->addFromString($name, $bytes);
	}

	$zip->close();
	$bytes = (string) file_get_contents($path . '.zip');
	unlink($path . '.zip');

	return $bytes;
}

function api_files_office_test_type($kind)
{
	$types = array(
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml',
	);

	return $types[$kind];
}

function api_files_office_test_samples()
{
	return array(
		'docx' => pg_office_new_bytes('docx'),
		'xlsx' => pg_office_new_bytes('xlsx'),
		'pptx' => api_files_office_test_package('ppt/presentation.xml', api_files_office_test_type('pptx')),
		'png'  => (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='),
		'pdf'  => "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n",
	);
}

function api_files_office_test_matches($extension, $bytes, &$why = '')
{
	$path = tempnam(sys_get_temp_dir(), 'pgoff');
	file_put_contents($path, $bytes);
	$answer = api_files_content_matches($extension, $path, $why);
	unlink($path);

	return $answer;
}

function test_api_files_office_types_listed()
{
	pg_assert_same(array('jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'docx', 'xlsx', 'pptx', 'txt', 'csv'), api_files_allowed_types(), 'what POST /files takes');
	pg_assert_same(array('jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'), api_files_form_field_types(false), 'an upload field of a form stays as it was');
	pg_assert_same(array('jpg', 'jpeg', 'png', 'gif', 'webp'), api_files_picture_types(), 'pictures stay as they were');
}

function test_api_files_office_types_each_with_its_own_bytes()
{
	$samples = api_files_office_test_samples();

	foreach (array('docx', 'xlsx', 'pptx', 'txt', 'csv', 'png', 'pdf') as $extension) {
		foreach ($samples as $kind => $bytes) {
			pg_assert_same($extension === $kind, api_files_office_test_matches($extension, $bytes), $kind . ' bytes named .' . $extension);
		}
	}

	foreach (array('docx', 'xlsx', 'pptx') as $extension) {
		foreach (array('html' => '<html><script>1</script></html>', 'text' => 'a,b', 'old binary' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 600), 'broken zip' => substr($samples['docx'], 0, 300), 'two bytes' => 'PK') as $what => $bytes) {
			pg_assert_false(api_files_office_test_matches($extension, $bytes), $what . ' named .' . $extension);
		}
	}

	pg_assert_false(api_files_office_test_matches('svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), 'an svg');
}

function test_api_files_office_types_main_part()
{
	$word = api_files_office_test_type('docx');

	pg_assert_true(api_files_office_test_matches('docx', api_files_office_test_package('word/document.xml', $word, array(), '', '/word/document.xml')), 'a target from the root');
	pg_assert_true(api_files_office_test_matches('docx', api_files_office_test_package('word/document.xml', '', array(), '<Default Extension="xml" ContentType="' . $word . '"/>')), 'the type given for the extension');
	pg_assert_false(api_files_office_test_matches('docx', api_files_office_test_package('word/other.xml', $word, array(), '', 'word/document.xml')), 'a main part that is not there');
	pg_assert_false(api_files_office_test_matches('docx', api_files_office_test_package('word/document.xml', str_replace('document.main', 'template.main', $word))), 'a template');

	$zip = new ZipArchive();
	$path = tempnam(sys_get_temp_dir(), 'pgoff') . '.zip';
	$zip->open($path, ZipArchive::CREATE);
	$zip->addFromString('word/document.xml', '<x/>');
	$zip->close();
	pg_assert_false(api_files_office_test_matches('docx', (string) file_get_contents($path)), 'a plain archive');
	unlink($path);
	unlink(substr($path, 0, -4));
}

function test_api_files_office_types_macros_refused()
{
	$sheet = api_files_office_test_type('xlsx');
	$cases = array(
		'a macro part'            => array(array('xl/vbaProject.bin' => 'x'), '', $sheet),
		'a macro part elsewhere'  => array(array('vbaproject1.BIN' => 'x'), '', $sheet),
		'a macro content type'    => array(array('xl/a.bin' => 'x'), '<Override PartName="/xl/a.bin" ContentType="application/vnd.ms-office.vbaProject"/>', $sheet),
		'an Excel 4 macro sheet'  => array(array('xl/macrosheets/sheet1.xml' => 'x'), '', $sheet),
		'a macro workbook'        => array(array(), '', 'application/vnd.ms-excel.sheet.macroEnabled.main+xml'),
	);

	foreach ($cases as $what => $case) {
		$why = '';
		pg_assert_false(api_files_office_test_matches('xlsx', api_files_office_test_package('xl/workbook.xml', $case[2], $case[0], $case[1]), $why), $what);
		pg_assert_same(lang('Office files with macros are not accepted.'), $why, $what . ': the reason');
	}

	$why = 'x';
	pg_assert_true(api_files_office_test_matches('xlsx', api_files_office_test_package('xl/workbook.xml', $sheet, array('docs/vbaproject-notes.txt' => 'x')), $why), 'a name that only mentions one');
	pg_assert_same('', $why, 'no reason');
}

// A part is opened only when it declares a small size, and the parts that are
// not asked may unpack to anything.
function test_api_files_office_types_unpack_little()
{
	$sheet = api_files_office_test_type('xlsx');
	$large = api_files_office_test_package('xl/workbook.xml', $sheet, array(), '<!--' . str_repeat(' ', 1100000) . '-->');

	pg_assert_true(strlen($large) < 20000, 'small as sent');
	pg_assert_false(api_files_office_test_matches('xlsx', $large), 'a list of types past 1 MB is not opened');

	$before = memory_get_peak_usage();
	pg_assert_true(api_files_office_test_matches('xlsx', api_files_office_test_package('xl/workbook.xml', $sheet, array('xl/worksheets/sheet1.xml' => str_repeat('0', 3000000)))), 'a large sheet is not unpacked');
	pg_assert_true((memory_get_peak_usage() - $before) < 20000000, 'nor held in memory');
}

function test_api_files_office_types_text()
{
	foreach (array('txt', 'csv') as $extension) {
		pg_assert_true(api_files_office_test_matches($extension, "\xEF\xBB\xBFÜrün;Fiyat\r\nÇay;12,50\r\n"), $extension . ': UTF-8 with its mark');
		pg_assert_true(api_files_office_test_matches($extension, "\xDCr\xFCn;Fiyat\r\n\xC7ay;\t12\r\n"), $extension . ': Windows-1254');
		pg_assert_true(api_files_office_test_matches($extension, '<script>1</script>'), $extension . ': markup is text');
		pg_assert_false(api_files_office_test_matches($extension, "a\0b"), $extension . ': a NUL byte');
		pg_assert_false(api_files_office_test_matches($extension, "\xFF\xFEa\0;\0b\0"), $extension . ': UTF-16');
		pg_assert_false(api_files_office_test_matches($extension, str_repeat('a', 1048580) . "\x01"), $extension . ': a control byte past the first piece');
	}
}

function test_api_files_office_types_extension_from_bytes()
{
	$samples = api_files_office_test_samples();

	foreach ($samples as $kind => $bytes) {
		pg_assert_same($kind, api_files_extension_from_bytes($bytes), $kind);
	}

	pg_assert_same('txt', api_files_extension_from_bytes("Opening hours\nMonday to Friday\n"), 'text');
	pg_assert_same('', api_files_extension_from_bytes('<!DOCTYPE html><html><body>x</body></html>'), 'a page');
	pg_assert_same('', api_files_extension_from_bytes('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"></svg>'), 'an svg');
	pg_assert_same('', api_files_extension_from_bytes(api_files_office_test_package('xl/workbook.xml', 'application/vnd.ms-excel.sheet.macroEnabled.main+xml')), 'a macro workbook');
}

function test_api_files_office_types_are_downloaded()
{
	foreach (array('docx', 'xlsx', 'pptx', 'csv') as $extension) {
		pg_assert_true(pg_http_always_downloaded($extension), $extension);
		pg_assert_same('attachment; filename="a.' . $extension . '"', pg_file_serve_disposition('a.' . $extension, true), $extension . ' from the object store');
	}

	foreach (array('pdf', 'png', 'txt', 'json') as $extension) {
		pg_assert_false(pg_http_always_downloaded($extension), $extension . ' is shown in place');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php');
	pg_assert_contains("pg_http_content_disposition(\$file['download_name'], !pg_http_always_downloaded(\$extension))", $source, 'get_file.php asks it');
	pg_assert_contains("'txt'=> 'text/plain; charset=utf-8',", $source, 'a .txt is plain text with its character set');
	pg_assert_contains("if (pg_http_always_downloaded(\$extension) || (\$extension === 'txt')) {", $source, 'and sent with nosniff too');
}
