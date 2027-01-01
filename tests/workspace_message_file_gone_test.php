<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Workspace message whose file was deleted for good: the
 * payload names the file in file_gone and leaves file null
 * (ws_message_payload()), the preview says the file is not there
 * (ws_file_office), and the screen draws the name with no button
 * (goneFileMessages(), goneFileCard() in assets/js/workspace.js). The guest
 * page and an exported channel say it too (guests.php, channel_export.php).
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// file and file_gone of ws_message_payload() for each row, the files table
// holding $stored (id => name). Every other function it calls answers false, but
// for the office reader's and the deleted agents', which it loads itself.
function workspace_message_file_gone_test_payloads($rows, $stored)
{
	preg_match('/^function ws_message_payload\(.*?^\}$/ms', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php'), $match);

	return pg_test_php_run('define("PATH", "/");
define("PG_FUNCTIONS_DIR", $pg_dir);
$stored = ' . var_export($stored, true) . ';
$source = ' . var_export($match[0] ?? '', true) . ';
function db_value($sql) { preg_match("/id = \'(\d+)\'/", $sql, $m); return $GLOBALS["stored"][(int) $m[1]] ?? ""; }
function encode_url_path($path) { return $path; }
function ws_file_kind($name) { return "file"; }
function ws_tokens() { return array(); }
function pg_schema_has() { return false; }
function ws_canvas_picture_url($url, $canvas) { return $url; }
function ws_app_line_flags() { return array("one_line" => false, "mentions_me" => false); }
preg_match_all("/(?<![\w\$>])([a-z_][a-z0-9_]*)\(/", $source, $calls);
foreach (array_unique($calls[1]) as $name) {
	if (!function_exists($name) && !in_array($name, array("ws_message_payload", "array", "isset", "empty", "if", "elseif", "function", "use", "foreach", "return", "require_once", "pg_office_preview_kind", "ws_agent_deleted_refs"), true)) {
		eval("function " . $name . "() { return false; }");
	}
}
eval($source);
$out = array();
foreach (' . var_export($rows, true) . ' as $row) {
	$row += array("id" => 7, "channel_id" => 1, "parent_id" => 0, "file_group" => 0, "kind" => "message", "sender_kind" => "user", "sender_id" => 1,
		"body" => "", "deleted_at" => 0, "edited_at" => 0, "created_at" => 1, "task_id" => 0, "marked_by" => 0, "locked" => 0, "via_client_id" => 0, "file_id" => 0, "file_name" => "");
	$payload = ws_message_payload(array("id" => 1, "role" => 0), $row, array(), array(1 => array("id" => 1, "name" => "A")), array(), array("can_post" => array(1 => true)));
	$out[] = array($payload["file"] ? $payload["file"]["name"] : null, $payload["file_gone"] ?? null);
}
echo json_encode($out);');
}

// What a piece of JavaScript answers beside the named functions of
// workspace.js (or another script); false when node is missing.
function workspace_message_file_gone_test_js($names, $code, $script_file = 'workspace.js')
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $script_file);
	$script = '';

	foreach ($names as $name) {
		preg_match('/^    function ' . $name . '\(.*?^    \}$/ms', $source, $match);
		$script .= ($match[0] ?? '') . "\n";
	}

	$out = array();
	$exit = 1;
	@exec('node --version 2>&1', $out, $exit);

	if ($exit !== 0) {
		return false;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwsgone');
	file_put_contents($file, $script . 'console.log(JSON.stringify(' . $code . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $exit);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_workspace_message_file_gone_payload_names_the_file()
{
	$answer = workspace_message_file_gone_test_payloads(array(
		array('file_id' => 5, 'file_name' => 'prices.xlsx'),
		array('file_id' => 6, 'file_name' => 'prices.xlsx', 'body' => 'The new list'),
		array('file_id' => 6, 'file_name' => 'prices.xlsx', 'deleted_at' => 9),
		array(),
	), array(5 => 'prices-5.xlsx'));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(
		array('prices.xlsx', null),
		array(null, array('name' => 'prices.xlsx')),
		array(null, null),
		array(null, null),
	), $answer, 'a file there; a file gone, by its name alone; a deleted message; a message without a file');
}

function test_workspace_message_file_gone_preview_says_so()
{
	preg_match("/case 'ws_file_office':(.*?)\n        case '/s", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), $match);
	$case = $match[1] ?? '';
	$gone = strpos($case, "if ((\$stored === '') && ((int) \$message['file_id'] > 0)) {\n                return ws_action_error(lang('The file could not be found.'));");
	$kind = strpos($case, "lang('There is no preview for this kind of file.')");

	pg_assert_true(($gone !== false) && ($kind !== false) && ($gone < $kind), 'a file that is gone is said before its kind');
	pg_assert_true(strpos($case, 'ws_can_read_channel(') < (int) $gone, 'and only to a reader of the channel');
}

function test_workspace_message_file_gone_group_and_names()
{
	$answer = workspace_message_file_gone_test_js(array('goneFileMessages', 'messageFileName'), '(function () {
		var gone = { name: "a.pdf" };
		var all = [
			{ id: 1, file_group: 1, file: { name: "b.pdf" } },
			{ id: 2, file_group: 1, file_gone: gone },
			{ id: 3, file_group: 1, file_gone: gone, deleted: true },
			{ id: 4, file_group: 0, file_gone: gone },
			{ id: 5, file_group: 5, file_gone: gone },
			{ id: 6, file_group: 5, file_gone: gone }
		];
		var ids = function (head) { return goneFileMessages(head, all).map(function (one) { return one.id; }); };
		return [ids(all[0]), ids(all[3]), ids(all[4]), ids(Object.assign({}, all[4], { deleted: true })),
			messageFileName(all[0]), messageFileName(all[1]), messageFileName({}), messageFileName(null)];
	})()');

	if ($answer === false) {
		return;
	}

	pg_assert_same(array(array(2), array(4), array(5, 6), array(), 'b.pdf', 'a.pdf', '', ''), $answer,
		'a member gone, a message alone, a whole group gone, a deleted head; the names a line of the message tells');
}

function test_workspace_message_file_gone_card_has_no_button()
{
	preg_match('/^    function goneFileCard\(.*?^    \}$/ms', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), $match);
	$card = $match[0] ?? '';

	pg_assert_contains("t('file_gone')", $card, 'the card says the file was deleted');
	pg_assert_same(0, preg_match('/button\(|fileAction\(|href|addEventListener|shareMark/', $card), 'and holds nothing to press');
}

function test_workspace_message_file_gone_in_an_exported_channel()
{
	$gone = array('id' => 1, 'body' => '', 'html' => '', 'timestamp' => 1, 'sender' => array('name' => 'Ayşe'), 'file' => null, 'file_gone' => array('name' => 'a [v2] <b>.pdf'));

	pg_assert_same('a (v2) <b>.pdf — ' . lang('This file was deleted.'), ws_channel_export_text($gone, array(), 'https://example.test'), 'Markdown: the name, no link');
	pg_assert_same("Words\n\na (v2) <b>.pdf — " . lang('This file was deleted.'), ws_channel_export_text(array('body' => 'Words') + $gone, array(), 'https://example.test'), 'under its words');

	$html = ws_channel_export_print_message($gone, 'H:i');

	pg_assert_contains('<div class="file">a [v2] &lt;b&gt;.pdf — ', $html, 'print: the name, escaped');
	pg_assert_same(false, strpos($html, '<a '), 'and no link');
}

function test_workspace_message_file_gone_on_the_guest_page()
{
	preg_match('/^function ws_guest_messages\(.*?^\}$/ms', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php'), $match);
	$source = $match[0] ?? '';

	pg_assert_contains('$reached = ws_guest_file_reached(', $source, 'the guest\'s reach is asked');
	pg_assert_contains("if (\$reached && ((string) db_value(", $source, 'before a gone file is named');
	pg_assert_contains("if (!\$agent || !pg_guarded_frame_is_page_name((string) \$row['file_name'])) {\n                \$message['file_gone'] =", $source, 'an agent\'s page is not named');
	pg_assert_contains("(\$message['file_gone'] === null)", $source, 'an agent\'s line with a gone file is kept');

	$answer = workspace_message_file_gone_test_js(array('goneFiles'), '(function () {
		var all = [
			{ id: 1, file_group: 1, file: { name: "b.pdf" } },
			{ id: 2, file_group: 1, file_gone: { name: "a.pdf" } },
			{ id: 3, file_group: 0, file_gone: { name: "c.pdf" } },
			{ id: 4, file_group: 1, deleted: true }
		];
		return all.map(function (one) { return goneFiles(one, all).map(function (file) { return file.name; }); });
	})()', 'workspace_guest.js');

	if ($answer === false) {
		return;
	}

	pg_assert_same(array(array('a.pdf'), array('a.pdf'), array('c.pdf'), array()), $answer, 'a group\'s gone member under its head, a message alone');
}
