<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Trello board export read as a new channel's board
 * (includes/workspace/board_import_trello.php) and the preview's rows
 * (includes/workspace/board_import.php), on tests/fixtures/trello/board.json.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/board_import_trello.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/board_import.php');

/**
 * The fixture board, read with the site clock in Istanbul.
 *
 * @return array
 */
function ws_board_import_test_fixture()
{
	$text = (string) file_get_contents(dirname(__FILE__) . '/fixtures/trello/board.json');

	return ws_board_import_trello_read($text, array('green' => 'Yeşil'), 'Europe/Istanbul');
}

/**
 * A card of the read board by its title.
 *
 * @param array  $board
 * @param string $title
 * @return array|null
 */
function ws_board_import_test_card($board, $title)
{
	foreach ($board['cards'] as $card) {
		if ($card['title'] === $title) {
			return $card;
		}
	}

	return null;
}

function test_workspace_board_import_trello_reads_the_board()
{
	$read = ws_board_import_test_fixture();

	pg_assert_true($read['ok'], 'the fixture is read');
	pg_assert_same('Website launch', $read['board']['name'], 'the board names the channel');
	pg_assert_same('Everything before the new site goes live', $read['board']['topic'], 'the description is the topic, one line');
	pg_assert_same('trello', $read['board']['source'], 'the source');
}

function test_workspace_board_import_trello_lists_in_order_with_status()
{
	$board = ws_board_import_test_fixture()['board'];

	pg_assert_same(array('li1', 'li2', 'li3'), array_column($board['lists'], 'key'), 'open lists by pos; the archived one is left out');
	pg_assert_same(array('todo', 'doing', 'done'), array_column($board['lists'], 'status'), 'first list to do, "Done" done, the rest in progress');
	pg_assert_same(1, $board['warnings']['archived_lists'], 'the archived list is said');
}

function test_workspace_board_import_trello_status_guess()
{
	pg_assert_same('todo', ws_board_import_status_guess(0, 'Anything'), 'the first list');
	pg_assert_same('done', ws_board_import_status_guess(0, 'Done'), 'a first list named done is done');
	pg_assert_same('done', ws_board_import_status_guess(3, 'Bitti ✓'), 'a Turkish done');
	pg_assert_same('done', ws_board_import_status_guess(2, 'Tamamlandı'), 'Tamamlandı');
	pg_assert_same('todo', ws_board_import_status_guess(2, 'To Do'), 'a later "To Do"');
	pg_assert_same('doing', ws_board_import_status_guess(2, 'Review'), 'anything else');
	pg_assert_same('doing', ws_board_import_status_guess(2, 'Undone things'), 'a word holding "done" is not done');

	// A list named in Turkish capitals is guessed as its lower-case name.
	pg_assert_same('done', ws_board_import_status_guess(3, 'BİTTİ'), 'BİTTİ is done');
	pg_assert_same('done', ws_board_import_status_guess(3, 'YAPILDI'), 'YAPILDI is done');
	pg_assert_same('done', ws_board_import_status_guess(3, 'TAMAMLANDI'), 'TAMAMLANDI is done');
	pg_assert_same('todo', ws_board_import_status_guess(2, 'YAPILACAKLAR'), 'a later YAPILACAKLAR is to do');
	pg_assert_same('done', ws_board_import_status_guess(2, 'FINISHED'), 'an English name in capitals keeps working');
}

function test_workspace_board_import_trello_label_tones_and_names()
{
	$board = ws_board_import_test_fixture()['board'];
	$labels = array();

	foreach ($board['labels'] as $label) {
		$labels[$label['key']] = $label['name'] . '/' . $label['tone'];
	}

	pg_assert_same(array('l1' => 'Urgent/rose', 'l2' => 'Yeşil/green', 'l5' => 'Design/teal', 'l6' => 'No colour/gray'), $labels, 'a nameless label takes its tone\'s name; the same name twice is one label');
	pg_assert_same('amber', ws_board_import_trello_tone('yellow'), 'yellow');
	pg_assert_same('violet', ws_board_import_trello_tone('purple_light'), 'a shade takes its colour\'s tone');
	pg_assert_same('gray', ws_board_import_trello_tone(array('x')), 'not a colour');
}

function test_workspace_board_import_trello_label_names_in_turkish_capitals()
{
	// The channel's labels take İADE for iade and IŞIK for ışık
	// (ws_label_names_same()): the reader makes them one label too, so the
	// second is not refused as a name already taken and its cards keep it.
	$text = json_encode(array(
		'name'   => 'Returns',
		'lists'  => array(array('id' => 'li1', 'name' => 'Inbox', 'pos' => 1)),
		'labels' => array(
			array('id' => 'l1', 'name' => 'İADE', 'color' => 'red'),
			array('id' => 'l2', 'name' => 'iade', 'color' => 'blue'),
			array('id' => 'l3', 'name' => 'IŞIK', 'color' => 'green'),
			array('id' => 'l4', 'name' => 'ışık', 'color' => 'sky'),
			array('id' => 'l5', 'name' => 'kır', 'color' => 'orange'),
			array('id' => 'l6', 'name' => 'KIR', 'color' => 'purple'),
			array('id' => 'l7', 'name' => 'kir', 'color' => 'pink'),
		),
		'cards'  => array(array('id' => 'c1', 'name' => 'A parcel back', 'idList' => 'li1', 'pos' => 1, 'idLabels' => array('l2', 'l4', 'l7'))),
	));
	$board = ws_board_import_trello_read($text, array(), 'UTC')['board'];

	pg_assert_same(array('l1', 'l3', 'l5', 'l7'), array_column($board['labels'], 'key'), 'İADE and iade one label, IŞIK and ışık one, kır and kir two');
	pg_assert_same(array('l1', 'l3', 'l7'), $board['cards'][0]['labels'], 'the card keeps the labels by the one each became');
}

function test_workspace_board_import_trello_cards()
{
	$board = ws_board_import_test_fixture()['board'];

	pg_assert_same(array('Pick the colours', 'Write the texts', 'Old card'), array_column($board['cards'], 'title'), 'cards by pos; one in an archived list and one without a title left out');
	pg_assert_same(1, $board['warnings']['cards_in_archived_lists'], 'the card in an archived list is said');
	pg_assert_same(1, $board['warnings']['cards_without_title'], 'the card without a title is said');

	$card = ws_board_import_test_card($board, 'Pick the colours');

	pg_assert_same('li1', $card['list'], 'its list');
	pg_assert_same(array('l1', 'l5', 'l2'), $card['labels'], 'labels by their kept key, once each; unknown ones dropped');
	pg_assert_same(array('m1'), $card['members'], 'members of the board only');
	pg_assert_same('2026-03-01', $card['start_date'], 'start day');
	pg_assert_same('2026-03-11', $card['due_date'], 'the due time read on the site\'s clock');
	pg_assert_false($card['archived'], 'an open card');

	$old = ws_board_import_test_card($board, 'Old card');

	pg_assert_true($old['archived'], 'an archived card is kept, marked');
	pg_assert_same(null, $old['start_date'], 'a start after the due day goes');
	pg_assert_same(1, $board['counts']['archived'], 'archived cards counted for the switch');
}

function test_workspace_board_import_trello_description()
{
	$board = ws_board_import_test_fixture()['board'];
	$description = ws_board_import_test_card($board, 'Pick the colours')['description'];

	pg_assert_contains("Use _two_ colours\n- light\n- dark @user:12", $description, 'Markdown the workspace\'s way, a tag-shaped text untagged');
	pg_assert_contains("**Steps**\n- [x] Collect samples\n- [ ] Ask the client", $description, 'a checklist under its name, items in order, ticks kept');
	pg_assert_contains("\n\n- [ ] Print", $description, 'a nameless checklist without a heading');
	pg_assert_contains('- File: [palette.png](https://trello.com/1/cards/c1/attachments/a1/download/palette.png)', $description, 'an attachment as a line with its address');
	pg_assert_contains('- File: [brief(1).pdf](https://example.com/brief[1].pdf)', $description, 'an attachment without a name is named by its address; brackets kept out of the link text');
	pg_assert_same('', ws_board_import_test_card($board, 'Write the texts')['description'], 'an empty checklist adds nothing');
}

function test_workspace_board_import_trello_comments()
{
	$board = ws_board_import_test_fixture()['board'];
	$comments = ws_board_import_test_card($board, 'Pick the colours')['comments'];

	pg_assert_same(array('Ayşe Yılmaz', 'Can Demir'), array_column($comments, 'author'), 'oldest first; a writer without a name is found among the members');
	pg_assert_same('Second _note_', $comments[1]['text'], 'a comment\'s Markdown the workspace\'s way');
	pg_assert_same(2, $board['counts']['comments'], 'comments of cards left out are not counted');
}

function test_workspace_board_import_trello_warnings_and_counts()
{
	$board = ws_board_import_test_fixture()['board'];

	pg_assert_same(1, $board['warnings']['covers'], 'covers');
	pg_assert_same(1, $board['warnings']['custom_fields'], 'custom fields');
	pg_assert_same(1, $board['warnings']['votes'], 'votes');
	pg_assert_same(array('lists' => 3, 'cards' => 3, 'archived' => 1, 'labels' => 4, 'members' => 2, 'checklists' => 3, 'comments' => 2, 'attachments' => 2), $board['counts'], 'the counts');
}

function test_workspace_board_import_trello_refusals()
{
	pg_assert_same('not_json', ws_board_import_trello_read('{nope')['error'], 'not JSON');
	pg_assert_same('not_trello', ws_board_import_trello_read('{"name":"x"}')['error'], 'JSON without lists and cards');
	pg_assert_same('no_lists', ws_board_import_trello_read('{"name":"x","lists":[{"id":"a","closed":true}],"cards":[]}')['error'], 'only archived lists');

	$lists = array();

	for ($i = 0; $i < WS_BOARD_IMPORT_LISTS_MAX + 1; $i++) {
		$lists[] = array('id' => 'l' . $i, 'name' => 'List ' . $i, 'pos' => $i);
	}

	$read = ws_board_import_trello_read(json_encode(array('name' => 'x', 'lists' => $lists, 'cards' => array())));
	pg_assert_same('too_many_lists', $read['error'], 'more lists than columns');
	pg_assert_same(WS_BOARD_IMPORT_LISTS_MAX + 1, $read['count'], 'with the count');

	$cards = array_fill(0, WS_BOARD_IMPORT_CARDS_MAX + 1, array('id' => 'c', 'name' => 'c', 'idList' => 'l0'));
	$read = ws_board_import_trello_read(json_encode(array('name' => 'x', 'lists' => array($lists[0]), 'cards' => $cards)));
	pg_assert_same('too_many_cards', $read['error'], 'more cards than an import takes');

	pg_assert_true(ws_board_import_trello_read("\xEF\xBB\xBF" . '{"name":"x","lists":[{"id":"a"}],"cards":[]}')['ok'], 'a BOM is dropped');
}

function test_workspace_board_import_member_guess()
{
	$people = array(
		array('id' => 4, 'name' => 'Ayse Yilmaz', 'username' => 'ayse'),
		array('id' => 5, 'name' => 'Can Demir', 'username' => 'can'),
		array('id' => 6, 'name' => 'Can Demir', 'username' => 'cand'),
	);

	pg_assert_same(4, ws_board_import_member_guess(array('name' => 'Ayşe Yılmaz', 'username' => 'x'), $people), 'by name, Turkish letters folded');
	pg_assert_same(6, ws_board_import_member_guess(array('name' => 'Can Demir', 'username' => 'cand'), $people), 'two by name, so by username');
	pg_assert_same(0, ws_board_import_member_guess(array('name' => 'Can Demir', 'username' => 'zz'), $people), 'two by name and none by username: nobody');
	pg_assert_same(0, ws_board_import_member_guess(array('name' => '', 'username' => ''), $people), 'no name: nobody');
}

function test_workspace_board_import_preview_rows()
{
	$board = ws_board_import_test_fixture()['board'];
	$rows = ws_board_import_preview_rows($board, array(array('id' => 4, 'name' => 'Ayse Yilmaz', 'username' => 'ayse')), array('todo' => 'To do', 'doing' => 'In progress', 'waiting' => 'Waiting', 'done' => 'Done', 'cancelled' => 'Cancelled'));

	pg_assert_same(array(1, 1, 0), array_column($rows['lists'], 'cards'), 'cards a list; an archived card never goes to its list');
	pg_assert_same(array(4, 0), array_column($rows['members'], 'person'), 'the member matched, the other given to nobody');
	pg_assert_same(array(1, 1), array_column($rows['members'], 'cards'), 'cards a member');
	pg_assert_same(array('todo', 'doing', 'waiting', 'done'), array_column($rows['statuses'], 'value'), 'every status but Cancelled');
}

function test_workspace_board_import_files_of_an_upload()
{
	pg_assert_same(array(), ws_board_import_files(null), 'no field');
	$files = ws_board_import_files(array('name' => array('a.json', ''), 'tmp_name' => array('/tmp/x', ''), 'size' => array(3, 0), 'error' => array(UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE)));
	pg_assert_same(1, count($files), 'an empty part left out');
	pg_assert_same('a.json', $files[0]['name'], 'the file');
	pg_assert_same(1, count(ws_board_import_files(array('name' => 'b.json', 'tmp_name' => '/tmp/y', 'size' => 1, 'error' => UPLOAD_ERR_OK))), 'a single field');
}
