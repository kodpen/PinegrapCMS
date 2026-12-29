<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reserve form of an event that sells several kinds of ticket
 * (includes/fn/event_ticket_form.php): what each kind can still sell, what a
 * posted form asks for and why it is refused, the same press sent twice, the
 * form's markup, the waiting list by kind, the ticket and its mail; and that
 * an event with one product keeps the page and the mails it had.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');

// Adult, family of four (at most 3 a date), child in arms.
function event_ticket_form_test_kinds()
{
	return pg_event_ticket_kinds_of(array(
		array('product_id' => 5, 'places' => 1, 'max_per_date' => 0, 'sold' => 1),
		array('product_id' => 6, 'places' => 4, 'max_per_date' => 3, 'sold' => 1),
		array('product_id' => 7, 'places' => 0, 'max_per_date' => 0, 'sold' => 1)), 5);
}

function event_ticket_form_test_products(array $more = array())
{
	$products = array();

	foreach (array(5 => 'Adult', 6 => 'Family <4>', 7 => 'Child in arms') as $id => $title) {
		$products[$id] = ($more[$id] ?? array()) + array('id' => $id, 'name' => 'SKU' . $id, 'short_description' => $title, 'price' => 1200, 'selection_type' => '',
			'form' => 0, 'form_quantity_type' => '', 'gift_card' => 0, 'maximum_quantity' => 0, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0);
	}

	return $products;
}

function event_ticket_form_test_rows($spots, $family_left = 3, array $more = array())
{
	return pg_event_ticket_form_rows(event_ticket_form_test_kinds(), event_ticket_form_test_products($more), $spots, array(5 => null, 6 => $family_left, 7 => null));
}

function test_event_ticket_form_what_each_kind_can_still_sell()
{
	$says = function ($rows) {
		return array_map(function ($row) {
			return $row['state'] . ':' . var_export($row['most'], true);
		}, $rows);
	};

	pg_assert_same(array(5 => 'open:10', 6 => 'open:2', 7 => 'open:NULL'), $says(event_ticket_form_test_rows(10)), 'two families fit in ten places');
	pg_assert_same(array(5 => 'open:3', 6 => 'full:0', 7 => 'open:NULL'), $says(event_ticket_form_test_rows(3)), 'three places are none for a family');
	pg_assert_same(array(5 => 'open:9', 6 => 'full:0', 7 => 'open:NULL'), $says(event_ticket_form_test_rows(9, 0)), 'the most per date is sold');
	pg_assert_same(array(5 => 'full:0', 6 => 'full:0', 7 => 'full:NULL'), $says(event_ticket_form_test_rows(0)), 'a child in arms is not sold on a full date');
	pg_assert_same(array(5 => 'open:NULL', 6 => 'open:3', 7 => 'open:NULL'), $says(event_ticket_form_test_rows(null)), 'no limit of places');
	pg_assert_same(array(5 => 'out:0', 6 => 'open:1', 7 => 'open:NULL'),
		$says(event_ticket_form_test_rows(9, 3, array(5 => array('inventory' => '1', 'inventory_quantity' => '0'), 6 => array('inventory' => '1', 'inventory_quantity' => '1')))), 'the stock of a product counts too');

	$kinds = event_ticket_form_test_kinds();
	$kinds[1]['sold'] = false;
	pg_assert_same(array(5, 7), array_keys(pg_event_ticket_form_rows($kinds, event_ticket_form_test_products(), 9, array())), 'a product switched off leaves the form');
}

function test_event_ticket_form_reads_what_was_asked()
{
	$rows = event_ticket_form_test_rows(10);
	$points = array('decimal' => '.', 'thousands' => ',');
	$asked = function ($posted) use ($rows, $points) {
		return pg_event_ticket_form_asked($posted, $rows, 5, $points);
	};

	pg_assert_same(array(5 => 2, 7 => 1), $asked(array('7' => '1', '5' => ' 2 ', '6' => '0')), 'in the order of the kinds, none left out');
	pg_assert_same(array(), $asked(array('5' => '', '6' => '0')));
	pg_assert_same(array(5 => 1), $asked(null), 'a page opened before the event had kinds');

	foreach (array('1.5', '-1', 'x', array('1')) as $wrong) {
		pg_assert_same(array(5 => null), $asked(array('5' => $wrong)));
	}

	pg_assert_same(array(5 => 1, 99 => 1), $asked(array('99' => '1', '5' => '1')), 'a product that is no kind is seen');
}

function test_event_ticket_form_refuses_what_does_not_fit()
{
	$problem = function (array $asked, $spots, array $held = array(), $family_left = 3, array $more = array()) {
		return pg_event_ticket_form_problem($asked, event_ticket_form_test_rows($spots, $family_left, $more), $held, event_ticket_form_test_kinds(), $spots);
	};

	pg_assert_same('', $problem(array(5 => 2, 6 => 2, 7 => 3), 10), 'the ten places, and three who take none');
	pg_assert_same('', $problem(array(5 => 500), null), 'no limit');
	pg_assert_same(lang('Choose at least one ticket.'), $problem(array(), 10));
	pg_assert_same(lang('Please enter a valid quantity.'), $problem(array(5 => 1, 6 => null), 10));

	$short = function ($left, $take) {
		return lang(array('string' => 'Sorry, only {var:1} places are left for this date and your tickets take {var:2}.', 'vars' => array($left, $take)));
	};
	pg_assert_same($short('10', '11'), $problem(array(5 => 3, 6 => 2), 10), 'counted in places, over all kinds');
	pg_assert_contains($short('10', '11'), $problem(array(5 => 2), 10, array(5 => 1, 6 => 2)), 'with what the cart holds');

	$most = lang(array('string' => 'Sorry, only {var:1} of {var:2} can still be reserved for this date.', 'vars' => array('1', 'Family <4>')));
	pg_assert_same($most, $problem(array(6 => 2), 40, array(), 1), 'the most per date');
	pg_assert_contains($most, $problem(array(6 => 1), 40, array(6 => 1), 1), 'the cart holds the last one');
	pg_assert_same($most, $problem(array(6 => 2), 40, array(), 3, array(6 => array('inventory' => 1, 'inventory_quantity' => 1))), 'the stock');
	pg_assert_same(lang(array('string' => 'Sorry, {var:1} is full for this date.', 'vars' => array('Family <4>'))), $problem(array(5 => 1, 6 => 1), 3));

	$alone = lang(array('string' => '{var:1} can only be reserved together with another ticket for the same date.', 'vars' => array('Child in arms')));
	pg_assert_same($alone, $problem(array(7 => 1), 10));
	pg_assert_same($alone, $problem(array(7 => 1), 10, array(7 => 1)), 'another child in the cart is no company');
	pg_assert_same('', $problem(array(7 => 1), 10, array(5 => 1)), 'an adult of the date is in the cart');
	pg_assert_true($problem(array(99 => 1), 10) !== '', 'a product that is no kind of the event');
}

function test_event_ticket_form_one_press_is_one_reservation()
{
	$press = array('cart' => 8, 'event' => 9, 'date' => 3, 'asked' => array(5 => 2), 'at' => 1000);

	pg_assert_true(pg_event_ticket_form_repeated($press, array('at' => 1010) + $press, array(5 => 2)));
	pg_assert_false(pg_event_ticket_form_repeated($press, array('at' => 1011) + $press, array(5 => 2)), 'later it is a new wish');
	pg_assert_false(pg_event_ticket_form_repeated($press, array('asked' => array(5 => 1)) + $press, array(5 => 2)));
	pg_assert_false(pg_event_ticket_form_repeated($press, array('date' => 4) + $press, array(5 => 2)));
	pg_assert_false(pg_event_ticket_form_repeated($press, $press, array()), 'taken out of the cart again');
	pg_assert_false(pg_event_ticket_form_repeated($press, array('cart' => 0) + $press, array()));
	pg_assert_false(pg_event_ticket_form_repeated(null, $press, array(5 => 2)));
}

function event_ticket_form_test_html(array $rows, $spots, array $more = array())
{
	foreach ($rows as $id => $row) {
		$rows[$id]['price'] = '&euro;12.00';
	}

	return pg_event_ticket_form_html($rows, $spots, array(5 => '"2'), $more + array('action' => '/r.php', 'token' => '<i></i>', 'send_to' => '/e?a="1"', 'page_id' => 3,
		'event_id' => 9, 'recurrence' => '4', 'label' => 'Book <now>', 'classic' => false, 'waiting' => 'pg-waiting-9'));
}

function test_event_ticket_form_markup()
{
	$html = event_ticket_form_test_html(event_ticket_form_test_rows(3), 3);

	pg_assert_contains('name="ticket_quantity[5]" value="&quot;2"', $html, 'what a refused form held');
	pg_assert_contains('id="pg-kind-9-4-5"', $html);
	pg_assert_contains('aria-label="' . h(pg_sw_quantity_label('Adult')) . '" aria-describedby="pg-kind-9-4-5-about"', $html, 'the box names its kind');
	pg_assert_contains('max="3"', $html);
	pg_assert_contains('Family &lt;4&gt;', $html);
	pg_assert_contains('href="#pg-waiting-9"', $html, 'a full kind leads to the waiting list');
	pg_assert_same(false, strpos($html, 'ticket_quantity[6]'), 'and has no box');
	pg_assert_contains(h(lang('Only together with another ticket')), $html);
	pg_assert_contains(h(lang(array('string' => '{var:1} places left', 'vars' => array('3')))), $html);
	pg_assert_contains('Book &lt;now&gt;</button>', $html);
	pg_assert_same(1, substr_count($html, 'type="submit"'), 'one button for all');
	pg_assert_same(false, strpos($html, 'type="number"'), 'a number box loses the comma of 1,5');

	$full = event_ticket_form_test_html(event_ticket_form_test_rows(0), 0, array('waiting' => ''));
	pg_assert_same(false, strpos($full, '<form'), 'nothing to press on a full date');
	pg_assert_same(false, strpos($full, 'href='), 'no link without a waiting list');
}

// A date is full only once every kind is; the row that answers for it is the
// first kind that can still be bought.
function test_event_ticket_form_a_date_is_full_when_every_kind_is()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function pg_schema_has($table, $column = '') { return true; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }
function pg_order_item_active_sql() { return ''; }
function pg_calendar_event_returned_sql($of = '') { return '0'; }
function db_value($sql) { return 1; }
$GLOBALS['stock'] = 5;
function db_items($sql) {
	if (strpos($sql, 'FROM calendar_event_products') !== false) {
		return array(array('calendar_event_id' => 9, 'product_id' => 6, 'places' => 4, 'max_per_date' => 1, 'sold' => 1),
			array('calendar_event_id' => 9, 'product_id' => 5, 'places' => 1, 'max_per_date' => 0, 'sold' => 1));
	}
	if (strpos($sql, 'FROM order_items') !== false) {
		return array(array('calendar_event_id' => 9, 'recurrence_number' => 2, 'product_id' => 6, 'pieces' => 1));
	}
	return array(array('product_id' => 6, 'product_enabled' => 1, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0),
		array('product_id' => 5, 'product_enabled' => 1, 'inventory' => 1, 'inventory_quantity' => $GLOBALS['stock'], 'backorder' => 0));
}
require $pg_dir . '/includes/fn/event_ticket_kinds.php';
$says = function ($spots, $date) {
	$row = pg_event_ticket_offer_row(array('id' => 9, 'product_id' => 6), $spots, $date);
	return $row['product_id'] . (pg_event_date_full(array('limit_reservations' => 1, 'number_of_remaining_spots' => $spots, 'piece_places' => $row['kind']['places'],
		'kind_left' => pg_event_kind_left($row['kind'], 9, $date))) ? ' full' : ' open');
};
$out = array($says(4, 1), $says(3, 1), $says(4, 2), $says(0, 1));
$GLOBALS['stock'] = 0;
$out[] = $says(3, 1);
echo json_encode($out);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('6 open', '5 open', '5 open', '6 full', '6 full'), $run, 'by places, by the most per date, all gone, and the other out of stock');
	}
}

function test_event_ticket_form_the_waiting_list_knows_the_kind()
{
	$html = pg_stock_notify_event_form_html('/r.php', '', '/event', 3, 12, 4, '', array(6 => 'Family <4>', 5 => 'Adult'));
	pg_assert_contains(' id="pg-waiting-12"', $html, 'where a full kind leads to');
	pg_assert_contains('<option value="6">Family &lt;4&gt;</option><option value="5">Adult</option>', $html);

	$send = pg_test_function_source('pg_stock_notify_event_send');
	pg_assert_contains('stock_notify.product_id NOT IN (', $send, 'who waits for a kind that is still full waits on');
	pg_assert_contains('pg_stock_notify_product_only_sql()', pg_test_function_source('pg_stock_notify_waiting_where'), 'a product\'s notice reads no event\'s request');
	pg_assert_contains('pg_stock_notify_product_only_sql()', pg_test_function_source('pg_stock_notify_pass_products_sql'));

	$row = array('id' => 1, 'product_id' => 6, 'calendar_event_id' => 12, 'recurrence_number' => 4, 'email_address' => 'a@example.com', 'user_id' => 0, 'sent_at' => 0);
	pg_assert_same(array(1), pg_stock_notify_withdraw_status(true, 'event', 12, 4, 'a@example.com', 0, array($row))['ids'], 'Stop waiting takes the date\'s requests');
	pg_assert_same(array(), pg_stock_notify_withdraw_status(true, 'product', 6, 0, 'a@example.com', 0, array($row))['ids'], 'the product\'s own notice is another');
}

function test_event_ticket_form_the_ticket_and_the_mail_name_the_kind()
{
	$values = array('name' => 'Jane', 'order_number' => 7, 'count' => 3, 'url' => 'https://example.com/t');
	$plain = pg_event_tickets_mail_body($values);
	$kinds = pg_event_tickets_mail_body($values + array('lines' => array('2 × Adult: Entry', '1 × Family <4>: Entry')));

	pg_assert_same($plain, str_replace('<p>2 × Adult: Entry<br>1 × Family &lt;4&gt;: Entry</p>', '', $kinds), 'the mail gains the lines and nothing else');
	pg_assert_same($plain, pg_event_tickets_mail_body($values + array('lines' => array())), 'an event with one product: the mail it had');

	$row = array('state' => 'valid', 'order_item_id' => 1, 'unit' => 1, 'product_title' => 'Family');
	$view = pg_event_ticket_view($row, 'key', array('event' => array('name' => 'Entry'), 'admits' => 'Admits 4 people'));
	pg_assert_same('Family · Admits 4 people', $view['kind']);
	pg_assert_contains('Family · Admits 4 people', pg_event_ticket_card_html($view));

	$one = pg_event_ticket_view($row, 'key', array('event' => array('name' => 'Entry')));
	pg_assert_same('', $one['kind'], 'an event with one product: the ticket it had');
	pg_assert_same(false, strpos(pg_event_ticket_card_html($one), 'Family'));
}

// "Your order holds 4 tickets": a course with one product beside a boat trip
// with two kinds is written too, or the lines name 3 of the 4.
function test_event_ticket_form_the_mail_names_every_ticket_it_counts()
{
	$rows = array(1 => array('calendar_event_id' => 1), 2 => array('calendar_event_id' => 2), 3 => array('calendar_event_id' => 2));
	$boat = function ($event_id) {
		return $event_id === 2;
	};
	$none = function () {
		return false;
	};

	pg_assert_same(array(1, 2, 3), array_keys(pg_event_ticket_lines_named($rows, $boat, true)), 'beside a count: all');
	pg_assert_same(array(2, 3), array_keys(pg_event_ticket_lines_named($rows, $boat, false)), 'the order page: those with kinds');
	pg_assert_same(array(), pg_event_ticket_lines_named($rows, $none, true), 'one product each: the mail it had');
	pg_assert_contains('pg_event_ticket_order_lines($order_id, true)', pg_test_function_source('pg_event_tickets_order_mail'));
}

// An event with one product: the button and the waiting line, to the byte.
function test_event_ticket_form_one_product_keeps_its_page()
{
	pg_assert_same('<form action="/r.php" method="post" class="d-inline"><i></i><input type="hidden" name="send_to" value="/e"><input type="hidden" name="page_id" value="3">'
		. '<input type="hidden" name="calendar_event_id" value="9"><input type="hidden" name="recurrence_number" value="4"><input type="hidden" name="require_cookies" value="true">'
		. '<button type="submit" class="btn btn-primary">Reserve</button></form>',
		pg_sw_calendar_reserve_form_html('/r.php', '<i></i>', '/e', 3, 9, 4, 'Reserve', true));

	pg_assert_same('<form action="/r.php" method="post" class="pg-waiting-list d-flex flex-wrap align-items-center gap-2 mt-2"><i></i><input type="hidden" name="send_to" value="/e">'
		. '<input type="hidden" name="page_id" value="3"><input type="hidden" name="calendar_event_id" value="9"><input type="hidden" name="recurrence_number" value="4">'
		. '<input type="hidden" name="waiting_list" value="1"><input type="hidden" name="require_cookies" value="true">'
		. '<label for="pg-waiting-email-9-4" class="w-100">' . h(lang('Tell me when a place frees')) . '</label>'
		. '<input type="email" id="pg-waiting-email-9-4" name="email_address" value="" maxlength="100" required autocomplete="email" class="form-control w-auto">'
		. '<button type="submit" class="btn btn-outline-primary">' . h(lang('Tell me')) . '</button></form>',
		pg_stock_notify_event_form_html('/r.php', '<i></i>', '/e', 3, 9, 4, ''));

	pg_assert_contains('if (!pg_event_ticket_form_on($event[\'id\']) || pg_shop_off()) {', pg_test_function_source('pg_event_ticket_form'), 'one kind draws no list');

	// Both pages fall back to their own button, and the handler to its own line.
	pg_assert_contains("if (\$reserve_form === '') \$reserve_form = pg_sw_calendar_reserve_form_html(", pg_test_function_source('_render_system_widget_calendar_event_view'));
	$reserve = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reserve_calendar_event.php');
	pg_assert_contains("add_order_item(\$calendar_event['product_id'], 1, 0, '', '', \$calendar_event_id, \$recurrence_number)", $reserve);
	pg_assert_true(strpos($reserve, 'pg_event_date_full($calendar_event)') < strpos($reserve, 'pg_event_ticket_form_add('), 'the page\'s checks come before the cart');
}

// A request for a kind of ticket names a product: whatever reads or removes
// stock_notify by product says which of the two requests it means.
function test_event_ticket_form_every_reader_by_product_leaves_the_events_out()
{
	$bare = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0) || (strpos($path, 'includes/migrations/') === 0)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'stock_notify') === false) || !preg_match_all('/\b(?:FROM|JOIN|UPDATE)\s+stock_notify\b/', $source, $found, PREG_OFFSET_CAPTURE)) {
			continue;
		}

		foreach ($found[0] as $match) {
			// To the end of the statement.
			$rest = substr($source, $match[1], 900);
			$statement = substr($rest, 0, strpos($rest, ';') ?: 900);

			if (preg_match('/\bproduct_id\s*(?:=|<|>|IN\b|BETWEEN\b)/', $statement) && !preg_match('/pg_stock_notify_product_only_sql|pg_stock_notify_waiting_where|calendar_event_id/', $statement)) {
				$bare[] = $path;
			}
		}
	}

	pg_assert_same(array(), $bare, 'ask pg_stock_notify_waiting_where(\'product\', …) or add pg_stock_notify_product_only_sql()');
	pg_assert_same('DELETE FROM stock_notify WHERE product_id = \'6\'', pg_stock_notify_forget_sql('product_id', 6), 'a deleted product takes the requests for its kind with it');
}
