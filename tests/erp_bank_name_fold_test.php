<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account name a bank statement line is suggested by
 * (includes/erp/bank_import.php): the line's words and the account's name are
 * folded alike by erp_bank_name_fold(), so a name the bank wrote in capitals
 * (İ, I) or in ASCII letters still names the account
 * (erp_bank_line_names()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

// Whether a line's words name an account, both folded as the pick folds them.
function erp_bank_name_fold_test_names($description, $title)
{
	return erp_bank_line_names(erp_bank_name_fold($description), erp_bank_name_fold($title));
}

// İ, I, ı and i are one letter; ş, ç, ğ, ö and ü fold to their ASCII letter.
function test_erp_bank_name_fold_turkish_letters()
{
	pg_assert_same('eft pg-test musteri as odeme', erp_bank_name_fold('EFT PG-TEST MÜŞTERİ A.Ş. ÖDEME'));
	pg_assert_same('pg-test musteri as', erp_bank_name_fold('pg-test Müşteri A.Ş.'));
	pg_assert_same('ayse yilmaz', erp_bank_name_fold('AYŞE  YILMAZ'));
	pg_assert_same('ayse yilmaz', erp_bank_name_fold('Ayşe Yılmaz'));
	pg_assert_same('cag dis', erp_bank_name_fold('ÇAĞ DIŞ'));
}

// A number keeps its stops: only one after a letter is read away.
function test_erp_bank_name_fold_full_stops()
{
	pg_assert_same('1.500,00 ltd sti', erp_bank_name_fold('1.500,00 LTD.ŞTİ.'));
}

// A name in capitals, in ASCII spelling or with doubled spaces still names the account.
function test_erp_bank_line_names_capitals_and_ascii()
{
	pg_assert_true(erp_bank_name_fold_test_names('EFT PG-TEST MÜŞTERİ A.Ş. ÖDEME', 'pg-test Müşteri A.Ş.'), 'capitals with İ');
	pg_assert_true(erp_bank_name_fold_test_names('GELEN FAST AYSE YILMAZ', 'Ayşe Yılmaz'), 'ASCII spelling with I');
	pg_assert_true(erp_bank_name_fold_test_names('HAVALE DIS TICARET  LTD', ' Dış Ticaret Ltd '), 'trimmed name, doubled space');
}

// The circumflex of â, î and û is a mark the bank leaves out: a name written
// with one (Kâğıt, Hâlis) still names the account in a line in capitals.
function test_erp_bank_line_names_circumflex()
{
	pg_assert_same('kagit dunyasi', erp_bank_name_fold('Kâğıt Dünyası'));
	pg_assert_same('halis milli urun', erp_bank_name_fold('HÂLİS MİLLÎ ÜRÛN'));
	pg_assert_true(erp_bank_name_fold_test_names('EFT KAGIT DUNYASI LTD ODEME', 'Kâğıt Dünyası Ltd'), 'â in the name, a in the line');
	pg_assert_true(erp_bank_name_fold_test_names('HAVALE MILLI GIDA', 'Millî Gıda'), 'î in the name, i in the line');
}

// A short name, an empty line or another name gives no suggestion.
function test_erp_bank_line_names_refusals()
{
	pg_assert_false(erp_bank_name_fold_test_names('EFT ALI VELI', 'Ali'), 'a name under six letters');
	pg_assert_false(erp_bank_name_fold_test_names('', 'pg-test Müşteri A.Ş.'), 'no words');
	pg_assert_false(erp_bank_name_fold_test_names('EFT BAŞKA FİRMA', 'pg-test Müşteri A.Ş.'), 'another name');
}

// The line's stored key keeps mb_strtolower(): stored hashes depend on it.
function test_erp_bank_line_key_unchanged()
{
	pg_assert_same('3|2026-10-31|30000|' . mb_strtolower('EFT MÜŞTERİ'), erp_bank_line_key(3, '2026-10-31', 30000, 'EFT MÜŞTERİ'));
}

// A name counts where it stands as whole words: a letter against either end
// makes it part of another word, a digit, a mark or the line's end does not.
function test_erp_bank_line_names_whole_words()
{
	$cases = array(
		array(false, 'POS SUPERMARKET ODEME', 'Market', 'the end of another word'),
		array(false, 'KAYA MOBILYACILIK LTD', 'Kaya Mobilya', 'the start of another word'),
		array(false, 'EFTYILMAZ INSAAT', 'Yılmaz İnşaat', 'a word glued before it'),
		array(false, 'GÖKMARKET', 'Market', 'a glued capital'),
		array(false, 'ЭЛМАРКЕТ', 'Маркет', 'letters of another alphabet'),
		array(true, 'SUPERMARKET / MARKET', 'Market', 'inside a word, then alone'),
		array(true, 'Market', 'MARKET', 'the whole line'),
		array(true, 'EFT:MARKET/ODEME', 'Market', 'marks against it'),
		array(true, '4711MARKET2026', 'Market', 'digits against it'),
		array(true, "MARKET'IN ODEMESI", 'Market', 'an apostrophe after it'),
		array(true, 'MUSTERI A.S.ODEME', 'Müşteri A.Ş.', 'a name that ends in a mark'),
		array(true, 'GELEN EFT CINAR YAPI LTD STI ODEME', 'Çınar Yapı Ltd. Şti.', 'full stops the bank left out'),
		array(true, 'CINAR YAPI LTD.STI.ODEME', 'Çınar Yapı Ltd. Şti.', 'no spaces after them'),
		array(true, 'ISIK ELEKTRIK AS', 'Işık Elektrik A.Ş.', 'letters without their stops'),
		array(true, 'ISIK ELEKTRIK A.S', 'Işık Elektrik AŞ', 'and with one of them'),
		array(false, 'ISIK ELEKTRIK ASANSOR', 'Işık Elektrik A.Ş.', 'the start of another word'),
		array(false, 'EFT DAIRE 49 ARALIK AIDATI', 'Daire 4', 'the start of a longer number'),
		array(true, 'EFT DAIRE 4 ARALIK 2026', 'Daire 4', 'its own number'),
		array(true, 'DAIRE 4-ARALIK', 'Daire 4', 'a mark after its number'),
		array(true, 'DAIRE 4B AIDAT', 'Daire 4', 'a letter after its number'),
		array(false, 'EFT 1212 EYLUL APARTMANI', '12 Eylül Apartmanı', 'the end of a longer number'),
		array(true, 'EFT 12 EYLUL APARTMANI', '12 Eylül Apartmanı', 'its own number first'),
		array(true, 'EFT YILMAZ INSAAT TIC', 'Yılmaz İnşaat', 'the line is cut after it'),
		array(false, 'EFT YILMAZ INSAAT TIC', 'Yılmaz İnşaat Ticaret', 'a name cut at the end of the line'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[0], erp_bank_name_fold_test_names($case[1], $case[2]), $case[3]);
	}
}

// Which of two names stands for itself reads the same places: the shorter one
// at the start of another word is not named beside the longer one.
function test_erp_bank_names_standing_whole_words()
{
	$names = array(1 => 'Kaya Mobilya', 2 => 'Kaya Mobilya Ticaret');

	pg_assert_same(array(2), erp_bank_names_standing('KAYA MOBILYA TICARET KAYA MOBILYACILIK', $names), 'glued to more letters');
	pg_assert_same(array(1, 2), erp_bank_names_standing('KAYA MOBILYA TICARET KAYA MOBILYA', $names), 'alone');
}
