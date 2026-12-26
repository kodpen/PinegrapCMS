<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what the walk of a town library's autumn fixed: a record list's
 * search of several words, a long title in a link to a form, a record named
 * and found by its title in the Workspace, the Forms export read back by its
 * import, a column of figures with three letters that are no currency.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('PG_MCP_ENTRY', 'PG_API_PANEL') as $_test_tl_gate) {
	if (!defined($_test_tl_gate)) {
		define($_test_tl_gate, true);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');

// e() reads db::$con; without a connection it adds slashes.
function town_library_test_db()
{
	if (!class_exists('db')) {
		class db
		{
			public static $con;
		}
	}
}

// "George Orwell" did not find the title whose author is "Orwell, George",
// nor "Hugo Miserables" the title of one field and the author of another.
function test_town_library_list_search_takes_each_word_in_any_field()
{
	$asked = array();
	$found = pg_sw_list_search_conditions('Orwell George', function ($text) use (&$asked) {
		$asked[] = $text;
		return array('field:' . $text, 'record:' . $text);
	});

	pg_assert_same(array('Orwell George', 'Orwell', 'George'), $asked, 'the whole text, then its words');
	pg_assert_same('(field:Orwell George OR record:Orwell George)', $found['whole']);
	pg_assert_same('((field:Orwell George OR record:Orwell George) OR ((field:Orwell OR record:Orwell) AND (field:George OR record:George)))', $found['where']);
}

function test_town_library_list_search_of_one_word_or_a_phrase_is_as_before()
{
	foreach (array('Orwell', '"George Orwell"', '1984') as $typed) {
		$found = pg_sw_list_search_conditions($typed, function ($text) { return array('a', 'b'); });

		pg_assert_same('(a OR b)', $found['where'], $typed);
		pg_assert_same('', $found['whole'], $typed . ': nothing to sort first');
	}
}

// A word that can be in no column finds no record, not every one.
function test_town_library_list_search_of_a_word_no_column_can_hold()
{
	$none = pg_sw_list_search_conditions('ab', function () { return array(); });
	pg_assert_same('(0 = 1)', $none['where']);

	$some = pg_sw_list_search_conditions('one two', function ($text) { return ($text === 'two') ? array() : array('x'); });
	pg_assert_same('((x) OR ((x) AND (0 = 1)))', $some['where']);
}

function test_town_library_list_sorts_the_whole_text_first()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	pg_assert_true(strpos($widget, "\$order_by_sql = \$search_found['whole'] . ' DESC, ' . \$order_by_sql;") !== false, 'what only the words find comes after');
}

// The form's own page reads up to 1,000 characters into a field, but the
// link to it left out a title longer than a list filter reads.
function test_town_library_link_to_a_form_carries_a_long_title()
{
	$title = 'The Life and Strange Surprizing Adventures of Robinson Crusoe, of York, Mariner: ' . str_repeat('ü', 200);

	pg_assert_same('/reserve?title=' . rawurlencode($title), pg_sw_page_link_url('/reserve', array('title' => $title), true));
	pg_assert_same('/catalogue', pg_sw_page_link_url('/catalogue', array('title' => $title)), 'a list filter reads 100 characters');
	pg_assert_same('/reserve', pg_sw_page_link_url('/reserve', array('title' => str_repeat('a', 1001)), true), 'longer than the form reads');

	$links = array('__page_link_0' => array('page_id' => 5, 'base' => '/reserve', 'form' => true, 'params' => array(array('name' => 'title', 'token' => 'title'))));
	$values = pg_sw_page_link_values($links, array(), array('title' => array('data' => $title, 'type' => 'text box', 'wysiwyg' => 0)), array());
	pg_assert_same('/reserve?title=' . rawurlencode($title), $values['__page_link_0']);
}

function test_town_library_link_waiting_for_a_row_remembers_the_form()
{
	$nonce = pg_sw_marker_nonce();
	$long = str_repeat('b', 150);

	pg_assert_same('/reserve?title=' . $long, pg_sw_page_link_row_value(pg_sw_page_link_defer('/reserve', array(array('title', '', $long)), true), $nonce, null));
	pg_assert_same('/list', pg_sw_page_link_row_value(pg_sw_page_link_defer('/list', array(array('title', '', $long))), $nonce, null));
}

// A loan's link to its title read "Catalogue H5U2GP3MCA", and the picker
// found the title by that code alone.
function test_town_library_record_link_shows_the_title()
{
	pg_assert_same(array('1984', 'Catalogue H5U2GP3MCA'), ws_form_ref_name('Catalogue', 'H5U2GP3MCA', ' 1984 '));
	pg_assert_same(array('Contact Form ABCDEFGHIJ', ''), ws_form_ref_name('Contact Form', 'ABCDEFGHIJ', ''), 'a record without a title as before');
	pg_assert_same(array('one two', 'News X'), ws_form_ref_name('News', 'X', "one\n two"), 'one line');

	$long = ws_form_ref_name('Catalogue', 'X', str_repeat('ş', 289));
	pg_assert_same(120, mb_strlen($long[0]), 'a long title is cut');
	pg_assert_same('…', mb_substr($long[0], -1));
}

function test_town_library_record_search_finds_by_title()
{
	town_library_test_db();

	$search = ws_record_kinds()['form']['search'];
	pg_assert_same('ws_form_title_search_sql', $search['by'] ?? '');

	$sql = ws_form_title_search_sql('Memed');
	pg_assert_contains("rss_field = 'title'", $sql);
	pg_assert_contains('office_use_only = 0', $sql);
	pg_assert_contains("LIKE '%Memed%'", $sql);
	pg_assert_contains('form_id = forms.id', $sql);
}

// A title ending in a backslash took the author's cell into itself when the
// Forms export was imported again.
function test_town_library_forms_export_is_read_back_by_its_import()
{
	$cells = array('Catalogue', 'C:\\Path\\', 'Back, Slash', 'a "quoted" word', 'c\\"d', "two\nlines", '');
	$path = tempnam(sys_get_temp_dir(), 'pgtl');
	file_put_contents($path, pg_csv_export_line($cells, array()) . pg_csv_export_line(array('next', 'row'), array()));
	$handle = fopen($path, 'r');

	pg_assert_same($cells, pg_submitted_form_import_row($handle, ','));
	pg_assert_same(array('next', 'row'), pg_submitted_form_import_row($handle, ','));

	fclose($handle);
	unlink($path);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_submitted_forms.php');
	$from = strpos($source, "== 'Export Forms')");
	$export = substr($source, $from, strpos($source, 'pg_export_hold_ready();', $from) - $from);

	pg_assert_same(2, substr_count($export, 'pg_csv_export_line('), 'the headings and each record');
	pg_assert_true(strpos($export, 'csv_cell(') === false, 'no hand-quoted cell is left');
}

// "3 PCS" and a shelf of one author ("823 ROW") were offered as money: the
// three letters were lost, and the figure became an amount.
function test_town_library_three_letters_that_are_no_currency_stay_text()
{
	pg_assert_same('text', ws_wtable_import_guess(array('823 ROW', '823.912 ROW'), array('TRY'))['type'], 'shelf marks');
	pg_assert_same('text', ws_wtable_import_guess(array('3 PCS', '14 PCS'), array('TRY'))['type'], 'pieces');

	pg_assert_same('money', ws_wtable_import_guess(array('3 PCS', '14 PCS'), array('PCS'))['type'], 'a code the site keeps as a currency');

	foreach (array('JPY' => '1,200 JPY', 'KWD' => 'KWD 12', 'TRY' => '150 TRY', 'BRL' => '99 BRL') as $code => $amount) {
		$guess = ws_wtable_import_guess(array($amount, $amount), array());

		pg_assert_same(array('money', $code), array($guess['type'], $guess['options']['currency'] ?? ''), $amount);
	}
}

// The hint named contact:12 for a column that takes form records alone.
function test_town_library_record_link_hint_names_a_kind_the_column_takes()
{
	pg_assert_contains('form:12', ws_wtable_link_hint(array('kinds' => array('form', 'page'))));
	pg_assert_contains('contact:12', ws_wtable_link_hint(array('kinds' => array('form', 'contact'))));
	pg_assert_contains('contact:12', ws_wtable_link_hint(array('kinds' => array())), 'every kind');
}

// A typed day is one thing to look for, however it is spaced; beside a name
// it is one of the words.
function test_town_library_list_search_keeps_a_day_whole()
{
	$ask = function ($typed) {
		$asked = array();
		pg_sw_list_search_conditions($typed, function ($text) use (&$asked) {
			$asked[] = $text;
			return array(pg_sw_list_search_found("d LIKE '%x%'", 'd', $text, 'j/n/Y'));
		}, 'j/n/Y');
		return $asked;
	};

	foreach (array('4/3/2027', '4. 3. 2027', '2027-03-04') as $day) {
		pg_assert_same(array($day), $ask($day), $day);
	}

	pg_assert_same(array('Smith 4/3/2027', '4/3/2027', 'Smith'), $ask('Smith 4/3/2027'));

	$found = pg_sw_list_search_conditions('Smith 4/3/2027', function ($text) {
		return array(pg_sw_list_search_found('name:' . $text, 'd', $text, 'j/n/Y'));
	}, 'j/n/Y');
	pg_assert_contains("((name:4/3/2027 OR d LIKE '2027-03-04%')) AND (name:Smith)", $found['where'], 'Smith on that day');
}
