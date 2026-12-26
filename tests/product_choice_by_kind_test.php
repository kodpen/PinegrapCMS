<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product page's choices drawn by the kind of their attribute
 * (includes/fn/product_attribute_choice.php): the mark and the label of one
 * option, the designed page's radio group, the markup of a shop whose
 * attributes are all lists, which stays as it was, the same drawing on the
 * designer's canvas, the marks beside a quality's words, and the options
 * the variant script closes because no variant has them with those chosen
 * before. Attribute 1 is Colour, 2 Size, 3 Finish, 4 Length, 9 a quality.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php');
require_once(__DIR__ . '/catalog_detail_closed_blocks_test.php');
require_once(__DIR__ . '/civ_variants_text_test.php');

function product_choice_test_kinds($settings, $work)
{
	$state = &pg_product_attribute_settings_state();
	$before = $state;
	$state = array_map('pg_product_attribute_settings_of', $settings);

	try {
		return $work();
	} finally {
		$state = $before;
	}
}

function product_choice_test_marker($cfg)
{
	return '<!--pg-variant-attr:' . base64_encode(json_encode($cfg + array('renderStyle' => 'select', 'labelClass' => 'form-label', 'controlClass' => '', 'itemClass' => '', 'cssClass' => 'mb-3'))) . '-->';
}

function product_choice_test_vattrs()
{
	return array(
		1 => array('label' => 'Colour', 'options' => array(11 => 'Red', 12 => 'Black & yellow', 13 => 'Natural')),
		2 => array('label' => 'Size:', 'options' => array(21 => 'S', 22 => 'M')),
		4 => array('label' => 'Length', 'options' => array(41 => 'Short')),
	);
}

function product_choice_test_looks()
{
	return array(
		1 => array('kind' => 'color', 'options' => array(
			11 => array('id' => '11', 'color' => 'dc3545', 'color2' => '', 'image_name' => ''),
			12 => array('id' => '12', 'color' => '000000', 'color2' => 'ffcc00', 'image_name' => ''),
			13 => array('id' => '13', 'color' => '', 'color2' => '', 'image_name' => ''),
		)),
		2 => array('kind' => 'button', 'options' => array()),
	);
}

function test_product_choice_mark_of_each_kind()
{
	pg_assert_same('<span class="pg-attr-mark" style="background:#dc3545" aria-hidden="true"></span>', pg_product_attribute_option_mark('color', array('color' => 'dc3545', 'color2' => '')));
	pg_assert_contains('linear-gradient(135deg,#000000 50%,#ffcc00 50%)', pg_product_attribute_option_mark('color', array('color' => '000000', 'color2' => 'ffcc00')));
	pg_assert_same('<img class="pg-attr-mark" src="/oak%20a.jpg" alt="" width="44" height="44" loading="lazy">', preg_replace('/\?v=\d+/', '', pg_product_attribute_option_mark('swatch', array('image_name' => 'oak a.jpg'), '/')));

	foreach (array(array('color', array('color' => '')), array('color', array()), array('swatch', array('image_name' => '')), array('button', array('color' => 'dc3545')), array('text', array('color' => 'dc3545'))) as $case) {
		pg_assert_same('', pg_product_attribute_option_mark($case[0], $case[1]), json_encode($case));
	}
}

// A stored value reaches a style attribute only as six hexadecimal digits.
function test_product_choice_color_is_never_markup()
{
	foreach (array('red;x:url(//a)', 'dc3545;', "dc3545\n", '"><script>', '#dc3545', 'fff') as $bad) {
		pg_assert_same('', pg_product_attribute_option_mark('color', array('color' => $bad)), json_encode($bad));
		pg_assert_same('<span class="pg-attr-mark" style="background:#dc3545" aria-hidden="true"></span>', pg_product_attribute_option_mark('color', array('color' => 'dc3545', 'color2' => $bad)), 'second: ' . json_encode($bad));
	}

	$label = pg_product_attribute_option_label('color', array('label' => '"><b>x', 'color' => 'dc3545'), 'a"b');
	pg_assert_same(false, strpos($label, '<b>'), 'the label is escaped in the text and in the title');
	pg_assert_contains('for="a&quot;b"', $label);
}

function test_product_choice_without_its_look_is_a_button()
{
	pg_assert_same('<label class="pg-attr-option pg-attr-button x" for="r"><span class="pg-attr-name">Natural</span></label>', pg_product_attribute_option_label('color', array('label' => 'Natural', 'color' => ''), 'r', 'x'));
	pg_assert_same('<label class="pg-attr-option pg-attr-button" for="r"><span class="pg-attr-name">S</span></label>', pg_product_attribute_option_label('button', array('label' => 'S'), 'r'));
	pg_assert_contains('<label class="pg-attr-option pg-attr-color" for="r" title="Red">', pg_product_attribute_option_label('color', array('label' => 'Red', 'color' => 'dc3545'), 'r'));
}

// A shop with only text attributes: the output of every style as it was
// before attributes had kinds (sha1 of it), and no read for the looks.
function test_product_choice_text_only_shop_is_byte_for_byte()
{
	$vattrs = product_choice_test_vattrs();
	$were = array(
		'select'       => '71db8c3b628f8edbe94200906f566475e0e694d9',
		'radio'        => '007f07df2d309957d3f1a0976e7a9a365c0b0f60',
		'button_group' => '8ada9ce396b6e941beb799eb90e5e6a67a2da908',
		'button_list'  => 'bc9bed33c95e50ccecb9070584423f892eab9205',
		'checkbox'     => '007f07df2d309957d3f1a0976e7a9a365c0b0f60',
	);

	product_choice_test_kinds(array(1 => array(), 2 => array('kind' => 'number'), 4 => array('kind' => 'yesno')), function () use ($vattrs, $were) {
		$looks = pg_product_attribute_looks($vattrs);
		pg_assert_same(array(), $looks, 'a text, a number and a yes or no are lists');
		$sample = pg_product_attribute_canvas_sample();
		pg_assert_false(isset($sample['kinds']) || isset($sample['styles']), 'and the canvas draws its list');
		pg_assert_same(array('number' => true, 'yesno' => true), $sample['filters'], 'with the filters of the Catalog List');

		foreach ($were as $style => $sha1) {
			$html = 'a' . product_choice_test_marker(array('renderStyle' => $style)) . 'b' . product_choice_test_marker(array('renderStyle' => $style, 'itemClass' => 'i', 'controlClass' => 'c'));
			pg_assert_same($sha1, sha1(_civ_expand_variant_attr_markers($html, $vattrs, array(1 => 12, 2 => 21), $looks)), $style);
		}
	});
}

function test_product_choice_group_is_a_radio_group()
{
	$html = _civ_expand_variant_attr_markers(product_choice_test_marker(array()) . product_choice_test_marker(array()), product_choice_test_vattrs(), array(1 => 12, 2 => 21), product_choice_test_looks());

	pg_assert_same(4, substr_count($html, 'role="radiogroup"'), 'Colour and Size, in both copies');
	pg_assert_contains('role="radiogroup" aria-labelledby="pg_civ_attr_1_label" data-pg-civ-attr-control="1"', $html);
	pg_assert_same(3, substr_count($html, 'name="attribute_1" '), 'one name, so one tab stop');
	pg_assert_same(3, substr_count($html, 'name="attribute_1_2" '), 'the second copy is a group of its own');
	pg_assert_same(4, substr_count($html, ' checked>'), 'one chosen in each');
	pg_assert_contains('id="pg_civ_attr_1_12" value="12" data-pg-civ-attr-mirror="1" autocomplete="off" checked>', $html);
	pg_assert_contains('<span class="pg-attr-chosen pg-attr-colon" data-pg-civ-attr-chosen="1" aria-live="polite">Black &amp; yellow</span>', $html);
	pg_assert_contains('<span class="pg-attr-chosen" data-pg-civ-attr-chosen="2" aria-live="polite">S</span>', $html, 'a title that ends with a colon gets no second one');
	pg_assert_same(2, substr_count($html, 'aria-live'), 'the second copy is not said again');
	pg_assert_contains('pg-attr-button" for="pg_civ_attr_1_13"', $html, 'a color without its color');
	pg_assert_contains('<select class="form-select pg-civ-variant-attr', $html, 'Length stays a list');

	preg_match_all('/\bid="([^"]+)"/', $html, $ids);
	pg_assert_same(count($ids[1]), count(array_unique($ids[1])), 'no id twice');
}

// A style the designer chose draws every attribute in it.
function test_product_choice_designers_style_wins()
{
	foreach (array('radio', 'button_group', 'button_list') as $style) {
		$marker = product_choice_test_marker(array('renderStyle' => $style));
		pg_assert_same(
			_civ_expand_variant_attr_markers($marker, product_choice_test_vattrs(), array(1 => 11)),
			_civ_expand_variant_attr_markers($marker, product_choice_test_vattrs(), array(1 => 11), product_choice_test_looks()),
			$style
		);
	}
}

function test_product_choice_canvas_draws_the_same()
{
	$props = array(array('renderStyle' => 'select'), array('renderStyle' => 'select', 'itemClass' => 'x', 'controlClass' => 'gap-1'), array('renderStyle' => 'radio'));
	$vattrs = 'v = [{ id: 1, label: "Colour", options: [[11, "Red"], [12, "Black & yellow"], [13, "Natural"]] }, { id: 2, label: "Size:", options: [[21, "S"], [22, "M"]] }, { id: 4, label: "Length", options: [[41, "Short"]] }]';
	$looks = 'l = { 1: { kind: "color", options: { 11: { color: "dc3545" }, 12: { color: "000000", color2: "ffcc00" }, 13: {} } }, 2: { kind: "button" } }';
	$drawn = catalog_closed_blocks_test_run('(' . $vattrs . ', ' . $looks . ', [' . implode(', ', array_map(function ($p) {
		return '_sdVariantAttrHtml(_sdVariantAttrCfg(' . json_encode($p) . '), v, { 1: 12, 2: 21 }, l)';
	}, $props)) . '])');

	if ($drawn === null) {
		return;
	}

	foreach ($props as $i => $p) {
		$marker = product_choice_test_marker($p + array('labelClass' => 'form-label fw-semibold'));
		pg_assert_same(_civ_expand_variant_attr_markers($marker, product_choice_test_vattrs(), array(1 => 12, 2 => 21), product_choice_test_looks()), $drawn[$i], json_encode($p));
	}
}

function test_product_choice_canvas_sample_is_the_shops_kinds()
{
	product_choice_test_kinds(array(1 => array('kind' => 'color'), 2 => array('kind' => 'text'), 9 => array('kind' => 'swatch', 'role' => 'quality')), function () {
		$sample = pg_product_attribute_canvas_sample();
		pg_assert_same(array('color' => true), $sample['kinds'], 'a quality is no choice');
		pg_assert_contains('.pg-attr-options{', $sample['styles']);
		pg_assert_same(array('kinds', 'styles'), array_keys($sample), 'no filter of a kind the shop has not');
	});
}

function test_product_choice_quality_words_get_their_marks()
{
	$row = function ($option, $label) {
		return array('product_id' => '7', 'attribute_id' => '9', 'name' => 'Fits', 'label' => '', 'option_id' => $option, 'option_label' => $label, 'no_value' => '0', 'sort_order' => '1', 'option_sort' => $option);
	};

	product_choice_test_kinds(array(9 => array('kind' => 'color', 'role' => 'quality', 'several' => '1')), function () use ($row) {
		$rows = array($row('91', 'Oak & ash'), $row('92', 'Snow'));
		$plain = pg_sw_list_product_attr_rows(pg_product_several_fold_rows($rows));
		pg_assert_same(array(array('__attr_name' => 'Fits', '__attr_value' => 'Oak & ash, Snow')), $plain, 'no marks, the row as before');

		$drawn = pg_sw_list_product_attr_rows(pg_product_several_fold_rows($rows, array(91 => '<i></i>')));
		pg_assert_same('Oak & ash, Snow', $drawn[0]['__attr_value']);
		pg_assert_same('<i></i>Oak &amp; ash, Snow', $drawn[0]['attr_value_drawn'], 'the words are escaped, the mark is not');

		$others = pg_sw_list_product_attr_rows(pg_product_several_fold_rows($rows, array(55 => '<i></i>')));
		pg_assert_same($plain, $others, 'another option\'s mark');
	});
}

// The mark goes where the value is a text; an attribute, a format and an
// element that holds text alone keep the plain value.
function test_product_choice_quality_marks_stay_in_the_text()
{
	$t = '^^__attr_value^^';
	pg_assert_same(
		'<dd title="' . $t . '" data-a=\'>' . $t . '\'>D</dd><option>' . $t . '</option><b>' . $t . '%%upper%%</b> D',
		pg_sw_lists_draw_values('<dd title="' . $t . '" data-a=\'>' . $t . '\'>' . $t . '</dd><option>' . $t . '</option><b>' . $t . '%%upper%%</b> ' . $t, $t, 'D')
	);
	pg_assert_same('<b>x</b>', pg_sw_lists_draw_values('<b>x</b>', $t, 'D'));
}

// The controls of attributes 8 (radios drawn by kind, or in the style of
// $class) and 9 (a list) for the fake page of the variant script.
function product_choice_test_controls($class)
{
	$more = array(
		array('tag' => 'span', 'attrs' => array('data-pg-civ-attr-chosen' => '8'), 'kids' => array('S')),
		array('tag' => 'select', 'attrs' => array('class' => 'pg-civ-variant-attr d-none', 'data-pg-civ-attr' => '8', 'data-list' => '81'), 'kids' => array()),
	);

	foreach (array('81' => 'S', '82' => 'M', '83' => 'L') as $id => $name) {
		$more[] = array('tag' => 'input', 'attrs' => array('data-option' => '', 'type' => 'radio', 'id' => 'r' . $id, 'value' => $id, 'class' => 'pg-civ-variant-attr-radio', 'data-pg-civ-attr-mirror' => '8') + (($id == 81) ? array('checked' => '') : array()));
		$more[] = array('tag' => 'label', 'attrs' => array('for' => 'r' . $id, 'class' => $class), 'kids' => array($name));
	}

	$more[] = array('tag' => 'select', 'attrs' => array('class' => 'pg-civ-variant-attr', 'data-pg-civ-attr' => '9', 'data-list' => '91'), 'kids' => array(
		array('tag' => 'option', 'attrs' => array('data-option' => '', 'value' => '91'), 'kids' => array('Short')),
		array('tag' => 'option', 'attrs' => array('data-option' => '', 'value' => '92'), 'kids' => array('Long')),
	));

	return $more;
}

// Runs the variant script with the variants $sets, each its options of the
// attributes 7, 8 and 9; the first is the one shown.
function product_choice_test_script($sets, $class = 'pg-attr-option pg-attr-button', $picks = array('72'))
{
	$products = array();

	foreach ($sets as $i => $set) {
		$products[] = array('attrs' => array('7' => $set[0], '8' => $set[1], '9' => $set[2])) + civ_variants_text_test_variant($i + 1, $set[0]);
	}

	$r = civ_variants_text_test_run(array(), array('placed' => true, 'picks' => $picks, 'more' => product_choice_test_controls($class), 'payload' => array(
		'attrs' => array(
			'7' => array('label' => 'Colour', 'options' => array('71' => 'Oak', '72' => 'Walnut')),
			'8' => array('label' => 'Size', 'options' => array('81' => 'S', '82' => 'M', '83' => 'L')),
			'9' => array('label' => 'Length', 'options' => array('91' => 'Short', '92' => 'Long')),
		),
		'products' => $products,
		'default_selection' => array('7' => $sets[0][0], '8' => $sets[0][1], '9' => $sets[0][2]),
	)));

	if ($r !== null) {
		pg_assert_false(isset($r['error']), 'the script runs: ' . (isset($r['error']) ? $r['error'] : ''));
		pg_assert_same(array(), $r['errors'], 'every selector the script asked for was understood');
	}

	return $r;
}

function test_product_choice_script_closes_what_no_variant_has()
{
	$r = product_choice_test_script(array(array(71, 81, 91), array(72, 82, 91), array(71, 83, 92)));

	if ($r === null) {
		return;
	}

	$load = $r['load']['options'];
	pg_assert_same(array(false, 'S', '', 'pg-attr-option pg-attr-button', ''), $load['81']);
	pg_assert_same(array(true, 'M (Not available with Oak)', 'M (Not available with Oak)', 'pg-attr-option pg-attr-button pg-attr-closed', ''), $load['82']);
	pg_assert_same(false, $load['83'][0], 'Oak comes in L');
	pg_assert_same(array(true, 'Long (Not available with S)'), array_slice($load['92'], 0, 2), 'the one choice that rules it out is named');
	pg_assert_same(false, $load['91'][0]);

	$pick = $r['pick']['options'];
	pg_assert_same(array(true, 'S (Not available with Walnut)'), array_slice($pick['81'], 0, 2), 'the choice that no longer fits stays, closed');
	pg_assert_same(array(false, 'M', '', 'pg-attr-option pg-attr-button', ''), $pick['82'], 'opened again, its name as before');
	pg_assert_same(true, $pick['83'][0]);
	pg_assert_same(array(true, 'Long (Not available with Walnut)'), array_slice($pick['92'], 0, 2), 'the size that does not fit is not held against it');
	pg_assert_same('Nothing fits.', $r['pick']['notice'][2]);
}

function test_product_choice_script_names_all_when_none_alone_rules_it_out()
{
	$r = product_choice_test_script(array(array(71, 81, 91), array(71, 82, 92), array(72, 81, 92)), 'btn');

	if ($r === null) {
		return;
	}

	pg_assert_same('Long (Not available with Oak, S)', $r['load']['options']['92'][1]);
	pg_assert_same('line-through', $r['load']['options']['83'][4], 'a style without the rule draws its own line');
	pg_assert_same(array('S'), $r['pick']['chosen']);
	pg_assert_same(false, $r['pick']['options']['92'][0]);
}

// The first attribute is never closed: another color can always be chosen.
function test_product_choice_script_keeps_the_first_attribute_open()
{
	$r = product_choice_test_script(array(array(71, 81, 91), array(72, 82, 92)), 'pg-attr-option', array('72', '71'));

	if ($r === null) {
		return;
	}

	pg_assert_same($r['load']['options'], $r['steps'][1]['pick']['options'], 'there and back, the same options open');
}

// A deleted picture and one in a folder that is not public are not in the
// list of open ones: the option is then a button with its label.
function test_product_choice_picture_a_visitor_cannot_open_is_a_button()
{
	$rows = pg_product_attribute_open_pictures(array(
		array('id' => 1, 'image_name' => 'Open.jpg'),
		array('id' => 2, 'image_name' => 'closed.jpg'),
		array('id' => 3, 'image_name' => 'https://example.com/a.jpg'),
		array('id' => 4, 'image_name' => ''),
	), array('open.jpg' => true));
	pg_assert_same(array('Open.jpg', '', 'https://example.com/a.jpg', ''), array_column($rows, 'image_name'));

	$label = pg_product_attribute_option_label(PG_ATTRIBUTE_KIND_SWATCH, $rows[1] + array('label' => 'Oak'), 'x');
	pg_assert_same('<label class="pg-attr-option pg-attr-button" for="x"><span class="pg-attr-name">Oak</span></label>', $label);
}
