<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the choice fields of Add / Edit Submitted Form
 * (includes/forms/submitted_form_form.php): every pick list option is
 * offered, a new record checks the radio button marked as the default, and
 * the date and time captions name their boxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

// Two records, products or options with the same label are both offered:
// keyed by the label, the second one replaced the first.
function test_submitted_form_pick_list_keeps_options_with_one_label()
{
	$options = pg_submitted_form_pick_list_options(array(
		array('label' => 'Ankara', 'value' => 'R1', 'default_selected' => 0),
		array('label' => 'Ankara', 'value' => 'R2', 'default_selected' => 1),
		array('label' => '', 'value' => '', 'default_selected' => 0),
		array('label' => '', 'value' => 'X', 'default_selected' => 0),
	));

	pg_assert_same(4, count($options), 'every option is offered');
	pg_assert_same(array('R1', 'R2', '', 'X'), array_values(array_column($options, 'value')), 'in their order, with their values');
	pg_assert_same('Ankara', $options[array_keys($options)[1]]['label'], 'the label travels with the option');
	pg_assert_same(1, $options[array_keys($options)[1]]['default_selected'], 'and its default');
}

function test_submitted_form_pick_list_label_is_text()
{
	$options = pg_submitted_form_pick_list_options(array(
		array('label' => 'A & <b>B</b>', 'value' => 'ab', 'default_selected' => 0),
	));
	$option = reset($options);

	pg_assert_same('A &amp; &lt;b&gt;B&lt;/b&gt;', $option['label'], 'liveform prints option labels as they are, so the label is escaped');
}

// The site checks a radio button marked as the default (a designed form
// stores its checked radio that way); a field's default value comes first.
function test_submitted_form_radio_starts_checked()
{
	$default = array('value' => 'b', 'default_selected' => '1');
	$plain = array('value' => 'a', 'default_selected' => '0');

	pg_assert_same('checked', pg_submitted_form_radio_checked($default, ''), 'the default option is checked when the field has no default value');
	pg_assert_same('', pg_submitted_form_radio_checked($plain, ''), 'another option is not');
	pg_assert_same('checked', pg_submitted_form_radio_checked($plain, 'a'), 'the option holding the default value is checked');
	pg_assert_same('', pg_submitted_form_radio_checked($default, 'a'), 'and the marked option then is not, so only one is checked');
	pg_assert_same('', pg_submitted_form_radio_checked(array('value' => '', 'default_selected' => '0'), ''), 'an empty option is not checked by an empty start value');
}

// A date, date and time or time caption is a label for its box, so a screen
// reader names the box and a click on the caption opens it.
function test_submitted_form_date_captions_name_their_boxes()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	pg_assert_same(false, strpos($source, '<label class="form-label">\' . h($field[\'label\']) . \'</label>
                        \' . $liveform->output_field'), 'no field box follows a caption without for');
	pg_assert_true(substr_count($source, '<label class="form-label" for="\' . h($field[\'id\']) . \'">') >= 7, 'text box, text area, pick list, file upload, date, date and time and time captions point at the field');
}

// A group that posts nothing when left empty gets a hidden field before it:
// without one, a new form sent back with an error elsewhere had no entry for
// it and checked its default again, so an unticked default box was saved
// ticked. The edit screen keeps it on check box groups only, as its save
// and required checks take what the post holds.
function test_submitted_form_group_hidden_field()
{
	$hidden = '<input type="hidden" name="7" />';

	pg_assert_same($hidden, pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'check box', 'multiple' => 0), true), 'an existing form keeps a check box group in the post');
	pg_assert_same($hidden, pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'check box', 'multiple' => 0), false), 'and so does a new one');
	pg_assert_same($hidden, pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'radio button', 'multiple' => 0), false), 'a radio group on a new form');
	pg_assert_same($hidden, pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'pick list', 'multiple' => 1), false), 'a multiple pick list on a new form');
	pg_assert_same($hidden, pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'pick list', 'multiple' => 1), true), 'and on an existing one, where it can be emptied');
	pg_assert_same('', pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'radio button', 'multiple' => 0), true), 'not a radio group on an existing form');
	pg_assert_same('', pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'pick list', 'multiple' => 0), false), 'not a single pick list, which always posts');
	pg_assert_same('', pg_submitted_form_group_hidden_field(array('id' => 7, 'type' => 'text box', 'multiple' => 0), false), 'not a text box');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_same(3, substr_count($source, "' . pg_submitted_form_group_hidden_field(\$field, \$existing) ."), 'the pick list, radio and check box groups print it');
}
