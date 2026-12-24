<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Texts in Chinese, Japanese, Korean and Thai (includes/fn/unspaced_text.php):
 * the site search finds a word inside a run written without blanks, a CSV
 * file saved by a spreadsheet program in Japan, China, Korea or Thailand
 * keeps its letters, words are counted, full-width digits and letters are
 * read, and the Enter that ends a word of an input method sends nothing.
 * Latin, Turkish, Arabic and Cyrillic texts are read as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Texts whose handling must not change.
function unspaced_text_test_others()
{
	return array('forum', 'kahvaltı KAHVALTI', 'Pinegrap\'in v2.1', '+foo -bar', '"açık pazar"', 'кофе с молоком', 'قهوة عربية', 'שלום עולם', 'ελληνικός καφές');
}

function test_unspaced_text_search_looks_inside_a_run()
{
	$match = pg_search_index_match('京都');
	pg_assert_same('content LIKE ?', $match['where']);
	pg_assert_same(array('%京都%', '%京都%', '%京都%', '%京都%'), $match['params'], 'title, description, content, then the condition');
	pg_assert_same(array('%,京都,%'), $match['featured_params'], 'a keyword names the text itself');

	foreach (array('茶', '서울', '김', 'กาแฟ', 'ABC商店', 'ｶﾒﾗ') as $word) {
		pg_assert_same('content LIKE ?' . (($word === 'ABC商店') ? ' AND content LIKE ?' : ''), pg_search_index_match($word)['where'], $word);
	}
}

function test_unspaced_text_search_words_of_a_run()
{
	pg_assert_same(array('京都', '旅行'), pg_unspaced_word_parts('京都旅行'));
	pg_assert_same(array('京都', '秋'), pg_unspaced_word_parts('京都の秋'));
	pg_assert_same(array('すし', '屋'), pg_unspaced_word_parts('すし屋'));
	pg_assert_same(array('ラーメン'), pg_unspaced_word_parts('ラーメン'));
	pg_assert_same(array('らーめん'), pg_unspaced_word_parts('らーめん'));
	pg_assert_same(array('の'), pg_unspaced_word_parts('の'), 'never nothing');
	pg_assert_same(array('ร้านกาแฟ'), pg_unspaced_word_parts('ร้านกาแฟ'));

	// A full-width blank and a middle dot part words as a blank does.
	foreach (array('京都 紅葉', '京都　紅葉', '京都・紅葉', '「京都」紅葉') as $typed) {
		$params = pg_search_index_match($typed)['params'];
		pg_assert_same(array('%京都%', '%紅葉%'), array_slice($params, -2), $typed);
	}

	$phrase = pg_search_index_match('"京都の秋" -北京');
	pg_assert_same('content LIKE ? AND content NOT LIKE ?', $phrase['where']);
	pg_assert_same(array('%京都の秋%', '%北京%'), array_slice($phrase['params'], -2), 'a quoted text stays one phrase');
	pg_assert_same(substr_count($phrase['score'] . $phrase['where'], '?'), count($phrase['params']), 'a value for each mark');

	pg_assert_same(null, pg_search_index_match('-北京'), 'nothing to look for');
	pg_assert_contains('100\\%', implode('', pg_search_index_match('"緑茶100%"')['params']), 'a sign of LIKE is a letter');
}

function test_unspaced_text_other_searches_stay_fulltext()
{
	foreach (unspaced_text_test_others() as $typed) {
		$match = pg_search_index_match($typed);
		$terms = pg_search_boolean_terms($typed);
		pg_assert_contains('MATCH(content) AGAINST(?', $match['where'], $typed);
		pg_assert_same(pg_search_needs_boolean_mode($terms), strpos($match['where'], 'IN BOOLEAN MODE') !== false, $typed);
		pg_assert_same(array(pg_search_score_terms($terms), $terms), $match['featured_params'], $typed);
		pg_assert_same($terms, end($match['params']), $typed);
		pg_assert_same(mb_strlen($typed, 'UTF-8'), pg_search_text_length($typed), $typed);
		pg_assert_same(count(preg_split('/\s+/u', $typed)), pg_text_word_count($typed), $typed);
		pg_assert_same($typed, pg_full_width_plain($typed));
	}

	pg_assert_same(null, pg_search_index_match('+*'));
}

function test_unspaced_text_search_length_and_blank()
{
	pg_assert_same('京都', pg_search_query_text('　京都　'));
	pg_assert_same('京都', pg_article_suggest_query('京都'), 'two letters are enough to suggest articles');
	pg_assert_same('', pg_article_suggest_query('京'));
	pg_assert_same(2, pg_search_text_length('林'));
	pg_assert_same(2, pg_search_text_length('김'));
}

function test_unspaced_text_words_are_counted()
{
	pg_assert_same(0, pg_text_word_count(''));
	pg_assert_same(4, pg_text_word_count('京都の秋は美しい'));
	pg_assert_same(5, pg_text_word_count('カメラ and ABC — ok'));
	pg_assert_same(3, pg_text_word_count('ร้านกาแฟของเรา'), 'marks stand on a letter');
	pg_assert_same(3, pg_text_word_count('서울 여행 안내'));
	pg_assert_same(3, pg_text_word_count("three words \xE9"), 'a stray byte does not hide the text');
	pg_assert_same(3, pg_text_word_count('a — b'), 'a dash counts in a Latin text as it did');
}

// The rows pg_csv_open() reads from a file.
function unspaced_text_test_csv($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pgcsv');
	file_put_contents($path, $bytes);
	$handle = pg_csv_open($path);
	$rows = array();

	while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);
	unlink($path);

	return $rows;
}

function test_unspaced_text_csv_saved_in_japan()
{
	// "表", "ソ" and "能" end in the byte of a backslash.
	$rows = array(array('名前', '住所', '電話'), array('山田太郎', '東京都千代田区丸の内1-1', '03-1234-5678'), array('表示', 'ソフト', '能力'), array('ﾔﾏﾀﾞ', '林', 'Tokyo'));
	$text = '';

	foreach ($rows as $row) {
		$text .= implode(',', $row) . "\r\n";
	}

	pg_assert_same($rows, unspaced_text_test_csv(mb_convert_encoding($text, 'SJIS-win', 'UTF-8')));
	pg_assert_same($rows, unspaced_text_test_csv($text), 'UTF-8 stays');
}

function test_unspaced_text_csv_by_the_language_of_the_site()
{
	$files = array(
		array('ko', 'UHC', "이름,주소\n김철수,서울 강남구\n"),
		array('zh-CN', 'GB18030', "姓名,地址\n王小明,北京市朝阳区\n"),
		array('zh-TW', 'CP950', "姓名,地址\n王小明,臺北市信義區\n"),
		array('ja', 'SJIS-win', "名前\n山田花子\n"),
	);

	foreach ($files as list($language, $encoding, $text)) {
		$bytes = mb_convert_encoding($text, $encoding, 'UTF-8');
		pg_assert_same($encoding, pg_csv_country_encoding($bytes, $language), $language);
		pg_assert_same($text, pg_csv_country_utf8($bytes, $encoding), $language);

		if ($language !== 'ja') {
			pg_assert_same('', pg_csv_country_encoding($bytes, 'tr'), $language . ' bytes are also Turkish or Cyrillic letters');
		}
	}

	if (function_exists('iconv') && (@iconv('UTF-8', 'CP874', 'ก') === "\xA1")) {
		$bytes = iconv('UTF-8', 'CP874', "ชื่อ,ที่อยู่\nสมชาย,กรุงเทพ\n");
		pg_assert_same('CP874', pg_csv_country_encoding($bytes, 'th'));
		pg_assert_same("ชื่อ,ที่อยู่\nสมชาย,กรุงเทพ\n", pg_csv_country_utf8($bytes, 'CP874'));
	}
}

function test_unspaced_text_csv_of_other_countries_stays()
{
	$texts = array(
		'Windows-1254' => "ad;şehir\nGüral;İstanbul\nÇağrı Üçöz;Şişli\nIŞIK ÖĞÜTÇÜ;Üsküdar\n",
		'Windows-1252' => "name,note\nO’Brien,“it’s fine” — café…\nMüller,Straße\n",
		'Windows-1251' => "имя,город\nИван Петров,Москва\nЮлия,Ярославль\n",
	);

	foreach ($texts as $encoding => $text) {
		$bytes = mb_convert_encoding($text, $encoding, 'UTF-8');

		foreach (array('', 'tr', 'en', 'ja', 'ru') as $language) {
			pg_assert_same('', pg_csv_country_encoding($bytes, $language), $encoding . ' ' . $language);
		}
	}

	pg_assert_same(array(array('ad', 'şehir'), array('Güral', 'İstanbul')), unspaced_text_test_csv(mb_convert_encoding("ad,şehir\nGüral,İstanbul\n", 'Windows-1254', 'UTF-8')));

	// Only quote marks of Windows-1252: each reads as the start of a letter.
	$quotes = str_repeat("don\x92t,\x93so\x94,it\x92s\n", 40);
	pg_assert_same('', pg_csv_country_encoding($quotes, 'en'));
}

function test_unspaced_text_full_width_typing()
{
	pg_assert_same('info@example.jp', pg_email_address_pasted('ｉｎｆｏ＠ｅｘａｍｐｌｅ．ｊｐ'));
	pg_assert_same('メール＠会社 です', pg_email_address_pasted('メール＠会社 です'), 'a sentence stays as typed');
	pg_assert_same('090-1234-5678', pg_phone_number_pasted('０９０ー１２３４－５６７８'));
	pg_assert_same('+81 90 1234 5678', pg_phone_number_pasted('＋８１　９０　１２３４　５６７８'));
	pg_assert_same('コーヒー', pg_phone_number_pasted('コーヒー'));

	pg_assert_same(
		array('zip_code' => '100-0001', 'quantity' => array(3 => '12'), 'date' => '2026/12/24', 'price' => '1,234.50'),
		pg_posted_digits(array('zip_code' => '１００－０００１', 'quantity' => array(3 => '１２'), 'date' => '２０２６／１２／２４', 'price' => '１，２３４．５０'))
	);

	$kept = array('address_1' => '丸の内１ー１', 'name' => 'ＡＢＣ商店', 'password' => '１２３４', 'plain' => '12', 'mark' => 'ー');
	pg_assert_same($kept, pg_posted_digits($kept), 'a text with words and a password stay');
}

// The keys pg_typing.js ends and the document reader's word count, run under Node.
function test_unspaced_text_scripts()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgcomp');
	$js = dirname(__DIR__) . '/pinegrap/assets/js/';
	file_put_contents($file, 'var heard = [];'
		. 'global.window = { addEventListener: function (type, fn, capture) { if (type === "keydown" && capture === true) heard.push(fn); } };'
		. 'global.document = { addEventListener: function () {}, readyState: "complete", querySelectorAll: function () { return []; }, documentElement: {} };'
		. 'var read = require("fs").readFileSync;'
		. '(0, eval)(read(' . json_encode($js . 'pg_typing.js') . ', "utf8")); (0, eval)(read(' . json_encode($js . 'pg_document_reader.js') . ', "utf8"));'
		. 'function stops(key, more, box) { var ended = false; var event = Object.assign({ key: key, keyCode: 13, isComposing: false, target: { closest: function () { return box || null; } },'
		. ' stopImmediatePropagation: function () { ended = true; }, preventDefault: function () { throw new Error("the browser keeps the key"); } }, more);'
		. ' heard[0](event); return ended; }'
		. 'console.log(JSON.stringify({ composing: stops("Enter", { isComposing: true }), safari: stops("Enter", { keyCode: 229 }), escape: stops("Escape", { isComposing: true }),'
		. ' plain: stops("Enter"), letter: stops("a", { isComposing: true }), editor: stops("Enter", { isComposing: true }, {}),'
		. ' lengths: ["ab", "é", "茶", "김", ""].map(window.pgTyping.length),'
		. ' words: ["hello big world", "京都の秋は美しい", "ร้านกาแฟของเรา", "カメラ and ABC — ok", "a — b", ""].map(window.PGDocumentReader.words) }));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(
		array('composing' => true, 'safari' => true, 'escape' => true, 'plain' => false, 'letter' => false, 'editor' => false,
			'lengths' => array(2, 1, 2, 2, 0), 'words' => array(3, 4, 3, 5, 3, 0)),
		json_decode(implode("\n", $out), true),
		implode("\n", $out)
	);
}
