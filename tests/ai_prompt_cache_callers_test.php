<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stable start of the other assistant callers (the Studio's
 * Assistant, a flow's "Complete with an assistant" job and its review,
 * Claude's daily summary): what changes from one request to the next stands
 * in the first message, after what does not, so a provider can read the
 * start from its cache. And the screens that show what was read from it:
 * the panel Assistant's Context row.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel_context.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet.php');

// The Studio's system text is the same for every person, page and element
// of one kind of request; who asked and where go into the first message.
function test_ai_prompt_cache_callers_studio_system_text()
{
	$page = array('page_name' => 'home', 'page_id' => 7, 'framework' => 'bootstrap5');
	$other = array('page_name' => 'about', 'page_id' => 9, 'framework' => 'bootstrap5');

	$a = pg_design_ai_system_prompt(array('node_id' => 'sd_4'), array('id' => 1), $page);
	$b = pg_design_ai_system_prompt(array('node_id' => 'sd_9'), array('id' => 2), $other);

	pg_assert_same($a, $b, 'another element, page and person: the same system text');
	pg_assert_false(strpos($a, 'sd_4') !== false, 'no element in the system text');
	pg_assert_false(strpos($a, '"home"') !== false, 'no page name in the system text');

	$site = array('node_id' => PG_DESIGN_AI_SITE, 'page_id' => 9, 'message_id' => 0, 'note_id' => 0);

	pg_assert_same(pg_design_ai_system_prompt($site, array('id' => 1), $page), pg_design_ai_system_prompt($site, array('id' => 2), $other), 'the whole site from another page: the same');
}

function test_ai_prompt_cache_callers_studio_asked_line()
{
	$page = array('page_name' => 'home', 'page_id' => 7, 'framework' => 'bootstrap5');

	pg_assert_same('Ayşe asks you to change the selected element sd_4 of the page "home" (page 7).', pg_design_ai_asked_line(array('node_id' => 'sd_4'), 'Ayşe', $page), 'the element');
	pg_assert_same('Ayşe asks you to change the page "home" (page 7).', pg_design_ai_asked_line(array('node_id' => ''), 'Ayşe', $page), 'the page');
	pg_assert_same('Ayşe asks you about the whole site, standing on the page "home" (page 7).', pg_design_ai_asked_line(array('node_id' => PG_DESIGN_AI_SITE, 'page_id' => 7), 'Ayşe', $page), 'the site');

	// In the first message, after the page and before the request.
	$view = array('html' => '<h1>Hi</h1>', 'css' => '', 'cut' => false, 'outline' => array());
	$brief = pg_design_ai_brief($view, '', 'Bigger title.', 'English', 'Ayşe asks you to change the page "home" (page 7).');
	$asked = strpos($brief, 'Ayşe asks you');

	pg_assert_true(($asked !== false) && ($asked > strpos($brief, '<h1>Hi</h1>')) && ($asked < strpos($brief, 'The request:')), 'the page, who asked, the request');
	pg_assert_false(strpos(pg_design_ai_brief($view, '', 'Bigger title.', 'English'), 'asks you') !== false, 'Claude\'s brief names the asker in its head');

	$site = pg_design_ai_site_brief($page, 'Fix the phone.', 'English', 'Ayşe asks you about the whole site, standing on the page "home" (page 7).');

	pg_assert_same(0, strpos($site, 'Ayşe asks you'), 'the site brief starts with who asked');

	$start = ai_prompt_cache_callers_test_source('pg_design_ai_start');

	pg_assert_same(2, substr_count($start, 'pg_design_ai_asked_line($row, $asked_by, $page)'), 'both first messages carry the line');
}

// A flow job's system text holds no moment and no count of changes left:
// every turn of a list starts the same.
function test_ai_prompt_cache_callers_assist_job()
{
	$system = ai_prompt_cache_callers_test_source('ws_assist_system_prompt');
	$start = ai_prompt_cache_callers_test_source('ws_assist_start');

	pg_assert_contains("ws_ai_briefing_head(\$asker, 'ai', '', false)", $system, 'no moment');
	pg_assert_false(strpos($system, '$changes_max') !== false, 'no count of changes');
	pg_assert_contains('$brief . "\n\n" . ws_assist_cap_line($changes_max)', $start, 'the count ends the first message');
	pg_assert_same('At most 3 changes may still be proposed.', ws_assist_cap_line(3));
	pg_assert_same('At most 0 changes may still be proposed.', ws_assist_cap_line(-2), 'never below 0');

	$review = ai_prompt_cache_callers_test_source('ws_assist_second_system_prompt');

	pg_assert_contains("ws_ai_briefing_head(\$asker, 'ai', '', false)", $review, 'a review\'s system text has no moment');
	pg_assert_contains('ws_ai_moment_line()', ai_prompt_cache_callers_test_source('ws_assist_second_start'), 'its first message has');
}

// Claude's daily summary: the people and the memory, the channel, the
// moment, the request; the head then has no moment of its own.
function test_ai_prompt_cache_callers_claude_summary()
{
	$text = implode("\n", ws_claude_summary_brief_parts('the channel lines', 'the people', array('the memory', ''), 'Now: 2026-12-16 (Wednesday), 09:00 UTC.', array(ws_digest_sheet_row('waiting', 'mail', 'the row'))));
	$people = strpos($text, 'the people');
	$memory = strpos($text, 'the memory');
	$channel = strpos($text, 'the channel lines');
	$now = strpos($text, 'Now: ');
	$request = strpos($text, 'The request:');
	$sheet = strpos($text, 'the row');

	pg_assert_true(($people < $memory) && ($memory < $channel) && ($channel < $now) && ($now < $request) && ($request < $sheet), 'what stands, what grows, the moment, the request, the sheet');
	pg_assert_false(strpos(implode("\n", ws_claude_summary_brief_parts('c', 'p', array(), '', array())), 'Now: ') !== false, 'no moment when none is given');

	$briefing = ai_prompt_cache_callers_test_source('ws_ai_briefing');
	$branch = substr($briefing, strpos($briefing, 'ws_claude_summary_brief_parts('), 400);

	pg_assert_contains('ws_ai_moment_line())', $branch, 'the summary is given the moment');
	pg_assert_contains('$moment_told = true;', $branch, 'so the head leaves it out');
}

// The Context row's cache figure: tokens read and their share of what was
// sent; none before any answer counted tokens.
function test_ai_prompt_cache_callers_talk_cache_view()
{
	pg_assert_same(null, ws_talk_cache_view(0, 0), 'nothing sent');
	pg_assert_same(array('tokens' => 0, 'percent' => 0), ws_talk_cache_view(900, 0), 'sent, nothing cached');
	pg_assert_same(array('tokens' => 600, 'percent' => 66), ws_talk_cache_view(900, 600), 'a whole percent, rounded down');
	pg_assert_same(array('tokens' => 900, 'percent' => 100), ws_talk_cache_view(900, 5000), 'never more than was sent');
	pg_assert_same(null, ws_talk_cache_read(array('id' => 4, 'assistant' => 'ai'), array()), 'no turn told, no query');
	pg_assert_same(null, ws_talk_cache_read(array('id' => 4, 'assistant' => 'claude'), array(array('id' => 12))), 'Claude counts no tokens here');

	$fresh = pg_assistant_panel_context_view(array('percent' => 40, 'cache' => array('tokens' => 5, 'percent' => 50)), true);

	pg_assert_same(null, $fresh['cache'], 'after New conversation the row shows no cache figure');

	$words = pg_assistant_panel_context_words();

	pg_assert_true(isset($words['cache'], $words['cache_figure'], $words['cache_hint']), 'the row\'s words');
	pg_assert_contains('{n}', $words['cache_figure']);
	pg_assert_contains('{p}', $words['cache_figure']);

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_context.js');

	pg_assert_contains('context.cache', $script, 'the row draws the figure');
	pg_assert_contains('ws_talk_cache_read($talk, $turns)', ai_prompt_cache_callers_test_source('ws_talk_context'), 'ws_talk_context() carries it');
}

// A function's source without its comment lines.
function ai_prompt_cache_callers_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = pg_test_read_source_lines($reflection->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}
