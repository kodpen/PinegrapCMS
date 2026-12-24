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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_merge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_rtl.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');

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
