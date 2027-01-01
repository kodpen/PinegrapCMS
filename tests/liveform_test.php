<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for liveform field values that arrive as arrays (?name[]=x): a field
 * that holds one value keeps its markup instead of stopping the page; a field
 * without an id prints none, and the CAPTCHA answer box has an id and a label.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

// Runs $callback with an empty session and puts the previous session back.
function _test_liveform_with_session($callback)
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	$callback(new liveform('liveform_test'));

	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
}

// A text input and a textarea keep the value they were written with when the
// session value is an array; a string value still replaces it.
function test_liveform_prepare_ignores_array_value()
{
	_test_liveform_with_session(function ($form) {
		$form->set('first_name', array('x'));
		$form->set('body', array('y'));
		$form->set('email', 'a@example.com');

		$html = $form->prepare(
			'<input type="text" name="first_name" value="kept">'
			. '<textarea name="body">kept text</textarea>'
			. '<input type="email" name="email" value="">');

		pg_assert_contains('<input type="text" name="first_name" value="kept">', $html, 'text input');
		pg_assert_contains('<textarea name="body">kept text</textarea>', $html, 'textarea');
		pg_assert_contains('value="a@example.com"', $html, 'string value');
	});
}

// Check boxes still read an array value.
function test_liveform_prepare_checks_boxes_from_array()
{
	_test_liveform_with_session(function ($form) {
		$form->set('colors', array('red'));

		$html = $form->prepare(
			'<input type="checkbox" name="colors[]" value="red">'
			. '<input type="checkbox" name="colors[]" value="blue">');

		pg_assert_contains('value="red" checked>', $html, 'matching box');
		pg_assert_contains('value="blue">', $html, 'other box');
	});
}

// output_field() shows the first value of an array and nothing for an array
// without a plain first value.
function test_liveform_output_field_first_value()
{
	_test_liveform_with_session(function ($form) {
		$form->set('first_name', array('Ann', 'Bob'));
		pg_assert_contains('value="Ann"', $form->output_field(array('type' => 'text', 'name' => 'first_name')), 'first value');

		$form->set('first_name', array(array('Ann')));
		pg_assert_contains('value=""', $form->output_field(array('type' => 'text', 'name' => 'first_name')), 'nested array');

		$form->set('first_name', array('a' => 'Ann'));
		pg_assert_contains('value=""', $form->output_field(array('type' => 'hidden', 'name' => 'first_name')), 'no first key');
	});
}

// An input written without a type and a check box written without a value are
// prepared as before (a text field, a box that compares as '') without PHP
// notices.
function test_liveform_prepare_tag_without_type_or_value()
{
	_test_liveform_with_session(function ($form) {
		$form->set('nickname', 'Ann');
		$form->set('agree', '1');

		$html = $form->prepare(
			'<input name="nickname" value="">'
			. '<input type="checkbox" name="agree">');

		pg_assert_contains('<input name="nickname" value="Ann">', $html, 'input without type');
		pg_assert_contains('<input type="checkbox" name="agree">', $html, 'box without value');
	});
}

// A field given no id prints no id attribute (an empty id="" on several
// fields is a duplicate id); a field given one prints it.
function test_liveform_output_field_without_id()
{
	_test_liveform_with_session(function ($form) {
		$types = array('text', 'number', 'hidden', 'textarea', 'password', 'file', 'checkbox', 'radio', 'select');
		foreach ($types as $type) {
			$field = array('type' => $type, 'name' => 'f_' . $type);
			if ($type === 'select') $field['options'] = array('A' => 'a');
			$html = $form->output_field($field);
			pg_assert_false(strpos($html, ' id=') !== false, $type . ' without an id');

			$field['id'] = 'my_' . $type;
			pg_assert_contains(' id="my_' . $type . '"', $form->output_field($field), $type . ' with an id');
		}
	});
}

// The CAPTCHA answer box keeps the id the classic themes style; a second
// CAPTCHA on the page numbers its own, and the question is its label.
function test_liveform_captcha_answer_id()
{
	pg_assert_same('captcha_submitted_answer', pg_captcha_answer_id(1));
	pg_assert_same('captcha_submitted_answer_2', pg_captcha_answer_id(2));
	pg_assert_same('captcha_submitted_answer', pg_captcha_answer_id(0));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	pg_assert_contains('<label class="software_captcha_question" for="captcha_submitted_answer_2">3 + 4</label><input>',
		pg_captcha_question_html('', 'captcha_submitted_answer_2', '3 + 4', '<input>'), 'the question labels the box');
	pg_assert_contains("'id' => \$answer_id,", $source, 'the box carries the id');
}

// output_field() writes every Inputmask option it is given, so a money box
// drawn through liveform takes the panel language's separators; an empty
// thousands separator is written too (no grouping, not the alias default).
function test_liveform_forwards_inputmask_options()
{
	_test_liveform_with_session(function ($form) {
		$html = $form->output_field(array('type' => 'text', 'name' => 'balance', 'id' => 'balance', 'value' => '1234,56')
			+ pg_money_mask_attributes(array('decimal' => ',', 'thousands' => '.')));

		pg_assert_contains(' data-inputmask-alias="currency"', $html, 'the alias');
		pg_assert_contains(' data-inputmask-radixPoint=","', $html, 'the decimal comma');
		pg_assert_contains(' data-inputmask-groupSeparator="."', $html, 'the thousands dot');
		pg_assert_contains(' data-inputmask-digits="2"', $html, 'two decimals');
		pg_assert_contains(' data-inputmask-digitsOptional="false"', $html, 'always shown');
		pg_assert_same(1, substr_count($html, 'data-inputmask-alias='), 'the alias written once');

		$plain = $form->output_field(array('type' => 'text', 'name' => 'rate')
			+ pg_money_mask_attributes(array('decimal' => ',', 'thousands' => '')));

		pg_assert_contains(' data-inputmask-groupSeparator=""', $plain, 'no grouping');

		$escaped = $form->output_field(array('type' => 'text', 'name' => 'x', 'data-inputmask-mask' => '"><b>'));

		pg_assert_contains(' data-inputmask-mask="&quot;&gt;&lt;b&gt;"', $escaped, 'the value escaped');
	});
}

// A field given an aria-label prints it, escaped; one without prints none, so
// the ERP line fields that pass one get a name and site forms do not change.
function test_liveform_output_field_aria_label()
{
	_test_liveform_with_session(function ($form) {
		$types = array('text', 'number', 'textarea', 'password', 'checkbox', 'radio', 'select');
		foreach ($types as $type) {
			$field = array('type' => $type, 'name' => 'f_' . $type);
			if ($type === 'select') $field['options'] = array('A' => 'a');
			pg_assert_false(strpos($form->output_field($field), 'aria-label') !== false, $type . ' without an aria-label');

			$field['aria-label'] = 'Unit "price" <b>';
			$html = $form->output_field($field);
			pg_assert_contains(' aria-label="Unit &quot;price&quot; &lt;b&gt;"', $html, $type . ' with an aria-label');
			pg_assert_same(1, substr_count($html, 'aria-label='), $type . ': written once');
		}

		pg_assert_false(strpos($form->output_field(array('type' => 'hidden', 'name' => 'h', 'aria-label' => 'x')), 'aria-label') !== false, 'hidden prints none');
	});
}

// A field given aria-describedby (the id of a hint printed under it) prints
// it, escaped; one without prints none.
function test_liveform_output_field_aria_describedby()
{
	_test_liveform_with_session(function ($form) {
		foreach (array('text', 'checkbox', 'select', 'textarea') as $type) {
			$field = array('type' => $type, 'name' => 'd_' . $type);
			if ($type === 'select') $field['options'] = array('A' => 'a');
			pg_assert_false(strpos($form->output_field($field), 'aria-describedby') !== false, $type . ' without one');

			$field['aria-describedby'] = 'x_hint"';
			pg_assert_contains(' aria-describedby="x_hint&quot;"', $form->output_field($field), $type . ' with one');
		}
	});
}

// A field given autocapitalize prints it, escaped, beside spellcheck; one
// without prints none, so site forms do not change.
function test_liveform_output_field_autocapitalize()
{
	_test_liveform_with_session(function ($form) {
		foreach (array('text', 'textarea') as $type) {
			$field = array('type' => $type, 'name' => 'c_' . $type);
			pg_assert_false(strpos($form->output_field($field), 'autocapitalize') !== false, $type . ' without one');

			$field['autocapitalize'] = 'characters"';
			$field['spellcheck'] = 'false';
			$html = $form->output_field($field);
			pg_assert_contains(' autocapitalize="characters&quot;"', $html, $type . ' with one');
			pg_assert_contains(' spellcheck="false"', $html, $type . ' keeps spellcheck');
			pg_assert_same(1, substr_count($html, 'autocapitalize='), $type . ': written once');
		}
	});
}

// A refused radio button or check box group prints its message once, after
// its last option label (field_feedback()); each option names it and prints
// none: printed after the box, it stood between a lone consent box and its
// label, and after every radio button. A field without feedback_id keeps
// its message right after the control.
function test_liveform_group_feedback_after_the_options()
{
	_test_liveform_with_session(function ($form) {
		$form->mark_error('7', 'Check this box to continue.');
		$form->mark_error('8', 'Size is required.');
		$form->mark_error('9', 'Colours is required.');

		$box = $form->output_field(array('type' => 'checkbox', 'name' => '7', 'id' => 'software_option_1', 'value' => 'Yes', 'feedback_id' => 'f7'));
		pg_assert_false(strpos($box, 'invalid-feedback') !== false, 'a lone box prints no message of its own');
		pg_assert_contains(' aria-invalid="true"', $box);
		pg_assert_contains(' aria-describedby="f7"', $box, 'it names the group message');
		pg_assert_same('<div id="f7" class="invalid-feedback d-block pg-inline-feedback" data-pg-source="liveform">Check this box to continue.</div>', $form->field_feedback('7', 'f7'), 'the message, printed once by the caller');

		foreach (array('a', 'b', 'c') as $value) {
			$radio = $form->output_field(array('type' => 'radio', 'name' => '8', 'id' => 'r_' . $value, 'value' => $value, 'feedback_id' => 'f8'));
			pg_assert_false(strpos($radio, 'invalid-feedback') !== false, 'radio ' . $value . ' prints no message');
			pg_assert_contains(' aria-describedby="f8"', $radio, 'radio ' . $value . ' names the one message');
		}

		$group = $form->output_field(array('type' => 'checkbox', 'name' => '9[]', 'id' => 'g1', 'value' => 'Red', 'feedback_id' => 'f9'));
		pg_assert_contains(' aria-invalid="true"', $group, 'a check box group is read by its name without []');
		pg_assert_contains(' aria-describedby="f9"', $group);
		pg_assert_contains('Colours is required.', $form->field_feedback('9', 'f9'));

		pg_assert_same('', $form->field_feedback('10', 'f10'), 'a field that passed has no message');

		$plain = $form->output_field(array('type' => 'checkbox', 'name' => '7', 'id' => 'software_option_1', 'value' => 'Yes'));
		pg_assert_contains('<div id="software_option_1-feedback" class="invalid-feedback d-block pg-inline-feedback" data-pg-source="liveform">Check this box to continue.</div>', $plain, 'without feedback_id the message follows the control as before');
		pg_assert_contains(' aria-describedby="software_option_1-feedback"', $plain);
	});
}

// The classic form rows (get_form_info(): custom forms, billing, shipping and
// product forms) print a radio button or check box group's message once,
// after the last option label.
function test_liveform_form_info_groups_print_one_message()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');

	pg_assert_same(2, substr_count($source, "'feedback_id' => \$feedback_id"), 'radio buttons and check boxes name it');
	pg_assert_contains("\$output_options .= \$liveform->field_feedback(\$html_field_name, \$feedback_id);", $source, 'radio buttons print it after the options');
	pg_assert_contains("\$output_feedback = \$liveform->field_feedback(\$html_field_name, \$feedback_id);", $source, 'check boxes read it before the name takes []');
	pg_assert_contains("\$output_options .= \$output_feedback;", $source, 'and print it after the options');
}

// A screen fills its fields from the stored record unless a save of its own
// came back: a notice, a form error or a side action's refused field (a
// reply refused on Edit Submitted Form) keeps the record's values; only
// add_fields_to_session() (the posted save) stops the prefill.
function test_liveform_prefill_only_stops_after_a_posted_save()
{
	_test_liveform_with_session(function ($form) {
		pg_assert_true($form->prefill(), 'an empty session prefills');

		$form->add_notice('The reply was sent.');
		pg_assert_true($form->prefill(), 'a notice still prefills');

		$form->assign_field_value('reply_message', 'Hello');
		$form->mark_error('reply_message', 'The reply could not be sent.');
		$form->add_error('Refused');
		pg_assert_true($form->prefill(), 'a side field and its error still prefill');

		$saved_request = $_REQUEST;
		$_REQUEST = array('id' => '5', 'save_button' => '1');
		$form->add_fields_to_session();
		$_REQUEST = $saved_request;
		pg_assert_false($form->prefill(), 'a posted save keeps the posted values');
	});
}

// A marked field gets is-invalid; a form-ghost input inside a form-adorn
// wrapper gets no inline red border, which drew a second frame inside the
// wrapper's own, and a plain field after it still gets one.
function test_liveform_ghost_field_error_has_no_inline_border()
{
	_test_liveform_with_session(function ($form) {
		$form->mark_error('amount', 'Too large.');
		$form->mark_error('note', 'Required.');

		$ghost = $form->output_field(array('type' => 'text', 'name' => 'amount', 'id' => 'amount', 'class' => 'form-ghost text-end'));
		pg_assert_contains('is-invalid', $ghost, 'the ghost input is marked');
		pg_assert_false(strpos($ghost, 'border: red') !== false, 'the ghost input has no inline border');

		$plain = $form->output_field(array('type' => 'text', 'name' => 'note', 'id' => 'note'));
		pg_assert_contains('border: red 1px solid', $plain, 'a plain field still has it');
	});
}

// A panel switch (class no-bs) sits inside a .switch wrapper, which draws the
// invalid frame from the check box's is-invalid class; the inline border drew
// a square frame inside the rounded one. A check box on a site's page and a
// pg-switch or pg-checkbox, which has no wrapper, keep the border: it may be
// their only mark.
function test_liveform_panel_switch_error_has_no_inline_border()
{
	_test_liveform_with_session(function ($form) {
		$form->mark_error('agree', 'Required.');

		$field = function ($class) use ($form) {
			return $form->output_field(array('type' => 'checkbox', 'name' => 'agree', 'id' => 'agree', 'value' => '1', 'class' => $class));
		};

		foreach (array('no-bs', 'danger no-bs', 'collapse-switcher no-bs') as $class) {
			$switch = $field($class);
			pg_assert_contains('is-invalid', $switch, $class . ' is marked');
			pg_assert_false(strpos($switch, 'border: red') !== false, $class . ' has no inline border');
			pg_assert_false(strpos($switch, 'no-bs') !== false, $class . ' prints no opt-out token');
		}

		foreach (array('', 'form-check-input', 'software_input_checkbox', 'pg-switch no-bs', 'no-bs pg-checkbox') as $class) {
			pg_assert_contains('border: red 1px solid', $field($class), "'" . $class . "' keeps the inline border");
		}

		$text = $form->output_field(array('type' => 'text', 'name' => 'agree', 'id' => 'agree', 'class' => 'no-bs'));
		pg_assert_contains('border: red 1px solid', $text, 'an unstyled text field keeps it');
	});
}

// A select prints each option's value escaped, as the other field types print
// theirs: a value with a quote stays whole and markup in it shows as text. The
// raw value still matches the field's stored value, so its option is selected.
function test_liveform_select_escapes_option_values()
{
	_test_liveform_with_session(function ($form) {
		$form->assign_field_value('pipe', 'A "B"');

		$select = $form->output_field(array(
			'type'    => 'select',
			'name'    => 'pipe',
			'id'      => 'pipe',
			'options' => array('Plain' => 'plain', 'A &quot;B&quot;' => 'A "B"', 'X' => '"><img src=x>'),
		));

		pg_assert_contains('<option value="A &quot;B&quot;" selected="selected">', $select, 'a quoted value stays whole and selected');
		pg_assert_contains('<option value="&quot;&gt;&lt;img src=x&gt;">', $select, 'markup in a value is text');
		pg_assert_contains('<option value="plain">Plain</option>', $select, 'a plain value is unchanged');
	});
}

// A template's select prints an option's value as given, unless the option
// asks to be escaped: then the raw value is compared with the stored value,
// so a code with & or quotes is selected again, and printed escaped once.
function test_liveform_prepare_select_escapes_marked_option_values()
{
	_test_liveform_with_session(function ($form) {
		$code = 'C&D"ğ\'<>';
		$form->set('referral_source', 'options', array(
			'' => '',
			'Ağ &amp; Söz' => array('value' => $code, 'escape' => true),
			'Plain' => array('value' => 'Colleagues', 'escape' => true),
		));
		$form->assign_field_value('referral_source', $code);

		$html = $form->prepare('<select name="referral_source"></select>');

		pg_assert_contains('<option value="C&amp;D&quot;ğ&#039;&lt;&gt;" selected>Ağ &amp; Söz</option>', $html, 'the stored code is selected and escaped once');
		pg_assert_contains('<option value="Colleagues">Plain</option>', $html, 'a plain code is unchanged');
	});

	// An option given as a plain value is still printed as given.
	_test_liveform_with_session(function ($form) {
		$form->set('pick', 'options', array('A' => 'a&amp;b'));
		$form->assign_field_value('pick', 'a&amp;b');

		pg_assert_contains('<option value="a&amp;b" selected>A</option>', $form->prepare('<select name="pick"></select>'), 'an unmarked value is printed as given');
	});
}

// A stored name used as an option's label (a pick list choice, a country, a
// field's label) is text on every path that draws a select; a label or value
// the caller has escaped already is not escaped a second time.
function test_liveform_select_option_labels_are_text()
{
	$name = 'Ali\'s "Çay & Kahve" <b>Şişli</b> 100% \\ 🎁';
	$escaped = 'Ali&#039;s &quot;Çay &amp; Kahve&quot; &lt;b&gt;Şişli&lt;/b&gt; 100% \\ 🎁';
	$options = array(
		$name => $name,
		'&nbsp;&nbsp;Ağ &amp; Söz' => 'group',
		$name . ' 2' => '<optgroup>',
		' ' => '</optgroup>',
	);

	_test_liveform_with_session(function ($form) use ($name, $escaped, $options) {
		$form->set('pick', 'options', $options);
		$form->assign_field_value('pick', $name);

		foreach (array(
			'prepare()' => $form->prepare('<select name="pick"></select>'),
			'output_field()' => $form->output_field(array('type' => 'select', 'name' => 'pick', 'options' => $options)),
		) as $path => $html) {
			pg_assert_true(strpos($html, '<b>') === false, $path . ': no markup from a label or a value');
			pg_assert_true(preg_match('/<option value="' . preg_quote($escaped, '/') . '" selected(="selected")?>' . preg_quote($escaped, '/') . '<\/option>/u', $html) === 1, $path . ': the stored choice is whole and selected');
			pg_assert_contains('>&nbsp;&nbsp;Ağ &amp; Söz</option>', $html, $path . ': an escaped label stays as it is');
			pg_assert_contains('<optgroup label="' . $escaped . ' 2">', $html, $path . ': a group label is text');
		}
	});
}

// A box ticked by default that was unticked and posted stays unticked when the
// refused form is drawn again; a form nobody posted keeps the default.
function test_liveform_unticked_default_box_stays_unticked_after_a_refused_post()
{
	_test_liveform_with_session(function ($form) {
		$box = array('type' => 'checkbox', 'name' => 'enabled', 'value' => '1', 'checked' => 'checked');
		$request = $_REQUEST;
		$method = $_SERVER['REQUEST_METHOD'] ?? null;

		pg_assert_contains('checked="checked"', $form->output_field($box), 'first drawn');

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_REQUEST = array('id' => '1');
		$form->add_fields_to_session();
		pg_assert_contains('checked="checked"', $form->output_field($box), 'opened with a query string');

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_REQUEST = array('name' => '');
		$form->add_fields_to_session();
		pg_assert_same(false, strpos($form->output_field($box), 'checked="checked"'), 'posted unticked');

		$_REQUEST = array('name' => '', 'enabled' => '1');
		$form->add_fields_to_session();
		pg_assert_contains('checked="checked"', $form->output_field($box), 'posted ticked');

		$_REQUEST = $request;

		if ($method === null) {
			unset($_SERVER['REQUEST_METHOD']);
		} else {
			$_SERVER['REQUEST_METHOD'] = $method;
		}
	});
}

// Each tag is filled where it stands: equal tags all get the value, the text
// between them and fields without a stored value stay as written.
function test_liveform_prepare_fills_each_tag_in_place()
{
	_test_liveform_with_session(function ($form) {
		$form->set('a', '$1 "é"');
		$form->set('note', '<input name="a">');
		$form->set('colour', 'r2');
		$form->set('colour', 'options', array('Red' => 'r1', 'Blue' => 'r2'));

		pg_assert_same(
			'é <input name="a" value="$1 &quot;é&quot;"> ü <input name="other"> <input name="a" value="$1 &quot;é&quot;">'
			. '<select name="colour"><option value="r1">Red</option><option value="r2" selected>Blue</option></select>'
			. '<textarea name="note">&lt;input name=&quot;a&quot;&gt;</textarea> end',
			$form->prepare('é <input name="a"> ü <input name="other"> <input name="a">'
				. '<select name="colour"></select><textarea name="note">old</textarea> end'));
	});
}

// The time follows the size of the page, not the fields times the size: a cart
// of a hundred lines with product forms has thousands of fields on 4 MB.
function test_liveform_prepare_does_not_search_the_page_for_every_tag()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/liveform.class.php');
	$start = strpos($source, 'function prepare(');
	$body = substr($source, $start, strpos($source, "\n    }\n", $start) - $start);

	pg_assert_false(strpos($body, 'str_replace($old_tag'));
}

// required is printed as a bare attribute, whatever a caller gives, and not
// at all for an empty value.
function test_liveform_required_is_a_bare_attribute()
{
	_test_liveform_with_session(function ($form) {
		foreach (array('text', 'number', 'password', 'textarea', 'select', 'checkbox', 'radio', 'file') as $type) {
			foreach (array(array('true', true), array('required', true), array(true, true), array(1, true), array('', false), array(false, false), array(null, false)) as $case) {
				$field = array('type' => $type, 'name' => 'a', 'value' => '1', 'options' => array('x' => 'x'), 'required' => $case[0]);
				$html = $form->output_field($field);

				pg_assert_same($case[1] ? 1 : 0, preg_match_all('/<[^>]*\srequired(?=[\s>])/', $html), $type . ', ' . var_export($case[0], true));
				pg_assert_false(strpos($html, 'required='), $type . ': no value');
			}
		}
	});
}

// maxlength and size are for text: a number or a date field takes neither,
// neither from a caller nor from what was set for the field of a layout.
function test_liveform_number_field_takes_no_text_length()
{
	_test_liveform_with_session(function ($form) {
		$field = array('name' => 'a', 'maxlength' => '2', 'size' => '3', 'min' => '0', 'max' => '18');

		pg_assert_contains(' maxlength="2"', $form->output_field(array('type' => 'text') + $field), 'a text field');
		pg_assert_contains(' size="3"', $form->output_field(array('type' => 'text') + $field), 'a text field');
		$number = $form->output_field(array('type' => 'number') + $field);
		pg_assert_same(0, preg_match('/\s(?:maxlength|size)=/', $number), 'a number field: ' . $number);
		pg_assert_contains(' min="0" max="18"', $number, 'its bounds stay');

		$form->set('answer', 'maxlength', 2);
		$form->set('answer', 'required', true);
		pg_assert_same('<input type="number" name="answer" required>', $form->prepare('<input type="number" name="answer">'));
		pg_assert_same('<input type="text" name="answer" maxlength="2" required>', $form->prepare('<input type="text" name="answer">'));
		pg_assert_same('<input name="answer" maxlength="2" required>', $form->prepare('<input name="answer">'), 'without a type it is a text field');
		pg_assert_same('<input type="number" maxlength="5" name="answer" required>', $form->prepare('<input type="number" maxlength="5" name="answer">'), 'the layout\'s own stays');
	});
}

function test_liveform_captcha_answer_box_is_a_valid_number_field()
{
	_test_liveform_with_session(function ($form) {
		$box = pg_captcha_answer_box($form, 'captcha_submitted_answer');

		pg_assert_same(0, preg_match('/\s(?:maxlength|size)=|required=/', $box), $box);
		pg_assert_same(1, preg_match('/ min="0" max="18".* required[ >]/', $box), $box);
		$place = pg_captcha_place_box($box);
		pg_assert_contains(' data-pg-required', $place, 'a kept page asks later');
		pg_assert_same(0, preg_match('/\srequired/', $place), $place);
	});
}
