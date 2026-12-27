<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the asker's mention put once before an answer
 * (includes/workspace/answer_mention.php): the mentions of the asker the
 * text begins with leave it, another person's and one further in stay, and
 * every road that puts a mention there asks this one.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_mention.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_answer_mention_put($text)
{
	return ws_answer_mention_put($text, 4, array('username' => 'admin', 'name' => 'Ayşe Işık'));
}

function test_workspace_answer_mention_leading_ones_are_one()
{
	foreach (array(
		'Bugün 12 sipariş var.',
		'<@user:4> Bugün 12 sipariş var.',
		'<@user:4>, Bugün 12 sipariş var.',
		'<@user:4> <@user:4> Bugün 12 sipariş var.',
		'<@user:4><@user:4>: Bugün 12 sipariş var.',
		'@admin Bugün 12 sipariş var.',
		'@ADMIN, Bugün 12 sipariş var.',
		'@admın: Bugün 12 sipariş var.',
		'@admin @Admin Bugün 12 sipariş var.',
		'<@user:4> @admin Bugün 12 sipariş var.',
		'@admin, <@user:4> Bugün 12 sipariş var.',
		'@Ayşe Işık, Bugün 12 sipariş var.',
		'@AYŞE IŞIK Bugün 12 sipariş var.',
		" \n<@user:4>\nBugün 12 sipariş var.",
	) as $text) {
		pg_assert_same('<@user:4> Bugün 12 sipariş var.', workspace_answer_mention_put($text), $text);
	}
}

function test_workspace_answer_mention_everything_else_stays()
{
	pg_assert_same('<@user:4> <@user:5> baksın.', workspace_answer_mention_put('<@user:5> baksın.'), 'someone else');
	pg_assert_same('<@user:4> <@user:5> baksın.', workspace_answer_mention_put('<@user:4> <@user:5> baksın.'), 'someone else after the asker');
	pg_assert_same('<@user:4> @mehmet baksın.', workspace_answer_mention_put('@admin @mehmet baksın.'), 'someone else by name');
	pg_assert_same('<@user:4> @administrator baksın.', workspace_answer_mention_put('@administrator baksın.'), 'a longer name that starts the same');
	pg_assert_same('<@user:4> <@user:40> baksın.', workspace_answer_mention_put('<@user:40> baksın.'), 'a longer number that starts the same');
	pg_assert_same('Bunu <@user:4> açtı.', workspace_answer_mention_put('Bunu <@user:4> açtı.'), 'the asker further in is the mention');
	pg_assert_same('<@user:4> Bunu <@user:4> açtı.', workspace_answer_mention_put('@admin Bunu <@user:4> açtı.'), 'the one further in stays');
	pg_assert_same('<@user:4> Bunu @admin açtı.', workspace_answer_mention_put('Bunu @admin açtı.'), 'the name further in');
	pg_assert_same("<@user:4>'in 3 siparişi var.", workspace_answer_mention_put("<@user:4>'in 3 siparişi var."), 'with a suffix it is a part of the sentence');
	pg_assert_same("<@user:4>'in 3 siparişi var.", workspace_answer_mention_put("<@user:4> <@user:4>'in 3 siparişi var."), 'the same after a leading one');
}

function test_workspace_answer_mention_is_never_empty()
{
	foreach (array('<@user:4>', '@admin', '<@user:4> @admin, ', '') as $text) {
		pg_assert_same('<@user:4>', trim(workspace_answer_mention_put($text)), 'only the mention: ' . $text);
	}

	pg_assert_same('<@user:4> @admin Bugün.', ws_answer_mention_put('@admin Bugün.', 4, array()), 'a person who is not known');
	pg_assert_same('<@user:4> Bugün.', ws_answer_mention_put('<@user:4> <@user:4> Bugün.', 4, array('username' => '', 'name' => '')), 'no names');
}

// The names are read only when a plain name opens the text, so the rest
// asks nothing of the database.
function test_workspace_answer_mention_reads_no_name_for_nothing()
{
	pg_assert_same('<@user:4> done', ws_answer_mentioned('done', 4));
	pg_assert_same('<@user:4> done, see <@user:5>', ws_answer_mentioned('<@user:4> <@user:4> done, see <@user:5>', 4));
}

// An answer, a reason for giving up and an application's cards.
function test_workspace_answer_mention_every_road_asks_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_proposals.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas.php');

	foreach (array('ws_ai_deliver', 'ws_ai_finish_fail', 'ws_api_claude_answer', 'ws_api_claude_fail', 'ws_agent_answer_text', 'ws_api_changes_propose', 'ws_api_canvas_save') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_answer_mentioned(', $source, $function);
		pg_assert_contains('/includes/workspace/answer_mention.php', $source, $function . ' loads it where it is used');
		pg_assert_false(strpos($source, "'<@user:'") !== false, $function . ' puts no mention of its own');
	}
}
