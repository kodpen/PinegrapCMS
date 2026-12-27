<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The files a buyer sent with an order's product forms, as the shop takes
 * them home (includes/fn/order_files.php): the name each downloads under,
 * the zip with a folder a line, a file that is gone, and the name the
 * customer's own file had.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/http_range.php');

function order_files_row($field, $file, $line = 1, $product = 'Business cards', array $more = array())
{
	return $more + array('file_id' => 1, 'file_name' => $file, 'stored' => true, 'attachment' => 1, 'folder_id' => 5,
		'field_name' => $field, 'product_name' => $product, 'line_number' => $line);
}

function order_files_names(array $rows, $number = '1042')
{
	return array_column(pg_order_files_named($rows, $number), 'download_name');
}

function test_order_files_are_named_by_order_and_field()
{
	pg_assert_same(array('1042 – Front.pdf', '1042 – Back.ai'), order_files_names(array(order_files_row('Front', 'file.pdf'), order_files_row('Back', 'file[1].ai'))));
	pg_assert_same(array('1042 – 表面.pdf', '1042 – Ön yüz.pdf', '1042 – الشعار.png'),
		order_files_names(array(order_files_row('表面', 'file.pdf'), order_files_row('Ön yüz', 'a.pdf'), order_files_row('الشعار', 'b.png'))), 'the letters of every script stay');
	pg_assert_same(array('1042.pdf'), order_files_names(array(order_files_row('', 'file.pdf'))), 'a field without a name');
	pg_assert_same(array('1042 – Front'), order_files_names(array(order_files_row('Front', 'README'))), 'a file without an extension');
}

function test_order_files_of_one_field_are_numbered()
{
	pg_assert_same(array('1042 – Logo 1.pdf', '1042 – logo 2.png', '1042 – Logo 3.pdf'),
		order_files_names(array(order_files_row('Logo', 'logo.pdf'), order_files_row('logo', 'logo.png'), order_files_row('Logo', 'logo[1].pdf', 2))), 'capitals and extensions make no other name');
	pg_assert_same(array('1042 – Logo 1.pdf', '1042 – Logo 2.pdf', '1042 – Logo 3.pdf'),
		order_files_names(array(order_files_row('Logo 1', 'a.pdf'), order_files_row('Logo', 'b.pdf'), order_files_row('Logo', 'c.pdf'))), 'another field\'s name is not taken');
	pg_assert_same(array('1042 – Logo 1.pdf', '1042 – Logo 2.pdf'),
		order_files_names(array(order_files_row('Logo', 'a.pdf', 1, 'Cards', array('stored' => false)), order_files_row('Logo', 'b.pdf'))), 'a deleted file keeps its number');
}

function test_order_files_name_parts_cannot_leave_their_folder()
{
	pg_assert_same('', pg_order_file_name_part('../..'));
	pg_assert_same('etc passwd', pg_order_file_name_part("../etc/passwd\r\n"));
	pg_assert_same('A4 90g', pg_order_file_name_part('A4: "90g"?'));
	pg_assert_same('gpj.exe', pg_order_file_name_part("\u{202e}gpj.exe"), 'no letter turns the reading direction');
	pg_assert_same("نامه\u{200c}ها", pg_order_file_name_part("نامه\u{200c}ها"), 'the joiner a Persian word is written with stays');

	$long = pg_order_file_name_part(str_repeat('表', 200));
	pg_assert_true((strlen($long) <= 150) && mb_check_encoding($long, 'UTF-8'), 'a long name is cut between letters');

	$row = pg_order_files_named(array(order_files_row('Front', 'a.pdf', 3, '../Cards / matt')), '7');
	pg_assert_same('3 – Cards matt', $row[0]['folder']);
	$row = pg_order_files_named(array(order_files_row('Front', 'a.pdf', 3, '')), '7');
	pg_assert_same('3', $row[0]['folder']);
}

function test_order_files_header_carries_both_names()
{
	pg_assert_same("inline; filename=\"1042 - __.pdf\"; filename*=UTF-8''1042%20%E2%80%93%20%E8%A1%A8%E9%9D%A2.pdf",
		pg_http_content_disposition('1042 – 表面.pdf', true));

	$source = pg_test_read_source('pinegrap/get_file.php');
	$asked = strpos($source, '$product_form_name = pg_order_file_download_name(');
	pg_assert_true(($asked > strpos($source, '$file_open = pg_file_open($file);')) && ($asked > strpos($source, "switch (\$file_open['reason'])")), 'the name is read after the door has let the visitor in');
	pg_assert_same(1, substr_count($source, "\$file['download_name'] = (\$product_form_name !== '') ? \$product_form_name : \$file['name'];"), 'a file on the disk');
	pg_assert_contains("pg_file_serve_disposition((\$product_form_name !== '') ? \$product_form_name : \$file['name']", $source, 'a file in the object store');
}

function test_order_files_zip_has_a_folder_a_line()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$directory = sys_get_temp_dir() . '/pgof' . getmypid();
	mkdir($directory);
	file_put_contents($directory . '/a', str_repeat('A', 5000));
	file_put_contents($directory . '/b', 'B');
	$path_of = function ($row) use ($directory) {
		return $directory . '/' . $row['file_name'];
	};
	$files = pg_order_files_named(array(order_files_row('表面', 'a'), order_files_row('Back', 'gone.pdf'), order_files_row('Logo', 'b', 2, 'Mug')), '1042');
	$answer = pg_order_files_zip($files, $directory . '/z.zip', $path_of);

	pg_assert_same(true, $answer['ok']);
	pg_assert_same(2, $answer['added']);
	pg_assert_same(array('1042 – Back.pdf (gone.pdf)'), $answer['left_out']);

	$zip = new ZipArchive();
	$zip->open($directory . '/z.zip');
	$first = $zip->statIndex(0);
	pg_assert_same('1 – Business cards/1042 – 表面', $first['name']);
	pg_assert_same(5000, $first['comp_size'], 'stored, not compressed');
	pg_assert_same('2 – Mug/1042 – Logo', $zip->getNameIndex(1));
	pg_assert_same(3, $zip->numFiles);
	pg_assert_same(1, substr_count(trim($zip->getFromIndex(2)) . "\n", "\n"), 'one line');
	pg_assert_contains('1042 – Back.pdf (gone.pdf)', $zip->getFromIndex(2));
	$zip->close();

	// Bit 11 of the entry's flags: the name is UTF-8.
	$head = unpack('vflags', substr(file_get_contents($directory . '/z.zip'), 6, 2));
	pg_assert_true(($head['flags'] & 0x800) === 0x800, 'the names are marked as UTF-8');

	$none = pg_order_files_zip(array($files[1]), $directory . '/none.zip', $path_of);
	pg_assert_same(false, $none['ok'], 'an order whose every file is gone gives no zip');

	array_map('unlink', glob($directory . '/*'));
	rmdir($directory);
}

function test_order_files_button_only_where_there_is_something()
{
	$rows = array(order_files_row('Front', 'a.pdf'), order_files_row('Back', 'b.pdf', 1, 'Cards', array('stored' => false)));

	pg_assert_same(1, pg_order_files_offered($rows, '1042', true), 'a file deleted from Files is not counted');
	pg_assert_same(0, pg_order_files_offered($rows, '1042', false), 'a server that cannot zip');
	pg_assert_same(0, pg_order_files_offered($rows, '', true), 'a cart');
	pg_assert_same(0, pg_order_files_offered(array(), '1042', true));
}

function test_order_files_door_asks_the_one_rule()
{
	pg_assert_same(array(), pg_order_files_opening(array(order_files_row('Front', 'a.pdf', 1, '', array('stored' => false)))), 'a file deleted from Files is not asked about');

	$source = pg_test_read_source('pinegrap/order_files.php');
	$gate = strpos($source, 'validate_ecommerce_access($user);');
	pg_assert_true(($gate !== false) && ($gate < strpos($source, 'pg_order_file_rows(')), 'the order\'s own door comes first');
	pg_assert_contains('$opening = pg_order_files_opening($rows, $user);', $source);
	pg_assert_contains("isset(\$opening[\$row['file_id']]) ? pg_file_reader_path(", $source, 'only a file the person may open is read');
	pg_assert_contains('pg_files_open($files, $person)', pg_test_read_source('pinegrap/includes/fn/order_files.php'), 'the rule every door asks');
	pg_assert_true(strpos($source, 'register_shutdown_function(') < strpos($source, 'pg_order_files_zip('), 'the temporary file goes however the request ends');
}

function test_order_files_customers_own_name_stays_with_the_order()
{
	$file = array('id' => 0, 'attachment' => 1, 'description' => '見本.pdf');

	pg_assert_same('見本.pdf', pg_order_file_description($file, array('id' => 1, 'role' => 2)), 'a manager reads it in Files');
	pg_assert_same('', pg_order_file_description($file, array('id' => 1, 'role' => 3)), 'a basic user who may not open the file does not');
	pg_assert_same('Our logo', pg_order_file_description(array('attachment' => 0, 'description' => 'Our logo') + $file, array('id' => 1, 'role' => 3)), 'any other file as before');
	pg_assert_contains("'description' => pg_order_file_description(\$file, \$user)", pg_test_read_source('pinegrap/view_folder_and_files_f.php'));
}

function test_order_files_customers_own_name_is_kept_and_shown()
{
	pg_assert_same('見本.pdf', pg_pfu_name_given('見本.pdf', 'file.pdf'));
	pg_assert_same('logo.pdf', pg_pfu_name_given('logo.pdf', 'logo[1].pdf'));
	pg_assert_same('', pg_pfu_name_given('My logo.PDF', 'my_logo.pdf'), 'the stored name already says it');
	pg_assert_same('agpj.exe', pg_pfu_name_given("a\u{202e}gpj.exe\n", 'x'));
	pg_assert_same(255, mb_strlen(pg_pfu_name_given(str_repeat('表', 400), 'file')));

	$copy = pg_test_read_source('pinegrap/includes/fn/product_form_uploads.php');
	$copy = substr($copy, strpos($copy, 'function pg_pfu_copy_file('), 2500);
	pg_assert_contains('pg_pfu_name_given($given, $name)', $copy, 'an order placed again keeps the name too');

	pg_assert_contains('見本 &lt;b&gt;.pdf', pg_pfu_name_given_html('見本 <b>.pdf'));
	pg_assert_same('', pg_pfu_name_given_html(''));
	pg_assert_same('', pg_pfu_name_given_html(null));
	pg_assert_contains('見本.pdf', pg_pfu_order_answer_html('file.pdf', 'backend', '見本.pdf'));
	pg_assert_same(false, strpos(pg_pfu_order_answer_html('file.pdf', 'print', '見本.pdf'), '見本'), 'a print names the file alone');
}

// get_file.php reads an order's files with neither functions.php nor core.php
// loaded: a function of theirs asked here answered the staff's click on a
// buyer's file with an error page.
function test_order_files_are_read_without_the_functions_of_a_page()
{
	$code = '<?php error_reporting(E_ALL); define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		function db_value($sql) { return (strpos($sql, "SHOW COLUMNS") === 0) ? "column" : ""; }
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function db_items($sql) {
			if (strpos($sql, "FROM form_data") === false) return array(array("id" => 7, "product_name" => "SET", "short_description" => "Breakfast set"));
			$row = array("order_item_id" => 7, "part_product_id" => 0, "part_code" => null, "part_title" => null, "file_id" => 5, "data" => "a.png", "answer_name" => "artwork", "field_name" => "artwork", "stored_id" => 5, "file_name" => "a.png", "attachment" => 1, "folder_id" => 1);
			return array($row, array("part_product_id" => 9, "part_code" => "CUP") + $row, array("part_product_id" => 88) + $row, array("part_product_id" => 89, "part_title" => "Blue mug") + $row);
		}
		require PG_FUNCTIONS_DIR . "/includes/fn/order_files.php";
		echo json_encode(array_column(pg_order_file_rows(1), "field_name"), JSON_UNESCAPED_UNICODE);';
	$file = tempnam(sys_get_temp_dir(), 'pgof');
	file_put_contents($file, $code);
	$answer = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	pg_assert_same('["artwork","CUP – artwork","A removed product – artwork","Blue mug – artwork"]', $answer);
}
