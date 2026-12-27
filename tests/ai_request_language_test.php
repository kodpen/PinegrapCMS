<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the language a request is answered in: read from the person's
 * last words whatever the panel's language and the lines before are, named
 * only when the words tell, the panel's only for a job nobody wrote; and
 * where the model is told it: last in the first message, under each step's
 * tool answers and with the call for the final answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

// ws_ai_request_language() on a panel in the other language than the text.
function ai_request_language_test_told($text, $message = true, $panel = 'Turkish')
{
	ws_ai_request_language('x');

	return ws_request_language_told($text, $message, $panel);
}

// The code of a function without its comment lines.
function ai_request_language_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = array_slice(pg_test_read_source_lines($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1);

	return preg_replace('~^\s*//.*$~m', '', implode('', $lines));
}

// An English request is English on a Turkish panel; a Turkish name, title or
// quoted text in it does not turn it.
function test_ai_request_language_english()
{
	foreach (array(
		"What is that product's id?", 'Which videos were made in the Artifact Canvas?', 'How many orders came today?', 'Price?', 'Hello', 'thanks!',
		'SHOW THE ORDERS', "what's new", 'ok, do it', 'Summarize this channel', 'fix the hero title in index.php',
		'Change the price of Şişe Kapağı to 20', 'Do we have Türk Kahvesi in stock?', 'What is the stock of "Çay Bardağı ve Tabağı için kutu"?',
		'Show Çay Bardağı <#product:4>', 'List the last 5 orders of Ayşe Yılmaz <@user:4>', 'Rename Blue Mug to Red Mug and make it 30 TL, please',
		'Create a task for Ali: call the customer', '[voice message, machine transcript: how many tasks are open]',
	) as $text) {
		pg_assert_same('English', ai_request_language_test_told($text), $text);
	}
}

// A Turkish request is Turkish on an English panel, typed with its letters
// or without; an English title, code or quoted text does not turn it.
function test_ai_request_language_turkish()
{
	foreach (array(
		'Bugün kaç sipariş geldi?', 'bugun kac siparis geldi', 'merhaba', 'evet', 'SİPARİŞLERİ GÖSTER', 'acik gorevleri listele', 'is listesi hazirlar misin',
		'Şu iki ürünün fiyatını değiştir: Blue Mug 20, Red Mug 30', 'Tea for the Office ürününü sil', 'Blue Mug <#product:3> fiyatını 20 yap',
		'"What is the price of the mug" cümlesini düzelt', "Dashboard'u aç", "Artifact Canvas'ta hangi videolar yapıldı?", 'sales sayfasini guncelle',
		'[voice message, machine transcript: yarınki toplantıyı söyle]',
	) as $text) {
		pg_assert_same('Turkish', ai_request_language_test_told($text, true, 'English'), $text);
	}
}

// In doubt no language is named: another language, a code, an order over a
// pasted text in the other language.
function test_ai_request_language_in_doubt()
{
	foreach (array(
		'Revenue report', 'SKU-123 ABC', 'Wie viele Bestellungen sind heute für uns gekommen?', 'Übersicht zeige bitte', 'Combien de commandes pour la semaine',
		"Şunu özetle:\nThe order is late and we want the money back, please answer.", 'Bunu düzelt: What is the price of this product?',
	) as $text) {
		pg_assert_same('the language of the request', ai_request_language_test_told($text), $text);
	}

	// A language named in the request may be the one it wants.
	foreach (array('Bana İngilizce yaz', 'Answer in Turkish: how many orders?', 'ingilizceye cevir') as $text) {
		pg_assert_same('the language of the request, or the one it asks for', ai_request_language_test_told($text), $text);
	}
}

// Without words of its own: a message goes by what the person wrote before,
// a job nobody wrote by the panel.
function test_ai_request_language_without_words()
{
	foreach (array('', '<@user:3>', '@ai', '/ai', '@ai <@app:1>', 'Ali Veli <@user:3>', 'Blue Mug for the Office <#product:3>', 'https://example.com/the/what', '🙂', '[voice message, not transcribed: it failed]') as $text) {
		pg_assert_same('Turkish', ai_request_language_test_told($text, false), 'a job: ' . $text);
		pg_assert_same('the language the person last wrote in (Turkish if they wrote nothing yet)', ai_request_language_test_told($text), 'a message: ' . $text);
	}
}

// The line under a step's tool answers: once, under the last one, and
// nowhere when no language is known or the last message is not a tool's.
function test_ai_request_language_reminder()
{
	ws_ai_request_language('x');
	$state = array('language' => 'English', 'messages' => array(
		array('role' => 'tool', 'tool_call_id' => 'a', 'content' => 'one'),
		array('role' => 'tool', 'tool_call_id' => 'b', 'content' => 'Proposed, not done.'),
	));
	$out = ws_request_language_remind($state);

	pg_assert_same('one', $out['messages'][0]['content']);
	pg_assert_same("Proposed, not done.\nWrite to the person in English, in your own words.", $out['messages'][1]['content']);
	pg_assert_same(array('messages' => $state['messages']), ws_request_language_remind(array('messages' => $state['messages'])), 'a request started before the update');

	$state['messages'][] = array('role' => 'user', 'content' => 'x');
	pg_assert_same($state, ws_request_language_remind($state), 'not under a person\'s message');
}

// Where it is told: the first message, the steps, the final answer; and the
// system text pushes to no language.
function test_ai_request_language_wiring()
{
	$start = ai_request_language_test_source('ws_ai_start');

	pg_assert_contains("\$language = ws_ai_request_language(\$request_text, is_array(\$message));", $start);
	pg_assert_contains("'language'  => \$language,", $start, 'kept for the steps');
	pg_assert_contains('$state = ws_request_language_remind($state);', ai_request_language_test_source('ws_ai_step'));
	pg_assert_contains("(\$state['language'] ?? 'the language of the request')", ai_request_language_test_source('ws_ai_final'));

	foreach (array('ws_ai_system_prompt', 'ws_mcp_ask_system_prompt') as $function) {
		pg_assert_contains('Write in the language of the request, short', ai_request_language_test_source($function), $function);
		pg_assert_false(strpos(ai_request_language_test_source($function), 'ws_ai_language_name(') !== false, $function . ' names no language');
	}
}

// The line the Assistant column writes behind the words is in the panel's
// language and says nothing of the person's.
function test_ai_request_language_screen_line()
{
	$turkish = array(
		'Orders as it opens' => ' (Siparişleri Görüntüle · Dönem: 30 Haziran 2019 – 27 Aralık 2026 · Sipariş Türü: Yerel · Hızlı filtreler: Gönderilecek)',
		'one filter'         => ' (Siparişleri Görüntüle · Dönem: Bu ay)',
		'Products'           => ' (Tüm Ürünler · Sıralama: Ürün Adı ↑ · Gösterilen satırlar: 1–50 / 312)',
		'brackets of its own' => ' (Siparişleri Görüntüle · Müşteri: Güneş Gıda (Şube))',
	);
	$english = array(
		'Orders as it opens' => ' (View Orders · Period: 30 June 2019 – 27 December 2026 · Order Type: Local · Quick filters: To be shipped)',
		'one filter'         => ' (View Orders · Period: This month)',
		'Products'           => ' (All Products · Sort: Product Name ↑ · Rows shown: 1–50 / 312)',
	);

	foreach (array('How many products are out of stock?', 'Show the last order', 'thanks', 'What is the price of the mug?') as $text) {
		pg_assert_same('English', ai_request_language_test_told($text), $text);

		foreach ($turkish as $name => $line) {
			pg_assert_same('English', ai_request_language_test_told($text . $line), $text . ' on ' . $name);
		}
	}

	foreach (array('Bugün hangi siparişler geldi?', 'Son sipariş?', 'stok durumu', 'tamam') as $text) {
		pg_assert_same('Turkish', ai_request_language_test_told($text, true, 'English'), $text);

		foreach ($english as $name => $line) {
			pg_assert_same('Turkish', ai_request_language_test_told($text . $line, true, 'English'), $text . ' on ' . $name);
		}
	}

	// A message that is the line alone says nothing.
	foreach (array(trim($turkish['Orders as it opens']), trim($english['one filter']), '<@app:1>' . $turkish['one filter']) as $text) {
		pg_assert_same('the language the person last wrote in (Turkish if they wrote nothing yet)', ai_request_language_test_told($text), $text);
		pg_assert_same('Turkish', ai_request_language_test_told($text, false), 'a job: ' . $text);
	}
}

// The line also stands before what the site puts behind it (a recording's
// words, a second message sent while the first waited), and past the
// characters read of a long text.
function test_ai_request_language_screen_line_not_last()
{
	$line = ' (Siparişleri Görüntüle · Dönem: Bu ay · Sipariş Türü: Yerel · Hızlı filtreler: Gönderilecek)';

	pg_assert_same('English', ai_request_language_test_told('thanks' . $line . ' [voice message, machine transcript: how many tasks are open]'));
	pg_assert_same('English', ai_request_language_test_told(trim($line) . ' [voice message, machine transcript: how many tasks are open]'));
	pg_assert_same('English', ai_request_language_test_told('thanks' . $line . ' [voice message, not transcribed: it failed]'));
	pg_assert_same('English', ai_request_language_test_told('Show the last order' . $line . "\nand the one before it" . $line));
	pg_assert_same('English', ai_request_language_test_told("Show the last order" . $line . "\r\nthanks" . $line));

	$long = str_repeat('Show the last order. ', 94);
	pg_assert_true(mb_strlen($long) < 2000 && mb_strlen($long . $line) > 2000, 'the cut falls into the line');
	pg_assert_same('English', ai_request_language_test_told('thanks ' . str_repeat('1', 1930) . $line), 'a line the cut would open');
	pg_assert_same('English', ai_request_language_test_told(rtrim($long) . $line));
}

// A person's own words in brackets are theirs, last or not.
function test_ai_request_language_own_brackets()
{
	pg_assert_same('Turkish', ai_request_language_test_told('Mug 20 (bunu değiştir lütfen)', true, 'English'));
	pg_assert_same('English', ai_request_language_test_told('Mug 20 (please change this)'));
	pg_assert_same('Turkish', ai_request_language_test_told('(bugün gelen siparişler)', true, 'English'));
	pg_assert_same('English', ai_request_language_test_told('Show SKU 12 (note: please change the price)'));
	pg_assert_same('the language of the request', ai_request_language_test_told('Show the last order (bugün gelen siparişler için hazırla)'), 'two languages of their own');
	pg_assert_same('Turkish', ai_request_language_test_told('Mug 20 (bunu değiştir lütfen) (View Orders · Period: This month)', true, 'English'), 'their own before the line');
}

// What a button of the column sends, and what stands for a line of notes
// alone, are the site's texts in the panel's language.
function test_ai_request_language_site_texts()
{
	$before = 'the language the person last wrote in (Turkish if they wrote nothing yet)';
	$on_turkish = function ($text) {
		return pg_tr_hold_language('tr', function () use ($text) {
			return ai_request_language_test_told($text);
		});
	};

	foreach (array('Go on', 'Devam et', 'Fix what is found', 'Bulunanları düzelt', '1 note on the canvas', '3 notes on the canvas', 'Tuvalde 1 not', 'Tuvalde 3 not') as $text) {
		pg_assert_same($before, $on_turkish($text), $text);
		pg_assert_same($before, $on_turkish('<@app:1> ' . $text . ' (Siparişleri Görüntüle · Dönem: Bu ay)'), $text . ' with a tag and a line');
	}

	pg_assert_same('English', $on_turkish("Tuvalde 2 not\nMake the title bigger\nand this one red please"));
	pg_assert_same('Turkish', ai_request_language_test_told("2 notes on the canvas\nBu başlığı büyüt\nbunu kırmızı yap", true, 'English'));

	// In a sentence they are the person's.
	pg_assert_same('English', ai_request_language_test_told('Go on with the next product'));
	pg_assert_same('Turkish', $on_turkish('Devam et, fiyatı da değiştir'));
}
