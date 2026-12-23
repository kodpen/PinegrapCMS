<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a screen reader hears of messages that arrive in an open Workspace
 * channel (arrivedWords() and sync() in assets/js/workspace.js): the sender
 * and the text, a count when many come together, nothing where the pane is
 * a log of its own. The pure part runs under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_message_arrival_words()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!pg_assert_same(1, preg_match('/\n    function arrivedWords\(items, many\) \{.*?\n    \}\n/s', $source, $function), 'arrivedWords()')) {
		return;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'wsheard');
	file_put_contents($file, $function[0] . "
var many = function (n) { return 'New: ' + n; };
var one = { name: 'Maya', text: '  The  offer\\n is ready ' };
console.log(JSON.stringify([
	arrivedWords([one], many),
	arrivedWords([one, { name: 'Lucas', text: '' }], many),
	arrivedWords([one, one, one, { name: 'Sofia', text: 'Last' }], many),
	arrivedWords([{ name: 'Maya', text: new Array(400).join('a') }], many).length
]));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array('Maya: The offer is ready', 'Maya: The offer is ready. Lucas', 'New: 4. Sofia: Last', 307), json_decode(implode("\n", $out), true), implode("\n", $out));
}

function test_workspace_message_arrival_is_said_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_true(strpos($source, "if (window.pgAnnounce && heard.length && (self.pane.getAttribute('role') !== 'log')) {") !== false, 'not over a log');
}
