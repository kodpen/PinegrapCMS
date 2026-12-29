<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads answers that point at another record as a manager and as a person
 * who may edit the form alone, and prints what ws_answers_pointed() gives as
 * JSON. A process of its own: the records come from functions of its own.
 * Usage: php answer_points_run.php <json: role, answers, new>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});

// The files answer_fields.php loads, without a database behind them.
define('PG_FUNCTIONS_DIR', sys_get_temp_dir() . '/pg_answer_points_' . getmypid());
$pg_points_real = dirname(dirname(__DIR__)) . '/pinegrap/includes';
mkdir(PG_FUNCTIONS_DIR . '/includes/fn', 0700, true);
file_put_contents(PG_FUNCTIONS_DIR . '/includes/fn/reference_choices.php', '<?php ');
file_put_contents(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php', '<?php ');
register_shutdown_function(function () {
	foreach (array('/includes/fn/reference_choices.php', '/includes/fn/submitted_form_writes.php') as $file) {
		unlink(PG_FUNCTIONS_DIR . $file);
	}

	rmdir(PG_FUNCTIONS_DIR . '/includes/fn');
	rmdir(PG_FUNCTIONS_DIR . '/includes');
	rmdir(PG_FUNCTIONS_DIR);
});

function escape($text) { return addslashes((string) $text); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', (string) $text['vars'], $text['string']) : $text; }

// Form 7 (works) stands in folder 1, the artists' form 8 in folder 2.
function db_value($sql) { return (strpos($sql, "page_id = '7'") !== false) ? '1' : '2'; }
function pg_page_person_edit_access($page_id, $folder, $user_id, $role) { return ($role < 3) || ($folder === 1); }
function pg_coll_field_kinds($page_id) { return ($page_id === 7) ? array(1 => array('kind' => 'reference', 'reference_page_id' => 8), 2 => array('kind' => 'reference', 'reference_page_id' => 9)) : array(); }

function pg_submitted_form_fields($page_id)
{
	return array(
		array('id' => 1, 'name' => 'artist', 'type' => 'pick list', 'multiple' => '0', 'required' => '1'),
		array('id' => 2, 'name' => 'show', 'type' => 'pick list', 'multiple' => '0', 'required' => '0'),
		array('id' => 3, 'name' => 'title', 'type' => 'text box', 'multiple' => '0', 'required' => '1'),
	);
}

function pg_reference_shown_sql($form, $for_everyone = null) { return $for_everyone ? 'SHOWN' : null; }

// Of the two artists visitors are offered one.
function pg_coll_reference_options($form, $shown = null)
{
	$all = ($form === 8) ? array('AAAAAAAAAA' => 'Ada', 'BBBBBBBBBB' => 'Hidden') : array();
	$all = (strpos((string) $shown, 'SHOWN') !== false) ? array_diff($all, array('Hidden')) : $all;

	return preg_match("/IN \('([^']*)'/", (string) $shown, $match) ? array_intersect_key($all, array($match[1] => 1)) : $all;
}

function pg_reference_with_asked($options, $asked, $offered_of)
{
	return $options + (($asked === '') ? array() : $offered_of(array($asked)));
}

require $pg_points_real . '/workspace/answer_fields.php';
$pg_points_input = json_decode((string) $argv[1], true);
echo json_encode(ws_answers_pointed(array('id' => 5, 'role' => $pg_points_input['role']), $pg_points_input['answers'], 7, !empty($pg_points_input['new'])));
