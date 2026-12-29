<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the products that are sold only through a date of an event
 * (includes/fn/event_ticket_only.php): which they are, over the events of a
 * site, what the cart and the pages do with them, and that every caller
 * loads the file on its own path.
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

/**
 * Runs a script on a small site in a process of its own, since a site is
 * made of constants. The site is read on 26 December 2026 at noon.
 *
 * @param string $script    PHP that echoes one JSON value
 * @param bool   $calendars the Calendars switch
 * @return mixed null when PHP cannot be started
 */
function event_ticket_only_test_run($script, $calendars = true)
{
	return pg_test_php_run("define('CALENDARS', " . var_export($calendars, true) . ");\n" . <<<'PHP'
date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PATH', '/');
require $pg_dir . '/../tests/helpers/sqlite.php';
$db = pg_test_sqlite(array('CONCAT' => function () { return implode('', func_get_args()); }));
$asked = 0;
$removed = array();
function db_items($sql) { global $db, $asked; $asked++; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : false; }
function e($text) { return addslashes((string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) {
	if (!is_array($text)) { return $text; }
	foreach (array_values((array) $text['vars']) as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']); }
	return $text['string'];
}
function pg_schema_has($table, $column) { return true; }
function pg_order_item_active_sql() { return ' AND (order_items.saved_for_later = 0)'; }
function pg_product_store_name($title, $code) { return ($title !== '') ? $title : $code; }
function pg_tr_data_text($text) { return $text; }
function pg_stock_notify_event_page_name($event_id) { return ($event_id === 3) ? '' : 'event'; }
function pg_stock_notify_event_url($base, $page, $event_id, $occurrence) { return ($page === '') ? '' : $base . $page . '?id=' . $event_id . '&recurrence_number=' . $occurrence; }
function pg_bundles_ready() { return true; }
function pg_bundle_names_cut($names) { return implode(', ', $names); }
function remove_order_item($id) { global $removed; $removed[] = (int) $id; }
// The second language: '' is the source language.
$language = '';
function pg_tr_active() { global $language; return $language !== ''; }
function pg_tr_load() {}
function pg_tr_language() { global $language; return $language; }
function pg_tr_prefix($code) { return $code; }
function pg_tr_rewrite_url($value, $prefix) { return '/' . $prefix . $value; }
require $pg_dir . '/includes/fn/calendar.php';
require $pg_dir . '/includes/fn/event_ticket_only.php';

$db->exec("CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, shippable INTEGER, inventory INTEGER, gift_card INTEGER, selection_type TEXT, recurring INTEGER, membership_renewal INTEGER, grant_private_access INTEGER, bundle INTEGER, gives_tickets INTEGER)");
$db->exec("CREATE TABLE calendar_events (id INTEGER, name TEXT, published INTEGER, reservations INTEGER, product_id INTEGER, start_time TEXT, end_time TEXT, recurrence INTEGER, recurrence_number INTEGER, recurrence_type TEXT, recurrence_month_type TEXT,
	recurrence_day_sun INTEGER, recurrence_day_mon INTEGER, recurrence_day_tue INTEGER, recurrence_day_wed INTEGER, recurrence_day_thu INTEGER, recurrence_day_fri INTEGER, recurrence_day_sat INTEGER)");
$db->exec("CREATE TABLE calendar_event_products (calendar_event_id INTEGER, product_id INTEGER)");
$db->exec("CREATE TABLE calendar_event_exceptions (calendar_event_id INTEGER, recurrence_number INTEGER)");
$db->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, calendar_event_id INTEGER, saved_for_later INTEGER)");
$db->exec("CREATE TABLE product_bundle_items (id INTEGER, bundle_id INTEGER, product_id INTEGER, sort_order INTEGER)");
$db->exec("CREATE TABLE offer_actions (type TEXT, add_product_product_id INTEGER)");

function product($id, array $is = array()) {
	global $db;
	$row = $is + array('name' => 'P' . $id, 'short_description' => 'Product ' . $id, 'shippable' => 0, 'inventory' => 0, 'gift_card' => 0, 'selection_type' => 'checkbox',
		'recurring' => null, 'membership_renewal' => null, 'grant_private_access' => null, 'bundle' => 0, 'gives_tickets' => 0) + array('id' => $id);
	$db->prepare('INSERT INTO products (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}
function set($id, array $parts, array $is = array()) {
	global $db;
	product($id, $is + array('bundle' => 1, 'short_description' => 'Set ' . $id));
	foreach ($parts as $at => $part) { $db->exec('INSERT INTO product_bundle_items VALUES (' . ($id * 10 + $at) . ', ' . $id . ', ' . $part . ', ' . $at . ')'); }
}
function event($id, $product_id, $start, array $is = array()) {
	global $db;
	$row = $is + array('name' => 'Event ' . $id, 'published' => 1, 'reservations' => 1, 'end_time' => substr($start, 0, 10) . ' 22:00:00', 'recurrence' => 0, 'recurrence_number' => 0,
		'recurrence_type' => 'week', 'recurrence_month_type' => 'day_of_the_month') + array('id' => $id, 'product_id' => $product_id, 'start_time' => $start);
	$db->prepare('INSERT INTO calendar_events (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
}
function only(array $ids) {
	pg_event_ticket_sold_by($ids, strtotime('2026-12-26 12:00:00'), true);
	return array_keys(pg_event_ticket_only($ids));
}
PHP
	. "\n" . $script);
}

function test_event_ticket_only_is_nothing_but_a_ticket()
{
	$only = event_ticket_only_test_run(<<<'PHP'
$own = array(1 => array(), 2 => array('shippable' => 1), 3 => array('inventory' => 1), 4 => array('gift_card' => 1), 5 => array('selection_type' => 'donation'), 6 => array('recurring' => 1),
	7 => array('membership_renewal' => 30), 8 => array('grant_private_access' => 1), 9 => array('bundle' => 1), 10 => array('gives_tickets' => 1));
foreach ($own as $id => $is) { product($id, $is); event($id, $id, '2027-02-01 20:00:00'); }
product(11);
echo json_encode(array(only(range(1, 11)), array_keys(pg_event_ticket_sold_by(range(1, 11))), pg_event_ticket_product_note(1) !== pg_event_ticket_product_note(2), pg_event_ticket_product_note(11)));
PHP
	);

	if ($only === null) {
		return;
	}

	pg_assert_same(array(1, 10), $only[0], 'what ships, keeps stock or gives anything of its own stays on sale; "Gives tickets" is a ticket');
	pg_assert_same(range(1, 10), $only[1], 'the product screen knows of all an event sells');
	pg_assert_true($only[2], 'and says which is sold without a date too');
	pg_assert_same('', $only[3], 'nothing of a product no event sells');
}

function test_event_ticket_only_an_old_event_makes_nothing_unsellable()
{
	$only = event_ticket_only_test_run(<<<'PHP'
foreach (range(1, 9) as $id) { product($id); }
event(1, 1, '2026-01-10 20:00:00');
event(2, 2, '2027-01-10 20:00:00', array('published' => 0));
event(3, 3, '2027-01-10 20:00:00', array('reservations' => 0));
event(4, 4, '2026-12-26 10:00:00');
event(5, 5, '2026-01-10 20:00:00');
event(6, 5, '2027-03-10 20:00:00');
event(7, 5, '2027-01-10 20:00:00');
// A second kind of an event counts as the first does.
event(8, 6, '2027-01-10 20:00:00');
$db->exec("INSERT INTO calendar_event_products VALUES (8, 6), (8, 7), (1, 8)");
$found = only(range(1, 9));
$asked = 0;
only(range(1, 9));
$count = $asked;
echo json_encode(array($found, pg_event_ticket_only(array(5))[5]['event_id'], $count, array_map('pg_event_ticket_product_note', array(1, 8, 2, 3, 9))));
PHP
	);

	if ($only === null) {
		return;
	}

	pg_assert_same(array(4, 5, 6, 7), $only[0], 'over, unpublished and without reservations sell nothing; one that runs now does');
	pg_assert_same(7, $only[1], 'the soonest of several events is named');
	$over = 'The last date of the event Event 1 is over, so it is sold without a date again.';
	pg_assert_same(array($over, $over, '', '', ''), $only[3], 'the product screen says so of any kind of an event that is over');
	pg_assert_true($only[2] <= 7, 'one read for the whole list, asked ' . $only[2]);
}

function test_event_ticket_only_repeating_events()
{
	$found = event_ticket_only_test_run(<<<'PHP'
foreach (range(1, 5) as $id) { product($id); }
$weekly = array('recurrence' => 1, 'recurrence_number' => 5);
event(1, 1, '2026-12-01 10:00:00', $weekly);
event(2, 2, '2026-12-01 10:00:00', $weekly);
event(3, 3, '2026-10-01 10:00:00', $weekly);
event(4, 4, '2027-01-05 10:00:00', $weekly);
event(5, 5, '2027-01-05 10:00:00', array('recurrence_number' => 0) + $weekly);
$db->exec("INSERT INTO calendar_event_exceptions VALUES (2, 4), (2, 5), (4, 0), (5, 0)");
only(range(1, 5));
echo json_encode(array_map(function ($event) { return $event['occurrence']; }, pg_event_ticket_only(range(1, 5))));
PHP
	);

	if ($found === null) {
		return;
	}

	// 1: 29 December is the fourth repeat. 2: every date left was removed.
	// 3: over. 4: the first date was removed. 5: its only date was.
	pg_assert_same(array(1 => 4, 4 => 1), array_map('intval', $found));
}

function test_event_ticket_only_without_calendars()
{
	$found = event_ticket_only_test_run("product(1);\nevent(1, 1, '2027-02-01 20:00:00');\n\$found = only(array(1));\necho json_encode(array(\$found, \$asked, pg_event_ticket_only_gift_sql('x')));", false);

	if ($found !== null) {
		pg_assert_same(array(), $found[0], 'no page chooses a date: the product is sold as before');
		pg_assert_same(0, $found[1], 'and nothing is asked');
		pg_assert_same('', $found[2]);
	}
}

function test_event_ticket_only_the_cart_and_the_sentences()
{
	$found = event_ticket_only_test_run(<<<'PHP'
class Told { public $notices = array(); function add_notice($text) { $this->notices[] = $text; } }
product(1, array('short_description' => 'Seat <A>'));
product(2);
product(3, array('shippable' => 1));
event(1, 1, '2027-02-01 20:00:00', array('name' => 'Opera & Co'));
event(2, 3, '2027-02-01 20:00:00');
event(3, 4, '2027-02-01 20:00:00');
product(4);
only(array(1, 2, 3, 4));
// The dateless ticket, one with its date, one saved for later, another order's, and two products of their own.
$db->exec("INSERT INTO order_items VALUES (1, 7, 1, 0, 0), (2, 7, 1, 1, 0), (3, 7, 1, 0, 1), (4, 8, 1, 0, 0), (5, 7, 2, 0, 0), (6, 7, 3, 0, 0)");
$told = new Told;
pg_event_ticket_only_cart_check($told, 0);
pg_event_ticket_only_cart_check($told, 7);
$refusal = pg_event_ticket_only_refusal(1);
$rows = pg_event_ticket_only_rows(array(array('id' => 1, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 1, 'out_of_stock_message' => ''), array('id' => 2, 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 1, 'out_of_stock_message' => '')));
$db->exec("INSERT INTO offer_actions VALUES ('add product', 1), ('add product', 2), ('discount product', 4)");
$button = '<label for="q">Quantity</label><input id="q" name="quantity" value="1"><p><button class="btn a" data-pg-x="add">Add</button><button class="b">Other</button></p>';
echo json_encode(array('removed' => $removed, 'notices' => $told->notices, 'refusal' => $refusal, 'html' => pg_event_ticket_only_html($refusal), 'other' => pg_event_ticket_only_html('A <b>'),
	'none' => pg_event_ticket_only_refusal(2) . pg_event_ticket_only_refusal(3) . pg_event_ticket_only_reason(2), 'reason' => pg_event_ticket_only_reason(1),
	'no_page' => pg_event_ticket_only_html(pg_event_ticket_only_refusal(4)), 'rows' => $rows, 'words' => pg_event_ticket_only_rows(array(array('id' => 1)), false)[0]['out_of_stock_message'], 'gift' => pg_event_ticket_only_gift_sql('gifts'),
	'button' => pg_event_ticket_only_buttons($button, pg_event_ticket_only(array(1))[1], 'data-pg-x="add"')));
PHP
	);

	if ($found === null) {
		return;
	}

	$link = '<a href="/event?id=1&amp;recurrence_number=0">Choose a date</a>';
	pg_assert_same(array(1), $found['removed'], 'the line without its date alone');
	pg_assert_same(array('We&#039;re sorry, Seat &lt;A&gt; has been removed from your order: it is a ticket of the event Opera &amp; Co, so choose its date on the event&#039;s page. ' . $link), $found['notices'], 'said once, with the link');
	pg_assert_same("Seat <A> is a ticket of the event Opera & Co: choose its date on the event's page.", $found['refusal'], 'plain text');
	pg_assert_same('Seat &lt;A&gt; is a ticket of the event Opera &amp; Co: choose its date on the event&#039;s page. ' . $link, $found['html']);
	pg_assert_same('A &lt;b&gt;', $found['other'], 'another refusal is only escaped');
	pg_assert_same('', $found['none']);
	pg_assert_same("It is a ticket of the event Opera & Co: choose its date on the event's page.", $found['reason']);
	pg_assert_false(strpos($found['no_page'], '<a '), 'no page shows the event: no link');
	pg_assert_same(array(1, 0, '<p>' . $link . '</p>'), array($found['rows'][0]['inventory'], $found['rows'][0]['backorder'], $found['rows'][0]['out_of_stock_message']), 'no box, the link in its place');
	pg_assert_same(array(0, 1, ''), array($found['rows'][1]['inventory'], $found['rows'][1]['backorder'], $found['rows'][1]['out_of_stock_message']), 'the other row as it was');
	pg_assert_same('<p>Choose its date on the event&#039;s page.</p>', $found['words'], 'words alone in a drop-down');
	pg_assert_same(' AND (gifts.id NOT IN (1))', $found['gift']);
	pg_assert_same('<p><a href="/event?id=1&amp;recurrence_number=0" class="btn a">Choose a date</a><button class="b">Other</button></p>', $found['button']);
}

function test_event_ticket_only_a_set_with_a_ticket_in_it()
{
	$found = event_ticket_only_test_run(<<<'PHP'
class Told { public $notices = array(); function add_notice($text) { $this->notices[] = $text; } }
foreach (range(1, 5) as $id) { product($id); }
product(6, array('shippable' => 1));
event(1, 1, '2027-02-01 20:00:00', array('name' => 'Opera'));
event(2, 2, '2026-01-10 20:00:00', array('name' => 'Old Fair'));
event(3, 6, '2027-02-01 20:00:00');
event(4, 3, '2027-02-01 20:00:00', array('name' => 'Gala'));
set(11, array(6, 5, 1));
set(12, array(2, 5));
set(13, array(6, 5));
set(14, array(1), array('shippable' => 1, 'inventory' => 1));
set(15, array());
set(16, array(5));
event(5, 16, '2027-02-01 20:00:00');
// Its parts stay with a product that is a set no more.
set(17, array(1), array('bundle' => 0));
$all = array_merge(range(1, 6), range(11, 17));
$only = only($all);
$asked = 0;
only($all);
$count = $asked;
$db->exec("INSERT INTO order_items VALUES (1, 7, 11, 0, 0), (2, 7, 11, 5, 0), (3, 7, 12, 0, 0), (4, 7, 13, 0, 0), (5, 7, 11, 0, 1)");
$told = new Told;
pg_event_ticket_only_cart_check($told, 7);
$db->exec("INSERT INTO offer_actions VALUES ('add product', 11), ('add product', 12)");
$notes = array();
foreach (array(1, 3, 11, 12, 13) as $id) { $notes[$id] = pg_event_ticket_product_note($id); }
$rows = function ($linked) { return pg_event_ticket_only_rows(array(array('id' => 11)), $linked)[0]['out_of_stock_message']; };
echo json_encode(array('only' => $only, 'part' => pg_event_ticket_only(array(11))[11]['part_id'], 'asked' => $count, 'removed' => $removed, 'notices' => $told->notices,
	'refusal' => pg_event_ticket_only_refusal(11), 'notes' => $notes, 'gift' => pg_event_ticket_only_gift_sql('gifts'), 'rows' => array($rows(true), $rows(false)),
	'part_note' => array(pg_event_ticket_part_note(1), pg_event_ticket_part_note(2), pg_event_ticket_part_note(6), pg_event_ticket_part_note(11)),
	'button' => pg_event_ticket_only_buttons('<button data-pg-x="add">Add</button>', pg_event_ticket_only(array(11))[11], 'data-pg-x="add"')));
PHP
	);

	if ($found === null) {
		return;
	}

	$link = '<a href="/event?id=1&amp;recurrence_number=0">Choose a date</a>';
	$reason = 'It holds Product 1, a ticket of the event Opera: choose the date of Product 1 on the event&#039;s page.';

	// 12: its part's event is over. 13: its part ships. 16: an event sells
	// the set itself, whose parts are no tickets.
	pg_assert_same(array(1, 3, 11, 14), $found['only'], 'a set with a ticket among its parts, whatever the set itself is');
	pg_assert_same(1, $found['part'], 'the part is named, wherever it stands');
	pg_assert_true($found['asked'] <= 8, 'one read for all the sets, asked ' . $found['asked']);
	pg_assert_same(array(1), $found['removed'], 'the set without a date alone');
	pg_assert_same(array('We&#039;re sorry, Set 11 has been removed from your order: it holds Product 1, a ticket of the event Opera, so choose the date of Product 1 on the event&#039;s page. ' . $link), $found['notices']);
	pg_assert_same("Set 11 holds Product 1, a ticket of the event Opera: choose the date of Product 1 on the event's page.", $found['refusal']);
	pg_assert_same(' AND (gifts.id NOT IN (11))', $found['gift']);
	pg_assert_same(array('<p>' . $reason . ' ' . $link . '</p>', '<p>It holds a ticket that needs its date.</p>'), $found['rows']);
	pg_assert_same('<span>' . $reason . '</span> ' . str_replace('">', '" class="text-nowrap">', $link), $found['button']);
	pg_assert_same(array(
		1 => 'Sold only with a date of the event Opera: it cannot be put into a cart anywhere else. The bundles that hold it cannot be sold either: Set 11, Set 14.',
		3 => 'Sold only with a date of the event Gala: it cannot be put into a cart anywhere else.',
		11 => 'It cannot be put into a cart now: it holds Product 1, which is sold only with a date of the event Opera.',
		12 => 'The last date of the event Old Fair is over, so it is sold again with Product 2 in it, without a date.',
		13 => ''), $found['notes']);
	pg_assert_same(array("This is a ticket of the event Opera: a bundle that holds it cannot be sold until the event's last date is over.", '', '', ''), $found['part_note']);
}

// A shop whose events take no reservations is asked once and no more.
function test_event_ticket_only_a_shop_without_events_pays_one_question()
{
	$asked = event_ticket_only_test_run(<<<'PHP'
product(1);
set(11, array(1));
event(1, 1, '2027-02-01 20:00:00', array('reservations' => 0));
only(array(1, 11));
$asked = 0;
only(array(1, 11));
pg_event_ticket_only_cart_check(null, 7);
pg_event_ticket_product_note(11);
echo json_encode($asked);
PHP
	);

	if ($asked !== null) {
		pg_assert_same(1, $asked);
	}
}

// The line is refused where it is written, so a door nobody thought of is
// closed too, and every reader of the refusal prints it.
function test_event_ticket_only_is_refused_where_the_line_is_written()
{
	$add = pg_test_function_source('add_order_item');
	$refused = strpos($add, 'pg_event_ticket_only_refusal(');

	pg_assert_true($refused !== false);
	pg_assert_true($refused < strpos($add, 'INSERT INTO order_items'), 'before the line is written');
	pg_assert_true($refused < strpos($add, 'create_or_get_ship_to('), 'and before a recipient is made');
	pg_assert_contains("((int) \$calendar_event_id > 0) ? ''", $add, 'a line with its date is not asked');

	$check = pg_test_function_source('check_reservations');
	pg_assert_true(strpos($check, 'pg_cart_checks_wait()') < strpos($check, 'pg_event_ticket_only_cart_check('), 'no line leaves a cart that is being paid');

	foreach (array('order_form.php', 'shopping_cart.php', 'express_order.php', 'cart_action.php', 'catalog_detail.php', 'order_history_reorder.php') as $door) {
		pg_assert_contains('pg_line_quantity_refusal_html(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door), $door . ' prints the link');
	}

	// The writers beside add_order_item(): the gifts of offers.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_same(substr_count($source, ". pg_offer_gift_product_join_sql('"), substr_count($source, ". pg_offer_gift_dated_sql('"), 'no offer gives a ticket without a date');
}

function test_event_ticket_only_link_opens_the_page_in_its_language()
{
	$found = event_ticket_only_test_run(<<<'PHP'
product(1);
product(2);
event(1, 1, '2027-02-01 20:00:00');
event(3, 2, '2027-02-01 20:00:00');
only(array(1, 2));
$source = pg_event_ticket_only_link(pg_event_ticket_only(array(1))[1]);
$language = 'de';
echo json_encode(array('source' => $source, 'german' => pg_event_ticket_only_link(pg_event_ticket_only(array(1))[1]), 'no_page' => pg_event_ticket_only_link(pg_event_ticket_only(array(2))[2])));
PHP
	);

	if ($found === null) {
		return;
	}

	pg_assert_same('<a href="/event?id=1&amp;recurrence_number=0">Choose a date</a>', $found['source']);
	pg_assert_same('<a href="/de/event?id=1&amp;recurrence_number=0">Choose a date</a>', $found['german']);
	pg_assert_same('', $found['no_page'], 'no page shows the event: no link');
}

// functions.php does not load the file: a caller loads it in the same
// function, outside any block the call does not stand in.
function test_event_ticket_only_every_caller_loads_the_file()
{
	$home = 'includes/fn/event_ticket_only.php';
	preg_match_all('/^function (\w+)\(/m', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $home), $found);
	$unloaded = function ($source) use ($found) {
		$tokens = array_values(array_filter(token_get_all($source), function ($token) {
			return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
		}));
		$open = array(false);
		$missing = array();

		foreach ($tokens as $i => $token) {
			$text = is_array($token) ? $token[1] : $token;

			if (($text === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
				$open[] = false;
			} elseif ($text === '}') {
				array_pop($open);
			} elseif (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING) && (strpos($text, '/fn/event_ticket_only.php') !== false)) {
				$open[count($open) - 1] = true;
			} elseif (is_array($token) && ($token[0] === T_STRING) && in_array($text, $found[1], true) && (($tokens[$i + 1] ?? '') === '(') && !in_array(true, $open, true)) {
				$missing[] = $text . ':' . $token[2];
			}
		}

		return $missing;
	};
	$load = "require_once(PG_FUNCTIONS_DIR . '/" . $home . "');";

	pg_assert_same(array('pg_event_ticket_only:1'), $unloaded('<?php function a($b) { if ($b) { ' . $load . ' } pg_event_ticket_only($b); }'), 'a load inside an if serves that if alone');
	pg_assert_same(array(), $unloaded('<?php function a($b) { ' . $load . ' if ($b) { pg_event_ticket_only($b); } }'));

	$callers = array();
	$missing = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0) || ($path === $home)) {
			continue;
		}

		$source = (string) pg_test_read_source($file->getPathname());

		if (strpos($source, 'pg_event_ticket_') === false || !preg_match('/\b(' . implode('|', $found[1]) . ')\(/', $source)) {
			continue;
		}

		$callers[] = $path;

		foreach ($unloaded($source) as $call) {
			$missing[] = $path . ' ' . $call;
		}
	}

	pg_assert_true(count($callers) >= 12, 'the callers are found: ' . implode(', ', $callers));
	pg_assert_same(array(), $missing, 'load ' . $home . ' on every path to the call');
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'event_ticket_only'), 'and never for every request');
}
