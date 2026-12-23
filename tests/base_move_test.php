<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the move of a shop to another base currency
 * (includes/fn/base_move.php) and its orders' part
 * (includes/fn/base_move_orders.php): what an order gets, that every row is
 * written once wherever the job is stopped and however many runs work at the
 * same time, and what is refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_orders.php');

// A shop that moved from USD to EUR at 0.8 on second 1000.
function base_move_test_move(array $more = array())
{
	return $more + pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array('orders' => array('stage' => 'carts', 'before' => 100, 'top' => 100)));
}

function base_move_test_order(array $more = array())
{
	return $more + array('id' => '7', 'status' => 'complete', 'type' => 'online', 'order_date' => '900', 'currency_code' => 'USD',
		'charged_currency' => '', 'charged_rate' => '0.00000000', 'paying' => '0');
}

// The database of a simulated job: rows with a rate, the record's text, and
// a budget of calls after which the process dies ('' never). A write to a
// row outside a transaction stays when the process dies, as on MyISAM.
class Base_Move_Test_Store
{
	public $rows = array();
	public $text = '';
	public $written = array();
	public $calls_left = PHP_INT_MAX;

	public function tick()
	{
		if ($this->calls_left-- <= 0) {
			throw new RuntimeException('killed');
		}
	}

	public function ops()
	{
		return array(
			'plan' => function ($part, $move, $place, $again) {
				$this->tick();
				$before = (int) ($place['before'] ?? 1000);
				$ids = array_values(array_filter(array_keys($this->rows), function ($id) use ($before) {
					return $id < $before;
				}));
				rsort($ids);
				$ids = array_slice($ids, 0, 3);
				$writes = array();

				foreach (array_merge($again, $ids) as $id) {
					$writes[] = array('table' => 'orders', 'ids' => array($id), 'was' => array('charged_rate' => $this->rows[$id]), 'set' => array('charged_rate' => (string) ($this->rows[$id] * 2)));
				}

				return array('writes' => $writes, 'place' => array('before' => $ids ? min($ids) : $before), 'done' => count($ids) < 3, 'counts' => array('rows' => count($ids)));
			},
			'claim' => function ($expected, $next) {
				$this->tick();

				if ($this->text !== $expected) {
					return false;
				}

				$this->text = $next;

				return true;
			},
			'apply' => function ($writes, $expected, $follow) {
				$missed = array();

				foreach ($writes as $write) {
					$this->tick();
					$id = $write['ids'][0];

					if ($this->rows[$id] === $write['was']['charged_rate']) {
						$this->rows[$id] = $write['set']['charged_rate'];
						$this->written[$id] = ($this->written[$id] ?? 0) + 1;
					} elseif ($this->rows[$id] !== $write['set']['charged_rate']) {
						$missed[] = $id;
					}
				}

				$this->tick();

				if ($this->text !== $expected) {
					return false;
				}

				$this->text = $follow($missed);

				return true;
			},
			'now' => function () {
				return 2000;
			},
		);
	}

	public function run($parts = array('orders'))
	{
		do {
			$turn = pg_base_move_turn($this->text, $parts, $this->ops());
		} while ($turn['state'] === 'on');

		return $turn['state'];
	}
}

function base_move_test_store($count)
{
	$store = new Base_Move_Test_Store();

	for ($id = 1; $id <= $count; $id++) {
		$store->rows[$id] = (string) $id;
	}

	$store->text = pg_base_move_encode(base_move_test_move(array('places' => array('orders' => array('before' => $count + 1)))));

	return $store;
}

// An order without a charged currency was in the old base: the old code and
// the move's rate. The figures it reads as: its own currency, the new base
// at that rate.
function test_base_move_old_order_is_marked()
{
	$move = base_move_test_move();
	$values = pg_base_move_order_values(base_move_test_order(), $move);

	pg_assert_same(array('currency' => 'USD', 'rate' => '0.80000000', 'kind' => 'old'), $values);

	$after = array('charged_currency' => $values['currency'], 'charged_rate' => $values['rate']);
	pg_assert_same('USD', pg_order_amount_currency($after, 'EUR'), 'still a dollar order');
	pg_assert_same(5032, pg_order_base_amount(6290, $after, 'EUR'), 'a report adds it at the move\'s rate');
	pg_assert_same(null, pg_base_move_order_values($after + base_move_test_order(), $move), 'marked once: nothing left to write');

	// From a second move the old base's code may stand in the row, with the
	// rate to the base before.
	pg_assert_same(array('currency' => 'USD', 'rate' => '0.80000000', 'kind' => 'old'), pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'USD', 'charged_rate' => '1.00000000')), $move));
}

// An order in a third currency: its rate to the old base times the move's.
function test_base_move_third_currency_rate_is_rebased()
{
	$move = base_move_test_move();

	pg_assert_same(array('currency' => 'TRY', 'rate' => '0.02000000', 'kind' => 'third'), pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'TRY', 'charged_rate' => '0.02500000')), $move));
	pg_assert_same(array('currency' => 'TRY', 'rate' => '0.00000000', 'kind' => 'unknown'), pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'TRY', 'charged_rate' => '0.00000000')), $move), 'a rate that was not known stays not known');

	// 0.00000001 at 0.1 is under what the column keeps, 9e9 at 10 above it:
	// not known, never cut and never left in the old base.
	$small = array('rate' => '0.10000000') + $move;
	$large = array('rate' => '10.00000000') + $move;
	pg_assert_same(array('currency' => 'TRY', 'rate' => '0.00000000', 'kind' => 'unknown'), pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'TRY', 'charged_rate' => '0.00000001')), $small));
	pg_assert_same(array('currency' => 'TRY', 'rate' => '0.00000000', 'kind' => 'unknown'), pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'TRY', 'charged_rate' => '9000000000.00000000')), $large));
}

// An order already charged in the new base is worth its own figure.
function test_base_move_order_in_the_new_base()
{
	$move = base_move_test_move();
	$values = pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'EUR', 'charged_rate' => '1.21000000')), $move);

	pg_assert_same(array('currency' => 'EUR', 'rate' => '1.00000000', 'kind' => 'same'), $values, 'the code stays: an empty one would be read as an old order by the next run');
	pg_assert_same(null, pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'EUR', 'charged_rate' => '1.00000000')), $move));
}

// Placed after the move was opened: in the new base already.
function test_base_move_leaves_orders_placed_after()
{
	$move = base_move_test_move();

	pg_assert_same(null, pg_base_move_order_values(base_move_test_order(array('order_date' => '1001')), $move), 'an old cart ordered while the job runs');
	pg_assert_same(null, pg_base_move_order_values(base_move_test_order(array('order_date' => '1001', 'charged_currency' => 'TRY', 'charged_rate' => '0.02000000')), $move), 'its rate is to the new base already');
	pg_assert_same('old', pg_base_move_order_values(base_move_test_order(array('order_date' => '1000')), $move)['kind'], 'the second of the move is still the old base');
	pg_assert_same('old', pg_base_move_order_values(base_move_test_order(array('order_date' => null, 'status' => 'exported')), $move)['kind'], 'an order without a date is an old one');
	pg_assert_same('old', pg_base_move_order_values(base_move_test_order(array('status' => 'cancelled')), $move)['kind']);
}

// A cart is priced again when its visitor comes back; one with a payment
// under way was asked in the old base.
function test_base_move_carts()
{
	$move = base_move_test_move();
	$cart = array('status' => 'incomplete');

	pg_assert_same(null, pg_base_move_order_values(base_move_test_order($cart), $move), 'an open cart');
	pg_assert_same(array('currency' => 'USD', 'rate' => '0.80000000', 'kind' => 'paying'), pg_base_move_order_values(base_move_test_order($cart + array('paying' => '1')), $move));
	pg_assert_same(null, pg_base_move_order_values(base_move_test_order($cart + array('paying' => '1', 'type' => 'local')), $move), 'a counter sale never goes back to the base');

	// A market's cart: today's rate, as the checkout seals it; its own cannot
	// be told from one written after the move.
	$market = $cart + array('charged_currency' => 'TRY', 'charged_rate' => '0.02500000');
	pg_assert_same('0.01990000', pg_base_move_order_values(base_move_test_order($market), $move, 0.0199)['rate']);
	pg_assert_same(null, pg_base_move_order_values(base_move_test_order($market), $move, 0), 'no rate today: left to the checkout');
	pg_assert_same('1.00000000', pg_base_move_order_values(base_move_test_order(array('charged_currency' => 'EUR') + $market), $move)['rate']);
}

// A marketplace order the older fill never reached names its currency in
// currency_code: it was never in the old base.
function test_base_move_marketplace_order_without_its_currency()
{
	$move = base_move_test_move();
	$order = array('type' => 'marketplace', 'currency_code' => 'TRY');

	pg_assert_same(array('currency' => 'TRY', 'rate' => '0.02000000', 'kind' => 'third'), pg_base_move_order_values(base_move_test_order($order), $move, 0.02));
	pg_assert_same(array('currency' => 'TRY', 'rate' => '0.00000000', 'kind' => 'unknown'), pg_base_move_order_values(base_move_test_order($order), $move, 0));
	pg_assert_same(array('currency' => 'EUR', 'rate' => '1.00000000', 'kind' => 'same'), pg_base_move_order_values(base_move_test_order(array('currency_code' => 'EUR') + $order), $move, 0.02));
	pg_assert_same('old', pg_base_move_order_values(base_move_test_order(array('currency_code' => 'USD') + $order), $move, 0)['kind']);
}

// Orders with the same values share a write; a cart's write asks that it is
// still a cart.
function test_base_move_orders_writes()
{
	$built = pg_base_move_orders_writes(array(
		base_move_test_order(array('id' => '9')),
		base_move_test_order(array('id' => '8', 'charged_currency' => 'TRY', 'charged_rate' => '0.02500000')),
		base_move_test_order(array('id' => '7')),
		base_move_test_order(array('id' => '6', 'order_date' => '2000')),
		base_move_test_order(array('id' => '5', 'status' => 'incomplete', 'paying' => '1')),
		base_move_test_order(array('id' => '4', 'charged_currency' => 'GBP')),
	), base_move_test_move(), function () {
		return 0;
	});

	pg_assert_same(3, count($built['writes']));
	pg_assert_same(array(9, 7), $built['writes'][0]['ids']);
	pg_assert_same(array('charged_currency' => '', 'charged_rate' => '0.00000000'), $built['writes'][0]['was']);
	pg_assert_same('incomplete', $built['writes'][2]['was']['status']);
	pg_assert_same(array('old' => 2, 'third' => 1, 'paying' => 1, 'unknown' => 1), $built['counts'], 'an order without a known rate is counted, not written');

	// No total among what is written.
	foreach ($built['writes'] as $write) {
		pg_assert_same(array(), array_diff(array_keys($write['set']), array('charged_currency', 'charged_rate')));
	}
}

// The carts, then every order again from the newest one; both by id.
function test_base_move_orders_place()
{
	$place = array('stage' => 'carts', 'before' => 100, 'top' => 100);

	pg_assert_same(array('place' => array('stage' => 'carts', 'before' => 40, 'top' => 100), 'done' => false), pg_base_move_orders_next($place, 40, 500, 500));

	$next = pg_base_move_orders_next($place, 40, 499, 500);
	pg_assert_same(array('place' => array('stage' => 'placed', 'before' => 100, 'top' => 100), 'done' => false), $next);
	pg_assert_same(true, pg_base_move_orders_next($next['place'], 100, 0, 500)['done'], 'a shop without orders');
}

// A batch in which every order has a write of its own fits config_text.
function test_base_move_full_batch_fits_the_record()
{
	$rows = array();

	for ($i = 0; $i < PG_BASE_MOVE_BATCH; $i++) {
		$rows[] = base_move_test_order(array('id' => (string) (4294967295 - $i), 'status' => 'incomplete', 'charged_currency' => 'TRY', 'charged_rate' => '9999999' . sprintf('%03d', $i) . '.12345678'));
	}

	$built = pg_base_move_orders_writes($rows, base_move_test_move(), function () {
		return 9999999998.12345678;
	});

	pg_assert_same(PG_BASE_MOVE_BATCH, count($built['writes']), 'the widest case');
	pg_assert_true(strlen(pg_base_move_encode(base_move_test_move(array('batch' => $built)))) < 60000, 'with room for the parts to come');
}

// Killed before any call it makes, and started again: every row is written
// once and the counts are right.
function test_base_move_killed_anywhere_writes_each_row_once()
{
	$whole = base_move_test_store(8);
	pg_assert_same('done', $whole->run());
	$calls = PHP_INT_MAX - $whole->calls_left;
	pg_assert_true($calls > 15, 'the run has points to die at');

	for ($at = 0; $at < $calls; $at++) {
		$store = base_move_test_store(8);
		$store->calls_left = $at;

		try {
			$store->run();
			pg_assert_true(false, 'not killed at ' . $at);
		} catch (RuntimeException $e) {
			$store->calls_left = PHP_INT_MAX;
		}

		pg_assert_same('done', $store->run(), 'goes on after ' . $at);
		pg_assert_same($whole->rows, $store->rows, 'the same rows after ' . $at);
		pg_assert_same(array_fill_keys(range(1, 8), 1), array_replace(array_fill_keys(range(1, 8), 0), $store->written), 'each once after ' . $at);
		pg_assert_same(array('orders' => array('rows' => 8)), pg_base_move_decode($store->text)['done'], 'counted once after ' . $at);
	}
}

// A second run that starts from the same record, before or after the first
// one wrote: it stops, or finds the writes made.
function test_base_move_two_runs_at_once()
{
	$store = base_move_test_store(8);
	$parts = array('orders');
	$read = $store->text;
	pg_assert_same('on', pg_base_move_turn($read, $parts, $store->ops())['state']);
	pg_assert_same('stopped', pg_base_move_turn($read, $parts, $store->ops())['state'], 'read before the first run wrote');
	pg_assert_same(array(8, 7, 6), array_keys($store->written));

	// The first run stands in the middle of its writes: the second one reads
	// the batch from the record.
	$store = base_move_test_store(8);
	$store->calls_left = 4;

	try {
		$store->run();
	} catch (RuntimeException $e) {
		$store->calls_left = PHP_INT_MAX;
	}

	$middle = $store->text;
	pg_assert_true(isset(pg_base_move_decode($middle)['batch']));
	pg_assert_same('done', $store->run(), 'the second run');
	pg_assert_same('stopped', pg_base_move_turn($middle, $parts, $store->ops())['state'], 'the first one comes back: nothing to take');
	pg_assert_same(array_fill_keys(range(1, 8), 1), array_replace(array_fill_keys(range(1, 8), 0), $store->written));
}

// A finished move is not worked on again.
function test_base_move_finished_is_left()
{
	$store = base_move_test_store(2);
	$store->run();
	$text = $store->text;
	pg_assert_same(2000, pg_base_move_decode($text)['finished']);
	pg_assert_same('done', $store->run());
	pg_assert_same($text, $store->text);
	pg_assert_same(array(2 => 1, 1 => 1), $store->written);
}

// A row somebody changed between the plan and the write is planned again
// with the value it has now, and the part does not end before.
function test_base_move_changed_row_is_planned_again()
{
	$store = base_move_test_store(2);
	$ops = $store->ops();
	$apply = $ops['apply'];
	$first = true;
	$ops['apply'] = function ($writes, $expected, $follow) use ($store, $apply, &$first) {
		if ($first) {
			$first = false;
			$store->rows[2] = '50';
		}

		return $apply($writes, $expected, $follow);
	};

	$turn = pg_base_move_turn($store->text, array('orders'), $ops);
	pg_assert_same('', $turn['part'], 'the part is not through');
	pg_assert_same(array(2), pg_base_move_decode($turn['text'])['again']);

	do {
		$turn = pg_base_move_turn($turn['text'], array('orders'), $ops);
	} while ($turn['state'] === 'on');

	pg_assert_same(array(1 => '2', 2 => '100'), $store->rows);
}

// Parts run in the list's order; one that joined the list later still runs.
function test_base_move_parts_in_order()
{
	$move = base_move_test_move();

	pg_assert_same('orders', pg_base_move_next_part($move, array('orders', 'balances')));
	$move['done'] = array('orders' => array());
	pg_assert_same('balances', pg_base_move_next_part($move, array('orders', 'balances')));
	pg_assert_same('', pg_base_move_next_part($move, array('orders')));

	foreach (pg_base_move_parts() as $part) {
		foreach (array('start', 'plan', 'log') as $what) {
			pg_assert_true(function_exists(pg_base_move_part_function($part, $what)), $part . ' ' . $what);
		}
	}
}

function test_base_move_start_is_refused()
{
	pg_assert_same('', pg_base_move_start_error('USD', 'EUR', '0.80000000', null));
	pg_assert_same('', pg_base_move_start_error('USD', 'EUR', '0.80000000', base_move_test_move(array('finished' => 5))), 'a finished move is no obstacle');
	pg_assert_true(pg_base_move_start_error('EUR', 'TRY', '40', base_move_test_move()) !== '', 'a move is under way');
	pg_assert_true(pg_base_move_start_error('USD', 'USD', '1', null) !== '', 'the same currency');
	pg_assert_true(pg_base_move_start_error('', 'USD', '1', null) !== '', 'a shop without a base');

	foreach (array('', null, 'x', '0', '0.00000000', '-1', '0.000000001', '10000000000') as $rate) {
		pg_assert_true(pg_base_move_start_error('USD', 'EUR', $rate, null) !== '', 'rate ' . var_export($rate, true));
	}
}

// One change of the base at a time; the save the move belongs to goes on.
function test_base_move_refuses_a_second_change_of_the_base()
{
	$move = base_move_test_move();

	pg_assert_same(false, pg_base_move_save_refused($move, 'USD', 'EUR'), 'the save of this move');
	pg_assert_same(true, pg_base_move_save_refused($move, 'USD', 'TRY'), 'another one before it was saved');
	pg_assert_same(true, pg_base_move_save_refused($move, 'EUR', 'TRY'), 'a second change');
	pg_assert_same(true, pg_base_move_save_refused($move, 'EUR', 'USD'), 'back');
	pg_assert_same(true, pg_base_move_save_refused($move, 'EUR', 'EUX'), 'the base gets another code');
	pg_assert_same(false, pg_base_move_save_refused($move, 'EUR', 'eur'), 'the base stays');
	pg_assert_same(false, pg_base_move_save_refused(base_move_test_move(array('finished' => 5)), 'EUR', 'TRY'), 'the move is over');
	pg_assert_same(false, pg_base_move_save_refused(null, 'USD', 'EUR'), 'no move');

	// Every door asks before it writes, for the message, and the save itself.
	foreach (array('/edit_currency.php', '/add_currency.php', '/includes/fn/currency_list_edit.php', '/includes/api/resources/store_currencies.php', '/includes/fn/store_currencies.php') as $file) {
		pg_assert_contains('pg_base_move_save_refusal(', (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $file);
	}
}

// The job works only on the base the move is to.
function test_base_move_waits_for_the_new_base()
{
	$move = base_move_test_move();

	pg_assert_same('work', pg_base_move_ready($move, 'eur', 1001));
	pg_assert_same('wait', pg_base_move_ready($move, 'USD', 1001), 'the save has not written the base yet');
	pg_assert_same('drop', pg_base_move_ready($move, 'USD', 1001 + PG_BASE_MOVE_UNWRITTEN), 'it never did');
	pg_assert_same('other', pg_base_move_ready(array('turn' => 3) + $move, 'USD', 1001 + PG_BASE_MOVE_UNWRITTEN), 'work was done: never dropped');
	pg_assert_same('other', pg_base_move_ready($move, 'GBP', 1001));
	pg_assert_same('other', pg_base_move_ready($move, '', 1001));
}

function test_base_move_record_is_read()
{
	pg_assert_same(null, pg_base_move_decode(''));
	pg_assert_same(null, pg_base_move_decode('{"after":3}'));
	pg_assert_same(false, pg_base_move_is_open(null));
	pg_assert_same(true, pg_base_move_is_open(pg_base_move_decode(pg_base_move_encode(base_move_test_move()))));
	pg_assert_same(false, pg_base_move_is_open(base_move_test_move(array('finished' => 5))));
}

// The rounding every part shares.
function test_base_move_amount()
{
	pg_assert_same(80, pg_base_move_amount(100, '0.80000000', 'EUR'));
	pg_assert_same(3, pg_base_move_amount(5, '0.5', 'EUR'), 'half rounds away from zero');
	pg_assert_same(-3, pg_base_move_amount(-5, '0.5', 'EUR'));
	pg_assert_same(0, pg_base_move_amount(0, '0.02', 'EUR'));
	pg_assert_same(1, pg_base_move_amount(24, '0.02', 'EUR'), 'never to nothing');
	pg_assert_same(-1, pg_base_move_amount(-24, '0.02', 'EUR'));
	pg_assert_same(16200, pg_base_move_amount(100, '161.5', 'JPY'), 'whole yen');
	pg_assert_same(100, pg_base_move_amount(1, '1.5', 'JPY'), 'one yen, not none');
}

function test_base_move_write_query()
{
	$write = array('table' => 'orders', 'ids' => array(3, '4'), 'was' => array('charged_currency' => ''), 'set' => array('charged_currency' => 'USD', 'charged_rate' => '0.80000000'));
	pg_assert_same(array("UPDATE `orders` SET `charged_currency` = ?, `charged_rate` = ? WHERE id IN (3, 4) AND `charged_currency` = ?", array('USD', '0.80000000', '')), pg_base_move_write_query($write));
	pg_assert_same(null, pg_base_move_write_query(array('table' => 'orders; x') + $write));
	pg_assert_same(null, pg_base_move_write_query(array('set' => array('a`' => 1)) + $write));
	pg_assert_same(null, pg_base_move_write_query(array('was' => array()) + $write), 'a write without a guard could be made twice');
	pg_assert_same(array('USD', '0.80000000'), pg_base_move_missed_query($write)[1]);
}

// A refund made before the job reached the order asks in the old base.
function test_base_move_order_read_before_the_job()
{
	$move = base_move_test_move();
	$order = base_move_test_order();
	$read = pg_base_move_order_read($order, $move);

	pg_assert_same('USD', pg_order_amount_currency($read, 'EUR'));
	pg_assert_same(0.8, pg_order_card_rate($read, 'EUR'));

	foreach (array('order_date' => '1001', 'status' => 'incomplete', 'id' => '100', 'charged_currency' => 'TRY') as $column => $value) {
		$other = array($column => $value) + $order;
		pg_assert_same($other, pg_base_move_order_read($other, $move), $column);
	}

	pg_assert_same($order, pg_base_move_order_read($order, base_move_test_move(array('finished' => 5))), 'after the move the row says it');
	pg_assert_same($order, pg_base_move_order_read($order, null));
	pg_assert_same(array('charged_currency' => ''), pg_base_move_order_read(array('charged_currency' => ''), $move), 'a row that does not say when');
}
