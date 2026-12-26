<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace tag of another message (<#message:N>,
 * includes/workspace/message_refs.php): a token like the record tags, what
 * a reader of the message's channel sees (sender, time, channel, kind, a
 * short text), what anybody else sees (its number and "You cannot see this
 * message."), a deleted message, the words of ws_plain_text() and the
 * export, the popup behind the same right, and that the tag is no answer.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// What a reader of the channel was given of message 42.
function workspace_message_ref_test_shown(array $over = array())
{
	return ws_message_ref(42, 'shown', array_merge(array(
		'channel_id' => 7, 'channel' => 'sales', 'sender' => 'Ayşe Yılmaz', 'timestamp' => 0,
		'kind' => 'message', 'file_kind' => '', 'poll' => false, 'text' => 'Which picture do you mean?',
	), $over), '/pg/');
}

function test_workspace_message_ref_is_a_tag_kind()
{
	pg_assert_contains('message', ws_tag_type_keys(), 'a tag kind');
	pg_assert_false(in_array('message', ws_record_type_keys(), true), 'not a site record: no change, no drawer, no customer');

	$tokens = ws_tokens('Look at <#message:42> and <#order:7>');
	pg_assert_same(array('sigil' => '#', 'type' => 'message', 'id' => 42), $tokens[0], 'found in a text');
	pg_assert_same('a  b', ws_tokens_normalise('a <@message:42> b'), 'never with @');
	pg_assert_same('<#message:42>', ws_tokens_normalise('<#message:42>'));
}

function test_workspace_message_ref_shown_to_a_reader_of_the_channel()
{
	$ref = workspace_message_ref_test_shown();

	pg_assert_true($ref['known'], 'known');
	pg_assert_false(!empty($ref['gone']), 'not gone');
	pg_assert_same('message', $ref['type']);
	pg_assert_same(lang(array('string' => 'Message #{var:1}', 'vars' => 42)), $ref['label'], 'its number');
	pg_assert_same('/pg/workspace.php?channel=7&message=42', $ref['url'], 'Copy link\'s address');
	pg_assert_same('Ayşe Yılmaz · #sales', $ref['meta'], 'sender and channel');
	pg_assert_same('Ayşe Yılmaz', $ref['message']['sender']);
	pg_assert_same('sales', $ref['message']['channel']);
	pg_assert_same(7, $ref['message']['channel_id']);
	pg_assert_same('message', $ref['message']['kind']);
	pg_assert_same('Which picture do you mean?', $ref['message']['text']);
	pg_assert_same($ref['label'] . ' (' . lang(array('string' => '{var:1} in {var:2}', 'vars' => array('Ayşe Yılmaz', '#sales'))) . ': “Which picture do you mean?”)',
		$ref['plain'], 'the words of push, e-mail and the API');

	$file = workspace_message_ref_test_shown(array('file_kind' => 'image', 'poll' => true, 'kind' => 'decision', 'sender' => '', 'text' => ''));
	pg_assert_same('image', $file['message']['file_kind'], 'a picture says so');
	pg_assert_true($file['message']['poll'], 'a poll says so');
	pg_assert_same('decision', $file['message']['kind']);
	pg_assert_same($file['label'] . ' (#sales)', $file['plain'], 'no sender, no words: the channel alone');
}

function test_workspace_message_ref_text_is_cut()
{
	$long = str_repeat('word ', 100);
	$text = workspace_message_ref_test_shown(array('text' => $long))['message']['text'];

	pg_assert_same(WS_MESSAGE_REF_TEXT, mb_strlen($text), 'cut to its length');
	pg_assert_same('…', mb_substr($text, -1), 'with an ellipsis');
	pg_assert_same('a b', ws_message_ref_cut(" a \n\n b "), 'one line');
}

function test_workspace_message_ref_hidden_from_anybody_else()
{
	$ref = ws_message_ref(42, 'hidden', array('channel' => 'secret', 'sender' => 'Ayşe', 'text' => 'secret words', 'channel_id' => 9), '/pg/');

	pg_assert_false($ref['known'], 'unknown');
	pg_assert_false(!empty($ref['gone']), 'not said to be gone');
	pg_assert_same(lang('You cannot see this message.'), $ref['meta']);
	pg_assert_same('', $ref['url'], 'no way to it');
	pg_assert_false(isset($ref['message']), 'nothing for the popup');
	pg_assert_false(strpos(json_encode($ref), 'secret') !== false, 'nothing of the channel or the words');
	pg_assert_false(strpos(json_encode($ref), 'Ay') !== false, 'nothing of the sender');
	pg_assert_same($ref['label'] . ' (' . lang('You cannot see this message.') . ')', $ref['plain']);
}

function test_workspace_message_ref_gone_says_so()
{
	$ref = ws_message_ref(42, 'gone');

	pg_assert_false($ref['known']);
	pg_assert_true($ref['gone'], 'gone');
	pg_assert_same(lang('This message was deleted.'), $ref['meta']);
	pg_assert_false(isset($ref['message']));
	pg_assert_same($ref['label'] . ' (' . lang('This message was deleted.') . ')', $ref['plain']);
}

// ws_plain_text() reads a message tag as its plain words; every other tag
// keeps its label.
function test_workspace_message_ref_plain_text_words()
{
	$refs = array(
		'message:42' => workspace_message_ref_test_shown(),
		'message:43' => ws_message_ref(43, 'hidden'),
		'order:7'    => array('type' => 'order', 'id' => 7, 'label' => 'Order #1007', 'url' => '', 'meta' => '', 'status' => '', 'known' => true, 'icon' => ''),
	);
	$text = ws_plain_text(array('id' => 1, 'role' => 0), 'See <#message:42>, <#message:43> and <#order:7>', $refs);

	pg_assert_contains($refs['message:42']['plain'], $text, 'the shown message with its words');
	pg_assert_contains($refs['message:43']['plain'], $text, 'the hidden one with its sentence');
	pg_assert_contains('and Order #1007', $text, 'a record tag as before');

	$export = ws_note_export_tokens('See <#message:42>', $refs, 'https://example.com');
	pg_assert_contains('[' . $refs['message:42']['label'] . '](https://example.com/pg/workspace.php?channel=7&message=42)', $export, 'the export links its number');
	pg_assert_contains('“Which picture do you mean?”', $export, 'and keeps its words');
}

// A lone message tag stays a chip: its popup draws the message itself.
function test_workspace_message_ref_no_tag_card()
{
	pg_assert_same('', ws_tag_card_html('<#message:42>', array('message:42' => workspace_message_ref_test_shown())));
}

// The reader's right is the channel's, decided before anything of the
// message is read out; deleted, deleted for the reader and a channel they
// cannot open are told apart; another message tag in the words is not
// followed; nothing is written. Its queries need a database: read from
// source.
function test_workspace_message_ref_resolve_reads_the_channel_right()
{
	$source = pg_test_function_source('ws_message_refs_resolve');

	pg_assert_contains("ws_channels_readable(\$viewer, array_column(\$rows, 'channel_id'))", $source, 'the channels the reader reads');
	pg_assert_contains('ws_can_read_channel($viewer, $row) ? $row : null', pg_test_function_source('ws_channels_readable'), 'the channel\'s own right');
	pg_assert_contains('ws_message_hidden_ids(', $source, 'deleted for the reader');
	pg_assert_contains("\$state = (\$row && empty(\$channels[(int) \$row['channel_id']])) ? 'hidden' : 'gone';", $source, 'a deleted message of a closed channel stays unknown');
	pg_assert_contains("if (\$token['type'] === 'message') {", $source, 'nested message tags are not resolved again');
	pg_assert_contains('ws_thread_parent_channel(', $source, 'a discussion named after its channel');

	foreach (array('INSERT ', 'UPDATE ', 'DELETE ', '_notify', 'ws_event(') as $word) {
		pg_assert_false(strpos($source, $word) !== false, 'reading a tag writes and tells nothing: ' . $word);
	}

	$resolve = pg_test_function_source('ws_refs_resolve');
	pg_assert_contains("ws_message_refs_resolve(\$viewer, \$ids['message'])", $resolve, 'ws_refs_resolve() hands message tags over');
}

// The popup reads the message's payload only after the tag's right.
function test_workspace_message_ref_popup_behind_the_right()
{
	$source = pg_test_function_source('ws_message_ref_popup');
	$right = strpos($source, "if (empty(\$ref['known']))");
	$payload = strpos($source, 'ws_message_payloads(');

	pg_assert_true(($right !== false) && ($payload !== false) && ($right < $payload), 'the right first, then the payload');
	pg_assert_contains("'message' => null", $source, 'nothing for a reader without it');

	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_contains("'ws_message_ref'", $actions, 'a panel action');
	pg_assert_contains("ws_message_ref_popup(\$viewer, (int) (\$request['message_id'] ?? 0))", file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
}

// A reference is no answer and no mention: the mention notifier and the
// application tell take people, departments and applications only.
function test_workspace_message_ref_is_not_a_mention()
{
	pg_assert_same(array(), ws_mentioned_app_ids(ws_tokens('<#message:42>')), 'no application is told');
	pg_assert_contains('<#message:', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api.php'), 'the API names the token');
}

// Where the message was written, as its tag names it: a channel with its
// sign, a discussion by the channel it is about, a direct message (which has
// no name) and a mailbox as the inbox names them.
function test_workspace_message_ref_place_of_each_channel_kind()
{
	pg_assert_same('#sales', ws_message_ref_place(array('kind' => 'public', 'name' => 'sales')));
	pg_assert_same('#secret', ws_message_ref_place(array('kind' => 'private', 'name' => 'secret')));
	pg_assert_same(lang('Direct message'), ws_message_ref_place(array('kind' => 'direct', 'name' => '')), 'a direct message has no name');
	pg_assert_same('Support inbox', ws_message_ref_place(array('kind' => 'mailbox', 'name' => 'Support inbox')), 'a mailbox without the sign');
	pg_assert_same('#sales', ws_message_ref_place(array('kind' => 'thread', 'name' => 'A question'), array('kind' => 'public', 'name' => 'sales')), 'a discussion: its channel');
	pg_assert_same(lang('Direct message'), ws_message_ref_place(array('kind' => 'thread', 'name' => 'A question'), array('kind' => 'direct', 'name' => '')), 'a discussion of a direct message');

	$direct = workspace_message_ref_test_shown(array('channel' => '', 'place' => lang('Direct message')));
	pg_assert_same('Ayşe Yılmaz · ' . lang('Direct message'), $direct['meta'], 'no lone sign in its line');
	pg_assert_same(lang('Direct message'), $direct['message']['place'], 'the card names the place too');
	pg_assert_contains(lang(array('string' => '{var:1} in {var:2}', 'vars' => array('Ayşe Yılmaz', lang('Direct message')))), $direct['plain'], 'nor in its words');
	pg_assert_same('#sales', workspace_message_ref_test_shown()['message']['place'], 'a channel keeps its sign');
}

// Who wrote it reads as the channel draws it: an e-mail's sender, not the
// word "E-mail".
function test_workspace_message_ref_mail_sender()
{
	$source = pg_test_function_source('ws_message_refs_resolve');

	pg_assert_contains('ws_message_rows_senders(', $source, 'the senders as the pinned bar reads them');
	pg_assert_contains('ws_message_row_sender(', $source);
	pg_assert_false(strpos($source, "lang('E-mail')") !== false, 'no fixed word for a mail');
}

// A text kept for other readers (a discussion's title, a task made of a
// message) names a referenced message by its number alone: the words its
// writer could read are no one else's.
function test_workspace_message_ref_numbers_for_kept_texts()
{
	$label = ws_message_ref_label(42);

	pg_assert_same('See ' . $label . ' and <#order:7>', ws_message_refs_as_numbers('See <#message:42> and <#order:7>'));
	pg_assert_same('no tag', ws_message_refs_as_numbers('no tag'));
	pg_assert_same('See ' . $label, ws_plain_line(array('id' => 1, 'role' => 0), ws_message_refs_as_numbers('See <#message:42>'), array()), 'reads as its number');

	pg_assert_contains('ws_plain_excerpt($viewer, ws_app_text_as_read($message[\'body\'], null, null), WS_THREAD_TITLE_MAX, true)', pg_test_function_source('ws_thread_start'), 'a discussion\'s title: every # tag neutral (ws_tag_neutral_label())');
	pg_assert_contains('ws_plain_line($viewer, (string) $body, $refs, false, true)', pg_test_function_source('ws_command_task_reply_title'), 'a task made of a reply: every # tag neutral (ws_tag_neutral_label())');
}

function test_workspace_message_ref_numbers_for_announced_texts()
{
	// A webhook receiver is not a member of anything: a message tag in an
	// announced text reads as its number, never as the referenced words.
	// Every other # tag reads as its kind's word (ws_tag_neutral_label()).
	pg_assert_contains('ws_plain_text($viewer, $body, null, false, true)', pg_test_function_source('ws_message_send'), 'workspace.message.created');
	pg_assert_contains('ws_plain_text($viewer, $clean[\'body\'], null, false, true)', pg_test_function_source('ws_task_note_add'), 'workspace.task.note_added');
}

// The # list's Message kind (ws_message_ref_search()): what is typed decides
// how the channel's messages are looked for.
function test_workspace_message_ref_search_ask()
{
	pg_assert_same(array('by' => 'latest', 'number' => '', 'words' => ''), ws_message_ref_search_ask('  '), 'nothing typed: the latest');
	pg_assert_same(array('by' => 'number', 'number' => '120', 'words' => ''), ws_message_ref_search_ask('120'), 'digits: by number');
	pg_assert_same(array('by' => 'number', 'number' => '120', 'words' => ''), ws_message_ref_search_ask('#120 '), 'with its sign');
	pg_assert_same(array('by' => 'words', 'number' => '', 'words' => 'kupa 12'), ws_message_ref_search_ask(' kupa 12 '), 'words');
	pg_assert_same("CAST(id AS CHAR) LIKE '120%'", ws_message_ref_search_prefix_sql('120'), 'a number starting with the digits');
	pg_assert_same('', ws_message_ref_search_prefix_sql("1' OR 1"), 'digits only');
}

// The rows: only the messages the tag resolves as shown to this reader, in
// the order they were found, each once, as the tag's own message.
function test_workspace_message_ref_search_rows()
{
	$shown = workspace_message_ref_test_shown();
	$other = ws_message_ref(1209, 'shown', array('channel_id' => 7, 'channel' => 'sales', 'sender' => 'Mert Kaya', 'timestamp' => 0, 'text' => 'Offer'), '/pg/');
	$refs = array(
		'message:42'   => $shown,
		'message:1209' => $other,
		// A number in a channel the reader does not read.
		'message:43'   => ws_message_ref(43, 'hidden'),
		// A deleted one, or one the reader deleted for themselves.
		'message:44'   => ws_message_ref(44, 'gone'),
	);

	pg_assert_same(array($shown['message'], $other['message']), ws_message_ref_search_rows($refs, array(42, 43, 44, 1209, 42), 8), 'readable ones only, once each');
	pg_assert_same(array(), ws_message_ref_search_rows($refs, array(43), 8), 'a number in a channel the reader does not read gives nothing');
	pg_assert_same(array(), ws_message_ref_search_rows($refs, array(44), 8), 'a deleted message gives nothing');
	pg_assert_same(array($other['message']), ws_message_ref_search_rows($refs, array(1209, 42), 1), 'cut to its count');
	pg_assert_same(42, $shown['message']['id'], 'the row carries the number the tag is made of');
}

// The channel's right first, before any message is read; a number found in
// another channel is kept only through the tag's own right; words through
// the channel search; nothing written.
function test_workspace_message_ref_search_reads_the_right_first()
{
	$source = pg_test_function_source('ws_message_ref_search');
	$right = strpos($source, 'ws_can_read_channel($viewer, $channel)');
	$read = strpos($source, 'db_');

	pg_assert_true(($right !== false) && ($read !== false) && ($right < $read), 'the channel\'s right first');
	pg_assert_contains('ws_message_refs_resolve($viewer, $ids)', $source, 'every row behind the tag\'s right');
	pg_assert_contains('ws_message_search($viewer, $ask[\'words\'], $channel_id)', $source, 'words: the channel search');
	pg_assert_contains('deleted_at = 0', $source, 'no deleted message');
	pg_assert_contains('LIMIT 10', $source, 'nothing typed: the ten latest');

	foreach (array('INSERT ', 'UPDATE ', 'DELETE ') as $word) {
		pg_assert_false(strpos($source, $word) !== false, 'a search writes nothing: ' . $word);
	}

	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_contains("'ws_message_ref_search'", $actions, 'a panel action');
	pg_assert_contains("ws_message_ref_search(\$viewer, (string) (\$request['q'] ?? ''), (int) (\$request['channel_id'] ?? 0))", file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
	pg_assert_false(in_array('message', ws_record_type_keys(), true), 'still no site record');
}
