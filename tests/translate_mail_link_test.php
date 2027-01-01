<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a translated text with an e-mail link
 * (includes/translate/mail_links.php): the page carries the link as a script,
 * which tore the paragraph apart, so its translation was not found.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

// The pattern and the replacement get_page_content.php protects a page with,
// read from its source so the two cannot part.
function translate_mail_link_page($html)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_true((bool) preg_match("~preg_match_all\\('(/<.*?mailto:.*?/is)', \\\$content, \\\$email_links~", $source, $m), 'the page protects its mail links');
	pg_assert_contains('\'<script>software.output_email_link(\\\'\' . base64_encode(str_rot13($email_link[0])) . \'\\\')</script><noscript>\' . lang(\'You may enable JavaScript to see this email address.\') . \'</noscript>\'', $source, 'the replacement');

	preg_match_all(stripslashes($m[1]) === $m[1] ? $m[1] : str_replace("\\'", "'", $m[1]), $html, $links, PREG_SET_ORDER);

	foreach ($links as $link) {
		$html = str_replace($link[0], '<script>software.output_email_link(\'' . base64_encode(str_rot13($link[0])) . '\')</script><noscript>' . lang('You may enable JavaScript to see this email address.') . '</noscript>', $html);
	}

	return $html;
}

// What a visitor's browser makes of the page.
function translate_mail_link_seen($html)
{
	return preg_replace_callback('~<script>software\.output_email_link\(\'([^\']*)\'\)</script><noscript>[^<]*</noscript>~', function ($m) {
		return str_rot13(base64_decode($m[1]));
	}, $html);
}

// The database pass of the page with a store that holds $words translated in
// every text extraction cuts out of $html.
function translate_mail_link_pass($html, $words)
{
	$table = array();

	foreach (pg_tr_html_text_segments($html) as $segment) {
		$table[$segment[0]] = strtr($segment[0], $words);
	}

	$lookup = function ($value, $formats) use ($table) {
		foreach ($formats as $format) {
			$normalized = pg_tr_normalize($value, $format);

			if (isset($table[$normalized]) && ($table[$normalized] !== $normalized)) {
				return array($table[$normalized], $format);
			}
		}

		return null;
	};

	return function ($content) use ($lookup) {
		$out = '';

		// As pg_tr_render_db_pass() cuts a page at its scripts.
		foreach (preg_split('~(<script\b[^>]*>.*?</script>)~is', $content, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
			$out .= ($i % 2) ? $part : pg_tr_render_db_words($part, $lookup);
		}

		return $out;
	};
}

function translate_mail_link_in($language, $html, $words, $protected = true)
{
	return pg_tr_hold_language($language, function () use ($html, $words, $protected) {
		return pg_tr_mail_links_pass($protected ? translate_mail_link_page($html) : $html, translate_mail_link_pass($html, $words), $protected);
	});
}

function test_translate_mail_link_paragraph_is_translated_and_protected()
{
	$cases = array(
		'English to German'  => array('de', '<p>Write to <a href="mailto:info@example.com">info@example.com</a> today.</p>', array('Write to' => 'Schreiben Sie heute an', ' today.' => '.'), '<p>Schreiben Sie heute an <a href="mailto:info@example.com">info@example.com</a>.</p>'),
		'English to Turkish' => array('tr', '<p>Questions? <a class="link" href="mailto:info@example.com">Write to us</a></p>', array('Questions?' => 'Sorunuz mu var?', 'Write to us' => 'Bize yazın'), '<p>Sorunuz mu var? <a class="link" href="mailto:info@example.com">Bize yazın</a></p>'),
		'Turkish to English' => array('en', '<p>Sorularınız için <a href="mailto:bilgi@example.com">bize yazın</a>.</p>', array('Sorularınız için' => 'For questions', 'bize yazın' => 'write to us'), '<p>For questions <a href="mailto:bilgi@example.com">write to us</a>.</p>'),
		'an address of the translator\'s own' => array('de', '<p>Write to <a href="mailto:info@example.com">info@example.com</a></p>', array('Write to' => 'Schreiben Sie an', 'info@' => 'verkauf@'), '<p>Schreiben Sie an <a href="mailto:verkauf@example.com">verkauf@example.com</a></p>'),
		'a subject'          => array('de', '<p>Please <a href="mailto:info@example.com?subject=Offer&amp;body=Hello">ask</a> us</p>', array('Please' => 'Bitte', 'ask' => 'fragen', ' us' => ' Sie uns'), '<p>Bitte <a href="mailto:info@example.com?subject=Offer&amp;body=Hello">fragen</a> Sie uns</p>'),
		'two addresses'      => array('de', '<p>Write to <a href="mailto:a@example.com">Anna</a> or <a href="mailto:b@example.com,c@example.com">Ben</a></p>', array('Write to' => 'Schreiben Sie an', ' or ' => ' oder '), '<p>Schreiben Sie an <a href="mailto:a@example.com">Anna</a> oder <a href="mailto:b@example.com,c@example.com">Ben</a></p>'),
		'an address twice'   => array('tr', '<p>Mail <a href="mailto:a@example.com">a@example.com</a> or again <a href="mailto:a@example.com">a@example.com</a></p>', array('Mail' => 'Yazın:', ' or again ' => ' ya da yine '), '<p>Yazın: <a href="mailto:a@example.com">a@example.com</a> ya da yine <a href="mailto:a@example.com">a@example.com</a></p>'),
		'a list item'        => array('de', '<ul><li>Mail <a href="mailto:a@example.com">us</a></li><li>Call</li></ul>', array('Mail' => 'Schreiben Sie', 'us' => 'uns', 'Call' => 'Anrufen'), '<ul><li>Schreiben Sie <a href="mailto:a@example.com">uns</a></li><li>Anrufen</li></ul>'),
	);

	foreach ($cases as $name => $case) {
		$out = translate_mail_link_in($case[0], $case[1], $case[2]);

		pg_assert_same($case[3], translate_mail_link_seen($out), $name);
		pg_assert_true(stripos($out, 'mailto:') === false, $name . ': no plain link');
		pg_assert_true(strpos($out, '@') === false, $name . ': no plain address');
	}
}

function test_translate_mail_link_around_a_picture()
{
	$html = '<p>Write to us: <a href="mailto:a@example.com"><img src="/mail.png" alt="Mail"></a> any time</p>';
	$out = translate_mail_link_in('de', $html, array('Write to us:' => 'Schreiben Sie uns:', ' any time' => ' jederzeit', 'any time' => 'jederzeit'));

	pg_assert_same('<p>Schreiben Sie uns: <a href="mailto:a@example.com"><img src="/mail.png" alt="Mail"></a> jederzeit</p>', translate_mail_link_seen($out));
	pg_assert_true(strpos($out, '@') === false, 'no plain address');
}

// The translator added an address to a text that has none.
function test_translate_mail_link_only_in_the_translation()
{
	$out = translate_mail_link_in('de', '<p>Our <b>German</b> desk</p>', array('Our <b>German</b> desk' => 'Unser Team: <a href="mailto:de@example.com">de@example.com</a>'));

	pg_assert_same('<p>Unser Team: <a href="mailto:de@example.com">de@example.com</a></p>', translate_mail_link_seen($out));
	pg_assert_true(strpos($out, '@') === false, 'no plain address');
}

function test_translate_mail_link_noscript_speaks_the_language()
{
	$html = '<p>Mail <a href="mailto:a@example.com">us</a></p>';

	foreach (array('de' => 'Aktivieren Sie JavaScript', 'tr' => 'JavaScript\'i etkinleştirmelisiniz', 'en' => 'You may enable JavaScript', 'nl' => 'You may enable JavaScript') as $language => $sentence) {
		pg_assert_contains($sentence, translate_mail_link_in($language, $html, array('Mail' => 'X')), $language);
	}
}

// A page the pass changes nothing on is the page that came in.
function test_translate_mail_link_untouched_page_is_the_same()
{
	$same = function ($content) {
		return $content;
	};
	$html = '<p>Mail <a href="mailto:ö@example.com">Ünal</a> <A HREF=\'mailto:b@example.com\'>b</A></p><script>var a = "<b>";</script>';
	$page = translate_mail_link_page($html);

	pg_assert_same($page, pg_tr_mail_links_pass($page, $same, true));
	pg_assert_same($page, pg_tr_mail_links_pass($page, $same, false), 'protected links are protected again whatever the setting');

	// A link added after the page was protected stays as it was printed.
	$late = $page . '<aside><a href="mailto:chat@example.com">Chat</a></aside>';
	pg_assert_same($late, pg_tr_mail_links_pass($late, $same, true));

	// A page drawn before the script lost its id is opened and protected anew.
	$before = str_replace('<script>software.output', '<script id="software_email_link_script">software.output', $page);
	pg_assert_same(2, substr_count($before, ' id="'), 'both links of the old page');
	pg_assert_same($page, pg_tr_mail_links_pass($before, $same, true));

	// The same link protected in one place is never opened there.
	$both = $page . '<a href="mailto:ö@example.com">Ünal</a>';
	pg_assert_true(strpos(pg_tr_mail_links_pass($both, $same, true), 'mailto:ö') === false);

	// A script of the same name with something else in it is left alone.
	$other = '<script>software.output_email_link(\'' . base64_encode(str_rot13('<b>x</b>')) . '\')</script><noscript>x</noscript>';
	pg_assert_same($other, pg_tr_mail_links_pass($other, $same, true));
}

// A site that does not protect its addresses, and the page editor.
function test_translate_mail_link_unprotected_page_stays_plain()
{
	$out = translate_mail_link_in('de', '<p>Write to <a href="mailto:info@example.com">us</a></p>', array('Write to' => 'Schreiben Sie an', 'us' => 'uns'), false);

	pg_assert_same('<p>Schreiben Sie an <a href="mailto:info@example.com">uns</a></p>', $out);
}

// The language pass of a page goes through it, before anything else reads
// the content.
function test_translate_mail_link_pass_is_used_by_the_page()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/translate/render.php');
	$start = strpos($source, 'pg_tr_mail_links_pass($content, function ($content)');

	pg_assert_true($start !== false, 'the pass is wrapped');
	pg_assert_true(strpos($source, 'pg_tr_render_db_texts($content)', $start) !== false, 'the texts are drawn inside it');
}
