<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for editing a file posted in a Workspace conversation
 * (includes/workspace/file_edits.php): the headings of a Markdown file, the
 * words of a text file in the encodings people save them in, and a save that
 * never puts an outdated file over a newer version.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A heading list reads the blocks of code as the conversation draws them.
function test_workspace_file_edits_headings_follow_code_blocks()
{
	pg_assert_same("```code``` is typed so\n**Title**", ws_markdown_headings("```code``` is typed so\n# Title"), 'a line that only starts with backticks opens no block');
	pg_assert_same("```\n```js\n# kept\n```\n**After**", ws_markdown_headings("```\n```js\n# kept\n```\n# After"), 'a fence with a language closes no block');
	pg_assert_same("```php\n# comment\n```\n**Next**", ws_markdown_headings("```php\n# comment\n```\n## Next"), 'a heading inside a block stays as written');
	pg_assert_same("```\n# open to the end", ws_markdown_headings("```\n# open to the end"), 'a block never closed runs to the end');
}

// A closing run of # needs a space before it; a # of the words stays.
function test_workspace_file_edits_headings_keep_hash_of_words()
{
	pg_assert_same('**C#**', ws_markdown_headings('# C#'), 'C# keeps its #');
	pg_assert_same('**Title**', ws_markdown_headings('## Title ##'), 'a closing run is dropped');
	pg_assert_same('**a\\*b**', ws_markdown_headings('# a*b'), 'a star is escaped');
	pg_assert_same('#tag', ws_markdown_headings('#tag'), 'no space, no heading');
	pg_assert_same('    # code', ws_markdown_headings('    # code'), 'four spaces are code, no heading');
}

// The words of a text file as UTF-8, whatever it was saved in.
function test_workspace_file_edits_text_decode()
{
	pg_assert_same('Hi ş', ws_file_text_decode("\xEF\xBB\xBFHi \xC5\x9F"), 'UTF-8 with its byte order mark');
	pg_assert_same('Hi ş', ws_file_text_decode("\xFF\xFEH\0i\0 \0\x5F\x01"), 'UTF-16 little endian, as Notepad and Excel save Unicode text');
	pg_assert_same('Hi ş', ws_file_text_decode("\xFE\xFF\0H\0i\0 \x01\x5F"), 'UTF-16 big endian');
	pg_assert_same('şğ', ws_file_text_decode("\xFE\xF0"), 'Windows-1254 Turkish');
	pg_assert_same(null, ws_file_text_decode("PK\x03\x04\0\0binary"), 'NUL bytes are no text');
	pg_assert_same(null, ws_file_text_decode("\xFF\xFEH\0\0\0"), 'nor in UTF-16');
	pg_assert_same('', ws_file_text_decode(''), 'an empty file is empty text');
}

// The encoding a text file was read in, so its save writes it back so.
function test_workspace_file_edits_text_encoding()
{
	pg_assert_same('utf-16le', ws_file_text_encoding("\xFF\xFEH\0i\0"), 'UTF-16 LE byte order mark');
	pg_assert_same('utf-16be', ws_file_text_encoding("\xFE\xFF\0H\0i"), 'UTF-16 BE byte order mark');
	pg_assert_same('utf-8-bom', ws_file_text_encoding("\xEF\xBB\xBFHi"), 'UTF-8 with its byte order mark');
	pg_assert_same('utf-8', ws_file_text_encoding("Hi \xC5\x9F"), 'UTF-8 without one');
	pg_assert_same('utf-8', ws_file_text_encoding(''), 'an empty file is UTF-8');
	pg_assert_same('windows-1254', ws_file_text_encoding("\xFE\xF0"), 'Windows-1254 Turkish');
}

// The edited words written back in the file's own encoding, its byte order
// mark kept, or null when a character cannot be written in it.
function test_workspace_file_edits_text_encode()
{
	pg_assert_same("\xFF\xFEH\0i\0 \0\x5F\x01", ws_file_text_encode('Hi ş', 'utf-16le'), 'UTF-16 LE with its byte order mark');
	pg_assert_same("\xFE\xFF\0H\0i\0 \x01\x5F", ws_file_text_encode('Hi ş', 'utf-16be'), 'UTF-16 BE with its byte order mark');
	pg_assert_same("\xEF\xBB\xBFHi \xC5\x9F", ws_file_text_encode('Hi ş', 'utf-8-bom'), 'UTF-8 keeps its byte order mark');
	pg_assert_same("Hi \xC5\x9F", ws_file_text_encode('Hi ş', 'utf-8'), 'UTF-8 without one gets none');
	pg_assert_same("\xFE\xF0", ws_file_text_encode('şğ', 'windows-1254'), 'Windows-1254 stays Windows-1254');
	pg_assert_same(null, ws_file_text_encode('ş 😀', 'windows-1254'), 'an emoji cannot be written in Windows-1254');
	pg_assert_same(null, ws_file_text_encode("Hi \xC5", 'utf-8'), 'nor broken UTF-8 anywhere');
	pg_assert_same(null, ws_file_text_encode("Hi \xC5", 'utf-16le'), 'nor in UTF-16');
	pg_assert_same("\xFF\xFE\x3D\xD8\x00\xDE", ws_file_text_encode('😀', 'utf-16le'), 'UTF-16 holds an emoji as a pair');

	foreach (array("\xFF\xFEH\0i\0 \0\x5F\x01", "\xFE\xFF\0H\0i\0 \x01\x5F", "\xEF\xBB\xBFHi \xC5\x9F", "Hi \xC5\x9F", "\xFE\xF0") as $bytes) {
		pg_assert_same($bytes, ws_file_text_encode(ws_file_text_decode($bytes), ws_file_text_encoding($bytes)), 'read and written back unchanged: ' . bin2hex($bytes));
	}
}

function test_workspace_file_edits_save_offers_utf8_for_a_letter_the_page_lacks()
{
	pg_assert_same("\xFE", ws_file_text_save_bytes('ş', 'a.txt', 'windows-1254', true, true)['bytes'], 'UTF-8 asked for with no need keeps the encoding');

	$made = ws_file_text_save_bytes('ş 😀', 'a.txt', 'windows-1254', false, true);
	pg_assert_same(array(false, 'encoding'), array($made['ok'], $made['code']));
	pg_assert_contains('(Windows-1254). Save the file as UTF-8?', $made['error']);

	$made = ws_file_text_save_bytes('ş 😀', 'a.txt', 'windows-1254', true, false);
	pg_assert_same(array(false, ''), array($made['ok'], $made['code']), 'one who may not save there is not asked');
	pg_assert_same(false, ws_file_text_save_bytes("\xFE\xF0", 'a.txt', 'utf-8', true, true)['ok'], 'broken words are not cured');

	pg_assert_same('ş 😀', ws_file_text_save_bytes('ş 😀', 'a.txt', 'windows-1254', true, true)['bytes']);
	pg_assert_same("\xEF\xBB\xBFş;😀", ws_file_text_save_bytes('ş;😀', 'A.CSV', 'windows-1254', true, true)['bytes'], 'a CSV with the mark Excel looks for');

	// The encoding a file names in itself.
	pg_assert_same('<?xml version="1.0" encoding="UTF-8"?><a>😀</a>', ws_file_text_as_utf8('<?xml version="1.0" encoding="windows-1254"?><a>😀</a>', 'a.txt'));
	pg_assert_same('<meta http-equiv="Content-Type" content="text/html; charset=UTF-8"><body><meta charset="x">', ws_file_text_as_utf8('<meta http-equiv="Content-Type" content="text/html; charset=windows-1254"><body><meta charset="x">', 'a.txt'));
	pg_assert_same(null, ws_file_text_as_utf8('<?xml version="1.0" encoding=windows-1254?><a>😀</a>', 'a.txt'), 'a name that cannot be changed');
	pg_assert_same(false, ws_file_text_save_bytes('<?xml version="1.0" encoding=windows-1254?>😀', 'a.txt', 'windows-1254', true, true)['ok']);
	pg_assert_same('Write <meta charset="windows-1254">', ws_file_text_as_utf8('Write <meta charset="windows-1254">', 'a.md'), 'words about a tag');
}

// A save made on a version the message no longer carries is refused.
function test_workspace_file_edits_stale()
{
	$message = array('id' => 5, 'file_id' => 42);

	pg_assert_same(false, ws_file_edit_stale($message, 42), 'the version opened is the one carried');
	pg_assert_same(true, ws_file_edit_stale($message, 41), 'replaced meanwhile');
	pg_assert_same(false, ws_file_edit_stale($message, 0), 'a caller that names no version is not checked');
	pg_assert_same(false, ws_file_edit_stale($message, '42'), 'as a string from the request');
}

// The text window names the version it opened and its save sends it back;
// the replace moves the message only off the file it was read with.
function test_workspace_file_edits_save_wiring()
{
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($actions, "case 'ws_file_text_save':");
	$save = substr($actions, (int) $start, 3200);

	pg_assert_true(strpos($save, "ws_file_edit_stale(\$message, (int) (\$request['file_id'] ?? 0))") !== false, 'the text save checks the version opened');
	pg_assert_true(strpos(substr($actions, (int) strpos($actions, "case 'ws_file_text':"), 1200), "'file_id'") !== false, 'the text read names it');
	pg_assert_true(strpos($save, "ws_file_text_save_bytes(\$text, (string) \$message['file_name'], ws_file_text_source_encoding((int) \$message['file_id']), (\$request['encoding'] ?? '') === 'utf-8',") !== false, 'the text save keeps the encoding it was read in');
	pg_assert_same(2, substr_count($save, 'base64_encode($bytes)'), 'both the replace and the copy write those bytes');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_true(strpos($js, "api('ws_file_text_save', { message_id: message.id, file_id: data.file_id,") !== false, 'the window sends it');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/file_edits.php');
	$start = strpos($source, 'function ws_message_file_replace(');
	$body = substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);

	pg_assert_true(strpos($body, "AND file_id = '\" . (int) \$message['file_id'] . \"'") !== false, 'the message moves only off the file it was read with');
	pg_assert_true(strpos($body, 'mysqli_affected_rows(') !== false, 'and learns whether it did');
	pg_assert_true(strpos($body, 'ws_upload_discard(') !== false, 'a lost race takes its file back');
	pg_assert_true(strpos($body, 'UPDATE ws_messages') < strpos($body, 'INSERT INTO ws_file_edits'), 'the history row follows the move');
}

// "Edited · 1 earlier version" stands on its own line under the file. Inline
// beside a picture it was drawn at the right of the picture's box, half the
// feed away from what it is about, on a wide screen.
function test_ws_file_versions_line_under_the_file()
{
	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$start = strpos($css, "\n.ws-file-versions {");
	$rule = substr($css, (int) $start, strpos($css, '}', (int) $start) - (int) $start);

	pg_assert_contains('display: flex;', $rule, 'a line of its own');
	pg_assert_contains('width: fit-content;', $rule, 'no wider than its words, so only they are pressed');
}

// "\R" in a pattern without the u modifier splits at byte 0x85, the second
// half of "х", "Å" and "ą": the line broke inside the word.
function test_workspace_file_edits_headings_keep_whole_letters()
{
	$text = "хлеб и мех\nÅngström mają";

	pg_assert_same("**хлеб**\n" . $text, ws_markdown_headings("# хлеб\r\n" . $text));
	pg_assert_same(array(array('header' => array('хлеб', 'Å'), 'rows' => 1)), ws_conversation_timeline_tables("| хлеб | Å |\n|---|---|\n| мех | ą |"));
	pg_assert_same('хлеб и мех', ws_note_title(array(), array('title' => '', 'body' => $text), array()));
	pg_assert_same(array('хлеб', '2: 300'), ws_change_currency_walk('shipping_method', 'base_rates', array('lines'), "хлеб\n2: 300", function ($amount) { return $amount; }));
}

// No pattern of the software reads "\R", "\v" or "\h" byte by byte.
function test_workspace_file_edits_line_patterns_read_letters()
{
	$found = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{fn,workspace,erp,api,mcp,translate}/*.php', GLOB_BRACE)) as $file) {
		$code = (string) file_get_contents($file);

		// The site's own template tags; certificates.
		if (in_array(basename($file), array('generate_layout_content.php', 'update.php'), true)) {
			continue;
		}

		if (preg_match_all('/preg_[a-z_]+\(\s*\'([\/~#])((?:[^\'\\\\]|\\\\.)*)\1([a-zA-Z]*)\'/', $code, $patterns, PREG_SET_ORDER)) {
			foreach ($patterns as $pattern) {
				if ((strpos($pattern[3], 'u') === false) && (preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\\\[RvhVH]/', $pattern[2]) === 1)) {
					$found[] = basename($file) . ': ' . $pattern[0];
				}
			}
		}
	}

	pg_assert_same(array(), $found);
}

// A canvas an application changed stays the same file: its version tells.
function test_workspace_file_edits_stale_canvas_version()
{
	$message = array('id' => 5, 'file_id' => 42);

	pg_assert_same(true, ws_file_edit_stale($message, 42, 1, 2), 'changed since it was opened');
	pg_assert_same(false, ws_file_edit_stale($message, 42, 2, 2), 'the version opened is the newest');
	pg_assert_same(false, ws_file_edit_stale($message, 42, 0, 2), 'no version named');
	pg_assert_same(true, ws_file_edit_stale($message, 41, 2, 2), 'another file');
}

// The image editor on a message names what it opened, and the save checks it
// before anything is drawn or stored.
function test_workspace_file_edits_image_save_wiring()
{
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_file_save.php');
	$check = strpos($save, "ws_file_edit_stale(\$message, (int) (\$_GET['opened'] ?? 0), (int) (\$_GET['version'] ?? 0), \$newest)");

	pg_assert_true($check !== false, 'the save checks the version opened');
	pg_assert_true($check < strpos($save, '$picture = pg_image_editor_render('), 'before the picture is drawn');
	pg_assert_contains("'version' => \$opened, 'doc' =>", $save, 'the open answer names it');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_contains("url += '&opened=' + (doc ? loaded[1].file_id : message.file.id) + '&version=' + loaded[1].version;", $script, 'the panel sends it');
}

// A canvas a person saves in its message becomes a new file: its versions go
// on after the old file's, so a change made against the old one is refused.
function test_workspace_file_edits_versions_go_on()
{
	pg_picture_load();

	pg_assert_same(1, pg_file_versions_next_no(0), 'a new file');
	pg_assert_same(5, pg_file_versions_next_no(0, 0, 4), 'a file in the place of one at version 4');
	pg_assert_same(8, pg_file_versions_next_no(7, 0, 4), 'a file with versions of its own counts on from them');
	pg_assert_same(0, pg_file_versions_next_no(5, 4, 4), 'a change made against the old file does not fit');

	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_file_save.php');
	pg_assert_contains("(\$as === 'replace') ? \$newest : 0)", $save, 'the replace hands the old number on');
}
