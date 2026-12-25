<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the right-to-left letters in the PDFs (includes/fn/pdf_rtl.php):
 * the joined forms, the order a line is seen in, figures that keep theirs, a
 * glyph in the bundled font for every sign the helper writes, and the drawn
 * pages, read back from the PDF by where each letter stands.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/text_direction.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_merge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_rtl.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

/**
 * The texts drawn in a PDF, in the order they are written.
 *
 * @param string $pdf
 * @return array list of array(x, y, text)
 */
function pdf_rtl_test_texts($pdf)
{
	$texts = array();
	preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', (string) $pdf, $streams);

	foreach ($streams[1] as $stream) {
		$body = @gzuncompress($stream);

		if (($body === false) || (strpos($body, ' Td') === false)) {
			continue;
		}

		preg_match_all('/BT ([\d.-]+) ([\d.-]+) Td.*?\[\(((?:[^\\\\)]|\\\\.)*)\)\] TJ/s', $body, $found, PREG_SET_ORDER);

		foreach ($found as $text) {
			$bytes = preg_replace_callback('/\\\\(.)/s', function ($match) {
				return ($match[1] === 'r') ? "\r" : (($match[1] === 'n') ? "\n" : $match[1]);
			}, $text[3]);
			$texts[] = array((float) $text[1], (float) $text[2], mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE'));
		}
	}

	return $texts;
}

/**
 * The lines of a drawn page, each read from left to right.
 *
 * @param string $body
 * @param string $css
 * @return string[]
 */
function pdf_rtl_test_draw($body, $css = '', $html = '<html lang="en">')
{
	$pdf = pg_privacy_export_pdf($html . '<head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans";font-size:10pt}' . $css . '</style></head><body>' . $body . '</body></html>');
	$lines = array();

	foreach (pdf_rtl_test_texts($pdf) as $text) {
		$lines[(string) round($text[1])][] = $text;
	}

	return array_values(array_map(function ($line) {
		usort($line, function ($a, $b) {
			return $a[0] <=> $b[0];
		});

		return implode('', array_column($line, 2));
	}, $lines));
}

function test_pdf_rtl_joins_the_letters()
{
	$join = function ($text) {
		return pg_pdf_rtl_text(pg_pdf_rtl_join(pg_pdf_rtl_codes($text)));
	};

	pg_assert_same("\u{FEE3}\u{FEA4}\u{FEE4}\u{FEAA}", $join('محمد'), 'first, middle, middle, last');
	pg_assert_same("\u{062F}\u{0627}\u{0631}", $join('دار'), 'letters that never reach forward stay alone');
	pg_assert_same("\u{FEFB} \u{FEB3}\u{FEFC}\u{0645}", $join('لا سلام'), 'lam and alef are one sign, alone and joined');
	pg_assert_same("\u{FEF5}\u{FEF7}\u{FEF9}", $join('لآلألإ'), 'with the alefs that carry a sign');
	pg_assert_same("\u{FB58}\u{FB8B}\u{FEE3}\u{FE8E}\u{0646}", $join('پژمان'), 'Persian');
	pg_assert_same("\u{FB94}\u{FEE0}\u{FB7D}\u{FBFF}\u{FEE6}", $join('گلچین'), 'Persian');
	pg_assert_same("\u{FEE3}\u{FBFD}\u{FEA7}\u{FEEE}\u{0627}\u{FEEB}\u{FEE2}", $join("می\u{200C}خواهم"), 'the non-joiner parts two letters and is not drawn');
	pg_assert_same("\u{FB68}\u{FBFF}\u{FB59}\u{FEEE}", $join('ٹیپو'), 'Urdu');
	pg_assert_same("\u{FEEB}\u{FEEA}\u{0648}", $join('هەو'), 'the Kurdish e joins backward alone');
	pg_assert_same("\u{FEE3}\u{064F}\u{FEA4}\u{064E}\u{FEE4}\u{0651}\u{064E}\u{FEAA}", $join("\u{0645}\u{064F}\u{062D}\u{064E}\u{0645}\u{0651}\u{064E}\u{062F}"), 'marks do not part the letters');
	pg_assert_same("\u{FEFB}\u{064E}", $join('لَا'), 'a mark between lam and alef stays on the pair');
	pg_assert_same('שָׁלוֹם', $join('שָׁלוֹם'), 'Hebrew keeps its letters and points');
	pg_assert_same("ab 12", $join("a\u{200E}b 12"), 'a direction mark is not drawn');
}

function test_pdf_rtl_order_of_a_line()
{
	$cases = array(
		array('אבג', 'גבא', 'turned'),
		array('ab אבג cd', 'ab גבא cd', 'inside a Latin line'),
		array('אבג ab cd', 'ab cd גבא', 'Latin words keep their order'),
		array('אבג (דה)', '(הד) גבא', 'brackets are mirrored'),
		array('אבג [12]', '[12] גבא', 'around a number too'),
		array('אב 5A, גד', 'דג ,5A בא', 'a house number'),
		array('אב +971 50 123 4567', '+971 50 123 4567 בא', 'a telephone number'),
		array('אב (04) 123 4567', '(04) 123 4567 בא', 'with its code in brackets'),
		array('אב IL62 0108 0000 0009', 'IL62 0108 0000 0009 בא', 'an IBAN'),
		array('אב -$1,250.00', '-$1,250.00 בא', 'an amount with its sign'),
		array('אב 2026-12-24 15:30', '2026-12-24 15:30 בא', 'a date and time'),
		array('אב 24/12/2026 גד', 'דג 24/12/2026 בא', 'a date'),
		array("א\u{05B8}ב", "ב\u{05B8}א", 'a point is drawn before its letter, from the same place'),
		array('Şişli 12', 'Şişli 12', 'no such letter: as it was'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[1], pg_pdf_rtl_line($case[0]), $case[2] . ': ' . $case[0]);
	}

	// After Arabic letters a number is read another way (UAX #9, W2), so the
	// figures are held there as well.
	$arabic = "\u{0621}";

	foreach (array('+971 50 123 4567', '-$1,250.00', '2026-12-24', '3B', '12/3B', '٠٥٠ ١٢٣ ٤٥٦٧', '14:30', 'AE07 0331 2345 6789') as $figure) {
		pg_assert_same($figure . ' ' . $arabic, pg_pdf_rtl_line($arabic . ' ' . $figure), 'after an Arabic letter: ' . $figure);
	}
}

function test_pdf_rtl_finds_the_letters()
{
	foreach (array('محمد', 'שלום', "\u{FEE3}", "\u{FB2A}", '&#1605;', '&#x5D0;', "\u{0750}") as $text) {
		pg_assert_true(pg_pdf_rtl_has($text), 'found: ' . $text);
	}

	foreach (array('', 'Şişli ğüİ €', 'Ελλάδα Жук Հայ', '東京 กรุงเทพ', '&#8378; &#39;', "“”–\u{200E}", '−50 ₺') as $text) {
		pg_assert_true(!pg_pdf_rtl_has($text), 'not found: ' . $text);
	}
}

/**
 * Every sign the helper can write is in the four faces of the bundled font.
 */
function test_pdf_rtl_every_sign_has_a_glyph()
{
	pg_privacy_export_pdf('<p>a</p>');

	$dompdf = new \Dompdf\Dompdf(array('defaultFont' => 'DejaVu Sans', 'fontCache' => PG_FUNCTIONS_DIR . '/data/cache/dompdf', 'tempDir' => PG_FUNCTIONS_DIR . '/data/cache/dompdf', 'logOutputFile' => ''));
	pg_pdf_rtl_prepare($dompdf, 'م');
	$metrics = $dompdf->getFontMetrics();
	$letters = array_keys(pg_pdf_rtl_forms());
	$missing = array();
	$plain = array();

	foreach (array('normal', 'bold', 'italic', 'bold_italic') as $face) {
		$supports = $metrics->pg_supports($metrics->pg_font(array('DejaVu Sans'), $face, "\u{0628}"));

		// Every letter and mark, alone and between two letters that join.
		for ($code = 0x620; $code <= 0x6D5; $code++) {
			$class = pg_pdf_rtl_class($code);

			if (($class !== 'AL') && ($class !== 'NSM')) {
				continue;
			}

			foreach (array(array($code), array(0x628, $code, 0x628), array(0x644, $code), array($code, $code)) as $word) {
				$drawn = pg_pdf_rtl_join($word, $supports);

				foreach ($drawn as $sign) {
					if (!$supports($sign)) {
						$missing[] = $face . ' ' . dechex($code) . ' ' . dechex($sign);
					}
				}

				if ((count($word) === 3) && ($face === 'normal') && isset($drawn[1]) && ($drawn[1] === $code) && ($class === 'AL') && ($code !== 0x621) && ($code !== 0x640)) {
					$plain[] = $code;
				}
			}
		}
	}

	pg_assert_same(array(), $missing, 'no sign the font lacks');
	pg_assert_same(array(), array_values(array_intersect($plain, array_diff($letters, array(0x6BA)))), 'every letter with joined forms is drawn in them');
	pg_assert_true(in_array(0x69A, $plain, true), 'a Pashto letter whose joined forms have no code point stays plain');

	$supports = $metrics->pg_supports($metrics->getFont('DejaVu Sans', 'normal'));
	pg_assert_same("\u{067E}\u{069A}\u{FE97}\u{FEEE}", pg_pdf_rtl_text(pg_pdf_rtl_join(pg_pdf_rtl_codes("\u{067E}\u{069A}\u{062A}\u{0648}"), $supports)), 'and its neighbours do not reach out to it');
	pg_assert_same("\u{FEFB}\u{FEEB}\u{FEEE}\u{0631}", pg_pdf_rtl_text(pg_pdf_rtl_join(pg_pdf_rtl_codes("\u{0644}\u{0627}\u{06C1}\u{0648}\u{0631}"), $supports)), 'an Urdu letter the font lacks is drawn as the nearest one');
}

function test_pdf_rtl_lines_are_broken_before_they_are_turned()
{
	$text = 'אחת שתיים שלוש ארבע חמש שש שבע שמונה';
	$lines = pdf_rtl_test_draw('<div style="width:90pt">' . $text . '</div>');

	pg_assert_true(count($lines) > 1, 'the text takes several lines');

	$read = implode(' ', array_map(function ($line) {
		return pg_pdf_rtl_text(array_reverse(pg_pdf_rtl_codes($line)));
	}, $lines));

	pg_assert_same($text, $read, 'the first words stand on the first line');
	pg_assert_same(array('הד גבא'), pdf_rtl_test_draw('<p>אבג <b>דה</b></p>'), 'a bold word stands on the left of the words before it');
	pg_assert_same(array('Name: גבא'), pdf_rtl_test_draw('<p>Name: <b>אבג</b></p>'), 'a label stays before its value');

	pg_assert_same(array("ab \u{FEAA}\u{FEE4}\u{FEA4}\u{FEE3}"), pdf_rtl_test_draw('<p><i>ab محمد</i></p>'), 'slanted letters, which the font lacks, are joined too');
	pg_assert_same(array("\u{FEAA}\u{FEE4}\u{FEA4}\u{FEE3}"), pdf_rtl_test_draw('<p style="font-family:Helvetica">محمد</p>'), 'a template with another font');

	// A word longer than its cell is broken inside, its first letters above.
	$lines = pdf_rtl_test_draw('<div style="width:40pt;overflow-wrap:anywhere">אבגדהוזחטיכלמנסע</div>');

	pg_assert_true(count($lines) > 1, 'a long word is broken');
	pg_assert_same('א', mb_substr($lines[0], -1, 1, 'UTF-8'), 'and begins on the first line');
}

function test_pdf_rtl_parts_of_a_line_keep_their_place()
{
	pg_assert_same(array("גבא  Tax ID: 55"), str_replace("\u{A0}", ' ', pdf_rtl_test_draw('<p>אבג &nbsp;Tax ID: 55</p>')), 'an English paper: the name first, then the number');
	pg_assert_same(array("Shop · הד · גבא"), str_replace("\u{A0}", ' ', pdf_rtl_test_draw('<p>אבג&nbsp;&middot;&nbsp;דה&nbsp;&middot;&nbsp;Shop</p>', '', '<html lang="he">')), 'a Hebrew paper: from the right');
	pg_assert_same(array('AB-1 גבא'), pdf_rtl_test_draw('<p>אבג <span dir="ltr">AB-1</span></p>'), 'an element with its own direction');
	pg_assert_same(array(), pg_pdf_rtl_parts('one part'), 'no gap, no parts');
}

function test_pdf_rtl_stays_where_its_column_is()
{
	$pdf = pg_privacy_export_pdf('<html><head><meta charset="utf-8"><style>@page{margin:20pt}body{margin:0;font-family:"DejaVu Sans";font-size:10pt}p{margin:0}</style></head><body><p>abc</p><p>אבג</p><p style="text-align:right">אבג</p></body></html>');
	$texts = pdf_rtl_test_texts($pdf);

	pg_assert_same($texts[0][0], $texts[1][0], 'a left column stays on the left');
	pg_assert_true($texts[2][0] > 500, 'a right one on the right');
}

function test_pdf_rtl_repeated_table_head_is_turned_once()
{
	$rows = str_repeat('<tr><td>1</td></tr>', 120);
	$pdf = pg_privacy_export_pdf('<html><head><meta charset="utf-8"><style>body{font-family:"DejaVu Sans"}</style></head><body><table><thead><tr><th>אבג</th></tr></thead><tbody>' . $rows . '</tbody></table></body></html>');
	$heads = array();

	foreach (pdf_rtl_test_texts($pdf) as $text) {
		if (pg_pdf_rtl_has($text[2])) {
			$heads[] = $text[2];
		}
	}

	pg_assert_true(count($heads) > 1, 'the head is on every page');
	pg_assert_same(array('גבא'), array_values(array_unique($heads)), 'and reads the same on each');
}

function test_pdf_rtl_leaves_other_papers_alone()
{
	pg_privacy_export_pdf('<p>a</p>');

	$dompdf = new \Dompdf\Dompdf();
	$metrics = $dompdf->getFontMetrics();

	pg_assert_same(false, pg_pdf_rtl_prepare($dompdf, '<p>Şişli Жук €</p>'), 'nothing to do');
	pg_assert_true($dompdf->getFontMetrics() === $metrics, 'the writer keeps its own metrics');
	pg_assert_same(array(), $dompdf->getCallbacks(), 'and nothing looks at its pages');
}

function test_pdf_rtl_marks_stand_on_their_letter()
{
	pg_assert_same(array(0.0, 0.0), pg_pdf_rtl_mark_shift(0x64E, 0xFEE4, 0.5, array(0x64E)), 'a letter of middle width: as the font draws it');

	$alef = pg_pdf_rtl_mark_shift(0x64E, 0x627, 0.28, array(0x64E));
	pg_assert_true(($alef[0] < 0) && ($alef[1] < 0), 'over an alef: to the left and higher');

	$double = pg_pdf_rtl_mark_shift(0x64E, 0xFEE4, 0.5, array(0x64E, 0x651));
	pg_assert_true($double[1] < 0, 'a vowel stands on the doubling sign, whichever is stored first');
	pg_assert_same(array(0.0, 0.0), pg_pdf_rtl_mark_shift(0x650, 0xFEE4, 0.5, array(0x650, 0x651)), 'one below the letter does not move for it');
}

function test_pdf_rtl_svg_label()
{
	pg_assert_same('<svg><title>x</title><text x="1">ab &amp; ' . "\u{05D2}\u{05D1}\u{05D0}" . '</text></svg>', pg_pdf_rtl_svg('<svg><title>x</title><text x="1">' . "\u{05D0}\u{05D1}\u{05D2}" . ' &amp; ab</text></svg>'), 'the text of a label');
	pg_assert_same('<svg><text>Ali &#39;</text></svg>', pg_pdf_rtl_svg('<svg><text>Ali &#39;</text></svg>'), 'any other label as it came');
}

/**
 * The helper lives on two calls of dompdf: it asks its metrics for every
 * width and font, and tells begin_page_render when a page is broken into lines
 * and not drawn yet. A later dompdf that no longer does either would let the
 * letters fall apart without an error, so it has to fail here.
 */
function test_pdf_rtl_dompdf_still_calls_the_helper()
{
	pg_privacy_export_pdf('<p>a</p>');

	foreach (array('getTextWidth', 'mapTextToFonts') as $method) {
		pg_assert_true(method_exists('\Dompdf\FontMetrics', $method), 'dompdf has FontMetrics::' . $method . '()');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/pdf_rtl_metrics.php');

	$cache = PG_FUNCTIONS_DIR . '/data/cache/dompdf';
	$dompdf = new \Dompdf\Dompdf(array('defaultFont' => 'DejaVu Sans', 'fontCache' => $cache, 'tempDir' => $cache, 'logOutputFile' => ''));
	$metrics = new class($dompdf->getCanvas(), $dompdf->getOptions()) extends pg_pdf_rtl_metrics {
		public $called = array();

		public function getTextWidth(string $text, $font, float $size, float $wordSpacing = 0.0, float $charSpacing = 0.0): float
		{
			$this->called['width'] = true;

			return parent::getTextWidth($text, $font, $size, $wordSpacing, $charSpacing);
		}

		public function mapTextToFonts(string $text, array $fontFamilies, string $subtype = 'normal', int $count = -1, bool $returnSubstring = false): array
		{
			$this->called['font'] = true;

			return parent::mapTextToFonts($text, $fontFamilies, $subtype, $count, $returnSubstring);
		}
	};
	$pages = 0;
	$dompdf->setFontMetrics($metrics);
	$dompdf->getCss()->setFontMetrics($metrics);
	$dompdf->setCallbacks(array(array('event' => 'begin_page_render', 'f' => function ($body, $canvas, $given) use (&$pages, $metrics) {
		$pages++;
		pg_assert_true($given === $metrics, 'the page is handed over with the helper\'s metrics');
	})));
	$dompdf->loadHtml('<meta charset="utf-8"><p>אבג</p><p style="page-break-before:always">דה</p>', 'UTF-8');
	$dompdf->render();

	pg_assert_same(array('font' => true, 'width' => true), array('font' => !empty($metrics->called['font']), 'width' => !empty($metrics->called['width'])), 'dompdf asks the metrics it is given');
	pg_assert_same(2, $pages, 'dompdf announces every page before it draws it');
}

/**
 * A new place that draws a PDF has to prepare its letters too.
 */
function test_pdf_rtl_every_writer_prepares_its_letters()
{
	$writers = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS), function ($file) {
		return !$file->isDir() || !in_array($file->getFilename(), array('dompdf', 'data', 'assets', 'phpmailer', 'stripe', 'iyzipay-php', 'boxpacker'), true);
	}));

	foreach ($files as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());
		$made = preg_match_all('/new \\\\?Dompdf\\\\Dompdf\(/', $source);

		if ($made) {
			$writers[] = $file->getFilename();
			pg_assert_same($made, substr_count($source, 'pg_pdf_rtl_prepare($dompdf, '), $file->getFilename());
		}
	}

	sort($writers);
	pg_assert_same(array('assistant_talk_design.php', 'document.php', 'privacy_export.php'), $writers, 'the writers known');
}

/**
 * A PDF without what differs between two runs: its times and its id.
 *
 * @param string $pdf
 * @return string
 */
function pdf_rtl_test_bytes($pdf)
{
	return preg_replace('~\(D:[^)]*\)|/ID ?\[.*?\]~s', '', (string) $pdf);
}

/**
 * Where a page's texts begin: text => x.
 *
 * @param string $pdf
 * @return array
 */
function pdf_rtl_test_places($pdf)
{
	return array_column(pdf_rtl_test_texts($pdf), 0, 2);
}

/**
 * A built-in template drawn with a few values.
 *
 * @param string $template file name without .html
 * @param string $language
 * @param string $name     the seller's
 * @return string HTML
 */
function pdf_rtl_test_paper($template, $language, $name)
{
	return erp_template_render(file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/templates/' . $template . '.html'), array(
		'language' => $language, 'paper' => 'A4', 'generated_at' => '24/12/2026', 'seller' => array('title' => $name),
		'account' => array('title' => 'Acme GmbH'), 'invoice' => array('title' => 'Invoice', 'full_number' => 'INV-1'),
		'lines' => array(array('no' => 1, 'description' => 'Chair', 'product_code' => 'SKU-7/A', 'quantity' => '2', 'total' => '9.00')),
	));
}

function test_pdf_rtl_paper_is_laid_out_from_right_to_left()
{
	$body = '<table style="width:100%"><tr><td>first</td><td>' . "\u{05D0}\u{05D1}" . '</td><td style="text-align:right">-$5.00</td></tr></table><p>Acme <b>Trading</b> GmbH</p><pre style="font-family:DejaVu Sans">code</pre>';
	$left = pdf_rtl_test_places(pg_privacy_export_pdf('<html lang="he"><meta charset="utf-8">' . $body));
	$right = pdf_rtl_test_places(pg_privacy_export_pdf('<html lang="he" data-pg-mirror="1"><meta charset="utf-8">' . $body));

	pg_assert_true(($left['first'] < $left["\u{05D1}\u{05D0}"]) && ($left["\u{05D1}\u{05D0}"] < $left['-$5.00']), 'without the mark the columns run from left to right');
	pg_assert_true(($right['first'] > $right["\u{05D1}\u{05D0}"]) && ($right["\u{05D1}\u{05D0}"] > $right['-$5.00']), 'with it from right to left');
	pg_assert_true(abs($right['-$5.00'] - $left['first']) < 0.1, 'a figure at the right edge goes to the left one, as it is written');

	$line = array_values(array_filter(array_keys($right), function ($text) {
		return (bool) preg_match('/Acme|Trading|GmbH/', $text);
	}));
	usort($line, function ($a, $b) use ($right) {
		return $right[$a] <=> $right[$b];
	});
	pg_assert_same('Acme Trading GmbH', implode('', $line), 'a Latin line keeps its order');
	pg_assert_true($right['Acme '] > 300, 'and stands at the right');
	pg_assert_same($left['code'], $right['code'], 'code keeps its side');
}

function test_pdf_rtl_every_built_in_paper_is_mirrored()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/erp/templates/*.html');
	pg_assert_true(count($files) >= 4, 'the templates are found');

	foreach ($files as $file) {
		$template = basename($file, '.html');

		foreach (array('ar', 'he', 'fa', 'ur') as $language) {
			pg_assert_contains('<html data-pg-mirror="1" lang="' . $language . '">', pdf_rtl_test_paper($template, $language, 'x'), $template . ' ' . $language);
		}

		$places = pdf_rtl_test_places(pg_privacy_export_pdf(erp_invoice_pdf_prepare_html(pdf_rtl_test_paper($template, 'he', "\u{05D0}\u{05D1}"))));
		pg_assert_true($places["\u{05D1}\u{05D0}"] > 400, $template . ': the seller stands at the right');
		pg_assert_true($places['Acme GmbH'] > 400, $template . ': a Latin name too, in its own order');
	}
}

function test_pdf_rtl_a_template_of_the_shop_keeps_its_places()
{
	$template = str_replace('18pt', '19pt', erp_invoice_default_template());
	pg_assert_true(strpos(erp_template_render($template, array('language' => 'ar')), 'data-pg-mirror') === false);
}

/**
 * A paper in any other language is what dompdf alone makes of it.
 */
function test_pdf_rtl_other_languages_stay_byte_for_byte()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/erp/templates/*.html') as $file) {
		$template = basename($file, '.html');

		foreach (array('en', 'tr', 'de') as $language) {
			$html = pdf_rtl_test_paper($template, $language, 'Şişli Ltd');
			pg_assert_contains('<html lang="' . $language . '">', $html, $template . ': the HTML carries no mark');
		}

		$html = erp_invoice_pdf_prepare_html($html);
		$cache = PG_FUNCTIONS_DIR . '/data/cache/dompdf';
		$drawn = pg_privacy_export_pdf($html);
		$dompdf = new \Dompdf\Dompdf(array('isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => PG_FUNCTIONS_DIR, 'fontCache' => $cache, 'tempDir' => $cache, 'logOutputFile' => ''));
		$dompdf->loadHtml($html, 'UTF-8');
		$dompdf->setPaper('A4', 'portrait');
		$dompdf->render();
		pg_assert_true(pdf_rtl_test_bytes($dompdf->output()) === pdf_rtl_test_bytes($drawn), $template . ': the same bytes');
	}
}

/**
 * What is not a text lands at the same distance from the other edge.
 */
function test_pdf_rtl_canvas_turns_places_round()
{
	pg_privacy_export_pdf('<p>a</p>');
	require_once(PG_FUNCTIONS_DIR . '/includes/pdf_rtl_canvas.php');

	$cache = PG_FUNCTIONS_DIR . '/data/cache/dompdf';
	$black = array(0, 0, 0, 'alpha' => 1.0);
	$width = 200;
	$calls = array(
		'line' => array(array(10, 5, 60, 9, $black, 1), array(190, 5, 140, 9, $black, 1)),
		'arc' => array(array(30, 20, 8, 8, 90, 135, $black, 1), array(170, 20, 8, 8, 45, 90, $black, 1)),
		'rectangle' => array(array(10, 5, 30, 9, $black, 1), array(160, 5, 30, 9, $black, 1)),
		'filled_rectangle' => array(array(10, 5, 30, 9, $black), array(160, 5, 30, 9, $black)),
		'clipping_rectangle' => array(array(10, 5, 30, 9), array(160, 5, 30, 9)),
		'clipping_roundrectangle' => array(array(10, 5, 30, 9, 1, 2, 3, 4), array(160, 5, 30, 9, 2, 1, 4, 3)),
		'clipping_polygon' => array(array(array(10, 5, 30, 9, 10, 9)), array(array(190, 5, 170, 9, 190, 9))),
		'polygon' => array(array(array(10, 5, 30, 9, 10, 9), $black, null, array(), true), array(array(190, 5, 170, 9, 190, 9), $black, null, array(), true)),
		'circle' => array(array(10, 5, 3, $black), array(190, 5, 3, $black)),
		'rotate' => array(array(15, 40, 50), array(-15, 160, 50)),
		'skew' => array(array(5, 6, 40, 50), array(-5, -6, 160, 50)),
		'scale' => array(array(2, 3, 40, 50), array(2, 3, 160, 50)),
		'translate' => array(array(7, 8), array(-7, 8)),
		'transform' => array(array(1, 0, 0, 1, 7, 8), array(1, 0, 0, 1, -7, 8)),
		'add_link' => array(array('https://example.com', 10, 5, 30, 9), array('https://example.com', 160, 5, 30, 9)),
	);

	foreach ($calls as $method => $pair) {
		$made = array();

		foreach (array('pg_pdf_rtl_canvas', '\Dompdf\Adapter\CPDF') as $number => $class) {
			$canvas = new $class(array(0, 0, $width, 100), 'portrait', new \Dompdf\Dompdf(array('fontCache' => $cache, 'tempDir' => $cache)));
			call_user_func_array(array($canvas, $method), $pair[$number]);
			$made[] = preg_replace('/-0(\.0+)?(?=\s)/', '0$1', pdf_rtl_test_bytes($canvas->output(array('compress' => 0))));
		}

		pg_assert_same($made[1], $made[0], $method);
	}
}

function test_pdf_rtl_a_picture_is_not_turned()
{
	$png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
	$pdf = pg_privacy_export_pdf('<html data-pg-mirror="1"><meta charset="utf-8"><style>@page{margin:0}body{margin:0}img{display:block;width:100pt;height:50pt;margin-left:20pt}</style><img src="' . $png . '"><p>' . "\u{05D0}" . '</p>');
	$found = '';
	preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

	foreach ($streams[1] as $stream) {
		$body = (string) @gzuncompress($stream);
		$found = preg_match('/([\d.-]+) ([\d.-]+) ([\d.-]+) ([\d.-]+) ([\d.-]+) [\d.-]+ cm\s+\/I\d+ Do/', $body, $match) ? $match : $found;
	}

	pg_assert_true(is_array($found), 'the picture is drawn');
	pg_assert_same(array(100.0, 0.0, 0.0, 50.0), array_map('floatval', array_slice($found, 1, 4)), 'upright and not mirrored');
	pg_assert_true(abs((float) $found[5] - (595.28 - 120)) < 0.1, 'at the other side');
}

function test_pdf_rtl_written_by_its_letters()
{
	pg_assert_true(pg_pdf_rtl_written("USB-C \u{0643}\u{0631}\u{0633}\u{064A} \u{0645}\u{0643}\u{062A}\u{0628}"), 'Arabic with a Latin word');
	pg_assert_true(!pg_pdf_rtl_written("A report about \u{05D0}\u{05D1}\u{05D2}"), 'English with a Hebrew name');
	pg_assert_true(!pg_pdf_rtl_written('12.50'), 'no letters');
}
