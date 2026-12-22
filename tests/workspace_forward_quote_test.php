<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the quote of a message forwarded without words
 * (includes/workspace/forward.php, quoteText() in workspace.js): it names
 * what was forwarded, the same text over the writing box and in the answer.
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

foreach (array('render', 'files', 'guests', 'forward') as $workspace_forward_quote_test_part) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $workspace_forward_quote_test_part . '.php');
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_forward_quote_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfwdquote');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_workspace_forward_quote_words_then_file()
{
	pg_assert_same('the plan', ws_forward_quote_text('the plan', 'plan.pdf'), 'the words first');
	pg_assert_same('plan.pdf', ws_forward_quote_text('', 'plan.pdf'), 'a file alone by its name');
	pg_assert_same(lang('Voice message'), ws_forward_quote_text('', 'voice-20261222-101500.weba'), 'a recording as the script names it');
	pg_assert_same('voice-plan.pdf', ws_forward_quote_text('', 'voice-plan.pdf'), 'no recording: its name');
	pg_assert_same('', ws_forward_quote_text('', ''), 'nothing to say');

	$long = ws_forward_quote_text(str_repeat('ş', 200), '');
	pg_assert_same(str_repeat('ş', 89) . '…', $long, 'cut at 90 characters');
	pg_assert_same(90, mb_strlen(ws_forward_quote_text(str_repeat('ş', 90), '')), 'ninety fit');
}

// The quote is read from what the card draws: a tag by the label the card
// gives it, never the words of the message a tag points at.
function test_workspace_forward_quote_says_no_more_than_the_card()
{
	$refs = array('message:12' => array('type' => 'message', 'id' => 12, 'label' => 'Message 12', 'plain' => 'Message 12 (Ada: “the secret”)'));

	pg_assert_same('see Message 12 now', ws_forward_quote_line('user', "**see** <#message:12>\nnow", $refs), 'the label alone');
	pg_assert_same('see now', ws_forward_quote_line('user', 'see <#order:5> now', array()), 'a tag with no label is left out');
	pg_assert_same('a <b> & c second', ws_forward_quote_line('guest', "a <b> & c\nsecond", array()), 'a guest\'s words as the card draws them');
	pg_assert_false(strpos(ws_forward_quote_line('guest', 'for <#order:5>', $refs), '5') !== false, 'a guest\'s tag by its kind');
}

function test_workspace_forward_quote_takes_the_first_card_that_says_something()
{
	pg_assert_same('first', ws_forward_quote_cards(array(array('quote' => 'first'), array('quote' => 'second'))), 'the first');
	pg_assert_same('second', ws_forward_quote_cards(array(array('quote' => ''), array('quote' => 'second'))), 'an empty one is passed over');
	pg_assert_same('', ws_forward_quote_cards(array()), 'no forward');
}

function test_workspace_forward_quote_is_wired_on_the_server()
{
	$quotes = pg_test_function_source('ws_message_quotes_map');

	pg_assert_contains('ws_message_forwards_map($viewer,', $quotes, 'the cards drawn for this reader');
	pg_assert_contains('ws_forward_quote_cards(', $quotes, 'their first words');
	pg_assert_contains("'quote'", pg_test_function_source('ws_message_forwards_map'), 'each card carries its quote');
}

function test_workspace_forward_quote_script_says_the_same()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!pg_assert_same(1, preg_match('/^        quoteText: (function \(message\) \{.*?^        \}),$/ms', $source, $match), 'quoteText() is there')) {
		return;
	}

	$result = workspace_forward_quote_test_node('
var window = { PGWsVoice: { isVoice: function (name) { return /^voice-/i.test(name); } } };
var t = function () { return "Voice message"; };
var app = { plain: function (markup) { return markup || ""; }, quoteText: ' . $match[1] . ' };
var cards = [{ quote: "" }, { quote: "the plan" }, { quote: "later" }];
console.log(JSON.stringify({
	forward: app.quoteText({ html: "", file: null, forwards: cards }),
	words: app.quoteText({ html: "look", file: null, forwards: cards }),
	file: app.quoteText({ html: "", file: { name: "a.pdf", kind: "pdf" }, forwards: [] }),
	voice: app.quoteText({ html: "", file: { name: "voice-1.weba", kind: "audio" } }),
	none: app.quoteText({ html: "", file: null })
}));');

	if ($result === null) {
		pg_assert_contains('.quote', $match[1], 'Node is not available: the card\'s quote is read');
		return;
	}

	pg_assert_same('the plan', $result['forward'], 'the first card that says something');
	pg_assert_same('look', $result['words'], 'words of its own first');
	pg_assert_same('a.pdf', $result['file'], 'a file by its name');
	pg_assert_same('Voice message', $result['voice'], 'a recording');
	pg_assert_same('', $result['none'], 'nothing');
}
