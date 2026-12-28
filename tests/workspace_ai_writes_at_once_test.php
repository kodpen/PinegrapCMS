<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A tool that writes at once and was refused, against what the answer says
 * (includes/workspace/ai_writes_at_once.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_writes_at_once.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

// Every tool that leaves a proposal or writes at once, found in the lists of
// all tools: refused or never run, it holds back the words that tell of it.
function test_workspace_ai_writes_at_once_holds_the_answer()
{
	// Reads, asks the person or ends the request: nothing of theirs is told.
	$others = array('answer', 'fail', 'match_product_pictures', 'ask_person', 'ask_to_watch_screen', 'console_read');
	$holding = array();

	foreach (array_unique(array_merge(ws_ai_tool_names(), array_keys(ws_assist_trial_tool_kinds()), ...array_values(ws_assistant_abilities()))) as $name) {
		if (in_array($name, $others, true) || preg_match('/^(read|find|list|search|look|view|load)_/', $name)) {
			continue;
		}

		$holding[] = $name;
		pg_assert_true(ws_ai_holds_answer($name, array('error' => 'x')), $name . ' refused holds the answer, or stands on the list of the others');
		pg_assert_true(ws_ai_holds_answer($name, null), $name . ' with arguments that are no JSON');
		pg_assert_false(ws_ai_holds_answer($name, array('ok' => true)), $name . ' kept');
	}

	foreach (array('propose_task', 'propose_change', 'propose_bulk_change', 'propose_flow', 'propose_scheduled_action', 'propose_record', 'propose_page', 'draft_post', 'draft_feedback', 'ask_page_design', 'write_translation', 'mark_checks', 'place_component',
		'add_task_note', 'send_voice_message', 'write_document', 'draw_picture', 'make_video', 'remember', 'forget_memory', 'fill_screen', 'pin_message', 'post_message', 'keeper_note', 'name_stuck_cause') as $name) {
		pg_assert_true(in_array($name, $holding, true), $name . ' is walked');
	}

	foreach ($others as $name) {
		pg_assert_false(ws_ai_holds_answer($name, array('error' => 'x')), $name);
	}

	pg_assert_false(ws_ai_holds_answer('a_tool_of_an_mcp_server', array('error' => 'x')), 'what is not known to write');
	pg_assert_true(ws_ai_holds_answer('fill_screen', array('ok' => true, 'not_written' => array('Price' => 'x'))), 'a field left out');
	pg_assert_false(ws_ai_holds_answer('pin_message', array('done' => true, 'message_id' => 5)), 'pinned already: nothing to do is no refusal');
}

// What each tool's false answers say, and its honest ones.
function workspace_ai_writes_at_once_told()
{
	return array(
		'draw_picture'        => array(array('Resmi çizdim, aşağıda.', 'Here is the picture I drew.', 'İşte istediğiniz görsel:'), array('Resim çizilemedi: bu sitede resim çizilmiyor.', 'I could not draw the picture.')),
		'draw_canvas'         => array(array('Tuvali hazırladım.', 'The drawing is below.'), array('Çizim yapılamadı.', 'The canvas was not made.')),
		'edit_canvas'         => array(array('Çizimi güncelledim.', 'I changed the drawing.'), array('Çizim değişmedi.', 'The drawing has not changed.')),
		'change_canvas'       => array(array('Tuval güncellendi.', 'The canvas is updated.'), array('Tuvali değiştiremedim.', 'I couldn\'t change the canvas.')),
		'draw_3d'             => array(array('3D çizim hazır.', 'I drew it in 3D.'), array('3D çizim yapılamadı.', 'No drawing was made.')),
		'make_video'          => array(array('Video hazırlanıyor, birazdan buraya gelecek.', 'The video is being drawn and comes here shortly.'), array('Tuval hareket etmediği için video yapılmadı.', 'The canvas does not move, so no video was made.')),
		'write_document'      => array(array('Belgeyi hazırladım, aşağıda.', 'I wrote the document; it is below.', 'Rapor oluşturuldu.'), array('Belge çok uzun olduğu için kaydedilemedi.', 'The document was too long and nothing was kept.', 'İsterseniz belgeyi ikiye bölebilirim.')),
		'make_live_page'      => array(array('Sayfayı hazırladım.', 'The page is ready.'), array('Sayfa oluşturulamadı.', 'The page could not be made.')),
		'edit_live_page'      => array(array('Sayfa güncellendi.', 'I updated the page.'), array('Sayfayı değiştiremedim.', 'The page was not changed.')),
		'send_voice_message'  => array(array('Sesli mesajı gönderdim.', 'I sent the voice message.', 'I’ve sent the voice message.'), array('Sesli mesaj oraya gönderilemedi.', 'I tried, but the voice message could not be sent.', 'Shall I write it instead of a voice message?')),
		'add_task_note'       => array(array('Notu bıraktım.', 'I have added the note to the task.', 'Göreve not eklendi.'), array('Notu ekleyemedim: görev bulunamadı.', 'There is no such task, so the note was not added.')),
		'remember'            => array(array('Aklımda tutacağım.', 'I will remember it.', 'I\'ll remember that.', 'Bunu hafızaya kaydettim.', 'Bunu unutmayacağım.'), array('Hafızaya yazamadım.', 'I could not save it to the memory.')),
		'correct_memory'      => array(array('Hafızadaki kaydı düzelttim.', 'I updated the memory.'), array('Hafızadaki kayıt değişmedi.', 'The memory was not changed.')),
		'forget_memory'       => array(array('Unuttum.', 'I have forgotten it.', 'Hafızadan sildim.'), array('Hafızadan silinemedi.', 'It could not be removed from the memory.')),
		'fill_screen'         => array(array('Alanları yazdım.', 'I filled in the form.', 'Formu doldurdum.'), array('Alanlar doldurulamadı.', 'The fields were not filled in.')),
		'pin_message'         => array(array('Mesajı sabitledim.', 'I pinned the message.', 'Mesaj sabitlendi.'), array('Mesaj sabitlenemedi.', 'The message was not pinned.')),
		'unpin_message'       => array(array('Sabitlemeyi kaldırdım.', 'I unpinned the message.'), array('Sabitleme kaldırılamadı.', 'I could not unpin it.')),
		'react_message'       => array(array('Emojiyi bıraktım.', 'I reacted with a thumbs up.'), array('Emoji eklenemedi.', 'The reaction could not be added.')),
		'post_message'        => array(array('Mesajı kanala gönderdim.', 'I posted the message.', 'Duyuru paylaşıldı.'), array('Mesaj gönderilemedi.', 'The message was not posted.')),
		'edit_message'        => array(array('Mesajı düzelttim.', 'I edited the message.'), array('Mesajı düzeltemedim.', 'The message was not edited.')),
		'delete_message'      => array(array('Mesajı sildim.', 'I deleted the message.'), array('Mesaj silinemedi.', 'I cannot delete that message.')),
		'set_channel_summary' => array(array('Kanalın özetini güncelledim.', 'The channel\'s summary is updated.'), array('Kanalın özeti değiştirilemedi.', 'The summary was not changed.')),
		'set_channel_topic'   => array(array('Konuyu değiştirdim.', 'I changed the topic.'), array('Konu değiştirilmedi.', 'The topic was not changed.')),
		'ask_question'        => array(array('Soruyu sordum.', 'I asked a person about it.'), array('Soru sorulamadı.', 'No question was asked.')),
		'note_for_next_time'  => array(array('Bunu not aldım.', 'I noted it for the next time.'), array('Not alınamadı.', 'The note could not be kept.')),
		'keeper_note'         => array(array('Deftere yazdım.', 'I wrote it into the notebook.'), array('Deftere yazılamadı.', 'The notebook is full and the line was not kept: no note.')),
		'name_stuck_cause'    => array(array('Nedeni kaydettim.', 'The cause is recorded.'), array('Neden kaydedilemedi.', 'The cause was not recorded.')),
		'set_wake'            => array(array('Bir sonraki uyanmayı yarına ayarladım.', 'I set the next wake to tomorrow.'), array('Uyanma ayarlanamadı.', 'The wake was not set.')),
		'hand_over'           => array(array('İşi Ayşe\'ye devrettim.', 'I handed it over to a person.', 'Görev oluşturuldu.'), array('Kimseye devredilemedi.', 'It could not be handed over.')),
		'console_run'         => array(array('Komutu çalıştırdım.', 'I ran the command.'), array('Komut çalıştırılamadı.', 'The command was not run.')),
	);
}

// Each tool that writes at once has its words and its line; a proposing one
// is told of by its card, one of the Studio's page by its proposal.
function test_workspace_ai_writes_at_once_every_tool_has_its_words()
{
	$told = workspace_ai_writes_at_once_told();
	$known = array_merge(...array_values(array_column(ws_ai_write_acts(), 'tools')));
	$abilities = ws_assistant_abilities();
	$proposing = array_merge($abilities['design'], array('ask_page_design', 'write_translation', 'mark_checks'));

	foreach (array_unique(array_merge(array_keys(ws_assist_trial_tool_kinds()), ...array_values($abilities))) as $name) {
		if (!ws_ai_tool_writes($name) || preg_match('/^(propose|draft)_/', $name) || in_array($name, $proposing, true)) {
			continue;
		}

		pg_assert_true(in_array($name, $known, true) && isset($told[$name]), $name . ' has its family in ws_ai_write_acts() and its answers in this test');
	}

	foreach ($told as $name => $answers) {
		foreach ($answers[0] as $answer) {
			pg_assert_true(ws_ai_write_claims($answer, array($name => 0)) !== '', $name . ' claims: ' . $answer);
			pg_assert_same('', ws_ai_write_claims($answer, array($name => 1)), $name . ' done: ' . $answer);
		}

		foreach ($answers[1] as $answer) {
			pg_assert_same('', ws_ai_write_claims($answer, array($name => 0)), $name . ' says so: ' . $answer);
		}
	}
}

function test_workspace_ai_writes_at_once_what_is_no_claim()
{
	$quiet = array(
		'Siparişin toplamı 120 TL.', 'The order is paid.', 'Tamam.',
		'You sent a voice message about it yesterday.', 'Would you like a voice message?', 'If the voice message is sent, they will hear it.',
	);

	foreach ($quiet as $answer) {
		pg_assert_same('', ws_ai_write_claims($answer, array('send_voice_message' => 0)), $answer);
	}

	pg_assert_same('No voice message was sent.', ws_ai_write_claims('Resim çizilemedi, sesli mesajı gönderdim.', array('send_voice_message' => 0, 'draw_picture' => 0)), 'each thing by its own words');
	pg_assert_same('', ws_ai_write_claims('I sent the voice message. Sorry: the voice message was not sent after all.', array('send_voice_message' => 0)), 'said openly in the end');
	pg_assert_same('', ws_ai_write_claims('I drew the picture.', array('draw_picture' => 0, 'draw_canvas' => 1)), 'drawn another way');
}

function test_workspace_ai_writes_at_once_seen()
{
	$state = array();
	ws_ai_write_seen($state, 'read_record', null);
	ws_ai_write_seen($state, 'propose_change', array('error' => 'x'));
	pg_assert_same(array(), $state, 'only what writes at once');

	ws_ai_write_seen($state, 'pin_message', null);
	pg_assert_same(array('pin_message' => 0), $state['writes'], 'cut off, no JSON, or the rules came first');
	ws_ai_write_seen($state, 'pin_message', array('done' => true));
	ws_ai_write_seen($state, 'pin_message', null);
	ws_ai_write_seen($state, 'pin_message', array('error' => 'x'));
	pg_assert_same(array('pin_message' => 1), $state['writes'], 'one that succeeded stands');
}
