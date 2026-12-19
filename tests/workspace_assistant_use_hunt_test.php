<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in "Use by person" in Site Settings >
 * Assistants and agents (workspace/assistant-use-hunt.md): the largest
 * context's separators, the share's percent sign, and a switch's answer
 * met by a period change.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_use.php');

function test_assistant_use_hunt_cap_separators_group_thousands()
{
	pg_assert_same(1000000, ws_assistant_use_cap_input('1,000,000')['tokens'], 'commas between thousands');
	pg_assert_same(1000000, ws_assistant_use_cap_input('1.000.000')['tokens'], 'points between thousands');
	pg_assert_same(250000, ws_assistant_use_cap_input("250\u{00A0}000")['tokens'], 'a no-break space');
	pg_assert_same(250000, ws_assistant_use_cap_input("250\u{202F}000")['tokens'], 'a narrow no-break space');
	pg_assert_same(12000, ws_assistant_use_cap_input('12000')['tokens'], 'no separator');

	// Read as 10005 and 5000 before: a fraction is no number of tokens.
	pg_assert_false(ws_assistant_use_cap_input('1000.5')['ok'], 'a fraction refused');
	pg_assert_false(ws_assistant_use_cap_input('50,00')['ok'], 'a decimal comma refused');
	pg_assert_false(ws_assistant_use_cap_input('12,0000')['ok'], 'a group of four refused');
	pg_assert_false(ws_assistant_use_cap_input('-5000')['ok'], 'a negative refused');
	pg_assert_false(ws_assistant_use_cap_input('1e6')['ok'], 'an exponent refused');
	pg_assert_false(ws_assistant_use_cap_input('1,,000')['ok'], 'two separators refused');
	pg_assert_same(0, ws_assistant_use_cap_input('  ')['tokens'], 'spaces are empty');
}

function test_assistant_use_hunt_share_percent_is_translated()
{
	$card = ws_assistant_use_card_html();

	pg_assert_contains(h(json_encode(lang(array('string' => '{var:1}%', 'vars' => '#')))), $card, 'the percent handed to the script');
	pg_assert_false(strpos($card, "'%' + entry.share") !== false, 'no sign put before the figure by hand');
	pg_assert_contains("strings.percent.replace('#'", $card, 'the script fills the translated wording');
}

function test_assistant_use_hunt_switch_answer_of_an_older_period()
{
	$script = ws_assistant_use_script();

	pg_assert_contains('answer.period !== s.period', $script, 'an answer of another period is not drawn');
	pg_assert_contains('node.focus()', $script, 'the focus goes back to the switch');
	pg_assert_contains('window.alert(s.config.strings.not_saved)', $script, 'a switch not saved says so');
	pg_assert_false(strpos($script, 'window.alert(s.config.strings.failed)') !== false, 'never the wording of a failed read');
	pg_assert_contains('The change was not saved, so the switch was turned back.', ws_assistant_use_card_html(), 'the save wording is in the card');
}
