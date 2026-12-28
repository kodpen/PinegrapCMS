<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the page render has a case for everything the designer can
 * place: the content types, the components it keeps as one element and the
 * node types, listed from assets/js/style_designer.src.js and looked for in
 * includes/fn/designer.php. The Variant Attribute element's marker is
 * compared byte for byte with the one the designer writes (under Node,
 * skipped on a machine without it) and expanded as the product page does.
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

// The text of $source from $start up to the next $end after it.
function designer_types_rendered_test_cut($source, $start, $end)
{
	$from = strpos($source, $start);
	pg_assert_true($from !== false, 'found: ' . trim($start));
	$to = strpos($source, $end, $from + strlen($start));
	pg_assert_true($to !== false, 'found the end of: ' . trim($start));

	return substr($source, $from, $to - $from);
}

function designer_types_rendered_test_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The names a function of designer.php has a case for.
function designer_types_rendered_test_cases($function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	preg_match_all("/^        case '([^']+)':/m", designer_types_rendered_test_cut($source, "\nfunction " . $function . '(', "\nfunction "), $m);

	return $m[1];
}

// The entries of a registry of the designer: name => its source.
function designer_types_rendered_test_registry($name)
{
	$block = designer_types_rendered_test_cut(designer_types_rendered_test_js(), "\n    var " . $name . ' = {', "\n    };");
	$parts = preg_split("/^ {8,9}'?([a-z_-]+)'?: \{/m", $block, -1, PREG_SPLIT_DELIM_CAPTURE);
	$out = array();
	for ($i = 1; $i < count($parts); $i += 2) {
		$out[$parts[$i]] = $parts[$i + 1];
	}

	return $out;
}

// The marker the page render prints for a Variant Attribute element.
function designer_types_rendered_test_marker($props, $indent = 0)
{
	$props['contentType'] = 'variant_attr';

	return _render_tree_node(array('type' => 'content', 'props' => $props, 'children' => array()), $indent);
}

function test_designer_types_rendered_content()
{
	$types = array_keys(designer_types_rendered_test_registry('CONTENT'));
	pg_assert_true(count($types) >= 17, 'the content types were read from the source');
	pg_assert_true(in_array('heading', $types, true) && in_array('variant_attr', $types, true), 'the known types are among them');

	// The types the palette's blocks are made of are drawn too.
	preg_match_all("/contentType: '([a-z_]+)'/", designer_types_rendered_test_js(), $m);
	$missing = array_diff(array_unique(array_merge($types, $m[1])), designer_types_rendered_test_cases('_render_content_html'));
	pg_assert_same('', implode(', ', $missing), 'content types the page render draws nothing for');
}

// A component without a toHTML() of its own becomes other elements when it
// is dropped; the others stay one element the server draws.
function test_designer_types_rendered_components()
{
	$kept = array();
	foreach (designer_types_rendered_test_registry('COMPONENTS') as $type => $source) {
		if (strpos($source, 'toHTML:') !== false) $kept[] = $type;
	}
	pg_assert_true(in_array('btn', $kept, true), 'the components were read from the source');
	pg_assert_same('', implode(', ', array_diff($kept, designer_types_rendered_test_cases('_render_component_html'))),
		'components the page render draws nothing for');
}

function test_designer_types_rendered_nodes()
{
	$emit = designer_types_rendered_test_cut(designer_types_rendered_test_js(), '    function _sdEmitNode(', "\n    function ");
	preg_match_all("/^            case '([a-z_]+)':/m", $emit, $m);
	pg_assert_true(in_array('content', $m[1], true), 'the node types were read from the source');
	pg_assert_same('', implode(', ', array_diff($m[1], designer_types_rendered_test_cases('_render_tree_node'))),
		'node types the page render draws nothing for');
}

// The page prints the marker the designer's own toHTML() writes.
function test_designer_types_rendered_variant_attr_marker()
{
	$cases = array(
		array(),
		array('renderStyle' => 'select', 'labelClass' => 'form-label fw-semibold', 'controlClass' => '', 'itemClass' => '', 'cssClass' => 'mb-3'),
		array('renderStyle' => 'radio', 'labelClass' => '', 'itemClass' => 'form-check-inline', 'cssClass' => ''),
		array('renderStyle' => 'button_group', 'controlClass' => 'w-1/2 "x" <b> & \'y\''),
		array('renderStyle' => 'button_list', 'itemClass' => "ölçü-ğüş \u{2028} \u{1F600}", 'cssClass' => 'mt-2'),
		// The element's own look goes along on both sides.
		array('renderStyle' => 'radio', 'cssClass' => 'mb-4', 'width' => '50%', 'focusRing' => true, 'inlineStyle' => 'color: red;'),
		array('fontFamily' => 'IBM Plex Mono', 'srOnly' => true, 'cssClass' => 'visually-hidden', '_attrs' => array(array('name' => 'style', 'value' => 'background:url("a/b.jpg");'))),
	);

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$js = designer_types_rendered_test_js();
	$registry = designer_types_rendered_test_registry('CONTENT');
	$to_html = designer_types_rendered_test_cut($registry['variant_attr'], 'toHTML: function', "\n            }") . "\n}";
	$script = '';
	foreach (array('_sdVariantAttrCfg', '_sdVariantAttrOwnCfg', '_sdUniqueClasses', '_sdUserAttrValue', '_sdNodeStyle', '_sdFontFamilyCss',
		'getNodeExtraClasses', 'getNodeExtraStyle', '_sdSizingValue', '_sdCssLen', '_sdRatioCss') as $name) {
		$script .= designer_types_rendered_test_cut($js, '    function ' . $name . '(', "\n    }") . "\n}\n";
	}
	$script .= ''
		. 'var node = {' . $to_html . "};\n"
		. 'console.log(JSON.stringify(' . json_encode($cases) . ".map(function (p) { return node.toHTML(Array.isArray(p) ? {} : p, '    '); })));";
	$file = tempnam(sys_get_temp_dir(), 'pgvarattr');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$drawn = json_decode(implode("\n", $out), true);

	foreach ($cases as $i => $props) {
		pg_assert_same($drawn[$i], designer_types_rendered_test_marker($props, 1), 'the marker of ' . json_encode($props));
	}
}

// The product page turns the marker into the group's attributes, in the
// element's style and classes; without attributes nothing is left of it.
function test_designer_types_rendered_variant_attr_expands()
{
	$attrs = array(
		7 => array('label' => 'Color', 'options' => array(71 => 'Oak', 72 => 'Walnut')),
		8 => array('label' => 'Size', 'options' => array(81 => 'S')),
	);
	$looks = array(
		'select' => '<select class="form-select pg-civ-variant-attr my-control"',
		'radio' => '<div class="my-control" role="radiogroup"',
		'button_group' => '<div class="btn-group flex-wrap my-control" role="radiogroup"',
		'button_list' => '<div class="btn-group-vertical w-100 my-control" role="radiogroup"',
	);

	foreach ($looks as $style => $control) {
		$marker = designer_types_rendered_test_marker(array('renderStyle' => $style, 'controlClass' => 'my-control', 'cssClass' => 'my-box'));
		$html = _civ_expand_variant_attr_markers($marker, $attrs, array(7 => 72, 8 => 81));
		pg_assert_same(2, substr_count($html, '<div class="pg-civ-variant-attr-wrap my-box"'), $style . ': one box for each attribute');
		pg_assert_same(2, substr_count($html, $control), $style . ': the control in its style');
		pg_assert_contains('<option value="72" selected>', $html);
		pg_assert_same('', trim(_civ_expand_variant_attr_markers($marker, array())), $style . ': nothing without attributes');
	}
}
