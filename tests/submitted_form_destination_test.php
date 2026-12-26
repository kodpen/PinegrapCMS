<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Submitted Form after a save: only the record's own address follows its
 * new address name (includes/fn/submitted_form_destination.php) and the
 * parameter of the edit form is taken out; which rows fields and uploads the
 * save does not ask for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_destination.php');

// The site's page "team" answers for the form's records by name.
function _form_destination($send_to, $old = 'old-name', $new = 'new-name', $base = '/')
{
	return pg_submitted_form_renamed_send_to($send_to, $old, $new, $base, array('en' => 'en', 'tr' => 'tr'), function ($page_name) {
		return strtolower($page_name) === 'team';
	});
}

function _form_destination_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/submitted_form_destination_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_form_destination_renames_the_records_own_address()
{
	foreach (array(
		'/team/old-name'               => '/team/new-name',
		'/Team/Old-Name'               => '/Team/new-name',
		'/team/old%2Dname'             => '/team/new-name',
		'/team/old-name?a=1&order=2'   => '/team/new-name?a=1&order=2',
		'/team/old-name#top'           => '/team/new-name#top',
		'/team/old-name?a=/team/old-name#x?y' => '/team/new-name?a=/team/old-name#x?y',
		'/team/old-name/'              => '/team/new-name/',
		'/team/old-name/?a=1'          => '/team/new-name/?a=1',
		'/tr/team/old-name'            => '/tr/team/new-name',
	) as $from => $to) {
		pg_assert_same($to, _form_destination($from), $from);
	}

	pg_assert_same('/team/yeni%20ad', _form_destination('/team/old-name', 'old-name', 'yeni ad'), 'a name is encoded');
}

function test_form_destination_keeps_every_other_page()
{
	foreach (array(
		'/home-1', '/', '/team', '/team/', '/old-name', '/team/co-old-name', '/team/old-name-2', '/team/someone-else',
		'/shop/old-name', '/a/team/old-name', '/team/old-name/more', '/team//old-name', '/xx/team/old-name',
		'/home-1?next=/team/old-name', '/home-1#/team/old-name', '/team-item?r=ABC',
		'/pinegrap/view_submitted_forms.php', 'team/old-name', '',
		'https://example.com/team/old-name', '//example.com/old-name', '//team/old-name', '/\\team/old-name',
	) as $address) {
		pg_assert_same($address, _form_destination($address), $address);
	}
}

function test_form_destination_first_name_and_same_name_change_nothing()
{
	pg_assert_same('/home-1', _form_destination('/home-1', '', 'new-name'), 'a first name');
	pg_assert_same('/team/', _form_destination('/team/', '', 'new-name'), 'a first name, the list');
	pg_assert_same('/team/old-name', _form_destination('/team/old-name', 'old-name', ''), 'no name now');
	pg_assert_same('/team/old-name', _form_destination('/team/old-name', 'old-name', 'old-name'));
}

function test_form_destination_in_a_folder_of_the_host()
{
	pg_assert_same('/site/team/new-name?a=1', _form_destination('/site/team/old-name?a=1', 'old-name', 'new-name', '/site/'));
	pg_assert_same('/site/en/team/new-name', _form_destination('/site/en/team/old-name', 'old-name', 'new-name', '/site/'));
	pg_assert_same('/team/old-name', _form_destination('/team/old-name', 'old-name', 'new-name', '/site/'), 'outside the folder');
	pg_assert_same('/site//team/old-name', _form_destination('/site//team/old-name', 'old-name', 'new-name', '/site/'));
}

function test_form_destination_reads_which_page_names_the_records()
{
	$pages = _form_destination_run()['pages'];

	pg_assert_same(array('team', 'team-system', 'person', 'people', 'Team'), array_keys(array_filter($pages)));
	pg_assert_same(13, count($pages));
}

function test_form_destination_staff_are_spared_an_unasked_rows_field()
{
	$row = '[{"code":"","values":{"1":"a"}}]';
	$rows = _form_destination_run()['rows'];

	pg_assert_same(array(true, '[]'), $rows['asked'], 'a field that was asked');
	pg_assert_same(array(true, '[]'), $rows['another field']);
	pg_assert_same(array(false, ''), $rows['never asked'], 'no empty answer is written');
	pg_assert_same(array(false, ''), $rows['never asked, unsent']);
	pg_assert_same(array(false, $row), $rows['never asked, a row']);
	pg_assert_same(array(false, '[]'), $rows['hidden'], 'hidden by the form\'s rules');
	pg_assert_same(array(false, ''), $rows['optional'], 'nor for an optional field');
	pg_assert_same(array(false, '[]'), $rows['optional, asked'], 'an optional field left empty is written');
	pg_assert_same(array(true, '[]'), $rows['last row removed']);
}

function test_form_destination_a_visitor_is_spared_a_hidden_rows_field()
{
	$rows = _form_destination_run()['rows'];

	pg_assert_same(array(true, '[]'), $rows['visitor, asked'], 'shown and required');
	pg_assert_same(array(false, ''), $rows['visitor, never asked']);
	pg_assert_same(array(false, '[]'), $rows['visitor, hidden, was empty']);
	pg_assert_same(array(true, '[]'), $rows['visitor, hidden, holds rows'], 'the rows it holds are not emptied');
	pg_assert_same(array(false, ''), $rows['visitor, hidden, unsent'], 'the rows stay');
	pg_assert_same(array(false, '[]'), $rows['staff, hidden, holds rows'], 'staff may empty it');
}

function test_form_destination_a_visitor_removes_the_last_row()
{
	$rows = _form_destination_run()['rows'];

	pg_assert_same(array(false, '[]'), $rows['visitor, last row, optional']);
	pg_assert_same(array(true, '[]'), $rows['visitor, last row, required']);
}

function test_form_destination_a_visitors_rows_field_reads_as_stored()
{
	$own = _form_destination_run()['own'];

	pg_assert_same(array(array(7), 'A1', 'C3', '[]'), $own['another record\'s row'], 'other fields and the posted list stay');
	pg_assert_same(array(array(7), 'A1', 'C3', '[]'), $own['a list']);
	pg_assert_same(array(array(7), 'A1, B2', 'C3', '[]'), $own['emptied']);
	pg_assert_same(array(array(7), '', 'C3', '[]'), $own['a new record']);
}

// The posted list against what the record lists, in the writer itself.
function test_form_destination_the_writer_takes_only_listed_rows()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');

	$calls = array();
	$ops = array();

	foreach (array('create' => 'N1', 'update' => true, 'set' => true, 'delete' => true) as $name => $answer) {
		$ops[$name] = function ($first) use ($name, $answer, &$calls) {
			$calls[] = $name . ' ' . (is_array($first) ? '' : $first);

			return $answer;
		};
	}

	$spec = array('ok' => true, 'page_id' => 70, 'fields' => array());
	$row = function ($code) { return array('code' => $code, 'values' => array()); };

	foreach (array(array($row('C3')), array($row('A1'), $row('C3')), array($row('c3'))) as $posted) {
		$result = pg_coll_rows_write($spec, 'A1', $posted, true, $ops);
		pg_assert_same(false, $result['ok'], json_encode($posted));
	}

	pg_assert_same(array(), $calls, 'nothing is written or deleted');

	pg_coll_rows_write($spec, 'A1, B2', array($row('B2'), $row('')), true, $ops);
	pg_assert_same(array('create ', 'update B2', 'set B2, N1', 'delete A1'), $calls, 'its own rows change, are added and deleted');
}

function test_form_destination_leaves_the_edit_form()
{
	foreach (array(
		'/view?edit_submitted_form=true'            => '/view',
		'/view?edit_submitted_form=true&r=A'        => '/view?r=A',
		'/view?r=A&edit_submitted_form=true'        => '/view?r=A',
		'/view?a=1&edit_submitted_form=true&r=A'    => '/view?a=1&r=A',
		'/view?edit_submitted_form=true&r=A#top'    => '/view?r=A#top',
		'/view?edit_submitted_form=true#top'        => '/view#top',
		'/view?edit_submitted_form=true&r=A&edit_submitted_form=true' => '/view?r=A',
		'/view?edit_submitted_form=true&next=/a?b=1' => '/view?next=/a?b=1',
	) as $from => $to) {
		pg_assert_same($to, pg_submitted_form_send_to_without_edit($from), $from);
	}

	foreach (array(
		'', '/view', '/view?', '/view?r=A', '/view?r=A&&b=', '/view#top', '/view#?edit_submitted_form=true',
		'/view?edit_submitted_form=trueish&r=A', '/view?re_edit_submitted_form=true', '/view?edit_submitted_form=false',
	) as $address) {
		pg_assert_same($address, pg_submitted_form_send_to_without_edit($address), $address);
	}
}

function test_form_destination_the_screen_asks_both()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains('pg_submitted_form_renamed_send_to($send_to, $old_address_name, $new_address_name, PATH, null,', $screen);
	pg_assert_contains('$not_asked = !isset($stored_answers[(int) $field[\'id\']]);', $screen, 'an upload added later');
	pg_assert_contains("if (\$spared) {\n                \$spared_fields[(int) \$field['id']] = \$not_asked;", $screen, 'a visitor too');
	pg_assert_contains('$submitted_forms_manager, array_merge($not_offered, $not_written));', $screen, 'an answer the save does not write hides nothing');
	pg_assert_contains('pg_submitted_form_send_to_without_edit($send_to);', $screen);
	pg_assert_contains('!$submitted_forms_manager, $not_offered, $spared_fields);', $screen);

	$own = strpos($screen, 'pg_coll_rows_visitor_values($liveform, $page_id, (string) $id);');
	pg_assert_same(true, ($own !== false) && ($own < strpos($screen, '// Before the checks: the address name')), 'a visitor\'s own value before the checks');
	pg_assert_contains('$ids = pg_coll_rows_visitor_values($liveform, $page_id, \'\');', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php'), 'a new record');
}
