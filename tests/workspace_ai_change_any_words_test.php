<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the words of a request do not decide whether Pinegrap AI can
 * propose a change (includes/workspace/ai_change_short.php): propose_change
 * is in every first step, short where no word called for it; its first call
 * brings the whole tool; an answer that says a tool is missing, and a
 * request given up, go back once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_short.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_short.php');
}

// Everyday requests for a change. None but the last two holds a word of the
// change group.
function workspace_ai_change_any_words_requests()
{
	return array(
		'Son blog yazımın başlığını \'Kış haberleri\' yap.',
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
		'Kırmızı kupa bundan böyle vitrinde dursun.',
		'Bitte den Termin auf Freitag verschieben.',
		'Son blog yazımı sil.',
		'Bu form gönderisini yanıtla: teşekkürler.',
	);
}

function workspace_ai_change_any_words_tool($name)
{
	return array('type' => 'function', 'function' => array('name' => $name, 'description' => $name . ' whole', 'parameters' => array()));
}

function test_workspace_ai_change_any_words_offered_whatever_the_words()
{
	$all = array_map('workspace_ai_change_any_words_tool', array('answer', 'read_record', 'propose_change', 'propose_bulk_change', 'list_mail'));

	foreach (workspace_ai_change_any_words_requests() as $words) {
		$names = array();

		foreach (ws_ai_tools_pick($all, ws_ai_tool_groups_called($words, false, array())) as $tool) {
			$names[] = $tool['function']['name'];
		}

		pg_assert_true(in_array('propose_change', $names, true), $words);
	}

	// Who may change nothing is not given the tool, short or whole.
	$names = json_encode(ws_ai_tools_pick(array_map('workspace_ai_change_any_words_tool', array('answer', 'list_mail')), array()));
	pg_assert_false(strpos($names, 'propose_change') !== false, 'not for one who may change nothing');
}

function test_workspace_ai_change_any_words_short_or_whole()
{
	$all = array_map('workspace_ai_change_any_words_tool', array('answer', 'propose_change'));
	$short = ws_ai_tools_pick($all, array());
	$whole = ws_ai_tools_pick($all, array('change'));

	pg_assert_same(json_encode(ws_ai_change_short_tool()), json_encode($short[1]), 'short without the group');
	pg_assert_same('propose_change whole', $whole[1]['function']['description'], 'whole with it');
	pg_assert_true(strlen(json_encode($short[1])) < 700, 'a few lines: ' . strlen(json_encode($short[1])));
	pg_assert_contains('before you say that a change cannot be done', $short[1]['function']['description']);
	pg_assert_same(1, count(array_filter($short, function ($tool) { return $tool['function']['name'] === 'propose_change'; })), 'one tool of the name');
	pg_assert_contains('before you say that it cannot be done', ws_ai_load_tools_tool(array('mail' => array('list_mail')))['function']['description']);
}

function test_workspace_ai_change_any_words_no_tool_told()
{
	$said = array(
		'bu gönderiye yanıt gönderecek bir değişiklik türü bulamadım. Bu yüzden şu an yanıt taslağı da hazırlayamıyorum.',
		'Mevcut bir yazının alanlarını değiştirme aracım yok.',
		'Bunu yapamam.',
		'Etkinliği taşıyamıyorum.',
		'I don\'t have a tool to move an event.',
		'I have no way to thank the sender.',
		'Sorry, I can’t change that here.',
		'I am unable to publish it.',
	);
	$other = array(
		'Geçen hafta 12 sipariş geldi.',
		'Bu ada sahip bir ürün bulamadım.',
		'Siparişi göremiyorum, hangisi?',
		'Müşterinin telefonunu okuyamıyorum.',
		'Bunu bilemem.',
		'I cannot find an order with this number.',
		'I can\'t see the visitors of the site.',
		'The shop has 37 in stock.',
		'Which event do you mean?',
		'Tamam, sipariş hazır.',
	);

	foreach ($said as $text) {
		pg_assert_true(ws_ai_says_no_tool($text), $text);
	}

	foreach ($other as $text) {
		pg_assert_false(ws_ai_says_no_tool($text), $text);
	}
}

// The real loop with a model whose turns are written out, in a process of
// its own (helpers/model_test_run.php).
function workspace_ai_change_any_words_run($turns, $request = 'Lamba bundan böyle 1250 olsun.')
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/model_test_run.php') . ' script ' . escapeshellarg(json_encode(array('request' => $request, 'turns' => $turns))) . ' 2>&1');
	$run = json_decode($out, true);

	pg_assert_true(is_array($run) && ($run['error'] === ''), 'the run: ' . substr($out, 0, 600));

	return $run;
}

function workspace_ai_change_any_words_call()
{
	return array('propose_change', array('type' => 'product', 'id' => 4830, 'field' => 'price', 'value' => '1250'));
}

function test_workspace_ai_change_any_words_first_call_brings_the_tool()
{
	$change = workspace_ai_change_any_words_call();
	$answer = array('answer', array('text' => 'The change is ready below.'));
	$run = workspace_ai_change_any_words_run(array(array(array('propose_change', array('type' => 'product'))), array($change), array($answer)));

	pg_assert_same(array('short', 'whole', 'whole'), $run['sent'], 'short, then whole');
	pg_assert_same(1, count($run['changes']), 'the second call proposes');
	pg_assert_contains('Nothing is proposed yet', $run['told'][0]);
	pg_assert_false($run['refused'], 'not counted as a refused proposal');
	pg_assert_same('The change is ready below.', $run['text']);

	// Two calls and an answer in one turn: neither runs and the answer waits.
	$run = workspace_ai_change_any_words_run(array(array($change, $change, $answer), array($change), array($answer)));

	pg_assert_same(array('short', 'whole', 'whole'), $run['sent'], 'the answer of the first turn is held back');
	pg_assert_same(1, count($run['changes']), 'only the call made after the tool was seen');

	// Words of the change group: whole at once, as before.
	$run = workspace_ai_change_any_words_run(array(array($change), array($answer)), 'Change the price of product 4830 to 1250.');

	pg_assert_same(array('whole', 'whole'), $run['sent']);
	pg_assert_same(1, count($run['changes']));
}

function test_workspace_ai_change_any_words_sent_back_once()
{
	$change = workspace_ai_change_any_words_call();
	$answer = array('answer', array('text' => 'The change is ready below.'));
	$first = array(
		'an answer' => array(array('answer', array('text' => 'Bunu değiştirme aracım yok.'))),
		'plain words' => 'I have no tool to change a price.',
		'given up' => array(array('fail', array('reason' => 'Das geht nicht.'))),
	);

	foreach ($first as $how => $turn) {
		$run = workspace_ai_change_any_words_run(array($turn, array($change), array($change), array($answer)));

		pg_assert_same(array('short', 'short', 'whole', 'whole'), $run['sent'], $how);
		pg_assert_same(1, count($run['changes']), $how . ': the change comes after all');
		pg_assert_same('answer', $run['end'], $how);

		$again = workspace_ai_change_any_words_run(array($turn));

		pg_assert_same(2, count($again['sent']), $how . ': said again it stands');
		pg_assert_same(($how === 'given up') ? 'fail' : 'answer', $again['end'], $how);
	}

	$run = workspace_ai_change_any_words_run(array(array(array('answer', array('text' => 'Which lamp do you mean?')))));

	pg_assert_same(1, count($run['sent']), 'another answer goes at once');
}
