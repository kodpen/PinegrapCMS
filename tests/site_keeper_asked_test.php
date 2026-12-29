<?php
/**
 * Pinegrap - Enterprise Website Platform
 * Tests for an assistant that is asked for the Site keeper
 * (includes/workspace/site_keeper_asked.php): which words name it, what is
 * said where the site cannot have one, can have one and has one.
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asked.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_site_keeper_asked_knows_its_name()
{
	foreach (array('Pinegrap\'ın Site bekçisi özelliği bu sitede açık mı, nasıl kurarım?', 'Bana bir site bekçisi kur: her sabah siteye baksın', 'SİTE BEKÇİSİ nedir', 'site bekcisi istiyorum',
		'sitenin bekçisi olsun', 'web sitesi bekçisi kur', 'Set up a Site keeper', 'a site-keeper please', 'what do sitekeepers do', 'Richte einen Website-Betreuer ein', 'Ajoute un gardien du site', 'Quiero un cuidador del sitio') as $words) {
		pg_assert_same(true, ws_keeper_asked($words), $words);
	}

	foreach (array('', 'Her sabah siteye bak, bozuk sayfa varsa bana yaz', 'Gece bekçisi için iş ilanı yaz', 'a shopkeeper\'s page', 'Which site keeps the old logo?', 'Bekçi köpeği ürününü yayınla') as $words) {
		pg_assert_same(false, ws_keeper_asked($words), $words);
	}
}

function test_site_keeper_asked_says_how_it_stands()
{
	$closed = ws_keeper_asked_text('closed', true);
	$licence = ws_keeper_asked_text('licence', true);
	pg_assert_contains('](https://www.kodpen.com/iletisim)', $closed);
	pg_assert_contains('](https://www.kodpen.com/iletisim)', $licence);
	pg_assert_contains('Pinegrap Premium', $licence, 'the reason is said');
	pg_assert_same(false, strpos($closed, 'Premium'), 'no licence opens what the version does not have');

	pg_assert_contains('site_keeper.php)', ws_keeper_asked_text('offered', true));
	pg_assert_same(false, strpos(ws_keeper_asked_text('offered', false), 'site_keeper.php'), 'a screen this person may not open is no link');
	pg_assert_contains('site_keeper.php)', ws_keeper_asked_text('has', true));
	pg_assert_same(false, strpos(ws_keeper_asked_text('has', false), 'site_keeper.php'));
	pg_assert_contains('](https://www.kodpen.com/iletisim)', ws_keeper_asked_text('lapsed', false));

	foreach (array('has', 'lapsed') as $state) {
		pg_assert_same(true, ws_keeper_asked_has($state));
		pg_assert_same(true, ws_keeper_asked(ws_keeper_asked_text($state, false)), 'an answer that says it is not told it again');
	}

	// The state, in the order it is asked.
	pg_assert_same('closed', ws_keeper_asked_state_of(false, false, false));
	pg_assert_same('closed', ws_keeper_asked_state_of(false, true, false), 'one set up on a version that is closed again');
	pg_assert_same('licence', ws_keeper_asked_state_of(true, false, false));
	pg_assert_same('lapsed', ws_keeper_asked_state_of(true, true, false));
	pg_assert_same('offered', ws_keeper_asked_state_of(true, false, true));
	pg_assert_same('has', ws_keeper_asked_state_of(true, true, true));
}

function test_site_keeper_asked_tells_the_assistant()
{
	$text = ws_keeper_asked_text('licence', false);
	$above = implode("\n", ws_keeper_asked_lines('licence', $text, true));
	$begins = implode("\n", ws_keeper_asked_lines('licence', $text, false));
	pg_assert_contains($text, $above);
	pg_assert_contains('The site writes them above your answer', $above);
	pg_assert_contains('Begin your answer with them as they stand', $begins);
	pg_assert_contains('no flow', implode("\n", ws_keeper_asked_lines('offered', 'x', true)));
	$has = implode("\n", ws_keeper_asked_lines('has', 'This site has one.', true));
	pg_assert_contains('This site has one.', $has);
	pg_assert_contains('no flow stands in for it', $has);
	pg_assert_same(false, strpos($has, 'above your answer'));
}

function test_site_keeper_asked_stands_above_the_answer_once()
{
	pg_assert_same("The text.\n\nA flow is drafted.", ws_keeper_asked_above('The text.', 'A flow is drafted.'));
	pg_assert_same('The text.', ws_keeper_asked_above('The text.', ''));
	pg_assert_same("The  text.\nMore.", ws_keeper_asked_above('The text.', "The  text.\nMore."), 'the assistant wrote it itself');
	pg_assert_same('Words.', ws_keeper_asked_above('', 'Words.'));
}

// A request that does not name it reads nothing and costs no word.
function test_site_keeper_asked_stands_at_every_door()
{
	pg_assert_same(array(), ws_keeper_asked_told('Bugün kaç sipariş var?', array('id' => 1), true));
	pg_assert_contains('ws_keeper_asked_told($request_text, $asker, true)', pg_test_function_source('ws_ai_start'));
	pg_assert_contains('ws_keeper_asked_told($request_text, $asker, false)', pg_test_function_source('ws_ai_briefing'));
	pg_assert_contains('ws_keeper_asked_answer($row, ', pg_test_function_source('ws_ai_deliver'));
	pg_assert_contains('ws_keeper_asked_answer($row, ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php'));
	pg_assert_contains('ws_keeper_asked_told(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php'));
}
