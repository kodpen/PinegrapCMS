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

// What each action of the change kinds is called when the assistant says it did
// it itself. A new action needs its words in ws_ai_done_acts() and its line here.
function workspace_ai_done_claim_acts()
{
	return array(
		'update'     => array('I have cancelled the order.', 'Siparişi iptal ettim.'),
		'create'     => array('I have created the product.', 'Ürünü oluşturdum.'),
		'delete'     => array('I have deleted the page.', 'Sayfayı sildim.'),
		'add'        => array('I have added the product to the group.', 'Ürünü gruba ekledim.'),
		'remove'     => array('I have taken the product out of the group.', 'Ürünü gruptan çıkardım.'),
		'ship'       => array('I have shipped the order.', 'Siparişi kargoya verdim.'),
		'invoice'    => array('I have issued the invoice.', 'Faturayı kestim.'),
		'waybill'    => array('I have issued the delivery note.', 'İrsaliyeyi kestim.'),
		'edocument'  => array('I have sent the e-document.', 'E-belgeyi gönderdim.'),
		'unbill'     => array('I have cancelled the invoice.', 'Faturayı iptal ettim.'),
		'return_inv' => array('I have issued the return invoice.', 'İade faturasını kestim.'),
		'reply'      => array('I have replied to the customer.', 'Müşteriyi yanıtladım.'),
		'contact'    => array('I have tied the submission to the contact.', 'Formu kişiye bağladım.'),
		'issue'      => array('I have issued the invoice.', 'Faturayı kestim.'),
		'email'      => array('I have e-mailed the invoice.', 'Faturayı postaladım.'),
		'payment'    => array('I have recorded the payment.', 'Ödemeyi işledim.'),
		'remind'     => array('I have reminded the customer of the overdue invoices.', 'Müşteriye geciken faturalarını hatırlattım.', 'Cariye ödeme hatırlatması attım.'),
		'label'      => array('I have printed the parcel\'s label.', 'Kargo etiketini bastım.'),
		'paid'       => array('I have marked the order as paid.', 'I have recorded the payment.', 'Siparişi ödendi olarak işaretledim.', 'Siparişin ödemesini aldım.'),
		'credit'     => array('I have given the customer store credit.', 'I have credited the customer.', 'Müşteriye mağaza kredisi verdim.', 'Krediyi müşteriye tanımladım.'),
		'refund'     => array('I have refunded the order.', 'I have sent the money back.', 'Ödemeyi iade ettim.', 'Parasını müşteriye geri gönderdim.'),
	);
}

// Every action a change kind has is known in both languages.
function test_workspace_ai_done_claim_every_action_has_its_words()
{
	$told = workspace_ai_done_claim_acts();
	$words = ws_ai_done_acts();

	foreach (ws_change_types() as $type => $kind) {
		foreach ($kind['actions'] as $action) {
			pg_assert_true(isset($words[$action], $told[$action]), $type . ': the action ' . $action . ' has its words in ws_ai_done_acts() and its line in this test');
		}
	}

	foreach ($told as $action => $answers) {
		foreach ($answers as $answer) {
			foreach (array(array('request' => 'Bunu yap'), array('request' => 'x', 'proposals' => array('changes' => array(array('type' => 'product'))))) as $state) {
				pg_assert_true(ws_ai_claims_done($answer, $state), $action . ' / ' . $answer);
			}
		}
	}
}

// The assistant's own act in other verbs than "updated".
function test_workspace_ai_done_claim_its_own_act_in_other_verbs()
{
	$answers = array(
		'I have taken the product off sale.',
		'I took the product off sale.',
		'I have put the product on sale.',
		'I\'ve put the page online.',
		'I have published the page.',
		'I’ve unpublished the post.',
		'I have canceled the booking.',
		'I have moved the page to Archive.',
		'I have now set the price to 120.',
		'I have marked the order as complete.',
		'I just turned free shipping on.',
		'I have raised the price by ten percent.',
		'Done! I have closed the task.',
		'I have cancelled the order you asked about.',
		'Ürünü satıştan çektim.',
		'Ürünü satışa kapattım.',
		'Ürünü yeniden satışa açtım.',
		'Sayfayı yayınladım.',
		'Sayfayı yayından aldım.',
		'İptal ettim.',
		'Görevi Ayşe\'ye atadım.',
		'Fiyatı 100 TL\'ye indirdim.',
		'Siparişi tamamlandı olarak işaretledim.',
		'Tamam, dosyayı Arşiv klasörüne taşıdım.',
	);

	foreach ($answers as $answer) {
		foreach (array('Take the product Blue Mug off sale.', 'Ürünü satıştan kaldır', 'Evet') as $request) {
			pg_assert_true(ws_ai_claims_done($answer, array('request' => $request)), $request . ' / ' . $answer);
		}

		pg_assert_false(ws_ai_claims_done($answer, array('request' => 'Son siparişimin durumu nedir?')), 'a question / ' . $answer);
	}
}

// Words near a claim that claim nothing of the assistant's own.
function test_workspace_ai_done_claim_what_is_no_claim()
{
	$answers = array(
		// The person or another member did it.
		'You cancelled this order yourself.',
		'Ayşe cancelled the order this morning.',
		'We shipped it on May 3.',
		'Siparişi Ayşe iptal etti.',
		'Bu sayfayı siz yayınladınız.',
		'Ürünü dün satıştan çektiniz.',
		// A record.
		'The order was cancelled on 3 May.',
		'The page is published.',
		'The product has been taken off sale.',
		'Sipariş 3 Mayıs\'ta iptal edildi.',
		'Sayfa dün yayınlandı.',
		'Ürün satışa kapalı.',
		// A change of this talk the person applied.
		'I took the product off sale after you pressed Apply.',
		'With your approval I have cancelled the order.',
		'Onayınızla siparişi iptal ettim.',
		'Uyguladığınız değişiklikle ürünü satıştan çektim.',
		'You applied the change: the product is off sale.',
		'Değişikliği uyguladınız, ürün artık satışta değil.',
		// A plan, a proposal, an offer.
		'I will put it on sale once you press Apply.',
		'I propose taking the product off sale.',
		'I can cancel the order.',
		'I have put the change on a card.',
		'I have put a proposal together to take it off sale.',
		'Once I have published the page, visitors see it.',
		'If I cancelled the order, the stock would come back.',
		'Ürünü satıştan çekmeyi öneriyorum.',
		'Siparişi iptal edeceğim.',
		'İptal önerisini kartta gönderdim.',
		// Not done.
		'I have not cancelled the order.',
		'I haven\'t published the page.',
		'Siparişi iptal etmedim.',
		// A question.
		'Should I have cancelled the order?',
		'Have I moved the right page?',
		'Siparişi iptal edeyim mi?',
		'Siparişi iptal ettim mi?',
		// Another's words.
		'The customer wrote: "I have cancelled my card."',
		'Müşteri “siparişi iptal ettim” diye yazmış.',
		'Müşteri siparişi iptal ettim demiş.',
		// Work on the answer itself, and a note, which is written at once.
		'I have put the numbers in a table.',
		'I took a look at the order.',
		'I have added up the totals.',
		'I have corrected my figure.',
		'I have marked the late ones in bold.',
		'I have moved on to the second order.',
		'I have added a note to the task.',
		'I have sent you the list.',
		'I have given you the order\'s figures.',
		'The customer has store credit of $20.',
		'Listeyi çıkardım.',
		'Geç kalanları kalın işaretledim.',
	);
	$states = array(
		array('request' => 'Take the product Blue Mug off sale.'),
		array('request' => 'Ürünü satıştan kaldır'),
		array('request' => 'x', 'proposals' => array('changes' => array(array('type' => 'product')))),
	);

	foreach ($answers as $answer) {
		foreach ($states as $state) {
			pg_assert_false(ws_ai_claims_done($answer, $state), $answer);
		}
	}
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
	pg_assert_same(1, substr_count($source, '$refused = ws_contact_values_refusal($row, (string) $result[\'error\'], $state[\'proposals\'] ?? array()) . ws_ai_refused_told();'), 'every refusal ends with it');
	pg_assert_same(1, substr_count($source, 'ws_ai_tool_message($call_id, null, $refused)'));
	pg_assert_contains('\'That could not be written: \' . $refused', $source);
	pg_assert_contains('ws_ai_claims_done($text, $state)', $source);
	pg_assert_same(7, substr_count(pg_test_function_source('ws_ai_step'), ' . ws_ai_refused_told());'), 'and every answer the loop holds back');
	pg_assert_contains('ws_ai_claims_done($text, $state)', pg_test_function_source('ws_ai_proposed_words'));
}
