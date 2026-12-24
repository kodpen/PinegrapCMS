<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the letters of an address (includes/fn/address_letters.php): a
 * title in Cyrillic, Greek, Armenian, Georgian or a Latin alphabet with marks
 * gives a readable address name and file name, a script the table cannot
 * write keeps none, a name a record has stays, and the readers that compare,
 * sort or search do not see the new letters.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_address_letters_a_title_of_each_language()
{
	foreach (array(
		'Зима у моста: как мы строили дом' => 'zima-u-mosta-kak-my-stroili-dom',
		'Объявление: щётки и новый чай' => 'obyavlenie-shchetki-i-novyy-chay',
		'Їжа, ґанок і Європа' => 'yizha-ganok-i-yevropa',
		'Беларуская мова ў школе' => 'belaruskaya-mova-w-shkole',
		'Български път към ъгъла' => 'balgarski-pat-kam-agala',
		'Ђак, џем, љубав и њива ноћу' => 'dak-dzem-ljubav-i-njiva-nocu',
		'Ѓорѓи и ќе ѕидот' => 'gorgi-i-ke-dzidot',
		'Қазақстанның ұлттық әні, үй, ғарыш, өнер, жиһаз' => 'qazaqstannyng-ulttyq-ani-uy-gharysh-oner-zhihaz',
		'Ευρώπη και ουρανός: ταΐζω τους γάτους' => 'europi-kai-ouranos-taizo-tous-gatous',
		'Ο αϋπνος, το αυτοκίνητο και η ψυχή' => 'o-aypnos-to-autokinito-kai-i-psychi',
		'Նոր տուն և այգի' => 'nor-tun-ev-aygi',
		'საქართველოს მთები და ღვინო' => 'sakartvelos-mtebi-da-ghvino',
		'Hướng dẫn nấu phở Đà Nẵng' => 'huong-dan-nau-pho-da-nang',
		'Zażółć gęślą jaźń' => 'zazolc-gesla-jazn',
		'Þórður á Íslandi' => 'thordur-a-islandi',
		'Știință și învățătură' => 'stiinta-si-invatatura',
		'Ģimenes ēdieni, ķirši' => 'gimenes-edieni-kirsi',
		'Ąžuolų giraitė' => 'azuolu-giraite',
		'Árvíztűrő tükörfúrógép' => 'arvizturo-tukorfurogep',
		'Azərbaycan mətbəxi' => 'azerbaycan-metbexi',
	) as $title => $name) {
		pg_assert_same($name, create_address_name($title), $title);
		pg_assert_same($name, create_address_name(create_address_name($title)), $title . ': a name stays itself');
	}
}

// What the names were before this table, byte for byte.
function test_address_letters_the_languages_that_had_names()
{
	foreach (array(
		'İçin Bulut Bilişimin Avantajları' => 'icin-bulut-bilisimin-avantajlari',
		'Größe & Maß 100%' => 'grosse-and-mass-100-percent',
		"L'été à Noël, œuvre" => 'lete-a-noel-oeuvre',
		"It's a boy @ home" => 'its-a-boy-at-home',
		'Año Nuevo' => 'ano-nuevo',
	) as $title => $name) {
		pg_assert_same($name, create_address_name($title), $title);
		pg_assert_same(pg_address_name_of_ascii(pg_transliterate_to_ascii($title)), create_address_name($title), $title . ' as before');
	}
	pg_assert_same('Cay_Bardagi', pg_catalog_address_slug('Çay Bardağı'));
	pg_assert_same('Zimnyaya_Kruzhka', pg_catalog_address_slug('Зимняя Кружка'), 'the case is kept in the catalog');
	pg_assert_same('Ly_su', pg_catalog_address_slug('Ly sứ'));
}

function test_address_letters_scripts_left_out()
{
	foreach (array('شتاء', 'חורף', '冬天的桥', '冬の橋', 'ふゆ', '겨울', 'ฤดูหนาว', 'सर्दी', '🎄🎄', '?!…', '—', "\u{0301}", '', '  ') as $title) {
		pg_assert_same('', create_address_name($title), $title . ' gives no name');
		pg_assert_same('item', pg_catalog_address_slug($title), $title . ' gives no catalog name');
	}
	pg_assert_same('2026', create_address_name('冬 2026'), 'the part it can write');
	pg_assert_same('obzor-iphone-15', create_address_name('Обзор iPhone 15 冬'), 'two scripts');
}

// A letter and its mark apart (macOS) read as the letter in one piece.
function test_address_letters_composed_and_decomposed()
{
	foreach (array(
		array("чаи\u{0306}", 'чай'), array("е\u{0308}лка", 'ёлка'), array("і\u{0308}жа", 'їжа'), array("у\u{0306}", 'ў'),
		array("Ευρω\u{0301}πη", 'Ευρώπη'), array("του\u{0301}", 'τού'), array("αυ\u{0308}πνος", 'αϋπνος'),
		array("pho\u{031B}\u{0309}", 'phở'), array("Vie\u{0323}\u{0302}t", 'Việt'), array("I\u{0307}c\u{0327}in", 'İçin'), array("cafe\u{0301}", 'café'),
	) as $pair) {
		pg_assert_same(create_address_name($pair[1]), create_address_name($pair[0]), $pair[1]);
	}
}

// One value a letter, every value ASCII, the common table's own unchanged,
// and an entry of two letters before the letters it is made of.
function test_address_letters_table_is_sound()
{
	$table = pg_address_ascii_table();
	$common = pg_transliterate_ascii_table();
	pg_assert_same($common, array_slice($table, 0, count($common), true), 'the common table comes first, unchanged');

	$place = array_flip(array_keys($table));
	foreach ($table as $letter => $plain) {
		pg_assert_true((bool) preg_match('/^[A-Za-z]*$/D', $plain), $letter . ' is written in ASCII');
		pg_assert_same($plain, pg_address_to_ascii($letter), $letter);
		$parts = preg_split('//u', $letter, -1, PREG_SPLIT_NO_EMPTY);
		foreach ((count($parts) > 1) ? $parts : array() as $part) {
			pg_assert_true($place[$letter] < $place[$part], $letter . ' comes before ' . $part);
		}
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/address_letters.php');
	$source = substr($source, (int) strpos($source, '$latin = array('), (int) strpos($source, '$table = pg_transliterate_ascii_table();') - (int) strpos($source, '$latin = array('));
	preg_match_all('/([\'"])([^\'"]+)\1 => \'([^\']*)\'/u', $source, $found, PREG_SET_ORDER);
	$written = array_keys($common);
	foreach ($found as $entry) {
		$written = array_merge($written, preg_match('/^[A-Za-z]$/D', $entry[2]) ? preg_split('//u', $entry[3], -1, PREG_SPLIT_NO_EMPTY) : array(json_decode('"' . preg_replace('/\\\\u\{([0-9A-F]{4})\}/', '\\\\u$1', $entry[2]) . '"')));
	}
	pg_assert_same(array(), array_keys(array_filter(array_count_values($written), function ($times) { return $times > 1; })), 'no letter twice');
	pg_assert_same(count($table), count($written), 'every letter read');
}

function test_address_letters_long_titles()
{
	$name = create_address_name(str_repeat('щука ', 100));
	pg_assert_true(strlen($name) <= 245 && strlen($name) > 235, 'room for the number of a name that is taken');
	pg_assert_true((bool) preg_match('/^[a-z-]*[a-z]$/D', $name), 'no hyphen at the end');
	pg_assert_same(245, strlen(create_address_name(str_repeat('a', 300))));
	pg_assert_true(strlen(pg_catalog_address_slug(str_repeat('щука ', 100))) <= 245, 'the catalog');
}

// A record saved again under the title it had keeps its name.
function test_address_letters_a_name_a_record_has_stays()
{
	$long = str_repeat('a', 300);
	foreach (array(
		array('iphone-15', 'Обзор iPhone 15'), array('iphone-16', 'Обзор iPhone 15'), array('abc', 'Тест ABC'), array('abc-3', 'Тест ABC'),
		array('ksi-zka', 'Książka'), array('2026', 'Зима 2026'), array('2026-1', 'Зима 2026'), array(substr($long, 0, 255), $long),
	) as $case) {
		pg_assert_same(true, pg_address_name_kept($case[0], $case[1]), $case[0] . ' of ' . $case[1]);
	}
	foreach (array(
		array('', 'Зима у моста'), array('', 'Зима 2026'), array('zima-2026', 'Зима 2026'), array('winter', 'Зима'), array('iphone-14', 'Обзор iPhone 15'),
		array('koprude-kis', 'Köprüde Kış'), array('koprude-kis-1', 'Köprüde Kış'), array('abc-old', 'Тест ABC'),
	) as $case) {
		pg_assert_same(false, pg_address_name_kept($case[0], $case[1]), $case[0] . ' of ' . $case[1] . ' is made as always');
	}

	pg_assert_same(true, pg_catalog_address_name_kept('item[3]', 'Чашка'), 'a product imported again');
	pg_assert_same(true, pg_catalog_address_name_kept('AB-12', 'Чашка AB-12'));
	pg_assert_same(false, pg_catalog_address_name_kept('Chashka', 'Чашка'));
	pg_assert_same(false, pg_catalog_address_name_kept('Cay', 'Çay'));
}

function test_address_letters_the_writers()
{
	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
	$body = substr($core, (int) strpos($core, 'function update_submitted_form_address_name('), 4000);
	pg_assert_true(strpos($body, 'if (pg_address_name_kept($stored_name, $title))') < strpos($body, 'UPDATE forms SET address_name'), 'the name a record has is asked before one is written');
	$forms = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_contains("update_submitted_form_address_name(\$record['id'], \$every)", $forms, 'a save of the form names no record in another alphabet');
	$import = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_contains('if (pg_catalog_address_name_kept($address_name, $column_value))', $import, 'the product import');
}

function test_address_letters_file_names()
{
	foreach (array(
		'отчёт.pdf' => 'otchet.pdf', 'Отчёт за май 2026.xlsx' => 'Otchet_za_may_2026.xlsx', 'Ευρώπη.jpg' => 'Europi.jpg', 'ღვინო.png' => 'ghvino.png',
		"go\u{0308}ru\u{0308}ntu\u{0308}.png" => 'goruntu.png', 'phở.jpg' => 'pho.jpg', 'görüntü.png' => 'goruntu.png', 'photo[1].png' => 'photo[1].png',
		'写真.jpg' => 'file.jpg',
	) as $sent => $stored) {
		pg_assert_same($stored, prepare_file_name($sent), $sent);
	}
	pg_assert_same('file.pdf', prepare_file_name('отчёт.pdf', false), 'as it was stored before');

	// A name that becomes a refused one on the way is defused as before.
	pg_assert_same('shell_bat', prepare_file_name('shell.bаt'), 'a Cyrillic letter in the extension');
	pg_assert_same('file', prepare_file_name('dkіm.key'), 'a Cyrillic letter in dkim.key');
}

function test_address_letters_an_import_finds_pictures_of_both_times()
{
	require_once PG_FUNCTIONS_DIR . '/import_products_f.php';
	$on = function ($names) {
		return function ($name) use ($names) { return in_array($name, $names, true); };
	};
	pg_assert_same('Chashka_AB-12.jpg', pg_products_import_picture_cell('Чашка AB-12.jpg', '', '', $on(array('Chashka_AB-12.jpg', 'AB-12.jpg')))['cell'], 'uploaded today');
	pg_assert_same('AB-12.jpg', pg_products_import_picture_cell('Чашка AB-12.jpg', '', '', $on(array('AB-12.jpg')))['cell'], 'uploaded before');
	pg_assert_same('missing', pg_products_import_picture_cell('Чашка.jpg', '', '', $on(array('file.jpg')))['problem'], 'file.jpg is no name of it');
}

function test_address_letters_pictures_pair_by_code_of_both_times()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/ai_product_pictures.php';
	$products = array(array('id' => 1, 'name' => 'Ж-12'), array('id' => 2, 'name' => 'AB-7'));
	pg_assert_same(array(1 => array('Zh-12.jpg'), 2 => array('AB-7_1.jpg')), ws_ai_pp_pair(array('Zh-12.jpg', 'AB-7_1.jpg'), $products)['pairs']);
	pg_assert_same(array(1 => array('12.jpg')), ws_ai_pp_pair(array('12.jpg'), $products)['pairs'], 'stored before');
}

// The readers that compare, sort or search keep the common table: a Cyrillic
// "Ева" is not "Eva" there.
function test_address_letters_comparisons_do_not_see_them()
{
	pg_assert_same('Ева Αθήνα ąș', pg_transliterate_to_ascii('Ева Αθήνα ąș'), 'the common table is as it was');
	foreach (array(
		'includes/workspace/wtable_where.php', 'includes/translate/search.php', 'includes/workspace/record_ai.php', 'includes/api/outbound/matching.php',
		'includes/fn/ecommerce.php', 'includes/fn/submitted_form_list.php', 'includes/sales_map.php', 'includes/fn/contact_of_person.php',
	) as $path) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
		pg_assert_contains('pg_transliterate_to_ascii(', $source, $path);
		pg_assert_true(strpos($source, 'pg_address_to_ascii(') === false, $path . ' does not read the address table');
	}
}
