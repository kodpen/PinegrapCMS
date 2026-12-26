<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of pg_pdf_options() (includes/fn/pdf_options.php): a font a document
 * template brings (@font-face) is drawn, is kept under data/cache/dompdf and
 * never inside the software, comes back when its files are gone, and does not
 * stop the PDF where the folder cannot be written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/pdf_options.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_options.php');
}

function pdf_options_library()
{
	return PG_FUNCTIONS_DIR . '/includes/dompdf/vendor/dompdf/dompdf/lib/fonts';
}

/**
 * A folder of the test's own, emptied at the end.
 */
function pdf_options_folder($name)
{
	$directory = sys_get_temp_dir() . '/pg_pdf_options_' . getmypid() . '_' . $name;
	@mkdir($directory, 0755, true);

	register_shutdown_function(function () use ($directory) {
		array_map('unlink', (array) glob($directory . '/*'));
		@rmdir($directory);
	});

	return $directory;
}

/**
 * A template with a font of its own: the library's serif letters under a
 * shop's name. dompdf remembers where a name's font lies for as long as PHP
 * runs, so each case takes a name of its own.
 */
function pdf_options_template($family, $source = 'data')
{
	$font = pdf_options_library() . '/DejaVuSerif.ttf';
	$address = ($source === 'data') ? 'data:application/octet-stream;base64,' . base64_encode(file_get_contents($font)) : $font;

	return '<html><head><meta charset="utf-8"><style>@font-face { font-family: "' . $family . '"; src: url("' . $address . '") format("truetype"); }'
		. ' body { font-family: "' . $family . '", "DejaVu Sans"; }</style></head><body><p>Straße 1,234.50 €</p></body></html>';
}

/**
 * The fonts a PDF carries.
 */
function pdf_options_fonts($pdf)
{
	preg_match_all('~/FontName\s*/(?:[A-Z]{6}\+)?([A-Za-z-]+)~', (string) $pdf, $names);
	$names = array_values(array_unique($names[1]));
	sort($names);

	return $names;
}

// dompdf's classes, which the callers of pg_pdf_options() load before it.
function pdf_options_dompdf()
{
	if (!defined('PG_API_ENTRY')) {
		define('PG_API_ENTRY', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php');
}

function pdf_options_draw($html, $directory)
{
	pdf_options_dompdf();

	$dompdf = new \Dompdf\Dompdf(pg_pdf_options($html, $hold, $directory));
	$dompdf->loadHtml($html, 'UTF-8');
	$dompdf->render();

	return pdf_options_fonts($dompdf->output());
}

function test_pdf_template_font_is_not_written_into_the_software()
{
	$before = scandir(pdf_options_library());

	foreach (array('data', 'file') as $source) {
		try {
			$pdf = pg_privacy_export_pdf(pdf_options_template('Pg Test ' . $source, $source));
		} finally {
			$after = scandir(pdf_options_library());

			foreach (array_diff($after, $before) as $name) {
				unlink(pdf_options_library() . '/' . $name);
			}

			array_map('unlink', (array) glob(PG_FUNCTIONS_DIR . '/data/cache/dompdf/pg_test_*'));
		}

		pg_assert_same(array('DejaVuSerif'), pdf_options_fonts($pdf), $source . ': the font of the template is drawn');
		pg_assert_same(array(), array_values(array_diff($after, $before)), $source . ': nothing new in the library folder');
	}
}

// One function makes the options: a new Options of its own would write into
// the library's folder again.
function test_pdf_options_are_made_in_one_place()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$place = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($place, -4) !== '.php') || preg_match('~^(data|includes/dompdf)/~', $place)) {
			continue;
		}

		$code = file_get_contents($file->getPathname());

		if (stripos($code, 'dompdf') === false) {
			continue;
		}

		if (preg_match('~new\s+\\\\?(?:Dompdf\\\\)?Options\b|use\s+\\\\?Dompdf\\\\~i', $code)) {
			$found[] = $place;
		}

		preg_match_all('~new\s+\\\\?Dompdf\\\\Dompdf\b\s*(\(\s*pg_pdf_options\()?~i', $code, $made);

		foreach ($made[1] as $options) {
			pg_assert_true($options !== '', $place . ': a PDF made with pg_pdf_options()');
		}
	}

	pg_assert_same(array('includes/fn/pdf_options.php'), $found, 'the one place that makes the options');
}

function test_pdf_template_font_comes_back_when_its_files_are_gone()
{
	$directory = pdf_options_folder('gone');

	pg_assert_same(array('DejaVuSerif'), pdf_options_draw(pdf_options_template('Gone'), $directory), 'first PDF');
	pg_assert_same(1, count(glob($directory . '/gone_*.ttf')), 'the font is kept');

	array_map('unlink', glob($directory . '/gone_*.ttf'));
	array_map('unlink', glob($directory . '/gone_*.ufm'));

	pg_assert_same(array('DejaVuSerif'), pdf_options_draw(pdf_options_template('Gone'), $directory), 'the files gone, the list still there');

	file_put_contents($directory . '/installed-fonts.json', '{"gone": {"nor');
	pg_assert_same(array('DejaVuSerif'), pdf_options_draw(pdf_options_template('Gone'), $directory), 'half a list');
}

function test_pdf_is_made_where_the_folder_cannot_be_written()
{
	$directory = pdf_options_folder('closed');
	file_put_contents($directory . '/file', '');

	foreach (array('data', 'file') as $source) {
		pg_assert_same(array('DejaVuSans'), pdf_options_draw(pdf_options_template('Closed ' . $source, $source), $directory . '/file/fonts'), $source . ': drawn with DejaVu Sans');
	}

	$dot = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
	pg_assert_true(!pg_pdf_is_font($dot), 'a picture is not refused');
}

// The list of fonts is read by every PDF of the site.
function test_pdf_template_font_does_not_replace_the_librarys_own()
{
	$directory = pdf_options_folder('own');
	$plain = '<html><body style="font-family: \'DejaVu Sans\'"><p>Order 1,234.50</p></body></html>';

	pdf_options_draw(pdf_options_template('DejaVu Sans'), $directory);
	pg_pdf_options($plain, $hold, $directory);

	$listed = json_decode(file_get_contents($directory . '/installed-fonts.json'), true);
	pg_assert_same(array(), $listed, 'the name of a bundled font is not kept');
}

function test_pdf_fonts_of_an_earlier_version_are_still_found()
{
	pdf_options_dompdf();

	$library = pdf_options_folder('library');
	$directory = pdf_options_folder('kept');

	foreach (array('shop_normal_1.ttf', 'shop_normal_1.ufm', 'half_normal_2.ttf') as $name) {
		file_put_contents($library . '/' . $name, 'x');
	}

	file_put_contents($library . '/installed-fonts.dist.json', '{"dejavu sans": {"normal": "DejaVuSans"}}');
	file_put_contents($library . '/installed-fonts.json', '{"shop": {"normal": "shop_normal_1"}, "half": {"normal": "half_normal_2"}}');

	pg_pdf_fonts_check($directory, $library);
	$listed = json_decode(file_get_contents($directory . '/installed-fonts.json'), true);
	pg_assert_same(array('shop' => array('normal' => $library . '/shop_normal_1')), $listed, 'found where it lies');

	unlink($library . '/shop_normal_1.ttf');
	pg_pdf_fonts_check($directory, $library);
	$listed = json_decode(file_get_contents($directory . '/installed-fonts.json'), true);
	pg_assert_same(array(), $listed, 'gone with its file');
}

function test_pdfs_that_bring_a_font_take_turns()
{
	pdf_options_dompdf();

	$directory = pdf_options_folder('turns');

	pg_pdf_options(pdf_options_template('Turns'), $hold, $directory);
	$other = fopen($directory . '/fonts.lock', 'c');
	pg_assert_true(!flock($other, LOCK_EX | LOCK_NB), 'the second waits');

	$hold = null;
	pg_assert_true(flock($other, LOCK_EX | LOCK_NB), 'the turn ends with the variable');
	fclose($other);

	pg_pdf_options('<p>No font</p>', $free, $directory);
	pg_assert_same(null, $free, 'a document without a font waits for nobody');
}
