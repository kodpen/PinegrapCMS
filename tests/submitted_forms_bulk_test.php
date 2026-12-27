<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the submitted forms list's bulk actions "Form Editor" and
 * "Status" (includes/fn/submitted_form_list_edit.php): a record the user may
 * not change is left as it is and the ones after it are still changed, the
 * result counts both, and every record goes through the single change.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

function pg_test_sf_bulk_result(array $over = array())
{
	return array_merge(array('changed' => 0, 'already' => 0, 'denied' => 0, 'gone' => 0, 'refused' => array()), $over);
}

// One record of the selection is not the user's to change: it is left, and
// the record after it is still changed.
function test_submitted_forms_bulk_leaves_a_record_the_user_may_not_change()
{
	$asked = array();
	$answers = array(
		1 => array('ok' => true, 'changed' => true, 'reference_code' => 'R1'),
		2 => array('ok' => false, 'code' => 'denied', 'message' => 'Access denied.', 'reference_code' => 'R2'),
		3 => array('ok' => true, 'changed' => true, 'reference_code' => 'R3'),
	);

	$result = pg_submitted_form_bulk_run(array('1', '2', '3'), function ($id) use (&$asked, $answers) {
		$asked[] = $id;

		return $answers[$id];
	});

	pg_assert_same(array(1, 2, 3), $asked, 'every record is asked for, in order');
	pg_assert_same(pg_test_sf_bulk_result(array('changed' => 2, 'denied' => 1)), $result);

	$texts = pg_submitted_form_bulk_texts($result);

	pg_assert_same(lang(array('string' => '{var:1} form(s) were changed, {var:2} were not.', 'vars' => array('2', '1'))), $texts['notice']);
	pg_assert_same(array(lang(array('string' => 'You may not change {var:1} of the selected forms.', 'vars' => array('1')))), $texts['errors']);
	pg_assert_true(strpos(implode(' ', $texts['errors']), 'R2') === false, 'a record out of reach is not named');
}

// Refusals with one reason are one line that names the records; records that
// had the value already and records gone meanwhile are counted apart.
function test_submitted_forms_bulk_counts_every_outcome()
{
	$answers = array(
		1 => array('ok' => false, 'code' => 'invalid', 'message' => 'Name is required.', 'reference_code' => 'R1'),
		2 => array('ok' => true, 'changed' => false, 'reference_code' => 'R2'),
		3 => array('ok' => false, 'code' => 'invalid', 'message' => 'Name is required.', 'reference_code' => 'R3'),
		4 => array('ok' => false, 'code' => 'not_found', 'message' => 'Record not found.'),
		5 => array('ok' => false, 'code' => 'invalid', 'message' => 'Phone is required.', 'reference_code' => 'R5'),
	);
	$result = pg_submitted_form_bulk_run(array_keys($answers), function ($id) use ($answers) {
		return $answers[$id];
	});

	pg_assert_same(pg_test_sf_bulk_result(array(
		'already' => 1,
		'gone' => 1,
		'refused' => array('Name is required.' => array('R1', 'R3'), 'Phone is required.' => array('R5')),
	)), $result);

	// Two rows the list no longer held when the selection was read back.
	$texts = pg_submitted_form_bulk_texts($result, 2);

	pg_assert_same('', $texts['notice'], 'nothing changed is no success');
	pg_assert_same(lang(array('string' => 'No form was changed: {var:1} were left as they are.', 'vars' => array('7'))), $texts['errors'][0]);
	pg_assert_true(strpos($texts['errors'][1], 'R1, R3') !== false && strpos($texts['errors'][1], 'Name is required.') !== false, 'one line a reason, with its records');
	pg_assert_same(3, count($texts['errors']));
	pg_assert_same(array(
		lang(array('string' => '{var:1} of the selected forms already had this value.', 'vars' => array('1'))),
		pg_bulk_result_gone_sentence(3),
	), $texts['warnings']);
}

function test_submitted_forms_bulk_all_changed_says_only_that()
{
	$texts = pg_submitted_form_bulk_texts(pg_test_sf_bulk_result(array('changed' => 3)));

	pg_assert_same(lang(array('string' => '{var:1} form(s) were changed.', 'vars' => array('3'))), $texts['notice']);
	pg_assert_same(array(), $texts['errors']);
	pg_assert_same(array(), $texts['warnings']);
}

// The posted action is one of the two, its value the quick edit's own.
function test_submitted_forms_bulk_reads_the_change()
{
	pg_assert_same(array('field' => 'status', 'value' => '1', 'error' => ''), pg_submitted_form_bulk_change(array('bulk_field' => 'status', 'bulk_status' => '1')));
	pg_assert_same('', pg_submitted_form_bulk_change(array('bulk_field' => 'form_editor', 'bulk_form_editor' => ' '))['error'], 'an empty username takes the editor off');
	pg_assert_same('ed', pg_submitted_form_bulk_change(array('bulk_field' => 'form_editor', 'bulk_form_editor' => ' ed '))['value']);

	foreach (array(
		array('bulk_field' => 'status'),
		array('bulk_field' => 'status', 'bulk_status' => ''),
		array('bulk_field' => 'status', 'bulk_status' => '2'),
		array('bulk_field' => 'form_editor'),
		array('bulk_field' => 'form_editor', 'bulk_form_editor' => array('ed')),
		array('bulk_field' => 'complete', 'bulk_complete' => '1'),
		array('bulk_field' => array('status')),
		array(),
	) as $post) {
		pg_assert_true(pg_submitted_form_bulk_change($post)['error'] !== '', 'refused: ' . json_encode($post));
	}
}

// The single change and the bulk one write through one function, which asks
// the right of each record; the screen checks the token before it writes.
function test_submitted_forms_bulk_goes_through_the_single_change()
{
	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
	$body = function ($name) use ($edit) {
		$source = substr($edit, (int) strpos($edit, 'function ' . $name . '('));

		return substr($source, 0, (int) strpos($source, "\n}\n"));
	};

	pg_assert_true(strpos($body('pg_submitted_form_quick_update'), 'pg_submitted_form_quick_write(') !== false, 'the single change');
	pg_assert_true(strpos($body('pg_submitted_form_bulk_apply'), 'pg_submitted_form_quick_write(') !== false, 'the bulk change');
	pg_assert_true(strpos($body('pg_submitted_form_quick_write'), 'pg_page_edit_access(') !== false, 'the right is asked per record');

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	$at = (int) strpos($screen, "isset(\$_POST['bulk_field'])");
	$access = strpos($screen, 'validate_forms_access($user)');
	$token = strpos($screen, 'validate_token_field()', $at);
	$apply = strpos($screen, 'pg_submitted_form_bulk_apply(', $at);

	pg_assert_true(($access !== false) && ($at > $access) && ($token !== false) && ($apply !== false) && ($token < $apply), 'access, then the token, then the change');
	pg_assert_true($at < strpos($screen, 'foreach ($_REQUEST as'), 'the posted fields are never kept as filters');
}

// Each dialog is a form of its own that carries the token and the selection.
function test_submitted_forms_bulk_dialogs()
{
	foreach (array('form_editor', 'status') as $field) {
		$html = pg_submitted_form_bulk_dialog($field, '<input name="bulk_' . $field . '">', '<input type="hidden" name="token">', '{"list_tab":"a"}');

		pg_assert_true(strpos($html, '<input type="hidden" name="bulk_field" value="' . $field . '"') !== false, $field);
		pg_assert_true(strpos($html, 'name="selection"') !== false && strpos($html, 'name="token"') !== false, $field . ' carries the selection and the token');
		pg_assert_true(strpos($html, 'value="{&quot;list_tab&quot;:&quot;a&quot;}"') !== false, $field . ' carries the filters of its page');
		pg_assert_same(1, substr_count($html, '<form '));
	}
}

// A warning is said once: the list drops it after it was drawn, as it does
// its errors and notices.
function test_submitted_forms_list_drops_its_warnings_once_drawn()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');

	pg_assert_true(strpos($screen, '$liveform->clear_warnings()', (int) strrpos($screen, 'print $output;')) !== false, 'the warnings do not come back on the next visit');
}
