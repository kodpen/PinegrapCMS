<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search box of the submitted forms list over what was answered
 * (pg_submitted_form_list_search()): run on real rows, it lists what a
 * search of each submission's answers joined into one text lists, and reads
 * no joined text, which MySQL cuts at 1,024 bytes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(__DIR__ . '/helpers/sqlite.php');

/**
 * LIKE as the site's collation has it, without case and accents, with \ as
 * the escape character. The dotless ı is a letter of its own.
 */
function submitted_form_list_answer_search_test_like($pattern, $value)
{
	if (($pattern === null) || ($value === null)) {
		return null;
	}

	$plain = function ($text) {
		return mb_strtolower(pg_list_search_bare($text), 'UTF-8');
	};
	$text = stripcslashes(substr((string) $pattern, 1, -1));

	return (mb_strpos($plain((string) $value), $plain($text), 0, 'UTF-8') === false) ? 0 : 1;
}

function submitted_form_list_answer_search_test_db()
{
	$db = pg_test_sqlite(array(
		'like' => 'submitted_form_list_answer_search_test_like',
		'concat_ws' => function ($between, ...$parts) {
			return implode($between, array_filter($parts, 'is_string'));
		},
		'number' => function ($text) {
			return str_replace(pg_sms_number_separators(), '', (string) $text);
		},
		'char_length' => function ($text) {
			return mb_strlen((string) $text, 'UTF-8');
		},
	));
	$db->exec('CREATE TABLE forms (id INTEGER, page_id INTEGER, reference_code TEXT, complete INTEGER)');
	$db->exec('CREATE TABLE form_data (form_id INTEGER, form_field_id INTEGER, data TEXT)');
	$db->exec('CREATE TABLE form_fields (id INTEGER, collection_kind TEXT, reference_page_id INTEGER, rss_field TEXT, office_use_only INTEGER)');
	$db->exec("INSERT INTO form_fields VALUES (1, '', 0, '', 0), (2, '', 0, '', 0), (3, 'reference', 90, '', 0), (4, '', 0, 'title', 0), (5, '', 0, '', 1), (6, '', 0, 'title', 1)");

	$long = str_repeat('lorem ipsum ', 200);
	$forms = array(
		1 => array(5, array(array(1, 'Yıldız sokak 5'), array(2, 'Call me'))),
		2 => array(5, array(array(1, $long . 'zebra'), array(2, 'Weißgerber'))),
		3 => array(5, array(array(1, 'İstanbul'), array(2, '100% sure_thing'), array(3, 'HOUSE1'))),
		4 => array(5, array(array(1, 'YILDIZ'), array(1, 'zebra'), array(3, 'FLAT22'))),
		5 => array(5, array()),
		6 => array(5, array(array(1, ''), array(2, 'ayse@example.com 山田太郎'))),
		7 => array(90, array(array(4, 'Stone house by the sea'), array(5, 'cellar'), array(6, 'attic'))),
		8 => array(90, array(array(4, 'Flat in the city'))),
	);
	$codes = array(7 => 'HOUSE1', 8 => 'FLAT22');

	foreach ($forms as $id => $form) {
		$db->exec('INSERT INTO forms VALUES (' . $id . ', ' . $form[0] . ", '" . ($codes[$id] ?? 'CODE' . $id) . "', 1)");

		foreach ($form[1] as $answer) {
			$db->prepare('INSERT INTO form_data VALUES (?, ?, ?)')->execute(array($id, $answer[0], $answer[1]));
		}
	}

	return $db;
}

/**
 * The ids a condition on forms lists. SQLite has one encoding and spells the
 * null-safe comparison and the joined text otherwise; its parser takes no
 * REPLACE nested once for each separator of a phone number.
 */
function submitted_form_list_answer_search_test_ids($db, $where)
{
	$sql = preg_replace(
		array('/ COLLATE \w+/', '/ USING \w+\)/', '/\bCONVERT\(/', '/<=>/', "/ SEPARATOR '\n'\)/"),
		array('', ')', '(', 'IS', ', char(10))'),
		str_replace(pg_sms_number_sql('form_data.data'), 'number(form_data.data)', $where['sql']));
	$statement = $db->prepare('SELECT forms.id FROM forms WHERE ' . $sql . ' ORDER BY forms.id');
	$statement->execute($where['params']);

	return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

// The answers' columns of the box, the last ones, without the tables the
// list joins.
function submitted_form_list_answer_search_test_columns()
{
	return array_slice(pg_submitted_form_list_search(true)['columns'], -2);
}

function test_submitted_form_list_answer_search_finds_what_a_joined_text_finds()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = submitted_form_list_answer_search_test_db();
	$now = array('search' => array('columns' => submitted_form_list_answer_search_test_columns(), 'labels' => array()));
	$joined = array('search' => array('labels' => array(), 'columns' => array(
		"(SELECT GROUP_CONCAT(form_data.data SEPARATOR '\n') FROM form_data WHERE form_data.form_id = forms.id)",
		"(SELECT GROUP_CONCAT(title_data.data SEPARATOR '\n')
			FROM form_data AS reference_data
			INNER JOIN form_fields AS reference_field ON (reference_field.id = reference_data.form_field_id) AND (reference_field.collection_kind = 'reference')
			INNER JOIN forms AS referenced ON (referenced.reference_code = reference_data.data) AND (referenced.page_id = reference_field.reference_page_id)
			INNER JOIN form_data AS title_data ON (title_data.form_id = referenced.id)
			INNER JOIN form_fields AS title_field ON (title_field.id = title_data.form_field_id) AND (title_field.rss_field = 'title') AND (title_field.office_use_only = 0)
			WHERE (reference_data.form_id = forms.id) AND (reference_data.data != ''))",
	)));

	$cases = array(
		'zebra' => array(2, 4),
		'yildiz' => null,
		'YILDIZ' => null,
		'Yıldız' => null,
		'ıstanbul' => null,
		'weissgerber' => array(2),
		'100%' => array(3),
		'sure_t' => array(3),
		'%' => array(3),
		'"call me"' => array(1),
		'5 call' => array(1),
		'zebra lorem' => array(2),
		'zebra call' => array(),
		'ayse@example.com' => array(6),
		'山田' => array(6),
		'sea' => array(3, 7),
		'"by the sea"' => array(3, 7),
		'cellar' => array(7),
		'attic' => array(7),
		'!zebra' => array(1, 3, 5, 6, 7, 8),
		'house !cellar' => array(3),
		'nothing' => array(),
	);

	foreach (array('', 'utf8mb4') as $turkish) {
		foreach ($cases as $typed => $listed) {
			$ids = array();

			foreach (array($now, $joined) as $source) {
				$sql = array();
				$params = array();

				// The words as pg_list_table_search_where() puts them together,
				// on a site in Turkish and on one that is not.
				foreach (pg_list_table_search_terms($source, $typed) as $term) {
					$left_out = (substr($term, 0, 1) === '!');
					$where = pg_list_search_where(array($left_out ? substr($term, 1) : $term), $source['search']['columns'], array(), $turkish);
					$sql[] = $left_out ? 'NOT COALESCE(' . $where['sql'] . ', 0)' : $where['sql'];
					$params = array_merge($params, $where['params']);
				}

				$ids[] = submitted_form_list_answer_search_test_ids($db, array('sql' => implode(' AND ', $sql), 'params' => $params));
			}

			pg_assert_same($ids[1], $ids[0], $typed . ' ' . $turkish . ', as one joined text');

			if ($listed !== null) {
				pg_assert_same($listed, $ids[0], $typed . ' ' . $turkish);
			}
		}
	}

	$where = pg_list_search_where(array('yildiz'), $now['search']['columns'], array(), 'utf8mb4');
	pg_assert_same(array(1, 4), submitted_form_list_answer_search_test_ids($db, $where), 'I, İ, ı and i are one letter on a site in Turkish');
}

// Two words in quotes are looked for inside one answer: the end of one and
// the start of the next are no phrase the visitor wrote.
function test_submitted_form_list_answer_search_phrase_stays_in_one_answer()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = submitted_form_list_answer_search_test_db();
	$where = pg_list_search_where(array("5\nCall"), submitted_form_list_answer_search_test_columns(), array(), '');
	pg_assert_same(array(), submitted_form_list_answer_search_test_ids($db, $where));
}

// The box of a reference field asks that field's records for the title.
function test_submitted_form_list_answer_search_field_box_reads_the_title()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = submitted_form_list_answer_search_test_db();
	$db->exec('ALTER TABLE form_data ADD COLUMN file_id INTEGER DEFAULT 0');
	$db->exec('CREATE TABLE files (id INTEGER, name TEXT)');
	$ids = function ($field, $text) use ($db) {
		$condition = pg_submitted_form_list_field_condition($field, $text, true);
		$condition['sql'] = preg_replace('/\bIF\(/', 'IIF(', $condition['sql']);

		return submitted_form_list_answer_search_test_ids($db, $condition);
	};

	pg_assert_same(array(3), $ids(3, 'by the sea'), 'the title of the chosen record');
	pg_assert_same(array(3), $ids(3, 'house1'), 'or its reference code');
	pg_assert_same(array(), $ids(3, 'attic'), 'never a title kept for the office');
	pg_assert_same(array(), $ids(1, 'by the sea'), 'another field');
}

// The server's limit on joined text is no part of the search: MySQL refused
// the statement that raised it and cut the answers.
function test_submitted_form_list_answer_search_joins_no_text()
{
	$where = pg_list_search_where(array('zebra'), pg_submitted_form_list_search(true)['columns'], array(), 'utf8mb4');

	pg_assert_false(strpos($where['sql'], 'GROUP_CONCAT'), 'the search box');
	pg_assert_false(strpos(pg_submitted_form_list_field_condition(12, 'sea', true)['sql'], 'GROUP_CONCAT'), 'a field\'s box');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
}

// A caller's number is looked for by its digits, however the visitor and the
// person at the desk each wrote it.
function test_submitted_form_list_answer_search_finds_a_phone_number_however_written()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = submitted_form_list_answer_search_test_db();
	$db->exec("INSERT INTO form_data VALUES (1, 1, '0555 000 00 11'), (2, 1, '+90 (555) 000-00-11'), (3, 1, '0555 000 00 12'),
		(4, 1, 'The parts we need are 5550 and 000 and 011, to be brought on Monday')");
	$source = array('search' => array('labels' => array(), 'columns' => array_slice(pg_submitted_form_list_search()['columns'], 5)));
	$ids = function ($typed) use ($db, $source) {
		return submitted_form_list_answer_search_test_ids($db,
			pg_list_search_where(pg_list_table_search_terms($source, $typed), $source['search']['columns'], array(), ''));
	};

	foreach (array('0555 000 00 11', '05550000011', '+90 555 000 00 11', '555 000 00 11', '0090 555 0000011') as $typed) {
		pg_assert_same(array(1, 2), $ids($typed), $typed);
	}

	pg_assert_same(array(4), $ids('5550 000'), 'a part of a number stays words');
	pg_assert_same(array(2, 4), $ids('zebra'), 'a word that is no number');
}
