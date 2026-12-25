<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "is already in use" of a record's Title on a form with pretty
 * URLs (pg_record_address_taken()): a title that gives no address name, or
 * only a part of one, is no other record's title.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Whether the title is refused when every name asked for is another record's,
// and the names that were asked.
function _test_address_taken($title)
{
	$asked = array();
	$taken = pg_record_address_taken($title, 3, '', function ($name) use (&$asked) {
		$asked[] = $name;
		return true;
	});
	return array($taken, $asked);
}

function test_record_address_taken_without_a_name()
{
	foreach (array('שלום', 'शीत', 'شتاء', '冬天的桥', '🎄🎄', '?!…', '—', '', '  ') as $title) {
		pg_assert_same('', create_address_name($title), $title . ' gives no address name');
		pg_assert_same(array(false, array()), _test_address_taken($title), $title . ' is no other record\'s, and none is looked for');
	}
}

function test_record_address_taken_with_a_part_of_a_name()
{
	pg_assert_same(create_address_name('冬 2026'), create_address_name('春 2026'), 'two titles, one name');
	foreach (array('冬 2026', '春 iPhone 15') as $title) {
		pg_assert_same(false, _test_address_taken($title)[0], $title . ': the name says a part of the title');
	}

	// Two titles of another alphabet may be written alike: the second name is
	// numbered, the title is not refused.
	pg_assert_same(create_address_name('Все'), create_address_name('Всё'), 'one name');
	foreach (array('Все', 'Зима у моста', 'Χειμώνας') as $title) {
		pg_assert_same(false, _test_address_taken($title)[0], $title);
	}
}

function test_record_address_taken_with_a_whole_name()
{
	foreach (array(
		'Winter at the bridge' => 'winter-at-the-bridge',
		'Köprüde Kış, İstanbul Işığı' => 'koprude-kis-istanbul-isigi',
		'Été à Paris' => 'ete-a-paris',
		'Winter 🎄' => 'winter',
		'2026' => '2026',
	) as $title => $name) {
		pg_assert_same(array(true, array($name)), _test_address_taken($title), $title);
	}
	pg_assert_same(false, pg_record_address_taken('Winter', 3, '', function () { return false; }), 'a name nobody has');
}

// Every place that asks goes through the one rule; none compares an empty
// name with the records that have none.
function test_record_address_taken_is_asked_everywhere()
{
	foreach (array('/custom_form.php', '/includes/forms/submitted_form_form.php') as $path) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $path);
		pg_assert_contains('if (pg_record_address_taken(', $source, $path);
		pg_assert_true(strpos($source, 'AND (address_name = ') === false, $path . ' has no query of its own');
	}

	$io = array('taken' => function () { return true; });
	pg_assert_same(false, pg_rec_new_address_taken('Зима у моста', 11, $io), 'the "New post" window');
	pg_assert_same(false, pg_rec_new_address_taken('Зима 2026', 11, $io));
	pg_assert_same(true, pg_rec_new_address_taken('Winter', 11, $io));
}

// A record renamed from "Winter" to "冬" has no name today: its old
// address leads to its reference code, it does not become an unknown one.
function test_record_without_a_name_keeps_its_old_address()
{
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$start = (int) strpos($widgets, 'function pg_sw_route_old_record_address(');
	$body = substr($widgets, $start, (int) strpos($widgets, "\n}\n", $start) - $start);
	pg_assert_contains("if (!\$record) return '';", $body, 'the record page sends it on');
	pg_assert_same('/blog-post?r=ABC', pg_sw_record_url('blog-post', 'ABC', '', true, '/'), 'to its code');

	$get_page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	pg_assert_contains("(\$pg_old_record['address_name'] !== '') ? \$page_name_before_slash : \$page_name", str_replace('(string) ', '', $get_page), 'a classic list sends it to the page that shows it');

	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains("&& (\$new_address_name != '')", $edit, 'the save does not go back to an address cut short');

	$found = pg_search_index_delta_named(array('winter' => 100), array(), array(
		array('old_name' => 'winter', 'reference_code' => 'ABC', 'address_name' => '')));
	pg_assert_same(array('winter' => array('reference_code' => 'ABC', 'address_name' => '')), $found['moved'], 'its search row moves to its code');
}
