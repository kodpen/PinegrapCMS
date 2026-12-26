<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Trello board export read as a new channel's board
 * (includes/workspace/board_import_trello.php) and the preview's rows
 * (includes/workspace/board_import.php), on tests/fixtures/trello/board.json, and its
 * custom fields on fields.json beside it.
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
	pg_assert_true(!isset($board['warnings']['custom_fields']), 'custom fields are kept, not warned of');
	pg_assert_same(1, $board['warnings']['votes'], 'votes');
	pg_assert_same(array('lists' => 3, 'cards' => 3, 'archived' => 1, 'labels' => 4, 'members' => 2, 'fields' => 1, 'checklists' => 3, 'comments' => 2, 'attachments' => 2), $board['counts'], 'the counts');
}

/**
 * The fixture board with custom fields, read with the site clock in Istanbul.
 *
 * @return array
 */
function ws_board_import_test_fields_board()
{
	return ws_board_import_trello_read((string) file_get_contents(dirname(__FILE__) . '/fixtures/trello/fields.json'), array(), 'Europe/Istanbul')['board'];
}

/**
 * A board of one list, its custom fields and cards.
 *
 * @param array   $custom
 * @param array[] $items  a card's customFieldItems each
 * @param string  $zone
 * @return array the reader's board
 */
function ws_board_import_test_with_fields($custom, $items, $zone = 'UTC')
{
	$cards = array();

	foreach ($items as $index => $card_items) {
		$cards[] = array('id' => 'c' . $index, 'name' => 'Card ' . $index, 'idList' => 'li1', 'pos' => $index, 'customFieldItems' => $card_items);
	}

	$read = ws_board_import_trello_read(json_encode(array('name' => 'x', 'lists' => array(array('id' => 'li1', 'name' => 'Inbox')), 'cards' => $cards, 'customFields' => $custom)), array(), $zone);

	return $read['board'];
}

function test_workspace_board_import_trello_custom_fields()
{
	$board = ws_board_import_test_fields_board();
	$fields = array_column($board['fields'], null, 'key');

	pg_assert_same(array('f1', 'f2', 'f3', 'f4', 'f5'), array_column($board['fields'], 'key'), 'in the board\'s order; an unknown type and a list without choices left out');
	pg_assert_same(array('status', 'number', 'text', 'date', 'checkbox'), array_column($board['fields'], 'type'), 'a list is a status, the rest keep their type');
	pg_assert_same('Stage one', $fields['f1']['name'], 'a name on one line');
	pg_assert_same('BUDGET (2)', $fields['f3']['name'], 'a second field of one name keeps its values under a number');
	pg_assert_same(ws_task_field_types()['date'], $fields['f4']['name'], 'a field without a name is called by its type');
	pg_assert_same(array(true, false, true, false, true), array_column($board['fields'], 'on_card'), 'on the card as on Trello\'s front; a file that does not say it, as a new field');
	pg_assert_same(5, $board['counts']['fields'], 'counted for the preview');
	pg_assert_same(2, $board['warnings']['fields_unusable'], 'the ones left out are said');
	pg_assert_same(array(
		array('key' => 's1', 'label' => 'Draft', 'color' => ''),
		array('key' => 's2', 'label' => 'Review', 'color' => ws_label_tone_colour('rose')),
		array('key' => 's3', 'label' => '—', 'color' => ws_label_tone_colour('teal')),
	), $fields['f1']['options']['choices'], 'the choices in order, one a name, their colour the nearest tone');
}

function test_workspace_board_import_trello_custom_field_values()
{
	$board = ws_board_import_test_fields_board();

	pg_assert_same(array('f1' => 's2', 'f2' => -1250.75, 'f3' => 'Ask @user:12', 'f4' => '2026-03-11 00:30', 'f5' => true), ws_board_import_test_card($board, 'First')['fields'], 'each value as its field keeps it: the second "Review" is the first, a date on the site\'s clock');
	pg_assert_same(array(), ws_board_import_test_card($board, 'Second')['fields'], 'nothing that cannot be kept; an unticked box and an emptied field hold nothing');
	pg_assert_same(4, $board['warnings']['field_values_left'], 'a choice and a field not in the file, a number too large and a date not understood are said');
	pg_assert_same(array('f2' => 0.0), ws_board_import_test_card($board, 'Archived')['fields'], 'an archived card keeps its values, a nought among them');
	pg_assert_same(array(), ws_board_import_test_card($board, 'Half')['fields'], 'a broken part costs nothing else');
	pg_assert_true(!isset($board['warnings']['field_values_cut']), 'none was shortened');
}

function test_workspace_board_import_trello_custom_fields_missing_or_broken()
{
	foreach (array(null, 'x', array(), array(5, null, array('id' => 'f'))) as $custom) {
		$board = ws_board_import_test_with_fields($custom, array(array(array('idCustomField' => 'f', 'value' => array('text' => 'kept nowhere')))));

		pg_assert_same(array(), $board['fields'], 'no field');
		pg_assert_same(1, $board['warnings']['field_values_left'], 'its value is said');
		pg_assert_same(1, count($board['cards']), 'the card comes');
	}
}

function test_workspace_board_import_trello_custom_fields_past_the_limit()
{
	$custom = array();

	for ($i = 1; $i <= WS_TASK_FIELDS_MAX + 2; $i++) {
		$custom[] = array('id' => 'f' . $i, 'name' => 'Field ' . $i, 'type' => 'text', 'pos' => $i);
	}

	$last = WS_TASK_FIELDS_MAX + 2;
	$board = ws_board_import_test_with_fields($custom, array(array(array('idCustomField' => 'f' . $last, 'value' => array('text' => 'used')))));
	$keys = array_column($board['fields'], 'key');

	pg_assert_same(WS_TASK_FIELDS_MAX, count($keys), 'a channel\'s limit');
	pg_assert_same('f' . $last, end($keys), 'a field a card uses comes before one none does');
	pg_assert_same('f' . ($last - 3), $keys[count($keys) - 2], 'the rest in the board\'s order');
	pg_assert_same(2, $board['warnings']['fields_over'], 'the ones left out are said');
	pg_assert_same(array('f' . $last => 'used'), $board['cards'][0]['fields'], 'its value is kept');

	// Every field in use: the last ones and their values stay out.
	$items = array();

	foreach ($custom as $field) {
		$items[] = array('idCustomField' => $field['id'], 'value' => array('text' => 'v'));
	}

	$board = ws_board_import_test_with_fields($custom, array($items));

	pg_assert_same('f' . WS_TASK_FIELDS_MAX, array_column($board['fields'], 'key')[WS_TASK_FIELDS_MAX - 1], 'the first ones');
	pg_assert_same(2, $board['warnings']['field_values_left'], 'the values of the others are said');
}

function test_workspace_board_import_trello_choices_past_the_limit()
{
	$most = ws_wtable_limits()['statuses'];
	$options = array();

	for ($i = 1; $i <= $most + 3; $i++) {
		$options[] = array('id' => 'o' . $i, 'value' => array('text' => 'Choice ' . $i), 'pos' => $i);
	}

	$board = ws_board_import_test_with_fields(array(array('id' => 'f', 'name' => 'Stage', 'type' => 'list', 'options' => $options)), array(array(array('idCustomField' => 'f', 'idValue' => 'o' . ($most + 3)))));
	$choices = $board['fields'][0]['options']['choices'];

	pg_assert_same($most, count($choices), 'as many as a status takes');
	pg_assert_same('Choice ' . ($most + 3), $choices[$most - 1]['label'], 'a choice a card holds comes before one none does');
	pg_assert_same(array('f' => 's' . $most), $board['cards'][0]['fields'], 'its value is kept');
	pg_assert_same(3, $board['warnings']['field_choices_over'], 'the ones left out are said');

	// Two long options that differ only past a choice's length stay two.
	$long = str_repeat('ü', 70);
	$board = ws_board_import_test_with_fields(array(array('id' => 'f', 'name' => 'Stage', 'type' => 'list', 'options' => array(
		array('id' => 'a', 'value' => array('text' => $long . 'a')), array('id' => 'b', 'value' => array('text' => $long . 'b')),
	))), array(array(array('idCustomField' => 'f', 'idValue' => 'b'))));

	pg_assert_same(array(str_repeat('ü', 60), str_repeat('ü', 56) . ' (2)'), array_column($board['fields'][0]['options']['choices'], 'label'), 'cut and told apart');
	pg_assert_same(array('f' => 's2'), $board['cards'][0]['fields'], 'the card keeps its own');
}

function test_workspace_board_import_trello_field_figures()
{
	$value = function ($number) {
		$board = ws_board_import_test_with_fields(array(array('id' => 'f', 'name' => 'N', 'type' => 'number')), array(array(array('idCustomField' => 'f', 'value' => array('number' => $number)))));

		return array($board['cards'][0]['fields']['f'] ?? null, $board['warnings']['field_values_left'] ?? 0, $board['warnings']['field_values_cut'] ?? 0);
	};

	pg_assert_same(array(12.5, 0, 0), $value('12.5'), 'a point');
	pg_assert_same(array(-0.000001, 0, 0), $value('-0.000001'), 'six places');
	pg_assert_same(array(0.333333, 0, 1), $value('0.3333333333'), 'more places are rounded, and said');
	pg_assert_same(array(12.5, 0, 0), $value('12.50000000000'), 'noughts at the end are no places');
	pg_assert_same(array(1500.0, 0, 0), $value('1.5e3'), 'an exponent');
	pg_assert_same(array(999999999999999.0, 0, 0), $value('999999999999999'), 'the largest');
	pg_assert_same(array(0, 1), array_slice($value('123456789012.345678'), 1), 'more digits than a number holds are kept as near as it does, and said');
	pg_assert_same(array(null, 1, 0), $value('1000000000000000'), 'too large is left out, and said');
	pg_assert_same(array(null, 1, 0), $value('-1e300'), 'as is a negative one');
	pg_assert_same(array(null, 1, 0), $value('12,5'), 'no figure');
	pg_assert_same(array(null, 1, 0), $value(array('x')), 'nor a list');
	pg_assert_same(array(7.25, 0, 0), $value(7.25), 'a number not written as text');
}

function test_workspace_board_import_trello_field_dates_and_texts()
{
	$date = array('id' => 'd', 'name' => 'When', 'type' => 'date');
	$items = array(array(array('idCustomField' => 'd', 'value' => array('date' => '2026-06-30T22:00:00.000Z'))));

	$board = ws_board_import_test_with_fields(array($date), $items, 'Europe/Berlin');
	pg_assert_same(array(false, '2026-07-01'), array($board['fields'][0]['options']['time'], $board['cards'][0]['fields']['d']), 'midnight on the site\'s clock is a day');

	$board = ws_board_import_test_with_fields(array($date), $items, 'America/New_York');
	pg_assert_same(array(true, '2026-06-30 18:00'), array($board['fields'][0]['options']['time'], $board['cards'][0]['fields']['d']), 'another hour keeps the time');

	$most = ws_wtable_limits()['text'];
	$board = ws_board_import_test_with_fields(array(array('id' => 't', 'name' => 'T', 'type' => 'text')), array(array(array('idCustomField' => 't', 'value' => array('text' => str_repeat('字', $most + 5))))));
	$kept = $board['cards'][0]['fields']['t'];

	pg_assert_same(array($most, '…'), array(mb_strlen($kept, 'UTF-8'), mb_substr($kept, -1, 1, 'UTF-8')), 'a longer text is cut to fit and ends with "…"');
	pg_assert_same(1, $board['warnings']['field_values_cut'], 'and is said');
}

function test_workspace_board_import_warning_lines_name_every_code()
{
	$codes = array('fields_over', 'fields_unusable', 'field_choices_over', 'field_values_left', 'field_values_cut');

	pg_assert_same(5, count(array_unique(ws_board_import_warning_lines(array_fill_keys($codes, 2)))), 'a sentence of its own each');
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

// The lists count open cards alone, so the line that counts them all says
// how many are archived.
function test_workspace_board_import_summary_says_the_archived_cards()
{
	$counts = array('lists' => 2, 'cards' => 3, 'archived' => 1, 'labels' => 4, 'members' => 5, 'fields' => 6);

	pg_assert_same(
		lang(array('string' => '{var:1} lists, {var:2} cards ({var:6} archived), {var:3} labels, {var:4} people, {var:5} fields', 'vars' => array(2, 3, 4, 5, 6, 1))),
		ws_board_import_summary($counts),
		'one archived card is named');
	pg_assert_same(
		lang(array('string' => '{var:1} lists, {var:2} cards, {var:3} labels, {var:4} people, {var:5} fields', 'vars' => array(2, 3, 4, 5, 0))),
		ws_board_import_summary(array('lists' => 2, 'cards' => 3, 'archived' => 0, 'labels' => 4, 'members' => 5)),
		'nothing archived, nothing said');
}
