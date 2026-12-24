<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the review reads of includes/fn/application_my_reviews.php over an
 * in-memory SQLite copy of their tables and prints which file each asker
 * gets as JSON. A process of its own, because the stand-ins take names the
 * test runner has. Usage: php application_review_file_run.php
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
define('OUTPUT_PATH', '/');

class S { public static $pdo; }

function _pg_application_rows($sql, array $params = array())
{
	$statement = S::$pdo->prepare($sql);
	$statement->execute($params);

	return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function pg_application_program_get($id)
{
	$rows = _pg_application_rows('SELECT * FROM application_programs WHERE id = ?', array((int) $id));

	return $rows ? array('id' => 1, 'page_id' => 5, 'status' => (int) $rows[0]['status'], 'round' => 1, 'blind' => 1,
		'blind_fields' => array('consent'), 'rounds' => array(array('criteria' => array(), 'ends_at' => 0))) : null;
}

// The rule itself is tested in tests/application_incomplete_record_test.php.
function pg_application_entry_counts($complete, $decision) { return ((int) $complete === 1) || ((int) $decision !== 0); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function prepare_form_data_for_output($data, $type) { return h($data); }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_my_reviews.php');

// Entry 1 is given to panel user 40 (review 1) and to outside juror 2
// (review 2); entry 2 to panel user 41 alone (review 3).
function fresh()
{
	S::$pdo = new PDO('sqlite::memory:');
	S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach (array(
		'CREATE TABLE application_programs (id INT, status INT)',
		'CREATE TABLE application_reviewers (id INT, user_id INT, revoked_at INT)',
		'CREATE TABLE application_reviews (id INT, program_id INT, entry_id INT, reviewer_id INT, round INT, status INT, scores TEXT)',
		'CREATE TABLE application_entries (id INT, program_id INT, form_id INT, category TEXT, decision INT)',
		'CREATE TABLE forms (id INT, reference_code TEXT, complete INT)',
		'CREATE TABLE form_fields (id INT, page_id INT, name TEXT, label TEXT, type TEXT, contact_field TEXT, wysiwyg INT, office_use_only INT, sort_order INT)',
		'CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT, file_id INT)',
		'CREATE TABLE files (id INT, name TEXT)',
		'INSERT INTO application_programs VALUES (1, 1)',
		'INSERT INTO application_reviewers VALUES (1, 40, 0), (2, 0, 0), (3, 41, 0)',
		'INSERT INTO application_reviews VALUES (1, 1, 1, 1, 1, 0, NULL), (2, 1, 1, 2, 1, 0, NULL), (3, 1, 2, 3, 1, 0, NULL)',
		"INSERT INTO application_entries VALUES (1, 1, 100, '', 0), (2, 1, 200, '', 0)",
		"INSERT INTO forms VALUES (100, 'AAA', 1), (200, 'BBB', 1)",
		"INSERT INTO form_fields VALUES (1, 5, 'photo', 'Photo', 'file upload', '', 0, 0, 1), (2, 5, 'consent', 'Consent', 'file upload', '', 0, 0, 2), (3, 5, 'staff_note', 'Note', 'file upload', '', 0, 1, 3)",
		"INSERT INTO form_data (form_id, form_field_id, data, file_id) VALUES (100, 1, '', 11), (100, 2, '', 12), (100, 3, '', 13), (200, 1, '', 21)",
		"INSERT INTO files VALUES (11, 'photo-1.jpg'), (12, 'consent-1.pdf'), (13, 'note-1.pdf'), (21, 'photo-2.jpg')",
	) as $sql) {
		S::$pdo->exec($sql);
	}

	// What the entry's photo is told and measured by.
	foreach (array(
		"ALTER TABLE form_fields ADD COLUMN collection_kind TEXT DEFAULT ''",
		"UPDATE form_fields SET collection_kind = 'image' WHERE id = 1",
		'ALTER TABLE files ADD COLUMN type TEXT',
		'ALTER TABLE files ADD COLUMN image_width INT',
		'ALTER TABLE files ADD COLUMN image_height INT',
	) as $sql) {
		S::$pdo->exec($sql);
	}
}

function pg_coll_image_name_ok($name) { return substr((string) $name, -4) === '.jpg'; }
function named($file) { return ($file === null) ? '' : $file['name']; }
function panel($review_id, $user_id, $file_id) { return named(pg_application_review_file(pg_application_my_review($review_id, $user_id), $file_id)); }
function juror($review_id, $reviewer_id, $file_id) { return named(pg_application_review_file(pg_application_juror_review($review_id, $reviewer_id), $file_id)); }

$out = array();

fresh();
$out['own'] = array(panel(1, 40, 11), juror(2, 2, 11));
$out['hidden_field'] = array(panel(1, 40, 12), juror(2, 2, 12));
$out['office_field'] = array(panel(1, 40, 13), juror(2, 2, 13));
$out['other_entry_file'] = array(panel(1, 40, 21), juror(2, 2, 21));
$out['other_reviewers_review'] = array(panel(3, 40, 21), panel(2, 40, 11), juror(3, 2, 21), juror(1, 2, 11));
$out['nobody'] = array(panel(2, 0, 11), panel(1, 0, 11), juror(2, 0, 11));

foreach (array(
	'passed_on' => 'UPDATE application_reviews SET status = 3',
	'removed' => 'UPDATE application_reviewers SET revoked_at = 5',
	'draft' => 'UPDATE application_programs SET status = 0',
	'taken_back' => 'DELETE FROM application_reviews',
	'incomplete' => 'UPDATE forms SET complete = 0',
	'incomplete_decided' => 'UPDATE forms SET complete = 0; UPDATE application_entries SET decision = 1',
) as $case => $sql) {
	fresh();
	S::$pdo->exec($sql);
	$out[$case] = array(panel(1, 40, 11), juror(2, 2, 11));
}

echo json_encode($out);
