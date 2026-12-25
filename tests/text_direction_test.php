<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/text_direction.php: which pages say dir="rtl", the
 * Bootstrap file they load, and the numbers that would turn round between
 * right-to-left words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// What a page read from right to left links first in its <head>.
function _test_text_direction_sheet()
{
	return '<link rel="stylesheet" href="' . h(pg_rtl_sheet_url()) . '">';
}

const PG_TD_BOOTSTRAP = '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">';

function test_text_direction_languages()
{
	foreach (array('ar', 'he', 'fa', 'ur', 'ar-AE') as $code) {
		pg_assert_same(true, pg_tr_language_rtl($code), $code);
	}

	foreach (array('en', 'tr', 'de', 'pt-BR', '', 'xx') as $code) {
		pg_assert_same(false, pg_tr_language_rtl($code), $code);
	}
}

function test_text_direction_site_language_brings_dir()
{
	pg_assert_same('<html lang="ar" dir="rtl">', pg_tr_html_lang('<html lang="en">', 'ar'), 'a site in Arabic');
	pg_assert_same('<html class="h-100" lang="he" dir="rtl">', pg_tr_html_lang('<html class="h-100">', 'he'), 'no lang yet');
	pg_assert_same('<html lang="ar" dir="rtl">', pg_tr_html_lang('<html lang="ar">', 'ar'), 'written by hand');
	pg_assert_same('<html dir="ltr" lang="ar">', pg_tr_html_lang('<html dir="ltr" lang="en">', 'ar'), 'a direction the design names stays');
	pg_assert_same('<html lang="tr">', pg_tr_html_lang('<html lang="en">', 'tr'), 'left to right');
}

function test_text_direction_bootstrap_file()
{
	$rtl = str_replace('bootstrap.min.css', 'bootstrap.rtl.min.css', PG_TD_BOOTSTRAP);

	pg_assert_same('<html lang="ar" dir="rtl"><head>' . _test_text_direction_sheet() . $rtl . '</head>', pg_tr_rtl_page('<html lang="ar" dir="rtl"><head>' . PG_TD_BOOTSTRAP . '</head>'));

	$hashed = str_replace('>', ' integrity="sha384-abc" crossorigin="anonymous">', PG_TD_BOOTSTRAP);
	pg_assert_same('<html dir="rtl">' . str_replace('>', ' crossorigin="anonymous">', $rtl), pg_tr_rtl_page('<html dir="rtl">' . $hashed), 'the usual file\'s hash goes');

	$own = '<html dir="rtl">' . PG_TD_BOOTSTRAP . $rtl;
	pg_assert_same($own, pg_tr_rtl_page($own), 'a design with a right-to-left file of its own');

	$icons = '<html dir="rtl"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"><link rel="stylesheet" href="/bootstrap.min.css">';
	pg_assert_same($icons, pg_tr_rtl_page($icons), 'the icons and a file of the site stay');
}

function test_text_direction_left_to_right_page_is_untouched()
{
	$page = '<html lang="en"><head>' . PG_TD_BOOTSTRAP . '</head><body><p>-$5.00, +971 50 123 4567</p><input name="card_number"></body></html>';
	pg_assert_same($page, pg_tr_rtl_page($page));
}

function test_text_direction_numbers_keep_their_order()
{
	$m = "\u{200E}";

	foreach (array('+971 50 123 4567', '050 123 4567', '(04) 123 4567', '800 1234', '00971 4 123 4567', '-$36.50', '-AED 36.50', '-20%', '+5', "\u{2212}5.00", '-&#8378;5.00') as $value) {
		pg_assert_same($m . $value, pg_rtl_text_marks($value), $value);
		pg_assert_same('هاتف: ' . $m . $value . ' للطلب', pg_rtl_text_marks('هاتف: ' . $value . ' للطلب'), 'in a sentence: ' . $value);
	}

	foreach (array('24/12/2026 14:30', 'PGB-5001', '10 - 20', '2026-12-24', '$55.00 - $145.00', '1204', '01 02 03', '2025 2026', 'مقاس 7-14', '-د.إ 5.00', '0 12:30') as $value) {
		pg_assert_same($value, pg_rtl_text_marks($value), 'stays: ' . $value);
	}
}

function test_text_direction_only_texts_are_marked()
{
	$m = "\u{200E}";

	pg_assert_same(
		'<a href="tel:+971 50 123 4567" title="a > -5">' . $m . '+971 50 123 4567</a><script>var a = -5;</script><textarea>-5</textarea><input value="-5"><!-- -5 --><b>' . $m . '-5</b>',
		pg_rtl_html_marks('<a href="tel:+971 50 123 4567" title="a > -5">+971 50 123 4567</a><script>var a = -5;</script><textarea>-5</textarea><input value="-5"><!-- -5 --><b>-5</b>')
	);
}

function test_text_direction_card_fields()
{
	$page = pg_tr_rtl_page('<html dir="rtl"><head></head><body><input name="card_number"></body></html>');

	pg_assert_true(strpos($page, 'input[name="card_number"]') !== false, 'the rule is in the head');
	pg_assert_true(strpos(pg_tr_rtl_page('<html dir="rtl"><head></head><body></body></html>'), '<style>') === false, 'only where there is a card field');
	pg_assert_true(strpos(pg_tr_rtl_page('<html dir="rtl"><body><input type="number" name="quantity"></body></html>'), 'beforeinput') !== false, 'a number box takes Arabic digits');
	pg_assert_true(strpos(pg_tr_rtl_page('<html dir="rtl"><body><input type="text"></body></html>'), 'beforeinput') === false, 'no number box, no script');
}

function test_text_direction_mail_body()
{
	$m = "\u{200E}";

	pg_assert_same(
		'<html lang="ar" dir="rtl"><body dir="rtl" class="m"><p>' . $m . '-$5.00</p></body></html>',
		pg_tr_mail_html_lang('<html lang="en"><body class="m"><p>-$5.00</p></body></html>', 'ar')
	);
	pg_assert_same('<html lang="tr"><body><p>-$5.00</p></body></html>', pg_tr_mail_html_lang('<html lang="en"><body><p>-$5.00</p></body></html>', 'tr'));
	pg_assert_same('<html lang="en"><body></body></html>', pg_tr_mail_html_lang('<html lang="en"><body></body></html>', 'en'));
}

function test_text_direction_customer_text_in_a_panel_line()
{
	pg_assert_same('<bdi>برج 3B</bdi>', pg_rtl_isolate('برج 3B'));
	pg_assert_same('<bdi>רחוב הרצל 5A</bdi>', pg_rtl_isolate('רחוב הרצל 5A'));
	pg_assert_same('Müller &amp; Co', pg_rtl_isolate('Müller &amp; Co'), 'left-to-right text keeps its markup');

	$block = pg_order_view_address_block(array('first_name' => 'محمد', 'last_name' => 'الهاشمي', 'company' => 'Al-Hashimi', 'address_1' => 'برج 3B', 'city' => 'Dubai'));
	pg_assert_contains('<bdi>برج 3B</bdi><br>Dubai', $block);

	pg_assert_same('<p class="pg-record-head-meta">Online · <bdi>محمد</bdi> · 2 items</p>', pg_record_head_meta(array('Online', 'محمد', '2 items')));
}

function test_text_direction_arabic_digits_posted()
{
	pg_assert_same(
		array('phone' => '+971 50 123 4567', 'captcha_submitted_answer' => '9', 'quantity' => array(12 => '3'), 'price' => '1,234.50', 'date' => '24/12/2026'),
		pg_posted_digits(array('phone' => '+٩٧١ ٥٠ ١٢٣ ٤٥٦٧', 'captcha_submitted_answer' => '٩', 'quantity' => array(12 => '۳'), 'price' => '١٬٢٣٤٫٥٠', 'date' => '٢٤/١٢/٢٠٢٦')),
		'numbers'
	);

	$kept = array('message' => 'الطلب ١٠٠١', 'password' => '١٢٣٤٥٦', 'name' => 'محمد', 'plain' => '12', 'broken' => "\xD9", 'id' => 5, 'file' => null);
	pg_assert_same($kept, pg_posted_digits($kept), 'a text with words, a password and everything else stay');
}

// The page's own stylesheet comes first, so whatever the design says about an
// element comes after it.
function test_text_direction_sheet_is_linked()
{
	$page = pg_tr_rtl_page('<html dir="rtl"><head class="x"><title>a</title></head><body></body></html>');

	pg_assert_contains('<head class="x">' . _test_text_direction_sheet() . '<title>', $page, 'first in the head');
	pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/assets/css/pg_rtl.css'), 'the file is there');
	pg_assert_contains('/assets/css/pg_rtl.css?v=', pg_rtl_sheet_url());

	$page = '<html lang="en"><head></head><body><label>Name *</label><i class="bi bi-arrow-right"></i></body></html>';
	pg_assert_same($page, pg_tr_rtl_page($page), 'left to right: nothing');
	pg_assert_same($page, pg_tr_rtl_mail($page), 'left to right, an e-mail: nothing');
}

// An e-mail can load no file of the site: the rule is in its own <style>,
// with the selectors a mail program reads.
function test_text_direction_mail_carries_the_text_rule()
{
	$mail = pg_tr_mail_html_lang('<html lang="en"><head></head><body></body></html>', 'ar');

	pg_assert_contains('<head><style>label,', $mail);
	pg_assert_contains('.alert,', $mail);
	pg_assert_contains('{unicode-bidi:plaintext}html,body{text-align:right}</style>', $mail);
	pg_assert_false(strpos($mail, 'pg_rtl.css'), 'no file of the site');
	pg_assert_same(0, preg_match('~[:#\[>*]~', strstr(pg_rtl_mail_css(), '{', true)), 'plain selectors alone');
}

// The software's texts keep plain words and no direction character: the page
// decides, not the text.
function test_text_direction_texts_stay_plain()
{
	pg_assert_same(0, preg_match('~[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]~u', lang('Fields marked with * are required.')));

	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_rtl.css');
	foreach (array('label', 'legend', 'th', 'button', '.btn', '.alert', '.form-text', '.invalid-feedback', '.pg-sw-empty', '.software_captcha_label', '.pg-cc p', '#pg-chat-site div') as $selector) {
		pg_assert_true((bool) preg_match('~^' . preg_quote($selector, '~') . ',$~m', strstr($css, 'unicode-bidi: plaintext', true)), 'a text container: ' . $selector);
	}
}

// Which icons are mirrored is said twice, in the stylesheet and in the
// designer, which offers its tick under those alone. Both are held against
// the names of the icon font.
function test_text_direction_sideways_icons()
{
	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_rtl.css');
	preg_match_all('~^\.(bi-[a-z0-9-]+)::before~m', $css, $listed);
	preg_match_all('~^\.(bi-[a-z0-9-]+)::before~m', file_get_contents(PG_FUNCTIONS_DIR . '/assets/fonts/bootstrap-icons/bootstrap-icons.css'), $font);
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(1, preg_match('~var _SD_ICON_SIDEWAYS = /(\^bi-[^\n]+\$)/;~', $source, $pattern), 'the designer has its list');

	$sideways = array_values(preg_grep('~' . $pattern[1] . '~', array_unique($font[1])));
	sort($sideways);
	$in_css = $listed[1];
	sort($in_css);
	pg_assert_same($in_css, $sideways, 'the two lists are one');

	// Every arrow, chevron and caret of the font that names a side.
	foreach (preg_grep('~^bi-(arrow|box-arrow|chevron|caret)-.*(left|right)~', array_unique($font[1])) as $name) {
		pg_assert_same(!in_array($name, array('bi-arrow-left-right'), true), in_array($name, $in_css, true), $name);
	}

	foreach (array('bi-reply', 'bi-forward-fill', 'bi-indent', 'bi-unindent', 'bi-box-arrow-in-right', 'bi-send') as $name) {
		pg_assert_true(in_array($name, $in_css, true), $name . ' is mirrored');
	}

	foreach (array('bi-play-fill', 'bi-skip-forward', 'bi-fast-forward', 'bi-clock', 'bi-arrow-clockwise', 'bi-facebook', 'bi-telephone', 'bi-telephone-forward', 'bi-check', 'bi-send-check', 'bi-1-circle', 'bi-type', 'bi-arrow-up', 'bi-chevron-down', 'bi-sign-turn-left', 'bi-text-left') as $name) {
		pg_assert_false(in_array($name, $in_css, true), $name . ' stays');
	}

	// An icon turned by its own rule, or kept, is not turned here.
	pg_assert_contains(".pgl-nav,\n.pg-proto-nav,\n.pg-flip-rtl,\n.pg-no-flip-rtl {\n    --pg-icon-turn: 1;", str_replace("\r\n", "\n", $css));
}

// The tick "Keep as drawn on right-to-left pages" in the designer.
function test_text_direction_icon_tick()
{
	$source = str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$from = strpos($source, '    var _SD_ICON_SIDEWAYS');
	$code = substr($source, $from, strpos($source, '    // The options section for such an element: the icon') - $from);
	$file = tempnam(sys_get_temp_dir(), 'pg');
	file_put_contents($file, 'function esc(s) { return s; } function _sdT(s) { return s; } function row(l, c) { return l + c; } function swAttr(a, on) { return a + (on ? " checked" : ""); }' . "\n" . $code . '
		console.log(JSON.stringify([
			_sdIconKeepClass("ms-2 pg-flip-rtl", true), _sdIconKeepClass("ms-2 pg-no-flip-rtl", false),
			_sdIconKeepClass("", true), _sdIconKeepClass("pg-flip-rtl", false),
			_sdIconKeepRow({ props: {} }, "bi-star"),
			/ checked/.test(_sdIconKeepRow({ props: { cssClass: "a pg-no-flip-rtl" } }, "bi-arrow-right")),
			/ checked/.test(_sdIconKeepRow({ props: {} }, "bi-arrow-right"))
		]));');
	$out = json_decode((string) shell_exec('node ' . escapeshellarg($file)), true);
	unlink($file);

	pg_assert_same(array('ms-2 pg-no-flip-rtl', 'ms-2', 'pg-no-flip-rtl', 'pg-flip-rtl', '', true, false), $out);
	pg_assert_same(2, substr_count($source, ') + _sdIconKeepRow(n, '), 'an icon, and an element drawn as one');
	pg_assert_contains('_sdConsoleHookScript() + _sdRtlSheet() +', $source, 'the canvas');
	pg_assert_contains('_baseTag + _sdRtlSheet())', $source, 'the preview');
}

// The full screen picture viewer goes the way the page reads; on a page read
// from left to right its script stays as it was.
function test_text_direction_picture_viewer_option()
{
	pg_assert_same('', pg_fancybox_rtl_option('en'));
	pg_assert_same('', pg_fancybox_rtl_option('tr'));
	pg_assert_same('Carousel:{rtl:true},', pg_fancybox_rtl_option('ar'));
	pg_assert_same('Carousel:{rtl:true},', pg_fancybox_rtl_option('he'));
	pg_assert_contains("'var opts={' . pg_fancybox_rtl_option(pg_tr_mail_language()) . 'Hash:false,", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php'));
}
