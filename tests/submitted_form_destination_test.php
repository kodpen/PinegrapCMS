<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Submitted Form after a save: only the record's own address follows its
 * new address name (includes/fn/submitted_form_destination.php), and staff
 * are not asked for a required rows field or upload nobody was asked for.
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

	pg_assert_same(array(true, '[]'), $rows['asked'], 'a visitor, or a field that was asked');
	pg_assert_same(array(true, '[]'), $rows['another field']);
	pg_assert_same(array(false, ''), $rows['never asked'], 'no empty answer is written');
	pg_assert_same(array(false, ''), $rows['never asked, unsent']);
	pg_assert_same(array(false, $row), $rows['never asked, a row']);
	pg_assert_same(array(false, '[]'), $rows['hidden'], 'hidden by the form\'s rules');
	pg_assert_same(array(false, '[]'), $rows['optional'], 'an optional field is written as before');
	pg_assert_same(array(true, '[]'), $rows['last row removed']);
}

function test_form_destination_the_screen_asks_both()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');

	pg_assert_contains('pg_submitted_form_renamed_send_to($send_to, $old_address_name, $new_address_name, PATH, null,', $screen);
	pg_assert_contains('$not_asked = !isset($stored_answers[(int) $field[\'id\']]);', $screen, 'an upload added later');
	pg_assert_contains('if ($spared && $submitted_forms_manager) {', $screen, 'a visitor is spared no rows field');
	pg_assert_contains('!$submitted_forms_manager, $not_offered, $spared_fields);', $screen);
}
