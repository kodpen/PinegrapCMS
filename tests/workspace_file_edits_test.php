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
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($actions, "case 'ws_file_text_save':");
	$save = substr($actions, (int) $start, 2000);

	pg_assert_true(strpos($save, "ws_file_edit_stale(\$message, (int) (\$request['file_id'] ?? 0))") !== false, 'the text save checks the version opened');
	pg_assert_true(strpos(substr($actions, (int) strpos($actions, "case 'ws_file_text':"), 1200), "'file_id'") !== false, 'the text read names it');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_true(strpos($js, "api('ws_file_text_save', { message_id: message.id, file_id: data.file_id,") !== false, 'the window sends it');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/file_edits.php');
	$start = strpos($source, 'function ws_message_file_replace(');
	$body = substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);

	pg_assert_true(strpos($body, "AND file_id = '\" . (int) \$message['file_id'] . \"'") !== false, 'the message moves only off the file it was read with');
	pg_assert_true(strpos($body, 'mysqli_affected_rows(') !== false, 'and learns whether it did');
	pg_assert_true(strpos($body, 'ws_upload_discard(') !== false, 'a lost race takes its file back');
	pg_assert_true(strpos($body, 'UPDATE ws_messages') < strpos($body, 'INSERT INTO ws_file_edits'), 'the history row follows the move');
}
