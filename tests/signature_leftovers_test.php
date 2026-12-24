<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the signature drawings no record points at
 * (includes/fn/signature_leftovers.php): which files are looked at, what
 * counts as pointing at one, the list and its delete, and the line of the
 * maintenance tools.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/signature_leftovers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');

function _signature_left_name($record, $hex = '0123456789abcdef')
{
	return 'signature_' . $record . '_7_' . $hex . '.png';
}

// Only the name the site itself gives a drawing, never a person's upload.
function test_signature_leftovers_look_at_the_sites_own_names_only()
{
	pg_assert_same(12, pg_signature_left_record(_signature_left_name(12)));

	foreach (array('signature.png', 'signature_12.png', 'signature_12_7.png', 'signature_12_7_0123456789abcde.png', 'signature_12_7_0123456789abcdef.jpg',
		'my_signature_12_7_0123456789abcdef.png', 'signature_12_7_0123456789abcdef.png.php', "signature_12_7_0123456789abcdef.png\n",
		'pgbin_5_signature_12_7_0123456789abcdef.png', 'signature_12_7_0123456789ABCDEF.png', 'quote_signature_12.png') as $name) {
		pg_assert_same(0, pg_signature_left_record($name), $name);
	}

	// The writer's name is the one read here.
	$writer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signature.php');
	pg_assert_contains("'signature_' . (int) \$form_id . '_' . (int) \$form_field_id . '_' . substr(bin2hex(random_bytes(8)), 0, 16) . '.png'", $writer);
}

// A record that is there, an id or a name held anywhere: each keeps it.
function test_signature_leftovers_drop_what_anything_points_at()
{
	$files = array();
	foreach (array(1, 2, 3, 4, 5) as $id) {
		$files[] = array('id' => (string) $id, 'name' => _signature_left_name($id + 10), 'size' => '900');
	}
	$ids = function ($left) {
		return array_map(function ($file) { return (int) $file['id']; }, $left);
	};

	pg_assert_same(array(1, 2, 3, 4, 5), $ids(pg_signature_left_filter($files, array(), array(), array())), 'nothing points at them');
	pg_assert_same(array(2, 3, 4, 5), $ids(pg_signature_left_filter($files, array(11), array(), array())), 'the record is there');
	pg_assert_same(array(1, 2, 4, 5), $ids(pg_signature_left_filter($files, array(), array(3), array())), 'something holds its id');
	pg_assert_same(array(1, 2, 3, 5), $ids(pg_signature_left_filter($files, array(), array(), array(strtoupper(_signature_left_name(14))))), 'something writes its name, in any case');
}

// The names a text writes, encoded addresses and markup around them.
function test_signature_leftovers_read_names_out_of_a_text()
{
	$text = '<img src="/' . _signature_left_name(3) . '?v=2"> {"a":"\/x\/' . _signature_left_name(4) . '"} signature_pad signature_1_2';
	pg_assert_same(array(_signature_left_name(3), _signature_left_name(4)), pg_signature_left_names($text));
	pg_assert_same(array(), pg_signature_left_names('signature'));
	pg_assert_same(array(_signature_left_name(3)), pg_signature_left_names('photo_' . _signature_left_name(3) . '.bak'), 'in doubt it counts as named');
}

// Every column that can hold a file's id or a name is asked, not a list kept by hand.
function test_signature_leftovers_columns()
{
	$rows = array();
	foreach (array(
		array('form_signatures', 'file_id', 'int', null), array('ws_tasks', 'cover_file_id', 'int', null), array('x_new', 'file_ids', 'varchar', '255'),
		array('email_campaigns', 'email_campaign_profile_id', 'int', null), array('file_versions', 'file_id', 'int', null),
		array('page', 'page_tree_json', 'longtext', '4294967295'), array('page', 'page_name', 'varchar', '100'), array('page', 'flag', 'varchar', '10'),
		array('x_new', 'packed', 'blob', '65535'), array('x_new', 'doc', 'json', null), array('files', 'name', 'varchar', '255'), array('log', 'log_description', 'text', '65535'),
	) as $row) {
		$rows[] = array('table_name' => $row[0], 'column_name' => $row[1], 'data_type' => $row[2], 'length' => $row[3]);
	}
	$columns = pg_signature_left_columns($rows);

	pg_assert_same(array('form_signatures' => array('file_id'), 'ws_tasks' => array('cover_file_id')), $columns['ids'], 'a profile id is no file id, a file\'s own versions are no use');
	pg_assert_same(array('x_new' => array('file_ids')), $columns['lists']);
	pg_assert_same(array('x_new' => array('file_ids' => true, 'packed' => false, 'doc' => true), 'page' => array('page_tree_json' => true, 'page_name' => true)), $columns['texts'], 'texts long enough for a name; the file\'s own row and the logs are no use');
}

function test_signature_leftovers_list()
{
	$files = array();
	for ($i = 1; $i <= PG_SIGNATURE_LEFT_BATCH + 5; $i++) {
		$files[] = array('id' => (string) $i, 'name' => _signature_left_name($i), 'size' => '900');
	}

	$answer = pg_signature_left_answer(array('files' => $files, 'error' => ''));
	pg_assert_same(PG_SIGNATURE_LEFT_BATCH + 5, $answer['count'], 'the whole number');
	pg_assert_same(PG_SIGNATURE_LEFT_BATCH, substr_count($answer['html'], '<li '), 'one batch a press');
	pg_assert_contains('data-pg-run-action="signature_left_run"', $answer['html']);
	pg_assert_contains('data-pg-clean-up-key="' . pg_signature_left_key($files) . '"', $answer['html']);

	$one = pg_signature_left_answer(array('files' => array_slice($files, 0, 1), 'error' => ''));
	pg_assert_contains(h(lang('1 signature drawing')), $one['html']);

	$none = pg_signature_left_answer(array('files' => array(), 'error' => ''));
	pg_assert_contains(h(lang('No signature drawing is left behind.')), $none['html']);
	pg_assert_true(strpos($none['html'], 'data-pg-clean-up-run') === false, 'nothing to press');

	$unread = pg_signature_left_answer(array('files' => $files, 'error' => 'page'));
	pg_assert_true(strpos($unread['html'], 'data-pg-clean-up-run') === false, 'a table that cannot be read: nothing is offered');
	pg_assert_same(0, $unread['count']);

	pg_assert_true(pg_signature_left_key($files) !== pg_signature_left_key(array_slice($files, 1)), 'another list, another key');
}

// The delete reads everything again, holds to the list shown, goes through
// the bin and is logged; its action asks for what Clean Up asks.
function test_signature_leftovers_delete()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signature_leftovers.php');
	$delete = substr($source, strpos($source, 'function pg_signature_left_delete('));
	// The list is read without the File Manager's functions loaded.
	pg_assert_contains('pg_recycle_bin_folder_ids()', $source);
	pg_assert_true(strpos($source, 'pg_recycle_is_inside(') === false, 'that one needs the File Manager');
	pg_assert_contains('pg_signature_left_read()', $delete);
	pg_assert_contains('hash_equals(', $delete);
	pg_assert_contains('pg_recycle_file(', $delete);
	pg_assert_contains('log_activity(', $delete);
	pg_assert_contains("'/view_folder_and_files_f.php'", $delete, 'with what makes the bin on a site that has none yet');
	pg_assert_true(strpos($source, 'unlink(') === false && strpos($source, 'DELETE FROM') === false, 'nothing is deleted past the bin');

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/security.php');
	$run = substr($panel, strpos($panel, 'function pg_panel_signature_left_run('));
	foreach (array('pg_panel_security_scan_user()', "!== 'POST'", 'validate_token()') as $gate) {
		pg_assert_contains($gate, $run);
	}
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_contains("'signature_left_run' => array('file' => 'security.php', 'handler' => 'pg_panel_signature_left_run', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true)", $actions);
}

// The line stands beside Clean Up, only on a site that has such drawings.
function test_signature_leftovers_tool_line()
{
	$facts = array('checks' => array(), 'myisam_tables' => 0, 'server_rules' => array('todo' => 0, 'valid' => true),
		'ca_bundle' => array('ok' => true, 'missing' => false, 'stamp' => 1, 'count' => 1, 'source' => 'x', 'state' => 'ok', 'age' => 0, 'path' => '', 'used' => true),
		'ca_bundle_date' => '', 'storage' => array(), 'image_formats' => array(), 'software_dir' => 'pinegrap', 'clean_up_href' => '/x');
	$line = function ($facts, $role) {
		foreach (pg_maintenance_tools_list($facts, $role, false) as $line) {
			if ($line['key'] === 'signature_left') return $line;
		}
		return null;
	};

	pg_assert_same(null, @$line($facts, 0), 'no drawing on the site');
	$facts['signature_drawings'] = true;
	$shown = @$line($facts, 2);
	pg_assert_same('info', $shown['state'], 'a tool, never a problem');
	pg_assert_same('list', $shown['action']['kind']);
	pg_assert_same(null, @$line($facts, 3)['action'], 'below a manager no button');
	$html = pg_maintenance_tools_row_html(array($shown));
	pg_assert_contains('data-pg-list-action="signature_left_list"', $html);
	pg_assert_contains('data-pg-clean-up-box="signature_left"', $html);
}
