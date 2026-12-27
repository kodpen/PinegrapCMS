<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a request is judged by: the person's words, without the
 * line the Assistant column writes behind them (ws_talk_person_words()). The
 * tools given, whether a task is asked for and whether it only asks are the
 * same on every screen; a report screen calls for its report by a rule of
 * its own (ws_talk_screen_groups()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/voice_talk.php');

function request_person_words_test_lines()
{
	return array(
		' (Siparişleri Görüntüle · Dönem: 30 Haziran 2019 – 27 Aralık 2026 · Sipariş Türü: Yerel · Hızlı filtreler: Gönderilecek)',
		' (Siparişleri Görüntüle · Dönem: Bu ay)',
		' (Tüm Teklifler · Durum: Etkin)',
		' (View Orders · Period: This month · Quick filters: To be shipped)',
		' (Görevler · Durum: Açık)',
	);
}

function test_request_person_words_tools_and_kind()
{
	$work = ws_ai_tool_groups()['change']['words'];
	$requests = array(
		'thanks'                             => array(array(), true, false),
		'Bugün hangi siparişler geldi?'      => array(array('site'), true, false),
		'How many products are out of stock?' => array(array('module', 'report', 'site'), true, false),
		'Move the event to Friday'           => array(array('change', 'module'), false, false),
		'Son blog yazımı sil.'               => array(array('change', 'visitor_page', 'post', 'document'), false, false),
		'Ayşe için bir görev aç'             => array(array('change', 'task'), false, true),
	);

	foreach ($requests as $words => $expected) {
		foreach (array_merge(array(''), request_person_words_test_lines()) as $line) {
			pg_assert_same($expected[0], ws_ai_tool_groups_called($words . $line, false, array()), 'groups: ' . $words . $line);
			pg_assert_same($expected[1], ws_ai_only_asks($words . $line, $work), 'only asks: ' . $words . $line);
			pg_assert_same($expected[2], ws_ai_asks_for_task(array('request' => $words . $line)), 'a task: ' . $words . $line);
		}
	}
}

function test_request_person_words_kept_and_voice()
{
	$poster = 'Kış indirimi için bir afiş çiz';

	foreach (request_person_words_test_lines() as $line) {
		pg_assert_same(array('canvas', 'drawing3d', 'picture'), ws_ai_groups_kept('daha koyu olsun' . $line, array('tamam' . $line, $poster . $line)), $line);
		pg_assert_same(array(), ws_ai_groups_kept('cuma olsun' . $line, array('Dün kaç sipariş geldi?' . $line, $poster . $line)), 'a question between: ' . $line);
	}

	pg_assert_false(ws_voice_asked_for('Listeyi gönder (Formlar · Form: Sesli mesaj)'), 'a filter names a voice message');
	pg_assert_true(ws_voice_asked_for('Bunu sesli mesaj olarak gönder (Formlar · Durum: Açık)'));
	pg_assert_same(array(), ws_voice_message_told(array(), null, 'thanks (Forms · Form: Voice of the customer)'));
}

function test_request_person_words_reader()
{
	pg_assert_same('Mug 20 (bunu değiştir)', ws_talk_person_words('Mug 20 (bunu değiştir)'), 'their own brackets');
	pg_assert_same("a \nb ", ws_talk_person_words("a (Orders · Period: May)\nb (Orders · Period: May)"));
	pg_assert_same('', ws_talk_person_words(null));
}

// A line cut at its longest is still the screen's, wherever the cut fell.
function test_request_person_words_cut_line()
{
	pg_assert_same(PG_ASSISTANT_PANEL_VIEW_MAX - 1, WS_TALK_SCREEN_LINE_CUT);

	for ($length = 225; $length <= 300; $length++) {
		$line = pg_assistant_panel_view_line('Siparişler', array('Dönem' => 'Bu ay', 'Müşteri' => str_repeat('ş', $length - 40), 'Hızlı filtreler' => 'Gönderilecek görevler', 'Sipariş Türü' => 'Yerel'));

		foreach (array('', ' · Gösterilen satırlar: 1–50 / 312') as $rows) {
			pg_assert_same('thanks', trim(ws_talk_person_words('thanks (' . $line . $rows . ')')), $length . $rows);
			pg_assert_contains('Dönem: Bu ay', ws_talk_screen_filters('thanks (' . $line . $rows . ')'));
		}
	}

	pg_assert_same('Mug (a · b: c · and so on…)', ws_talk_person_words('Mug (a · b: c · and so on…)'), 'a short one is the person\'s');
}

function test_request_person_words_screen_rule()
{
	foreach (pg_assistant_panel_view_screens() as $file => $source) {
		pg_assert_same((strpos($source, 'report:') === 0) ? array('report') : array(), ws_talk_screen_groups('panel:' . $file), $file);
	}

	foreach (array('', 'panel', 'panel:view_orders.php <#order:3>', 'workspace', 'studio:4', 'canvas:7', 'anything') as $tag) {
		pg_assert_same(array(), ws_talk_screen_groups($tag), $tag);
	}

	pg_assert_contains('ws_talk_screen_groups(', pg_test_function_source('ws_ai_start'), 'a request is given them');
}

// With no filter and no rows the line is the screen's name alone: the place
// it was asked at knows it, and any other bracket is the person's.
function test_request_person_words_name_alone()
{
	$at = 'panel:view_offers.php';

	foreach (array('All Offers', lang('All Offers')) as $name) {
		pg_assert_same('thanks ', ws_talk_person_words('thanks (' . $name . ')', $at));
		pg_assert_same('thanks (' . $name . ')', ws_talk_person_words('thanks (' . $name . ')', 'panel:view_users.php'), 'another screen');
		pg_assert_same('thanks (' . $name . ')', ws_talk_person_words('thanks (' . $name . ')'), 'no place');
	}

	foreach (array('Mug 20 (bunu değiştir)', 'Delete the old ones (offers)', 'Delete these (all offers of May)', 'All Offers', 'Delete (All Offers) now') as $words) {
		pg_assert_same($words, ws_talk_person_words($words, $at), 'their own brackets');
	}

	pg_assert_same('Move it (to Friday) ', ws_talk_person_words('Move it (to Friday) (404 Log)', 'panel:view_not_found_log.php'));
	pg_assert_same(array('tamam ', 'evet (404 Log)'), ws_talk_rows_words(array(
		array('text' => 'tamam (404 Log)', 'asked_on' => 'panel:view_not_found_log.php'),
		array('text' => 'evet (404 Log)'),
	), 'text'), 'an earlier line by its own place');

	foreach (array('ws_ai_briefing', 'ws_ai_groups_kept_of') as $function) {
		pg_assert_contains(($function === 'ws_ai_briefing') ? "\$message['asked_place']" : 'ws_talk_rows_words(', pg_test_function_source($function));
	}
}

// The names are the ones the screens write; a list named by its filter has none.
function test_request_person_words_names_are_the_screens()
{
	$names = array();

	foreach (array_keys(pg_assistant_panel_view_screens()) as $file) {
		if (preg_match("/pg_assistant_panel_view\\(lang\\('([^']+)'\\)/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $match)) {
			$names[$file] = $match[1];
		}
	}

	pg_assert_true(count($names) > 10);

	foreach (array_keys(pg_assistant_panel_view_screens()) as $file) {
		pg_assert_same($names[$file] ?? '', ws_talk_screen_line_name('panel:' . $file), $file);
	}
}

// The model reads the line; only what follows the request's block judges.
function test_request_person_words_line_reaches_the_model()
{
	$source = pg_test_function_source('ws_ai_briefing');
	$told = strpos($source, "\$asked[] = pg_ai_data_block('request', \$request_text);\n\n        if (\$unheard");
	pg_assert_true($told !== false && $told < strpos($source, 'ws_talk_person_words('), 'told whole, then judged');
}
