<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a signature given by typing a name (includes/fn/signature.php):
 * the name check, the picture the server draws from the name, the strokes
 * column that says how a signature was given, and the words it is shown with.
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

// The code points a TrueType font has a glyph for (its format 4 table).
function pg_test_font_code_points($path)
{
	$data = file_get_contents($path);
	$tables = unpack('n', substr($data, 4, 2))[1];
	$cmap = 0;

	for ($i = 0; $i < $tables; $i++) {
		if (substr($data, 12 + 16 * $i, 4) === 'cmap') {
			$cmap = unpack('N', substr($data, 12 + 16 * $i + 8, 4))[1];
		}
	}

	$points = array();
	$maps = unpack('n', substr($data, $cmap + 2, 2))[1];

	for ($i = 0; $i < $maps; $i++) {
		$start = $cmap + unpack('N', substr($data, $cmap + 8 + 8 * $i, 4))[1];

		if (unpack('n', substr($data, $start, 2))[1] !== 4) {
			continue;
		}

		$count = unpack('n', substr($data, $start + 6, 2))[1] / 2;
		$ends = array_values(unpack('n' . $count, substr($data, $start + 14, 2 * $count)));
		$starts = array_values(unpack('n' . $count, substr($data, $start + 16 + 2 * $count, 2 * $count)));

		for ($k = 0; $k < $count; $k++) {
			for ($point = $starts[$k]; ($point <= $ends[$k]) && ($point < 0xFFFF); $point++) {
				$points[$point] = true;
			}
		}
	}

	return $points;
}

// The name is what stays after the spaces around and between are settled.
function test_signature_typed_name_is_trimmed()
{
	pg_assert_same('Ayşe Yılmaz', pg_signature_typed_name_clean("  Ayşe \t\n Yılmaz\xC2\xA0 "));
	pg_assert_same('Ali', pg_signature_typed_name_clean("\xE2\x80\x8BAli\xEF\xBB\xBF"), 'invisible characters are not part of a name');
	pg_assert_same('', pg_signature_typed_name_clean("Ali\xFF"), 'bytes that are not UTF-8');
	pg_assert_same('', pg_signature_typed_name_clean(array('Ali')));
}

// Empty, too long, or in letters the picture cannot show.
function test_signature_typed_name_problem()
{
	pg_assert_same('', pg_signature_typed_name_problem('Şükrü Ğİıçöü'));
	pg_assert_same('', pg_signature_typed_name_problem("Jean-Luc O'Neill, Jr. (3)"));
	pg_assert_same('', pg_signature_typed_name_problem('Иван Петров'));
	pg_assert_same('', pg_signature_typed_name_problem('Γιώργος'));
	pg_assert_same('empty', pg_signature_typed_name_problem(''));
	pg_assert_same('empty', pg_signature_typed_name_problem('--- 12'), 'a name has a letter');
	pg_assert_same('', pg_signature_typed_name_problem(str_repeat('ş', PG_SIGNATURE_NAME_MAX)));
	pg_assert_same('long', pg_signature_typed_name_problem(str_repeat('ş', PG_SIGNATURE_NAME_MAX + 1)));
	pg_assert_same('letters', pg_signature_typed_name_problem('محمد'));
	pg_assert_same('letters', pg_signature_typed_name_problem('山田太郎'));
	pg_assert_same('letters', pg_signature_typed_name_problem('Ali 😀'));
}

// GD reads "&#65;" and "&auml;" in a text as the character they name, so the
// picture would show another name than the record keeps.
function test_signature_typed_name_refuses_what_gd_rewrites()
{
	pg_assert_same('letters', pg_signature_typed_name_problem('Ali &#65;'));
	pg_assert_same('letters', pg_signature_typed_name_problem('Ali &auml;'));
	pg_assert_same('', pg_signature_typed_name_problem('Ali & Ayşe'));
}

// Every character the check lets through has a glyph in the font that ships.
function test_signature_typed_name_font_has_every_allowed_letter()
{
	$font = pg_signature_typed_font();
	pg_assert_true(is_file($font), 'the font ships with the software');

	$points = pg_test_font_code_points($font);
	$missing = array();

	for ($point = 0x21; $point < 0xD800; $point++) {
		$character = mb_convert_encoding(pack('N', $point), 'UTF-8', 'UTF-32BE');

		if (!isset($points[$point]) && (pg_signature_typed_name_problem('A' . $character) === '')) {
			$missing[] = dechex($point);
		}
	}

	pg_assert_same(array(), $missing);
}

// The strokes column says how a signature was given: a typed name by its
// method, a drawing by its list of strokes, an old record as it always was.
function test_signature_strokes_reader()
{
	$typed = pg_signature_typed_strokes('Ayşe "A" Yılmaz');

	pg_assert_same('Ayşe "A" Yılmaz', pg_signature_typed_name($typed));
	pg_assert_same($typed, mb_convert_encoding($typed, 'ASCII', 'UTF-8'), 'ASCII, so the column cannot change what was sealed');
	pg_assert_same('', pg_signature_typed_name('[[[1.5,2,0,0],[3,4,16,0]]]'));
	pg_assert_same('', pg_signature_typed_name(''));
	pg_assert_same('', pg_signature_typed_name(null));
	pg_assert_same('', pg_signature_typed_name('not json'));
	pg_assert_same('', pg_signature_typed_name('{"method":"drawn","name":"Ali"}'));
	pg_assert_same('', pg_signature_typed_name('{"method":"typed","name":["Ali"]}'));
	pg_assert_same('', pg_signature_typed_name('{"method":"typed"}'));
}

// The strokes a browser posts are only ever strokes: it cannot say "typed".
function test_signature_posted_strokes_cannot_claim_a_typed_name()
{
	pg_assert_same('', pg_signature_clean_strokes(pg_signature_typed_strokes('Ali')));
}

// The server draws the picture from the posted name.
function test_signature_typed_value_becomes_a_picture()
{
	$png = pg_signature_png_from_data_url('typed:Ayşe Yılmaz');

	pg_assert_true(is_string($png) && (strpos($png, "\x89PNG") === 0), 'a PNG');

	$size = getimagesizefromstring($png);
	pg_assert_true($size[0] > $size[1], 'a line of writing');

	pg_assert_true($png !== pg_signature_png_from_data_url('typed:Ayse Yilmaz'), 'the Turkish letters are drawn');
	pg_assert_false(pg_signature_png_from_data_url('typed:'));
	pg_assert_false(pg_signature_png_from_data_url('typed:   '));
	pg_assert_false(pg_signature_png_from_data_url('typed:' . str_repeat('a', PG_SIGNATURE_NAME_MAX + 1)));
	pg_assert_false(pg_signature_png_from_data_url('Ayşe Yılmaz'), 'a bare text is no signature');
}

// The longest name of the widest letter stays whole and inside the picture.
function test_signature_typed_picture_holds_the_longest_name()
{
	$image = imagecreatefromstring(pg_signature_png_from_data_url('typed:' . str_repeat('W', PG_SIGNATURE_NAME_MAX)));
	$width = imagesx($image);
	$height = imagesy($image);
	$paper = imagecolorat($image, 0, 0);

	for ($x = 0; $x < $width; $x++) {
		pg_assert_same($paper, imagecolorat($image, $x, 0));
		pg_assert_same($paper, imagecolorat($image, $x, $height - 1));
	}

	for ($y = 0; $y < $height; $y++) {
		pg_assert_same($paper, imagecolorat($image, 0, $y));
		pg_assert_same($paper, imagecolorat($image, $width - 1, $y));
	}
}

// The record follows the picture: one drawn here from a name is recorded with
// that name whatever strokes came along, any other keeps its strokes.
function test_signature_recorded_strokes_follow_the_picture()
{
	$typed = pg_signature_png_from_data_url('typed:  Ayşe   Yılmaz ');
	$strokes = '[[[1,2,0],[3,4,16]]]';

	pg_assert_same(pg_signature_typed_strokes('Ayşe Yılmaz'), pg_signature_recorded_strokes($typed, ''));
	pg_assert_same(pg_signature_typed_strokes('Ayşe Yılmaz'), pg_signature_recorded_strokes($typed, $strokes));

	$image = imagecreatetruecolor(20, 10);
	ob_start();
	imagepng($image);
	$drawn = pg_signature_png_from_data_url('data:image/png;base64,' . base64_encode(ob_get_clean()));

	pg_assert_same($strokes, pg_signature_recorded_strokes($drawn, $strokes));
}

// The seal is what it was: a record of a drawing, old or new, still verifies.
function test_signature_seal_is_unchanged_and_covers_the_typed_name()
{
	$record = array('form_id' => 1, 'form_field_id' => 2, 'strokes' => '[[[1,2,0]]]', 'signed_at' => 1700000000);
	$material = implode("\n", array(1, 2, 0, 0, '', '', '[[[1,2,0]]]', 1700000000, '', '', 0, '', '', 0, '', ''));
	$key = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : '';

	pg_assert_same(hash_hmac('sha256', $material, $key), pg_signature_seal($record));

	$record['strokes'] = pg_signature_typed_strokes('Ali');
	$record['seal'] = pg_signature_seal($record);
	pg_assert_true(pg_signature_verify($record));

	$record['strokes'] = pg_signature_typed_strokes('Veli');
	pg_assert_false(pg_signature_verify($record), 'another name breaks the seal');
}

// What a reader is told about a typed signature, and nothing about a drawing.
function test_signature_method_note()
{
	$note = pg_signature_method_note(array('strokes' => pg_signature_typed_strokes('Ayşe')));

	pg_assert_contains('Ayşe', $note);
	pg_assert_same(lang(array('string' => 'Not drawn: signed by typing the name {var:1}', 'vars' => array('Ayşe'))), $note);
	pg_assert_same('', pg_signature_method_note(array('strokes' => '[[[1,2,0]]]')));
	pg_assert_same('', pg_signature_method_note(array('strokes' => '')));
	pg_assert_same('', pg_signature_method_note(array()));
}

// Both places that show a stored signature print the note.
function test_signature_screens_say_a_name_was_typed()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signature.php');

	foreach (array('pg_signature_display', 'pg_signature_receipt_html') as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

		pg_assert_contains('pg_signature_method_note($record)', $body);
	}
}

// The sentence a refused signature is marked with: for a typed name the reason
// that also stands under the box, for anything else that it could not be read.
function test_signature_refusal_names_the_reason()
{
	$unread = lang('The signature could not be read. Please clear the box and sign again.');

	foreach (array('123' => 'empty', 'Ada <b' => 'letters', str_repeat('a', PG_SIGNATURE_NAME_MAX + 1) => 'long') as $name => $problem) {
		pg_assert_same(
			pg_signature_typed_name_message($problem),
			pg_signature_refusal_message(PG_SIGNATURE_TYPED_PREFIX . $name),
			'a typed name refused as ' . $problem
		);
	}

	// A name that is fine could only fail in the drawing of it.
	pg_assert_same($unread, pg_signature_refusal_message(PG_SIGNATURE_TYPED_PREFIX . 'Şükrü Iğdır'), 'a name the server could not draw');
	pg_assert_same($unread, pg_signature_refusal_message('data:image/png;base64,AAAA'), 'a broken drawing');
	pg_assert_same($unread, pg_signature_refusal_message(''), 'nothing');
	pg_assert_same($unread, pg_signature_refusal_message(array('x')), 'a list');
}

// Both forms that take a signature mark a refused one with that sentence.
function test_signature_refusal_is_used_by_both_forms()
{
	foreach (array('/custom_form.php', '/includes/fn/submitted_form_writes.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . $file);

		pg_assert_contains("mark_error(\$field['id'], pg_signature_refusal_message(\$liveform->get_field_value(\$field['id'])))", $source, $file);
	}
}

// A drawn signature on a server without GD is refused as one that could not be
// read, where the form has a sentence for it, instead of ending the request.
function test_signature_drawn_without_gd()
{
	if (!function_exists('exec')) {
		return;
	}

	$drawn = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
	pg_assert_true(is_string(pg_signature_png_from_data_url($drawn)), 'read with GD');

	$runner = tempnam(sys_get_temp_dir(), 'pg_signature_');
	file_put_contents($runner, '<?php error_reporting(0); require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . '; echo json_encode(pg_signature_png_from_data_url($argv[1]));');
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d disable_functions=imagecreatefromstring ' . escapeshellarg($runner) . ' ' . escapeshellarg($drawn), $lines);
	unlink($runner);
	pg_assert_same('false', implode("\n", $lines));
}
