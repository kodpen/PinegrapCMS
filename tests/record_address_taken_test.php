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
	foreach (array('Зима у моста', 'Χειμώνας', 'شتاء', '冬天的桥', '🎄🎄', '?!…', '—', '', '  ') as $title) {
		pg_assert_same('', create_address_name($title), $title . ' gives no address name');
		pg_assert_same(array(false, array()), _test_address_taken($title), $title . ' is no other record\'s, and none is looked for');
	}
}

function test_record_address_taken_with_a_part_of_a_name()
{
	pg_assert_same(create_address_name('Зима 2026'), create_address_name('Лето 2026'), 'two titles, one name');
	foreach (array('Зима 2026', 'Обзор iPhone 15', '冬 2026') as $title) {
		pg_assert_same(false, _test_address_taken($title)[0], $title . ': the name says a part of the title');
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
