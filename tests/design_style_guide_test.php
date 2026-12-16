<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the style guide sheet's model (includes/fn/design_style_guide.php):
 * a design's variables, its stylesheet's text styles and its shared components
 * in, the sheet's blocks out, with the text on surface contrast pairs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The row of $rows whose $field is $value, or null.
function style_guide_test_row($rows, $field, $value)
{
	foreach ($rows as $row) {
		if (isset($row[$field]) && $row[$field] === $value) return $row;
	}
	return null;
}

function test_style_guide_blocks_come_in_the_sheet_order()
{
	$d = pg_design_variables_defaults('', '');
	$m = pg_style_guide_model($d, $d, '', array());
	pg_assert_same(array('colours', 'type', 'spacing', 'shape', 'controls', 'components'), array_keys($m['blocks']), 'block order');
	foreach ($m['blocks'] as $key => $block) {
		pg_assert_true(is_string($block['title']) && $block['title'] !== '', 'block ' . $key . ' has a title');
	}
	pg_assert_true($m['has_variables'], 'a model given is the design\'s variables');
	pg_assert_false($m['offer_start'], 'no start questions offered');
}

function test_style_guide_without_variables_shows_the_theme_values_and_offers_the_start()
{
	$d = pg_design_variables_defaults('modern-sharp', 'ocean');
	$m = pg_style_guide_model(null, $d, '', array());
	pg_assert_false($m['has_variables'], 'no variables file');
	pg_assert_true($m['offer_start'], 'the start questions are offered');
	$brand = style_guide_test_row($m['blocks']['colours']['rows'], 'key', 'brand');
	pg_assert_same('#0f766e', $brand['light'], 'brand from the palette');
	$radius = style_guide_test_row($m['blocks']['shape']['rows'], 'key', 'radius');
	$tokens = pg_design_look_tokens('modern-sharp');
	pg_assert_same($tokens['--pg-radius'], $radius['value'], 'corners from the look');
}

function test_style_guide_colours_carry_name_values_and_token()
{
	$d = pg_design_variables_defaults('', '');
	$v = $d;
	$v['custom'] = array(array('key' => 'Sand', 'name' => 'Sand', 'kind' => 'color', 'light' => '#e9dcc3', 'dark' => '#5a4a2e'));
	$v = pg_design_variables_normalize($v, $d);
	$rows = pg_style_guide_model($v, $d, '', array())['blocks']['colours']['rows'];
	pg_assert_same(array('brand', 'accent', 'neutral', 'surface', 'text', 'success', 'warning', 'danger', 'sand'), array_map(function ($r) { return $r['key']; }, $rows), 'built-in colours then the designer\'s own');
	$surface = style_guide_test_row($rows, 'key', 'surface');
	pg_assert_same(array('#ffffff', '#212529'), array($surface['light'], $surface['dark']), 'light and dark values');
	pg_assert_same('--pg-var-surface', $surface['token'], 'its token');
	pg_assert_false($surface['custom'], 'built-in');
	$sand = style_guide_test_row($rows, 'key', 'sand');
	pg_assert_same('Sand', $sand['name'], 'own colour keeps its name');
	pg_assert_same('--pg-var-c-sand', $sand['token'], 'own colour token');
	pg_assert_true($sand['custom'], 'marked as the designer\'s own');
}

function test_style_guide_contrast_pairs_measure_each_text_on_each_surface_in_both_modes()
{
	$d = pg_design_variables_defaults('', '');
	$pairs = pg_style_guide_contrast_pairs($d);
	$text = style_guide_test_row(array_values(array_filter($pairs, function ($p) { return $p['mode'] === 'light'; })), 'text', 'text');
	pg_assert_same('surface', $text['surface'], 'text measured on the surface');
	pg_assert_same(15.43, $text['ratio'], 'Bootstrap body text on white');
	pg_assert_true($text['ok'], 'passes 4.5:1');
	pg_assert_true($text['large_ok'], 'passes 3:1');

	$label = null;
	foreach ($pairs as $p) {
		if ($p['text'] === 'surface' && $p['surface'] === 'brand' && $p['mode'] === 'light') $label = $p;
	}
	pg_assert_true($label !== null, 'a label on the brand colour is measured');
	pg_assert_same(4.5, $label['ratio'], 'white on Bootstrap blue');

	$warning = null;
	foreach ($pairs as $p) {
		if ($p['text'] === 'warning' && $p['surface'] === 'surface' && $p['mode'] === 'light') $warning = $p;
	}
	pg_assert_false($warning['ok'], 'yellow text on white fails');
	pg_assert_false($warning['large_ok'], 'even as large text');

	$modes = array_unique(array_map(function ($p) { return $p['mode']; }, $pairs));
	sort($modes);
	pg_assert_same(array('dark', 'light'), $modes, 'both colour modes');
}

function test_style_guide_contrast_pairs_take_the_designers_own_colours_as_text()
{
	$d = pg_design_variables_defaults('', '');
	$v = $d;
	$v['custom'] = array(array('key' => 'ink', 'kind' => 'color', 'light' => '#000000', 'dark' => '#ffffff'));
	$v = pg_design_variables_normalize($v, $d);
	$hit = null;
	foreach (pg_style_guide_contrast_pairs($v) as $p) {
		if ($p['text'] === 'ink' && $p['mode'] === 'light') $hit = $p;
	}
	pg_assert_same(21.0, (float)$hit['ratio'], 'black on white');
	pg_assert_true($hit['custom'], 'marked as the designer\'s own');
}

function test_style_guide_type_has_the_fonts_and_the_built_in_styles_at_their_sizes()
{
	$d = pg_design_variables_defaults('', '');
	$type = pg_style_guide_model($d, $d, '', array())['blocks']['type'];
	pg_assert_same(array('font_heading', 'font_body'), array_map(function ($r) { return $r['key']; }, $type['fonts']), 'the two fonts');
	$keys = array_map(function ($r) { return $r['key']; }, $type['styles']);
	pg_assert_same(array('display-1', 'display-2', 'display-3', 'display-4', 'display-5', 'display-6', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'lead', 'body', 'small'), $keys, 'built-in styles, largest first');
	$h1 = style_guide_test_row($type['styles'], 'key', 'h1');
	pg_assert_same('2.5rem', $h1['size'], 'h1 size');
	pg_assert_same(40, $h1['px'], 'h1 in pixels');
	pg_assert_same('font_heading', $h1['font'], 'heading font variable');
	pg_assert_same('weight_heading', $h1['weight_var'], 'heading weight variable');
	pg_assert_same('', $h1['source'], 'not from the stylesheet');
	$body = style_guide_test_row($type['styles'], 'key', 'body');
	pg_assert_same('font_body', $body['font'], 'text font variable');
	pg_assert_same('size_base', $body['size_var'], 'text size is the base size');
}

function test_style_guide_text_follows_the_base_size()
{
	$d = pg_design_variables_defaults('', '');
	$v = $d;
	$v['values']['size_base'] = '18px';
	$v = pg_design_variables_normalize($v, $d);
	$styles = pg_style_guide_text_styles('', $v);
	pg_assert_same(18, style_guide_test_row($styles, 'key', 'body')['px'], 'body at the base size');
	pg_assert_same('18px', style_guide_test_row($styles, 'key', 'body')['size'], 'written as given');
	pg_assert_same(15.75, style_guide_test_row($styles, 'key', 'small')['px'], 'small is 0.875 of the text');
	pg_assert_same(40, style_guide_test_row($styles, 'key', 'h1')['px'], 'headings stay on the root size');
}

function test_style_guide_text_styles_read_the_stylesheet()
{
	$d = pg_design_variables_defaults('', '');
	$css = "/* h1 { font-size: 9rem } */\n"
		. "h1, .h1 { font-size: 3rem; font-weight: bold; line-height: 1.1; }\n"
		. "h2 { font-size: calc(1.3rem + .6vw); font-family: 'Lora', serif; }\n"
		. "@media (max-width: 600px) { h3 { font-size: 1rem; } }\n"
		. ".intro-text { font-size: 1.125rem; font-weight: 300; }\n"
		. ".card-title { color: red; }\n"
		. "div.x .y { font-size: 2rem; }\n"
		. ".evil { font-size: 2rem; font-family: url(x);} body{display:none }\n";
	$styles = pg_style_guide_text_styles($css, $d);
	$h1 = style_guide_test_row($styles, 'key', 'h1');
	pg_assert_same('3rem', $h1['size'], 'stylesheet size wins');
	pg_assert_same(48, $h1['px'], 'in pixels');
	pg_assert_same('700', $h1['weight'], 'bold is 700');
	pg_assert_same('1.1', $h1['line_height'], 'line height read');
	pg_assert_same('stylesheet', $h1['source'], 'marked as the stylesheet\'s');
	$h2 = style_guide_test_row($styles, 'key', 'h2');
	pg_assert_same('2rem', $h2['size'], 'a calc() size keeps the default');
	pg_assert_same('\'Lora\', serif', $h2['family'], 'font family read');
	pg_assert_same('1.75rem', style_guide_test_row($styles, 'key', 'h3')['size'], 'a rule inside @media is left out');
	$intro = style_guide_test_row($styles, 'key', 'intro-text');
	pg_assert_true($intro !== null, 'a class with a font size is a text style');
	pg_assert_same('.intro-text', $intro['name'], 'named by its class');
	pg_assert_same(18, $intro['px'], 'its size');
	pg_assert_same('300', $intro['weight'], 'its weight');
	pg_assert_same(null, style_guide_test_row($styles, 'key', 'card-title'), 'a class without a size is not');
	pg_assert_same(null, style_guide_test_row($styles, 'key', 'y'), 'a compound selector is not');
	$evil = style_guide_test_row($styles, 'key', 'evil');
	pg_assert_same('', $evil['family'], 'a refused font family is left to the variable');
}

function test_style_guide_text_styles_keep_at_most_twelve_own_classes()
{
	$d = pg_design_variables_defaults('', '');
	$css = '';
	for ($i = 1; $i <= 20; $i++) $css .= '.t' . $i . ' { font-size: ' . $i . 'px; }';
	$own = array_filter(pg_style_guide_text_styles($css, $d), function ($r) { return $r['source'] === 'class'; });
	pg_assert_same(12, count($own), 'twelve own classes');
}

function test_style_guide_type_scale_steps_follow_base_and_scale()
{
	$d = pg_design_variables_defaults('', '');
	$v = $d;
	$v['values']['scale'] = '1.5';
	$v = pg_design_variables_normalize($v, $d);
	$scale = pg_style_guide_model($v, $d, '', array())['blocks']['type']['scale'];
	pg_assert_same(array('XS', 'S', 'Base', 'L', 'XL', '2XL', '3XL', '4XL', '5XL'), array_map(function ($r) { return $r['name']; }, $scale), 'the steps');
	pg_assert_same(16, style_guide_test_row($scale, 'name', 'Base')['px'], 'base');
	pg_assert_same(24, style_guide_test_row($scale, 'name', 'L')['px'], 'one step up');
	pg_assert_same(7, style_guide_test_row($scale, 'name', 'XS')['px'], 'two steps down, whole pixels');
}

function test_style_guide_spacing_is_the_units_and_the_section_rhythm()
{
	$d = pg_design_variables_defaults('', '');
	$v = $d;
	$v['values']['space_unit'] = '8px';
	$v['custom'] = array(array('key' => 'gutter', 'kind' => 'size', 'value' => '24px'));
	$v = pg_design_variables_normalize($v, $d);
	$rows = pg_style_guide_model($v, $d, '', array())['blocks']['spacing']['rows'];
	pg_assert_same(array(8, 16, 24, 32, 48, 64), array_map(function ($r) { return $r['px']; }, array_values(array_filter($rows, function ($r) { return $r['key'] === 'space_unit'; }))), 'the unit and its multiples');
	$section = style_guide_test_row($rows, 'key', 'space_section');
	pg_assert_same(64, $section['px'], 'section rhythm 4rem');
	$gutter = style_guide_test_row($rows, 'key', 'gutter');
	pg_assert_same(24, $gutter['px'], 'own size');
	pg_assert_true($gutter['custom'], 'own size marked');
}

function test_style_guide_shape_names_the_shadow()
{
	$d = pg_design_variables_defaults('', '');
	$rows = pg_style_guide_model($d, $d, '', array())['blocks']['shape']['rows'];
	pg_assert_same(array('radius', 'border_width', 'shadow'), array_map(function ($r) { return $r['key']; }, $rows), 'corners, line width, shadow');
	pg_assert_same(lang('As the look'), style_guide_test_row($rows, 'key', 'shadow')['label'], 'shadow shown by its label');
}

function test_style_guide_controls_have_their_states()
{
	$rows = pg_style_guide_controls();
	pg_assert_same(array('button-primary', 'button-secondary', 'button-outline', 'link', 'input', 'select', 'check'), array_map(function ($r) { return $r['key']; }, $rows), 'the controls');
	foreach ($rows as $r) {
		pg_assert_same('rest', $r['states'][0], $r['key'] . ' starts at rest');
		pg_assert_true(in_array('disabled', $r['states'], true), $r['key'] . ' has an off state');
	}
	pg_assert_same(array('rest', 'hover', 'focus', 'disabled'), style_guide_test_row($rows, 'key', 'button-primary')['states'], 'button states');
}

function test_style_guide_components_by_name_without_system_widgets()
{
	$rows = array(
		array('id' => '7', 'name' => 'Footer', 'system_region_config' => ''),
		array('id' => 3, 'name' => 'header', 'system_region_config' => null),
		array('id' => 9, 'name' => 'Cart', 'system_region_config' => '{"type":"cart"}'),
		array('id' => 0, 'name' => 'Broken'),
		array('id' => 4, 'name' => 'Banner'),
		'junk',
	);
	$out = pg_style_guide_components($rows);
	pg_assert_same(array(array('id' => 4, 'name' => 'Banner'), array('id' => 7, 'name' => 'Footer'), array('id' => 3, 'name' => 'header')), $out, 'named components, sorted by name, ids as numbers');
	pg_assert_same($out, pg_style_guide_model(null, pg_design_variables_defaults('', ''), '', $rows)['blocks']['components']['rows'], 'the model carries them');
}

function test_style_guide_model_reads_nothing_it_is_not_given()
{
	$d = pg_design_variables_defaults('', '');
	$a = pg_style_guide_model($d, $d, '', array());
	$b = pg_style_guide_model($d, $d, '', array());
	pg_assert_same($a, $b, 'the same input gives the same sheet');
	$bad = pg_style_guide_model(array('values' => array('brand' => 'nope')), $d, null, null);
	pg_assert_same('#0d6efd', style_guide_test_row($bad['blocks']['colours']['rows'], 'key', 'brand')['light'], 'a refused value takes its default');
	pg_assert_same(array(), $bad['blocks']['components']['rows'], 'no components');
}

function test_style_guide_component_pages_count_each_page_once_and_skip_the_bin()
{
	$rows = array(array('id' => 3, 'name' => 'Footer'), array('id' => 7, 'name' => 'Header'), array('id' => 9, 'name' => 'Promo'));
	$usage = array(
		3 => array(
			array('page_id' => 10, 'style_id' => 1),
			array('page_id' => 10, 'style_id' => 1),
			array('page_id' => 11, 'style_id' => 1),
			array('page_id' => 12, 'style_id' => 2, 'binned' => true),
		),
		7 => array(array('page_id' => 0, 'style_id' => 4), array('page_id' => 0, 'style_id' => 5)),
	);
	$out = pg_style_guide_component_pages($rows, $usage);
	pg_assert_same(2, $out[0]['pages'], 'a page placing it twice counts once; a binned page not at all');
	pg_assert_same(2, $out[1]['pages'], 'an older database counts designs');
	pg_assert_same(0, $out[2]['pages'], 'not placed');
	pg_assert_same('Promo', $out[2]['name'], 'the row is kept');
}

function test_style_guide_names_carry_their_number()
{
	$d = pg_design_variables_defaults('', '');
	$m = pg_style_guide_model($d, $d, '', array());
	$h2 = style_guide_test_row($m['blocks']['type']['styles'], 'key', 'h2');
	$d3 = style_guide_test_row($m['blocks']['type']['styles'], 'key', 'display-3');
	pg_assert_same('Heading 2', $h2['name'], 'a heading\'s name has its number');
	pg_assert_same('Display 3', $d3['name'], 'a display style\'s name has its number');
	pg_assert_same('1 unit', $m['blocks']['spacing']['rows'][0]['name'], 'one unit');
	pg_assert_same('4 units', $m['blocks']['spacing']['rows'][3]['name'], 'four units');
}

// A class's name keeps its case: class names are case-sensitive in HTML, so
// a sample drawn as class="bigtitle" would not take a ".BigTitle" rule.
function test_style_guide_own_class_keeps_its_case()
{
	$d = pg_design_variables_defaults('', '');
	$styles = pg_style_guide_text_styles(".BigTitle { font-size: 2rem; }\n.big-title { font-size: 1.5rem; }", $d);
	$own = array_values(array_filter($styles, function ($r) { return $r['source'] === 'class'; }));
	pg_assert_same(2, count($own), 'two own classes');
	pg_assert_same('.BigTitle', $own[0]['selector'], 'the selector as the stylesheet writes it');
	pg_assert_same('.BigTitle', $own[0]['name'], 'named as written');
	pg_assert_same(32, $own[0]['px'], 'its own size');
	pg_assert_same('.big-title', $own[1]['selector'], 'a lower-case class stays as it is');
}

// ".Lead" or ".H1" is not Bootstrap's ".lead" or ".h1": a class selector
// matches its case, so the built-in keeps its size and the rule is an own
// class drawn as written.
function test_style_guide_capital_class_is_not_the_built_in()
{
	$d = pg_design_variables_defaults('', '');
	$styles = pg_style_guide_text_styles(".Lead { font-size: 3rem; }\n.H1 { font-size: 4rem; }\nH2 { font-size: 3rem; }", $d);
	$lead = style_guide_test_row($styles, 'key', 'lead');
	pg_assert_same('1.25rem', $lead['size'], 'Bootstrap\'s lead keeps its size');
	pg_assert_same('', $lead['source'], 'and is not marked as changed');
	pg_assert_same('2.5rem', style_guide_test_row($styles, 'key', 'h1')['size'], 'heading 1 keeps its size');
	$own = style_guide_test_row($styles, 'key', 'Lead');
	pg_assert_true($own !== null, '.Lead is an own class');
	pg_assert_same('.Lead', $own['selector'], 'drawn as written');
	pg_assert_same('3rem', style_guide_test_row($styles, 'key', 'h2')['size'], 'an element name has no case');
}

// Every rule of a class counts, the later one winning, as the browser reads
// them: a weight written in a rule of its own is shown.
function test_style_guide_own_class_takes_every_rule_of_it()
{
	$d = pg_design_variables_defaults('', '');
	$css = ".big { font-weight: 300; }\n.big { font-size: 2rem; }\n.big { font-weight: 700; line-height: 1.2; }\n.quiet { font-weight: 300; }";
	$styles = pg_style_guide_text_styles($css, $d);
	$big = style_guide_test_row($styles, 'key', 'big');
	pg_assert_true($big !== null, 'a class with a size in one of its rules is a text style');
	pg_assert_same('2rem', $big['size'], 'its size');
	pg_assert_same('700', $big['weight'], 'the later weight');
	pg_assert_same('1.2', $big['line_height'], 'the line height of another rule');
	pg_assert_same(null, style_guide_test_row($styles, 'key', 'quiet'), 'a class with no size in any rule is not');
}

// The stylesheet's own text size is what "em" counts on: Small is 0.875 of
// it, and the text's own "em" is on the page's root.
function test_style_guide_em_follows_the_stylesheets_text_size()
{
	$d = pg_design_variables_defaults('', '');
	$styles = pg_style_guide_text_styles("body { font-size: 18px; }\n.note { font-size: 0.5em; }", $d);
	pg_assert_same(18, style_guide_test_row($styles, 'key', 'body')['px'], 'the text at its size');
	pg_assert_same(15.75, style_guide_test_row($styles, 'key', 'small')['px'], 'small on the stylesheet\'s text size');
	pg_assert_same(9, style_guide_test_row($styles, 'key', 'note')['px'], 'an own em class on it too');
	$v = $d;
	$v['values']['size_base'] = '1.25rem';
	$v = pg_design_variables_normalize($v, $d);
	$styles = pg_style_guide_text_styles('body { font-size: 1.125em; }', $v);
	pg_assert_same(18, style_guide_test_row($styles, 'key', 'body')['px'], 'the text\'s em is on the 16 px root');
}

// A number written without its leading zero (".875rem", as a minifier
// writes it) is the same size: the class is listed, the built-in changed.
function test_style_guide_reads_a_size_without_its_leading_zero()
{
	$d = pg_design_variables_defaults('', '');
	$styles = pg_style_guide_text_styles(".fine { font-size: .875rem; }\nsmall { font-size: .8em; }\nh2 { line-height: .95; }", $d);
	$fine = style_guide_test_row($styles, 'key', 'fine');
	pg_assert_true($fine !== null, 'a class sized ".875rem" is a text style');
	pg_assert_same('0.875rem', $fine === null ? null : $fine['size'], 'its size with the zero');
	pg_assert_same(14, $fine === null ? null : $fine['px'], 'its px');
	pg_assert_same('0.8em', style_guide_test_row($styles, 'key', 'small')['size'], 'small takes ".8em"');
	pg_assert_same('0.95', style_guide_test_row($styles, 'key', 'h2')['line_height'], 'a line height of ".95"');
}

// A brace inside a quoted string (a "content" text, an SVG written into a
// url()) is text, not the rule's end: the rules after it still count.
function test_style_guide_a_brace_in_a_string_does_not_end_the_rule()
{
	$d = pg_design_variables_defaults('', '');
	$css = ".quote::before { content: \"{\"; }\n"
		. ".icon { background: url('data:image/svg+xml,<svg><style>.a{fill:red}</style></svg>'); }\n"
		. "h3 { font-size: 3rem; }\n.big { font-size: 2rem; content: \"{\"; }";
	$styles = pg_style_guide_text_styles($css, $d);
	pg_assert_same('3rem', style_guide_test_row($styles, 'key', 'h3')['size'], 'the rule after the strings is read');
	$big = style_guide_test_row($styles, 'key', 'big');
	pg_assert_same('2rem', $big === null ? null : $big['size'], 'a rule with a brace in its own string is read');
	$styles = pg_style_guide_text_styles("body {\n  font-family: 'Open Sans;\n}\nh4 { font-size: 2rem; }", $d);
	pg_assert_same('2rem', style_guide_test_row($styles, 'key', 'h4')['size'], 'a quote left open ends at its line');
}

function test_style_guide_contrast_verdict_is_taken_before_rounding()
{
	// #018580 on white measures 4.4987:1: it fails 4.5:1, though two places
	// round it up to 4.50.
	$d = pg_design_variables_defaults('', '');
	$d['values']['brand'] = array('light' => '#018580', 'dark' => '#018580');
	$hit = null;
	foreach (pg_style_guide_contrast_pairs($d) as $p) {
		if ($p['text'] === 'brand' && $p['surface'] === 'surface' && $p['mode'] === 'light') $hit = $p;
	}
	pg_assert_true($hit !== null, 'the brand colour is measured on the surface');
	pg_assert_false($hit['ok'], 'a ratio just under 4.5:1 fails body text');
	pg_assert_true($hit['large_ok'], 'it still passes 3:1');
	pg_assert_same(4.49, $hit['ratio'], 'the ratio shown never reads as a pass it is not');
}
