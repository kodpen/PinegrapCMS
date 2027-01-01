<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the places of other people's orders whose answers carry the
 * address of the person of an erasure or an export
 * (includes/fn/privacy_order_places.php): named by the address alone, emptied
 * or exported only where ticked, and nothing done when a tick is no match.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');

// The product's functions over a database made of these rows.
function privacy_places_test_run(array $rows)
{
	$in = tempnam(sys_get_temp_dir(), 'pg_places_');
	file_put_contents($in, json_encode($rows, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_order_places_run.php') . ' < ' . escapeshellarg($in) . ' 2>&1', $lines);
	unlink($in);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

// Order 1001 of somebody else: three places, two people at one address and a
// third at another; the second gave a file. Order 1002 is the person's own.
function privacy_places_test_orders()
{
	$answer = function ($id, $order, $item, $piece, $field, $data, $file = 0) {
		$names = array(1 => 'Name', 2 => 'E-mail', 3 => 'Allergies', 4 => 'Photo');

		return array('id' => $id, 'form_field_id' => $field, 'data' => $data, 'file_id' => $file, 'order_id' => $order, 'order_item_id' => $item, 'quantity_number' => $piece, 'name' => $names[$field], 'type' => 'standard');
	};
	$audit = json_encode(array('line_answers' => array('CAMP (1/3): Name' => 'Deniz Örnek', 'CAMP (2/3): Name' => 'Ada Örnek', 'CAMPING (2/3): Name' => 'Somebody', 'CAMP (2/3): Allergies' => 'Nuts'), 'total' => 5), JSON_UNESCAPED_UNICODE);

	return array(
		'scope'  => array('emails' => array('aile@example.com'), 'order_ids' => array(2), 'cell_ids' => array(12, 22)),
		'tables' => array(
			'orders'        => array(array('id' => 1, 'order_number' => '1001', 'order_date' => 1700000000), array('id' => 2, 'order_number' => '1002', 'order_date' => 1700000000)),
			'order_items'   => array(
				array('id' => 5, 'order_id' => 1, 'product_id' => 9, 'product_name' => 'CAMP', 'product_title' => 'Summer camp', 'quantity' => 3),
				array('id' => 6, 'order_id' => 2, 'product_id' => 9, 'product_name' => 'CAMP', 'product_title' => 'Summer camp', 'quantity' => 1),
			),
			'products'      => array(array('id' => 9, 'form_quantity_type' => 'One Form per Quantity')),
			'form_fields'   => array(array('id' => 1, 'contact_field' => 'first_name'), array('id' => 2, 'contact_field' => 'email_address'), array('id' => 3), array('id' => 4)),
			'form_data'     => array(
				$answer(11, 1, 5, 1, 1, 'Deniz'), $answer(12, 1, 5, 1, 2, 'aile@example.com'),
				$answer(21, 1, 5, 2, 1, 'Ada'), $answer(22, 1, 5, 2, 2, 'aile@example.com'), $answer(23, 1, 5, 2, 3, 'Nuts'), $answer(24, 1, 5, 2, 4, '', 77),
				// The same name at another address is nobody of the list.
				$answer(31, 1, 5, 3, 1, 'Ada'), $answer(32, 1, 5, 3, 2, 'baska@example.com'),
				$answer(41, 2, 6, 1, 1, 'Ada'), $answer(42, 2, 6, 1, 2, 'aile@example.com'),
			),
			'files'         => array(array('id' => 77, 'name' => 'ada.jpg')),
			'event_tickets' => array(array('id' => 1, 'order_item_id' => 5, 'unit' => 1, 'calendar_event_id' => 3, 'state' => 'valid'), array('id' => 2, 'order_item_id' => 5, 'unit' => 2, 'calendar_event_id' => 4, 'state' => 'valid')),
			'subscriptions' => array(array('id' => 1, 'order_id' => 1, 'order_item_id' => 5, 'line_answers' => json_encode(array(array('name' => 'Name', 'data' => 'Deniz', 'unit' => 1), array('name' => 'Name', 'data' => 'Ada', 'unit' => 2))))),
			'audit_log'     => array(array('id' => 1, 'entity_type' => 'order', 'entity_id' => 1, 'before_json' => '{"line_answers":{"CAMP (2/3): Name":""}}', 'after_json' => $audit), array('id' => 2, 'entity_type' => 'order', 'entity_id' => 2, 'after_json' => '{"line_answers":{"CAMP: Name":"Ada"}}')),
		),
	);
}

function test_privacy_places_are_named_and_nothing_is_ticked()
{
	$out = privacy_places_test_run(array('over' => array(3)) + privacy_places_test_orders());

	pg_assert_same(array('5-1', '5-2'), array_keys($out['places']['rows']), 'both at the address, not the name alone, not the own order');
	pg_assert_same(array(), $out['places']['chosen']);
	pg_assert_same(array(false, true), array_column($out['places']['rows'], 'coming'), 'the first one\'s event is over');
	pg_assert_same(array('Deniz', 'Ada'), array_column($out['places']['rows'], 'name'));
	pg_assert_contains('view_order.php?id=1">Order #1001</a>', $out['dry']);
	pg_assert_contains('value="5-2" form="privacy_erase_form"', $out['dry']);
	pg_assert_same(0, preg_match('/ checked/', $out['dry']));
	pg_assert_same('Ada', $out['now']['form_data'][21]['data'], 'nothing is written');
	pg_assert_same(array('order_places' => array('rows' => 2, 'places' => '1001 (1), 1001 (2)')), $out['entry']);
}

function test_privacy_places_one_ticked_and_one_not()
{
	$orders = privacy_places_test_orders();
	$out = privacy_places_test_run(array('ticked' => array('5-2')) + $orders);

	foreach (array(21, 22, 23, 24) as $id) {
		pg_assert_same('', $out['now']['form_data'][$id]['data'], 'answer ' . $id);
	}

	pg_assert_same(0, (int) $out['now']['form_data'][24]['file_id']);
	pg_assert_same(array(77), array_map('intval', $out['files']), 'its file goes');
	pg_assert_same(array('Deniz', 'aile@example.com', 'Ada', 'baska@example.com', 'Ada'), array_map(function ($id) use ($out) {
		return $out['now']['form_data'][$id]['data'];
	}, array(11, 12, 31, 32, 41)), 'the others stay');
	pg_assert_same(3, (int) $out['now']['order_items'][5]['quantity'], 'the places stay');
	pg_assert_same('valid', $out['now']['event_tickets'][2]['state'], 'and the ticket');

	// The summary names the order and the place, and the address finds the
	// emptied one no more.
	pg_assert_same(array('order_places_emptied' => array('rows' => 1, 'places' => '1001 (2)'), 'order_places' => array('rows' => 1, 'places' => '1001 (1)')), $out['entry']);
	pg_assert_same(array('5-1'), $out['again']);
	pg_assert_same(array('5-2'), $out['done']['chosen']);
	pg_assert_same(2, $out['done']['rows']['5-2']['piece']);

	// The copies of the same answers.
	pg_assert_same(array('Deniz', ''), array_column(json_decode($out['now']['subscriptions'][1]['line_answers'], true), 'data'));
	$after = json_decode($out['now']['audit_log'][1]['after_json'], true);
	pg_assert_same(array('CAMP (1/3): Name' => 'Deniz Örnek', 'CAMP (2/3): Name' => '', 'CAMPING (2/3): Name' => 'Somebody', 'CAMP (2/3): Allergies' => ''), $after['line_answers']);
	pg_assert_same(5, $after['total']);
	pg_assert_contains('Ada', $out['now']['audit_log'][2]['after_json'], 'another order\'s line stays');

	// Whoever keeps a copy of the order and its subscription reads them again.
	pg_assert_same(1798783888, (int) $out['now']['orders'][1]['last_modified_timestamp']);
	pg_assert_same(1798783888, (int) $out['now']['subscriptions'][1]['updated_at']);
	pg_assert_same(0, (int) $out['now']['orders'][2]['last_modified_timestamp'], 'not an order left as it was');
}

// "Submit Form" of the product wrote a record of its own for every place: the
// one of the ticked place loses its answers too, whatever was corrected since.
function test_privacy_places_the_record_the_order_made_of_a_ticked_place()
{
	$rows = privacy_places_test_orders();
	$held = function ($id, $form, $data, $file = 0) {
		return array('id' => $id, 'form_id' => $form, 'data' => $data, 'file_id' => $file);
	};
	$rows['tables']['forms'] = array(array('id' => 91, 'made_by_order_item_id' => 5, 'address_name' => 'deniz'), array('id' => 92, 'made_by_order_item_id' => 5, 'address_name' => 'ada'), array('id' => 93, 'made_by_order_item_id' => 5), array('id' => 94, 'made_by_order_item_id' => 6), array('id' => 95));
	array_push($rows['tables']['form_data'],
		$held(911, 91, 'Deniz'), $held(912, 91, 'aile@example.com'),
		$held(921, 92, 'Ada'), $held(922, 92, 'Aile@example.com'), $held(923, 92, 'Nuts, milk'), $held(924, 92, '', 78), $held(925, 92, 'Arrived'),
		$held(931, 93, 'Ada'), $held(932, 93, 'baska@example.com'),
		$held(941, 94, 'Ada'), $held(951, 95, 'aile@example.com'));
	$rows['tables']['files'][] = array('id' => 78, 'name' => 'ada-2.jpg');
	$out = privacy_places_test_run(array('ticked' => array('5-2')) + $rows);
	$data = array_map(function ($id) use ($out) {
		return $out['now']['form_data'][$id]['data'];
	}, array(921, 922, 923, 924, 925));

	pg_assert_same(array('', '', '', '', ''), $data, 'the record of the ticked place');
	pg_assert_same('', $out['now']['forms'][92]['address_name']);
	pg_assert_same(array(78, 77), array_map('intval', $out['files']));
	pg_assert_same(array(92), $out['forgot']);
	pg_assert_same(array('Deniz', 'Ada', 'baska@example.com', 'Ada', 'aile@example.com'), array_map(function ($id) use ($out) {
		return $out['now']['form_data'][$id]['data'];
	}, array(911, 931, 932, 941, 951)), 'every other record stays');

	// Its record deleted by hand before: the other child's is not taken.
	unset($rows['tables']['forms'][1]);
	$out = privacy_places_test_run(array('ticked' => array('5-2')) + $rows);
	pg_assert_same(array(), $out['forgot']);
	pg_assert_same('Deniz', $out['now']['form_data'][911]['data']);
}

function test_privacy_places_record_pairs()
{
	pg_assert_same(array(1 => 7, 2 => 8), pg_privacy_place_made_pairs(array(1 => array('a@x.com'), 2 => array('a@x.com')), array(7 => array('a@x.com'), 8 => array('a@x.com'))), 'alike: in their order');
	pg_assert_same(array(2 => 7), pg_privacy_place_made_pairs(array(1 => array('Ada', 'b@x.com'), 2 => array('a@x.com')), array(7 => array('Ada', 'A@x.com '))), 'never by the name alone');
	pg_assert_same(array(), pg_privacy_place_made_pairs(array(), array(7 => array('a@x.com'))));
}

function test_privacy_places_export_gives_every_answer_of_the_ticked()
{
	$out = privacy_places_test_run(array('ticked' => array('5-2')) + privacy_places_test_orders());

	pg_assert_same(1, count($out['pack']['rows']));
	$row = $out['pack']['rows'][0];
	pg_assert_same(array('1001', 2), array($row['order_number'], $row['quantity_number']));
	pg_assert_contains('Summer camp', $row['form_name']);
	pg_assert_same(array('Ada', 'aile@example.com', 'Nuts', ''), array_column($row['fields'], 'data'));
	pg_assert_same(77, (int) $row['fields'][3]['file_id'], 'the file is named with the pack\'s other files');
}

function test_privacy_places_a_tick_that_is_no_match_stops_all()
{
	foreach (array(array('5-2', '5-3'), array('5-2', '99-1'), array('5-2', ''), array('5-2', '5-2 OR 1=1')) as $ticked) {
		$out = privacy_places_test_run(array('ticked' => $ticked) + privacy_places_test_orders());

		pg_assert_same(array($ticked[1]), $out['places']['refused']);
		pg_assert_same(array(), $out['places']['chosen']);
		pg_assert_same('Ada', $out['now']['form_data'][21]['data'], 'nothing is written');
		pg_assert_same(array(), $out['pack']['rows'], 'nothing is exported');
	}

	// A place of the person's own order goes with the order.
	$out = privacy_places_test_run(array('ticked' => array('6-1', '5-2')) + privacy_places_test_orders());
	pg_assert_same(array('5-2'), $out['places']['chosen']);
	pg_assert_same(array(), $out['places']['refused']);
}

function test_privacy_places_posted_ticks()
{
	pg_assert_same(array('5-2', ''), pg_privacy_place_ticked(array('order_places' => array('5-2', array('x'), '5-2'))));
	pg_assert_same(array(), pg_privacy_place_ticked(array('order_places' => '5-2')));
	pg_assert_same(array(), pg_privacy_place_ticked(array()));
	pg_assert_true(pg_privacy_places_same(array()));
	pg_assert_true(pg_privacy_places_same(array('order_places_shown' => '5-2,5-1', 'order_places' => array('5-1', '5-2'))));
	pg_assert_false(pg_privacy_places_same(array('order_places_shown' => '', 'order_places' => array('5-1'))), 'ticked after the records were shown');
	pg_assert_same('', pg_privacy_place_where(array('', 'x-1', '0-2')));
}

// An erasure finished later empties what was ticked in its first run, though
// the address finds the place no more, and tells it once.
function test_privacy_places_of_an_erasure_finished_later()
{
	$row = function ($piece) { return array('order_id' => 1, 'order_number' => '1001', 'piece' => $piece); };
	$kept = pg_privacy_places_kept(array(), array('rows' => array('5-1' => $row(1), '5-2' => $row(2)), 'chosen' => array('5-2')));
	$kept = pg_privacy_places_kept(json_decode(json_encode($kept), true), array('rows' => array(), 'chosen' => array()));
	pg_assert_same(array('5-2'), pg_privacy_gift_kept_ids($kept, 'chosen'));
	$kept = pg_privacy_gift_kept_mark($kept, 'chosen', 'replaced');
	pg_assert_same(1, pg_privacy_places_count(array('work' => (object) array('places' => $kept))));
	$kept = pg_privacy_gift_kept_mark($kept, 'replaced', 'told');
	pg_assert_same(array('order_places' => array('rows' => 1, 'places' => '1001 (1)')), pg_privacy_places_entry($kept));
}

// The choice is read behind the erasure's own checks and before any write,
// and the screens and a request hand their ticks on.
function test_privacy_places_stand_behind_the_checks()
{
	$read = function ($file) { return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)); };
	preg_match('/^function pg_privacy_erase\(.*?^\}$/ms', $read('includes/fn/privacy_erase_state.php'), $erase);
	$order = array_map(function ($part) use ($erase) { return strpos($erase[0], $part); }, array('pg_privacy_export_allowed(', 'pg_privacy_places(', "['places']['refused']", 'pg_privacy_place_write(', 'pg_privacy_erase_run($scope, true)'));
	$sorted = $order;
	sort($sorted);
	pg_assert_false(in_array(false, $order, true));
	pg_assert_same($sorted, $order);

	preg_match('/^function pg_privacy_export_build\(.*?^\}$/ms', $read('includes/fn/privacy_export.php'), $build);
	pg_assert_true(strpos($build[0], 'pg_privacy_export_allowed(') < strpos($build[0], 'pg_privacy_places_found('));
	pg_assert_true(strpos($build[0], "'status' => 'places'") < strpos($build[0], 'pg_privacy_export_collect('), 'no file for a tick that is no match');

	foreach (array('privacy_erase.php', 'privacy_export.php') as $screen) {
		$source = $read($screen);
		pg_assert_true(strpos($source, "validate_area_access(\$user, 'manager')") < strpos($source, 'pg_privacy_place'), $screen);
		pg_assert_contains('pg_privacy_place_ticked($_POST)', $source);
		pg_assert_same(0, preg_match('/pg_privacy_place_write/', $source), $screen . ' writes nothing by itself');
	}

	preg_match('/^function pg_privacy_request_send\(.*?^\}$/ms', $read('includes/fn/privacy_requests.php'), $send);
	pg_assert_true(strpos($send[0], "return 'places'") < strpos($send[0], '$send = function'), 'refused before the answer goes');
	pg_assert_same(array('5-2'), pg_privacy_request_input(array('email' => 'a@example.com', 'contact_id' => 0, 'user_id' => 0), array('order_places' => array('5-2')))['order_places']);
	pg_assert_contains("'places'     =>", $read('includes/privacy_centre_requests.php'));
}

function test_every_function_that_uses_the_places_loads_their_module()
{
    $files = array('includes/fn/privacy_requests.php', 'includes/fn/privacy_request_link.php', 'includes/fn/privacy_export.php', 'includes/fn/privacy_erase_state.php');

    foreach ($files as $file) {
        $text = (string) preg_replace('/^\s*(?:\*|\/\/).*$/m', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
        $whole = (strpos($text, "\nrequire_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');") !== false);

        foreach (preg_split('/^(?=function )/m', $text) as $body) {
            $use = preg_match('/\bpg_privacy_place(?:s)?_\w+\(|\bpg_privacy_places\(/', $body, $found, PREG_OFFSET_CAPTURE) ? $found[0][1] : -1;

            if ($use < 0) {
                continue;
            }

            $load = strpos($body, 'privacy_order_places.php');
            pg_assert_true($whole || (($load !== false) && ($load < $use)), $file . ': ' . strtok($body, '('));
        }
    }
}
