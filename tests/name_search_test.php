<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the search of names (includes/fn/name_search.php): a name typed
 * with its marks, without them or in its two-letter form finds the other
 * ones, by the same rule in the database, in PHP and in the browser, and
 * every search of people asks it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What utf8mb4_unicode_520_ci holds for one letter, for the letters used
// here: ı and i stay two, and so do ß and ss, æ and ae, þ and th.
function name_search_test_collated($text)
{
	return strtr(mb_strtolower(str_replace('İ', 'i', $text), 'UTF-8'), array(
		'ä' => 'a', 'å' => 'a', 'ç' => 'c', 'č' => 'c', 'ć' => 'c', 'đ' => 'd', 'é' => 'e', 'è' => 'e', 'ğ' => 'g', 'ł' => 'l',
		'ñ' => 'n', 'ö' => 'o', 'ø' => 'o', 'ř' => 'r', 'ş' => 's', 'ü' => 'u', 'á' => 'a',
	));
}

function name_search_test_like($text, $pattern)
{
	$regex = '';

	preg_match_all('/\\\\.|./su', name_search_test_collated($pattern), $parts);

	foreach ($parts[0] as $part) {
		$regex .= ($part === '%') ? '.*' : (($part === '_') ? '.' : preg_quote(($part[0] === '\\') ? substr($part, 1) : $part, '/'));
	}

	return preg_match('/^' . $regex . '$/su', name_search_test_collated($text)) === 1;
}

// Whether a stored name fits the SQL condition, read as a server reads it:
// the REPLACE pairs written in it, then the patterns.
function name_search_test_finds($name, $word)
{
	$where = pg_name_search_where('n', $word);
	$params = $where['params'];

	$parts = explode(' AND ', $where['sql'], 2);

	// The wide pattern stands before the exact ones.
	if (isset($parts[1]) && !name_search_test_like($name, array_shift($params))) {
		return false;
	}

	foreach (explode(' OR ', end($parts)) as $part) {
		$value = $name;

		if (preg_match_all("/, '([^']+)', '([^']+)'\)/u", $part, $pairs, PREG_SET_ORDER)) {
			foreach ($pairs as $pair) {
				$value = str_replace($pair[1], $pair[2], $value);
			}
		}

		if (name_search_test_like($value, array_shift($params))) {
			return true;
		}
	}

	return false;
}

// array(stored, typed, found)
function name_search_test_rows()
{
	return array(
		// Turkish, and German's two letters for the same marks.
		array('Öztürk', 'Ozturk', true), array('Öztürk', 'Oeztuerk', true), array('Öztürk', 'ÖZTÜRK', true),
		array('Ozturk', 'Öztürk', true), array('Oeztuerk', 'Öztürk', true), array('Özil', 'Oezil', true),
		array('Şıkoğlu', 'SIKOGLU', true), array('Şıkoğlu', 'sikoglu', true), array('Yıldız', 'YILDIZ', true), array('YILDIZ', 'yıldız', true),
		array('İnci', 'inci', true), array('İNCİ', 'INCI', true), array('Inci', 'İnci', true),
		// German
		array('Weißmüller', 'Weissmueller', true), array('Weißmüller', 'weissmuller', true), array('Weissmüller', 'Weißmüller', true),
		array('Weissmueller', 'Weißmüller', true), array('Müller-Lüdenscheidt', 'mueller-lued', true),
		// Danish and Norwegian
		array('Sørensen', 'Sorensen', true), array('Sørensen', 'Soerensen', true), array('Soerensen', 'Sørensen', true),
		array('Ågaard', 'Aagaard', true), array('Aagaard', 'Ågaard', true), array('Agaard', 'Ågaard', true), array('Kjær', 'Kjaer', true), array('KJÆR', 'kjaer', true),
		// Swedish, Spanish, Polish, Czech, Icelandic
		array('Åkerström', 'Akerstrom', true), array('Åkerström', 'Aakerstroem', true), array('Muñoz', 'Munoz', true), array('Munoz', 'Muñoz', true),
		array('Małolepszy', 'Malolepszy', true), array('Lukasiak', 'Łukasiak', true), array('Dvořák', 'Dvorak', true),
		array('Þorsson', 'Thorsson', true), array('Thorsson', 'Þorsson', true),
		// French
		array('Lebœuf', 'Leboeuf', true), array('Leboeuf', 'Lebœuf', true), array('Lebœuf', 'LEBOEUF', true), array('ŒUVRARD', 'œuvrard', true),
		array('Œuvrard', 'oeuv', true), array('Lebuf', 'Leboeuf', false), array('Hélène', 'Helene', true), array('Lætitia', 'Laetitia', true),
		// The two letters of an ordinary word find the mark and nothing else.
		array('Pöt', 'Poet', true), array('Poet', 'Poet', true), array('Pot', 'Poet', false), array('Pot Özil', 'Poet', false),
		array('Michal', 'Michael', false), array('Michael', 'Michael', true), array('Samul', 'Samuel', false),
		array('Isak', 'Isaak', false), array('Weis', 'Weiss', false), array('Tomas', 'Thomas', false), array('Yaldaz', 'Yildiz', false),
		// Two spellings without a mark are not one name.
		array('Oeztuerk', 'Ozturk', false),
		// Another script stays as it is; a pattern sign is a letter.
		array('Иванов', 'Иванов', true), array('Иванов', 'Ivanov', false), array('山田', '山田', true), array('Poet', 'P%t', false), array('Weiss', 'W_iss', false),
	);
}

function test_a_name_is_found_whatever_marks_it_is_typed_with()
{
	foreach (name_search_test_rows() as $row) {

		$say = $row[1] . ($row[2] ? ' finds ' : ' does not find ') . $row[0];

		pg_assert_same($row[2], name_search_test_finds($row[0], $row[1]), 'query: ' . $say);
		pg_assert_same($row[2], pg_name_search_matches($row[0], $row[1]), 'PHP: ' . $say);
	}

	pg_assert_true(pg_name_search_matches('Kim', ' '), 'nothing typed is in every name');
	pg_assert_true(pg_name_search_matches('Kim Öztürk', 'kim oez'), 'a full name');
}

// The browser's lists of people follow the same rule and hold the same pairs.
function test_the_browser_finds_the_same_names()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(preg_match('/^    var NAME_PAIRS = \{.*?^    function nameHolds\(.*?^    \}$/ms', $source, $code) === 1, 'nameHolds() is found');

	foreach (pg_name_search_pairs() as $pair => $letters) {
		pg_assert_contains($pair . ": '" . implode('', $letters) . "'", $code[0], 'the pair ' . $pair);
	}

	foreach (array('nameHolds(person.name, needle)', 'nameHolds(member.name, query)', 'nameHolds(member.name, wanted)') as $door) {
		pg_assert_contains($door, $source, 'a list of people asks it');
	}

	$out = array();
	$exit = 1;
	@exec('node --version 2>&1', $out, $exit);

	if ($exit !== 0) {
		return;
	}

	$rows = name_search_test_rows();
	$file = (string) tempnam(sys_get_temp_dir(), 'pgname');
	file_put_contents($file, $code[0] . "\nconsole.log(JSON.stringify(" . json_encode($rows) . '.map(function (r) { return nameHolds(r[0], r[1]); })));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$found = json_decode(implode("\n", $out), true);

	foreach ($rows as $index => $row) {
		pg_assert_same($row[2], $found[$index] ?? null, 'browser: ' . $row[1] . ' in ' . $row[0]);
	}
}

// COLLATE utf8mb4_… on a column or a connection of another charset is an
// error on MySQL and MariaDB; behind CONVERT it is not.
function test_the_collation_stands_on_a_converted_column_only()
{
	foreach (array('Ozturk', 'Yildiz', 'Weißmüller') as $word) {
		$sql = pg_name_search_where('contacts.last_name', $word)['sql'];

		pg_assert_same(substr_count($sql, 'contacts.last_name'), substr_count($sql, 'CONVERT(contacts.last_name USING utf8mb4)'), $word . ': never the bare column');
		pg_assert_same(substr_count($sql, 'LIKE ?'), substr_count($sql, 'COLLATE utf8mb4_unicode_520_ci LIKE ?'), $word . ': one collation');
	}
}

function test_a_name_column_stands_beside_the_others_in_a_list_search()
{
	$where = pg_list_search_where(array('poet', 'kim'), array(pg_name_search_column('last_name'), 'email',
		pg_name_search_column('u.name', 'id IN (SELECT u.id FROM u WHERE (1)')), array(), '');

	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']), 'a value for every placeholder');
	pg_assert_same(1, preg_match('/\) AND \(+CONVERT\(last_name/', $where['sql']), 'every word must match');
	pg_assert_contains('email LIKE ?', $where['sql'], 'an e-mail address is looked for as before');
	pg_assert_false(strpos($where['sql'], 'CONVERT(email'), 'and not as a name');
	pg_assert_contains('id IN (SELECT u.id FROM u WHERE (1) AND ', $where['sql'], 'the name of another table');
	pg_assert_contains('CONVERT(u.name USING utf8mb4)', $where['sql'], 'is a name there too');
}

// Few rows are answered: those holding what was typed come first.
function test_what_was_typed_comes_first()
{
	pg_assert_same("(COALESCE(a LIKE '%Poet%', 0) OR COALESCE(b LIKE '%Poet%', 0)) DESC, ", pg_name_search_first_sql(array('a', 'b'), 'Poet'), 'two letters that may be one');
	pg_assert_contains("LIKE '%Öztürk%'", pg_name_search_first_sql(array('a'), 'Öztürk'), 'a marked word');
	pg_assert_same('', pg_name_search_first_sql(array('a'), 'Ozturk'), 'one spelling: nothing to put first');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
	pg_assert_contains('ORDER BY " . pg_name_search_first_sql($names, $name_words)', $source, 'Find contact of the ERP');
	pg_assert_true(substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php'), 'pg_name_search_first_sql(') >= 2, 'the Workspace picker');
}

// "Select all" and what is done with it, the export too, read the condition
// the list and its count read.
function test_the_whole_filtered_list_is_the_list_shown()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	$source = array('id' => 'contacts.id', 'from' => 'contacts', 'where' => '1 = 1', 'params' => array(), 'from_params' => array(),
		'search' => array('columns' => array(pg_name_search_column('contacts.last_name')), 'labels' => array()));
	$shown = pg_list_table_search_where($source, pg_list_table_search_terms($source, 'Oeztuerk'));

	pg_assert_contains('COLLATE utf8mb4_unicode_520_ci', $shown['sql'], 'the list finds the marked name');

	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

	foreach (array('pg_list_table_page', 'pg_list_table_selection_where') as $name) {
		$at = strpos($code, 'function ' . $name . '(');

		pg_assert_true($at !== false, $name . '() is there');
		pg_assert_contains('pg_list_table_search_where(', substr($code, (int) $at, (int) strpos($code, "\n}\n", (int) $at) - (int) $at), $name . '() asks the same condition');
	}
}

// Every search of people: file => the columns or the call that make it one.
function test_every_search_of_people_asks_for_names()
{
	$doors = array(
		'includes/fn/contact_list.php' => array("pg_name_search_columns(array('contacts.first_name', 'contacts.last_name', 'contacts.company'))", "pg_name_search_column('contacts.' . \$box)"),
		'includes/fn/order_page_list.php' => array('pg_name_search_column(pg_order_page_list_customer_sql())', "pg_name_search_column('orders.billing_last_name')"),
		'includes/fn/user_list.php' => array("pg_name_search_column('user.user_username')", "pg_name_search_column('contacts.' . \$contact_column)"),
		'includes/fn/user_picker.php' => array("pg_name_search_column('contacts.last_name')"),
		'includes/fn/erp_account_list.php' => array("pg_name_search_column('erp_accounts.title')"),
		'includes/erp/accounts.php' => array("pg_name_search_sql('title'", 'pg_name_search_sql($column, $name_words)'),
		'includes/api/resources/customers.php' => array("pg_name_search_column('contacts.last_name')"),
		'includes/workspace/refs.php' => array('pg_name_search_column($person[1])', "pg_name_search_matches(\$person['name'], \$query)"),
		'includes/workspace/palette.php' => array("pg_name_search_matches(\$person['name'], \$query)"),
		'includes/workspace/search_ai.php' => array("pg_name_search_sql('c.last_name', \$query)", "pg_name_search_sql('o.billing_last_name', \$query)"),
	);

	foreach ($doors as $file => $calls) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($calls as $call) {
			pg_assert_contains($call, $source, $file);
		}
	}
}
