<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product attribute form shared by the create and the edit
 * screens (includes/forms/product_attribute_form.php): the options list
 * the form starts with, and that both screens use the shared form.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');

function test_product_attribute_form_output_options()
{
	$empty = '[{label: ""},{label: ""}]';

	pg_assert_same($empty, pg_product_attribute_form_output_options(''), 'nothing posted starts with two empty options');
	pg_assert_same($empty, pg_product_attribute_form_output_options('[]'), 'an empty list starts with two empty options');
	pg_assert_same($empty, pg_product_attribute_form_output_options('not json'), 'a broken list starts with two empty options');
	pg_assert_same('[{"id":"4","label":"Red","no_value":""}]', pg_product_attribute_form_output_options('[{"id":4,"label":"Red","extra":"x"}]'), 'a list keeps only id, label and no value');

	$output = pg_product_attribute_form_output_options('[{"id":"","label":"M </script><b id=\\"x\\">\'&","no_value":"1"}]');
	pg_assert_false(strpos($output, '<') !== false || strpos($output, '>') !== false, 'no tag survives into the script');
	pg_assert_false(strpos($output, "'") !== false || strpos($output, '&') !== false, 'no quote or ampersand survives into the script');
	$decoded = json_decode($output, true);
	pg_assert_same('M </script><b id="x">\'&', $decoded[0]['label'], 'the posted label comes back unchanged');
	pg_assert_same('1', $decoded[0]['no_value'], 'the no value flag comes back');
}

function test_product_attribute_form_clean_options()
{
	$clean = pg_product_attribute_form_clean_options(array(
		array('id' => '', 'label' => ' Red ', 'no_value' => ''),
		array('id' => '', 'label' => '', 'no_value' => ''),
		array('id' => '7', 'label' => '   ', 'no_value' => '1'),
		array('id' => '9', 'label' => 'Blue', 'no_value' => '1'),
		'junk',
	));

	pg_assert_same(array(
		array('id' => 0, 'label' => 'Red', 'no_value' => ''),
		array('id' => 9, 'label' => 'Blue', 'no_value' => '1'),
	), $clean, 'labels are trimmed and blank rows dropped');
	pg_assert_same(array(), pg_product_attribute_form_clean_options(array(array('label' => ''), array('label' => ' '))), 'only blank rows leave nothing');
	pg_assert_same(array(), pg_product_attribute_form_clean_options('x'), 'no list leaves nothing');
}

function test_product_attribute_form_duplicate_label()
{
	pg_assert_same('', pg_product_attribute_form_duplicate_label(array(array('label' => 'S'), array('label' => 'M'))), 'different labels pass');
	pg_assert_same('S', pg_product_attribute_form_duplicate_label(array(array('label' => 'S'), array('label' => 'S'))), 'the same label is found');
	pg_assert_same('kırmızı', pg_product_attribute_form_duplicate_label(array(array('label' => 'Kırmızı'), array('label' => 'kırmızı'))), 'case is ignored');
	pg_assert_same('ÇİÇEK', pg_product_attribute_form_duplicate_label(array(array('label' => 'çiçek'), array('label' => 'ÇİÇEK'))), 'case is ignored beyond ASCII');
	pg_assert_same('KIRMIZI', pg_product_attribute_form_duplicate_label(array(array('label' => 'Kırmızı'), array('label' => 'KIRMIZI'))), 'a Turkish dotless capital I is ı');
	pg_assert_same('ivory', pg_product_attribute_form_duplicate_label(array(array('label' => 'IVORY'), array('label' => 'ivory'))), 'an English capital I is still i');
	pg_assert_same('', pg_product_attribute_form_duplicate_label(array(array('label' => 'Kirmizi'), array('label' => 'Kırmızı'))), 'i and ı are different letters');
}

function test_product_attribute_form_label_taken()
{
	$existing = array('Kırmızı "q"', 'Mavi', 'IVORY');

	pg_assert_same(true, pg_product_attribute_form_label_taken('KIRMIZI "Q"', $existing), 'Turkish capitals');
	pg_assert_same(true, pg_product_attribute_form_label_taken('MAVİ', $existing), 'dotted capital');
	pg_assert_same(true, pg_product_attribute_form_label_taken('ivory', $existing), 'English capitals');
	pg_assert_same(false, pg_product_attribute_form_label_taken('Yeşil', $existing), 'a new label');
	pg_assert_same(false, pg_product_attribute_form_label_taken('Kırmızı', array()), 'no options yet');
}

function test_product_attribute_edit_screen_scopes_options()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_attribute.php');

	pg_assert_contains('SET default_option_id = 0', $source, 'a removed option is no product group default any more');
	pg_assert_contains('AND (product_attribute_id = ?)', $source, 'option updates stay on the edited attribute');
	pg_assert_contains("\$liveform->get_field_value('name')", substr($source, strpos($source, 'was modified') - 400, 500), 'the log names the new name');
}

function test_product_attribute_form_screens_use_shared_form()
{
	foreach (array('add_product_attribute.php', 'edit_product_attribute.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('includes/forms/product_attribute_form.php', $source, $file . ' loads the form');
		pg_assert_contains('pg_product_attribute_form_cards($liveform', $source, $file . ' prints the shared cards');
		pg_assert_contains('pg_product_attribute_form_layout(', $source, $file . ' draws the wide edit layout');
		pg_assert_false(strpos($source, '<nav class="buttons navigation') !== false, $file . ' keeps no save bar of its own');
		pg_assert_contains('pg_product_attribute_form_check($liveform, ', $source, $file . ' checks the name and options the shared way');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
		pg_assert_false(strpos($source, 'init_product_attribute_options') !== false, $file . ' keeps no copy of the cards');
	}

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
	pg_assert_contains('db_q($query, $values)', $form, 'the name check binds its values');
	pg_assert_false((bool) preg_match('/(?<![\w>$])e\s*\(/', $form), 'the form escapes no value into SQL');
}

function test_product_attribute_form_layout_columns_in_order()
{
	$html = pg_product_attribute_form_layout('<i>CARDS</i>', '<b>BUTTONS</b>');

	$cards = strpos($html, '<div class="row"><i>CARDS</i>');
	$bar = strpos($html, '<div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">');
	$buttons = strpos($html, '<b>BUTTONS</b>');

	pg_assert_true($cards !== false, 'the columns open the row');
	pg_assert_true($bar !== false && $bar > $cards, 'sticky save bar after the columns');
	pg_assert_true($buttons !== false && $buttons > $bar, 'buttons in the save bar');
	pg_assert_contains('<nav class="buttons navigation text-center mb-7"', $html, 'shared save bar component');
}

function test_product_attribute_form_cards_columns()
{
	// The cards read the screen's liveform; the source is checked so the test needs no session.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
	$start = strpos($source, 'function pg_product_attribute_form_cards(');
	$cards = substr($source, $start, strpos($source, 'function pg_product_attribute_form_layout(') - $start);

	$form = strpos($cards, '<div class="col-12 lg:col-8 2xl:col-9 order-1">');
	$options = strpos($cards, 'init_product_attribute_options(');
	$status = strpos($cards, '<div class="col-12 lg:col-4 2xl:col-3 order-2">');
	$sticky = strpos($cards, '<div class="position-sticky" style="top:3.3rem;">');

	pg_assert_true($form !== false, 'form column');
	pg_assert_true($options !== false && $options > $form, 'option list in the form column');
	pg_assert_true($status !== false && $status > $options, 'status column after the form column');
	pg_assert_true($sticky !== false && $sticky > $status, 'sticky box inside the status column');
	pg_assert_contains('id="product_attribute_summary_options"', $cards, 'option count the script keeps current');
	pg_assert_contains('is_array($usage)', $cards, 'product and group counts only on edit');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($script, 'function init_product_attribute_options(');
	$init = substr($script, $start, strpos($script, 'function init_product_attributes(') - $start);

	pg_assert_contains("#product_attribute_summary_options", $init, 'the script updates the Summary');
	pg_assert_false(strpos($init, '.parent().parent().parent()') !== false, 'buttons find their row with closest()');
}

function test_product_attribute_form_long_label()
{
	$fits = str_repeat('Ö', 255);
	$long = str_repeat('Ö', 256);

	pg_assert_same(255, pg_product_attribute_form_length($fits), 'a multibyte text is counted in characters, not bytes');
	pg_assert_same('', pg_product_attribute_form_long_label(array(array('label' => $fits), array('label' => 'Kırmızı'))), 'labels of 255 characters fit');
	pg_assert_same($long, pg_product_attribute_form_long_label(array(array('label' => 'Kırmızı'), array('label' => $long))), 'a label of 256 characters is returned');
	pg_assert_same('', pg_product_attribute_form_long_label(array()), 'no options, nothing too long');
	pg_assert_same('abcd', pg_product_attribute_form_long_label(array(array('label' => 'abc'), array('label' => 'abcd')), 3), 'the limit can be given');
}

function test_product_attribute_form_help_lines()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
	$builder = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$start = strpos($builder, 'function pg_pb_render_attribute_modal(');
	$dialog = substr($builder, $start, strpos($builder, "\n}", $start) - $start);

	foreach (array('the form' => $form, 'the dialog' => $dialog) as $where => $source) {
		$name = strpos($source, "lang('Shown in the panel only.')");
		$label = strpos($source, "lang('Shown to the customer on the product page. Left empty, the name is shown.')");
		$options = strpos($source, "lang('Turn on \\'No Thanks\\' Option for the choice that means none of the others, such as \"No gift wrap\". The shop offers it when a product of the group has no option of this attribute.')");

		pg_assert_true($name !== false, $where . ' says what Name is for');
		pg_assert_true($label !== false && $label > $name, $where . ' says what Label is for, under Name');
		pg_assert_true($options !== false && $options > $label, $where . ' says what the No Thanks option means, under the options');
		pg_assert_same(3, substr_count(substr($source, $name - 60), ($where === 'the form') ? 'class="pg-field-help"' : 'class="form-text"'), $where . ' draws the three lines as field help');
	}

	pg_assert_contains("placeholder=\"' + h(label['Option']) + '\"", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'), 'the form\'s option box reads Option');
	pg_assert_contains("placeholder=\"' + esc(label('Option')) + '\"", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js'), 'the dialog\'s option box reads Option');
}

// The edit screen's gate checks the id its load, delete and save act on,
// read from one source, never $_REQUEST.
function test_product_attribute_edit_screen_checks_handler_id()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_attribute.php');

	pg_assert_contains('$requested_product_attribute_id = $_POST ? ($_POST[\'id\'] ?? \'\') : ($_GET[\'id\'] ?? \'\');', $source, 'the id comes from the post on a submit, the address on the form');
	pg_assert_same(false, strpos($source, "\$_REQUEST['id']"), 'no $_REQUEST id is read');
	pg_assert_same(false, strpos($source, "get_field_value('id')"), 'delete and save act on the gated id');
	pg_assert_same(1, substr_count($source, "\$_POST['id']"), 'no other posted id is read');
	pg_assert_same(1, substr_count($source, "\$_GET['id']"), 'no other address id is read');
}

// The JSON action (product_attribute_action.php) reads its posted texts and
// checks their lengths with the form's helpers: a list posted as a text
// threw a TypeError (an HTML page where JSON is read), and a longer text
// was cut on save, so a name cut to an existing one passed the name check.
function test_product_attribute_form_posted_text()
{
	pg_assert_same('Color', pg_product_attribute_form_posted_text('  Color '), 'a text is trimmed');
	pg_assert_same('', pg_product_attribute_form_posted_text(array('x')), 'a list reads as nothing');
	pg_assert_same('', pg_product_attribute_form_posted_text(null), 'nothing posted reads as nothing');
	pg_assert_same('12', pg_product_attribute_form_posted_text(12), 'a number reads as its text');
}

function test_product_attribute_form_long_text()
{
	pg_assert_same('', pg_product_attribute_form_long_text('Color', 'Colour', array(array('label' => 'Red'))), 'short texts fit');
	pg_assert_same('name', pg_product_attribute_form_long_text(str_repeat('ğ', 101), '', array()), 'a name over 100 characters');
	pg_assert_same('', pg_product_attribute_form_long_text(str_repeat('ğ', 100), str_repeat('ğ', 255), array(array('label' => str_repeat('ğ', 255)))), 'the limits themselves fit, counted in characters');
	pg_assert_same('label', pg_product_attribute_form_long_text('Color', str_repeat('a', 256), array()), 'a label over 255 characters');
	pg_assert_same('option', pg_product_attribute_form_long_text('Color', '', array(array('label' => 'Red'), array('label' => str_repeat('a', 256)))), 'an option over 255 characters');

	$action = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_attribute_action.php');
	pg_assert_contains('pg_product_attribute_form_long_text(', $action, 'the action checks with the form helper');
	pg_assert_same(4, substr_count($action, 'pg_paa_check_lengths('), 'the attribute, its options and a new option are checked');
	pg_assert_false((bool) preg_match('/trim\(\$_POST|trim\(\$option_label\)/', $action), 'no posted value is trimmed unchecked');
}

// The catalog extraction offers every option label of an attribute for
// translation. It asked for a column attribute_id the options table does not
// have (it is product_attribute_id), so no option label was ever offered.
function test_product_attribute_options_reach_translation()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/content.php');

	pg_assert_same(false, strpos($source, "pg_tr_has_column('product_attribute_options', 'attribute_id')"), 'no check for a column the table lacks');
	pg_assert_contains("pg_tr_has_column('product_attribute_options', 'product_attribute_id')", $source, 'the options table is checked by its own column');
	pg_assert_contains('SELECT id, product_attribute_id AS attribute_id, label FROM product_attribute_options', $source, 'the options are read by their attribute');
}

// A quality or a view tells no variants apart: removing its option keeps no
// product from being chosen.
function test_product_attribute_form_removed_text_by_the_use()
{
	pg_assert_contains('can no longer be chosen', pg_product_attribute_form_removed_text('choice'));

	foreach (array('quality', 'view') as $role) {
		$text = pg_product_attribute_form_removed_text($role);
		pg_assert_contains('{count}', $text);
		pg_assert_false(strpos($text, 'chosen'), $role);
	}
}

// Save asks first when an option products have was removed or emptied: the
// save takes it off them, and nobody can pick them in their set any more.
function test_product_attribute_form_asks_before_an_option_in_use_goes()
{
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_attribute.php');
	pg_assert_contains('pg_product_attribute_form_option_products($id)', $edit, 'the edit screen counts the products of each option');

	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
	pg_assert_contains('json_encode((object) $option_products)', $form, 'the counts reach the script');
	pg_assert_contains('"Removed": ', $form, 'and the question');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($script, 'function init_product_attribute_options(');
	$init = substr($script, $start, strpos($script, 'function init_product_attributes(') - $start);
	pg_assert_contains("$('#submit_save').attr('data-confirm-content'", $init, 'Save asks');
	pg_assert_contains("$('#submit_save').removeAttr('data-confirm-content')", $init, 'and asks nothing when nothing in use goes');
}
