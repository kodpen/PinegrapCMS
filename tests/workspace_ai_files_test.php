<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI reading a message's file (includes/workspace/
 * ai_files.php): the kind each file is read as, the text cut to its limit,
 * an Office file's text, a PDF carried as a file part and given its bytes
 * only when sent, and the rule that sends back once an answer to a request
 * whose files were never read. Reading a file needs the database and is
 * held in source here.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_ai_file_read_as()
{
	pg_assert_same('text', ws_ai_file_read_as('notes.txt'));
	pg_assert_same('text', ws_ai_file_read_as('README.MD'));
	pg_assert_same('office', ws_ai_file_read_as('budget.xlsx'));
	pg_assert_same('office', ws_ai_file_read_as('letter.docx'));
	pg_assert_same('office', ws_ai_file_read_as('deck.pptx'));
	pg_assert_same('office', ws_ai_file_read_as('list.csv'), 'a csv is read as a sheet');
	pg_assert_same('pdf', ws_ai_file_read_as('offer.PDF'));
	pg_assert_same('picture', ws_ai_file_read_as('screen.png'));
	pg_assert_same('', ws_ai_file_read_as('archive.zip'));
	pg_assert_same('', ws_ai_file_read_as('clip.mp4'));
}

function test_workspace_ai_file_text_cut()
{
	pg_assert_same(array('text' => 'abc', 'cut' => false), ws_ai_file_text_cut('abc', 10));
	pg_assert_same(array('text' => 'abcde', 'cut' => true), ws_ai_file_text_cut('abcdefgh', 5));
	pg_assert_same(array('text' => 'çğış', 'cut' => true), ws_ai_file_text_cut('çğışöü', 4), 'cut by characters, not bytes');
}

// A tool's answer reaches the model cut at 12,000 characters
// (ws_ai_tool_message()), so the text is cut under that and says so: cut
// false on a file the model saw a part of let a change write the part back
// as the whole file.
function test_workspace_ai_file_text_fits_the_answer()
{
	$answer = array('message' => 51, 'name' => 'notes.txt', 'version' => 'v1');
	$whole = ws_ai_file_text_answer($answer, 'text', "One\nTwo");

	pg_assert_same(array('message' => 51, 'name' => 'notes.txt', 'version' => 'v1', 'kind' => 'text', 'text' => "One\nTwo", 'cut' => false), $whole, 'a short file whole');

	foreach (array(str_repeat('a', 15000), str_repeat("ş\t1\n", 3500), str_repeat('"q" ', 3500)) as $text) {
		$cut = ws_ai_file_text_answer($answer, 'text', $text);
		$told = ws_ai_tool_message('c1', $cut);

		pg_assert_same(true, $cut['cut'], 'said to be cut');
		pg_assert_contains('first part', $cut['note'], 'in words too');
		pg_assert_false(strpos($told['content'], '…[cut]') !== false, 'and nothing is lost after it');
		pg_assert_true(strpos($text, $cut['text']) === 0, 'the start of the file');
		pg_assert_true(mb_strlen($told['content']) > 10000, 'as much as fits');
	}
}

function test_workspace_ai_file_office_text()
{
	$sheet = ws_ai_file_office_text(array('sheets' => array(
		array('name' => 'Prices', 'rows' => array(
			array('n' => 1, 'cells' => array(0 => 'Item', 1 => 'Price')),
			array('n' => 2, 'cells' => array(0 => 'Tea', 2 => '40')),
		)),
	)));
	pg_assert_same("# Sheet: Prices\n1\tItem\tPrice\n2\tTea\t\t40", $sheet);

	$document = ws_ai_file_office_text(array('html' => '<h1>Offer</h1><p>Dear customer,</p><ul><li>One</li></ul>'));
	pg_assert_same("# Offer\nDear customer,\n- One", $document);

	$slides = ws_ai_file_office_text(array('slides' => array(
		array('n' => 1, 'title' => 'Plan', 'items' => array(array('type' => 'text', 'text' => 'Start', 'level' => 0), array('type' => 'picture', 'alt' => 'logo')), 'notes' => array('Say hello')),
	)));
	pg_assert_same("# Slide 1: Plan\nStart\n[picture: logo]\nNotes: Say hello", $slides);

	pg_assert_same('', ws_ai_file_office_text(array()), 'nothing read, no text');
}

function test_workspace_ai_file_pdf_part_and_expand()
{
	$part = ws_ai_file_pdf_part(51, 'offer.pdf');
	pg_assert_same(array('type' => 'file', 'file' => array('filename' => 'offer.pdf', 'pg_message' => 51)), $part);

	$payload = array('model' => 'm', 'messages' => array(
		array('role' => 'user', 'content' => 'plain'),
		array('role' => 'user', 'content' => array(array('type' => 'text', 'text' => 'Files:'), $part)),
	));

	$read = function ($id) {
		return ($id === 51) ? '%PDF-1.4' : null;
	};
	$sent = ws_ai_file_parts_expand($payload, $read);
	pg_assert_same('plain', $sent['messages'][0]['content'], 'a text message is left alone');
	pg_assert_same(array('type' => 'file', 'file' => array('filename' => 'offer.pdf', 'file_data' => 'data:application/pdf;base64,' . base64_encode('%PDF-1.4'))), $sent['messages'][1]['content'][1]);

	$gone = ws_ai_file_parts_expand($payload, function ($id) {
		return null;
	});
	pg_assert_same('text', $gone['messages'][1]['content'][1]['type'], 'a file gone since is said in words');
	pg_assert_true(strpos($gone['messages'][1]['content'][1]['text'], 'offer.pdf') !== false, 'naming it');
}

function test_workspace_ai_file_parts_flush()
{
	$state = array('messages' => array(array('role' => 'user', 'content' => 'x')));
	ws_ai_file_parts_flush($state);
	pg_assert_same(1, count($state['messages']), 'nothing due, nothing added');

	$state['file_parts_due'] = array(ws_ai_file_pdf_part(51, 'offer.pdf'));
	ws_ai_file_parts_flush($state);
	pg_assert_same(2, count($state['messages']));
	pg_assert_same('user', $state['messages'][1]['role']);
	pg_assert_same('text', $state['messages'][1]['content'][0]['type']);
	pg_assert_same('file', $state['messages'][1]['content'][1]['type']);
	pg_assert_true(empty($state['file_parts_due']), 'shown once');
}

function test_workspace_ai_files_unread_note()
{
	$files = array(array('message_id' => 50, 'file_id' => 95, 'name' => 'plan.pdf', 'kind' => 'pdf'));

	pg_assert_same('', ws_ai_files_unread_note(array(), array()), 'no file, passes');
	pg_assert_same('', ws_ai_files_unread_note($files, array('files_read' => true)), 'read, passes');
	pg_assert_same('', ws_ai_files_unread_note($files, array('files_warned' => true)), 'said once');

	$note = ws_ai_files_unread_note($files, array());
	pg_assert_true(strpos($note, 'read_file') !== false, 'names the tool');
	pg_assert_true(strpos($note, 'plan.pdf (pdf, message 50)') !== false, 'names the file');
	pg_assert_true(strpos($note, 'GET ') === false, 'no route');
}

function test_workspace_ai_files_wired()
{
	$ai = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
	pg_assert_true(in_array('read_file', ws_ai_tool_names(), true), 'read_file is a tool name');
	pg_assert_true(strpos($ai, '$tools[] = ws_ai_file_tool($tool);') !== false, 'offered');
	pg_assert_true(strpos($ai, "case 'read_file':") !== false, 'run');
	pg_assert_true(strpos($ai, 'ws_ai_file_parts_expand($payload)') !== false, 'a PDF\'s bytes added when sent');
	pg_assert_true(strpos($ai, 'ws_ai_file_parts_flush($state);') !== false, 'parts shown after the turn');
	pg_assert_true(strpos($ai, 'ws_ai_files_answer_note($row, $state)') !== false, 'the answer sent back once');

	$parity = ws_ai_parity();
	pg_assert_true(in_array('read_file', $parity['files']['tools'], true), 'the register holds it');
}

// The brief leaves a picture out of the files to read, as the model is shown
// it (ai_images.php), and read_file refuses one: an answer about a photo was
// still sent back for it, with the order to say that it cannot be read.
function test_workspace_ai_files_a_picture_is_not_to_be_read()
{
	$message = array('id' => 50, 'file_id' => 95, 'file_name' => 'shelf.jpg', 'file_group' => 0, 'deleted_at' => 0);
	pg_assert_same(array(), ws_ai_files_to_read($message, array()), 'a picture alone');
	pg_assert_same('', ws_ai_files_unread_note(ws_ai_files_to_read($message, array()), array()), 'its answer passes');

	$group = array(
		array('id' => 50, 'file_id' => 95, 'file_name' => 'shelf.jpg', 'file_group' => 50, 'deleted_at' => 0),
		array('id' => 51, 'file_id' => 96, 'file_name' => 'offer.pdf', 'file_group' => 50, 'deleted_at' => 0),
	);
	$files = ws_ai_files_to_read($group[0], $group);
	pg_assert_same(array(51), array_column($files, 'message_id'), 'of files sent together, the others');
	pg_assert_same(array(50), array_column(ws_ai_files_to_read(array('file_name' => 'list.csv') + $message, array()), 'message_id'), 'a file is read');
}

// A .csv is read as a sheet, but changed as a text file: without its version
// a change saved over it was always refused as changed since, and without its
// separator a semicolon file would be written back with another one.
function test_workspace_ai_file_csv_can_be_written_back()
{
	$path = tempnam(sys_get_temp_dir(), 'pg_ai_csv_');
	file_put_contents($path, "Ad;Tutar\nElma;1,50\n");
	$read = pg_office_read($path, 'liste.csv');
	$facts = ws_ai_file_sheet_facts($path, 'liste.csv', $read);

	pg_assert_same(pg_office_version($path), $facts['version']);
	pg_assert_same(';', $facts['separator']);
	pg_assert_same('', ws_ai_wf_text_version_refusal(true, $facts['version'], pg_office_version($path)), 'saved over with it');
	pg_assert_same(array(), ws_ai_file_sheet_facts($path, 'liste.xlsx', array('sheets' => array())), 'a workbook has its own (ws_ai_wf_read_extra())');
	@unlink($path);

	pg_assert_contains('ws_ai_file_sheet_facts($path, $name, $read)', pg_test_function_source('ws_ai_file_tool_run'));
}

// The reader stops at its own limits (200 columns): what it left out is not
// a file read whole, so no change may write it back as one.
function test_workspace_ai_file_cut_by_the_reader_is_cut()
{
	$answer = ws_ai_file_text_answer(array('name' => 'wide.csv', 'truncated_by_reader' => true), 'office', "1\ta\tb");
	pg_assert_same(true, $answer['cut']);
	pg_assert_contains('Only the first part', $answer['note']);
	pg_assert_same("1\ta\tb", $answer['text']);

	$whole = ws_ai_file_text_answer(array('name' => 'list.csv', 'truncated_by_reader' => false), 'office', "1\ta\tb");
	pg_assert_same(false, $whole['cut']);
}

// A locked PDF, or a file that is none, sent as a document is refused by the
// model's service with the whole request: it is said in words instead.
function test_workspace_ai_file_pdf_refusal()
{
	pg_assert_same('', ws_ai_file_pdf_refusal("%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF"));
	pg_assert_same('', ws_ai_file_pdf_refusal("\r\n%PDF-1.7\n<< /EncryptMetadata false >>\n(About /Encryption)"), 'a word is no lock');
	pg_assert_contains('locked', ws_ai_file_pdf_refusal("%PDF-1.4\ntrailer\n<< /Root 1 0 R /Encrypt 9 0 R >>\n%%EOF"));
	pg_assert_contains('locked', ws_ai_file_pdf_refusal("%PDF-1.4\ntrailer\n<</Encrypt<</Filter/Standard>>/Root 1 0 R>>"));
	pg_assert_contains('not a PDF', ws_ai_file_pdf_refusal('<html>Sign in</html>'));

	pg_assert_contains('ws_ai_file_pdf_refusal(', pg_test_function_source('ws_ai_file_tool_run'));
}

// A scanned document holds pictures alone: an empty text said nothing of
// that, and the answer could call the file empty.
function test_workspace_ai_file_without_text_says_so()
{
	$scan = ws_ai_file_text_answer(array('name' => 'scan.docx'), 'office', " \n");
	pg_assert_contains('no text', $scan['note']);
	pg_assert_contains('pictures', $scan['note'], 'an Office file may hold pictures');
	pg_assert_same(false, $scan['cut']);

	pg_assert_contains('no text', ws_ai_file_text_answer(array('name' => 'scan.docx'), 'office', "[p 0] \n\n[p 1] ")['note'], 'empty paragraphs are numbered, and still no text');

	$empty = ws_ai_file_text_answer(array('name' => 'notes.txt'), 'text', '');
	pg_assert_contains('empty', $empty['note']);
	pg_assert_false(isset(ws_ai_file_text_answer(array('name' => 'notes.txt'), 'text', 'Hi')['note']));
}

// A Word file's paragraphs are changed by the [p N] numbers read_file gives
// (the guide of message_file): read without their places, none had a number,
// so a paragraph could only be guessed at.
function test_workspace_ai_file_docx_paragraphs_are_numbered()
{
	$path = tempnam(sys_get_temp_dir(), 'pg_ai_docx_');
	unlink($path);
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE);
	$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
	$zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Hello</w:t></w:r></w:p><w:p><w:r><w:t>Goodbye</w:t></w:r></w:p></w:body></w:document>');
	$zip->close();

	$read = ws_ai_file_office_read($path, 'letter.docx');
	$extra = ws_ai_wf_read_extra($path, 'letter.docx', $read);
	pg_assert_same("[p 0] Hello\n[p 1] Goodbye", $extra['text']);
	@unlink($path);

	$missing = ws_ai_file_office_read('', 'letter.docx');
	pg_assert_same(false, $missing['ok'], 'a file that is gone');
	pg_assert_contains('ws_ai_file_office_read($path, $name)', pg_test_function_source('ws_ai_file_tool_run'));
}

// read_file as it runs, its rows standing in: file 7362 is carried by
// message 812 of a channel the asker reads and by 900 of one they do not,
// 7363 by 900 alone, 7364 is a picture of message 813, 7365 is in Files.
function workspace_ai_file_number_run($number, $known, $set = array())
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$source = "namespace ws_ai_file_number_test;\n"
			. 'function ws_ai_app() { return array("scopes" => array("workspace:read")); }'
			. 'function ws_messages() { return array(812 => array(7362, 1, "note.txt"), 813 => array(7364, 1, "photo.png"), 900 => array(7362, 2, "note.txt"), 901 => array(7363, 2, "note.txt")); }'
			. 'function ws_message($id) { $row = ws_messages()[$id] ?? null; return $row ? array("id" => $id, "file_id" => $row[0], "channel_id" => $row[1], "file_name" => $row[2], "deleted_at" => 0) : null; }'
			. 'function ws_channel($id) { return array("id" => $id); }'
			. 'function ws_talk_whole($asker, $channel, $row) { return $channel; }'
			. 'function ws_talk_message_put_away($message, $channel) { return false; }'
			. 'function ws_ai_file_channel_reached($asker, $channel) { return $channel["id"] === 1; }'
			. 'function ws_ai_readable_types($asker) { return $GLOBALS["waf_types"]; }'
			. 'function ws_ai_file_of_talk($asker, $type, $id) { return $GLOBALS["waf_talk"]; }'
			. 'function ws_refs_resolve($asker, $tags) { return array("file:" . $tags[0]["id"] => array("known" => in_array($tags[0]["id"], $GLOBALS["waf_known"], true))); }'
			. 'function db_values($sql) { preg_match("/file_id = \'([0-9]+)\'/", $sql, $match); return array_reverse(array_keys(array_filter(ws_messages(), function ($row) use ($match) { return $row[0] === (int) $match[1]; }))); }'
			. 'function ws_file_text_read($id) { return "the words of " . $id; }'
			. 'function ws_ai_file_path($id) { return ""; }'
			. 'function ws_ai_file_read_mark($row, &$state, $id) { }';

		foreach (array('ws_ai_file_tool_run', 'ws_ai_file_message', 'ws_ai_file_number_says') as $function) {
			$source .= "\n" . pg_test_function_source($function);
		}

		eval($source);
	}

	$GLOBALS['waf_known'] = $known;
	$GLOBALS['waf_types'] = $set['types'] ?? array('file' => 'File');
	$GLOBALS['waf_talk'] = $set['talk'] ?? false;
	$state = array();
	$answer = ws_ai_file_number_test\ws_ai_file_tool_run(array('id' => 9, 'channel_id' => 1) + ($set['row'] ?? array()), $state, array('id' => 5), array('message' => $number));
	unset($GLOBALS['waf_known'], $GLOBALS['waf_types'], $GLOBALS['waf_talk']);

	return $answer;
}

function test_workspace_ai_file_number_names_the_way()
{
	$plain = 'No file you may read is carried by message 7362.';
	$answer = workspace_ai_file_number_run(7362, array(7362));
	pg_assert_same($plain . ' 7362 is a file\'s number, not a message\'s: call read_file with message 812.', $answer['error'], 'the message of the asker\'s channel, not the other one');
	pg_assert_contains('the words of 7362', (string) json_encode(workspace_ai_file_number_run(812, array(7362))), 'and that way leads to the file');

	foreach (array(7363 => 'its message is in a channel the asker does not read', 7364 => 'a picture is no matter of read_file', 7365 => 'in Files, in no message') as $number => $why) {
		pg_assert_contains(' call read_record with type file, id ' . $number . '.', workspace_ai_file_number_run($number, array($number))['error'], $why);
	}
}

// One sentence for a file that is not there and for one that is kept from
// the asker or from this answer, so the refusal tells nothing.
function test_workspace_ai_file_number_tells_nothing_of_others()
{
	$plain = 'No file you may read is carried by message 7362.';

	pg_assert_same(array('error' => $plain), workspace_ai_file_number_run(7362, array()), 'a file the asker may not open');
	pg_assert_same(array('error' => 'No file you may read is carried by message 999999.'), workspace_ai_file_number_run(999999, array()), 'no such file');
	pg_assert_same(array('error' => $plain), workspace_ai_file_number_run(7362, array(7362), array('talk' => true)), 'a file of a talk, for an answer others read');
	pg_assert_same(array('error' => 'No file you may read is carried by message 7363.'), workspace_ai_file_number_run(7363, array(7363), array('types' => array())), 'files are no kind this application reads');
	pg_assert_contains(' call read_file with message 812.', workspace_ai_file_number_run(7362, array(7362), array('types' => array()))['error'], 'the message is read without that permission');
	pg_assert_same(array('error' => $plain), workspace_ai_file_number_run(7362, array(7362), array('row' => array('assist_job_id' => 3))), 'a flow\'s job has its own list of records');
	pg_assert_same(array('error' => 'No file you may read is carried by message 0.'), workspace_ai_file_number_run(0, array(0)), 'no number');
}
