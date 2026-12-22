<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact group form shared by the create and the edit
 * screens (includes/forms/contact_group_form.php): the values a save
 * writes, the browser-side required name on create only, and that both
 * screens use the shared form.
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

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');

function test_contact_group_form_values_in_save_order()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	$form = new liveform('contact_group_form_test');
	$form->set('name', 'Newsletter');
	$form->set('email_subscription', '1');
	$form->set('email_subscription_type', 'closed');
	$form->set('description', "Monthly <b>news</b> & O'Neil");

	pg_assert_same(
		array('Newsletter', '1', 'closed', "Monthly <b>news</b> & O'Neil"),
		pg_contact_group_form_values($form),
		'name, subscription, type, description as raw strings');

	$form = new liveform('contact_group_form_test_empty');
	pg_assert_same(array('', '', '', ''), pg_contact_group_form_values($form), 'unposted fields are empty strings');

	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
}

function test_contact_group_form_name_required_on_both_screens()
{
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_contact_group.php');
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact_group.php');
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');

	pg_assert_contains("pg_contact_group_form_cards(\$liveform, array('required' => true))", $add, 'create marks the name required');
	pg_assert_contains("'required' => true,", $edit, 'edit marks the name required too');
	pg_assert_contains('name="submit_delete" value="Delete" formnovalidate', $edit, 'Delete submits with an emptied name');
	pg_assert_contains("'class'=>'form-control') + \$required)", $form, 'required follows the class attribute');
	pg_assert_contains('WHERE (name = ?) AND (id != ?)', $form, 'edit skips its own name');
}

// "Last refreshed" keeps get_relative_time()'s <time> markup; it was escaped
// and shown as text.
function test_contact_group_form_last_run_markup_not_escaped()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');

	pg_assert_contains('<span id="pg_audience_last_run">\' . $last_run . \'</span>', $form, 'last run printed as built');
	pg_assert_contains("\$last_run = h(lang('A refresh is under way.'));", $form, 'plain text escaped');
	pg_assert_contains("\$last_run = h(lang('Not refreshed yet.'));", $form, 'plain text escaped');
	pg_assert_false(strpos($form, 'h($last_run)') !== false, 'the time markup is not escaped');
}

function test_contact_group_form_screens_use_shared_form()
{
	foreach (array('add_contact_group.php', 'edit_contact_group.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('includes/forms/contact_group_form.php', $source, $file . ' loads the form');
		pg_assert_contains('pg_contact_group_form_cards($liveform', $source, $file . ' prints the shared cards');
		pg_assert_contains('pg_contact_group_form_layout(', $source, $file . ' uses the shared layout');
		pg_assert_contains('pg_contact_group_form_validate_name($liveform, ', $source, $file . ' checks the name the shared way');
		pg_assert_contains('pg_contact_group_form_validate_description($liveform);', $source, $file . ' checks the description');
		pg_assert_contains('pg_contact_group_form_values($liveform)', $source, $file . ' saves the shared values');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
		pg_assert_contains('get_token_field()', $source, $file . ' prints the token');
		pg_assert_false(strpos($source, 'email_subscription_type_row') !== false, $file . ' keeps no copy of the card');
	}
}

function test_contact_group_form_wide_layout_columns_and_save_bar()
{
	$layout = pg_contact_group_form_layout('<div id="cards"></div>', '<button id="b"></button>');
	pg_assert_contains('<div class="row"><div id="cards"></div>', $layout, 'the cards open the row');
	pg_assert_contains('col-12 order-3 position-sticky', $layout, 'the save bar is sticky under both columns');
	pg_assert_contains('<button id="b"></button>', $layout, 'the buttons go in the bar');

	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');
	$form_column = strpos($src, 'col-12 lg:col-8 2xl:col-9 order-1');
	$status_column = strpos($src, 'col-12 lg:col-4 2xl:col-3 order-2');
	pg_assert_true($form_column !== false, 'the form column');
	pg_assert_true(($status_column !== false) && ($status_column > $form_column), 'the status column follows the form column in the source');
	pg_assert_contains('style="top:3.3rem;"', $src, 'the status box sticks below the top bar');
	pg_assert_false(strpos($src, '<div class="card my-7" id="pg_audience_card">') !== false, 'the rule card sits in the form column, not in a row of its own');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact_group.php');
	pg_assert_contains("'cards' => (\$audience_ready ? pg_contact_group_rules_card(", $edit, 'the rule card follows the shared cards');
	pg_assert_contains("'status' => pg_contact_group_form_members_status(\$member_count", $edit, 'the member count sits in the status column');
}

function test_contact_group_form_members_status()
{
	$row = pg_contact_group_form_members_status(12);
	pg_assert_contains('id="contact_group_summary_contacts">12</dd>', $row, 'the count');
	pg_assert_false(strpos($row, 'border-bottom') !== false, 'no rule row, no divider');

	$row = pg_contact_group_form_members_status(3, 'dynamic');
	pg_assert_contains(lang('Rules'), $row, 'a group filled by rules says so');
	pg_assert_contains(lang('By Hand'), pg_contact_group_form_members_status(3, 'static'), 'a static group is filled by hand');
	pg_assert_same(array('on', 'off'), array_keys(pg_contact_group_form_subscription_labels()), 'one label per switch state');
}

// The description column holds 255 characters and the browser's maxlength
// counts a line break once, but posts it as CRLF: a full description with
// line breaks was cut at the end on save.
function test_contact_group_form_description_line_breaks_and_length()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	$form = new liveform('contact_group_form_test_description');
	$typed = str_repeat('a', 50) . "\r\n" . str_repeat('b', 50) . "\r\n" . str_repeat('c', 153);
	$form->set('description', $typed);
	pg_contact_group_form_validate_description($form);
	pg_assert_false($form->check_field_error('description'), '255 characters as the browser counts them pass');
	pg_assert_same(str_replace("\r\n", "\n", $typed), pg_contact_group_form_values($form)[3], 'line breaks are saved as one character');
	pg_assert_same(255, mb_strlen(pg_contact_group_form_values($form)[3], 'UTF-8'), 'the whole description fits the column');

	$form = new liveform('contact_group_form_test_description_long');
	$form->set('description', str_repeat('ş', 256));
	pg_contact_group_form_validate_description($form);
	pg_assert_true($form->check_field_error('description'), 'a longer description is refused, not cut');

	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
}

// A deleted group stayed named by the site settings, custom forms and
// products: their screens showed no group, sign-ups were linked to an id no
// group has, and a server that hands the freed id to the next group gave
// that new group the old group's sign-ups and buyers.
function test_contact_group_references_cover_the_schema()
{
	$sources = array_merge(
		array(PG_FUNCTIONS_DIR . '/data/backups/english_default/sql.sql'),
		glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php'));
	$in_schema = array();

	foreach ($sources as $file) {
		$source = (string) pg_test_read_source($file);

		preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([a-z0-9_]+)`? \((.*?)\n\s*\)\s*(?:ENGINE|;|")/s', $source, $tables, PREG_SET_ORDER);

		foreach ($tables as $table) {
			preg_match_all('/^\s*`?([a-z0-9_]*contact_group_id)`?\s+int/mi', $table[2], $columns);

			foreach ($columns[1] as $column) {
				$in_schema[$table[1] . '.' . $column] = true;
			}
		}

		preg_match_all("/install_add_column\(\s*'([a-z0-9_]+)'\s*,\s*'([a-z0-9_]*contact_group_id)'/", $source, $added, PREG_SET_ORDER);

		foreach ($added as $column) {
			$in_schema[$column[1] . '.' . $column[2]] = true;
		}
	}

	pg_assert_true(isset($in_schema['config.registration_contact_group_id']), 'the schema reader finds the settings column');

	// Rows of the group itself go with it on delete, not cleared.
	$deleted_with_group = array('contacts_contact_groups_xref', 'users_contact_groups_xref', 'opt_in', 'contact_groups_email_campaigns_xref', 'contact_groups_sms_campaigns_xref');
	$listed = array();

	foreach (pg_contact_group_reference_columns() as $table => $columns) {
		foreach ($columns as $column) {
			$listed[] = $table . '.' . $column;
			pg_assert_true(isset($in_schema[$table . '.' . $column]), $table . '.' . $column . ' is a column of the schema');
		}
	}

	foreach (array_keys($in_schema) as $name) {
		if (in_array(strstr($name, '.', true), $deleted_with_group, true)) {
			continue;
		}

		pg_assert_true(in_array($name, $listed, true), $name . ' is cleared when its group is deleted');
	}

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact_group.php');
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/contact_groups.php');
	pg_assert_contains('pg_contact_group_release_references($id)', $edit, 'the screen clears them on delete');
	pg_assert_contains('pg_contact_group_delete($id)', $api, 'the API deletes through the shared helper');
	pg_assert_contains('return pg_contact_group_release_references($id);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php'), 'the shared helper clears them');
}

// The rows that name a group only by their kind: a "joined a contact group"
// campaign profile (action_item_id) and an offer's "The customer is in the
// contact group" condition (int_value). Left on a deleted group's id, a
// server that hands the id to the next group gave that group the old one's
// welcome mail and discount.
function test_contact_group_kind_references_released()
{
	$rows = pg_contact_group_kind_reference_rows();
	pg_assert_same(array('table' => 'email_campaign_profiles', 'column' => 'action_item_id', 'kind_column' => 'action', 'kind' => 'contact_group_joined'), $rows[0], 'the joined-a-group profile');
	pg_assert_same(array('table' => 'offer_conditions', 'column' => 'int_value', 'kind_column' => 'type', 'kind' => 'contact group'), $rows[1], 'the offer group condition');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
	preg_match('/^function pg_contact_group_release_references\(.*?^\}/ms', $source, $match);
	pg_assert_contains('pg_contact_group_kind_reference_rows()', $match[0] ?? '', 'the delete releases them');
}
