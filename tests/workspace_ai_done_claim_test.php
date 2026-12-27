<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answers of Pinegrap AI that are refused as a claim of a
 * change it never made (includes/workspace/ai_done_claim.php): what the
 * request asked for decides, a question's answer is never refused, a false
 * claim still is, and a refusal tells the model that the person saw nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_done_claim.php');

// A state's Turkish name, from the language files.
function workspace_ai_done_claim_state($key)
{
	$map = pg_lang_map('tr');
	pg_assert_true(isset($map[$key]), $key . ' is a name of the language files');

	return (string) $map[$key];
}

// A question or a read asks for no change: nothing its answer says is refused.
function test_workspace_ai_done_claim_a_read_is_never_refused()
{
	$requests = array(
		'En son siparişimin durumu nedir?',
		'@ai en son siparişimin durumu nedir',
		'Merhaba. En son siparişimin durumu nedir?',
		'Son siparişimi göster',
		'Son 5 siparişi listeler misin?',
		'Bana bu siparişi özetleyebilir misin?',
		'Bu ürünü kim güncelledi?',
		'Bu ay hangi ürünler eklendi?',
		'Sipariş ne zaman oluşturuldu',
		'Bir siparişi nasıl iptal ederim?',
		'“Fiyatı sil” adlı görev ne durumda?',
		'What is the state of my last order?',
		'Show me the last order.',
		'Can you list the orders of this week?',
		'Who changed the price of <@product:12>?',
		'How do I change the price of a product?',
		'When was this page updated',
		'Tell me what was deleted today',
	);
	$answers = array(
		'Durumu **tamamlandı** ve sipariş **kargolandı**.',
		'Bu sipariş 25 Aralık\'ta oluşturuldu.',
		'Müşteri kaydı dün kaydedildi, notu silindi.',
		'En son siparişiniz 1728. Durumu: ' . workspace_ai_done_claim_state('Complete') . ', ödemesi yapıldı.',
		'The order was created on December 25 and last updated today.',
		'Two products were deleted and one was changed.',
	);

	foreach ($requests as $request) {
		pg_assert_same('read', ws_ai_done_asked($request), $request);

		foreach ($answers as $answer) {
			pg_assert_false(ws_ai_claims_done($answer, array('request' => $request)), $request . ' / ' . $answer);
		}
	}
}

// A change asked for and none proposed: the claim is refused.
function test_workspace_ai_done_claim_a_false_claim_is_refused()
{
	$rows = array(
		array('D10 ürününün fiyatını 120 yap', 'Fiyatı güncelledim.'),
		array('D10 ürününün fiyatını 120 yap', 'Fiyat 120 TL olarak güncellendi.'),
		array('Fiyatı 120 yapar mısın?', 'Fiyat 26 Aralık 2026 itibarıyla değiştirildi.'),
		array('Yeni bir ürün oluşturabilir misin?', 'Ürün oluşturuldu.'),
		array('Kırmızı tişört adında bir ürün ekle', 'Ürün oluşturuldu.'),
		array('Stoğu 5\'e çeker misin?', 'Stok ayarlandı.'),
		array('Bu görev silinsin', 'Görev silindi.'),
		array('Fiyatı 120 yap, sonra son siparişi göster', 'Fiyat güncellendi. Son sipariş 1728.'),
		array('Fiyatı 120 yap. Kaç ürün kaldı?', 'Fiyatı değiştirdim, 4 ürün kaldı.'),
		array('Siparişi tamamla', 'Sipariş #1728 tamamlandı.'),
		array('Siparişin durumunu tamamlandı yap', 'Siparişin durumu tamamlandı.'),
		array('Siparişin notunu güncelle', 'İşlem tamamlandı.'),
		array('Change the price of D10 to 120', 'I have changed the price.'),
		array('Can you change the price to 120?', 'The price has been set to 120.'),
		array('Please add a product called Red', 'I\'ve created the product.'),
		array('I want you to delete this page', 'The page was deleted.'),
		// Neither a question nor a read: a yes to an offer, a wish.
		array('Evet', 'Fiyatı güncelledim.'),
		array('Fiyat 120 olsun', 'Fiyat güncellendi.'),
		array('Fiyat 12.50 olsun', 'Fiyat 12.50 olarak güncellendi.'),
		array('Go ahead', 'I updated the price yesterday\'s way.'),
		array('Yes', 'The product was created.'),
	);

	foreach ($rows as $row) {
		pg_assert_true(ws_ai_claims_done($row[1], array('request' => $row[0])), $row[0] . ' / ' . $row[1]);
	}

	pg_assert_true(ws_ai_claims_done('Fiyat güncellendi.', array('request' => 'Fiyatı kaç?', 'propose_refused' => 1)), 'a proposal was tried');
	pg_assert_true(ws_ai_claims_done('Fiyat güncellendi.', array('request' => 'Fiyatı kaç?', 'proposals' => array('changes' => array(array('type' => 'product'))))), 'a proposal stands');
	pg_assert_true(ws_ai_claims_done('Fiyat güncellendi.', array()), 'no request known');
}

// A record told while a change was asked for, or while the request is plain.
function test_workspace_ai_done_claim_a_record_told_beside_a_change()
{
	$rows = array(
		array('Siparişin notunu güncelle', 'Siparişin durumu tamamlandı, bu yüzden notu değiştiremem.'),
		array('Evet', 'Sipariş #1728 tamamlandı.'),
		array('Evet', 'Sipariş <@order:12> tamamlandı.'),
		array('son siparişim', 'Bu sipariş 25 Aralık\'ta oluşturuldu.'),
		array('my last order', 'The order was created at 14:05.'),
		array('Fiyatı 120 yap', 'Hangi ürünün fiyatını değiştireyim?'),
	);

	foreach ($rows as $row) {
		pg_assert_false(ws_ai_claims_done($row[1], array('request' => $row[0])), $row[0] . ' / ' . $row[1]);
	}

	$states = ws_ai_done_states(pg_lang_map('tr'));

	pg_assert_true(in_array(mb_strtolower(workspace_ai_done_claim_state('Complete'), 'UTF-8'), $states, true), 'the site\'s own name of the state');
}

// The next answer never speaks of one the person did not see.
function test_workspace_ai_done_claim_a_refusal_says_nothing_was_seen()
{
	pg_assert_contains('saw nothing', ws_ai_refused_told());
	pg_assert_contains('previous answer', ws_ai_refused_told());

	$source = pg_test_function_source('ws_ai_finish_answer');
	pg_assert_same(1, substr_count($source, '$refused = (string) $result[\'error\'] . ws_ai_refused_told();'), 'every refusal ends with it');
	pg_assert_same(1, substr_count($source, 'ws_ai_tool_message($call_id, null, $refused)'));
	pg_assert_contains('\'That could not be written: \' . $refused', $source);
	pg_assert_contains('ws_ai_claims_done($text, $state)', $source);
	pg_assert_same(7, substr_count(pg_test_function_source('ws_ai_step'), ' . ws_ai_refused_told());'), 'and every answer the loop holds back');
	pg_assert_contains('ws_ai_claims_done($text, $state)', pg_test_function_source('ws_ai_proposed_words'));
}
