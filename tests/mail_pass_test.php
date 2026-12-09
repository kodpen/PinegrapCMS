<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mail pass (includes/fn/mail_pass.php): what it takes out of
 * a designed e-mail body (stylesheet links, the page's CSS, scripts), the
 * var() fallbacks written as values, the one head style put in, the
 * design's own footer noticed and the size Gmail clips at.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function mail_pass_test_render()
{
	return "<!DOCTYPE html>\n<html lang=\"tr\"><head><meta charset=\"utf-8\">\n"
		. "<link rel=\"stylesheet\" href=\"https://fonts.example/css\">\n"
		. "<link rel=\"stylesheet\" href=\"/pinegrap/assets/lib/bootstrap/bootstrap.min.css\">\n"
		. "<style id=\"pg-page-css\">\n.card { color: red }\n</style>\n"
		. "<script>window.x = 1;</script>\n"
		. "</head><body class=\"page\">"
		. "<div class=\"pg-mail-frame\" style=\"max-width:600px;background:var(--bs-body-bg,#ffffff)\">"
		. "<a style=\"background:var(--bs-primary, #0d6efd);color:var(--pg-on, var(--bs-white, #fff))\" href=\"https://shop.example\">Shop</a>"
		. "<p style=\"color:var(--no-fallback)\">Hi ^^first_name^^</p>"
		. "</div></body></html>";
}

function test_mail_pass_takes_out_what_only_weighs()
{
	$out = pg_mail_pass(mail_pass_test_render());

	foreach (array('<link', 'fonts.example', 'bootstrap.min.css', 'pg-page-css', '.card', '<script', 'window.x') as $needle) {
		pg_assert_true(strpos($out['html'], $needle) === false, 'left out: ' . $needle);
	}

	pg_assert_contains('<html lang="tr">', $out['html'], 'the language stays');
	pg_assert_contains('Hi ^^first_name^^', $out['html'], 'merge fields stay');
	pg_assert_contains('href="https://shop.example"', $out['html'], 'links stay');
}

function test_mail_pass_writes_var_fallbacks()
{
	$out = pg_mail_pass(mail_pass_test_render());

	pg_assert_contains('background:#ffffff', $out['html'], 'a fallback becomes the value');
	pg_assert_contains('background:#0d6efd;color:#fff', $out['html'], 'nested fallbacks, the innermost first');
	pg_assert_contains('color:var(--no-fallback)', $out['html'], 'a var() without a fallback stays');
	pg_assert_same('rgba(0, 0, 0, .5) solid', pg_mail_pass_var_fallbacks('var(--line, rgba(0, 0, 0, .5)) solid'), 'a fallback with a function');
}

function test_mail_pass_puts_one_head_style_in()
{
	$out = pg_mail_pass(mail_pass_test_render());

	pg_assert_same(1, substr_count($out['html'], '<style>'), 'one style element');
	pg_assert_contains(pg_mail_pass_head_style() . '</head>', $out['html'], 'at the end of the head');
	pg_assert_contains('@media (max-width: 620px)', pg_mail_pass_head_style(), 'the phone rule');

	$bare = pg_mail_pass('<body><p>Hi</p></body>');
	pg_assert_contains('<head>' . pg_mail_pass_head_style() . '</head><body>', $bare['html'], 'a head is made before the body');

	$fragment = pg_mail_pass('<p>Hi</p>');
	pg_assert_true(strpos($fragment['html'], '<!DOCTYPE html><html><head><meta charset="utf-8">') === 0, 'a fragment becomes a document');
	pg_assert_contains('<body><p>Hi</p></body></html>', $fragment['html'], 'with the fragment as its body');
}

function test_mail_pass_notices_the_designs_footer()
{
	$without = pg_mail_pass(mail_pass_test_render());
	$with = pg_mail_pass(str_replace('</div></body>', '<div data-pg-mail-footer class="foot">Address</div></div></body>', mail_pass_test_render()));
	$valued = pg_mail_pass('<div data-pg-mail-footer="1">Address</div>');

	pg_assert_false($without['has_footer'], 'no footer block, the campaign adds its own');
	pg_assert_true($with['has_footer'], 'a footer block is noticed');
	pg_assert_true($valued['has_footer'], 'with a value too');
	pg_assert_false(pg_mail_pass('<p>data-pg-mail-footer</p>')['has_footer'], 'the words in the text are no block');
}

function test_mail_pass_size()
{
	$small = pg_mail_pass(mail_pass_test_render());
	$large = pg_mail_pass('<p>' . str_repeat('x', pg_mail_pass_clip_bytes()) . '</p>');

	pg_assert_same(strlen($small['html']), $small['bytes'], 'bytes is the length');
	pg_assert_false($small['clipped'], 'a small body is not clipped');
	pg_assert_true($large['clipped'], 'over 102 KB Gmail clips');
}

function test_mail_pass_writes_the_sites_colours()
{
	$vars = array('--bs-primary' => '#047857', '--pg-on-primary' => '#ffffff', '--no-fallback' => '#111111');
	$out = pg_mail_pass(mail_pass_test_render(), $vars);

	pg_assert_contains('background:#047857;color:#fff', $out['html'], 'a named colour wins over its fallback');
	pg_assert_contains('background:#ffffff', $out['html'], 'a colour not given keeps its fallback');
	pg_assert_contains('color:#111111', $out['html'], 'a var() without a fallback takes a given value');
	pg_assert_same('#ffffff', pg_mail_pass_var_fallbacks('var(--pg-on-primary, #000)', array('--pg-on-primary' => '#ffffff')), 'the value, not the fallback');
	pg_assert_same('#0d6efd', pg_mail_pass_var_fallbacks('var(--bs-primary,#0d6efd)', array('--bs-primary' => 'red;x:y')), 'a value that is no colour is never written');
	pg_assert_same('#047857', pg_mail_pass_var_fallbacks('var(--a, var(--bs-primary, #0d6efd))', array('--bs-primary' => '#047857')), 'inside a nested var() too');
}

function test_mail_pass_leaves_var_in_text_alone()
{
	$html = '<body><p style="color:var(--bs-primary, #0d6efd)">Write color: var(--brand, #333) in your sheet.</p>'
		. '<pre>a { color: var(--x, red); }</pre></body>';
	$out = pg_mail_pass($html, array('--brand' => '#047857'));

	pg_assert_contains('style="color:#0d6efd"', $out['html'], 'a style is written');
	pg_assert_contains('Write color: var(--brand, #333) in your sheet.', $out['html'], 'the words of a paragraph stay');
	pg_assert_contains('<pre>a { color: var(--x, red); }</pre>', $out['html'], 'a code sample stays');
	pg_assert_contains('title="a &gt; b" style="color:#111"', pg_mail_pass('<p title="a &gt; b" style="color:var(--c, #111)">x</p>')['html'], 'an escaped sign in another attribute');
}

function test_mail_pass_keeps_blank_lines_of_a_code_block()
{
	$out = pg_mail_pass("<body>\n\n<p>a</p>\n\n<pre>line 1\n\nline 3</pre>\n</body>");

	pg_assert_contains("<pre>line 1\n\nline 3</pre>", $out['html'], 'a code block keeps its blank line');
	pg_assert_false(strpos($out['html'], "</p>\n\n") !== false, 'blank lines between tags go');
}

function test_mail_pass_footer_only_from_an_attribute()
{
	pg_assert_false(pg_mail_pass('<p>Mark a block with data-pg-mail-footer to keep it.</p>')['has_footer'], 'the words in a sentence are no block');
	pg_assert_false(pg_mail_pass('<img alt="the data-pg-mail-footer block" src="x.png">')['has_footer'], 'nor in an attribute value');
	pg_assert_true(pg_mail_pass('<div class="f" data-pg-mail-footer>Address</div>')['has_footer'], 'an attribute without a value');
	pg_assert_true(pg_mail_pass('<div title="a > b" data-pg-mail-footer="">Address</div>')['has_footer'], 'after a value with a sign');
}

function test_mail_pass_leaves_var_in_links_and_text_attributes()
{
	$out = pg_mail_pass('<body><a href="https://shop.example/?q=var(--a, b)" title="Use var(--brand, red)" style="color:var(--c, #111)">x</a>'
		. '<img alt="var(--x, y) explained" src="x.png"><svg><path fill="var(--bs-primary, #0d6efd)" d=""></path></svg></body>', array('--brand' => '#047857'));

	pg_assert_contains('href="https://shop.example/?q=var(--a, b)"', $out['html'], 'a link keeps its address');
	pg_assert_contains('title="Use var(--brand, red)"', $out['html'], 'a title keeps its words');
	pg_assert_contains('alt="var(--x, y) explained"', $out['html'], 'an alt text keeps its words');
	pg_assert_contains('style="color:#111"', $out['html'], 'a style is written');
	pg_assert_contains('fill="#0d6efd"', $out['html'], 'a presentation attribute is written');
	pg_assert_contains('<p data-x=\'var(--a, b)\' style=color:#222>', pg_mail_pass('<p data-x=\'var(--a, b)\' style=color:var(--c,#222)>t</p>')['html'], 'single-quoted and unquoted values');
}

function test_mail_pass_commented_out_footer_is_no_footer()
{
	$html = '<body><p>Hi</p><!-- <div data-pg-mail-footer><a href="#pgmail-unsubscribe">Unsubscribe</a></div> --></body>';
	$out = pg_mail_pass($html);

	pg_assert_false($out['has_footer'], 'a footer in a comment is not drawn, the campaign footer must stay');
	pg_assert_true(strpos($out['html'], 'pgmail-unsubscribe') === false, 'the comment is taken out with its link');

	$mso = pg_mail_pass('<body><!--[if mso]><table><tr><td><![endif]--><p>x</p><!--[if mso]></td></tr></table><![endif]--><!--[if !mso]><!--><b>y</b><!--<![endif]--></body>');
	pg_assert_contains('<!--[if mso]><table><tr><td><![endif]-->', $mso['html'], 'an Outlook conditional comment stays');
	pg_assert_contains('<!--[if !mso]><!--><b>y</b><!--<![endif]-->', $mso['html'], 'a revealed conditional comment stays');
}

function test_mail_pass_head_without_its_end_tag()
{
	$out = pg_mail_pass('<html><head><title>T</title><body><p>x</p></body></html>');

	pg_assert_same(1, substr_count(strtolower($out['html']), '<head'), 'one head');
	pg_assert_contains('<head>' . pg_mail_pass_head_style() . '<title>T</title>', $out['html'], 'the style at the start of the head');

	$no_body = pg_mail_pass('<html lang="tr"><p>x</p></html>');
	pg_assert_same(1, substr_count($no_body['html'], '<html'), 'one html element');
	pg_assert_contains('<html lang="tr"><head><meta charset="utf-8">' . pg_mail_pass_head_style() . '</head><p>x</p></html>', $no_body['html'], 'a head made after the html tag');
}

function test_mail_pass_twice_is_the_same()
{
	$vars = array('--bs-primary' => '#047857');
	$once = pg_mail_pass(mail_pass_test_render() . '<!-- note -->', $vars);
	$twice = pg_mail_pass($once['html'], $vars);

	pg_assert_same($once['html'], $twice['html'], 'a second pass changes nothing');
	pg_assert_same($once['has_footer'], $twice['has_footer'], 'nor the footer answer');
}
