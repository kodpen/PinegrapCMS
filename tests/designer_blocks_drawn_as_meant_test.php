<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Restaurant, Wedding and Photo blocks are drawn: the
 * rule texts and the classes of the three family files. A picture cut to a
 * ratio gives up its own height, the overlap of the invitation card and the
 * line over the camera settings are not undone by a margin, the filmstrip
 * is dark in both modes, a line in the theme's colour takes the palette's
 * line shade, a round mark is as wide as it is tall, and buttons and badges
 * take their corner from the look.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function designer_blocks_drawn_test_file($family)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_blocks_' . $family . '.js');
}

function designer_blocks_drawn_test_rules($family)
{
	$part = _pg_designer_block_css_parse(designer_blocks_drawn_test_file($family));
	return $part['rules'];
}

// The class list of the first node whose classes begin with $class (a rule
// name alone, as in the list of needs, is no class list).
function designer_blocks_drawn_test_classes($family, $class)
{
	$found = preg_match('/\'(' . preg_quote($class, '/') . ' [^\']+)\'\s*[,)]/', designer_blocks_drawn_test_file($family), $m);
	pg_assert_true((bool) $found, $family . ' writes a node with ' . $class);
	return $found ? explode(' ', $m[1]) : array();
}

// A site's own picture is printed with its width and height; the height
// stands beside aspect-ratio unless the rule gives it up.
function test_designer_blocks_drawn_ratio_pictures_give_up_their_height()
{
	$seen = 0;
	foreach (array('restaurant', 'wedding', 'photo') as $family) {
		foreach (designer_blocks_drawn_test_rules($family) as $name => $css) {
			preg_match_all('/[^{}]*\bimg\s*\{([^}]*)\}/', $css, $m);
			foreach ($m[1] as $body) {
				if (strpos($body, 'aspect-ratio') === false) {
					continue;
				}
				$seen++;
				pg_assert_true((bool) preg_match('/(^|[;\s])height:\s*auto/', $body), $name . ': a picture cut to a ratio has height: auto');
			}
		}
	}
	pg_assert_same(3, $seen, 'the plate, the filmstrip and the contact sheet cut their pictures');
}

// Some looks have no shadow: 'none' inside a list of shadows drops the list.
function test_designer_blocks_drawn_plate_keeps_its_rim_without_a_shadow()
{
	$rules = designer_blocks_drawn_test_rules('restaurant');
	$plate = $rules['pg-restaurant-plate'];
	pg_assert_true((bool) preg_match('/box-shadow:\s*var\(--bs-box-shadow-lg\);/', $plate), 'the look\'s shadow stands alone');
	pg_assert_true((bool) preg_match('/border:\s*1px solid var\(--bs-border-color\);/', $plate), 'the rim is a border');
}

function test_designer_blocks_drawn_margins_leave_overlap_and_line()
{
	$invite = designer_blocks_drawn_test_classes('wedding', 'pg-wedding-invite');
	pg_assert_same(array(), array_values(preg_grep('/^(m|my|mt)-/', $invite)), 'no margin class undoes the invitation card\'s overlap');
	$rules = designer_blocks_drawn_test_rules('wedding');
	pg_assert_true(strpos($rules['pg-wedding-invite'], 'margin-top: -8rem') !== false, 'the card lies over the photo');

	$exif = designer_blocks_drawn_test_classes('photo', 'pg-photo-exif');
	pg_assert_true(in_array('mt-0', $exif, true), 'the row\'s negative margin does not lift the settings\' line into their heading');
}

function test_designer_blocks_drawn_filmstrip_is_dark_in_both_modes()
{
	$rules = designer_blocks_drawn_test_rules('photo');
	$strip = $rules['pg-photo-strip'];
	pg_assert_same(0, preg_match('/var\(--bs-(emphasis-color|body-bg|body-color)\)/', $strip), 'no colour of the strip swaps with the mode');
	pg_assert_true(strpos($strip, 'background: var(--bs-black)') !== false, 'the film is black');
	pg_assert_true((bool) preg_match('/[;\s]color: var\(--bs-white\)/', $strip), 'its captions are white');
	// The canvas wraps every node, so a child selector never matches there.
	foreach (array('pg-photo-strip', 'pg-photo-sheet') as $name) {
		pg_assert_same(false, strpos($rules[$name], '>'), $name . ' reaches its frames on the canvas too');
	}
}

// An ink primary is as dark as a dark page: a line, a ring or a bar takes
// the shade the palette keeps for lines.
function test_designer_blocks_drawn_lines_take_the_line_shade()
{
	foreach (array('restaurant', 'wedding', 'photo') as $family) {
		foreach (designer_blocks_drawn_test_rules($family) as $name => $css) {
			$rest = str_replace('var(--pg-primary-line, var(--bs-primary))', '', $css);
			// The kitchen's glow is a tint of the band, not a shape.
			$rest = str_replace('color-mix(in srgb, var(--bs-primary) 35%, var(--bs-secondary-bg))', '', $rest);
			pg_assert_same(false, strpos($rest, 'var(--bs-primary)'), $name . ' draws no line in the bare primary');
		}
	}
	pg_assert_same(false, strpos(designer_blocks_drawn_test_file('wedding'), 'border-primary '), 'the quote\'s rule is not drawn in the bare primary');
}

function test_designer_blocks_drawn_step_marks_are_round()
{
	$step = designer_blocks_drawn_test_classes('photo', 'pg-photo-step');
	pg_assert_true(in_array('rounded-circle', $step, true) && !in_array('p-2', $step, true), 'the mark is a circle without a padding of its own');
	$rules = designer_blocks_drawn_test_rules('photo');
	pg_assert_true(isset($rules['pg-photo-step']), 'the step mark\'s rule');
	pg_assert_same(1, preg_match('/width: ([\d.]+rem); height: \1;/', isset($rules['pg-photo-step']) ? $rules['pg-photo-step'] : ''), 'the mark is as wide as it is tall');
}

function test_designer_blocks_drawn_corners_come_from_the_look()
{
	foreach (array('restaurant', 'wedding', 'photo') as $family) {
		pg_assert_same(false, strpos(designer_blocks_drawn_test_file($family), 'rounded-pill'), $family . ' fixes no pill corner on a button or a badge');
	}
}

// The canvas shrinks a picture's wrapper to the picture unless the picture
// has the class, so a small picture would not fill its place there.
function test_designer_blocks_drawn_pictures_fill_their_place_on_the_canvas()
{
	pg_assert_same(1, preg_match('/kit\.img\(\'restaurant-plate\',.*\'w-100\'\)/', designer_blocks_drawn_test_file('restaurant')), 'the dish fills its plate');
	$photo = designer_blocks_drawn_test_file('photo');
	pg_assert_same(1, preg_match('/kit\.img\(seed,.*\'w-100 rounded-1\'\)/', $photo), 'a picture fills its frame');
	pg_assert_same(1, preg_match('/\'pg-photo-picked w-100 rounded-1\' : \'w-100 rounded-1\'/', $photo), 'a proof fills its place');
}

// Without a palette the theme's colour is 3.4:1 as small text on a dark page
// and 4.3:1 on a grey band.
function test_designer_blocks_drawn_small_lines_are_readable_without_a_palette()
{
	foreach (array('restaurant', 'wedding', 'photo') as $family) {
		$js = designer_blocks_drawn_test_file($family);
		pg_assert_same(0, preg_match('/\'small [^\']*\btext-primary\b(?!-)/', $js), $family . ' writes no small text in the bare theme colour');
	}
	foreach (array('wedding' => 'See the planning services', 'photo' => 'Open the Client Area') as $family => $label) {
		pg_assert_true(strpos(designer_blocks_drawn_test_file($family), '_sdT(\'' . $label . '\'), \'#\', \'btn btn-primary ') !== false, $label . ' is a filled button on its grey band');
	}
}
