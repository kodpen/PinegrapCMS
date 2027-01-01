<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A proposal's card tells the truth about undoing (change_way_back.php):
 * "This cannot be undone" only where nothing brings the change back, "Apply
 * all" names the deletions for good, an answer names the button its cards
 * show, and the Recycle Bin has one name.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_proposal_buttons.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A kind of the catalogue with the actions and fields the rule reads.
function assistant_card_way_back_types()
{
	$kind = function ($actions) {
		return array('actions' => $actions, 'fields' => array());
	};
	$all = array('create', 'update', 'delete');

	return array_fill_keys(array('product', 'page', 'contact', 'user', 'campaign', 'gift_card', 'offer', 'short_link', 'task', 'calendar_event', 'product_attribute'), $kind($all))
		+ array(
			'stock'      => $kind(array('update')),
			'setting'    => $kind(array('update')),
			'return'     => $kind(array('update')),
			'booking'    => $kind(array('create', 'update')),
			'cart_quote' => $kind(array('create', 'update')),
			'flow_state' => $kind(array('update')),
			'mail_reply' => $kind(array('create')),
			'calendar_day' => $kind(array('create')),
			'order'      => $kind(array('update', 'ship', 'invoice', 'edocument', 'waybill', 'unbill', 'return_inv')),
			'form'       => $kind(array('create', 'update', 'delete', 'reply', 'contact')),
		);
}

// A ws_ai_changes row that sets these fields.
function assistant_card_way_back_row($type, $action, $fields = array())
{
	$list = array();

	foreach ($fields as $name => $value) {
		$list[] = array('name' => $name, 'from' => '', 'to' => $value);
	}

	return array('record_type' => $type, 'action' => $action, 'record_id' => 5, 'fields' => json_encode($list));
}

// A new record is deleted and a field is written back: neither is for good,
// whatever tier decides who may apply it.
function test_assistant_card_way_back_stands_for_new_records_and_fields()
{
	$types = assistant_card_way_back_types();

	foreach (array(
		array('product', 'create', array('name' => 'Mug', 'price' => 1200)),
		array('product', 'update', array('price' => 1500)),
		array('stock', 'update', array('quantity' => 4)),
		array('user', 'update', array('role' => 'user')),
		array('setting', 'update', array('title' => 'x')),
		array('gift_card', 'create', array('amount' => 100)),
		array('cart_quote', 'create', array('lines' => '1 x 1')),
		array('campaign', 'create', array('subject' => 'x')),
		array('campaign', 'update', array('status' => 'paused')),
		// Made ready again on Edit Campaign.
		array('campaign', 'update', array('status' => 'cancelled')),
		array('order', 'update', array('status' => 'complete')),
		array('booking', 'update', array('staff_id' => 3, 'notify' => 0)),
		array('mail_reply', 'create', array('text' => 'x')),
		array('flow_state', 'update', array('live' => 0)),
	) as $case) {
		pg_assert_false(ws_change_no_way_back(assistant_card_way_back_row($case[0], $case[1], $case[2]), $types), implode(' ', array($case[0], $case[1], key($case[2]))));
	}
}

// What is sent, issued or refunded is not taken back; nor is a kind nobody
// classed.
function test_assistant_card_way_back_is_none_for_what_leaves_the_site()
{
	$types = assistant_card_way_back_types();

	foreach (array(
		array('order', 'invoice', array()),
		array('order', 'edocument', array()),
		array('order', 'waybill', array()),
		array('order', 'unbill', array()),
		array('order', 'return_inv', array()),
		array('order', 'ship', array()),
		array('order', 'update', array('status' => 'cancelled')),
		array('form', 'reply', array()),
		array('form', 'contact', array()),
		array('return', 'update', array('status' => 'refunded')),
		array('booking', 'create', array('status' => 'confirmed')),
		array('booking', 'update', array('status' => 'cancelled')),
		array('booking', 'update', array('start_at' => 'x')),
		array('campaign', 'update', array('status' => 'ready')),
		array('cart_quote', 'update', array('status' => 'cancelled')),
		array('calendar_day', 'create', array('day' => '2027-02-03')),
		array('flow_state', 'update', array('run' => 1)),
		array('mail_reply', 'create', array('send' => true)),
		array('product_attribute', 'update', array('remove_options' => array('S'))),
		array('unheard_of', 'update', array('x' => 1)),
		array('product', 'unheard_of', array()),
	) as $case) {
		pg_assert_true(ws_change_no_way_back(assistant_card_way_back_row($case[0], $case[1], $case[2]), $types), $case[0] . ' ' . $case[1]);
	}

	pg_assert_true(ws_change_no_way_back(array('record_type' => 'product', 'action' => 'update', 'fields' => 'not json'), $types), 'a row that cannot be read');
	pg_assert_true(ws_change_no_way_back(array('record_type' => 'mcp_call', 'action' => 'call', 'fields' => '[]'), $types), 'another service');
}

// A deletion is for good only where no bin keeps the record; many records
// at once are read the same way, and a switch thrown on many is not for good.
function test_assistant_card_way_back_deletions()
{
	$types = assistant_card_way_back_types();
	$none = function () {
		return '';
	};
	$site = function () {
		return 'site';
	};
	$row = assistant_card_way_back_row('contact', 'delete');
	$many = array('record_type' => 'contact', 'action' => 'bulk', 'fields' => json_encode(array('type' => 'contact', 'action' => 'delete')));

	pg_assert_true(ws_change_no_way_back($row, $types, $none));
	pg_assert_false(ws_change_no_way_back($row, $types, $site));
	pg_assert_true(ws_change_no_way_back($many, $types, $none));
	pg_assert_false(ws_change_no_way_back($many, $types, $site));
	pg_assert_false(ws_change_no_way_back(array('record_type' => 'product', 'action' => 'bulk', 'fields' => json_encode(array('action' => 'update', 'field' => 'enabled', 'value' => 1))), $types, $none));
	pg_assert_same('', ws_change_bin_of('contact'));

	pg_assert_same('This moves the record to the Recycle Bin, where it can be restored.', ws_change_bin_said('site'));
	pg_assert_same('This moves the task to Deleted tasks, where it can be restored.', ws_change_bin_said('task'));
	pg_assert_same('', ws_change_bin_said(''));
}

// The cards, the chain's steps and the bulk card read this one answer.
function test_assistant_card_way_back_is_read_by_every_card()
{
	$map = pg_test_function_source('ws_changes_map');

	pg_assert_contains("'lasting'      => \$pending && ws_change_no_way_back(\$row, \$types)", $map);
	pg_assert_same(2, substr_count($map, 'ws_change_no_way_back($row, $types)'), 'a record card and a bulk card');
	pg_assert_contains('ws_change_no_way_back($row, $types)', pg_test_function_source('ws_change_chain_marks'));
	pg_assert_same(false, strpos($map . pg_test_function_source('ws_change_chain_marks'), 'WS_TIER_IRREVERSIBLE'), 'never read off the tier');
}

// A card of the talk that deletes for good, or is left to the person.
function assistant_card_way_back_card($id, $over = array())
{
	return ws_talk_change_card($over + array('id' => $id, 'type' => 'contact', 'type_label' => 'Contact', 'action' => 'update', 'record_label' => 'Ada',
		'status' => 'pending', 'fields' => array(), 'can_apply' => true, 'can_dismiss' => true), '');
}

function test_assistant_card_way_back_apply_all_names_deletions()
{
	$gone = array('action' => 'delete', 'gone' => true, 'lasting' => true);

	pg_assert_same(array('apply' => 2, 'dismiss' => 2), ws_talk_bulk(array(assistant_card_way_back_card(1), assistant_card_way_back_card(2))), 'no deletion, no word of one');
	pg_assert_same(array('apply' => 3, 'dismiss' => 3, 'gone' => 2), ws_talk_bulk(array(assistant_card_way_back_card(1), assistant_card_way_back_card(2, $gone), assistant_card_way_back_card(3, $gone))));
	pg_assert_same(array('apply' => 2, 'dismiss' => 2), ws_talk_bulk(array(assistant_card_way_back_card(1), assistant_card_way_back_card(2, array('action' => 'delete')))), 'a deletion the bin keeps');
	pg_assert_same(array('apply' => 1, 'dismiss' => 2), ws_talk_bulk(array(assistant_card_way_back_card(1), assistant_card_way_back_card(2, $gone + array('can_apply' => false)))), 'one it does not apply');

	$words = pg_assistant_panel_words();
	pg_assert_same('{n} of them are deletions for good: nothing brings those records back.', $words['apply_gone']);
	pg_assert_same('One of them is a deletion for good: nothing brings that record back.', $words['apply_gone_one']);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_talk.php');
	pg_assert_true(isset(pg_design_ai_tab_card_words()['apply_gone'], pg_design_ai_tab_card_words()['apply_gone_one']), 'the Studio\'s tab has them too');
}

// Many deleted at once: for good, or into the bin.
function test_assistant_card_way_back_bulk_deletion_says_where_it_goes()
{
	$does = function ($total, $bulk) {
		return ws_talk_change_does(array('type' => 'contact', 'action' => 'bulk', 'bulk' => $bulk + array('total' => $total, 'delete' => true)));
	};

	pg_assert_same('Deletes these 4 records for good.', $does(4, array('bin' => '')));
	pg_assert_same('Deletes this record for good.', $does(1, array('bin' => '')));
	pg_assert_same('Moves these 4 records to the Recycle Bin.', $does(4, array('bin' => 'site')));
	pg_assert_same('Moves this record to the Recycle Bin.', $does(1, array('bin' => 'site')));
}

// A card the job's leave left to the person says why it is asked, truly.
function test_assistant_card_way_back_line_of_an_asked_card()
{
	$cards = ws_talk_cards_asks(array(assistant_card_way_back_card(1), assistant_card_way_back_card(2, array('lasting' => true)), assistant_card_way_back_card(3)), array(1, 2));

	pg_assert_same('This is asked of you each time.', $cards[0]['asks']);
	pg_assert_same('This cannot be undone, so it is asked.', $cards[1]['asks']);
	pg_assert_same('', $cards[2]['asks']);
}

// The words of an answer name the button that stands on its cards.
function test_assistant_card_way_back_answer_names_the_button()
{
	$price = array('type' => 'product', 'action' => 'update', 'id' => 5, 'fields' => array('price' => '12'));
	$sale = array('type' => 'product', 'action' => 'update', 'id' => 6, 'fields' => array('enabled' => true));
	$many = array('type' => 'product', 'action' => 'bulk', 'bulk' => array('type' => 'product', 'field' => 'enabled', 'value' => 'true'));
	$made = array('type' => 'product', 'action' => 'bulk', 'bulk' => array('type' => 'product', 'action' => 'create', 'rows' => array(array('name' => 'x', 'enabled' => true))));
	$chain = array('type' => 'product', 'action' => 'chain', 'chain' => array($price, $sale));
	$buttons = function ($proposals) {
		return ws_ai_proposal_buttons(array('proposals' => $proposals));
	};
	$line = function ($proposals) {
		return ws_ai_proposed_line(array('proposals' => $proposals));
	};

	pg_assert_same(array('Apply'), $buttons(array('changes' => array($price))));
	pg_assert_same(array('Allow'), $buttons(array('changes' => array($sale))));
	pg_assert_same(array('Allow'), $buttons(array('changes' => array($many))), 'many records');
	pg_assert_same(array('Allow'), $buttons(array('changes' => array($made))), 'many new records');
	pg_assert_same(array('Apply', 'Allow'), $buttons(array('changes' => array($price, $sale, $price))));
	pg_assert_same(array('Open the task'), $buttons(array('tasks' => array(array('title' => 'x')))));
	pg_assert_same(array('Apply'), $buttons(array('mcp_calls' => array(4), 'pages' => array(array()))));
	pg_assert_same(array('Open the task', 'Open as a flow'), $buttons(array('scheduled' => array(array()), 'tasks' => array(array()))));
	pg_assert_same(array(), $buttons(array('changes' => array($chain))), 'a step has no button of its own');

	pg_assert_same('I propose it below. Nothing is changed until you press “Apply” under it.', $line(array('changes' => array($price))));
	pg_assert_same('I propose it below. Nothing is changed until you press “Allow” under it.', $line(array('changes' => array($sale))));
	pg_assert_same('My proposals are below. Nothing is changed until you press the button on each card (“Apply”, “Allow”).', $line(array('changes' => array($price, $sale))));
	pg_assert_same('I propose the steps below. Nothing is changed until they are applied.', $line(array('changes' => array($chain))));

	// A long answer keeps its words and gets the same truth after them.
	$long = str_repeat('Ayarladım. ', 30);
	$after = function ($proposals) use ($long) {
		return trim(substr(ws_ai_proposed_words($long, array('proposals' => $proposals)), strlen(rtrim($long))));
	};
	pg_assert_same('Nothing is changed until you press “Allow” under the proposal.', $after(array('changes' => array($sale))));
	pg_assert_same('Nothing is changed until you press the button on each card (“Apply”, “Allow”).', $after(array('changes' => array($price, $sale))));
	pg_assert_same('Nothing is changed until the steps are applied.', $after(array('changes' => array($chain))));
}

// The question before a card is applied has that card's own button; "Apply
// all" says how many deletions are for good.
function test_assistant_card_way_back_questions_of_the_panel()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');

	pg_assert_contains('askQuestion([data.confirm].concat(chosenWords(choices)).join(" "), words, data.yes, data.confirm === data.warning)', $js);
	pg_assert_contains('confirmText: yes || words.apply', $js);
	pg_assert_contains('askApply(words, bulk, list)', $js);
	pg_assert_contains('words.apply_gone_one', $js);
}

// One name for the bin, in the words the Workspace writes and in Turkish.
function test_assistant_card_way_back_the_bin_has_one_name()
{
	$wrong = array();
	$files = array_merge((array) glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php'), (array) glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json'));

	foreach ($files as $path) {
		$turkish = (substr($path, -5) === '.json');

		foreach ((array) file($path) as $number => $line) {
			$bad = $turkish
				? (preg_match('/recycle bin.*": ".*(geri dönüşüm kutusu|Geri dönüşüm kutusu|geri dönüşüm Kutusu)/ui', $line) && !preg_match('/": ".*Geri Dönüşüm Kutusu/u', $line) && (strpos($line, '"retention, ') === false))
				: preg_match("/lang\\(.*(the|no) recycle bin/", $line);

			if ($bad) {
				$wrong[] = basename($path) . ':' . ($number + 1);
			}
		}
	}

	pg_assert_same(array(), $wrong);
}
