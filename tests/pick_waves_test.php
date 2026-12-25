<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pick wave rules (includes/fn/pick_pack.php): a shipped
 * address stays out of a wave, the rule read from the Make a wave drawer,
 * ticking pick list lines, the wave's status after a tick, the ship-by
 * tone and the address a single-item scan finds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');

function test_pick_waves_shipped_address_stays_out()
{
	$address = array('order_id' => 1, 'ship_to_id' => 2, 'status' => 'complete', 'paid' => true, 'units' => 1);

	pg_assert_true(pg_pick_wave_rule_match($address, array()), 'a paid address waits');
	pg_assert_false(pg_pick_wave_rule_match($address + array('shipped' => true), array()), 'a shipped address has nothing to pick');
}

function test_pick_waves_rule_from_the_drawer()
{
	$today = mktime(0, 0, 0, 11, 22, 2026);

	$rule = pg_pick_wave_rule_clean(array(
		'carrier' => ' yurtici ',
		'marketplace' => '4',
		'location_id' => '7',
		'ship_by' => 'today',
		'single_item' => '1',
	), $today);

	pg_assert_same('yurtici', $rule['carrier'], 'the carrier trimmed');
	pg_assert_same('4', $rule['marketplace'], 'the marketplace account');
	pg_assert_same(7, $rule['location_id'], 'the location');
	pg_assert_same('today', $rule['ship_by'], 'the ship-by choice kept');
	pg_assert_same($today, $rule['ship_by_until'], 'due today or late');
	pg_assert_true($rule['single_item'], 'single-item addresses only');

	$tomorrow = pg_pick_wave_rule_clean(array('ship_by' => 'tomorrow'), $today);
	pg_assert_same(mktime(0, 0, 0, 11, 23, 2026), $tomorrow['ship_by_until'], 'due by tomorrow');

	$any = pg_pick_wave_rule_clean(array('carrier' => array('x'), 'marketplace' => 'trendyol', 'location_id' => '-3', 'ship_by' => 'later'), $today);
	pg_assert_same(
		array('carrier' => '', 'marketplace' => '', 'location_id' => 0, 'ship_by' => '', 'ship_by_until' => 0, 'single_item' => false),
		$any,
		'unknown values let every address through'
	);
	pg_assert_same(20, strlen(pg_pick_wave_rule_clean(array('carrier' => str_repeat('a', 30)), $today)['carrier']), 'a carrier key is at most 20 characters');
}

function test_pick_waves_tick_lines()
{
	pg_assert_same('12:0', pg_pick_line_key(12, 0), 'a line is its product and location');

	$picked = pg_pick_picked_toggle(array(), '5:1', true);
	$picked = pg_pick_picked_toggle($picked, '3:1', true);
	$picked = pg_pick_picked_toggle($picked, '5:1', true);
	pg_assert_same(array('3:1', '5:1'), $picked, 'ticked once, sorted');
	pg_assert_same(array('5:1'), pg_pick_picked_toggle($picked, '3:1', false), 'untick');
	pg_assert_same(array('3:1', '5:1'), pg_pick_picked_toggle($picked, 'x', true), 'not a line key');

	$lines = array(
		array('product_id' => 1, 'location_id' => 0, 'bin' => 'A-1'),
		array('product_id' => 2, 'location_id' => 0, 'bin' => 'A-2'),
		array('product_id' => 3, 'location_id' => 0, 'bin' => 'A-3'),
	);
	$ticked = pg_pick_list_ticked($lines, array('1:0', '9:0'));

	pg_assert_same(1, $ticked['done'], 'a key of no line is not counted');
	pg_assert_same(3, $ticked['total'], 'every line');
	pg_assert_same(array('A-2', 'A-3', 'A-1'), array_map(function ($line) {
		return $line['bin'];
	}, $ticked['lines']), 'a ticked line sinks to the end, the rest keep shelf order');
	pg_assert_true($ticked['lines'][2]['picked'], 'the ticked line is marked');
	pg_assert_same('2:0', $ticked['lines'][0]['key'], 'each line carries its key');
}

function test_pick_waves_status_after_a_tick()
{
	pg_assert_same(PG_WAVE_PICKED, pg_pick_wave_status_after(PG_WAVE_OPEN, 3, 3), 'every line ticked: picked');
	pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_after(PG_WAVE_PICKED, 2, 3), 'a line unticked: open again');
	pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_after(PG_WAVE_OPEN, 0, 0), 'an empty list is never picked');
	pg_assert_same(PG_WAVE_CLOSED, pg_pick_wave_status_after(PG_WAVE_CLOSED, 3, 3), 'a closed wave stays closed');
}

function test_pick_waves_ship_by_tone()
{
	$today = mktime(0, 0, 0, 11, 22, 2026);

	pg_assert_same('late', pg_pick_ship_by_tone(mktime(0, 0, 0, 11, 21, 2026), $today), 'yesterday is late');
	pg_assert_same('today', pg_pick_ship_by_tone($today, $today), 'due today');
	pg_assert_same('', pg_pick_ship_by_tone(mktime(0, 0, 0, 11, 23, 2026), $today), 'tomorrow');
	pg_assert_same('', pg_pick_ship_by_tone(0, $today), 'no day known');
}

function test_pick_waves_single_item_scan_finds_the_oldest_address()
{
	$rows = array(
		array('ship_to_id' => 1, 'order_id' => 1, 'product_id' => 5, 'ship_by' => 300, 'done' => false),
		array('ship_to_id' => 2, 'order_id' => 2, 'product_id' => 5, 'ship_by' => 100, 'done' => true),
		array('ship_to_id' => 3, 'order_id' => 4, 'product_id' => 5, 'ship_by' => 200, 'done' => false),
		array('ship_to_id' => 4, 'order_id' => 3, 'product_id' => 5, 'ship_by' => 200, 'done' => false),
		array('ship_to_id' => 5, 'order_id' => 5, 'product_id' => 5, 'ship_by' => 0, 'done' => false),
		array('ship_to_id' => 6, 'order_id' => 6, 'product_id' => 8, 'ship_by' => 50, 'done' => false),
	);

	pg_assert_same(4, pg_pick_single_item_address($rows, 5), 'oldest ship-by day, then the older order, a packed one skipped');
	pg_assert_same(6, pg_pick_single_item_address($rows, 8), 'the address that wants the product');
	pg_assert_same(null, pg_pick_single_item_address($rows, 9), 'no address wants it');

	$late = array(
		array('ship_to_id' => 5, 'order_id' => 5, 'product_id' => 5, 'ship_by' => 0, 'done' => false),
		array('ship_to_id' => 1, 'order_id' => 1, 'product_id' => 5, 'ship_by' => 300, 'done' => false),
	);
	pg_assert_same(1, pg_pick_single_item_address($late, 5), 'an unknown day comes last');
}

// A shelf address typed before the first location was added (location 0)
// is the default location's; an order picked at another location never
// reads it.
function test_pick_waves_line_shelf_by_location()
{
	$bins = array(0 => 'A-3', 7 => 'B-1');

	pg_assert_same('B-1', pg_pick_line_bin($bins, 7, 5), 'the location\'s own address');
	pg_assert_same('A-3', pg_pick_line_bin($bins, 5, 5), 'the default location reads the address typed before locations');
	pg_assert_same('', pg_pick_line_bin($bins, 9, 5), 'another location without an address has none');
	pg_assert_same('A-3', pg_pick_line_bin(array(0 => 'A-3'), 0, 0), 'without locations');
	pg_assert_same('', pg_pick_line_bin(array(), 5, 5), 'no address at all');
}

// One product at two locations is two lines; each names its location so
// the picker goes to the right one. A list of one location names none.
function test_pick_waves_lines_name_their_location_when_two()
{
	$names = array(5 => 'Main store', 7 => 'Depot');
	$two = pg_pick_list_location_names(array(
		array('product_id' => 4, 'location_id' => 5),
		array('product_id' => 4, 'location_id' => 7),
		array('product_id' => 9, 'location_id' => 8),
	), $names);

	pg_assert_same('Main store', $two[0]['location'], 'the first location named');
	pg_assert_same('Depot', $two[1]['location'], 'the second location named');
	pg_assert_same('', $two[2]['location'], 'a location without a name stays blank');

	$one = pg_pick_list_location_names(array(array('product_id' => 4, 'location_id' => 5), array('product_id' => 9, 'location_id' => 5)), $names);

	pg_assert_same(array('', ''), array_column($one, 'location'), 'one location: no name');
}

// A wave's status from the lines left on its list: when the order of the
// one line still to pick is cancelled, the rest being ticked makes the wave
// All picked; when every order left, it is open with nothing to pick.
function test_pick_waves_status_after_an_order_left()
{
	$left = array(array('product_id' => 4, 'location_id' => 0), array('product_id' => 9, 'location_id' => 0));

	pg_assert_same(PG_WAVE_PICKED, pg_pick_wave_status_now(PG_WAVE_OPEN, $left, array('4:0', '9:0', '12:0')), 'the lines left all ticked');
	pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_now(PG_WAVE_OPEN, $left, array('4:0')), 'a line left to pick');
	pg_assert_same(PG_WAVE_OPEN, pg_pick_wave_status_now(PG_WAVE_PICKED, array(), array('4:0')), 'nothing left to pick');
	pg_assert_same(PG_WAVE_CLOSED, pg_pick_wave_status_now(PG_WAVE_CLOSED, $left, array()), 'a closed wave stays closed');
}

// Each line keeps its place in shelf order, so a line unticked on the phone
// goes back between its shelf neighbours, not after every line to pick.
function test_pick_waves_ticked_lines_keep_their_shelf_place()
{
	$lines = array(
		array('product_id' => 1, 'location_id' => 0, 'bin' => 'A-1'),
		array('product_id' => 2, 'location_id' => 0, 'bin' => 'A-2'),
		array('product_id' => 3, 'location_id' => 0, 'bin' => 'A-3'),
	);
	$ticked = pg_pick_list_ticked($lines, array('1:0'));

	pg_assert_same(array(1, 2, 0), array_column($ticked['lines'], 'place'), 'the ticked first shelf keeps place 0 at the end of the list');
}

// The screens that show a wave's pick list take out the orders cancelled
// since before they read its lines, or a picker picks a cancelled order's
// units on the first open after the cancel.
function test_pick_waves_screens_drop_leavers_before_the_lines()
{
	$files = array('pick_wave.php', 'print_pick_list.php', 'includes/api/resources/pick_waves.php');

	foreach ($files as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$fresh = strpos($source, 'pg_pick_wave_fresh(');
		$lines = strpos($source, 'pg_pick_wave_lines(');

		pg_assert_true($fresh !== false && $lines !== false && $fresh < $lines, $file . ' reads the wave after its leavers left');
	}
}

// A tick never writes over a wave closed while it was being counted.
function test_pick_waves_tick_keeps_a_closed_wave_closed()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
	$start = strpos($source, 'function pg_pick_wave_tick(');
	$body = substr($source, $start, strpos($source, 'function pg_pick_wave_close(') - $start);

	pg_assert_true(strpos($body, "AND status <> '\" . PG_WAVE_CLOSED") !== false, 'the tick\'s UPDATE leaves a closed wave alone');
}

function test_pick_waves_units_count_a_bundle_as_its_products()
{
	// A bundle line counts the units the pick list lists: each component's
	// quantity times the line's units; a line with no component rows counts
	// its own units.
	$sql = pg_pick_units_sql('order_items', true);

	pg_assert_true(strpos($sql, 'order_items.quantity') !== false, 'the line units are read');
	pg_assert_true(strpos($sql, 'FROM order_item_components AS bundle_part') !== false, 'the components are read');
	pg_assert_true(strpos($sql, 'bundle_part.order_item_id = order_items.id') !== false, 'the components of this line');
	pg_assert_true(strpos($sql, ', 1)') !== false, 'a line without components counts as itself');
	pg_assert_same('order_items.quantity', pg_pick_units_sql('order_items', false), 'without the components table a line counts as itself');
	pg_assert_same('line.quantity', pg_pick_units_sql('line', false), 'the alias is the caller\'s');
}

// Thirty addresses of one order carry one order number: only the
// recipient's name tells their boxes apart.
function test_pick_waves_addresses_name_their_recipient()
{
	pg_assert_contains("\$rows[\$i]['recipient'] = pg_pick_recipient_name(\$row);", pg_test_function_source('pg_pick_wave_addresses'), 'read with the address');
	$row = array('first_name' => 'János', 'last_name' => 'Nagy', 'country' => 'HU', 'ship_to_name' => 'myself');
	pg_assert_same('Nagy János', pg_pick_recipient_name($row), 'the family name first in Hungary');
	pg_assert_same('János Nagy', pg_pick_recipient_name(array('country' => 'DE') + $row));
	pg_assert_same('myself', pg_pick_recipient_name(array('first_name' => ' ', 'last_name' => null) + $row), 'else the name given in the cart');
	pg_assert_contains("\$row['recipient']", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/pick_wave.php'), 'shown under the order number');
	pg_assert_same(false, strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/pick_waves.php'), "address['recipient']"), 'the site API answers without a name');
}

// A caterer sends to thirty firms: the firm stands beside the person, in the
// order the address of that country is written in on the packing slip.
function test_pick_waves_recipient_names_the_firm()
{
	$row = array('first_name' => 'Ann', 'last_name' => 'Lee', 'company' => 'Blue Catering Ltd', 'address_1' => '1 High Street', 'city' => 'Leeds', 'state' => '', 'country' => 'GB', 'ship_to_name' => 'Office');

	pg_assert_same('Ann Lee · Blue Catering Ltd', pg_pick_recipient_name($row), 'the person, then the firm, as the address block');
	pg_assert_same('Ann Lee · Blue Catering Ltd', pg_pick_recipient_name(array('country' => 'DE') + $row));
	pg_assert_same('Blue Catering Ltd · Ann Lee', pg_pick_recipient_name(array('country' => 'AU') + $row), 'the firm first where the slip prints it first');
	pg_assert_same('青空株式会社 · 山田 太郎', pg_pick_recipient_name(array('first_name' => '太郎', 'last_name' => '山田', 'company' => '青空株式会社', 'address_1' => '銀座1-2-3', 'city' => '中央区', 'state' => '東京都', 'country' => 'JP') + $row), 'an address in Japanese letters');

	pg_assert_same('Ann Lee', pg_pick_recipient_name(array('company' => '') + $row), 'no firm');
	pg_assert_same('Ann Lee', pg_pick_recipient_name(array('company' => null) + $row));
	pg_assert_same('Ann Lee', pg_pick_recipient_name(array('company' => " \u{00A0}\u{3000}\t ") + $row), 'a firm of spaces is none');
	pg_assert_same('Ann Lee', pg_pick_recipient_name(array('company' => "ANN \u{00A0} LEE ") + $row), 'a firm that is the person');
	pg_assert_same('Işık Çelik', pg_pick_recipient_name(array('first_name' => 'Işık', 'last_name' => 'Çelik', 'company' => 'IŞIK ÇELİK', 'country' => 'TR') + $row), 'also in Turkish letters');
	pg_assert_same('Ann Lee · Blue Catering Ltd', pg_pick_recipient_name(array('company' => " Blue \n Catering  Ltd ") + $row), 'on one line');

	$firm = array('first_name' => ' ', 'last_name' => null) + $row;
	pg_assert_same('Blue Catering Ltd', pg_pick_recipient_name(array('ship_to_name' => '') + $firm), 'the firm alone');
	pg_assert_same('Blue Catering Ltd', pg_pick_recipient_name(array('ship_to_name' => 'Myself') + $firm), 'the buyer\'s own word names nobody beside a firm');
	pg_assert_same('Blue Catering Ltd', pg_pick_recipient_name(array('ship_to_name' => 'BLUE catering ltd') + $firm), 'not twice');
	pg_assert_same('Office · Blue Catering Ltd', pg_pick_recipient_name($firm), 'two addresses of one firm stay apart by the name of the cart');
	pg_assert_same('', pg_pick_recipient_name(array('company' => ' ', 'ship_to_name' => ' ') + $firm), 'nothing at all');

	pg_assert_same(' · Ann Lee', pg_pick_recipient_beside('Ann Lee'), 'beside an order number');
	pg_assert_same(" · \u{2068}مطعم 7\u{2069}", pg_pick_recipient_beside('مطعم 7'), 'a right-to-left name keeps the date after it out');
	pg_assert_same('', pg_pick_recipient_beside(''));
	pg_assert_contains('ship_tos.company', pg_pick_recipient_columns(), 'every reader has the firm');
}

function test_pick_waves_print_one_code_per_order()
{
	$codes = pg_pick_wave_order_codes(array(
		array('order_number' => '1001', 'removed_at' => 0, 'recipient' => 'Ann Lee'),
		array('order_number' => '1002', 'removed_at' => 0, 'recipient' => ''),
		array('order_number' => '1001', 'removed_at' => 0, 'recipient' => 'Bob Ray'),
		array('order_number' => '1003', 'removed_at' => 5, 'recipient' => 'Cem Ak'),
		array('order_number' => '', 'removed_at' => 0, 'recipient' => 'Dora Fox'),
	));

	pg_assert_same(array(
		array('order_number' => '1001', 'recipients' => array('Ann Lee', 'Bob Ray')),
		array('order_number' => '1002', 'recipients' => array()),
	), $codes, 'one code an order with its recipients; a cancelled or deleted order has none');
}

// The Pack screen opens one address of an order: its select, the choices
// after a scan and the opened address name the recipient.
function test_pick_waves_pack_screen_names_the_recipient()
{
	pg_assert_contains("'recipient' =>", pg_test_function_source('pg_pack_address'), 'the opened address');
	pg_assert_contains("'recipient' =>", pg_test_function_source('pg_pack_choices'), 'the addresses to pick from');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/pack.php');
	pg_assert_contains("\$choice['recipient']", $screen, 'in the select');
	pg_assert_contains("pg_rtl_isolate(h(\$address['recipient']))", $screen, 'above the opened address, whole: the top bar cuts its heading');
	pg_assert_contains('pg_pick_recipients($ids)', $screen, 'on the choices after a scan');
}
