<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which requests Pinegrap AI gives the tools that write
 * (ai_request_asks.php): the change group whatever verb a request uses and
 * never to a plain question, the groups a short line goes on with, and the
 * answer that denies a tool it was not given.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');

function ws_ai_request_asks_test_change($words)
{
	return in_array('change', ws_ai_tool_groups_called($words, false, array()), true);
}

function test_ws_ai_request_asks_a_change_in_any_words()
{
	foreach (array(
		"Son blog yazımın başlığını 'Kış haberleri' yap.",
		'Tarihi gün/ay olarak göster.',
		'CQKWJ6EIDT numaralı form gönderisini kişisine bağla.',
		'Bu gönderiye bir teşekkür yanıtı gönder.',
		'Tie this submission to its contact',
		'Thank the customer who sent this submission',
		'Bu ürünün adı Kırmızı Kupa olsun.',
		'Siparişi teslim edildi yap.',
		'Ürünü satıştan çek.',
		'Etkinliği cumaya al.',
		'Put the product on sale',
		'Move the event to Friday',
		'Son blog yazımı sil.',
		'CQKWJ6EIDT numaralı form gönderisini yanıtla: Teşekkürler, sizi arayacağız.',
		'Kırmızı kupanın stoğunu 50 yap',
		'Hakkımızda sayfasını taşı, Kurumsal klasörünün altına gelsin',
		"Randevuyu perşembe 14:00'e kaydır",
		"Ayşe Demir'in telefonu 555 000 00 00 olacak",
		'Bu yorumu onayla',
		'Mavi kupayı da öne çıkanlara koy',
		'Bu müşteriyi toptancılar grubuna alabilir misin?',
		'Kupon kodunu cumaya kadar uzatır mısın',
		'Siparişi iptal edebilir miyiz?',
		'Kargo bedelini 50 liradan 60 liraya çıkaralım',
		'evet, onu yap',
		'cuma olsun',
		'Tamam, uygula',
		'Ürün açıklaması çok uzun, kısalt',
		"Kaç tane kaldı bak, 10'un altındaysa tedarikçiye sipariş aç",
		'Bu ürünün rengi yanlış, mavi yazmalı',
		"Stokta kaç tane var? 5'ten azsa ürünü satışa kapat.",
		'Take the blue mug off the shop',
		'Can you swap the two photos of the red mug?',
		'Could you put Jane Doe on the wholesale list?',
		'The red mug should cost 12.50',
		'Approve this comment',
		'Push the webinar back a week',
		"Let's call it Winter Mug",
		'yes, do that',
		'Make it Friday',
		'Which products have no photo? Take them off sale.',
		"I'd like this order to go to the new address",
		'Verschiebe den Termin auf Freitag',
		'Menüdeki İletişim linkini en sona at',
		'Şu müşterinin adresini Ankara diye not et',
		'Bu formu Zeynep ilgilensin',
		'Kupayı 20 lira yapsak?',
		'Bu etkinliğe 30 kişilik kontenjan ver',
		'Kırmızı kupa bitti',
		'Give this customer 10% off',
		'Swap the order of these two articles',
		'Open the shop page to everyone',
		'Merge these two contacts',
		'Order 1045 has been delivered, mark it',
		'When the stock is 0 take it off sale',
		'Müşteri kim ise siparişe onu yaz',
		'Nereye gidecekse oraya gönder',
		'Zeytinyağı 1 litre artık 180 lira',
		'Şu randevuyu yarım saat ileri at',
		"Deniz Kaya'yı bültenden düş",
		'Galerideki üçüncü fotoğrafın altına Kapadokya yaz',
		'Bu başvuruyu olumlu sonuçlandır',
		'Siparişin adresini müşterinin yeni adresine çevir',
		'Kampanya pazar gecesi bitsin',
		'Bu iki ürünü birbirine bağlayalım mı, ne dersin? Bağla gitsin',
		'Hangi yazılar taslakta kaldıysa hepsini yayına al',
		'Peki, öyle olsun',
		'Bump the hoodie up to 45',
		'Assign this enquiry to Sam',
		'Would you mind dropping the banner from the home page?',
		'The opening hours are wrong, we close at six on Sundays',
		'If anyone asked for a refund, note it on their order',
		'Go ahead',
		'Setze den Preis auf 20 Euro',
	) as $words) {
		pg_assert_true(ws_ai_request_asks_test_change($words), $words);
	}
}

function test_ws_ai_request_asks_a_plain_question_carries_no_change()
{
	foreach (array(
		'Geçen hafta kaç sipariş geldi ve toplam ne kadar?',
		'Kırmızı kupanın fiyatı ne?',
		'Stokta kaç kırmızı kupa var',
		'Bugün iade isteyen var mı?',
		'Bu siparişin kargosu nerede',
		'Hangi ürünlerin fotoğrafı yok?',
		'En çok satan ürün hangisi',
		'Bana son beş siparişi göster',
		'Son blog yazılarımı listele',
		'Bu müşteri en son ne zaman sipariş verdi?',
		'Merhaba, nasılsın?',
		'Teşekkürler!',
		'Ödenmemiş faturaları özetle',
		'Ayşe, Mehmet ve Can bu hafta ne yapıyor?',
		'Bu ayki indirimler neler, hangisi daha çok kullanıldı?',
		'Kuponu nasıl değiştiririm?',
		'Yeni sipariş var mı',
		'Bana dünkü siparişleri gösterir misin?',
		'Bu yorum onaylandı mı',
		'Müşteri ne istemiş, bir özetler misin?',
		'Dün gelen formlar neydi?',
		'What is the price of the red mug?',
		'How many orders came in last week and what was the total?',
		'Which products are out of stock?',
		'Is the red mug in stock',
		'Did the customer return the order?',
		'Show me the latest orders',
		'Can you tell me who sent this form?',
		'When was this page last updated?',
		'What did Mehmet say about the delivery?',
		'Summarise the new submissions',
		'Where do I change the shipping price?',
		'Who is on holiday tomorrow?',
		'Hi, any new invoices today?',
		'List the unpaid invoices',
		'Wie viele Bestellungen kamen gestern?',
		'Dünkü ciro ne kadardı',
		'Kargoya verilmeyen sipariş kaldı mı?',
		'Bu ay kim en çok alışveriş yaptı',
		'Bana bu müşteriyi anlat',
		'Neden satışlar düştü?',
		'Hangi sayfalar yavaş, neden?',
		'What sold best in May',
		'Do we have any returns waiting?',
		'Compare this month with last month',
		'Explain how coupons work here',
		'Could you check whether the order shipped?',
		'Orders from Ankara last week?',
		'Tell me about customer 12',
		'Kasım ayında en çok hangi kupon işe yaradı',
		'Şu an sitede kaç kişi var?',
		'Müşteriler en çok neyi soruyor',
		'Bu ürün neden aramada çıkmıyor?',
		'Son gelen başvuruyu bana oku',
		'Geçen yılla bu yılı karşılaştırır mısın',
		'Yarınki toplantı saat kaçta?',
		'Selam, stok durumu nasıl?',
		'How is the shop doing this week?',
		'Has the Berlin parcel arrived yet',
		'Who wrote the last article?',
		'Would you list the coupons that end this month?',
		'Quel est le prix du mug rouge ?',
	) as $words) {
		pg_assert_false(ws_ai_request_asks_test_change($words), $words);
	}
}

// What cannot be told apart takes the group: too many tools cost tokens, too
// few cost the job.
function test_ws_ai_request_asks_a_doubtful_request_takes_it()
{
	foreach (array('Son siparişler', 'Son siparişleri göster', 'Show the latest orders', 'Pon el producto en oferta', 'Mets le produit en vente', 'انقل الموعد إلى الجمعة', '[voice message: şu ürünü cumaya kadar kapat]') as $words) {
		pg_assert_true(ws_ai_request_asks_test_change($words), $words);
	}

	pg_assert_false(ws_ai_request_asks_test_change('كم طلبا وصل أمس؟'), 'a question mark says so in any language');
	pg_assert_true(in_array('change', ws_ai_tool_groups_called('Kaç gün kaldı?', true, array()), true), 'a task keeps its change group');
	pg_assert_true(in_array('change', ws_ai_tool_groups_called('Kaç gün kaldı?', false, array('change')), true), 'a loaded one stays');
}

// A new group of tools is put on one side or the other.
function test_ws_ai_request_asks_every_group_writes_or_reads()
{
	$reads = array('runs', 'mail', 'module', 'report', 'site', 'visitor_page', 'aside', 'allowance', 'screen', 'messages');

	pg_assert_same(array(), array_values(array_diff(array_keys(ws_ai_tool_groups()), ws_ai_writing_groups(), $reads)), 'a group in neither list');
	pg_assert_same(array(), array_values(array_diff(array_merge(ws_ai_writing_groups(), $reads), array_keys(ws_ai_tool_groups()))), 'a group that is gone');
}

function test_ws_ai_request_asks_a_line_goes_on_with_the_talk()
{
	$poster = 'Kış indirimi için bir afiş çiz';

	pg_assert_same(array('canvas', 'drawing3d', 'picture'), ws_ai_groups_kept('daha koyu olsun', array($poster)));
	pg_assert_same(array('canvas', 'drawing3d', 'picture'), ws_ai_groups_kept('evet, onu yap', array('tamam', $poster)), 'over a line that names nothing');
	pg_assert_same(array(), ws_ai_groups_kept('Dün kaç sipariş geldi?', array($poster)), 'a question goes on with nothing');
	pg_assert_same(array(), ws_ai_groups_kept('cuma olsun', array('Dün kaç sipariş geldi?', $poster)), 'a question between ends the subject');
	pg_assert_same(array(), ws_ai_groups_kept('cuma olsun', array()), 'the first line of a conversation');
	pg_assert_same(array(), ws_ai_groups_kept('cuma olsun', array_merge(array_fill(0, WS_AI_GROUPS_KEPT_LINES, 'tamam'), array($poster))), 'no further than a few lines');

	$source = pg_test_function_source('ws_ai_groups_kept_of');
	pg_assert_contains('ws_talk_lines(', $source, 'the lines since the last New conversation');
	pg_assert_contains("sender_id = '\" . (int) \$asker['id'] . \"'", $source, 'of the same person');
	pg_assert_contains('assistant_compact_after', $source, 'and not past the Compress mark');
	pg_assert_same(array(), ws_ai_groups_kept_of(array('message_id' => 0, 'channel_id' => 0, 'task_id' => 4), array('id' => 3), 'cuma olsun'), 'a task or a note goes on with nothing');
}

// A request no person wrote is never read as a sentence.
function test_ws_ai_request_asks_a_flows_job_keeps_its_own_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
	$groups = ws_assist_reading_groups();

	pg_assert_same(array(), ws_ai_tool_groups_called('Ürünü satıştan çek.', false, array(), $groups), 'its instruction calls nothing new');
	pg_assert_same(array(), array_values(array_intersect(array_keys($groups), array('change', 'task', 'schedule', 'design'))), 'and there is no change group to call');
	pg_assert_false(ws_ai_tools_picked_for(array('assist_job_id' => 4)), 'a job of a flow or of a schedule');
	pg_assert_false(ws_ai_tools_picked_for(array('mcp_server_id' => 2)), 'an MCP server\'s alias');

	$state = array('request' => 'Ürünü satıştan çek.');
	pg_assert_same('', ws_ai_denied_told(array('assist_job_id' => 4), $state, 'Bunun için bir aracım yok.'), 'its answer is not sent back');
}

function test_ws_ai_request_asks_a_denied_tool_is_read()
{
	foreach (array(
		'Bu gönderiye yanıt gönderecek bir değişiklik türü bulamadım. Bu yüzden şu an yanıt taslağı da hazırlayamıyorum.',
		'Mevcut bir yazının alanlarını değiştirme aracım yok.',
		'Bunu yapacak uygun bir araç bulunmuyor.',
		'I have no tool for this.',
		'I don\'t have a tool to move an event.',
		'There is no kind of change for a submission.',
		'I could not find a tool that does it.',
	) as $text) {
		pg_assert_true(ws_ai_denies_tool($text), $text);
	}

	foreach (array(
		'Stokta kiralık araç yok.', 'Bu sipariş bulunamadı.', 'Bu değişikliği aşağıda öneriyorum.', 'There are no tools in stock.', 'The red mug is not in the shop.',
		'Bunu değiştirme yetkiniz yok, bu yüzden bir aracım yok.', 'I have no tool for this: you lack the permission.', 'Not PIN ile kilitli, okuyacak aracım yok.', 'This needs a PIN; I have no tool for it.',
	) as $text) {
		pg_assert_false(ws_ai_denies_tool($text), $text);
	}
}

// Run on the made-up site of the model test, whose tools need no database.
function test_ws_ai_request_asks_a_denied_tool_is_loaded_once()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_jobs.php');
	$row = array('id' => 0);
	$text = 'Bunun için bir değişiklik türü bulamadım.';
	$fresh = array('request' => 'Fiyatı kaç?', 'proposals' => array('tasks' => array(), 'changes' => array()), 'messages' => array(array('role' => 'assistant', 'tool_calls' => array(array('function' => array('name' => 'read_record'))))));
	ws_ai_test_site(array(), true);

	try {
		$state = $fresh;
		$told = ws_ai_denied_told($row, $state, $text);
		pg_assert_contains('propose_change is loaded now', $told);
		pg_assert_true(in_array('change', $state['tools_loaded'], true), 'the group is loaded for the next step');
		pg_assert_same('', ws_ai_denied_told($row, $state, $text), 'once a request');

		$state = $fresh;
		pg_assert_same('', ws_ai_denied_told($row, $state, 'Fiyatı 20 lira.'), 'an answer that denies nothing');
		pg_assert_same($fresh, $state, 'leaves the request as it was');

		$state = array('proposals' => array('changes' => array(array('id' => 1)))) + $fresh;
		pg_assert_same('', ws_ai_denied_told($row, $state, $text), 'a proposal stands');

		$state = $fresh;
		$state['messages'][] = array('role' => 'assistant', 'tool_calls' => array(array('function' => array('name' => 'draw_canvas'))));
		pg_assert_same('', ws_ai_denied_told($row, $state, $text), 'a card was made');

		$state = array('request' => 'Bunu cumaya al') + $fresh;
		pg_assert_same('', ws_ai_denied_told($row, $state, $text), 'nothing is left to load: the answer goes');
	} finally {
		ws_ai_test_site(array(), false);
	}

	$finish = pg_test_function_source('ws_ai_finish_answer');
	pg_assert_contains("(\$denied = ws_ai_denied_told(\$row, \$state, \$text)) !== ''", $finish, 'asked before an answer is written');
	pg_assert_contains('ws_ai_denied_told($row, $state, $reason)', pg_test_function_source('ws_ai_step'), 'and before a request is given up');
	pg_assert_contains('no kind of change', ws_ai_load_tools_tool(array('change' => array('propose_change')))['function']['description'], 'load_tools forbids it from the start');
}
