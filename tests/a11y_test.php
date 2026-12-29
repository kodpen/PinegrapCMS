<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the accessibility checks in includes/fn/a11y.php: each rule over
 * small pieces of markup, the document-only rules on output that is not a
 * page, and the finding shape pg_a11y_check_html() stores in seo_issue.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');
require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A whole page that passes every document rule, around $body.
function a11y_test_page($body)
{
	return '<!DOCTYPE html><html lang="tr"><head><title>Sayfa</title></head><body><main>' . $body . '</main></body></html>';
}

// The codes found in a piece of markup.
function a11y_test_codes($html)
{
	return array_keys(pg_a11y_check_html($html));
}

function test_a11y_clean_page_has_no_findings()
{
	$html = a11y_test_page('<h1>Başlık</h1><h2>Alt</h2><p>Metin <a href="/iletisim">İletişim sayfası</a></p>'
		. '<img src="a.jpg" alt="Kırmızı kapı"><img src="b.jpg" alt="">'
		. '<label for="ad">Ad</label><input id="ad" name="ad"><button>Gönder</button>');

	pg_assert_same(array(), pg_a11y_check_html($html));
}

function test_a11y_every_rule_has_a_function_and_a_known_level()
{
	foreach (pg_a11y_rules() as $code => $rule) {
		pg_assert_same('a11y_', substr($code, 0, 5), $code);
		pg_assert_true(strlen($code) <= 48, $code . ' fits seo_issue.code');
		pg_assert_true(function_exists('pg_a11y_rule_' . substr($code, 5)), $code);
		pg_assert_true(in_array($rule['level'], array('A', 'AA'), true), $code);
		pg_assert_true(in_array($rule['severity'], array('error', 'warning', 'notice'), true), $code);
	}
}

function test_a11y_document_rules()
{
	$codes = a11y_test_codes('<html><head></head><body><p>x</p></body></html>');

	pg_assert_true(in_array('a11y_page_title', $codes, true), 'no title');
	pg_assert_true(in_array('a11y_html_lang', $codes, true), 'no lang');
	pg_assert_true(in_array('a11y_main_missing', $codes, true), 'no main');

	$findings = pg_a11y_check_html('<html lang="turkce dili"><head><title>T</title></head><body><div role="main">x</div></body></html>');
	pg_assert_same(array('a11y_html_lang'), array_keys($findings), 'a lang that is no language tag');
	pg_assert_same('turkce dili', $findings['a11y_html_lang']['detail']);

	pg_assert_same(array(), a11y_test_codes('<html lang="pt-BR"><head><title>T</title></head><body><main>x</main></body></html>'), 'region subtag');
}

// A fragment, or JSON carrying markup, is not a page: no title, lang or main asked.
function test_a11y_document_rules_skip_output_that_is_no_page()
{
	pg_assert_same(array(), a11y_test_codes('<p>Parça</p>'));
	pg_assert_same(array(), a11y_test_codes('{"html":"<b>kalın</b>"}'));
	pg_assert_same(array(), a11y_test_codes('{"ok":true}'));
	pg_assert_same(array('a11y_img_alt'), a11y_test_codes('<div><img src="x.png"></div>'), 'the other rules still run');
}

function test_a11y_heading_order()
{
	$findings = pg_a11y_check_html(a11y_test_page('<h1>A</h1><h2>B</h2><h4>Çok derin</h4><h2>C</h2><h3>D</h3>'));

	pg_assert_same(1, $findings['a11y_heading_order']['occurrences']);
	pg_assert_same('h2 → h4: Çok derin', $findings['a11y_heading_order']['detail']);

	pg_assert_same(array('a11y_heading_order'), a11y_test_codes(a11y_test_page('<h2>B</h2><h3>C</h3><h1>A</h1><h3>yeni bölüm</h3>')), 'h1 then h3 skips');
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h2>B</h2><h3>C</h3><h4>D</h4><h2>E</h2>')), 'going back up is fine');
	pg_assert_same(array('a11y_heading_order'), a11y_test_codes(a11y_test_page('<h1>A</h1><div role="heading" aria-level="3">B</div>')), 'aria level');
}

function test_a11y_img_alt()
{
	$findings = pg_a11y_check_html(a11y_test_page('<img src="/files/kapi.jpg"><img src="b.jpg" alt=""><img src="c.jpg" role="presentation">'
		. '<img src="d.jpg" aria-hidden="true"><input type="image" src="git.png" alt=""><map><area href="/a"></map>'));

	pg_assert_same(3, $findings['a11y_img_alt']['occurrences'], 'img without alt, image button with empty alt, area');
	pg_assert_same('/files/kapi.jpg', $findings['a11y_img_alt']['detail']);
}

function test_a11y_form_label()
{
	$html = a11y_test_page('<label for="e">E-posta</label><input id="e" name="email">'
		. '<label>Telefon <input name="tel"></label>'
		. '<input name="ara" aria-label="Ara"><input type="hidden" name="t"><input type="submit">'
		. '<input name="soyad" placeholder="Soyadınız"><select name="il"></select>');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(2, $findings['a11y_form_label']['occurrences'], 'a placeholder is no label');
	pg_assert_same('soyad', $findings['a11y_form_label']['detail']);
}

// A select or textarea takes no name from its content: the option texts and
// the default text are values, not a label.
function test_a11y_form_label_ignores_control_content()
{
	$html = a11y_test_page('<select name="il"><option>İstanbul</option><option>Ankara</option></select>'
		. '<textarea name="not">Varsayılan metin</textarea>'
		. '<select name="ilce" aria-label="İlçe"><option>Kadıköy</option></select>');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(2, isset($findings['a11y_form_label']) ? $findings['a11y_form_label']['occurrences'] : 0, 'option text and default text are no label');
	pg_assert_same('il', isset($findings['a11y_form_label']) ? $findings['a11y_form_label']['detail'] : '');
}

function test_a11y_idref_broken()
{
	$findings = pg_a11y_check_html(a11y_test_page('<label for="yok">Ad</label><input id="ad" aria-label="Ad" aria-describedby="ipucu gone"><p id="ipucu">İpucu</p>'));

	pg_assert_same(2, $findings['a11y_idref_broken']['occurrences']);
	pg_assert_same('for="yok"', $findings['a11y_idref_broken']['detail']);
}

function test_a11y_error_association()
{
	$html = a11y_test_page('<label for="a">A</label><input id="a" name="a" aria-invalid="true" aria-describedby="a-err"><span id="a-err">Zorunlu alan</span>'
		. '<label for="b">B</label><input id="b" name="b" aria-invalid="true">'
		. '<label for="c">C</label><input id="c" name="c" aria-invalid="false">');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(1, $findings['a11y_error_association']['occurrences']);
	pg_assert_same('b', $findings['a11y_error_association']['detail']);
}

function test_a11y_link_name_and_generic_text()
{
	$html = a11y_test_page('<a href="/sepet"><i class="bi bi-cart"></i></a><a href="/x"><img src="l.png" alt="Ana sayfa"></a>'
		. '<a href="/y" aria-label="Instagram hesabımız"><svg></svg></a><a href="/z">Devamını oku…</a><a href="/w" aria-label="Kargo koşulları">Tıklayın</a>');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(1, $findings['a11y_link_name']['occurrences']);
	pg_assert_same('/sepet', $findings['a11y_link_name']['detail']);
	pg_assert_same(1, $findings['a11y_link_generic']['occurrences'], 'a label that says where wins over the text');
	pg_assert_same('devamını oku', $findings['a11y_link_generic']['detail']);
}

function test_a11y_link_generic_text_in_turkish_capitals()
{
	// mb_strtolower() folds I to i and İ to i plus a combining dot, so the
	// capitals of tıkla, incele and devamını oku never met the word list.
	$html = a11y_test_page('<a href="/a">TIKLAYIN</a><a href="/b">İNCELE</a><a href="/c">DEVAMINI OKU</a><a href="/d">CLICK HERE</a>');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(4, isset($findings['a11y_link_generic']) ? $findings['a11y_link_generic']['occurrences'] : 0);
}

function test_a11y_button_name()
{
	$html = a11y_test_page('<button class="btn btn-close"></button><button aria-label="Kapat"><i class="bi bi-x"></i></button>'
		. '<button><svg><title>Ara</title></svg></button><input type="button" value="Tamam"><input type="button"><div role="button">Aç</div>');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(2, $findings['a11y_button_name']['occurrences']);
	pg_assert_same('button.btn.btn-close', $findings['a11y_button_name']['detail']);
}

function test_a11y_frame_title()
{
	$findings = pg_a11y_check_html(a11y_test_page('<iframe src="https://www.youtube.com/embed/x">Video</iframe><iframe src="/m" title="Harita"></iframe>'));

	pg_assert_same(1, $findings['a11y_frame_title']['occurrences']);
	pg_assert_same('https://www.youtube.com/embed/x', $findings['a11y_frame_title']['detail']);
}

function test_a11y_media_autoplay()
{
	$findings = pg_a11y_check_html(a11y_test_page('<video autoplay muted src="a.mp4"></video><video autoplay><source src="b.mp4"></video><audio autoplay src="c.mp3"></audio><audio src="d.mp3"></audio>'));

	pg_assert_same(2, $findings['a11y_media_autoplay']['occurrences']);
	pg_assert_same('b.mp4', $findings['a11y_media_autoplay']['detail']);
}

function test_a11y_contrast_from_inline_styles()
{
	$html = a11y_test_page('<p style="color:#777;background-color:#fff">Soluk</p>'
		. '<div style="background:#ffffff"><span style="color: #767676">Yeterli</span></div>'
		. '<p style="color:#949494;background-color:#fff;font-size:24px">Büyük yazı</p>'
		. '<p style="color:#949494;background-color:#fff;font-size:18px;font-weight:700">Kalın ama küçük</p>'
		. '<p style="color:#777">Arka planı bilinmiyor</p>'
		. '<p style="color:#777;background:url(a.jpg) #fff">Resim üstünde</p>'
		. '<p style="color:rgba(0,0,0,.4);background-color:#fff">Saydam</p>'
		. '<p style="color:rgb(255, 255, 255);background-color:white">Görünmez</p>');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(3, $findings['a11y_contrast']['occurrences']);
	pg_assert_same('4.47:1 #777777 / #ffffff', $findings['a11y_contrast']['detail']);
}

function test_a11y_target_size()
{
	$html = a11y_test_page('<a href="/a" aria-label="A" style="display:inline-block;width:16px;height:16px"></a>'
		. '<button aria-label="B" style="width:24px;height:24px"></button><a href="/c" style="width:2rem;height:10px">C</a>');
	$findings = pg_a11y_check_html($html);

	pg_assert_same(1, $findings['a11y_target_size']['occurrences']);
	pg_assert_same('16×16', $findings['a11y_target_size']['detail']);
}

// Markup hidden from everyone is not reported.
function test_a11y_hidden_markup_is_left_out()
{
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<div hidden><img src="a.png"><a href="/x"></a></div><div style="display: none"><button></button></div>')));
}

// A name is what a screen reader reads: text it never reads (aria-hidden,
// hidden, display: none) names nothing, as the designer's Accessibility
// view counts it.
function test_a11y_names_leave_out_text_that_is_not_read()
{
	$findings = pg_a11y_check_html(a11y_test_page('<button class="btn-close"><span aria-hidden="true">×</span></button>'
		. '<button><img src="s.png" alt="Gönder" aria-hidden="true"></button><a href="/x"><span hidden>Git</span></a>'
		. '<a href="/y"><span style="display:none">Y</span></a><a href="/z"><i class="bi bi-cart" aria-hidden="true"></i> Sepet</a>'
		. '<button aria-label="Kapat"><span aria-hidden="true">×</span></button>'));

	pg_assert_same(2, isset($findings['a11y_button_name']) ? $findings['a11y_button_name']['occurrences'] : 0, 'a button whose only text is not read has no name');
	pg_assert_same(2, isset($findings['a11y_link_name']) ? $findings['a11y_link_name']['occurrences'] : 0, 'a link whose only text is hidden has no name');
}

// What the job stores: one row per code with the first example.
function test_a11y_finding_shape()
{
	$findings = pg_a11y_check_html(a11y_test_page('<img src="a.png"><img src="b.png">'));

	pg_assert_same(array('code' => 'a11y_img_alt', 'severity' => 'error', 'occurrences' => 2, 'detail' => 'a.png'), $findings['a11y_img_alt']);
}

// Every check has a sentence and its criterion a name, for the screen and the PDF.
function test_a11y_every_rule_has_a_label_and_a_named_criterion()
{
	$criteria = pg_a11y_criteria();

	foreach (pg_a11y_rules() as $code => $rule) {
		pg_assert_true(pg_a11y_issue_label($code) !== $code, $code . ' label');
		pg_assert_true(isset($criteria[$rule['criterion']]), $code . ' criterion ' . $rule['criterion']);
	}
}

// The PDF's document: charset first, a row per check, found ones counted, the
// rest passed, findings listed with their text escaped.
function test_a11y_report_html()
{
	$html = pg_a11y_report_html(
		array('a11y_img_alt' => array('pages' => 2, 'occurrences' => 5)),
		array(array('page_id' => 3, 'page_name' => 'urunler', 'code' => 'a11y_img_alt', 'severity' => 'error', 'occurrences' => 4, 'detail' => '<b>x.png</b>')),
		12, 1761600000, 'ornek.com');

	pg_assert_same(0, strpos($html, '<!DOCTYPE html><html><head><meta charset="utf-8">'));
	pg_assert_same(count(pg_a11y_rules()) + 3, substr_count($html, '<tr>'), 'a row per check, two header rows and one finding');
	pg_assert_same(count(pg_a11y_rules()) - 1, substr_count($html, 'class="ok"'));
	pg_assert_same(1, substr_count($html, 'class="fail"'));
	pg_assert_true(strpos($html, 'ornek.com') !== false);
	pg_assert_true(strpos($html, '&lt;b&gt;x.png&lt;/b&gt;') !== false, 'detail escaped');
	pg_assert_same(1, substr_count(pg_a11y_report_html(array(), array(), 0, 0, 'x'), '<table>'), 'no findings table without findings');
}

function test_a11y_result_state_unchecked_before_a_full_pass()
{
	pg_assert_same('unchecked', pg_a11y_result_state(null, 0));
	pg_assert_same('ok', pg_a11y_result_state(null, 1761600000));
	pg_assert_same('found', pg_a11y_result_state(array('pages' => 1, 'occurrences' => 2), 0));
}

function test_a11y_report_pdf_never_reads_compliant_before_a_full_pass()
{
	$html = pg_a11y_report_html(array(), array(), 3, 0, 'example.com');

	pg_assert_same(count(pg_a11y_rules()), substr_count($html, 'class="muted">' . h(lang('Not checked yet'))));
	pg_assert_same(0, substr_count($html, 'class="ok"'));
}

// What the editor measured on the canvas: only the browser-only rules, counted
// per code, the first label as the example, marked with the save's time.
function test_a11y_measured_findings()
{
	$findings = pg_a11y_measured_findings(array(
		array('rule' => 'low_contrast', 'label' => 'Low text contrast 3,1:1: "Sepet"'),
		array('rule' => 'low_contrast', 'label' => 'Low text contrast 2,0:1: "Ara"'),
		array('rule' => 'target_size', 'label' => 'Small target 12×12px'),
		array('rule' => 'redundant_entry', 'label' => 'not measured by the browser'),
		array('rule' => 'img_alt', 'label' => 'a server check'),
		'not a finding',
		array('label' => 'no rule'),
	), 1761600000);

	pg_assert_same(array('a11y_contrast', 'a11y_target_size'), array_keys($findings));
	pg_assert_same(array(
		'code'        => 'a11y_contrast',
		'severity'    => 'warning',
		'occurrences' => 2,
		'source'      => 'editor:1761600000',
		'detail'      => 'Low text contrast 3,1:1: "Sepet"',
	), $findings['a11y_contrast']);
	pg_assert_same(1, $findings['a11y_target_size']['occurrences']);
	pg_assert_same(250, mb_strlen(pg_a11y_measured_findings(array(array('rule' => 'target_size', 'label' => str_repeat('ü', 300))), 1)['a11y_target_size']['detail']));
	pg_assert_same(array(), pg_a11y_measured_findings(null, 1));
	pg_assert_same(array(), pg_a11y_measured_findings('[]', 1));
}

// The source tells an editor measurement from a server finding, and when it was kept.
function test_a11y_measured_time_and_note()
{
	pg_assert_same(1761600000, pg_a11y_measured_time(pg_a11y_measured_source(1761600000)));
	pg_assert_same(0, pg_a11y_measured_time(''));
	pg_assert_same(0, pg_a11y_measured_time('document'));
	pg_assert_same(0, pg_a11y_measured_time('editor:x'));
	pg_assert_same('', pg_a11y_measured_note(''));
	pg_assert_true(strpos(pg_a11y_measured_note('editor:1761600000'), date('Y-m-d ' . pg_time_format_code(), 1761600000)) !== false);
}

// The PDF says where a finding measured in the editor came from.
function test_a11y_report_html_names_editor_measurements()
{
	$html = pg_a11y_report_html(
		array('a11y_contrast' => array('pages' => 1, 'occurrences' => 1)),
		array(array('page_id' => 3, 'page_name' => 'urunler', 'code' => 'a11y_contrast', 'severity' => 'warning', 'occurrences' => 1, 'detail' => 'x', 'source' => 'editor:1761600000')),
		1, 1761600000, 'ornek.com');

	pg_assert_true(strpos($html, h(pg_a11y_measured_note('editor:1761600000'))) !== false);
}

function test_a11y_rules_by_criterion_orders_the_checklist()
{
	$rules = array(
		'a11y_title'    => array('criterion' => '2.4.2'),
		'a11y_lang'     => array('criterion' => '3.1.1'),
		'a11y_headings' => array('criterion' => '1.3.1'),
		'a11y_img_alt'  => array('criterion' => '1.1.1'),
		'a11y_labels'   => array('criterion' => '1.3.1'),
		'a11y_target'   => array('criterion' => '2.5.8'),
		'a11y_contrast' => array('criterion' => '1.4.3'),
		'a11y_links'    => array('criterion' => '2.4.11'),
	);

	pg_assert_same(
		array('a11y_img_alt', 'a11y_headings', 'a11y_labels', 'a11y_contrast', 'a11y_title', 'a11y_links', 'a11y_target', 'a11y_lang'),
		array_keys(pg_a11y_rules_by_criterion($rules)),
		'criterion number order, a criterion\'s checks together in registry order'
	);

	$registry = pg_a11y_rules_by_criterion(pg_a11y_rules());
	pg_assert_same(count(pg_a11y_rules()), count($registry), 'every registered check is kept');
}

function test_a11y_pass_record_counts_the_pages_checked()
{
	pg_assert_same(array('checked' => 29, 'failed' => 2, 'pages' => 31), pg_a11y_pass_record('{"checked":29,"failed":2}', 31), 'the last full pass');
	pg_assert_same(array('checked' => 31, 'failed' => 0, 'pages' => 31), pg_a11y_pass_record('', 31), 'no record yet: the scope');
	pg_assert_same(array('checked' => 31, 'failed' => 0, 'pages' => 31), pg_a11y_pass_record('{"checked":40,"failed":0}', 31), 'never more than the scope');

	pg_assert_same('31 published pages checked', pg_a11y_pages_checked_text(31, 31));
	pg_assert_same('29 of 31 published pages checked', pg_a11y_pages_checked_text(29, 31));
}

function test_a11y_run_notice_names_the_pages_not_rendered()
{
	pg_assert_same('Every published page has been checked (29 in this run).', pg_a11y_run_notice(array('checked' => 29, 'failed' => 0, 'done' => true)));
	pg_assert_same('The check reached the last page: 29 pages were checked in this run, 2 could not be rendered.', pg_a11y_run_notice(array('checked' => 29, 'failed' => 2, 'done' => true)));
	pg_assert_same('12 pages were checked. Click again to continue with the rest.', pg_a11y_run_notice(array('checked' => 12, 'failed' => 0, 'done' => false)));
	pg_assert_same('12 pages were checked, 1 could not be rendered. Click again to continue with the rest.', pg_a11y_run_notice(array('checked' => 12, 'failed' => 1, 'done' => false)));
}

function test_a11y_rows_cut_note()
{
	pg_assert_same('', pg_a11y_rows_cut_note(1000, 1000), 'nothing left out');
	pg_assert_same('The first 1000 of 2300 findings are shown. Choose a check to narrow the list.', pg_a11y_rows_cut_note(1000, 2300));
}

function test_a11y_report_html_pages_rows_and_check_heading()
{
	$html = pg_a11y_report_html(array(), array(), 31, 0, 'example.com', 29, 2300);

	pg_assert_contains('29 of 31 published pages checked', $html, 'the pages the last pass checked');
	pg_assert_contains('>Automatic check</th>', $html, 'the column names the check, not the verb');
	pg_assert_false(strpos($html, 'Choose a check'), 'no cut note without findings shown');
}

function test_a11y_report_html_keeps_long_names_in_their_column()
{
	// An automatic table layout let a long page name or image address push
	// the findings table past the page edge, cutting off its last columns.
	$html = pg_a11y_report_html(array(), array(), 1, time(), 'example.com');

	pg_assert_contains('table-layout:fixed', $html, 'fixed table layout');
	pg_assert_contains('word-wrap:break-word', $html, 'long words break');
}

function test_a11y_popup_template_headings_keep_their_own_order()
{
	// A designed pop-up is printed in a <template> after the page; its
	// headings start an outline of their own, not the page's next level.
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><h2>B</h2><template id="pg-popup-1"><div><h4>Pop</h4></div></template>'
		. '<template id="pg-popup-2"><h2>Pop</h2><h3>Sub</h3></template>')));
	// The page's order is still read across a pop-up between its headings.
	pg_assert_same(array('a11y_heading_order'), a11y_test_codes(a11y_test_page('<h2>A</h2><template><h3>Pop</h3></template><h4>B</h4>')));
	// A skip inside the pop-up is still one.
	pg_assert_same(array('a11y_heading_order'), a11y_test_codes(a11y_test_page('<h1>A</h1><template><h2>Pop</h2><h4>Sub</h4></template>')));
}

function test_a11y_noscript_fallback_is_not_read()
{
	// With scripts on, a browser shows nothing of <noscript>: a tracking
	// pixel or a fallback button there is in nobody's way.
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><noscript><img src="https://px.example/t.gif" height="1" width="1"><button></button></noscript>')));
}

function test_a11y_contrast_reads_rem_sizes()
{
	// 1.5rem is 24px: large text, measured against 3:1.
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><p style="background:#fff;color:#888;font-size:1.5rem">Big</p>')));
	pg_assert_same(array('a11y_contrast'), a11y_test_codes(a11y_test_page('<h1>A</h1><p style="background:#fff;color:#888;font-size:1rem">Small</p>')));
}

function test_a11y_target_size_reads_min_sizes()
{
	// A min-width or min-height larger than the size wins in the browser.
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><a href="/x" style="width:16px;height:16px;min-width:44px;min-height:44px">x</a>')));
	pg_assert_same(array('a11y_target_size'), a11y_test_codes(a11y_test_page('<h1>A</h1><a href="/x" style="width:16px;height:16px;min-width:44px">x</a>')));
}

function test_a11y_page_scope_sql()
{
	pg_assert_same('(seo_issue.entity_id IN (3,7))', pg_a11y_page_scope_sql('seo_issue.entity_id', array(7, 3, '3', 0, -2)));
	pg_assert_same('(1 = 0)', pg_a11y_page_scope_sql('entity_id', array()), 'no page covered: nothing to show');
}

// Muted audio makes no sound, as muted video does not: nothing to drown out.
function test_a11y_media_autoplay_leaves_muted_audio()
{
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><audio autoplay muted src="c.mp3"></audio>')));
}

// An inline svg's <title> names the icon, not the page.
function test_a11y_page_title_ignores_svg_titles()
{
	$html = '<!DOCTYPE html><html lang="tr"><head></head><body><main><h1>A</h1>'
		. '<svg role="img"><title>Sepet</title></svg></main></body></html>';

	pg_assert_true(in_array('a11y_page_title', a11y_test_codes($html), true), 'an svg title is no page title');
}

// A label with no text names nothing, whether it points at the field or
// wraps it; the field's own options are no label text.
function test_a11y_form_label_needs_label_text()
{
	$findings = pg_a11y_check_html(a11y_test_page('<h1>A</h1><label for="e"></label><input id="e" name="email">'
		. '<label><input name="tel"></label><label><select name="il"><option>İstanbul</option></select></label>'
		. '<label for="ara"><img src="b.png" alt="Ara"></label><input id="ara" name="ara">'));

	pg_assert_same(3, isset($findings['a11y_form_label']) ? $findings['a11y_form_label']['occurrences'] : 0);
	pg_assert_same('email', isset($findings['a11y_form_label']) ? $findings['a11y_form_label']['detail'] : '');
}

// The size and weight that make text large may be written on an ancestor
// above the element that carries the colours.
function test_a11y_contrast_reads_size_above_the_colours()
{
	// #949494 on white is 3.03:1: enough for large text only.
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><div style="font-size:24px"><p style="color:#949494;background:#fff">Büyük</p></div>')));
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><div style="font-size:19px;font-weight:bold"><p style="color:#949494;background:#fff">Kalın</p></div>')));
}

// A background image between the text and the colour it would be measured
// against leaves no single colour under the text.
function test_a11y_contrast_skips_text_over_a_background_image()
{
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><div style="background:#fff"><div style="background-image:url(a.jpg)"><p style="color:#eee">Resim üstünde</p></div></div>')));
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><p style="color:#eee;background-color:#fff;background-image:url(a.jpg)">Resim üstünde</p>')));
	// background-image: none hides nothing.
	pg_assert_same(array('a11y_contrast'), a11y_test_codes(a11y_test_page('<h1>A</h1><p style="color:#eee;background-color:#fff;background-image:none">Soluk</p>')));
}

// A link or button takes its colour from the style sheets, not from an
// ancestor's inline colour: only a colour written on it or inside it counts.
function test_a11y_contrast_links_do_not_inherit_inline_colour()
{
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h1>A</h1><div style="color:#eee;background:#fff"><a href="/x">İletişim sayfası</a><button>Düğme</button></div>')));
	pg_assert_same(array('a11y_contrast'), a11y_test_codes(a11y_test_page('<h1>A</h1><div style="background:#fff"><a href="/x" style="color:#eee">İletişim sayfası</a></div>')));
	pg_assert_same(array('a11y_contrast'), a11y_test_codes(a11y_test_page('<h1>A</h1><div style="background:#fff"><a href="/x"><span style="color:#eee">İletişim sayfası</span></a></div>')));
}

// The dashboard's Accessibility issues tile counts the pages the report
// covers, as the report does.
function test_a11y_figure_sql_keeps_to_covered_pages()
{
	$sql = pg_a11y_figure_sql(array(4, 9));

	pg_assert_true(strpos($sql, '(entity_id IN (4,9))') !== false, $sql);
	pg_assert_true(strpos($sql, "LEFT(code, 5) = 'a11y_'") !== false, $sql);
	pg_assert_true(strpos(pg_a11y_figure_sql(array()), '(1 = 0)') !== false, 'no page covered: nothing counted');
}

// A heading element given another role (presentation, tab) is no heading to
// a screen reader, and its level skips nothing.
function test_a11y_heading_order_leaves_headings_with_another_role()
{
	pg_assert_same(array(), a11y_test_codes(a11y_test_page('<h2>A</h2><h4 role="presentation">B</h4><h5 role="tab">C</h5><h3>D</h3>')));
	pg_assert_same(array('a11y_heading_order'), a11y_test_codes(a11y_test_page('<h2>A</h2><h4 role="presentation">B</h4><h4>C</h4>')));
}

/**
 * pg_a11y_run() as a process of its own over pages 5, 6 and 7, where the
 * page a test names ends the process, as a page with "exit" in its code does.
 *
 * @param string $state_path the pass's cursor file
 * @param int    $ends_on    the page that ends it, 0 for none
 * @return array checked page ids, log lines
 */
function a11y_test_run_process($state_path, $ends_on)
{
	$code = '<?php define("PG_FUNCTIONS_DIR", ' . var_export(sys_get_temp_dir(), true) . ');'
		. 'function pg_seo_structure_schema_ready() { return true; }'
		. 'function pg_a11y_state_path() { return ' . var_export($state_path, true) . '; }'
		. 'function pg_a11y_pages() { return array(5 => array("page_name" => "five"), 6 => array("page_name" => "six"), 7 => array("page_name" => "seven")); }'
		. 'function pg_a11y_check_page($id, $row) { if ($id === ' . (int) $ends_on . ') { exit; } echo "page ", $id, "\n"; return true; }'
		. 'function lang($text) { return str_replace("{var:1}", implode("", (array) $text["vars"]), $text["string"]); }'
		. 'function log_activity($text) { echo "log ", $text, "\n"; }'
		. 'function db($sql) { exit; }'
		. pg_test_function_source('pg_a11y_run')
		. ' pg_a11y_run(60);';
	$file = tempnam(sys_get_temp_dir(), 'a11y');
	file_put_contents($file, $code);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file), $lines);
	unlink($file);

	return $lines;
}

function test_a11y_run_goes_past_a_page_that_ends_the_process()
{
	$path = tempnam(sys_get_temp_dir(), 'a11y');

	pg_assert_same(array(), a11y_test_run_process($path, 5), 'page 5 ends the run');

	$state = json_decode((string) file_get_contents($path), true);
	pg_assert_same(array(5, 0, 1), array($state['after'] ?? null, $state['checked'] ?? null, $state['failed'] ?? null), 'its place is kept, the page counted as one that could not be rendered');

	$lines = a11y_test_run_process($path, 5);
	pg_assert_same(3, count($lines));
	pg_assert_contains('five', $lines[0] ?? '', 'the page is named in the log');
	pg_assert_same(array('page 6', 'page 7'), array_slice($lines, 1));

	$state = json_decode((string) file_get_contents($path), true);
	pg_assert_same(array(7, 2, 1), array($state['after'], $state['checked'], $state['failed']));
	pg_assert_false(isset($state['page']), 'no page is being rendered any more');

	unlink($path);
}
