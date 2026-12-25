<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_svg_sanitize() (includes/fn/svg_sanitize.php): hostile SVG
 * samples lose their scripts, event handlers, foreign content, external
 * references and entity tricks; plain drawing markup comes through.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Wraps $body in an svg root.
function svg_sanitize_doc($body, $attributes = '')
{
	return '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 100 100"' . $attributes . '>' . $body . '</svg>';
}

// Every hostile string that must not survive a sanitize.
function svg_sanitize_assert_clean($out, $label)
{
	$lower = strtolower($out);

	foreach (array('<script', 'onload', 'onclick', 'onerror', 'onbegin', 'javascript:', 'foreignobject', 'evil.example', 'x.htc', '@import', 'expression(', '<iframe', '<!entity', '<!doctype', '<a ', '<set', '<animate', 'data:text', 'data:image/svg') as $bad) {
		pg_assert_false(strpos($lower, $bad) !== false, $label . ': no ' . $bad);
	}
}

// Plain drawing markup keeps its elements, attributes and texts.
function test_svg_sanitize_keeps_drawing()
{
	$in = svg_sanitize_doc(
		'<defs><linearGradient id="g1" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ff0000"/><stop offset="1" stop-color="#0000ff" stop-opacity="0.5"/></linearGradient></defs>'
		. '<g transform="translate(10 10)" opacity="0.8"><rect x="0" y="0" width="20" height="10" rx="2" fill="url(#g1)" stroke="#000" stroke-width="2"/>'
		. '<circle cx="5" cy="5" r="4" style="fill: #00ff00; stroke-dasharray: 2 2"/><path d="M0 0L10 10Z" fill-rule="evenodd"/>'
		. '<text x="1" y="20" font-family="Inter, sans-serif" font-size="12">Merhaba &amp; <tspan font-weight="700">dünya</tspan></text>'
		. '<image x="0" y="0" width="1" height="1" href="data:image/png;base64,iVBORw0KGgo="/><use xlink:href="#g1"/></g>');
	$out = pg_svg_sanitize($in);

	pg_assert_contains('<linearGradient id="g1"', $out, 'a gradient stays');
	pg_assert_contains('fill="url(#g1)"', $out, 'a fill by id stays');
	pg_assert_contains('style="fill: #00ff00; stroke-dasharray: 2 2"', $out, 'a plain style stays');
	pg_assert_contains('Merhaba &amp; <tspan font-weight="700">dünya</tspan>', $out, 'texts stay, escaped');
	pg_assert_contains('font-family="Inter, sans-serif"', $out, 'a font by name');
	pg_assert_contains('href="data:image/png;base64,iVBORw0KGgo="', $out, 'an embedded picture stays');
	pg_assert_contains('xlink:href="#g1"', $out, 'a reference by id stays');
	pg_assert_contains('viewBox="0 0 100 100"', $out, 'the root keeps its view box');
	pg_assert_same(0, strpos($out, '<svg'), 'the result starts at the root');
}

// Scripts, handlers, animations that set attributes, foreign content and
// links go.
function test_svg_sanitize_drops_active_content()
{
	$in = svg_sanitize_doc(
		'<script>alert(1)</script><script xlink:href="https://evil.example/x.js"/>'
		. '<rect width="10" height="10" onload="alert(1)" onclick="alert(2)" ONERROR="alert(3)"/>'
		. '<foreignObject width="10" height="10"><iframe xmlns="http://www.w3.org/1999/xhtml" src="javascript:alert(1)"></iframe></foreignObject>'
		. '<a href="javascript:alert(1)"><circle r="5"/></a>'
		. '<set attributeName="href" to="javascript:alert(1)"/><animate onbegin="alert(1)" attributeName="x" to="5"/>'
		. '<g><handler xmlns="http://www.w3.org/2001/xml-events" event="load">alert(1)</handler><rect width="1" height="1"/></g>',
		' onload="alert(1)"');
	$out = pg_svg_sanitize($in);

	svg_sanitize_assert_clean($out, 'active content');
	pg_assert_contains('<rect width="10" height="10"/>', $out, 'the rect stays without its handlers');
	pg_assert_contains('<g><rect width="1" height="1"/></g>', $out, 'a group stays, its foreign child goes');
}

// References only to an id in the file or an embedded raster picture.
function test_svg_sanitize_references()
{
	$in = svg_sanitize_doc(
		'<image href="https://evil.example/track.png" width="1" height="1"/>'
		. '<image xlink:href="//evil.example/a.png" width="1" height="1"/>'
		. '<image href=" jav&#x09;ascript:alert(1)" width="1" height="1"/>'
		. '<image href="data:image/svg+xml;base64,PHN2Zz48c2NyaXB0PmFsZXJ0KDEpPC9zY3JpcHQ+PC9zdmc+" width="1" height="1"/>'
		. '<image href="data:text/html,&lt;script&gt;alert(1)&lt;/script&gt;" width="1" height="1"/>'
		. '<use href="https://evil.example/sprite.svg#a"/>'
		. '<rect width="1" height="1" fill="url(https://evil.example/p.svg#g)" filter="url(http://evil.example/f)"/>'
		. '<rect width="2" height="2" style="fill: url(//evil.example/x); stroke: red; background: url(javascript:alert(1))"/>'
		. '<image href="data:image/jpeg;base64,/9j/4AAQ" width="3" height="3"/>');
	$out = pg_svg_sanitize($in);

	svg_sanitize_assert_clean($out, 'references');
	pg_assert_contains('<rect width="1" height="1"/>', $out, 'an outside paint goes, the rect stays');
	pg_assert_contains('style="stroke: red"', $out, 'only the safe declarations stay');
	pg_assert_contains('href="data:image/jpeg;base64,/9j/4AAQ"', $out, 'an embedded JPEG stays');
	pg_assert_false(strpos($out, '<use') !== false, 'a use with an outside address goes');
}

// Style sheets: @import, outside url() and escapes take the whole sheet out.
function test_svg_sanitize_style_sheets()
{
	$ok = pg_svg_sanitize(svg_sanitize_doc('<style>/* note */ .a { fill: #f00; } g > .b, #c rect { fill: url(#g1); stroke-width: 2 }</style><rect class="a" width="1" height="1"/>', ' id="art"'));
	pg_assert_true((bool) preg_match('#class="(pgsvg-[0-9a-f]{10}-)a"#', $ok, $p), 'classes stay, with the file\'s prefix');
	$p = isset($p[1]) ? $p[1] : '?';
	pg_assert_contains('<style>.' . $p . 'a{fill: #f00}' . "\n" . '#' . $p . 'art .' . $p . 'a{fill: #f00}' . "\n" . '#' . $p . 'art g &gt; .' . $p . 'b, #' . $p . 'art #' . $p . 'c rect{fill: url(#' . $p . 'g1); stroke-width: 2}</style>', $ok, 'a plain sheet stays, a selector with a bare name under the root');
	pg_assert_true((bool) preg_match('#<svg [^>]*id="' . $p . 'art"#', $ok), 'the root\'s id gets the prefix');

	foreach (array(
		'@import url(https://evil.example/x.css);',
		'.a { background: url(https://evil.example/x.png); }',
		'.a { fill: u\\72 l(https://evil.example/x); }',
		'.a { width: expression(alert(1)); }',
		'.a { behavior: url(x.htc); }',
		'</style><script>alert(1)</script>',
	) as $sheet) {
		$out = pg_svg_sanitize(svg_sanitize_doc('<style><![CDATA[' . $sheet . ']]></style><rect width="1" height="1"/>'));
		pg_assert_false(strpos($out, '<style') !== false, 'sheet dropped: ' . $sheet);
		svg_sanitize_assert_clean($out, 'sheet ' . $sheet);
	}
}

// A sheet cannot reach past the drawing: rules name only prefixed ids and
// classes or are scoped to the root's id (a generated one when it has none), selectors other than names, classes,
// ids and descendant or child combinators go, and so do at-rules, rules
// on the root's own element name and declarations of unlisted properties.
function test_svg_sanitize_sheet_scoped()
{
	$out = pg_svg_sanitize(svg_sanitize_doc('<style>svg path{display:none} .pgie-top{background:#ff00ff !important} rect.box{fill:#2563eb}</style><rect class="box" width="1" height="1"/>'));

	pg_assert_true((bool) preg_match('#<svg [^>]*id="(pgsvg-[0-9a-f]{10})"#', $out, $m), 'a root without an id gets one');
	$id = isset($m[1]) ? $m[1] : '?';
	pg_assert_contains('<style>rect.' . $id . '-box{fill: #2563eb}' . "\n" . '#' . $id . ' rect.' . $id . '-box{fill: #2563eb}</style>', $out, 'only the drawing\'s own rule stays, its class prefixed');
	pg_assert_false(strpos($out, 'pgie-top') !== false, 'a rule of no listed property goes');
	pg_assert_false(strpos($out, 'display') !== false, 'a rule on the root\'s element name goes');

	$out = pg_svg_sanitize(svg_sanitize_doc('<style>input[value^="a"]{fill:red} rect:hover{fill:red} rect::before{fill:red} * {fill:red} a ~ b {fill:red} a + b {fill:red}'
		. ' @media print { rect { fill: red } } @keyframes k { from { opacity: 0 } } @font-face { font-family: x; src: local(x) } rect, circle:hover {stroke: blue}</style><rect width="1" height="1"/>', ' id="r"'));
	pg_assert_true((bool) preg_match('#<style>\#pgsvg-[0-9a-f]{10}-r rect\{stroke: blue\}</style>#', $out), 'only plain selectors and no at-rule stay');

	$once = pg_svg_sanitize(svg_sanitize_doc('<style>rect.box{fill:#2563eb} g > .t{fill:red}</style><rect class="box" width="1" height="1"/>'));
	pg_assert_same($once, pg_svg_sanitize($once), 'a sanitized file comes through unchanged: rules are scoped once');
	pg_assert_true((bool) preg_match('/ g &gt; \.pgsvg-[0-9a-f]{10}-t\{fill: red\}/', $once), 'scoped');

	$plain = pg_svg_sanitize(svg_sanitize_doc('<rect width="1" height="1"/>'));
	pg_assert_false(strpos($plain, ' id=') !== false, 'no sheet, no generated id');
}

// CSS fetches pictures from plain strings too: the image functions are
// refused in sheets, style attributes and presentation attributes.
function test_svg_sanitize_image_functions()
{
	foreach (array('image-set("https://evil.example/t.png" 1x)', '-webkit-image-set("//evil.example/t.png" 1x)', 'IMAGE-SET(\'https://evil.example/t.png\' 1x)',
		'cross-fade(url(#a), "https://evil.example/t.png", 50%)', 'element(#x)', 'image("https://evil.example/t.png")', 'src("https://evil.example/t.png")') as $value) {
		$sheet = pg_svg_sanitize(svg_sanitize_doc('<style>rect{mask:' . $value . '}</style><rect width="1" height="1"/>'));
		pg_assert_false(strpos($sheet, '<style') !== false, 'sheet: ' . $value);

		$attribute = pg_svg_sanitize(svg_sanitize_doc('<rect width="1" height="1" mask="' . htmlspecialchars($value) . '"/>'));
		pg_assert_contains('<rect width="1" height="1"/>', $attribute, 'mask attribute: ' . $value);

		$style = pg_svg_sanitize(svg_sanitize_doc('<rect width="1" height="1" style="mask: ' . htmlspecialchars($value) . '; fill: red"/>'));
		pg_assert_contains('style="fill: red"', $style, 'style attribute: ' . $value);
		svg_sanitize_assert_clean($sheet . $attribute . $style, $value);
	}
}

// A document type is refused after parsing too: a UTF-16 file hides it
// from a text search.
function test_svg_sanitize_doctype_utf16()
{
	$xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE svg [<!ENTITY x "boom">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>';
	$utf16 = "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');

	pg_assert_same('', pg_svg_sanitize($utf16), 'a UTF-16 document type is refused');
}

// Document types, entities, processing instructions and comments: a file
// with a document type is refused whole (entity expansion, outside reads).
function test_svg_sanitize_refuses_entities()
{
	$xxe = '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><text>&x;</text></svg>';
	pg_assert_same('', pg_svg_sanitize($xxe), 'an outside entity is refused');

	$laughs = '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;">]><svg xmlns="http://www.w3.org/2000/svg"><text>&b;</text></svg>';
	pg_assert_same('', pg_svg_sanitize($laughs), 'an entity bomb is refused');

	$out = pg_svg_sanitize('<?xml version="1.0"?><?xml-stylesheet href="https://evil.example/x.css"?><!-- <script>alert(1)</script> --><svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>');
	svg_sanitize_assert_clean($out, 'instructions and comments');
	pg_assert_false(strpos($out, '<?') !== false, 'no processing instruction');
	pg_assert_false(strpos($out, '<!--') !== false, 'no comment');
	pg_assert_contains('<rect width="1" height="1"/>', $out, 'the drawing stays');
}

// Not an SVG, broken XML, an empty or oversized input: refused.
function test_svg_sanitize_refuses_non_svg()
{
	pg_assert_same('', pg_svg_sanitize(''), 'empty');
	pg_assert_same('', pg_svg_sanitize('<html><body>x</body></html>'), 'not an svg root');
	pg_assert_same('', pg_svg_sanitize('<svg xmlns="http://www.w3.org/2000/svg"><rect'), 'broken XML');
	pg_assert_same('', pg_svg_sanitize('<svg><rect width="1"/></svg>'), 'no SVG namespace');
	pg_assert_same('', pg_svg_sanitize(array('<svg/>')), 'not a string');
	pg_assert_same('', pg_svg_sanitize(svg_sanitize_doc(str_repeat('<g/>', 3000000))), 'over the size limit');
}

// Namespaced editor attributes (Inkscape, Sodipodi) and unknown elements go;
// a gradient's or text's own attributes stay.
function test_svg_sanitize_foreign_namespaces()
{
	$in = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape" xmlns:sodipodi="http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd" width="50" height="40">'
		. '<sodipodi:namedview pagecolor="#fff"/><g inkscape:label="Layer 1" inkscape:groupmode="layer"><radialGradient id="r" cx="0.5" cy="0.5" r="0.5" gradientUnits="objectBoundingBox"><stop offset="0" stop-color="#fff"/></radialGradient>'
		. '<ellipse cx="5" cy="5" rx="4" ry="3" fill="url(#r)"/><polygon points="0,0 5,5 0,5"/><polyline points="0 0 1 1"/><line x1="0" y1="0" x2="1" y2="1"/></g><blink>x</blink></svg>';
	$out = pg_svg_sanitize($in);

	pg_assert_false(strpos($out, 'inkscape') !== false, 'no inkscape attribute or namespace');
	pg_assert_false(strpos($out, 'sodipodi') !== false, 'no sodipodi element or namespace');
	pg_assert_false(strpos($out, 'blink') !== false, 'an unknown element goes');
	pg_assert_contains('<radialGradient id="r" cx="0.5" cy="0.5" r="0.5" gradientUnits="objectBoundingBox">', $out, 'a radial gradient stays');
	pg_assert_contains('<polygon points="0,0 5,5 0,5"/>', $out, 'a polygon stays');
	pg_assert_contains('width="50" height="40"', $out, 'the root keeps its size');
}

// A <use> copy matches rules only inside its own tree, so a rule scoped
// under the root misses symbol and definition content. Ids and the classes
// a sheet names get the file's prefix everywhere (elements, href, url(#…),
// rules); a selector whose every compound names one of them is written bare
// as well as under the root's scope.
function test_svg_sanitize_sheet_reaches_use_copies()
{
	$in = svg_sanitize_doc('<defs><style>.cls-1{fill:#e30613} .cls-2{fill:url(#g)} #star{stroke:#000;stroke-width:2} g .cls-1{opacity:.5} rect{stroke:blue} #art .cls-2{opacity:1} #art{fill:red}</style>'
		. '<linearGradient id="g"><stop offset="0" stop-color="#fff"/></linearGradient>'
		. '<symbol id="s" viewBox="0 0 10 10"><path class="cls-1 other" d="M0 0L10 10Z"/></symbol><rect id="star" class="cls-2" width="5" height="5"/></defs>'
		. '<use href="#s" width="10" height="10"/><use xlink:href="#star"/><g class="pgm-0"><rect width="1" height="1" fill="url(#g)" style="stroke: url(#g)"/></g>', ' id="art"');
	$out = pg_svg_sanitize($in);

	pg_assert_true((bool) preg_match('#<path class="(pgsvg-[0-9a-f]{10}-)cls-1 other"#', $out, $m), 'a class the sheet names gets the prefix, another stays');
	$p = isset($m[1]) ? $m[1] : '?';

	pg_assert_contains('<style>.' . $p . 'cls-1{fill: #e30613}' . "\n" . '#' . $p . 'art .' . $p . 'cls-1{fill: #e30613}' . "\n"
		. '.' . $p . 'cls-2{fill: url(#' . $p . 'g)}' . "\n" . '#' . $p . 'art .' . $p . 'cls-2{fill: url(#' . $p . 'g)}' . "\n"
		. '#' . $p . 'star{stroke: #000; stroke-width: 2}' . "\n" . '#' . $p . 'art #' . $p . 'star{stroke: #000; stroke-width: 2}' . "\n"
		. '#' . $p . 'art g .' . $p . 'cls-1{opacity: .5}' . "\n" . '#' . $p . 'art rect{stroke: blue}' . "\n" . '#' . $p . 'art#' . $p . 'art .' . $p . 'cls-2{opacity: 1}' . "\n" . '#' . $p . 'art{fill: red}</style>', $out, 'every rule under the root, id and class rules bare too');
	pg_assert_contains('<linearGradient id="' . $p . 'g">', $out, 'ids renamed');
	pg_assert_contains('<symbol id="' . $p . 's" viewBox="0 0 10 10">', $out, 'a symbol renamed');
	pg_assert_contains('<rect id="' . $p . 'star" class="' . $p . 'cls-2" width="5" height="5"/>', $out, 'id and class renamed');
	pg_assert_contains('<use href="#' . $p . 's" width="10" height="10"/>', $out, 'href renamed');
	pg_assert_contains('xlink:href="#' . $p . 'star"', $out, 'xlink:href renamed');
	pg_assert_contains('<g class="pgm-0"><rect width="1" height="1" fill="url(#' . $p . 'g)" style="stroke: url(#' . $p . 'g)"/></g>', $out, 'url(#…) renamed, a class no rule names kept');
	pg_assert_true((bool) preg_match('#<svg [^>]*id="' . $p . 'art"#', $out), 'the root\'s id gets the prefix');
	pg_assert_same($out, pg_svg_sanitize($out), 'a sanitized file comes through unchanged');

	$plain = pg_svg_sanitize(svg_sanitize_doc('<defs><linearGradient id="g"/></defs><rect class="a" fill="url(#g)" width="1" height="1"/>'));
	pg_assert_contains('<linearGradient id="g"/>', $plain, 'no sheet, no renaming');
	pg_assert_contains('class="a" fill="url(#g)"', $plain, 'no sheet, references kept');
}

// A url( left open still reaches outside: CSS closes it at the end of the
// value, so an unclosed outside address must go like a closed one.
function test_svg_sanitize_unclosed_url_goes()
{
	$out = pg_svg_sanitize(svg_sanitize_doc('<rect width="1" height="1" fill="url(https://evil.example/p.svg#g" style="mask: url(&quot;https://evil.example/m.svg#m; stroke: red"/>'));

	svg_sanitize_assert_clean($out, 'unclosed url');
	pg_assert_contains('<rect width="1" height="1" style="stroke: red"/>', $out, 'the open outside paint goes, the rect stays');
}

// "url" inside an id is part of the name, not a stray url: the gradient and
// the fill that names it both stay.
function test_svg_sanitize_url_inside_id()
{
	$out = pg_svg_sanitize(svg_sanitize_doc('<linearGradient id="my-url"/><rect width="1" height="1" fill="url(#my-url)" style="stroke: url(#url_2)"/><rect width="2" height="2" fill="url (https://evil.example/p.svg)"/>'));

	pg_assert_contains('<linearGradient id="my-url"/>', $out, 'an id with url in its name stays');
	pg_assert_contains('fill="url(#my-url)" style="stroke: url(#url_2)"', $out, 'a fill naming it stays');
	pg_assert_contains('<rect width="2" height="2"/>', $out, 'an outside url still goes');
}

// A <use> carrying both href and xlink:href (as editors write for old
// viewers) stays.
function test_svg_sanitize_use_with_both_hrefs()
{
	$out = pg_svg_sanitize(svg_sanitize_doc('<rect id="r" width="1" height="1"/><use href="#r" xlink:href="#r" x="5"/><use href="https://evil.example/s.svg#a" xlink:href="#r" x="6"/>'));

	pg_assert_contains('href="#r" xlink:href="#r" x="5"/>', $out, 'both references stay');
	pg_assert_contains('"http://www.w3.org/1999/xlink" xlink:href="#r" x="6"/>', $out, 'the outside href goes, the use stays');
	svg_sanitize_assert_clean($out, 'use with both');
}

// A rule on the root's own id starts at the root: it is not put under the
// root a second time (#logo #logo matches nothing).
function test_svg_sanitize_rule_on_root_id()
{
	$out = pg_svg_sanitize(svg_sanitize_doc('<style>#logo{fill:red} #logo.dark{fill:#000}</style><rect width="1" height="1"/>', ' id="logo"'));

	pg_assert_true((bool) preg_match('#<style>\#(pgsvg-[0-9a-f]{10}-)logo\{fill: red\}\n\#\1logo\.\1dark\{fill: \#000\}</style>#', $out), 'the root rule stays on the root');
	pg_assert_same($out, pg_svg_sanitize($out), 'a sanitized file comes through unchanged');

	$old = pg_svg_sanitize(svg_sanitize_doc('<style>#logo #logo{fill:red}</style><rect width="1" height="1"/>', ' id="logo"'));
	pg_assert_true((bool) preg_match('#<style>\#pgsvg-[0-9a-f]{10}-logo\{fill: red\}</style>#', $old), 'a rule saved doubled is mended');
}

// CSS function names ignore case: URL(#g) follows its renamed gradient.
function test_svg_sanitize_upper_case_url_renamed()
{
	$out = pg_svg_sanitize(svg_sanitize_doc('<style>.a{stroke:blue}</style><linearGradient id="g"/><rect class="a" width="1" height="1" fill="URL(#g)" style="stroke: Url(#g)"/>'));

	pg_assert_true((bool) preg_match('#<linearGradient id="(pgsvg-[0-9a-f]{10}-)g"/>#', $out, $m), 'the gradient is renamed');
	$p = isset($m[1]) ? $m[1] : '?';
	pg_assert_contains('fill="url(#' . $p . 'g)" style="stroke: url(#' . $p . 'g)"', $out, 'the references follow it');
}

// The root's id is the file's to choose: with a sheet left it gets the
// file's prefix like every other id, so a rule naming it (#content div)
// cannot reach a page element of the same id (the panel's, the site's).
function test_svg_sanitize_root_id_cannot_reach_page()
{
	$out = pg_svg_sanitize(svg_sanitize_doc('<style>#content div{display:none} #content{visibility:hidden} rect{fill:red}</style><rect width="1" height="1"/><use href="#content"/>', ' id="content"'));

	pg_assert_true((bool) preg_match('#<svg [^>]*id="(pgsvg-[0-9a-f]{10}-content)"#', $out, $m), 'the root id gets the file\'s prefix');
	$id = isset($m[1]) ? $m[1] : '?';
	pg_assert_contains('<style>#' . $id . '#' . $id . ' div{display: none}' . "\n" . '#' . $id . '{visibility: hidden}' . "\n" . '#' . $id . ' rect{fill: red}</style>', $out, 'every rule starts at the renamed root');
	pg_assert_false((bool) preg_match('/(^|[\s,>}])#content(?![A-Za-z0-9_-])/', $out), 'no rule names the page\'s #content');
	pg_assert_contains('href="#' . $id . '"', $out, 'a reference to the root follows it');
	pg_assert_same($out, pg_svg_sanitize($out), 'a sanitized file comes through unchanged');

	$plain = pg_svg_sanitize(svg_sanitize_doc('<rect width="1" height="1"/>', ' id="content"'));
	pg_assert_true((bool) preg_match('#<svg [^>]*id="content"#', $plain), 'with no sheet the root keeps its id');
}

// A long root id renamed still fits the 64 characters an id is read back
// with, so a second save keeps the root and its rules.
function test_svg_sanitize_long_root_id_fits()
{
	$long = 'a' . str_repeat('b', 62) . 'c';
	$out = pg_svg_sanitize(svg_sanitize_doc('<style>#' . $long . ' rect{fill:red}</style><rect width="1" height="1"/><use href="#' . $long . '"/>', ' id="' . $long . '"'));

	pg_assert_true((bool) preg_match('#<svg [^>]*id="(pgsvg-[0-9a-f]{10}-ab+)"#', $out, $m), 'the root id is renamed');
	$id = isset($m[1]) ? $m[1] : '?';
	pg_assert_same(64, strlen($id), 'cut to 64 characters');
	pg_assert_contains('<style>#' . $id . '#' . $id . ' rect{fill: red}</style>', $out, 'the rule follows it');
	pg_assert_contains('href="#' . $id . '"', $out, 'a reference follows it');
	pg_assert_same($out, pg_svg_sanitize($out), 'a sanitized file comes through unchanged');
}

// Illustrator's "Preserve Illustrator Editing" files wrap the whole drawing
// in <switch>: the drawing must stay, the foreignObject beside it must not.
function test_svg_sanitize_keeps_a_switch_drawing()
{
	$in = svg_sanitize_doc('<switch><foreignObject requiredExtensions="http://ns.adobe.com/AdobeIllustrator/10.0/" width="1" height="1"><p xmlns="http://www.w3.org/1999/xhtml" onclick="alert(1)">x</p></foreignObject>'
		. '<g><path d="M0 0L10 10" fill="#f00"/></g></switch>');
	$out = pg_svg_sanitize($in);

	svg_sanitize_assert_clean($out, 'a switch');
	pg_assert_contains('<switch><g><path d="M0 0L10 10" fill="#f00"/></g></switch>', $out, 'the drawing inside the switch stays');
}

// A link around shapes or text keeps what it draws, without the link.
function test_svg_sanitize_keeps_what_a_link_draws()
{
	$in = svg_sanitize_doc('<a href="javascript:alert(1)" xlink:href="https://evil.example/" target="_blank" transform="translate(1 2)" onclick="alert(1)"><rect width="5" height="5"/><text>Go</text></a>');
	$out = pg_svg_sanitize($in);

	svg_sanitize_assert_clean($out, 'a link');
	pg_assert_contains('<g transform="translate(1 2)"><rect width="5" height="5"/><text>Go</text></g>', $out, 'the link becomes a group');
}

// Text on a path keeps its words and its path, by an id of the file only.
function test_svg_sanitize_keeps_text_on_a_path()
{
	$in = svg_sanitize_doc('<defs><path id="curve" d="M0 50Q50 0 100 50"/></defs><text><textPath href="#curve" startOffset="10%">Round logo</textPath>'
		. '<textPath xlink:href="https://evil.example/a.svg#p">Out</textPath></text>');
	$out = pg_svg_sanitize($in);

	svg_sanitize_assert_clean($out, 'a textPath');
	pg_assert_contains('<textPath href="#curve" startOffset="10%">Round logo</textPath>', $out, 'the text on the path stays');
	pg_assert_contains('<textPath>Out</textPath>', $out, 'an outside path is not kept');
}

// Filter primitives that only compute pixels stay; feImage, which fetches,
// does not.
function test_svg_sanitize_keeps_pixel_filter_primitives()
{
	$in = svg_sanitize_doc('<filter id="f"><feTurbulence type="fractalNoise" baseFrequency="0.8" numOctaves="2" seed="3" stitchTiles="stitch" result="n"/>'
		. '<feDisplacementMap in="SourceGraphic" in2="n" scale="4" xChannelSelector="R" yChannelSelector="G"/>'
		. '<feMorphology operator="dilate" radius="1"/><feComponentTransfer><feFuncA type="table" tableValues="0 1"/></feComponentTransfer>'
		. '<feConvolveMatrix order="3" kernelMatrix="0 -1 0 -1 5 -1 0 -1 0"/><feTile/>'
		. '<feDiffuseLighting surfaceScale="2" diffuseConstant="1" lighting-color="#fff"><feDistantLight azimuth="45" elevation="30"/></feDiffuseLighting>'
		. '<feSpecularLighting specularExponent="20"><fePointLight x="1" y="2" z="3"/></feSpecularLighting>'
		. '<feImage href="https://evil.example/x.png"/></filter><rect filter="url(#f)" width="9" height="9"/>');
	$out = pg_svg_sanitize($in);

	svg_sanitize_assert_clean($out, 'filter primitives');
	foreach (array('<feTurbulence type="fractalNoise" baseFrequency="0.8" numOctaves="2" seed="3" stitchTiles="stitch" result="n"/>',
		'<feDisplacementMap in="SourceGraphic" in2="n" scale="4" xChannelSelector="R" yChannelSelector="G"/>',
		'<feMorphology operator="dilate" radius="1"/>', '<feComponentTransfer><feFuncA type="table" tableValues="0 1"/></feComponentTransfer>',
		'<feConvolveMatrix order="3" kernelMatrix="0 -1 0 -1 5 -1 0 -1 0"/>', '<feTile/>',
		'<feDiffuseLighting surfaceScale="2" diffuseConstant="1" lighting-color="#fff"><feDistantLight azimuth="45" elevation="30"/></feDiffuseLighting>',
		'<feSpecularLighting specularExponent="20"><fePointLight x="1" y="2" z="3"/></feSpecularLighting>') as $kept) {
		pg_assert_contains($kept, $out, 'kept: ' . $kept);
	}
	pg_assert_false(stripos($out, 'feImage') !== false, 'feImage goes');
}

// An inner <svg> (a placed viewport) keeps its drawing.
function test_svg_sanitize_keeps_an_inner_svg()
{
	$in = svg_sanitize_doc('<svg x="10" y="10" width="20" height="20" viewBox="0 0 2 2" onload="alert(1)" version="1.1"><circle cx="1" cy="1" r="1"/></svg>');
	$out = pg_svg_sanitize($in);

	svg_sanitize_assert_clean($out, 'an inner svg');
	pg_assert_contains('<svg x="10" y="10" width="20" height="20" viewBox="0 0 2 2" version="1.1"><circle cx="1" cy="1" r="1"/></svg>', $out, 'the inner drawing stays');
}
