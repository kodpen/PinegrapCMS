<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the ranks of a cleaned SVG's style rules
 * (pg_svg_sanitize_selectors()): element < class < id as in the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once dirname(__DIR__) . '/pinegrap/includes/fn/svg_sanitize.php';
require_once dirname(__DIR__) . '/pinegrap/includes/fn/image_editor.php';
require_once dirname(__DIR__) . '/pinegrap/includes/fn/image_draw.php';

function svg_rank_doc($css, $body, $root = '')
{
	return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"' . $root . '><style>' . $css . '</style>' . $body . '</svg>';
}

// The rules of a cleaned drawing, the file's prefix written as "~" and the
// root's id as "R".
function svg_rank_rules($svg)
{
	preg_match('#<svg [^>]*?\bid="([^"]+)"#', $svg, $m);
	$text = str_replace('#' . $m[1], '#R', $svg);
	preg_match('#<style>(.*?)</style>#s', $text, $sheet);

	return explode("\n", html_entity_decode(preg_replace('/pgsvg-[0-9a-f]{10}-/', '~', $sheet[1])));
}

// The issue's drawing: the class rule stands under the root as the element
// rule does, and bare for what a <use> draws.
function test_svg_rank_class_above_element()
{
	$out = pg_svg_sanitize(svg_rank_doc('text{fill:#111111;font-size:10px}.big{font-size:20px;fill:#cc0000}', '<text class="big" x="10" y="50">Word</text>'));

	pg_assert_same(array('#R text{fill: #111111; font-size: 10px}', '.~big{font-size: 20px; fill: #cc0000}', '#R .~big{font-size: 20px; fill: #cc0000}'), svg_rank_rules($out), 'both forms of the class rule');
	pg_assert_same($out, pg_svg_sanitize($out), 'cleaned once stays the same');
}

// Every rule is raised by the root's id once; one under the root's own id
// names it twice, one on the root alone is not raised.
function test_svg_rank_every_kind()
{
	$out = pg_svg_sanitize(svg_rank_doc('g text{fill:red} text.big{fill:blue} .a .b{fill:lime} #x{fill:navy} .a text{fill:teal} #logo text{fill:gold} #logo .a{fill:pink} #logo{fill:gray} .a, text{fill:tan}',
		'<g class="a"><text id="x" class="big b">W</text></g>', ' id="logo"'));

	pg_assert_same(array(
		'#R g text{fill: red}',
		'text.~big{fill: blue}', '#R text.~big{fill: blue}',
		'.~a .~b{fill: lime}', '#R .~a .~b{fill: lime}',
		'#~x{fill: navy}', '#R #~x{fill: navy}',
		'#R .~a text{fill: teal}',
		'#R#R text{fill: gold}',
		'#R#R .~a{fill: pink}',
		'#R{fill: gray}',
		'.~a{fill: tan}', '#R .~a, #R text{fill: tan}'), svg_rank_rules($out), 'one rank more for each');
	pg_assert_same($out, pg_svg_sanitize($out), 'cleaned once stays the same');
}

// A class the root carries: the rule under it is written on the root too,
// where "under the root" would match nothing.
function test_svg_rank_class_of_the_root()
{
	$out = pg_svg_sanitize(svg_rank_doc('.dark .big{fill:red} .dark text{fill:blue} .big text{fill:lime}', '<text class="big">W</text>', ' class="dark wide"'));

	pg_assert_same(array(
		'.~dark .~big{fill: red}', '#R .~dark .~big, #R.~dark .~big{fill: red}',
		'#R .~dark text, #R.~dark text{fill: blue}',
		'#R .~big text{fill: lime}'), svg_rank_rules($out), 'the root as the first compound');
	pg_assert_same($out, pg_svg_sanitize($out), 'cleaned once stays the same');
}

// A file cleaned before gets the second form of its class rules when it is
// cleaned again; so does one whose classes had no prefix yet.
function test_svg_rank_old_file_mended()
{
	$old = '<svg xmlns="http://www.w3.org/2000/svg" id="pgsvg-0123456789"><style>#pgsvg-0123456789 text{fill: red}' . "\n" . '.pgsvg-0123456789-big{fill: blue}</style><text class="pgsvg-0123456789-big">W</text></svg>';
	$out = pg_svg_sanitize($old);

	pg_assert_same(array('#R text{fill: red}', '.~big{fill: blue}', '#R .~big{fill: blue}'), svg_rank_rules($out), 'the class rule stands above again');
	pg_assert_contains('class="pgsvg-0123456789-big"', $out, 'the names stay');
	pg_assert_same($out, pg_svg_sanitize($out), 'then it stays the same');

	$older = pg_svg_sanitize(str_replace(array('.pgsvg-0123456789-big', '"pgsvg-0123456789-big"'), array('#pgsvg-0123456789 .big', '"big"'), $old));
	pg_assert_same(array('#R text{fill: red}', '.~big{fill: blue}', '#R .~big{fill: blue}'), svg_rank_rules($older), 'a class without a prefix is read as the source\'s');
}

// The canvas keeps every rule of a cleaned sheet, its root id renamed by the
// import, and a save of that drawing keeps the ranks and adds nothing.
function test_svg_rank_canvas_keeps_the_rules()
{
	$out = pg_svg_sanitize(svg_rank_doc('text{fill:red} .big{fill:blue} #logo text{fill:lime}', '<text class="big">W</text>', ' id="logo"'));
	preg_match('#<svg [^>]*?\bid="([^"]+)"#', $out, $m);
	preg_match('#<style>(.*?)</style>#s', $out, $sheet);
	$css = str_replace('#' . $m[1], '#i1-' . $m[1], $sheet[1]);

	pg_assert_same($css, pg_image_editor_svg_sheet($css, array('i1-' . $m[1])), 'the canvas takes them all');

	$saved = pg_svg_sanitize('<svg xmlns="http://www.w3.org/2000/svg" id="i1-' . $m[1] . '"><style>' . $css . '</style><text class="W">W</text></svg>');
	pg_assert_same(svg_rank_rules($out), svg_rank_rules($saved), 'the same rules after a save');
	pg_assert_same(true, pg_image_draw_svg_plain(str_replace('text', 'rect', $out), 100), 'the server drawing takes them');
}

// Whatever a rule names, each selector starts at the drawing's root or names
// only prefixed ids and classes: none reaches the page.
function test_svg_rank_reaches_nothing_outside()
{
	$out = pg_svg_sanitize(svg_rank_doc('div{fill:red} .btn{fill:red} .btn div{fill:red} #content{fill:red} #logo#content p{fill:red} .btn#logo a{fill:red} #logo #logo .btn{fill:red}, body > .btn{fill:red}',
		'<text class="btn">W</text>', ' id="logo" class="btn"'));

	foreach (svg_rank_rules($out) as $rule) {
		foreach (explode(', ', substr($rule, 0, strpos($rule, '{'))) as $selector) {
			pg_assert_true((bool) preg_match('/^(?:[.#][\w~-]+)*#R(?![\w-])/', $selector) || !preg_match('/(?:^| )(?![^ ]*[.#]~)[^ >]/', $selector), 'stays inside: ' . $selector);
		}
	}
}
