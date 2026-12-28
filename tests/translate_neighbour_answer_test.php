<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an answer that is really the translation of the text beside the
 * one asked for (includes/translate/engines.php, engine_ai.php, context.php):
 * what is sent keeps the neighbours apart from the text, such an answer is
 * asked for once more with the bare text, and one that stays so is told as
 * doubtful. No model is asked: a stand-in answers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/context.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');

const TRANSLATE_NEIGHBOUR_ANSWER = 'Evet. Düzenleyicinin araç çubuğundan sayfa ekleyin, paletten oluşturun ve yayınlayın; kendi adresini alır.';
const TRANSLATE_NEIGHBOUR_ANSWER_EN = 'Yes. Add a page from the editor\'s toolbar, create it from the palette and publish it; it gets its own address.';

// A package item. Each neighbour: array(string id, source, stored translation).
function translate_neighbour_item($id, $text, $after = null, $before = null, $format = 'text')
{
	$beside = array();

	foreach (array('before' => $before, 'after' => $after) as $side => $given) {
		if ($given) {
			$beside[$side] = array('string_id' => $given[0], 'text' => $given[1], 'translation' => isset($given[2]) ? $given[2] : '');
		}
	}

	return array(
		'string_id' => $id, 'hash' => sha1($text), 'format' => $format, 'kind' => 'text', 'text' => $text,
		'where'     => array('owner' => 'Ana sayfa (/home)', 'owner_type' => 'page', 'field' => 'heading', 'before' => $before ? $before[1] : '', 'after' => $after ? $after[1] : ''),
		'previous'  => null, 'glossary' => array(), 'beside' => $beside,
	);
}

// A stand-in for the model: gives the listed answers one call after another
// and keeps what it was sent.
function translate_neighbour_model($answers, &$sent)
{
	$sent = array();

	return function ($messages, $options) use ($answers, &$sent) {
		$sent[] = $messages;
		$answer = isset($answers[count($sent) - 1]) ? $answers[count($sent) - 1] : null;

		return ($answer === null)
			? array('ok' => false, 'text' => '', 'error' => 'down', 'cut' => false)
			: array('ok' => true, 'text' => is_string($answer) ? $answer : json_encode($answer), 'error' => '', 'cut' => false);
	};
}

// The pairs of issue #22581: source, its neighbour, the neighbour's
// translation, its own.
function translate_neighbour_pairs()
{
	return array(
		'question'  => array('Kendi sayfalarımı ekleyebilir miyim?', TRANSLATE_NEIGHBOUR_ANSWER, TRANSLATE_NEIGHBOUR_ANSWER_EN, 'Can I add my own pages?'),
		'name'      => array('Mert Aydın', 'Mağaza Sahibi ve Baş Tamirci', 'Shop Owner and Head Mechanic', 'Mert Aydın'),
		'reach'     => array('Uzanım', 'Uzanım: gidonun ne kadar ileride durduğu; uzun gövdeli sürücüler daha büyük bir değer ister.', 'Reach: how far forward the handlebar sits; riders with a long torso want a larger value.', 'Reach'),
		'seat tube' => array('Sele borusu', 'Sele borusu: orta göbeğin merkezinden borunun üst ucuna kadar olan uzunluk.', 'Seat tube: from the center of the bottom bracket to the top end of the tube.', 'Seat tube'),
		'product'   => array('Konser Bileti', 'Üzgünüz, bu ürün şu anda mevcut değil.', 'Sorry, this product is currently unavailable.', 'Concert Ticket'),
	);
}

function test_translate_neighbour_answer_seen()
{
	foreach (translate_neighbour_pairs() as $name => $pair) {
		foreach (array('', $pair[2]) as $stored) {
			$state = ($stored === '') ? ', neighbour not translated' : ', neighbour translated';
			$after = translate_neighbour_item(1, $pair[0], array(2, $pair[1], $stored));
			$before = translate_neighbour_item(1, $pair[0], null, array(2, $pair[1], $stored));

			pg_assert_true(pg_tr_answer_is_beside($after, $pair[2]), $name . ', the text after' . $state);
			pg_assert_true(pg_tr_answer_is_beside($before, $pair[2]), $name . ', the text before' . $state);
			pg_assert_false(pg_tr_answer_is_beside($after, $pair[3]), $name . ', its own translation' . $state);
		}
	}
}

// The other way round: a paragraph that gets its heading's translation.
function test_translate_neighbour_answer_seen_when_the_neighbour_is_short()
{
	$item = translate_neighbour_item(2, TRANSLATE_NEIGHBOUR_ANSWER, null, array(1, 'Kendi sayfalarımı ekleyebilir miyim?'));

	pg_assert_true(pg_tr_answer_is_beside($item, 'Can I add my own pages?'), 'the heading, not translated yet');
	pg_assert_false(pg_tr_answer_is_beside($item, TRANSLATE_NEIGHBOUR_ANSWER_EN), 'its own');
}

// Two long texts of about one length: only the same words tell.
function test_translate_neighbour_answer_seen_by_the_same_words()
{
	$own = 'Siparişiniz aynı gün hazırlanır ve kargoya verilir.';
	$beside = 'Beğenmediğiniz ürünü otuz gün içinde geri gönderin.';
	$words = 'Send back a product you do not like within thirty days.';

	pg_assert_true(pg_tr_answer_is_beside(translate_neighbour_item(1, $own, array(2, $beside, $words)), $words), 'the same words');
	pg_assert_true(pg_tr_answer_is_beside(translate_neighbour_item(1, $own, array(2, $beside, $words)), 'Send back any product you do not like within thirty days'), 'nearly the same');
	pg_assert_true(pg_tr_answer_is_beside(translate_neighbour_item(1, $own, array(2, $beside)), $words, array(2 => $words)), 'the neighbour answered in the same batch');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, $own, array(2, $beside, $words)), 'Your order is prepared and shipped the same day.'), 'its own');

	// The neighbour holds this text's translation by mistake: this one is
	// not the doubtful one.
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(2, $beside, null, array(1, 'Hızlı kargo', $words)), $words), 'the short neighbour is the wrong one');
}

function test_translate_neighbour_answer_rightly_alike()
{
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, 'Adınız', array(2, 'Gönderen adınız', 'Your name')), 'Your name'), 'two short labels, one translation');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(2, 'Gönderen adınız', null, array(1, 'Adınız', 'Your name')), 'Your name'), 'the longer of the two');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, 'Blog', array(2, 'Blog yazılarımız ve haberler', 'Our blog posts and news')), 'Blog'), 'a word that stays the same');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, 'Siparişiniz aynı gün kargoya verilir', array(2, 'Siparişiniz aynı gün kargoya verilir.', 'Your order ships the same day.')), 'Your order ships the same day'), 'the source repeats its neighbour');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, 'KVKK', array(2, 'Aydınlatma metnini okudum.')), 'Data Protection Law of Turkey'), 'an abbreviation written out');
	pg_assert_true(pg_tr_answer_is_beside(translate_neighbour_item(1, 'Uzanım', array(2, 'Gidonun, oturan sürücüden ne kadar ileride durduğu.')), 'ระยะที่แฮนด์อยู่ห่างออกไปข้างหน้าจากผู้ขับขี่ที่นั่งอยู่'), 'Thai writes its words together');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, 'Kendi sayfalarımı ekleyebilir miyim?', array(2, 'Evet, eklersiniz.')), '我可以添加自己的页面吗？'), 'Chinese is shorter');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, 'Kendi sayfalarımı ekleyebilir miyim?', array(2, 'Evet, eklersiniz.')), '自分のページを追加できますか？'), 'Japanese is shorter');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, '可以添加自己的页面吗？', array(2, '可以。从编辑器的工具栏添加页面，然后发布。')), 'Can I add my own pages to the site?'), 'longer than its Chinese source');
	pg_assert_false(pg_tr_answer_is_beside(translate_neighbour_item(1, 'Konser Bileti'), 'Sorry, this product is currently unavailable.'), 'nothing stands beside it');
}

function test_translate_neighbour_answer_with_markup()
{
	$own = '<a href="/iade">İade koşulları</a>';
	$beside = 'Beğenmediğiniz ürünü otuz gün içinde <b>ücretsiz</b> geri gönderin.';
	$item = translate_neighbour_item(1, $own, array(2, strip_tags($beside), 'Send back a product you do not like within thirty days <b>free of charge</b>.'), null, 'inline');

	pg_assert_true(pg_tr_answer_is_beside($item, '<a href="/iade">Send back a product you do not like within thirty days free of charge.</a>'), 'its words inside this text\'s link');
	pg_assert_false(pg_tr_answer_is_beside($item, '<a href="/iade">Return conditions</a>'), 'its own');
}

// What is sent: the text is the last thing in its item, the neighbours stand
// apart, named as context, and a long one is cut.
function test_translate_neighbour_answer_payload()
{
	$item = translate_neighbour_item(7, 'Konser Bileti', array(8, str_repeat('Uzun bir açıklama cümlesi. ', 20)), array(6, 'Etkinlikler'));
	$entry = pg_tr_ai_entry($item);

	pg_assert_same(array('id', 'context', 'format', 'text'), array_keys($entry), 'the text comes last');
	pg_assert_same('Konser Bileti', $entry['text'], 'whole');
	pg_assert_same('Etkinlikler', $entry['context']['text_before'], 'a short neighbour');
	pg_assert_true(mb_strlen($entry['context']['text_after']) <= PG_TR_BESIDE_CHARS + 1, 'a long neighbour is cut');
	pg_assert_same('…', mb_substr($entry['context']['text_after'], -1), 'and says so');
	pg_assert_false(strpos(json_encode($entry), 'beside') !== false, 'the stored translations are not sent');
	pg_assert_same(array('id' => '7', 'format' => 'text', 'text' => 'Konser Bileti'), pg_tr_ai_entry($item, true), 'the bare text');

	foreach (array('batch', 'item') as $shape) {
		$text = pg_tr_ai_instructions('tr', 'en', $shape);
		pg_assert_contains('"text_before" and "text_after"', $text, $shape . ': names the neighbours');
		pg_assert_contains('never translate them', $text, $shape . ': and what they are not for');
	}
}

// The neighbour's translation first, its own at the second try.
function test_translate_neighbour_answer_asked_once_more()
{
	foreach (translate_neighbour_pairs() as $name => $pair) {
		$items = array(translate_neighbour_item(1, $pair[0], array(2, $pair[1])), translate_neighbour_item(2, $pair[1], null, array(1, $pair[0])));
		$model = translate_neighbour_model(array(array('1' => $pair[2], '2' => $pair[2]), array('1' => $pair[3])), $sent);
		$result = pg_tr_ai_batch('Translate.', $items, array(), $model);

		pg_assert_same(array('1' => $pair[3], '2' => $pair[2]), $result['answers'], $name . ': its own translation');
		pg_assert_same(array(), $result['doubtful'], $name . ': nothing doubtful');
		pg_assert_same(2, count($sent), $name . ': one more call');

		$again = json_decode($sent[1][1]['content'], true);
		pg_assert_same(array(array('id' => '1', 'format' => 'text', 'text' => $pair[0])), $again, $name . ': the bare text alone');
	}
}

// The neighbour's translation twice: kept, told as doubtful, no third call.
function test_translate_neighbour_answer_twice_is_doubtful()
{
	foreach (translate_neighbour_pairs() as $name => $pair) {
		$items = array(translate_neighbour_item(1, $pair[0], array(2, $pair[1])));
		$result = pg_tr_ai_batch('Translate.', $items, array(), translate_neighbour_model(array(array('1' => $pair[2]), array('1' => $pair[2])), $sent));

		pg_assert_same(array('1' => $pair[2]), $result['answers'], $name . ': kept');
		pg_assert_same(array('1' => true), $result['doubtful'], $name . ': doubtful');
		pg_assert_same(2, count($sent), $name . ': two calls at most');
	}
}

// An ordinary batch costs one call; a second call that fails, or answers
// nothing usable, leaves the first answer doubtful.
function test_translate_neighbour_answer_cost_and_failures()
{
	$pair = translate_neighbour_pairs()['product'];
	$items = array(translate_neighbour_item(1, $pair[0], array(2, $pair[1])));

	$result = pg_tr_ai_batch('Translate.', $items, array(), translate_neighbour_model(array(array('1' => $pair[3])), $sent));
	pg_assert_same(1, count($sent), 'ordinary: one call');
	pg_assert_same(array(), $result['doubtful'], 'ordinary: not doubtful');

	$same = pg_tr_ai_batch('Translate.', array(translate_neighbour_item(3, 'Blog')), array(), translate_neighbour_model(array(array('3' => 'Blog')), $sent));
	pg_assert_same(array(1, array()), array(count($sent), $same['doubtful']), 'the source given back is not asked again');

	foreach (array('no connection' => null, 'no JSON' => 'Sorry?', 'empty' => array('1' => ' ')) as $name => $second) {
		$result = pg_tr_ai_batch('Translate.', $items, array(), translate_neighbour_model(array(array('1' => $pair[2]), $second), $sent));
		pg_assert_same(array(true, array('1' => $pair[2]), array('1' => true)), array($result['ok'], $result['answers'], $result['doubtful']), $name);
	}

	// No JSON at first: the second call was the bare one already.
	$result = pg_tr_ai_batch('Translate.', $items, array(), translate_neighbour_model(array('Sorry?', array('1' => $pair[2]), array('1' => $pair[3])), $sent));
	pg_assert_same(array(2, array('1' => true)), array(count($sent), $result['doubtful']), 'never a third call');

	// Nothing beside it, five times as long as its source: asked again too.
	$long = translate_neighbour_item(1, 'Uzanım');
	$result = pg_tr_ai_batch('Translate.', array($long), array(), translate_neighbour_model(array(array('1' => translate_neighbour_pairs()['reach'][2]), array('1' => 'Reach')), $sent));
	pg_assert_same(array(array('1' => 'Reach'), array()), array($result['answers'], $result['doubtful']), 'out of proportion');
}
