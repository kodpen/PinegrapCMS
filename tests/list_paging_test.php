<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list helpers (includes/fn/list_paging.php) and the pure
 * parts of the users list (includes/fn/user_list.php): the search box's
 * words, the search condition with its bound values, and a row as markup.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_list.php');

function test_list_search_terms_split_like_datatables()
{
	pg_assert_same(array(), pg_list_search_terms(''));
	pg_assert_same(array(), pg_list_search_terms('   '));
	pg_assert_same(array(), pg_list_search_terms(array('x')));
	pg_assert_same(array('erdal', 'kodpen'), pg_list_search_terms('  erdal   kodpen '));
	pg_assert_same(array('Ali Veli', 'admin'), pg_list_search_terms('"Ali Veli" admin'), 'quoted phrase');
	pg_assert_same(array('open'), pg_list_search_terms('"open'), 'unclosed quote');
	pg_assert_same(array('a'), pg_list_search_terms('a a "a"'), 'repeats');
	pg_assert_same(array('Şükrü', 'ığ'), pg_list_search_terms('Şükrü ığ'));
}

function test_list_search_terms_are_capped()
{
	pg_assert_same(10, count(pg_list_search_terms(implode(' ', range(1, 30)))));
	pg_assert_same(array(str_repeat('x', 200)), pg_list_search_terms(str_repeat('x', 500)));
}

function test_list_like_pattern_escapes_wildcards()
{
	pg_assert_same('%abc%', pg_list_like_pattern('abc'));
	pg_assert_same('%50\\%%', pg_list_like_pattern('50%'));
	pg_assert_same('%a\\_b%', pg_list_like_pattern('a_b'));
	pg_assert_same('%a\\\\b%', pg_list_like_pattern('a\\b'));
	pg_assert_same("%O'Brien%", pg_list_like_pattern("O'Brien"), 'quotes are left to the binder');
}

function test_list_search_where_every_word_in_some_column()
{
	pg_assert_same(array('sql' => '', 'params' => array()), pg_list_search_where(array(), array('a.x')));

	$where = pg_list_search_where(array('ali', 'x'), array('user.user_username', 'user.user_email'));
	pg_assert_same('(user.user_username LIKE ? OR user.user_email LIKE ?) AND (user.user_username LIKE ? OR user.user_email LIKE ?)', $where['sql']);
	pg_assert_same(array('%ali%', '%ali%', '%x%', '%x%'), $where['params']);
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']), 'one value per placeholder');
}

function test_list_search_where_matches_labels()
{
	$labels = array(array('expr' => 'user.user_role', 'labels' => array(0 => 'Administrator', 1 => 'Designer', 2 => 'Manager', 3 => 'User')));

	$where = pg_list_search_where(array('man'), array('user.user_username'), $labels);
	pg_assert_same('(user.user_username LIKE ? OR user.user_role IN (?))', $where['sql']);
	pg_assert_same(array('%man%', '2'), $where['params']);

	$where = pg_list_search_where(array('er'), array('user.user_username'), $labels);
	pg_assert_same('(user.user_username LIKE ? OR user.user_role IN (?, ?, ?))', $where['sql'], 'Designer, Manager, User');
	pg_assert_same(array('%er%', '1', '2', '3'), $where['params']);

	$where = pg_list_search_where(array('zzz'), array(), $labels);
	pg_assert_same('(1 = 0)', $where['sql'], 'a word found nowhere finds nothing');
}

function test_list_search_where_column_term()
{
	$digits = array('expr' => 'products.price', 'term' => function ($term) {
		return preg_match('/^[0-9.,]+$/', $term) ? preg_replace('/[^0-9]/', '', $term) : '';
	});

	$where = pg_list_search_where(array('1.234,50'), array('products.name', $digits));
	pg_assert_same('(products.name LIKE ? OR products.price LIKE ?)', $where['sql']);
	pg_assert_same(array('%1.234,50%', '%123450%'), $where['params']);

	$where = pg_list_search_where(array('mug'), array('products.name', $digits));
	pg_assert_same('(products.name LIKE ?)', $where['sql'], 'a word the column cannot hold skips it');
	pg_assert_same(array('%mug%'), $where['params']);
}

function test_list_search_fold()
{
	foreach (array('YILDIZ', 'yildiz', 'Yıldız', 'yıldız', 'YıLDIZ') as $term) {
		pg_assert_same('yildiz', pg_list_search_fold($term), $term);
	}

	foreach (array('İSİM', 'ISIM', 'isim', 'ısım', 'İsim') as $term) {
		pg_assert_same('isim', pg_list_search_fold($term), $term);
	}

	foreach (array('isik', 'ISIK', 'ışık', 'IŞIK', 'Işık') as $term) {
		pg_assert_same(str_replace('ş', 's', pg_list_search_fold($term)), 'isik', $term);
	}

	pg_assert_same('çağri', pg_list_search_fold('ÇAĞRI'), 'other letters only lowered');
	pg_assert_same(mb_strlen('İSTANBUL', 'UTF-8'), mb_strlen(pg_list_search_fold('İSTANBUL'), 'UTF-8'), 'one letter for one letter');
}

function test_list_search_where_turkish_i()
{
	$fold = "REPLACE(REPLACE(CONVERT(contacts.last_name USING utf8mb4), 'İ', 'i'), 'ı', 'i') LIKE ?";

	$where = pg_list_search_where(array('YILDIZ'), array('contacts.last_name'), array(), 'utf8mb4');
	pg_assert_same('(contacts.last_name LIKE ? OR CONVERT(contacts.last_name USING utf8mb4) COLLATE utf8mb4_turkish_ci LIKE ? OR ' . $fold . ')', $where['sql'], 'a capital I also finds ı, and every i letter is one');
	pg_assert_same(array('%YILDIZ%', '%YILDIZ%', '%yildiz%'), $where['params']);

	foreach (array('yıldız', 'YALÇIN') as $term) {
		$where = pg_list_search_where(array($term), array('contacts.last_name'), array(), 'utf8mb4');
		pg_assert_contains('utf8mb4_turkish_ci', $where['sql'], $term);
		pg_assert_contains($fold, $where['sql'], $term);
		pg_assert_same(substr_count($where['sql'], '?'), count($where['params']), $term);
	}

	// "yildiz" finds "Yıldız" and "isik" finds "Işık": a word with any i
	// letter is also compared folded, the term folded in PHP and bound.
	foreach (array('yildiz' => '%yildiz%', 'isik' => '%isik%', 'DEMİR' => '%demir%', 'demir' => '%demir%', 'ali' => '%ali%') as $term => $pattern) {
		$where = pg_list_search_where(array($term), array('contacts.last_name'), array(), 'utf8mb4');
		pg_assert_same('(contacts.last_name LIKE ? OR ' . $fold . ')', $where['sql'], $term . ' has no I or ı');
		pg_assert_same(array(pg_list_like_pattern($term), $pattern), $where['params'], $term);
	}

	$where = pg_list_search_where(array('ALÇ'), array('contacts.last_name'), array(), 'utf8mb4');
	pg_assert_same('(contacts.last_name LIKE ?)', $where['sql'], 'no i letter: the plain match only');
	pg_assert_same(array('%ALÇ%'), $where['params']);

	$where = pg_list_search_where(array('100%_ı'), array('contacts.last_name'), array(), 'utf8mb4');
	pg_assert_same('%100\\%\\_i%', $where['params'][2], 'the folded term escapes LIKE wildcards');
	pg_assert_true(strpos($where['sql'], '100') === false, 'the term is never written into the query');

	foreach (array('YILDIZ', 'yildiz') as $term) {
		$where = pg_list_search_where(array($term), array('contacts.last_name'), array(), '');
		pg_assert_same('(contacts.last_name LIKE ?)', $where['sql'], 'not Turkish: the plain match only');
		pg_assert_same(array('%' . $term . '%'), $where['params']);
	}

	$where = pg_list_search_where(array('YILDIZ'), array('contacts.last_name'), array(), 'utf8');
	pg_assert_same('(contacts.last_name LIKE ? OR CONVERT(contacts.last_name USING utf8) COLLATE utf8_turkish_ci LIKE ? OR ' . str_replace('utf8mb4', 'utf8', $fold) . ')', $where['sql'], 'a utf8 (mb3) connection');

	$column = array('expr' => 'products.price', 'term' => function ($term) {
		return $term;
	});
	$where = pg_list_search_where(array('IKI'), array($column), array(), 'utf8mb4');
	pg_assert_same('(products.price LIKE ?)', $where['sql'], 'a term column keeps its own match');
	pg_assert_same(array('%IKI%'), $where['params']);
}

function test_list_search_where_turkish_labels()
{
	$labels = array(array('expr' => 'user.user_role', 'labels' => array(3 => 'Kullanıcı', 2 => 'Yönetici')));

	$where = pg_list_search_where(array('KULLANICI'), array(), $labels, 'utf8mb4');
	pg_assert_same('(user.user_role IN (?))', $where['sql']);
	pg_assert_same(array('3'), $where['params']);

	// Without Turkish rules only mb_stripos() decides; mbstring before PHP 7.3
	// upper-cases ı to I and so already matches here.
	$plain = mb_stripos('Kullanıcı', 'KULLANICI', 0, 'UTF-8') !== false;
	$where = pg_list_search_where(array('KULLANICI'), array(), $labels, '');
	pg_assert_same($plain ? '(user.user_role IN (?))' : '(1 = 0)', $where['sql'], 'not Turkish: mb_stripos() alone');
	pg_assert_same($plain ? array('3') : array(), $where['params']);

	$labels = array(array('expr' => 'orders.status', 'labels' => array('r' => 'İade', 'p' => 'Ödendi')));
	$where = pg_list_search_where(array('İADE'), array(), $labels, 'utf8mb4');
	pg_assert_same('(orders.status IN (?))', $where['sql']);
	pg_assert_same(array('r'), $where['params']);

	$where = pg_list_search_where(array('kullanici'), array(), array(array('expr' => 'user.user_role', 'labels' => array(3 => 'Kullanıcı'))), 'utf8mb4');
	pg_assert_same('(user.user_role IN (?))', $where['sql'], 'a label matches folded too');

	$where = pg_list_search_where(array('kullanici'), array(), array(array('expr' => 'user.user_role', 'labels' => array(3 => 'Kullanıcı'))), '');
	$plain = mb_stripos('Kullanıcı', 'kullanici', 0, 'UTF-8') !== false;
	pg_assert_same($plain ? '(user.user_role IN (?))' : '(1 = 0)', $where['sql'], 'not Turkish: mb_stripos() alone, no fold');
}

function test_list_when_leaves_out_an_unknown_user()
{
	$time = (string) (time() - 3600);
	$alone = get_relative_time(array('timestamp' => $time));

	pg_assert_same($alone, pg_list_when($time, ''));
	pg_assert_same($alone, pg_list_when($time, null));
	pg_assert_same($alone, pg_list_when($time, '   '), 'spaces are no name');
	pg_assert_same($alone . ' ' . lang(array('string' => 'by {var:1}', 'vars' => array('a&lt;b'))), pg_list_when($time, 'a<b'), 'escaped');
}

function test_list_cell_attributes()
{
	$row = array('class' => '', 'cells' => array(
		pg_list_cell('a'),
		pg_list_cell('5', 'text-end', array('data-pg-edit' => 'price', 'data-pg-edit-value' => '5"', 'tabindex' => 0)),
	));

	pg_assert_same('<tr class=""><td class="align-middle">a</td><td class="text-end" data-pg-edit="price" data-pg-edit-value="5&quot;" tabindex="0">5</td></tr>', pg_list_row_html($row));
}

function test_list_row_html()
{
	$row = array('class' => 'unselectable', 'cells' => array(
		pg_list_cell('<input type="checkbox">', 'select-all align-middle'),
		pg_list_cell('a &amp; b'),
		pg_list_cell('x', ''),
	));

	pg_assert_same('<tr class="unselectable"><td class="select-all align-middle"><input type="checkbox"></td><td class="align-middle">a &amp; b</td><td>x</td></tr>', pg_list_row_html($row));
}

function test_list_row_id()
{
	$row = array('id' => '7"', 'class' => '', 'cells' => array(pg_list_cell('a')));

	pg_assert_same('<tr id="7&quot;" class=""><td class="align-middle">a</td></tr>', pg_list_row_html($row));
}

function test_user_list_filter()
{
	pg_assert_same('default', pg_user_list_filter(''));
	pg_assert_same('default', pg_user_list_filter('default'));
	pg_assert_same('default', pg_user_list_filter(array('my_private_users')));
	pg_assert_same('my_private_users', pg_user_list_filter('my_private_users'));
	pg_assert_same('all_site_managers', pg_user_list_filter('all_site_managers'));
	pg_assert_same('all_site_administrators', pg_user_list_filter('all_site_administrators'));
	pg_assert_same('all_my_users', pg_user_list_filter('<script>'), 'unknown names list like All My Users');
}

function test_user_list_filters_follow_the_role()
{
	pg_assert_true(isset(pg_user_list_filters(0)['all_site_administrators']));
	pg_assert_true(isset(pg_user_list_filters(1)['all_site_managers']));
	pg_assert_false(isset(pg_user_list_filters(1)['all_site_designers']));
	pg_assert_false(isset(pg_user_list_filters(2)['all_site_managers']));
}

function test_user_list_role_names()
{
	pg_assert_same(lang('Manager'), get_role_name('2'));
	pg_assert_same(lang('Administrator'), get_role_name(0));
	pg_assert_same(null, get_role_name(7));
}

// A phone number typed in groups is one word where the list has a phone
// search column; everywhere else the words stay as they were.
function test_list_search_terms_keep_a_phone_number_whole()
{
	$cases = array(
		'+90 532 000 00 01' => array('+90 532 000 00 01'),
		'0532 000 00 00' => array('0532 000 00 00'),
		'(0532) 000 - 00 - 01' => array('(0532) 000 - 00 - 01'),
		'+90 5320000001' => array('+90 5320000001'),
		'0 5320000001' => array('0 5320000001'),
		'Ali 0532 000 00 01 Veli' => array('Ali', '0532 000 00 01', 'Veli'),
		'+90 532 000 00 01 +90 533 000 00 02' => array('+90 532 000 00 01', '+90 533 000 00 02'),
		"0532\xC2\xA0000\xC2\xA000\xC2\xA001" => array('0532 000 00 01'),
		// Not one number: a part of one, a postcode beside a number, two numbers.
		'0532 000' => array('0532', '000'),
		'34000 2125550000' => array('34000', '2125550000'),
		'05320000001 05330000002' => array('05320000001', '05330000002'),
		'red shoe 42' => array('red', 'shoe', '42'),
		'"0532 000" 00 01' => array('0532 000', '00', '01'),
		'!0532 000 00 01' => array('!0532', '000', '00', '01'),
	);

	foreach ($cases as $typed => $terms) {
		pg_assert_same($terms, pg_list_search_terms((string) $typed, true), (string) $typed);
	}

	pg_assert_same(array('+90', '532', '000', '00', '01'), pg_list_search_terms('+90 532 000 00 01'), 'a list without a phone column');
}
