<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts of the product attribute form that say what an attribute is
 * (includes/forms/product_attribute_kind_cards.php) and an option drawn small
 * (includes/fn/product_attribute_sample.php): a save that changes nothing
 * asks for nothing, what belongs to another use or kind is not read, where a
 * refusal stands, and an option without its color or picture is a button.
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
require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_kind_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');

// What the form asks to change: drawn with $stored, posted as drawn but for
// $changed (null leaves a field out, as an unticked switch).
function product_attribute_kind_form_test_sent($stored, $changed = array())
{
	$stored = pg_product_attribute_settings_of($stored);
	$form = new liveform('product_attribute_kind_form_test');
	$form->remove_form();
	$posted = $changed + array(
		'kinds_shown' => json_encode($stored),
		'role' => $stored['role'],
		'kind' => $stored['kind'],
		'meaning' => $stored['meaning'],
		'unit' => $stored['unit'],
		'view_list' => ($stored['view_list'] === PG_ATTRIBUTE_VIEW_OFF) ? PG_ATTRIBUTE_VIEW_SWITCH : $stored['view_list'],
		'view_in_lists' => ($stored['view_list'] === PG_ATTRIBUTE_VIEW_OFF) ? null : '1',
		'view_product' => $stored['view_product'] ? '1' : null,
		'several' => $stored['several'] ? '1' : null,
	);

	foreach ($posted as $field => $value) {
		if ($value !== null) {
			$form->assign_field_value($field, $value);
		}
	}

	$sent = pg_product_attribute_form_settings_posted($form);
	$form->remove_form();

	return $sent;
}

function test_product_attribute_kind_form_unchanged_asks_nothing()
{
	foreach (pg_product_attribute_roles() as $role) {
		foreach (pg_product_attribute_kinds() as $kind) {
			foreach (pg_product_attribute_view_lists() as $list) {
				foreach (array('0', '1') as $on) {
					$stored = array('role' => $role, 'kind' => $kind, 'view_list' => $list, 'view_product' => $on, 'several' => $on, 'unit' => 'cm', 'meaning' => 'size');
					pg_assert_same(array(), product_attribute_kind_form_test_sent($stored), implode(' ', $stored));
				}
			}
		}
	}
}

function test_product_attribute_kind_form_sends_what_changed()
{
	$sent = 'product_attribute_kind_form_test_sent';

	pg_assert_same(array('role' => 'quality'), $sent(array(), array('role' => 'quality')));
	pg_assert_same(array('role' => 'quality', 'several' => true), $sent(array(), array('role' => 'quality', 'several' => '1')));
	pg_assert_same(array('role' => 'quality', 'several' => false), $sent(array('role' => 'quality', 'several' => '1'), array('several' => null)), 'the mark alone would make it a choice again');
	pg_assert_same(array('kind' => 'number', 'unit' => 'W'), $sent(array(), array('kind' => 'number', 'unit' => 'W')));
	pg_assert_same(array('meaning' => ''), $sent(array('meaning' => 'color'), array('meaning' => '')), 'a meaning can be taken away');

	$view = array('role' => 'view');
	pg_assert_same(array('view_list' => 'off'), $sent($view, array('view_in_lists' => null)));
	pg_assert_same(array('view_list' => 'hover'), $sent($view, array('view_list' => 'hover')));
	pg_assert_same(array('view_product' => false), $sent($view, array('view_product' => null)));
	pg_assert_same(array('view_list' => 'switch'), $sent($view + array('view_list' => 'off'), array('view_in_lists' => '1')));
}

// A part that was not on the screen changes nothing, whatever it posts.
function test_product_attribute_kind_form_reads_only_what_was_shown()
{
	$sent = 'product_attribute_kind_form_test_sent';

	pg_assert_same(array(), $sent(array(), array('several' => '1', 'unit' => 'cm', 'view_in_lists' => null, 'view_product' => null)), 'a choice of the kind text');
	pg_assert_same(array('role' => 'choice'), $sent(array('role' => 'quality', 'several' => '1'), array('role' => 'choice')), 'the mark goes with the quality by itself');

	$typed = array(array('id' => '4', 'label' => 'Red', 'color' => '#d32f2f', 'color2' => '', 'image_name' => 'red.jpg'));
	$plain = array('id' => 4, 'label' => 'Red', 'no_value' => '');
	$fields = pg_product_attribute_form_kind_fields();
	pg_assert_same(array($plain), pg_product_attribute_form_clean_options($typed), 'a kind that shows no field for them');
	pg_assert_same(array($plain + array('color' => '#d32f2f', 'color2' => '')), pg_product_attribute_form_clean_options($typed, $fields['color']));
	pg_assert_same(array($plain + array('image_name' => 'red.jpg')), pg_product_attribute_form_clean_options($typed, $fields['swatch']));
	pg_assert_same(array($plain), pg_product_attribute_form_clean_options(array(array('id' => 4, 'label' => 'Red')), $fields['color']), 'nothing sent, nothing emptied');
}

// The browser's color box always holds a color, so only the text is posted.
function test_product_attribute_kind_form_an_empty_color_stays_empty()
{
	$html = pg_product_attribute_color_field('option_color', 'Color');
	pg_assert_same(1, substr_count($html, 'name="'), 'one of the two is a field');
	pg_assert_true((bool) preg_match('/<input type="text"[^>]* name="option_color" value=""/', $html), 'the text box, empty');
	pg_assert_false((bool) preg_match('/<input type="color"[^>]* name=/', $html), 'the color box has no name');
	pg_assert_contains('value="#D32F2F"', pg_product_attribute_color_field('option_color', 'Color', 'D32F2F'));
	pg_assert_same('', pg_product_attribute_color(''), 'and is stored as none');
}

function test_product_attribute_kind_form_typed_comes_back()
{
	$typed = json_encode(array(array('id' => '', 'label' => 'Red', 'no_value' => '', 'color' => 'red</script>', 'color2' => array('x'), 'image_name' => 'red.jpg')));
	$back = json_decode(pg_product_attribute_form_output_options($typed), true);
	pg_assert_same(array(array('id' => '', 'label' => 'Red', 'no_value' => '', 'color' => 'red</script>', 'image_name' => 'red.jpg')), $back, 'as typed, a list in place of a text left out');
	pg_assert_false(strpos(pg_product_attribute_form_output_options($typed), '<') !== false, 'and closes no script');
}

function test_product_attribute_kind_form_refusal_stands_at_its_field()
{
	$quality = pg_product_attribute_settings_of(array('role' => 'quality', 'several' => '1'));
	$problem = array('field' => 'role');

	pg_assert_same('several', pg_product_attribute_form_problem_field($problem, array('role' => 'quality', 'several' => false), $quality), 'only the mark was changed');
	pg_assert_same('role', pg_product_attribute_form_problem_field($problem, array('role' => 'choice'), $quality));
	pg_assert_same('kind', pg_product_attribute_form_problem_field(array('field' => 'kind'), array('kind' => 'number'), $quality));

	$form = new liveform('product_attribute_kind_form_test');
	$form->remove_form();
	pg_assert_same('', pg_product_attribute_form_error($form, 'kind'));
	$form->mark_error('kind', h('The option <S> is no number.'));
	pg_assert_contains('id="kind_error">The option &lt;S&gt; is no number.</div>', pg_product_attribute_form_error($form, 'kind'));
	$form->remove_form();
}

function test_product_attribute_kind_form_a_view_offers_text_and_buttons()
{
	$form = new liveform('product_attribute_kind_form_test');
	$form->remove_form();
	$html = pg_product_attribute_form_kind($form, pg_product_attribute_settings_of(array('role' => 'view')));

	preg_match_all('/form-field-card"([^>]*)>\s*<input class="radio" type="radio" name="kind" value="(\w+)"/', $html, $found);
	$shown = array();

	foreach ($found[2] as $index => $kind) {
		if (strpos($found[1][$index], ' hidden') === false) {
			$shown[] = $kind;
		}
	}

	pg_assert_same(pg_product_attribute_kinds(), $found[2], 'every kind is in the form for the script');
	pg_assert_same(pg_product_attribute_role_kinds('view'), $shown, 'a view shows its own');
}

// The button that takes the pictures off is drawn with the refusal it
// answers, asks first, and the door holds the rows of nothing but a view.
function test_product_attribute_kind_form_takes_pictures_off()
{
	$form = new liveform('product_attribute_kind_form_test');
	$form->remove_form();
	$view = pg_product_attribute_settings_of(array('role' => 'view'));

	pg_assert_false(strpos(pg_product_attribute_form_role($form, $view, $view, array(), ''), 'submit_take_pictures') !== false, 'nothing in the way, no button');
	$html = pg_product_attribute_form_role($form, $view, $view, array(), 'Two products.');
	pg_assert_true((bool) preg_match('/data-pg-attr-roles="choice quality" hidden>\s*<div[^>]*>Two products\.<\/div>\s*<button type="submit" name="submit_take_pictures"[^>]* data-confirm-content="/', $html), 'under the refusal, for another use alone');
	pg_assert_contains(' data-pg-attr-roles="choice quality">', pg_product_attribute_form_role($form, array('role' => 'choice') + $view, $view, array(), 'Two products.'));

	$form->mark_error('role', 'Two products.');
	pg_assert_same(1, substr_count(pg_product_attribute_form_role($form, array('role' => 'choice') + $view, $view, array(), 'Two products.'), 'Two products.'), 'the sentence stands once');
	$form->remove_form();

	$write = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
	$start = strpos($write, 'function pg_product_attribute_pictures_take_off(');
	$body = substr($write, $start, strpos($write, "\n}", $start) - $start);
	pg_assert_true(strpos($body, 'several_lock()') < strpos($body, 'pg_product_attribute_settings(true)'), 'read again under the lock');
	pg_assert_true(strpos($body, 'PG_ATTRIBUTE_ROLE_VIEW') < strpos($body, 'DELETE FROM'), 'a view alone');
	pg_assert_contains("image_name <> ''", $body, 'the rows with a picture alone');
}

function test_product_attribute_sample_draws_by_the_kind()
{
	$red = array('label' => 'Red "1"', 'color' => 'D32F2F', 'color2' => '', 'image_name' => '');

	$dot = pg_product_attribute_sample('color', $red);
	pg_assert_contains('style="--pg-option-1: #D32F2F"', $dot);
	pg_assert_contains('<span class="visually-hidden">Red &quot;1&quot;</span>', $dot, 'the label is the dot\'s name');
	pg_assert_contains('--pg-option-2: #FFFFFF', pg_product_attribute_sample('color', array('color2' => 'FFFFFF') + $red));

	foreach (array('color', 'swatch', 'button') as $kind) {
		pg_assert_same('<span class="pg-option-sample pg-option-sample-button">M</span>', pg_product_attribute_sample($kind, array('label' => 'M')), $kind . ' without its thing');
	}

	pg_assert_same('60 cm', pg_product_attribute_sample('number', array('label' => '60'), 'cm'));
	pg_assert_same('S &lt;b&gt;', pg_product_attribute_sample('text', array('label' => 'S <b>'), 'cm'), 'a unit is a number\'s');

	$many = array_map(function ($number) {
		return array('label' => 'O' . $number);
	}, range(1, 8));
	$html = pg_product_attribute_samples('text', $many);
	pg_assert_same(0, strpos($html, 'O1, O2, O3, O4, O5 '));
	pg_assert_contains('>+3<', $html);
	pg_assert_contains(', O6, O7, O8</span>', $html, 'the rest is found by the list\'s search');
	pg_assert_false(strpos(pg_product_attribute_samples('text', array_slice($many, 0, 5)), '+') !== false);
	pg_assert_same('', pg_product_attribute_samples('color', array()));
}

function test_product_attribute_list_says_kind_and_use()
{
	$row = array('id' => 4, 'name' => 'Light', 'label' => '', 'options' => array('Lit', 'Unlit'), 'created_timestamp' => 1700000000, 'last_modified_timestamp' => 1700000000, 'created_username' => '', 'last_modified_username' => '');
	$drawn = array(array('label' => 'Lit'), array('label' => 'Unlit'));
	$words = pg_product_attribute_words();

	pg_assert_same(array('name', 'label', 'options', 'created', 'last_modified'), array_keys(pg_product_attribute_list_cells($row, array())), 'a site without the columns');
	pg_assert_same(array('name', 'label', 'options', 'created', 'last_modified'), array_keys(pg_product_attribute_list_columns()));

	$cells = pg_product_attribute_list_cells($row + array('setting' => pg_product_attribute_settings_of(array('role' => 'view', 'kind' => 'button')), 'drawn' => $drawn), array());
	pg_assert_same(array('name', 'label', 'kind', 'role', 'options', 'created', 'last_modified'), array_keys($cells));
	pg_assert_same('<span class="pg-pill pg-tone-gray">' . h($words['button']) . '</span>', $cells['kind']['html']);
	pg_assert_same('<span class="pg-pill pg-tone-teal">' . h($words['view']) . '</span>', $cells['role']['html'], 'a view stands out');
	pg_assert_contains('pg-option-sample-button', $cells['options']['html']);

	$cells = pg_product_attribute_list_cells($row + array('setting' => pg_product_attribute_settings_of(array()), 'drawn' => $drawn), array());
	pg_assert_same(h($words['choice']), $cells['role']['html']);
	pg_assert_same('Lit, Unlit', $cells['options']['html'], 'text options read as before');
}

// The script draws a typed option as the server draws a stored one, by the
// same classes, and names no kind or use itself (color, text and button are also
// a column, an input's and a button's type).
function test_product_attribute_kind_form_script_names_no_value()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($script, 'function init_product_attribute_options(');
	$init = substr($script, $start, strpos($script, 'function init_product_attributes(') - $start);

	foreach (array("'pg-option-sample pg-option-sample-' + as", "'--pg-option-1'", "'--pg-option-2'", 'visually-hidden') as $part) {
		pg_assert_contains($part, $init);
	}

	pg_assert_contains("text(title.replace(/[\\s:]+$/, '') + ':')", $init, 'a label saved as "Color:" has one colon');

	foreach (array_diff(array_merge(pg_product_attribute_kinds(), pg_product_attribute_roles(), pg_product_attribute_view_lists()), array('color', 'text', 'button')) as $value) {
		pg_assert_false((bool) preg_match('/[\'"]' . $value . '[\'"]/', $init), $value . ' is not written in the script');
	}
}
