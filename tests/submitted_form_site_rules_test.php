<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site form's value checks on a visitor's edit from a form
 * item view page (pg_submitted_form_check_site_rules()): the maximum length,
 * the pattern and the option list custom_form.php holds a submission to,
 * with the same sentences, and a stored value coming back unchanged.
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

/**
 * The liveform calls the site checks make, over a plain array of values.
 */
class pg_test_site_rules_liveform
{
	public $values = array();
	public $errors = array();

	public function __construct($values)
	{
		$this->values = $values;
	}

	public function get_field_value($name)
	{
		return isset($this->values[$name]) ? $this->values[$name] : '';
	}

	public function check_field_error($name)
	{
		return isset($this->errors[$name]);
	}

	public function mark_error($name, $message)
	{
		$this->errors[$name] = $message;
	}
}

function pg_test_site_rules_field($id, $type, $extra = array())
{
	return array_merge(array(
		'id' => $id, 'label' => 'Field ' . $id, 'type' => $type, 'wysiwyg' => 0,
		'maxlength' => 0, 'validation_regex' => '', 'validation_message' => ''), $extra);
}

function test_site_rules_refuse_a_value_over_the_maximum_length()
{
	$liveform = new pg_test_site_rules_liveform(array('1' => 'abcdef'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('1', 'text box', array('maxlength' => 5)), array(), array(), array());

	pg_assert_same(lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array('Field 1', 5))), $liveform->errors['1'] ?? null, 'the site form\'s sentence');

	$liveform = new pg_test_site_rules_liveform(array('1' => 'abcde'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('1', 'text box', array('maxlength' => 5)), array(), array(), array());
	pg_assert_same(array(), $liveform->errors, 'a value at the limit passes');

	$liveform = new pg_test_site_rules_liveform(array('1' => '<p>abcdef</p>'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('1', 'text area', array('maxlength' => 5, 'wysiwyg' => 1)), array(), array(), array());
	pg_assert_same(array(), $liveform->errors, 'a rich text area is not counted, as on the site');
}

function test_site_rules_refuse_a_value_outside_the_pattern()
{
	$field = pg_test_site_rules_field('2', 'text box', array('validation_regex' => '\d{4}'));

	$liveform = new pg_test_site_rules_liveform(array('2' => '12a4'));
	pg_submitted_form_check_site_rules($liveform, $field, array(), array(), array());
	pg_assert_same(lang(array('string' => 'Please enter a valid value for {var:1}', 'vars' => 'Field 2')), $liveform->errors['2'] ?? null, 'the default sentence');

	$field['validation_message'] = 'Four digits & no more';
	$liveform = new pg_test_site_rules_liveform(array('2' => '12345'));
	pg_submitted_form_check_site_rules($liveform, $field, array(), array(), array());
	pg_assert_same('Four digits &amp; no more', $liveform->errors['2'] ?? null, 'the field\'s own message, escaped');

	$liveform = new pg_test_site_rules_liveform(array('2' => '1234'));
	pg_submitted_form_check_site_rules($liveform, $field, array(), array(), array());
	pg_assert_same(array(), $liveform->errors, 'a matching value passes');

	$liveform = new pg_test_site_rules_liveform(array('2' => ''));
	pg_submitted_form_check_site_rules($liveform, $field, array(), array(), array());
	pg_assert_same(array(), $liveform->errors, 'an empty value is left to the required check');
}

function test_site_rules_refuse_a_value_outside_the_options()
{
	$options = array('Tea', 'Coffee');

	$liveform = new pg_test_site_rules_liveform(array('3' => 'Juice'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('3', 'pick list'), array(), $options, array());
	pg_assert_same(lang(array('string' => 'Please choose a valid option for {var:1}', 'vars' => 'Field 3')), $liveform->errors['3'] ?? null, 'the site form\'s sentence');

	$liveform = new pg_test_site_rules_liveform(array('3' => array('Tea', 'Juice')));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('3', 'check box'), array(), $options, array());
	pg_assert_true(isset($liveform->errors['3']), 'one made-up box of a group is refused');

	$liveform = new pg_test_site_rules_liveform(array('3' => array('Tea', 'Coffee')));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('3', 'check box'), array(), $options, array());
	pg_assert_same(array(), $liveform->errors, 'values of the list pass');

	$liveform = new pg_test_site_rules_liveform(array('3' => 'on'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('3', 'check box'), array(), array(), array());
	pg_assert_same(array(), $liveform->errors, 'a field with no option rows has no list to hold it to');

	$liveform = new pg_test_site_rules_liveform(array('3' => '42'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('3', 'pick list'), array(3 => array('kind' => 'reference')), $options, array());
	pg_assert_same(array(), $liveform->errors, 'a reference field is held by the collection check instead');
}

function test_site_rules_let_a_stored_value_come_back_unchanged()
{
	$liveform = new pg_test_site_rules_liveform(array('1' => 'abcdef'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('1', 'text box', array('maxlength' => 5)), array(), array(), array('abcdef'));
	pg_assert_same(array(), $liveform->errors, 'a limit added later does not refuse the stored text');

	$liveform = new pg_test_site_rules_liveform(array('1' => 'abcdeg'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('1', 'text box', array('maxlength' => 5)), array(), array(), array('abcdef'));
	pg_assert_true(isset($liveform->errors['1']), 'a changed value is held to the limit');

	$liveform = new pg_test_site_rules_liveform(array('2' => 'old'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('2', 'text box', array('validation_regex' => '\d+')), array(), array(), array('old'));
	pg_assert_same(array(), $liveform->errors, 'a pattern added later does not refuse the stored text');

	$liveform = new pg_test_site_rules_liveform(array('3' => array('Gone', 'Tea')));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('3', 'check box'), array(), array('Tea', 'Coffee'), array('Gone'));
	pg_assert_same(array(), $liveform->errors, 'a stored option the list lost is kept beside a new one');

	$liveform = new pg_test_site_rules_liveform(array('3' => 'Other'));
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('3', 'pick list'), array(), array('Tea', 'Coffee'), array('Gone'));
	pg_assert_true(isset($liveform->errors['3']), 'only the stored value, not any value, passes');
}

function test_site_rules_keep_an_earlier_error()
{
	$liveform = new pg_test_site_rules_liveform(array('1' => 'abcdef'));
	$liveform->errors['1'] = 'earlier';
	pg_submitted_form_check_site_rules($liveform, pg_test_site_rules_field('1', 'text box', array('maxlength' => 5)), array(), array(), array());
	pg_assert_same('earlier', $liveform->errors['1'], 'the first error stays');
}

function test_site_rules_run_for_a_visitor_edit_only_and_share_the_site_checks()
{
	$edit = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_true((bool) preg_match('/if \(!\$submitted_forms_manager\) \{\s*pg_submitted_form_check_site_rules\(/', $edit), 'Edit Submitted Form holds only a visitor\'s edit to the site checks');

	$site = file_get_contents(PG_FUNCTIONS_DIR . '/custom_form.php');
	$outputs = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_outputs.php');
	pg_assert_true((strpos($site, 'pg_cf_answer_length_error(') !== false) && (strpos($outputs, '$error = pg_cf_max_length_error($field, $value);') !== false), 'custom_form.php uses the shared maximum length check');
	pg_assert_true(strpos($site, 'pg_cf_pattern_error(') !== false, 'custom_form.php uses the shared pattern check');
	pg_assert_true(strpos($site, 'pg_cf_option_value_error(') !== false, 'custom_form.php uses the shared option check');
}
