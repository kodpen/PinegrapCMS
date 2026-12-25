<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records a visitor writes, changes and takes back on the
 * site: where deleting one leads its writer, and a choice field whose stored
 * record is older than the 500 its list offers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/collections.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

function test_small_ads_a_record_older_than_the_list_is_a_choice()
{
	$choices = array('NEW1' => 'New bike', 'NEW2' => 'New sofa');
	$label_of = function ($code) {
		return ($code === 'OLD1') ? 'Old lamp' : null;
	};

	pg_assert_same(array(), pg_coll_choices_unknown('NEW1', $choices, $label_of), 'offered');
	pg_assert_same(array(), pg_coll_choices_unknown('NEW1, OLD1', $choices, $label_of), 'older, in a text box of several');
	pg_assert_same(array(), pg_coll_choices_unknown(array('OLD1', ''), $choices, $label_of), 'older, in a check box group');
	pg_assert_same(array('GONE'), pg_coll_choices_unknown('OLD1,GONE', $choices, $label_of), 'a deleted record is still refused');
	pg_assert_same(array('OLD1'), pg_coll_choices_unknown('OLD1', $choices), 'a list that is the whole answer');
	pg_assert_same(array(''), pg_coll_choices_unknown(array(array('NEW1')), $choices, $label_of), 'no code at all');
}

function test_small_ads_the_stored_older_record_is_drawn_as_a_choice()
{
	$choices = array('NEW1' => 'New bike');
	$label_of = function ($code) {
		return ($code === 'OLD1') ? 'Old lamp' : null;
	};

	pg_assert_same(array('NEW1' => 'New bike', 'OLD1' => 'Old lamp'), pg_coll_choices_with_held($choices, 'OLD1', $label_of));
	pg_assert_same(array('NEW1' => 'New bike', 'OLD1' => 'Old lamp'), pg_coll_choices_with_held($choices, array('NEW1', 'OLD1'), $label_of));
	pg_assert_same($choices, pg_coll_choices_with_held($choices, 'GONE', $label_of), 'a deleted record is no choice');
	pg_assert_same($choices, pg_coll_choices_with_held($choices, '', $label_of));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_contains('pg_coll_choices_with_held($coll_choices, $liveform->get_field_value($field[\'id\'])', $screen, 'Add / Edit Submitted Form');
}

function test_small_ads_a_visitors_choices_stay_the_whole_answer()
{
	// The choices a visitor is offered come with the field; what is not
	// among them is refused without a look at the records.
	$liveform = new _SmallAdsLiveform();
	$liveform->values[5] = 'OLD1';
	pg_coll_check_field($liveform, array('id' => 5, 'label' => 'Ad'), array(5 => array('kind' => 'reference', 'reference_page_id' => 9, 'options' => array('NEW1' => 'New bike'))));
	pg_assert_true(isset($liveform->errors[5]));
}

function test_small_ads_a_deleted_record_leads_its_writer_to_a_list()
{
	$page = function ($id, $opens, $own) {
		return array('page_id' => $id, 'opens' => $opens, 'own' => $own);
	};

	pg_assert_same(7, pg_submitted_form_deleted_list_pick(array($page(3, true, false), $page(7, true, true))), 'the list of their own records first');
	pg_assert_same(3, pg_submitted_form_deleted_list_pick(array($page(7, false, true), $page(3, true, false))), 'never a page they may not open');
	pg_assert_same(0, pg_submitted_form_deleted_list_pick(array($page(7, false, true))));
	pg_assert_same(0, pg_submitted_form_deleted_list_pick(array()));
}

function test_small_ads_a_writer_is_never_sent_to_the_panel()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$own = strpos($save, 'pg_submitted_form_deleted_list_page(');
	$panel = strpos($save, "new liveform('view_submitted_forms')");

	pg_assert_true(($own !== false) && ($own < $panel), 'the site is asked before the panel list');
	pg_assert_contains('} elseif (!$submitted_forms_manager) {', substr($save, 0, $own));
}

class _SmallAdsLiveform
{
	public $values = array();
	public $errors = array();

	public function check_field_error($id)
	{
		return isset($this->errors[$id]);
	}

	public function get_field_value($id)
	{
		return isset($this->values[$id]) ? $this->values[$id] : '';
	}

	public function mark_error($id, $message)
	{
		$this->errors[$id] = $message;
	}
}
