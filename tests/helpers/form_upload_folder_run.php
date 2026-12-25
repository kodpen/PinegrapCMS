<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks which upload folder a save writes for a form's field
 * (pg_form_upload_folder_for_save()) with the database replaced by a
 * stand-in, and prints the folder and what the save says. A process of its
 * own, because the test runner has the real db_value().
 * Usage: php form_upload_folder_run.php <json: id (of the field, 0 for a new
 *        one), folder (the control's, null for none), stored (the field's),
 *        folders (ids there are), may (ids the person saving may edit, null
 *        while nobody is signed in)>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_uf_input = json_decode((string) $argv[1], true);

function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => implode('', (array) $text['vars']))) : $text; }

function check_edit_access($folder)
{
	global $pg_uf_input;
	return in_array((int) $folder, (array) $pg_uf_input['may'], true);
}

function db_value($sql)
{
	global $pg_uf_input;

	if (preg_match("/FROM folder WHERE folder_id = '(\d+)'/", $sql, $found)) {
		return in_array((int) $found[1], $pg_uf_input['folders'], true) ? '1' : '0';
	}

	return (string) $pg_uf_input['stored'];
}

require PG_FUNCTIONS_DIR . '/includes/fn/form_upload_folder.php';

$pg_uf_folder = pg_form_upload_folder_for_save($pg_uf_input['id'], $pg_uf_input['folder'], 'CV');

echo json_encode(array('folder' => $pg_uf_folder, 'said' => pg_form_upload_folder_refused_text()));
