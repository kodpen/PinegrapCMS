<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the image editor's door and panel chat attachments: a request
 * that names a file a team chat message carries is refused unless the user
 * is a side of that conversation or a role-0 administrator, before any
 * action reads its pixels or saves a copy of it in a folder that opens to
 * others.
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

function test_image_editor_request_files()
{
	pg_assert_same(array('ids' => array(5, 7, 9), 'names' => array('a.png')), pg_image_editor_request_files(array(
		'file_id' => '5', 'to' => 7, 'target' => '9', 'file_name' => 'a.png', 'folder_id' => 3, 'version_id' => 4)), 'every key naming a file');
	pg_assert_same(array('ids' => array(5), 'names' => array()), pg_image_editor_request_files(array(
		'file_id' => 5, 'to' => '5', 'file_name' => '')), 'one id once, no empty name');
	pg_assert_same(array('ids' => array(), 'names' => array()), pg_image_editor_request_files(array(
		'file_id' => array(5), 'to' => '-2', 'target' => 'x', 'file_name' => array('a.png'))), 'arrays and non-positive values name nothing');
	pg_assert_same(array('ids' => array(), 'names' => array()), pg_image_editor_request_files(null), 'no request');
}

function test_image_editor_files_refused_names_nothing()
{
	pg_assert_false(pg_image_editor_files_refused(array('ids' => array(), 'names' => array()), array('id' => 5, 'role' => 2)), 'a request naming no file');
}

function test_image_editor_api_gates_chat_attachments()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/image_editor_api.php');
	$gate = strpos($source, 'pg_image_editor_files_refused(');

	pg_assert_true($gate !== false, 'the door asks the gate');
	pg_assert_true($gate < strpos($source, 'pg_image_editor_api($image_editor_body'), 'before any action runs');
	pg_assert_contains('pg_files_open(', pg_test_function_source('pg_image_editor_files_refused'), 'of the files the request names');
}
